<?php
/**
 * Idempotent migration: remove synthetic Local Architectural Benchmark / Diagnostic
 * rows from seo_performance_reports so aggregate CWV telemetry reflects only real audits.
 * Safe to run repeatedly.
 */
if (PHP_SAPI !== 'cli' && !defined('APP_NAME')) {
    http_response_code(403);
    exit('CLI only');
}

$baseDir = dirname(__DIR__, 2);
if (!defined('ROOT_PATH')) define('ROOT_PATH', $baseDir);
if (!defined('APP_PATH')) define('APP_PATH', ROOT_PATH . '/app');
if (!defined('CONFIG_PATH')) define('CONFIG_PATH', APP_PATH . '/Config');
if (!defined('PUBLIC_PATH')) define('PUBLIC_PATH', ROOT_PATH . '/public');
if (!defined('STORAGE_PATH')) define('STORAGE_PATH', ROOT_PATH . '/storage');

require_once CONFIG_PATH . '/constants.php';
require_once CONFIG_PATH . '/database.php';

$db = getDB();
$delStmt = $db->prepare("
    DELETE FROM seo_performance_reports
    WHERE diagnostics_json LIKE '%Local Architectural Benchmark%'
       OR diagnostics_json LIKE '%Local Server Latency Diagnostic%'
       OR diagnostics_json LIKE '%Baseline Benchmark%'
");
$delStmt->execute();
$deleted = $delStmt->rowCount();

echo json_encode([
    'deleted_synthetic_perf_rows' => $deleted,
    'remaining_perf_rows' => (int)$db->query("SELECT COUNT(*) FROM seo_performance_reports")->fetchColumn(),
], JSON_PRETTY_PRINT) . PHP_EOL;
