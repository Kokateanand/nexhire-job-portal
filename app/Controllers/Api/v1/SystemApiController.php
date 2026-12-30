<?php
/**
 * NexHire - Version 1 System API Controller
 * Provides health checks, ping status, and platform statistics.
 */

namespace App\Controllers\Api\v1;

use App\Controllers\Api\BaseApiController;
use Throwable;

class SystemApiController extends BaseApiController {

    /**
     * Health check endpoint
     * GET /api/v1/ping
     */
    public function ping(): void {
        $dbStatus = 'disconnected';
        $dbLatencyMs = 0;

        try {
            $start = microtime(true);
            if (\Model::pingDatabase()) {
                $dbStatus = 'connected';
                $dbLatencyMs = round((microtime(true) - $start) * 1000, 2);
            }
        } catch (Throwable $e) {
            error_log('[SystemApiController::ping] DB check failed: ' . $e->getMessage());
            $isProd = defined('APP_ENV') && in_array(strtolower((string)APP_ENV), ['production', 'prod', 'live'], true);
            $dbStatus = $isProd ? 'error' : ('error: ' . $e->getMessage());
        }

        $isProdEnv = defined('APP_ENV') && in_array(strtolower((string)APP_ENV), ['production', 'prod', 'live'], true);
        $this->respondSuccess([
            'status'     => ($dbStatus === 'connected') ? 'healthy' : 'degraded',
            'api_version'=> 'v1',
            'timestamp'  => date('c'),
            'environment'=> $isProdEnv ? 'production' : (defined('APP_ENV') ? APP_ENV : 'production'),
            'database'   => [
                'status'     => $dbStatus,
                'latency_ms' => $dbLatencyMs,
            ],
            'uptime'     => 'operational',
        ], 'API is operational');
    }

    /**
     * Platform aggregate metrics
     * GET /api/v1/stats
     */
    public function stats(): void {
        try {
            $computeStats = static function (): array {
                return [
                    'active_jobs'       => (new \Job())->countActive(),
                    'active_companies'  => (new \Company())->countActive(),
                    'active_categories' => (new \Category())->countActive(),
                ];
            };

            $stats = class_exists('Cache')
                ? \Cache::remember('api:v1:system:stats', 60, $computeStats, ['stats', 'jobs', 'api'])
                : $computeStats();

            $this->respondCached($stats, 60, 'Platform statistics retrieved', [], 120);
        } catch (Throwable $e) {
            $this->respondServerError('Failed to load platform statistics', $e);
        }
    }
}
