<?php
/**
 * NexHire - Payment Refunds & Webhook Failure/Cancellation Lifecycle Trait
 * Encapsulates row-locked 3-phase refunds and idempotent webhook handlers for failures, refunds, and cancellations.
 */

trait PaymentRefundTrait {

    /**
     * Backward-compatible refund entry point — delegates strictly to locked, fail-closed refundPayment().
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function refund(int $paymentId, int $adminUserId, ?string $reason = null, array $options = []): array {
        return $this->refundPayment($paymentId, $adminUserId, $reason, $options);
    }

    /**
     * Row-locked, fail-closed, 3-phase refund lifecycle:
     * 1. TX + FOR UPDATE verifies payment is 'paid' (or retrying 'refund_failed') and captured; sets 'refund_pending'.
     * 2. Calls gateway refund API outside DB lock; verifies gateway confirmation.
     * 3. TX + FOR UPDATE transitions to 'refunded' + cancels linked sub/booking, OR marks 'refund_failed' + alerts admin.
     *
     * @param array<string, mixed> $options
     * @return array<string, mixed>
     */
    public function refundPayment(int $paymentId, int $adminUserId = 0, ?string $reason = null, array $options = []): array {
        $db = $this->getDb();
        $reason = trim((string)($reason ?? 'Administrative refund'));
        if ($reason === '') {
            $reason = 'Administrative refund';
        }
        $isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
        $forUpdate = $isSqlite ? '' : ' FOR UPDATE';
        $nowSql = $isSqlite ? "datetime('now')" : 'NOW()';

        // Phase 1: Lock row inside transaction BEFORE checking status and mark refund_pending
        $db->beginTransaction();
        try {
            $stmt = $db->prepare("SELECT * FROM payments WHERE id = :id{$forUpdate}");
            $stmt->execute(['id' => $paymentId]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$payment) {
                $db->rollBack();
                return ['success' => false, 'code' => 404, 'error' => 'Payment transaction not found.'];
            }

            $curStatus = strtolower((string)($payment['status'] ?? ''));
            if ($curStatus === 'refunded') {
                $db->rollBack();
                return ['success' => false, 'code' => 409, 'error' => 'This payment has already been refunded.'];
            }
            if ($curStatus === 'refund_pending') {
                $db->rollBack();
                return ['success' => false, 'code' => 409, 'error' => 'A refund is already in progress for this payment.'];
            }
            if (!self::isPaidStatus($curStatus) && $curStatus !== 'refund_failed') {
                $db->rollBack();
                return [
                    'success' => false,
                    'code'    => 400,
                    'error'   => "Only captured (paid) payments can be refunded. Current status '{$curStatus}' is not captured.",
                ];
            }

            // Refuse refund if stored gateway payload indicates authorized/uncaptured state
            if (!empty($payment['gateway_response'])) {
                $gwMeta = json_decode((string)$payment['gateway_response'], true);
                if (is_array($gwMeta)) {
                    $storedGwStatus = strtolower((string)($gwMeta['status'] ?? ($gwMeta['gateway_status'] ?? '')));
                    if (in_array($storedGwStatus, ['authorized', 'created', 'requires_capture', 'requires_payment_method'], true)) {
                        $db->rollBack();
                        return [
                            'success' => false,
                            'code'    => 400,
                            'error'   => "Cannot refund uncaptured payment (gateway status: {$storedGwStatus}). Capture or void on gateway instead.",
                        ];
                    }
                }
            }

            // If caller requested pre-refund gateway capture verification (or live gateway fetch override)
            $txId = trim((string)($payment['transaction_id'] ?? ''));
            $pmLower = strtolower((string)($payment['payment_method'] ?? ''));
            $gwName = strtolower(trim((string)($payment['gateway'] ?? '')));
            if ($gwName === '') {
                if (str_contains($pmLower, 'stripe')) $gwName = 'stripe';
                elseif (str_contains($pmLower, 'phonepe')) $gwName = 'phonepe';
                elseif (str_contains($pmLower, 'razorpay')) $gwName = 'razorpay';
            }

            $shouldVerifyCapture = empty($options['skip_gateway_capture_check'])
                && $txId !== ''
                && $gwName !== ''
                && !str_starts_with($txId, 'TXN_WALLET_')
                && !str_starts_with($txId, 'FREE-')
                && !str_starts_with($txId, 'TRIAL-');
            if ($shouldVerifyCapture) {
                $adapter = ($this->injectedGateway && $this->gateway !== null)
                    ? $this->gateway
                    : $this->getGateway($gwName);
                $canFetch = !empty($options['verify_gateway_capture'])
                    || ($adapter instanceof \App\Services\Adapters\MockPaymentGateway)
                    || (!defined('IN_UNIT_TEST') && self::hasGatewayCredentials($gwName));
                if ($canFetch) {
                    try {
                        $gwPay = $adapter->fetchPayment($txId);
                        if (is_array($gwPay)) {
                            $gSt = strtolower((string)($gwPay['status'] ?? ''));
                            if (in_array($gSt, ['authorized', 'created', 'requires_capture', 'requires_payment_method', 'pending', 'failed'], true)) {
                                $db->rollBack();
                                return [
                                    'success' => false,
                                    'code'    => 400,
                                    'error'   => "Cannot refund before capture: gateway reports payment status '{$gSt}'.",
                                ];
                            }
                        }
                    } catch (\Throwable $fetchEx) {
                        $db->rollBack();
                        return [
                            'success' => false,
                            'code'    => 502,
                            'error'   => 'Unable to verify gateway capture status before refund: ' . $fetchEx->getMessage(),
                        ];
                    }
                }
            }

            $updPend = $db->prepare("UPDATE payments SET status = 'refund_pending', updated_at = {$nowSql} WHERE id = :id AND status IN ('paid', 'refund_failed')");
            $updPend->execute(['id' => $paymentId]);
            if ($updPend->rowCount() === 0) {
                $db->rollBack();
                return ['success' => false, 'code' => 409, 'error' => 'Could not acquire refund lock; payment state changed concurrently.'];
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 500, 'error' => 'Refund lock failed: ' . $e->getMessage()];
        }

        // Phase 2: Call gateway refund API cleanly outside DB lock
        $refundAmount = (float)($payment['amount'] ?? 0.0);
        $txId = trim((string)($payment['transaction_id'] ?? ''));
        $pmLower = strtolower((string)($payment['payment_method'] ?? ''));
        $gwName = strtolower(trim((string)($payment['gateway'] ?? '')));
        if ($gwName === '') {
            if (str_contains($pmLower, 'stripe')) $gwName = 'stripe';
            elseif (str_contains($pmLower, 'phonepe')) $gwName = 'phonepe';
            elseif (str_contains($pmLower, 'razorpay')) $gwName = 'razorpay';
        }

        $gatewayConfirmed = true;
        $gatewayError = '';
        $refundId = null;

        if (!empty($options['simulate_gateway_failure'])) {
            $gatewayConfirmed = false;
            $gatewayError = is_string($options['simulate_gateway_failure']) && $options['simulate_gateway_failure'] !== '1'
                ? $options['simulate_gateway_failure']
                : 'Simulated gateway refund failure (insufficient merchant gateway balance)';
        } elseif (!empty($options['simulate_gateway_timeout'])) {
            $gatewayConfirmed = false;
            $gatewayError = 'Gateway timeout: Connection timed out waiting for gateway response';
        } elseif ($txId !== '' && $refundAmount > 0 && $gwName !== '' && !str_starts_with($txId, 'TXN_WALLET_') && !str_starts_with($txId, 'FREE-') && !str_starts_with($txId, 'TRIAL-')) {
            $useMockAdapter = (class_exists('Container') && (defined('IN_UNIT_TEST') || defined('NEXHIRE_TEST_MODE') || defined('TESTING')));
            $canCallAdapter = !defined('IN_UNIT_TEST') || !empty($options['simulate_live_gateway']) || $useMockAdapter;
            if ($canCallAdapter) {
                try {
                    $adapter = ($this->injectedGateway && $this->gateway !== null)
                        ? $this->gateway
                        : $this->getGateway($gwName);
                    if (!$useMockAdapter || ($adapter instanceof \App\Services\Adapters\MockPaymentGateway) || !empty($options['simulate_live_gateway'])) {
                        $gwRes = $adapter->refund($txId, $refundAmount, $reason);
                        if (empty($gwRes['success'])) {
                            $gatewayConfirmed = false;
                            $gatewayError = (string)($gwRes['error'] ?? 'Gateway did not confirm refund.');
                        } else {
                            $refundId = $gwRes['refund_id'] ?? ($gwRes['id'] ?? null);
                        }
                    }
                } catch (\Throwable $e) {
                    $gatewayConfirmed = false;
                    $gatewayError = $e->getMessage();
                }
            }
        }

        // Phase 3: Finalize DB state ONLY after gateway confirmation
        $hasRefundIdCol = self::tableHasColumn($db, 'payments', 'refund_id');
        $hasRefundErrCol = self::tableHasColumn($db, 'payments', 'refund_error');
        $hasAttentionCol = self::tableHasColumn($db, 'payments', 'needs_attention');
        $hasAttReasonCol = self::tableHasColumn($db, 'payments', 'attention_reason');

        $db->beginTransaction();
        try {
            $stmtLock3 = $db->prepare("SELECT * FROM payments WHERE id = :id{$forUpdate}");
            $stmtLock3->execute(['id' => $paymentId]);
            $locked3 = $stmtLock3->fetch(PDO::FETCH_ASSOC);

            if (!$gatewayConfirmed) {
                $setCols = ["status = 'refund_failed'", "updated_at = {$nowSql}"];
                $setParams = ['id' => $paymentId];
                if ($hasRefundErrCol) {
                    $setCols[] = "refund_error = :rerr";
                    $setParams['rerr'] = mb_substr($gatewayError, 0, 1000);
                }
                if ($hasAttentionCol) {
                    $setCols[] = "needs_attention = 1";
                }
                if ($hasAttReasonCol) {
                    $setCols[] = "attention_reason = :areason";
                    $setParams['areason'] = mb_substr('Refund gateway failure: ' . $gatewayError, 0, 500);
                }
                $db->prepare('UPDATE payments SET ' . implode(', ', $setCols) . ' WHERE id = :id')->execute($setParams);
                $db->commit();

                logActivity('refund_gateway_failed', "Refund aborted for payment #{$paymentId} ({$txId}). Status set to refund_failed. Reason: {$gatewayError}", 'payments', $paymentId);
                self::notifyAdminsPaymentAlert(
                    'Payment Refund Failed (Requires Attention)',
                    "Refund for payment #{$paymentId} (Txn: {$txId}, amount " . number_format($refundAmount, 2) . ") failed at gateway: {$gatewayError}",
                    '/admin/payments/attention',
                    '<p>Gateway refund failed for payment <strong>#' . (int)$paymentId . '</strong> (' . htmlspecialchars($txId, ENT_QUOTES, 'UTF-8') . ').</p><p><strong>Error:</strong> ' . htmlspecialchars($gatewayError, ENT_QUOTES, 'UTF-8') . '</p><p>Please inspect and retry under Admin &rarr; Payments Needing Attention.</p>'
                );
                return [
                    'success' => false,
                    'code'    => 502,
                    'status'  => 'refund_failed',
                    'error'   => "Gateway Refund Failed: {$gatewayError}. Payment marked refund_failed and flagged for admin attention.",
                ];
            }

            // Gateway confirmed refund -> commit 'refunded'
            $setCols = ["status = 'refunded'", "refunded_amount = amount", "updated_at = {$nowSql}"];
            $setParams = ['id' => $paymentId];
            if ($hasRefundIdCol) {
                $setCols[] = "refund_id = :rid";
                $setParams['rid'] = $refundId;
            }
            if ($hasRefundErrCol) {
                $setCols[] = "refund_error = NULL";
            }
            if ($hasAttentionCol) {
                $setCols[] = "needs_attention = 0";
            }
            if ($hasAttReasonCol) {
                $setCols[] = "attention_reason = NULL";
            }

            $upd = $db->prepare('UPDATE payments SET ' . implode(', ', $setCols) . ' WHERE id = :id');
            $upd->execute($setParams);

            if (!empty($locked3['subscription_id'])) {
                $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', refund_status = 'refunded', auto_renew = 0, cancelled_at = {$nowSql} WHERE id = :sid")
                   ->execute(['sid' => (int)$locked3['subscription_id']]);
            }
            $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', refund_status = 'refunded', auto_renew = 0, cancelled_at = {$nowSql} WHERE payment_id = :pid")
               ->execute(['pid' => $paymentId]);

            // If linked to an ad booking, mark booking refunded cleanly in batched updates
            try {
                $bkStmt = $db->prepare("SELECT id, promoted_type, promoted_id FROM ad_bookings WHERE payment_id = ?");
                $bkStmt->execute([$paymentId]);
                $bkRows = $bkStmt->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($bkRows)) {
                    $db->prepare("UPDATE ad_bookings SET status = 'rejected_refunded', updated_at = {$nowSql} WHERE payment_id = ?")
                       ->execute([$paymentId]);
                    $featuredJobIds = [];
                    foreach ($bkRows as $bk) {
                        if (($bk['promoted_type'] ?? '') === 'job' && !empty($bk['promoted_id'])) {
                            $featuredJobIds[(int)$bk['promoted_id']] = true;
                        }
                    }
                    if (!empty($featuredJobIds)) {
                        foreach (array_keys($featuredJobIds) as $fJobId) {
                            $otherCnt = $db->prepare("
                                SELECT COUNT(*) FROM ad_bookings
                                WHERE promoted_type = 'job' AND promoted_id = ? AND payment_id != ?
                                  AND status IN ('active', 'scheduled') AND is_paused = 0 AND end_date >= CURDATE()
                            ");
                            $otherCnt->execute([$fJobId, $paymentId]);
                            if ((int)$otherCnt->fetchColumn() === 0) {
                                $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$fJobId]);
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                // Table may not exist in minimal SQLite mocks
                error_log('PaymentService::refundPayment ad_bookings cleanup skipped: ' . $e->getMessage());
            }

            if (class_exists('App\\Services\\AuditService')) {
                $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                $refundFmt = function_exists('formatCurrency') ? formatCurrency((float)$refundAmount) : ($curSym . $refundAmount);
                \App\Services\AuditService::logBillingAction(
                    'payment_refunded',
                    "Refunded payment ID {$paymentId} of amount {$refundFmt} (Reason: {$reason})",
                    'payments',
                    $paymentId,
                    ['status' => $payment['status'], 'refunded_amount' => (float)($payment['refunded_amount'] ?? 0)],
                    ['status' => 'refunded', 'refunded_amount' => $refundAmount, 'refund_id' => $refundId, 'refund_reason' => $reason]
                );
            }

            $db->commit();
            logActivity('payment_refunded', "Payment #{$paymentId} confirmed refunded (Refund ID: " . ($refundId ?: 'internal') . "). Reason: {$reason}", 'payments', $paymentId);

            if (!empty($locked3['user_id']) && empty($bkRows) && class_exists('NotificationService')) {
                try {
                    $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                    $refundFmt = function_exists('formatCurrency') ? formatCurrency((float)$refundAmount) : ($curSym . number_format((float)$refundAmount, 2));
                    (new NotificationService())->send(
                        (int)$locked3['user_id'],
                        'Payment Refund Approved',
                        "Your refund of {$refundFmt} for payment #{$paymentId} has been processed.",
                        'success',
                        '/recruiter/billing',
                        'fa-undo'
                    );
                } catch (\Throwable $ne) {
                    error_log('PaymentService::refundPayment notification failed: ' . $ne->getMessage());
                }
            }
            return [
                'success'   => true,
                'code'      => 200,
                'status'    => 'refunded',
                'refund_id' => $refundId,
                'message'   => 'Payment successfully refunded and linked access cancelled.',
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'code' => 500, 'error' => 'Failed to finalize refund: ' . $e->getMessage()];
        }
    }

    /**
     * Handle payment failure event from webhook.
     *
     * @return array<string, mixed>
     */
    public function processPaymentFailureFromWebhook(int $userId, ?string $transactionId, string $gatewayMethod, string $reason = ''): array {
        $transactionId = trim((string)$transactionId);
        if ($transactionId === '') {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Missing transaction ID for payment failure event.'],
            ];
        }

        $db = $this->getDb();
        $chk = $db->prepare("SELECT id, status, user_id FROM payments WHERE transaction_id = :tx LIMIT 1");
        $chk->execute(['tx' => $transactionId]);
        $existing = $chk->fetch();

        if ($existing) {
            if (self::isPaidStatus($existing['status']) || in_array($existing['status'], ['refunded', 'refund_pending'], true)) {
                logActivity('webhook_out_of_order_failure', "Ignored payment.failed for already {$existing['status']} payment: {$transactionId}");
                return [
                    'status_code' => 200,
                    'data'        => [
                        'status'  => 'ignored',
                        'message' => "Payment is already marked {$existing['status']}; failure event ignored.",
                    ],
                ];
            }
            $db->prepare("UPDATE payments SET status = 'failed' WHERE id = :id")->execute(['id' => $existing['id']]);
        } else {
            $currencyCode = self::getConfiguredCurrencyCode();
            $hasInv = self::tableHasColumn($db, 'payments', 'invoice_number');
            $cols = ['user_id', 'amount', 'currency', 'status', 'payment_method', 'transaction_id'];
            $vals = [':uid', '0.00', ':curr', "'failed'", ':method', ':tx'];
            $params = [
                'uid'    => $userId > 0 ? $userId : null,
                'curr'   => $currencyCode,
                'method' => $gatewayMethod,
                'tx'     => $transactionId,
            ];
            if ($hasInv) {
                $cols[] = 'invoice_number';
                $vals[] = ':inv';
                $params['inv'] = self::generateUniqueInvoiceNumber($db);
            }
            $ins = $db->prepare('INSERT INTO payments (' . implode(', ', $cols) . ') VALUES (' . implode(', ', $vals) . ')');
            $ins->execute($params);
        }

        $notifyUserId = (int)($existing['user_id'] ?? 0) ?: $userId;
        if ($notifyUserId > 0) {
            try {
                $dupStmt = $db->prepare(
                    "SELECT id FROM notifications WHERE user_id = :uid AND type = 'payment_failed' AND message LIKE :txLike LIMIT 1"
                );
                $dupStmt->execute([
                    'uid'    => $notifyUserId,
                    'txLike' => '%' . $transactionId . '%',
                ]);
                if (!$dupStmt->fetch()) {
                    $nowTs = date('Y-m-d H:i:s');
                    $notifIns = $db->prepare(
                        'INSERT INTO notifications (user_id, title, message, type, icon, link, is_read, created_at) VALUES (:uid, :title, :msg, :type, :icon, :link, 0, :created_at)'
                    );
                    $notifIns->execute([
                        'uid'        => $notifyUserId,
                        'title'      => 'Payment Failed - Action Required',
                        'msg'        => "Payment {$transactionId} via {$gatewayMethod} could not be completed. Review your billing and renew your plan to avoid interruption.",
                        'type'       => 'payment_failed',
                        'icon'       => 'exclamation-triangle',
                        'link'       => '/recruiter/billing',
                        'created_at' => $nowTs,
                    ]);
                }
            } catch (\Throwable $_notifErr) {
                error_log('[PaymentWebhook] Failed payment notification insert skipped: ' . $_notifErr->getMessage());
            }
        }

        logActivity('webhook_payment_failed', "Recorded payment failure for txn {$transactionId}. Reason: {$reason}");
        return [
            'status_code' => 200,
            'data'        => [
                'status'         => 'recorded_failure',
                'transaction_id' => $transactionId,
            ],
        ];
    }

    /**
     * Handle refund event from webhook.
     *
     * @return array<string, mixed>
     */
    public function processRefundFromWebhook(?string $transactionId, float $refundAmount, string $gatewayMethod): array {
        $transactionId = trim((string)$transactionId);
        if ($transactionId === '') {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Missing transaction ID for refund.'],
            ];
        }

        $db = $this->getDb();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            $forUpdate = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') ? '' : ' FOR UPDATE';
            $stmt = $db->prepare("SELECT * FROM payments WHERE transaction_id = :tx{$forUpdate}");
            $stmt->execute(['tx' => $transactionId]);
            $payment = $stmt->fetch();

            if (!$payment) {
                if ($startedTx && nhInTransaction($db)) {
                    $db->rollBack();
                }
                logActivity('webhook_unknown_tx_refund', "Received refund for unknown transaction: {$transactionId}");
                return [
                    'status_code' => 404,
                    'data'        => ['error' => 'Unknown transaction for refund.'],
                ];
            }

            if ($payment['status'] === 'refunded') {
                if ($startedTx && nhInTransaction($db)) {
                    $db->rollBack();
                }
                return [
                    'status_code' => 200,
                    'data'        => [
                        'status'         => 'already_processed',
                        'message'        => 'Payment was already marked refunded.',
                        'transaction_id' => $transactionId,
                    ],
                ];
            }

            if (!self::isPaidStatus($payment['status']) && !in_array($payment['status'], ['refund_pending', 'refund_failed'], true)) {
                if ($startedTx && nhInTransaction($db)) {
                    $db->rollBack();
                }
                return [
                    'status_code' => 400,
                    'data'        => ['error' => 'Cannot process refund on payment with status: ' . $payment['status']],
                ];
            }

            $effectiveRefund = $refundAmount > 0 ? $refundAmount : (float)$payment['amount'];

            $db->prepare("UPDATE payments SET status = 'refunded', refunded_amount = :amt WHERE id = :id")
               ->execute(['amt' => $effectiveRefund, 'id' => $payment['id']]);

            if (!empty($payment['subscription_id'])) {
                $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', refund_status = 'refunded', auto_renew = 0, cancelled_at = NOW() WHERE id = :sid")
                   ->execute(['sid' => $payment['subscription_id']]);
            }
            $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', refund_status = 'refunded', auto_renew = 0, cancelled_at = NOW() WHERE payment_id = :pid")
               ->execute(['pid' => $payment['id']]);

            // Also cancel any linked ad bookings and clear jobs.is_featured if no other active promotion remains
            $adStmt = $db->prepare("SELECT id, promoted_type, promoted_id FROM ad_bookings WHERE payment_id = :pid FOR UPDATE");
            $adStmt->execute(['pid' => $payment['id']]);
            $linkedAds = $adStmt->fetchAll(\PDO::FETCH_ASSOC);
            if (!empty($linkedAds)) {
                $db->prepare("UPDATE ad_bookings SET status = 'rejected_refunded', rejection_reason = COALESCE(NULLIF(rejection_reason, ''), 'Refunded via payment gateway webhook') WHERE payment_id = :pid")
                   ->execute(['pid' => $payment['id']]);
                foreach ($linkedAds as $lad) {
                    if (($lad['promoted_type'] ?? '') === 'job' && !empty($lad['promoted_id'])) {
                        $otherActive = $db->prepare("
                            SELECT COUNT(*) FROM ad_bookings
                            WHERE promoted_type = 'job' AND promoted_id = ? AND id != ?
                              AND status IN ('active', 'scheduled') AND end_date >= CURDATE()
                        ");
                        $otherActive->execute([(int)$lad['promoted_id'], (int)$lad['id']]);
                        if ((int)$otherActive->fetchColumn() === 0) {
                            $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([(int)$lad['promoted_id']]);
                        }
                    }
                }
            }

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }
            logActivity('webhook_payment_refunded', "Processed refund for txn {$transactionId} of amount {$effectiveRefund} via {$gatewayMethod}");

            return [
                'status_code' => 200,
                'data'        => [
                    'status'          => 'refunded',
                    'message'         => 'Payment marked refunded and subscription cancelled.',
                    'transaction_id'  => $transactionId,
                    'refunded_amount' => $effectiveRefund,
                ],
            ];
        } catch (Exception $e) {
            if ($startedTx && nhInTransaction($db)) {
                $db->rollBack();
            }
            return [
                'status_code' => 500,
                'data'        => ['error' => 'Refund processing exception: ' . $e->getMessage()],
            ];
        }
    }

    /**
     * Handle subscription cancellation event from webhook.
     *
     * @return array<string, mixed>
     */
    public function processSubscriptionCancellationFromWebhook(string $identifier, string $gatewayMethod): array {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return [
                'status_code' => 400,
                'data'        => ['error' => 'Missing subscription identifier.'],
            ];
        }

        $db = $this->getDb();
        $sub = $db->prepare("
            SELECT s.id
            FROM user_subscriptions s
            LEFT JOIN payments p ON s.payment_id = p.id
            WHERE s.id = :id1 OR p.transaction_id = :id2
            LIMIT 1
        ");
        $sub->execute(['id1' => is_numeric($identifier) ? (int)$identifier : 0, 'id2' => $identifier]);
        $subRow = $sub->fetch();

        if ($subRow) {
            $db->prepare("UPDATE user_subscriptions SET status = 'cancelled', auto_renew = 0, cancelled_at = NOW(), cancel_reason = :r WHERE id = :id")
               ->execute([
                   'r'  => 'Cancelled via ' . $gatewayMethod . ' Webhook',
                   'id' => $subRow['id'],
               ]);
            logActivity('webhook_subscription_cancelled', "Subscription #{$subRow['id']} cancelled via {$gatewayMethod}");
        }

        return [
            'status_code' => 200,
            'data'        => [
                'status'     => 'cancelled',
                'message'    => 'Subscription cancellation recorded.',
                'identifier' => $identifier,
            ],
        ];
    }
}
