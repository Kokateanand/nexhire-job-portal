<?php

use App\Services\DataTransferService;
use App\Services\DataTransfer\ScheduledImportService;
use App\Services\DataTransfer\StreamStagingService;

require_once ROOT_PATH . '/app/Services/DataTransferService.php';
require_once ROOT_PATH . '/app/Services/DataTransfer/ScheduledImportService.php';
if (!class_exists('AdminScopeService') && file_exists(ROOT_PATH . '/app/Services/AdminScopeService.php')) {
    require_once ROOT_PATH . '/app/Services/AdminScopeService.php';
}

/**
 * NexHire - Production Data Transfer Controller
 * Handles bulk import/export for all 20 registered entities (18 bidirectional + 2 export-only),
 * CSV/XLSX/JSON formats, encoding detection, interactive column mapping, scheduled remote feeds,
 * Settings JSON sync, per-entity RBAC enforcement, rate limiting, and atomic full-batch Revert.
 */
class DataTransferController extends Controller {

    private const MAX_UPLOAD_BYTES = 26214400; // 25 MB

    public function __construct() {
        $this->requireRole(ROLE_ADMIN);
    }

    /**
     * Validate entity key and enforce AdminScopeService module permission for the entity.
     */
    private function enforceEntityPermission(string $entity, bool $requireImportable = false): bool {
        if (!DataTransferService::isSupportedEntity($entity)) {
            $this->denyOrJsonError("Invalid entity type selected: '{$entity}'.", 422);
            return false;
        }
        if ($requireImportable && !DataTransferService::isImportableEntity($entity)) {
            $this->denyOrJsonError("Entity '{$entity}' is export-only.", 422);
            return false;
        }
        if (class_exists('AdminScopeService')) {
            $module = DataTransferService::getRequiredModule($entity);
            return AdminScopeService::assertModuleAccess($module);
        }
        return true;
    }

    private function enforceRateLimit(string $action, int $maxRequests, int $windowSeconds): bool {
        if (!class_exists(\App\Core\RateLimiter::class)) {
            return true;
        }
        $uid = Session::userId();
        if (!\App\Core\RateLimiter::checkUserOrIp($action, $uid, $maxRequests, $windowSeconds)) {
            $this->denyOrJsonError("Rate limit exceeded for '{$action}'. Please wait before trying again.", 429);
            return false;
        }
        return true;
    }

    private function denyOrJsonError(string $message, int $code = 422): void {
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        if ($isAjax) {
            $this->json(['success' => false, 'error' => $message, 'code' => $code], $code);
            return;
        }
        Session::setFlash('error', $message);
        $this->redirect('/admin/data-exchange');
    }

    private function resolveStagingFilePath(string $rawKey): ?string {
        $key = basename(trim($rawKey));
        if ($key === '' || str_contains($key, '..')) {
            return null;
        }
        $candidates = [
            DataTransferService::getImportStagingDir() . '/' . $key,
            ROOT_PATH . '/storage/imports/' . $key,
        ];
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private function parseColumnMappingInput(): ?array {
        $raw = $_POST['column_mapping'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    private function acceptUploadedFileToStaging(): array {
        if (empty($_FILES['import_file']['tmp_name'])) {
            throw new InvalidArgumentException('Please select a CSV, XLSX, or JSON file to upload.');
        }
        $err = (int)($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_OK) {
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'The uploaded file exceeds the upload_max_filesize directive in php.ini.',
                UPLOAD_ERR_FORM_SIZE  => 'The uploaded file exceeds the MAX_FILE_SIZE directive in the HTML form.',
                UPLOAD_ERR_PARTIAL    => 'The uploaded file was only partially uploaded.',
                UPLOAD_ERR_NO_FILE    => 'No file was uploaded.',
                UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder on the server.',
                UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                UPLOAD_ERR_EXTENSION  => 'A PHP extension stopped the file upload.',
            ];
            throw new InvalidArgumentException($uploadErrors[$err] ?? ('File upload error code: ' . $err));
        }

        if ((int)($_FILES['import_file']['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            throw new InvalidArgumentException('Uploaded file exceeds the maximum allowed size of 25 MB.');
        }

        $origName = (string)($_FILES['import_file']['name'] ?? '');
        $format = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($format, ['csv', 'xlsx', 'json'], true)) {
            throw new InvalidArgumentException('Invalid file format. Only CSV (.csv), Excel (.xlsx), and JSON (.json) files are permitted.');
        }

        $stagingDir = DataTransferService::getImportStagingDir();
        $stagingKey = 'staged_' . bin2hex(random_bytes(16)) . '.' . $format;
        $stagingPath = $stagingDir . '/' . $stagingKey;

        $tmpFile = (string)$_FILES['import_file']['tmp_name'];
        $copyErr = null;
        $moved = is_uploaded_file($tmpFile)
            ? move_uploaded_file($tmpFile, $stagingPath)
            : nhStreamCall(static fn (): bool => copy($tmpFile, $stagingPath), $copyErr);
        if (!$moved) {
            if ($copyErr !== null) {
                \App\Core\ErrorHandler::logMessage('WARNING', "DataTransferController copy to '{$stagingPath}' failed: {$copyErr}");
            }
            throw new RuntimeException('Failed to store uploaded file into private staging directory.');
        }

        return [
            'staging_key'  => $stagingKey,
            'staging_path' => $stagingPath,
            'format'       => $format,
            'orig_name'    => $origName,
        ];
    }

    /**
     * Data Exchange Dashboard
     */
    public function index(): void {
        $overview = DataTransferService::getDashboardOverview();
        $allEntities = $overview['entities'] ?? DataTransferService::getAllEntities();

        $accessibleEntities = [];
        $accessibleModules = [];
        foreach ($allEntities as $key => $def) {
            $mod = (string)($def['module'] ?? 'system');
            if (!class_exists('AdminScopeService') || AdminScopeService::canAccessModule($mod)) {
                $accessibleEntities[$key] = $def;
                $accessibleModules[$mod] = true;
            }
        }
        $canSettingsSync = !class_exists('AdminScopeService') || AdminScopeService::canAccessModule('settings');
        if (empty($accessibleEntities) && !$canSettingsSync && class_exists('AdminScopeService')) {
            AdminScopeService::assertModuleAccess('system');
            return;
        }

        $counts = $overview['counts'] ?? [];
        foreach ($allEntities as $key => $_) {
            if (!isset($accessibleEntities[$key])) {
                $counts[$key] = 0;
            }
        }

        $batches = array_values(array_filter($overview['batches'] ?? [], static function (array $b) use ($accessibleEntities): bool {
            return isset($accessibleEntities[$b['entity_type'] ?? '']);
        }));
        $counts['total_batches'] = count($batches);

        $schedules = array_values(array_filter($overview['schedules'] ?? [], static function (array $s) use ($accessibleEntities): bool {
            return isset($accessibleEntities[$s['entity_type'] ?? '']);
        }));

        $this->view('admin.data-transfer', [
            'title'             => 'Data Import & Export Hub',
            'entities'          => $accessibleEntities,
            'batches'           => $batches,
            'counts'            => $counts,
            'categories'        => $overview['categories'] ?? [],
            'schedules'         => $schedules,
            'canSettingsSync'   => $canSettingsSync,
        ], 'dashboard');
    }

    /**
     * Step 1 Upload Inspection: Detects encoding, delimiter, headers, and suggests column mapping (POST).
     */
    public function inspect(): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_inspect', 60, 60)) return;

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? 'jobs')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        try {
            $staged = $this->acceptUploadedFileToStaging();
            $inspection = DataTransferService::inspectUpload($entity, $staged['staging_path'], $staged['format']);
            $inspection['staging_key'] = $staged['staging_key'];
            $inspection['file_name'] = $staged['orig_name'];
            $inspection['format'] = $staged['format'];

            $this->json([
                'success'    => true,
                'inspection' => $inspection,
            ]);
        } catch (Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Step 2 Dry-Run Validation Preview (AJAX / POST; accepts newly uploaded file OR staged staging_key + column_mapping).
     */
    public function preview(): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_preview', 60, 60)) return;

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? 'jobs')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        $duplicateRule = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'skip')));
        if (!in_array($duplicateRule, ['skip', 'update', 'reject'], true)) {
            $duplicateRule = 'skip';
        }
        $columnMapping = $this->parseColumnMappingInput();

        try {
            $rawStagingKey = (string)($_POST['staging_key'] ?? '');
            if ($rawStagingKey !== '' && empty($_FILES['import_file']['tmp_name'])) {
                $stagingPath = $this->resolveStagingFilePath($rawStagingKey);
                if (!$stagingPath) {
                    throw new RuntimeException('Staged upload expired or not found. Please upload the file again.');
                }
                $stagingKey = basename($stagingPath);
                $format = strtolower(pathinfo($stagingPath, PATHINFO_EXTENSION));
                $origName = (string)($_POST['file_name'] ?? $stagingKey);
            } else {
                $staged = $this->acceptUploadedFileToStaging();
                $stagingKey = $staged['staging_key'];
                $stagingPath = $staged['staging_path'];
                $format = $staged['format'];
                $origName = $staged['orig_name'];
            }

            $result = DataTransferService::preview($entity, $stagingPath, $format, $duplicateRule, $columnMapping);
            $result['staging_key'] = $stagingKey;
            $result['file_name'] = $origName;

            $this->json([
                'success' => true,
                'preview' => $result
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Start a Chunked Batch Import Execution (AJAX / POST)
     */
    public function startBatch(): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_import_start', 30, 60)) return;

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? 'jobs')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        $duplicateRule = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'skip')));
        if (!in_array($duplicateRule, ['skip', 'update', 'reject'], true)) {
            $duplicateRule = 'skip';
        }
        $stagingKey = basename((string)($_POST['staging_key'] ?? ''));
        $stagingPath = $this->resolveStagingFilePath($stagingKey);

        if (!$stagingPath) {
            $this->json(['success' => false, 'error' => 'Staged import file expired or missing. Please upload and validate the file again.']);
            return;
        }

        $format = strtolower(pathinfo($stagingPath, PATHINFO_EXTENSION));
        $userId = (int)Session::get('user_id', 1);

        $allowedFields = [];
        if (!empty($_POST['allowed_update_fields']) && is_array($_POST['allowed_update_fields'])) {
            $allowedFields = array_map('trim', $_POST['allowed_update_fields']);
        }

        $options = [
            'allowed_update_fields' => $allowedFields,
            'send_welcome_email'    => !empty($_POST['send_welcome_email']),
            'column_mapping'        => $this->parseColumnMappingInput(),
        ];

        try {
            $batchInfo = DataTransferService::startBatchImport($entity, $stagingPath, $format, $duplicateRule, $userId, $options);
            $batchInfo['upload_staging_key'] = $stagingKey;

            $this->json([
                'success' => true,
                'batch' => $batchInfo
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Process a Single Chunk of an Import Batch (AJAX / POST)
     */
    public function processChunk(): void {
        $this->validateCsrf();

        $batchId = (int)($_POST['batch_id'] ?? 0);
        if ($batchId <= 0) {
            $this->json(['success' => false, 'error' => 'Invalid batch_id.'], 422);
            return;
        }

        $batchRow = DataTransferService::findBatchMeta($batchId);
        if (!$batchRow) {
            $this->json(['success' => false, 'error' => "Batch #{$batchId} not found."], 404);
            return;
        }
        if (!$this->enforceEntityPermission((string)$batchRow['entity_type'], true)) return;

        $stagingKey = basename((string)($_POST['staging_key'] ?? ''));
        $stagingPath = $this->resolveStagingFilePath($stagingKey) ?? '';
        $hasInternalStage = !empty($batchRow['staging_key'])
            && is_file(DataTransferService::getImportStagingDir() . '/' . basename((string)$batchRow['staging_key']) . '.jsonl');
        if ($stagingPath === '' && !$hasInternalStage) {
            $this->json(['success' => false, 'error' => 'Staged import file missing.']);
            return;
        }

        $offset = max(0, (int)($_POST['offset'] ?? 0));
        $limit = max(1, min(1000, (int)($_POST['limit'] ?? 250)));
        $batchRule = $batchRow['duplicate_rule'] !== '' ? $batchRow['duplicate_rule'] : 'skip';
        $rawRule = strtolower(trim((string)($_POST['duplicate_rule'] ?? $batchRule)));
        $duplicateRule = in_array($rawRule, ['skip', 'update', 'reject'], true) ? $rawRule : 'skip';
        $format = $stagingPath !== '' ? strtolower(pathinfo($stagingPath, PATHINFO_EXTENSION)) : ($batchRow['file_format'] !== '' ? (string)$batchRow['file_format'] : 'csv');
        $userId = (int)Session::get('user_id', 1);

        try {
            $chunkResult = DataTransferService::processBatchChunk($batchId, $stagingPath, $format, $offset, $limit, $duplicateRule, $userId);

            $this->json([
                'success' => true,
                'chunk' => $chunkResult
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Finalize Batch Import and Clean up Staging File (AJAX / POST)
     */
    public function finishBatch(): void {
        $this->validateCsrf();

        $batchId = (int)($_POST['batch_id'] ?? 0);
        if ($batchId > 0) {
            $batchMeta = DataTransferService::findBatchMeta($batchId);
            $ent = $batchMeta['entity_type'] ?? null;
            if ($ent && !$this->enforceEntityPermission((string)$ent, true)) return;
        }

        $stagingPath = $this->resolveStagingFilePath((string)($_POST['staging_key'] ?? '')) ?? '';
        $rawSuccess = $_POST['success'] ?? '1';
        $isSuccess = !in_array(strtolower((string)$rawSuccess), ['0', 'false', 'no'], true);
        $errorMessage = trim((string)($_POST['error_message'] ?? ''));

        try {
            $summary = DataTransferService::finalizeBatchImport(
                $batchId,
                $isSuccess,
                $errorMessage !== '' ? $errorMessage : null,
                $stagingPath !== '' ? $stagingPath : null
            );

            $this->json([
                'success' => true,
                'summary' => $summary
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Single-Shot Live Import Execution (AJAX / POST - fallback)
     */
    public function execute(): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_execute', 20, 60)) return;

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? 'jobs')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        $duplicateRule = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'skip')));
        if (!in_array($duplicateRule, ['skip', 'update', 'reject'], true)) {
            $duplicateRule = 'skip';
        }

        try {
            $stagingPath = $this->resolveStagingFilePath((string)($_POST['staging_key'] ?? ''));
            if ($stagingPath) {
                $format = strtolower(pathinfo($stagingPath, PATHINFO_EXTENSION));
            } else {
                $staged = $this->acceptUploadedFileToStaging();
                $stagingPath = $staged['staging_path'];
                $format = $staged['format'];
            }

            $userId = (int)Session::get('user_id', 1);
            $allowedFields = [];
            if (!empty($_POST['allowed_update_fields']) && is_array($_POST['allowed_update_fields'])) {
                $allowedFields = array_map('trim', $_POST['allowed_update_fields']);
            }

            $options = [
                'allowed_update_fields' => $allowedFields,
                'send_welcome_email'    => !empty($_POST['send_welcome_email']),
                'column_mapping'        => $this->parseColumnMappingInput(),
            ];

            $summary = DataTransferService::executeImport($entity, $stagingPath, $format, $duplicateRule, $userId, $options);

            $this->json([
                'success' => true,
                'summary' => $summary
            ]);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Revert / Undo a completed import batch (POST)
     */
    public function revert(int $id): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_revert', 30, 60)) return;

        $batchMeta = DataTransferService::findBatchMeta($id);
        $ent = $batchMeta['entity_type'] ?? null;
        if ($ent && !$this->enforceEntityPermission((string)$ent, true)) return;

        $userId = (int)Session::get('user_id', 1);

        try {
            $result = DataTransferService::revertBatch($id, $userId);
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                $this->json([
                    'success' => true,
                    'message' => "Batch #{$result['batch_code']} has been reverted. {$result['deleted_created_records']} created records deleted, {$result['restored_updated_records']} updated records restored.",
                    'result' => $result
                ]);
                return;
            }

            Session::setFlash('success', "Batch #{$result['batch_code']} reverted successfully.");
            $this->redirect('/admin/data-exchange');
        } catch (Throwable $e) {
            if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                $this->json(['success' => false, 'error' => $e->getMessage()]);
                return;
            }

            Session::setFlash('error', "Failed to revert batch: " . $e->getMessage());
            $this->redirect('/admin/data-exchange');
        }
    }

    /**
     * Download Failed Rows (errors.csv) for a Completed Batch (GET)
     */
    public function downloadErrors(int $id): void {
        $batchMeta = DataTransferService::findBatchMeta($id);
        $ent = $batchMeta['entity_type'] ?? null;
        if ($ent && !$this->enforceEntityPermission((string)$ent, false)) return;

        try {
            DataTransferService::exportBatchErrors($id);
        } catch (Throwable $e) {
            Session::setFlash('error', "Could not download error log: " . $e->getMessage());
            $this->redirect('/admin/data-exchange');
        }
    }

    /**
     * Download Errors CSV from Staged Preview (POST)
     */
    public function downloadPreviewErrors(): void {
        $this->validateCsrf();

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? 'jobs')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        $stagingPath = $this->resolveStagingFilePath((string)($_POST['staging_key'] ?? ''));
        if (!$stagingPath) {
            $this->redirect('/admin/data-exchange');
            return;
        }

        $format = strtolower(pathinfo($stagingPath, PATHINFO_EXTENSION));
        $rawRows = DataTransferService::parseFile($stagingPath, $format, $this->parseColumnMappingInput());

        $filename = "preview_errors_{$entity}_" . date('Ymd_His') . ".csv";

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-Type: text/csv; charset=utf-8');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
        }

        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");

        $headersWritten = false;
        foreach ($rawRows as $idx => $r) {
            $r = \App\Core\Crypto::stripSensitiveExportFields(is_array($r) ? $r : []);
            $line = $r['_line'] ?? ($idx + 1);
            $validation = DataTransferService::validateRow($entity, $r, $line);
            if (!$validation['valid']) {
                if (!$headersWritten) {
                    $keys = array_keys($r);
                    $keys = array_filter($keys, fn($k) => !str_starts_with((string)$k, '_'));
                    fputcsv($out, array_map([DataTransferService::class, 'sanitizeCsvCell'], array_merge(['line_number', 'error_reason'], $keys)));
                    $headersWritten = true;
                }
                $vals = [];
                foreach ($r as $k => $v) {
                    if (str_starts_with((string)$k, '_')) continue;
                    $vals[] = DataTransferService::sanitizeCsvCell($v);
                }
                fputcsv($out, array_merge([
                    DataTransferService::sanitizeCsvCell($line),
                    DataTransferService::sanitizeCsvCell(implode('; ', $validation['errors'])),
                ], $vals));
            }
        }

        if (!$headersWritten) {
            fputcsv($out, ['line_number', 'error_reason', 'message']);
            fputcsv($out, [1, 'No invalid rows found in preview.', 'Valid']);
        }

        fclose($out);
        if (PHP_SAPI !== 'cli' && (!defined('TESTING') || !TESTING)) {
            exit;
        }
    }

    /**
     * Export Entity Data to CSV, XLSX, or JSON (GET) across all 20 entities.
     */
    public function export(): void {
        if (!$this->enforceRateLimit('de_export', 60, 60)) return;

        $entity = strtolower(trim((string)($_GET['entity_type'] ?? ($_GET['entity'] ?? 'jobs'))));
        if ($entity === 'settings' || $entity === 'site_settings') {
            $this->exportSettings();
            return;
        }
        if (!$this->enforceEntityPermission($entity, false)) return;

        $format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
        if (!in_array($format, ['csv', 'xlsx', 'json'], true)) {
            $format = 'csv';
        }

        $filters = [
            'status'     => trim((string)($_GET['status'] ?? '')),
            'work_type'  => trim((string)($_GET['work_type'] ?? '')),
            'category'   => trim((string)($_GET['category'] ?? '')),
            'industry'   => trim((string)($_GET['industry'] ?? '')),
            'role'       => trim((string)($_GET['role'] ?? '')),
            'q'          => trim((string)($_GET['q'] ?? '')),
            'export_all' => !empty($_GET['export_all']),
            'date_from'  => trim((string)($_GET['date_from'] ?? '')),
            'date_to'    => trim((string)($_GET['date_to'] ?? '')),
        ];

        if (class_exists('App\Services\AuditService')) {
            \App\Services\AuditService::log(
                'data_export.downloaded',
                "Exported {$entity} ({$format})",
                $entity,
                null
            );
        }

        DataTransferService::export($entity, $format, $filters);
    }

    /**
     * Download Sample CSV, XLSX, or JSON Template (GET) for any registered entity.
     */
    public function sample(string $entity): void {
        $entity = strtolower(trim($entity));
        if ($entity === 'settings' || $entity === 'site_settings') {
            if (class_exists('AdminScopeService') && !AdminScopeService::assertModuleAccess('settings')) return;
            $bundle = \App\Core\SettingsRegistry::exportJson(null, false, null);
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
                header('Content-Disposition: attachment; filename="sample_settings_template.json"');
            }
            echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (PHP_SAPI !== 'cli' && (!defined('TESTING') || !TESTING)) {
                exit;
            }
            return;
        }
        if (!$this->enforceEntityPermission($entity, false)) return;

        $format = strtolower(trim((string)($_GET['format'] ?? 'csv')));
        if (!in_array($format, ['csv', 'xlsx', 'json'], true)) {
            $format = 'csv';
        }
        $content = DataTransferService::getSampleTemplate($entity, $format);
        $filename = "sample_{$entity}_import_template.{$format}";

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Content-Description: File Transfer');
            if ($format === 'json') {
                header('Content-Type: application/json; charset=utf-8');
            } elseif ($format === 'xlsx') {
                header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            } else {
                header('Content-Type: text/csv; charset=utf-8');
            }
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
        }

        echo $content;
        if (PHP_SAPI !== 'cli' && (!defined('TESTING') || !TESTING)) {
            exit;
        }
    }

    /**
     * Export Site Settings as JSON (GET /admin/data-exchange/settings/export).
     */
    public function exportSettings(): void {
        if (class_exists('AdminScopeService') && !AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->enforceRateLimit('de_settings_export', 30, 60)) return;

        $includeSecrets = !empty($_GET['include_secrets']) && (string)$_GET['include_secrets'] === '1';
        $bundle = \App\Core\SettingsRegistry::exportJson(null, $includeSecrets, Session::userId());
        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $filename = $brandSlug . '_settings_export_' . date('Ymd_His') . '.json';

        if (!headers_sent()) {
            header('Pragma: public');
            header('Expires: 0');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
        }
        echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (PHP_SAPI !== 'cli' && (!defined('TESTING') || !TESTING)) {
            exit;
        }
    }

    /**
     * Dry-run diff preview for Site Settings JSON import (POST /admin/data-exchange/settings/preview).
     */
    public function previewSettings(): void {
        $this->validateCsrf();
        if (class_exists('AdminScopeService') && !AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->enforceRateLimit('de_settings_preview', 30, 60)) return;

        try {
            $payload = $this->readSettingsJsonPayload();
            $mode = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'update')));
            if (!in_array($mode, ['update', 'skip'], true)) {
                $mode = 'update';
            }
            $allowPrivate = !empty($_POST['allow_private']) && (string)$_POST['allow_private'] === '1';
            $preview = \App\Core\SettingsRegistry::previewImport(null, $payload, $mode, $allowPrivate);
            $this->json(['success' => true, 'preview' => $preview]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Apply validated Site Settings JSON import (POST /admin/data-exchange/settings/import).
     */
    public function importSettings(): void {
        $this->validateCsrf();
        if (class_exists('AdminScopeService') && !AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->enforceRateLimit('de_settings_import', 15, 60)) return;

        try {
            $payload = $this->readSettingsJsonPayload();
            $mode = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'update')));
            if (!in_array($mode, ['update', 'skip'], true)) {
                $mode = 'update';
            }
            $allowPrivate = !empty($_POST['allow_private']) && (string)$_POST['allow_private'] === '1';
            $res = \App\Core\SettingsRegistry::importJson(null, $payload, $mode, $allowPrivate, Session::userId());
            $this->json($res);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Create a new scheduled remote URL / Google Sheet CSV import (POST).
     */
    public function createSchedule(): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_sched_create', 20, 60)) return;

        $entity = strtolower(trim((string)($_POST['entity_type'] ?? '')));
        if (!$this->enforceEntityPermission($entity, true)) return;

        try {
            $sched = ScheduledImportService::createSchedule($_POST, (int)Session::userId());
            $this->json(['success' => true, 'schedule' => $sched]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Trigger immediate execution of a scheduled remote import (POST).
     */
    public function runSchedule(int $id): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_sched_run', 15, 60)) return;

        $sched = ScheduledImportService::getSchedule($id);
        if (!$sched) {
            $this->json(['success' => false, 'error' => "Schedule #{$id} not found."], 404);
            return;
        }
        if (!$this->enforceEntityPermission((string)$sched['entity_type'], true)) return;

        try {
            $res = ScheduledImportService::runSchedule($id, (int)Session::userId());
            $this->json(['success' => true, 'result' => $res]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Toggle active/paused state of a scheduled import (POST).
     */
    public function toggleSchedule(int $id): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_sched_toggle', 30, 60)) return;

        $sched = ScheduledImportService::getSchedule($id);
        if (!$sched) {
            $this->json(['success' => false, 'error' => "Schedule #{$id} not found."], 404);
            return;
        }
        if (!$this->enforceEntityPermission((string)$sched['entity_type'], true)) return;

        try {
            $updated = ScheduledImportService::toggleSchedule($id);
            $this->json(['success' => true, 'schedule' => $updated]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Delete a scheduled remote import configuration (POST).
     */
    public function deleteSchedule(int $id): void {
        $this->validateCsrf();
        if (!$this->enforceRateLimit('de_sched_delete', 30, 60)) return;

        $sched = ScheduledImportService::getSchedule($id);
        if (!$sched) {
            $this->json(['success' => false, 'error' => "Schedule #{$id} not found."], 404);
            return;
        }
        if (!$this->enforceEntityPermission((string)$sched['entity_type'], true)) return;

        try {
            ScheduledImportService::deleteSchedule($id);
            $this->json(['success' => true]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    private function readSettingsJsonPayload(): string {
        if (!empty($_FILES['settings_file']['tmp_name']) && (int)($_FILES['settings_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            if ((int)($_FILES['settings_file']['size'] ?? 0) > 2 * 1024 * 1024) {
                throw new \InvalidArgumentException('Settings JSON file exceeds 2 MB limit.');
            }
            $origName = (string)($_FILES['settings_file']['name'] ?? '');
            if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'json') {
                throw new \InvalidArgumentException('Only .json files are permitted for site settings import.');
            }
            $raw = file_get_contents((string)$_FILES['settings_file']['tmp_name']);
            if ($raw === false || trim($raw) === '') {
                throw new \InvalidArgumentException('Uploaded settings JSON file is empty.');
            }
            return $raw;
        }
        $rawText = trim((string)($_POST['settings_json'] ?? ''));
        if ($rawText === '') {
            throw new \InvalidArgumentException('Please choose a JSON file or paste settings JSON.');
        }
        if (strlen($rawText) > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('Settings JSON exceeds 2 MB limit.');
        }
        return $rawText;
    }

    protected function validateCsrf(): bool {
        $token = $_POST[CSRF_TOKEN_NAME] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!Session::validateCsrfToken($token)) {
            $this->json(['success' => false, 'error' => 'Invalid or expired security token. Please refresh the page.', 'code' => 419], 419);
            exit;
        }
        return true;
    }
}
