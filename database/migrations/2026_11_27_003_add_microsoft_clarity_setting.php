<?php
/**
 * Migration: 2026_11_27_003_add_microsoft_clarity_setting
 * 
 * Adds Microsoft Clarity tracking & behavioral analytics support:
 * 1. Inserts `clarity_project_id` and `seo_clarity_project_id` into `site_settings`.
 * 2. Seeds initial integration record for `microsoft_clarity` in `seo_integrations` if present.
 */

return [
    'up' => function(PDO $db) {
        $stmt = $db->prepare("
            INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
            VALUES (?, '', 'seo', 'text', ?, NOW())
            ON DUPLICATE KEY UPDATE updated_at = NOW()
        ");

        $stmt->execute([
            'clarity_project_id',
            'Microsoft Clarity Project ID for heatmaps, scroll depth, and user session recordings'
        ]);

        $stmt->execute([
            'seo_clarity_project_id',
            'Microsoft Clarity Project ID alias'
        ]);

        // If seo_integrations table exists, seed initial record
        try {
            $check = $db->query("SHOW TABLES LIKE 'seo_integrations'")->fetch();
            if ($check) {
                $integStmt = $db->prepare("
                    INSERT INTO seo_integrations (provider, credentials_json, is_connected, updated_at)
                    VALUES ('microsoft_clarity', '{\"api_key\":\"\",\"site_url\":\"\",\"verification_tag\":\"\"}', 0, NOW())
                    ON DUPLICATE KEY UPDATE updated_at = NOW()
                ");
                $integStmt->execute();
            }
        } catch (\Throwable $e) {
            error_log("Note on seo_integrations seed: " . $e->getMessage());
        }
    },

    'down' => function(PDO $db) {
        $db->exec("DELETE FROM site_settings WHERE setting_key IN ('clarity_project_id', 'seo_clarity_project_id')");
        try {
            $db->exec("DELETE FROM seo_integrations WHERE provider = 'microsoft_clarity'");
        } catch (\Throwable $e) {
            error_log('[migration 2026_11_27_003] Rollback note on seo_integrations: ' . $e->getMessage());
        }
    }
];
