<div class="dashboard-container dashboard-container--medium">

    <!-- Page Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-28">
        <div>
            <h1 style="font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0 0 6px 0;">
                <i class="fas fa-rocket nh-c-indigo nh-mr-8"></i> Boost My Profile
            </h1>
            <p class="nh-c-sec nh-m-0 nh-fs-14">
                Get pinned to the top of recruiter searches &amp; application lists for 5x more recruiter profile views.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <form method="POST" action="<?= e(url('/seeker/billing/verify-payment')) ?>" class="nh-m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline btn-sm">
                    <i class="fas fa-sync-alt"></i> I paid but my boost is not active
                </button>
            </form>
            <div style="background: linear-gradient(135deg, rgba(99,102,241,0.1), rgba(168,85,247,0.1)); border: 1px solid rgba(99,102,241,0.2); border-radius: 12px; padding: 8px 16px; font-size: 13px; font-weight: 700; color: #6366f1; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-fire"></i> Limited to <?= (int)($placement['max_concurrent'] ?? 5) ?> Pinned Candidates Daily
            </div>
        </div>
    </div>

    <!-- Active Boost Banner if running -->
    <?php if (!empty($activeCampaigns)): ?>
        <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 20px; margin-bottom: 28px; box-shadow: 0 4px 12px rgba(0,0,0,0.03);">
            <h3 style="font-size: 16px; font-weight: 700; margin: 0 0 16px 0; display: flex; align-items: center; gap: 8px;">
                <i class="fas fa-history nh-c-primary"></i> Your Profile Boost History &amp; Status
            </h3>
            <div class="table-responsive" tabindex="0">
                <table class="table table-stacked nh-w-100 nh-b-collapse">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border-color); text-align: left; font-size: 12px; text-transform: uppercase; color: var(--text-muted);">
                            <th scope="col" class="nh-p-10-12">Reference</th>
                            <th scope="col" class="nh-p-10-12">Package</th>
                            <th scope="col" class="nh-p-10-12">Dates</th>
                            <th scope="col" class="nh-p-10-12">Views</th>
                            <th scope="col" class="nh-p-10-12">Clicks</th>
                            <th scope="col" class="nh-p-10-12">Status</th>
                            <th scope="col" class="nh-p-10-12 nh-ta-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($activeCampaigns as $c): ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-12" data-label="Reference"><code class="nh-fw-700 nh-c-primary"><?= e($c['booking_reference']) ?></code></td>
                                <td class="nh-p-12 nh-fw-600" data-label="Package"><?= e($c['package_name']) ?></td>
                                <td class="nh-p-12 nh-fs-13 nh-c-sec" data-label="Dates">
                                    <?= e(formatDate((string)$c['start_date'])) ?> &mdash; <?= e(formatDate((string)$c['end_date'])) ?>
                                </td>
                                <td class="nh-p-12 nh-fw-700" data-label="Views"><?= number_format((int)$c['impressions_count']) ?></td>
                                <td class="nh-p-12 nh-fw-700 nh-c-green" data-label="Clicks"><?= number_format((int)$c['clicks_count']) ?></td>
                                <td class="nh-p-12" data-label="Status">
                                    <?php if ($c['status'] === 'active'): ?>
                                        <span class="badge" style="background: rgba(16,185,129,0.12); color: #047857; font-weight: 700;">Active</span>
                                    <?php elseif ($c['status'] === 'paid_pending_review'): ?>
                                        <span class="badge" style="background: rgba(245,158,11,0.12); color: #92400e; font-weight: 700;">Under Review</span>
                                    <?php elseif ($c['status'] === 'rejected_refunded'): ?>
                                        <span class="badge" style="background: rgba(239,68,68,0.12); color: #b91c1c; font-weight: 700;">Rejected &amp; Refunded</span>
                                    <?php elseif ($c['status'] === 'scheduled'): ?>
                                        <span class="badge" style="background: rgba(59,130,246,0.12); color: #1d4ed8; font-weight: 700;">Scheduled</span>
                                    <?php elseif ($c['status'] === 'completed'): ?>
                                        <span class="badge" style="background: rgba(16,185,129,0.10); color: #065f46; font-weight: 700;">Completed</span>
                                    <?php elseif ($c['status'] === 'cancelled'): ?>
                                        <span class="badge" style="background: rgba(107,114,128,0.12); color: #475569; font-weight: 700;">Cancelled</span>
                                    <?php else: ?>
                                        <span class="badge" style="background: rgba(107,114,128,0.12); color: #475569; font-weight: 700;"><?= e(ucwords(str_replace('_', ' ', (string)$c['status']))) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="nh-p-12 nh-ta-right" data-label="Actions">
                                    <?php if (!empty($c['payment_id']) || in_array($c['status'], ['active', 'paid_pending_review', 'completed'])): ?>
                                        <a href="<?= e(url('/seeker/boost-profile/invoice/' . $c['id'])) ?>" class="btn btn-outline-secondary btn-sm nh-fs-12 nh-p-4-8" title="Tax Invoice" target="_blank">
                                            <i class="fas fa-file-invoice"></i> Invoice
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- Mandatory Transparency & Safety Disclaimer -->
    <div style="background: rgba(99,102,241,0.06); border: 1px solid rgba(99,102,241,0.2); border-radius: 14px; padding: 16px 20px; margin-bottom: 28px; display: flex; align-items: center; gap: 14px;">
        <i class="fas fa-info-circle nh-c-indigo nh-fs-24 nh-shrink-0"></i>
        <div class="nh-fs-13 nh-c-sec nh-lh-15">
            <strong>Platform Transparency Policy:</strong> A Profile Boost guarantees premium placement at the top of candidate browsing searches. It does not guarantee job offers, hiring decisions, or interview invitations, which remain entirely at the discretion of prospective employers.
        </div>
    </div>

    <!-- Booking Form Card -->
    <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 32px; box-shadow: 0 4px 16px rgba(0,0,0,0.03);">
        <h2 style="font-size: 18px; font-weight: 800; margin: 0 0 20px 0; color: var(--text-primary);">
            Choose Your Boost Duration
        </h2>

        <?php if (empty($packages)): ?>
            <div class="nh-ta-center nh-p-32 nh-c-muted">
                <p>Profile boost packages are currently being configured by administrators. Please check back shortly.</p>
            </div>
        <?php else: ?>

        <form action="<?= url('/seeker/boost-profile/hold') ?>" method="POST" id="boostForm">
            <?= csrf_field() ?>
            <input type="hidden" name="placement_id" value="<?= (int)($placement['id'] ?? 0) ?>">

            <!-- Package Selection Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 16px; margin-bottom: 24px;">
                <?php foreach ($packages as $idx => $pkg): ?>
                    <label style="border: 2px solid <?= $idx === 0 ? 'var(--primary)' : 'var(--border-color)' ?>; border-radius: 14px; padding: 20px; cursor: pointer; display: flex; flex-direction: column; justify-content: space-between; transition: all 0.2s;" class="pkg-card" data-csp-click="selectPkg" data-csp-arg0-type="this">
                        <div>
                            <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-12">
                                <input type="radio" name="package_id" value="<?= (int)$pkg['id'] ?>" <?= $idx === 0 ? 'checked' : '' ?> style="accent-color: var(--primary); width: 18px; height: 18px;">
                                <span class="badge" style="background: rgba(99,102,241,0.1); color: #4338ca; font-weight: 700; font-size: 11px;">
                                    <?= (int)$pkg['duration_days'] ?> Days
                                </span>
                            </div>
                            <div class="nh-fw-800 nh-fs-16 nh-c-text nh-mb-4">
                                <?= e($pkg['name']) ?>
                            </div>
                            <div class="nh-fs-12 nh-c-muted nh-lh-14">
                                Pinned top badge in recruiter search
                            </div>
                        </div>
                        <?php
                        $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                        $taxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
                        $taxLabel = rtrim(rtrim(number_format($taxPct, 2), '0'), '.');
                        ?>
                        <div class="nh-mt-16 nh-bt-border nh-pt-12">
                            <div class="nh-fs-20 nh-fw-800 nh-c-primary">
                                <?= e(formatCurrency((float)$pkg['price'])) ?>
                            </div>
                            <div class="nh-fs-11 nh-c-muted">+ <?= e($taxLabel) ?>% GST</div>
                        </div>
                    </label>
                <?php endforeach; ?>
            </div>

            <!-- Start Date Selection -->
            <div class="nh-maxw-320" style="margin-bottom: 28px">
                <label for="startDateInput" class="nh-d-block nh-fs-13 nh-fw-700 nh-c-text nh-mb-6">
                    Start Date
                </label>
                <input type="date" name="start_date" id="startDateInput" value="<?= date('Y-m-d') ?>" min="<?= date('Y-m-d') ?>" class="form-control nh-br-10 nh-p-10-14">
            </div>

            <!-- Submit Button -->
            <div>
                <button type="submit" class="btn btn-primary" style="padding: 14px 28px; font-size: 15px; font-weight: 700; border-radius: 12px; display: inline-flex; align-items: center; gap: 8px;">
                    <i class="fas fa-lock"></i> Reserve Slot &amp; Proceed to Checkout
                </button>
            </div>
        </form>

        <script nonce="<?= cspNonce() ?>">
        function selectPkg(el) {
            document.querySelectorAll('.pkg-card').forEach(function(c) {
                c.style.borderColor = 'var(--border-color)';
            });
            el.style.borderColor = 'var(--primary)';
        }
        if (window.NexHireActions) {
            window.NexHireActions.register({ selectPkg: selectPkg });
        }
        </script>

        <?php endif; ?>
    </div>

</div>
