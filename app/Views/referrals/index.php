<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= e($dashboardUrl) ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li class="nh-c-primary nh-fw-600">Refer &amp; Earn</li>
    </ol>
</nav>

<?php $refSiteName = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', 'Job Portal'); $refRewardLabel = formatCurrency((float)$referrerReward); $refereeRewardLabel = formatCurrency((float)$refereeReward); ?>
<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Refer &amp; Earn Credits</h1>
        <p class="dashboard-subtitle">Invite friends &amp; employers using your personal link. Earn <strong><?= e($refRewardLabel) ?></strong> wallet credits per verified invitee, while they receive a <strong><?= e($refereeRewardLabel) ?></strong> bonus!</p>
    </div>
    <div>
        <a href="<?= e($dashboardUrl) ?>" class="btn btn-outline"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
    </div>
</div>

<!-- Wallet Summary Metrics -->
<div class="stats-grid nh-mb-24">
    <div class="stat-card primary">
        <div class="stat-card-icon"><i class="fas fa-wallet"></i></div>
        <div class="stat-card-value"><?= e(formatCurrency((float)$summary['balance'])) ?></div>
        <div class="stat-card-label">Available Credit Balance</div>
    </div>
    <div class="stat-card accent">
        <div class="stat-card-icon"><i class="fas fa-coins"></i></div>
        <div class="stat-card-value"><?= e(formatCurrency((float)$summary['lifetime_earned'])) ?></div>
        <div class="stat-card-label">Total Credits Earned</div>
    </div>
    <div class="stat-card info">
        <div class="stat-card-icon"><i class="fas fa-user-check"></i></div>
        <div class="stat-card-value"><?= (int)$summary['rewarded_count'] ?></div>
        <div class="stat-card-label">Successful Referrals</div>
    </div>
    <div class="stat-card warning">
        <div class="stat-card-icon"><i class="fas fa-shopping-bag"></i></div>
        <div class="stat-card-value"><?= e(formatCurrency((float)$summary['lifetime_spent'])) ?></div>
        <div class="stat-card-label">Credits Redeemed</div>
    </div>
</div>

<!-- Share Card -->
<div class="dashboard-card" style="padding:26px; margin-bottom:24px; background:linear-gradient(135deg, rgba(108,99,255,0.08), rgba(0,210,211,0.05)); border:1px solid rgba(108,99,255,0.2);">
    <div class="grid grid-2 gap-4 items-center">
        <div>
            <h3 style="font-size:18px; font-weight:800; margin:0 0 8px 0;">
                <i class="fas fa-gift nh-c-primary nh-mr-8"></i> Your Referral Invite Code: <code style="background:rgba(108,99,255,0.14); color:var(--primary); padding:3px 10px; border-radius:8px;"><?= e($summary['referral_code']) ?></code>
            </h3>
            <p style="font-size:13.5px; color:var(--text-secondary); margin:0 0 14px 0;">
                Redeem credits directly at checkout toward Candidate Profile Boosts, Featured Job Ads, or Subscription Upgrades.
            </p>
            <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                <a href="https://wa.me/?text=<?= urlencode("Join {$refSiteName} using my referral code {$summary['referral_code']} and get {$refereeRewardLabel} welcome credits: {$summary['share_url']}") ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="background:#15803d; color:#fff; border-radius:8px; font-weight:700;">
                    <i class="fab fa-whatsapp"></i> Share via WhatsApp
                </a>
                <a href="https://www.linkedin.com/sharing/share-offsite/?url=<?= urlencode($summary['share_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm" style="background:#0A66C2; color:#fff; border-radius:8px; font-weight:700;">
                    <i class="fab fa-linkedin"></i> LinkedIn
                </a>
                <a href="mailto:?subject=<?= rawurlencode("Join me on {$refSiteName}!") ?>&body=<?= rawurlencode("Sign up using my referral link and earn {$refereeRewardLabel} bonus wallet credits: {$summary['share_url']}") ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-700">
                    <i class="fas fa-envelope"></i> Email
                </a>
            </div>
        </div>
        <div>
            <label for="refShareInput" class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted nh-mb-6 nh-d-block">Shareable Invite URL</label>
            <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                <input type="text" readonly id="refShareInput" value="<?= e($summary['share_url']) ?>" aria-label="Your referral share link" class="form-control nh-flex-min-210 nh-ff-mono nh-fs-13">
                <button type="button" id="copyRefUrlBtn" class="btn btn-primary nh-ws-nowrap"><i class="fas fa-copy"></i> Copy Link</button>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2 gap-4 items-start">
    <!-- Invited Friends -->
    <div class="dashboard-card nh-p-24">
        <h3 style="font-size:16px; font-weight:700; margin:0 0 14px 0;"><i class="fas fa-user-friends nh-c-primary nh-mr-6"></i> Invited Referrals (<?= count($summary['referrals']) ?>)</h3>
        <?php if (empty($summary['referrals'])): ?>
            <p style="font-size:13px; color:var(--text-muted); text-align:center; padding:24px 0;">No referrals yet. Share your link above to start earning credits!</p>
        <?php else: ?>
            <div class="nh-ovx-auto">
                <table class="table nh-w-100 nh-fs-13">
                    <thead>
                        <tr class="nh-bb-border nh-c-muted nh-ta-left">
                            <th style="padding:8px 6px;">User</th>
                            <th style="padding:8px 6px;">Status</th>
                            <th style="padding:8px 6px; text-align:right;">Reward</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary['referrals'] as $r): ?>
                        <tr class="nh-bb-border">
                            <td style="padding:10px 6px;">
                                <div class="nh-fw-700"><?= e($r['referred_name']) ?></div>
                                <div class="nh-fs-115 nh-c-muted"><?= e(ucfirst($r['referred_role'])) ?> &bull; <?= e(function_exists('formatDate') ? formatDate((string)$r['created_at']) : date('d M Y', strtotime($r['created_at']))) ?></div>
                            </td>
                            <td style="padding:10px 6px;">
                                <span class="badge <?= match($r['status']) { 'rewarded' => 'badge-success', 'pending', 'qualified' => 'badge-warning', default => 'badge-danger' } ?>">
                                    <?= e(ucfirst($r['status'])) ?>
                                </span>
                            </td>
                            <td style="padding:10px 6px; text-align:right; font-weight:700; color:#10b981;">
                                <?= e(formatCurrency((float)$r['referrer_reward'])) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Wallet Ledger -->
    <div class="dashboard-card nh-p-24">
        <h3 style="font-size:16px; font-weight:700; margin:0 0 14px 0;"><i class="fas fa-receipt nh-c-accent nh-mr-6"></i> Wallet Credit Ledger</h3>
        <?php if (empty($summary['transactions'])): ?>
            <p style="font-size:13px; color:var(--text-muted); text-align:center; padding:24px 0;">No credit transactions yet.</p>
        <?php else: ?>
            <div class="nh-ovx-auto">
                <table class="table nh-w-100 nh-fs-13">
                    <thead>
                        <tr class="nh-bb-border nh-c-muted nh-ta-left">
                            <th style="padding:8px 6px;">Details</th>
                            <th style="padding:8px 6px; text-align:right;">Amount</th>
                            <th style="padding:8px 6px; text-align:right;">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary['transactions'] as $tx): ?>
                        <tr class="nh-bb-border">
                            <td style="padding:10px 6px;">
                                <div class="nh-fw-600"><?= e($tx['description']) ?></div>
                                <div class="nh-fs-115 nh-c-muted"><?= e(formatDateTime((string)$tx['created_at'])) ?></div>
                            </td>
                            <td style="padding:10px 6px; text-align:right; font-weight:700; color:<?= (float)$tx['amount'] >= 0 ? '#10b981' : '#ef4444' ?>;">
                                <?= (float)$tx['amount'] >= 0 ? ('+' . e(formatCurrency((float)$tx['amount']))) : e(formatCurrency((float)$tx['amount'])) ?>
                            </td>
                            <td style="padding:10px 6px; text-align:right; color:var(--text-secondary);">
                                <?= e(formatCurrency((float)$tx['balance_after'])) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
document.getElementById('copyRefUrlBtn')?.addEventListener('click', function() {
    var inp = document.getElementById('refShareInput');
    if (inp) {
        inp.select();
        navigator.clipboard?.writeText(inp.value).then(() => {
            this.innerHTML = '<i class="fas fa-check"></i> Copied!';
            setTimeout(() => { this.innerHTML = '<i class="fas fa-copy"></i> Copy Link'; }, 2000);
        });
    }
});
</script>
