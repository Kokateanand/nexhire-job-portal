<?php
/**
 * NexHire - Self-Contained Test Database & Environment Bootstrapper
 *
 * Ensures test suites never depend on pre-populated local developer databases or .env files.
 * Works identically on empty CI containers (GitHub Actions) and local machines:
 * - Refuses strictly to mutate production or `nexhire_db`.
 * - Optionally creates and cleans up an isolated throwaway MySQL database when NEXHIRE_THROWAWAY_DB=1.
 * - Imports canonical schema from app/Config/install_schema.php when tables are absent.
 * - Seeds deterministic minimal test actors (admin, approved/pending recruiters, jobseeker, plans, categories, jobs).
 * - Provides in-memory / temp SQLite PDO helper for isolated DAO/unit tests.
 */

declare(strict_types=1);

namespace Tests\Support;

use PDO;
use RuntimeException;

class SelfContainedTestBootstrap {
    private static bool $envPrepared = false;
    private static bool $schemaReady = false;
    private static ?string $throwawayDbToDrop = null;
    private static ?string $baselineDb = null;
    /** @var array<string, string> */
    private static array $baselineChecksums = [];
    /** @var array<string, bool> */
    private static array $nonEmptyBaselineTables = [];

    public static function prepareEnvironment(): void {
        if (self::$envPrepared) {
            return;
        }
        self::$envPrepared = true;

        $setDefault = static function (string $key, string $val): void {
            $cur = getenv($key);
            if ($cur === false || $cur === '') {
                $cur = $_ENV[$key] ?? ($_SERVER[$key] ?? '');
            }
            if ($cur === false || $cur === '') {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        };

        putenv('APP_ENV=testing');
        $_ENV['APP_ENV'] = 'testing';
        $_SERVER['APP_ENV'] = 'testing';

        $setDefault('APP_DEBUG', 'true');
        $setDefault('DB_HOST', '127.0.0.1');
        $setDefault('DB_PORT', '3306');
        $setDefault('DB_USER', 'root');
        if (getenv('DB_PASS') === false && !isset($_ENV['DB_PASS'])) {
            putenv('DB_PASS=');
            $_ENV['DB_PASS'] = '';
            $_SERVER['DB_PASS'] = '';
        }
        $setDefault('DB_CHARSET', 'utf8mb4');
        $setDefault('MAIL_DRIVER', 'array');
        $setDefault('MAIL_MAILER', 'array');
        $setDefault('CACHE_DRIVER', 'array');
        $setDefault('CAPTCHA_LOCALHOST_BYPASS', 'true');

        $rootDir = dirname(__DIR__, 2);

        // Optional throwaway schema decision before reading .env.testing so throwaway DB never reverts to .env.testing DB_NAME
        $useThrowaway = (string)(getenv('NEXHIRE_THROWAWAY_DB') ?: ($_ENV['NEXHIRE_THROWAWAY_DB'] ?? '')) === '1';
        $ownerPid = (int)(getenv('NEXHIRE_THROWAWAY_OWNER_PID') ?: ($_ENV['NEXHIRE_THROWAWAY_OWNER_PID'] ?? 0));
        $activeTestDb = (string)(getenv('DB_TEST_NAME') ?: ($_ENV['DB_TEST_NAME'] ?? ''));

        // Load .env.testing (if present) using the same key precedence as App\Core\Env so APP_KEY/JWT_SECRET match across runner & child processes
        $testEnvFile = $rootDir . '/.env.testing';
        if (is_file($testEnvFile) && is_readable($testEnvFile)) {
            $lines = @file($testEnvFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (is_array($lines)) {
                foreach ($lines as $rawLine) {
                    $line = trim($rawLine);
                    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                        continue;
                    }
                    [$k, $v] = explode('=', $line, 2);
                    $k = trim($k);
                    $v = trim($v);
                    if ($k === '' || (($k === 'DB_NAME' || $k === 'DB_TEST_NAME') && ($useThrowaway || $activeTestDb !== ''))) {
                        continue;
                    }
                    if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                        $v = substr($v, 1, -1);
                    }
                    putenv("{$k}={$v}");
                    $_ENV[$k] = $v;
                    $_SERVER[$k] = $v;
                }
            }
        }

        // Ephemeral deterministic runtime keys ONLY for testing when .env.testing is absent
        $setDefault('APP_KEY', hash('sha256', 'nexhire-ci-ephemeral-app-key-' . __DIR__));
        $setDefault('JWT_SECRET', hash('sha256', 'nexhire-ci-ephemeral-jwt-secret-' . __DIR__));

        if ($useThrowaway && ($ownerPid <= 0 || !str_starts_with($activeTestDb, 'nexhire_throwaway_'))) {
            $throwaway = 'nexhire_throwaway_' . getmypid() . '_' . bin2hex(random_bytes(3));
            putenv("DB_TEST_NAME={$throwaway}");
            $_ENV['DB_TEST_NAME'] = $throwaway;
            $_SERVER['DB_TEST_NAME'] = $throwaway;
            putenv("DB_NAME={$throwaway}");
            $_ENV['DB_NAME'] = $throwaway;
            $_SERVER['DB_NAME'] = $throwaway;
            putenv('NEXHIRE_THROWAWAY_OWNER_PID=' . getmypid());
            self::$throwawayDbToDrop = $throwaway;

            register_shutdown_function(static function (): void {
                self::dropThrowawayIfOwner();
            });
        } else {
            $targetDb = $activeTestDb !== '' ? $activeTestDb : (string)(getenv('DB_NAME') ?: ($_ENV['DB_NAME'] ?? 'nexhire_testing'));
            if ($targetDb === '' || strcasecmp($targetDb, 'nexhire_db') === 0) {
                $targetDb = 'nexhire_testing';
            }
            putenv("DB_TEST_NAME={$targetDb}");
            $_ENV['DB_TEST_NAME'] = $targetDb;
            $_SERVER['DB_TEST_NAME'] = $targetDb;
            putenv("DB_NAME={$targetDb}");
            $_ENV['DB_NAME'] = $targetDb;
            $_SERVER['DB_NAME'] = $targetDb;
        }

        // Synchronize in-memory Env cache if autoloader initialized Env prior to prepareEnvironment()
        if (class_exists(\App\Core\Env::class, false)) {
            foreach (['APP_ENV', 'APP_DEBUG', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_TEST_NAME', 'DB_USER', 'DB_PASS', 'APP_KEY', 'JWT_SECRET', 'CAPTCHA_LOCALHOST_BYPASS'] as $syncKey) {
                $val = getenv($syncKey);
                if ($val !== false) {
                    \App\Core\Env::set($syncKey, $val);
                }
            }
        }
    }

    public static function ensureReady(): void {
        if (self::$schemaReady || (string)getenv('NEXHIRE_SKIP_AUTO_SCHEMA') === '1') {
            return;
        }
        self::prepareEnvironment();

        $appEnv = strtolower((string)(getenv('APP_ENV') ?: ($_ENV['APP_ENV'] ?? '')));
        if (in_array($appEnv, ['production', 'prod', 'live'], true)) {
            throw new RuntimeException('Refusing to auto-provision test schema in production environment.');
        }

        $dbName = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
        if (!preg_match('/^[a-zA-Z0-9_]+$/', $dbName) || strcasecmp($dbName, 'nexhire_db') === 0) {
            throw new RuntimeException("Refusing to initialize non-isolated database '{$dbName}'.");
        }

        $host = (string)(getenv('DB_HOST') ?: '127.0.0.1');
        $port = (string)(getenv('DB_PORT') ?: '3306');
        $user = (string)(getenv('DB_USER') ?: 'root');
        $pass = (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
        $portSql = ($port !== '' && $port !== '3306' && $host !== 'localhost') ? ";port={$port}" : '';

        $pdoOptions = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_TIMEOUT => 5,
        ];
        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            $pdoOptions[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = true;
        }

        try {
            $rootPdo = new PDO("mysql:host={$host}{$portSql};charset=utf8mb4", $user, $pass, $pdoOptions);
        } catch (\Throwable $e) {
            return;
        }

        $rootPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $rootPdo->exec("USE `{$dbName}`");

        $tableCount = count($rootPdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        $rootDir = dirname(__DIR__, 2);
        $installSchemaFile = $rootDir . '/app/Config/install_schema.php';

        if ($tableCount < 100 && is_file($installSchemaFile)) {
            $statements = require $installSchemaFile;
            if (is_array($statements)) {
                $rootPdo->exec('SET FOREIGN_KEY_CHECKS = 0');
                foreach ($statements as $sql) {
                    $trimmed = trim((string)$sql);
                    if ($trimmed === '') {
                        continue;
                    }
                    $rootPdo->exec($trimmed);
                }
                $rootPdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            }
        }

        self::applyPendingMigrations($rootPdo, $rootDir);
        self::seedMinimalFixtures($rootPdo);
        self::$schemaReady = true;
    }

    private static function applyPendingMigrations(PDO $db, string $rootDir): void {
        $migrationsDir = $rootDir . '/database/migrations';
        if (!is_dir($migrationsDir)) {
            return;
        }
        $backupMgrFile = $rootDir . '/app/Core/BackupManager.php';
        if (!is_file($backupMgrFile)) {
            return;
        }
        require_once $backupMgrFile;

        $db->exec("CREATE TABLE IF NOT EXISTS `migration_history` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $db->exec("CREATE TABLE IF NOT EXISTS `migrations` (`id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, `migration` VARCHAR(255) NOT NULL UNIQUE, `batch` INT UNSIGNED NOT NULL DEFAULT 1, `executed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        $executed = [];
        $histStmt = $db->query("SELECT migration FROM migration_history");
        foreach ($histStmt ? ($histStmt->fetchAll(PDO::FETCH_COLUMN) ?: []) : [] as $row) {
            $executed[\BackupManager::canonicalMigrationName((string)$row)] = true;
        }
        if ($histStmt) {
            $histStmt->closeCursor();
        }

        $files = \BackupManager::getCodeMigrationFiles();
        if (empty($files)) {
            return;
        }
        \BackupManager::sortMigrationKeys($files);
        $pending = array_diff_key($files, $executed);
        if (empty($pending)) {
            // Ensure legacy `migrations` table also has all migrations recorded
            $legStmt = $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES (?, 1)");
            foreach (array_keys($files) as $slug) {
                $legStmt->execute([$slug]);
            }
            return;
        }

        $nextBatch = (int)($db->query("SELECT COALESCE(MAX(batch), 0) FROM migration_history")->fetchColumn() ?: 0) + 1;
        $insHist = $db->prepare("INSERT INTO migration_history (migration, batch) VALUES (?, ?) ON DUPLICATE KEY UPDATE batch = VALUES(batch)");
        $insLeg = $db->prepare("INSERT IGNORE INTO migrations (migration, batch) VALUES (?, ?)");
        foreach ($pending as $name => $path) {
            if (str_ends_with(strtolower($path), '.sql')) {
                self::executeSqlMigrationFile($db, $path);
            } else {
                \BackupManager::executeMigrationFile($db, $path);
            }
            $insHist->execute([$name, $nextBatch]);
            $insLeg->execute([$name, $nextBatch]);
        }
    }

    /**
     * Execute a .sql migration file via buffered COM_QUERY statements with full rowset draining.
     */
    public static function executeSqlMigrationFile(PDO $db, string $path): void {
        if (!is_file($path)) {
            throw new RuntimeException("SQL migration file not found: {$path}");
        }
        $rawSql = (string)file_get_contents($path);
        foreach (\BackupManager::splitSqlStatements($rawSql) as $stmtSql) {
            $trimmed = trim($stmtSql);
            if ($trimmed === '' || preg_match('/^USE\s+/i', $trimmed)) {
                continue;
            }
            try {
                $stmt = $db->query($trimmed);
                if ($stmt instanceof \PDOStatement) {
                    do {
                        if ($stmt->columnCount() > 0) {
                            $stmt->fetchAll();
                        }
                    } while ($stmt->nextRowset());
                    $stmt->closeCursor();
                }
            } catch (\PDOException $pe) {
                $code = (int)($pe->errorInfo[1] ?? 0);
                $msg = $pe->getMessage();
                if (
                    in_array($code, [1050, 1060, 1061, 1091], true)
                    || str_contains($msg, 'Duplicate key')
                    || str_contains($msg, 'Duplicate column')
                    || str_contains($msg, 'already exists')
                    || str_contains($msg, "Can't DROP")
                ) {
                    continue;
                }
                throw $pe;
            }
        }
    }

    public static function seedMinimalFixtures(PDO $db): void {
        try {
            if (!(bool)$db->query("SHOW TABLES LIKE 'users'")->fetchColumn()) {
                return;
            }
        } catch (\Throwable $e) {
            return;
        }

        $passHash = password_hash('TestPass#2026!', PASSWORD_BCRYPT, ['cost' => 4]);

        $actors = [
            [
                'email' => 'audit_seeker@example.test',
                'full_name' => 'Test Job Seeker',
                'mobile' => '9800000001',
                'role' => 'jobseeker',
                'status' => 'active',
            ],
            [
                'email' => 'audit_rec_approved@example.test',
                'full_name' => 'Test Approved Recruiter',
                'mobile' => '9800000002',
                'role' => 'recruiter',
                'status' => 'active',
            ],
            [
                'email' => 'audit_rec_pending@example.test',
                'full_name' => 'Test Pending Recruiter',
                'mobile' => '9800000003',
                'role' => 'recruiter',
                'status' => 'active',
            ],
            [
                'email' => 'audit_admin@example.test',
                'full_name' => 'Test Super Admin',
                'mobile' => '9800000004',
                'role' => 'admin',
                'status' => 'active',
            ],
        ];

        $appKey = (string)(defined('APP_KEY') ? APP_KEY : (getenv('APP_KEY') ?: ($_ENV['APP_KEY'] ?? '')));
        $cryptoFile = dirname(__DIR__, 2) . '/app/Core/Crypto.php';
        if (is_file($cryptoFile)) {
            require_once $cryptoFile;
        }

        $findUser = $db->prepare('SELECT id, role, status, password_hash FROM users WHERE email = ? LIMIT 1');
        $updActor = $db->prepare("UPDATE users SET password_hash = ?, status = ?, email_verified = 1 WHERE id = ?");
        $chkMob = $db->prepare('SELECT id FROM users WHERE mobile_hash = ? LIMIT 1');
        $insUser = $db->prepare("
            INSERT INTO users (full_name, email, mobile, mobile_hash, password_hash, role, status, email_verified, email_verified_at, mobile_verified, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, 1, NOW(), 1, NOW(), NOW())
        ");

        $actorIds = [];
        foreach ($actors as $a) {
            $findUser->execute([$a['email']]);
            $row = $findUser->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $actorIds[$a['email']] = (int)$row['id'];
                $pwOk = is_string($row['password_hash']) && $row['password_hash'] !== '' && password_verify('TestPass#2026!', $row['password_hash']);
                if (!$pwOk || ($row['status'] ?? '') !== $a['status']) {
                    $updActor->execute([$passHash, $a['status'], (int)$row['id']]);
                }
                continue;
            }
            $mob = $a['mobile'];
            $mobHash = hash('sha256', $mob);
            $chkMob->execute([$mobHash]);
            if ($chkMob->fetchColumn()) {
                $mob = '99' . str_pad((string)random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
                $mobHash = hash('sha256', $mob);
            }
            $storedMob = $mob;
            if ($appKey !== '' && class_exists(\App\Core\Crypto::class)) {
                try {
                    $storedMob = \App\Core\Crypto::encrypt($mob, 'users.mobile');
                } catch (\Throwable $e) {
                    $storedMob = $mob;
                }
            }
            $insUser->execute([$a['full_name'], $a['email'], $storedMob, $mobHash, $passHash, $a['role'], $a['status']]);
            $actorIds[$a['email']] = (int)$db->lastInsertId();
        }

        $adminId = $actorIds['audit_admin@example.test'] ?? 0;
        if ($adminId > 0) {
            $admStmt = $db->prepare('SELECT two_factor_enabled, two_factor_secret, admin_tier FROM users WHERE id = ? LIMIT 1');
            $admStmt->execute([$adminId]);
            $adm = $admStmt->fetch(PDO::FETCH_ASSOC);
            $totpSecret = 'JBSWY3DPEHPK3PXP';
            $curSecretPlain = (string)($adm['two_factor_secret'] ?? '');
            if ($curSecretPlain !== '' && $appKey !== '' && class_exists(\App\Core\Crypto::class) && str_starts_with($curSecretPlain, 'enc')) {
                try {
                    $curSecretPlain = (string)\App\Core\Crypto::decrypt($curSecretPlain, 'users.two_factor_secret');
                } catch (\Throwable $e) {
                    $curSecretPlain = '';
                }
            }
            if ($adm && (empty($adm['two_factor_enabled']) || $curSecretPlain !== $totpSecret)) {
                $storedSecret = $totpSecret;
                if ($appKey !== '' && class_exists(\App\Core\Crypto::class)) {
                    try {
                        $storedSecret = \App\Core\Crypto::encrypt($totpSecret, 'users.two_factor_secret');
                    } catch (\Throwable $e) {
                        $storedSecret = $totpSecret;
                    }
                }
                $db->prepare("UPDATE users SET two_factor_enabled = 1, two_factor_secret = ?, last_2fa_slice = NULL, admin_tier = COALESCE(admin_tier, 'super_admin') WHERE id = ?")
                   ->execute([$storedSecret, $adminId]);
            }
        }

        $seekerId = $actorIds['audit_seeker@example.test'] ?? 0;
        if ($seekerId > 0) {
            $hasSp = $db->prepare('SELECT user_id FROM jobseeker_profiles WHERE user_id = ? LIMIT 1');
            $hasSp->execute([$seekerId]);
            if (!$hasSp->fetchColumn()) {
                $db->prepare("INSERT INTO jobseeker_profiles (user_id, profile_headline, city, total_experience_years, is_onboarded, created_at) VALUES (?, 'Software Developer', 'Bengaluru', 2.0, 1, NOW())")
                   ->execute([$seekerId]);
            }
        }

        $recId = $actorIds['audit_rec_approved@example.test'] ?? 0;
        $companyId = (int)($db->query("SELECT id FROM companies WHERE deleted_at IS NULL AND status = 'active' AND kyc_status = 'verified' LIMIT 1")->fetchColumn() ?: 0);
        if ($companyId <= 0) {
            $db->exec("INSERT INTO companies (name, slug, company_type, website, industry, city, state, country, is_verified, verified_at, status, is_active, kyc_status, created_at) VALUES ('Test Approved Corp', 'test-approved-corp', 'company', 'https://example.test', 'Technology', 'Bengaluru', 'Karnataka', 'India', 1, NOW(), 'active', 1, 'verified', NOW())");
            $companyId = (int)$db->lastInsertId();
        }
        if ($recId > 0 && $companyId > 0) {
            $hasRp = $db->prepare('SELECT user_id, owner_document_status FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
            $hasRp->execute([$recId]);
            $rpRow = $hasRp->fetch(PDO::FETCH_ASSOC);
            if (!$rpRow) {
                $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, owner_document_status, created_at) VALUES (?, ?, 'Hiring Manager', 'company', 'approved', NOW())")
                   ->execute([$recId, $companyId]);
            } elseif (($rpRow['owner_document_status'] ?? '') !== 'approved') {
                $db->prepare("UPDATE recruiter_profiles SET owner_document_status = 'approved' WHERE user_id = ?")
                   ->execute([$recId]);
            }
        }

        $pendId = $actorIds['audit_rec_pending@example.test'] ?? 0;
        if ($pendId > 0) {
            $hasPendRp = $db->prepare('SELECT user_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1');
            $hasPendRp->execute([$pendId]);
            if (!$hasPendRp->fetchColumn()) {
                $db->exec("INSERT INTO companies (name, slug, company_type, industry, city, state, country, is_verified, status, is_active, kyc_status, created_at) VALUES ('Test Pending Corp', 'test-pending-corp', 'company', 'Technology', 'Pune', 'Maharashtra', 'India', 0, 'pending', 1, 'pending_review', NOW())");
                $pendCompId = (int)$db->lastInsertId();
                $db->prepare("INSERT INTO recruiter_profiles (user_id, company_id, designation, account_type, owner_document_status, created_at) VALUES (?, ?, 'Recruiter', 'company', 'pending_review', NOW())")
                   ->execute([$pendId, $pendCompId]);
            }
        }

        $catId = (int)($db->query('SELECT id FROM job_categories LIMIT 1')->fetchColumn() ?: 0);
        if ($catId <= 0) {
            $db->exec("INSERT INTO job_categories (name, slug, icon, is_active, sort_order) VALUES ('Software & IT', 'software-it', 'fas fa-code', 1, 1)");
            $catId = (int)$db->lastInsertId();
        }

        $planCount = (int)$db->query('SELECT COUNT(*) FROM subscription_plans WHERE deleted_at IS NULL')->fetchColumn();
        if ($planCount === 0) {
            $db->exec("
                INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order)
                VALUES
                ('Free Starter', 'free-starter', 'Starter recruiting plan', 0.00, 30, 3, 20, 0, 0, 2, '[\"3 Job Postings\"]', 0, 1, 1),
                ('Growth Hiring', 'growth-hiring', 'Growing team plan', 1999.00, 30, 25, 250, 3, 2, 5, '[\"25 Job Postings\"]', 1, 1, 2),
                ('Enterprise Scale', 'enterprise-scale', 'High-volume hiring plan', 7999.00, 90, 100, 2000, 20, 15, 10, '[\"100 Job Postings\"]', 0, 1, 3)
            ");
        }

        $placementCount = (int)$db->query('SELECT COUNT(*) FROM ad_placements')->fetchColumn();
        if ($placementCount === 0) {
            $db->exec("
                INSERT INTO ad_placements (slug, name, page_module, position, desktop_dimensions, mobile_dimensions, description, max_concurrent, is_active)
                VALUES ('featured-job-banner', 'Featured Job Banner', 'jobs', 'top', '728x90', '320x100', 'Top job board banner slot', 5, 1)
            ");
        }

        $blogCatCount = (int)$db->query('SELECT COUNT(*) FROM blog_categories')->fetchColumn();
        if ($blogCatCount === 0) {
            $db->exec("INSERT INTO blog_categories (name, slug) VALUES ('Career Tips', 'career-tips')");
        }

        $jobCount = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE deleted_at IS NULL")->fetchColumn();
        if ($jobCount === 0 && $recId > 0 && $companyId > 0) {
            $db->prepare("
                INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, salary_min, salary_max, status, approved_by, approved_at, created_at, updated_at)
                VALUES (?, ?, 'Senior Backend PHP Engineer', 'senior-backend-php-engineer', 'Self-contained test job listing with detailed PHP 8.2 MySQL requirements.', ?, 'Bengaluru', 'hybrid', 'full_time', 600000.00, 1200000.00, 'active', ?, NOW(), NOW(), NOW())
            ")->execute([$companyId, $recId, $catId, max(1, $adminId)]);
        }

        if ($pendId > 0 && $companyId > 0) {
            $cntOther = (int)$db->query("SELECT COUNT(*) FROM jobs WHERE recruiter_id != {$recId} AND deleted_at IS NULL AND status != 'removed'")->fetchColumn();
            if ($cntOther === 0) {
                $db->prepare("
                    INSERT INTO jobs (company_id, recruiter_id, title, slug, description, category_id, city, work_type, job_type, salary_min, salary_max, status, created_at, updated_at)
                    VALUES (?, ?, 'Secondary Recruiter Listing', 'secondary-recruiter-listing', 'Isolated listing owned by another recruiter.', ?, 'Pune', 'remote', 'full_time', 500000.00, 900000.00, 'active', NOW(), NOW())
                ")->execute([$companyId, $pendId, $catId]);
            }
        }

        // Seed EC P-256 VAPID keys once if install_schema left empty placeholders
        $vapidPub = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'vapid_public_key' LIMIT 1")->fetchColumn() ?: '');
        $vapidPriv = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'vapid_private_key' LIMIT 1")->fetchColumn() ?: '');
        if (($vapidPub === '' || $vapidPriv === '') && function_exists('openssl_pkey_new')) {
            $ecOpts = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
            $res = openssl_pkey_new($ecOpts);
            if (!$res) {
                foreach ([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf', 'C:/xampp/php/extras/ssl/openssl.cnf', '/etc/ssl/openssl.cnf'] as $cnf) {
                    if ($cnf !== '' && is_file($cnf)) {
                        $ecOpts['config'] = $cnf;
                        $res = openssl_pkey_new($ecOpts);
                        if ($res) {
                            break;
                        }
                    }
                }
            }
            if ($res) {
                $det = openssl_pkey_get_details($res);
                $ec = $det['ec'] ?? [];
                if (!empty($ec['x']) && !empty($ec['y']) && !empty($ec['d'])) {
                    $b64Url = static fn (string $bin): string => rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
                    $pub = $b64Url("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));
                    $privRaw = $b64Url(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT));
                    $privEnc = ($appKey !== '' && class_exists(\App\Core\Crypto::class))
                        ? \App\Core\Crypto::encrypt($privRaw, 'setting')
                        : $privRaw;
                    $up = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES (?, ?, 'realtime', 'text', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
                    $up->execute(['vapid_public_key', $pub, 'EC P-256 public key for Web Push subscriptions']);
                    $up->execute(['vapid_private_key', $privEnc, 'Encrypted EC P-256 VAPID private key']);
                }
            }
        }
    }

    public static function createThrowawaySqlitePdo(): PDO {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /**
     * Ensure an ephemeral HTTP server is listening on $host:$port backed by current test DB.
     *
     * @return array{baseUrl:string, managed:bool}
     */
    public static function ensureHttpServer(string $host = '127.0.0.1', int $port = 8000): array {
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
        $ciUrl = (string)(getenv('NEXHIRE_CI_HTTP_URL') ?: ($_ENV['NEXHIRE_CI_HTTP_URL'] ?? ''));
        $ciDb = (string)(getenv('NEXHIRE_CI_HTTP_DB') ?: ($_ENV['NEXHIRE_CI_HTTP_DB'] ?? ''));

        if ($ciUrl !== '' && $ciDb === $activeDb) {
            $parsed = parse_url($ciUrl);
            $cHost = (string)($parsed['host'] ?? $host);
            $cPort = (int)($parsed['port'] ?? $port);
            $fpCi = @fsockopen($cHost, $cPort, $e, $s, 0.3);
            if ($fpCi) {
                fclose($fpCi);
                return ['baseUrl' => rtrim($ciUrl, '/'), 'managed' => false];
            }
        }

        $fp = @fsockopen($host, $port, $e, $s, 0.3);
        if ($fp) {
            fclose($fp);
            // Port is busy by an external/unrelated process (or different DB) — bind an isolated free ephemeral port
            $sock = @stream_socket_server("tcp://{$host}:0", $se, $ss);
            if (is_resource($sock)) {
                $sockName = (string)stream_socket_get_name($sock, false);
                fclose($sock);
                if (preg_match('/:(\d+)$/', $sockName, $pm)) {
                    $port = (int)$pm[1];
                }
            }
        }

        $baseUrl = "http://{$host}:{$port}";
        self::ensureReady();
        $rootDir = dirname(__DIR__, 2);
        $logDir = $rootDir . '/writable/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . "/ci_http_{$port}.log";

        $envMap = getenv();
        $cleanEnv = [];
        if (is_array($envMap)) {
            foreach ($envMap as $k => $v) {
                if (is_string($k) && is_scalar($v)) {
                    $cleanEnv[$k] = (string)$v;
                }
            }
        }
        foreach (['APP_ENV', 'APP_DEBUG', 'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_TEST_NAME', 'DB_USER', 'DB_PASS', 'APP_KEY', 'JWT_SECRET', 'CAPTCHA_LOCALHOST_BYPASS'] as $ek) {
            if (isset($_ENV[$ek]) && is_scalar($_ENV[$ek])) {
                $cleanEnv[$ek] = (string)$_ENV[$ek];
            }
        }
        $cleanEnv['APP_ENV'] = 'testing';
        $cleanEnv['NEXHIRE_TEST_MODE'] = '1';
        $cleanEnv['APP_URL'] = $baseUrl;
        $cleanEnv['NEXHIRE_CI_HTTP_URL'] = $baseUrl;
        $cleanEnv['NEXHIRE_CI_HTTP_DB'] = $activeDb;
        putenv('NEXHIRE_CI_HTTP_URL=' . $baseUrl);
        putenv('NEXHIRE_CI_HTTP_DB=' . $activeDb);
        $_ENV['NEXHIRE_CI_HTTP_URL'] = $baseUrl;
        $_ENV['NEXHIRE_CI_HTTP_DB'] = $activeDb;

        $phpBin = PHP_BINARY ?: 'php';
        $cmd = '"' . $phpBin . '" -S ' . $host . ':' . $port . ' -t "' . $rootDir . '/public" "' . $rootDir . '/public/index.php"';
        $desc = [0 => ['pipe', 'r'], 1 => ['file', $logFile, 'a'], 2 => ['file', $logFile, 'a']];
        $proc = proc_open($cmd, $desc, $pipes, $rootDir, $cleanEnv, ['bypass_shell' => true]);
        if (is_resource($proc) && isset($pipes[0]) && is_resource($pipes[0])) {
            fclose($pipes[0]);
        }

        for ($i = 0; $i < 40; $i++) {
            usleep(100000);
            $probe = @fsockopen($host, $port, $e1, $e2, 0.3);
            if ($probe) {
                fclose($probe);
                break;
            }
        }

        register_shutdown_function(static function () use (&$proc): void {
            if (is_resource($proc)) {
                $st = proc_get_status($proc);
                if (!empty($st['running']) && !empty($st['pid'])) {
                    if (stripos(PHP_OS, 'WIN') === 0) {
                        @exec('taskkill /F /T /PID ' . (int)$st['pid'] . ' > NUL 2>&1');
                    } else {
                        @proc_terminate($proc);
                    }
                }
                @proc_close($proc);
            }
        });

        return ['baseUrl' => $baseUrl, 'managed' => true];
    }

    /**
     * Execute an HTTP request against the active test server.
     *
     * @param array<string, mixed>|string|null $body
     * @param array<int, string> $headers
     * @return array{code:int, headers:string, body:string, location:string}
     */
    public static function httpRequest(string $baseUrl, string $path, string $method = 'GET', array|string|null $body = null, array $headers = [], ?string $cookieJar = null, bool $followLocation = false): array {
        $ch = curl_init(rtrim($baseUrl, '/') . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_FOLLOWLOCATION => $followLocation,
            CURLOPT_HTTPHEADER     => array_merge(['User-Agent: NexHire-Test/1.0'], $headers),
        ];
        if ($cookieJar !== null && $cookieJar !== '') {
            $opts[CURLOPT_COOKIEJAR] = $cookieJar;
            $opts[CURLOPT_COOKIEFILE] = $cookieJar;
        }
        if ($method !== 'GET') {
            $opts[CURLOPT_CUSTOMREQUEST] = $method;
            if ($body !== null) {
                $opts[CURLOPT_POSTFIELDS] = is_array($body) ? http_build_query($body) : $body;
            }
        }
        curl_setopt_array($ch, $opts);
        $raw = (string)curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);

        $headersOut = substr($raw, 0, $hdrSize);
        $bodyOut = substr($raw, $hdrSize);
        $loc = '';
        if (preg_match('/^Location:\s*(.+)$/im', $headersOut, $m)) {
            $loc = trim($m[1]);
        }
        return [
            'code'     => $code,
            'headers'  => $headersOut,
            'body'     => $bodyOut,
            'location' => $loc,
        ];
    }

    /**
     * Authenticate a seeded test user over live HTTP and return the temp cookie jar path.
     * Caller should unlink the returned file when finished (also auto-cleaned on shutdown).
     */
    public static function loginCookieJar(string $baseUrl, string $email, string $password = 'TestPass#2026!', string $loginPath = '/login', string $totpSecret = 'JBSWY3DPEHPK3PXP'): string {
        $rlDir = dirname(__DIR__, 2) . '/writable/rate_limits';
        if (is_dir($rlDir)) {
            foreach (glob($rlDir . '/*.json') ?: [] as $rlFilePath) {
                @unlink($rlFilePath);
            }
        }
        $rlFile = dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
        if (is_file($rlFile)) {
            require_once $rlFile;
            if (class_exists('RateLimiter')) {
                \RateLimiter::clearLogin($email);
                \RateLimiter::clear('admin_login_user_' . md5($email));
                \RateLimiter::clear('admin_login_ip_' . md5('127.0.0.1'));
                \RateLimiter::clear('admin_login_ip_' . md5('::1'));
                \RateLimiter::clear('2fa_attempts_ip_127.0.0.1');
                \RateLimiter::clear('2fa_attempts_ip_::1');
            }
        }
        $jar = sys_get_temp_dir() . '/nh_jar_' . bin2hex(random_bytes(5)) . '.txt';
        register_shutdown_function(static function () use ($jar): void {
            if (is_file($jar)) {
                @unlink($jar);
            }
        });

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $get = self::httpRequest($baseUrl, $loginPath, 'GET', null, [], $jar);
            $extract = static function (string $name) use ($get): string {
                return preg_match('/name="' . preg_quote($name, '/') . '"\s+value="([^"]*)"/', $get['body'], $m)
                    ? htmlspecialchars_decode($m[1], ENT_QUOTES)
                    : '';
            };
            usleep(2200000);
            $post = self::httpRequest($baseUrl, $loginPath, 'POST', [
                '_csrf_token' => $extract('_csrf_token'),
                '_form_ts'    => $extract('_form_ts'),
                '_form_sig'   => $extract('_form_sig'),
                '_form_key'   => $extract('_form_key'),
                'identifier'  => $email,
                'password'    => $password,
            ], [], $jar);

            if (!str_contains($post['location'], '/login/2fa')) {
                if ($post['location'] !== '' && !str_contains($post['location'], $loginPath)) {
                    break;
                }
                continue;
            }

            // Reset same-slice TOTP anti-replay marker in isolated test DB so back-to-back test logins succeed within 30s windows
            $activeDbName = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
            if ($activeDbName !== '' && strcasecmp($activeDbName, 'nexhire_db') !== 0) {
                try {
                    $host = (string)(getenv('DB_HOST') ?: '127.0.0.1');
                    $port = (string)(getenv('DB_PORT') ?: '3306');
                    $user = (string)(getenv('DB_USER') ?: 'root');
                    $pass = (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
                    $portSql = ($port !== '' && $port !== '3306' && $host !== 'localhost') ? ";port={$port}" : '';
                    $tpdo = new PDO("mysql:host={$host}{$portSql};dbname={$activeDbName};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
                    $tpdo->prepare("UPDATE users SET last_2fa_slice = NULL WHERE email = ?")->execute([$email]);
                } catch (\Throwable $e) {
                }
            }
            $totpPage = self::httpRequest($baseUrl, '/login/2fa', 'GET', null, [], $jar);
            $tCsrf = '';
            if (preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $totpPage['body'], $tm)) {
                $tCsrf = htmlspecialchars_decode($tm[1], ENT_QUOTES);
            }
            $tfFile = dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
            if (is_file($tfFile)) {
                require_once $tfFile;
            }
            $otp = class_exists('TwoFactorService') ? \TwoFactorService::getCode($totpSecret) : '';
            $twoFaRes = self::httpRequest($baseUrl, '/login/2fa', 'POST', [
                '_csrf_token' => $tCsrf,
                'code'        => $otp,
                'totp_code'   => $otp,
            ], [], $jar);
            if ($twoFaRes['code'] === 302 && !str_contains($twoFaRes['location'], '/login/2fa')) {
                break;
            }
        }

        return $jar;
    }

    /**
     * Flush transient file caches, page caches, session files, and rate-limit buckets between suites.
     */
    public static function flushRuntimeFiles(): void {
        $rootDir = dirname(__DIR__, 2);
        $cleanDir = static function (string $dir, array $keep = ['.htaccess', 'index.html'], ?string $prefixFilter = null): void {
            if (!is_dir($dir)) {
                return;
            }
            $entries = @scandir($dir);
            if (!is_array($entries)) {
                return;
            }
            foreach ($entries as $f) {
                if ($f === '.' || $f === '..' || in_array($f, $keep, true)) {
                    continue;
                }
                if ($prefixFilter !== null && !str_starts_with($f, $prefixFilter)) {
                    continue;
                }
                $full = $dir . DIRECTORY_SEPARATOR . $f;
                if (is_file($full)) {
                    @unlink($full);
                }
            }
        };

        $cleanDir($rootDir . '/writable/cache', ['.htaccess', 'phpstan', 'phpunit', 'pages', 'cron_heartbeats.json', 'cron_heartbeats.json.lock', 'cron_schedule.json', 'cron_backup.lock', 'cron_match_alerts.lock', 'cron_reconcile_payments.lock', 'cron_scheduled_imports.lock', 'cron_send_emails.lock', 'hostinger_cron.lock']);
        $cleanDir($rootDir . '/writable/cache/pages');
        $cleanDir($rootDir . '/writable/rate_limits', ['.htaccess', 'slots', 'cleanup.lock']);
        $cleanDir($rootDir . '/writable/jwt_blacklist');
        $cleanDir($rootDir . '/writable/session', ['.htaccess'], 'sess_');
        $maintFlag = $rootDir . '/writable/maintenance.flag';
        if (is_file($maintFlag)) {
            @unlink($maintFlag);
        }
    }

    /**
     * Snapshot baseline non-empty tables & MySQL CHECKSUM TABLE state for fast per-suite isolation.
     */
    public static function snapshotBaseline(): void {
        self::ensureReady();
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
        if ($activeDb === '' || strcasecmp($activeDb, 'nexhire_db') === 0 || !preg_match('/^[a-zA-Z0-9_]+$/', $activeDb)) {
            return;
        }
        $pdo = self::openServerPdo();
        if (!$pdo) {
            return;
        }

        self::flushRuntimeFiles();
        $baseDb = 'nexhire_base_' . getmypid() . '_' . bin2hex(random_bytes(2));
        $pdo->exec("DROP DATABASE IF EXISTS `{$baseDb}`");
        $pdo->exec("CREATE DATABASE `{$baseDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        self::$baselineDb = $baseDb;

        register_shutdown_function(static function (): void {
            self::dropBaselineIfOwner();
        });

        $pdo->exec("USE `{$activeDb}`");
        $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
        if (empty($tables)) {
            return;
        }

        $nonEmpty = [];
        $quotedList = [];
        foreach ($tables as $t) {
            $quotedList[] = "`{$activeDb}`.`{$t}`";
            $pdo->exec("CREATE TABLE `{$baseDb}`.`{$t}` LIKE `{$activeDb}`.`{$t}`");
            $hasRow = (bool)$pdo->query("SELECT 1 FROM `{$activeDb}`.`{$t}` LIMIT 1")->fetchColumn();
            if ($hasRow) {
                $nonEmpty[$t] = true;
                $pdo->exec("INSERT INTO `{$baseDb}`.`{$t}` SELECT * FROM `{$activeDb}`.`{$t}`");
            }
        }
        self::$nonEmptyBaselineTables = $nonEmpty;

        $sums = [];
        $rows = $pdo->query("CHECKSUM TABLE " . implode(', ', $quotedList))->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $tbl = (string)($r['Table'] ?? '');
            if (str_contains($tbl, '.')) {
                $parts = explode('.', $tbl, 2);
                $tbl = $parts[1];
            }
            $sums[$tbl] = (string)($r['Checksum'] ?? '0');
        }
        self::$baselineChecksums = $sums;
    }

    /**
     * Restore only modified tables from the baseline snapshot and wipe runtime caches/rate-limits.
     */
    public static function resetToBaseline(): void {
        self::flushRuntimeFiles();
        if (self::$baselineDb === null || empty(self::$baselineChecksums)) {
            return;
        }
        $activeDb = (string)(getenv('DB_TEST_NAME') ?: getenv('DB_NAME') ?: 'nexhire_testing');
        if ($activeDb === '' || strcasecmp($activeDb, 'nexhire_db') === 0 || !preg_match('/^[a-zA-Z0-9_]+$/', $activeDb)) {
            return;
        }
        $pdo = self::openServerPdo();
        if (!$pdo) {
            return;
        }

        $baseDb = self::$baselineDb;
        $pdo->exec("USE `{$activeDb}`");
        $currentTables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);

        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($currentTables as $ct) {
            if (!array_key_exists($ct, self::$baselineChecksums)) {
                $pdo->exec("DROP TABLE IF EXISTS `{$activeDb}`.`{$ct}`");
            }
        }
        foreach (array_keys(self::$baselineChecksums) as $bt) {
            if (!in_array($bt, $currentTables, true)) {
                $pdo->exec("CREATE TABLE `{$activeDb}`.`{$bt}` LIKE `{$baseDb}`.`{$bt}`");
                if (!empty(self::$nonEmptyBaselineTables[$bt])) {
                    $pdo->exec("INSERT INTO `{$activeDb}`.`{$bt}` SELECT * FROM `{$baseDb}`.`{$bt}`");
                }
            }
        }

        $presentTables = array_values(array_intersect(array_keys(self::$baselineChecksums), $currentTables));
        $quotedList = [];
        foreach ($presentTables as $bt) {
            $quotedList[] = "`{$activeDb}`.`{$bt}`";
        }
        $rows = !empty($quotedList) ? $pdo->query("CHECKSUM TABLE " . implode(', ', $quotedList))->fetchAll(PDO::FETCH_ASSOC) : [];

        foreach ($rows as $r) {
            $tbl = (string)($r['Table'] ?? '');
            if (str_contains($tbl, '.')) {
                $parts = explode('.', $tbl, 2);
                $tbl = $parts[1];
            }
            $curSum = (string)($r['Checksum'] ?? '0');
            if ($curSum !== (self::$baselineChecksums[$tbl] ?? '') || in_array($tbl, ['users', 'site_settings', 'companies'], true)) {
                try {
                    $pdo->exec("TRUNCATE TABLE `{$activeDb}`.`{$tbl}`");
                    if (!empty(self::$nonEmptyBaselineTables[$tbl])) {
                        $pdo->exec("INSERT INTO `{$activeDb}`.`{$tbl}` SELECT * FROM `{$baseDb}`.`{$tbl}`");
                    }
                } catch (\Throwable $e) {
                    $pdo->exec("DROP TABLE IF EXISTS `{$activeDb}`.`{$tbl}`");
                    $pdo->exec("CREATE TABLE `{$activeDb}`.`{$tbl}` LIKE `{$baseDb}`.`{$tbl}`");
                    if (!empty(self::$nonEmptyBaselineTables[$tbl])) {
                        $pdo->exec("INSERT INTO `{$activeDb}`.`{$tbl}` SELECT * FROM `{$baseDb}`.`{$tbl}`");
                    }
                }
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    private static function openServerPdo(): ?PDO {
        try {
            $host = (string)(getenv('DB_HOST') ?: '127.0.0.1');
            $port = (string)(getenv('DB_PORT') ?: '3306');
            $user = (string)(getenv('DB_USER') ?: 'root');
            $pass = (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
            $portSql = ($port !== '' && $port !== '3306' && $host !== 'localhost') ? ";port={$port}" : '';
            return new PDO("mysql:host={$host}{$portSql};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function dropBaselineIfOwner(): void {
        if (self::$baselineDb === null) {
            return;
        }
        $baseDb = self::$baselineDb;
        self::$baselineDb = null;
        if (!preg_match('/^nexhire_base_[a-zA-Z0-9_]+$/', $baseDb)) {
            return;
        }
        $pdo = self::openServerPdo();
        if ($pdo) {
            try {
                $pdo->exec("DROP DATABASE IF EXISTS `{$baseDb}`");
            } catch (\Throwable $e) {
            }
        }
    }

    public static function dropThrowawayIfOwner(): void {
        self::dropBaselineIfOwner();
        if (self::$throwawayDbToDrop === null) {
            return;
        }
        $ownerPid = (int)(getenv('NEXHIRE_THROWAWAY_OWNER_PID') ?: 0);
        if ($ownerPid !== getmypid()) {
            return;
        }
        $dbName = self::$throwawayDbToDrop;
        self::$throwawayDbToDrop = null;
        if (!preg_match('/^nexhire_throwaway_[a-zA-Z0-9_]+$/', $dbName)) {
            return;
        }
        try {
            $host = (string)(getenv('DB_HOST') ?: '127.0.0.1');
            $port = (string)(getenv('DB_PORT') ?: '3306');
            $user = (string)(getenv('DB_USER') ?: 'root');
            $pass = (string)(getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
            $portSql = ($port !== '' && $port !== '3306' && $host !== 'localhost') ? ";port={$port}" : '';
            $pdo = new PDO("mysql:host={$host}{$portSql};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->exec("DROP DATABASE IF EXISTS `{$dbName}`");
        } catch (\Throwable $e) {
            // Cleanup best-effort on process exit
        }
    }
}
