<?php
/**
 * NexHire - Hostinger Production Deployment Packager
 *
 * Generates `nexhire_deploy.zip` and synchronizes `hostinger_live/` so it is
 * the exact extracted output of `build_hostinger_zip.php`.
 *
 * Usage:
 *   php build_hostinger_zip.php            Build zip + sync hostinger_live/ + verify
 *   php build_hostinger_zip.php --no-sync  Build zip + verify (skip hostinger_live/ sync)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    die("This script can only be run from the command line.\n");
}

if (!extension_loaded('zip')) {
    fwrite(STDERR, "ERROR: PHP zip extension is required.\n");
    exit(1);
}

$args = $argv ?? [];
$syncHostingerLive = !in_array('--no-sync', $args, true);

$root = str_replace('\\', '/', __DIR__);
$zipFile = $root . '/nexhire_deploy.zip';
$hostingerLiveDir = $root . '/hostinger_live';

function buildHostingerQuietCall(callable $fn, ?string &$errMsg = null): mixed {
    $errMsg = null;
    set_error_handler(static function (int $severity, string $message) use (&$errMsg): bool {
        $errMsg = $message;
        return true;
    });
    try {
        return $fn();
    } finally {
        restore_error_handler();
    }
}

if (file_exists($zipFile)) {
    $unlinkErr = null;
    if (!buildHostingerQuietCall(static fn (): bool => unlink($zipFile), $unlinkErr)) {
        fwrite(STDERR, "WARNING: Could not remove previous archive '{$zipFile}': " . ($unlinkErr ?? 'unlink failed') . "\n");
    }
}

echo "========================================================\n";
echo "   Building NexHire Hostinger Deployment Package        \n";
echo "========================================================\n";

$excludeDirs = [
    '/.git',
    '/.agents',
    '/.github',
    '/.vscode',
    '/.idea',
    '/.gemini',
    '/.claude',
    '/.cursor',
    '/.codex',
    '/.windsurf',
    '/.copilot',
    '/.aider',
    '/scratch',
    '/qa-report',
    '/tests',
    '/docs',
    '/storage',
    '/node_modules',
    '/writable',
    '/writable/logs',
    '/writable/backups',
    '/public/screenshots',
    '/public/uploads',
    '/public/uploads/resumes',
    '/public/uploads/avatars',
    '/public/uploads/company_logos',
    '/public/uploads/kyc_documents',
    '/hostinger_live',
    '/database/archive',
    '/version',
    '/vertion',
    '/production_release',
    '/playwright-report',
    '/test-results',
    '/.keys',
    '/scripts',
    '/update_packages',
    '/hostinger_database',
    '/database/seeds',
    '/vendor',
];

$excludeFiles = [
    '.env',
    '.env.testing',
    '.env.backup',
    '.env.local',
    '.env.production',
    '.env.staging',
    '.env.dev',
    '.gitleaks.toml',
    'hostinger_env.env',
    'credentials.json',
    'service-account.json',
    'nexhire_deploy.zip',
    'build_hostinger_zip.php',
    'package-lock.json',
    'package.json',
    'playwright.config.ts',
    'run_scraper_loop.bat',
    '.cursorrules',
    '.cursorignore',
    'AGENTS.md',
    'CLAUDE.md',
    'GEMINI.md',
    'HOSTINGER_GUIDE.md',
    'run_all_tests.php',
    'seed_test_data.php',
    'phpunit.xml',
    'phpstan.neon',
    'process_bulk_imports.php',
    'scrapers_bulk_template.csv',
    'supabase_postgresql_rls_policies.sql',
    'AUDIT_REPORT.md',
    'DEPLOYMENT_CHECKLIST.md',
    'FEATURE_AUDIT.md',
    'FIX_LOG.md',
    'README.md',
    'SEO_REPORT.md',
    'SETUP_CAPTCHA.md',
    'SITE_AUDIT.md',
    'UI_FIX_REPORT.md',
    'LAUNCH-GUIDE.md',
    'schema.sql',
    'hostinger_ready_database.sql',
    'install.sql',
    'database.sql',
    'dump.sql',
];

$excludeExtensions = [
    'md', 'markdown', 'log', 'tmp', 'old', 'zip', 'bak', 'backup', 'map',
    'dump', 'tar', 'gz', '7z', 'rar', 'swp', 'orig', 'save',
    'sh', 'bat', 'cmd', 'ps1', 'ts', 'neon', 'sqlite', 'db',
    'pem', 'key', 'cert', 'secret',
];

$cleanupDirs = [];

try {
    $vendorStage = prepareProductionVendorDir($root);
    if (!empty($vendorStage['cleanupDir'])) {
        $cleanupDirs[] = $vendorStage['cleanupDir'];
    }
    $vendorSourceDir = $vendorStage['vendorDir'];

    $zip = new ZipArchive();
    if ($zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Cannot create zip file at {$zipFile}");
    }

    try {
        // 1. Package ONLY strict-allowlisted project root files and source directories
        //    Allowed: app/, public/ (excl. uploads), database/migrations/ (+ .htaccess guard), bin/, cron_*.php,
        //    .htaccess, .user.ini, composer.json, composer.lock, version_metadata.json, .env.example, .gitignore
        $allowedRootFiles = [
            '.htaccess',
            '.user.ini',
            'composer.json',
            'composer.lock',
            'version_metadata.json',
            '.env.example',
            '.gitignore',
        ];
        foreach (scandir($root) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $entryFull = $root . '/' . $entry;
            if (!is_file($entryFull) || is_link($entryFull)) {
                continue;
            }
            $isAllowedRoot = in_array($entry, $allowedRootFiles, true)
                || preg_match('/^cron_[a-z0-9_]+\.php$/i', $entry) === 1;
            if (!$isAllowedRoot) {
                continue;
            }
            if (!shouldExcludePath($entry, $excludeDirs, $excludeFiles, $excludeExtensions)) {
                $zip->addFile($entryFull, $entry);
            }
        }

        $allowedTreeDirs = [
            'app',
            'public',
            'database/migrations',
            'bin',
        ];
        foreach ($allowedTreeDirs as $subRoot) {
            $subFullRoot = $root . '/' . $subRoot;
            if (!is_dir($subFullRoot)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($subFullRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isLink() || $item->isDir()) {
                    continue;
                }
                $fullPath = str_replace('\\', '/', $item->getPathname());
                $relPath = ltrim(substr($fullPath, strlen($root)), '/');

                if (shouldExcludePath($relPath, $excludeDirs, $excludeFiles, $excludeExtensions)) {
                    continue;
                }

                if ($item->isFile()) {
                    $zip->addFile($fullPath, $relPath);
                }
            }
        }

        // Preserve root database/.htaccess security guard (deny direct HTTP access to database/)
        $dbHtaccess = $root . '/database/.htaccess';
        $zip->addFromString(
            'database/.htaccess',
            is_file($dbHtaccess) ? (string)file_get_contents($dbHtaccess) : "Require all denied\n"
        );

        // 2. Package production-only (--no-dev) vendor files without *.md, tmp-*.zip, or dev/test files
        if (!is_dir($vendorSourceDir)) {
            throw new RuntimeException("Missing vendor directory at {$vendorSourceDir}");
        }
        $vendorExcludeDirs = ['/.git', '/.github', '/.vscode', '/.idea'];
        $vendorIter = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($vendorSourceDir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($vendorIter as $vItem) {
            if ($vItem->isLink() || $vItem->isDir()) {
                continue;
            }
            $vFull = str_replace('\\', '/', $vItem->getPathname());
            $relSub = ltrim(substr($vFull, strlen($vendorSourceDir)), '/');
            $relPath = 'vendor/' . $relSub;

            if (shouldExcludePath($relPath, $vendorExcludeDirs, $excludeFiles, $excludeExtensions)) {
                continue;
            }

            if ($vItem->isFile()) {
                $zip->addFile($vFull, $relPath);
            }
        }

        // 3. Create clean public/uploads directories keeping ONLY .htaccess guards (zero uploaded or sample files)
        $denyHtaccess = "Require all denied\nOptions -Indexes -ExecCGI\n";
        $publicUploadDirs = [
            'public/uploads',
            'public/uploads/ads',
            'public/uploads/avatars',
            'public/uploads/blogs',
            'public/uploads/company_logos',
            'public/uploads/documents',
            'public/uploads/kyc_documents',
            'public/uploads/resumes',
            'public/uploads/images',
        ];
        foreach ($publicUploadDirs as $uDir) {
            $zip->addEmptyDir($uDir);
        }

        $uploadHtaccessTargets = [
            'public/uploads/.htaccess',
            'public/uploads/documents/.htaccess',
            'public/uploads/kyc_documents/.htaccess',
            'public/uploads/resumes/.htaccess',
        ];
        foreach ($uploadHtaccessTargets as $htRel) {
            $htSrc = $root . '/' . $htRel;
            $content = is_file($htSrc) ? (string)file_get_contents($htSrc) : $denyHtaccess;
            $zip->addFromString($htRel, $content !== '' ? $content : $denyHtaccess);
        }

        // Preserve any additional custom .htaccess guards inside public/uploads/** without copying non-.htaccess files
        $uploadsDiskRoot = $root . '/public/uploads';
        if (is_dir($uploadsDiskRoot)) {
            $upIter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($uploadsDiskRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($upIter as $uFile) {
                if (!$uFile->isFile() || $uFile->getFilename() !== '.htaccess') {
                    continue;
                }
                $uFull = str_replace('\\', '/', $uFile->getPathname());
                $uRel = ltrim(substr($uFull, strlen($root)), '/');
                if (!in_array($uRel, $uploadHtaccessTargets, true)) {
                    $zip->addFile($uFull, $uRel);
                }
            }
        }

        // 4. Create empty writable directories with .htaccess & index.html guards
        $writableDirs = [
            'writable',
            'writable/logs',
            'writable/cache',
            'writable/cache/pages',
            'writable/backups',
            'writable/imports',
            'writable/rate_limits',
            'writable/session',
            'writable/jwt_blacklist',
            'writable/updates',
            'writable/updates/staging',
            'writable/updates/rollbacks',
            'writable/uploads',
            'writable/uploads/documents',
            'writable/uploads/kyc',
            'writable/uploads/resumes',
            'writable/uploads/screenshots',
        ];
        $guardHtml = '<!DOCTYPE html><html><head><title>403 Forbidden</title></head><body><h1>Directory access is forbidden.</h1></body></html>';
        foreach ($writableDirs as $wDir) {
            $zip->addEmptyDir($wDir);
            $zip->addFromString($wDir . '/index.html', $guardHtml);
            $zip->addFromString($wDir . '/.htaccess', $denyHtaccess);
        }

        $zip->close();
    } catch (Throwable $e) {
        buildHostingerQuietCall(static fn (): bool => $zip->close(), $_);
        throw $e;
    }

    // 5. Inspect packaged zip and verify zero forbidden entries
    $zipStats = inspectAndAuditZip($zipFile);

    // 6. Sync hostinger_live/ directly from nexhire_deploy.zip so both match byte-for-byte
    if ($syncHostingerLive) {
        syncHostingerLiveFromZip($zipFile, $hostingerLiveDir);
        verifyZipMatchesHostingerLive($zipFile, $hostingerLiveDir);
    }

    $sizeMb = round(filesize($zipFile) / (1024 * 1024), 2);
    echo "SUCCESS: Created nexhire_deploy.zip ({$sizeMb} MB)\n";
    echo "Total files packaged: {$zipStats['totalFiles']}\n\n";

    echo "Top-Level Folders and File Counts:\n";
    echo "--------------------------------------------------------\n";
    foreach ($zipStats['topCounts'] as $label => $count) {
        printf("  %-24s %5d files\n", $label, $count);
    }
    echo "--------------------------------------------------------\n";
    echo "Forbidden-File Audit (ZIP): PASSED (0 violations across {$zipStats['totalFiles']} files)\n";
    if ($syncHostingerLive) {
        echo "hostinger_live/ Sync & Parity: PASSED (exact extracted match)\n";
    }
    echo "========================================================\n";
} finally {
    foreach ($cleanupDirs as $dir) {
        removeDirectoryRecursive($dir);
    }
}

/**
 * Determine whether a repository-relative path must be excluded from production packaging.
 */
function shouldExcludePath(string $relPath, array $excludeDirs, array $excludeFiles, array $excludeExtensions): bool {
    $relPath = ltrim(str_replace('\\', '/', $relPath), '/');
    if ($relPath === '') {
        return true;
    }

    // Never package symlinked entries or files matching excluded directories
    foreach ($excludeDirs as $exDir) {
        $cleanEx = ltrim(str_replace('\\', '/', $exDir), '/');
        if ($relPath === $cleanEx || str_starts_with($relPath, $cleanEx . '/')) {
            return true;
        }
    }

    // Explicitly exclude public/uploads files except handled separately (.htaccess guards only)
    if ($relPath === 'public/uploads' || str_starts_with($relPath, 'public/uploads/')) {
        return true;
    }

    // Explicitly exclude static SEO files under public/ and public/.well-known/ plus local IndexNow key files
    if (
        preg_match('#^public/(?:\.well-known/)?(robots\.txt|sitemap(?:-[a-z0-9-]+)?\.xml|llms\.txt)$#i', $relPath) === 1
        || preg_match('#^public/[0-9a-f]{32}\.txt$#i', $relPath) === 1
    ) {
        return true;
    }

    // Explicitly exclude cron/seo_audit.php
    if (strtolower($relPath) === 'cron/seo_audit.php') {
        return true;
    }

    // Explicitly exclude Composer temp files, dev tools, docs/tests subdirs, and vendor/**/*.md
    if (str_starts_with($relPath, 'vendor/')) {
        if (
            $relPath === 'vendor/bin'
            || str_starts_with($relPath, 'vendor/bin/')
            || preg_match('#^vendor/composer/tmp-#i', $relPath) === 1
            || preg_match('#^vendor/.+\.(md|markdown)$#i', $relPath) === 1
            || preg_match('#^vendor/.+/(?:\.git|\.github|\.vscode|\.idea|tests?|docs?|examples?)(?:/|$)#i', $relPath) === 1
        ) {
            return true;
        }
    }

    $baseName = basename($relPath);
    $baseLower = strtolower($baseName);

    // Exclude any .env* file except .env.example template
    if (preg_match('/^\.env(\..+)?$/i', $baseName) === 1 && $baseLower !== '.env.example') {
        return true;
    }
    if (str_ends_with($baseLower, '.env') && $baseLower !== '.env.example') {
        return true;
    }

    // Exclude AI tooling files anywhere in tree
    if (
        str_starts_with($baseLower, '.aider')
        || str_starts_with($baseLower, '.copilot')
        || str_starts_with($baseLower, '.cursor')
        || str_contains($baseLower, 'copilot-instructions')
    ) {
        return true;
    }

    // Exclude SQL install/schema/archive files (keep only runnable PHP/SQL migrations under database/migrations/)
    $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
    if ($ext === 'sql' && !str_starts_with($relPath, 'database/migrations/')) {
        return true;
    }

    if (in_array($baseName, $excludeFiles, true)) {
        return true;
    }

    if ($ext !== '' && in_array($ext, $excludeExtensions, true)) {
        return true;
    }

    return false;
}

/**
 * Prepare a clean production (--no-dev) vendor tree in temp storage when dev packages exist locally.
 *
 * @return array{vendorDir: string, cleanupDir: ?string}
 */
function prepareProductionVendorDir(string $root): array {
    $vendorDir = $root . '/vendor';
    $installedJsonPath = $vendorDir . '/composer/installed.json';
    if (!is_file($installedJsonPath)) {
        return ['vendorDir' => $vendorDir, 'cleanupDir' => null];
    }

    $installed = json_decode((string)file_get_contents($installedJsonPath), true);
    if (!is_array($installed)) {
        throw new RuntimeException("Unable to parse {$installedJsonPath}");
    }

    $devPackages = $installed['dev-package-names'] ?? [];
    if (empty($devPackages)) {
        return ['vendorDir' => $vendorDir, 'cleanupDir' => null];
    }

    $devLookup = array_flip($devPackages);
    $stageRoot = str_replace('\\', '/', sys_get_temp_dir()) . '/nexhire_prod_stage_' . getmypid() . '_' . bin2hex(random_bytes(4));
    $stageVendor = $stageRoot . '/vendor';
    $stageComposerDir = $stageVendor . '/composer';

    if (!mkdir($stageComposerDir, 0777, true) && !is_dir($stageComposerDir)) {
        throw new RuntimeException("Failed creating temporary vendor staging dir: {$stageComposerDir}");
    }

    if (is_file($root . '/composer.json')) {
        copy($root . '/composer.json', $stageRoot . '/composer.json');
    }
    if (is_file($root . '/composer.lock')) {
        copy($root . '/composer.lock', $stageRoot . '/composer.lock');
    }

    // Copy app/ so Composer optimizes production PSR-4/classmap/files autoloading identically to root
    copyDirectoryFiltered($root . '/app', $stageRoot . '/app');

    // Copy strictly production (non-dev) packages from vendor/ without requiring network access
    $prodPackages = [];
    foreach (($installed['packages'] ?? []) as $pkg) {
        $pkgName = (string)($pkg['name'] ?? '');
        if ($pkgName === '' || isset($devLookup[$pkgName])) {
            continue;
        }
        $prodPackages[] = $pkg;
        $installPath = (string)($pkg['install-path'] ?? ('../' . $pkgName));
        $relPkgDir = ltrim(preg_replace('#^\.\./+#', '', str_replace('\\', '/', $installPath)) ?? $pkgName, '/');
        $srcPkgDir = $vendorDir . '/' . $relPkgDir;
        $dstPkgDir = $stageVendor . '/' . $relPkgDir;
        if (is_dir($srcPkgDir)) {
            copyDirectoryFiltered($srcPkgDir, $dstPkgDir);
        }
    }

    $installed['packages'] = $prodPackages;
    $installed['dev'] = false;
    $installed['dev-package-names'] = [];
    file_put_contents(
        $stageComposerDir . '/installed.json',
        json_encode($installed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
    );

    if (is_file($vendorDir . '/composer/LICENSE')) {
        copy($vendorDir . '/composer/LICENSE', $stageComposerDir . '/LICENSE');
    }

    $cmd = 'composer dump-autoload --no-dev --optimize --no-interaction';
    $spec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $spec, $pipes, $stageRoot);
    if (!is_resource($proc)) {
        removeDirectoryRecursive($stageRoot);
        throw new RuntimeException("Failed invoking Composer to build production --no-dev autoloader.");
    }
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($proc);

    if ($exitCode !== 0 || !is_file($stageVendor . '/autoload.php')) {
        removeDirectoryRecursive($stageRoot);
        throw new RuntimeException("Composer --no-dev autoloader build failed (exit {$exitCode}): {$stderr} {$stdout}");
    }

    return ['vendorDir' => $stageVendor, 'cleanupDir' => $stageRoot];
}

/**
 * Recursively inspect packaged zip archive for top-level counts and forbidden artifacts.
 *
 * @return array{totalFiles: int, topCounts: array<string, int>}
 */
function inspectAndAuditZip(string $zipFile): array {
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException("Unable to reopen {$zipFile} for verification.");
    }

    $topCounts = [];
    $totalFiles = 0;
    $violations = [];
    $seenEntries = [];

    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $totalFiles++;
            $seenEntries[$name] = true;

            $slashPos = strpos($name, '/');
            $topKey = ($slashPos === false) ? '(root files)' : substr($name, 0, $slashPos) . '/';
            $topCounts[$topKey] = ($topCounts[$topKey] ?? 0) + 1;

            $reason = detectForbiddenEntry($name);
            if ($reason !== null) {
                $violations[] = "{$name} ({$reason})";
            }
        }
    } finally {
        $zip->close();
    }

    $requiredEntries = [
        'vendor/autoload.php',
        'version_metadata.json',
        'public/index.php',
        'app/Config/install_schema.php',
        '.htaccess',
        '.user.ini',
        '.env.example',
        '.gitignore',
        'composer.json',
        'composer.lock',
    ];
    foreach ($requiredEntries as $req) {
        if (!isset($seenEntries[$req])) {
            throw new RuntimeException("Required production entry missing from nexhire_deploy.zip: {$req}");
        }
    }

    if (!empty($violations)) {
        throw new RuntimeException("Forbidden entries detected inside nexhire_deploy.zip:\n - " . implode("\n - ", $violations));
    }

    ksort($topCounts, SORT_NATURAL);
    return ['totalFiles' => $totalFiles, 'topCounts' => $topCounts];
}

/**
 * Return violation reason if an archive entry violates permanent Hostinger packaging policy.
 */
function detectForbiddenEntry(string $relPath): ?string {
    $lower = strtolower($relPath);
    $base = basename($lower);

    if ($base !== '.env.example' && (preg_match('/^\.env(\.|$)/', $base) === 1 || str_ends_with($base, '.env'))) {
        return 'forbidden .env file';
    }
    if (preg_match('#^(tests|docs|qa-report|scratch|scripts|node_modules|storage|\.git|\.github|\.agents|\.gemini|\.claude|\.cursor|\.codex|\.windsurf|hostinger_live|hostinger_database|production_release|update_packages|database/archive|database/seeds|\.keys)/#', $lower) === 1) {
        return 'forbidden directory';
    }
    if (preg_match('#(^|/)(AGENTS|CLAUDE|GEMINI|HOSTINGER_GUIDE|LAUNCH-GUIDE|README|CHANGELOG|CONTRIBUTING|AUDIT_REPORT|FIX_LOG|SITE_AUDIT|SEO_REPORT|FEATURE_AUDIT|UI_FIX_REPORT|SETUP_CAPTCHA|DEPLOYMENT_CHECKLIST)\.md$#i', $relPath) === 1 || str_ends_with($lower, '.md') || str_ends_with($lower, '.markdown')) {
        return 'forbidden documentation/markdown file';
    }
    if (in_array($base, ['.cursorrules', '.cursorignore', 'phpunit.xml', 'phpstan.neon', 'package.json', 'package-lock.json', 'playwright.config.ts', 'run_all_tests.php', 'build_hostinger_zip.php', 'nexhire_deploy.zip', 'seed_test_data.php'], true) || $lower === 'bin/seed_test_data.php') {
        return 'forbidden dev/build/AI/test-seeder file';
    }
    if (
        preg_match('#^public/(?:\.well-known/)?(robots\.txt|sitemap(?:-[a-z0-9-]+)?\.xml|llms\.txt)$#', $lower) === 1
        || preg_match('#^public/[0-9a-f]{32}\.txt$#', $lower) === 1
    ) {
        return 'forbidden static SEO file';
    }
    if ($lower === 'cron/seo_audit.php') {
        return 'forbidden cron/seo_audit.php';
    }
    if (preg_match('#^vendor/composer/tmp-#', $lower) === 1 || preg_match('#^vendor/(bin|phpunit|phpstan)/#', $lower) === 1) {
        return 'forbidden vendor tmp/dev package';
    }
    if (str_starts_with($lower, 'public/uploads/') && $base !== '.htaccess') {
        return 'forbidden public/uploads non-.htaccess content';
    }
    if (str_starts_with($lower, 'writable/') && !in_array($base, ['.htaccess', 'index.html'], true)) {
        return 'forbidden writable runtime data';
    }
    if (str_ends_with($lower, '.sql') && !str_starts_with($lower, 'database/migrations/')) {
        return 'forbidden SQL install/dump file';
    }
    if (preg_match('/\.(map|log|zip|tmp|bak|backup|dump|tar|gz|7z|rar|swp|key|pem|cert|secret|sqlite|db)$/', $lower) === 1) {
        return 'forbidden archive/map/log/secret extension';
    }

    // Strict allowlist verification: reject any unexpected top-level or database/ entry
    $isRootFile = !str_contains($relPath, '/');
    if ($isRootFile) {
        $allowedRootFiles = [
            '.htaccess',
            '.user.ini',
            'composer.json',
            'composer.lock',
            'version_metadata.json',
            '.env.example',
            '.gitignore',
        ];
        if (!in_array($relPath, $allowedRootFiles, true) && preg_match('/^cron_[a-z0-9_]+\.php$/i', $relPath) !== 1) {
            return 'outside strict root allowlist';
        }
    } elseif (preg_match('#^(app|public|bin|vendor|writable)/#', $relPath) !== 1) {
        if ($relPath !== 'database/.htaccess' && !str_starts_with($relPath, 'database/migrations/')) {
            return 'outside strict folder allowlist';
        }
    }

    return null;
}

/**
 * Rebuild hostinger_live/ strictly from the generated nexhire_deploy.zip archive.
 */
function syncHostingerLiveFromZip(string $zipFile, string $hlRoot): void {
    if (is_dir($hlRoot)) {
        clearDirectoryContents($hlRoot);
    } elseif (!mkdir($hlRoot, 0777, true) && !is_dir($hlRoot)) {
        throw new RuntimeException("Unable to create {$hlRoot}");
    }

    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException("Unable to open {$zipFile} to sync hostinger_live/");
    }

    try {
        if (!$zip->extractTo($hlRoot)) {
            throw new RuntimeException("ZipArchive::extractTo({$hlRoot}) failed.");
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if (str_ends_with($name, '/')) {
                $targetDir = $hlRoot . '/' . rtrim($name, '/');
                if (!is_dir($targetDir)) {
                    mkdir($targetDir, 0777, true);
                }
            }
        }
    } finally {
        $zip->close();
    }
}

/**
 * Verify byte-size and SHA-256 parity between nexhire_deploy.zip and hostinger_live/.
 */
function verifyZipMatchesHostingerLive(string $zipFile, string $hlRoot): void {
    $zip = new ZipArchive();
    if ($zip->open($zipFile) !== true) {
        throw new RuntimeException("Unable to reopen {$zipFile} for parity check.");
    }

    $zipFiles = [];
    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $raw = $zip->getFromIndex($i);
            $zipFiles[$name] = hash('sha256', $raw === false ? '' : $raw);
        }
    } finally {
        $zip->close();
    }

    $hlFiles = [];
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($hlRoot, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iter as $item) {
        if (!$item->isFile()) {
            continue;
        }
        $full = str_replace('\\', '/', $item->getPathname());
        $rel = ltrim(substr($full, strlen($hlRoot)), '/');
        $hlFiles[$rel] = hash_file('sha256', $full) ?: '';
    }

    $missing = array_diff_key($zipFiles, $hlFiles);
    $extra = array_diff_key($hlFiles, $zipFiles);
    $drift = [];
    foreach ($zipFiles as $rel => $hash) {
        if (isset($hlFiles[$rel]) && $hlFiles[$rel] !== $hash) {
            $drift[] = $rel;
        }
    }

    if (!empty($missing) || !empty($extra) || !empty($drift)) {
        throw new RuntimeException(sprintf(
            "hostinger_live/ parity mismatch (Missing=%d, Extra=%d, Drift=%d)",
            count($missing),
            count($extra),
            count($drift)
        ));
    }
}

function copyDirectoryFiltered(string $src, string $dst): void {
    if (!is_dir($dst) && !mkdir($dst, 0777, true) && !is_dir($dst)) {
        throw new RuntimeException("Failed creating dir {$dst}");
    }
    $iter = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($src, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iter as $item) {
        $full = str_replace('\\', '/', $item->getPathname());
        $rel = ltrim(substr($full, strlen(str_replace('\\', '/', $src))), '/');
        $target = $dst . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) {
                mkdir($target, 0777, true);
            }
        } elseif ($item->isFile()) {
            $parent = dirname($target);
            if (!is_dir($parent)) {
                mkdir($parent, 0777, true);
            }
            copy($full, $target);
        }
    }
}

function clearDirectoryContents(string $dir): void {
    $items = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($items as $item) {
        $p = $item->getPathname();
        $fsErr = null;
        buildHostingerQuietCall(static fn (): bool => chmod($p, 0777), $fsErr);
        if ($item->isDir()) {
            if (!buildHostingerQuietCall(static fn (): bool => rmdir($p), $fsErr)) {
                fwrite(STDERR, "WARNING: Could not remove directory '{$p}': " . ($fsErr ?? 'rmdir failed') . "\n");
            }
        } else {
            if (!buildHostingerQuietCall(static fn (): bool => unlink($p), $fsErr)) {
                fwrite(STDERR, "WARNING: Could not remove file '{$p}': " . ($fsErr ?? 'unlink failed') . "\n");
            }
        }
    }
}

function removeDirectoryRecursive(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    clearDirectoryContents($dir);
    $rmErr = null;
    if (!buildHostingerQuietCall(static fn (): bool => rmdir($dir), $rmErr)) {
        fwrite(STDERR, "WARNING: Could not remove directory '{$dir}': " . ($rmErr ?? 'rmdir failed') . "\n");
    }
}
