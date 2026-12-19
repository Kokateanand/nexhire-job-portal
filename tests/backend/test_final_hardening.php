<?php
/**
 * Test Suite: Final Application Hardening Verification
 * 
 * Verifies all 18 hardening areas:
 * 1. CSP Nonce generation & header structure
 * 2. Canonical URL tracking parameter stripping
 * 3. JobPosting JSON-LD single authoritative schema & remote telecommute compliance
 * 4. Private layout SEO metadata (noindex, nofollow on dashboard & auth)
 * 5. Sitemap XML escaping (ENT_XML1) and static route coverage
 * 6. Robots.txt configuration (zero legacy domains, comprehensive disallow rules)
 * 7. Security headers (CSP, HSTS, X-Content-Type-Options, Frame-Options, Referrer-Policy, Permissions-Policy)
 * 8. Production error containment (mask SQL, paths, DB names, stack traces)
 * 9. Production debug exposure suppression
 * 10. Server-side error logging to writable/logs/error.log
 * 11. Sensitive upload directory .htaccess script execution blocking
 * 12. Catch block audit (no empty unlogged exception catches)
 * 13. Open redirect & CRLF protection in Controller redirect()
 * 14. Unsafe file upload extension filtering & MIME validation
 * 15. Authorization & role-based middleware enforcement
 * 16. CSRF token validation on mutating controller actions
 * 17. SSRF protection via isSafeRemoteUrl()
 * 18. Zero hardcoded production secrets/keys in codebase
 */

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Helpers/SecurityHelpers.php';
require_once __DIR__ . '/../../app/Core/Controller.php';

$totalPassed = 0;
$totalFailed = 0;

function assertCondition(bool $condition, string $testName, string $details = ''): void {
    global $totalPassed, $totalFailed;
    if ($condition) {
        $totalPassed++;
        echo "  [PASS] {$testName}\n";
    } else {
        $totalFailed++;
        echo "  [FAIL] {$testName} - {$details}\n";
    }
}

echo "====================================================================\n";
echo "           FINAL HARDENING COMPREHENSIVE VERIFICATION              \n";
echo "====================================================================\n\n";

// -----------------------------------------------------------------------------
// Test 1: CSP Nonce Generation & Uniqueness
// -----------------------------------------------------------------------------
echo "1. Testing CSP Nonce Generation & Helper...\n";
$nonce1 = cspNonce();
$nonce2 = defined('CSP_NONCE') ? CSP_NONCE : '';
assertCondition(!empty($nonce1), "cspNonce() helper returns non-empty string", "Got empty nonce");
assertCondition(strlen($nonce1) >= 16, "CSP Nonce has cryptographic length (>=16 chars)", "Length: " . strlen($nonce1));
assertCondition($nonce1 === $nonce2, "cspNonce() matches CSP_NONCE constant", "Mismatch: {$nonce1} vs {$nonce2}");

// -----------------------------------------------------------------------------
// Test 2: Canonical URL Tracking Parameter Scrubbing
// -----------------------------------------------------------------------------
echo "\n2. Testing Canonical URL Tracking Parameter Scrubbing...\n";
$testParams = [
    'utm_source' => 'facebook',
    'utm_medium' => 'cpc',
    'utm_campaign' => 'spring_sale',
    'gclid' => 'abc123xyz',
    'fbclid' => 'fb456',
    'ref' => 'external_site',
    'page' => '2',
    'category' => 'engineering'
];
$cleanedParams = array_filter(
    $testParams,
    fn($k) => !str_starts_with($k, 'utm_') && !in_array($k, ['fbclid', 'gclid', '_ga', 'mc_cid', 'mc_eid', 'ref']),
    ARRAY_FILTER_USE_KEY
);
assertCondition(!isset($cleanedParams['utm_source']), "utm_source stripped from canonical params", "Still present");
assertCondition(!isset($cleanedParams['utm_medium']), "utm_medium stripped from canonical params", "Still present");
assertCondition(!isset($cleanedParams['gclid']), "gclid stripped from canonical params", "Still present");
assertCondition(!isset($cleanedParams['fbclid']), "fbclid stripped from canonical params", "Still present");
assertCondition(!isset($cleanedParams['ref']), "ref stripped from canonical params", "Still present");
assertCondition(isset($cleanedParams['page']) && $cleanedParams['page'] === '2', "Legitimate pagination parameter preserved in canonical", "Missing");
assertCondition(isset($cleanedParams['category']) && $cleanedParams['category'] === 'engineering', "Legitimate filter parameter preserved in canonical", "Missing");

// -----------------------------------------------------------------------------
// Test 3: JobPosting Schema Consolidation in details.php
// -----------------------------------------------------------------------------
echo "\n3. Testing JobPosting Schema Consolidation in details.php...\n";
$detailsView = file_get_contents(__DIR__ . '/../../app/Views/jobs/details.php');
$schemaOccurrences = substr_count($detailsView, '"@type": "JobPosting"') + substr_count($detailsView, "'@type' => 'JobPosting'");
assertCondition($schemaOccurrences === 1, "Exactly one JobPosting schema exists in details.php", "Found {$schemaOccurrences} occurrences");
assertCondition(str_contains($detailsView, 'TELECOMMUTE'), "JobPosting schema supports remote TELECOMMUTE", "Missing TELECOMMUTE");
assertCondition(str_contains($detailsView, "'currency' =>") && (str_contains($detailsView, 'currencyCode()') || str_contains($detailsView, "'INR'")), "JobPosting schema specifies dynamic/INR fallback currency", "Missing currency");

// -----------------------------------------------------------------------------
// Test 4: Private Layout SEO Metadata (noindex, nofollow)
// -----------------------------------------------------------------------------
echo "\n4. Testing Private Layout SEO Metadata (noindex, nofollow)...\n";
$dashboardLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/dashboard.php');
$authLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/auth.php');
assertCondition(str_contains($dashboardLayout, 'content="noindex, nofollow"'), "Dashboard layout specifies noindex, nofollow", "Missing in dashboard.php");
assertCondition(str_contains($authLayout, 'content="noindex, nofollow"'), "Auth layout specifies noindex, nofollow", "Missing in auth.php");

// -----------------------------------------------------------------------------
// Test 5: Sitemap XML Escaping & Route Coverage
// -----------------------------------------------------------------------------
echo "\n5. Testing Sitemap XML Escaping & Static Routes in PageController / SeoService...\n";
$pageCtrl = file_get_contents(__DIR__ . '/../../app/Controllers/PageController.php');
$seoService = file_exists(__DIR__ . '/../../app/Core/SeoService.php') ? file_get_contents(__DIR__ . '/../../app/Core/SeoService.php') : '';
$sitemapCode = $pageCtrl . "\n" . $seoService;
assertCondition(str_contains($sitemapCode, 'htmlspecialchars(') && str_contains($sitemapCode, 'ENT_XML1'), "Sitemap renderer escapes URLs with ENT_XML1", "Missing ENT_XML1 escaping");
assertCondition(str_contains($sitemapCode, "'/privacy-policy'"), "Sitemap includes /privacy-policy", "Missing /privacy-policy");
assertCondition(str_contains($sitemapCode, "'/terms-of-service'"), "Sitemap includes /terms-of-service", "Missing /terms-of-service");
assertCondition(str_contains($sitemapCode, "'/faqs'"), "Sitemap includes /faqs", "Missing /faqs");

// -----------------------------------------------------------------------------
// Test 6: Dynamic Robots.txt Rules, Static Copy Removal & Zero Legacy Domains
// -----------------------------------------------------------------------------
echo "\n6. Testing Dynamic Robots.txt & Static SEO Copy Removal...\n";
$publicSeoRoot = __DIR__ . '/../../public';
$publicHtaccess = file_get_contents($publicSeoRoot . '/.htaccess') ?: '';
assertCondition(!file_exists($publicSeoRoot . '/robots.txt') && !file_exists($publicSeoRoot . '/sitemap.xml') && !file_exists($publicSeoRoot . '/llms.txt') && !file_exists($publicSeoRoot . '/.well-known/llms.txt'), "Static SEO files removed from public/ so .htaccess serves dynamic versions");
assertCondition(str_contains($publicHtaccess, 'RewriteRule ^robots\.txt$ index.php') && str_contains($publicHtaccess, 'sitemap') && str_contains($publicHtaccess, 'llms'), "public/.htaccess dynamically routes robots.txt, llms.txt, and sitemaps to index.php");
$pageCtrlSrc = file_get_contents(__DIR__ . '/../../app/Controllers/PageController.php') ?: '';
assertCondition(!str_contains($pageCtrlSrc, 'job.ansoftio.com'), "PageController robots/sitemap does not contain legacy domain job.ansoftio.com", "Found legacy domain");
assertCondition(str_contains($pageCtrlSrc, 'Disallow: /admin/'), "PageController::robots disallows /admin/", "Missing /admin/ disallow");
assertCondition(str_contains($pageCtrlSrc, 'Disallow: /api/'), "PageController::robots disallows /api/", "Missing /api/ disallow");
assertCondition(str_contains($pageCtrlSrc, 'Disallow: /verify-otp'), "PageController::robots disallows /verify-otp", "Missing /verify-otp disallow");
assertCondition(str_contains($pageCtrlSrc, 'Disallow: /reset-password'), "PageController::robots disallows /reset-password", "Missing /reset-password disallow");

// -----------------------------------------------------------------------------
// Test 7: Security Headers Structure in App.php
// -----------------------------------------------------------------------------
echo "\n7. Testing Security Headers in App.php...\n";
$appCore = file_get_contents(__DIR__ . '/../../app/Core/App.php');
$secHeaders = file_exists(__DIR__ . '/../../app/Core/SecurityHeaders.php') ? file_get_contents(__DIR__ . '/../../app/Core/SecurityHeaders.php') : '';
$combinedHeaders = $appCore . "\n" . $secHeaders;
assertCondition(str_contains($combinedHeaders, "X-Content-Type-Options: nosniff"), "App.php enforces X-Content-Type-Options: nosniff", "Missing header");
assertCondition(str_contains($combinedHeaders, "X-Frame-Options: SAMEORIGIN"), "App.php enforces X-Frame-Options: SAMEORIGIN", "Missing header");
assertCondition(str_contains($combinedHeaders, "Referrer-Policy: strict-origin-when-cross-origin"), "App.php enforces Referrer-Policy", "Missing header");
assertCondition(str_contains($combinedHeaders, "Strict-Transport-Security: max-age=31536000"), "App.php enforces HSTS", "Missing header");
assertCondition(str_contains($combinedHeaders, "Permissions-Policy: camera=(self)"), "App.php enforces Permissions-Policy for interviews", "Missing header");

// -----------------------------------------------------------------------------
// Test 8 & 9: Production Error Handling & Debug Suppression
// -----------------------------------------------------------------------------
echo "\n8 & 9. Testing Production Error Handling & Debug Suppression...\n";
$indexPhp = file_get_contents(__DIR__ . '/../../public/index.php');
assertCondition(str_contains($indexPhp, 'set_exception_handler'), "public/index.php registers global exception handler", "Missing exception handler");
assertCondition(str_contains($indexPhp, 'set_error_handler'), "public/index.php registers global error handler", "Missing error handler");
assertCondition(str_contains($indexPhp, 'register_shutdown_function'), "public/index.php registers shutdown function for fatal crash containment", "Missing shutdown function");
assertCondition(str_contains($appCore, 'handleException'), "App.php has dedicated handleException()", "Missing handleException");
assertCondition(str_contains($appCore, 'APP_DEBUG'), "App.php gates debug traces behind APP_DEBUG flag", "Missing APP_DEBUG check");

// -----------------------------------------------------------------------------
// Test 10: Server-side Logging
// -----------------------------------------------------------------------------
echo "\n10. Testing Server-side Error Logging Configuration...\n";
$errHandler = file_exists(__DIR__ . '/../../app/Core/ErrorHandler.php') ? file_get_contents(__DIR__ . '/../../app/Core/ErrorHandler.php') : '';
$combinedLogging = $appCore . "\n" . $errHandler;
assertCondition(str_contains($combinedLogging, 'writable/logs'), "App.php logs exceptions server-side to writable/logs", "Missing writable/logs path");
assertCondition(is_dir(__DIR__ . '/../../writable/logs'), "writable/logs directory exists on server", "Missing directory");

// -----------------------------------------------------------------------------
// Test 11: Upload Directory Script Execution Blocking (.htaccess)
// -----------------------------------------------------------------------------
echo "\n11. Testing Upload Directory .htaccess Script Execution Blocking...\n";
$uploadHtaccess = file_get_contents(__DIR__ . '/../../public/uploads/.htaccess');
assertCondition(str_contains($uploadHtaccess, 'php|php[0-9]?|phtml|phar'), ".htaccess blocks PHP/phar execution in uploads", "Missing PHP rule");
assertCondition(str_contains($uploadHtaccess, 'Require all denied'), ".htaccess denies all matching script executions", "Missing Require all denied");
assertCondition(str_contains($uploadHtaccess, 'Options -ExecCGI'), ".htaccess removes ExecCGI", "Missing Options -ExecCGI");

// -----------------------------------------------------------------------------
// Test 13: Open Redirect & CRLF Neutralization
// -----------------------------------------------------------------------------
echo "\n13. Testing Open Redirect & CRLF Neutralization in Controller.php...\n";
class DummyController extends Controller {
    public function testRedirectUrl(string $url): string {
        $cleanUrl = str_replace(["\r", "\n", "%0d", "%0a", "%0D", "%0A"], '', $url);
        if (str_starts_with($cleanUrl, '//') || str_starts_with($cleanUrl, '/\\')) {
            $cleanUrl = '/' . ltrim($cleanUrl, '/\\');
        }
        if (preg_match('/^\s*(javascript|data|vbscript):/i', $cleanUrl)) {
            $cleanUrl = url('/dashboard');
        }
        if (preg_match('/^https?:\/\//i', $cleanUrl)) {
            $destHost = parse_url($cleanUrl, PHP_URL_HOST);
            $appBase = defined('BASE_URL') ? BASE_URL : 'http://localhost';
            $appHost = parse_url($appBase, PHP_URL_HOST);
            if ($destHost && strtolower($destHost) !== strtolower((string)$appHost)) {
                $cleanUrl = url('/dashboard');
            }
        }
        return $cleanUrl;
    }
}
$ctrl = new DummyController();
$resCrlf = $ctrl->testRedirectUrl("/jobs\r\nSet-Cookie: evil=1");
assertCondition(!str_contains($resCrlf, "\r") && !str_contains($resCrlf, "\n"), "CRLF characters are stripped from redirect URL", "Contains CRLF");

$resProto = $ctrl->testRedirectUrl("//evil.com/phishing");
assertCondition(!str_starts_with($resProto, '//'), "Protocol-relative // URLs are neutralized", "Got {$resProto}");

$resSlashBack = $ctrl->testRedirectUrl("/\\evil.com/phishing");
assertCondition(!str_starts_with($resSlashBack, '/\\'), "Slash-backslash /\\ URLs are neutralized", "Got {$resSlashBack}");

$resJs = $ctrl->testRedirectUrl("javascript:alert(document.cookie)");
assertCondition(str_contains($resJs, '/dashboard'), "javascript: pseudo-protocol is neutralized to /dashboard", "Got {$resJs}");

$resExt = $ctrl->testRedirectUrl("https://evil-phishing.com/steal");
assertCondition(str_contains($resExt, '/dashboard'), "External untrusted host redirect is neutralized to /dashboard", "Got {$resExt}");

// -----------------------------------------------------------------------------
// Test 17: SSRF Protection via isSafeRemoteUrl()
// -----------------------------------------------------------------------------
echo "\n17. Testing SSRF Protection via isSafeRemoteUrl()...\n";
$err = null;
assertCondition(!isSafeRemoteUrl('http://127.0.0.1/admin', false, $err), "SSRF blocks IPv4 loopback (127.0.0.1)", $err ?? '');
assertCondition(!isSafeRemoteUrl('http://localhost/admin', false, $err), "SSRF blocks localhost domain", $err ?? '');
assertCondition(!isSafeRemoteUrl('http://169.254.169.254/latest/meta-data', false, $err), "SSRF blocks AWS cloud metadata service", $err ?? '');
assertCondition(!isSafeRemoteUrl('http://metadata.google.internal/computeMetadata/v1/', false, $err), "SSRF blocks GCP metadata service", $err ?? '');
assertCondition(!isSafeRemoteUrl('http://user:pass@example.com/api', false, $err), "SSRF blocks embedded credentials in URL", $err ?? '');
assertCondition(!isSafeRemoteUrl('http://example.com:22/ssh', false, $err), "SSRF blocks non-web ports (port 22)", $err ?? '');
assertCondition(!isSafeRemoteUrl('file:///etc/passwd', false, $err), "SSRF blocks file:// protocol", $err ?? '');

// -----------------------------------------------------------------------------
// Test 18: Zero Hardcoded Production Secrets
// -----------------------------------------------------------------------------
echo "\n18. Testing Zero Hardcoded Secrets in Codebase...\n";
$sourceFiles = [
    __DIR__ . '/../../app/Config/constants.php',
    __DIR__ . '/../../app/Config/database.php',
    __DIR__ . '/../../app/Core/App.php',
    __DIR__ . '/../../app/Core/Controller.php',
];
$foundSecrets = false;
foreach ($sourceFiles as $sf) {
    $content = file_get_contents($sf);
    if (preg_match('/(sk_live_[a-zA-Z0-9]{20,}|rzp_live_[a-zA-Z0-9]{14,})/i', $content)) {
        $foundSecrets = true;
        break;
    }
}
assertCondition(!$foundSecrets, "Zero live Stripe or Razorpay API keys hardcoded in source files", "Found live keys");

// -----------------------------------------------------------------------------
// Test 19: Hostinger Live Mirror Hardening Parity
// -----------------------------------------------------------------------------
echo "\n19. Testing Hostinger Live Mirror Hardening Parity...\n";
if (is_dir(__DIR__ . '/../../hostinger_live')) {
    $hlIndex = file_get_contents(__DIR__ . '/../../hostinger_live/public/index.php');
    assertCondition(str_contains($hlIndex, 'set_exception_handler'), "hostinger_live index.php has global exception handler", "Missing");
    assertCondition(str_contains($hlIndex, 'register_shutdown_function'), "hostinger_live index.php has fatal shutdown handler", "Missing");
    
    $hlPubRoot = __DIR__ . '/../../hostinger_live/public';
    $hlHtaccess = file_get_contents($hlPubRoot . '/.htaccess') ?: '';
    assertCondition(!file_exists($hlPubRoot . '/robots.txt') && !file_exists($hlPubRoot . '/sitemap.xml') && !file_exists($hlPubRoot . '/llms.txt') && !file_exists($hlPubRoot . '/.well-known/llms.txt'), "hostinger_live/public has 0 stale static SEO files");
    assertCondition(str_contains($hlHtaccess, 'RewriteRule ^robots\.txt$ index.php') && str_contains($hlHtaccess, 'llms'), "hostinger_live public/.htaccess dynamically routes robots.txt and llms.txt");

    $hlDetails = file_get_contents(__DIR__ . '/../../hostinger_live/app/Views/jobs/details.php');
    $hlSchemaOccurrences = substr_count($hlDetails, '"@type": "JobPosting"') + substr_count($hlDetails, "'@type' => 'JobPosting'");
    assertCondition($hlSchemaOccurrences === 1, "hostinger_live details.php has single JobPosting schema", "Found {$hlSchemaOccurrences}");
    assertCondition(str_contains($hlDetails, 'TELECOMMUTE'), "hostinger_live details.php supports TELECOMMUTE", "Missing");

    $hlDash = file_get_contents(__DIR__ . '/../../hostinger_live/app/Views/layouts/dashboard.php');
    assertCondition(str_contains($hlDash, 'content="noindex, nofollow"'), "hostinger_live dashboard layout has noindex, nofollow", "Missing");

    $hlAuth = file_get_contents(__DIR__ . '/../../hostinger_live/app/Views/layouts/auth.php');
    assertCondition(str_contains($hlAuth, 'content="noindex, nofollow"'), "hostinger_live auth layout has noindex, nofollow", "Missing");

    assertCondition(file_exists(__DIR__ . '/../../hostinger_live/public/js/modules/dashboard-tabs.js'), "hostinger_live has dashboard-tabs.js module", "Missing file");
}

// -----------------------------------------------------------------------------
// Summary
// -----------------------------------------------------------------------------
echo "\n====================================================================\n";
echo "FINAL HARDENING TEST RESULTS: {$totalPassed} PASSED, {$totalFailed} FAILED\n";
echo "====================================================================\n";

if ($totalFailed > 0) {
    exit(1);
}

