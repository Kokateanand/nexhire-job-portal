<?php
/**
 * Trait AdminBillingTrait
 * Domain methods for AdminController
 */
trait AdminBillingTrait {

    public function reports(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('reports')) {
            return;
        }
        $db = getDB();

        $tab = (string)($this->input('tab', 'summary'));
        if (!in_array($tab, ['summary', 'users', 'jobs', 'recruiters', 'applications', 'activity', 'financial'], true)) {
            $tab = 'summary';
        }

        // Handle comprehensive platform report domains
        if ($tab !== 'financial') {
            $filters = $_GET;
            $userId = (int)(Session::get('user_id') ?? 0);
            $days = (int)($this->input('days', 30));

            $reportData = match($tab) {
                'users'        => \App\Services\ReportService::getUsersReport($filters, 'admin', $userId),
                'jobs'         => \App\Services\ReportService::getJobsReport($filters, 'admin', $userId),
                'recruiters'   => \App\Services\ReportService::getRecruitersReport($filters, 'admin', $userId),
                'applications' => \App\Services\ReportService::getApplicationsReport($filters, 'admin', $userId),
                'activity'     => \App\Services\ReportService::getActivityReport($filters, 'admin', $userId),
                default        => \App\Services\ReportService::getSummaryDashboard($days, 'admin', $userId),
            };

            // Dynamic dropdown options for report filters
            $categories = $db->query("SELECT id, name FROM job_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $recruitersList = $db->query("SELECT id, full_name, email FROM users WHERE role = 'recruiter' AND status != 'deleted' ORDER BY full_name ASC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
            $citiesList = $db->query("SELECT DISTINCT city FROM jobs WHERE city IS NOT NULL AND city != '' ORDER BY city ASC LIMIT 50")->fetchAll(PDO::FETCH_COLUMN);
            $jobsList = $db->query("SELECT id, title FROM jobs ORDER BY id DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);

            $this->view('admin.reports-hub', [
                'pageTitle'      => 'Platform Reports & Analytics Hub',
                'activeTab'      => $tab,
                'reportData'     => $reportData,
                'filters'        => $filters,
                'categories'     => $categories,
                'recruitersList' => $recruitersList,
                'citiesList'     => $citiesList,
                'jobsList'       => $jobsList,
                'days'           => $days
            ], 'dashboard');
            return;
        }
        
        // Date range and payment status filters (for financial reports)
        $dateFrom = trim((string)$this->input('date_from', ''));
        $dateTo = trim((string)$this->input('date_to', ''));
        $statusFilter = trim((string)$this->input('status', ''));

        // Normalize inverted date range
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        $payConditions = [];
        $payParams = [];
        if ($statusFilter !== '') {
            $payConditions[] = "p.status = :pay_st";
            $payParams['pay_st'] = $statusFilter;
        }
        if ($dateFrom !== '') {
            $payConditions[] = "p.created_at >= :dfrom";
            $payParams['dfrom'] = strlen($dateFrom) === 10 ? $dateFrom . ' 00:00:00' : $dateFrom;
        }
        if ($dateTo !== '') {
            $payConditions[] = "p.created_at <= :dto";
            $payParams['dto'] = strlen($dateTo) === 10 ? $dateTo . ' 23:59:59' : $dateTo;
        }

        // Monthly registration data (excluding deleted users)
        $monthly = $db->query("
            SELECT DATE_FORMAT(created_at, '%Y-%m') as month, role, COUNT(*) as cnt 
            FROM users 
            WHERE status != 'deleted' AND created_at >= DATE_SUB(NOW(), INTERVAL 12 MONTH) 
            GROUP BY month, role 
            ORDER BY month
        ")->fetchAll();

        // Financial KPI Metrics (uses idx_payments_status_amount covering index)
        if (!empty($payConditions)) {
            $revConds = $payConditions;
            $revConds[] = "p.status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')";
            $revSql = "SELECT COALESCE(SUM(p.amount), 0.00) as total FROM payments p WHERE " . implode(' AND ', $revConds);
            $revStmt = $db->prepare($revSql);
            $revStmt->execute($payParams);
            $grossRevenue = (float)($revStmt->fetchColumn() ?: 0.00);

            $refConds = $payConditions;
            $refConds[] = "p.status = 'refunded'";
            $refSql = "SELECT COALESCE(SUM(p.refunded_amount), 0.00) as total FROM payments p WHERE " . implode(' AND ', $refConds);
            $refStmt = $db->prepare($refSql);
            $refStmt->execute($payParams);
            $totalRefunds = (float)($refStmt->fetchColumn() ?: 0.00);
        } else {
            $grossRevenue = (float)($db->query("SELECT COALESCE(SUM(amount), 0.00) as total FROM payments WHERE status IN ('paid', 'success', 'refunded', 'refund_pending', 'refund_failed')")->fetchColumn() ?: 0.00);
            $totalRefunds = (float)($db->query("SELECT COALESCE(SUM(refunded_amount), 0.00) as total FROM payments WHERE status = 'refunded'")->fetchColumn() ?: 0.00);
        }
        $netProfit = max(0.00, $grossRevenue - $totalRefunds);

        // Transaction History — paginated
        $txnPage = max(1, (int)($this->input('txn_page', 1)));
        $txnPerPage = min(100, max(1, (int)($this->input('txn_per_page', 25))));
        $txnOffset = ($txnPage - 1) * $txnPerPage;

        $txnWhere = !empty($payConditions) ? 'WHERE ' . implode(' AND ', $payConditions) : '';
        $txnCntStmt = $db->prepare("SELECT COUNT(*) FROM payments p {$txnWhere}");
        $txnCntStmt->execute($payParams);
        $txnTotal = (int) $txnCntStmt->fetchColumn();
        $txnTotalPages = max(1, (int) ceil($txnTotal / $txnPerPage));

        $txnStmt = $db->prepare("
            SELECT p.*, u.full_name, u.email 
            FROM payments p 
            LEFT JOIN users u ON p.user_id = u.id 
            {$txnWhere}
            ORDER BY p.created_at DESC 
            LIMIT :lim OFFSET :off
        ");
        foreach ($payParams as $k => $v) {
            $txnStmt->bindValue(':' . $k, $v);
        }
        $txnStmt->bindValue(':lim', $txnPerPage, PDO::PARAM_INT);
        $txnStmt->bindValue(':off', $txnOffset, PDO::PARAM_INT);
        $txnStmt->execute();
        $transactions = $txnStmt->fetchAll();

        // Job alert statistics
        $alertsSentCount = (int) $db->query(
            "SELECT COUNT(*) FROM email_queue WHERE template_key = 'job_alert' OR subject LIKE 'Job Alert%'"
        )->fetchColumn();
        $activeAlertsCount = (int) $db->query("SELECT COUNT(DISTINCT user_id) FROM job_alerts WHERE is_active = 1")->fetchColumn();
        $unsubscribedAlertsCount = (int) $db->query("SELECT COUNT(DISTINCT user_id) FROM job_alerts WHERE is_active = 0")->fetchColumn();
        
        $categorySubscribers = $db->query("SELECT cat.name as category_name, COUNT(ja.id) as cnt 
                                            FROM job_alerts ja 
                                            JOIN job_categories cat ON ja.category_id = cat.id 
                                            WHERE ja.is_active = 1 
                                            GROUP BY ja.category_id 
                                            ORDER BY cnt DESC")->fetchAll();

        // Totals aligned with active non-deleted records (A15-BUG-04, A15-BUG-05)
        $totalUsers = (int) $db->query("SELECT COUNT(*) FROM users WHERE status != 'deleted' AND deleted_at IS NULL")->fetchColumn();
        $activeJobs = (int) $db->query("SELECT COUNT(*) FROM jobs WHERE status = 'active' AND deleted_at IS NULL")->fetchColumn();
        $totalApplications = (int) $db->query("SELECT COUNT(*) FROM job_applications WHERE deleted_at IS NULL")->fetchColumn();
        $topCategories = $db->query("SELECT jc.name, COUNT(j.id) as jobs_count FROM job_categories jc LEFT JOIN jobs j ON jc.id = j.category_id AND j.status = 'active' AND j.deleted_at IS NULL GROUP BY jc.id ORDER BY jobs_count DESC LIMIT 5")->fetchAll();

        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $attentionPaymentsCount = \App\Services\PaymentReconciliationService::countPaymentsNeedingAttention($db);

        $growthChart = \App\Services\AdminReportService::prepareGrowthChartData($monthly);
        $enrichedCategories = \App\Services\AdminReportService::prepareCategorySubscribers($categorySubscribers);

        $this->view('admin.reports', [
            'pageTitle' => 'Reports & Analytics',
            'monthlyData' => $monthly,
            'growthChart' => $growthChart,
            'grossRevenue' => $grossRevenue,
            'totalRefunds' => $totalRefunds,
            'netProfit' => $netProfit,
            'transactions' => $transactions,
            'txnPage' => $txnPage,
            'txnTotalPages' => $txnTotalPages,
            'txnTotal' => $txnTotal,
            'alertsSentCount' => $alertsSentCount,
            'activeAlertsCount' => $activeAlertsCount,
            'unsubscribedAlertsCount' => $unsubscribedAlertsCount,
            'categorySubscribers' => $enrichedCategories,
            'totalUsers' => $totalUsers,
            'activeJobs' => $activeJobs,
            'totalApplications' => $totalApplications,
            'topCategories' => $topCategories,
            'attentionPaymentsCount' => $attentionPaymentsCount,
            'filters' => [
                'date_from' => $dateFrom,
                'date_to'   => $dateTo,
                'status'    => $statusFilter,
            ]
        ], 'dashboard');
    }

    public function refundPayment(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('refunds') && !AdminScopeService::assertModuleAccess('billing')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $paymentId = (int)$id;
        $redirectTo = $this->input('redirect_to', '') === 'subscriptions' ? '/admin/subscriptions' : '/admin/payments/attention';
        if ($this->input('redirect_to', '') === '' || $this->input('redirect_to', '') === 'reports') {
            $redirectTo = '/admin/reports';
        }
        $reason = trim((string)$this->input('reason', 'Administrative refund'));
        if ($reason === '') {
            $reason = 'Administrative refund';
        }

        require_once ROOT_PATH . '/app/Services/PaymentService.php';
        $ps = new PaymentService($db);
        $opts = [
            'simulate_gateway_failure' => $this->input('simulate_gateway_failure') === '1',
            'simulate_gateway_timeout' => $this->input('simulate_gateway_timeout') === '1',
            'simulate_live_gateway'    => $this->input('simulate_live_gateway') === '1',
            'verify_gateway_capture'   => !defined('IN_UNIT_TEST') || $this->input('verify_gateway_capture') === '1',
        ];
        $res = $ps->refundPayment($paymentId, (int)Session::userId(), $reason, $opts);
        if (!empty($res['success'])) {
            $this->flash('success', $res['message'] ?? 'Payment successfully refunded and subscription cancelled.');
        } else {
            $this->flash('error', $res['error'] ?? 'Refund failed.');
        }

        $this->redirect(url($redirectTo));
    }

    /**
     * Payments Needing Attention & Gateway Reconciliation queue (Admin).
     */
    public function paymentsNeedingAttention(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing') && !AdminScopeService::assertModuleAccess('refunds')) {
            return;
        }
        $db = getDB();
        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';

        $attentionPayments = \App\Services\PaymentReconciliationService::getPaymentsNeedingAttention($db, 100);
        $stalePendingCount = 0;
        try {
            $stalePendingCount = (int)$db->query(
                "SELECT COUNT(*) FROM payments WHERE status IN ('created', 'pending') AND created_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
            )->fetchColumn();
        } catch (\Throwable $e) {
            error_log("[AdminBillingTrait::paymentsNeedingAttention] stale count error: " . $e->getMessage());
        }

        $failedWebhooks = [];
        try {
            $failedWebhooks = $db->query(
                "SELECT id, gateway, event_id, event_type, status, attempts, error_message, created_at, updated_at
                 FROM webhook_events
                 WHERE status IN ('failed', 'processing')
                 ORDER BY created_at DESC LIMIT 50"
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log("[AdminBillingTrait::paymentsNeedingAttention] webhook query error: " . $e->getMessage());
        }

        $this->view('admin.payments-attention', [
            'pageTitle'         => 'Payments Needing Attention',
            'attentionPayments' => $attentionPayments,
            'stalePendingCount' => $stalePendingCount,
            'failedWebhooks'    => $failedWebhooks,
        ], 'dashboard');
    }

    /**
     * Check a specific payment against the gateway and reconcile immediately.
     */
    public function reconcilePayment(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing') && !AdminScopeService::assertModuleAccess('refunds')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $paymentId = (int)$id;
        if ($paymentId <= 0) {
            $this->flash('error', 'Invalid payment identifier.');
            $this->redirect(url('/admin/payments/attention'));
            return;
        }

        $db = getDB();
        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $res = \App\Services\PaymentReconciliationService::reconcilePendingPayments(0, 1, null, $paymentId);
        $detail = $res['details'][0] ?? null;

        if ($res['fulfilled'] > 0) {
            $this->flash('success', "Payment #{$paymentId} verified with gateway and fulfilled.");
        } elseif ($res['failed'] > 0) {
            $this->flash('warning', "Payment #{$paymentId} confirmed failed on gateway and marked failed.");
        } elseif (!empty($res['flagged'])) {
            $reason = $detail['reason'] ?? 'Requires manual attention.';
            $this->flash('warning', "Payment #{$paymentId} flagged for attention: {$reason}");
        } elseif (!empty($detail['outcome'])) {
            $this->flash('info', "Payment #{$paymentId} check complete ({$detail['outcome']}): " . ($detail['reason'] ?? 'No state change.'));
        } else {
            $this->flash('info', "Payment #{$paymentId} was checked; no eligible pending state change found.");
        }

        $this->redirect(url('/admin/payments/attention'));
    }

    /**
     * Run batch gateway reconciliation for pending payments older than 10 minutes.
     */
    public function reconcileAllPending(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing') && !AdminScopeService::assertModuleAccess('refunds')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $res = \App\Services\PaymentReconciliationService::reconcilePendingPayments(10, 50);

        $flaggedCount = (int)$res['flagged'];
        $msg = sprintf(
            'Reconciliation checked %d pending payment(s): %d fulfilled, %d failed, %d flagged.',
            (int)$res['checked'],
            (int)$res['fulfilled'],
            (int)$res['failed'],
            $flaggedCount
        );
        $this->flash($flaggedCount > 0 ? 'warning' : 'success', $msg);
        $this->redirect(url('/admin/payments/attention'));
    }

    /**
     * Mark a flagged payment attention notice as reviewed/resolved.
     */
    public function resolvePaymentAttention(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing') && !AdminScopeService::assertModuleAccess('refunds')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $paymentId = (int)$id;
        $note = trim((string)$this->input('note', 'Resolved by administrator'));
        if ($paymentId <= 0) {
            $this->flash('error', 'Invalid payment ID.');
            $this->redirect(url('/admin/payments/attention'));
            return;
        }

        $db = getDB();
        $stmt = $db->prepare(
            "UPDATE payments SET needs_attention = 0, reconciled_at = COALESCE(reconciled_at, NOW()), attention_reason = :note WHERE id = :id"
        );
        $stmt->execute(['note' => mb_substr($note, 0, 240), 'id' => $paymentId]);

        \App\Services\AuditService::logBillingAction(
            'payment_attention_resolved',
            "Payment #{$paymentId} attention flag dismissed: {$note}",
            'payments',
            $paymentId
        );

        $this->flash('success', "Payment #{$paymentId} marked as reviewed.");
        $this->redirect(url('/admin/payments/attention'));
    }

    /**
     * Admin action to cancel a recruiter subscription directly
     */
    public function cancelSubscriptionAdmin(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('subscriptions') && !AdminScopeService::assertModuleAccess('billing')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $subId = (int)$id;
        $reason = trim($this->input('reason', 'Cancelled by administrator'));

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM user_subscriptions WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $subId]);
            $sub = $stmt->fetch();

            if (!$sub) {
                $db->rollBack();
                $this->flash('error', 'Subscription not found.');
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            if ($sub['status'] === 'cancelled') {
                $db->rollBack();
                $this->flash('warning', 'Subscription is already cancelled.');
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', auto_renew = 0, cancelled_at = NOW(), cancel_reason = :r WHERE id = :id")
               ->execute(['r' => $reason, 'id' => $subId]);

            \App\Services\AuditService::logBillingAction(
                'admin_subscription_cancelled',
                "Admin cancelled subscription #{$subId}. Reason: {$reason}",
                'subscriptions',
                $subId,
                ['status' => $sub['status'], 'auto_renew' => (int)$sub['auto_renew']],
                ['status' => 'cancelled', 'auto_renew' => 0, 'cancel_reason' => $reason]
            );
            $db->commit();
            $this->flash('success', "Subscription #{$subId} has been successfully cancelled.");
        } catch (Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Failed to cancel subscription: ' . $e->getMessage());
        }

        $this->redirect(url('/admin/subscriptions'));
    }

    /**
     * Admin action to toggle auto-renewal for a subscription
     */
    public function toggleAutoRenewAdmin(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('subscriptions') && !AdminScopeService::assertModuleAccess('billing')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $subId = (int)$id;

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM user_subscriptions WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $subId]);
            $sub = $stmt->fetch();

            if (!$sub) {
                $db->rollBack();
                $this->flash('error', 'Subscription not found.');
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            if ($sub['status'] === 'cancelled' || strtotime($sub['ends_at']) <= time() || $sub['status'] === 'expired') {
                $db->rollBack();
                $this->flash('error', "Cannot toggle auto-renew: subscription is {$sub['status']}.");
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            $newAutoRenew = $sub['auto_renew'] ? 0 : 1;
            $db->prepare("UPDATE user_subscriptions SET auto_renew = :val WHERE id = :id")
               ->execute(['val' => $newAutoRenew, 'id' => $subId]);

            \App\Services\AuditService::logBillingAction(
                'admin_autorenew_toggled',
                "Admin set auto-renew to " . ($newAutoRenew ? 'ON' : 'OFF') . " for subscription #{$subId}",
                'subscriptions',
                $subId,
                ['auto_renew' => (int)$sub['auto_renew']],
                ['auto_renew' => $newAutoRenew]
            );
            $db->commit();
            $this->flash('success', "Auto-renewal for subscription #{$subId} updated to " . ($newAutoRenew ? 'Enabled' : 'Disabled') . ".");
        } catch (Exception $e) {
            $db->rollBack();
            $this->flash('error', 'Failed to toggle auto-renewal: ' . $e->getMessage());
        }

        $this->redirect(url('/admin/subscriptions'));
    }

    public function rejectRefund(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('refunds') && !AdminScopeService::assertModuleAccess('billing')) {
            return;
        }
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $subId = (int)$id;
        $reason = trim((string)$this->input('reason', ''));

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM user_subscriptions WHERE id = :id FOR UPDATE");
            $stmt->execute(['id' => $subId]);
            $sub = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$sub) {
                $db->rollBack();
                $this->flash('error', 'Subscription record not found.');
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            if (($sub['refund_status'] ?? 'none') !== 'requested') {
                $db->rollBack();
                $this->flash('error', 'Only pending refund requests can be rejected (current state: ' . ($sub['refund_status'] ?? 'none') . ').');
                $this->redirect(url('/admin/subscriptions'));
                return;
            }

            $db->prepare("UPDATE user_subscriptions SET refund_status = 'rejected' WHERE id = :id")
               ->execute(['id' => $subId]);

            \App\Services\AuditService::logBillingAction(
                'subscription_refund_rejected',
                "Refund request rejected for subscription #{$subId}" . ($reason !== '' ? " (Reason: {$reason})" : ''),
                'user_subscriptions',
                $subId,
                ['refund_status' => $sub['refund_status']],
                ['refund_status' => 'rejected', 'reason' => $reason]
            );
            $db->commit();

            if (!empty($sub['user_id']) && class_exists('NotificationService')) {
                try {
                    (new NotificationService())->send(
                        (int)$sub['user_id'],
                        'Refund Request Declined',
                        'Your refund request for subscription #' . $subId . ' was declined after policy review.' . ($reason !== '' ? ' Note: ' . $reason : ''),
                        'warning',
                        '/recruiter/billing',
                        'fa-times-circle'
                    );
                } catch (\Throwable $ne) {
                    error_log('[AdminBillingTrait::rejectRefund] Notification failed: ' . $ne->getMessage());
                }
            }
            $this->flash('success', 'Refund request rejected.');
        } catch (Exception $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            $this->flash('error', 'Failed to reject refund: ' . $e->getMessage());
        }

        $this->redirect(url('/admin/subscriptions'));
    }

    /**
     * Admin Subscriptions & Revenue reports
     */
    public function subscriptions(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('subscriptions') && !AdminScopeService::assertModuleAccess('billing')) {
            return;
        }
        $db = getDB();
        
        $page = max(1, (int)($this->input('page', 1)));
        $perPage = max(10, min(100, (int)($this->input('per_page', 25))));
        $offset = ($page - 1) * $perPage;

        $totalSubs = (int) $db->query("SELECT COUNT(*) FROM user_subscriptions")->fetchColumn();
        $totalPages = max(1, (int) ceil($totalSubs / $perPage));

        $stmt = $db->prepare("
            SELECT s.*, u.full_name, u.email, 
                   COALESCE(p.name, 'Archived Plan') as plan_name, 
                   COALESCE(s.plan_price, p.price, 0.00) as price, 
                   pay.id as pay_record_id, pay.transaction_id,
                   pay.amount as paid_amount, pay.status as payment_status
            FROM user_subscriptions s 
            LEFT JOIN users u ON s.user_id = u.id 
            LEFT JOIN subscription_plans p ON s.plan_id = p.id 
            LEFT JOIN payments pay ON s.payment_id = pay.id 
            ORDER BY s.starts_at DESC 
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $subs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Reconciled revenue from payments (matches /admin/reports?tab=financial: gross minus refunds)
        $grossRev = (float)($db->query("SELECT COALESCE(SUM(amount), 0.00) FROM payments WHERE status IN ('paid', 'completed', 'success', 'refunded', 'refund_pending', 'refund_failed')")->fetchColumn() ?: 0.00);
        $refundRev = (float)($db->query("SELECT COALESCE(SUM(CASE WHEN refunded_amount > 0 THEN refunded_amount ELSE amount END), 0.00) FROM payments WHERE status = 'refunded'")->fetchColumn() ?: 0.00);
        $revenue = max(0.00, $grossRev - $refundRev);
        $activeCount = $db->query("SELECT COUNT(*) as c FROM user_subscriptions WHERE status = 'active' AND ends_at > NOW()")->fetch()['c'];
        
        // Group revenue by plan (actual paid net subscription revenue so percentages sum cleanly to 100%)
        $planRevenue = $db->query("SELECT p.name, COALESCE(SUM(pay.amount), 0.00) as total FROM user_subscriptions s JOIN subscription_plans p ON s.plan_id = p.id JOIN payments pay ON s.payment_id = pay.id WHERE pay.status IN ('paid', 'completed', 'success', 'refund_pending', 'refund_failed') GROUP BY p.name")->fetchAll();
        $planRevenueTotal = array_sum(array_map(static fn(array $r): float => (float)($r['total'] ?? 0), $planRevenue));
        
        // Load all non-deleted plans for management CRUD
        $plans = $db->query("SELECT id, name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order, updated_at, plan_name FROM subscription_plans WHERE deleted_at IS NULL ORDER BY sort_order ASC, id ASC")->fetchAll();
        
        // Load coupons
        $coupons = $db->query("SELECT id, code, user_id, discount_percent, starts_at, max_uses, max_uses_per_user, used_count, expires_at, is_active, created_at FROM coupons ORDER BY created_at DESC")->fetchAll();
        
        // Auto-renew adoption rate
        $autoRenewCount = $db->query("SELECT COUNT(*) as c FROM user_subscriptions WHERE status = 'active' AND ends_at > NOW() AND auto_renew = 1")->fetch()['c'] ?? 0;
        $autoRenewRate = $activeCount > 0 ? round(($autoRenewCount / $activeCount) * 100) : 0;
        
        // Pending refund requests
        $pendingRefundsCount = $db->query("SELECT COUNT(*) as c FROM user_subscriptions WHERE refund_status = 'requested'")->fetch()['c'] ?? 0;
        
        // Detailed plan breakdowns: active, cancelled, expired count per plan
        $breakdownsRaw = $db->query("SELECT plan_id, status, COUNT(*) as cnt FROM user_subscriptions GROUP BY plan_id, status")->fetchAll();
        $planBreakdowns = [];
        foreach ($breakdownsRaw as $row) {
            $planBreakdowns[$row['plan_id']][$row['status']] = (int)$row['cnt'];
        }
        
        // Load recent webhook events audit log
        $webhookEvents = [];
        try {
            $webhookEvents = $db->query("SELECT id, gateway, event_id, event_type, status, error_message, created_at, processed_at FROM webhook_events ORDER BY created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log("[AdminBillingTrait::subscriptions]: Failed loading webhook events: " . $e->getMessage());
        }

        $enrichedSubs = \App\Services\SubscriptionService::enrichSubscriptions($subs);
        $enrichedPlanRevenue = \App\Services\SubscriptionService::enrichPlanRevenue($planRevenue, (float)($planRevenueTotal > 0 ? $planRevenueTotal : $revenue));
        $enrichedCoupons = \App\Services\SubscriptionService::enrichCoupons($coupons);

        require_once ROOT_PATH . '/app/Services/PaymentReconciliationService.php';
        $attentionPaymentsCount = \App\Services\PaymentReconciliationService::countPaymentsNeedingAttention($db);

        $this->view('admin.subscriptions', [
            'pageTitle' => 'Subscriptions & Revenue Analytics',
            'subs' => $enrichedSubs,
            'totalRevenue' => $revenue,
            'activeCount' => $activeCount,
            'planRevenue' => $enrichedPlanRevenue,
            'plans' => $plans,
            'coupons' => $enrichedCoupons,
            'autoRenewRate' => $autoRenewRate,
            'pendingRefundsCount' => $pendingRefundsCount,
            'attentionPaymentsCount' => $attentionPaymentsCount,
            'planBreakdowns' => $planBreakdowns,
            'webhookEvents' => $webhookEvents,
            'currentPage' => $page,
            'perPage' => $perPage,
            'totalSubs' => $totalSubs,
            'totalPages' => $totalPages
        ], 'dashboard');
    }

    private function invalidatePlanCache(): void {
        if (class_exists('Cache')) {
            Cache::forget('active_subscription_plans');
        }
    }

    public function addPlan(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $name = trim($this->input('name', ''));
        $slug = slugify($name);
        $price = (float)$this->input('price', 0);
        $duration = (int)$this->input('duration_days', 30);
        
        $jobLimit = $this->input('job_post_limit', '');
        $jobLimitVal = ($jobLimit === '' || $jobLimit === 'null') ? null : (int)$jobLimit;
        
        $resumeLimit = $this->input('resume_view_limit', '');
        $resumeLimitVal = ($resumeLimit === '' || $resumeLimit === 'null') ? null : (int)$resumeLimit;
        
        $featuredLimit = max(0, (int)$this->input('featured_jobs', 0));
        $urgentLimit = max(0, (int)$this->input('urgent_jobs', 0));
        $maxTeamSeats = max(1, (int)$this->input('max_team_seats', 3));
        $isPopular = $this->input('is_popular') ? 1 : 0;
        $isActive = $this->input('is_active', 1) ? 1 : 0;
        $sortOrder = (int)$this->input('sort_order', 0);
        $description = trim($this->input('description', ''));
        
        $featuresRaw = $this->input('features_list', '');
        $featuresArr = array_values(array_filter(array_map('trim', explode("\n", $featuresRaw))));
        $featuresJson = json_encode($featuresArr);

        if (empty($name) || $slug === '') {
            $this->flash('error', 'Plan Name is required.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        if ($price < 0.0) {
            $this->flash('error', 'Plan price cannot be negative.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        if ($duration < 1) {
            $this->flash('error', 'Plan duration must be at least 1 day.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $db = getDB();
        $dupChk = $db->prepare("SELECT id FROM subscription_plans WHERE slug = :slug OR LOWER(name) = LOWER(:name) LIMIT 1");
        $dupChk->execute(['slug' => $slug, 'name' => $name]);
        if ($dupChk->fetch()) {
            $this->flash('error', 'A subscription plan with this name or slug already exists.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        try {
            $db->prepare("INSERT INTO subscription_plans (name, slug, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, features, is_popular, is_active, sort_order) VALUES (:name, :slug, :desc, :price, :duration, :jl, :rl, :fj, :uj, :mts, :features, :ip, :ia, :so)")
               ->execute([
                   'name' => $name, 'slug' => $slug, 'desc' => $description, 'price' => $price, 'duration' => $duration,
                   'jl' => $jobLimitVal, 'rl' => $resumeLimitVal, 'fj' => $featuredLimit, 'uj' => $urgentLimit, 'mts' => $maxTeamSeats,
                   'features' => $featuresJson, 'ip' => $isPopular, 'ia' => $isActive, 'so' => $sortOrder
               ]);
        } catch (\PDOException $e) {
            $this->flash('error', 'Unable to create plan: duplicate or invalid plan data.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $this->invalidatePlanCache();
        $newPlanId = (int)$db->lastInsertId();
        $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        \App\Services\AuditService::logBillingAction(
            'plan_created',
            "Subscription plan created: {$name} ({$curSym}{$price})",
            'subscription_plans',
            $newPlanId,
            null,
            [
                'name' => $name, 'price' => $price, 'duration_days' => $duration,
                'job_post_limit' => $jobLimitVal, 'resume_view_limit' => $resumeLimitVal,
                'featured_jobs' => $featuredLimit, 'urgent_jobs' => $urgentLimit,
                'is_popular' => $isPopular, 'is_active' => $isActive, 'sort_order' => $sortOrder
            ]
        );
        $this->flash('success', 'Subscription plan added successfully!');
        $this->redirect(url('/admin/subscriptions'));
    }

    public function updatePlan(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $name = trim($this->input('name', ''));
        $price = (float)$this->input('price', 0);
        $duration = (int)$this->input('duration_days', 30);
        
        $jobLimit = $this->input('job_post_limit', '');
        $jobLimitVal = ($jobLimit === '' || $jobLimit === 'null') ? null : (int)$jobLimit;
        
        $resumeLimit = $this->input('resume_view_limit', '');
        $resumeLimitVal = ($resumeLimit === '' || $resumeLimit === 'null') ? null : (int)$resumeLimit;
        
        $featuredLimit = max(0, (int)$this->input('featured_jobs', 0));
        $urgentLimit = max(0, (int)$this->input('urgent_jobs', 0));
        $maxTeamSeats = max(1, (int)$this->input('max_team_seats', 3));
        $isPopular = $this->input('is_popular') ? 1 : 0;
        $isActive = $this->input('is_active') ? 1 : 0;
        $sortOrder = (int)$this->input('sort_order', 0);
        $description = trim($this->input('description', ''));
        
        $featuresRaw = $this->input('features_list', '');
        $featuresArr = array_values(array_filter(array_map('trim', explode("\n", $featuresRaw))));
        $featuresJson = json_encode($featuresArr);

        if (empty($name)) {
            $this->flash('error', 'Plan Name is required.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        if ($price < 0.0) {
            $this->flash('error', 'Plan price cannot be negative.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        if ($duration < 1) {
            $this->flash('error', 'Plan duration must be at least 1 day.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $db = getDB();
        if (!$this->assertOptimisticLock($db, 'subscription_plans', (int)$id, '/admin/subscriptions', 'subscription plan', false)) {
            return;
        }
        $oldPlanStmt = $db->prepare("SELECT name, description, price, duration_days, job_post_limit, resume_view_limit, featured_jobs, urgent_jobs, max_team_seats, is_popular, is_active, sort_order FROM subscription_plans WHERE id = :id AND deleted_at IS NULL");
        $oldPlanStmt->execute(['id' => (int)$id]);
        $oldPlan = $oldPlanStmt->fetch(PDO::FETCH_ASSOC);
        if (!$oldPlan) {
            $this->flash('error', 'Subscription plan not found.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $db->prepare("UPDATE subscription_plans SET name = :name, description = :desc, price = :price, duration_days = :duration, job_post_limit = :jl, resume_view_limit = :rl, featured_jobs = :fj, urgent_jobs = :uj, max_team_seats = :mts, features = :features, is_popular = :ip, is_active = :ia, sort_order = :so, updated_at = NOW() WHERE id = :id AND deleted_at IS NULL")
           ->execute([
               'name' => $name, 'desc' => $description, 'price' => $price, 'duration' => $duration,
               'jl' => $jobLimitVal, 'rl' => $resumeLimitVal, 'fj' => $featuredLimit, 'uj' => $urgentLimit, 'mts' => $maxTeamSeats,
               'features' => $featuresJson, 'ip' => $isPopular, 'ia' => $isActive, 'so' => $sortOrder, 'id' => (int)$id
           ]);

        $this->invalidatePlanCache();
        $newPlanValues = [
            'name' => $name, 'description' => $description, 'price' => $price, 'duration_days' => $duration,
            'job_post_limit' => $jobLimitVal, 'resume_view_limit' => $resumeLimitVal,
            'featured_jobs' => $featuredLimit, 'urgent_jobs' => $urgentLimit, 'max_team_seats' => $maxTeamSeats,
            'is_popular' => $isPopular, 'is_active' => $isActive, 'sort_order' => $sortOrder
        ];
        $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        \App\Services\AuditService::logBillingAction(
            'plan_updated',
            "Subscription plan updated: {$name} ({$curSym}{$price})",
            'subscription_plans',
            (int)$id,
            $oldPlan,
            $newPlanValues
        );
        $this->flash('success', 'Subscription plan updated successfully!');
        $this->redirect(url('/admin/subscriptions'));
    }

    public function togglePlanStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT id, name, is_active FROM subscription_plans WHERE id = :id AND deleted_at IS NULL");
        $stmt->execute(['id' => (int)$id]);
        $plan = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$plan) {
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => 'Plan not found.'], 404); return; }
            $this->flash('error', 'Plan not found.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        $newStatus = $plan['is_active'] ? 0 : 1;
        $db->prepare("UPDATE subscription_plans SET is_active = :st, updated_at = NOW() WHERE id = :id")
           ->execute(['st' => $newStatus, 'id' => (int)$id]);
        $this->invalidatePlanCache();
        $msg = "Plan '{$plan['name']}' " . ($newStatus ? 'activated' : 'deactivated') . " successfully.";
        \App\Services\AuditService::logBillingAction(
            'plan_status_toggled',
            $msg,
            'subscription_plans',
            (int)$id,
            ['is_active' => (int)$plan['is_active']],
            ['is_active' => $newStatus]
        );
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => $msg, 'is_active' => $newStatus]); return; }
        $this->flash('success', $msg);
        $this->redirect(url('/admin/subscriptions'));
    }

    public function deletePlan(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        
        $count = $db->prepare("SELECT COUNT(*) as c FROM user_subscriptions WHERE plan_id = :id AND status = 'active' AND ends_at > NOW()");
        $count->execute(['id' => (int)$id]);
        $activeSubs = (int)$count->fetch()['c'];

        if ($activeSubs > 0) {
            $msg = 'Cannot delete this plan as there are active users subscribed to it. Please deactivate it instead.';
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        // Always soft-delete plans so RESTRICT foreign keys & financial/subscription history remain intact
        $db->prepare("
            UPDATE subscription_plans
            SET is_active = 0,
                deleted_at = NOW(),
                deleted_by = :aid,
                name = CASE WHEN name LIKE '%(Archived)%' THEN name ELSE CONCAT(name, ' (Archived)') END
            WHERE id = :id AND deleted_at IS NULL
        ")->execute(['aid' => (int)Session::userId(), 'id' => (int)$id]);

        if (class_exists('Cache')) {
            Cache::forget('active_subscription_plans');
        }
        \App\Services\AuditService::logBillingAction(
            'plan_soft_deleted',
            "Subscription plan #{$id} soft-deleted (archived) to preserve financial integrity",
            'subscription_plans',
            (int)$id,
            ['is_active' => 1],
            ['is_active' => 0, 'deleted_at' => date('Y-m-d H:i:s')]
        );
        $msg = 'Subscription plan archived (soft-deleted) cleanly to preserve billing and subscription history.';

        if ($this->isAjax()) { $this->json(['success' => true, 'message' => $msg]); return; }
        $this->flash('success', $msg);
        $this->redirect(url('/admin/subscriptions'));
    }

    public function addCoupon(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        
        $code = strtoupper(trim($this->input('code', '')));
        $discount = (float)$this->input('discount_percent', 0.00);
        $maxUsesVal = $this->input('max_uses', '');
        $maxUses = ($maxUsesVal === '' || $maxUsesVal === 'null') ? null : (int)$maxUsesVal;
        $maxUsesPerUser = max(1, (int)($this->input('max_uses_per_user', 1)));
        $startsAt = $this->input('starts_at') ?: null;
        $expires = $this->input('expires_at') ?: null;
        $restrictedUserId = $this->input('user_id') ? (int)$this->input('user_id') : null;
        
        if (empty($code)) {
            $this->flash('error', 'Coupon code is required.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            $this->flash('error', 'Coupon code must be 3-50 characters containing letters, numbers, hyphens or underscores.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        if ($discount <= 0.0 || $discount > 100.0) {
            $this->flash('error', 'Discount percent must be between 0.01 and 100.00.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        if ($startsAt !== null && $expires !== null && strtotime($startsAt) > strtotime($expires)) {
            $this->flash('error', 'Coupon start date cannot be later than expiration date.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        
        $db = getDB();
        // Check duplicate
        $chk = $db->prepare("SELECT id FROM coupons WHERE code = :code LIMIT 1");
        $chk->execute(['code' => $code]);
        if ($chk->fetch()) {
            $this->flash('error', 'Coupon code already exists.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        
        $db->prepare("
            INSERT INTO coupons (code, user_id, discount_percent, starts_at, max_uses, max_uses_per_user, expires_at, is_active) 
            VALUES (:code, :uid, :discount, :starts, :max, :max_user, :expires, 1)
        ")->execute([
            'code' => $code,
            'uid' => $restrictedUserId,
            'discount' => $discount,
            'starts' => $startsAt,
            'max' => $maxUses,
            'max_user' => $maxUsesPerUser,
            'expires' => $expires
        ]);
           
        $newCouponId = (int)$db->lastInsertId();
        \App\Services\AuditService::logBillingAction(
            'coupon_created',
            "Created discount coupon: {$code} ({$discount}%)",
            'coupons',
            $newCouponId,
            null,
            [
                'code' => $code, 'discount_percent' => $discount, 'max_uses' => $maxUses,
                'max_uses_per_user' => $maxUsesPerUser, 'starts_at' => $startsAt, 'expires_at' => $expires,
                'is_active' => 1
            ]
        );
        $this->flash('success', 'Coupon code successfully added!');
        $this->redirect(url('/admin/subscriptions'));
    }

    public function updateCoupon(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $couponId = (int)$id;
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM coupons WHERE id = ?");
        $stmt->execute([$couponId]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$coupon) {
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => 'Coupon not found.'], 404); return; }
            $this->flash('error', 'Coupon not found.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $code = strtoupper(trim($this->input('code', $coupon['code'])));
        $discount = (float)$this->input('discount_percent', $coupon['discount_percent']);
        $maxUsesVal = $this->input('max_uses', $coupon['max_uses']);
        $maxUses = ($maxUsesVal === '' || $maxUsesVal === 'null') ? null : (int)$maxUsesVal;
        $maxUsesPerUser = max(1, (int)($this->input('max_uses_per_user', $coupon['max_uses_per_user'])));
        $startsAt = $this->input('starts_at') ?: null;
        $expires = $this->input('expires_at') ?: null;
        $isActive = $this->input('is_active') !== null ? ($this->input('is_active') ? 1 : 0) : (int)$coupon['is_active'];

        if (!preg_match('/^[A-Z0-9_-]{3,50}$/', $code)) {
            $msg = 'Coupon code must be 3-50 characters containing letters, numbers, hyphens or underscores.';
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        if ($discount <= 0.0 || $discount > 100.0) {
            $msg = 'Discount percent must be between 0.01 and 100.00.';
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        if ($startsAt !== null && $expires !== null && strtotime($startsAt) > strtotime($expires)) {
            $msg = 'Coupon start date cannot be later than expiration date.';
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        // Check duplicate code on other coupons
        $chk = $db->prepare("SELECT id FROM coupons WHERE code = :code AND id != :id LIMIT 1");
        $chk->execute(['code' => $code, 'id' => $couponId]);
        if ($chk->fetch()) {
            $msg = 'Coupon code already exists.';
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => $msg], 400); return; }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $db->prepare("
            UPDATE coupons 
            SET code = :code, discount_percent = :discount, max_uses = :max, 
                max_uses_per_user = :max_user, starts_at = :starts, expires_at = :expires, is_active = :ia 
            WHERE id = :id
        ")->execute([
            'code' => $code, 'discount' => $discount, 'max' => $maxUses,
            'max_user' => $maxUsesPerUser, 'starts' => $startsAt, 'expires' => $expires,
            'ia' => $isActive, 'id' => $couponId
        ]);

        $oldCoupon = [
            'code' => $coupon['code'],
            'discount_percent' => (float)$coupon['discount_percent'],
            'max_uses' => $coupon['max_uses'],
            'max_uses_per_user' => (int)$coupon['max_uses_per_user'],
            'starts_at' => $coupon['starts_at'],
            'expires_at' => $coupon['expires_at'],
            'is_active' => (int)$coupon['is_active'],
        ];
        $newCoupon = [
            'code' => $code,
            'discount_percent' => $discount,
            'max_uses' => $maxUses,
            'max_uses_per_user' => $maxUsesPerUser,
            'starts_at' => $startsAt,
            'expires_at' => $expires,
            'is_active' => $isActive,
        ];
        \App\Services\AuditService::logBillingAction(
            'coupon_updated',
            "Updated discount coupon #{$couponId} ({$code})",
            'coupons',
            $couponId,
            $oldCoupon,
            $newCoupon
        );
        $msg = "Coupon '{$code}' updated successfully!";
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => $msg]); return; }
        $this->flash('success', $msg);
        $this->redirect(url('/admin/subscriptions'));
    }

    public function toggleCouponStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT id, code, is_active FROM coupons WHERE id = :id");
        $stmt->execute(['id' => (int)$id]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$coupon) {
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => 'Coupon not found.'], 404); return; }
            $this->flash('error', 'Coupon not found.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }
        $newStatus = $coupon['is_active'] ? 0 : 1;
        $db->prepare("UPDATE coupons SET is_active = :ia WHERE id = :id")->execute(['ia' => $newStatus, 'id' => (int)$id]);
        $msg = "Coupon '{$coupon['code']}' " . ($newStatus ? 'activated' : 'deactivated') . " successfully.";
        \App\Services\AuditService::logBillingAction(
            'coupon_status_toggled',
            $msg,
            'coupons',
            (int)$id,
            ['is_active' => (int)$coupon['is_active']],
            ['is_active' => $newStatus]
        );
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => $msg, 'is_active' => $newStatus]); return; }
        $this->flash('success', $msg);
        $this->redirect(url('/admin/subscriptions'));
    }

    public function deleteCoupon(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('billing')) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM coupons WHERE id = :id");
        $stmt->execute(['id' => (int)$id]);
        $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$coupon) {
            if ($this->isAjax()) { $this->json(['success' => false, 'message' => 'Coupon not found.'], 404); return; }
            $this->flash('error', 'Coupon not found.');
            $this->redirect(url('/admin/subscriptions'));
            return;
        }

        $db->prepare("DELETE FROM coupons WHERE id = :id")->execute(['id' => (int)$id]);
        \App\Services\AuditService::logBillingAction(
            'coupon_deleted',
            "Deleted coupon #{$id} (" . ($coupon['code'] ?? '') . ")",
            'coupons',
            (int)$id,
            $coupon,
            null
        );
        
        $msg = 'Coupon successfully deleted.';
        if ($this->isAjax()) { $this->json(['success' => true, 'message' => $msg]); return; }
        $this->flash('success', $msg);
        $this->redirect(url('/admin/subscriptions'));
    }

    /**
     * Admin Hiring Reports Dashboard
     * Shows all hiring records with filters and aggregate statistics
     */
    public function hiringReports(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('hiring')) {
            return;
        }
        $db = getDB();
        $scope = AdminScopeService::getAdminContext();
        
        // Filters
        $companyFilter = $this->input('company_id');
        $dateFrom = trim((string)$this->input('date_from', ''));
        $dateTo = trim((string)$this->input('date_to', ''));
        $statusFilter = trim((string)$this->input('status', ''));
        $page = max(1, (int)($this->input('page') ?? 1));
        $adminDefaultPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $perPage = min(100, max(1, (int)($this->input('per_page', $adminDefaultPerPage))));
        
        // Normalize inverted date range
        if ($dateFrom !== '' && $dateTo !== '' && $dateFrom > $dateTo) {
            $tmp = $dateFrom;
            $dateFrom = $dateTo;
            $dateTo = $tmp;
        }

        // Build query conditions
        $conditions = [];
        $params = [];
        
        if ($companyFilter) {
            $conditions[] = "hr.company_id = :comp";
            $params['comp'] = (int)$companyFilter;
        }
        if ($dateFrom !== '') {
            $conditions[] = "hr.hired_date >= :dfrom";
            $params['dfrom'] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = "hr.hired_date <= :dto";
            $params['dto'] = $dateTo;
        }
        if ($statusFilter !== '') {
            $conditions[] = "hr.status = :st";
            $params['st'] = $statusFilter;
        }

        // Apply admin scope (e.g. company tenant isolation)
        AdminScopeService::applyScope('hiring_records', $conditions, $params, 'hr.');
        
        $where = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
        
        // Get total count
        $countSql = "SELECT COUNT(*) as total FROM hiring_records hr {$where}";
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int)$countStmt->fetch()['total'];
        $totalPages = max(1, (int)ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;
        
        // Get hiring records with parameterized pagination
        $sql = "SELECT hr.*, u.email as candidate_email, u.mobile as candidate_mobile
                FROM hiring_records hr
                LEFT JOIN users u ON hr.candidate_id = u.id
                {$where}
                ORDER BY hr.hired_date DESC
                LIMIT :lim OFFSET :off";
        $stmt = $db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $records = $stmt->fetchAll();
        foreach ($records as &$rec) {
            if (!empty($rec['candidate_mobile']) && is_string($rec['candidate_mobile'])) {
                $rec['candidate_mobile'] = \App\Core\Crypto::decryptField($rec['candidate_mobile'], 'users.mobile', false);
            }
        }
        unset($rec);
        
        // Aggregate statistics (null-safe for zero-data and scoped)
        $statsWhere = !empty($scope['company_id']) ? "WHERE company_id = " . (int)$scope['company_id'] : "";
        $stats = $db->query("
            SELECT 
                COUNT(*) as total_hires,
                COALESCE(SUM(CASE WHEN status = 'joined' THEN 1 ELSE 0 END), 0) as total_joined,
                COALESCE(SUM(CASE WHEN hired_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END), 0) as last_30_days,
                COALESCE(SUM(CASE WHEN hired_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN 1 ELSE 0 END), 0) as last_90_days,
                COALESCE(AVG(offered_salary), 0.00) as avg_salary
            FROM hiring_records {$statsWhere}
        ")->fetch(PDO::FETCH_ASSOC) ?: [
            'total_hires' => 0,
            'total_joined' => 0,
            'last_30_days' => 0,
            'last_90_days' => 0,
            'avg_salary' => 0.00
        ];
        
        // Top hiring companies
        $topSql = "
            SELECT company_name, company_id, COUNT(*) as hire_count 
            FROM hiring_records 
            WHERE company_name IS NOT NULL" . (!empty($scope['company_id']) ? " AND company_id = ?" : "") . "
            GROUP BY company_id, company_name 
            ORDER BY hire_count DESC LIMIT 10
        ";
        $topStmt = $db->prepare($topSql);
        if (!empty($scope['company_id'])) {
            $topStmt->execute([(int)$scope['company_id']]);
        } else {
            $topStmt->execute();
        }
        $topCompanies = $topStmt->fetchAll();
        
        // Monthly trend (last 12 months)
        $monthlySql = "
            SELECT DATE_FORMAT(hired_date, '%Y-%m') as month, COUNT(*) as count
            FROM hiring_records
            WHERE hired_date >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)" . (!empty($scope['company_id']) ? " AND company_id = ?" : "") . "
            GROUP BY month ORDER BY month ASC
        ";
        $monthlyStmt = $db->prepare($monthlySql);
        if (!empty($scope['company_id'])) {
            $monthlyStmt->execute([(int)$scope['company_id']]);
        } else {
            $monthlyStmt->execute();
        }
        $monthlyTrend = $monthlyStmt->fetchAll();
        
        // Companies for filter dropdown
        $companies = $db->query("SELECT id, name FROM companies WHERE is_active = 1 ORDER BY name")->fetchAll();
        
        $hiringViewModel = \App\Services\AdminReportService::prepareHiringReportsViewModel(
            $stats,
            $topCompanies,
            $monthlyTrend,
            $records
        );

        $this->view('admin.hiring-reports', [
            'pageTitle' => 'Hiring Reports',
            'records' => $hiringViewModel['records'],
            'stats' => $hiringViewModel['stats'],
            'topCompanies' => $hiringViewModel['top_companies'],
            'top_companies' => $hiringViewModel['top_companies'],
            'monthlyTrend' => $hiringViewModel['monthly_trend'],
            'monthly_trend' => $hiringViewModel['monthly_trend'],
            'companies' => $companies,
            'total' => $total,
            'page' => $page,
            'totalPages' => $totalPages,
            'filters' => [
                'company_id' => $companyFilter,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'status' => $statusFilter,
            ],
        ], 'dashboard');
    }

    /**
     * Universal Admin Multi-Format Report Export
     * Supports: financial, hiring, subscriptions, activity
     * Formats: csv, xlsx, pdf, print
     */
    public function exportReport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (class_exists('AdminScopeService') && !AdminScopeService::assertModuleAccess('reports')) {
            return;
        }
        $type = (string)($this->input('type') ?? 'financial');
        $format = (string)($this->input('format') ?? 'csv');
        $userId = (int)(Session::get('user_id') ?? 0);
        \App\Services\ReportExportService::exportReport('admin', $type, $format, $_GET, $userId);
    }

}
