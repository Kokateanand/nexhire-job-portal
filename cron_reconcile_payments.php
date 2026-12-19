<?php
/**
 * NexHire - Cron: Reconcile Pending/Created Payments with Gateways (Safe Exclusive Lock)
 * Schedule every 10-15 minutes: php cron_reconcile_payments.php
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Access Denied: Command-line execution only.\n");
}

$lockDir = __DIR__ . '/writable/cache';
if (!is_dir($lockDir)) {
    mkdir($lockDir, 0755, true);
}
$lockFile = fopen($lockDir . '/cron_reconcile_payments.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_reconcile_payments is already running. Exiting cleanly.\n");
}

require_once __DIR__ . '/app/Config/constants.php';
require_once __DIR__ . '/app/Config/database.php';
require_once __DIR__ . '/app/Core/Session.php';
require_once __DIR__ . '/app/Core/Cache.php';
require_once __DIR__ . '/app/Core/helpers.php';
require_once __DIR__ . '/app/Services/PaymentService.php';
require_once __DIR__ . '/app/Services/PaymentReconciliationService.php';
require_once __DIR__ . '/app/Services/AdMarketplaceService.php';

echo date('Y-m-d H:i:s') . " === Payment Reconciliation Cron Started ===\n";

try {
    $res = PaymentReconciliationService::reconcilePendingPayments(10, 50);
    echo sprintf(
        "  Checked: %d | Fulfilled: %d | Failed: %d | Flagged: %d | Still Pending: %d\n",
        $res['checked'],
        $res['fulfilled'],
        $res['failed'],
        $res['flagged'],
        $res['still_pending']
    );
    if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
        require_once __DIR__ . '/app/Core/CronHeartbeat.php';
        CronHeartbeat::record('reconcile_payments', 'ok', ['checked' => $res['checked'], 'fulfilled' => $res['fulfilled']]);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "  [ERROR] Reconciliation failed: " . $e->getMessage() . "\n");
    if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
        require_once __DIR__ . '/app/Core/CronHeartbeat.php';
        CronHeartbeat::record('reconcile_payments', 'error', ['message' => $e->getMessage()]);
    }
} finally {
    if (is_resource($lockFile)) {
        flock($lockFile, LOCK_UN);
        fclose($lockFile);
    }
    if (function_exists('closeDB')) {
        closeDB();
    }
}

echo date('Y-m-d H:i:s') . " === Payment Reconciliation Cron Finished ===\n";
