<?php
/**
 * NexHire - Dynamic Admin Controls E2E Verification Suite
 * Covers Items 1–6:
 * 1. Multi-Currency Formatting, PhonePe INR Auto-Gating, Webhook Currency Check, & Dynamic min_job_salary
 * 2. Dynamic /site.webmanifest & /manifest.json Generation + Custom Push Welcome Copy
 * 3. Full White-Label Brand Switching (Chatbot, Calendar Invites, Seeded Core Email Templates, Notifications)
 * 4. CMS Pages Table Overrides (/about, /privacy-policy, /page/{slug}) + XSS Sanitization + Sitemap Sync
 * 5. Global Feature Module On/Off Switches (HTTP 404 Guard, Menu Filtering, Sitemap Filtering)
 * 6. Runtime Policy Limits & Role/User Sidebar Visibility (Security Shield, Customizer Policies, Team Seats, Admin Tiers, Per-User Overrides)
 */

define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Container.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Core/SchemaService.php';
require_once dirname(__DIR__, 2) . '/app/Core/SeoService.php';
require_once dirname(__DIR__, 2) . '/app/Core/StateManager.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/TwoFactorService.php';
require_once dirname(__DIR__, 2) . '/app/Services/PaymentService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AdMarketplaceService.php';
require_once dirname(__DIR__, 2) . '/app/Services/CalendarInviteService.php';
require_once dirname(__DIR__, 2) . '/app/Services/EmailService.php';
require_once dirname(__DIR__, 2) . '/app/Services/SubscriptionService.php';
require_once dirname(__DIR__, 2) . '/app/Services/DataTransferService.php';
require_once dirname(__DIR__, 2) . '/app/Services/WebPushService.php';
require_once dirname(__DIR__, 2) . '/app/Contracts/PaymentGatewayInterface.php';
require_once dirname(__DIR__, 2) . '/app/Contracts/AIServiceInterface.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/MockPaymentGateway.php';
require_once dirname(__DIR__, 2) . '/app/Services/Adapters/MockAIService.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/ChatbotController.php';
require_once dirname(__DIR__, 2) . '/app/Controllers/NotificationController.php';

$passCount = 0;
$failCount = 0;

function assertDyn(bool $cond, string $name, string $detail = ''): void {
    global $passCount, $failCount;
    if ($cond) {
        echo "  [\033[32mPASS\033[0m] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
        $passCount++;
    } else {
        echo "  [\033[31mFAIL\033[0m] {$name}" . ($detail ? " ({$detail})" : "") . "\n";
        $failCount++;
    }
}

function setDbSetting(PDO $db, string $key, string $val): void {
    $stmt = $db->prepare("
        INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description)
        VALUES (?, ?, 'general', 'text', 'test')
        ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
    ");
    $stmt->execute([$key, $val]);
    if (function_exists('getSetting')) {
        getSetting($key, $val, true);
    }
    if (class_exists('Cache')) {
        Cache::forget('site_settings_all');
        Cache::forgetByPrefix('site_settings_');
        Cache::forget('public_manifest_json');
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
    }
}

function httpReqDyn(string $url, string $cookieHeader = ''): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
    ];
    if ($cookieHeader !== '') {
        $opts[CURLOPT_HTTPHEADER] = ['Cookie: ' . $cookieHeader];
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrLen = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $headers = $raw !== false ? substr($raw, 0, $hdrLen) : '';
    $body    = $raw !== false ? substr($raw, $hdrLen) : '';
    return ['code' => $code, 'headers' => $headers, 'body' => $body];
}

function httpPostDyn(string $url, array $postFields, string $cookieHeader = '', array $extraHeaders = []): array {
    $ch = curl_init($url);
    $headers = $extraHeaders;
    if ($cookieHeader !== '') {
        $headers[] = 'Cookie: ' . $cookieHeader;
    }
    $isJson = false;
    foreach ($headers as $h) {
        if (stripos($h, 'Content-Type: application/json') !== false) {
            $isJson = true;
            break;
        }
    }
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $isJson ? json_encode($postFields) : http_build_query($postFields),
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
    ];
    if (!empty($headers)) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrLen = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    $headers = $raw !== false ? substr($raw, 0, $hdrLen) : '';
    $body    = $raw !== false ? substr($raw, $hdrLen) : '';
    return ['code' => $code, 'headers' => $headers, 'body' => $body];
}

$db = getDB();

// Capture original setting values to restore cleanly on exit
$keysToRestore = [
    'currency', 'currency_symbol', 'currency_locale', 'min_job_salary', 'site_name', 'site_tagline',
    'theme_primary_color', 'pwa_enabled', 'payment_gateway', 'payment_phonepe_enabled',
    'phonepe_merchant_id', 'phonepe_salt_key', 'module_communities_enabled', 'module_tools_enabled',
    'module_resume_builder_enabled', 'module_interview_questions_enabled', 'module_salary_insights_enabled',
    'module_govt_jobs_enabled', 'module_internships_enabled', 'module_ads_enabled', 'module_profile_boost_enabled',
    'advertising_enabled', 'jobseeker_ads_enabled', 'web_push_welcome_title', 'web_push_welcome_body', 'company_cin',
    'pwa_app_name', 'pwa_short_name', 'pwa_description', 'pwa_start_url', 'pwa_display',
    'pwa_theme_color', 'pwa_background_color', 'pwa_offline_cache_enabled', 'site_favicon',
    'seo_meta_title', 'seo_meta_description', 'hero_subtitle', 'homepage_hero_subtitle',
    'footer_cta_subtitle', 'cta_box_subtitle', 'footer_about_text', 'chatbot_name',
    'chatbot_greeting', 'calendar_organizer_name', 'hub_subtitle', 'robots_txt_content',
    'contact_email', 'support_email', 'contact_address', 'calendar_organizer_email', 'vapid_subject',
    'module_blogs_enabled', 'module_faqs_enabled',
    'site_timezone', 'items_per_page', 'admin_items_per_page', 'max_login_attempts', 'lockout_duration_minutes',
    'otp_expiry_minutes', 'session_timeout_minutes', 'remember_me_days', 'max_resume_mb', 'max_image_mb',
    'max_doc_mb', 'allowed_upload_extensions', 'ai_rate_limit_per_min', 'chatbot_rate_limit_per_min',
    'role_sidebar_hidden_jobseeker', 'role_sidebar_hidden_recruiter', 'role_sidebar_hidden_admin',
    'home_section_order', 'home_section_hero_enabled', 'home_section_hiring_banner_enabled', 'home_section_cta_enabled',
    'footer_col_order', 'footer_col1_title', 'footer_col2_title', 'footer_col3_title',
    'footer_col1_enabled', 'footer_col2_enabled', 'footer_col3_enabled'
];
$origSettings = [];
$inClause = implode(',', array_fill(0, count($keysToRestore), '?'));
$origStmt = $db->prepare("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ({$inClause})");
$origStmt->execute($keysToRestore);
foreach ($origStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $origSettings[$r['setting_key']] = $r['setting_value'];
}

// Start isolated ephemeral test server targeting same DB_NAME
$testPort = 8099;
$envVars = [];
foreach (array_merge(getenv(), $_ENV, $_SERVER) as $ek => $ev) {
    if (is_string($ek) && is_scalar($ev)) {
        $envVars[$ek] = (string)$ev;
    }
}
$envVars['APP_ENV'] = 'testing';
$envVars['NEXHIRE_TEST_MODE'] = '1';
$envVars['DB_NAME'] = DB_NAME;
$envVars['DB_TEST_NAME'] = DB_NAME;
$logPath = dirname(__DIR__, 2) . '/writable/logs/test_dyn_server.log';
@unlink($logPath);
$descSpec = [0 => ['pipe', 'r'], 1 => ['file', $logPath, 'a'], 2 => ['file', $logPath, 'a']];
$phpBin = defined('PHP_BINARY') && PHP_BINARY ? '"' . PHP_BINARY . '"' : 'php';
$srvCmd = "{$phpBin} -S 127.0.0.1:{$testPort} -t public public/index.php";
$srvProc = proc_open($srvCmd, $descSpec, $pipes, dirname(__DIR__, 2), $envVars);
if (isset($pipes[0]) && is_resource($pipes[0])) {
    fclose($pipes[0]);
}
for ($w = 0; $w < 25; $w++) {
    usleep(120000);
    $fp = @fsockopen('127.0.0.1', $testPort, $en, $es, 0.5);
    if ($fp) {
        fclose($fp);
        break;
    }
}

$customSlug = 'e2e-dyn-policy-' . bin2hex(random_bytes(3));
$httpSlug   = 'e2e-http-cms-' . bin2hex(random_bytes(3));
$section9TestSlugs = ['privacy-policy', 'contact'];
$section9OrigPages = [];
foreach ($section9TestSlugs as $s9s) {
    $st9 = $db->prepare("SELECT * FROM pages WHERE slug = ? LIMIT 1");
    $st9->execute([$s9s]);
    $section9OrigPages[$s9s] = $st9->fetch(PDO::FETCH_ASSOC) ?: null;
}
$tempOtpEmail = 'e2e_otp_' . bin2hex(random_bytes(3)) . '@example.com';
$tempAdminEmail = 'e2e_dyn_admin_' . bin2hex(random_bytes(3)) . '@example.com';
$tempSeekerEmail = 'e2e_dyn_seeker_' . bin2hex(random_bytes(3)) . '@example.com';
$tempScopedAdminEmail = 'e2e_scoped_admin_' . bin2hex(random_bytes(3)) . '@example.com';
$tempRecOwnerEmail = 'e2e_rec_owner_' . bin2hex(random_bytes(3)) . '@example.com';
$tempRecInterviewerEmail = 'e2e_rec_interviewer_' . bin2hex(random_bytes(3)) . '@example.com';
$tempAdminId = null;
$tempSeekerId = null;
$tempScopedAdminId = null;
$tempRecOwnerId = null;
$tempRecInterviewerId = null;
$tempCompanyId = null;
$tempMenuId = null;
$tempSessFile = null;
$tempSeekerSessFile = null;
$tempScopedAdminSessFile = null;
$tempInterviewerSessFile = null;
$tempSec11Files = [];
$cleanupDone = false;
$cleanup = static function () use ($db, $origSettings, $keysToRestore, $customSlug, $httpSlug, $section9TestSlugs, $section9OrigPages, $tempOtpEmail, $tempAdminEmail, $tempSeekerEmail, $tempScopedAdminEmail, $tempRecOwnerEmail, $tempRecInterviewerEmail, &$tempAdminId, &$tempSeekerId, &$tempScopedAdminId, &$tempRecOwnerId, &$tempRecInterviewerId, &$tempCompanyId, &$tempMenuId, &$tempSessFile, &$tempSeekerSessFile, &$tempScopedAdminSessFile, &$tempInterviewerSessFile, &$tempSec11Files, &$srvProc, &$cleanupDone): void {
    if ($cleanupDone) return;
    $cleanupDone = true;
    try {
        foreach ($keysToRestore as $k) {
            if (array_key_exists($k, $origSettings)) {
                setDbSetting($db, $k, (string)$origSettings[$k]);
            } else {
                $db->prepare("DELETE FROM site_settings WHERE setting_key = ?")->execute([$k]);
            }
        }
        $db->prepare("DELETE FROM pages WHERE slug IN (?, ?)")->execute([$customSlug, $httpSlug]);
        foreach ($section9TestSlugs as $s9s) {
            $origRow = $section9OrigPages[$s9s] ?? null;
            if ($origRow) {
                $db->prepare("UPDATE pages SET title=?, subtitle=?, version_label=?, content=?, meta_title=?, meta_description=?, status=? WHERE id=?")
                    ->execute([$origRow['title'], $origRow['subtitle'], $origRow['version_label'], $origRow['content'], $origRow['meta_title'], $origRow['meta_description'], $origRow['status'], $origRow['id']]);
            } else {
                $db->prepare("DELETE FROM pages WHERE slug = ?")->execute([$s9s]);
            }
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onCmsPageMutated($s9s);
            }
        }
        if ($tempMenuId !== null) {
            $db->prepare("DELETE FROM menus WHERE id = ?")->execute([$tempMenuId]);
        }
        $db->prepare("DELETE FROM email_queue WHERE to_email = ?")->execute([$tempOtpEmail]);
        $db->prepare("DELETE FROM otp_codes WHERE identifier = ?")->execute([$tempOtpEmail]);
        $db->prepare("DELETE FROM payments WHERE transaction_id LIKE 'TXN_MCUR_E2E_%'")->execute();
        foreach (array_filter([$tempRecInterviewerId, $tempRecOwnerId]) as $rid) {
            $db->prepare("DELETE FROM company_team_members WHERE user_id = ?")->execute([$rid]);
            $db->prepare("DELETE FROM recruiter_profiles WHERE user_id = ?")->execute([$rid]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$rid]);
        }
        $db->prepare("DELETE FROM users WHERE email IN (?, ?)")->execute([$tempRecOwnerEmail, $tempRecInterviewerEmail]);
        if ($tempCompanyId !== null) {
            $db->prepare("DELETE FROM companies WHERE id = ?")->execute([$tempCompanyId]);
        }
        if ($tempScopedAdminId !== null) {
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tempScopedAdminId]);
        } else {
            $db->prepare("DELETE FROM users WHERE email = ?")->execute([$tempScopedAdminEmail]);
        }
        if ($tempAdminId !== null) {
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tempAdminId]);
        } else {
            $db->prepare("DELETE FROM users WHERE email = ?")->execute([$tempAdminEmail]);
        }
        if ($tempSeekerId !== null) {
            $db->prepare("DELETE FROM jobseeker_profiles WHERE user_id = ?")->execute([$tempSeekerId]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$tempSeekerId]);
        } else {
            $db->prepare("DELETE FROM users WHERE email = ?")->execute([$tempSeekerEmail]);
        }
        foreach ([$tempSessFile, $tempSeekerSessFile, $tempScopedAdminSessFile, $tempInterviewerSessFile] as $sf) {
            if ($sf && file_exists($sf)) {
                @unlink($sf);
            }
        }
        foreach ($tempSec11Files as $f) {
            if ($f && file_exists($f)) {
                @unlink($f);
            }
        }
        if (function_exists('clearMenuCache')) {
            clearMenuCache();
        }
        if (function_exists('clearUserSidebarCache')) {
            clearUserSidebarCache();
        }
        if (class_exists('AdminScopeService')) {
            AdminScopeService::clearUserContextCache();
        }
        if (function_exists('applyConfiguredTimezone')) {
            applyConfiguredTimezone();
        }
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onSettingsMutated();
            CacheInvalidator::onCmsPageMutated($customSlug);
            CacheInvalidator::onCmsPageMutated($httpSlug);
        }
    } catch (\Throwable $e) {}
    if ($srvProc) {
        $st = proc_get_status($srvProc);
        if (!empty($st['pid'])) {
            @exec("taskkill /F /T /PID " . (int)$st['pid'] . " 2>&1");
        }
        @proc_terminate($srvProc);
        @proc_close($srvProc);
        $srvProc = null;
    }
};
register_shutdown_function($cleanup);

// Prepare temporary authenticated Admin HTTP session BEFORE any echo/output (headers_sent=false)
$tempTotpEnc = TwoFactorService::encryptSecret('KFKBAHLKHYWP3TME');
$db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, two_factor_enabled, two_factor_secret, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'admin', 'active', 1, NOW(), 1, NOW(), 1, 1, ?, NOW(), NOW())
")->execute([
    'E2E Dyn Admin',
    $tempAdminEmail,
    '99988' . random_int(10000, 99999),
    password_hash('AdminTest#2026!', PASSWORD_BCRYPT),
    $tempTotpEnc
]);
$tempAdminId = (int)$db->lastInsertId();
$adminUserRow = $db->query("SELECT * FROM users WHERE id = {$tempAdminId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);

if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
Session::start();
Session::login($adminUserRow);
$csrfToken = Session::csrfToken();
$adminSessId = session_id();
$sessDir = rtrim((string)ini_get('session.save_path') ?: (dirname(__DIR__, 2) . '/writable/session'), '/\\');
$tempSessFile = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $adminSessId;
session_write_close();
$_SESSION = [];
$sessName = defined('SESSION_NAME') ? SESSION_NAME : session_name();
$adminCookie = $sessName . '=' . $adminSessId;

// Also prepare temporary Job Seeker session for protected Resume Builder / AI Tools module checks
$db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'jobseeker', 'active', 1, NOW(), 1, NOW(), 1, NOW(), NOW())
")->execute([
    'E2E Dyn Seeker',
    $tempSeekerEmail,
    '99977' . random_int(10000, 99999),
    password_hash('SeekerTest#2026!', PASSWORD_BCRYPT)
]);
$tempSeekerId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO jobseeker_profiles (user_id) VALUES (?)")->execute([$tempSeekerId]);
$seekerUserRow = $db->query("SELECT * FROM users WHERE id = {$tempSeekerId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
session_id(bin2hex(random_bytes(16)));
Session::start();
Session::login($seekerUserRow);
$seekerSessId = session_id();
$tempSeekerSessFile = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $seekerSessId;
session_write_close();
$_SESSION = [];
$seekerCookie = $sessName . '=' . $seekerSessId;

// Also prepare temporary Finance-Scoped Admin & Recruiter Interviewer Team Seat BEFORE echo/output
$db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, admin_tier, two_factor_enabled, two_factor_secret, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'admin', 'active', 1, NOW(), 1, NOW(), 1, 'finance_admin', 1, ?, NOW(), NOW())
")->execute([
    'E2E Finance Admin',
    $tempScopedAdminEmail,
    '99966' . random_int(10000, 99999),
    password_hash('FinanceAdmin#2026!', PASSWORD_BCRYPT),
    $tempTotpEnc
]);
$tempScopedAdminId = (int)$db->lastInsertId();
$scopedAdminRow = $db->query("SELECT * FROM users WHERE id = {$tempScopedAdminId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
session_id(bin2hex(random_bytes(16)));
Session::start();
Session::login($scopedAdminRow);
$scopedAdminSessId = session_id();
$tempScopedAdminSessFile = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $scopedAdminSessId;
session_write_close();
$_SESSION = [];
$scopedAdminCookie = $sessName . '=' . $scopedAdminSessId;

// Company + Owner + Interviewer team seat
$compSlug = 'e2e-team-co-' . bin2hex(random_bytes(3));
$db->prepare("INSERT INTO companies (name, slug, status, is_verified, kyc_status) VALUES (?, ?, 'active', 1, 'verified')")
    ->execute(['E2E Team Scope Co', $compSlug]);
$tempCompanyId = (int)$db->lastInsertId();

$db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'recruiter', 'active', 1, NOW(), 1, NOW(), 1, NOW(), NOW())
")->execute([
    'E2E Team Owner',
    $tempRecOwnerEmail,
    '99955' . random_int(10000, 99999),
    password_hash('RecOwner#2026!', PASSWORD_BCRYPT)
]);
$tempRecOwnerId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?)")->execute([$tempRecOwnerId, $tempCompanyId]);
$db->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, ?, 'E2E Team Owner', 'owner', 'active', NOW(), NOW())")
    ->execute([$tempCompanyId, $tempRecOwnerId, $tempRecOwnerId, $tempRecOwnerEmail]);

$db->prepare("
    INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, created_at, updated_at)
    VALUES (?, ?, ?, ?, 'recruiter', 'active', 1, NOW(), 1, NOW(), 1, NOW(), NOW())
")->execute([
    'E2E Interviewer Seat',
    $tempRecInterviewerEmail,
    '99944' . random_int(10000, 99999),
    password_hash('RecInterviewer#2026!', PASSWORD_BCRYPT)
]);
$tempRecInterviewerId = (int)$db->lastInsertId();
$db->prepare("INSERT INTO recruiter_profiles (user_id, company_id) VALUES (?, ?)")->execute([$tempRecInterviewerId, $tempCompanyId]);
$db->prepare("INSERT INTO company_team_members (company_id, user_id, invited_by, email, full_name, team_role, status, invited_at, accepted_at) VALUES (?, ?, ?, ?, 'E2E Interviewer Seat', 'interviewer', 'active', NOW(), NOW())")
    ->execute([$tempCompanyId, $tempRecInterviewerId, $tempRecOwnerId, $tempRecInterviewerEmail]);
$interviewerRow = $db->query("SELECT * FROM users WHERE id = {$tempRecInterviewerId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
session_id(bin2hex(random_bytes(16)));
Session::start();
Session::login($interviewerRow);
$interviewerSessId = session_id();
$tempInterviewerSessFile = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $interviewerSessId;
session_write_close();
$_SESSION = [];
$interviewerCookie = $sessName . '=' . $interviewerSessId;

echo "========================================================================\n";
echo " NexHire Dynamic Admin Controls Verification Suite (Items 1-6)\n";
echo "========================================================================\n\n";

try {
    // ---------------------------------------------------------
    // 1. MULTI-CURRENCY, PHONEPE INR CHECK & SALARY FLOOR
    // ---------------------------------------------------------
    echo "--- Section 1: Multi-Currency & Dynamic Salary Floor ---\n";
    setDbSetting($db, 'currency', 'USD');
    setDbSetting($db, 'currency_symbol', '$');
    setDbSetting($db, 'currency_locale', 'en-US');
    setDbSetting($db, 'min_job_salary', '2500');
    setDbSetting($db, 'payment_phonepe_enabled', '1');
    setDbSetting($db, 'phonepe_merchant_id', 'M_TEST_123');
    setDbSetting($db, 'phonepe_salt_key', 'salt_test_abc');

    assertDyn(currencyCode() === 'USD', 'currencyCode() returns USD');
    assertDyn(currencySymbol() === '$', 'currencySymbol() returns $');
    assertDyn(currencyLocale() === 'en-US', 'currencyLocale() returns en-US');
    assertDyn(formatCurrency(1234.5) === '$1,234.50', 'formatCurrency(1234.5) outputs $1,234.50');
    $negFormatted = formatCurrency(-99);
    assertDyn($negFormatted === '-$99.00', 'formatCurrency(-99) handles negative values cleanly', 'got: ' . $negFormatted);

    assertDyn(!PaymentService::isGatewayEnabled('phonepe'), 'PhonePe gateway auto-disabled when currency is USD (INR-only)');
    setDbSetting($db, 'currency', 'INR');
    setDbSetting($db, 'currency_symbol', '₹');
    assertDyn(PaymentService::isGatewayEnabled('phonepe'), 'PhonePe gateway enabled cleanly when currency is INR');
    setDbSetting($db, 'currency', 'USD');
    setDbSetting($db, 'currency_symbol', '$');

    $subEnriched = SubscriptionService::enrichSubscriptions([['price' => 499, 'status' => 'active', 'starts_at' => '2026-01-01', 'ends_at' => '2027-01-01']]);
    assertDyn(str_starts_with($subEnriched[0]['formatted_price'] ?? '', '$'), 'SubscriptionService::enrichSubscriptions formats with configured symbol ($)');

    $state = \App\Core\StateManager::getInitialState();
    assertDyn(($state['currency']['symbol'] ?? '') === '$' && ($state['currency']['locale'] ?? '') === 'en-US', 'StateManager hydrates dynamic currency symbol & locale for JS');

    $salTestCtrl = new class extends Controller {
        public function testSal($v, $min = null) { return $this->sanitizeSalary($v, $min); }
    };
    assertDyn($salTestCtrl->testSal(1500) === 2500.0, 'Controller::sanitizeSalary clamps to dynamic min_job_salary=2500');
    setDbSetting($db, 'min_job_salary', '500');
    assertDyn($salTestCtrl->testSal(1500) === 1500.0, 'Controller::sanitizeSalary allows 1500 when Admin lowers min_job_salary=500');

    // Live HTTP verification that PaymentWebhookController checks dynamic configured currency (rejecting 'inr' when USD is active)
    $origStripeWhSec = $db->query("SELECT setting_value FROM site_settings WHERE setting_key = 'stripe_webhook_secret' LIMIT 1")->fetchColumn();
    $dynStripeSec = 'whsec_dyn_' . bin2hex(random_bytes(8));
    $encDynStripe = function_exists('encryptSettingSecret') ? encryptSettingSecret($dynStripeSec) : $dynStripeSec;
    setDbSetting($db, 'stripe_webhook_secret', $encDynStripe);
    $whEvtPayload = json_encode([
        'id'   => 'evt_dyn_curr_' . bin2hex(random_bytes(4)),
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => 'pi_dyn_1', 'amount' => 1000, 'amount_received' => 1000, 'currency' => 'inr', 'metadata' => ['user_id' => 1, 'plan_id' => 1]]],
    ]);
    $whTs = time();
    $whSig = "t={$whTs},v1=" . hash_hmac('sha256', "{$whTs}.{$whEvtPayload}", $dynStripeSec);
    $chWh = curl_init("http://127.0.0.1:{$testPort}/webhook/stripe");
    curl_setopt_array($chWh, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $whEvtPayload,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Stripe-Signature: ' . $whSig],
        CURLOPT_TIMEOUT        => 10,
    ]);
    $whRawBody = (string)curl_exec($chWh);
    $whCodeStatus = (int)curl_getinfo($chWh, CURLINFO_HTTP_CODE);
    curl_close($chWh);
    if ($origStripeWhSec === false) {
        $db->prepare("DELETE FROM site_settings WHERE setting_key = 'stripe_webhook_secret'")->execute();
        Cache::forget('site_settings_all');
    } else {
        setDbSetting($db, 'stripe_webhook_secret', (string)$origStripeWhSec);
    }
    assertDyn(
        $whCodeStatus === 400 && str_contains(strtolower($whRawBody), 'currency'),
        'Live POST /webhook/stripe enforces configured currency (USD) and rejects INR mismatch (HTTP ' . $whCodeStatus . ')'
    );

    // ---------------------------------------------------------
    // 2. DYNAMIC PWA MANIFEST & WHITE-LABEL BRANDING
    // ---------------------------------------------------------
    echo "\n--- Section 2: Dynamic PWA Manifest & White-Label Brand ---\n";
    setDbSetting($db, 'site_name', 'TalentPulse');
    setDbSetting($db, 'site_tagline', 'Smart Global Hiring');
    setDbSetting($db, 'theme_primary_color', '#112233');
    setDbSetting($db, 'pwa_enabled', '1');
    CacheInvalidator::onSettingsMutated();

    $manRes = httpReqDyn("http://127.0.0.1:{$testPort}/site.webmanifest");
    $manJson = json_decode($manRes['body'], true);
    assertDyn($manRes['code'] === 200 && is_array($manJson), 'Live /site.webmanifest returns HTTP 200 valid JSON', 'HTTP ' . $manRes['code']);
    assertDyn(str_contains($manRes['headers'], 'application/manifest+json'), '/site.webmanifest emits application/manifest+json Content-Type');
    assertDyn(($manJson['short_name'] ?? '') === 'TalentPulse' && ($manJson['theme_color'] ?? '') === '#112233', '/site.webmanifest reflects live Admin site_name & theme_primary_color', 'got: ' . json_encode($manJson));

    $man2Res = httpReqDyn("http://127.0.0.1:{$testPort}/manifest.json");
    $man2Json = json_decode($man2Res['body'], true);
    assertDyn($man2Res['code'] === 200 && ($man2Json['short_name'] ?? '') === 'TalentPulse', 'Live /manifest.json returns synced dynamic manifest');

    $favEnabled = renderFaviconTags();
    setDbSetting($db, 'pwa_enabled', '0');
    $favDisabled = renderFaviconTags();
    setDbSetting($db, 'pwa_enabled', '1');
    assertDyn(str_contains($favEnabled, 'rel="manifest"') && !str_contains($favDisabled, 'rel="manifest"'), 'renderFaviconTags toggles manifest link tag via pwa_enabled');

    // CalendarInviteService uses dynamic site_name slug in UID & location fallback
    $icsText = CalendarInviteService::buildIcsContent([
        'id' => 777,
        'job_title' => 'Backend Engineer',
        'company_name' => 'Acme Co',
        'scheduled_at' => '2026-12-20 15:00:00',
        'type' => 'phone',
    ]);
    assertDyn(str_contains($icsText, 'UID:talentpulse-interview-777@'), 'CalendarInviteService .ics UID reflects custom site_name');

    // ChatbotController heuristic reflects custom site_name
    $cb = new ChatbotController();
    $rm = new ReflectionMethod(ChatbotController::class, 'getLocalHeuristicResponse');
    $rm->setAccessible(true);
    $cbRes = $rm->invoke($cb, 'hello', null, 'Guest');
    assertDyn(str_contains($cbRes['reply'] ?? '', 'TalentPulse') && !str_contains($cbRes['reply'] ?? '', 'NexHire'), 'ChatbotController dynamically uses site_name instead of hardcoded NexHire');

    // Email templates seeded & EmailService::sendPaymentReceiptEmail works without undefined formatCurrency
    $tplStmt = $db->query("SELECT template_key FROM email_templates WHERE is_active = 1");
    $activeTpls = $tplStmt->fetchAll(PDO::FETCH_COLUMN);
    foreach (['welcome', 'otp', 'application_status', 'interview_invite', 'payment_receipt', 'referral_reward'] as $reqTpl) {
        assertDyn(in_array($reqTpl, $activeTpls, true), "Core email template '{$reqTpl}' exists & is active in email_templates");
    }

    // ---------------------------------------------------------
    // 3. CMS LEGAL/STATIC PAGES & OVERRIDES
    // ---------------------------------------------------------
    echo "\n--- Section 3: Admin CMS Pages & Legal Overrides ---\n";
    $db->prepare("
        INSERT INTO pages (title, slug, subtitle, version_label, content, meta_title, meta_description, status, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'published', NOW(), NOW())
    ")->execute([
        'Dynamic E2E Policy Page',
        $customSlug,
        'Live custom subtitle',
        'Version 9.9',
        '<h2>Dynamic Policy Heading</h2><p>Custom published policy body text.</p><script>alert("xss")</script>',
        'Dynamic Meta Title | TalentPulse',
        'Dynamic policy meta description'
    ]);
    CacheInvalidator::onCmsPageMutated($customSlug);

    $cmsPageRes = httpReqDyn("http://127.0.0.1:{$testPort}/page/{$customSlug}");
    assertDyn($cmsPageRes['code'] === 200, "Live /page/{$customSlug} returns HTTP 200");
    assertDyn(str_contains($cmsPageRes['body'], 'Dynamic Policy Heading') && str_contains($cmsPageRes['body'], 'Version 9.9'), 'Custom CMS page renders body & version badge');
    assertDyn(!str_contains($cmsPageRes['body'], '<script>alert("xss")</script>'), 'CMS page renderer strips unsafe inline script tags via sanitizeHtml()');

    $pageEntries = SeoService::collectModuleEntries('pages');
    $locs = array_column($pageEntries, 'loc');
    $foundCustomInSitemap = false;
    foreach ($locs as $l) {
        if (str_contains($l, '/page/' . $customSlug)) {
            $foundCustomInSitemap = true;
            break;
        }
    }
    assertDyn($foundCustomInSitemap, 'SeoService automatically includes published /page/{slug} in XML sitemap');

    // Draft toggle hides /page/{slug} with 404
    $db->prepare("UPDATE pages SET status = 'draft' WHERE slug = ?")->execute([$customSlug]);
    CacheInvalidator::onCmsPageMutated($customSlug);
    $draftRes = httpReqDyn("http://127.0.0.1:{$testPort}/page/{$customSlug}");
    assertDyn($draftRes['code'] === 404, 'Draft CMS page returns HTTP 404 cleanly');

    // ---------------------------------------------------------
    // 4. GLOBAL FEATURE MODULE TOGGLES
    // ---------------------------------------------------------
    echo "\n--- Section 4: Global Feature Module Toggles ---\n";
    $modKeys = [
        'module_communities_enabled', 'module_tools_enabled', 'module_resume_builder_enabled',
        'module_interview_questions_enabled', 'module_salary_insights_enabled',
        'module_govt_jobs_enabled', 'module_internships_enabled',
        'module_ads_enabled', 'module_profile_boost_enabled'
    ];
    foreach ($modKeys as $mk) {
        setDbSetting($db, $mk, '0');
    }
    CacheInvalidator::onSettingsMutated();

    assertDyn(!AdMarketplaceService::isAdvertisingEnabled() && !AdMarketplaceService::isJobseekerAdsEnabled(), 'AdMarketplaceService honors module_ads_enabled=0 & module_profile_boost_enabled=0');

    // Menu filter hides disabled links
    $headerMenus = getMenusByGroup('public_header');
    $headerLinks = array_column($headerMenus, 'link_path');
    assertDyn(!in_array('/communities', $headerLinks, true), 'Public header hides /communities when module_communities_enabled=0');

    $footerSeekers = getMenusByGroup('public_footer_seekers');
    $footerLinks = array_column($footerSeekers, 'link_path');
    assertDyn(!in_array('/govt-jobs', $footerLinks, true) && !in_array('/tools', $footerLinks, true) && !in_array('/salary-insights', $footerLinks, true), 'Public footer hides disabled govt-jobs, tools, and salary-insights links');

    // Sitemap excludes disabled modules
    $disabledPagesSitemap = array_column(SeoService::collectModuleEntries('pages'), 'loc');
    $disabledToolsSitemap = SeoService::collectModuleEntries('tools');
    $hasDisabledLoc = false;
    foreach ($disabledPagesSitemap as $locUrl) {
        if (str_contains($locUrl, '/communities') || str_contains($locUrl, '/govt-jobs') || str_contains($locUrl, '/internships') || str_contains($locUrl, '/salary-insights') || str_contains($locUrl, '/interview-questions')) {
            $hasDisabledLoc = true;
            break;
        }
    }
    assertDyn(!$hasDisabledLoc && count($disabledToolsSitemap) === 0, 'SeoService omits disabled modules from pages & tools sitemaps');

    // Live HTTP routes return 404 when disabled
    foreach (['/communities', '/tools', '/salary-insights', '/govt-jobs', '/internships', '/interview-questions'] as $modRoute) {
        $rOff = httpReqDyn("http://127.0.0.1:{$testPort}{$modRoute}");
        assertDyn($rOff['code'] === 404, "Disabled route {$modRoute} returns HTTP 404", 'HTTP ' . $rOff['code']);
    }

    // Re-enable all modules & verify live HTTP 200
    foreach ($modKeys as $mk) {
        setDbSetting($db, $mk, '1');
    }
    setDbSetting($db, 'advertising_enabled', '1');
    setDbSetting($db, 'jobseeker_ads_enabled', '1');
    CacheInvalidator::onSettingsMutated();

    foreach (['/communities', '/tools', '/salary-insights', '/govt-jobs', '/internships', '/interview-questions'] as $modRoute) {
        $rOn = httpReqDyn("http://127.0.0.1:{$testPort}{$modRoute}");
        assertDyn($rOn['code'] === 200, "Re-enabled route {$modRoute} returns HTTP 200", 'HTTP ' . $rOn['code']);
    }

    // ---------------------------------------------------------
    // 5. AUTHENTICATED ADMIN HTTP POST FLOWS (CUSTOMIZATION & CMS CRUD)
    // ---------------------------------------------------------
    echo "\n--- Section 5: Authenticated Admin HTTP POST & Live Rendering ---\n";

    // 5A. POST /admin/customization (Currency EUR, INR-only PhonePe auto-switch, Push Copy, Module Toggles)
    $custPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                   => $csrfToken,
        'currency'                        => 'eur',
        'currency_symbol'                 => '€',
        'currency_locale'                 => 'de-DE',
        'min_job_salary'                  => '1800',
        'payment_gateway'                 => 'phonepe',
        'payment_phonepe_enabled'         => '1',
        'site_name'                       => 'EuroCareerHub',
        'company_cin'                     => 'U74999DE2026PLC000999',
        'web_push_welcome_title'          => 'Welcome to {site_name} Alerts',
        'web_push_welcome_body'           => 'Instant career alerts enabled on {site_name}.',
        'module_salary_insights_enabled'  => '0',
        'module_tools_enabled'            => '0',
        'module_ads_enabled'              => '0',
    ], $adminCookie);
    assertDyn($custPost['code'] === 302, 'HTTP POST /admin/customization succeeds with HTTP 302 redirect', 'HTTP ' . $custPost['code']);

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    $dbCur = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('currency','currency_symbol','min_job_salary','payment_gateway','site_name','company_cin','advertising_enabled')")->fetchAll(PDO::FETCH_KEY_PAIR);
    assertDyn(($dbCur['currency'] ?? '') === 'EUR' && ($dbCur['min_job_salary'] ?? '') === '1800' && ($dbCur['site_name'] ?? '') === 'EuroCareerHub', 'POST /admin/customization persists normalized currency, salary floor & white-label brand');
    assertDyn(($dbCur['company_cin'] ?? '') === 'U74999DE2026PLC000999' && ($dbCur['advertising_enabled'] ?? '') === '0', 'POST /admin/customization persists company_cin & syncs advertising_enabled alias');
    assertDyn(($dbCur['payment_gateway'] ?? '') !== 'phonepe', 'POST /admin/customization automatically switches PhonePe off for non-INR currency', 'active: ' . ($dbCur['payment_gateway'] ?? 'none'));

    // Verify robots.txt & llms.txt honor disabled modules + new brand via live HTTP
    $robotsRes = httpReqDyn("http://127.0.0.1:{$testPort}/robots.txt");
    assertDyn($robotsRes['code'] === 200 && str_contains($robotsRes['body'], 'Disallow: /salary-insights') && str_contains($robotsRes['body'], 'Disallow: /tools'), 'Live /robots.txt switches /salary-insights & /tools to Disallow when disabled');

    $llmsRes = httpReqDyn("http://127.0.0.1:{$testPort}/llms.txt");
    assertDyn($llmsRes['code'] === 200 && str_contains($llmsRes['body'], 'EuroCareerHub') && !str_contains($llmsRes['body'], '/salary-insights') && !str_contains($llmsRes['body'], '/tools'), 'Live /llms.txt reflects EuroCareerHub & omits disabled modules');

    // Re-enable salary_insights with USD via POST & verify salary-insights avoids INR 'Lakh' formatting
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                  => $csrfToken,
        'currency'                       => 'USD',
        'currency_symbol'                => '$',
        'currency_locale'                => 'en-US',
        'module_salary_insights_enabled' => '1',
    ], $adminCookie);
    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    $salRes = httpReqDyn("http://127.0.0.1:{$testPort}/salary-insights");
    assertDyn($salRes['code'] === 200 && !str_contains($salRes['body'], 'Lakh') && str_contains($salRes['body'], 'K'), 'Live /salary-insights formats benchmarks in $K/$M instead of Lakh when currency=USD');

    $jobsSearchRes = httpReqDyn("http://127.0.0.1:{$testPort}/jobs");
    assertDyn($jobsSearchRes['code'] === 200 && !str_contains($jobsSearchRes['body'], '3 LPA+') && str_contains($jobsSearchRes['body'], '$30K+'), 'Live /jobs search filter renders non-INR $30K+ brackets instead of 3 LPA+ when currency=USD');

    // Verify Admin customization auto-syncs symbol & locale when changing currency from INR -> GBP without overriding
    setDbSetting($db, 'currency', 'INR');
    setDbSetting($db, 'currency_symbol', '₹');
    setDbSetting($db, 'currency_locale', 'en-IN');
    CacheInvalidator::onSettingsMutated();
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME   => $csrfToken,
        'currency'        => 'GBP',
        'currency_symbol' => '₹',
        'currency_locale' => 'en-IN',
    ], $adminCookie);
    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    assertDyn(currencyCode() === 'GBP' && currencySymbol() === '£' && currencyLocale() === 'en-GB', 'Admin POST switching INR->GBP auto-syncs symbol (£) & locale (en-GB)');

    assertDyn(currencySymbolFor('GBP') === '£' && currencySymbolFor('EUR') === '€' && currencySymbolFor('INR') === '₹', 'currencySymbolFor() resolves per-transaction currency symbols cleanly');

    // Verify MockPaymentGateway, PaymentService::recordTransaction, DataTransferService, MockAIService use dynamic currency
    $mockGw = new \App\Services\Adapters\MockPaymentGateway();
    $mockOrd = $mockGw->createOrder(79.50, 'GBP', 'RCPT_GBP');
    $mockPay = $mockGw->fetchPayment('pay_mock_gbp');
    assertDyn(($mockOrd['currency'] ?? '') === 'GBP' && ($mockPay['currency'] ?? '') === 'GBP', 'MockPaymentGateway preserves dynamic GBP currency across createOrder & fetchPayment');

    $ps = new PaymentService($db);
    $recPayId = $ps->recordTransaction([
        'user_id'        => $tempAdminId,
        'amount'         => 79.50,
        'payment_method' => 'stripe',
        'transaction_id' => 'TXN_MCUR_E2E_' . bin2hex(random_bytes(3)),
        'status'         => 'success',
    ]);
    $recCur = (string)$db->query("SELECT currency FROM payments WHERE id = {$recPayId}")->fetchColumn();
    assertDyn($recCur === 'GBP', 'PaymentService::recordTransaction records active Admin currency (GBP) instead of hardcoded INR');

    $sampleCsv = DataTransferService::getSampleTemplate('jobs', 'csv');
    $aiSample  = (new \App\Services\Adapters\MockAIService())->extractJobData('sample');
    assertDyn(str_contains($sampleCsv, '£90K - £130K') && !str_contains($sampleCsv, '₹') && str_starts_with($aiSample['salary_range'] ?? '', '£'), 'DataTransferService & MockAIService use dynamic £ currency without ₹/L PA');

    // 5B. Full HTTP Admin CMS Page CRUD (/add -> GET -> /update/{id} -> /toggle/{id} -> /delete/{id})
    $addPageRes = httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/add", [
        CSRF_TOKEN_NAME    => $csrfToken,
        'title'            => 'HTTP CRUD Test Page',
        'slug'             => $httpSlug,
        'subtitle'         => 'Verified over HTTP',
        'version_label'    => 'v1.0 HTTP',
        'content'          => '<p>Initial HTTP CMS content.</p><script>alert(1)</script>',
        'meta_title'       => 'HTTP CRUD Meta',
        'meta_description' => 'HTTP CRUD Description',
        'status'           => 'published',
    ], $adminCookie);
    $pRowStmt = $db->prepare("SELECT id, title FROM pages WHERE slug = ? LIMIT 1");
    $pRowStmt->execute([$httpSlug]);
    $pRow = $pRowStmt->fetch(PDO::FETCH_ASSOC);
    $httpPageId = (int)($pRow['id'] ?? 0);
    assertDyn($addPageRes['code'] === 302 && $httpPageId > 0, 'HTTP POST /admin/cms/pages/add creates CMS page in DB', 'id=' . $httpPageId);

    $getHttpPage = httpReqDyn("http://127.0.0.1:{$testPort}/page/{$httpSlug}");
    assertDyn($getHttpPage['code'] === 200 && str_contains($getHttpPage['body'], 'Initial HTTP CMS content.') && !str_contains($getHttpPage['body'], '<script>alert(1)</script>'), 'Live GET /page/{slug} renders Admin-created CMS page & strips XSS scripts');

    $updPageRes = httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/update/{$httpPageId}", [
        CSRF_TOKEN_NAME    => $csrfToken,
        'title'            => 'HTTP CRUD Updated Title',
        'slug'             => $httpSlug,
        'subtitle'         => 'Updated over HTTP',
        'version_label'    => 'v2.0 HTTP',
        'content'          => '<p>Updated HTTP CMS body content.</p>',
        'status'           => 'published',
    ], $adminCookie);
    $getHttpPage2 = httpReqDyn("http://127.0.0.1:{$testPort}/page/{$httpSlug}");
    assertDyn($updPageRes['code'] === 302 && str_contains($getHttpPage2['body'], 'Updated HTTP CMS body content.'), 'HTTP POST /admin/cms/pages/update/{id} updates live rendered CMS page');

    httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/toggle/{$httpPageId}", [CSRF_TOKEN_NAME => $csrfToken], $adminCookie);
    $getDraftPage = httpReqDyn("http://127.0.0.1:{$testPort}/page/{$httpSlug}");
    assertDyn($getDraftPage['code'] === 404, 'HTTP POST /admin/cms/pages/toggle/{id} moves page to draft and hides route with HTTP 404');

    httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/delete/{$httpPageId}", [CSRF_TOKEN_NAME => $csrfToken], $adminCookie);
    $chkDeleted = $db->prepare("SELECT COUNT(*) FROM pages WHERE id = ?");
    $chkDeleted->execute([$httpPageId]);
    assertDyn((int)$chkDeleted->fetchColumn() === 0, 'HTTP POST /admin/cms/pages/delete/{id} removes CMS page cleanly');

    // ---------------------------------------------------------
    // 6. OTP TEMPLATE WIRING, WELCOME PUSH COPY & MIN SALARY HYDRATION
    // ---------------------------------------------------------
    echo "\n--- Section 6: OTP Email Template, Push Copy & Client Hydration ---\n";
    setDbSetting($db, 'site_name', 'EuroCareerHub');
    Mailer::sendOTP($tempOtpEmail, '654321', 'OTP Candidate', 12);
    $otpQStmt = $db->prepare("SELECT subject, body_html FROM email_queue WHERE to_email = ? ORDER BY id DESC LIMIT 1");
    $otpQStmt->execute([$tempOtpEmail]);
    $otpQRow = $otpQStmt->fetch(PDO::FETCH_ASSOC);
    assertDyn(
        $otpQRow
            && str_contains((string)$otpQRow['subject'], 'EuroCareerHub')
            && str_contains((string)$otpQRow['subject'], '654321')
            && str_contains((string)$otpQRow['body_html'], '654321')
            && str_contains((string)$otpQRow['body_html'], 'verification')
            && !str_contains((string)$otpQRow['subject'], '{{')
            && !str_contains((string)$otpQRow['body_html'], '{{'),
        'Mailer::sendOTP uses active email_templates otp row & substitutes placeholders dynamically'
    );

    $nc = new NotificationController();
    $wpRef = new ReflectionMethod(NotificationController::class, 'resolveWelcomePushCopy');
    $wpRef->setAccessible(true);
    [$wpTitle, $wpBody] = $wpRef->invoke($nc);
    assertDyn($wpTitle === 'Welcome to EuroCareerHub Alerts' && str_contains($wpBody, 'EuroCareerHub'), 'NotificationController resolves dynamic {site_name} tokens in welcome push copy');

    setDbSetting($db, 'min_job_salary', '1800');
    $stHydrated = \App\Core\StateManager::getInitialState();
    $stScript   = \App\Core\StateManager::renderHydrationScript();
    assertDyn((int)($stHydrated['minJobSalary'] ?? 0) === 1800 && ($stHydrated['siteName'] ?? '') === 'EuroCareerHub' && str_contains($stScript, 'APP_MIN_JOB_SALARY'), 'StateManager hydrates APP_MIN_JOB_SALARY & APP_SITE_NAME into client state');

    $postJobMinResp = httpReqDyn("http://127.0.0.1:{$testPort}/js/modules/post-job.min.js");
    $pwaMinResp     = httpReqDyn("http://127.0.0.1:{$testPort}/js/modules/pwa.min.js");
    $swJsResp       = httpReqDyn("http://127.0.0.1:{$testPort}/sw.js");
    $postJobMinJs   = $postJobMinResp['body'];
    $pwaMinJs       = $pwaMinResp['body'];
    $swJsCode       = $swJsResp['body'];
    assertDyn(
        $postJobMinResp['code'] === 200 && $pwaMinResp['code'] === 200
        && str_contains($postJobMinJs, 'APP_MIN_JOB_SALARY') && !str_contains($postJobMinJs, '₹10,000') && str_contains($pwaMinJs, 'APP_SITE_NAME'),
        'Live HTTP minified JS bundles (post-job.min.js, pwa.min.js) expose dynamic Admin controls'
    );

    // ---------------------------------------------------------
    // 7. ITEM 2 E2E: DYNAMIC PWA MANIFEST, SW, LAYOUTS & PUSH WELCOME COPY
    // ---------------------------------------------------------
    echo "\n--- Section 7: Dynamic PWA Manifest, SW & Custom Push Welcome Copy ---\n";
    assertDyn(
        !file_exists(dirname(__DIR__, 2) . '/public/site.webmanifest') && !file_exists(dirname(__DIR__, 2) . '/public/manifest.json'),
        'Legacy static public/site.webmanifest & public/manifest.json are removed'
    );

    // Save custom PWA manifest + case-insensitive {Site Name}/{user_name} tokens via HTTP Admin POST
    $pwaCustPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME             => $csrfToken,
        'site_name'                 => 'EuroCareerHub',
        'pwa_enabled'               => '1',
        'pwa_offline_cache_enabled' => '1',
        'pwa_app_name'              => '{{site_name}} Career Companion',
        'pwa_short_name'            => '{Site_Name} App',
        'pwa_description'           => 'Discover curated jobs on {site_name}.',
        'pwa_start_url'             => '/jobs',
        'pwa_display'               => 'minimal-ui',
        'pwa_theme_color'           => '#0f766e',
        'pwa_background_color'      => '#f8fafc',
        'web_push_welcome_title'    => 'Welcome {user_name} to {Site Name}',
        'web_push_welcome_body'     => 'Alerts are live for {USER_NAME} on {SITE_NAME}.',
    ], $adminCookie);
    assertDyn($pwaCustPost['code'] === 302, 'HTTP POST /admin/customization saves PWA manifest & welcome copy settings');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    Cache::forget('public_manifest_json');

    $dynManRes = httpReqDyn("http://127.0.0.1:{$testPort}/site.webmanifest");
    $dynMan = json_decode($dynManRes['body'], true);
    $dynMan2Res = httpReqDyn("http://127.0.0.1:{$testPort}/manifest.json");
    $dynMan2 = json_decode($dynMan2Res['body'], true);
    assertDyn(
        $dynManRes['code'] === 200
            && is_array($dynMan)
            && ($dynMan['name'] ?? '') === 'EuroCareerHub Career Companion'
            && ($dynMan['short_name'] ?? '') === 'EuroCareerHub App'
            && ($dynMan['description'] ?? '') === 'Discover curated jobs on EuroCareerHub.'
            && ($dynMan['start_url'] ?? '') === '/jobs'
            && ($dynMan['display'] ?? '') === 'minimal-ui'
            && ($dynMan['theme_color'] ?? '') === '#0f766e'
            && ($dynMan['background_color'] ?? '') === '#f8fafc'
            && !empty($dynMan['id']) && !empty($dynMan['scope']),
        'Live /site.webmanifest reflects all Admin-customized manifest fields, tokens, id & scope',
        json_encode($dynMan)
    );
    assertDyn(($dynMan2['name'] ?? '') === 'EuroCareerHub Career Companion' && ($dynMan2['theme_color'] ?? '') === '#0f766e', 'Live /manifest.json matches customized /site.webmanifest payload');

    // Validation test: unsafe pwa_start_url & invalid pwa_display sanitized cleanly
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME => $csrfToken,
        'pwa_start_url' => 'https://evil.example/phish',
        'pwa_display'   => 'invalid-mode',
    ], $adminCookie);
    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    Cache::forget('public_manifest_json');
    $sanitizedMan = json_decode(httpReqDyn("http://127.0.0.1:{$testPort}/site.webmanifest")['body'], true);
    assertDyn(($sanitizedMan['start_url'] ?? '') === '/' && ($sanitizedMan['display'] ?? '') === 'standalone', 'AdminSystemTrait sanitizes unsafe pwa_start_url and invalid pwa_display');

    // Restore valid pwa_start_url & pwa_display and verify cache-busted renderFaviconTags & HTML meta
    setDbSetting($db, 'pwa_start_url', '/jobs');
    setDbSetting($db, 'pwa_display', 'minimal-ui');
    CacheInvalidator::onSettingsMutated();
    $favHash1 = renderFaviconTags();
    setDbSetting($db, 'pwa_theme_color', '#1d4ed8');
    CacheInvalidator::onSettingsMutated();
    $favHash2 = renderFaviconTags();
    assertDyn(
        preg_match('/site\.webmanifest\?v=([a-f0-9]{8})/', $favHash1, $m1)
            && preg_match('/site\.webmanifest\?v=([a-f0-9]{8})/', $favHash2, $m2)
            && $m1[1] !== $m2[1]
            && str_contains($favHash2, 'content="EuroCareerHub App"'),
        'renderFaviconTags() emits pwa_short_name & rotates ?v=<hash> cache-buster on manifest changes'
    );

    // Live public home HTML carries base-url, custom theme-color, single apple-mobile-web-app-title & JS globals
    $homeHtmlRes = httpReqDyn("http://127.0.0.1:{$testPort}/");
    assertDyn(
        $homeHtmlRes['code'] === 200
            && str_contains($homeHtmlRes['body'], '<meta name="base-url"')
            && str_contains($homeHtmlRes['body'], '<meta name="theme-color" content="#1d4ed8"')
            && str_contains($homeHtmlRes['body'], 'window.APP_PWA_THEME_COLOR')
            && str_contains($homeHtmlRes['body'], 'window.APP_PWA_ICON')
            && substr_count($homeHtmlRes['body'], 'name="apple-mobile-web-app-title"') === 1
            && str_contains($homeHtmlRes['body'], 'name="apple-mobile-web-app-title" content="EuroCareerHub App"'),
        'Live main layout outputs single pwa_short_name apple-mobile-web-app-title, base-url, theme-color & PWA globals'
    );

    // Gating: pwa_enabled = 0 makes /site.webmanifest & /manifest.json return HTTP 404
    setDbSetting($db, 'pwa_enabled', '0');
    CacheInvalidator::onSettingsMutated();
    $disabledManRes  = httpReqDyn("http://127.0.0.1:{$testPort}/site.webmanifest");
    $disabledMan2Res = httpReqDyn("http://127.0.0.1:{$testPort}/manifest.json");
    assertDyn($disabledManRes['code'] === 404 && $disabledMan2Res['code'] === 404, '/site.webmanifest & /manifest.json return HTTP 404 when pwa_enabled=0');
    setDbSetting($db, 'pwa_enabled', '1');
    CacheInvalidator::onSettingsMutated();

    // WebPushService welcome copy token expansion, icon fallback & dynamic tag
    [$wpCopyTitle, $wpCopyBody] = WebPushService::getWelcomeCopy(['name' => 'Amina Khan']);
    assertDyn(
        $wpCopyTitle === 'Welcome Amina Khan to EuroCareerHub'
            && $wpCopyBody === 'Alerts are live for Amina Khan on EuroCareerHub.',
        'WebPushService::getWelcomeCopy expands {Site Name}/{user_name} case-insensitively'
    );
    [$wpOvTitle, $wpOvBody] = WebPushService::getWelcomeCopy(['name' => 'Dev'], 'Hi {user name}', 'Ping from {site name}');
    assertDyn(
        $wpOvTitle === 'Hi Dev' && $wpOvBody === 'Ping from EuroCareerHub',
        'WebPushService::getWelcomeCopy supports Admin draft overrides & spaced tokens for /api/push/test'
    );
    setDbSetting($db, 'site_favicon', '/uploads/settings/brand-fav.png');
    $customIcon = WebPushService::getDefaultPushIcon();
    setDbSetting($db, 'site_favicon', '');
    $defaultIcon = WebPushService::getDefaultPushIcon();
    assertDyn(
        str_contains($customIcon, '/uploads/settings/brand-fav.png')
            && str_contains($defaultIcon, 'android-chrome-192x192.png')
            && str_contains($swJsCode, 'PORTAL_SITE_SLUG'),
        'WebPushService uses custom favicon for push icon & sw.js resolves dynamic portal notification tags'
    );

    // Authenticated Admin POST /api/push/test returns JSON welcome_copy with custom draft override
    $testPushRes = httpPostDyn(
        "http://127.0.0.1:{$testPort}/api/push/test",
        ['title' => 'Draft Test for {user_name}', 'body' => 'Testing on {site_name}'],
        $adminCookie,
        ['Content-Type: application/json', 'X-CSRF-TOKEN: ' . $csrfToken, 'X-Requested-With: XMLHttpRequest']
    );
    $testPushJson = json_decode($testPushRes['body'], true);
    assertDyn(
        is_array($testPushJson)
            && ($testPushJson['welcome_copy']['title'] ?? '') === 'Draft Test for E2E Dyn Admin'
            && ($testPushJson['welcome_copy']['body'] ?? '') === 'Testing on EuroCareerHub',
        'Authenticated POST /api/push/test evaluates Admin draft title/body & returns resolved welcome_copy',
        'HTTP ' . $testPushRes['code'] . ' | body: ' . substr($testPushRes['body'], 0, 180)
    );

    // Service Worker & minified PWA manager propagate theme & icon parameters dynamically
    assertDyn(
        str_contains($pwaMinJs, 'APP_PWA_THEME_COLOR')
            && str_contains($pwaMinJs, 'APP_PWA_ICON')
            && str_contains($swJsCode, 'PORTAL_THEME_COLOR')
            && str_contains($swJsCode, 'PORTAL_PUSH_ICON')
            && str_contains($swJsCode, 'PORTAL_SITE_SLUG'),
        'pwa.min.js and sw.js propagate dynamic theme color, push icon, and notification tag'
    );

    // ---------------------------------------------------------
    // 8. ITEM 3 E2E: FULL WHITE-LABEL BRAND REPLACEMENT EVERYWHERE
    // ---------------------------------------------------------
    echo "\n--- Section 8: Full White-Label Brand Replacement (site_name Everywhere) ---\n";
    // Reset to known NexHire brand first, then rename to NordicHire via Admin POST & verify cascade
    setDbSetting($db, 'site_name', 'NexHire');
    setDbSetting($db, 'seo_meta_title', 'NexHire - AI-Powered Job Portal');
    setDbSetting($db, 'hero_subtitle', 'NexHire bridges the gap between tech professionals and top employers.');
    setDbSetting($db, 'calendar_organizer_name', 'NexHire Interviews');
    setDbSetting($db, 'contact_email', 'support@nordichire.test');
    setDbSetting($db, 'contact_address', '100 Fjord Way, Oslo');
    CacheInvalidator::onSettingsMutated();

    $wlPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME  => $csrfToken,
        'site_name'      => 'NordicHire',
        'seo_meta_title' => 'NexHire - AI-Powered Job Portal',
    ], $adminCookie);
    assertDyn($wlPost['code'] === 302, 'HTTP POST /admin/customization rebranding NexHire -> NordicHire returns HTTP 302');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    assertDyn(
        siteBrandName() === 'NordicHire'
            && siteBrandSlug() === 'nordichire'
            && getSetting('seo_meta_title') === 'NordicHire - AI-Powered Job Portal'
            && str_contains(getSetting('hero_subtitle'), 'NordicHire')
            && getSetting('calendar_organizer_name') === 'NordicHire Interviews',
        'Renaming site_name cascades cleanly to untouched white-label copy settings & brand helpers'
    );

    // Verify formatPageTitle() never leaks legacy APP_NAME on long white-labeled titles
    $longTitle = formatPageTitle('Comprehensive Enterprise Recruitment & Analytics Strategy Overview Page', 'Fallback');
    assertDyn(!str_contains($longTitle, 'NexHire'), 'formatPageTitle() never leaks hardcoded NexHire on long white-labeled page titles', $longTitle);

    // Verify Lang translations, MockAIService, CalendarInviteService, AdMarketplaceService reflect NordicHire
    Lang::load('auth');
    Lang::load('common');
    assertDyn(
        str_contains(Lang::get('auth.register_subtitle'), 'NordicHire')
            && Lang::get('common.site_name') === 'NordicHire'
            && str_contains(Lang::get('common.hero_subtitle'), 'NordicHire')
            && str_contains(Lang::get('common.cta_subtitle'), 'NordicHire'),
        'Lang helper dynamically substitutes :site_name with NordicHire in auth & common groups'
    );

    $aiMockReply = (new \App\Services\Adapters\MockAIService())->chat('hello there');
    assertDyn(str_contains($aiMockReply, 'NordicHire') && !str_contains($aiMockReply, 'NexHire'), 'MockAIService::chat reflects white-label site_name (NordicHire)');

    $wlIcs = CalendarInviteService::buildIcsContent([
        'id' => 919,
        'job_title' => 'Staff Engineer',
        'company_name' => 'Fjord Systems',
        'scheduled_at' => '2026-12-22 10:00:00',
        'type' => 'in_app',
    ]);
    $wlGcal = CalendarInviteService::buildGoogleCalendarUrl([
        'job_title' => 'Staff Engineer',
        'company_name' => 'Fjord Systems',
        'scheduled_at' => '2026-12-22 10:00:00',
        'type' => 'in_app',
    ]);
    assertDyn(
        str_contains($wlIcs, 'PRODID:-//NordicHire Career Portal//')
            && str_contains($wlIcs, 'CN="NordicHire Interviews"')
            && str_contains($wlIcs, 'UID:nordichire-interview-919@')
            && str_contains($wlGcal, 'Scheduled+via+NordicHire'),
        'CalendarInviteService .ics PRODID, Organizer, UID & Google Calendar description use NordicHire'
    );

    // Verify live public pages render NordicHire without leaking NexHire UI strings
    foreach (['/about', '/faqs', '/blogs', '/contact'] as $wlPath) {
        $wlRes = httpReqDyn("http://127.0.0.1:{$testPort}{$wlPath}");
        assertDyn(
            $wlRes['code'] === 200
                && str_contains($wlRes['body'], 'NordicHire')
                && !preg_match('/Unlock the Full Power of NexHire|NexHire Visitor Assistant|NexHire Seeker Help|NexHire Towers|curated by NexHire|jobs on NexHire\?/i', $wlRes['body']),
            "Live GET {$wlPath} displays NordicHire without hardcoded NexHire UI copy"
        );
    }

    // Verify error & modal views reflect NordicHire cleanly
    ob_start();
    $title = 'Rate Limit';
    $message = 'Too many attempts';
    $retryAfter = 5;
    $retrySeconds = 5;
    include dirname(__DIR__, 2) . '/app/Views/errors/419.php';
    include dirname(__DIR__, 2) . '/app/Views/errors/429.php';
    include dirname(__DIR__, 2) . '/app/Views/errors/maintenance.php';
    include dirname(__DIR__, 2) . '/app/Views/shared/auth_prompt_modal.php';
    $renderedViews = ob_get_clean();
    $renderedViewsBrandCheck = str_replace('window.NexHireActions', '', $renderedViews);
    assertDyn(
        str_contains($renderedViews, 'NordicHire CSRF Defense Engine')
            && str_contains($renderedViews, 'NordicHire Home')
            && str_contains($renderedViews, 'NordicHire Portal')
            && str_contains($renderedViews, 'Unlock the Full Power of NordicHire')
            && !str_contains($renderedViewsBrandCheck, 'NexHire'),
        'Error views (419, 429, maintenance) & auth prompt modal dynamically render NordicHire'
    );

    // ---------------------------------------------------------
    // 9. ITEM 4 E2E: EDITABLE BUILT-IN LEGAL & INFO PAGES
    // ---------------------------------------------------------
    echo "\n--- Section 9: Editable Built-In Legal & Info Pages ---\n";
    $adminPagesIdx = httpReqDyn("http://127.0.0.1:{$testPort}/admin/cms/pages", $adminCookie);
    assertDyn(
        $adminPagesIdx['code'] === 200
            && str_contains($adminPagesIdx['body'], 'About Us')
            && str_contains($adminPagesIdx['body'], 'Contact &amp; Support')
            && str_contains($adminPagesIdx['body'], 'Privacy Policy')
            && str_contains($adminPagesIdx['body'], 'Terms of Service')
            && str_contains($adminPagesIdx['body'], 'Cookie Policy')
            && str_contains($adminPagesIdx['body'], 'How It Works'),
        'Admin /admin/cms/pages displays all 6 built-in legal/info page customizer cards'
    );

    $adminPresetContact = httpReqDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/create?preset=contact", $adminCookie);
    assertDyn(
        $adminPresetContact['code'] === 200
            && str_contains($adminPresetContact['body'], '{site_name}')
            && str_contains($adminPresetContact['body'], '{support_email}')
            && str_contains($adminPresetContact['body'], 'value="contact"'),
        'Admin /admin/cms/pages/create?preset=contact preloads white-label token template'
    );

    // Clean any pre-existing test conflict cleanly before POST /add
    $db->prepare("DELETE FROM pages WHERE slug IN ('privacy-policy', 'contact')")->execute();
    CacheInvalidator::onCmsPageMutated('privacy-policy');
    CacheInvalidator::onCmsPageMutated('contact');

    $privPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/add", [
        CSRF_TOKEN_NAME    => $csrfToken,
        'title'            => '{site_name} Privacy Notice',
        'slug'             => 'privacy-policy',
        'subtitle'         => 'Data protection for {site_name} users in {year}',
        'version_label'    => 'v4.0 ({year})',
        'content'          => '<h2>Data Handling</h2><p>Contact <a href="mailto:{support_email}">{support_email}</a> at {site_name}.</p><table><thead><tr><th>Data</th><th>Retention</th></tr></thead><tbody><tr><td>Logs</td><td>30 days</td></tr></tbody></table><script>alert(9)</script>',
        'meta_title'       => 'Custom Privacy | {site_name}',
        'meta_description' => 'Updated {year} privacy practices on {site_name}.',
        'status'           => 'published',
    ], $adminCookie);
    assertDyn($privPost['code'] === 302, 'Admin POST /admin/cms/pages/add saves built-in privacy-policy override');

    $livePriv = httpReqDyn("http://127.0.0.1:{$testPort}/privacy-policy");
    $livePrivAlias = httpReqDyn("http://127.0.0.1:{$testPort}/privacy");
    assertDyn(
        $livePriv['code'] === 200
            && str_contains($livePriv['body'], 'NordicHire Privacy Notice')
            && str_contains($livePriv['body'], 'Data protection for NordicHire users in ' . date('Y'))
            && str_contains($livePriv['body'], 'support@nordichire.test')
            && str_contains($livePriv['body'], '<table>')
            && !str_contains($livePriv['body'], '<script>alert(9)</script>')
            && str_contains($livePrivAlias['body'], 'NordicHire Privacy Notice'),
        'Live /privacy-policy & /privacy expand tokens, preserve legal tables, and strip XSS'
    );

    $dupCanonical = httpReqDyn("http://127.0.0.1:{$testPort}/page/privacy-policy");
    assertDyn(
        $dupCanonical['code'] === 301 && preg_match('/Location:\s*.*\/privacy-policy/i', $dupCanonical['headers']),
        'Duplicate /page/privacy-policy permanently redirects (HTTP 301) to canonical /privacy-policy',
        'HTTP ' . $dupCanonical['code']
    );

    $contactPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/add", [
        CSRF_TOKEN_NAME => $csrfToken,
        'title'         => '{site_name} Custom Helpdesk',
        'slug'          => 'contact',
        'subtitle'      => 'Direct support via {support_email}',
        'content'       => '<p>Notice: Priority recruiter verification desk open {year}.</p>',
        'status'        => 'published',
    ], $adminCookie);
    assertDyn($contactPost['code'] === 302, 'Admin POST /admin/cms/pages/add saves built-in /contact override');

    $liveContact = httpReqDyn("http://127.0.0.1:{$testPort}/contact");
    assertDyn(
        $liveContact['code'] === 200
            && str_contains($liveContact['body'], 'NordicHire Custom Helpdesk')
            && str_contains($liveContact['body'], 'Direct support via support@nordichire.test')
            && str_contains($liveContact['body'], 'Priority recruiter verification desk open ' . date('Y'))
            && str_contains($liveContact['body'], 'id="contactForm"'),
        'Live /contact displays editable CMS heading, subtitle & notice while keeping contactForm functional'
    );

    // SeoService maps published contact & privacy-policy to canonical URLs without /page/* duplicates
    $seoPageUrls = array_column(SeoService::collectModuleEntries('pages'), 'loc');
    assertDyn(
        !in_array(url('/page/contact'), $seoPageUrls, true)
            && !in_array(url('/page/privacy-policy'), $seoPageUrls, true)
            && in_array(url('/contact'), $seoPageUrls, true),
        'SeoService maps editable built-in slugs to canonical URLs without /page/* duplicates'
    );

    // Toggling privacy-policy override to draft reverts /privacy-policy gracefully to default view
    $privId = (int)$db->query("SELECT id FROM pages WHERE slug = 'privacy-policy' LIMIT 1")->fetchColumn();
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/cms/pages/toggle/{$privId}", [CSRF_TOKEN_NAME => $csrfToken], $adminCookie);
    $revertedPriv = httpReqDyn("http://127.0.0.1:{$testPort}/privacy-policy");
    assertDyn(
        $revertedPriv['code'] === 200
            && !str_contains($revertedPriv['body'], 'NordicHire Privacy Notice')
            && str_contains($revertedPriv['body'], 'Privacy Policy'),
        'Drafting built-in CMS override cleanly reverts /privacy-policy to default template'
    );

    // ---------------------------------------------------------
    // 10. ITEM 5 E2E: COMPREHENSIVE GLOBAL MODULE TOGGLES
    // ---------------------------------------------------------
    echo "\n--- Section 10: Complete Global Feature Module Toggles ---\n";
    // Save toggles via HTTP Admin POST including module_blogs_enabled & module_faqs_enabled
    $modDisablePost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                    => $csrfToken,
        'module_blogs_enabled'             => '0',
        'module_faqs_enabled'              => '0',
        'module_tools_enabled'             => '0',
        'module_resume_builder_enabled'    => '0',
        'module_communities_enabled'       => '0',
        'module_interview_questions_enabled' => '0',
    ], $adminCookie);
    assertDyn($modDisablePost['code'] === 302, 'HTTP POST /admin/customization disables blogs, faqs, tools, resume builder, communities & Q&A');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    Cache::forgetByPrefix('public_sitemap_');
    Cache::forgetByPrefix('menus_');
    getSetting('module_blogs_enabled', '1', true);

    // Public endpoints return HTTP 404 when disabled
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/blogs")['code'] === 404, '/blogs returns HTTP 404 when module_blogs_enabled=0');
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/faqs")['code'] === 404, '/faqs returns HTTP 404 when module_faqs_enabled=0');

    // Authenticated Seeker AI Tools / Resume Builder endpoints return HTTP 404 when disabled
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/seeker/resume-builder", $seekerCookie)['code'] === 404, 'Authenticated /seeker/resume-builder returns HTTP 404 when module_resume_builder_enabled=0');
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/seeker/resumes/list", $seekerCookie)['code'] === 404, 'Authenticated /seeker/resumes/list returns HTTP 404 when module_resume_builder_enabled=0');
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/seeker/ai-tailor-wizard", $seekerCookie)['code'] === 404, 'Authenticated /seeker/ai-tailor-wizard returns HTTP 404 when module_resume_builder_enabled=0');
    assertDyn(httpReqDyn("http://127.0.0.1:{$testPort}/seeker/ai-tools", $seekerCookie)['code'] === 404, 'Authenticated /seeker/ai-tools returns HTTP 404 when module_tools_enabled=0');

    // SeoService honors global module toggles inside isModuleIncluded() & collectModuleEntries()
    $seoModDiag = [
        'blogs_inc'   => SeoService::isModuleIncluded('blogs'),
        'tools_inc'   => SeoService::isModuleIncluded('tools'),
        'comm_inc'    => SeoService::isModuleIncluded('communities'),
        'int_inc'     => SeoService::isModuleIncluded('interviews'),
        'blogs_cnt'   => count(SeoService::collectModuleEntries('blogs')),
        'comm_cnt'    => count(SeoService::collectModuleEntries('communities')),
        'int_cnt'     => count(SeoService::collectModuleEntries('interviews')),
    ];
    assertDyn(
        !$seoModDiag['blogs_inc'] && !$seoModDiag['tools_inc'] && !$seoModDiag['comm_inc'] && !$seoModDiag['int_inc']
            && $seoModDiag['blogs_cnt'] === 0 && $seoModDiag['comm_cnt'] === 0 && $seoModDiag['int_cnt'] === 0,
        'SeoService::isModuleIncluded() & collectModuleEntries() enforce global module_* toggles',
        json_encode($seoModDiag)
    );

    // Robots.txt, llms.txt & Homepage reflect disabled Blogs/FAQs cleanly
    $robotsModRes = httpReqDyn("http://127.0.0.1:{$testPort}/robots.txt");
    $llmsModRes   = httpReqDyn("http://127.0.0.1:{$testPort}/llms.txt");
    $homeModRes   = httpReqDyn("http://127.0.0.1:{$testPort}/");
    assertDyn(
        str_contains($robotsModRes['body'], 'Disallow: /blogs')
            && str_contains($robotsModRes['body'], 'Disallow: /faqs')
            && str_contains($robotsModRes['body'], 'Disallow: /communities'),
        'Live /robots.txt disallows /blogs, /faqs & /communities when disabled'
    );
    assertDyn(
        !str_contains($llmsModRes['body'], '/blogs') && !str_contains($llmsModRes['body'], '/faqs'),
        'Live /llms.txt omits disabled /blogs & /faqs sections'
    );
    assertDyn(
        !str_contains($homeModRes['body'], 'Frequently Asked Questions')
            && !str_contains($homeModRes['body'], 'dropdown-item"><i class="fas fa-newspaper"'),
        'Live homepage hides FAQ block and Explore dropdown hides Blogs/FAQs when disabled'
    );

    // Search omits disabled Blogs, FAQs, Communities, Tools
    $searchDisabled = httpReqDyn("http://127.0.0.1:{$testPort}/api/search?q=career");
    $searchJson = json_decode($searchDisabled['body'], true);
    $searchPageUrls = array_column($searchJson['pages'] ?? [], 'url');
    assertDyn(
        empty($searchJson['blogs']) && empty($searchJson['faqs']) && !in_array(url('/blogs'), $searchPageUrls, true),
        '/api/search omits disabled blogs & faqs from results and quick pages'
    );

    // Re-enable modules via Admin POST & confirm live restoration
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                    => $csrfToken,
        'module_blogs_enabled'             => '1',
        'module_faqs_enabled'              => '1',
        'module_tools_enabled'             => '1',
        'module_resume_builder_enabled'    => '1',
        'module_communities_enabled'       => '1',
        'module_interview_questions_enabled' => '1',
    ], $adminCookie);
    CacheInvalidator::onSettingsMutated();
    assertDyn(
        httpReqDyn("http://127.0.0.1:{$testPort}/blogs")['code'] === 200
            && httpReqDyn("http://127.0.0.1:{$testPort}/faqs")['code'] === 200
            && httpReqDyn("http://127.0.0.1:{$testPort}/seeker/ai-tools", $seekerCookie)['code'] === 200
            && httpReqDyn("http://127.0.0.1:{$testPort}/seeker/resumes/list", $seekerCookie)['code'] === 200,
        'Re-enabling module_blogs/faqs/tools/resume_builder via Admin POST restores HTTP 200 immediately'
    );

    // ---------------------------------------------------------
    // 11. RUNTIME POLICY LIMITS (SECURITY & CUSTOMIZER POLICIES)
    // ---------------------------------------------------------
    echo "\n--- Section 11: Runtime Policy Limits (Item 6A) ---\n";

    // A) Admin Security Policy POST + Clamping & Extension Sanitization
    $secPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/security/update", [
        CSRF_TOKEN_NAME             => $csrfToken,
        'otp_expiry_minutes'        => '15',
        'session_timeout_minutes'   => '45',
        'remember_me_days'          => '14',
        'max_resume_mb'             => '3',
        'max_image_mb'              => '2',
        'max_doc_mb'                => '4',
        'allowed_upload_extensions' => 'pdf,png,php,exe',
    ], $adminCookie);
    assertDyn($secPost['code'] === 302, 'HTTP POST /admin/security/update saves runtime security & upload limits');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    $srvInfo = getServerPhpUploadInfo();
    $allowedExts = getAllowedUploadExtensions();
    assertDyn(
        getOtpExpiryMinutes() === 15
            && getSessionTimeoutMinutes() === 45
            && getSessionTimeoutSeconds() === 2700
            && getRememberMeDays() === 14
            && getMaxResumeMb() === min(3, $srvInfo['effective_max_mb'])
            && getMaxImageMb() === min(2, $srvInfo['effective_max_mb'])
            && getMaxDocMb() === min(4, $srvInfo['effective_max_mb'])
            && $allowedExts === ['pdf', 'png']
            && !in_array('php', $allowedExts, true)
            && !in_array('exe', $allowedExts, true),
        'Runtime security helpers enforce DB values, strip executables, and respect PHP ini ceiling',
        json_encode([
            'otp' => getOtpExpiryMinutes(),
            'sess' => getSessionTimeoutMinutes(),
            'rem' => getRememberMeDays(),
            'resMb' => getMaxResumeMb(),
            'srvMax' => $srvInfo['effective_max_mb'],
            'exts' => $allowedExts,
        ])
    );

    // Verify GET /admin/security renders new policy inputs & server upload cap note
    $secPage = httpReqDyn("http://127.0.0.1:{$testPort}/admin/security", $adminCookie);
    assertDyn(
        $secPage['code'] === 200
            && str_contains($secPage['body'], 'name="session_timeout_minutes"')
            && str_contains($secPage['body'], 'name="remember_me_days"')
            && str_contains($secPage['body'], 'name="max_resume_mb"')
            && str_contains($secPage['body'], $srvInfo['upload_max_filesize']),
        'GET /admin/security displays timeout, remember-me, upload MB inputs & PHP ini cap',
        json_encode([
            'code'       => $secPage['code'],
            'hasTimeout' => str_contains($secPage['body'], 'name="session_timeout_minutes"'),
            'hasRem'     => str_contains($secPage['body'], 'name="remember_me_days"'),
            'hasRes'     => str_contains($secPage['body'], 'name="max_resume_mb"'),
            'ini'        => $srvInfo['upload_max_filesize'],
            'hasIni'     => str_contains($secPage['body'], $srvInfo['upload_max_filesize']),
            'bodyLen'    => strlen($secPage['body']),
        ])
    );

    // Verify OTP model honors getOtpExpiryMinutes() = 15 (~900s)
    $otpModel = new OTP();
    $otpModel->generateOTP($tempOtpEmail, 'verify_email');
    $otpStmt = $db->prepare("SELECT TIMESTAMPDIFF(SECOND, NOW(), expires_at) FROM otp_codes WHERE identifier = ? ORDER BY id DESC LIMIT 1");
    $otpStmt->execute([$tempOtpEmail]);
    $otpDeltaSec = (int)$otpStmt->fetchColumn();
    assertDyn(
        $otpDeltaSec >= 840 && $otpDeltaSec <= 960,
        'OTP::generateOTP() sets DB expiry dynamically to 15 minutes (~900s)',
        "delta={$otpDeltaSec}s"
    );

    // Verify FileManager::upload() honors dynamic allowed_upload_extensions & MB ceiling
    setDbSetting($db, 'allowed_upload_extensions', 'png');
    $tmpPdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'e2e_pol_' . bin2hex(random_bytes(3)) . '.pdf';
    file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF");
    $tempSec11Files[] = $tmpPdf;
    $blockedExtRes = FileManager::upload([
        'name' => 'policy_test.pdf',
        'tmp_name' => $tmpPdf,
        'size' => filesize($tmpPdf),
        'error' => UPLOAD_ERR_OK,
    ], 'resumes', ALLOWED_RESUME_TYPES, getMaxResumeBytes());
    assertDyn(
        !$blockedExtRes['success'] && (
            str_contains(strtolower($blockedExtRes['error']), 'not match authorized types')
            || str_contains(strtolower($blockedExtRes['error']), 'disabled by admin')
        ),
        'FileManager::upload() blocks valid PDF when pdf extension disabled via allowed_upload_extensions',
        $blockedExtRes['error']
    );

    // Now allow pdf + restrict max_resume_mb=1 and test size rejection on 1.3MB payload
    setDbSetting($db, 'allowed_upload_extensions', 'pdf,png');
    setDbSetting($db, 'max_resume_mb', '1');
    $tmpBigPdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'e2e_big_' . bin2hex(random_bytes(3)) . '.pdf';
    file_put_contents($tmpBigPdf, "%PDF-1.4\n" . str_repeat('A', 1350000) . "\n%%EOF");
    $tempSec11Files[] = $tmpBigPdf;
    $sizeFailRes = FileManager::upload([
        'name' => 'too_big.pdf',
        'tmp_name' => $tmpBigPdf,
        'size' => filesize($tmpBigPdf),
        'error' => UPLOAD_ERR_OK,
    ], 'resumes', ALLOWED_RESUME_TYPES, getMaxResumeBytes());
    assertDyn(
        !$sizeFailRes['success'] && str_contains(strtolower($sizeFailRes['error']), 'exceeds limit'),
        'FileManager::upload() enforces dynamic max_resume_mb=1 MB ceiling',
        $sizeFailRes['error']
    );

    // B) Admin Customization Policies Tab (timezone, pagination caps, AI limits)
    $polPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME            => $csrfToken,
        'active_tab'               => 'policies',
        'site_timezone'            => 'America/New_York',
        'items_per_page'           => '9',
        'admin_items_per_page'     => '25',
        'ai_rate_limit_per_min'    => '12',
        'chatbot_rate_limit_per_min' => '20',
    ], $adminCookie);
    assertDyn($polPost['code'] === 302, 'HTTP POST /admin/customization (active_tab=policies) saves policy settings');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    $appliedTz = applyConfiguredTimezone();
    assertDyn(
        $appliedTz === 'America/New_York'
            && date_default_timezone_get() === 'America/New_York'
            && getItemsPerPage() === 9
            && getAdminItemsPerPage() === 25
            && getAiRateLimitPerMin() === 12
            && getChatbotRateLimitPerMin() === 20,
        'Timezone, pagination & AI/chatbot rate limit helpers honor DB policies immediately',
        json_encode([
            'tz' => $appliedTz,
            'perPage' => getItemsPerPage(),
            'adminPerPage' => getAdminItemsPerPage(),
            'ai' => getAiRateLimitPerMin(),
            'bot' => getChatbotRateLimitPerMin(),
        ])
    );

    // Invalid timezone & extreme pagination bounds are safely rejected/clamped
    httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME        => $csrfToken,
        'active_tab'           => 'policies',
        'site_timezone'        => 'Mars/Olympus',
        'items_per_page'       => '999',
        'admin_items_per_page' => '999',
    ], $adminCookie);
    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    assertDyn(
        getSetting('site_timezone', '', true) === 'Asia/Kolkata'
            && getItemsPerPage() === 50
            && getAdminItemsPerPage() === 100,
        'Invalid timezone falls back to Asia/Kolkata & extreme pagination clamps at 50/100'
    );

    $polPage = httpReqDyn("http://127.0.0.1:{$testPort}/admin/customization?tab=policies", $adminCookie);
    assertDyn(
        $polPage['code'] === 200
            && str_contains($polPage['body'], 'id="panel_policies"')
            && str_contains($polPage['body'], 'name="site_timezone"')
            && str_contains($polPage['body'], 'name="role_sidebar_hidden_jobseeker_submitted"'),
        'GET /admin/customization?tab=policies renders Policy Limits & Role Sidebar visibility UI'
    );

    // ---------------------------------------------------------
    // 12. ROLE & USER SIDEBAR VISIBILITY (ITEM 6B)
    // ---------------------------------------------------------
    echo "\n--- Section 12: Role & User Sidebar Visibility (Item 6B) ---\n";

    // A) /admin/menus visibility_scope filtering (create temp seeker_dashboard menu item with recruiter_owner_admin -> update)
    $tmpMenuPath = '/recruiter/e2e-scope-' . bin2hex(random_bytes(3));
    $menuStore = httpPostDyn("http://127.0.0.1:{$testPort}/admin/menus/store", [
        CSRF_TOKEN_NAME    => $csrfToken,
        'menu_group'       => 'recruiter_dashboard',
        'label'            => 'Owner Only Control',
        'link_path'        => $tmpMenuPath,
        'icon_class'       => 'fas fa-crown',
        'sort_order'       => '99',
        'is_active'        => '1',
        'visibility_scope' => 'recruiter_owner_admin',
    ], $adminCookie);
    $menuRowStmt = $db->prepare("SELECT id, visibility_scope FROM menus WHERE menu_group = 'recruiter_dashboard' AND link_path = ? LIMIT 1");
    $menuRowStmt->execute([$tmpMenuPath]);
    $menuCreated = $menuRowStmt->fetch(PDO::FETCH_ASSOC);
    $tempMenuId = $menuCreated ? (int)$menuCreated['id'] : null;
    assertDyn(
        $menuStore['code'] === 302 && $menuCreated && $menuCreated['visibility_scope'] === 'recruiter_owner_admin',
        'POST /admin/menus/store persists visibility_scope=recruiter_owner_admin'
    );

    // Update menu item to verify POST /admin/menus/update/{id} preserves & mutates visibility_scope
    if ($tempMenuId !== null) {
        httpPostDyn("http://127.0.0.1:{$testPort}/admin/menus/update/{$tempMenuId}", [
            CSRF_TOKEN_NAME    => $csrfToken,
            'label'            => 'Owner Only Updated',
            'link_path'        => $tmpMenuPath,
            'icon_class'       => 'fas fa-crown',
            'sort_order'       => '99',
            'is_active'        => '1',
            'visibility_scope' => 'recruiter_owner_admin',
        ], $adminCookie);
    }

    clearMenuCache();
    clearUserSidebarCache();

    // B) TeamAccessService seat filtering & orphan #section:Monetization cleanup on Interviewer Recruiter HTTP /recruiter/dashboard
    $interviewerDash = httpReqDyn("http://127.0.0.1:{$testPort}/recruiter/dashboard", $interviewerCookie);
    $interviewerSidebar = '';
    if (preg_match('/<aside class="sidebar"[^>]*>.*?<\/aside>/s', $interviewerDash['body'], $mIntSb)) {
        $interviewerSidebar = $mIntSb[0];
    }
    $intDiag = [
        'code' => $interviewerDash['code'],
        'hasBadge' => str_contains($interviewerSidebar, 'Interviewer / Panelist'),
        'hasIntLink' => str_contains($interviewerSidebar, '/recruiter/interviews'),
        'noTmpMenu' => !str_contains($interviewerSidebar, $tmpMenuPath),
        'noBilling' => !str_contains($interviewerSidebar, '/recruiter/billing"'),
        'noTeam' => !str_contains($interviewerSidebar, '/recruiter/team"'),
        'noMonetizationHdr' => !str_contains($interviewerSidebar, '>Monetization<'),
    ];
    assertDyn(
        $intDiag['code'] === 200
            && $intDiag['hasBadge']
            && $intDiag['hasIntLink']
            && $intDiag['noTmpMenu']
            && $intDiag['noBilling']
            && $intDiag['noTeam']
            && $intDiag['noMonetizationHdr'],
        'Interviewer Recruiter HTTP dashboard shows seat badge, hides Billing/Team/Owner-only links & removes empty Monetization header',
        json_encode($intDiag)
    );

    // Confirm Owner seat CAN see owner_admin scoped item + Billing in-process
    $_SESSION = [
        'user_id'   => $tempRecOwnerId,
        'user_role' => 'recruiter',
        'role'      => 'recruiter',
        'logged_in' => true,
    ];
    clearMenuCache();
    clearUserSidebarCache($tempRecOwnerId);
    $ownerPaths = array_column(getMenusByGroup('recruiter_dashboard'), 'link_path');
    assertDyn(
        in_array($tmpMenuPath, $ownerPaths, true)
            && in_array('/recruiter/billing', $ownerPaths, true)
            && in_array('/recruiter/team', $ownerPaths, true),
        'Owner Recruiter seat sees Owner-only custom menu, Billing & Team links'
    );
    $_SESSION = [];

    // C) Global Role Hidden Links (Customizer Policies Tab) & protected /seeker/dashboard guard
    $roleVisPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                            => $csrfToken,
        'active_tab'                               => 'policies',
        'role_sidebar_hidden_jobseeker_submitted'  => '1',
        'role_sidebar_hidden_jobseeker'            => ['/seeker/saved-jobs', '/seeker/dashboard'],
    ], $adminCookie);
    assertDyn($roleVisPost['code'] === 302, 'HTTP POST /admin/customization updates global role_sidebar_hidden_jobseeker');

    Cache::forget('site_settings_all');
    Cache::forgetByPrefix('site_settings_');
    clearMenuCache();
    $savedSeekerHidden = getRoleHiddenSidebarLinks('jobseeker');
    $seekerDashAfterRoleHide = httpReqDyn("http://127.0.0.1:{$testPort}/seeker/dashboard", $seekerCookie);
    $seekerSidebar1 = '';
    if (preg_match('/<aside class="sidebar"[^>]*>.*?<\/aside>/s', $seekerDashAfterRoleHide['body'], $mSkSb1)) {
        $seekerSidebar1 = $mSkSb1[0];
    }
    assertDyn(
        in_array('/seeker/saved-jobs', $savedSeekerHidden, true)
            && !in_array('/seeker/dashboard', $savedSeekerHidden, true)
            && $seekerDashAfterRoleHide['code'] === 200
            && str_contains($seekerSidebar1, '/seeker/dashboard"')
            && !str_contains($seekerSidebar1, '/seeker/saved-jobs"'),
        'Jobseeker sidebar hides globally hidden /seeker/saved-jobs while protecting /seeker/dashboard'
    );

    // D) Persisted Admin Tier (finance_admin) gating on Dashboard sidebar & HTTP routes
    $finAdminDash = httpReqDyn("http://127.0.0.1:{$testPort}/admin/dashboard", $scopedAdminCookie);
    $finSidebar = '';
    if (preg_match('/<aside class="sidebar"[^>]*>.*?<\/aside>/s', $finAdminDash['body'], $mFinSb)) {
        $finSidebar = $mFinSb[0];
    }
    $finDiag = [
        'code' => $finAdminDash['code'],
        'hasBadge' => str_contains($finSidebar, 'Finance Admin'),
        'hasReports' => str_contains($finSidebar, '/admin/reports'),
        'hasSubs' => str_contains($finSidebar, '/admin/subscriptions'),
        'noUsers' => !str_contains($finSidebar, '/admin/users"'),
        'noSec' => !str_contains($finSidebar, '/admin/security"'),
        'noBlogs' => !str_contains($finSidebar, '/admin/cms/blogs"'),
    ];
    $finAdminUsers = httpReqDyn("http://127.0.0.1:{$testPort}/admin/users", $scopedAdminCookie);
    $finAdminSec   = httpReqDyn("http://127.0.0.1:{$testPort}/admin/security", $scopedAdminCookie);
    assertDyn(
        $finDiag['code'] === 200
            && $finDiag['hasBadge']
            && $finDiag['hasReports']
            && $finDiag['hasSubs']
            && $finDiag['noUsers']
            && $finDiag['noSec']
            && $finDiag['noBlogs'],
        'Persisted finance_admin sees Finance badge & billing/reports links, omits Users/Security/CMS sidebar links',
        json_encode($finDiag)
    );
    assertDyn(
        in_array($finAdminUsers['code'], [302, 403], true) && in_array($finAdminSec['code'], [302, 403], true),
        'Persisted finance_admin receives HTTP 302/403 refusal on /admin/users and /admin/security',
        "users={$finAdminUsers['code']}, sec={$finAdminSec['code']}"
    );

    // E) Admin User Detail UI + Per-User Governance POST (/admin/users/governance/{id})
    $userDetailSeeker = httpReqDyn("http://127.0.0.1:{$testPort}/admin/users/{$tempSeekerId}", $adminCookie);
    assertDyn(
        $userDetailSeeker['code'] === 200
            && str_contains($userDetailSeeker['body'], 'id="userGovernanceForm"')
            && str_contains($userDetailSeeker['body'], '/admin/users/governance/' . $tempSeekerId),
        'GET /admin/users/{id} renders Role Scope & Sidebar Visibility governance form'
    );

    // Hide /seeker/assessments for just this one jobseeker user
    $govSeekerPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/users/governance/{$tempSeekerId}", [
        CSRF_TOKEN_NAME                => $csrfToken,
        'sidebar_visibility_submitted' => '1',
        'sidebar_hidden_links'         => ['/seeker/assessments'],
    ], $adminCookie);
    assertDyn($govSeekerPost['code'] === 302, 'POST /admin/users/governance/{id} saves per-user sidebar_hidden_links');

    $seekerDashUserOverride = httpReqDyn("http://127.0.0.1:{$testPort}/seeker/dashboard", $seekerCookie);
    $seekerSidebar2 = '';
    if (preg_match('/<aside class="sidebar"[^>]*>.*?<\/aside>/s', $seekerDashUserOverride['body'], $mSkSb2)) {
        $seekerSidebar2 = $mSkSb2[0];
    }
    assertDyn(
        $seekerDashUserOverride['code'] === 200
            && !str_contains($seekerSidebar2, '/seeker/assessments"'),
        'Per-user sidebar_hidden_links hides /seeker/assessments exclusively on target Seeker HTTP dashboard'
    );

    // Mutate scoped admin tier to tenant_admin + company scope via /admin/users/governance/{id}
    $govAdminPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/users/governance/{$tempScopedAdminId}", [
        CSRF_TOKEN_NAME                => $csrfToken,
        'admin_tier'                   => 'tenant_admin',
        'scope_company_id'             => (string)$tempCompanyId,
        'sidebar_visibility_submitted' => '1',
        'sidebar_hidden_links'         => ['/admin/companies'],
    ], $adminCookie);
    assertDyn($govAdminPost['code'] === 302, 'POST /admin/users/governance/{id} persists admin_tier=tenant_admin & scope_company_id');

    AdminScopeService::clearUserContextCache($tempScopedAdminId);
    $tenantCtx = AdminScopeService::getAdminContext($tempScopedAdminId);
    clearUserSidebarCache($tempScopedAdminId);
    $tenantUserHidden = getUserSidebarHiddenLinks($tempScopedAdminId);
    assertDyn(
        ($tenantCtx['role'] ?? '') === 'tenant_admin'
            && (int)($tenantCtx['company_id'] ?? 0) === $tempCompanyId
            && in_array('/admin/companies', $tenantUserHidden, true),
        'AdminScopeService::getAdminContext() & getUserSidebarHiddenLinks() load updated DB tier, company scope & hidden links',
        json_encode(['ctx' => $tenantCtx, 'hidden' => $tenantUserHidden])
    );

    // ------------------------------------------------------------------
    // 7. Homepage Section Ordering/Visibility, Footer Columns, Mandatory Admin 2FA Guard & Blog Snippet
    // ------------------------------------------------------------------
    $custHtmlPage = httpReqDyn("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie);
    assertDyn(
        $custHtmlPage['code'] === 200
            && str_contains($custHtmlPage['body'], 'name="home_section_order[hero]"')
            && str_contains($custHtmlPage['body'], 'name="home_section_hero_enabled"')
            && str_contains($custHtmlPage['body'], 'name="footer_col_order[col1]"')
            && str_contains($custHtmlPage['body'], 'name="footer_col1_enabled"'),
        'GET /admin/customization renders dynamic homepage section order/visibility & footer column controls'
    );

    $layoutOrderPost = httpPostDyn("http://127.0.0.1:{$testPort}/admin/customization", [
        CSRF_TOKEN_NAME                      => $csrfToken,
        'active_tab'                         => 'sections',
        'home_section_hero_enabled'          => '1',
        'home_section_hiring_banner_enabled' => '0',
        'home_section_cta_enabled'           => '1',
        'home_section_order'                 => [
            'cta'           => '1',
            'hero'          => '2',
            'hiring_banner' => '3',
            'categories'    => '4',
            'featured_ads'  => '5',
            'featured_jobs' => '6',
            'latest_jobs'   => '7',
            'faq'           => '8',
        ],
        'footer_col1_enabled'                => '1',
        'footer_col2_enabled'                => '0',
        'footer_col3_enabled'                => '1',
        'footer_col3_title'                  => 'Custom Legal Links',
        'footer_col_order'                   => [
            'col3' => '1',
            'col1' => '2',
            'col2' => '3',
        ],
    ], $adminCookie);
    assertDyn($layoutOrderPost['code'] === 302, 'POST /admin/customization persists homepage section order & footer column controls');

    $homeReordered = httpReqDyn("http://127.0.0.1:{$testPort}/");
    $posCta = strpos($homeReordered['body'], 'data-home-section="cta"');
    $posHero = strpos($homeReordered['body'], 'data-home-section="hero"');
    $posCol3 = strpos($homeReordered['body'], 'data-footer-col="col3"');
    $posCol1 = strpos($homeReordered['body'], 'data-footer-col="col1"');
    assertDyn(
        $homeReordered['code'] === 200
            && $posCta !== false
            && $posHero !== false
            && $posCta < $posHero
            && !str_contains($homeReordered['body'], 'data-home-section="hiring_banner"'),
        'Homepage GET / renders configured section order (cta before hero) and omits hidden hiring_banner',
        "cta={$posCta}, hero={$posHero}"
    );
    assertDyn(
        str_contains($homeReordered['body'], 'footer-grid-cols-2')
            && $posCol3 !== false
            && $posCol1 !== false
            && $posCol3 < $posCol1
            && !str_contains($homeReordered['body'], 'data-footer-col="col2"')
            && str_contains($homeReordered['body'], 'Custom Legal Links'),
        'Footer renders configured column order (col3 before col1), title override, and hides disabled col2',
        "col3={$posCol3}, col1={$posCol1}"
    );

    // Verify AccountSecurityService refuses disabling 2FA for administrator accounts
    require_once dirname(__DIR__, 2) . '/app/Services/AccountSecurityService.php';
    $admin2faBlock = AccountSecurityService::disableTwoFactor($tempAdminId, ['id' => $tempAdminId, 'role' => ROLE_ADMIN, 'password_hash' => 'x'], 'DummyPass123!');
    assertDyn(
        $admin2faBlock['success'] === false && str_contains(strtolower($admin2faBlock['error']), 'mandatory'),
        'AccountSecurityService::disableTwoFactor enforces mandatory 2FA lock for ROLE_ADMIN accounts'
    );

    // Verify admin CMS blog editor snippet preview uses dynamic domain URL instead of localhost:8080 over live HTTP
    $blogCreateHttp = httpReqDyn("http://127.0.0.1:{$testPort}/admin/cms/blogs/create", $adminCookie);
    assertDyn(
        $blogCreateHttp['code'] === 200 && !str_contains($blogCreateHttp['body'], 'localhost:8080'),
        'Live HTTP GET /admin/cms/blogs/create SEO snippet preview contains zero hardcoded localhost:8080 URLs'
    );

} finally {
    $cleanup();
}

echo "\n========================================================================\n";
echo " DYNAMIC ADMIN CONTROLS SUMMARY: {$passCount} PASSED, {$failCount} FAILED\n";
echo "========================================================================\n";
exit($failCount > 0 ? 1 : 0);
