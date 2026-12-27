<?php
/**
 * NexHire - Safe Isolated Test & Staging Data Seeder
 *
 * Seeds deterministic fake/sandbox fixtures for local testing and staging verification:
 *   - Admin (with 2FA configured), Approved Recruiter, Pending Recruiter, Job Seeker,
 *     plus secondary Recruiter B & Seeker B for cross-user IDOR tests
 *   - Companies (verified + pending + secondary)
 *   - Jobs across every ENUM status (draft, pending_review, active, paused, expired, closed, rejected, removed)
 *   - Job applications, interviews, messages, notifications, blogs, FAQs, communities, reviews
 *   - Subscription plans, active subscription, valid/expired coupons, ad placement/package/booking
 *   - Strictly fake sandbox payment records (rzp_test_*, pi_test_*, pp_sandbox_*)
 *
 * SAFETY GUARD:
 *   Refuses unconditionally unless APP_ENV is 'testing' or 'staging' AND the target
 *   database name contains 'test' or 'staging' (and is never 'nexhire_db').
 *
 * Usage:
 *   APP_ENV=testing php bin/seed_test_data.php
 *   APP_ENV=testing php bin/seed_test_data.php --manifest=test-results/seed-manifest.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "REFUSED: CLI execution only.\n");
    exit(1);
}

$rootDir = dirname(__DIR__);
$manifestPath = null;
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with($arg, '--manifest=')) {
        $manifestPath = trim(substr($arg, 11));
    }
}

/**
 * Parse a .env-style file read-only without mutating process state.
 *
 * @return array<string, string>
 */
$parseEnvFileReadOnly = static function (string $filePath): array {
    $vars = [];
    if (!is_file($filePath) || !is_readable($filePath)) {
        return $vars;
    }
    $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if (!is_array($lines)) {
        return $vars;
    }
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, '//') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v);
        if ($k === '') {
            continue;
        }
        if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
            $v = substr($v, 1, -1);
        } elseif (str_contains($v, ' #')) {
            $v = trim(explode(' #', $v, 2)[0]);
        }
        $vars[$k] = $v;
    }
    return $vars;
};

$getProcessVar = static function (string $key): ?string {
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string)$val;
    }
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string)$_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string)$_SERVER[$key];
    }
    return null;
};

$dotEnvVars = $parseEnvFileReadOnly($rootDir . '/.env');
$dotEnvTestingVars = $parseEnvFileReadOnly($rootDir . '/.env.testing');

// 1. Resolve APP_ENV strictly (explicit process env > .env; never auto-force testing)
$appEnvRaw = $getProcessVar('APP_ENV') ?? ($dotEnvVars['APP_ENV'] ?? '');
$appEnv = strtolower(trim($appEnvRaw));

if (!in_array($appEnv, ['testing', 'staging'], true)) {
    fwrite(STDERR, "REFUSED: bin/seed_test_data.php requires APP_ENV='testing' or 'staging' (resolved: '" . ($appEnvRaw !== '' ? $appEnvRaw : 'unset') . "').\n");
    exit(1);
}

// 2. Resolve target DB settings cleanly (respect explicit shell DB_NAME/DB_TEST_NAME first!)
$explicitDbTestName = $getProcessVar('DB_TEST_NAME');
$explicitDbName     = $getProcessVar('DB_NAME') ?? $getProcessVar('DB_DATABASE');

if ($appEnv === 'testing') {
    $fileDbTestName = $dotEnvTestingVars['DB_TEST_NAME'] ?? ($dotEnvTestingVars['DB_NAME'] ?? null);
    $dbName = $explicitDbTestName ?? $explicitDbName ?? $fileDbTestName ?? '';
    $envSource = array_merge($dotEnvVars, $dotEnvTestingVars);
} else {
    $fileDbName = $dotEnvVars['DB_NAME'] ?? ($dotEnvVars['DB_DATABASE'] ?? null);
    $dbName = $explicitDbName ?? $fileDbName ?? '';
    $envSource = $dotEnvVars;
}

$dbName = trim((string)$dbName);
if ($dbName === '' || preg_match('/^[a-zA-Z0-9_]+$/', $dbName) !== 1) {
    fwrite(STDERR, "REFUSED: Invalid or empty target database name '{$dbName}'.\n");
    exit(1);
}
if (
    strcasecmp($dbName, 'nexhire_db') === 0
    || (!str_contains(strtolower($dbName), 'test') && !str_contains(strtolower($dbName), 'staging'))
) {
    fwrite(STDERR, "REFUSED: Target database '{$dbName}' does not contain 'test' or 'staging'. Refusing to write fake data.\n");
    exit(1);
}

$dbHost    = trim((string)($getProcessVar('DB_HOST') ?? ($envSource['DB_HOST'] ?? '127.0.0.1')));
$dbPort    = trim((string)($getProcessVar('DB_PORT') ?? ($envSource['DB_PORT'] ?? '3306')));
$dbUser    = trim((string)($getProcessVar('DB_USER') ?? ($getProcessVar('DB_USERNAME') ?? ($envSource['DB_USER'] ?? ($envSource['DB_USERNAME'] ?? 'root')))));
$dbPass    = (string)($getProcessVar('DB_PASS') ?? ($getProcessVar('DB_PASSWORD') ?? ($envSource['DB_PASS'] ?? ($envSource['DB_PASSWORD'] ?? ''))));
$dbCharset = trim((string)($getProcessVar('DB_CHARSET') ?? ($envSource['DB_CHARSET'] ?? 'utf8mb4')));
$appKey    = trim((string)($getProcessVar('APP_KEY') ?? ($envSource['APP_KEY'] ?? '')));
if ($appKey === '' && $appEnv === 'testing') {
    $appKey = hash('sha256', 'nexhire-ci-ephemeral-app-key-' . $rootDir . '/tests/Support');
}

// Synchronize environment before loading app classes
foreach ([
    'APP_ENV'      => $appEnv,
    'DB_HOST'      => $dbHost,
    'DB_PORT'      => $dbPort,
    'DB_NAME'      => $dbName,
    'DB_TEST_NAME' => $dbName,
    'DB_USER'      => $dbUser,
    'DB_PASS'      => $dbPass,
    'DB_CHARSET'   => $dbCharset,
    'APP_KEY'      => $appKey,
] as $k => $v) {
    putenv("{$k}={$v}");
    $_ENV[$k] = $v;
    $_SERVER[$k] = $v;
}

require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Core/Env.php';
\App\Core\Env::reset();
foreach ([
    'APP_ENV'      => $appEnv,
    'DB_HOST'      => $dbHost,
    'DB_PORT'      => $dbPort,
    'DB_NAME'      => $dbName,
    'DB_TEST_NAME' => $dbName,
    'DB_USER'      => $dbUser,
    'DB_PASS'      => $dbPass,
    'DB_CHARSET'   => $dbCharset,
    'APP_KEY'      => $appKey,
] as $k => $v) {
    \App\Core\Env::set($k, $v);
}

require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Core/Crypto.php';
require_once $rootDir . '/app/Core/TwoFactorService.php';
require_once $rootDir . '/app/Core/Model.php';
require_once $rootDir . '/app/Models/User.php';
require_once $rootDir . '/app/Core/BackupManager.php';

$portSql = ($dbPort !== '' && $dbPort !== '3306' && $dbHost !== 'localhost') ? ";port={$dbPort}" : '';
$dsnBase = "mysql:host={$dbHost}{$portSql};charset={$dbCharset}";

try {
    if ($appEnv === 'testing') {
        $pdo = new PDO($dsnBase, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbName}`");
    } else {
        $pdo = new PDO("{$dsnBase};dbname={$dbName}", $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: Failed connecting to database '{$dbName}': " . $e->getMessage() . "\n");
    exit(1);
}

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
if (count($tables) < 100) {
    if ($appEnv !== 'testing') {
        fwrite(STDERR, "REFUSED: Staging database '{$dbName}' appears uninitialized (" . count($tables) . " tables). Run /install or import hostinger_ready_database.sql first.\n");
        exit(1);
    }
    $installSchemaFile = $rootDir . '/app/Config/install_schema.php';
    if (!is_file($installSchemaFile)) {
        fwrite(STDERR, "ERROR: Missing app/Config/install_schema.php\n");
        exit(1);
    }
    $statements = require $installSchemaFile;
    if (is_array($statements)) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($statements as $sql) {
            $trimmed = trim((string)$sql);
            if ($trimmed !== '') {
                $pdo->exec($trimmed);
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
    $migrationsDir = $rootDir . '/database/migrations';
    if (is_dir($migrationsDir)) {
        $pdo->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $executed = array_flip($pdo->query('SELECT migration FROM migration_history')->fetchAll(PDO::FETCH_COLUMN) ?: []);
        $files = [];
        foreach (glob($migrationsDir . '/*.php') ?: [] as $f) {
            $files[basename($f, '.php')] = $f;
        }
        \BackupManager::sortMigrationKeys($files);
        $insHist = $pdo->prepare('INSERT IGNORE INTO migration_history (migration, batch) VALUES (?, 1)');
        $insLeg  = $pdo->prepare('INSERT IGNORE INTO migrations (migration, batch) VALUES (?, 1)');
        foreach ($files as $slug => $path) {
            if (!isset($executed[$slug])) {
                \BackupManager::executeMigrationFile($pdo, $path);
                $insHist->execute([$slug]);
            }
            $insLeg->execute([$slug]);
        }
    }
}

$passwordPlain = 'TestPass#2026!';
$passwordHash  = User::hashPassword($passwordPlain);
$adminTotpSecretPlain = 'JBSWY3DPEHPK3PXP';

$encryptField = static function (string $plain, string $aad) use ($appKey): string {
    if ($appKey === '') {
        return $plain;
    }
    try {
        return \App\Core\Crypto::encrypt($plain, $aad);
    } catch (Throwable $e) {
        return $plain;
    }
};

// 3. Seed Users
$userSpecs = [
    'admin' => [
        'email'     => 'f1_admin@example.test',
        'full_name' => 'F1 Test Admin',
        'mobile'    => '9811000001',
        'role'      => 'admin',
        'status'    => 'active',
        'tier'      => 'super_admin',
    ],
    'recruiter_approved' => [
        'email'     => 'f1_recruiter_approved@example.test',
        'full_name' => 'F1 Approved Recruiter',
        'mobile'    => '9811000002',
        'role'      => 'recruiter',
        'status'    => 'active',
        'tier'      => null,
    ],
    'recruiter_pending' => [
        'email'     => 'f1_recruiter_pending@example.test',
        'full_name' => 'F1 Pending Recruiter',
        'mobile'    => '9811000003',
        'role'      => 'recruiter',
        'status'    => 'active',
        'tier'      => null,
    ],
    'recruiter_b' => [
        'email'     => 'f1_recruiter_b@example.test',
        'full_name' => 'F1 Secondary Recruiter',
        'mobile'    => '9811000004',
        'role'      => 'recruiter',
        'status'    => 'active',
        'tier'      => null,
    ],
    'seeker' => [
        'email'     => 'f1_seeker@example.test',
        'full_name' => 'F1 Test Seeker',
        'mobile'    => '9811000005',
        'role'      => 'jobseeker',
        'status'    => 'active',
        'tier'      => null,
    ],
    'seeker_b' => [
        'email'     => 'f1_seeker_b@example.test',
        'full_name' => 'F1 Secondary Seeker',
        'mobile'    => '9811000006',
        'role'      => 'jobseeker',
        'status'    => 'active',
        'tier'      => null,
    ],
];

$userIds = [];
$findUser = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
$findMobile = $pdo->prepare('SELECT id FROM users WHERE mobile_hash = ? LIMIT 1');
$insUser = $pdo->prepare("
    INSERT INTO users (
        full_name, email, mobile, mobile_hash, password_hash, role, status,
        email_verified, email_verified_at, mobile_verified, mobile_verified_at,
        admin_tier, referral_code, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), 1, NOW(), ?, ?, NOW(), NOW())
");
$updUser = $pdo->prepare("
    UPDATE users
    SET full_name = ?, password_hash = ?, role = ?, status = ?, email_verified = 1,
        email_verified_at = COALESCE(email_verified_at, NOW()), mobile_verified = 1,
        admin_tier = ?, deleted_at = NULL, updated_at = NOW()
    WHERE id = ?
");

foreach ($userSpecs as $key => $u) {
    $findUser->execute([$u['email']]);
    $existingId = (int)($findUser->fetchColumn() ?: 0);
    if ($existingId > 0) {
        $updUser->execute([$u['full_name'], $passwordHash, $u['role'], $u['status'], $u['tier'], $existingId]);
        $userIds[$key] = $existingId;
    } else {
        $mob = $u['mobile'];
        $mobHash = hash('sha256', $mob);
        $findMobile->execute([$mobHash]);
        if ($findMobile->fetchColumn()) {
            $mob = '97' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            $mobHash = hash('sha256', $mob);
        }
        $encMob = $encryptField($mob, 'users.mobile');
        $refCode = strtoupper('F1' . substr(md5($u['email']), 0, 6));
        $insUser->execute([$u['full_name'], $u['email'], $encMob, $mobHash, $passwordHash, $u['role'], $u['status'], $u['tier'], $refCode]);
        $userIds[$key] = (int)$pdo->lastInsertId();
    }
}

// Configure Admin 2FA deterministically (reset last_2fa_slice for repeatable test runs)
$adminEncSecret = TwoFactorService::encryptSecret($adminTotpSecretPlain);
$adminBackupCodes = ['F1BA-CKUP-01', 'F1BA-CKUP-02', 'F1BA-CKUP-03', 'F1BA-CKUP-04'];
$adminBackupHashed = array_map(static fn (string $c): string => hash('sha256', str_replace('-', '', $c)), $adminBackupCodes);
$pdo->prepare("
    UPDATE users
    SET two_factor_enabled = 1, two_factor_secret = ?, two_factor_recovery_codes = ?, last_2fa_slice = NULL, admin_tier = 'super_admin'
    WHERE id = ?
")->execute([$adminEncSecret, json_encode($adminBackupHashed), $userIds['admin']]);

// 4. Seed Companies
$companySpecs = [
    'approved' => [
        'name'       => 'NexHire Approved Tech Pvt Ltd',
        'slug'       => 'f1-approved-tech',
        'website'    => 'https://approved-tech.example.test',
        'email'      => 'hr@approved-tech.example.test',
        'industry'   => 'Software & IT',
        'city'       => 'Bengaluru',
        'state'      => 'Karnataka',
        'is_verified'=> 1,
        'status'     => 'active',
        'kyc_status' => 'verified',
    ],
    'pending' => [
        'name'       => 'NexHire Pending Ventures',
        'slug'       => 'f1-pending-ventures',
        'website'    => 'https://pending-ventures.example.test',
        'email'      => 'hr@pending-ventures.example.test',
        'industry'   => 'FinTech',
        'city'       => 'Pune',
        'state'      => 'Maharashtra',
        'is_verified'=> 0,
        'status'     => 'pending',
        'kyc_status' => 'pending_review',
    ],
    'beta' => [
        'name'       => 'NexHire Beta Corp',
        'slug'       => 'f1-beta-corp',
        'website'    => 'https://beta-corp.example.test',
        'email'      => 'hr@beta-corp.example.test',
        'industry'   => 'Cloud Services',
        'city'       => 'Hyderabad',
        'state'      => 'Telangana',
        'is_verified'=> 1,
        'status'     => 'active',
        'kyc_status' => 'verified',
    ],
];

$companyIds = [];
$findComp = $pdo->prepare('SELECT id FROM companies WHERE slug = ? LIMIT 1');
$insComp = $pdo->prepare("
    INSERT INTO companies (
        name, slug, company_type, website, official_email, industry, description,
        headquarters, employee_count, city, state, country, is_verified, verified_at,
        status, is_active, kyc_status, created_at, updated_at
    ) VALUES (?, ?, 'company', ?, ?, ?, ?, ?, '51-200', ?, ?, 'India', ?, IF(? = 1, NOW(), NULL), ?, 1, ?, NOW(), NOW())
");
$updComp = $pdo->prepare("
    UPDATE companies
    SET name = ?, is_verified = ?, status = ?, is_active = 1, kyc_status = ?, deleted_at = NULL, updated_at = NOW()
    WHERE id = ?
");

foreach ($companySpecs as $key => $c) {
    $findComp->execute([$c['slug']]);
    $cid = (int)($findComp->fetchColumn() ?: 0);
    if ($cid > 0) {
        $updComp->execute([$c['name'], $c['is_verified'], $c['status'], $c['kyc_status'], $cid]);
        $companyIds[$key] = $cid;
    } else {
        $insComp->execute([
            $c['name'], $c['slug'], $c['website'], $c['email'], $c['industry'],
            'Seeded test organization for QA validation.', $c['city'] . ', ' . $c['state'],
            $c['city'], $c['state'], $c['is_verified'], $c['is_verified'], $c['status'], $c['kyc_status'],
        ]);
        $companyIds[$key] = (int)$pdo->lastInsertId();
    }
}

// 5. Seed Recruiter Profiles
$recProfiles = [
    ['user_id' => $userIds['recruiter_approved'], 'company_id' => $companyIds['approved'], 'designation' => 'Engineering Lead', 'doc_status' => 'approved'],
    ['user_id' => $userIds['recruiter_pending'],  'company_id' => $companyIds['pending'],  'designation' => 'Talent Recruiter',  'doc_status' => 'pending_review'],
    ['user_id' => $userIds['recruiter_b'],        'company_id' => $companyIds['beta'],     'designation' => 'Hiring Manager',    'doc_status' => 'approved'],
];
$findRp = $pdo->prepare('SELECT id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
$insRp  = $pdo->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, hiring_for, owner_document_status, created_at, updated_at) VALUES (?, ?, ?, 'company', 'own_company', ?, NOW(), NOW())");
$updRp  = $pdo->prepare('UPDATE recruiter_profiles SET company_id = ?, designation = ?, owner_document_status = ?, updated_at = NOW() WHERE user_id = ?');
foreach ($recProfiles as $rp) {
    $findRp->execute([$rp['user_id']]);
    if ($findRp->fetchColumn()) {
        $updRp->execute([$rp['company_id'], $rp['designation'], $rp['doc_status'], $rp['user_id']]);
    } else {
        $insRp->execute([$rp['user_id'], $rp['company_id'], $rp['designation'], $rp['doc_status']]);
    }
}

// 6. Seed Jobseeker Profiles & Dummy PDF Resume
$resumeDir = $rootDir . '/writable/uploads/resumes';
if (!is_dir($resumeDir)) {
    mkdir($resumeDir, 0755, true);
}
$samplePdf = "%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 144] >>endobj\ntrailer<< /Root 1 0 R >>\n%%EOF\n";
file_put_contents($resumeDir . '/f1_seeker_resume.pdf', $samplePdf);
file_put_contents($resumeDir . '/f1_seeker_b_resume.pdf', $samplePdf);

$seekerProfiles = [
    ['user_id' => $userIds['seeker'],   'headline' => 'Full-Stack PHP & JS Developer', 'city' => 'Bengaluru', 'state' => 'Karnataka',   'resume' => 'resumes/f1_seeker_resume.pdf',   'orig' => 'f1_seeker_resume.pdf'],
    ['user_id' => $userIds['seeker_b'], 'headline' => 'QA Automation Engineer',        'city' => 'Hyderabad', 'state' => 'Telangana',   'resume' => 'resumes/f1_seeker_b_resume.pdf', 'orig' => 'f1_seeker_b_resume.pdf'],
];
$findSp = $pdo->prepare('SELECT id FROM jobseeker_profiles WHERE user_id = ? LIMIT 1');
$insSp  = $pdo->prepare("INSERT INTO jobseeker_profiles (user_id, city, state, country, current_designation, expected_salary, total_experience_years, resume_path, resume_original_name, profile_headline, profile_summary, profile_completion, is_actively_looking, is_onboarded, created_at, updated_at) VALUES (?, ?, ?, 'India', 'Software Engineer', 1200000.00, 3.0, ?, ?, ?, 'Seeded QA test seeker profile.', 85, 1, 1, NOW(), NOW())");
$updSp  = $pdo->prepare('UPDATE jobseeker_profiles SET city = ?, state = ?, resume_path = ?, resume_original_name = ?, profile_headline = ?, is_onboarded = 1, updated_at = NOW() WHERE user_id = ?');
foreach ($seekerProfiles as $sp) {
    $findSp->execute([$sp['user_id']]);
    if ($findSp->fetchColumn()) {
        $updSp->execute([$sp['city'], $sp['state'], $sp['resume'], $sp['orig'], $sp['headline'], $sp['user_id']]);
    } else {
        $insSp->execute([$sp['user_id'], $sp['city'], $sp['state'], $sp['resume'], $sp['orig'], $sp['headline']]);
    }
}

// 7. Job Category & Subscription Plans
$catId = (int)($pdo->query("SELECT id FROM job_categories WHERE slug = 'software-it' LIMIT 1")->fetchColumn() ?: 0);
if ($catId <= 0) {
    $pdo->exec("INSERT INTO job_categories (name, slug, icon, is_active, sort_order) VALUES ('Software & IT', 'software-it', 'fas fa-code', 1, 1)");
    $catId = (int)$pdo->lastInsertId();
}

$planSpecs = [
    ['name' => 'Free Starter',     'slug' => 'free-starter',     'price' => 0.00,    'days' => 30, 'jobs' => 3,   'views' => 20,   'feat' => 0,  'urg' => 0,  'seats' => 2,  'pop' => 0, 'sort' => 1],
    ['name' => 'Growth Hiring',    'slug' => 'growth-hiring',    'price' => 1999.00, 'days' => 30, 'jobs' => 25,  'views' => 250,  'feat' => 3,  'urg' => 2,  'seats' => 5,  'pop' => 1, 'sort' => 2],
    ['name' => 'Enterprise Scale', 'slug' => 'enterprise-scale', 'price' => 7999.00, 'days' => 90, 'jobs' => 100, 'views' => 2000, 'feat' => 20, 'urg' => 15, 'seats' => 10, 'pop' => 0, 'sort' => 3],
];
$planIds = [];
$findPlan = $pdo->prepare('SELECT id FROM subscription_plans WHERE slug = ? LIMIT 1');
$insPlan  = $pdo->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");
$updPlan  = $pdo->prepare("UPDATE subscription_plans SET name = ?, price = ?, duration_days = ?, job_post_limit = ?, resume_view_limit = ?, featured_jobs = ?, urgent_jobs = ?, max_team_seats = ?, is_popular = ?, is_active = 1, deleted_at = NULL WHERE id = ?");
foreach ($planSpecs as $pl) {
    $findPlan->execute([$pl['slug']]);
    $pid = (int)($findPlan->fetchColumn() ?: 0);
    if ($pid <= 0) {
        $insPlan->execute([
            $pl['name'], $pl['slug'], $pl['name'] . ' test plan', $pl['price'], $pl['days'],
            $pl['jobs'], $pl['views'], $pl['feat'], $pl['urg'], $pl['seats'],
            json_encode([$pl['jobs'] . ' Job Postings']), $pl['pop'], $pl['sort'],
        ]);
        $pid = (int)$pdo->lastInsertId();
    } else {
        $updPlan->execute([
            $pl['name'], $pl['price'], $pl['days'],
            $pl['jobs'], $pl['views'], $pl['feat'], $pl['urg'], $pl['seats'],
            $pl['pop'], $pid,
        ]);
    }
    $planIds[$pl['slug']] = $pid;
}

// Clean up leftover temporary Playwright flow test jobs for test recruiters and reset active quota
$pdo->prepare("DELETE FROM jobs WHERE recruiter_id IN (?, ?, ?) AND (title LIKE 'F4 %' OR title LIKE 'F6 %' OR title LIKE 'Copy of F6 %' OR title LIKE 'F7 %')")
    ->execute([$userIds['recruiter_approved'], $userIds['recruiter_pending'], $userIds['recruiter_b']]);
$pdo->exec("DELETE FROM jobs WHERE title LIKE 'F6 Free %'");
$pdo->exec("DELETE FROM recruiter_profiles WHERE user_id IN (SELECT id FROM users WHERE email LIKE 'f6_free_%@example.test')");
$pdo->exec("DELETE FROM companies WHERE slug LIKE 'f6-free-comp-%'");
$pdo->exec("DELETE FROM users WHERE email LIKE 'f6_free_%@example.test'");

// Active subscription for approved recruiter & recruiter B
foreach ([$userIds['recruiter_approved'], $userIds['recruiter_b']] as $rid) {
    $hasSub = $pdo->prepare("SELECT id FROM user_subscriptions WHERE user_id = ? AND status = 'active' LIMIT 1");
    $hasSub->execute([$rid]);
    $existingSubId = (int)($hasSub->fetchColumn() ?: 0);
    if ($existingSubId > 0) {
        $pdo->prepare("
            UPDATE user_subscriptions
            SET plan_id = ?, jobs_posted = 2, resumes_viewed = 0, job_post_limit = 25,
                resume_view_limit = 250, ends_at = DATE_ADD(NOW(), INTERVAL 29 DAY)
            WHERE id = ?
        ")->execute([$planIds['growth-hiring'], $existingSubId]);
    } else {
        $pdo->prepare("
            INSERT INTO user_subscriptions (user_id, plan_id, status, starts_at, ends_at, jobs_posted, resumes_viewed, plan_name, plan_price, job_post_limit, resume_view_limit)
            VALUES (?, ?, 'active', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_ADD(NOW(), INTERVAL 29 DAY), 2, 0, 'Growth Hiring', 1999.00, 25, 250)
        ")->execute([$rid, $planIds['growth-hiring']]);
    }
}

// 8. Jobs in EVERY status (draft, pending_review, active, paused, expired, closed, rejected, removed) + Recruiter B job + Unicode job
$jobStatuses = [
    ['key' => 'active',         'slug' => 'f1-job-active',         'title' => 'Senior PHP Backend Engineer',       'status' => 'active',         'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+30 days')), 'featured' => 1, 'job_type' => 'full_time'],
    ['key' => 'active_intern',  'slug' => 'f1-job-internship',     'title' => 'QA Engineering Intern',             'status' => 'active',         'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+25 days')), 'featured' => 0, 'job_type' => 'internship'],
    ['key' => 'active_unicode', 'slug' => 'f1-job-hindi-emoji',    'title' => 'सॉफ़्टवेयर इंजीनियर (Remote 🚀)',    'status' => 'active',         'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+20 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'draft',          'slug' => 'f1-job-draft',          'title' => 'Platform Architect (Draft)',        'status' => 'draft',          'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+30 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'pending_review', 'slug' => 'f1-job-pending-review', 'title' => 'Security Analyst (Pending Review)', 'status' => 'pending_review', 'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+30 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'paused',         'slug' => 'f1-job-paused',         'title' => 'DevOps Lead (Paused)',            'status' => 'paused',         'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+30 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'expired',        'slug' => 'f1-job-expired',        'title' => 'Legacy Support (Expired)',        'status' => 'expired',        'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('-5 days')),  'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'closed',         'slug' => 'f1-job-closed',         'title' => 'Data Analyst (Closed)',           'status' => 'closed',         'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+10 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'rejected',       'slug' => 'f1-job-rejected',       'title' => 'Unverified Listing (Rejected)',     'status' => 'rejected',       'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+10 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'removed',        'slug' => 'f1-job-removed',        'title' => 'Archived Listing (Removed)',      'status' => 'removed',        'rec' => 'recruiter_approved', 'comp' => 'approved', 'deadline' => date('Y-m-d', strtotime('+10 days')), 'featured' => 0, 'job_type' => 'full_time'],
    ['key' => 'recruiter_b',    'slug' => 'f1-job-recruiter-b',    'title' => 'Cloud Reliability Engineer',        'status' => 'active',         'rec' => 'recruiter_b',        'comp' => 'beta',     'deadline' => date('Y-m-d', strtotime('+30 days')), 'featured' => 0, 'job_type' => 'full_time'],
];

$jobIds = [];
$findJob = $pdo->prepare('SELECT id FROM jobs WHERE slug = ? LIMIT 1');
$insJob = $pdo->prepare("
    INSERT INTO jobs (
        company_id, recruiter_id, title, slug, description, requirements, responsibilities,
        category_id, location_text, city, salary_min, salary_max, experience_min, experience_max,
        work_type, job_type, skills_required, qualification, vacancies, status, is_featured,
        deadline, rejection_reason, approved_by, approved_at, created_at, updated_at
    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Bengaluru, Karnataka', 'Bengaluru', 800000.00, 1600000.00, 2.0, 6.0, 'hybrid', ?, ?, 'B.Tech / MCA', 2, ?, ?, ?, ?, ?, IF(? = 'active', NOW(), NULL), NOW(), NOW())
");
$updJob = $pdo->prepare('UPDATE jobs SET title = ?, status = ?, deadline = ?, rejection_reason = ?, deleted_at = NULL, updated_at = NOW() WHERE id = ?');

foreach ($jobStatuses as $j) {
    $rejReason = $j['status'] === 'rejected'
        ? 'Sample moderation note: add clearer compensation and shift details before resubmitting.'
        : null;
    $findJob->execute([$j['slug']]);
    $jid = (int)($findJob->fetchColumn() ?: 0);
    if ($jid > 0) {
        $updJob->execute([$j['title'], $j['status'], $j['deadline'], $rejReason, $jid]);
        $jobIds[$j['key']] = $jid;
    } else {
        $insJob->execute([
            $companyIds[$j['comp']],
            $userIds[$j['rec']],
            $j['title'],
            $j['slug'],
            'Seeded QA test job description for ' . $j['title'] . '. Built for automated verification.',
            'PHP 8.2, MySQL, JavaScript, Security Hygiene.',
            'Design, build, and test reliable web applications.',
            $catId,
            $j['job_type'],
            json_encode(['PHP', 'MySQL', 'JavaScript']),
            $j['status'],
            $j['featured'],
            $j['deadline'],
            $rejReason,
            $j['status'] === 'active' ? $userIds['admin'] : null,
            $j['status'],
        ]);
        $jobIds[$j['key']] = (int)$pdo->lastInsertId();
    }
}

// 9. Seed Job Applications (Seeker A -> Active Job, Seeker B -> Recruiter B Job for IDOR)
$appIds = [];
$appSpecs = [
    'seeker_a_active' => ['job_id' => $jobIds['active'],        'seeker_id' => $userIds['seeker'],   'status' => 'shortlisted', 'resume' => 'resumes/f1_seeker_resume.pdf'],
    'seeker_a_hindi'  => ['job_id' => $jobIds['active_unicode'],'seeker_id' => $userIds['seeker'],   'status' => 'applied',     'resume' => 'resumes/f1_seeker_resume.pdf'],
    'seeker_b_other'  => ['job_id' => $jobIds['recruiter_b'],   'seeker_id' => $userIds['seeker_b'], 'status' => 'applied',     'resume' => 'resumes/f1_seeker_b_resume.pdf'],
];
$findApp = $pdo->prepare('SELECT id FROM job_applications WHERE job_id = ? AND jobseeker_id = ? LIMIT 1');
$insApp  = $pdo->prepare("INSERT INTO job_applications (job_id, jobseeker_id, resume_path, cover_letter, status, applied_at, updated_at) VALUES (?, ?, ?, 'Seeded test application cover letter.', ?, NOW(), NOW())");
foreach ($appSpecs as $k => $a) {
    $findApp->execute([$a['job_id'], $a['seeker_id']]);
    $aid = (int)($findApp->fetchColumn() ?: 0);
    if ($aid <= 0) {
        $insApp->execute([$a['job_id'], $a['seeker_id'], $a['resume'], $a['status']]);
        $aid = (int)$pdo->lastInsertId();
    }
    $appIds[$k] = $aid;
}

// Interview Schedule for Seeker A's shortlisted application
$roomToken = 'f1-test-room-token-001';
$hasSched = $pdo->prepare('SELECT id FROM interview_schedules WHERE application_id = ? LIMIT 1');
$hasSched->execute([$appIds['seeker_a_active']]);
$schedId = (int)($hasSched->fetchColumn() ?: 0);
if ($schedId <= 0) {
    $pdo->prepare("
        INSERT INTO interview_schedules (application_id, scheduled_by, interview_date, interview_time, duration_minutes, type, meeting_link, room_token, notes, status)
        VALUES (?, ?, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '11:00:00', 45, 'in_app', '/interview/room/{$roomToken}', ?, 'F1 test interview schedule', 'scheduled')
    ")->execute([$appIds['seeker_a_active'], $userIds['recruiter_approved'], $roomToken]);
    $schedId = (int)$pdo->lastInsertId();
}

// 10. Coupons (Valid + Expired)
$couponSpecs = [
    ['code' => 'F1TEST20',  'pct' => 20.00, 'expires' => date('Y-m-d H:i:s', strtotime('+30 days')), 'active' => 1],
    ['code' => 'F1EXPIRED', 'pct' => 50.00, 'expires' => date('Y-m-d H:i:s', strtotime('-2 days')),  'active' => 1],
];
$findCoup = $pdo->prepare('SELECT id FROM coupons WHERE code = ? LIMIT 1');
$insCoup  = $pdo->prepare('INSERT INTO coupons (code, discount_percent, starts_at, max_uses, max_uses_per_user, used_count, expires_at, is_active) VALUES (?, ?, DATE_SUB(NOW(), INTERVAL 1 DAY), 100, 5, 0, ?, ?)');
foreach ($couponSpecs as $cp) {
    $findCoup->execute([$cp['code']]);
    if (!$findCoup->fetchColumn()) {
        $insCoup->execute([$cp['code'], $cp['pct'], $cp['expires'], $cp['active']]);
    }
}

// 11. Ad Placement, Package & Sandbox Booking
$placementId = (int)($pdo->query("SELECT id FROM ad_placements WHERE slug = 'featured-job-banner' LIMIT 1")->fetchColumn() ?: 0);
if ($placementId <= 0) {
    $pdo->exec("INSERT INTO ad_placements (slug, name, page_module, position, desktop_dimensions, mobile_dimensions, description, max_concurrent, is_active) VALUES ('featured-job-banner', 'Featured Job Banner', 'jobs', 'top', '728x90', '320x100', 'Top job board banner slot', 5, 1)");
    $placementId = (int)$pdo->lastInsertId();
}
$adPkgId = (int)($pdo->query('SELECT id FROM ad_packages LIMIT 1')->fetchColumn() ?: 0);
if ($adPkgId <= 0) {
    $pdo->prepare("INSERT INTO ad_packages (placement_id, ad_type, name, duration_days, included_impressions, included_clicks, price, priority, is_active) VALUES (?, 'sponsored_job', 'F1 Weekly Boost', 7, 5000, 200, 499.00, 10, 1)")
        ->execute([$placementId]);
    $adPkgId = (int)$pdo->lastInsertId();
}
$seedUidList = implode(',', array_map('intval', array_values($userIds)));
if ($seedUidList !== '') {
    $pdo->exec("DELETE FROM ad_analytics_daily WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN ({$seedUidList}) AND booking_reference <> 'F1-AD-SANDBOX-001')");
    $pdo->exec("DELETE FROM ad_status_history WHERE booking_id IN (SELECT id FROM ad_bookings WHERE user_id IN ({$seedUidList}) AND booking_reference <> 'F1-AD-SANDBOX-001')");
    $pdo->exec("DELETE FROM ad_bookings WHERE user_id IN ({$seedUidList}) AND booking_reference <> 'F1-AD-SANDBOX-001'");
    try {
        $pdo->exec("DELETE FROM jobseeker_education WHERE degree LIKE 'F3 IDOR BTech %'");
    } catch (\Throwable $_) {
    }
}
$bookingRef = 'F1-AD-SANDBOX-001';
$hasBooking = $pdo->prepare('SELECT id FROM ad_bookings WHERE booking_reference = ? LIMIT 1');
$hasBooking->execute([$bookingRef]);
$bookingId = (int)($hasBooking->fetchColumn() ?: 0);
if ($bookingId <= 0) {
    $pdo->prepare("
        INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, headline, destination_url, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount)
        VALUES (?, ?, ?, 'F1 Sandbox Campaign', 'sponsored_job', 'Hiring Senior PHP Engineers', '/jobs/f1-job-active', 'job', ?, ?, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'active', 499.00, 89.82, 588.82)
    ")->execute([$bookingRef, $placementId, $userIds['recruiter_approved'], $jobIds['active'], $adPkgId]);
    $bookingId = (int)$pdo->lastInsertId();
}

// 12. Sandbox Payments (Fake Test Transactions Only)
$paymentSpecs = [
    ['tx' => 'rzp_test_pay_f1_001', 'order' => 'order_test_f1_001', 'inv' => 'INV-F1-TEST-001', 'user' => $userIds['recruiter_approved'], 'gw' => 'razorpay', 'amt' => 1999.00, 'status' => 'paid',           'attn' => 0],
    ['tx' => 'pi_test_f1_002',      'order' => 'cs_test_f1_002',    'inv' => 'INV-F1-TEST-002', 'user' => $userIds['recruiter_approved'], 'gw' => 'stripe',   'amt' => 499.00,  'status' => 'created',        'attn' => 0],
    ['tx' => 'pp_sandbox_f1_003',   'order' => 'mt_test_f1_003',    'inv' => 'INV-F1-TEST-003', 'user' => $userIds['recruiter_b'],        'gw' => 'phonepe',  'amt' => 1999.00, 'status' => 'failed',         'attn' => 0],
    ['tx' => 'rzp_test_ref_f1_004', 'order' => 'order_test_f1_004', 'inv' => 'INV-F1-TEST-004', 'user' => $userIds['recruiter_b'],        'gw' => 'razorpay', 'amt' => 7999.00, 'status' => 'refund_pending', 'attn' => 1],
];
$paymentIds = [];
$findPay = $pdo->prepare('SELECT id FROM payments WHERE transaction_id = ? LIMIT 1');
$insPay  = $pdo->prepare("
    INSERT INTO payments (
        user_id, entity_type, entity_id, amount, currency, payment_method, gateway,
        gateway_order_id, transaction_id, invoice_number, gateway_response, status, needs_attention, created_at
    ) VALUES (?, 'subscription', ?, ?, 'INR', 'sandbox_card', ?, ?, ?, ?, ?, ?, ?, NOW())
");
foreach ($paymentSpecs as $p) {
    $findPay->execute([$p['tx']]);
    $pid = (int)($findPay->fetchColumn() ?: 0);
    if ($pid <= 0) {
        $insPay->execute([
            $p['user'], $planIds['growth-hiring'], $p['amt'], $p['gw'],
            $p['order'], $p['tx'], $p['inv'],
            json_encode(['sandbox' => true, 'gateway' => $p['gw'], 'note' => 'F1 fake test record']),
            $p['status'], $p['attn'],
        ]);
        $pid = (int)$pdo->lastInsertId();
    }
    $paymentIds[$p['inv']] = $pid;
}

// 13. Blogs, FAQs, Communities, Reviews, Interview Questions, Messages, Notifications
$blogCatId = (int)($pdo->query("SELECT id FROM blog_categories WHERE slug = 'career-tips' LIMIT 1")->fetchColumn() ?: 0);
if ($blogCatId <= 0) {
    $pdo->exec("INSERT INTO blog_categories (name, slug) VALUES ('Career Tips', 'career-tips')");
    $blogCatId = (int)$pdo->lastInsertId();
}
$findBlog = $pdo->prepare("SELECT id FROM blogs WHERE slug = 'f1-test-career-guide' LIMIT 1");
$findBlog->execute();
$blogId = (int)($findBlog->fetchColumn() ?: 0);
if ($blogId <= 0) {
    $pdo->prepare("INSERT INTO blogs (title, slug, content, excerpt, tags, author_id, status, category_id, meta_title, meta_description) VALUES ('F1 Career Guide & Interview Prep', 'f1-test-career-guide', '<p>Seeded blog article for QA crawl and SEO checks.</p>', 'Seeded excerpt.', 'careers,php', ?, 'published', ?, 'F1 Career Guide', 'Seeded blog meta description for QA verification.')")
        ->execute([$userIds['admin'], $blogCatId]);
    $blogId = (int)$pdo->lastInsertId();
}

$faqCount = (int)$pdo->query('SELECT COUNT(*) FROM faqs')->fetchColumn();
if ($faqCount === 0) {
    $pdo->exec("INSERT INTO faqs (question, answer, sort_order, is_active) VALUES ('How do I apply for jobs?', 'Click Apply Now on any active job listing after signing in.', 1, 1)");
}

$findComm = $pdo->prepare("SELECT id FROM communities WHERE slug = 'f1-php-developers' LIMIT 1");
$findComm->execute();
$commId = (int)($findComm->fetchColumn() ?: 0);
if ($commId <= 0) {
    $pdo->prepare("INSERT INTO communities (name, slug, description, category, member_count, post_count, is_active, created_by) VALUES ('PHP Developers Guild', 'f1-php-developers', 'Test engineering community.', 'skill', 1, 1, 1, ?)")
        ->execute([$userIds['admin']]);
    $commId = (int)$pdo->lastInsertId();
}
$findPost = $pdo->prepare('SELECT id FROM community_posts WHERE community_id = ? LIMIT 1');
$findPost->execute([$commId]);
$postId = (int)($findPost->fetchColumn() ?: 0);
if ($postId <= 0) {
    $pdo->prepare("INSERT INTO community_posts (community_id, user_id, title, content, post_type, status) VALUES (?, ?, 'Welcome to F1 Test Community', 'Seeded community discussion post.', 'discussion', 'active')")
        ->execute([$commId, $userIds['seeker']]);
    $postId = (int)$pdo->lastInsertId();
}

$findIq = $pdo->prepare('SELECT id FROM interview_questions WHERE company_id = ? LIMIT 1');
$findIq->execute([$companyIds['approved']]);
if (!$findIq->fetchColumn()) {
    $pdo->prepare("INSERT INTO interview_questions (company_id, company_name_text, role_title, question, answer_hint, difficulty, question_type, submitted_by, status) VALUES (?, 'NexHire Approved Tech Pvt Ltd', 'Senior PHP Backend Engineer', 'Explain prepared statements in PDO.', 'Prepared statements separate SQL structure from bound parameters.', 'medium', 'technical', ?, 'approved')")
        ->execute([$companyIds['approved'], $userIds['seeker']]);
}

$findConv = $pdo->prepare('SELECT id FROM conversations WHERE seeker_id = ? AND recruiter_id = ? LIMIT 1');
$findConv->execute([$userIds['seeker'], $userIds['recruiter_approved']]);
$convId = (int)($findConv->fetchColumn() ?: 0);
if ($convId <= 0) {
    $pdo->prepare('INSERT INTO conversations (seeker_id, recruiter_id, job_id) VALUES (?, ?, ?)')
        ->execute([$userIds['seeker'], $userIds['recruiter_approved'], $jobIds['active']]);
    $convId = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO messages (conversation_id, sender_id, body) VALUES (?, ?, 'Hello! Your application has been shortlisted for review.')")
        ->execute([$convId, $userIds['recruiter_approved']]);
}

$findNotif = $pdo->prepare('SELECT id FROM notifications WHERE user_id = ? LIMIT 1');
$findNotif->execute([$userIds['seeker']]);
if (!$findNotif->fetchColumn()) {
    $pdo->prepare("INSERT INTO notifications (user_id, title, message, type, link) VALUES (?, 'Application Shortlisted', 'Your application for Senior PHP Backend Engineer was shortlisted.', 'application', '/seeker/applications')")
        ->execute([$userIds['seeker']]);
}

$pdo->prepare("INSERT INTO credit_wallets (user_id, balance) VALUES (?, 250.00) ON DUPLICATE KEY UPDATE balance = GREATEST(balance, 250.00)")
    ->execute([$userIds['recruiter_approved']]);
$hasCredit = $pdo->prepare('SELECT id FROM credit_transactions WHERE user_id = ? LIMIT 1');
$hasCredit->execute([$userIds['recruiter_approved']]);
if (!$hasCredit->fetchColumn()) {
    $pdo->prepare("INSERT INTO credit_transactions (user_id, type, amount, balance_after, reference_type, description) VALUES (?, 'signup_bonus', 250.00, 250.00, 'seed', 'F1 sandbox wallet credit')")
        ->execute([$userIds['recruiter_approved']]);
}

// Reset rate limits in testing mode so fresh runs aren't throttled
if ($appEnv === 'testing') {
    $rlDir = $rootDir . '/writable/rate_limits';
    if (is_dir($rlDir)) {
        foreach (glob($rlDir . '/*.json') ?: [] as $rlFile) {
            if (is_file($rlFile)) {
                unlink($rlFile);
            }
        }
        foreach (glob($rlDir . '/slots/*') ?: [] as $slotFile) {
            if (is_file($slotFile) && basename($slotFile) !== '.htaccess') {
                unlink($slotFile);
            }
        }
    }
}

$manifest = [
    'app_env'        => $appEnv,
    'database'       => $dbName,
    'seeded_at'      => date('c'),
    'password'       => $passwordPlain,
    'admin_totp'     => $adminTotpSecretPlain,
    'users'          => $userIds,
    'emails'         => array_map(static fn (array $u): string => $u['email'], $userSpecs),
    'companies'      => $companyIds,
    'company_slugs'  => array_map(static fn (array $c): string => $c['slug'], $companySpecs),
    'jobs'           => $jobIds,
    'job_slugs'      => array_column($jobStatuses, 'slug', 'key'),
    'applications'   => $appIds,
    'interview_sched'=> $schedId,
    'room_token'     => $roomToken,
    'plans'          => $planIds,
    'ad_booking'     => ['id' => $bookingId, 'ref' => $bookingRef],
    'payments'       => $paymentIds,
    'blog'           => ['id' => $blogId, 'slug' => 'f1-test-career-guide'],
    'community'      => ['id' => $commId, 'slug' => 'f1-php-developers', 'post_id' => $postId],
    'conversation'   => $convId,
];

if ($manifestPath !== null && $manifestPath !== '') {
    $fullManifest = str_starts_with($manifestPath, '/') || preg_match('/^[A-Za-z]:/', $manifestPath) === 1
        ? $manifestPath
        : $rootDir . '/' . ltrim($manifestPath, '/');
    $dir = dirname($fullManifest);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    file_put_contents($fullManifest, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

echo "SEEDED OK ({$appEnv} / {$dbName}): users=" . count($userIds)
    . " companies=" . count($companyIds)
    . " jobs=" . count($jobIds)
    . " applications=" . count($appIds)
    . " payments=" . count($paymentIds) . "\n";
