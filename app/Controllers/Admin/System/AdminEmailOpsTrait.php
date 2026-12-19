<?php
/**
 * Trait AdminEmailOpsTrait
 * Email queue, templates, campaigns, and automation funnels.
 */
trait AdminEmailOpsTrait {

    public function emailQueue(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        $db = getDB();
        
        // Detailed statistical counters
        $stats = Mailer::getQueueStats();
        $stats['contacts'] = (int) $db->query("SELECT COUNT(*) FROM users WHERE status = 'active'")->fetchColumn();
        $stats['campaigns'] = (int) $db->query("SELECT COUNT(*) FROM email_campaigns")->fetchColumn();
        $stats['emails_sent'] = (int) $db->query("SELECT COUNT(*) FROM email_queue WHERE status = 'sent'")->fetchColumn();
        $stats['tags'] = (int) $db->query("SELECT COUNT(DISTINCT role) FROM users")->fetchColumn();
        $stats['templates'] = (int) $db->query("SELECT COUNT(*) FROM email_templates")->fetchColumn();
        $stats['automations'] = (int) $db->query("SELECT COUNT(*) FROM automation_funnels WHERE is_active = 1")->fetchColumn();

        $recent = $db->query("SELECT id, to_email, to_name, subject, template_key, priority, status, attempts, max_attempts, error_message, sent_at, created_at FROM email_queue ORDER BY id DESC LIMIT 50")->fetchAll();
        $templates = $db->query("SELECT id, template_key, slug, name, subject, body, variables, is_active, updated_at FROM email_templates ORDER BY name ASC")->fetchAll();
        $campaigns = $db->query("SELECT id, title, subject, status, target_role, scheduled_at, sent_at, recipients_count, open_rate, created_at FROM email_campaigns ORDER BY created_at DESC")->fetchAll();
        $automations = $db->query("SELECT id, title, trigger_event, status, is_active, created_at, updated_at FROM automation_funnels ORDER BY id DESC")->fetchAll();

        // Real 7-day delivery metrics from email_queue (zero hardcoded chart points)
        $chartLabels = [];
        $chartSent = [];
        $chartFailed = [];
        $dailyRows = $db->query("
            SELECT DATE(created_at) AS d,
                   SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) AS sent_cnt,
                   SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) AS fail_cnt
            FROM email_queue
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            GROUP BY DATE(created_at)
        ")->fetchAll(PDO::FETCH_ASSOC);
        $byDay = [];
        foreach ($dailyRows as $dr) {
            $byDay[$dr['d']] = $dr;
        }
        for ($i = 6; $i >= 0; $i--) {
            $dateStr = date('Y-m-d', strtotime("-{$i} days"));
            $chartLabels[] = date('M j', strtotime($dateStr));
            $chartSent[]   = (int)($byDay[$dateStr]['sent_cnt'] ?? 0);
            $chartFailed[] = (int)($byDay[$dateStr]['fail_cnt'] ?? 0);
        }
        
        $this->view('admin.email-queue', [
            'pageTitle'   => 'Email Campaign & Automation Suite', 
            'stats'       => $stats, 
            'recent'      => $recent, 
            'templates'   => $templates,
            'campaigns'   => $campaigns,
            'automations' => $automations,
            'chartData'   => [
                'labels' => $chartLabels,
                'sent'   => $chartSent,
                'failed' => $chartFailed,
            ],
            'extraCss'            => ['admin-email-queue.css'],
            'extraJs'             => ['modules/admin-email-queue.js'],
            'disableLocationJs'   => true,
            'disableLazyloadJs'   => true,
            'disableModernSelect' => true,
        ], 'dashboard');
    }

    public function processEmailQueue(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $res = Mailer::processQueue(25);
        $sent = (int)($res['sent'] ?? 0);
        $failed = (int)($res['failed'] ?? 0);
        if (!Mailer::isSmtpConfigured() && $sent === 0) {
            $this->flash('warning', 'SMTP is currently not configured or disabled (' . Mailer::getLastError() . '). Processed queue: ' . $failed . ' marked failed.');
        } else {
            $this->flash($failed > 0 && $sent === 0 ? 'error' : 'success', "Queue processed: {$sent} sent, {$failed} failed.");
        }
        $this->redirect(url('/admin/email-queue?tab=queue'));
    }

    /**
     * Retry one or all failed emails by resetting them back to queued state (skipping suppressed addresses).
     */
    public function retryFailedEmails(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $emailId = (int)$this->input('email_id', 0);
        try {
            if ($emailId > 0) {
                $stmtRow = $db->prepare("SELECT id, to_email FROM email_queue WHERE id = ? LIMIT 1");
                $stmtRow->execute([$emailId]);
                $row = $stmtRow->fetch(\PDO::FETCH_ASSOC);
                if (!$row) {
                    $this->flash('error', 'Email record not found.');
                } elseif (Mailer::isEmailSuppressed((string)$row['to_email'], $db)) {
                    $this->flash('warning', 'Cannot retry: recipient address is suppressed due to bounce/spam complaint.');
                } else {
                    $db->prepare("UPDATE email_queue SET status = 'queued', attempts = 0, error_message = NULL, updated_at = NOW() WHERE id = ?")
                       ->execute([$emailId]);
                    $this->flash('success', "Email #{$emailId} re-queued for delivery.");
                }
            } else {
                $suppressedEmails = [];
                try {
                    if ($db->query("SHOW TABLES LIKE 'email_suppressions'")->fetchColumn()) {
                        $suppressedEmails = $db->query("SELECT DISTINCT LOWER(email) FROM email_suppressions")->fetchAll(\PDO::FETCH_COLUMN) ?: [];
                    }
                } catch (\Throwable $ignore) {
                    \App\Core\ErrorHandler::logWarningThrowable($ignore, 'AdminEmailOpsTrait email_suppressions lookup failed');
                }

                if (!empty($suppressedEmails)) {
                    $ph = implode(',', array_fill(0, count($suppressedEmails), '?'));
                    $stmtUpd = $db->prepare("UPDATE email_queue SET status = 'queued', attempts = 0, error_message = NULL, updated_at = NOW() WHERE status = 'failed' AND LOWER(to_email) NOT IN ({$ph})");
                    $stmtUpd->execute($suppressedEmails);
                    $count = $stmtUpd->rowCount();
                } else {
                    $count = (int)$db->exec("UPDATE email_queue SET status = 'queued', attempts = 0, error_message = NULL, updated_at = NOW() WHERE status = 'failed'");
                }
                logActivity('email_queue_retry_failed', "Re-queued {$count} failed email(s)");
                $this->flash($count > 0 ? 'success' : 'info', "{$count} failed email(s) re-queued (suppressed bounce/complaint recipients skipped).");
            }
        } catch (\Throwable $e) {
            error_log('AdminEmailOpsTrait::retryFailedEmails failed: ' . $e->getMessage());
            $this->flash('error', 'Failed to retry emails: ' . $e->getMessage());
        }
        $this->redirect(url('/admin/email-queue?tab=queue'));
    }

    public function addEmailTemplate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $name = trim($this->input('name', ''));
        $subject = trim($this->input('subject', ''));
        $body = trim($this->input('body', ''));
        $isActive = (int)$this->input('is_active', 1);
        
        if (!$name || !$subject || !$body) {
            $this->flash('error', 'Please fill in all template fields.');
            $this->redirect(url('/admin/email-queue?tab=templates'));
            return;
        }
        
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name)));
        $templateKey = str_replace('-', '_', $slug);
        
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO email_templates (template_key, slug, name, subject, body, is_active) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$templateKey, $slug, $name, $subject, $body, $isActive]);
        
        $this->flash('success', 'Template created successfully!');
        $this->redirect(url('/admin/email-queue?tab=templates'));
    }

    public function updateEmailTemplate(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $key = trim($this->input('template_key', ''));
        $params = [
            'name' => $this->input('name'),
            'sub' => $this->input('subject'),
            'body' => $this->input('body'),
            'active' => $this->input('is_active', 1),
            'id' => (int)$id
        ];
        if (!empty($key)) {
            $sql = "UPDATE email_templates SET name = :name, template_key = :key, subject = :sub, body = :body, is_active = :active WHERE id = :id";
            $params['key'] = $key;
        } else {
            $sql = "UPDATE email_templates SET name = :name, subject = :sub, body = :body, is_active = :active WHERE id = :id";
        }
        getDB()->prepare($sql)->execute($params);
        $this->flash('success', 'Template updated successfully!'); 
        $this->redirect(url('/admin/email-queue?tab=templates'));
    }

    public function deleteEmailTemplate(string $id): void {
        $this->requireRole(ROLE_ADMIN); if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM email_templates WHERE id = :id")->execute(['id' => (int)$id]);
        $this->flash('success', 'Template deleted.');
        $this->redirect(url('/admin/email-queue?tab=templates'));
    }

    public function sendTestEmailTemplate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $toEmail = trim($this->input('test_email', ''));
        $subject = trim($this->input('subject', 'Test Email Preview'));
        $body = trim($this->input('body', ''));
        
        if (!$toEmail || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', 'Please provide a valid recipient email address.');
            $this->redirect(url('/admin/email-queue?tab=templates'));
            return;
        }
        
        $previewSiteName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $previewCurSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        $previewCurCode = function_exists('currencyCode') ? currencyCode() : 'INR';
        $previewSalLabel = ($previewCurCode === 'INR')
            ? (e($previewCurSym) . '18 - ' . e($previewCurSym) . '24 LPA')
            : (e($previewCurSym) . '90K - ' . e($previewCurSym) . '120K / yr');
        $sampleVars = [
            'name' => 'Administrator',
            'user_name' => 'Administrator',
            'email' => $toEmail,
            'otp' => '749204',
            'expiry' => '15',
            'job_title' => 'Senior Full Stack Architect',
            'company' => $previewSiteName . ' Enterprise',
            'company_name' => $previewSiteName . ' Enterprise',
            'status' => 'Interview Scheduled',
            'date' => date('D, d M Y', strtotime('+2 days')),
            'time' => '02:30 PM IST',
            'type' => 'Google Meet Video Call',
            'site_name' => $previewSiteName,
            'site_url' => defined('BASE_URL') ? (string)BASE_URL : 'http://localhost:8000',
            'action_url' => (defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : 'http://localhost:8000') . '/dashboard',
            'applicant_name' => 'Alex Rivera',
            'applicant_url' => (defined('BASE_URL') ? rtrim((string)BASE_URL, '/') : 'http://localhost:8000') . '/recruiter/applicants',
            'recruiter_name' => 'Sarah Jenkins',
            'seeker_name' => 'Alex Rivera',
            'alert_keywords' => 'Software Architect, PHP, Cloud',
            'currency_symbol' => $previewCurSym,
            'currency_code' => $previewCurCode,
            'reward_amount' => '100.00',
            'new_balance' => '250.00',
            'job_cards' => '<div style="border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; margin: 10px 0;"><h4 style="margin: 0 0 4px 0; color: #1a1a24;">Senior Full Stack Architect</h4><p style="margin: 0; font-size: 13px; color: #64748b;">' . e($previewSiteName) . ' Enterprise · Remote · ' . $previewSalLabel . '</p></div>'
        ];
        
        foreach ($sampleVars as $k => $v) {
            $subject = str_replace('{{' . $k . '}}', $v, $subject);
            $body = str_replace('{{' . $k . '}}', $v, $body);
        }
        
        Mailer::queue($toEmail, 'Test Admin', '[TEST] ' . $subject, $body, 1);
        $this->flash('success', "Test email queued for {$toEmail}! Check Queue Logs tab.");
        $this->redirect(url('/admin/email-queue?tab=templates'));
    }

    public function addEmailCampaign(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $title = trim($this->input('title', ''));
        $subject = trim($this->input('subject', ''));
        $body = trim($this->input('body', ''));
        $targetRole = $this->input('target_role', 'all');
        $scheduleType = $this->input('schedule_type', 'now');
        $scheduledAt = $this->input('scheduled_at', '');

        if (!$title || !$subject || !$body) {
            $this->flash('error', 'Please fill in all campaign fields.');
            $this->redirect(url('/admin/email-queue?tab=campaigns'));
            return;
        }

        $db = getDB();
        
        if ($scheduleType === 'later' && !empty($scheduledAt)) {
            // Schedule for future
            $stmt = $db->prepare("INSERT INTO email_campaigns (title, subject, body, status, target_role, scheduled_at) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$title, $subject, $body, 'scheduled', $targetRole, $scheduledAt]);
            $this->flash('success', 'Campaign scheduled successfully for ' . $scheduledAt);
        } else {
            // Send immediately (Live compile to queue)
            // Query matching users
            if ($targetRole === 'all') {
                $userStmt = $db->prepare("SELECT email, full_name FROM users WHERE status = 'active'");
                $userStmt->execute();
            } else {
                $userStmt = $db->prepare("SELECT email, full_name FROM users WHERE role = ? AND status = 'active'");
                $userStmt->execute([$targetRole]);
            }
            $users = $userStmt->fetchAll();
            
            $recipientsCount = count($users);
            
            // Queue emails
            foreach ($users as $user) {
                Mailer::queue($user['email'], $user['full_name'], $subject, $body, 3);
            }
            
            $stmt = $db->prepare("INSERT INTO email_campaigns (title, subject, body, status, target_role, sent_at, recipients_count) VALUES (?, ?, ?, ?, ?, NOW(), ?)");
            $stmt->execute([$title, $subject, $body, 'sent', $targetRole, $recipientsCount]);
            
            $this->flash('success', 'Campaign launched successfully! Queued ' . $recipientsCount . ' emails.');
        }

        $this->redirect(url('/admin/email-queue?tab=campaigns'));
    }

    public function deleteEmailCampaign(string $id): void {
        $this->requireRole(ROLE_ADMIN); if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM email_campaigns WHERE id = :id")->execute(['id' => (int)$id]);
        $this->flash('success', 'Campaign deleted.');
        $this->redirect(url('/admin/email-queue?tab=campaigns'));
    }

    public function toggleCampaignStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT status FROM email_campaigns WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $row = $stmt->fetch();
        if ($row) {
            $newStatus = ($row['status'] === 'draft') ? 'scheduled' : 'draft';
            $db->prepare("UPDATE email_campaigns SET status = ? WHERE id = ?")->execute([$newStatus, (int)$id]);
            $this->flash('success', 'Campaign status updated.');
        }
        $this->redirect(url('/admin/email-queue?tab=campaigns'));
    }

    public function addAutomationFunnel(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $title = trim($this->input('title', ''));
        $triggerEvent = trim($this->input('trigger_event', 'List Applied'));
        $status = $this->input('status', 'draft');
        $isActive = ($status === 'published') ? 1 : 0;

        if (!$title) {
            $this->flash('error', 'Automation Title is required.');
            $this->redirect(url('/admin/email-queue?tab=automations'));
            return;
        }

        $db = getDB();
        $stmt = $db->prepare("INSERT INTO automation_funnels (title, trigger_event, status, is_active) VALUES (?, ?, ?, ?)");
        $stmt->execute([$title, $triggerEvent, $status, $isActive]);
        
        $this->flash('success', 'Automation Funnel created successfully.');
        $this->redirect(url('/admin/email-queue?tab=automations'));
    }

    public function toggleAutomationStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT is_active FROM automation_funnels WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $row = $stmt->fetch();
        if ($row) {
            $newActive = ($row['is_active'] == 1) ? 0 : 1;
            $newStatus = ($newActive == 1) ? 'published' : 'draft';
            $db->prepare("UPDATE automation_funnels SET is_active = ?, status = ? WHERE id = ?")->execute([$newActive, $newStatus, (int)$id]);
            $this->flash('success', 'Automation status updated.');
        }
        $this->redirect(url('/admin/email-queue?tab=automations'));
    }

    public function deleteAutomationFunnel(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM automation_funnels WHERE id = :id")->execute(['id' => (int)$id]);
        $this->flash('success', 'Automation deleted.');
        $this->redirect(url('/admin/email-queue?tab=automations'));
    }

}
