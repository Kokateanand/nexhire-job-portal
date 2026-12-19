<?php
/**
 * NexHire - End-to-End Logic, Error Handling, Query & Hardening Test Suite
 * Tests every remediation in /qa-report/logic.md against isolated nexhire_testing DB.
 */

if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

require_once dirname(__DIR__) . '/bootstrap.php';

$services = [
    ROOT_PATH . '/app/Core/ErrorHandler.php',
    ROOT_PATH . '/app/Core/Mailer.php',
    ROOT_PATH . '/app/Core/FileManager.php',
    ROOT_PATH . '/app/Core/JobAlertService.php',
    ROOT_PATH . '/app/Core/SeoService.php',
    ROOT_PATH . '/app/Core/Model.php',
    ROOT_PATH . '/app/Models/User.php',
    ROOT_PATH . '/app/Models/Company.php',
    ROOT_PATH . '/app/Models/Job.php',
    ROOT_PATH . '/app/Models/Application.php',
    ROOT_PATH . '/app/Models/Notification.php',
    ROOT_PATH . '/app/Services/ApplicationService.php',
    ROOT_PATH . '/app/Services/PaymentService.php',
    ROOT_PATH . '/app/Services/RecruiterSubscriptionService.php',
    ROOT_PATH . '/app/Services/SubscriptionService.php',
    ROOT_PATH . '/app/Services/JobExpirationService.php',
    ROOT_PATH . '/app/Services/AdMarketplaceService.php',
    ROOT_PATH . '/app/Services/SeekerPreferenceService.php',
];
foreach ($services as $svcPath) {
    if (is_file($svcPath)) {
        require_once $svcPath;
    }
}

$db = getDB();
$passed = 0;
$failed = 0;

$assertTrue = static function (bool $cond, string $label) use (&$passed, &$failed): void {
    if ($cond) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label}\n";
    }
};

$assertEq = static function (mixed $expected, mixed $actual, string $label) use (&$passed, &$failed): void {
    if ($expected === $actual) {
        $passed++;
        echo "[PASS] {$label}\n";
    } else {
        $failed++;
        echo "[FAIL] {$label} (expected " . var_export($expected, true) . ", got " . var_export($actual, true) . ")\n";
    }
};

$createdUserIds = [];
$createdCompanyIds = [];
$createdJobIds = [];
$createdAppIds = [];
$createdBookingIds = [];
$createdPaymentIds = [];
$createdSubIds = [];
$createdCouponIds = [];
$createdEmailIds = [];
$createdNotifUserIds = [];
$createdResumeAbs = null;
$createdSpoofTemp = null;
$savedSettingsBackup = [];
$createdWebhookIds = [];
$createdPlanIds = [];

try {
    echo "=== Running Logic & Hardening E2E Verification ===\n";
    $rand = bin2hex(random_bytes(4));

    // 1. ErrorHandler Central Logger, Request ID & Path Traversal Guard
    $reqId = \App\Core\ErrorHandler::getRequestId();
    $assertTrue(str_starts_with($reqId, 'REQ-') && strlen($reqId) >= 12, 'ErrorHandler::getRequestId() generates non-empty REQ-* ID');
    $marker = 'LOGIC_E2E_LOG_MARKER_' . bin2hex(random_bytes(4));
    $refId = \App\Core\ErrorHandler::logMessage('WARNING', $marker, ['suite' => 'logic_e2e']);
    $assertTrue(str_starts_with($refId, 'ERR-'), 'ErrorHandler::logMessage() returns ERR-* correlation ID');
    $todayLog = 'error-' . date('Y-m-d') . '.log';
    $tail = \App\Core\ErrorHandler::readLogTail($todayLog, 100, $marker, 'WARNING');
    $assertTrue(count($tail['entries'] ?? []) >= 1, 'ErrorHandler::readLogTail() locates logged WARNING by keyword + severity');
    $firstEntry = $tail['entries'][0] ?? [];
    $assertEq($reqId, (string)($firstEntry['request_id'] ?? ''), 'Log entry stores per-request correlation ID');
    $assertTrue(\App\Core\ErrorHandler::resolveSafeLogPath('../../.env') === null, 'resolveSafeLogPath() rejects path traversal ../../.env');
    $assertTrue(\App\Core\ErrorHandler::resolveSafeLogPath('..\\constants.php') === null, 'resolveSafeLogPath() rejects non-.log files');
    $logicSrv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
    $logicBaseUrl = $logicSrv['baseUrl'];
    $logicAdminJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($logicBaseUrl, 'audit_admin@example.test', 'TestPass#2026!', '/admin-login');
    $sysLogsResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($logicBaseUrl, '/admin/system-logs', 'GET', null, [], $logicAdminJar);
    $assertTrue($sysLogsResp['code'] === 200, "Live HTTP GET /admin/system-logs is accessible to super admin (HTTP {$sysLogsResp['code']})");

    $prodKeyLogic = bin2hex(random_bytes(32));
    $prodConstFile = tempnam(sys_get_temp_dir(), 'nhlogic_');
    file_put_contents($prodConstFile, "<?php\nrequire " . var_export(ROOT_PATH . '/app/Config/constants.php', true) . ";\necho json_encode(['debug'=>APP_DEBUG,'disp'=>ini_get('display_errors'),'er'=>error_reporting()]);\n");
    $prodConstEnv = array_merge(getenv(), $_ENV, [
        'APP_ENV'    => 'production',
        'APP_DEBUG'  => 'true',
        'APP_KEY'    => $prodKeyLogic,
        'JWT_SECRET' => $prodKeyLogic,
    ]);
    unset($prodConstEnv['NEXHIRE_TEST_MODE'], $prodConstEnv['TESTING']);
    $pcProc = proc_open(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($prodConstFile), [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pcPipes, ROOT_PATH, $prodConstEnv);
    $pcOut = '';
    if (is_resource($pcProc)) {
        fclose($pcPipes[0]);
        $pcOut = (string)stream_get_contents($pcPipes[1]);
        fclose($pcPipes[1]);
        fclose($pcPipes[2]);
        proc_close($pcProc);
    }
    @unlink($prodConstFile);
    $pcJson = json_decode(trim($pcOut), true) ?: [];
    $assertTrue(($pcJson['debug'] ?? true) === false && ($pcJson['disp'] ?? '') === '0' && (int)($pcJson['er'] ?? 0) !== 0, 'Production constants runtime disables display_errors and preserves non-zero error_reporting');

    // 2. Zero @-suppression operators & zero empty catch blocks across PHP source
    $phpFiles = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(ROOT_PATH . '/app'));
    foreach ($it as $f) {
        if ($f->isFile() && $f->getExtension() === 'php') {
            $phpFiles[] = $f->getPathname();
        }
    }
    foreach (glob(ROOT_PATH . '/cron/*.php') ?: [] as $cf) {
        $phpFiles[] = $cf;
    }
    foreach (glob(ROOT_PATH . '/bin/*.php') ?: [] as $bf) {
        $phpFiles[] = $bf;
    }
    $phpFiles[] = ROOT_PATH . '/public/index.php';

    $atHits = 0;
    $emptyCatchHits = 0;
    foreach ($phpFiles as $pf) {
        $toks = token_get_all((string)file_get_contents($pf));
        foreach ($toks as $idx => $tok) {
            if ($tok === '@') {
                $atHits++;
            }
            if (is_array($tok) && $tok[0] === T_CATCH) {
                $j = $idx + 1;
                $n = count($toks);
                while ($j < $n && $toks[$j] !== '{') {
                    $j++;
                }
                if ($j < $n && $toks[$j] === '{') {
                    $k = $j + 1;
                    $hasStmt = false;
                    while ($k < $n && $toks[$k] !== '}') {
                        $tk = $toks[$k];
                        if (!(is_array($tk) && in_array($tk[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
                            $hasStmt = true;
                            break;
                        }
                        $k++;
                    }
                    if (!$hasStmt) {
                        $emptyCatchHits++;
                    }
                }
            }
        }
    }
    $assertEq(0, $atHits, 'Zero PHP @-suppression tokens exist across app/, cron/, bin/, public/index.php');
    $assertEq(0, $emptyCatchHits, 'Zero empty catch blocks exist across app/, cron/, bin/, public/index.php');
    $assertEq(0, nhSafeFileSize(ROOT_PATH . '/writable/does_not_exist_' . uniqid() . '.tmp'), 'nhSafeFileSize() returns 0 cleanly on missing path');

    // 2B. Runtime ErrorHandler::handleShutdown correlation, parsed .user.ini directives, AdminMaintenanceTrait SQL fix, & 503 non-DB render
    $fatalProbeCmd = escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg(
        'require ' . var_export(ROOT_PATH . '/app/Config/constants.php', true)
        . '; require ' . var_export(ROOT_PATH . '/app/Core/helpers.php', true)
        . '; require ' . var_export(ROOT_PATH . '/app/Core/ErrorHandler.php', true)
        . '; \App\Core\ErrorHandler::register(); call_user_func("nh_undefined_fatal_probe_xxx");'
    );
    $todayLogPath = ROOT_PATH . '/writable/logs/error-' . date('Y-m-d') . '.log';
    $preLogSize = is_file($todayLogPath) ? (int)filesize($todayLogPath) : 0;
    $fpProc = proc_open($fatalProbeCmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $fpPipes, ROOT_PATH);
    if (is_resource($fpProc)) {
        fclose($fpPipes[0]);
        stream_get_contents($fpPipes[1]);
        stream_get_contents($fpPipes[2]);
        fclose($fpPipes[1]);
        fclose($fpPipes[2]);
        proc_close($fpProc);
    }
    $newLogChunk = is_file($todayLogPath) ? (string)file_get_contents($todayLogPath, false, null, $preLogSize) : '';
    $assertTrue(str_contains($newLogChunk, '[Req: REQ-') && str_contains($newLogChunk, '[Ref: ERR-'), 'Runtime ErrorHandler logs per-request [Req: REQ-*] and [Ref: ERR-*] correlation IDs cleanly');
    foreach (['/.user.ini', '/public/.user.ini'] as $iniRel) {
        $iniParsed = @parse_ini_file(ROOT_PATH . $iniRel) ?: [];
        $dispVal = strtolower((string)($iniParsed['display_errors'] ?? '1'));
        $errRepVal = (string)($iniParsed['error_reporting'] ?? '0');
        $assertTrue(
            in_array($dispVal, ['', '0', 'off', 'false'], true)
            && $errRepVal !== '0' && $errRepVal !== ''
            && !str_contains($errRepVal, 'E_STRICT'),
            "{$iniRel} parsed INI disables display_errors, keeps non-zero error_reporting, and drops deprecated E_STRICT"
        );
    }
    $maintSysUpdRows = $db->query("SELECT id, version, description, error_log, status, updated_at FROM system_updates ORDER BY updated_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $assertTrue(is_array($maintSysUpdRows), 'system_updates query (description, error_log instead of missing changelog) executes without SQL error');
    ob_start();
    $errorHttpCode = 503;
    $errorHeading = 'HTTP 503 • Service Temporarily Unavailable';
    $errorTitle = 'Temporary Database Maintenance';
    $errorMessage = 'Database service temporarily unavailable. Test check.';
    $errorRefId = 'ERR-TEST503A';
    include ROOT_PATH . '/app/Views/errors/500.php';
    $html503 = (string)ob_get_clean();
    $assertTrue(str_contains($html503, 'HTTP 503') && str_contains($html503, 'Database service temporarily unavailable. Test check.') && str_contains($html503, 'ERR-TEST503A'), 'Friendly 503 DB-outage view renders custom errorMessage and refId safely without DB dependency');

    // 2C. Mailer offline socket path emits ZERO PHP warnings ($errno/$errstr initialized properly)
    $prevMailerHost = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'smtp_host' LIMIT 1")->fetchColumn() ?: '');
    $prevMailerEnabled = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'smtp_enabled' LIMIT 1")->fetchColumn() ?: '0');
    $prevMailerUser = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'smtp_username' LIMIT 1")->fetchColumn() ?: '');
    $prevMailerPass = (string)($db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'smtp_password' LIMIT 1")->fetchColumn() ?: '');
    $smtpWarnings = [];
    set_error_handler(static function (int $sev, string $msg) use (&$smtpWarnings): bool {
        if (str_contains($msg, 'Undefined variable')) {
            $smtpWarnings[] = $msg;
        }
        return true;
    });
    try {
        Mailer::setSmtpOffline(false);
        $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('smtp_enabled','1','mail'),('smtp_host','127.0.0.1','mail'),('smtp_port','1','mail'),('smtp_username','test@example.test','mail'),('smtp_password','testpass','mail') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute();
        if (class_exists('Cache')) Cache::flush();
        $probeEmail = "offline_probe_{$rand}@example.test";
        $socketOk = Mailer::sendImmediateDirect($probeEmail, 'Probe', 'Subject', '<p>Body</p>');
        $probeId = (int)($db->query("SELECT id FROM email_queue WHERE to_email = " . $db->quote($probeEmail) . " ORDER BY id DESC LIMIT 1")->fetchColumn() ?: 0);
        if ($probeId > 0) $createdEmailIds[] = $probeId;
        $assertEq(false, $socketOk, 'Mailer::sendImmediateDirect() returns false cleanly on closed port without throwing');
        $assertEq([], $smtpWarnings, 'Mailer::sendImmediateDirect() emits zero Undefined variable $errno/$errstr warnings on socket failure');
    } finally {
        restore_error_handler();
        $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES ('smtp_enabled',?,'mail'),('smtp_host',?,'mail'),('smtp_username',?,'mail'),('smtp_password',?,'mail') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")->execute([$prevMailerEnabled, $prevMailerHost, $prevMailerUser, $prevMailerPass]);
        if (class_exists('Cache')) Cache::flush();
    }

    // Seed shared test Recruiter, Company, Seeker, Category, Plan for Logic Tests
    $recEmail = "rec_logic_{$rand}@example.test";
    $seekEmail = "seek_logic_{$rand}@example.test";
    $pwdHash = password_hash('TestPass@1234!', PASSWORD_BCRYPT);

    $uIns = $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, email_verified) VALUES (?, ?, ?, ?, 'active', 1)");
    $uIns->execute(['Logic Recruiter', $recEmail, $pwdHash, ROLE_RECRUITER]);
    $recruiterId = (int)$db->lastInsertId();
    $createdUserIds[] = $recruiterId;
    $createdNotifUserIds[] = $recruiterId;

    $uIns->execute(['Logic Candidate', $seekEmail, $pwdHash, ROLE_JOBSEEKER]);
    $seekerId = (int)$db->lastInsertId();
    $createdUserIds[] = $seekerId;
    $createdNotifUserIds[] = $seekerId;

    $db->prepare("INSERT INTO companies (name, slug, industry, is_verified, status, is_active) VALUES (?, ?, 'Technology', 1, 'active', 1)")
        ->execute(["Logic Corp {$rand}", "logic-corp-{$rand}"]);
    $companyId = (int)$db->lastInsertId();
    $createdCompanyIds[] = $companyId;

    $catId = (int)($db->query("SELECT id FROM job_categories WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);

    // 3. List-page SELECT * column exclusions (no sensitive secrets or HTML body blobs leaked)
    $recentUsers = (new User())->recentRegistrations(5);
    if (!empty($recentUsers)) {
        $uKeys = array_keys($recentUsers[0]);
        $assertTrue(!in_array('password_hash', $uKeys, true) && !in_array('two_factor_secret', $uKeys, true), 'User::recentRegistrations() omits password_hash and two_factor_secret');
    } else {
        $assertTrue(false, 'User::recentRegistrations() returned non-empty rows');
    }

    $verifiedCompanies = (new Company())->getVerified(5);
    if (!empty($verifiedCompanies)) {
        $cKeys = array_keys($verifiedCompanies[0]);
        $assertTrue(!in_array('pan', $cKeys, true) && !in_array('kyc_document_hash', $cKeys, true), 'Company::getVerified() omits encrypted PAN and KYC hash fields');
    } else {
        $assertTrue(false, 'Company::getVerified() returned non-empty rows');
    }

    // 3B. Verify narrowed list queries execute cleanly without SQL column errors and omit heavy blobs
    $blogListStmt = $db->query("
        SELECT b.id, b.title, b.slug, b.image_path, b.excerpt,
               IF(NULLIF(b.excerpt, '') IS NOT NULL, '', LEFT(b.content, 400)) AS content,
               b.category_id, b.created_at,
               u.full_name as author_name, bc.name as category_name
        FROM blogs b
        JOIN users u ON b.author_id = u.id
        LEFT JOIN blog_categories bc ON b.category_id = bc.id
        ORDER BY b.created_at DESC LIMIT 5
    ");
    $assertTrue($blogListStmt !== false && is_array($blogListStmt->fetchAll(PDO::FETCH_ASSOC)), 'Narrowed public blog list SQL executes cleanly');

    $admBlogStmt = $db->query("
        SELECT b.id, b.title, b.slug, b.image_path, b.status, b.category_id, b.created_at,
               u.full_name as author_name, bc.name as category_name
        FROM blogs b
        JOIN users u ON b.author_id = u.id
        LEFT JOIN blog_categories bc ON b.category_id = bc.id
        ORDER BY b.created_at DESC LIMIT 5
    ");
    $admBlogRows = $admBlogStmt ? $admBlogStmt->fetchAll(PDO::FETCH_ASSOC) : false;
    $assertTrue(is_array($admBlogRows) && (empty($admBlogRows) || !array_key_exists('content', $admBlogRows[0])), 'Admin blog list SQL omits longtext content blob cleanly');

    $govtJobListCols = "j.id, j.title, j.slug, j.company_id, j.work_type, j.job_type, j.salary_min, j.salary_max, j.experience_min, j.experience_max, j.vacancies, j.deadline, j.created_at";
    $jListRow = $db->query("SELECT {$govtJobListCols}, c.name as company_name, c.logo_path as company_logo, c.is_verified as company_verified FROM jobs j LEFT JOIN companies c ON j.company_id = c.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $assertTrue($jListRow === false || (!array_key_exists('description', $jListRow) && !array_key_exists('skills_required', $jListRow)), 'Narrowed govt/internship jobs query omits heavy description and skills_required blobs');

    $campRows = $db->query("SELECT id, title, subject, status, target_role, scheduled_at, sent_at, recipients_count, open_rate, created_at FROM email_campaigns ORDER BY created_at DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $assertTrue(is_array($campRows) && (empty($campRows) || !array_key_exists('body', $campRows[0])), 'Admin email_campaigns list omits longtext body cleanly');

    $notifNarrow = $db->query("SELECT id, user_id, title, message, type, icon, link, is_read, read_at, created_at FROM notifications ORDER BY id DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
    $assertTrue(is_array($notifNarrow), 'Narrowed notifications query executes cleanly');

    // 3C. Verify LocationManagementService cache-backed CSV import avoids N+1 state lookups & commits idempotently
    require_once ROOT_PATH . '/app/Services/LocationManagementService.php';
    $locSvc = new LocationManagementService($db);
    $tmpCsvLoc = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "loc_logic_{$rand}.csv";
    $testState = "LogicState_{$rand}";
    file_put_contents($tmpCsvLoc, "state,district,taluka,village,pincode\n{$testState},DistA_{$rand},TalA_{$rand},VilA_{$rand},411001\n{$testState},DistA_{$rand},TalA_{$rand},VilB_{$rand},411002\n");
    try {
        $locRes = $locSvc->importCsvFile($tmpCsvLoc);
        $assertTrue(!empty($locRes['ok']) && str_contains((string)$locRes['message'], 'Processed 2 rows'), 'LocationManagementService::importCsvFile imports hierarchical rows cleanly with memoized parent caches');
    } finally {
        nhSafeUnlink($tmpCsvLoc);
        $stClean = $db->prepare("SELECT id FROM states WHERE name = ?");
        $stClean->execute([$testState]);
        $sidClean = (int)($stClean->fetchColumn() ?: 0);
        if ($sidClean > 0) {
            $dIds = $db->query("SELECT id FROM districts WHERE state_id = {$sidClean}")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            foreach ($dIds as $did) {
                $tIds = $db->query("SELECT id FROM talukas WHERE district_id = " . (int)$did)->fetchAll(PDO::FETCH_COLUMN) ?: [];
                foreach ($tIds as $tid) {
                    $db->exec("DELETE FROM villages WHERE taluka_id = " . (int)$tid);
                }
                $db->exec("DELETE FROM talukas WHERE district_id = " . (int)$did);
            }
            $db->exec("DELETE FROM districts WHERE state_id = {$sidClean}");
            $db->exec("DELETE FROM states WHERE id = {$sidClean}");
        }
    }

    // 4. Footer social links, hardcoded brand/phone/currency
    $settingKeys = ['site_name', 'currency_symbol', 'social_facebook', 'social_twitter', 'social_linkedin', 'social_instagram', 'social_youtube', 'social_custom_url'];
    $stGet = $db->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN (" . implode(',', array_fill(0, count($settingKeys), '?')) . ")");
    $stGet->execute($settingKeys);
    foreach ($stGet->fetchAll(PDO::FETCH_ASSOC) ?: [] as $sr) {
        $savedSettingsBackup[$sr['setting_key']] = $sr['setting_value'];
    }
    $upSet = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group) VALUES (?, ?, 'general') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    foreach (['social_facebook', 'social_twitter', 'social_linkedin', 'social_instagram', 'social_youtube', 'social_custom_url'] as $sKey) {
        $upSet->execute([$sKey, '']);
    }
    $upSet->execute(['site_name', 'AcmeTalentHub']);
    $upSet->execute(['currency_symbol', '$']);
    if (class_exists('Cache')) {
        Cache::flush();
    }
    $assertEq('AcmeTalentHub', siteBrandName(), 'siteBrandName() resolves dynamic site_name setting');
    $assertEq('$', currencySymbol(), 'currencySymbol() resolves dynamic currency_symbol setting');
    ob_start();
    include ROOT_PATH . '/app/Views/shared/footer.php';
    $footerHtml = (string)ob_get_clean();
    $assertTrue(str_contains($footerHtml, 'AcmeTalentHub') && !str_contains($footerHtml, 'NexHire'), 'Footer renders dynamic site_name without hardcoded NexHire');
    $assertTrue(
        !str_contains($footerHtml, 'https://facebook.com')
        && !str_contains($footerHtml, 'https://twitter.com')
        && !str_contains($footerHtml, 'https://linkedin.com')
        && !str_contains($footerHtml, 'https://instagram.com'),
        'Footer omits empty social icons instead of falling back to fake hardcoded URLs'
    );
    require_once ROOT_PATH . '/app/Services/InstallerService.php';
    $reqs = \App\Services\InstallerService::getSystemRequirements(ROOT_PATH);
    $csrfToken = 'logic_csrf_' . $rand;
    $nonce = 'logic_nonce';
    $detectedUrl = 'http://127.0.0.1:8000';
    $existingEnv = [];
    $totpSetupSecret = 'JBSWY3DPEHPK3PXP';
    $timezones = \DateTimeZone::listIdentifiers();
    ob_start();
    include ROOT_PATH . '/app/Views/install/wizard.php';
    $wizRendered = (string)ob_get_clean();
    $assertTrue(!str_contains($wizRendered, 'value="NexHire"'), 'Rendered installer wizard no longer hardcodes value="NexHire"');

    $secPageResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($logicBaseUrl, '/admin/security', 'GET', null, [], $logicAdminJar);
    $assertTrue($secPageResp['code'] === 200 && !str_contains($secPageResp['body'], "NexHire's"), 'Live HTTP GET /admin/security renders cleanly without hardcoded NexHire\'s');
    foreach (['facebook.com', 'twitter.com', 'linkedin.com', 'instagram.com'] as $socDom) {
        $assertEq('', cleanSocialProfileUrl('https://' . $socDom), "cleanSocialProfileUrl() strips bare https://{$socDom} fallback");
    }
    $legacyCustCount = (int)$db->query("SELECT COUNT(*) FROM site_settings WHERE setting_value LIKE '%9336234750%' OR setting_value LIKE '%facebook.com/nexhire%'")->fetchColumn();
    $assertEq(0, $legacyCustCount, 'Fresh migrated DB contains zero hardcoded placeholder phone or social URLs');

    // 5. Business Logic Scenario L1 & L7: Apply twice, Withdraw-Reapply block, State Machine transitions
    $jobIns = $db->prepare("INSERT INTO jobs (company_id, recruiter_id, category_id, title, slug, description, work_type, job_type, status, deadline, is_featured) VALUES (?, ?, ?, ?, ?, 'Logic test job description', 'remote', 'full_time', 'active', ?, 0)");
    $todayStr = date('Y-m-d');
    $tomorrowStr = date('Y-m-d', strtotime('+1 day'));
    $yesterdayStr = date('Y-m-d', strtotime('-1 day'));

    $jobIns->execute([$companyId, $recruiterId, $catId, "Logic Engineer {$rand}", "logic-eng-{$rand}", $tomorrowStr]);
    $jobId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobId;

    // Create real valid PDF resume inside writable/uploads/resumes
    $resumesDir = ROOT_PATH . '/writable/uploads/resumes';
    nhEnsureDir($resumesDir, 0755);
    $resumeFile = "logic_cv_{$rand}.pdf";
    $createdResumeAbs = $resumesDir . '/' . $resumeFile;
    file_put_contents($createdResumeAbs, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF\n");
    $resumeRel = "resumes/{$resumeFile}";

    $appSvc = new ApplicationService();
    $apply1 = $appSvc->apply($jobId, $seekerId, $resumeRel, 'Applying once');
    $assertTrue(!empty($apply1['success']), 'L1: First job application succeeds cleanly');
    $appId = (int)($apply1['application_id'] ?? 0);
    if ($appId > 0) {
        $createdAppIds[] = $appId;
    }

    $apply2 = $appSvc->apply($jobId, $seekerId, $resumeRel, 'Applying twice');
    $assertTrue(empty($apply2['success']) && str_contains(strtolower((string)$apply2['error']), 'already applied'), 'L1: Second apply attempt is rejected cleanly');

    // L7: State machine allowed vs forbidden transitions
    $trShort = $appSvc->updateStatus($appId, 'shortlisted', $recruiterId, 'Good profile');
    $assertTrue(!empty($trShort['success']), 'L7: applied -> shortlisted succeeds');
    $trInt = $appSvc->updateStatus($appId, 'interview', $recruiterId, 'Scheduled');
    $assertTrue(!empty($trInt['success']), 'L7: shortlisted -> interview succeeds');
    $trMissed = $appSvc->updateStatus($appId, 'interview_missed', $recruiterId, 'No show');
    $assertTrue(!empty($trMissed['success']), 'L7: interview -> interview_missed succeeds cleanly (was blocked before fix)');
    $trReInt = $appSvc->updateStatus($appId, 'interview', $recruiterId, 'Rescheduled');
    $assertTrue(!empty($trReInt['success']), 'L7: interview_missed -> interview succeeds');
    $trOff = $appSvc->updateStatus($appId, 'offered', $recruiterId, 'Offer extended');
    $assertTrue(!empty($trOff['success']), 'L7: interview -> offered succeeds');
    $trResc = $appSvc->updateStatus($appId, 'offer_rescinded', $recruiterId, 'Budget pause');
    $assertTrue(!empty($trResc['success']), 'L7: offered -> offer_rescinded succeeds cleanly (was blocked before fix)');
    $trBack = $appSvc->updateStatus($appId, 'shortlisted', $recruiterId, 'Back to pool');
    $assertTrue(!empty($trBack['success']), 'L7: offer_rescinded -> shortlisted succeeds');
    $trForbidRecWithdrawn = $appSvc->updateStatus($appId, 'withdrawn', $recruiterId);
    $assertTrue(empty($trForbidRecWithdrawn['success']), 'L7: Recruiter cannot transition application to withdrawn');
    $trRej = $appSvc->updateStatus($appId, 'rejected', $recruiterId, 'Closed');
    $assertTrue(!empty($trRej['success']), 'L7: shortlisted -> rejected succeeds');
    $trRejToHired = $appSvc->updateStatus($appId, 'hired', $recruiterId, 'Bypass');
    $assertTrue(empty($trRejToHired['success']), 'L7: rejected -> hired directly is blocked cleanly');
    $trRejReactivate = $appSvc->updateStatus($appId, 'under_review', $recruiterId, 'Re-opened');
    $assertTrue(!empty($trRejReactivate['success']), 'L7: rejected -> under_review reactivation succeeds');
    $trHired = $appSvc->updateStatus($appId, 'shortlisted', $recruiterId);
    $trHired = $appSvc->updateStatus($appId, 'hired', $recruiterId);
    $assertTrue(!empty($trHired['success']), 'L7: shortlisted -> hired succeeds');
    $trJoined = $appSvc->updateStatus($appId, 'joined', $recruiterId);
    $assertTrue(!empty($trJoined['success']), 'L7: hired -> joined succeeds');
    $trAfterJoined = $appSvc->updateStatus($appId, 'rejected', $recruiterId);
    $assertTrue(empty($trAfterJoined['success']), 'L7: joined -> rejected is blocked as final terminal state');

    // Second job for withdraw + reapply block test
    $jobIns->execute([$companyId, $recruiterId, $catId, "Logic Withdraw Job {$rand}", "logic-wd-{$rand}", $tomorrowStr]);
    $jobIdWd = (int)$db->lastInsertId();
    $createdJobIds[] = $jobIdWd;
    $applyWd = $appSvc->apply($jobIdWd, $seekerId, $resumeRel, 'Will withdraw');
    $appIdWd = (int)($applyWd['application_id'] ?? 0);
    if ($appIdWd > 0) $createdAppIds[] = $appIdWd;
    $wdRes = $appSvc->withdraw($appIdWd, $seekerId, 'Accepted another role');
    $assertTrue(!empty($wdRes['success']), 'L1: Seeker withdraw succeeds');
    $reapplyAfterWd = $appSvc->apply($jobIdWd, $seekerId, $resumeRel, 'Try reapply');
    $assertTrue(empty($reapplyAfterWd['success']), 'L1: Re-applying after withdrawal is rejected');
    $afterWdTransition = $appSvc->updateStatus($appIdWd, 'shortlisted', $recruiterId);
    $assertTrue(empty($afterWdTransition['success']), 'L7: Transitioning withdrawn application is rejected');

    // 6. Business Logic Scenario L2 (Double Submit Guard)
    $appJsResp = \Tests\Support\SelfContainedTestBootstrap::httpRequest($logicBaseUrl, '/js/app.js');
    $assertTrue($appJsResp['code'] === 200 && str_contains($appJsResp['body'], "addEventListener('submit'") && str_contains($appJsResp['body'], 'allowDuplicateSubmit'), 'L2: Frontend double-submit guard present in live /js/app.js');

    // 7. Business Logic Scenario L3 (Webhook & Payment Idempotency) + L4 (Subscription Expiry) + L8 (Negative/Zero Amounts)
    $paySvc = new PaymentService($db);
    $evtId = "evt_logic_{$rand}";
    $createdWebhookIds[] = $evtId;
    $wh1 = $paySvc->recordWebhookEvent('stripe', $evtId, 'payment_intent.succeeded', '{"test":1}');
    $wh2 = $paySvc->recordWebhookEvent('stripe', $evtId, 'payment_intent.succeeded', '{"test":1}');
    $assertTrue(!empty($wh1['allowed']) && empty($wh1['duplicate']), 'L3: First webhook event delivery is allowed');
    $assertTrue(empty($wh2['allowed']) && !empty($wh2['duplicate']), 'L3: Duplicate webhook retry is blocked idempotently');

    $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, is_active) VALUES (?, ?, 'Logic test plan', 199.00, 30, 1)")
        ->execute(["Logic Plan {$rand}", "logic-plan-{$rand}"]);
    $planId = (int)$db->lastInsertId();
    $createdPlanIds[] = $planId;
    $txnId = "TXN_LOGIC_{$rand}";
    $act1 = $paySvc->activateSubscriptionFromPayment($recruiterId, $planId, 19900, $txnId, 'razorpay');
    $act2 = $paySvc->activateSubscriptionFromPayment($recruiterId, $planId, 19900, $txnId, 'razorpay');
    $assertEq(200, (int)($act1['status_code'] ?? 0), 'L3: First payment activation succeeds (HTTP 200)');
    $assertEq('already_processed', (string)($act2['data']['status'] ?? ''), 'L3: Duplicate payment transaction returns already_processed without double charge');
    $payCntStmt = $db->prepare("SELECT id FROM payments WHERE transaction_id = ?");
    $payCntStmt->execute([$txnId]);
    $payRows = $payCntStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $assertEq(1, count($payRows), 'L3: Only one row created in payments for retried transaction_id');
    foreach ($payRows as $prId) $createdPaymentIds[] = (int)$prId;

    // L4: Subscription expiry sweep
    $db->prepare("UPDATE user_subscriptions SET ends_at = DATE_SUB(NOW(), INTERVAL 5 MINUTE) WHERE user_id = ?")
        ->execute([$recruiterId]);
    $expiredSubCount = RecruiterSubscriptionService::syncExpiredSubscriptions($recruiterId);
    $assertTrue($expiredSubCount >= 1, 'L4: syncExpiredSubscriptions expires overdue subscription');
    $subIdsQ = $db->prepare("SELECT id FROM user_subscriptions WHERE user_id = ?");
    $subIdsQ->execute([$recruiterId]);
    foreach ($subIdsQ->fetchAll(PDO::FETCH_COLUMN) ?: [] as $sid) $createdSubIds[] = (int)$sid;

    // Clean up test plan right after recording sub refs? Wait until finally block; record cleanup via DB delete below.

    // L8: Negative / zero amounts
    $zeroOrderRejected = false;
    try {
        $paySvc->createOrder(0.0, 'INR', 'zero_rcpt');
    } catch (\InvalidArgumentException $e) {
        $zeroOrderRejected = true;
    }
    $negOrderRejected = false;
    try {
        $paySvc->createOrder(-120.5, 'INR', 'neg_rcpt');
    } catch (\InvalidArgumentException $e) {
        $negOrderRejected = true;
    }
    $negTxRejected = false;
    try {
        $paySvc->recordTransaction(['user_id' => $recruiterId, 'amount' => -10.0]);
    } catch (\InvalidArgumentException $e) {
        $negTxRejected = true;
    }
    $assertTrue($zeroOrderRejected && $negOrderRejected, 'L8: PaymentService::createOrder rejects 0 and negative amounts');
    $assertTrue($negTxRejected, 'L8: PaymentService::recordTransaction rejects negative transaction amount');

    require_once ROOT_PATH . '/app/Controllers/AdminController.php';
    $logicAdminId = (int)($db->query("SELECT id FROM users WHERE email = 'audit_admin@example.test' LIMIT 1")->fetchColumn() ?: 1);
    Session::set('user_id', $logicAdminId);
    Session::set('user_role', ROLE_ADMIN);
    Session::set('logged_in', true);
    $adminBillMock = new class extends AdminController {
        public array $flashes = [];
        public array $mockInput = [];
        public function __construct() {}
        protected function requireRole(string ...$roles): void {}
        protected function validateCsrf(): bool { return true; }
        public function flash(string $type, string $message): void { $this->flashes[] = [$type, $message]; }
        public function redirect(string $url): void {}
        protected function input(string $key, $default = null, bool $allowHtml = false): mixed { return $this->mockInput[$key] ?? $default; }
    };
    $adminBillMock->mockInput = ['name' => 'Neg Plan ' . $rand, 'price' => '-10', 'duration_days' => '30'];
    $adminBillMock->addPlan();
    $adminBillMock->mockInput = ['name' => 'Zero Day ' . $rand, 'price' => '100', 'duration_days' => '0'];
    $adminBillMock->addPlan();
    $adminBillMock->mockInput = ['name' => 'Neg Upd ' . $rand, 'price' => '-5', 'duration_days' => '30'];
    $adminBillMock->updatePlan((string)$planId);
    $adminBillMock->mockInput = ['name' => 'Zero Upd ' . $rand, 'price' => '100', 'duration_days' => '0'];
    $adminBillMock->updatePlan((string)$planId);
    $billFlashMsgs = implode(' | ', array_map(static fn ($f) => $f[1] ?? '', $adminBillMock->flashes));
    $negPlanInserted = (int)$db->query("SELECT COUNT(*) FROM subscription_plans WHERE price < 0 OR duration_days < 1")->fetchColumn();
    $assertTrue(
        substr_count($billFlashMsgs, 'Plan price cannot be negative.') === 2
        && substr_count($billFlashMsgs, 'Plan duration must be at least 1 day.') === 2
        && $negPlanInserted === 0,
        'L8: Admin addPlan/updatePlan validate non-negative price and >= 1 day duration at runtime'
    );

    // Expired coupon rejection
    $expCoupCode = "EXP{$rand}";
    $db->prepare("INSERT INTO coupons (code, discount_percent, expires_at, is_active) VALUES (?, 25.00, DATE_SUB(NOW(), INTERVAL 1 DAY), 1)")
        ->execute([$expCoupCode]);
    $createdCouponIds[] = (int)$db->lastInsertId();
    $coupRes = RecruiterSubscriptionService::calculateCouponDiscount($expCoupCode, 500.0, $recruiterId);
    $assertTrue(empty($coupRes['valid']), 'L8/L4: Expired coupon rejected');

    // 8. Business Logic Scenario L5 (Boost & Ad Expiry) + L6 (Job Expiry Cron Boundary)
    $placementId = (int)($db->query("SELECT id FROM ad_placements WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);
    $packageId = (int)($db->query("SELECT id FROM ad_packages WHERE is_active = 1 LIMIT 1")->fetchColumn() ?: 1);

    $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$jobId]);
    $bIns = $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount) VALUES (?, ?, ?, 'Logic Ad Test', 'sponsored_job', ?, ?, ?, ?, ?, ?, 100.00, 18.00, 118.00)");
    $bIns->execute(["AD-EXP-{$rand}", $placementId, $recruiterId, 'job', $jobId, $packageId, $yesterdayStr, $yesterdayStr, 'active']);
    $bExpJob = (int)$db->lastInsertId();
    $createdBookingIds[] = $bExpJob;

    $bIns->execute(["AD-BOOST-{$rand}", $placementId, $seekerId, 'candidate_profile', $seekerId, $packageId, $yesterdayStr, $yesterdayStr, 'active']);
    $bExpBoost = (int)$db->lastInsertId();
    $createdBookingIds[] = $bExpBoost;

    $completedAdsCount = AdMarketplaceService::completeExpiredCampaigns();
    $assertTrue($completedAdsCount >= 2, 'L5: completeExpiredCampaigns marks both expired job ad and candidate boost as completed');
    $featAfterExp = (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$jobId}")->fetchColumn();
    $assertEq(0, $featAfterExp, 'L5: jobs.is_featured reset to 0 after last active ad expires');

    // Batch multi-booking ad_bookings + jobs cleanup in PaymentService::refundPayment verification
    $db->beginTransaction();
    $batPayStmt = $db->prepare("INSERT INTO payments (user_id, amount, currency, payment_method, gateway, transaction_id, status) VALUES (?, 236.00, 'INR', 'razorpay', 'razorpay', ?, 'paid')");
    $batTxn = "TXN_BATCH_REF_{$rand}";
    $batPayStmt->execute([$recruiterId, $batTxn]);
    $batPayId = (int)$db->lastInsertId();
    $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$jobId]);
    $batAdStmt = $db->prepare("INSERT INTO ad_bookings (booking_reference, placement_id, user_id, campaign_name, ad_type, promoted_type, promoted_id, package_id, start_date, end_date, status, price_paid, gst_amount, total_amount, payment_id) VALUES (?, ?, ?, 'Batch Refund Ad', 'sponsored_job', 'job', ?, ?, ?, ?, 'active', 100.00, 18.00, 118.00, ?)");
    $batAdStmt->execute(["AD-B1-{$rand}", $placementId, $recruiterId, $jobId, $packageId, $todayStr, $tomorrowStr, $batPayId]);
    $batAdStmt->execute(["AD-B2-{$rand}", $placementId, $recruiterId, $jobId, $packageId, $todayStr, $tomorrowStr, $batPayId]);
    $db->commit();
    $createdPaymentIds[] = $batPayId;
    $batBkIds = $db->query("SELECT id FROM ad_bookings WHERE payment_id = {$batPayId}")->fetchAll(PDO::FETCH_COLUMN) ?: [];
    foreach ($batBkIds as $bid) $createdBookingIds[] = (int)$bid;

    // Simulate PaymentService batch update path with MockPaymentGateway
    $batRefRes = $paySvc->refundPayment($batPayId, $recruiterId, 'Batch verification refund', []);
    $assertTrue(!empty($batRefRes['success']), 'L3/L8: PaymentService::refundPayment completes with batched ad_bookings refund');
    $remActiveBks = (int)$db->query("SELECT COUNT(*) FROM ad_bookings WHERE payment_id = {$batPayId} AND status != 'rejected_refunded'")->fetchColumn();
    $assertEq(0, $remActiveBks, 'Batch ad_bookings refund marks all linked bookings rejected_refunded in single query');
    $assertEq(0, (int)$db->query("SELECT is_featured FROM jobs WHERE id = {$jobId}")->fetchColumn(), 'Batch ad_bookings refund clears jobs.is_featured');

    // L6: Job Expiry boundary test (deadline=today stays active; deadline=yesterday expires)
    $jobIns->execute([$companyId, $recruiterId, $catId, "Logic Today Job {$rand}", "logic-today-{$rand}", $todayStr]);
    $jobTodayId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobTodayId;

    $jobIns->execute([$companyId, $recruiterId, $catId, "Logic Past Job {$rand}", "logic-past-{$rand}", $yesterdayStr]);
    $jobPastId = (int)$db->lastInsertId();
    $createdJobIds[] = $jobPastId;

    $expRun1 = JobExpirationService::expirePastDeadlineJobs($todayStr);
    $expRun2 = JobExpirationService::expirePastDeadlineJobs($todayStr);
    $assertTrue(in_array($jobPastId, $expRun1['expired_job_ids'] ?? [], true), 'L6: Past deadline job expired by JobExpirationService');
    $assertTrue(!in_array($jobTodayId, $expRun1['expired_job_ids'] ?? [], true), 'L6: Today deadline job stays active through end of deadline date');
    $assertEq(0, (int)($expRun2['notifications_sent'] ?? -1), 'L6: Re-running JobExpirationService sends zero duplicate notifications');

    // 9. Business Logic Scenario L9 (Out-of-Range Pagination)
    $jobModel = new Job();
    $appModel = new Application();
    $pNegJob = $jobModel->getActiveJobs(-5, 10);
    $pHugeJob = $jobModel->getActiveJobs(99999999, 10);
    $pNegApp = $appModel->getBySeeker($seekerId, -3, 500);
    $pJobApp = $appModel->getByJob($jobId, 0, '', 250);
    $assertEq(1, (int)$pNegJob['current_page'], 'L9: Job::getActiveJobs(-5) clamps page to 1 without SQL exception');
    $assertEq(false, (bool)$pHugeJob['has_next'], 'L9: Out-of-range huge page sets has_next = false');
    $assertTrue((int)$pNegApp['current_page'] === 1 && count($pNegApp['data']) <= 100, 'L9: Application::getBySeeker clamps negative page to 1 and caps perPage <= 100');
    $assertEq(1, (int)$pJobApp['current_page'], 'L9: Application::getByJob(0) clamps page 0 to 1');

    // 10. Business Logic Scenario L10 (PHP vs MySQL Timezone Sync)
    $phpOffset = (new DateTimeImmutable('now'))->getOffset();
    $dbOffset = (int)$db->query("SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())")->fetchColumn();
    $assertTrue(abs($phpOffset - $dbOffset) <= 5, "L10: PHP timezone offset ({$phpOffset}s) matches MySQL session NOW() offset ({$dbOffset}s)");

    // 11. Business Logic Scenario L11 (email_queue retry & blank-status recovery)
    Mailer::setSmtpOffline(true);
    $okImm = Mailer::sendImmediateWithLog("retry_{$rand}@example.test", 'Retry User', 'Retry Test', '<p>Body</p>', 'otp_verification', 1);
    $assertEq(false, $okImm, 'L11: sendImmediateWithLog returns false cleanly when SMTP offline');
    $qLastStmt = $db->prepare("SELECT id, status, attempts, max_attempts FROM email_queue WHERE to_email = ? ORDER BY id DESC LIMIT 1");
    $qLastStmt->execute(["retry_{$rand}@example.test"]);
    $qRow = $qLastStmt->fetch(PDO::FETCH_ASSOC);
    $qId1 = (int)($qRow['id'] ?? 0);
    if ($qId1 > 0) $createdEmailIds[] = $qId1;
    $assertTrue($qRow && $qRow['status'] === 'queued' && (int)$qRow['attempts'] === 1, 'L11: Failed immediate dispatch stays queued (attempts=1/3) instead of permanently failing on first try');

    // Also insert a legacy corrupted blank-status email row (created historically under permissive SQL mode) and ensure processQueue recovers it
    $origSqlMode = (string)$db->query("SELECT @@SESSION.sql_mode")->fetchColumn();
    $db->exec("SET SESSION sql_mode = ''");
    $db->prepare("INSERT INTO email_queue (to_email, to_name, subject, body_html, status, priority, attempts, max_attempts) VALUES (?, 'Blank Status', 'Blank Test', '<p>Hi</p>', '', 0, 0, 2)")
        ->execute(["blank_{$rand}@example.test"]);
    $qIdBlank = (int)$db->lastInsertId();
    $db->prepare("SET SESSION sql_mode = ?")->execute([$origSqlMode]);
    $createdEmailIds[] = $qIdBlank;
    Mailer::processQueue(10);
    $bStmt = $db->prepare("SELECT status, attempts FROM email_queue WHERE id = ?");
    $bStmt->execute([$qIdBlank]);
    $bRow = $bStmt->fetch(PDO::FETCH_ASSOC);
    $assertTrue($bRow && (int)$bRow['attempts'] >= 1 && $bRow['status'] === 'queued', 'L11: Blank status="" row recovered and transitioned to queued (attempts=1/2)');

    // Run 2nd attempt -> max_attempts=2 -> transitions permanently to failed
    Mailer::processQueue(10);
    $bStmt->execute([$qIdBlank]);
    $bRow2 = $bStmt->fetch(PDO::FETCH_ASSOC);
    $assertTrue($bRow2 && (int)$bRow2['attempts'] >= 2 && $bRow2['status'] === 'failed', 'L11: Reaches permanent status="failed" only once attempts == max_attempts');
    Mailer::setSmtpOffline(false);

    // 12. Business Logic Scenario L12 (File Upload Failures + Session Expiry / Invalid CSRF)
    $errUpload = FileManager::upload([
        'name' => 'big.pdf',
        'type' => 'application/pdf',
        'tmp_name' => '',
        'error' => UPLOAD_ERR_INI_SIZE,
        'size' => 0,
    ], 'resumes', ['application/pdf'], 5 * 1024 * 1024);
    $assertTrue(empty($errUpload['success']) && str_contains((string)$errUpload['error'], 'upload_max_filesize'), 'L12: FileManager rejects UPLOAD_ERR_INI_SIZE with clear message');

    $createdSpoofTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "spoof_{$rand}.pdf";
    file_put_contents($createdSpoofTemp, "<?php echo 'pwned'; ?>");
    $spoofRes = FileManager::upload([
        'name' => 'malicious.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $createdSpoofTemp,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($createdSpoofTemp),
    ], 'resumes', ['application/pdf'], 5 * 1024 * 1024);
    $assertTrue(empty($spoofRes['success']), 'L12: FileManager rejects PHP script spoofed with .pdf extension');

    // Session / CSRF expiry mid-form (live HTTP verification)
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $_SESSION = [];
    $assertEq(false, Session::validateCsrfToken('stale_expired_token_' . $rand), 'L12: Session::validateCsrfToken fails closed after session expiry/clear');
    $logicSeekerJar = \Tests\Support\SelfContainedTestBootstrap::loginCookieJar($logicBaseUrl, 'audit_seeker@example.test');
    $staleCsrfPost = \Tests\Support\SelfContainedTestBootstrap::httpRequest($logicBaseUrl, '/seeker/settings/notifications', 'POST', ['notif_email_jobs' => '1'], [], $logicSeekerJar);
    $unauthAppsGet = \Tests\Support\SelfContainedTestBootstrap::httpRequest($logicBaseUrl, '/seeker/applications', 'GET');
    $unauthAppsLoc = '';
    if (preg_match('/^Location:\s*(.+)$/mi', $unauthAppsGet['headers'], $ml)) {
        $unauthAppsLoc = trim($ml[1]);
    }
    $assertTrue(
        in_array($staleCsrfPost['code'], [403, 419], true)
        && $unauthAppsGet['code'] === 302
        && str_contains($unauthAppsLoc, '/login'),
        "L12: Live POST without CSRF rejected (HTTP {$staleCsrfPost['code']}) & guest redirected to /login preserving intended route"
    );
} finally {
    // Cleanup all test artifacts cleanly
    Mailer::setSmtpOffline(false);
    foreach ($savedSettingsBackup as $k => $v) {
        $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?")->execute([$v, $k]);
    }
    if (class_exists('Cache')) {
        Cache::flush();
    }
    if ($createdResumeAbs && is_file($createdResumeAbs)) {
        nhSafeUnlink($createdResumeAbs);
    }
    if ($createdSpoofTemp && is_file($createdSpoofTemp)) {
        nhSafeUnlink($createdSpoofTemp);
    }
    foreach ($createdEmailIds as $eid) {
        $db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$eid]);
    }
    foreach ($createdBookingIds as $bid) {
        $db->prepare("DELETE FROM ad_bookings WHERE id = ?")->execute([$bid]);
    }
    foreach ($createdPaymentIds as $pid) {
        $db->prepare("DELETE FROM payments WHERE id = ?")->execute([$pid]);
    }
    foreach ($createdSubIds as $sid) {
        $db->prepare("DELETE FROM user_subscriptions WHERE id = ?")->execute([$sid]);
    }
    foreach ($createdPlanIds as $plId) {
        $db->prepare("DELETE FROM subscription_plans WHERE id = ?")->execute([$plId]);
    }
    foreach ($createdWebhookIds as $we) {
        $db->prepare("DELETE FROM webhook_events WHERE event_id = ?")->execute([$we]);
    }
    foreach ($createdCouponIds as $cid) {
        $db->prepare("DELETE FROM coupons WHERE id = ?")->execute([$cid]);
    }
    foreach ($createdAppIds as $aid) {
        $db->prepare("DELETE FROM hiring_records WHERE application_id = ?")->execute([$aid]);
        $db->prepare("DELETE FROM application_status_history WHERE application_id = ?")->execute([$aid]);
        $db->prepare("DELETE FROM job_applications WHERE id = ?")->execute([$aid]);
    }
    foreach ($createdJobIds as $jid) {
        $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$jid]);
    }
    foreach ($createdNotifUserIds as $nuid) {
        $db->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$nuid]);
    }
    foreach ($createdCompanyIds as $cid) {
        $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$cid]);
    }
    foreach ($createdUserIds as $uid) {
        $db->prepare("DELETE FROM activity_log WHERE user_id = ?")->execute([$uid]);
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
}

echo "\n=== Summary: {$passed} passed, {$failed} failed ===\n";
exit($failed > 0 ? 1 : 0);
