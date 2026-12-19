<?php
/**
 * Migration: Worst-case resilience & operational safety additions (2026-12-17)
 * 1. career_portals failure tracking & auto-pause columns (consecutive_failures, last_error, auto_paused_at)
 * 2. email_suppressions table for bounce & spam-complaint suppression
 * 3. application-confirmation email template for Seeker application confirmation
 */
return new class {
    public function up(PDO $db): void {
        // 1. Add scraper failure tracking columns to career_portals idempotently
        $hasFailCol = (bool)$db->query("SHOW COLUMNS FROM `career_portals` LIKE 'consecutive_failures'")->fetch();
        if (!$hasFailCol) {
            $db->exec("ALTER TABLE `career_portals`
                ADD COLUMN `consecutive_failures` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `is_active`,
                ADD COLUMN `last_error` VARCHAR(500) NULL DEFAULT NULL AFTER `consecutive_failures`,
                ADD COLUMN `auto_paused_at` DATETIME NULL DEFAULT NULL AFTER `last_error`");
        }

        // 2. Create email_suppressions table idempotently
        $db->exec("CREATE TABLE IF NOT EXISTS `email_suppressions` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(191) NOT NULL,
            `reason` ENUM('bounce','spam_complaint','manual') NOT NULL DEFAULT 'bounce',
            `details` VARCHAR(500) NULL DEFAULT NULL,
            `created_by` INT UNSIGNED NULL DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `uk_suppression_email` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // 3. Seed Seeker application confirmation email template idempotently
        $tplStmt = $db->prepare("SELECT id FROM email_templates WHERE slug = ? LIMIT 1");
        $tplStmt->execute(['application-confirmation']);
        if (!$tplStmt->fetchColumn()) {
            $ins = $db->prepare("
                INSERT INTO email_templates (name, slug, template_key, subject, body, variables, is_active, updated_at)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW())
            ");
            $ins->execute([
                'Application Confirmation (Seeker)',
                'application-confirmation',
                'application-confirmation',
                'Application Received: {{job_title}} at {{company_name}}',
                '<p>Hi {{applicant_name}},</p><p>Thank you for applying for <strong>{{job_title}}</strong> at <strong>{{company_name}}</strong>. Your application has been saved and shared with the hiring team.</p><p>Track your application status anytime here: <a href="{{applications_url}}">{{applications_url}}</a></p><p>Best regards,<br>{{site_name}}</p>',
                json_encode(['applicant_name', 'job_title', 'company_name', 'applications_url', 'site_name']),
            ]);
        }
    }
};
