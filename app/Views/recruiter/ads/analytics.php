<div class="dashboard-container dashboard-container--medium">

    <!-- Back link & Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-24 nh-flex-wrap nh-gap-16">
        <div>
            <a href="<?= url('/recruiter/ads') ?>" class="nh-c-muted nh-td-none nh-fs-13 nh-d-iflex nh-ai-center nh-gap-6 nh-mb-8">
                <i class="fas fa-arrow-left"></i> Back to All Campaigns
            </a>
            <h1 style="font-size: 26px; font-weight: 800; color: var(--text-primary); margin: 0;">
                Campaign Analytics &amp; Performance
            </h1>
            <p style="color: var(--text-secondary); margin: 4px 0 0 0; font-size: 14px;">
                Ref: <code style="font-weight: 700; color: var(--primary); background: rgba(99,102,241,0.08); padding: 2px 8px; border-radius: 6px;"><?= e($booking['booking_reference']) ?></code>
                &bull; <?= e($booking['campaign_name'] ?: ($booking['job_title'] ?? 'Campaign #' . $booking['id'])) ?>
            </p>
        </div>

        <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
            <button type="button" class="btn btn-outline nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6" data-csp-click="openPreviewModal">
                <i class="fas fa-eye"></i> Preview Ad
            </button>

            <?php if ($booking['status'] === 'active'): ?>
                <?php if (!empty($booking['is_paused'])): ?>
                    <form action="<?= e(url('/recruiter/ads/resume/' . $booking['id'])) ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-primary nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6">
                            <i class="fas fa-play"></i> Resume Campaign
                        </button>
                    </form>
                <?php else: ?>
                    <form action="<?= e(url('/recruiter/ads/pause/' . $booking['id'])) ?>" method="POST" class="nh-m-0">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6">
                            <i class="fas fa-pause"></i> Pause Campaign
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <form action="<?= e(url('/recruiter/ads/duplicate/' . $booking['id'])) ?>" method="POST" class="nh-m-0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6" title="Clone campaign with same settings">
                    <i class="fas fa-copy"></i> Duplicate
                </button>
            </form>

            <?php if (in_array($booking['status'], ['active', 'scheduled', 'approved_pending_start'])): ?>
                <button type="button" class="btn btn-primary nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6" data-csp-click="openExtendModal">
                    <i class="fas fa-calendar-plus"></i> Extend Campaign
                </button>
            <?php endif; ?>

            <a href="<?= e(url('/recruiter/ads/invoice/' . $booking['id'])) ?>" class="btn btn-outline nh-p-8-14 nh-fs-13 nh-br-8 nh-d-iflex nh-ai-center nh-gap-6" target="_blank">
                <i class="fas fa-receipt"></i> Tax Invoice
            </a>
        </div>
    </div>

    <!-- Campaign Info Strip -->
    <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 18px 24px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.02); display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
        <div class="nh-d-flex nh-ai-center nh-gap-12">
            <div style="width: 44px; height: 44px; border-radius: 12px; background: rgba(99,102,241,0.1); display: flex; align-items: center; justify-content: center; color: var(--primary); font-size: 20px;">
                <i class="fas fa-bullhorn"></i>
            </div>
            <div>
                <div class="nh-fw-700 nh-fs-15 nh-c-text"><?= e($booking['placement_name']) ?></div>
                <div class="nh-fs-12 nh-c-muted"><?= e($booking['package_name']) ?> (<?= (int)$booking['duration_days'] ?> Days) &bull; Format: <strong><?= e(strtoupper(str_replace('_', ' ', $booking['ad_type'] ?? 'sponsored_job'))) ?></strong></div>
            </div>
        </div>

        <div class="nh-d-flex nh-gap-24 nh-ai-center nh-flex-wrap">
            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Duration Window</div>
                <div class="nh-fs-13 nh-fw-600 nh-c-text">
                    <?= e(formatDate((string)$booking['start_date'])) ?> &mdash; <?= e(formatDate((string)$booking['end_date'])) ?>
                </div>
            </div>

            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Campaign Status</div>
                <?php
                    if (!empty($booking['is_paused'])) {
                        $badgeColor = '#6b7280';
                        $badgeBg = 'rgba(107,114,128,0.12)';
                        $badgeLabel = 'Paused';
                    } else {
                        $statusColors = [
                            'active'                 => ['#047857', 'rgba(4,120,87,0.12)', 'Active & Running'],
                            'paid_pending_review'    => ['#92400e', 'rgba(146,64,14,0.14)', 'Under Moderation'],
                            'scheduled'              => ['#4338ca', 'rgba(67,56,202,0.12)', 'Scheduled'],
                            'approved_pending_start' => ['#4338ca', 'rgba(67,56,202,0.12)', 'Scheduled'],
                            'completed'              => ['#1d4ed8', 'rgba(29,78,216,0.12)', 'Completed'],
                            'cancelled'              => ['#b91c1c', 'rgba(185,28,28,0.12)', 'Cancelled'],
                            'rejected_refunded'      => ['#b91c1c', 'rgba(185,28,28,0.12)', 'Rejected (Refunded)'],
                        ];
                        $st = $statusColors[$booking['status']] ?? ['#6b7280', 'rgba(107,114,128,0.12)', ucfirst($booking['status'])];
                        $badgeColor = $st[0];
                        $badgeBg = $st[1];
                        $badgeLabel = $st[2];
                    }
                ?>
                <span class="badge" style="background: <?= e($badgeBg) ?>; color: <?= e($badgeColor) ?>; font-weight: 700; border-radius: 6px; padding: 4px 10px; font-size: 12px;">
                    <?= e($badgeLabel) ?>
                </span>
            </div>
        </div>
    </div>

    <?php if (($booking['status'] ?? '') === 'rejected_refunded'): ?>
    <div class="card" role="alert" style="border-radius: 14px; border: 1px solid rgba(185, 28, 28, 0.3); border-left: 4px solid #b91c1c; background: rgba(185, 28, 28, 0.05); padding: 18px 22px; margin-bottom: 24px;">
        <div class="nh-d-flex nh-ai-start nh-gap-12">
            <i class="fas fa-times-circle" style="color: #b91c1c; font-size: 20px; margin-top: 2px;"></i>
            <div>
                <h3 style="margin: 0 0 6px 0; font-size: 15px; font-weight: 700; color: #b91c1c;">Campaign Rejected &amp; Full Refund Issued</h3>
                <p style="margin: 0; font-size: 13.5px; color: var(--text-primary); line-height: 1.5;">
                    <?php if (!empty($booking['rejection_reason'])): ?>
                        <strong>Reason:</strong> <?= e($booking['rejection_reason']) ?><br>
                    <?php endif; ?>
                    A full refund of <strong><?= e(formatCurrency((float)($booking['total_amount'] ?? 0))) ?></strong> has been issued for this booking and the slot has been released.
                </p>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Campaign Pacing & Delivery Health Card -->
    <?php
        $durationDays = max(1, (int)$booking['duration_days']);
        $capImpressions = (int)($booking['included_impressions'] ?? 0);
        $capClicks = (int)($booking['included_clicks'] ?? 0);
        $startTimestamp = strtotime($booking['start_date']);
        $endTimestamp = strtotime($booking['end_date']);
        $nowTimestamp = time();

        $isStarted = $nowTimestamp >= $startTimestamp;
        $isFuture = $nowTimestamp < $startTimestamp;
        $isFinished = $nowTimestamp > $endTimestamp || in_array($booking['status'], ['completed', 'cancelled', 'rejected_refunded'], true);
        $elapsedDays = $isFuture ? 0 : max(1, min($durationDays, (int)ceil(($nowTimestamp - $startTimestamp) / 86400)));
        $remainingDays = max(0, (int)ceil(($endTimestamp - $nowTimestamp) / 86400));
        $timePercent = min(100, round(($elapsedDays / $durationDays) * 100));

        $deliveredImpressions = (int)$booking['impressions_count'];

        if ($capImpressions > 0) {
            $expectedDaily = round($capImpressions / $durationDays);
            $expectedToDate = round($expectedDaily * $elapsedDays);
            $deliveryPercent = min(100, round(($deliveredImpressions / $capImpressions) * 100));
            $remainingImpressions = max(0, $capImpressions - $deliveredImpressions);

            if ($isFuture) {
                $healthBadge = ['Scheduled', '#4338ca', 'rgba(67,56,202,0.12)', 'fa-clock'];
            } elseif ($deliveredImpressions >= $capImpressions) {
                $healthBadge = ['Cap Reached (Completed)', '#047857', 'rgba(4,120,87,0.12)', 'fa-check-circle'];
            } elseif ($deliveredImpressions >= ($expectedToDate * 0.85)) {
                $healthBadge = ['On Track', '#047857', 'rgba(4,120,87,0.12)', 'fa-bolt'];
            } else {
                $healthBadge = ['Under-delivering', '#92400e', 'rgba(146,64,14,0.14)', 'fa-exclamation-circle'];
            }
        } else {
            $expectedDaily = 'Continuous Rotation';
            $avgActualDaily = $elapsedDays > 0 ? round($deliveredImpressions / $elapsedDays) : 0;
            $deliveryPercent = $timePercent;
            $remainingImpressions = null;
            if ($isFuture) {
                $healthBadge = ['Scheduled', '#4338ca', 'rgba(67,56,202,0.12)', 'fa-clock'];
            } elseif ($isFinished) {
                $healthBadge = ['Duration Completed', '#1d4ed8', 'rgba(29,78,216,0.12)', 'fa-check-circle'];
            } else {
                $healthBadge = ['Active (Uncapped Duration)', '#047857', 'rgba(4,120,87,0.12)', 'fa-bolt'];
            }
        }
    ?>
    <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 22px 24px; margin-bottom: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.02);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-12">
            <div>
                <h3 class="nh-fs-16 nh-fw-800 nh-m-0 nh-d-flex nh-ai-center nh-gap-8 nh-c-text">
                    <i class="fas fa-tachometer-alt nh-c-primary"></i> Campaign Pacing &amp; Delivery Health
                </h3>
                <p style="font-size: 13px; color: var(--text-muted); margin: 3px 0 0 0;">Continuous delivery pacing protects budget and maximizes candidate exposure across the campaign lifecycle.</p>
            </div>
            <span class="badge" style="background: <?= e($healthBadge[2]) ?>; color: <?= e($healthBadge[1]) ?>; font-weight: 800; border-radius: 8px; padding: 6px 14px; font-size: 13px; display: inline-flex; align-items: center; gap: 6px;">
                <i class="fas <?= e($healthBadge[3]) ?>"></i> <?= e($healthBadge[0]) ?>
            </span>
        </div>

        <div class="nh-grid-fit-180 nh-gap-16 nh-mb-16 nh-p-16 nh-br-12 nh-b-border" style="background: var(--bg-surface, rgba(0,0,0,0.02));">
            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Delivery Model</div>
                <div class="nh-fs-14 nh-fw-700 nh-c-text nh-mt-2">
                    <?= $capImpressions > 0 ? (number_format($capImpressions) . ' Impression Cap') : 'Unlimited Duration' ?>
                </div>
            </div>
            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Expected Daily Pacing</div>
                <div class="nh-fs-14 nh-fw-700 nh-c-text nh-mt-2">
                    <?= is_numeric($expectedDaily) ? ('~' . number_format($expectedDaily) . ' views/day') : e($expectedDaily) ?>
                </div>
            </div>
            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Actual Delivered</div>
                <div class="nh-fs-14 nh-fw-700 nh-c-green nh-mt-2">
                    <?= number_format($deliveredImpressions) ?> views (<?= (int)$deliveryPercent ?>%)
                </div>
            </div>
            <div>
                <div class="nh-fs-11 nh-tt-upper nh-c-muted nh-fw-700">Remaining Schedule</div>
                <div class="nh-fs-14 nh-fw-700 nh-c-text nh-mt-2">
                    <?= (int)$remainingDays ?> Days remaining (<?= (int)$elapsedDays ?>/<?= (int)$durationDays ?> elapsed)
                </div>
            </div>
        </div>

        <!-- Progress Bars -->
        <div class="nh-d-flex nh-flex-col nh-gap-8">
            <div class="nh-d-flex nh-jc-between nh-fs-12 nh-fw-600">
                <span class="nh-c-muted">Duration Elapsed</span>
                <span class="nh-c-text"><?= (int)$timePercent ?>% (Day <?= (int)$elapsedDays ?> of <?= (int)$durationDays ?>)</span>
            </div>
            <div style="background: var(--bg-surface, rgba(0,0,0,0.06)); border-radius: 6px; height: 7px; overflow: hidden;">
                <div style="background: #3b82f6; height: 100%; width: <?= (int)$timePercent ?>%; border-radius: 6px;"></div>
            </div>

            <?php if ($capImpressions > 0): ?>
                <div class="nh-d-flex nh-jc-between nh-fs-12 nh-fw-600 nh-mt-6">
                    <span class="nh-c-muted">Impression Cap Delivered</span>
                    <span class="nh-c-green"><?= number_format($deliveredImpressions) ?> / <?= number_format($capImpressions) ?> (<?= (int)$deliveryPercent ?>%)</span>
                </div>
                <div style="background: var(--bg-surface, rgba(0,0,0,0.06)); border-radius: 6px; height: 7px; overflow: hidden;">
                    <div style="background: linear-gradient(90deg, #10b981, #059669); height: 100%; width: <?= (int)$deliveryPercent ?>%; border-radius: 6px;"></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php
        $impressions = (int)$booking['impressions_count'];
        $uniqueImpressions = (int)($booking['unique_impressions_count'] ?? 0);
        $clicks = (int)$booking['clicks_count'];
        $uniqueClicks = (int)($booking['unique_clicks_count'] ?? 0);
        $ctr = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0;
        $totalPaid = (float)$booking['total_amount'];
        $cpc = $clicks > 0 ? round($totalPaid / $clicks, 2) : 0;
    ?>

    <!-- 4 High-Level Metric Cards -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 16px; margin-bottom: 28px;">
        <div class="card" style="border-radius: 14px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.02);">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Total Impressions</span>
                <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(59,130,246,0.1); color: #3b82f6; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-eye"></i>
                </div>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--text-primary);"><?= number_format($impressions) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">
                <strong><?= number_format($uniqueImpressions) ?></strong> unique audience reaches
            </div>
        </div>

        <div class="card" style="border-radius: 14px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.02);">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Total Clicks</span>
                <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(4,120,87,0.1); color: #047857; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-mouse-pointer"></i>
                </div>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--text-primary);"><?= number_format($clicks) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">
                <strong><?= number_format($uniqueClicks) ?></strong> unique candidate redirects
            </div>
        </div>

        <div class="card" style="border-radius: 14px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.02);">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Click-Through Rate (CTR)</span>
                <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(109,40,217,0.1); color: #6d28d9; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-percentage"></i>
                </div>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--text-primary);"><?= (float)$ctr ?>%</div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">Clean bot-filtered engagement</div>
        </div>

        <div class="card" style="border-radius: 14px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.02);">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-8">
                <span class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-muted">Effective Cost Per Click</span>
                <div style="width: 32px; height: 32px; border-radius: 8px; background: rgba(180,83,9,0.1); color: #b45309; display: flex; align-items: center; justify-content: center;">
                    <i class="fas fa-coins"></i>
                </div>
            </div>
            <div style="font-size: 26px; font-weight: 800; color: var(--text-primary);"><?= e(formatCurrency($cpc)) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">Total spent: <?= e(formatCurrency($totalPaid)) ?> (incl. GST)</div>
        </div>
    </div>

    <!-- Daily Breakdown Table -->
    <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.02);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
            <h3 class="nh-fs-16 nh-fw-700 nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-calendar-day nh-c-primary"></i> Daily Performance Breakdown
            </h3>
            <span class="nh-fs-12 nh-c-muted">
                Updated continuously with 60s rate limiting
            </span>
        </div>

        <?php if (empty($dailyAnalytics)): ?>
            <div style="text-align: center; padding: 48px 16px; color: var(--text-muted);">
                <i class="fas fa-chart-line" style="font-size: 36px; margin-bottom: 12px; opacity: 0.4;"></i>
                <h4 class="nh-fs-16 nh-fw-700 nh-mb-4">No Traffic Logged Yet</h4>
                <p class="nh-maxw-400" style="font-size: 13px; margin: 0 auto">As candidates view and interact with your placement, daily impressions and clicks will be recorded here.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table nh-w-100 nh-ta-left nh-b-collapse">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--border-color); color: var(--text-muted); font-size: 12px; text-transform: uppercase;">
                            <th scope="col" class="nh-p-12-16">Date</th>
                            <th scope="col" class="nh-p-12-16">Impressions</th>
                            <th scope="col" class="nh-p-12-16">Clicks</th>
                            <th scope="col" class="nh-p-12-16">Daily CTR</th>
                            <th scope="col" style="padding: 12px 16px; width: 30%;">Performance Visual</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                            $maxDailyViews = 1;
                            foreach ($dailyAnalytics as $d) {
                                if ((int)$d['impressions'] > $maxDailyViews) $maxDailyViews = (int)$d['impressions'];
                            }
                        ?>
                        <?php foreach ($dailyAnalytics as $row): ?>
                            <?php
                                $dImp = (int)$row['impressions'];
                                $dClk = (int)$row['clicks'];
                                $dCtr = $dImp > 0 ? round(($dClk / $dImp) * 100, 2) : 0;
                                $barPercent = round(($dImp / $maxDailyViews) * 100);
                            ?>
                            <tr class="nh-bb-border nh-fs-14">
                                <td class="nh-p-14-16 nh-fw-600 nh-c-text">
                                    <?= e(formatDate((string)$row['date'])) ?>
                                </td>
                                <td class="nh-p-14-16 nh-fw-700">
                                    <?= number_format($dImp) ?>
                                </td>
                                <td class="nh-p-14-16 nh-fw-700 nh-c-green">
                                    <?= number_format($dClk) ?>
                                </td>
                                <td style="padding: 14px 16px; font-weight: 600; color: #6d28d9;">
                                    <?= (float)$dCtr ?>%
                                </td>
                                <td class="nh-p-14-16">
                                    <div style="background: var(--bg-surface, rgba(0,0,0,0.04)); border-radius: 6px; height: 8px; width: 100%; overflow: hidden; position: relative;">
                                        <div style="background: linear-gradient(90deg, #6366f1, #8b5cf6); height: 100%; width: <?= max(5, $barPercent) ?>%; border-radius: 6px;"></div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Campaign Lifecycle Audit History -->
    <div class="card" style="border-radius: 16px; border: 1px solid var(--border-color); background: var(--bg-card); padding: 24px; margin-top: 24px; box-shadow: 0 4px 12px rgba(0,0,0,0.02);">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20">
            <h3 class="nh-fs-16 nh-fw-700 nh-m-0 nh-d-flex nh-ai-center nh-gap-8">
                <i class="fas fa-history nh-c-primary"></i> Campaign Lifecycle &amp; Audit Trail
            </h3>
            <span class="nh-fs-12 nh-c-muted">
                Full immutable event audit trail
            </span>
        </div>

        <?php if (empty($statusHistory)): ?>
            <div class="nh-p-16 nh-fs-13 nh-c-muted nh-ta-center">
                No lifecycle transitions logged yet.
            </div>
        <?php else: ?>
            <div style="position: relative; padding-left: 24px; border-left: 2px solid var(--border-color); margin-left: 12px; display: flex; flex-direction: column; gap: 20px;">
                <?php foreach ($statusHistory as $hist): ?>
                    <?php
                        $actorText = !empty($hist['actor_type']) ? ucfirst($hist['actor_type']) : 'System';
                        if (!empty($hist['actor_name'])) {
                            $actorText .= ' (' . e($hist['actor_name']) . ')';
                        }
                    ?>
                    <div class="nh-pos-rel">
                        <div style="position: absolute; left: -31px; top: 3px; width: 12px; height: 12px; border-radius: 50%; background: var(--primary); border: 2px solid var(--bg-card);"></div>
                        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4 nh-flex-wrap nh-gap-6">
                            <span class="badge" style="background: rgba(99,102,241,0.12); color: var(--primary); font-weight: 700; text-transform: uppercase; font-size: 11px;">
                                <?= !empty($hist['from_status']) ? e($hist['from_status']) . ' &rarr; ' : '' ?><?= e($hist['to_status']) ?>
                            </span>
                            <span class="nh-fs-12 nh-c-muted"><?= e(formatDateTime((string)$hist['created_at'])) ?></span>
                        </div>
                        <div class="nh-fs-13 nh-fw-600 nh-c-text nh-mt-3">
                            <?= e($hist['reason'] ?: 'Status updated') ?>
                        </div>
                        <div class="nh-fs-11 nh-c-muted nh-mt-2">
                            Triggered by: <span class="nh-fw-600"><?= e($actorText) ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Campaign Controls / Cancellation Card -->
    <?php if (in_array($booking['status'], ['active', 'paid_pending_review', 'scheduled', 'approved_pending_start'])): ?>
    <div class="card" style="border-radius: 16px; border: 1px solid rgba(239,68,68,0.25); background: rgba(239,68,68,0.02); padding: 20px 24px; margin-top: 24px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 16px;">
        <div class="nh-maxw-650" >
            <div style="font-weight: 700; color: #b91c1c; font-size: 14px; display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                <i class="fas fa-exclamation-triangle"></i> Cancel Campaign &amp; Release Slot
            </div>
            <p class="nh-fs-12 nh-c-muted nh-m-0 nh-lh-15">
                Note: Cancelling an active campaign immediately releases your reserved slot back to the marketplace. As promotions are live placements, cancellations after launch are non-refundable.
            </p>
        </div>
        <form action="<?= e(url('/recruiter/ads/cancel/' . $booking['id'])) ?>" method="POST" data-confirm="Are you sure you want to cancel this campaign? Your placement will be removed immediately and its slot inventory returned to the marketplace." class="nh-m-0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-outline-danger btn-sm" style="padding: 8px 16px; font-weight: 600; font-size: 13px; border-radius: 8px; border: 1px solid #b91c1c; color: #b91c1c; background: transparent; cursor: pointer;">
                <i class="fas fa-stop-circle"></i> Cancel Campaign
            </button>
        </form>
    </div>
    <?php endif; ?>

</div>

<!-- Extend Campaign Modal -->
<div id="extendModal" role="dialog" aria-modal="true" aria-labelledby="extendModalHeading" data-csp-click="closeExtendModalBackdrop" data-csp-arg0-type="event" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:9999; align-items:center; justify-content:center; padding:16px;">
    <div class="card nh-maxw-550" style="width:100%; border-radius:16px; background:var(--bg-card); padding:26px; box-shadow:0 20px 40px rgba(0,0,0,0.25); position:relative">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:18px;">
            <h3 id="extendModalHeading" style="margin:0; font-size:18px; font-weight:800; color:var(--text-main);">
                <i class="fas fa-calendar-plus nh-c-primary nh-mr-6"></i> Extend Campaign Duration
            </h3>
            <button type="button" data-csp-click="closeExtendModal" class="nh-modal-close-44" aria-label="Close extension dialog">&times;</button>
        </div>

        <p style="font-size:13px; color:var(--text-muted); margin:0 0 16px 0;">
            Keep your promotional momentum going. Select an extension package to continue your placement consecutively after its current schedule.
        </p>

        <form action="<?= e(url('/recruiter/ads/extend/' . $booking['id'])) ?>" method="POST">
            <?= csrf_field() ?>

            <div class="form-group mb-3">
                <label for="extend_package_id" class="form-label nh-fs-13 nh-fw-700">Select Extension Package</label>
                <select id="extend_package_id" name="package_id" class="form-control nh-p-10 nh-fs-14" required>
                    <?php if (empty($availablePackages)): ?>
                        <option value="">No extension packages available for this placement</option>
                    <?php else: ?>
                        <?php
                            $modalCurSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                            $modalTaxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
                            $modalTaxMult = 1 + ($modalTaxPct / 100);
                        ?>
                        <?php foreach ($availablePackages as $pkg): ?>
                            <?php
                                $pBase = (float)$pkg['price'];
                                $pTotal = round($pBase * $modalTaxMult, 2);
                            ?>
                            <option value="<?= (int)$pkg['id'] ?>">
                                <?= e($pkg['name']) ?> &mdash; <?= (int)$pkg['duration_days'] ?> Days (<?= e(formatCurrency($pTotal)) ?> incl. GST)
                            </option>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div style="background:var(--bg-surface, rgba(0,0,0,0.03)); border-radius:10px; padding:12px 16px; margin-bottom:18px; font-size:12px; color:var(--text-muted);">
                <i class="fas fa-info-circle nh-c-primary nh-mr-4"></i>
                The extension will seamlessly start on the day after your current campaign end date (<strong><?= e(formatDate((string)($booking['end_date'] . ' + 1 day'))) ?></strong>).
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-ghost" data-csp-click="closeExtendModal">Cancel</button>
                <button type="submit" class="btn btn-primary" <?= empty($availablePackages) ? 'disabled' : '' ?>>
                    Proceed to Extension Checkout
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Sandboxed Ad Preview Modal -->
<div id="previewModal" role="dialog" aria-modal="true" aria-labelledby="previewModalHeading" data-csp-click="closePreviewModalBackdrop" data-csp-arg0-type="event" style="display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:9999; align-items:center; justify-content:center; padding:16px;">
    <div class="card nh-maxw-820" style="width:100%; max-height:90vh; overflow-y:auto; border-radius:16px; background:var(--bg-card); padding:24px; box-shadow:0 20px 40px rgba(0,0,0,0.25); position:relative">
        <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; border-bottom:1px solid var(--border-color); padding-bottom:14px; margin-bottom:18px;">
            <div>
                <h3 id="previewModalHeading" style="margin:0; font-size:18px; font-weight:800; color:var(--text-main);">
                    <i class="fas fa-eye nh-c-primary nh-mr-6"></i> Sandboxed Placement Preview
                </h3>
                <span class="nh-fs-12 nh-c-muted">
                    Previewing campaign delivery without triggering impressions or click metrics
                </span>
            </div>
            <div class="nh-d-flex nh-gap-10 nh-ai-center">
                <div style="display:flex; background:var(--bg-secondary); padding:3px; border-radius:8px; border:1px solid var(--border-color);">
                    <button type="button" id="btnPreviewDesktop" data-csp-click="setPreviewMode" data-csp-arg0="desktop" class="nh-p-5-12 nh-fs-12 nh-fw-700 nh-b-none nh-br-6 nh-bg-primary nh-c-white nh-cur-pointer" style="min-height:44px;">
                        <i class="fas fa-desktop"></i> Desktop
                    </button>
                    <button type="button" id="btnPreviewMobile" data-csp-click="setPreviewMode" data-csp-arg0="mobile" class="nh-p-5-12 nh-fs-12 nh-fw-600 nh-b-none nh-br-6 nh-bg-none nh-c-muted nh-cur-pointer" style="min-height:44px;">
                        <i class="fas fa-mobile-alt"></i> Mobile
                    </button>
                </div>
                <button type="button" data-csp-click="closePreviewModal" class="nh-modal-close-44" aria-label="Close preview dialog">&times;</button>
            </div>
        </div>

        <div id="previewContainer" style="display:flex; justify-content:center; align-items:center; padding:20px 0;">
            <div class="nh-maxw-728" id="previewFrame" style="width:100%; border-radius:10px; border:1px dashed var(--border-color); padding:16px; background:var(--bg-secondary); text-align:center; transition:all 0.3s ease">
                <?php if (!empty($booking['creative_path'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e($booking['creative_path']) ?>" alt="Ad Banner Creative" width="728" height="90" style="max-width:100%; height:auto; border-radius:6px; display:block; margin:0 auto 12px;">
                <?php endif; ?>
                <div style="font-weight:700; font-size:16px; color:var(--text-main); margin-bottom:6px;">
                    <?= e($booking['headline'] ?: ($booking['job_title'] ?? 'Campaign Headline')) ?>
                </div>
                <?php if (!empty($booking['description_text'])): ?>
                    <p style="font-size:13px; color:var(--text-muted); margin:0 0 10px 0;">
                        <?= e($booking['description_text']) ?>
                    </p>
                <?php endif; ?>
                <div class="nh-fs-12 nh-c-primary nh-fw-600">
                    <i class="fas fa-link"></i> Target: <?= e($booking['destination_url'] ?: url('/jobs/' . ($booking['job_slug'] ?? ''))) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function openExtendModal() {
    const m = document.getElementById('extendModal');
    if (m) m.style.display = 'flex';
}

function closeExtendModal() {
    const m = document.getElementById('extendModal');
    if (m) m.style.display = 'none';
}

function openPreviewModal() {
    document.getElementById('previewModal').style.display = 'flex';
}

function closePreviewModal() {
    document.getElementById('previewModal').style.display = 'none';
}

function setPreviewMode(mode) {
    const frame = document.getElementById('previewFrame');
    const btnDesk = document.getElementById('btnPreviewDesktop');
    const btnMob = document.getElementById('btnPreviewMobile');

    if (mode === 'mobile') {
        frame.style.maxWidth = '375px';
        btnMob.style.background = 'var(--primary)';
        btnMob.style.color = '#fff';
        btnDesk.style.background = 'transparent';
        btnDesk.style.color = 'var(--text-muted)';
    } else {
        frame.style.maxWidth = '728px';
        btnDesk.style.background = 'var(--primary)';
        btnDesk.style.color = '#fff';
        btnMob.style.background = 'transparent';
        btnMob.style.color = 'var(--text-muted)';
    }
}
function closeExtendModalBackdrop(e) {
    if (e && e.target && e.target.id === 'extendModal') closeExtendModal();
}

function closePreviewModalBackdrop(e) {
    if (e && e.target && e.target.id === 'previewModal') closePreviewModal();
}

if (!window.__nhAdsEscBound) {
    window.__nhAdsEscBound = true;
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            var ext = document.getElementById('extendModal');
            if (ext && ext.style.display === 'flex') closeExtendModal();
            var prev = document.getElementById('previewModal');
            if (prev && prev.style.display === 'flex') closePreviewModal();
        }
    });
}

if (window.NexHireActions) {
    window.NexHireActions.register({
        openPreviewModal: openPreviewModal,
        closePreviewModal: closePreviewModal,
        closePreviewModalBackdrop: closePreviewModalBackdrop,
        openExtendModal: openExtendModal,
        closeExtendModal: closeExtendModal,
        closeExtendModalBackdrop: closeExtendModalBackdrop,
        setPreviewMode: setPreviewMode
    });
}
</script>
