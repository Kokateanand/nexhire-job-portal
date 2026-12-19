<?php
$curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
?>
<?= component('dashboard-header', [
    'title'       => 'Payments Needing Attention',
    'icon'        => 'fas fa-exclamation-triangle',
    'subtitle'    => 'Inspect failed refunds, stale pending gateway orders, late ad-hold conflicts, and unrecovered webhooks.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard'), 'icon' => 'fas fa-th-large'],
        ['label' => 'Financial Reports', 'url' => url('/admin/reports?tab=financial'), 'icon' => 'fas fa-chart-line'],
        ['label' => 'Payments Needing Attention']
    ],
    'actions'     => [
        ['label' => 'Financial Reports', 'url' => url('/admin/reports?tab=financial'), 'icon' => 'fas fa-chart-line', 'class' => 'btn btn-outline btn-sm'],
        ['label' => 'Subscriptions & Plans', 'url' => url('/admin/subscriptions'), 'icon' => 'fas fa-file-invoice-dollar', 'class' => 'btn btn-outline btn-sm'],
    ]
]) ?>

<div class="grid grid-3 gap-3 mb-3">
    <?= component('stat-card', [
        'title'   => 'Flagged / Attention Queue',
        'value'   => count($attentionPayments ?? []),
        'icon'    => 'fas fa-bell',
        'variant' => !empty($attentionPayments) ? 'danger' : 'success',
        'subtext' => 'Payments flagged as failed refund, hold conflict, or review required.'
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Stale Pending (>10 min)',
        'value'   => (int)($stalePendingCount ?? 0),
        'icon'    => 'fas fa-hourglass-half',
        'variant' => ((int)($stalePendingCount ?? 0) > 0) ? 'warning' : 'primary',
        'subtext' => 'Orders waiting >10 min for gateway confirmation.'
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Unsettled Webhooks',
        'value'   => count($failedWebhooks ?? []),
        'icon'    => 'fas fa-satellite-dish',
        'variant' => !empty($failedWebhooks) ? 'warning' : 'accent',
        'subtext' => 'Recent failed or still-processing webhook deliveries.'
    ]) ?>
</div>

<div class="glass-card nh-p-24 nh-mb-24">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-20">
        <div>
            <h2 class="nh-ff-heading nh-fs-18 nh-m-0 nh-c-text">Flagged &amp; Stale Payments</h2>
            <p class="nh-fs-13 nh-c-muted nh-mt-4 nh-mb-0">Run automated reconciliation to verify pending orders against Razorpay, Stripe, or PhonePe, retry failed refunds, or dismiss resolved alerts.</p>
        </div>
        <form method="POST" action="<?= e(url('/admin/payments/reconcile-all')) ?>" class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary btn-sm">
                <i class="fas fa-sync-alt"></i> Reconcile Pending (&gt;10m)
            </button>
        </form>
    </div>

    <?php if (empty($attentionPayments)): ?>
        <div class="nh-ta-center nh-p-40 nh-c-muted">
            <i class="fas fa-check-circle nh-fs-32 nh-mb-12 nh-c-emerald nh-d-block"></i>
            All payments are healthy. No transactions require manual attention right now.
        </div>
    <?php else: ?>
        <div class="table-responsive nh-ovx-auto">
            <table class="table nh-w-100 nh-table-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-fs-12 nh-tt-upper nh-c-muted">
                        <th scope="col" class="nh-p-12">Payment / Invoice</th>
                        <th scope="col" class="nh-p-12">User</th>
                        <th scope="col" class="nh-p-12">Amount &amp; Gateway</th>
                        <th scope="col" class="nh-p-12">Status</th>
                        <th scope="col" class="nh-p-12">Reason / Error</th>
                        <th scope="col" class="nh-p-12 nh-ta-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attentionPayments as $row): ?>
                        <?php
                        $rowSym = function_exists('currencySymbolFor') ? currencySymbolFor($row['currency'] ?? null) : $curSym;
                        $st = (string)($row['status'] ?? 'pending');
                        $badgeClass = match ($st) {
                            'paid', 'success' => 'success',
                            'refund_failed', 'refunded', 'failed' => 'error',
                            'refund_pending', 'pending', 'created' => 'warning',
                            default => 'secondary'
                        };
                        ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-12 nh-fs-13">
                                <div class="nh-fw-700 nh-ff-mono nh-c-text">#<?= (int)$row['id'] ?> — <?= e($row['transaction_id'] ?: ($row['gateway_order_id'] ?? 'N/A')) ?></div>
                                <?php if (!empty($row['invoice_number'])): ?>
                                    <div class="nh-fs-11 nh-c-primary nh-ff-mono"><?= e($row['invoice_number']) ?></div>
                                <?php endif; ?>
                                <div class="nh-fs-11 nh-c-muted"><?= e($row['entity_type'] ?? 'subscription') ?> • <?= e($row['created_at'] ?? '') ?></div>
                            </td>
                            <td class="nh-p-12 nh-fs-13">
                                <div class="nh-fw-600 nh-c-text"><?= e($row['full_name'] ?: 'Unknown User') ?></div>
                                <div class="nh-fs-12 nh-c-muted"><?= e($row['email'] ?: '—') ?></div>
                            </td>
                            <td class="nh-p-12 nh-fs-13">
                                <div class="nh-fw-700 nh-c-text"><?= e(formatCurrency((float)$row['amount'], null, $row['currency'] ?? null)) ?></div>
                                <div class="nh-fs-11 nh-c-muted"><?= e($row['gateway'] ?: ($row['payment_method'] ?: 'Unknown')) ?></div>
                            </td>
                            <td class="nh-p-12">
                                <span class="badge <?= e($badgeClass) ?>"><?= e(strtoupper(str_replace('_', ' ', $st))) ?></span>
                            </td>
                            <td class="nh-p-12 nh-fs-12 nh-c-sec">
                                <?php if (!empty($row['attention_reason'])): ?>
                                    <div class="nh-fw-600 nh-c-text"><?= e($row['attention_reason']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($row['refund_error'])): ?>
                                    <div class="nh-c-danger nh-mt-4">Refund Error: <?= e($row['refund_error']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="nh-p-12 nh-ta-right">
                                <div class="nh-d-flex nh-gap-6 nh-jc-end nh-flex-wrap">
                                    <?php if (in_array($st, ['created', 'pending'], true)): ?>
                                        <form method="POST" action="<?= e(url('/admin/payments/reconcile/' . (int)$row['id'])) ?>" class="nh-m-0">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-primary btn-xs">
                                                <i class="fas fa-search-dollar"></i> Check Gateway
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (in_array($st, ['paid', 'success', 'refund_failed'], true) && (float)$row['amount'] > 0): ?>
                                        <form method="POST" action="<?= e(url('/admin/payments/refund/' . (int)$row['id'])) ?>" class="nh-m-0" data-confirm="Process gateway refund for payment #<?= (int)$row['id'] ?> (<?= e(formatCurrency((float)$row['amount'], null, $row['currency'] ?? null)) ?>)?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="redirect_to" value="attention">
                                            <button type="submit" class="btn btn-danger btn-xs">
                                                <i class="fas fa-undo"></i> <?= $st === 'refund_failed' ? 'Retry Refund' : 'Refund' ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!empty($row['needs_attention']) && !in_array($st, ['refund_pending'], true)): ?>
                                        <form method="POST" action="<?= e(url('/admin/payments/resolve/' . (int)$row['id'])) ?>" class="nh-m-0" data-confirm="Mark payment #<?= (int)$row['id'] ?> as reviewed and clear the attention flag?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-outline btn-xs">
                                                <i class="fas fa-check"></i> Dismiss
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<div class="glass-card nh-p-24">
    <h2 class="nh-ff-heading nh-fs-18 nh-mb-16 nh-c-text">Failed / Unsettled Webhook Events</h2>
    <?php if (empty($failedWebhooks)): ?>
        <div class="nh-fs-13 nh-c-muted">No failed or stuck webhook events logged.</div>
    <?php else: ?>
        <div class="table-responsive nh-ovx-auto">
            <table class="table nh-w-100 nh-table-collapse nh-ta-left">
                <thead>
                    <tr class="nh-bb-border nh-fs-12 nh-tt-upper nh-c-muted">
                        <th scope="col" class="nh-p-12">Gateway &amp; Event ID</th>
                        <th scope="col" class="nh-p-12">Type</th>
                        <th scope="col" class="nh-p-12">Status</th>
                        <th scope="col" class="nh-p-12">Attempts</th>
                        <th scope="col" class="nh-p-12">Error</th>
                        <th scope="col" class="nh-p-12">Last Updated</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($failedWebhooks as $wh): ?>
                        <tr class="nh-bb-border">
                            <td class="nh-p-12 nh-fs-12">
                                <span class="badge secondary"><?= e(strtoupper((string)$wh['gateway'])) ?></span>
                                <div class="nh-ff-mono nh-mt-4"><?= e($wh['event_id']) ?></div>
                            </td>
                            <td class="nh-p-12 nh-fs-13"><?= e($wh['event_type'] ?: '—') ?></td>
                            <td class="nh-p-12">
                                <span class="badge <?= ($wh['status'] ?? '') === 'failed' ? 'error' : 'warning' ?>"><?= e(ucfirst((string)$wh['status'])) ?></span>
                            </td>
                            <td class="nh-p-12 nh-fs-13"><?= (int)($wh['attempts'] ?? 1) ?></td>
                            <td class="nh-p-12 nh-fs-12 nh-c-danger"><?= e($wh['error_message'] ?: '—') ?></td>
                            <td class="nh-p-12 nh-fs-12 nh-c-muted"><?= e($wh['updated_at'] ?: ($wh['created_at'] ?? '')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
