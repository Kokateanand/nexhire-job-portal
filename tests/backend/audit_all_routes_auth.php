<?php
/**
 * Route Authentication Auditor
 * Inspects all registered routes and analyzes server-side authentication enforcement.
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/Session.php';
require_once __DIR__ . '/../../app/Core/Router.php';
require_once __DIR__ . '/../../app/Core/Controller.php';

$router = new Router();
require_once __DIR__ . '/../../app/Config/routes.php';

$allRoutes = $router->getRoutes();

$publicPaths = [
    '/',
    '/about',
    '/contact',
    '/how-it-works',
    '/page/{slug}',
    '/site.webmanifest',
    '/manifest.json',
    '/BingSiteAuth.xml',
    '/google{hash}.html',
    '/llms.txt',
    '/.well-known/llms.txt',
    '/tools/pdf-compressor',
    '/tools/image-compressor',
    '/tools/ats-checker',
    '/tools/interview-practice',
    '/privacy-policy',
    '/privacy',
    '/terms-of-service',
    '/terms',
    '/faqs',
    '/faq',
    '/help',
    '/cookie-policy',
    '/cookies',
    '/pricing',
    '/companies',
    '/companies/{slug}',
    '/company/{slug}',
    '/salary-insights',
    '/govt-jobs',
    '/internships',
    '/blogs',
    '/blog',
    '/blogs/{slug}',
    '/blog/{slug}',
    '/blogs/{slug}/comment',
    '/sitemap.xml',
    '/sitemap',
    '/sitemap-pages.xml',
    '/sitemap-tools.xml',
    '/sitemap-jobs.xml',
    '/sitemap-companies.xml',
    '/sitemap-categories.xml',
    '/sitemap-blogs.xml',
    '/sitemap-communities.xml',
    '/sitemap-interviews.xml',
    '/robots.txt',
    '/ads/click/{id}',
    '/api/ads/click/{id}',
    '/api/ads/impression/{id}',
    '/search',
    '/jobs',
    '/jobs/search',
    '/jobs/{slug}',
    '/job/{slug}',
    '/jobs/id/{id}',
    '/tools',
    '/tools/pdf-compress',
    '/tools/image-compress',
    '/tools/typing-test',
    '/tools/age-calculator',
    '/tools/resume-checker',
    '/tools/resume-checker/analyze',
    '/tools/linkedin-optimizer',
    '/tools/linkedin-optimizer/analyze',
    '/tools/mock-interview',
    '/tools/mock-interview/start',
    '/resume-builder',
    '/api/v1/tools/resume-checker/analyze',
    '/api/v1/tools/linkedin-optimizer/analyze',
    '/api/v1/tools/mock-interview/start',
    '/communities',
    '/communities/{slug}',
    '/communities/post/{id}',
    '/interview-questions',
    '/interview-questions/company/{slug}',
    '/login',
    '/login/2fa',
    '/login/2fa/setup',
    '/login/otp',
    '/login/otp/resend',
    '/register',
    '/register/recruiter',
    '/register/recruiter/step1',
    '/register/recruiter/step2',
    '/verify-account',
    '/verify-account/submit',
    '/verify-account/resend',
    '/verify-account/update-mobile',
    '/verify-otp',
    '/resend-otp',
    '/forgot-password',
    '/reset-password',
    '/logout',
    '/api/captcha/challenge',
    '/api/captcha/verify',
    '/api/v1/captcha/verify',
    '/admin-login',
    '/admin/login',
    '/seeker/login',
    '/recruiter/login',
    '/api/states',
    '/api/districts',
    '/api/talukas',
    '/api/villages',
    '/api/pincode/{code}',
    '/api/jobs/search',
    '/api/v1/jobs/search',
    '/api/jobs/suggestions',
    '/api/companies/search',
    '/api/locations',
    '/api/v1/locations',
    '/api/categories',
    '/api/v1/categories',
    '/api/location-search',
    '/api/site-search',
    '/webhook/stripe',
    '/webhook/razorpay',
    '/webhook/phonepe',
    '/api/v1/webhook/stripe',
    '/api/v1/webhook/razorpay',
    '/api/v1/webhook/phonepe',
    '/webhook/ats',
    '/api/v1/webhook/ats',
    '/webhook/github',
    '/api/v1/webhook/github',
    '/webhook/email',
    '/api/v1/webhook/email',
    '/api/chatbot/message',
    '/api/v1/chatbot/message',
    '/api/chatbot/feedback',
    '/api/v1/chatbot/feedback',
    '/api/chatbot/ticket',
    '/api/v1/chatbot/ticket',
    '/api/v1/ping',
    '/api/v1/stats',
    '/api/v1/auth/token',
    '/api/v1/auth/refresh',
    '/api/v1/jobs',
    '/api/v1/jobs/categories',
    '/api/v1/jobs/{id}',
    '/files/signed-download',
    '/storage/signed',
    '/storage/private/download',
    '/resume/download/{filename}',
    '/secure-document/{folder}/{filename}',
];

$auditResults = [];
$totalInspected = 0;
$shouldRequireLoginCount = 0;
$verifiedCount = 0;
$unverifiedCount = 0;

// Scan controller files for constructor and action checks
$controllerCache = [];

function getControllerSource(string $controller): ?string {
    global $controllerCache;
    if (isset($controllerCache[$controller])) {
        return $controllerCache[$controller];
    }
    // Controllers can be in app/Controllers/ or app/Controllers/Api/v1/
    $paths = [
        APP_PATH . "/Controllers/{$controller}.php",
        APP_PATH . "/Controllers/" . str_replace('/', DIRECTORY_SEPARATOR, $controller) . ".php",
        APP_PATH . "/Controllers/" . str_replace('\\', DIRECTORY_SEPARATOR, $controller) . ".php",
    ];
    foreach ($paths as $p) {
        if (file_exists($p)) {
            $controllerCache[$controller] = file_get_contents($p);
            return $controllerCache[$controller];
        }
    }
    return null;
}

foreach ($allRoutes as $verb => $routes) {
    foreach ($routes as $route) {
        $totalInspected++;
        $path = $route['path'];
        $controller = $route['controller'];
        $method = $route['method'];
        $middleware = $route['middleware'] ?? [];

        // Check if route has explicit auth middleware
        $hasAuthMiddleware = false;
        foreach ($middleware as $m) {
            $mLow = strtolower(trim($m));
            if (str_starts_with($mLow, 'auth') || str_starts_with($mLow, 'role')) {
                $hasAuthMiddleware = true;
                break;
            }
        }

        // Determine if route should require login
        $isPublic = in_array($path, $publicPaths, true);
        
        // Also check if path starts with known public prefixes
        if (str_starts_with($path, '/admin-login') || str_starts_with($path, '/install') || $path === '/cron/run' || $path === '/api/cron/run') {
            $isPublic = true;
        }

        $shouldRequireLogin = !$isPublic;

        // Check controller-level protection
        $hasControllerConstructAuth = false;
        $hasActionAuth = false;

        $source = getControllerSource($controller);
        if ($source) {
            // Check constructor
            if (preg_match('/function\s+__construct\s*\([^)]*\)\s*\{([^}]+)\}/is', $source, $mCons)) {
                $consBody = $mCons[1];
                if (str_contains($consBody, 'requireRole') || 
                    str_contains($consBody, 'requireAuth') || 
                    str_contains($consBody, 'requireAuthenticatedUser') ||
                    str_contains($consBody, "!Session::has('user_id')") ||
                    str_contains($consBody, '!Session::isLoggedIn()')
                ) {
                    $hasControllerConstructAuth = true;
                }
            }

            // Check action method
            if (preg_match('/function\s+' . preg_quote($method, '/') . '\s*\([^)]*\)[^{]*\{/is', $source, $mMethod, PREG_OFFSET_CAPTURE)) {
                $startPos = $mMethod[0][1] + strlen($mMethod[0][0]);
                $methodSub = substr($source, $startPos, 2500); // look at first 2500 chars of method
                if (str_contains($methodSub, 'requireAuth') || 
                    str_contains($methodSub, 'requireRole') || 
                    str_contains($methodSub, 'requireAuthenticatedUser') || 
                    str_contains($methodSub, 'assertCompanyVerified') ||
                    str_contains($methodSub, '!Session::isLoggedIn()') ||
                    str_contains($methodSub, "!Session::has('user_id')")
                ) {
                    $hasActionAuth = true;
                }
            }
        }

        $isVerified = $hasAuthMiddleware || $hasControllerConstructAuth || $hasActionAuth;

        if ($shouldRequireLogin) {
            $shouldRequireLoginCount++;
            if ($isVerified) {
                $verifiedCount++;
            } else {
                $unverifiedCount++;
            }
        }

        $auditResults[] = [
            'verb' => $verb,
            'path' => $path,
            'controller' => $controller,
            'method' => $method,
            'middleware' => implode(', ', $middleware),
            'should_require_login' => $shouldRequireLogin,
            'has_auth_middleware' => $hasAuthMiddleware,
            'has_construct_auth' => $hasControllerConstructAuth,
            'has_action_auth' => $hasActionAuth,
            'is_verified' => $isVerified,
            'status' => $shouldRequireLogin ? ($isVerified ? 'VERIFIED' : 'UNVERIFIED') : 'PUBLIC',
        ];
    }
}

echo "=== NexHire Route Authentication Audit ===\n";
echo "Total Routes Inspected: {$totalInspected}\n";
echo "Routes Requiring Login: {$shouldRequireLoginCount}\n";
echo "  - Verified on Server: {$verifiedCount}\n";
echo "  - Unverified/Open:    {$unverifiedCount}\n\n";

if ($unverifiedCount > 0) {
    echo "⚠️ UNVERIFIED ROUTES DETECTED:\n";
    foreach ($auditResults as $r) {
        if ($r['should_require_login'] && !$r['is_verified']) {
            echo "  [{$r['verb']}] {$r['path']} -> {$r['controller']}@{$r['method']} (Middleware: '{$r['middleware']}')\n";
        }
    }
} else {
    echo "✅ 100% of routes requiring login verify the user on the server!\n";
}
exit($unverifiedCount > 0 ? 1 : 0);
