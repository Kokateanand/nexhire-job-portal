<?php
/**
 * LocationController - Provides cascading location API endpoints
 * All data served directly from database for real-time accuracy.
 * 
 * GET /api/states
 * GET /api/districts?state_id=1
 * GET /api/talukas?district_id=5
 * GET /api/villages?taluka_id=9&q=search
 * GET /api/pincode/414201
 */
class LocationController extends Controller {

    /**
     * Return all states as JSON
     * GET /api/states
     */
    public function states(): void {
        $rows = $this->rememberLocation(
            'locations:states:all',
            86400,
            static fn (): array => LocationManagementService::getPublicStates(),
            true
        );
        $this->jsonCached($rows);
    }

    /**
     * Return districts for a state
     * GET /api/districts?state_id=14
     */
    public function districts(): void {
        $stateId = (int)($_GET['state_id'] ?? 0);
        if (!$stateId) {
            $this->jsonCached([]);
            return;
        }

        $rows = $this->rememberLocation(
            "locations:districts:s_{$stateId}",
            86400,
            static fn (): array => LocationManagementService::getPublicDistricts($stateId),
            true
        );
        $this->jsonCached($rows);
    }

    /**
     * Return talukas for a district
     * GET /api/talukas?district_id=5
     */
    public function talukas(): void {
        $districtId = (int)($_GET['district_id'] ?? 0);
        if (!$districtId) {
            $this->jsonCached([]);
            return;
        }

        $rows = $this->rememberLocation(
            "locations:talukas:d_{$districtId}",
            86400,
            static fn (): array => LocationManagementService::getPublicTalukas($districtId),
            true
        );
        $this->jsonCached($rows);
    }

    /**
     * Validate and lookup a pincode using local static JSON database
     * GET /api/pincode/414201
     */
    public function pincode(string $code = ''): void {
        $pincode = preg_replace('/[^0-9]/', '', $code) ?? '';

        if (strlen($pincode) !== 6) {
            $this->json(['valid' => false, 'message' => 'Enter a valid 6-digit pincode']);
            return;
        }

        if (class_exists('Cache')) {
            $data = \Cache::remember(
                "locations:pin:{$pincode}",
                86400,
                static fn (): array => LocationManagementService::resolvePublicPincode($pincode, true),
                ['locations']
            );
        } else {
            $data = LocationManagementService::resolvePublicPincode($pincode, false);
        }

        if (!is_array($data)) {
            $data = ['valid' => false, 'message' => 'Pincode not found in local database.'];
        }
        if (empty($data['valid'])) {
            $this->json($data);
            return;
        }

        $this->jsonCached($data);
    }

    /**
     * Return villages for a taluka with optional search filter
     * GET /api/villages?taluka_id=9&q=Lo
     */
    public function villages(): void {
        $talukaId = (int)($_GET['taluka_id'] ?? 0);
        if (!$talukaId) {
            $this->jsonCached([]);
            return;
        }

        $q = trim((string)($_GET['q'] ?? ''));
        $cacheKey = "locations:villages:t_{$talukaId}_" . md5(mb_strtolower($q));
        $rows = $this->rememberLocation(
            $cacheKey,
            86400,
            static fn (): array => LocationManagementService::getPublicVillages($talukaId, $q),
            true
        );
        $this->jsonCached($rows);
    }

    /**
     * Search locations across states, districts, talukas for autocomplete
     * GET /api/location-search?q=pune
     * Returns: [{name, type, state, state_id, district_id, taluka_id}]
     */
    public function search(): void {
        $q = trim((string)($_GET['q'] ?? ''));
        if (strlen($q) < 2) {
            $this->json([]);
            return;
        }

        $cacheKey = 'locations:search:' . md5(mb_strtolower($q));
        $results = $this->rememberLocation(
            $cacheKey,
            3600,
            static fn (): array => LocationManagementService::searchPublicLocations($q),
            false
        );

        $this->jsonCached($results, 3600);
    }

    /**
     * @param callable(): array<int, array<string, mixed>> $loader
     * @return array<int, array<string, mixed>>
     */
    private function rememberLocation(string $key, int $ttl, callable $loader, bool $queryWithoutCache): array {
        if (class_exists('Cache')) {
            $cached = \Cache::remember($key, $ttl, $loader, ['locations']);
            if (is_array($cached)) {
                return $cached;
            }
        }
        return $queryWithoutCache ? $loader() : [];
    }

    // ----------------------------------------------------------------
    // Helper: output JSON with HTTP cache header & ETag revalidation
    // ----------------------------------------------------------------
    private function jsonCached(array $data, int $ttl = 86400): void {
        if (!headers_sent()) {
            header("Cache-Control: public, max-age={$ttl}, stale-while-revalidate=" . ($ttl * 2));
        }
        $this->json($data);
    }
}
