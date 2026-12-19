<?php
/**
 * Trait AdminLocationManagementTrait
 * States, districts, talukas, villages CRUD, CSV/pincode import, and JSON compilation.
 * Delegates all SQL and data-integrity operations to LocationManagementService.
 */

require_once dirname(__DIR__, 3) . '/Services/LocationManagementService.php';

trait AdminLocationManagementTrait {

    protected function locationService(): LocationManagementService {
        return new LocationManagementService();
    }

    /**
     * Enforce admin role, module scope, and CSRF token for AJAX location mutations.
     */
    private function guardLocationAjaxRequest(): bool {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) {
            return false;
        }
        if (!$this->validateCsrf()) {
            $this->ajaxResponse(false, 'CSRF validation failed.');
            return false;
        }
        return true;
    }

    /**
     * Parse and validate a positive numeric node identifier for AJAX endpoints.
     */
    private function parseLocationIdOrFail(string $id, string $label): ?int {
        $numId = (int)$id;
        if ($numId <= 0) {
            $this->ajaxResponse(false, "Invalid {$label} ID.");
            return null;
        }
        return $numId;
    }

    /**
     * Manage Locations list
     */
    public function locations(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) return;

        $overview = $this->locationService()->getOverviewStatsAndStates();

        $this->view('admin.locations', [
            'pageTitle' => 'Manage Locations',
            'stats'     => $overview['stats'],
            'allStates' => $overview['allStates'],
        ], 'dashboard');
    }

    /**
     * Download CSV template for bulk location import
     * GET /admin/locations/download-template
     */
    public function downloadLocationTemplate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) return;
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="location_template.csv"');
        $out = fopen('php://output', 'w');
        // UTF-8 BOM for Excel compatibility
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['State', 'District', 'Taluka', 'Village', 'Pincode']);
        // Sample rows
        fputcsv($out, ['Maharashtra', 'Ahmednagar', 'Ahmednagar', 'Savedi', '414003']);
        fputcsv($out, ['Maharashtra', 'Pune', 'Haveli', 'Kothrud', '411038']);
        fputcsv($out, ['Gujarat', 'Ahmedabad', 'City', '', '']);
        fclose($out);
        exit;
    }

    /**
     * Bulk import locations from CSV
     * POST /admin/locations/import-csv
     * Expects CSV columns: State, District, Taluka, Village (optional), Pincode (optional)
     */
    public function importLocationCsv(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) return;
        if (!$this->validateCsrf()) return;

        $tmpFile = $this->validateUploadedCsvFile('csv_file', '/admin/locations', 'location import');
        if ($tmpFile === null) {
            return;
        }

        $result = $this->locationService()->importCsvFile($tmpFile);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect(url('/admin/locations'));
    }

    /**
     * Import official Pincode dataset (JSON or ZIP containing JSON)
     * POST /admin/locations/import-pincode
     */
    public function importPincode(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) return;
        if (!$this->validateCsrf()) return;

        if (empty($_FILES['pincode_file']['tmp_name']) || $_FILES['pincode_file']['error'] !== UPLOAD_ERR_OK) {
            $this->flash('error', 'Please upload a valid JSON or ZIP pincode file.');
            $this->redirect(url('/admin/locations'));
            return;
        }

        $tmpFile  = $_FILES['pincode_file']['tmp_name'];
        $fileName = $_FILES['pincode_file']['name'];
        $ext      = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        $jsonContents = [];
        if ($ext === 'json') {
            $raw = file_get_contents($tmpFile);
            if ($raw !== false) {
                $jsonContents[] = $raw;
            }
        } elseif ($ext === 'zip' && class_exists('ZipArchive')) {
            $zip = new \ZipArchive();
            if ($zip->open($tmpFile) === true) {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entryName = $zip->getNameIndex($i);
                    if (str_ends_with(strtolower($entryName), '.json')) {
                        $stream = $zip->getStream($entryName);
                        if ($stream) {
                            $jsonContents[] = stream_get_contents($stream);
                            fclose($stream);
                        }
                    }
                }
                $zip->close();
            }
        }

        if (empty($jsonContents)) {
            $this->flash('error', 'Could not parse any valid JSON data from the uploaded file.');
            $this->redirect(url('/admin/locations'));
            return;
        }

        $result = $this->locationService()->importPincodeJsonPayloads($jsonContents);
        $this->flash($result['ok'] ? 'success' : 'error', $result['message']);
        $this->redirect(url('/admin/locations'));
    }

    /**
     * Compile database location tables to static JSON files
     * POST /admin/locations/compile
     */
    public function compileLocationJson(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations'])) return;
        if (!$this->validateCsrf()) return;

        $dir = defined('PUBLIC_PATH') ? (PUBLIC_PATH . '/location') : (dirname(__DIR__, 4) . '/public/location');
        $this->locationService()->compileStaticJsonFiles($dir);

        $this->flash('success', 'Database Location data successfully compiled to static JSON files!');
        $this->redirect(url('/admin/locations'));
    }

    /**
     * Auto-compile location cache and clear in-memory and static caches
     */
    protected function autoCompileLocationCache(): void {
        $this->locationService()->clearCache();
    }

    public function addState(): void {
        if (!$this->guardLocationAjaxRequest()) return;

        $name = trim($this->input('name', ''));
        if ($name === '') { $this->ajaxResponse(false, 'State name is required.'); return; }

        $res = $this->locationService()->createNode('state', $name);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function editState(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'state');
        if ($numId === null) return;

        $name = trim($this->input('name', ''));
        if ($name === '') { $this->ajaxResponse(false, 'State name is required.'); return; }

        $res = $this->locationService()->updateNode('state', $numId, $name);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function deleteState(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'state');
        if ($numId === null) return;

        $res = $this->locationService()->deleteNode('state', $numId);
        $this->ajaxResponse($res['ok'], $res['message']);
    }

    public function addDistrict(): void {
        if (!$this->guardLocationAjaxRequest()) return;

        $name    = trim($this->input('name', ''));
        $stateId = (int)$this->input('state_id', 0);
        if ($name === '' || $stateId <= 0) { $this->ajaxResponse(false, 'District name and valid state are required.'); return; }

        $res = $this->locationService()->createNode('district', $name, $stateId);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function editDistrict(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'district');
        if ($numId === null) return;

        $name = trim($this->input('name', ''));
        if ($name === '') { $this->ajaxResponse(false, 'District name is required.'); return; }

        $res = $this->locationService()->updateNode('district', $numId, $name);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function deleteDistrict(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'district');
        if ($numId === null) return;

        $res = $this->locationService()->deleteNode('district', $numId);
        $this->ajaxResponse($res['ok'], $res['message']);
    }

    public function addTaluka(): void {
        if (!$this->guardLocationAjaxRequest()) return;

        $name       = trim($this->input('name', ''));
        $districtId = (int)$this->input('district_id', 0);
        if ($name === '' || $districtId <= 0) { $this->ajaxResponse(false, 'Taluka name and valid district are required.'); return; }

        $res = $this->locationService()->createNode('taluka', $name, $districtId);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function editTaluka(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'taluka');
        if ($numId === null) return;

        $name = trim($this->input('name', ''));
        if ($name === '') { $this->ajaxResponse(false, 'Taluka name is required.'); return; }

        $res = $this->locationService()->updateNode('taluka', $numId, $name);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function deleteTaluka(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'taluka');
        if ($numId === null) return;

        $res = $this->locationService()->deleteNode('taluka', $numId);
        $this->ajaxResponse($res['ok'], $res['message']);
    }

    public function addVillage(): void {
        if (!$this->guardLocationAjaxRequest()) return;

        $name     = trim($this->input('name', ''));
        $talukaId = (int)$this->input('taluka_id', 0);
        $pincode  = trim($this->input('pincode', ''));
        if ($name === '' || $talukaId <= 0) { $this->ajaxResponse(false, 'Village name and valid taluka are required.'); return; }

        $res = $this->locationService()->createNode('village', $name, $talukaId, $pincode);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function editVillage(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'village');
        if ($numId === null) return;

        $name    = trim($this->input('name', ''));
        $pincode = trim($this->input('pincode', ''));
        if ($name === '') { $this->ajaxResponse(false, 'Village name is required.'); return; }

        $res = $this->locationService()->updateNode('village', $numId, $name, $pincode);
        $this->ajaxResponse($res['ok'], $res['message'], $res['extra'] ?? []);
    }

    public function deleteVillage(string $id): void {
        if (!$this->guardLocationAjaxRequest()) return;
        $numId = $this->parseLocationIdOrFail($id, 'village');
        if ($numId === null) return;

        $res = $this->locationService()->deleteNode('village', $numId);
        $this->ajaxResponse($res['ok'], $res['message']);
    }

    public function ajaxDistricts(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations', 'jobs'])) return;
        $stateId = (int)($_GET['state_id'] ?? 0);
        if (!$stateId) { $this->json([]); return; }
        $this->json($this->locationService()->getDistrictsByState($stateId));
    }

    public function ajaxTalukas(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations', 'jobs'])) return;
        $districtId = (int)($_GET['district_id'] ?? 0);
        if (!$districtId) { $this->json([]); return; }
        $this->json($this->locationService()->getTalukasByDistrict($districtId));
    }

    public function ajaxVillages(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['locations', 'jobs'])) return;
        $talukaId = (int)($_GET['taluka_id'] ?? 0);
        if (!$talukaId) { $this->json([]); return; }
        $this->json($this->locationService()->getVillagesByTaluka($talukaId));
    }
}
