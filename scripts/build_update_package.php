<?php
declare(strict_types=1);

/**
 * NexHire - Local CLI Signed Update Package Builder (NOT DEPLOYED TO PRODUCTION)
 *
 * Builds minimal differential .zip update packages signed with an offline Ed25519 private key.
 * Keep `.keys/update_private.key` strictly on your local development machine.
 *
 * Commands:
 *   1) Generate Ed25519 keypair & embed ONLY public key into app/Config/update.php:
 *      php scripts/build_update_package.php --keygen
 *
 *   2) Snapshot current deployed baseline hashes (when not using Git):
 *      php scripts/build_update_package.php --snapshot-baseline
 *
 *   3) Build & sign differential update package:
 *      php scripts/build_update_package.php --version=2.2.8 --min-version=2.2.7 --changelog="[Fix] Patch" --files=app/Services/Foo.php,public/css/site.css
 *      php scripts/build_update_package.php --version=2.2.8 --base-manifest=scripts/update_baselines/baseline_2.2.7.json --changelog="[Fix] Patch"
 *      php scripts/build_update_package.php --version=2.2.8 --git-diff=v2.2.7..HEAD --changelog="[Fix] Patch"
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "ERROR: CLI execution only.\n");
    exit(1);
}

$rootPath = dirname(__DIR__);
require_once $rootPath . '/vendor/autoload.php';
require_once $rootPath . '/app/Core/BackupManager.php';
require_once $rootPath . '/app/Services/SystemUpdateService.php';

use App\Services\SystemUpdateService;

if (!class_exists('ZipArchive')) {
    fwrite(STDERR, "ERROR: PHP ZipArchive extension is required.\n");
    exit(1);
}

$opts = parseCliArgs(array_slice($argv, 1));
$defaultPrivPath = $rootPath . '/.keys/update_private.key';
$defaultPubPath = $rootPath . '/.keys/update_public.key';

if (isset($opts['help']) || empty($opts)) {
    printUsage();
    exit(0);
}

if (isset($opts['keygen'])) {
    $force = isset($opts['force-keygen']);
    $privOut = (string)($opts['privkey'] ?? $defaultPrivPath);
    if (is_file($privOut) && !$force) {
        fwrite(STDERR, "ERROR: Private key already exists at {$privOut}. Pass --force-keygen to overwrite.\n");
        exit(1);
    }

    [$pubHex, $privHex] = generateEd25519KeypairHex();
    $privDir = dirname($privOut);
    if (!is_dir($privDir)) {
        mkdir($privDir, 0700, true);
    }
    file_put_contents($privOut, $privHex . PHP_EOL);
    if (function_exists('chmod')) {
        chmod($privOut, 0600);
    }
    file_put_contents($defaultPubPath, $pubHex . PHP_EOL);
    if (function_exists('chmod')) {
        chmod($defaultPubPath, 0644);
    }

    writePublicKeyConfig($rootPath . '/app/Config/update.php', $pubHex);

    echo "Generated Ed25519 keypair:\n";
    echo "  Private key (LOCAL ONLY, NEVER DEPLOY): {$privOut}\n";
    echo "  Public key (embedded in app/Config/update.php): {$pubHex}\n";
    exit(0);
}

if (isset($opts['snapshot-baseline'])) {
    $service = new SystemUpdateService($rootPath);
    $ver = trim((string)($opts['version'] ?? $service->getInstalledVersion()));
    $out = is_string($opts['snapshot-baseline']) && $opts['snapshot-baseline'] !== ''
        ? $opts['snapshot-baseline']
        : $rootPath . '/scripts/update_baselines/baseline_' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $ver) . '.json';
    $dir = dirname($out);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $hashes = scanAllowlistedWorkspaceHashes($rootPath);
    file_put_contents($out, json_encode([
        'version'    => $ver,
        'created_at' => date('c'),
        'files'      => $hashes,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    echo "Saved baseline manifest ({$ver}) with " . count($hashes) . " files to {$out}\n";
    exit(0);
}

// Build & sign package
$version = trim((string)($opts['version'] ?? ''));
if (!preg_match('/^\d+\.\d+\.\d+(?:-[a-zA-Z0-9._-]+)?$/', $version)) {
    fwrite(STDERR, "ERROR: --version=X.Y.Z is required.\n");
    exit(1);
}

$service = new SystemUpdateService($rootPath);
$minVersion = trim((string)($opts['min-version'] ?? $service->getInstalledVersion()));
$changelog = trim((string)($opts['changelog'] ?? '[Improve] Signed maintenance release'));
$privPath = (string)($opts['privkey'] ?? $defaultPrivPath);
if (!is_file($privPath)) {
    fwrite(STDERR, "ERROR: Private key not found at {$privPath}. Run --keygen first or specify --privkey=PATH.\n");
    exit(1);
}

$privHex = trim((string)file_get_contents($privPath));
$privBin = (strlen($privHex) === 128 && ctype_xdigit($privHex)) ? hex2bin($privHex) : base64_decode($privHex, true);
if (!is_string($privBin) || strlen($privBin) !== 64) {
    fwrite(STDERR, "ERROR: Invalid Ed25519 private key length (expected 64 bytes hex/base64).\n");
    exit(1);
}

$candidateFiles = collectChangedFiles($rootPath, $opts);
if (empty($candidateFiles)) {
    fwrite(STDERR, "ERROR: Zero changed files resolved. Pass --files=..., --files-from=..., --base-manifest=..., or --git-diff=...\n");
    exit(1);
}

$fileHashes = [];
$migrations = [];
foreach ($candidateFiles as $relPath) {
    $norm = SystemUpdateService::validateTargetPath($relPath);
    $abs = $rootPath . '/' . $norm;
    if (!is_file($abs)) {
        fwrite(STDERR, "ERROR: File does not exist on disk: {$norm}\n");
        exit(1);
    }
    if (is_link($abs)) {
        fwrite(STDERR, "ERROR: Symlink files cannot be packaged: {$norm}\n");
        exit(1);
    }
    $fileHashes[$norm] = (string)hash_file('sha256', $abs);
    if (str_starts_with($norm, 'database/migrations/')) {
        $migrations[] = $norm;
    }
}
ksort($fileHashes);
sort($migrations);

$manifest = [
    'version'     => $version,
    'min_version' => $minVersion,
    'changelog'   => $changelog,
    'created_at'  => date('c'),
    'files'       => $fileHashes,
    'migrations'  => $migrations,
];
$manifestJson = (string)json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
$sigBin = signEd25519($manifestJson, $privBin);
$sigContent = base64_encode($sigBin) . "\n";

$outZip = (string)($opts['out'] ?? ($rootPath . '/update_packages/nexhire-update-v' . preg_replace('/[^a-zA-Z0-9_.-]/', '_', $version) . '.zip'));
$outDir = dirname($outZip);
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}
if (is_file($outZip)) {
    unlink($outZip);
}

$zip = new ZipArchive();
if ($zip->open($outZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "ERROR: Could not open output zip {$outZip}\n");
    exit(1);
}

$zip->addFromString('manifest.json', $manifestJson);
$zip->addFromString('signature.sig', $sigContent);
foreach (array_keys($fileHashes) as $relPath) {
    $zip->addFile($rootPath . '/' . $relPath, $relPath);
}
$zip->close();

echo "Built signed package: {$outZip}\n";
echo "  Version:    {$version} (min_version={$minVersion})\n";
echo "  Files:      " . count($fileHashes) . "\n";
echo "  Migrations: " . count($migrations) . "\n";
echo "  Zip Size:   " . filesize($outZip) . " bytes\n";
echo "  SHA-256:    " . hash_file('sha256', $outZip) . "\n";

if (!isset($opts['skip-verify'])) {
    $verified = $service->verifyPackage($outZip);
    echo "  Self-Verify: PASS (signature valid, " . $verified['files_count'] . " file hashes verified)\n";
}
exit(0);

function printUsage(): void {
    echo "Usage:\n";
    echo "  php scripts/build_update_package.php --keygen\n";
    echo "  php scripts/build_update_package.php --snapshot-baseline [--version=2.2.7]\n";
    echo "  php scripts/build_update_package.php --version=2.2.8 --files=app/Foo.php --changelog=\"[Fix] Description\"\n";
    echo "  php scripts/build_update_package.php --version=2.2.8 --base-manifest=scripts/update_baselines/baseline_2.2.7.json\n";
}

/**
 * @param array<int, string> $args
 * @return array<string, string|true>
 */
function parseCliArgs(array $args): array {
    $out = [];
    foreach ($args as $arg) {
        if (!str_starts_with($arg, '--')) {
            continue;
        }
        $body = substr($arg, 2);
        if (str_contains($body, '=')) {
            [$k, $v] = explode('=', $body, 2);
            $out[$k] = $v;
        } else {
            $out[$body] = true;
        }
    }
    return $out;
}

/**
 * @return array{0: string, 1: string}
 */
function generateEd25519KeypairHex(): array {
    if (function_exists('sodium_crypto_sign_keypair')) {
        $kp = sodium_crypto_sign_keypair();
        return [bin2hex(sodium_crypto_sign_publickey($kp)), bin2hex(sodium_crypto_sign_secretkey($kp))];
    }
    $kp = ParagonIE_Sodium_Compat::crypto_sign_keypair();
    return [bin2hex(ParagonIE_Sodium_Compat::crypto_sign_publickey($kp)), bin2hex(ParagonIE_Sodium_Compat::crypto_sign_secretkey($kp))];
}

function signEd25519(string $message, string $privBin): string {
    if (function_exists('sodium_crypto_sign_detached')) {
        return sodium_crypto_sign_detached($message, $privBin);
    }
    return ParagonIE_Sodium_Compat::crypto_sign_detached($message, $privBin);
}

function writePublicKeyConfig(string $configPath, string $pubHex): void {
    $content = "<?php\n"
        . "/**\n"
        . " * NexHire Signed Package Updater Configuration\n"
        . " *\n"
        . " * SECURITY RULE:\n"
        . " * - Store ONLY the Ed25519 PUBLIC verifying key here (or in .env UPDATE_PUBLIC_KEY).\n"
        . " * - NEVER store or deploy the Ed25519 private signing key on any server.\n"
        . " */\n\n"
        . "\$envPublicKey = function_exists('env') ? trim((string) env('UPDATE_PUBLIC_KEY', '')) : '';\n"
        . "\$embeddedPublicKey = '" . addslashes($pubHex) . "';\n\n"
        . "return [\n"
        . "    'public_key'             => \$envPublicKey !== '' ? \$envPublicKey : \$embeddedPublicKey,\n"
        . "    'max_package_bytes'      => 52428800,\n"
        . "    'max_uncompressed_bytes' => 157286400,\n"
        . "    'max_file_count'         => 10000,\n"
        . "    'min_free_disk_bytes'    => 20971520,\n"
        . "];\n";
    file_put_contents($configPath, $content, LOCK_EX);
}

/**
 * @return array<string, string>
 */
function scanAllowlistedWorkspaceHashes(string $rootPath): array {
    $hashes = [];
    $targets = ['app', 'public', 'database/migrations', 'vendor', 'cron'];
    foreach ($targets as $dirRel) {
        $absDir = $rootPath . '/' . $dirRel;
        if (!is_dir($absDir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($absDir, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($it as $item) {
            if (!$item->isFile()) {
                continue;
            }
            $rel = ltrim(str_replace('\\', '/', substr((string)$item->getPathname(), strlen($rootPath))), '/');
            try {
                $valid = SystemUpdateService::validateTargetPath($rel);
                $hashes[$valid] = (string)hash_file('sha256', (string)$item->getPathname());
            } catch (Throwable) {
                // Skip non-updatable files such as public/uploads/* or .htaccess
            }
        }
    }
    foreach (array_merge(glob($rootPath . '/cron_*.php') ?: [], glob($rootPath . '/bin/cron_*.php') ?: []) as $cronFile) {
        if (is_file($cronFile)) {
            $rel = ltrim(str_replace('\\', '/', substr($cronFile, strlen($rootPath))), '/');
            $hashes[$rel] = (string)hash_file('sha256', $cronFile);
        }
    }
    ksort($hashes);
    return $hashes;
}

/**
 * @param array<string, string|true> $opts
 * @return array<int, string>
 */
function collectChangedFiles(string $rootPath, array $opts): array {
    $files = [];
    if (!empty($opts['files']) && is_string($opts['files'])) {
        foreach (explode(',', $opts['files']) as $part) {
            $p = ltrim(str_replace('\\', '/', trim($part)), '/');
            if ($p !== '') {
                $files[] = $p;
            }
        }
    }
    if (!empty($opts['files-from']) && is_string($opts['files-from']) && is_file($opts['files-from'])) {
        foreach (file($opts['files-from'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $p = ltrim(str_replace('\\', '/', trim($line)), '/');
            if ($p !== '' && !str_starts_with($p, '#')) {
                $files[] = $p;
            }
        }
    }
    if (!empty($opts['base-manifest']) && is_string($opts['base-manifest']) && is_file($opts['base-manifest'])) {
        $base = json_decode((string)file_get_contents($opts['base-manifest']), true);
        $oldFiles = is_array($base['files'] ?? null) ? $base['files'] : [];
        $current = scanAllowlistedWorkspaceHashes($rootPath);
        foreach ($current as $rel => $sha) {
            if (!isset($oldFiles[$rel]) || !hash_equals((string)$oldFiles[$rel], $sha)) {
                $files[] = $rel;
            }
        }
    }
    if (!empty($opts['git-diff']) && is_string($opts['git-diff'])) {
        $range = preg_replace('/[^a-zA-Z0-9._\-\/\~^]/', '', $opts['git-diff']);
        if (!is_dir($rootPath . '/.git')) {
            fwrite(STDERR, "ERROR: --git-diff requested, but no .git directory exists in {$rootPath}. Use --base-manifest=... or --files=...\n");
            exit(1);
        }
        $cmd = 'git -C ' . escapeshellarg($rootPath) . ' diff --name-only --diff-filter=ACMRTUXB ' . escapeshellarg((string)$range) . ' 2>&1';
        $out = [];
        $code = 0;
        exec($cmd, $out, $code);
        if ($code !== 0) {
            fwrite(STDERR, "ERROR: git diff failed for '{$range}': " . implode(' ', $out) . "\n");
            exit(1);
        }
        foreach ($out as $line) {
            $p = ltrim(str_replace('\\', '/', trim($line)), '/');
            if ($p !== '') {
                $files[] = $p;
            }
        }
    }
    return array_values(array_unique($files));
}
