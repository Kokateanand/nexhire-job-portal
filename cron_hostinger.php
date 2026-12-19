<?php
/**
 * NexHire - Master Unified Cron Runner for Hostinger Shared Hosting
 * Schedule in Hostinger hPanel -> Advanced -> Cron Jobs:
 * Command: /usr/bin/php /home/uXXXX/public_html/cron_hostinger.php
 * Or via web URL: https://yourdomain.com/cron/run?token=YOUR_TOKEN
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Direct browser execution denied. Use the authorized route: /cron/run?token=YOUR_TOKEN\n");
}

require_once __DIR__ . '/app/Config/constants.php';
require_once __DIR__ . '/app/Config/database.php';
require_once __DIR__ . '/app/Core/Session.php';
require_once __DIR__ . '/app/Core/helpers.php';
require_once __DIR__ . '/app/Core/HostingerCronService.php';

echo date('Y-m-d H:i:s') . " === Hostinger Master Cron Started ===\n";

$report = HostingerCronService::run();

echo "Execution Status: " . ($report['status'] ?? 'unknown') . "\n";
if (isset($report['tasks'])) {
    foreach ($report['tasks'] as $task => $info) {
        echo "  - Task [{$task}]: " . json_encode($info) . "\n";
    }
}
echo date('Y-m-d H:i:s') . " === Hostinger Master Cron Finished ===\n";
