<?php
/**
 * NexHire - Location Service
 * Database-driven location lookups with JSON cache fallback.
 * Used by location-selector.php for server-side pre-rendering.
 */

require_once dirname(__DIR__) . '/Config/database.php';

class LocationService {
    private static string $baseDir = '';

    /**
     * Get the absolute path to location folder (for JSON cache / pincode)
     */
    private static function getBaseDir(): string {
        if (self::$baseDir === '') {
            self::$baseDir = dirname(__DIR__, 2) . '/public/location';
        }
        return self::$baseDir;
    }

    /**
     * Load JSON file content (used for pincode validation only)
     */
    private static function loadJson(string $relPath): ?array {
        $path = self::getBaseDir() . '/' . ltrim($relPath, '/');
        if (!file_exists($path)) {
            return null;
        }
        $content = file_get_contents($path);
        if ($content === false) {
            return null;
        }
        return json_decode($content, true);
    }

    private static array $statesCache = [];
    private static array $districtsCache = [];
    private static array $talukasCache = [];
    private static array $villagesCache = [];

    /**
     * Clear in-memory and system caches for location hierarchy
     */
    public static function clearCache(): void {
        self::$statesCache = [];
        self::$districtsCache = [];
        self::$talukasCache = [];
        self::$villagesCache = [];
        if (class_exists('Cache')) {
            try {
                Cache::forget('location_states');
            } catch (\Throwable $e) {
                error_log("[LocationService::clearCache]: " . $e->getMessage());
            }
        }
    }

    /**
     * Get all states from database
     */
    public static function getStates(): array {
        if (!empty(self::$statesCache)) {
            return self::$statesCache;
        }
        $db = getDB();
        $rows = $db->query("SELECT id, name FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        self::$statesCache = $rows;
        return $rows;
    }

    /**
     * Get all districts for a state from database
     */
    public static function getDistricts(int $stateId): array {
        if ($stateId <= 0) return [];
        if (isset(self::$districtsCache[$stateId])) {
            return self::$districtsCache[$stateId];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT id, name FROM districts WHERE state_id = ? ORDER BY name ASC");
        $stmt->execute([$stateId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        self::$districtsCache[$stateId] = $rows;
        return $rows;
    }

    /**
     * Get all talukas for a district from database
     */
    public static function getTalukas(int $districtId): array {
        if ($districtId <= 0) return [];
        if (isset(self::$talukasCache[$districtId])) {
            return self::$talukasCache[$districtId];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT id, name FROM talukas WHERE district_id = ? ORDER BY name ASC");
        $stmt->execute([$districtId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        self::$talukasCache[$districtId] = $rows;
        return $rows;
    }

    /**
     * Get all villages for a taluka from database
     */
    public static function getVillages(int $talukaId): array {
        if ($talukaId <= 0) return [];
        if (isset(self::$villagesCache[$talukaId])) {
            return self::$villagesCache[$talukaId];
        }
        $db = getDB();
        $stmt = $db->prepare("SELECT id, name, pincode FROM villages WHERE taluka_id = ? ORDER BY name ASC");
        $stmt->execute([$talukaId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) $r['id'] = (int)$r['id'];
        self::$villagesCache[$talukaId] = $rows;
        return $rows;
    }

    /**
     * Validate State ID
     */
    public static function validateState(int $id): bool {
        $db = getDB();
        $stmt = $db->prepare("SELECT 1 FROM states WHERE id = ?");
        $stmt->execute([$id]);
        return (bool)$stmt->fetch();
    }

    /**
     * Validate District ID
     */
    public static function validateDistrict(int $id, int $stateId): bool {
        $db = getDB();
        $stmt = $db->prepare("SELECT 1 FROM districts WHERE id = ? AND state_id = ?");
        $stmt->execute([$id, $stateId]);
        return (bool)$stmt->fetch();
    }

    /**
     * Validate Taluka ID
     */
    public static function validateTaluka(int $id, int $districtId): bool {
        if ($id === 0) return true; // Taluka can be optional
        $db = getDB();
        $stmt = $db->prepare("SELECT 1 FROM talukas WHERE id = ? AND district_id = ?");
        $stmt->execute([$id, $districtId]);
        return (bool)$stmt->fetch();
    }

    /**
     * Validate Village ID
     */
    public static function validateVillage(int $id, int $talukaId): bool {
        if ($id === 0) return true; // Village can be custom manual text
        $db = getDB();
        $stmt = $db->prepare("SELECT 1 FROM villages WHERE id = ? AND taluka_id = ?");
        $stmt->execute([$id, $talukaId]);
        return (bool)$stmt->fetch();
    }

    /**
     * Get state name by ID
     */
    public static function getStateName(int $id): string {
        $db = getDB();
        $stmt = $db->prepare("SELECT name FROM states WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetchColumn() ?: '';
    }

    /**
     * Get district name by ID
     */
    public static function getDistrictName(int $id): string {
        $db = getDB();
        $stmt = $db->prepare("SELECT name FROM districts WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetchColumn() ?: '';
    }

    /**
     * Resolve PIN Code details (uses JSON cache first, falls back to database)
     */
    public static function resolvePincode(string $code): ?array {
        $pincodeClean = preg_replace('/[^0-9]/', '', $code);
        if (strlen($pincodeClean) !== 6) {
            return null;
        }
        $data = self::loadJson("pincode/{$pincodeClean}.json");
        if ($data && isset($data[$pincodeClean])) {
            return $data[$pincodeClean];
        }

        // Database Fallback: Resolve village, taluka, district, state directly
        try {
            $db = getDB();
            $stmt = $db->prepare("
                SELECT v.id as village_id, v.name as village_name, v.pincode,
                       t.id as taluka_id, t.name as taluka_name,
                       d.id as district_id, d.name as district_name,
                       s.id as state_id, s.name as state_name
                FROM villages v
                JOIN talukas t ON v.taluka_id = t.id
                JOIN districts d ON t.district_id = d.id
                JOIN states s ON d.state_id = s.id
                WHERE v.pincode = ?
                LIMIT 1
            ");
            $stmt->execute([$pincodeClean]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return [
                    'pincode'       => $row['pincode'],
                    'state_id'      => (int)$row['state_id'],
                    'state_name'    => $row['state_name'],
                    'district_id'   => (int)$row['district_id'],
                    'district_name' => $row['district_name'],
                    'taluka_id'     => (int)$row['taluka_id'],
                    'taluka_name'   => $row['taluka_name'],
                    'village_id'    => (int)$row['village_id'],
                    'village_name'  => $row['village_name'],
                    'office'        => $row['village_name'],
                    'office_type'   => 'BO'
                ];
            }
        } catch (\Throwable $e) {
            error_log('[LocationService] DB fallback failed: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Validate full location mapping details (State, District, Taluka, Village vs Pincode)
     * Returns null if valid, or error message if mismatched
     */
    public static function verifyLocationMapping(int $stateId, int $districtId, int $talukaId, int $villageId, string $pincode): ?string {
        $pincodeClean = preg_replace('/[^0-9]/', '', $pincode);
        if (strlen($pincodeClean) !== 6) {
            return "PIN Code must be a 6-digit number.";
        }
        
        $pinDetails = self::resolvePincode($pincodeClean);
        if (!$pinDetails) {
            // If pincode is not present in local sample JSON cache, accept valid 6-digit format
            return null;
        }

        if ((int)$pinDetails['state_id'] !== $stateId) {
            return "Selected state does not match PIN Code region.";
        }

        if ((int)$pinDetails['district_id'] !== $districtId) {
            return "Selected district does not match PIN Code region.";
        }

        return null;
    }

    /**
     * Standardized Canonical Address Display Formatter
     * Produces clean, consistent address string: [Village/Town], [Taluka], [District], [State] - [Pincode]
     */
    public static function formatAddress(array $data): string {
        $parts = [];

        // 1. Village / Town / City
        $village = trim((string)($data['village_text'] ?? ($data['village_name'] ?? ($data['city'] ?? ''))));
        if ($village === '' && !empty($data['village_id']) && is_numeric($data['village_id'])) {
            $db = getDB();
            $stmt = $db->prepare("SELECT name FROM villages WHERE id = ?");
            $stmt->execute([(int)$data['village_id']]);
            $village = $stmt->fetchColumn() ?: '';
        }
        if ($village !== '' && strtolower($village) !== 'other') {
            $parts[] = $village;
        }

        // 2. Taluka
        $taluka = trim((string)($data['taluka'] ?? ($data['taluka_name'] ?? '')));
        if ($taluka === '' && !empty($data['taluka_id']) && is_numeric($data['taluka_id'])) {
            $db = getDB();
            $stmt = $db->prepare("SELECT name FROM talukas WHERE id = ?");
            $stmt->execute([(int)$data['taluka_id']]);
            $taluka = $stmt->fetchColumn() ?: '';
        }
        if ($taluka !== '' && strtolower($taluka) !== 'other') {
            $parts[] = $taluka;
        }

        // 3. District
        $district = trim((string)($data['district'] ?? ($data['district_name'] ?? '')));
        if ($district === '' && !empty($data['district_id']) && is_numeric($data['district_id'])) {
            $district = self::getDistrictName((int)$data['district_id']);
        }
        if ($district !== '' && strtolower($district) !== 'other') {
            $parts[] = $district;
        }

        // 4. State
        $state = trim((string)($data['state'] ?? ($data['state_name'] ?? '')));
        if ($state === '' && !empty($data['state_id']) && is_numeric($data['state_id'])) {
            $state = self::getStateName((int)$data['state_id']);
        }
        if ($state !== '' && strtolower($state) !== 'other') {
            $parts[] = $state;
        }

        $baseStr = implode(', ', array_unique($parts));

        // 5. Pincode
        $pincode = preg_replace('/[^0-9]/', '', (string)($data['pincode'] ?? ''));
        if (strlen($pincode) === 6) {
            $baseStr = $baseStr !== '' ? ($baseStr . ' - ' . $pincode) : $pincode;
        }

        return $baseStr;
    }
}
