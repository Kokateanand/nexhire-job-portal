<?php
/**
 * NexHire Task F5 Verification Harness:
 *  - F5-1: Audits nexhire_deploy.zip & hostinger_live/ for forbidden files,
 *          uploads/sessions/backups/logs cleanliness, SQL install dumps, secrets,
 *          ZIP vs hostinger_live/ parity, file counts, byte sizes, and php -l across every PHP file.
 *  - F5-3 (Part 2): Extracts nexhire_deploy.zip into an isolated empty second site in sys_get_temp_dir()
 *          with a 0-table empty MySQL database and rehearses full encrypted backup + restore
 *          without touching real .env, nexhire_db, or real user data.
 *
 * Output: test-results/f5-package-and-rehearsal.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$isRestoreChild = false;
$childRoot = '';
$childDb = '';
$childBackupFile = '';
foreach ($argv ?? [] as $arg) {
    if ($arg === '--restore-child') {
        $isRestoreChild = true;
    } elseif (str_starts_with($arg, '--root=')) {
        $childRoot = substr($arg, 7);
    } elseif (str_starts_with($arg, '--db=')) {
        $childDb = substr($arg, 5);
    } elseif (str_starts_with($arg, '--backup=')) {
        $childBackupFile = substr($arg, 9);
    }
}

if ($isRestoreChild) {
    if ($childRoot === '' || !is_dir($childRoot) || !preg_match('/^nexhire_f5_site2_[a-f0-9]+$/', $childDb) || $childBackupFile === '') {
        fwrite(STDERR, "Invalid --restore-child arguments\n");
        exit(2);
    }
    define('NEXHIRE_TEST_MODE', true);
    define('TESTING', true);
    define('ROOT_PATH', str_replace('\\', '/', $childRoot));
    define('APP_PATH', ROOT_PATH . '/app');
    define('VIEWS_PATH', APP_PATH . '/Views');
    define('PUBLIC_PATH', ROOT_PATH . '/public');
    define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');

    require_once ROOT_PATH . '/app/Core/Env.php';
    \App\Core\Env::load(ROOT_PATH, true);
    \App\Core\Env::set('APP_ENV', 'testing');
    \App\Core\Env::set('DB_TEST_NAME', $childDb);
    \App\Core\Env::set('DB_NAME', $childDb);
    if (getenv('F5_TEST_APP_KEY') !== false) {
        \App\Core\Env::set('APP_KEY', (string)getenv('F5_TEST_APP_KEY'));
    }

    require_once ROOT_PATH . '/app/Config/constants.php';
    require_once ROOT_PATH . '/app/Config/database.php';
    require_once ROOT_PATH . '/app/Core/helpers.php';
    require_once ROOT_PATH . '/app/Core/Cache.php';
    require_once ROOT_PATH . '/app/Core/BackupManager.php';

    $db = getDB();
    $tablesBefore = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
    $res = BackupManager::restore($childBackupFile, 'replace', ['skip_auto_migrations' => true]);
    $db = getDB();
    $tablesAfter = $db->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

    $keyTables = ['users', 'companies', 'jobs', 'job_applications', 'job_categories', 'site_settings', 'menus', 'migration_history'];
    $counts = [];
    foreach ($keyTables as $kt) {
        $counts[$kt] = (int)$db->query("SELECT COUNT(*) FROM `{$kt}`")->fetchColumn();
    }

    echo json_encode([
        'success' => !empty($res['success']),
        'error' => $res['error'] ?? null,
        'tables_before' => count($tablesBefore),
        'tables_after' => count($tablesAfter),
        'counts' => $counts,
    ]) . "\n";
    exit(!empty($res['success']) ? 0 : 1);
}

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
define('TESTING', true);

$root = str_replace('\\', '/', dirname(__DIR__, 2));
$resultsDir = $root . '/test-results';
if (!is_dir($resultsDir)) {
    mkdir($resultsDir, 0777, true);
}

$passed = 0;
$failed = 0;
$report = [
    'generated_at' => date('c'),
    'package_audit' => [],
    'empty_site_restore' => [],
];

function f5Assert(string $label, bool $cond, string $detail = ''): void {
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  [PASS] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    } else {
        $failed++;
        echo "  [FAIL] {$label}" . ($detail !== '' ? " :: {$detail}" : '') . "\n";
    }
}

function f5RmTree(string $dir): void {
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $item) {
        $p = $item->getPathname();
        if (is_file($p) || is_link($p)) {
            @chmod($p, 0666);
            @unlink($p);
        } else {
            @rmdir($p);
        }
    }
    @rmdir($dir);
}

echo "========================================================================\n";
echo " NexHire Task F5: Package Audit (F5-1) & Empty-Site Restore (F5-3)\n";
echo "========================================================================\n\n";

// -------------------------------------------------------------------------
// PART 1: F5-1 Package Audit (nexhire_deploy.zip & hostinger_live/)
// -------------------------------------------------------------------------
echo "--- F5-1: Inspecting nexhire_deploy.zip & hostinger_live/ ---\n";
$zipPath = $root . '/nexhire_deploy.zip';
$liveDir = $root . '/hostinger_live';

$zip = new ZipArchive();
$zipOpened = is_file($zipPath) && $zip->open($zipPath) === true;
$zipFiles = [];
if ($zipOpened) {
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', $zip->getNameIndex($i));
        if (!str_ends_with($name, '/')) {
            $zipFiles[] = $name;
        }
    }
    $zip->close();
}
sort($zipFiles);

$liveFiles = [];
$liveTotalBytes = 0;
$topFolderCounts = [];
if (is_dir($liveDir)) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($liveDir, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($it as $item) {
        if ($item->isFile()) {
            $rel = ltrim(substr(str_replace('\\', '/', $item->getPathname()), strlen($liveDir)), '/');
            $liveFiles[] = $rel;
            $sz = (int)$item->getSize();
            $liveTotalBytes += $sz;
            $top = str_contains($rel, '/') ? explode('/', $rel, 2)[0] . '/' : '(root files)';
            $topFolderCounts[$top] = ($topFolderCounts[$top] ?? 0) + 1;
        }
    }
}
sort($liveFiles);
ksort($topFolderCounts);

$zipBytes = is_file($zipPath) ? (int)filesize($zipPath) : 0;
f5Assert('nexhire_deploy.zip opens cleanly', $zipOpened && $zipBytes > 0, sprintf('%d bytes (%.2f MB), files=%d', $zipBytes, $zipBytes / 1048576, count($zipFiles)));
f5Assert('hostinger_live/ matches nexhire_deploy.zip file inventory identically', $zipFiles === $liveFiles && count($liveFiles) > 0, sprintf('live_files=%d, total=%.2f MB', count($liveFiles), $liveTotalBytes / 1048576));

$violations = [
    'env_files' => [],
    'markdown_files' => [],
    'ai_and_test_paths' => [],
    'sql_outside_migrations' => [],
    'user_uploads' => [],
    'session_files' => [],
    'backup_files' => [],
    'log_files' => [],
];
$migrationsSqlCount = 0;

foreach ($zipFiles as $rel) {
    $lower = strtolower($rel);
    $base = basename($lower);

    if ($base === '.env' || (str_starts_with($base, '.env.') && $base !== '.env.example') || $base === 'hostinger_env.env') {
        $violations['env_files'][] = $rel;
    }
    if (str_ends_with($lower, '.md') || str_ends_with($lower, '.markdown')) {
        $violations['markdown_files'][] = $rel;
    }
    if (preg_match('#^(?:\.agents|\.gemini|\.claude|\.cursor|\.codex|\.windsurf|\.copilot|\.aider|tests|qa-report|docs|scratch|scripts|node_modules|playwright-report|test-results|\.keys|hostinger_database)(/|$)#i', $rel)
        || in_array($base, ['phpunit.xml', 'phpstan.neon', 'run_all_tests.php', 'build_hostinger_zip.php', 'package.json', 'package-lock.json'], true)
        || str_starts_with($base, 'playwright')) {
        $violations['ai_and_test_paths'][] = $rel;
    }
    if (str_ends_with($lower, '.sql')) {
        if (str_starts_with($lower, 'database/migrations/')) {
            $migrationsSqlCount++;
        } else {
            $violations['sql_outside_migrations'][] = $rel;
        }
    }
    if (str_starts_with($lower, 'public/uploads/') && $base !== '.htaccess') {
        $violations['user_uploads'][] = $rel;
    }
    if (str_starts_with($lower, 'writable/session/') && !in_array($base, ['.htaccess', 'index.html'], true)) {
        $violations['session_files'][] = $rel;
    }
    if (str_starts_with($lower, 'writable/backups/') && !in_array($base, ['.htaccess', 'index.html'], true)) {
        $violations['backup_files'][] = $rel;
    }
    if (str_starts_with($lower, 'writable/logs/') && !in_array($base, ['.htaccess', 'index.html'], true)) {
        $violations['log_files'][] = $rel;
    }
}

foreach ($violations as $cat => $items) {
    f5Assert("Zero {$cat} in package", count($items) === 0, 'count=' . count($items) . (count($items) > 0 ? ' sample=' . implode(',', array_slice($items, 0, 3)) : ''));
}

// Secret scan across all text/code files in hostinger_live/ (never print matched values)
$secretPatterns = [
    'google_api_key' => '/AIza[0-9A-Za-z_-]{35}/',
    'stripe_live_key' => '/\b(?:sk_live|rk_live|pk_live)_[0-9A-Za-z]{12,}/',
    'razorpay_live_key' => '/\brzp_live_[0-9A-Za-z]{10,}/',
    'stripe_webhook_secret' => '/\bwhsec_[0-9A-Za-z]{20,}/',
    'private_key_pem_with_body' => '/-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----[\r\n]+[A-Za-z0-9+\/=]{20,}/',
    'hardcoded_live_secret_assign' => '/^(?!\s*#)(?:DB_PASS|MAIL_PASSWORD|RAZORPAY_KEY_SECRET|STRIPE_SECRET_KEY|PHONEPE_SALT_KEY|GEMINI_API_KEY|APP_KEY|JWT_SECRET)=(?!your_|change_this_|test_|placeholder)[A-Za-z0-9+\/_=-]{16,}$/m',
];
$secretHits = [];
$textExts = ['php', 'js', 'css', 'html', 'htm', 'json', 'xml', 'txt', 'sql', 'ini', 'htaccess', 'example', 'dist', 'webmanifest'];
foreach ($liveFiles as $rel) {
    if ($rel === '.env.example') {
        continue;
    }
    $full = $liveDir . '/' . $rel;
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $base = basename($rel);
    if (!in_array($ext, $textExts, true) && !str_starts_with($base, '.htaccess') && !str_starts_with($base, '.user') && !str_starts_with($base, '.env')) {
        continue;
    }
    $content = @file_get_contents($full);
    if (!is_string($content) || $content === '') {
        continue;
    }
    foreach ($secretPatterns as $rule => $rx) {
        if (preg_match($rx, $content)) {
            $secretHits[] = "{$rel} ({$rule})";
        }
    }
}
f5Assert('Zero embedded live secrets or private keys across hostinger_live/', count($secretHits) === 0, 'hits=' . count($secretHits));

// php -l on EVERY PHP file inside hostinger_live/
$phpFiles = array_values(array_filter($liveFiles, static fn (string $rel): bool => str_ends_with(strtolower($rel), '.php')));
$lintFailures = [];
foreach ($phpFiles as $rel) {
    $out = [];
    $rc = 0;
    exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($liveDir . '/' . $rel) . ' 2>&1', $out, $rc);
    if ($rc !== 0) {
        $lintFailures[] = $rel . ': ' . implode(' ', $out);
    }
}
f5Assert('php -l passes on every PHP file inside hostinger_live/', count($lintFailures) === 0, 'checked=' . count($phpFiles) . ' failed=' . count($lintFailures));

$report['package_audit'] = [
    'zip_path' => 'nexhire_deploy.zip',
    'zip_bytes' => $zipBytes,
    'zip_mb' => round($zipBytes / 1048576, 2),
    'zip_files_count' => count($zipFiles),
    'hostinger_live_files_count' => count($liveFiles),
    'hostinger_live_bytes' => $liveTotalBytes,
    'hostinger_live_mb' => round($liveTotalBytes / 1048576, 2),
    'top_folder_counts' => $topFolderCounts,
    'migrations_sql_count' => $migrationsSqlCount,
    'violations_counts' => array_map('count', $violations),
    'secret_hits' => $secretHits,
    'php_files_linted' => count($phpFiles),
    'php_lint_failed' => count($lintFailures),
];

// -------------------------------------------------------------------------
// PART 2: F5-3 Empty Second Site Full Backup & Restore Rehearsal
// -------------------------------------------------------------------------
echo "\n--- F5-3: Rehearsing Full Backup -> Restore on Extracted Empty 2nd Site ---\n";
$uid = bin2hex(random_bytes(4));
$tempBase = str_replace('\\', '/', (realpath(sys_get_temp_dir()) ?: sys_get_temp_dir()));
$site1Root = $tempBase . '/nh_f5_site1_' . $uid;
$site2Root = $tempBase . '/nh_f5_site2_' . $uid;
$site1Db = 'nexhire_f5_site1_' . $uid;
$site2Db = 'nexhire_f5_site2_' . $uid;
$testAppKey = bin2hex(random_bytes(32));

require_once $root . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
$srvHost = getenv('DB_HOST') ?: '127.0.0.1';
$srvPort = getenv('DB_PORT') ?: '3306';
$srvUser = getenv('DB_USER') ?: 'root';
$srvPass = getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '';
$srvPortSql = ($srvPort !== '' && $srvPort !== '3306' && $srvHost !== 'localhost') ? ";port={$srvPort}" : '';
$srvPdo = new PDO("mysql:host={$srvHost}{$srvPortSql};charset=utf8mb4", $srvUser, $srvPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

try {
    // Extract nexhire_deploy.zip into TWO isolated sandbox sites (Site 1 seeded, Site 2 completely empty)
    $extractZip = new ZipArchive();
    $extractZip->open($zipPath);
    $extractZip->extractTo($site1Root);
    $extractZip->extractTo($site2Root);
    $extractZip->close();

    $srvPdo->exec("DROP DATABASE IF EXISTS `{$site1Db}`");
    $srvPdo->exec("DROP DATABASE IF EXISTS `{$site2Db}`");
    $srvPdo->exec("CREATE DATABASE `{$site1Db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $srvPdo->exec("CREATE DATABASE `{$site2Db}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

    // Seed Site 1 DB using Site 1 extracted install_schema.php + seed fixtures + marker private upload
    putenv('APP_ENV=testing');
    putenv("DB_TEST_NAME={$site1Db}");
    putenv("DB_NAME={$site1Db}");
    putenv('NEXHIRE_SKIP_AUTO_SCHEMA=1');
    putenv("F5_TEST_APP_KEY={$testAppKey}");
    $_ENV['APP_ENV'] = 'testing';
    $_ENV['DB_TEST_NAME'] = $site1Db;
    $_ENV['DB_NAME'] = $site1Db;
    $_ENV['NEXHIRE_SKIP_AUTO_SCHEMA'] = '1';
    $_ENV['APP_KEY'] = $testAppKey;

    require_once $site1Root . '/app/Services/InstallerService.php';
    $site1Pdo = new PDO(
        'mysql:host=' . (getenv('DB_HOST') ?: '127.0.0.1') . ';port=' . (getenv('DB_PORT') ?: '3306') . ";dbname={$site1Db};charset=utf8mb4",
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $installSite1 = \App\Services\InstallerService::runSetup([
        'site_name' => 'NexHire F5 Site1',
        'app_url' => 'http://127.0.0.1:8097',
        'app_env' => 'local',
        'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
        'db_port' => getenv('DB_PORT') ?: '3306',
        'db_name' => $site1Db,
        'db_user' => getenv('DB_USER') ?: 'root',
        'db_pass' => getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : '',
        'admin_name' => 'F5 Rehearsal Admin',
        'admin_email' => "f5_admin_{$uid}@example.test",
        'admin_password' => 'StrongF5Admin#2026!',
        'admin_password_confirm' => 'StrongF5Admin#2026!',
        'write_env' => true,
        'app_key' => $testAppKey,
    ], null, $site1Root, $site1Pdo);
    f5Assert('Site 1 empty DB installed cleanly from nexhire_deploy.zip', !empty($installSite1['success']) && ((int)($installSite1['tables_created'] ?? 0)) >= 120, 'tables=' . ($installSite1['tables_created'] ?? 0) . ' err=' . ($installSite1['error'] ?? ''));

    // Create marker files in Site 1 public & private uploads and encrypted backup in Site 1 via inline child execution or BackupManager
    if (!is_dir($site1Root . '/writable/uploads/resumes')) mkdir($site1Root . '/writable/uploads/resumes', 0755, true);
    if (!is_dir($site1Root . '/public/uploads/avatars')) mkdir($site1Root . '/public/uploads/avatars', 0755, true);
    file_put_contents($site1Root . '/writable/uploads/resumes/f5_marker_' . $uid . '.pdf', "%PDF-1.4\nF5_EMPTY_SITE_RESTORE_{$uid}\n");
    file_put_contents($site1Root . '/public/uploads/avatars/f5_avatar_' . $uid . '.webp', "WEBP_F5_{$uid}");

    $site1KeyTables = ['users', 'companies', 'jobs', 'job_applications', 'job_categories', 'site_settings', 'menus', 'migration_history'];
    $site1Counts = [];
    foreach ($site1KeyTables as $kt) {
        $site1Counts[$kt] = (int)$site1Pdo->query("SELECT COUNT(*) FROM `{$kt}`")->fetchColumn();
    }
    $site1TablesCount = count($site1Pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN));

    // Create backup inside Site 1 using Site 1 BackupManager in isolated subprocess
    $site1BackupScript = $site1Root . '/writable/make_bk.php';
    file_put_contents($site1BackupScript, '<?php
define("NEXHIRE_TEST_MODE", true); define("TESTING", true);
define("ROOT_PATH", str_replace("\\\\", "/", dirname(__DIR__)));
define("APP_PATH", ROOT_PATH . "/app"); define("VIEWS_PATH", APP_PATH . "/Views");
define("PUBLIC_PATH", ROOT_PATH . "/public"); define("UPLOAD_PATH", PUBLIC_PATH . "/uploads");
require_once ROOT_PATH . "/app/Core/Env.php"; \App\Core\Env::load(ROOT_PATH, true);
\App\Core\Env::set("APP_ENV", "testing");
\App\Core\Env::set("DB_TEST_NAME", ' . var_export($site1Db, true) . ');
\App\Core\Env::set("DB_NAME", ' . var_export($site1Db, true) . ');
\App\Core\Env::set("APP_KEY", (string)getenv("F5_TEST_APP_KEY"));
require_once ROOT_PATH . "/app/Config/constants.php";
require_once ROOT_PATH . "/app/Config/database.php";
require_once ROOT_PATH . "/app/Core/helpers.php";
require_once ROOT_PATH . "/app/Core/Cache.php";
require_once ROOT_PATH . "/app/Core/BackupManager.php";
$res = BackupManager::createBackup(' . var_export("f5_site1_{$uid}", true) . ', "full", false, ["encrypt" => true, "upload_remote" => false]);
echo json_encode(["success" => !empty($res["success"]), "file" => $res["file"] ?? "", "sha" => $res["sha256"] ?? "", "err" => $res["error"] ?? ""]);
');
    $bkOut = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($site1BackupScript) . ' 2>&1') ?: '';
    $bkJson = json_decode(trim($bkOut), true);
    $bkFile = (string)($bkJson['file'] ?? '');
    f5Assert('Site 1 encrypted full backup (DB + public + private files) created', !empty($bkJson['success']) && $bkFile !== '', $bkOut);

    // Copy encrypted backup + .sha256 into Site 2's writable/backups/ (where Site 2 has 0 tables & 0 uploads)
    if (!is_dir($site2Root . '/writable/backups')) mkdir($site2Root . '/writable/backups', 0755, true);
    copy($site1Root . '/writable/backups/' . $bkFile, $site2Root . '/writable/backups/' . $bkFile);
    if (is_file($site1Root . '/writable/backups/' . $bkFile . '.sha256')) {
        copy($site1Root . '/writable/backups/' . $bkFile . '.sha256', $site2Root . '/writable/backups/' . $bkFile . '.sha256');
    }

    // Write minimal .env in Site 2 pointing strictly to empty site2Db with same APP_KEY
    file_put_contents($site2Root . '/.env', implode("\n", [
        'APP_ENV=testing',
        'APP_URL=http://127.0.0.1:8098',
        'APP_KEY=' . $testAppKey,
        'DB_HOST=' . (getenv('DB_HOST') ?: '127.0.0.1'),
        'DB_PORT=' . (getenv('DB_PORT') ?: '3306'),
        'DB_NAME=' . $site2Db,
        'DB_USER=' . (getenv('DB_USER') ?: 'root'),
        'DB_PASS=' . (getenv('DB_PASS') !== false ? (string)getenv('DB_PASS') : ''),
    ]) . "\n");

    $restoreCmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__)
        . ' --restore-child'
        . ' --root=' . escapeshellarg($site2Root)
        . ' --db=' . escapeshellarg($site2Db)
        . ' --backup=' . escapeshellarg($bkFile);
    $restoreOut = shell_exec($restoreCmd . ' 2>&1') ?: '';
    $restoreJson = null;
    foreach (array_reverse(preg_split('/\R/', trim($restoreOut)) ?: []) as $rLine) {
        $cand = json_decode(trim($rLine), true);
        if (is_array($cand) && array_key_exists('success', $cand)) {
            $restoreJson = $cand;
            break;
        }
    }

    f5Assert(
        'Empty 2nd site started at 0 tables and restored full encrypted backup cleanly',
        !empty($restoreJson['success'])
            && ($restoreJson['tables_before'] ?? -1) === 0
            && ($restoreJson['tables_after'] ?? 0) === $site1TablesCount,
        'before=' . ($restoreJson['tables_before'] ?? '?') . ' after=' . ($restoreJson['tables_after'] ?? '?') . ' expected=' . $site1TablesCount . ' out=' . substr(preg_replace('/\s+/', ' ', $restoreOut), 0, 350)
    );
    f5Assert(
        'Restored 2nd empty site row counts match Site 1 across key tables',
        ($restoreJson['counts'] ?? []) === $site1Counts,
        'site1=' . json_encode($site1Counts) . ' site2=' . json_encode($restoreJson['counts'] ?? [])
    );
    $privOk = @file_get_contents($site2Root . '/writable/uploads/resumes/f5_marker_' . $uid . '.pdf') === "%PDF-1.4\nF5_EMPTY_SITE_RESTORE_{$uid}\n";
    $pubOk = @file_get_contents($site2Root . '/public/uploads/avatars/f5_avatar_' . $uid . '.webp') === "WEBP_F5_{$uid}";
    f5Assert('Restored 2nd empty site restored both private resume & public avatar uploads identically', $privOk && $pubOk);

    $report['empty_site_restore'] = [
        'site1_tables' => $site1TablesCount,
        'site1_counts' => $site1Counts,
        'site2_tables_before' => $restoreJson['tables_before'] ?? null,
        'site2_tables_after' => $restoreJson['tables_after'] ?? null,
        'site2_counts' => $restoreJson['counts'] ?? null,
        'private_file_restored' => $privOk,
        'public_file_restored' => $pubOk,
    ];
} finally {
    try {
        $srvPdo->exec("DROP DATABASE IF EXISTS `{$site1Db}`");
        $srvPdo->exec("DROP DATABASE IF EXISTS `{$site2Db}`");
    } catch (Throwable) {}
    f5RmTree($site1Root);
    f5RmTree($site2Root);
}

$report['summary'] = ['passed' => $passed, 'failed' => $failed];
file_put_contents($resultsDir . '/f5-package-and-rehearsal.json', json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

echo "\nSUMMARY: passed={$passed} failed={$failed}\n";
exit($failed > 0 ? 1 : 0);
