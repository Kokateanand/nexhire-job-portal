<?php
/**
 * NexHire - Automated Scheduled SEO Audit Cron Job
 * 
 * Set in cPanel Cron:
 * 0 3 * * 0 /usr/bin/php /home/username/public_html/cron/seo_audit.php > /dev/null 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Forbidden: cron/seo_audit.php is strictly CLI-only.');
}

$lockDir = __DIR__ . '/../writable/cache';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0755, true);
}
$lockFile = fopen($lockDir . '/cron_seo_audit.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    if (is_resource($lockFile)) {
        fclose($lockFile);
    }
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_seo_audit is already running. Exiting cleanly.\n");
}

try {
    require_once __DIR__ . '/../app/Config/constants.php';
    require_once __DIR__ . '/../app/Core/helpers.php';
    require_once __DIR__ . '/../app/Core/Env.php';
    \App\Core\Env::load();
    require_once __DIR__ . '/../app/Config/database.php';
    require_once __DIR__ . '/../app/Core/SeoService.php';
    require_once __DIR__ . '/../app/Core/IndexingService.php';
    require_once __DIR__ . '/../app/Core/SeoAuditCrawler.php';

    echo "[SEO Cron]: Starting technical SEO site audit at " . date('Y-m-d H:i:s') . "...\n";
    $report = SeoAuditCrawler::runAudit(50);
    echo "[SEO Cron]: Completed audit. Scanned: {$report['scanned_pages']}, Health Score: {$report['health_score']}%, Issues Found: {$report['total_issues']}.\n";
} finally {
    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
