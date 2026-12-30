<?php
/**
 * NexHire - Idempotent Audit Remediation Migration (2026-11-29)
 * 1. Purge broken non-bcrypt dummy test accounts and XSS ad/test booking artifacts.
 * 2. Clean up fake/test SEO integration entries and demo example.com announcement link.
 * 3. Expire overdue active jobs and synchronize jobs.applications_count.
 * 4. Add UNIQUE (company_id, user_id) constraint on company_reviews idempotently.
 */

$__runAuditRem = static function (PDO $db): void {
    $hasTable = static function (PDO $pdo, string $table): bool {
        try {
            $st = $pdo->prepare("SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1");
            $st->execute([$table]);
            return (bool)$st->fetchColumn();
        } catch (Throwable $_e) {
            return false;
        }
    };

    $report = [];

    try {
        $db->beginTransaction();

        // 1. Delete invalid/non-bcrypt dummy test user accounts (only example.com test rows)
        if ($hasTable($db, 'users')) {
            $delUsers = $db->prepare("
                DELETE FROM users
                WHERE email LIKE '%@example.com'
                  AND (CHAR_LENGTH(password_hash) < 50 OR password_hash NOT LIKE '\$2%')
            ");
            $delUsers->execute();
            $report['deleted_dummy_users'] = $delUsers->rowCount();
        }

        // 2. Delete XSS test rows in ads & AD_TEST_* rows in ad_bookings
        if ($hasTable($db, 'ads')) {
            $delAds = $db->prepare("
                DELETE FROM ads
                WHERE title LIKE '%alert(\"XSS\")%'
                   OR title LIKE '%<script%'
                   OR link_url = 'https://sponsor.example.com/promo'
            ");
            $delAds->execute();
            $report['deleted_xss_ads'] = $delAds->rowCount();
        }

        if ($hasTable($db, 'ad_bookings')) {
            $delTestBookings = $db->prepare("DELETE FROM ad_bookings WHERE booking_reference LIKE 'AD_TEST_%'");
            $delTestBookings->execute();
            $report['deleted_test_ad_bookings'] = $delTestBookings->rowCount();
        }

        // 3. Clean up test GSC credentials and false-positive Clarity connected flag
        if ($hasTable($db, 'seo_integrations')) {
            $gscStmt = $db->prepare("
                UPDATE seo_integrations
                SET is_connected = 0,
                    credentials_json = JSON_OBJECT('api_key', '', 'site_url', '', 'verification_tag', '')
                WHERE provider = 'google_search_console'
                  AND (credentials_json LIKE '%test-key-12345%' OR credentials_json LIKE '%google-test-tag-999%')
            ");
            $gscStmt->execute();
            $report['cleaned_gsc_test_creds'] = $gscStmt->rowCount();

            $clarityStmt = $db->prepare("
                UPDATE seo_integrations
                SET is_connected = 0
                WHERE provider = 'microsoft_clarity'
                  AND is_connected = 1
                  AND (credentials_json IS NULL OR credentials_json = '' OR JSON_UNQUOTE(JSON_EXTRACT(credentials_json, '$.api_key')) = '' OR JSON_EXTRACT(credentials_json, '$.api_key') IS NULL)
            ");
            $clarityStmt->execute();
            $report['fixed_clarity_connected_flag'] = $clarityStmt->rowCount();
        }

        // 4. Disable fake example.com header announcement bar if still pointing to example.com
        if ($hasTable($db, 'site_settings')) {
            $annStmt = $db->prepare("
                UPDATE site_settings
                SET setting_value = '0'
                WHERE setting_key = 'header_announcement_enabled'
                  AND EXISTS (
                      SELECT 1 FROM (
                          SELECT setting_value FROM site_settings WHERE setting_key = 'header_announcement_link'
                      ) sub WHERE sub.setting_value LIKE '%example.com%'
                  )
            ");
            $annStmt->execute();
            $report['disabled_example_announcement'] = $annStmt->rowCount();

            $annLinkStmt = $db->prepare("
                UPDATE site_settings
                SET setting_value = '/jobs'
                WHERE setting_key = 'header_announcement_link'
                  AND setting_value LIKE '%example.com%'
            ");
            $annLinkStmt->execute();
            $report['reset_example_announcement_link'] = $annLinkStmt->rowCount();
        }

        // 5. Mark expired active jobs as 'expired'
        if ($hasTable($db, 'jobs')) {
            $expJobs = $db->prepare("
                UPDATE jobs
                SET status = 'expired', updated_at = NOW()
                WHERE status = 'active'
                  AND deadline IS NOT NULL
                  AND deadline < CURDATE()
            ");
            $expJobs->execute();
            $report['expired_overdue_jobs'] = $expJobs->rowCount();

            // 6. Synchronize mismatched jobs.applications_count
            if ($hasTable($db, 'job_applications')) {
                $syncApps = $db->prepare("
                    UPDATE jobs j
                    LEFT JOIN (
                        SELECT job_id, COUNT(*) AS cnt
                        FROM job_applications
                        GROUP BY job_id
                    ) a ON j.id = a.job_id
                    SET j.applications_count = COALESCE(a.cnt, 0)
                    WHERE j.applications_count != COALESCE(a.cnt, 0)
                ");
                $syncApps->execute();
                $report['synced_job_application_counts'] = $syncApps->rowCount();
            }
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }

    // 7. Add UNIQUE KEY uq_company_reviews_company_user on company_reviews (idempotent DDL)
    if ($hasTable($db, 'company_reviews')) {
        $idxStmt = $db->query("SHOW INDEX FROM company_reviews WHERE Key_name = 'uq_company_reviews_company_user'");
        $hasIdx = (bool)$idxStmt->fetch();
        if (!$hasIdx) {
            $db->exec("
                DELETE cr1 FROM company_reviews cr1
                INNER JOIN company_reviews cr2
                  ON cr1.company_id = cr2.company_id
                 AND cr1.user_id = cr2.user_id
                 AND cr1.id < cr2.id
            ");
            $db->exec("ALTER TABLE company_reviews ADD UNIQUE KEY uq_company_reviews_company_user (company_id, user_id)");
            $report['added_company_reviews_unique_idx'] = 1;
        } else {
            $report['added_company_reviews_unique_idx'] = 0;
        }
    }

    // Invalidate settings/stats cache if available
    $cacheHelper = dirname(__DIR__, 2) . '/app/Core/Cache.php';
    if (file_exists($cacheHelper)) {
        require_once $cacheHelper;
        Cache::forget('site_settings_all');
        Cache::forget('portal_live_stats');
        Cache::forget('homepage_stats_summary');
    }

    if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
        echo json_encode($report, JSON_PRETTY_PRINT) . "\n";
    }
};

if (PHP_SAPI === 'cli' && realpath((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === __FILE__) {
    if (!function_exists('getDB')) {
        $dbConfig = file_exists(__DIR__ . '/../../app/Config/database.php')
            ? __DIR__ . '/../../app/Config/database.php'
            : __DIR__ . '/app/Config/database.php';
        if (!file_exists($dbConfig)) {
            fwrite(STDERR, "Database config not found.\n");
            exit(1);
        }
        require_once $dbConfig;
    }
    $__runAuditRem(getDB());
    return;
}

return $__runAuditRem;
