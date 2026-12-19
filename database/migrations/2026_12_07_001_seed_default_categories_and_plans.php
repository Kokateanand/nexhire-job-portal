<?php
/**
 * Migration: 2026_12_07_001_seed_default_categories_and_plans
 *
 * Idempotently seeds baseline job_categories and subscription_plans
 * when migrating a freshly imported schema with empty lookup tables.
 */

return [
    'up' => function (PDO $db): void {
        try {
            $catCount = (int) $db->query("SELECT COUNT(*) FROM `job_categories`")->fetchColumn();
            if ($catCount === 0) {
                $stmt = $db->prepare(
                    "INSERT IGNORE INTO `job_categories` (`name`, `slug`, `icon`, `sort_order`, `is_active`) VALUES (?, ?, ?, ?, 1)"
                );
                $defaults = [
                    ['Software Engineering', 'software-engineering', 'fa-code', 1],
                    ['Product & Design', 'product-design', 'fa-pencil-ruler', 2],
                    ['Data Science & AI', 'data-science-ai', 'fa-brain', 3],
                    ['DevOps & Cloud', 'devops-cloud', 'fa-cloud', 4],
                    ['Sales & Marketing', 'sales-marketing', 'fa-bullhorn', 5],
                ];
                foreach ($defaults as $row) {
                    $stmt->execute($row);
                }
            }
        } catch (\Throwable $e) {
            error_log('Seed categories migration note: ' . $e->getMessage());
        }

        try {
            $planCount = (int) $db->query("SELECT COUNT(*) FROM `subscription_plans`")->fetchColumn();
            if ($planCount === 0) {
                $stmt = $db->prepare(
                    "INSERT IGNORE INTO `subscription_plans`
                    (`name`, `plan_name`, `slug`, `description`, `price`, `duration_days`, `job_post_limit`, `resume_view_limit`, `featured_jobs`, `urgent_jobs`, `max_team_seats`, `features`, `is_popular`, `is_active`, `sort_order`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)"
                );
                $plans = [
                    ['Free Starter', 'Free Starter', 'free-starter', 'Basic hiring plan for startups.', 0.00, 30, 3, 25, 0, 0, 1, '["3 Job Postings","25 Candidate Views","Standard Support"]', 0, 1],
                    ['Growth Pro', 'Growth Pro', 'growth-pro', 'Full hiring toolkit with featured slots and team seats.', 2499.00, 30, 25, 500, 5, 2, 5, '["25 Job Postings","500 Resume Views","5 Featured Slots","5 Team Seats"]', 1, 2],
                    ['Enterprise Scale', 'Enterprise Scale', 'enterprise-scale', 'Unlimited hiring and priority support.', 7999.00, 90, 100, 2000, 20, 10, 15, '["100 Job Postings","2000 Resume Views","20 Featured Slots","Priority Support"]', 0, 3],
                ];
                foreach ($plans as $plan) {
                    $stmt->execute($plan);
                }
            }
        } catch (\Throwable $e) {
            error_log('Seed plans migration note: ' . $e->getMessage());
        }
    },
    'down' => '-- Non-destructive baseline lookup seed; no automatic deletion on rollback.'
];
