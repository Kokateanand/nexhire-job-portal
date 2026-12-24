<?php
/**
 * NexHire - Route Inventory Exporter (F1-3)
 *
 * Exports every registered route (method, path, name, controller, action, middleware,
 * allowed_roles, expected_status_by_role) from app/Config/routes.php to tests/e2e/routes.json.
 *
 * Usage:
 *   php tests/e2e/export_routes.php
 *   php tests/e2e/export_routes.php --out=tests/e2e/routes.json
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "CLI only.\n");
    exit(1);
}

$rootDir = dirname(__DIR__, 2);
$outPath = __DIR__ . '/routes.json';
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with($arg, '--out=')) {
        $raw = trim(substr($arg, 6));
        $outPath = (str_starts_with($raw, '/') || preg_match('/^[A-Za-z]:/', $raw) === 1)
            ? $raw
            : $rootDir . '/' . ltrim($raw, '/');
    }
}

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once $rootDir . '/vendor/autoload.php';
require_once $rootDir . '/app/Config/constants.php';
require_once $rootDir . '/app/Core/Router.php';

// Safe read-only fallback for getSetting() used by app/Config/routes/auth.php
if (!function_exists('getSetting')) {
    function getSetting(string $key, mixed $default = null): mixed {
        return $default;
    }
}

$router = new Router();
require $rootDir . '/app/Config/routes.php';

$allRoutes = $router->getRoutes();
$allTestRoles = ['anonymous', 'jobseeker', 'recruiter_approved', 'recruiter_pending', 'admin'];

$deriveAccess = static function (array $route): array {
    $path = (string)($route['path'] ?? '/');
    $middlewares = array_values(array_map('strval', $route['middleware'] ?? []));
    $isApi = str_starts_with($path, '/api/') || in_array('api', $middlewares, true);

    $hasAuth = false;
    $hasGuest = false;
    $explicitRoles = [];

    foreach ($middlewares as $mw) {
        $parts = explode(':', $mw, 2);
        $name = strtolower(trim($parts[0]));
        $arg = $parts[1] ?? '';

        if ($name === 'auth') {
            $hasAuth = true;
            if (strtolower(trim($arg)) === 'api') {
                $isApi = true;
            }
        } elseif ($name === 'guest') {
            $hasGuest = true;
        } elseif ($name === 'role') {
            $hasAuth = true;
            $roleArg = $arg;
            if (str_starts_with(strtolower(trim($roleArg)), 'api,')) {
                $isApi = true;
                $roleArg = substr($roleArg, 4);
            } elseif (strtolower(trim($roleArg)) === 'api') {
                $isApi = true;
                $roleArg = '';
            }
            foreach (explode(',', $roleArg) as $r) {
                $rTrim = strtolower(trim($r));
                if ($rTrim !== '') {
                    $explicitRoles[] = $rTrim;
                }
            }
        }
    }

    $explicitRoles = array_values(array_unique($explicitRoles));

    // Map route middleware roles to the 5 concrete test actors
    if (!empty($explicitRoles)) {
        $allowedActors = [];
        foreach ($explicitRoles as $r) {
            if ($r === 'jobseeker') {
                $allowedActors[] = 'jobseeker';
            } elseif ($r === 'recruiter') {
                $allowedActors[] = 'recruiter_approved';
                $allowedActors[] = 'recruiter_pending';
            } elseif ($r === 'admin') {
                $allowedActors[] = 'admin';
            }
        }
        $allowedActors = array_values(array_unique($allowedActors));
        $authLevel = 'role:' . implode(',', $explicitRoles);
    } elseif ($hasAuth) {
        $allowedActors = ['jobseeker', 'recruiter_approved', 'recruiter_pending', 'admin'];
        $authLevel = $isApi ? 'auth:api' : 'auth';
    } elseif ($hasGuest) {
        $allowedActors = ['anonymous'];
        $authLevel = 'guest';
    } else {
        $allowedActors = ['anonymous', 'jobseeker', 'recruiter_approved', 'recruiter_pending', 'admin'];
        $authLevel = 'public';
    }

    return [
        'is_api'        => $isApi,
        'auth_level'    => $authLevel,
        'allowed_roles' => $allowedActors,
    ];
};

$exported = [];
$byMethod = [];
$byAuthLevel = [];

foreach ($allRoutes as $httpMethod => $routes) {
    $byMethod[$httpMethod] = count($routes);
    foreach ($routes as $r) {
        $path = (string)($r['path'] ?? '/');
        $middlewares = array_values(array_map('strval', $r['middleware'] ?? []));
        $access = $deriveAccess($r);
        $byAuthLevel[$access['auth_level']] = ($byAuthLevel[$access['auth_level']] ?? 0) + 1;

        preg_match_all('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', $path, $paramMatches);
        $params = $paramMatches[1] ?? [];

        $exported[] = [
            'method'        => strtoupper((string)$httpMethod),
            'path'          => $path,
            'name'          => (string)($r['name'] ?? ''),
            'controller'    => (string)($r['controller'] ?? ''),
            'action'        => (string)($r['method'] ?? ''),
            'middleware'    => $middlewares,
            'allowed_roles' => $access['allowed_roles'],
            'auth_level'    => $access['auth_level'],
            'is_api'        => $access['is_api'],
            'params'        => $params,
        ];
    }
}

$payload = [
    'generated_at' => date('c'),
    'source'       => 'app/Config/routes.php',
    'total'        => count($exported),
    'by_method'    => $byMethod,
    'by_auth_level'=> $byAuthLevel,
    'roles'        => $allTestRoles,
    'routes'       => $exported,
];

$outDir = dirname($outPath);
if (!is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($json === false || file_put_contents($outPath, $json . "\n") === false) {
    fwrite(STDERR, "ERROR: Failed writing {$outPath}\n");
    exit(1);
}

echo "ROUTE INVENTORY EXPORTED: total=" . count($exported) . "\n";
foreach ($byMethod as $m => $cnt) {
    echo "  {$m}: {$cnt}\n";
}
foreach ($byAuthLevel as $lvl => $cnt) {
    echo "  [{$lvl}]: {$cnt}\n";
}
echo "Output: {$outPath}\n";
