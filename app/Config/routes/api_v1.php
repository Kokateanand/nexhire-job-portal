<?php
/**
 * NexHire - Version 1 RESTful API Routes
 * Clean, versioned REST endpoints utilizing route groups and API middleware.
 * @var Router $router
 */

$router->group(['prefix' => '/api/v1', 'middleware' => ['api', 'throttle:60,1']], function(Router $router) {

    // System & Health Endpoints (Public)
    $router->get('/ping', 'Api/v1/SystemApiController', 'ping', 'api.v1.ping');
    $router->get('/stats', 'Api/v1/SystemApiController', 'stats', 'api.v1.stats');

    // Authentication & Token Management
    $router->post('/auth/token', 'Api/v1/AuthApiController', 'issueToken', 'api.v1.auth.token')->middleware(['throttle:30,1']);
    $router->post('/auth/refresh', 'Api/v1/AuthApiController', 'refreshToken', 'api.v1.auth.refresh')->middleware(['throttle:30,1']);
    $router->get('/auth/me', 'Api/v1/AuthApiController', 'me', 'api.v1.auth.me')->middleware(['auth:api']);
    $router->delete('/auth/token', 'Api/v1/AuthApiController', 'revokeToken', 'api.v1.auth.token.revoke')->middleware(['auth:api']);
    $router->get('/auth/tokens', 'Api/v1/AuthApiController', 'listTokens', 'api.v1.auth.tokens')->middleware(['auth:api']);

    // Jobs RESTful Resource
    $router->get('/jobs', 'Api/v1/JobApiController', 'index', 'api.v1.jobs.index');
    $router->get('/jobs/categories', 'Api/v1/JobApiController', 'categories', 'api.v1.jobs.categories');
    $router->get('/jobs/{id}', 'Api/v1/JobApiController', 'show', 'api.v1.jobs.show');
    $router->post('/jobs', 'Api/v1/JobApiController', 'store', 'api.v1.jobs.store')->middleware(['auth:api', 'role:api,recruiter,admin']);
    $router->put('/jobs/{id}', 'Api/v1/JobApiController', 'update', 'api.v1.jobs.update')->middleware(['auth:api', 'role:api,recruiter,admin']);
    $router->delete('/jobs/{id}', 'Api/v1/JobApiController', 'destroy', 'api.v1.jobs.destroy')->middleware(['auth:api', 'role:api,recruiter,admin']);

    // Applications Resource
    $router->get('/applications', 'Api/v1/ApplicationApiController', 'index', 'api.v1.applications.index')->middleware(['auth:api']);
    $router->get('/applications/{id}', 'Api/v1/ApplicationApiController', 'show', 'api.v1.applications.show')->middleware(['auth:api']);
    $router->post('/jobs/{id}/apply', 'Api/v1/ApplicationApiController', 'apply', 'api.v1.jobs.apply')->middleware(['auth:api', 'role:api,jobseeker']);
});
