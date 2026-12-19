<?= component('dashboard-header', [
    'title'    => 'Referrals, Credit Wallets & Push Health',
    'icon'     => 'fas fa-gift',
    'subtitle' => 'Moderate referral rewards, inspect wallet credit ledger flows, issue manual adjustments, and monitor live Web Push subscriptions.',
    'actions'  => [
        ['label' => 'Reward & Push Settings', 'url' => url('/admin/customization?tab=growth_pwa'), 'icon' => 'fas fa-sliders-h', 'class' => 'btn btn-primary'],
    ]
]) ?>

<div class="grid grid-4 gap-3 nh-mb-24">
    <?= component('stat-card', [
        'title'   => 'Total Referrals',
        'value'   => (int)($kpis['total_referrals'] ?? 0),
        'icon'    => 'fas fa-user-plus',
        'variant' => 'primary',
        'glass'   => true
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Rewarded Referrals',
        'value'   => (int)($kpis['rewarded_refs'] ?? 0),
        'icon'    => 'fas fa-award',
        'variant' => 'success',
        'glass'   => true
    ]) ?>
    <?php $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹'; ?>
    <?= component('stat-card', [
        'title'   => 'Outstanding Wallet Float',
        'value'   => formatCurrency((float)($kpis['wallet_float'] ?? 0), 2),
        'icon'    => 'fas fa-wallet',
        'variant' => 'accent',
        'glass'   => true
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Active Web Push Devices',
        'value'   => (int)($kpis['active_push_devices'] ?? 0),
        'icon'    => 'fas fa-bell',
        'variant' => 'info',
        'glass'   => true
    ]) ?>
</div>

<div class="grid grid-2 gap-4 items-start nh-mb-24">
    <!-- Manual Wallet Credit Adjustment -->
    <div class="glass-card nh-p-24 nh-b-border">
        <h3 style="margin:0 0 8px 0; font-size:17px; font-weight:700; color:var(--text-primary);">
            <i class="fas fa-coins nh-c-amber nh-mr-6"></i> Manual Credit Wallet Adjustment
        </h3>
        <p style="font-size:13px; color:var(--text-muted); margin:0 0 16px 0;">
            Grant promotional credits (positive amount) or claw back abused credits (negative amount) for any Seeker or Recruiter account.
        </p>
        <form method="POST" action="<?= url('/admin/referrals/adjust-wallet') ?>">
            <?= csrf_field() ?>
            <div class="form-group nh-mb-14">
                <label for="refAdjustUser" class="form-label nh-fw-600 nh-fs-13">User ID or Registered Email</label>
                <input id="refAdjustUser" type="text" name="user_identifier" required class="form-control" placeholder="e.g. 42 or candidate@example.com">
            </div>
            <div class="form-group nh-mb-14">
                <label for="refAdjustAmount" class="form-label nh-fw-600 nh-fs-13">Credit Delta (<?= e($curSym) ?> — negative to deduct)</label>
                <input id="refAdjustAmount" type="number" step="0.01" name="amount" required class="form-control" placeholder="e.g. 150 or -50">
            </div>
            <div class="form-group nh-mb-16">
                <label for="refAdjustReason" class="form-label nh-fw-600 nh-fs-13">Audit Reason</label>
                <input id="refAdjustReason" type="text" name="reason" required class="form-control" placeholder="e.g. Goodwill promotional bonus / Abuse clawback">
            </div>
            <button type="submit" class="btn btn-primary nh-w-100">
                <i class="fas fa-check-circle"></i> Apply Wallet Adjustment
            </button>
        </form>
    </div>

    <!-- Active Program Summary -->
    <div class="glass-card nh-p-24 nh-b-border">
        <h3 style="margin:0 0 12px 0; font-size:17px; font-weight:700; color:var(--text-primary);">
            <i class="fas fa-sliders-h nh-c-primary nh-mr-6"></i> Active Program Policy
        </h3>
        <div class="nh-d-flex nh-flex-col nh-gap-10 nh-fs-135">
            <div style="display:flex; justify-content:space-between; padding-bottom:8px; border-bottom:1px solid var(--border-color);">
                <span class="nh-c-muted">Referral Program Status</span>
                <strong><?= getSetting('referral_program_enabled', '1') === '1' ? 'Enabled' : 'Paused' ?></strong>
            </div>
            <div style="display:flex; justify-content:space-between; padding-bottom:8px; border-bottom:1px solid var(--border-color);">
                <span class="nh-c-muted">Qualification Trigger</span>
                <strong><?= e(ucfirst(getSetting('referral_reward_trigger', 'verified'))) ?> Account</strong>
            </div>
            <div style="display:flex; justify-content:space-between; padding-bottom:8px; border-bottom:1px solid var(--border-color);">
                <span class="nh-c-muted">Referrer / Welcome Bonus</span>
                <strong><?= e(formatCurrency((float)getSetting('referral_referrer_reward', '100'), 0)) ?> / <?= e(formatCurrency((float)getSetting('referral_referee_reward', '50'), 0)) ?></strong>
            </div>
            <div style="display:flex; justify-content:space-between; padding-bottom:8px; border-bottom:1px solid var(--border-color);">
                <span class="nh-c-muted">Monthly Cap &amp; Max Discount</span>
                <strong><?= e(getSetting('referral_max_monthly_per_user', '20')) ?>/mo &bull; <?= e(getSetting('wallet_max_checkout_discount_pct', '100')) ?>% cap</strong>
            </div>
            <div class="nh-d-flex nh-jc-between">
                <span class="nh-c-muted">Pending Referrals Awaiting Check</span>
                <strong><?= (int)($kpis['pending_refs'] ?? 0) ?></strong>
            </div>
        </div>
    </div>
</div>

<!-- Referral Attribution & Moderation Table -->
<div class="glass-card nh-p-24 nh-b-border nh-mb-24">
    <h3 style="margin:0 0 16px 0; font-size:17px; font-weight:700;">
        <i class="fas fa-user-friends nh-c-primary nh-mr-6"></i> Referral Signups &amp; Moderation Queue
    </h3>
    <?php if (empty($referrals)): ?>
        <div class="nh-ta-center nh-p-32 nh-c-muted">No referrals recorded yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Referrer</th>
                        <th>Referred User</th>
                        <th>Code</th>
                        <th>Status</th>
                        <th>Bonus Issued</th>
                        <th>Date</th>
                        <th class="nh-ta-right">Moderation</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($referrals as $r): ?>
                        <?php
                        $badge = match ($r['status']) {
                            'rewarded'  => 'badge-success',
                            'qualified' => 'badge-info',
                            'rejected'  => 'badge-danger',
                            default     => 'badge-warning',
                        };
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($r['referrer_name']) ?></strong>
                                <div class="nh-fs-12 nh-c-muted"><?= e($r['referrer_email']) ?></div>
                            </td>
                            <td>
                                <strong><?= e($r['referred_name']) ?></strong> (<?= e($r['referred_role']) ?>)
                                <div class="nh-fs-12 nh-c-muted"><?= e($r['referred_email']) ?></div>
                            </td>
                            <td><code><?= e($r['referral_code'] ?? '') ?></code></td>
                            <td><span class="badge <?= e($badge) ?>"><?= e(ucfirst((string)$r['status'])) ?></span></td>
                            <td><?= e(formatCurrency((float)($r['referrer_reward'] ?? 0), 0)) ?> / <?= e(formatCurrency((float)($r['referee_reward'] ?? 0), 0)) ?></td>
                            <td class="nh-fs-125 nh-c-muted"><?= e(formatDate((string)$r['created_at'])) ?></td>
                            <td class="nh-ta-right nh-ws-nowrap">
                                <?php if (in_array($r['status'], ['pending', 'qualified'], true)): ?>
                                    <form method="POST" action="<?= e(url('/admin/referrals/moderate/' . (int)$r['id'])) ?>" class="nh-d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="decision" value="approve">
                                        <button type="submit" class="btn btn-sm btn-success nh-br-6">Approve</button>
                                    </form>
                                    <form method="POST" action="<?= e(url('/admin/referrals/moderate/' . (int)$r['id'])) ?>" class="nh-d-inline" data-confirm="Reject this referral?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="decision" value="reject">
                                        <button type="submit" class="btn btn-sm btn-danger nh-br-6">Reject</button>
                                    </form>
                                <?php else: ?>
                                    <span class="nh-fs-12 nh-c-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Credit Ledger Audit Log -->
<div class="glass-card nh-p-24 nh-b-border">
    <h3 style="margin:0 0 16px 0; font-size:17px; font-weight:700;">
        <i class="fas fa-receipt nh-c-green nh-mr-6"></i> Recent Credit Ledger Transactions
    </h3>
    <?php if (empty($transactions)): ?>
        <div class="nh-ta-center nh-p-32 nh-c-muted">No wallet credit transactions yet.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th>Amount</th>
                        <th>Balance After</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                        <tr>
                            <td>
                                <strong><?= e($t['full_name']) ?></strong>
                                <div class="nh-fs-12 nh-c-muted"><?= e($t['email']) ?></div>
                            </td>
                            <td><span class="badge badge-secondary"><?= e($t['type'] ?? '') ?></span></td>
                            <td class="nh-fs-13"><?= e($t['description']) ?></td>
                            <td style="font-weight:700; color:<?= (float)$t['amount'] >= 0 ? '#059669' : '#dc2626' ?>;">
                                <?= (float)$t['amount'] >= 0 ? ('+' . e(formatCurrency((float)$t['amount']))) : e(formatCurrency((float)$t['amount'])) ?>
                            </td>
                            <td><?= e(formatCurrency((float)$t['balance_after'])) ?></td>
                            <td class="nh-fs-125 nh-c-muted"><?= e(formatDateTime((string)$t['created_at'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
