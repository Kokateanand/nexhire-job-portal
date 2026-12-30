<?php
/**
 * NexHire — Cron: Process email queue & send job alerts
 * Run via: php cron_send_emails.php
 * Schedule: Every 15 minutes via Task Scheduler or crontab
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
$lockFile = fopen($lockDir . '/cron_send_emails.lock', 'c+');
if (!$lockFile || !flock($lockFile, LOCK_EX | LOCK_NB)) {
    exit(date('Y-m-d H:i:s') . " - Another instance of cron_send_emails is already running. Exiting cleanly.\n");
}

require_once __DIR__ . '/app/Config/database.php';
require_once __DIR__ . '/app/Core/Mailer.php';

// Load helpers, models & matching services
require_once __DIR__ . '/app/Config/constants.php';
require_once __DIR__ . '/app/Core/helpers.php';
if (file_exists(__DIR__ . '/app/Core/Model.php')) {
    require_once __DIR__ . '/app/Core/Model.php';
}
if (file_exists(__DIR__ . '/app/Models/Notification.php')) {
    require_once __DIR__ . '/app/Models/Notification.php';
}
if (file_exists(__DIR__ . '/app/Services/SeekerPreferenceService.php')) {
    require_once __DIR__ . '/app/Services/SeekerPreferenceService.php';
}

$db = getDB();

echo date('Y-m-d H:i:s') . " === Email Cron Started ===\n";

// ── Step 1: Generate job alert emails ──
$alerts = $db->query("SELECT ja.*, u.email, u.full_name, cat.name as cat_name,
                             st.name as state_name, dst.name as district_name,
                             jp.city as jp_city, jp.district as jp_district, jp.district_id as jp_district_id,
                             jp.state as jp_state, jp.state_id as jp_state_id, jp.country as jp_country,
                             jp.total_experience_years, jp.preferred_work_type, jp.work_mode_preference,
                             jp.preferred_job_type, jp.notification_preferences,
                             (SELECT COUNT(*) FROM jobseeker_experience je WHERE je.profile_id = jp.id) as exp_records
                       FROM job_alerts ja 
                       JOIN users u ON ja.user_id = u.id AND u.status = 'active'
                       LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id
                       LEFT JOIN job_categories cat ON ja.category_id = cat.id
                       LEFT JOIN states st ON ja.state_id = st.id
                       LEFT JOIN districts dst ON ja.district_id = dst.id
                       WHERE ja.is_active = 1 
                       AND (ja.last_sent_at IS NULL OR 
                            (ja.frequency = 'daily' AND ja.last_sent_at < DATE_SUB(NOW(), INTERVAL 1 DAY)) OR
                            (ja.frequency = 'weekly' AND ja.last_sent_at < DATE_SUB(NOW(), INTERVAL 7 DAY)))
                       ORDER BY ja.last_sent_at ASC, ja.id ASC
                       LIMIT 50")->fetchAll();

$alertsSent = 0;
$alertsFailed = 0;
$sentUserJobSignatures = [];
$notifModel = class_exists('Notification') ? new Notification() : null;
$notifCheckStmt = $db->prepare("SELECT id FROM notifications WHERE user_id = :uid AND link = :link AND type = 'job_alert' LIMIT 1");

// Reusable statement for updating last_sent_at
$updateAlertSentStmt = $db->prepare("UPDATE job_alerts SET last_sent_at = NOW() WHERE id = :id");

foreach ($alerts as $alert) {
    try {
        // Validate user email format
        $userEmail = trim((string)($alert['email'] ?? ''));
        if (empty($userEmail) || !filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
            $alertsFailed++;
            error_log(sprintf("[JobAlert Cron] Invalid email '%s' for Alert ID %d (User %d). Skipping.", $userEmail, $alert['id'], $alert['user_id']));
            continue;
        }

        $uid = (int)$alert['user_id'];
        $seekerCtx = class_exists('SeekerPreferenceService')
            ? SeekerPreferenceService::buildContextFromJoinedRow($alert, $uid)
            : null;
        if ($seekerCtx !== null && (int)($seekerCtx['notification_prefs']['email_jobs'] ?? 1) === 0) {
            continue;
        }

        // Find matching jobs published or approved since last alert (default: past 7 days, must be active and non-expired)
        $since = $alert['last_sent_at'] ?? date('Y-m-d H:i:s', strtotime('-7 days'));
        $conditions = [
            "j.status = 'active'",
            "GREATEST(COALESCE(j.approved_at, j.created_at), j.created_at) > :since",
            "(j.deadline IS NULL OR j.deadline >= CURDATE())"
        ];
        $params = ['since' => $since];
        
        if (!empty($alert['keywords'])) {
            $conditions[] = "(j.title LIKE :kw OR j.description LIKE :kw2 OR COALESCE(j.skills_required,'') LIKE :kw3)";
            $kwVal = '%' . trim($alert['keywords']) . '%';
            $params['kw'] = $kwVal;
            $params['kw2'] = $kwVal;
            $params['kw3'] = $kwVal;
        }
        if (!empty($alert['category_id'])) {
            $conditions[] = "j.category_id = :cat";
            $params['cat'] = (int)$alert['category_id'];
        }
        if (!empty($alert['job_type'])) {
            $conditions[] = "LOWER(j.job_type) = LOWER(:jt)";
            $params['jt'] = $alert['job_type'];
        }
        if (!empty($alert['work_type'])) {
            $conditions[] = "LOWER(j.work_type) = LOWER(:wt)";
            $params['wt'] = $alert['work_type'];
        }
        if (!empty($alert['salary_min'])) {
            $conditions[] = "(j.salary_max >= :sal1 OR j.salary_min >= :sal2)";
            $salVal = (float)$alert['salary_min'];
            $params['sal1'] = $salVal;
            $params['sal2'] = $salVal;
        }
        
        $where = implode(' AND ', $conditions);
        $jobsStmt = $db->prepare("SELECT j.*, c.name as company_name,
                                         st.name as loc_state, dst.name as loc_district,
                                         COALESCE(NULLIF(j.city,''), NULLIF(vl.name,''), NULLIF(tk.name,''), NULLIF(dst.name,''), st.name, j.location_text) as loc_name 
                                   FROM jobs j 
                                   LEFT JOIN companies c ON j.company_id = c.id 
                                   LEFT JOIN states st ON j.state_id = st.id
                                   LEFT JOIN districts dst ON j.district_id = dst.id
                                   LEFT JOIN talukas tk ON j.taluka_id = tk.id
                                   LEFT JOIN villages vl ON j.village_id = vl.id
                                   WHERE {$where} 
                                   ORDER BY j.created_at DESC LIMIT 60");
        $jobsStmt->execute($params);
        $candidateJobs = $jobsStmt->fetchAll();

        $matchingJobs = [];
        foreach ($candidateJobs as $candJob) {
            if (class_exists('SeekerPreferenceService')) {
                if (!SeekerPreferenceService::doesJobMatchAlertOrProfile($candJob, $alert, $seekerCtx)) {
                    continue;
                }
            }
            $matchingJobs[] = $candJob;
            if (count($matchingJobs) >= 10) {
                break;
            }
        }
        
        if (count($matchingJobs) > 0) {
            // Avoid sending duplicate job lists to the same user in a single cron run
            $jobIds = array_column($matchingJobs, 'id');
            sort($jobIds);
            $signature = $alert['user_id'] . ':' . implode(',', $jobIds);
            if (isset($sentUserJobSignatures[$signature])) {
                // Same jobs already alerted to this user in this run; advance timestamp without re-emailing
                $updateAlertSentStmt->execute(['id' => $alert['id']]);
                continue;
            }
            $sentUserJobSignatures[$signature] = true;

            // Build job cards HTML
            $jobCards = '';
            $baseUrl = defined('BASE_URL') ? rtrim(BASE_URL, '/') : 'http://localhost';
            foreach ($matchingJobs as $job) {
                $jobUrl = $baseUrl . '/jobs/' . urlencode($job['slug']);
                $salary = '';
                if (!empty($job['salary_min'])) {
                    $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                    $salary = $curSym . number_format((float)$job['salary_min']);
                    if (!empty($job['salary_max'])) $salary .= ' - ' . $curSym . number_format((float)$job['salary_max']);
                }
                $jobCards .= '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:10px 0">';
                $jobCards .= '<h3 style="margin:0 0 4px;font-size:16px;color:#1a1a2e"><a href="' . htmlspecialchars($jobUrl) . '" style="color:#6c63ff;text-decoration:none">' . htmlspecialchars($job['title']) . '</a></h3>';
                $jobCards .= '<p style="margin:0;font-size:13px;color:#666">' . htmlspecialchars($job['company_name'] ?? 'Company') . ($job['loc_name'] ? ' · ' . htmlspecialchars($job['loc_name']) : '') . '</p>';
                if ($salary) $jobCards .= '<p style="margin:4px 0 0;font-size:14px;font-weight:700;color:#00d9a5">' . $salary . '</p>';
                $jobCards .= '</div>';
            }
            
            $locLabel = !empty($alert['district_name'])
                ? $alert['district_name']
                : (!empty($seekerCtx['city']) ? $seekerCtx['city'] : (!empty($alert['state_name']) ? $alert['state_name'] : ''));
            $alertLabel = $alert['keywords'] ?: ($alert['cat_name'] ?: ($locLabel ? "Jobs in {$locLabel}" : 'Matching Jobs'));
            
            $queueId = Mailer::sendTemplate('job_alert', $userEmail, $alert['full_name'] ?? 'Job Seeker', [
                'alert_keywords' => $alertLabel,
                'job_cards' => $jobCards,
            ]);
            
            if ($queueId) {
                // Ensure bell notification exists for unnotified digest jobs
                if ($notifModel !== null) {
                    $firstJob = $matchingJobs[0];
                    $firstJobUrl = function_exists('url') ? url('/jobs/' . $firstJob['slug']) : ($baseUrl . '/jobs/' . $firstJob['slug']);
                    $notifCheckStmt->execute(['uid' => $uid, 'link' => $firstJobUrl]);
                    if (!$notifCheckStmt->fetch()) {
                        $digestCount = count($matchingJobs);
                        $nTitle = $digestCount === 1
                            ? ("🔔 Job Match: " . truncate($firstJob['title'], 45))
                            : ("🔔 {$digestCount} New Matching Jobs: {$alertLabel}");
                        $nMsg = $digestCount === 1
                            ? (($firstJob['company_name'] ?? 'Top Company') . " is hiring for \"{$firstJob['title']}\"" . (!empty($firstJob['loc_name']) ? " in {$firstJob['loc_name']}" : "") . ".")
                            : ("We found {$digestCount} new openings tailored to your preferences (" . $alertLabel . ").");
                        $nLink = $digestCount === 1 ? $firstJobUrl : (function_exists('url') ? url('/jobs') : ($baseUrl . '/jobs'));
                        $notifModel->send($uid, $nTitle, $nMsg, 'job_alert', $nLink, 'fa-briefcase');
                    }
                }

                // Update last_sent_at only on successful queueing
                $updateAlertSentStmt->execute(['id' => $alert['id']]);
                $alertsSent++;
                error_log(sprintf("[JobAlert Cron] Success: Alert ID %d queued to user %d (%s) with %d matching jobs.", $alert['id'], $alert['user_id'], $userEmail, count($matchingJobs)));
            } else {
                $alertsFailed++;
                error_log(sprintf("[JobAlert Cron] Warning: Mailer failed to queue template for Alert ID %d (User %d). last_sent_at not updated.", $alert['id'], $alert['user_id']));
            }
        }
    } catch (\Throwable $e) {
        $alertsFailed++;
        error_log(sprintf("[JobAlert Cron] Error: Alert ID %d for user %d failed: %s", $alert['id'] ?? 0, $alert['user_id'] ?? 0, $e->getMessage()));
    }
}
echo "  Job alerts generated: {$alertsSent}, failed: {$alertsFailed}\n";

// ── Step 2: Compile scheduled campaigns ──
$campaignsStmt = $db->query("SELECT * FROM email_campaigns WHERE status = 'scheduled' AND scheduled_at <= NOW()");
$campaigns = $campaignsStmt->fetchAll();
$campaignsCompiled = 0;

foreach ($campaigns as $campaign) {
    // Mark as sending to prevent double-processing
    $db->prepare("UPDATE email_campaigns SET status = 'sending' WHERE id = :id")->execute(['id' => $campaign['id']]);
    
    $recipientsCount = 0;
    $lastId = 0;
    $chunkSize = 500;
    $targetRole = $campaign['target_role'];
    $subject = str_replace(["\r", "\n"], '', $campaign['subject']);
    $rawBody = (string)$campaign['body'];
    $body = method_exists('Mailer', 'wrapBrandedHtml') ? Mailer::wrapBrandedHtml($rawBody, $subject) : $rawBody;

    while (true) {
        if ($targetRole === 'all') {
            $userStmt = $db->prepare("
                SELECT u.id, u.email, u.full_name
                FROM users u
                LEFT JOIN email_suppressions es ON LOWER(es.email) = LOWER(u.email)
                WHERE u.status = 'active' AND u.deleted_at IS NULL AND es.email IS NULL AND u.id > :last_id
                ORDER BY u.id ASC LIMIT {$chunkSize}
            ");
            $userStmt->execute(['last_id' => $lastId]);
        } else {
            $userStmt = $db->prepare("
                SELECT u.id, u.email, u.full_name
                FROM users u
                LEFT JOIN email_suppressions es ON LOWER(es.email) = LOWER(u.email)
                WHERE u.role = :role AND u.status = 'active' AND u.deleted_at IS NULL AND es.email IS NULL AND u.id > :last_id
                ORDER BY u.id ASC LIMIT {$chunkSize}
            ");
            $userStmt->execute(['role' => $targetRole, 'last_id' => $lastId]);
        }
        $users = $userStmt->fetchAll();
        if (empty($users)) {
            break;
        }

        // Multi-row batch insert into email_queue
        $placeholders = [];
        $params = [];
        foreach ($users as $u) {
            $email = str_replace(["\r", "\n"], '', $u['email']);
            $name = str_replace(["\r", "\n"], '', $u['full_name']);
            $placeholders[] = "(?, ?, ?, ?, 3)";
            $params[] = $email;
            $params[] = $name;
            $params[] = $subject;
            $params[] = $body;
            $lastId = (int)$u['id'];
        }

        if (!empty($placeholders)) {
            $sql = "INSERT INTO email_queue (to_email, to_name, subject, body_html, priority) VALUES " . implode(', ', $placeholders);
            $db->prepare($sql)->execute($params);
            $recipientsCount += count($users);
        }
    }
    
    // Mark as sent
    $db->prepare("UPDATE email_campaigns SET status = 'sent', sent_at = NOW(), recipients_count = :count WHERE id = :id")
       ->execute(['count' => $recipientsCount, 'id' => $campaign['id']]);
    
    $campaignsCompiled++;
}
echo "  Campaigns compiled: {$campaignsCompiled}\n";

// ── Step 4: Generate weekly application reports ──
$reportsStmt = $db->query("SELECT jp.*, u.email, u.full_name 
                           FROM jobseeker_profiles jp 
                           JOIN users u ON jp.user_id = u.id AND u.status = 'active' AND u.deleted_at IS NULL
                           LEFT JOIN email_suppressions es ON LOWER(es.email) = LOWER(u.email)
                           WHERE es.email IS NULL
                             AND (jp.last_report_sent_at IS NULL OR jp.last_report_sent_at < DATE_SUB(NOW(), INTERVAL 7 DAY))
                           LIMIT 30");
$reportsUsers = $reportsStmt->fetchAll();
$reportsSent = 0;

// Pre-prepare statements for report queries outside loop
$recentAppsStmt = $db->prepare("SELECT a.*, j.title as job_title, c.name as company_name 
                                 FROM job_applications a 
                                 JOIN jobs j ON a.job_id = j.id 
                                 LEFT JOIN companies c ON j.company_id = c.id 
                                 WHERE a.jobseeker_id = :uid AND a.applied_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
$pendingAppsStmt = $db->prepare("SELECT a.*, j.title as job_title, c.name as company_name 
                                 FROM job_applications a 
                                 JOIN jobs j ON a.job_id = j.id 
                                 LEFT JOIN companies c ON j.company_id = c.id 
                                 WHERE a.jobseeker_id = :uid AND a.status NOT IN ('rejected', 'withdrawn', 'offered')");
$updateProfileReportStmt = $db->prepare("UPDATE jobseeker_profiles SET last_report_sent_at = NOW() WHERE id = ?");

foreach ($reportsUsers as $seeker) {
    $notifPrefs = !empty($seeker['notification_preferences']) ? json_decode((string)$seeker['notification_preferences'], true) : [];
    if (is_array($notifPrefs) && array_key_exists('email_weekly_report', $notifPrefs) && !$notifPrefs['email_weekly_report']) {
        $updateProfileReportStmt->execute([$seeker['id']]);
        continue;
    }
    // Fetch applications in the last 7 days
    $recentAppsStmt->execute(['uid' => $seeker['user_id']]);
    $recentApps = $recentAppsStmt->fetchAll();
    
    // Fetch all pending applications for status check
    $pendingAppsStmt->execute(['uid' => $seeker['user_id']]);
    $pendingApps = $pendingAppsStmt->fetchAll();
    
    if (empty($recentApps) && empty($pendingApps)) {
        $updateProfileReportStmt->execute([$seeker['id']]);
        continue;
    }
    
    $reportHtml = '<div style="font-family:Arial,sans-serif;color:#333;max-width:600px;margin:0 auto;padding:20px;border:1px solid #e2e8f0;border-radius:12px">';
    $reportHtml .= '<h2 style="color:#6c63ff;text-align:center;margin-bottom:20px">Your Weekly Application Report</h2>';
    $reportHtml .= '<p>Hi ' . htmlspecialchars($seeker['full_name']) . ',</p>';
    $reportHtml .= '<p>Here is your weekly summary of job applications and updates from NexHire.</p>';
    
    if (!empty($recentApps)) {
        $reportHtml .= '<h3 style="color:#1a1a2e;border-bottom:1px solid #e2e8f0;padding-bottom:6px;margin-top:24px">Applications Submitted This Week (' . count($recentApps) . ')</h3>';
        foreach ($recentApps as $app) {
            $reportHtml .= '<div style="margin:10px 0;padding:10px;background:#f8fafc;border-radius:6px">';
            $reportHtml .= '<strong>' . htmlspecialchars($app['job_title']) . '</strong> · ' . htmlspecialchars($app['company_name']);
            $reportHtml .= '<br><span style="font-size:12px;color:#666">Applied on ' . date('d M Y', strtotime($app['applied_at'])) . '</span>';
            $reportHtml .= '</div>';
        }
    }
    
    if (!empty($pendingApps)) {
        $reportHtml .= '<h3 style="color:#1a1a2e;border-bottom:1px solid #e2e8f0;padding-bottom:6px;margin-top:24px">Active Applications Pipeline</h3>';
        foreach ($pendingApps as $app) {
            $statusLabel = match($app['status']) {
                'applied' => '<span style="color:#6366f1">Applied</span>',
                'under_review' => '<span style="color:#f59e0b">Under Review</span>',
                'shortlisted' => '<span style="color:#10b981;font-weight:700">Shortlisted</span>',
                'interview' => '<span style="color:#ef4444;font-weight:700">📅 Interview Scheduled</span>',
                default => htmlspecialchars($app['status'])
            };
            $reportHtml .= '<div style="margin:10px 0;font-size:14px">';
            $reportHtml .= '· <strong>' . htmlspecialchars($app['job_title']) . '</strong> at ' . htmlspecialchars($app['company_name']) . ': ' . $statusLabel;
            $reportHtml .= '</div>';
        }
    }
    
    $reportHtml .= '<h3 style="color:#1a1a2e;border-bottom:1px solid #e2e8f0;padding-bottom:6px;margin-top:28px">🤖 AI Career Insights & Tips</h3>';
    $tips = [
        "Customize your resume's experience bullets to match targeted keywords. A 90%+ match score increases callback rates by 3x.",
        "Practice mock interview questions under the 'AI Tools' tab. High score results boost confidence and readiness.",
        "Add new verification credentials and assessments to your profile to stand out to recruiters on the platform.",
        "Review missing keywords on jobs you bookmark. Fill in technical skill gaps by learning missing tools."
    ];
    $tip = $tips[array_rand($tips)];
    $reportHtml .= '<p style="background:rgba(108,99,255,0.06);padding:12px;border-left:4px solid #6c63ff;border-radius:0 8px 8px 0;font-style:italic;line-height:1.5;margin:10px 0">' . $tip . '</p>';
    $reportHtml .= '<p style="margin-top:30px;font-size:12px;color:#888;text-align:center">You are receiving this weekly report as an active jobseeker on NexHire. You can manage notification settings in your profile.</p>';
    $reportHtml .= '</div>';
    
    Mailer::queue($seeker['email'], $seeker['full_name'], 'Weekly NexHire Career & Application Report', $reportHtml, 1);
    $updateProfileReportStmt->execute([$seeker['id']]);
    $reportsSent++;
}
echo "  Weekly reports generated: {$reportsSent}\n";

// ── Step 5: Process email queue ──
$results = Mailer::processQueue(30);
echo "  Emails sent: {$results['sent']}, failed: {$results['failed']}\n";

if (file_exists(__DIR__ . '/app/Core/CronHeartbeat.php')) {
    require_once __DIR__ . '/app/Core/CronHeartbeat.php';
    CronHeartbeat::record('send_emails', 'ok', ['sent' => $results['sent'], 'failed' => $results['failed']]);
}

echo date('Y-m-d H:i:s') . " === Email Cron Done ===\n";
if (isset($lockFile) && is_resource($lockFile)) {
    flock($lockFile, LOCK_UN);
    fclose($lockFile);
}
