<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/seeker/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li><a href="<?= url('/seeker/applications') ?>" class="nh-c-sec nh-td-none">Applications</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li class="nh-c-primary nh-fw-600">My Interviews</li>
    </ol>
</nav>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">My Interviews</h1>
        <p class="dashboard-subtitle">Track your upcoming and past interview calls, join video conference rooms, and review recruiter notes.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/jobs') ?>" class="btn btn-outline"><i class="fas fa-search"></i> Browse More Jobs</a>
        <a href="<?= url('/seeker/applications') ?>" class="btn btn-secondary"><i class="fas fa-paper-plane"></i> My Applications</a>
    </div>
</div>

<!-- Quick Statistics -->
<div class="stats-grid nh-mb-24">
    <div class="stat-card primary">
        <div class="stat-card-icon"><i class="fas fa-video"></i></div>
        <div class="stat-card-value"><?= count($upcoming) ?></div>
        <div class="stat-card-label">Upcoming Interviews</div>
    </div>
    <div class="stat-card accent">
        <div class="stat-card-icon"><i class="fas fa-history"></i></div>
        <div class="stat-card-value"><?= count($past) ?></div>
        <div class="stat-card-label">Completed / Past</div>
    </div>
    <div class="stat-card info">
        <div class="stat-card-icon"><i class="fas fa-calendar-check"></i></div>
        <div class="stat-card-value"><?= (int)$totalCount ?></div>
        <div class="stat-card-label">Total Scheduled</div>
    </div>
</div>

<!-- Tabs for Upcoming vs Past -->
<div class="dashboard-card mb-4 nh-p-10-20">
    <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
        <button type="button" class="btn btn-sm iv-tab-btn active" id="tabBtnUpcoming" data-csp-click="switchInterviewTab" data-csp-arg0="upcoming" style="border-radius:20px; font-weight:700; padding:8px 18px;">
            <i class="fas fa-calendar-alt"></i> Upcoming (<?= count($upcoming) ?>)
        </button>
        <button type="button" class="btn btn-ghost btn-sm iv-tab-btn" id="tabBtnPast" data-csp-click="switchInterviewTab" data-csp-arg0="past" style="border-radius:20px; font-weight:600; padding:8px 18px;">
            <i class="fas fa-history"></i> Past &amp; Completed (<?= count($past) ?>)
        </button>
    </div>
</div>

<!-- UPCOMING TAB CONTENT -->
<div id="sectionUpcoming" class="interview-section">
    <?php if (empty($upcoming)): ?>
        <div class="dashboard-card" style="text-align:center; padding:60px 20px;">
            <div style="width:70px; height:70px; border-radius:50%; background:rgba(108,99,255,0.08); color:var(--primary); display:inline-flex; align-items:center; justify-content:center; font-size:28px; margin-bottom:16px;">
                <i class="fas fa-calendar-plus"></i>
            </div>
            <h3 class="nh-fs-18 nh-fw-700 nh-mb-6">No Upcoming Interviews</h3>
            <p class="nh-maxw-480" style="color:var(--text-muted); font-size:14px; margin:0 auto 20px">
                When an employer shortlists your application and schedules a video or phone round, your join links and schedule will appear right here.
            </p>
            <a href="<?= url('/jobs') ?>" class="btn btn-primary"><i class="fas fa-search"></i> Discover Opportunities</a>
        </div>
    <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-18">
            <?php foreach ($upcoming as $iv): ?>
                <?php
                $interviewDate = formatDate((string)$iv['interview_date']);
                $interviewTime = formatTime((string)$iv['interview_time']);
                $schedTimestamp = strtotime($iv['interview_date'] . ' ' . $iv['interview_time']);
                $isToday = date('Y-m-d') === $iv['interview_date'];
                
                // Format details
                $ivBrand = function_exists('siteBrandName') ? siteBrandName() : 'Portal';
                $typeBadge = match($iv['type']) {
                    'in_app'  => ['label' => $ivBrand . ' Video Call', 'icon' => 'fa-video', 'bg' => 'rgba(67,56,202,0.12)', 'color' => '#4338CA'],
                    'online'  => ['label' => 'Online Meeting', 'icon' => 'fa-laptop', 'bg' => 'rgba(29,78,216,0.12)', 'color' => '#1D4ED8'],
                    'offline' => ['label' => 'In-Person / Office', 'icon' => 'fa-building', 'bg' => 'rgba(4,120,87,0.12)', 'color' => '#047857'],
                    'phone'   => ['label' => 'Phone Call', 'icon' => 'fa-phone-alt', 'bg' => 'rgba(146,64,14,0.14)', 'color' => '#92400E'],
                    default   => ['label' => ucfirst($iv['type']), 'icon' => 'fa-calendar', 'bg' => 'rgba(67,56,202,0.12)', 'color' => '#4338CA']
                };

                // Calendar invite links (controlled via Admin settings)
                if (class_exists('CalendarInviteService') || file_exists(APP_PATH . '/Services/CalendarInviteService.php')) {
                    require_once APP_PATH . '/Services/CalendarInviteService.php';
                }
                $calEnabled = class_exists('CalendarInviteService') && CalendarInviteService::isEnabled();
                $gcalEnabled = class_exists('CalendarInviteService') && CalendarInviteService::isGoogleButtonEnabled();
                $gcalUrl = $gcalEnabled ? CalendarInviteService::buildGoogleCalendarUrl($iv) : '';
                $icsToken = !empty($iv['room_token']) ? $iv['room_token'] : ('id-' . (int)$iv['id']);
                $icsUrl = $calEnabled ? url('/interview/' . $icsToken . '/calendar.ics') : '';
                ?>
                <div class="dashboard-card" style="padding:24px; border:1px solid <?= $isToday ? 'var(--primary)' : 'var(--border-color)' ?>; border-radius:16px; background:<?= $isToday ? 'linear-gradient(135deg, rgba(108,99,255,0.03), rgba(0,217,165,0.02))' : 'var(--bg-card)' ?>; box-shadow:0 4px 20px rgba(0,0,0,0.04); position:relative;">
                    <?php if ($isToday): ?>
                        <div class="nh-mb-12">
                            <span style="display:inline-flex; align-items:center; gap:5px; background:linear-gradient(135deg,#e11d48,#f43f5e); color:#fff; font-size:11px; font-weight:800; padding:3px 10px; border-radius:20px; text-transform:uppercase; letter-spacing:0.5px; box-shadow:0 2px 10px rgba(225,29,72,0.3);">
                                <i class="fas fa-broadcast-tower"></i> Happening Today
                            </span>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:20px;">
                        <!-- Left: Company & Job -->
                        <div class="nh-d-flex nh-gap-16 nh-ai-center">
                            <div style="width:54px; height:54px; border-radius:12px; background:var(--bg-secondary); border:1px solid var(--border-color); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                                <?php if (!empty($iv['company_logo'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $iv['company_logo'])) ?>" alt="<?= e($iv['company_name']) ?>" width="54" height="54" class="nh-w-100 nh-h-100 nh-obj-contain nh-p-4">
                                <?php else: ?>
                                    <span class="nh-fw-800 nh-fs-20 nh-c-primary"><?= e(strtoupper(substr($iv['company_name'] ?: 'C', 0, 1))) ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h2 class="nh-fs-17 nh-fw-700 nh-mb-4 nh-ff-heading">
                                    <a href="<?= e(jobUrl($iv)) ?>" class="nh-c-text nh-td-none">
                                        <?= e($iv['job_title']) ?>
                                    </a>
                                </h2>
                                <div class="nh-fs-135 nh-c-sec nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                                    <strong><?= e($iv['company_name']) ?></strong>
                                    <span>&bull;</span>
                                    <span style="background:<?= e($typeBadge['bg']) ?>; color:<?= e($typeBadge['color']) ?>; font-size:11.5px; font-weight:700; padding:2px 8px; border-radius:6px; display:inline-flex; align-items:center; gap:5px;">
                                        <i class="fas <?= e($typeBadge['icon']) ?>"></i> <?= e($typeBadge['label']) ?>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Center: Date & Time Pill -->
                        <div style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:12px; padding:10px 18px; display:flex; align-items:center; gap:14px;">
                            <div class="nh-c-primary nh-fs-20">
                                <i class="fas fa-calendar-day"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-700 nh-c-text"><?= e($interviewDate) ?></div>
                                <div class="nh-fs-125 nh-c-muted nh-fw-600">
                                    <?= e($interviewTime) ?> (<?= (int)($iv['duration_minutes'] ?? 60) ?> mins)
                                </div>
                            </div>
                        </div>

                        <!-- Right: Action Buttons -->
                        <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                            <?php if ($iv['type'] === 'in_app' && !empty($iv['room_token'])): ?>
                                <a href="<?= e(url('/interview/room/' . $iv['room_token'])) ?>" class="btn btn-primary" style="padding:10px 22px; font-weight:700; font-size:14px; display:inline-flex; align-items:center; gap:8px; border-radius:10px; box-shadow:0 4px 14px rgba(108,99,255,0.3);">
                                    <i class="fas fa-video"></i> Join Video Call
                                </a>
                            <?php elseif ($iv['type'] === 'online' && !empty($iv['meeting_link'])): ?>
                                <a href="<?= e($iv['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="padding:10px 20px; font-weight:700; font-size:14px; display:inline-flex; align-items:center; gap:8px; border-radius:10px; background:#2563eb; border-color:#2563eb;">
                                    <i class="fas fa-external-link-alt"></i> Open Meeting Link
                                </a>
                            <?php elseif ($iv['type'] === 'offline'): ?>
                                <div style="font-size:13px; color:var(--text-secondary); background:rgba(16,185,129,0.08); padding:8px 14px; border-radius:8px; border:1px solid rgba(16,185,129,0.2);">
                                    <i class="fas fa-map-pin nh-c-green"></i> <?= e($iv['location'] ?: 'Address specified by recruiter in notes') ?>
                                </div>
                            <?php endif; ?>

                            <?php if ($gcalEnabled && $gcalUrl !== ''): ?>
                                <a href="<?= e($gcalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline nh-p-10-14 nh-fs-13 nh-br-10" title="Add to Google Calendar">
                                    <i class="fab fa-google"></i> Google Calendar
                                </a>
                            <?php endif; ?>
                            <?php if ($calEnabled && $icsUrl !== ''): ?>
                                <a href="<?= e($icsUrl) ?>" class="btn btn-outline no-prerender nh-p-10-14 nh-fs-13 nh-br-10" download title="Download .ics Calendar File (Outlook / Apple / Google)">
                                    <i class="fas fa-calendar-plus"></i> .ics Invite
                                </a>
                            <?php endif; ?>
                            <button type="button" class="btn btn-outline nh-p-10-14 nh-fs-13 nh-br-10" data-csp-click="openCandidateFeedbackModal" data-csp-arg0-type="this" data-iv-id="<?= (int)$iv['id'] ?>" data-iv-title="<?= e($iv['job_title']) ?>" data-iv-company="<?= e($iv['company_name'] ?? '') ?>">
                                <i class="fas fa-comment-dots"></i> Interview Feedback
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($iv['notes'])): ?>
                        <div style="margin-top:16px; padding-top:14px; border-top:1px dashed var(--border-color); font-size:13px; color:var(--text-secondary);">
                            <strong class="nh-c-text"><i class="fas fa-sticky-note nh-c-warning nh-mr-4"></i> Instructions from Recruiter:</strong>
                            <p style="margin:4px 0 0; line-height:1.5;"><?= nl2br(e($iv['notes'])) ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- PAST TAB CONTENT -->
<div id="sectionPast" class="interview-section" style="display:none;">
    <?php if (empty($past)): ?>
        <div class="dashboard-card" style="text-align:center; padding:60px 20px;">
            <div style="width:60px; height:60px; border-radius:50%; background:var(--bg-secondary); color:var(--text-muted); display:inline-flex; align-items:center; justify-content:center; font-size:24px; margin-bottom:14px;">
                <i class="fas fa-history"></i>
            </div>
            <h3 class="nh-fs-16 nh-fw-700 nh-c-muted">No Past Interviews Recorded</h3>
        </div>
    <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-12">
            <?php foreach ($past as $piv): ?>
                <div class="dashboard-card" style="padding:18px 22px; border-radius:14px; opacity:0.9;">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                        <div>
                            <h4 style="font-size:15px; font-weight:700; margin:0 0 2px;">
                                <?= e($piv['job_title']) ?>
                            </h4>
                            <div class="nh-fs-13 nh-c-muted">
                                <?= e($piv['company_name']) ?> &bull; <?= e(formatDateTime((string)($piv['interview_date'] . ' ' . $piv['interview_time']))) ?>
                            </div>
                        </div>
                        <div class="nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                            <span class="badge <?= match($piv['status']) { 'completed' => 'success', 'cancelled' => 'danger', default => 'secondary' } ?> nh-tt-upper nh-fs-11 nh-p-4-10">
                                <?= e($piv['status']) ?>
                            </span>
                            <?php if (($piv['status'] ?? '') !== 'cancelled'): ?>
                                <button type="button" class="btn btn-outline btn-sm nh-fs-12" data-csp-click="openCandidateFeedbackModal" data-csp-arg0-type="this" data-iv-id="<?= (int)$piv['id'] ?>" data-iv-title="<?= e($piv['job_title']) ?>" data-iv-company="<?= e($piv['company_name'] ?? '') ?>">
                                    <i class="fas fa-comment-dots"></i> Interview Feedback
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script nonce="<?= cspNonce() ?>">
function switchInterviewTab(tab) {
    const upcomingBtn = document.getElementById('tabBtnUpcoming');
    const pastBtn = document.getElementById('tabBtnPast');
    const secUpcoming = document.getElementById('sectionUpcoming');
    const secPast = document.getElementById('sectionPast');

    if (tab === 'upcoming') {
        upcomingBtn.classList.add('active', 'btn-primary');
        upcomingBtn.classList.remove('btn-ghost');
        pastBtn.classList.remove('active', 'btn-primary');
        pastBtn.classList.add('btn-ghost');
        secUpcoming.style.display = 'block';
        secPast.style.display = 'none';
    } else {
        pastBtn.classList.add('active', 'btn-primary');
        pastBtn.classList.remove('btn-ghost');
        upcomingBtn.classList.remove('active', 'btn-primary');
        upcomingBtn.classList.add('btn-ghost');
        secPast.style.display = 'block';
        secUpcoming.style.display = 'none';
    }
}

(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };
    var ivRefreshTimer = null;
    function refreshInterviewsLive() {
        fetch(window.location.href, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' })
            .then(function(r) { return r.ok ? r.text() : ''; })
            .then(function(html) {
                if (!html) return;
                var doc = new DOMParser().parseFromString(html, 'text/html');
                var nextUpcoming = doc.getElementById('sectionUpcoming');
                var curUpcoming = document.getElementById('sectionUpcoming');
                if (nextUpcoming && curUpcoming) curUpcoming.innerHTML = nextUpcoming.innerHTML;
                var nextStats = doc.querySelector('.stats-grid');
                var curStats = document.querySelector('.stats-grid');
                if (nextStats && curStats) curStats.innerHTML = nextStats.innerHTML;
                var nextBtnUp = doc.getElementById('tabBtnUpcoming');
                var curBtnUp = document.getElementById('tabBtnUpcoming');
                if (nextBtnUp && curBtnUp) curBtnUp.innerHTML = nextBtnUp.innerHTML;
            })
            .catch(function() {});
    }
    bindTab(window, 'nexhire:interview_scheduled', function() {
        clearTimeout(ivRefreshTimer);
        ivRefreshTimer = setTimeout(refreshInterviewsLive, 300);
    });
    bindTab(window, 'nexhire:status_changed', function() {
        clearTimeout(ivRefreshTimer);
        ivRefreshTimer = setTimeout(refreshInterviewsLive, 500);
    });
    bindTab(document, 'tab:unload', function() {
        clearTimeout(ivRefreshTimer);
    });
})();
if (window.NexHireActions) {
    window.NexHireActions.register({ switchInterviewTab: switchInterviewTab });
}
</script>
<?php require APP_PATH . '/Views/interview/partials/candidate_feedback_modal.php'; ?>
