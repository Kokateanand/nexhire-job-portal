<?php
/**
 * NexHire - Location Hierarchy & Dataset Management Service
 *
 * Encapsulates all database queries, imports, static JSON compilation, and
 * integrity-checked CRUD operations for India location hierarchies
 * (states, districts, talukas, villages).
 */

require_once dirname(__DIR__) . '/Core/LocationService.php';

class LocationManagementService {

    private PDO $db;

    /**
     * Metadata definitions for location hierarchy levels to avoid duplicating
     * lookup, parent validation, duplicate detection, and integrity checks.
     */
    private const HIERARCHY_META = [
        'state' => [
            'table'          => 'states',
            'label'          => 'State',
            'labelLower'     => 'state',
            'fkCol'          => 'state_id',
            'childTable'     => 'districts',
            'childLabel'     => 'districts',
            'parentTable'    => null,
            'parentLabel'    => null,
            'parentFk'       => null,
            'companyTextCol' => 'state',
        ],
        'district' => [
            'table'          => 'districts',
            'label'          => 'District',
            'labelLower'     => 'district',
            'fkCol'          => 'district_id',
            'childTable'     => 'talukas',
            'childLabel'     => 'talukas',
            'parentTable'    => 'states',
            'parentLabel'    => 'State',
            'parentFk'       => 'state_id',
            'companyTextCol' => 'district',
        ],
        'taluka' => [
            'table'          => 'talukas',
            'label'          => 'Taluka',
            'labelLower'     => 'taluka',
            'fkCol'          => 'taluka_id',
            'childTable'     => 'villages',
            'childLabel'     => 'villages',
            'parentTable'    => 'districts',
            'parentLabel'    => 'District',
            'parentFk'       => 'district_id',
            'companyTextCol' => null,
        ],
        'village' => [
            'table'          => 'villages',
            'label'          => 'Village',
            'labelLower'     => 'village',
            'fkCol'          => 'village_id',
            'childTable'     => null,
            'childLabel'     => null,
            'parentTable'    => 'talukas',
            'parentLabel'    => 'Taluka',
            'parentFk'       => 'taluka_id',
            'companyTextCol' => null,
        ],
    ];

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? getDB();
    }

    /**
     * Load dashboard overview counts and full sorted state list.
     *
     * @return array{stats: array<string, int>, allStates: array<int, array<string, mixed>>}
     */
    public function getOverviewStatsAndStates(): array {
        $stats = [
            'countries' => 1,
            'states'    => (int)$this->db->query("SELECT COUNT(*) FROM states")->fetchColumn(),
            'districts' => (int)$this->db->query("SELECT COUNT(*) FROM districts")->fetchColumn(),
            'talukas'   => (int)$this->db->query("SELECT COUNT(*) FROM talukas")->fetchColumn(),
            'villages'  => (int)$this->db->query("SELECT COUNT(*) FROM villages")->fetchColumn(),
        ];

        $allStates = $this->db->query(
            "SELECT s.id, s.name, (SELECT COUNT(*) FROM districts WHERE state_id = s.id) as district_count
             FROM states s ORDER BY s.name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        return ['stats' => $stats, 'allStates' => $allStates];
    }

    /**
     * Import hierarchical locations from an uploaded CSV/TXT file.
     *
     * @return array{ok: bool, message: string}
     */
    public function importCsvFile(string $filePath): array {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return ['ok' => false, 'message' => 'Could not read the uploaded file.'];
        }
        $fileSize = (int)filesize($filePath);
        if ($fileSize === 0 || $fileSize > 26214400) {
            return ['ok' => false, 'message' => 'CSV file must be between 1 byte and 25 MB.'];
        }
        $handle = nhStreamCall(static fn () => fopen($filePath, 'r'), $_);
        if (!$handle) {
            return ['ok' => false, 'message' => 'Could not read the uploaded file.'];
        }

        $header = fgetcsv($handle);
        if (!is_array($header) || $header === [null]) {
            fclose($handle);
            return ['ok' => false, 'message' => 'CSV header row is missing or empty.'];
        }
        $header = array_map(
            fn($h) => strtolower(trim((string)preg_replace('/^\xEF\xBB\xBF/', '', (string)$h))),
            $header
        );

        $counts = ['states' => 0, 'districts' => 0, 'talukas' => 0, 'villages' => 0, 'rows' => 0, 'skipped' => 0];

        $stmtFindState      = $this->db->prepare("SELECT id FROM states WHERE LOWER(name) = LOWER(?) LIMIT 1");
        $stmtInsertState    = $this->db->prepare("INSERT INTO states (name, country_id) VALUES (?, 1)");
        $stmtFindDistrict   = $this->db->prepare("SELECT id FROM districts WHERE LOWER(name) = LOWER(?) AND state_id = ? LIMIT 1");
        $stmtInsertDistrict = $this->db->prepare("INSERT INTO districts (name, state_id) VALUES (?, ?)");
        $stmtFindTaluka     = $this->db->prepare("SELECT id FROM talukas WHERE LOWER(name) = LOWER(?) AND district_id = ? LIMIT 1");
        $stmtInsertTaluka   = $this->db->prepare("INSERT INTO talukas (name, district_id) VALUES (?, ?)");
        $stmtFindVillage    = $this->db->prepare("SELECT id FROM villages WHERE LOWER(name) = LOWER(?) AND taluka_id = ? LIMIT 1");
        $stmtInsertVillage  = $this->db->prepare("INSERT INTO villages (name, pincode, taluka_id) VALUES (?, ?, ?)");
        $stmtUpdatePincode  = $this->db->prepare("UPDATE villages SET pincode = ? WHERE id = ?");

        $stateCache = [];
        foreach ($this->db->query("SELECT id, name FROM states")->fetchAll(\PDO::FETCH_ASSOC) ?: [] as $sr) {
            $stateCache[mb_strtolower((string)$sr['name'], 'UTF-8')] = (int)$sr['id'];
        }
        $districtCache = [];
        $talukaCache = [];
        $villageCache = [];

        $this->db->beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $counts['rows']++;
                $data = [];
                foreach ($header as $i => $col) {
                    $data[$col] = trim((string)($row[$i] ?? ''));
                }

                $stateName    = $data['state'] ?? '';
                $districtName = $data['district'] ?? '';
                $talukaName   = $data['taluka'] ?? '';
                $villageName  = $data['village'] ?? '';
                $pincode      = $data['pincode'] ?? '';

                if (!$stateName || !$districtName) {
                    $counts['skipped']++;
                    continue;
                }

                $stateKey = mb_strtolower($stateName, 'UTF-8');
                $stateId = $stateCache[$stateKey] ?? null;
                if (!$stateId) {
                    $stmtFindState->execute([$stateName]);
                    $foundState = $stmtFindState->fetchColumn();
                    if ($foundState) {
                        $stateId = (int)$foundState;
                    } else {
                        $stmtInsertState->execute([$stateName]);
                        $stateId = (int)$this->db->lastInsertId();
                        $counts['states']++;
                    }
                    $stateCache[$stateKey] = $stateId;
                }

                $distKey = $stateId . '|' . mb_strtolower($districtName, 'UTF-8');
                $districtId = $districtCache[$distKey] ?? null;
                if (!$districtId) {
                    $stmtFindDistrict->execute([$districtName, $stateId]);
                    $foundDist = $stmtFindDistrict->fetchColumn();
                    if ($foundDist) {
                        $districtId = (int)$foundDist;
                    } else {
                        $stmtInsertDistrict->execute([$districtName, $stateId]);
                        $districtId = (int)$this->db->lastInsertId();
                        $counts['districts']++;
                    }
                    $districtCache[$distKey] = $districtId;
                }

                if ($talukaName) {
                    $talKey = $districtId . '|' . mb_strtolower($talukaName, 'UTF-8');
                    $talukaId = $talukaCache[$talKey] ?? null;
                    if (!$talukaId) {
                        $stmtFindTaluka->execute([$talukaName, $districtId]);
                        $foundTal = $stmtFindTaluka->fetchColumn();
                        if ($foundTal) {
                            $talukaId = (int)$foundTal;
                        } else {
                            $stmtInsertTaluka->execute([$talukaName, $districtId]);
                            $talukaId = (int)$this->db->lastInsertId();
                            $counts['talukas']++;
                        }
                        $talukaCache[$talKey] = $talukaId;
                    }

                    if ($villageName) {
                        $vilKey = $talukaId . '|' . mb_strtolower($villageName, 'UTF-8');
                        $villageId = $villageCache[$vilKey] ?? null;
                        if (!$villageId) {
                            $stmtFindVillage->execute([$villageName, $talukaId]);
                            $foundVil = $stmtFindVillage->fetchColumn();
                            if ($foundVil) {
                                $villageId = (int)$foundVil;
                            } else {
                                $stmtInsertVillage->execute([$villageName, $pincode ?: null, $talukaId]);
                                $villageId = (int)$this->db->lastInsertId();
                                $counts['villages']++;
                            }
                            $villageCache[$vilKey] = $villageId;
                        } elseif ($pincode) {
                            $stmtUpdatePincode->execute([$pincode, $villageId]);
                        }
                    }
                }
            }
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            fclose($handle);
            return ['ok' => false, 'message' => 'Import failed: ' . $e->getMessage()];
        }

        fclose($handle);
        $this->clearCache();

        $msg = "Import complete! Processed {$counts['rows']} rows. ";
        $msg .= "Added: {$counts['states']} states, {$counts['districts']} districts, {$counts['talukas']} talukas, {$counts['villages']} villages. ";
        if ($counts['skipped'] > 0) {
            $msg .= "Skipped {$counts['skipped']} invalid rows.";
        }

        return ['ok' => true, 'message' => $msg];
    }

    /**
     * Enrich existing village rows with 6-digit pincodes from JSON payloads.
     *
     * @param string[] $jsonContents
     * @return array{ok: bool, message: string}
     */
    public function importPincodeJsonPayloads(array $jsonContents): array {
        $updatedCount        = 0;
        $stmtUpdateByVillage = $this->db->prepare("UPDATE villages SET pincode = ? WHERE LOWER(name) = LOWER(?) AND (pincode IS NULL OR pincode = '')");
        $stmtUpdateById      = $this->db->prepare("UPDATE villages SET pincode = ? WHERE id = ?");

        $this->db->beginTransaction();
        try {
            foreach ($jsonContents as $jsonStr) {
                $data = json_decode($jsonStr, true);
                if (!is_array($data)) {
                    continue;
                }

                foreach ($data as $key => $val) {
                    $pin = preg_replace('/[^0-9]/', '', (string)$key);
                    if (strlen($pin) === 6) {
                        if (is_array($val)) {
                            if (!empty($val['village_id'])) {
                                $stmtUpdateById->execute([$pin, (int)$val['village_id']]);
                                $updatedCount += $stmtUpdateById->rowCount();
                            } elseif (!empty($val['village_name'])) {
                                $stmtUpdateByVillage->execute([$pin, trim((string)$val['village_name'])]);
                                $updatedCount += $stmtUpdateByVillage->rowCount();
                            }
                        } elseif (is_string($val) && !empty($val)) {
                            $stmtUpdateByVillage->execute([$pin, trim($val)]);
                            $updatedCount += $stmtUpdateByVillage->rowCount();
                        }
                    } elseif (is_array($val)) {
                        $p = preg_replace('/[^0-9]/', '', (string)($val['pincode'] ?? $val['pin'] ?? ''));
                        if (strlen($p) === 6) {
                            if (!empty($val['village_id'])) {
                                $stmtUpdateById->execute([$p, (int)$val['village_id']]);
                                $updatedCount += $stmtUpdateById->rowCount();
                            } elseif (!empty($val['village_name']) || !empty($val['village'])) {
                                $vName = trim((string)($val['village_name'] ?? $val['village']));
                                $stmtUpdateByVillage->execute([$p, $vName]);
                                $updatedCount += $stmtUpdateByVillage->rowCount();
                            }
                        }
                    }
                }
            }
            $this->db->commit();
        } catch (\Exception $e) {
            $this->db->rollBack();
            return ['ok' => false, 'message' => 'Pincode import failed: ' . $e->getMessage()];
        }

        $this->clearCache();
        return ['ok' => true, 'message' => "Pincode dataset imported successfully! Enriched {$updatedCount} village records."];
    }

    /**
     * Export current SQL location hierarchy to offline static JSON files.
     */
    public function compileStaticJsonFiles(string $dir): void {
        nhEnsureDir($dir, 0755);
        nhEnsureDir($dir . '/districts', 0755);
        nhEnsureDir($dir . '/talukas', 0755);
        nhEnsureDir($dir . '/villages', 0755);
        nhEnsureDir($dir . '/pincode', 0755);

        // 1. country.json
        $countries = [['id' => 1, 'name' => 'India']];
        file_put_contents($dir . '/country.json', json_encode($countries, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // 2. states.json
        $states = $this->db->query("SELECT id, name FROM states ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($states as &$s) {
            $s['id']        = (int)$s['id'];
            $s['parent_id'] = 1;
        }
        unset($s);
        file_put_contents($dir . '/states.json', json_encode($states, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        // 3. districts/{stateId}.json
        $districts        = $this->db->query("SELECT id, name, state_id FROM districts ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $districtsByState = [];
        foreach ($districts as $d) {
            $districtsByState[$d['state_id']][] = [
                'id'        => (int)$d['id'],
                'name'      => $d['name'],
                'parent_id' => (int)$d['state_id'],
            ];
        }
        foreach ($districtsByState as $stateId => $list) {
            file_put_contents($dir . "/districts/{$stateId}.json", json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }

        // 4. talukas/{districtId}.json
        $talukas           = $this->db->query("SELECT id, name, district_id FROM talukas ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
        $talukasByDistrict = [];
        foreach ($talukas as $t) {
            $talukasByDistrict[$t['district_id']][] = [
                'id'        => (int)$t['id'],
                'name'      => $t['name'],
                'parent_id' => (int)$t['district_id'],
            ];
        }
        foreach ($talukasByDistrict as $districtId => $list) {
            file_put_contents($dir . "/talukas/{$districtId}.json", json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }

        // 5. villages/{talukaId}.json (single JOIN query, no N+1)
        $villages = $this->db->query(
            "SELECT v.id, v.name, v.pincode, v.taluka_id,
                    COALESCE(t.district_id, 0) AS district_id,
                    COALESCE(d.state_id, 0) AS state_id
             FROM villages v
             LEFT JOIN talukas t ON v.taluka_id = t.id
             LEFT JOIN districts d ON t.district_id = d.id
             ORDER BY v.name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $villagesByTaluka = [];
        foreach ($villages as $v) {
            $villagesByTaluka[$v['taluka_id']][] = [
                'id'          => (int)$v['id'],
                'name'        => $v['name'],
                'pincode'     => $v['pincode'] ?? '',
                'taluka_id'   => (int)$v['taluka_id'],
                'district_id' => (int)$v['district_id'],
                'state_id'    => (int)$v['state_id'],
            ];
        }
        foreach ($villagesByTaluka as $talukaId => $list) {
            file_put_contents($dir . "/villages/{$talukaId}.json", json_encode($list, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        }

        $this->clearCache();
    }

    /**
     * Create a hierarchy node (state, district, taluka, village).
     *
     * @return array{ok: bool, message: string, extra?: array<string, mixed>}
     */
    public function createNode(string $level, string $name, int $parentId = 0, string $pincode = ''): array {
        $meta = self::HIERARCHY_META[$level] ?? null;
        if (!$meta) {
            return ['ok' => false, 'message' => 'Invalid location level.'];
        }

        if ($level === 'village' && $pincode !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
            return ['ok' => false, 'message' => 'Invalid pincode format. Pincode must be a 6-digit number.'];
        }

        if ($meta['parentTable'] !== null) {
            $parentCheck = $this->db->prepare("SELECT id FROM {$meta['parentTable']} WHERE id = ?");
            $parentCheck->execute([$parentId]);
            if (!$parentCheck->fetch()) {
                $parentLower = strtolower($meta['parentLabel']);
                return ['ok' => false, 'message' => "Invalid parent {$parentLower}: {$meta['parentLabel']} does not exist."];
            }

            $dup = $this->db->prepare("SELECT id FROM {$meta['table']} WHERE LOWER(name) = LOWER(?) AND {$meta['parentFk']} = ?");
            $dup->execute([$name, $parentId]);
            if ($dup->fetch()) {
                $parentLower = strtolower($meta['parentLabel']);
                return ['ok' => false, 'message' => "{$meta['label']} \"" . htmlspecialchars($name) . "\" already exists in this {$parentLower}."];
            }
        } else {
            $dup = $this->db->prepare("SELECT id FROM {$meta['table']} WHERE LOWER(name) = LOWER(?)");
            $dup->execute([$name]);
            if ($dup->fetch()) {
                return ['ok' => false, 'message' => "{$meta['label']} \"" . htmlspecialchars($name) . "\" already exists."];
            }
        }

        if ($level === 'state') {
            $stmt = $this->db->prepare("INSERT INTO states (name, country_id) VALUES (?, 1)");
            $stmt->execute([$name]);
        } elseif ($level === 'village') {
            $stmt = $this->db->prepare("INSERT INTO villages (name, taluka_id, pincode) VALUES (?, ?, ?)");
            $stmt->execute([$name, $parentId, $pincode !== '' ? $pincode : null]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO {$meta['table']} (name, {$meta['parentFk']}) VALUES (?, ?)");
            $stmt->execute([$name, $parentId]);
        }

        $newId = (int)$this->db->lastInsertId();
        $this->clearCache();

        $extra = ['id' => $newId, 'name' => $name];
        if ($level === 'village') {
            $extra['pincode'] = $pincode;
        }

        return ['ok' => true, 'message' => "{$meta['label']} added successfully.", 'extra' => $extra];
    }

    /**
     * Update a hierarchy node (state, district, taluka, village).
     *
     * @return array{ok: bool, message: string, extra?: array<string, mixed>}
     */
    public function updateNode(string $level, int $id, string $name, string $pincode = ''): array {
        $meta = self::HIERARCHY_META[$level] ?? null;
        if (!$meta) {
            return ['ok' => false, 'message' => 'Invalid location level.'];
        }

        if ($level === 'village' && $pincode !== '' && !preg_match('/^[1-9][0-9]{5}$/', $pincode)) {
            return ['ok' => false, 'message' => 'Invalid pincode format. Pincode must be a 6-digit number.'];
        }

        $selectCols = $meta['parentFk'] ? "id, {$meta['parentFk']}" : 'id';
        $cur        = $this->db->prepare("SELECT {$selectCols} FROM {$meta['table']} WHERE id = ?");
        $cur->execute([$id]);
        $curRow = $cur->fetch(PDO::FETCH_ASSOC);
        if (!$curRow) {
            return ['ok' => false, 'message' => "{$meta['label']} not found."];
        }

        if ($meta['parentFk'] !== null) {
            $parentId = (int)$curRow[$meta['parentFk']];
            $dup      = $this->db->prepare("SELECT id FROM {$meta['table']} WHERE LOWER(name) = LOWER(?) AND {$meta['parentFk']} = ? AND id != ?");
            $dup->execute([$name, $parentId, $id]);
            if ($dup->fetch()) {
                $parentLower = strtolower($meta['parentLabel']);
                return ['ok' => false, 'message' => "{$meta['label']} \"" . htmlspecialchars($name) . "\" already exists in this {$parentLower}."];
            }
        } else {
            $dup = $this->db->prepare("SELECT id FROM {$meta['table']} WHERE LOWER(name) = LOWER(?) AND id != ?");
            $dup->execute([$name, $id]);
            if ($dup->fetch()) {
                return ['ok' => false, 'message' => "{$meta['label']} \"" . htmlspecialchars($name) . "\" already exists."];
            }
        }

        if ($level === 'village') {
            $this->db->prepare("UPDATE villages SET name = ?, pincode = ? WHERE id = ?")
                ->execute([$name, $pincode !== '' ? $pincode : null, $id]);
        } else {
            $this->db->prepare("UPDATE {$meta['table']} SET name = ? WHERE id = ?")
                ->execute([$name, $id]);
        }

        if ($meta['companyTextCol'] !== null) {
            $this->db->prepare("UPDATE companies SET {$meta['companyTextCol']} = ? WHERE {$meta['fkCol']} = ?")
                ->execute([$name, $id]);
        }

        $this->clearCache();

        $extra = [];
        if ($level === 'village') {
            $extra = ['id' => $id, 'name' => $name, 'pincode' => $pincode];
        }

        return ['ok' => true, 'message' => "{$meta['label']} updated successfully.", 'extra' => $extra];
    }

    /**
     * Delete a hierarchy node only if it has no child rows and no active references
     * in jobs, companies, or jobseeker profiles.
     *
     * @return array{ok: bool, message: string}
     */
    public function deleteNode(string $level, int $id): array {
        $meta = self::HIERARCHY_META[$level] ?? null;
        if (!$meta) {
            return ['ok' => false, 'message' => 'Invalid location level.'];
        }

        $check = $this->db->prepare("SELECT id FROM {$meta['table']} WHERE id = ?");
        $check->execute([$id]);
        if (!$check->fetch()) {
            return ['ok' => false, 'message' => "{$meta['label']} not found."];
        }

        if ($meta['childTable'] !== null) {
            $count = $this->db->prepare("SELECT COUNT(*) FROM {$meta['childTable']} WHERE {$meta['fkCol']} = ?");
            $count->execute([$id]);
            $childCount = (int)$count->fetchColumn();
            if ($childCount > 0) {
                return [
                    'ok'      => false,
                    'message' => "Cannot delete: this {$meta['labelLower']} has {$childCount} {$meta['childLabel']}. Delete them first.",
                ];
            }
        }

        $fkCol     = $meta['fkCol'];
        $jobCount  = $this->countReferences('jobs', $fkCol, $id);
        $compCount = $this->countReferences('companies', $fkCol, $id);
        $profCount = $this->countReferences('jobseeker_profiles', $fkCol, $id);

        if ($jobCount > 0 || $compCount > 0 || $profCount > 0) {
            return [
                'ok'      => false,
                'message' => "Cannot delete: {$meta['labelLower']} is referenced by existing jobs ({$jobCount}), companies ({$compCount}), or profiles ({$profCount}).",
            ];
        }

        $this->db->prepare("DELETE FROM {$meta['table']} WHERE id = ?")->execute([$id]);
        $this->clearCache();

        return ['ok' => true, 'message' => "{$meta['label']} deleted successfully."];
    }

    /**
     * Fetch districts belonging to a state for admin AJAX pickers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getDistrictsByState(int $stateId): array {
        $stmt = $this->db->prepare(
            "SELECT d.id, d.name, (SELECT COUNT(*) FROM talukas WHERE district_id = d.id) as taluka_count
             FROM districts d WHERE d.state_id = ? ORDER BY d.name ASC"
        );
        $stmt->execute([$stateId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch talukas belonging to a district for admin AJAX pickers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getTalukasByDistrict(int $districtId): array {
        $stmt = $this->db->prepare(
            "SELECT t.id, t.name, (SELECT COUNT(*) FROM villages WHERE taluka_id = t.id) as village_count
             FROM talukas t WHERE t.district_id = ? ORDER BY t.name ASC"
        );
        $stmt->execute([$districtId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch villages belonging to a taluka for admin AJAX pickers.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getVillagesByTaluka(int $talukaId): array {
        $stmt = $this->db->prepare("SELECT id, name, pincode FROM villages WHERE taluka_id = ? ORDER BY name ASC");
        $stmt->execute([$talukaId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function clearCache(): void {
        LocationService::clearCache();
    }

    private function countReferences(string $table, string $column, int $id): int {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM {$table} WHERE {$column} = ?");
        $stmt->execute([$id]);
        return (int)$stmt->fetchColumn();
    }

    /**
     * Public API: fetch ordered list of states with parent_id = 1.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getPublicStates(): array {
        $db = getDB();
        $rows = $db->query('SELECT id, name, 1 as parent_id FROM states ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['parent_id'] = 1;
        }
        unset($r);
        return $rows;
    }

    /**
     * Public API: fetch ordered districts for a state.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getPublicDistricts(int $stateId): array {
        $db = getDB();
        $stmt = $db->prepare('SELECT id, name, state_id as parent_id FROM districts WHERE state_id = ? ORDER BY name ASC');
        $stmt->execute([$stateId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['parent_id'] = (int)$r['parent_id'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Public API: fetch ordered talukas for a district.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getPublicTalukas(int $districtId): array {
        $db = getDB();
        $stmt = $db->prepare('SELECT id, name, district_id as parent_id FROM talukas WHERE district_id = ? ORDER BY name ASC');
        $stmt->execute([$districtId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['parent_id'] = (int)$r['parent_id'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Public API: resolve pincode coordinates and hierarchy labels.
     *
     * @return array<string, mixed>
     */
    public static function resolvePublicPincode(string $pincode, bool $includeHierarchyNames = true): array {
        $pinData = LocationService::resolvePincode($pincode);
        if (!$pinData) {
            return ['valid' => false, 'message' => 'Pincode not found in local database.'];
        }

        if (!$includeHierarchyNames) {
            return [
                'valid'       => true,
                'pincode'     => $pincode,
                'state_id'    => (int)$pinData['state_id'],
                'district_id' => (int)$pinData['district_id'],
            ];
        }

        $db = getDB();
        $fetchName = static function (string $table, int $id) use ($db): string {
            if ($id <= 0) {
                return '';
            }
            $st = $db->prepare("SELECT name FROM {$table} WHERE id = ?");
            $st->execute([$id]);
            return (string)($st->fetchColumn() ?: '');
        };

        $stateId = (int)$pinData['state_id'];
        $districtId = (int)$pinData['district_id'];
        $talukaId = (int)($pinData['taluka_id'] ?? 0);
        $villageId = (int)($pinData['village_id'] ?? 0);

        $stateName = $fetchName('states', $stateId);
        $districtName = $fetchName('districts', $districtId);
        $talukaName = $fetchName('talukas', $talukaId);
        $villageName = $fetchName('villages', $villageId);

        return [
            'valid'        => true,
            'pincode'      => $pincode,
            'state_id'     => $stateId,
            'state'        => $stateName,
            'district_id'  => $districtId,
            'district'     => $districtName,
            'taluka_id'    => $talukaId,
            'taluka'       => $talukaName,
            'village_id'   => $villageId,
            'village'      => $villageName ?: ($pinData['office'] ?? ''),
            'office'       => $pinData['office'] ?? '',
            'office_type'  => $pinData['office_type'] ?? '',
            'post_offices' => [
                [
                    'name'   => $pinData['office'] ?? '',
                    'taluka' => $talukaName,
                ],
            ],
            'label'        => $districtName . ', ' . $stateName,
        ];
    }

    /**
     * Public API: fetch villages for a taluka with optional name filter.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getPublicVillages(int $talukaId, string $q = ''): array {
        $db = getDB();
        if ($q !== '') {
            $stmt = $db->prepare('SELECT id, name, pincode, taluka_id FROM villages WHERE taluka_id = ? AND name LIKE ? ORDER BY name ASC');
            $stmt->execute([$talukaId, '%' . $q . '%']);
        } else {
            $stmt = $db->prepare('SELECT id, name, pincode, taluka_id FROM villages WHERE taluka_id = ? ORDER BY name ASC');
            $stmt->execute([$talukaId]);
        }
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['taluka_id'] = (int)$r['taluka_id'];
        }
        unset($r);
        return $rows;
    }

    /**
     * Public API: search states, districts, and talukas for autocomplete.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function searchPublicLocations(string $q): array {
        $db = getDB();
        $results = [];
        $searchTerm = '%' . $q . '%';

        $stmt = $db->prepare('SELECT id, name FROM states WHERE name LIKE ? ORDER BY name ASC LIMIT 5');
        $stmt->execute([$searchTerm]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $results[] = [
                'name'        => $r['name'],
                'type'        => 'state',
                'label'       => $r['name'],
                'state_id'    => (int)$r['id'],
                'district_id' => null,
            ];
        }

        $stmt = $db->prepare('
            SELECT d.id, d.name, d.state_id, s.name as state_name
            FROM districts d JOIN states s ON d.state_id = s.id
            WHERE d.name LIKE ? ORDER BY d.name ASC LIMIT 10
        ');
        $stmt->execute([$searchTerm]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $results[] = [
                'name'        => $r['name'],
                'type'        => 'district',
                'label'       => $r['name'] . ', ' . $r['state_name'],
                'state_id'    => (int)$r['state_id'],
                'district_id' => (int)$r['id'],
            ];
        }

        $stmt = $db->prepare('
            SELECT t.id, t.name, t.district_id, d.name as district_name, d.state_id, s.name as state_name
            FROM talukas t JOIN districts d ON t.district_id = d.id JOIN states s ON d.state_id = s.id
            WHERE t.name LIKE ? ORDER BY (CASE WHEN LOWER(t.name) LIKE LOWER(?) THEN 1 ELSE 2 END) ASC, t.name ASC LIMIT 10
        ');
        $stmt->execute([$searchTerm, $q . '%']);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $results[] = [
                'name'        => $r['name'],
                'type'        => 'taluka',
                'label'       => $r['name'] . ', ' . $r['district_name'] . ', ' . $r['state_name'],
                'state_id'    => (int)$r['state_id'],
                'district_id' => (int)$r['district_id'],
            ];
        }

        $prefix = strtolower($q);
        usort($results, static function (array $a, array $b) use ($prefix): int {
            $aName = strtolower((string)$a['name']);
            $bName = strtolower((string)$b['name']);
            $aStarts = str_starts_with($aName, $prefix);
            $bStarts = str_starts_with($bName, $prefix);
            if ($aStarts !== $bStarts) {
                return $aStarts ? -1 : 1;
            }
            $typeWeights = ['district' => 1, 'state' => 2, 'taluka' => 3];
            $aWeight = $typeWeights[$a['type']];
            $bWeight = $typeWeights[$b['type']];
            if ($aWeight !== $bWeight) {
                return $aWeight <=> $bWeight;
            }
            return strcmp($aName, $bName);
        });

        return array_slice($results, 0, 10);
    }
}
