<?php
/**
 * NexHire — Cron: Auto-close expired jobs
 * Run via: php cron_expire_jobs.php
 * Schedule: Daily via Windows Task Scheduler or crontab
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Access Denied: Command-line execution only.\n");
}

$lockDir = __DIR__ . '/writable/cache';
if (!is_dir($lockDir)) {
    $mkErr = null;
    set_error_handler(static function (int $severity, string $message) use (&$mkErr): bool {
        $mkErr = $message;
        return true;
    });
    try {
        mkdir($lockDir, 0755, true);
    } finally {
        restore_error_handler();
    }
    if (!is_dir($lockDir)) {
        fwrite(STDERR, date('Y-m-d H:i:s') . " - Unable to create cron cache dir ({$lockDir}): " . ($mkErr ?? 'mkdir failed') . "\n");
        exit(1);
    }
}
$lockFile = fopen($lockDir . '/cron_expire_jobs.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_expire_jobs is already running. Exiting cleanly.\n");
}

require_once __DIR__ . '/app/Config/database.php';

$db = getDB();

// Expire jobs past deadline
$stmt = $db->prepare("UPDATE jobs SET status = 'expired' WHERE status = 'active' AND deadline IS NOT NULL AND deadline < CURDATE()");
$stmt->execute();
$expiredCount = $stmt->rowCount();

echo date('Y-m-d H:i:s') . " - Expired {$expiredCount} jobs past deadline.\n";

// Log activity & invalidate job/page caches
if ($expiredCount > 0) {
    $db->prepare("INSERT INTO activity_log (user_id, action, description, created_at) VALUES (NULL, 'jobs_auto_expired', :desc, NOW())")
       ->execute(['desc' => "Auto-expired {$expiredCount} jobs past deadline"]);
    foreach ([__DIR__ . '/app/Core/Cache.php', __DIR__ . '/app/Core/PageCache.php', __DIR__ . '/app/Core/CacheInvalidator.php'] as $cacheCoreFile) {
        if (file_exists($cacheCoreFile)) {
            require_once $cacheCoreFile;
        }
    }
    if (class_exists('CacheInvalidator')) {
        CacheInvalidator::onJobMutated();
    }
}

// Auto-expire recruiter subscriptions past ends_at
if (class_exists('RecruiterSubscriptionService') || file_exists(__DIR__ . '/app/Services/RecruiterSubscriptionService.php')) {
    require_once __DIR__ . '/app/Services/RecruiterSubscriptionService.php';
    $expiredSubs = RecruiterSubscriptionService::syncAllExpiredSubscriptions();
    if ($expiredSubs > 0) {
        echo date('Y-m-d H:i:s') . " - Expired {$expiredSubs} recruiter subscription(s) past ends_at.\n";
        $db->prepare("INSERT INTO activity_log (user_id, action, description, created_at) VALUES (NULL, 'subscriptions_auto_expired', :desc, NOW())")
           ->execute(['desc' => "Auto-expired {$expiredSubs} subscriptions past ends_at"]);
    }
}

// Complete expired promotions, activate scheduled ads, and free ad slots
if (class_exists('AdMarketplaceService') || file_exists(__DIR__ . '/app/Services/AdMarketplaceService.php')) {
    require_once __DIR__ . '/app/Services/AdMarketplaceService.php';

    $cleanedHolds = AdMarketplaceService::cleanupExpiredHolds();
    if ($cleanedHolds > 0) {
        echo date('Y-m-d H:i:s') . " - Cleaned up {$cleanedHolds} expired advertising reservation hold(s).\n";
    }

    $activated = AdMarketplaceService::activateScheduledCampaigns();
    if ($activated > 0) {
        echo date('Y-m-d H:i:s') . " - Activated {$activated} scheduled advertising campaign(s).\n";
    }

    $expiredCampaigns = AdMarketplaceService::completeExpiredCampaigns();
    echo date('Y-m-d H:i:s') . " - Completed {$expiredCampaigns} expired ad campaigns and freed slot inventory.\n";
}

if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
    require_once __DIR__ . '/app/Core/CronHeartbeat.php';
    CronHeartbeat::record('expire_jobs', 'ok');
}

if (isset($lockFile) && is_resource($lockFile)) {
    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
