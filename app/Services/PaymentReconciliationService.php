<?php
/**
 * NexHire - Payment Reconciliation Service
 *
 * Reconciles pending / created orders older than 10 minutes (via cron) or on-demand
 * ("I paid but my plan is not active" / Admin attention console), detects gateway status,
 * fulfills paid transactions, marks confirmed failures, and flags anomalies for admin review.
 */
class PaymentReconciliationService {

    /**
     * Reconcile pending/created payments against their payment gateway.
     *
     * @param int $olderThanMinutes Minimum age in minutes (10 for scheduled cron; 0 for manual/user check)
     * @param int $limit Max rows per batch
     * @param int|null $onlyUserId Restrict to single user (e.g. user self-check button)
     * @param int|null $onlyPaymentId Restrict to single payment ID (admin button)
     * @return array{checked: int, fulfilled: int, failed: int, flagged: int, still_pending: int, details: array}
     */
    public static function reconcilePendingPayments(
        int $olderThanMinutes = 10,
        int $limit = 50,
        ?int $onlyUserId = null,
        ?int $onlyPaymentId = null
    ): array {
        require_once __DIR__ . '/PaymentService.php';
        $db = getDB();
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');

        // Serialize batch cron / web-cron / admin-batch runs so concurrent workers never race pending rows
        $batchLockFp = null;
        if ($onlyUserId === null && $onlyPaymentId === null && defined('ROOT_PATH')) {
            $cacheDir = rtrim(ROOT_PATH, '/\\') . '/writable/cache';
            if (is_dir($cacheDir) && is_writable($cacheDir)) {
                $batchLockPath = $cacheDir . '/reconcile_batch_run.lock';
                $lockOpenErr = null;
                $openedFp = nhStreamCall(static fn () => fopen($batchLockPath, 'c+'), $lockOpenErr);
                $batchLockFp = is_resource($openedFp) ? $openedFp : null;
                if ($batchLockFp === null && $lockOpenErr !== null) {
                    error_log('[PaymentReconciliationService] Failed opening lock file: ' . $lockOpenErr);
                }
                $lockWouldBlock = false;
                if (is_resource($batchLockFp) && !flock($batchLockFp, LOCK_EX | LOCK_NB, $lockWouldBlock)) {
                    fclose($batchLockFp);
                    return [
                        'checked'       => 0,
                        'fulfilled'     => 0,
                        'failed'        => 0,
                        'flagged'       => 0,
                        'still_pending' => 0,
                        'details'       => [],
                        'skipped_locked'=> true,
                    ];
                }
            }
        }

        try {
        $where = ["status IN ('created', 'pending')"];
        $params = [];

        if ($onlyPaymentId !== null && $onlyPaymentId > 0) {
            $where = ["id = :pid"];
            $params['pid'] = $onlyPaymentId;
        } else {
            if ($onlyUserId !== null && $onlyUserId > 0) {
                $where[] = "user_id = :uid";
                $params['uid'] = $onlyUserId;
            }
            if ($olderThanMinutes > 0) {
                $cutoff = date('Y-m-d H:i:s', time() - ($olderThanMinutes * 60));
                $where[] = "created_at <= :cutoff";
                $params['cutoff'] = $cutoff;
            }
        }

        $lim = max(1, min(200, $limit));
        $sql = "SELECT id, user_id, subscription_id, entity_type, entity_id, amount, currency, payment_method, gateway, gateway_order_id, transaction_id, invoice_number, metadata_json, status, needs_attention, attention_reason, reconciled_at, created_at, updated_at, coupon_code, discount_amount FROM payments WHERE " . implode(' AND ', $where) . " ORDER BY created_at ASC LIMIT {$lim}";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $report = [
            'checked'       => 0,
            'fulfilled'     => 0,
            'failed'        => 0,
            'flagged'       => 0,
            'still_pending' => 0,
            'details'       => [],
        ];

        $paymentService = new PaymentService($db);
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';
        $pendingTouchStmt = $db->prepare("UPDATE payments SET status = 'pending', reconciled_at = {$nowExpr} WHERE id = ?");
        $gatewayFailedIds = [];
        $abandonedFailedIds = [];

        foreach ($rows as $row) {
            $report['checked']++;
            $pid = (int)$row['id'];
            $gateway = self::resolveGatewaySlug($row);
            $txId = trim((string)($row['transaction_id'] ?? ''));
            $orderId = trim((string)($row['gateway_order_id'] ?? ''));

            if ($gateway === '' || ($txId === '' && $orderId === '')) {
                self::flagAttention($db, $pid, 'Missing gateway or order/transaction reference during reconciliation.');
                $report['flagged']++;
                $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => 'Missing gateway/order reference'];
                continue;
            }

            try {
                if (!PaymentService::hasGatewayCredentials($gateway) && !defined('IN_UNIT_TEST') && !defined('NEXHIRE_TEST_MODE')) {
                    self::flagAttention($db, $pid, "Gateway '{$gateway}' credentials missing during reconciliation.");
                    $report['flagged']++;
                    $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => 'Missing credentials'];
                    continue;
                }

                $adapter = $paymentService->getGateway($gateway);
                $gwData = self::queryGatewayRealStatus($gateway, $adapter, $txId, $orderId);

                if ($gwData === null) {
                    // Gateway unreachable / no payment found yet
                    $ageSec = time() - strtotime((string)($row['created_at'] ?? 'now'));
                    if ($ageSec >= 3600) {
                        self::flagAttention($db, $pid, "Unable to confirm status with {$gateway} after > 1 hour (Order: {$orderId}, Txn: {$txId}).");
                        $report['flagged']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => 'Gateway unreachable > 1h'];
                    } else {
                        self::touchReconciledAt($db, $pid);
                        $report['still_pending']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'still_pending'];
                    }
                    continue;
                }

                $gwStatus = strtolower((string)($gwData['status'] ?? ''));
                $resolvedTxId = trim((string)($gwData['id'] ?? $txId));
                if ($resolvedTxId === '') {
                    $resolvedTxId = $orderId;
                }

                // Attempt explicit capture on Razorpay if only 'authorized' and integration auto-capture is enabled
                if ($gateway === 'razorpay' && $gwStatus === 'authorized') {
                    if (PaymentService::isRazorpayAutoCaptureEnabled() && method_exists($adapter, 'capturePayment') && (float)$row['amount'] > 0) {
                        $cap = $adapter->capturePayment($resolvedTxId, (float)$row['amount'], (string)($row['currency'] ?: 'INR'));
                        if (is_array($cap) && strtolower((string)($cap['status'] ?? '')) === 'captured') {
                            $gwStatus = 'captured';
                            $gwData = $cap;
                        }
                    }
                    if ($gwStatus !== 'captured') {
                        $pendingTouchStmt->execute([$pid]);
                        self::flagAttention($db, $pid, "Razorpay payment {$resolvedTxId} is '{$gwStatus}' (not captured).");
                        $report['flagged']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => 'Authorized not captured'];
                        continue;
                    }
                }

                // Confirmed paid on gateway (Razorpay strictly requires 'captured' status and captured!=false)
                $rzpCaptured = !isset($gwData['captured']) || filter_var($gwData['captured'], FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) !== false;
                $isGatewayPaid = ($gateway === 'razorpay')
                    ? ($gwStatus === 'captured' && $rzpCaptured)
                    : (in_array($gwStatus, ['captured', 'succeeded', 'paid'], true) || ($gateway === 'phonepe' && ($gwData['code'] ?? '') === 'PAYMENT_SUCCESS'));
                if ($isGatewayPaid) {
                    $meta = !empty($row['metadata_json']) ? (json_decode((string)$row['metadata_json'], true) ?: []) : [];
                    $amountMinor = (int)($gwData['amount_received'] ?? ($gwData['amount'] ?? (int)round((float)$row['amount'] * 100)));
                    $gwCur = strtolower((string)($gwData['currency'] ?? $row['currency'] ?? PaymentService::getConfiguredCurrencyCode()));
                    $expectedCur = strtolower((string)($row['currency'] ?: PaymentService::getConfiguredCurrencyCode()));

                    if ($gwCur !== '' && $gwCur !== $expectedCur) {
                        self::flagAttention($db, $pid, "Currency mismatch during reconciliation: expected {$expectedCur}, gateway returned {$gwCur}.");
                        $report['flagged']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => 'Currency mismatch'];
                        continue;
                    }

                    $entityType = strtolower((string)($row['entity_type'] ?? ($meta['scope'] ?? 'subscription')));
                    $bookingId = (int)($meta['booking_id'] ?? ($entityType !== 'subscription' ? ($row['entity_id'] ?? 0) : 0));
                    $bookingRef = trim((string)($meta['booking_ref'] ?? ''));

                    if ($bookingId > 0 || $bookingRef !== '' || in_array($entityType, ['ad_booking', 'ad_promotion', 'candidate_boost', 'ad', 'boost'], true)) {
                        $res = $paymentService->activateAdBookingFromPayment(
                            (int)$row['user_id'],
                            $bookingId,
                            $bookingRef,
                            $amountMinor,
                            $resolvedTxId,
                            ucfirst($gateway) . ' Gateway',
                            (float)($meta['wallet_credits'] ?? 0.0)
                        );
                    } else {
                        $planId = (int)($meta['plan_id'] ?? $row['entity_id'] ?? 0);
                        $couponCode = (string)($meta['coupon_code'] ?? ($meta['coupon'] ?? ($row['coupon_code'] ?? '')));
                        $walletCredits = (float)($meta['wallet_credits'] ?? 0.0);
                        $res = $paymentService->activateSubscriptionFromPayment(
                            (int)$row['user_id'],
                            $planId,
                            $amountMinor,
                            $resolvedTxId,
                            ucfirst($gateway) . ' Gateway',
                            $couponCode,
                            $walletCredits,
                            $orderId !== '' ? $orderId : null
                        );
                    }

                    if (($res['status_code'] ?? 500) === 200) {
                        $report['fulfilled']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'fulfilled', 'status' => $res['data']['status'] ?? 'paid'];
                    } else {
                        $errMsg = (string)($res['data']['error'] ?? 'Fulfillment failed during reconciliation');
                        self::flagAttention($db, $pid, $errMsg);
                        $report['flagged']++;
                        $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => $errMsg];
                    }
                    continue;
                }

                // Confirmed failed / cancelled on gateway
                if (in_array($gwStatus, ['failed', 'canceled', 'cancelled', 'payment_error', 'payment_declined', 'expired'], true)) {
                    $gatewayFailedIds[] = $pid;
                    $report['failed']++;
                    $report['details'][] = ['payment_id' => $pid, 'outcome' => 'failed', 'gateway_status' => $gwStatus];
                    continue;
                }

                // Still pending / created / requires_payment_method
                $ageSec = time() - strtotime((string)($row['created_at'] ?? 'now'));
                if ($ageSec >= 3600 && in_array($gwStatus, ['created', 'requires_payment_method', 'pending'], true)) {
                    $abandonedFailedIds[] = $pid;
                    $report['failed']++;
                    $report['details'][] = ['payment_id' => $pid, 'outcome' => 'failed', 'gateway_status' => 'expired_abandoned'];
                } else {
                    self::touchReconciledAt($db, $pid);
                    $report['still_pending']++;
                    $report['details'][] = ['payment_id' => $pid, 'outcome' => 'still_pending', 'gateway_status' => $gwStatus];
                }
            } catch (\Throwable $e) {
                self::flagAttention($db, $pid, 'Reconciliation exception: ' . $e->getMessage());
                $report['flagged']++;
                $report['details'][] = ['payment_id' => $pid, 'outcome' => 'flagged', 'reason' => $e->getMessage()];
            }
        }

        if (!empty($gatewayFailedIds)) {
            $phFail = implode(',', array_fill(0, count($gatewayFailedIds), '?'));
            $db->prepare("UPDATE payments SET status = 'failed', reconciled_at = {$nowExpr}, needs_attention = 0, updated_at = {$nowExpr} WHERE id IN ({$phFail})")
               ->execute($gatewayFailedIds);
        }
        if (!empty($abandonedFailedIds)) {
            $phAb = implode(',', array_fill(0, count($abandonedFailedIds), '?'));
            $db->prepare("UPDATE payments SET status = 'failed', reconciled_at = {$nowExpr}, attention_reason = 'Abandoned checkout expired (> 60m pending on gateway)', updated_at = {$nowExpr} WHERE id IN ({$phAb})")
               ->execute($abandonedFailedIds);
        }

        return $report;
        } finally {
            if (is_resource($batchLockFp)) {
                if (!flock($batchLockFp, LOCK_UN)) {
                    error_log('[PaymentReconciliationService] Failed releasing reconciliation batch lock.');
                }
                if (!fclose($batchLockFp)) {
                    error_log('[PaymentReconciliationService] Failed closing reconciliation batch lock.');
                }
            }
        }
    }

    /**
     * Query gateway adapter for real order/payment status (supports order-only Razorpay lookups too).
     */
    private static function queryGatewayRealStatus(string $gateway, object $adapter, string $txId, string $orderId): ?array {
        if ($txId !== '') {
            $pay = $adapter->fetchPayment($txId);
            if (is_array($pay) && !empty($pay)) {
                return $pay;
            }
        }

        if ($gateway === 'razorpay' && $orderId !== '' && method_exists($adapter, 'fetchOrderPayments')) {
            $items = $adapter->fetchOrderPayments($orderId);
            if (is_array($items) && !empty($items)) {
                // Prioritize captured -> authorized -> most recent
                foreach ($items as $item) {
                    if (strtolower((string)($item['status'] ?? '')) === 'captured') {
                        return $item;
                    }
                }
                foreach ($items as $item) {
                    if (strtolower((string)($item['status'] ?? '')) === 'authorized') {
                        return $item;
                    }
                }
                return end($items) ?: null;
            }
        }

        return null;
    }

    private static function resolveGatewaySlug(array $row): string {
        $gw = strtolower(trim((string)($row['gateway'] ?? '')));
        if ($gw !== '') {
            return $gw;
        }
        $pm = strtolower((string)($row['payment_method'] ?? ''));
        if (str_contains($pm, 'stripe')) return 'stripe';
        if (str_contains($pm, 'phonepe')) return 'phonepe';
        if (str_contains($pm, 'razorpay')) return 'razorpay';
        return '';
    }

    private static function flagAttention(PDO $db, int $paymentId, string $reason): void {
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';
        if (PaymentService::tableHasColumn($db, 'payments', 'needs_attention')) {
            $db->prepare("UPDATE payments SET needs_attention = 1, attention_reason = ?, reconciled_at = {$nowExpr}, updated_at = {$nowExpr} WHERE id = ?")
               ->execute([mb_substr($reason, 0, 500), $paymentId]);
        }
        PaymentService::notifyAdminsPaymentAlert(
            'Payment Needs Attention #' . $paymentId,
            $reason,
            '/admin/payments/attention'
        );
    }

    private static function touchReconciledAt(PDO $db, int $paymentId): void {
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $nowExpr = $isSqlite ? "datetime('now')" : 'NOW()';
        if (PaymentService::tableHasColumn($db, 'payments', 'reconciled_at')) {
            $db->prepare("UPDATE payments SET reconciled_at = {$nowExpr} WHERE id = ?")->execute([$paymentId]);
        }
    }

    /**
     * Fetch all payments requiring admin attention (flagged, refund_failed, refund_pending, or stale created/pending > 10m).
     */
    public static function getPaymentsNeedingAttention(PDO $db, int $limit = 100): array {
        $lim = max(1, min(300, $limit));
        $cutoff = date('Y-m-d H:i:s', time() - 600);
        $hasAttn = class_exists('PaymentService') && PaymentService::tableHasColumn($db, 'payments', 'needs_attention');
        $attnClause = $hasAttn
            ? "p.needs_attention = 1 OR p.status IN ('refund_failed', 'refund_pending') OR (p.status IN ('created', 'pending') AND p.created_at <= :cutoff)"
            : "p.status IN ('refund_failed', 'refund_pending') OR (p.status IN ('created', 'pending') AND p.created_at <= :cutoff)";

        $stmt = $db->prepare("
            SELECT p.*, u.full_name, u.email
            FROM payments p
            LEFT JOIN users u ON p.user_id = u.id
            WHERE {$attnClause}
            ORDER BY p.updated_at DESC, p.id DESC
            LIMIT {$lim}
        ");
        $stmt->execute(['cutoff' => $cutoff]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public static function countPaymentsNeedingAttention(PDO $db): int {
        try {
            $cutoff = date('Y-m-d H:i:s', time() - 600);
            $hasAttn = class_exists('PaymentService') && PaymentService::tableHasColumn($db, 'payments', 'needs_attention');
            $attnClause = $hasAttn
                ? "needs_attention = 1 OR status IN ('refund_failed', 'refund_pending') OR (status IN ('created', 'pending') AND created_at <= :cutoff)"
                : "status IN ('refund_failed', 'refund_pending') OR (status IN ('created', 'pending') AND created_at <= :cutoff)";
            $stmt = $db->prepare("SELECT COUNT(*) FROM payments WHERE {$attnClause}");
            $stmt->execute(['cutoff' => $cutoff]);
            return (int)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            if (class_exists(\App\Core\ErrorHandler::class)) {
                \App\Core\ErrorHandler::logWarningThrowable($e, 'PaymentReconciliationService::countPaymentsNeedingAttention failed');
            } else {
                error_log('countPaymentsNeedingAttention failed: ' . $e->getMessage());
            }
            return 0;
        }
    }
}
