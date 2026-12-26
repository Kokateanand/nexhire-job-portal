<?php
/**
 * NexHire - Flow Atlas Static Metadata Exporter (Dev Only)
 *
 * Uses PHP Reflection on every route's Controller::method to extract:
 *   - Exact source file and line range (including traits)
 *   - Views rendered ($this->view(...)) and resolved files in app/Views/
 *   - Redirect targets, DB tables mutated, notifications/emails/audit side effects
 *   - Assigned Flow ID (F01..F18)
 *   - View inclusion graph across all files under app/Views/
 *
 * Output: test-results/atlas/static-map.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$rootDir = dirname(__DIR__, 3);
if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('ROOT_PATH')) {
    define('ROOT_PATH', $rootDir);
}
if (!defined('VIEWS_PATH')) {
    define('VIEWS_PATH', $rootDir . '/app/Views');
}

require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Config/constants.php';

$routesPath = $rootDir . '/tests/e2e/routes.json';
if (!is_file($routesPath)) {
    fwrite(STDERR, "Missing tests/e2e/routes.json. Run php tests/e2e/export_routes.php first.\n");
    exit(1);
}

$inventory = json_decode((string)file_get_contents($routesPath), true);
if (!is_array($inventory) || !isset($inventory['routes'])) {
    fwrite(STDERR, "Invalid routes.json format.\n");
    exit(1);
}

$resolveViewFile = static function (string $viewDot) use ($rootDir): ?string {
    $viewsBase = $rootDir . '/app/Views/';
    $direct = $viewsBase . str_replace('.', '/', $viewDot) . '.php';
    if (is_file($direct)) {
        return ltrim(str_replace('\\', '/', substr($direct, strlen($rootDir))), '/');
    }
    $kebab = $viewsBase . str_replace(['.', '_'], ['/', '-'], $viewDot) . '.php';
    if (is_file($kebab)) {
        return ltrim(str_replace('\\', '/', substr($kebab, strlen($rootDir))), '/');
    }
    $snake = $viewsBase . str_replace(['.', '-'], ['/', '_'], $viewDot) . '.php';
    if (is_file($snake)) {
        return ltrim(str_replace('\\', '/', substr($snake, strlen($rootDir))), '/');
    }
    return null;
};

$assignFlow = static function (array $route): string {
    $method = strtoupper((string)($route['method'] ?? 'GET'));
    $path = (string)($route['path'] ?? '/');
    $controller = (string)($route['controller'] ?? '');
    $action = (string)($route['action'] ?? '');

    // F18: Installer, cron, webhooks, REST API v1
    if (
        str_starts_with($path, '/install')
        || str_starts_with($path, '/cron/')
        || str_starts_with($path, '/api/cron/')
        || str_starts_with($path, '/webhook/')
        || str_starts_with($path, '/api/v1/')
        || $path === '/api/scrapers/run'
        || $path === '/api/scrapers/check-run'
        || $path === '/csp-report'
        || $path === '/api/realtime/sync'
        || $path === '/api/realtime/stream'
        || str_starts_with($path, '/api/push/')
    ) {
        return 'F18';
    }

    // F02: Auth, verify, login, logout, reset, 2FA, dashboard redirect
    if (
        $controller === 'AuthController'
        || $controller === 'DashboardController'
        || str_starts_with($path, '/login')
        || str_starts_with($path, '/register')
        || str_starts_with($path, '/verify-')
        || str_starts_with($path, '/resend-otp')
        || str_starts_with($path, '/forgot-password')
        || str_starts_with($path, '/reset-password')
        || str_starts_with($path, '/logout')
        || str_contains($path, 'admin-login')
        || $path === '/admin/login'
        || $path === '/seeker/login'
        || $path === '/recruiter/login'
        || str_starts_with($path, '/api/captcha/')
    ) {
        return 'F02';
    }

    // F01: Public visitor browsing, search, jobs, companies, blogs, tools, communities, interview questions
    if (
        in_array($controller, ['PageController', 'SearchController', 'CMSController', 'ToolsController', 'CommunityController', 'InterviewQuestionsController', 'ChatbotController', 'LocationController', 'StorageController'], true)
        || ($controller === 'JobController' && in_array($action, ['index', 'search', 'show', 'showById', 'reportJob', 'apiSearch', 'suggestions', 'apiCategories', 'redirectAdClick', 'trackAdClick', 'trackAdImpression'], true))
    ) {
        // Team invite accept belongs to F10 (recruiter team invite acceptance)
        if (str_starts_with($path, '/team/invite/accept')) {
            return 'F10';
        }
        // Admin password/support or cron handled above; resume/document download used across seeker/recruiter/F01
        if (str_starts_with($path, '/resume/download') || str_starts_with($path, '/secure-document') || str_starts_with($path, '/files/') || str_starts_with($path, '/storage/')) {
            return 'F04';
        }
        return 'F01';
    }

    // F03: Seeker profile, resumes, AI tools, visibility
    if (
        $controller === 'ProfileController'
        || $controller === 'AIController'
        || str_starts_with($path, '/seeker/profile')
        || str_starts_with($path, '/jobseeker/profile')
        || str_starts_with($path, '/seeker/resumes')
        || str_starts_with($path, '/seeker/ai-')
        || str_starts_with($path, '/resume-builder')
        || str_starts_with($path, '/seeker/resume-builder')
        || str_starts_with($path, '/api/resumes/')
        || $path === '/seeker/visibility/toggle'
        || $path === '/seeker/preferences'
        || $path === '/seeker/preferences/skip'
        || $path === '/seeker/dashboard'
        || $path === '/jobseeker'
        || $path === '/jobseeker/dashboard'
        || $path === '/seeker/profile-views'
        || $path === '/api/seeker/profile-views'
    ) {
        return 'F03';
    }

    // F04: Seeker apply, track, saved jobs, alerts, block company, fraud reports
    if (
        str_starts_with($path, '/seeker/apply')
        || str_starts_with($path, '/seeker/applications')
        || str_starts_with($path, '/jobseeker/applications')
        || str_starts_with($path, '/seeker/saved-jobs')
        || str_starts_with($path, '/jobseeker/saved-jobs')
        || str_starts_with($path, '/seeker/save-job')
        || str_starts_with($path, '/seeker/unsave-job')
        || str_starts_with($path, '/seeker/job-alerts')
        || str_starts_with($path, '/jobseeker/job-alerts')
        || str_starts_with($path, '/jobseeker/alerts')
        || str_starts_with($path, '/seeker/block-company')
        || str_starts_with($path, '/seeker/unblock-company')
        || str_starts_with($path, '/seeker/blocked-companies')
        || $path === '/seeker/fraud-reports'
    ) {
        return 'F04';
    }

    // F05: Seeker assessments, interviews, messages, notifications, boost, settings, export-data
    if (
        $controller === 'AssessmentController'
        || $controller === 'MessageController'
        || $controller === 'NotificationController'
        || $controller === 'InterviewController'
        || str_starts_with($path, '/seeker/interviews')
        || str_starts_with($path, '/seeker/boost-profile')
        || str_starts_with($path, '/seeker/billing/')
        || str_starts_with($path, '/seeker/settings')
        || str_starts_with($path, '/jobseeker/settings')
        || $path === '/seeker/export-data'
    ) {
        // Distinguish recruiter interview reschedule / feedback if any
        if (str_starts_with($path, '/recruiter/interview')) {
            return 'F07';
        }
        return 'F05';
    }

    // F06..F10: Recruiter routes
    if ($controller === 'RecruiterController' || str_starts_with($path, '/recruiter/') || str_starts_with($path, '/api/recruiter/')) {
        if (str_starts_with($path, '/recruiter/jobs')) {
            return str_contains($path, '/kanban') ? 'F07' : 'F06';
        }
        if (
            str_starts_with($path, '/recruiter/applicants')
            || str_starts_with($path, '/recruiter/interview')
            || str_starts_with($path, '/recruiter/talent-search')
            || str_starts_with($path, '/recruiter/candidate')
        ) {
            return 'F07';
        }
        if (
            str_starts_with($path, '/recruiter/plans')
            || str_starts_with($path, '/recruiter/checkout')
            || str_starts_with($path, '/recruiter/billing')
            || str_starts_with($path, '/api/coupons/')
        ) {
            return 'F08';
        }
        if (str_starts_with($path, '/recruiter/ads') || str_starts_with($path, '/api/recruiter/ads')) {
            return 'F09';
        }
        return 'F10';
    }

    // F11..F17: Admin routes
    if (str_starts_with($path, '/admin') || $controller === 'DataTransferController' || str_starts_with($path, '/api/admin/')) {
        if (
            str_starts_with($path, '/admin/users')
            || str_starts_with($path, '/admin/companies')
            || str_starts_with($path, '/admin/recruiter/')
            || str_starts_with($path, '/admin/verification/')
            || str_starts_with($path, '/admin/fraud-reports')
            || $path === '/admin'
            || $path === '/admin/dashboard'
        ) {
            return 'F11';
        }
        if (
            str_starts_with($path, '/admin/jobs')
            || str_starts_with($path, '/admin/categories')
            || str_starts_with($path, '/admin/locations')
            || str_starts_with($path, '/admin/api/')
            || str_starts_with($path, '/admin/scrapers')
            || str_starts_with($path, '/admin/job-alerts')
        ) {
            return 'F12';
        }
        if (
            str_starts_with($path, '/admin/plans')
            || str_starts_with($path, '/admin/coupons')
            || str_starts_with($path, '/admin/subscriptions')
            || str_starts_with($path, '/admin/payments')
            || str_starts_with($path, '/admin/billing')
            || str_starts_with($path, '/admin/ads')
            || str_starts_with($path, '/api/admin/ads')
            || str_starts_with($path, '/admin/reports')
            || str_starts_with($path, '/admin/hiring-reports')
        ) {
            return 'F13';
        }
        if (
            str_starts_with($path, '/admin/cms')
            || str_starts_with($path, '/admin/blog')
            || str_starts_with($path, '/admin/menus')
            || str_starts_with($path, '/admin/media')
            || str_starts_with($path, '/admin/communities')
            || str_starts_with($path, '/admin/reviews')
            || str_starts_with($path, '/admin/contact-messages')
            || str_starts_with($path, '/admin/chatbot-feedback')
            || str_starts_with($path, '/admin/interview-questions')
            || str_starts_with($path, '/admin/messages-monitor')
        ) {
            return 'F14';
        }
        if (str_starts_with($path, '/admin/seo') || str_starts_with($path, '/admin/sitemap')) {
            return 'F15';
        }
        if (
            str_starts_with($path, '/admin/data-exchange')
            || str_starts_with($path, '/admin/data-transfer')
            || str_starts_with($path, '/admin/customization/settings-')
            || str_starts_with($path, '/admin/maintenance')
            || str_starts_with($path, '/admin/updates')
        ) {
            return 'F17';
        }
        return 'F16';
    }

    return 'F01';
};

$controllerCache = [];
$fileLinesCache = [];

$loadControllerClass = static function (string $controllerName) use ($rootDir, &$controllerCache): ?ReflectionClass {
    if (isset($controllerCache[$controllerName])) {
        return $controllerCache[$controllerName];
    }
    $candidates = [
        $rootDir . '/app/Controllers/' . str_replace('\\', '/', $controllerName) . '.php',
        $rootDir . '/app/Controllers/' . $controllerName . '.php',
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            break;
        }
    }
    $shortName = basename(str_replace('/', '\\', $controllerName));
    $fqcnCandidates = [
        $controllerName,
        str_replace('/', '\\', $controllerName),
        'App\\Controllers\\' . str_replace('/', '\\', $controllerName),
        $shortName,
    ];
    foreach ($fqcnCandidates as $fqcn) {
        if (class_exists($fqcn)) {
            $controllerCache[$controllerName] = new ReflectionClass($fqcn);
            return $controllerCache[$controllerName];
        }
    }
    return null;
};

$analyzeMethodBody = static function (string $filePath, int $startLine, int $endLine) use ($rootDir, &$fileLinesCache, $resolveViewFile): array {
    if (!isset($fileLinesCache[$filePath])) {
        $fileLinesCache[$filePath] = is_file($filePath) ? (file($filePath) ?: []) : [];
    }
    $lines = $fileLinesCache[$filePath];
    $slice = implode('', array_slice($lines, max(0, $startLine - 1), max(1, $endLine - $startLine + 1)));

    $views = [];
    if (preg_match_all('/\$this->view\s*\(\s*[\'"]([a-zA-Z0-9_.-]+)[\'"]/', $slice, $vm)) {
        foreach ($vm[1] as $v) {
            $resolved = $resolveViewFile($v);
            $views[] = ['name' => $v, 'file' => $resolved];
        }
    }

    $redirects = [];
    if (preg_match_all('/->redirect\s*\(\s*(?:url\s*\(\s*)?[\'"]([^\'"]+)[\'"]/', $slice, $rm)) {
        $redirects = array_values(array_unique($rm[1]));
    }

    $tables = [];
    if (preg_match_all('/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-zA-Z0-9_]+)`?/i', $slice, $tm)) {
        $tables = array_values(array_unique(array_map('strtolower', $tm[1])));
    }

    $sideEffects = [];
    if (preg_match('/\bNotification\b|sendToAdmins|notify/', $slice)) {
        $sideEffects[] = 'in_app_notification';
    }
    if (preg_match('/Mailer|EmailService|sendEmail|queueEmail|EmailQueue/', $slice)) {
        $sideEffects[] = 'email';
    }
    if (preg_match('/logActivity|AuditService/', $slice)) {
        $sideEffects[] = 'audit_log';
    }
    if (preg_match('/CacheInvalidator|Cache::forget|Cache::clear|PageCache/', $slice)) {
        $sideEffects[] = 'cache_invalidation';
    }

    $relFile = ltrim(str_replace('\\', '/', substr(str_replace('\\', '/', $filePath), strlen(str_replace('\\', '/', $rootDir)))), '/');

    return [
        'source'       => $relFile . ':' . $startLine . '-' . $endLine,
        'views'        => $views,
        'redirects'    => $redirects,
        'db_writes'    => $tables,
        'side_effects' => $sideEffects,
        'returns_json' => str_contains($slice, 'jsonResponse') || str_contains($slice, 'respond('),
    ];
};

$routeMeta = [];
$viewToRoutes = [];

foreach ($inventory['routes'] as $route) {
    $controller = (string)$route['controller'];
    $action = (string)$route['action'];
    $flowId = $assignFlow($route);
    $methodAnalysis = [
        'source'       => $controller . '::' . $action . ' (unresolved)',
        'views'        => [],
        'redirects'    => [],
        'db_writes'    => [],
        'side_effects' => [],
        'returns_json' => false,
    ];

    $rc = $loadControllerClass($controller);
    if ($rc !== null && $rc->hasMethod($action)) {
        $rm = $rc->getMethod($action);
        $methodAnalysis = $analyzeMethodBody((string)$rm->getFileName(), $rm->getStartLine(), $rm->getEndLine());
    }

    foreach ($methodAnalysis['views'] as $vInfo) {
        if (!empty($vInfo['file'])) {
            $viewToRoutes[$vInfo['file']][] = $route['method'] . ' ' . $route['path'];
        }
    }

    $routeMeta[] = [
        'method'        => $route['method'],
        'path'          => $route['path'],
        'name'          => $route['name'],
        'controller'    => $controller,
        'action'        => $action,
        'auth_level'    => $route['auth_level'],
        'allowed_roles' => $route['allowed_roles'],
        'is_api'        => $route['is_api'],
        'flow'          => $flowId,
        'source'        => $methodAnalysis['source'],
        'views'         => $methodAnalysis['views'],
        'redirects'     => $methodAnalysis['redirects'],
        'db_writes'     => $methodAnalysis['db_writes'],
        'side_effects'  => $methodAnalysis['side_effects'],
        'returns_json'  => $methodAnalysis['returns_json'],
    ];
}

// Scan all views in app/Views to build inclusion graph
$allViewFiles = [];
$viewsRoot = str_replace('\\', '/', $rootDir . '/app/Views');
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsRoot, RecursiveDirectoryIterator::SKIP_DOTS));
foreach ($it as $f) {
    if ($f->isFile() && strtolower($f->getExtension()) === 'php') {
        $rel = ltrim(str_replace('\\', '/', substr(str_replace('\\', '/', $f->getPathname()), strlen(str_replace('\\', '/', $rootDir)))), '/');
        $allViewFiles[] = $rel;
    }
}
sort($allViewFiles);

$includedViews = [];
$codeSearchDirs = [$rootDir . '/app/Views', $rootDir . '/app/Core', $rootDir . '/app/Controllers', $rootDir . '/app/Services'];
foreach ($codeSearchDirs as $sDir) {
    if (!is_dir($sDir)) continue;
    $sit = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sDir, RecursiveDirectoryIterator::SKIP_DOTS));
    foreach ($sit as $sf) {
        if (!$sf->isFile() || strtolower($sf->getExtension()) !== 'php') continue;
        $src = (string)file_get_contents($sf->getPathname());
        $fromRel = ltrim(str_replace('\\', '/', substr(str_replace('\\', '/', $sf->getPathname()), strlen(str_replace('\\', '/', $rootDir)))), '/');
        $fromDir = str_replace('\\', '/', dirname($fromRel));
        foreach ($allViewFiles as $vf) {
            $short = substr($vf, strlen('app/Views/'));
            $dot = str_replace(['/', '.php'], ['.', ''], $short);
            $compShort = str_starts_with($short, 'components/') ? substr($short, strlen('components/'), -4) : '';
            $relFromDir = str_starts_with($vf, $fromDir . '/') ? substr($vf, strlen($fromDir) + 1) : '';
            if (
                str_contains($src, $short)
                || str_contains($src, "'" . $dot . "'")
                || str_contains($src, '"' . $dot . '"')
                || ($compShort !== '' && (str_contains($src, "component('{$compShort}'") || str_contains($src, 'component("' . $compShort . '"')))
                || ($relFromDir !== '' && str_contains($src, $relFromDir))
            ) {
                $includedViews[$vf][] = $fromRel;
            }
        }
    }
}

$viewsSummary = [];
foreach ($allViewFiles as $vf) {
    $routesHit = array_values(array_unique($viewToRoutes[$vf] ?? []));
    $refs = array_values(array_unique(array_filter($includedViews[$vf] ?? [], static fn($r) => $r !== $vf)));
    $kind = 'screen';
    if (str_contains($vf, '/layouts/')) {
        $kind = 'layout';
    } elseif (str_contains($vf, '/errors/')) {
        $kind = 'error_page';
    } elseif (str_contains($vf, '/emails/')) {
        $kind = 'email';
    } elseif (str_contains($vf, '/partials/') || str_contains($vf, '/shared/') || str_contains($vf, '/components/')) {
        $kind = 'partial';
    } elseif (str_contains($vf, '/install/')) {
        $kind = 'installer';
    }
    $viewsSummary[] = [
        'file'               => $vf,
        'kind'               => $kind,
        'rendered_by_routes' => $routesHit,
        'referenced_by_code' => $refs,
        'is_orphan'          => empty($routesHit) && empty($refs),
    ];
}

$outDir = $rootDir . '/test-results/atlas';
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

$payload = [
    'generated_at' => date('c'),
    'total_routes' => count($routeMeta),
    'total_views'  => count($viewsSummary),
    'routes'       => $routeMeta,
    'views'        => $viewsSummary,
];

file_put_contents($outDir . '/static-map.json', json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "ATLAS STATIC MAP EXPORTED: routes=" . count($routeMeta) . ", views=" . count($viewsSummary) . "\n";
