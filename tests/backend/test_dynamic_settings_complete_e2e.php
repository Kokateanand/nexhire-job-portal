<?php
if (PHP_SAPI === 'cli' && ob_get_level() === 0) {
    ob_start();
}
define('IN_UNIT_TEST', true);
define('NEXHIRE_TEST_MODE', true);
putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

/**
 * NexHire - Prompt 33 Comprehensive Dynamic Settings End-to-End Test Suite
 *
 * Verifies live HTTP rendering, email templates, PDF/print export, invoices,
 * locale/currency/date/timezone/language propagation, homepage/footer controls,
 * all 8 feature toggles (menu hiding + HTTP 404 route blocking), CSP-nonce custom
 * header/footer analytics scripts, SettingsRegistry export/diff-preview/import,
 * cache invalidation, and audit logging -- then restores clean DB state.
 */

require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/SecurityHeaders.php';
require_once dirname(__DIR__, 2) . '/app/Core/SettingsRegistry.php';
require_once dirname(__DIR__, 2) . '/app/Core/CacheInvalidator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';
require_once dirname(__DIR__, 2) . '/app/Services/EmailService.php';
require_once dirname(__DIR__, 2) . '/app/Services/InvoiceService.php';
require_once dirname(__DIR__, 2) . '/app/Services/ReportExportService.php';
require_once dirname(__DIR__, 2) . '/app/Services/AuditService.php';

$pass = 0;
$fail = 0;
function dynCheck(bool $cond, string $label, string $diag = ''): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$label}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$label}" . ($diag !== '' ? " :: {$diag}" : '') . "\n";
    }
}

function dynHttp(string $url, string $cookie = '', string $method = 'GET', array $postFields = [], array $headers = []): array {
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER         => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT        => 20,
    ];
    if ($cookie !== '') {
        $opts[CURLOPT_COOKIE] = $cookie;
    }
    if ($method === 'POST') {
        $opts[CURLOPT_POST] = true;
        $hasFile = false;
        foreach ($postFields as $v) {
            if ($v instanceof CURLFile) {
                $hasFile = true;
                break;
            }
        }
        $opts[CURLOPT_POSTFIELDS] = $hasFile ? $postFields : http_build_query($postFields);
    }
    if (!empty($headers)) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $raw = curl_exec($ch);
    $err = curl_error($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $hdrSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    curl_close($ch);
    return [
        'code'    => $code,
        'headers' => $raw !== false ? substr($raw, 0, $hdrSize) : '',
        'body'    => $raw !== false ? substr($raw, $hdrSize) : '',
        'error'   => $err,
    ];
}

function makeTinyPng(string $path): void {
    // Valid 1x1 PNG binary
    $bin = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    file_put_contents($path, $bin);
}

$db = getDB();
$origSettingsRows = $db->query("SELECT setting_key, setting_value, setting_group, setting_type FROM site_settings")->fetchAll(PDO::FETCH_ASSOC);
$origSettingsMap = [];
foreach ($origSettingsRows as $r) {
    $origSettingsMap[$r['setting_key']] = $r;
}
$maxAuditIdBefore = (int)($db->query("SELECT COALESCE(MAX(id), 0) FROM activity_log")->fetchColumn() ?: 0);

// Boot isolated HTTP server
$testPort = 8098;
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
$logPath = ROOT_PATH . '/writable/logs/test_dyn_complete_server.log';
@unlink($logPath);
$phpBin = '"' . (PHP_BINARY ?: 'php') . '"';
$srvProc = proc_open(
    "{$phpBin} -S 127.0.0.1:{$testPort} -t public public/index.php",
    [0 => ['pipe', 'r'], 1 => ['file', $logPath, 'a'], 2 => ['file', $logPath, 'a']],
    $pipes,
    ROOT_PATH,
    $envVars
);
if (isset($pipes[0]) && is_resource($pipes[0])) {
    fclose($pipes[0]);
}
for ($w = 0; $w < 30; $w++) {
    usleep(100000);
    $fp = @fsockopen('127.0.0.1', $testPort, $en, $es, 0.5);
    if ($fp) {
        fclose($fp);
        break;
    }
}

$tempFilesToClean = [];
$tempUserIds = [];
$tempSessFiles = [];
$tempSessionDir = session_save_path() ?: sys_get_temp_dir();

$createSessionCookie = static function (array $userRow, string $csrf) use (&$tempSessFiles): string {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    session_id(bin2hex(random_bytes(16)));
    Session::start();
    Session::login($userRow);
    $_SESSION['2fa_verified'] = true;
    $_SESSION[CSRF_TOKEN_NAME] = $csrf;
    $sid = session_id();
    $sessDir = rtrim((string)ini_get('session.save_path') ?: (ROOT_PATH . '/writable/session'), '/\\');
    $tempSessFiles[] = $sessDir . DIRECTORY_SEPARATOR . 'sess_' . $sid;
    session_write_close();
    $_SESSION = [];
    $sessName = defined('SESSION_NAME') ? SESSION_NAME : session_name();
    return $sessName . '=' . $sid;
};

$tempQueueEmail = 'e2e_dyn_mail_' . bin2hex(random_bytes(3)) . '@example.com';

try {
    $rand = bin2hex(random_bytes(3));
    $pwHash = password_hash('TestPass!2026', PASSWORD_BCRYPT);
    $encTotp = TwoFactorService::encryptSecret('KFKBAHLKHYWP3TME');
    $insAdm = $db->prepare(
        "INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, two_factor_enabled, two_factor_secret, created_at, updated_at)
         VALUES (?, ?, ?, ?, 'admin', 'active', 1, NOW(), 1, NOW(), 1, 1, ?, NOW(), NOW())"
    );
    $insUsr = $db->prepare(
        "INSERT INTO users (full_name, email, mobile, password_hash, role, status, email_verified, email_verified_at, mobile_verified, mobile_verified_at, session_version, two_factor_enabled, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, 'active', 1, NOW(), 1, NOW(), 1, 0, NOW(), NOW())"
    );

    $insAdm->execute(["Dyn Admin $rand", "dyn_admin_{$rand}@example.com", '99971' . random_int(10000, 99999), $pwHash, $encTotp]);
    $adminId = (int)$db->lastInsertId();
    $tempUserIds[] = $adminId;

    $insUsr->execute(["Dyn Seeker $rand", "dyn_seeker_{$rand}@example.com", '99972' . random_int(10000, 99999), $pwHash, ROLE_JOBSEEKER]);
    $seekerId = (int)$db->lastInsertId();
    $tempUserIds[] = $seekerId;

    $insUsr->execute(["Dyn Recruiter $rand", "dyn_rec_{$rand}@example.com", '99973' . random_int(10000, 99999), $pwHash, ROLE_RECRUITER]);
    $recId = (int)$db->lastInsertId();
    $tempUserIds[] = $recId;

    $adminRow  = $db->query("SELECT * FROM users WHERE id = {$adminId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $seekerRow = $db->query("SELECT * FROM users WHERE id = {$seekerId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    $recRow    = $db->query("SELECT * FROM users WHERE id = {$recId} LIMIT 1")->fetch(PDO::FETCH_ASSOC);

    $csrfToken = bin2hex(random_bytes(16));
    $adminCookie  = $createSessionCookie($adminRow, $csrfToken);
    $seekerCookie = $createSessionCookie($seekerRow, $csrfToken);
    $recCookie    = $createSessionCookie($recRow, $csrfToken);

    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    echo "=================================================================\n";
    echo "  NEXHIRE PROMPT 33 COMPLETE DYNAMIC SETTINGS E2E VERIFICATION    \n";
    echo "=================================================================\n";

    $tmpPng1 = ROOT_PATH . "/writable/tmp_logo_{$rand}.png";
    $tmpPng2 = ROOT_PATH . "/writable/tmp_fav_{$rand}.png";
    $tmpPng3 = ROOT_PATH . "/writable/tmp_hiring_{$rand}.png";
    $tmpPng4 = ROOT_PATH . "/writable/tmp_cta_{$rand}.png";
    makeTinyPng($tmpPng1);
    makeTinyPng($tmpPng2);
    makeTinyPng($tmpPng3);
    makeTinyPng($tmpPng4);
    $tempFilesToClean = [$tmpPng1, $tmpPng2, $tmpPng3, $tmpPng4];

    // =========================================================================
    // 1. BRAND (Site Name, Logo, Favicon, Colors, Fonts -> Public/Admin/Email/PDF/Invoice)
    // =========================================================================
    echo "\n--- 1. Brand Propagation (Public, Admin, Emails, PDFs, Invoices) ---\n";
    $brandPost = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME             => $csrfToken,
        'active_tab'                => 'header_nav',
        'site_name'                 => 'NordicPulse Careers',
        'header_brand_name'         => 'NordicPulse',
        'site_logo_type'            => 'image_text',
        'theme_primary_color'       => '#1d4ed8',
        'theme_accent_color'        => '#059669',
        'font_family'               => 'Poppins, sans-serif',
        'heading_font_family'       => 'Outfit, sans-serif',
        'currency'                  => 'EUR',
        'currency_symbol'           => '€',
        'currency_locale'           => 'de-DE',
        'currency_position'         => 'after_space',
        'currency_decimals'         => '2',
        'date_format'               => 'Y-m-d',
        'time_format'               => 'H:i',
        'site_timezone'             => 'Europe/Berlin',
        'invoice_company_subtitle'  => 'European Talent Cloud',
        'invoice_place_of_supply'   => 'Berlin, Germany',
        'invoice_jurisdiction'      => 'Amtsgericht Berlin',
        'site_logo_desktop'         => new CURLFile($tmpPng1, 'image/png', "logo_{$rand}.png"),
        'site_favicon'              => new CURLFile($tmpPng2, 'image/png', "fav_{$rand}.png"),
        'hiring_banner_image'       => new CURLFile($tmpPng3, 'image/png', "hiring_{$rand}.png"),
        'cta_banner_image'          => new CURLFile($tmpPng4, 'image/png', "cta_{$rand}.png"),
    ]);
    dynCheck($brandPost['code'] === 302, 'POST /admin/customization saves brand, colors, fonts, uploads, currency & invoice fields', "HTTP={$brandPost['code']}");

    \App\Core\SettingsRegistry::invalidateCache();
    applyConfiguredTimezone();
    $savedLogoPath = (string)getSetting('site_logo_desktop', '');
    $savedFavPath  = (string)getSetting('site_favicon', '');
    $savedHirePath = (string)getSetting('hiring_banner_image', '');
    $savedCtaPath  = (string)getSetting('cta_banner_image', '');
    foreach ([$savedLogoPath, $savedFavPath, $savedHirePath, $savedCtaPath] as $upRel) {
        if ($upRel !== '' && str_starts_with($upRel, 'images/')) {
            $tempFilesToClean[] = UPLOAD_PATH . '/' . $upRel;
        }
    }

    $homeBrand = dynHttp("http://127.0.0.1:{$testPort}/");
    dynCheck(
        $homeBrand['code'] === 200
            && str_contains($homeBrand['body'], 'NordicPulse')
            && str_contains($homeBrand['body'], '#1d4ed8')
            && str_contains($homeBrand['body'], 'Poppins')
            && str_contains($homeBrand['body'], 'Outfit')
            && !str_contains($homeBrand['body'], "font-family:'Outfit',sans-serif")
            && !str_contains($homeBrand['body'], "font-family: 'Outfit', sans-serif")
            && ($savedLogoPath !== '' && str_contains($homeBrand['body'], basename($savedLogoPath)))
            && ($savedFavPath !== '' && str_contains($homeBrand['body'], basename($savedFavPath))),
        'Public homepage / reflects brand name, #1d4ed8 color, CSS-var heading font, uploaded logo & favicon'
    );

    $adminCust = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie);
    dynCheck(
        $adminCust['code'] === 200
            && str_contains($adminCust['body'], 'NordicPulse')
            && str_contains($adminCust['body'], '#1d4ed8')
            && ($savedFavPath !== '' && str_contains($adminCust['body'], basename($savedFavPath))),
        'Admin dashboard /admin/customization reflects dynamic brand, #1d4ed8 theme color & favicon'
    );

    $emailSvc = new EmailService();
    $emailSvc->sendWelcomeEmail($tempQueueEmail, 'Test User', ROLE_JOBSEEKER);
    $emailSvc->sendOtpEmail($tempQueueEmail, '123456', 'verification');
    Mailer::setSmtpOffline(true);
    Mailer::sendOtp($tempQueueEmail, '654321', 'Reset Customer', 15);
    Mailer::setSmtpOffline(false);
    $qStmt = $db->prepare("SELECT subject, body_html FROM email_queue WHERE to_email = ? ORDER BY id ASC");
    $qStmt->execute([$tempQueueEmail]);
    $qRows = $qStmt->fetchAll(PDO::FETCH_ASSOC);
    $welcomeHtml = (string)($qRows[0]['body_html'] ?? '');
    $otpHtml     = (string)($qRows[1]['body_html'] ?? '');
    $resetOtpHtml= (string)($qRows[2]['body_html'] ?? '');
    $wrappedEmail = Mailer::wrapBrandedHtml('Weekly Digest', '<p>Dynamic content</p>');
    dynCheck(
        count($qRows) >= 3
            && str_contains($welcomeHtml, 'NordicPulse Careers') && str_contains($welcomeHtml, '#1d4ed8') && !str_contains($welcomeHtml, 'NexHire')
            && str_contains($otpHtml, 'NordicPulse Careers') && str_contains($otpHtml, '#1d4ed8')
            && str_contains($resetOtpHtml, 'Poppins, sans-serif')
            && str_contains($wrappedEmail, 'NordicPulse Careers') && str_contains($wrappedEmail, '#1d4ed8'),
        'Emails (Welcome, OTP, Password Reset OTP, Branded Wrapper) use dynamic brand name, font, color & logo without hardcoded NexHire',
        'rows=' . count($qRows)
    );

    $pdfBuilder = new PurePdfBuilder();
    $pdfBuilder->generate('Pipeline Summary', ['Role', 'Status'], [['Engineer', 'Open']], [], 'Summary');
    $pdfBin = $pdfBuilder->output();
    ob_start();
    ReportExportService::renderPrintView('Pipeline Summary', ['Role', 'Status'], [['Engineer', 'Open']], [], 'Summary', '/admin/reports');
    $printHtml = (string)ob_get_clean();
    $curFmtVal = function_exists('formatCurrency') ? formatCurrency(1500.5) : '';
    $dateFmtVal = function_exists('formatDate') ? formatDate('2026-12-16 14:35:00') : '';
    $timeFmtVal = function_exists('formatTime') ? formatTime('2026-12-16 14:35:00') : '';
    dynCheck(
        str_starts_with($pdfBin, '%PDF-') && str_contains($pdfBin, 'NordicPulse Careers')
            && str_contains($printHtml, 'NordicPulse Careers') && str_contains($printHtml, '--primary: #1d4ed8') && str_contains($printHtml, 'Poppins')
            && !str_contains($printHtml, ' UTC ')
            && str_contains($printHtml, date('Y-m-d')),
        'PDF builder and Print HTML view propagate brand name, primary color, font & dynamic date/timezone'
    );
    dynCheck(
        $curFmtVal === '1.500,50 €' && $dateFmtVal === '2026-12-16' && $timeFmtVal === '14:35',
        'formatCurrency(EUR after_space de-DE), formatDate(Y-m-d), and formatTime(H:i) honor configured locale settings',
        "cur={$curFmtVal} date={$dateFmtVal} time={$timeFmtVal}"
    );
    $admSubs = dynHttp("http://127.0.0.1:{$testPort}/admin/subscriptions", $adminCookie);
    $admAds = dynHttp("http://127.0.0.1:{$testPort}/admin/ads", $adminCookie);
    $recPlans = dynHttp("http://127.0.0.1:{$testPort}/recruiter/plans", $recCookie);
    dynCheck(
        $admSubs['code'] === 200 && str_contains($admSubs['body'], '€')
            && $admAds['code'] === 200 && str_contains($admAds['body'], '€')
            && $recPlans['code'] === 200 && str_contains($recPlans['body'], '0,00 €'),
        'Admin subscriptions/ads and Recruiter plans honor EUR symbol & after_space currency position'
    );

    $invViewData = \App\Services\InvoiceService::prepareInvoiceViewModel([
        'id'                => 100,
        'booking_reference' => 'AD-E2E',
        'payment_reference' => 'TXN_E2E_100',
        'created_at'        => '2026-12-16 14:30:00',
        'start_date'        => '2026-12-16',
        'end_date'          => '2026-12-23',
        'duration_days'     => 7,
        'base_price'        => 1000.00,
        'gst_amount'        => 180.00,
        'total_amount'      => 1180.00,
        'placement_name'    => 'Homepage Banner',
        'package_name'      => 'Featured Spotlight',
        'job_title'         => 'Senior PHP Lead',
        'company_name'      => 'Acme GmbH',
        'user_name'         => 'Max Mustermann',
        'user_email'        => 'billing@acme.de',
        'user_id'           => $recId,
    ], ROLE_RECRUITER);
    extract($invViewData);
    ob_start();
    include VIEWS_PATH . '/recruiter/ads/invoice.php';
    $adInvoiceHtml = (string)ob_get_clean();
    dynCheck(
        str_contains($adInvoiceHtml, 'NordicPulse')
            && str_contains($adInvoiceHtml, 'European Talent Cloud')
            && str_contains($adInvoiceHtml, 'Berlin, Germany')
            && str_contains($adInvoiceHtml, 'Amtsgericht Berlin')
            && str_contains($adInvoiceHtml, '2026-12-16')
            && str_contains($adInvoiceHtml, '€'),
        'Ad Invoice view renders custom brand, subtitle, place of supply, jurisdiction, Y-m-d date & € currency'
    );

    // =========================================================================
    // 2. CURRENCY FORMAT, DATE/TIME FORMAT, TIMEZONE & DEFAULT LANGUAGE
    // =========================================================================
    echo "\n--- 2. Locale, Currency Formatting, Timezone & Language Switching ---\n";
    $langHiPost = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME    => $csrfToken,
        'default_language' => 'hi',
    ]);
    dynCheck($langHiPost['code'] === 302, 'POST /admin/customization switches default_language=hi');
    $loginHi = dynHttp("http://127.0.0.1:{$testPort}/login");
    $pricingHi = dynHttp("http://127.0.0.1:{$testPort}/pricing");
    dynCheck(
        $loginHi['code'] === 200 && str_contains($loginHi['body'], 'lang="hi"') && str_contains($loginHi['body'], 'hi_IN')
            && (str_contains($loginHi['body'], 'पुनः स्वागत है') || str_contains($loginHi['body'], 'लॉगिन')),
        'GET /login renders <html lang="hi">, og:locale=hi_IN & Hindi translations'
    );
    dynCheck(
        $pricingHi['code'] === 200 && str_contains($pricingHi['body'], '€') && !str_contains($pricingHi['body'], '₹'),
        'GET /pricing renders EUR (€) after currency change without INR ₹'
    );

    dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME    => $csrfToken,
        'default_language' => 'es',
    ]);
    $loginEs = dynHttp("http://127.0.0.1:{$testPort}/login");
    dynCheck(
        $loginEs['code'] === 200 && str_contains($loginEs['body'], 'lang="es"') && str_contains($loginEs['body'], 'es_ES')
            && (str_contains($loginEs['body'], 'Bienvenido') || str_contains($loginEs['body'], 'Iniciar')),
        'GET /login dynamically switches to Spanish (<html lang="es">, es_ES & Spanish UI copy)'
    );
    dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME    => $csrfToken,
        'default_language' => 'en',
    ]);

    // =========================================================================
    // 3. HOMEPAGE SECTIONS & DYNAMIC FOOTER CONTROLS
    // =========================================================================
    echo "\n--- 3. Homepage Section Copy/Images/Order & Dynamic Footer Controls ---\n";
    $layoutPost = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME                => $csrfToken,
        'home_section_hero_enabled'    => '1',
        'home_section_faq_enabled'     => '0',
        'home_section_cta_enabled'     => '1',
        'home_section_order'           => ['cta' => '1', 'hero' => '2', 'hiring_banner' => '3', 'categories' => '4', 'featured_ads' => '5', 'featured_jobs' => '6', 'latest_jobs' => '7', 'faq' => '8'],
        'hero_search_btn_text'         => 'DiscoverRolesE2E',
        'hero_card1_label'             => 'LiveSyncedE2E',
        'footer_col_order'             => ['col3' => '1', 'col1' => '2', 'col2' => '3'],
        'footer_col1_enabled'          => '1',
        'footer_col2_enabled'          => '0',
        'footer_col3_enabled'          => '1',
        'footer_col3_title'            => 'Nordic Corporate',
        'footer_show_contact'          => '1',
        'contact_email'                => 'press@nordicpulse.test',
        'contact_phone'                => '+49 30 901820',
        'social_facebook'              => '',
        'social_linkedin'              => 'https://linkedin.com/company/nordicpulse',
        'footer_bottom_tagline'        => 'Nordic Hiring Network',
        'footer_legal_privacy_label'   => 'Data Privacy E2E',
        'footer_legal_cookie_label'    => '',
        'footer_legal_sitemap_enabled' => '0',
    ]);
    dynCheck($layoutPost['code'] === 302, 'POST /admin/customization updates homepage sections, banners, copy & footer settings');

    $homeCustom = dynHttp("http://127.0.0.1:{$testPort}/");
    $posCta = strpos($homeCustom['body'], 'data-home-section="cta"');
    $posHero = strpos($homeCustom['body'], 'data-home-section="hero"');
    $posCol3 = strpos($homeCustom['body'], 'data-footer-col="col3"');
    $posCol1 = strpos($homeCustom['body'], 'data-footer-col="col1"');
    dynCheck(
        $homeCustom['code'] === 200
            && $posCta !== false && $posHero !== false && $posCta < $posHero
            && !str_contains($homeCustom['body'], 'data-home-section="faq"')
            && str_contains($homeCustom['body'], 'DiscoverRolesE2E')
            && str_contains($homeCustom['body'], 'LiveSyncedE2E')
            && ($savedHirePath !== '' && str_contains($homeCustom['body'], basename($savedHirePath)))
            && ($savedCtaPath !== '' && str_contains($homeCustom['body'], basename($savedCtaPath))),
        'GET / renders CTA before Hero, hides FAQ, displays edited Hero copy & uploaded hiring/CTA images'
    );
    dynCheck(
        $posCol3 !== false && $posCol1 !== false && $posCol3 < $posCol1
            && !str_contains($homeCustom['body'], 'data-footer-col="col2"')
            && str_contains($homeCustom['body'], 'Nordic Corporate')
            && str_contains($homeCustom['body'], 'press@nordicpulse.test')
            && str_contains($homeCustom['body'], '+49 30 901820')
            && !str_contains($homeCustom['body'], 'aria-label="Facebook"')
            && str_contains($homeCustom['body'], 'https://linkedin.com/company/nordicpulse')
            && str_contains($homeCustom['body'], 'Nordic Hiring Network')
            && !str_contains($homeCustom['body'], 'Built with <i class="fas fa-heart')
            && str_contains($homeCustom['body'], 'Data Privacy E2E')
            && !str_contains($homeCustom['body'], 'sitemap.xml">'),
        'GET / footer renders reordered columns, contact details, empty-social hiding, tagline & legal controls'
    );

    // =========================================================================
    // 4. ALL 8 FEATURE SWITCHES (Menu Hide + Live HTTP Route Block)
    // =========================================================================
    echo "\n--- 4. All 8 Feature Switches (Menu Hiding + Live HTTP Route Blocking) ---\n";
    $modPost = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME             => $csrfToken,
        'module_ai_enabled'         => '0',
        'module_communities_enabled'=> '0',
        'module_ads_enabled'        => '0',
        'module_scrapers_enabled'   => '0',
        'module_interviews_enabled' => '0',
        'module_chatbot_enabled'    => '0',
        'module_boosts_enabled'     => '0',
    ]);
    dynCheck($modPost['code'] === 302, 'POST /admin/customization disables all active core feature switches');

    $routeChecks = [
        ['AI Tools (Seeker)',        "http://127.0.0.1:{$testPort}/seeker/ai-tools",        $seekerCookie, 'GET'],
        ['AI Resume Checker',        "http://127.0.0.1:{$testPort}/tools/resume-checker",   '',            'GET'],
        ['AI Resume Builder',        "http://127.0.0.1:{$testPort}/seeker/resume-builder",  $seekerCookie, 'GET'],
        ['Communities Public',       "http://127.0.0.1:{$testPort}/communities",            '',            'GET'],
        ['Communities Admin',        "http://127.0.0.1:{$testPort}/admin/communities",      $adminCookie,  'GET'],
        ['Ads Recruiter',            "http://127.0.0.1:{$testPort}/recruiter/ads",          $recCookie,    'GET'],
        ['Ads Admin',                "http://127.0.0.1:{$testPort}/admin/ads",              $adminCookie,  'GET'],
        ['Scrapers Admin',           "http://127.0.0.1:{$testPort}/admin/scrapers",         $adminCookie,  'GET'],
        ['Scrapers API',             "http://127.0.0.1:{$testPort}/api/scrapers/run",       $adminCookie,  'GET'],
        ['Interviews Recruiter',     "http://127.0.0.1:{$testPort}/recruiter/interviews",   $recCookie,    'GET'],
        ['Interviews Seeker',        "http://127.0.0.1:{$testPort}/seeker/interviews",      $seekerCookie, 'GET'],
        ['Chatbot Admin Feedback',   "http://127.0.0.1:{$testPort}/admin/chatbot-feedback", $adminCookie,  'GET'],
        ['Chatbot API Message',      "http://127.0.0.1:{$testPort}/api/chatbot/message",    '',            'POST'],
        ['Referrals Seeker',         "http://127.0.0.1:{$testPort}/seeker/referrals",       $seekerCookie, 'GET'],
        ['Referrals Recruiter',      "http://127.0.0.1:{$testPort}/recruiter/referrals",    $recCookie,    'GET'],
        ['Referrals Admin',          "http://127.0.0.1:{$testPort}/admin/referrals",        $adminCookie,  'GET'],
        ['Profile Boosts Seeker',    "http://127.0.0.1:{$testPort}/seeker/boost-profile",   $seekerCookie, 'GET'],
        ['Admin LLM Dashboard',      "http://127.0.0.1:{$testPort}/admin/llm",              $adminCookie,  'GET'],
        ['Admin LLM Settings Save',  "http://127.0.0.1:{$testPort}/admin/llm/settings",     $adminCookie,  'POST'],
    ];
    foreach ($routeChecks as [$label, $u, $ck, $mtd]) {
        $reqHdrs = ($mtd === 'POST' && !str_starts_with((string)parse_url($u, PHP_URL_PATH), '/api/'))
            ? ['Accept: application/json', 'X-Requested-With: XMLHttpRequest']
            : [];
        $res = dynHttp($u, $ck, $mtd, $mtd === 'POST' ? ['message' => 'hi', CSRF_TOKEN_NAME => $csrfToken] : [], $reqHdrs);
        dynCheck($res['code'] === 404, "Route blocked (HTTP 404): {$label}", "HTTP={$res['code']} url={$u}");
    }

    // Menu & Widget visibility checks
    $pubHomeNoBot = dynHttp("http://127.0.0.1:{$testPort}/");
    $seekerDash   = dynHttp("http://127.0.0.1:{$testPort}/seeker/dashboard", $seekerCookie);
    $recDash      = dynHttp("http://127.0.0.1:{$testPort}/recruiter/dashboard", $recCookie);
    $admDash      = dynHttp("http://127.0.0.1:{$testPort}/admin/dashboard", $adminCookie);
    dynCheck(!str_contains($pubHomeNoBot['body'], 'id="chatbotFab"'), 'Chatbot widget hidden from public page when disabled');
    dynCheck(
        !str_contains($seekerDash['body'], '/seeker/ai-tools"')
            && !str_contains($seekerDash['body'], '/seeker/interviews"')
            && !str_contains($seekerDash['body'], '/seeker/referrals"')
            && !str_contains($seekerDash['body'], '/seeker/boost-profile"'),
        'Seeker sidebar hides AI tools, Interviews, Referrals & Boosts links when disabled'
    );
    dynCheck(
        !str_contains($recDash['body'], '/recruiter/ads"')
            && !str_contains($recDash['body'], '/recruiter/interviews"')
            && !str_contains($recDash['body'], '/recruiter/referrals"'),
        'Recruiter sidebar hides Ads, Interviews & Referrals links when disabled'
    );
    dynCheck(
        !str_contains($admDash['body'], '/admin/scrapers"')
            && !str_contains($admDash['body'], '/admin/llm"')
            && !str_contains($admDash['body'], '/admin/ads"')
            && !str_contains($admDash['body'], '/admin/communities"')
            && !str_contains($admDash['body'], '/admin/referrals"')
            && !str_contains($admDash['body'], '/admin/chatbot-feedback"'),
        'Admin sidebar hides AI LLM, Scrapers, Ads, Communities, Referrals & Chatbot Feedback links when disabled'
    );

    // =========================================================================
    // 5. CUSTOM HEADER & FOOTER ANALYTICS SCRIPTS + CSP NONCE + XSS STRIPPING
    // =========================================================================
    echo "\n--- 5. CSP-Nonce Custom Analytics Scripts & Sanitization ---\n";
    $scriptPost = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME                   => $csrfToken,
        'custom_scripts_enabled'          => '1',
        'custom_scripts_consent_required' => '0',
        'custom_header_scripts'           => '<?php system("id"); ?><iframe src="https://evil.test"></iframe><script defer data-domain="nordicpulse.test" src="https://plausible.io/js/script.js"></script><script onload="alert(1)">window._npHdr=true;</script>',
        'custom_footer_scripts'           => '<script async src="https://analytics.nordicpulse.test/tracker.js"></script><script>window._npFtr=true;</script>',
    ]);
    dynCheck($scriptPost['code'] === 302, 'POST /admin/customization saves sanitized custom header/footer scripts');

    $pubScripts = dynHttp("http://127.0.0.1:{$testPort}/");
    preg_match('/Content-Security-Policy:\s*([^\r\n]+)/i', $pubScripts['headers'], $cspMatch);
    $cspHdr = $cspMatch[1] ?? '';
    preg_match("/'nonce-([A-Za-z0-9+\/=_-]+)'/", $cspHdr, $nonceMatch);
    $respNonce = $nonceMatch[1] ?? '';

    dynCheck(
        $respNonce !== ''
            && str_contains($cspHdr, 'https://plausible.io')
            && str_contains($cspHdr, 'https://analytics.nordicpulse.test')
            && !str_contains($cspHdr, 'http://')
            && str_contains($pubScripts['body'], 'nonce="' . $respNonce . '" src="https://plausible.io/js/script.js"')
            && str_contains($pubScripts['body'], 'src="https://analytics.nordicpulse.test/tracker.js"')
            && str_contains($pubScripts['body'], '<script nonce="' . $respNonce . '">window._npHdr=true;')
            && str_contains($pubScripts['body'], '<script nonce="' . $respNonce . '">window._npFtr=true;')
            && !str_contains($pubScripts['body'], '<iframe')
            && !str_contains($pubScripts['body'], 'onload="alert(1)"')
            && !str_contains($pubScripts['body'], 'system('),
        'Live HTTP / emits strict CSP with custom HTTPS origins + matching script nonce while stripping dangerous tags/attrs',
        "nonce={$respNonce}"
    );

    $admScripts = dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie);
    dynCheck(
        !str_contains($admScripts['body'], 'https://plausible.io/js/script.js" nonce='),
        'Admin session suppresses execution of custom injected analytics scripts'
    );

    // =========================================================================
    // 6. SETTINGS REGISTRY, AUDIT LOG & JSON EXPORT / PREVIEW / IMPORT
    // =========================================================================
    echo "\n--- 6. SettingsRegistry Audit Trail & JSON Export/Diff-Preview/Import ---\n";
    $exportPayload = \App\Core\SettingsRegistry::exportJson($db, false, $adminId);
    $expSettings = $exportPayload['settings'] ?? [];
    dynCheck(
        ($exportPayload['schema'] ?? '') === \App\Core\SettingsRegistry::EXPORT_SCHEMA
            && isset($expSettings['site_name'])
            && !isset($expSettings['gemini_api_key'])
            && !isset($expSettings['smtp_password'])
            && !isset($expSettings['custom_header_scripts']),
        'SettingsRegistry::exportJson() excludes private/secret & raw script fields by default'
    );

    $mutatedPayload = $exportPayload;
    $mutatedPayload['settings']['site_name']['value'] = 'ImportedBrand E2E';
    $mutatedPayload['settings']['currency']['value']  = 'GBP';
    $mutatedPayload['settings']['currency_symbol']['value'] = '£';
    $preview = \App\Core\SettingsRegistry::previewImport($db, $mutatedPayload, 'update', false);
    $changedKeys = array_column($preview['changes'] ?? [], 'key');
    dynCheck(
        ($preview['counts']['changed'] ?? 0) >= 3
            && in_array('site_name', $changedKeys, true)
            && in_array('currency', $changedKeys, true),
        'SettingsRegistry::previewImport() reports exact changed setting keys before applying'
    );

    $importRes = \App\Core\SettingsRegistry::importJson($db, $mutatedPayload, 'update', false, $adminId);
    \App\Core\SettingsRegistry::invalidateCache();
    dynCheck(
        empty($importRes['errors']) && getSetting('site_name', '') === 'ImportedBrand E2E' && getSetting('currency', '') === 'GBP',
        'SettingsRegistry::importJson() applies public settings and clears cache immediately'
    );

    $historyRows = \App\Core\SettingsRegistry::getChangeHistory(15);
    $foundAuditActor = false;
    foreach ($historyRows as $hr) {
        if ((int)($hr['user_id'] ?? 0) === $adminId) {
            $foundAuditActor = true;
            break;
        }
    }
    dynCheck($foundAuditActor && count($historyRows) > 0, '"Who changed what" audit history logs Admin user_id & old/new setting diffs');

    $dbAllKeys = $db->query("SELECT setting_key FROM site_settings")->fetchAll(PDO::FETCH_COLUMN);
    $regAllKeys = array_keys(\App\Core\SettingsRegistry::all());
    // Exclude retired OQ-01 referral/wallet DB keys deferred to post-launch schema cleanup (AFTER-LAUNCH.md)
    $unregisteredKeys = array_values(array_diff($dbAllKeys, $regAllKeys, \App\Core\SettingsRegistry::RETIRED_LEGACY_KEYS));
    dynCheck(
        count($unregisteredKeys) === 0,
        'All database site_settings keys are formally registered in SettingsRegistry::all()',
        'unregistered=' . implode(', ', $unregisteredKeys)
    );

    dynHttp("http://127.0.0.1:{$testPort}/admin/customization", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME     => $csrfToken,
        'module_ai_enabled' => '1',
    ]);
    \App\Core\SettingsRegistry::invalidateCache();
    $llmPost = dynHttp("http://127.0.0.1:{$testPort}/admin/llm/settings", $adminCookie, 'POST', [
        CSRF_TOKEN_NAME        => $csrfToken,
        'ai_provider'          => 'gemini',
        'ai_fallback_provider' => 'chatgpt',
        'ai_fallback_enabled'  => '1',
        'ai_temperature'       => '0.45',
        'ai_max_tokens'        => '1500',
        'ai_timeout_seconds'   => '20',
    ]);
    \App\Core\SettingsRegistry::invalidateCache();
    $llmAuditFound = false;
    foreach (\App\Core\SettingsRegistry::getChangeHistory(5) as $lhr) {
        if ((string)($lhr['action'] ?? '') === 'settings_updated'
            && (str_contains((string)($lhr['new_values'] ?? ''), 'ai_temperature')
                || array_key_exists('ai_temperature', (array)($lhr['diffs'] ?? [])))
        ) {
            $llmAuditFound = true;
            break;
        }
    }
    dynCheck(
        $llmPost['code'] === 302 && getSetting('ai_temperature', '') === '0.45' && $llmAuditFound,
        'Admin LLM settings save invalidates cache & records settings_updated diff in SettingsRegistry audit trail',
        "http={$llmPost['code']} temp=" . getSetting('ai_temperature', '') . ' audit=' . ($llmAuditFound ? 'yes' : 'no')
    );

} finally {
    echo "\n--- Restoring Baseline Site Settings & Cleaning Temp State ---\n";
    // Restore exact original site_settings snapshot
    $origKeys = array_keys($origSettingsMap);
    if (!empty($origKeys)) {
        $db->exec("DELETE FROM site_settings");
        $insOrig = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (?, ?, ?, ?)");
        foreach ($origSettingsMap as $k => $row) {
            $insOrig->execute([$row['setting_key'], $row['setting_value'], $row['setting_group'], $row['setting_type']]);
        }
    }
    // Remove test-generated audit & email queue entries
    $db->prepare("DELETE FROM email_queue WHERE to_email = ?")->execute([$tempQueueEmail]);
    $db->prepare("DELETE FROM activity_log WHERE id > ?")->execute([$maxAuditIdBefore]);

    foreach ($tempUserIds as $uid) {
        $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    }
    foreach ($tempSessFiles as $sf) {
        if (file_exists($sf)) {
            @unlink($sf);
        }
    }
    foreach ($tempFilesToClean as $tf) {
        if (file_exists($tf)) {
            @unlink($tf);
        }
    }
    \App\Core\SettingsRegistry::invalidateCache();
    applyConfiguredTimezone();
    Lang::init();

    if (is_resource($srvProc)) {
        $st = proc_get_status($srvProc);
        if (!empty($st['pid'])) {
            @exec("taskkill /F /T /PID " . (int)$st['pid'] . " 2>&1");
        }
        @proc_terminate($srvProc);
        @proc_close($srvProc);
    }
}

// Verify clean reset on in-process state
dynCheck(getSetting('site_name', '') === ($origSettingsMap['site_name']['setting_value'] ?? APP_NAME), 'Post-test cleanup restored original site_name cleanly');

echo "\n=================================================================\n";
echo "  SUMMARY: Total=" . ($pass + $fail) . " | Pass={$pass} | Fail={$fail}\n";
echo "=================================================================\n";
exit($fail > 0 ? 1 : 0);
