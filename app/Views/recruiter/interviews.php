<nav aria-label="breadcrumb" class="nh-mb-16">
    <ol class="nh-d-flex nh-gap-8 nh-ai-center nh-list-none nh-p-0 nh-m-0 nh-fs-13 nh-c-muted">
        <li><a href="<?= url('/recruiter/dashboard') ?>" class="nh-c-sec nh-td-none"><i class="fas fa-home"></i> Dashboard</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li><a href="<?= url('/recruiter/jobs') ?>" class="nh-c-sec nh-td-none">Jobs</a></li>
        <li><i class="fas fa-chevron-right" style="font-size:10px; opacity:0.6;"></i></li>
        <li class="nh-c-primary nh-fw-600">Interviews Hub</li>
    </ol>
</nav>

<div class="dashboard-header nh-mb-24">
    <div>
        <h1 class="dashboard-title">Interview Schedules &amp; Candidate Rooms</h1>
        <p class="dashboard-subtitle">Centralized calendar and pipeline of all scheduled candidate interviews across your jobs.</p>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/recruiter/talent-search') ?>" class="btn btn-outline"><i class="fas fa-search"></i> Talent Search</a>
        <a href="<?= url('/recruiter/jobs') ?>" class="btn btn-primary"><i class="fas fa-briefcase"></i> View Jobs</a>
    </div>
</div>

<!-- Quick Statistics -->
<div class="stats-grid nh-mb-24">
    <div class="stat-card primary">
        <div class="stat-card-icon"><i class="fas fa-video"></i></div>
        <div class="stat-card-value"><?= count($upcoming) ?></div>
        <div class="stat-card-label">Upcoming Candidate Calls</div>
    </div>
    <div class="stat-card accent">
        <div class="stat-card-icon"><i class="fas fa-user-check"></i></div>
        <div class="stat-card-value"><?= count($past) ?></div>
        <div class="stat-card-label">Past &amp; Completed</div>
    </div>
    <div class="stat-card info">
        <div class="stat-card-icon"><i class="fas fa-calendar-check"></i></div>
        <div class="stat-card-value"><?= (int)$totalCount ?></div>
        <div class="stat-card-label">Total Interviews Conducted</div>
    </div>
</div>

<!-- Tabs -->
<div class="dashboard-card mb-4 nh-p-10-20">
    <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
        <button type="button" class="btn btn-sm iv-tab-btn active" id="recTabBtnUpcoming" data-csp-click="switchRecInterviewTab" data-csp-arg0="upcoming" style="border-radius:20px; font-weight:700; padding:8px 18px;">
            <i class="fas fa-calendar-alt"></i> Upcoming Scheduled (<?= count($upcoming) ?>)
        </button>
        <button type="button" class="btn btn-ghost btn-sm iv-tab-btn" id="recTabBtnPast" data-csp-click="switchRecInterviewTab" data-csp-arg0="past" style="border-radius:20px; font-weight:600; padding:8px 18px;">
            <i class="fas fa-history"></i> Past &amp; Completed (<?= count($past) ?>)
        </button>
    </div>
</div>

<!-- UPCOMING SECTION -->
<div id="recSectionUpcoming">
    <?php if (empty($upcoming)): ?>
        <div class="dashboard-card" style="text-align:center; padding:60px 20px;">
            <div style="width:70px; height:70px; border-radius:50%; background:rgba(108,99,255,0.08); color:var(--primary); display:inline-flex; align-items:center; justify-content:center; font-size:28px; margin-bottom:16px;">
                <i class="fas fa-calendar-plus"></i>
            </div>
            <h2 class="nh-fs-18 nh-fw-700 nh-mb-6">No Upcoming Interviews Scheduled</h2>
            <p class="nh-maxw-480" style="color:var(--text-muted); font-size:14px; margin:0 auto 20px">
                You don't have any interviews scheduled. Open any job's applicant pipeline or Kanban board to schedule video calls with shortlisted candidates.
            </p>
            <a href="<?= url('/recruiter/jobs') ?>" class="btn btn-primary"><i class="fas fa-briefcase"></i> View Applicants by Job</a>
        </div>
    <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-18">
            <?php foreach ($upcoming as $iv): ?>
                <?php
                $interviewDate = formatDate((string)$iv['interview_date']);
                $interviewTime = formatTime((string)$iv['interview_time']);
                $isToday = date('Y-m-d') === $iv['interview_date'];

                $ivBrand = function_exists('siteBrandName') ? siteBrandName() : 'Portal';
                $typeBadge = match($iv['type']) {
                    'in_app'  => ['label' => $ivBrand . ' Video Call', 'icon' => 'fa-video', 'bg' => 'rgba(67,56,202,0.12)', 'color' => '#4338CA'],
                    'online'  => ['label' => 'Online Meeting Link', 'icon' => 'fa-laptop', 'bg' => 'rgba(29,78,216,0.12)', 'color' => '#1D4ED8'],
                    'offline' => ['label' => 'In-Person / Office', 'icon' => 'fa-building', 'bg' => 'rgba(4,120,87,0.12)', 'color' => '#047857'],
                    'phone'   => ['label' => 'Phone Call', 'icon' => 'fa-phone-alt', 'bg' => 'rgba(146,64,14,0.14)', 'color' => '#92400E'],
                    default   => ['label' => ucfirst($iv['type']), 'icon' => 'fa-calendar', 'bg' => 'rgba(67,56,202,0.12)', 'color' => '#4338CA']
                };

                if (class_exists('CalendarInviteService') || file_exists(APP_PATH . '/Services/CalendarInviteService.php')) {
                    require_once APP_PATH . '/Services/CalendarInviteService.php';
                }
                $calEnabled = class_exists('CalendarInviteService') && CalendarInviteService::isEnabled();
                $gcalEnabled = class_exists('CalendarInviteService') && CalendarInviteService::isGoogleButtonEnabled();
                $ivCalPayload = array_merge($iv, ['company_name' => $iv['company_name'] ?? 'Your Company']);
                $gcalUrl = $gcalEnabled ? CalendarInviteService::buildGoogleCalendarUrl($ivCalPayload) : '';
                $icsToken = !empty($iv['room_token']) ? $iv['room_token'] : ('id-' . (int)$iv['id']);
                $icsUrl = $calEnabled ? url('/interview/' . $icsToken . '/calendar.ics') : '';
                ?>
                <div class="dashboard-card" style="padding:22px 24px; border-radius:16px; border:1px solid <?= $isToday ? 'var(--primary)' : 'var(--border-color)' ?>; background:<?= $isToday ? 'linear-gradient(135deg, rgba(108,99,255,0.04), rgba(0,217,165,0.02))' : 'var(--bg-card)' ?>; box-shadow:0 4px 18px rgba(0,0,0,0.03); position:relative;">
                    <?php if ($isToday): ?>
                        <div class="nh-mb-10">
                            <span style="display:inline-flex; align-items:center; gap:5px; background:linear-gradient(135deg,#e11d48,#f43f5e); color:#fff; font-size:11px; font-weight:800; padding:3px 10px; border-radius:20px; text-transform:uppercase; letter-spacing:0.5px;">
                                <i class="fas fa-broadcast-tower"></i> Today
                            </span>
                        </div>
                    <?php endif; ?>

                    <div style="display:flex; justify-content:space-between; align-items:start; flex-wrap:wrap; gap:20px;">
                        <!-- Candidate Info -->
                        <div class="nh-d-flex nh-gap-16 nh-ai-center">
                            <div style="width:52px; height:52px; border-radius:50%; background:var(--bg-secondary); border:2px solid var(--primary); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0;">
                                <?php if (!empty($iv['candidate_photo'])): ?>
                                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $iv['candidate_photo'])) ?>" alt="<?= e($iv['candidate_name']) ?>" width="52" height="52" class="nh-w-100 nh-h-100 nh-obj-cover">
                                <?php else: ?>
                                    <span class="nh-fw-700 nh-fs-18 nh-c-text"><?= e(getInitials($iv['candidate_name'] ?: 'C')) ?></span>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h3 style="font-size:17px; font-weight:700; margin:0 0 3px; font-family:var(--font-heading);">
                                    <?= e($iv['candidate_name']) ?>
                                </h3>
                                <div class="nh-fs-13 nh-c-sec nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                                    <span>Applied for: <strong class="nh-c-text"><?= e($iv['job_title']) ?></strong></span>
                                    <span>&bull;</span>
                                    <span style="background:<?= e($typeBadge['bg']) ?>; color:<?= e($typeBadge['color']) ?>; font-size:11px; font-weight:700; padding:2px 7px; border-radius:5px;">
                                        <i class="fas <?= e($typeBadge['icon']) ?>"></i> <?= e($typeBadge['label']) ?>
                                    </span>
                                </div>
                                <div class="nh-fs-12 nh-c-muted nh-mt-2">
                                    <a href="mailto:<?= e($iv['candidate_email']) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-envelope"></i> <?= e($iv['candidate_email']) ?></a>
                                    <?php if (!empty($iv['candidate_mobile'])): ?>
                                        &bull; <a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $iv['candidate_mobile'])) ?>" class="nh-c-inherit nh-td-none"><i class="fas fa-phone"></i> <?= e($iv['candidate_mobile']) ?></a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Date & Time -->
                        <div style="background:var(--bg-secondary); border:1px solid var(--border-color); border-radius:12px; padding:10px 18px; display:flex; align-items:center; gap:14px;">
                            <div class="nh-c-primary nh-fs-22">
                                <i class="fas fa-clock"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-700 nh-c-text"><?= e($interviewDate) ?></div>
                                <div class="nh-fs-125 nh-c-muted nh-fw-600">
                                    <?= e($interviewTime) ?> (<?= (int)($iv['duration_minutes'] ?? 60) ?> mins)
                                </div>
                            </div>
                        </div>

                        <!-- Actions -->
                        <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                            <?php if ($iv['type'] === 'in_app' && !empty($iv['room_token'])): ?>
                                <a href="<?= e(url('/interview/room/' . $iv['room_token'])) ?>" class="btn btn-primary" style="padding:9px 18px; font-size:13.5px; font-weight:700; border-radius:10px; display:inline-flex; align-items:center; gap:7px;">
                                    <i class="fas fa-video"></i> Join Room
                                </a>
                            <?php elseif ($iv['type'] === 'online' && !empty($iv['meeting_link']) && preg_match('#^https?://#i', (string)$iv['meeting_link'])): ?>
                                <a href="<?= e($iv['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary" style="padding:9px 18px; font-size:13.5px; font-weight:700; border-radius:10px; background:#2563eb; border-color:#2563eb;">
                                    <i class="fas fa-external-link-alt"></i> Open Call
                                </a>
                            <?php endif; ?>

                            <?php if ($gcalEnabled && $gcalUrl !== ''): ?>
                                <a href="<?= e($gcalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline" style="padding:9px 12px; font-size:12.5px; border-radius:10px;" title="Add to Google Calendar">
                                    <i class="fab fa-google"></i> Calendar
                                </a>
                            <?php endif; ?>
                            <?php if ($calEnabled && $icsUrl !== ''): ?>
                                <a href="<?= e($icsUrl) ?>" class="btn btn-outline no-prerender" download style="padding:9px 12px; font-size:12.5px; border-radius:10px;" title="Download .ics Calendar File">
                                    <i class="fas fa-calendar-plus"></i> .ics
                                </a>
                            <?php endif; ?>

                            <a href="<?= e(url('/recruiter/applicants/' . $iv['job_id'])) ?>" class="btn btn-outline" style="padding:9px 14px; font-size:13px; border-radius:10px;" title="View Candidate Application">
                                <i class="fas fa-user-circle"></i> Application
                            </a>

                            <button type="button" class="btn btn-outline btn-sm" data-csp-click="openRescheduleModal" data-csp-arg0="<?= (int)$iv['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($iv['candidate_name']) ?>" data-csp-arg2="<?= e($iv['interview_date']) ?>" data-csp-arg3="<?= e(substr((string)$iv['interview_time'], 0, 5)) ?>" data-csp-arg4="<?= (int)($iv['duration_minutes'] ?? 45) ?>" data-csp-arg4-type="number" style="padding:9px 12px; font-size:12.5px; border-radius:10px;" title="Reschedule Interview">
                                <i class="fas fa-calendar-alt"></i> Reschedule
                            </button>

                            <button type="button" class="btn btn-secondary btn-sm" data-csp-click="openFeedbackModal" data-csp-arg0="<?= (int)$iv['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($iv['candidate_name']) ?>" data-csp-arg2="<?= e($iv['status']) ?>" data-csp-arg3="<?= e($iv['feedback'] ?? '') ?>" style="padding:9px 12px; font-size:12.5px; border-radius:10px;">
                                <i class="fas fa-comment-dots"></i> Feedback
                            </button>

                            <button type="button" class="btn btn-outline btn-sm" data-csp-click="openCancelInterviewModal" data-csp-arg0="<?= (int)$iv['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($iv['candidate_name']) ?>" style="padding:9px 12px; font-size:12.5px; border-radius:10px; color:#b91c1c; border-color:rgba(185,28,28,0.35);" title="Cancel Interview">
                                <i class="fas fa-times-circle"></i> Cancel
                            </button>
                        </div>
                    </div>

                    <?php if (!empty($iv['notes'])): ?>
                        <div style="margin-top:14px; padding-top:12px; border-top:1px dashed var(--border-color); font-size:12.5px; color:var(--text-secondary);">
                            <strong><i class="fas fa-sticky-note nh-c-warning nh-mr-4"></i> Internal Recruiter Notes:</strong> <?= nl2br(e($iv['notes'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- PAST SECTION -->
<div id="recSectionPast" style="display:none;">
    <?php if (empty($past)): ?>
        <div class="dashboard-card" style="text-align:center; padding:60px 20px;">
            <div style="width:60px; height:60px; border-radius:50%; background:var(--bg-secondary); color:var(--text-muted); display:inline-flex; align-items:center; justify-content:center; font-size:24px; margin-bottom:14px;">
                <i class="fas fa-history"></i>
            </div>
            <h3 class="nh-fs-16 nh-fw-700 nh-c-muted">No Past Interviews</h3>
        </div>
    <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-12">
            <?php foreach ($past as $piv): ?>
                <div class="dashboard-card" style="padding:18px 22px; border-radius:14px; opacity:0.95;">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                        <div>
                            <h4 style="font-size:15px; font-weight:700; margin:0 0 2px;">
                                <?= e($piv['candidate_name']) ?> &bull; <span class="nh-c-muted nh-fw-500 nh-fs-135"><?= e($piv['job_title']) ?></span>
                            </h4>
                            <div class="nh-fs-125 nh-c-muted">
                                <?= e(formatDateTime((string)($piv['interview_date'] . ' ' . $piv['interview_time']))) ?> &bull; Type: <?= e(ucfirst($piv['type'])) ?>
                            </div>
                        </div>
                        <div class="nh-d-flex nh-ai-center nh-gap-10">
                            <span class="badge <?= match($piv['status']) { 'completed' => 'success', 'cancelled' => 'danger', default => 'secondary' } ?> nh-tt-upper nh-fs-11 nh-p-4-10">
                                <?= e($piv['status']) ?>
                            </span>
                            <button type="button" class="btn btn-outline btn-sm nh-p-4-10 nh-fs-12" data-csp-click="openFeedbackModal" data-csp-arg0="<?= (int)$piv['id'] ?>" data-csp-arg0-type="number" data-csp-arg1="<?= e($piv['candidate_name']) ?>" data-csp-arg2="<?= e($piv['status']) ?>" data-csp-arg3="<?= e($piv['feedback'] ?? '') ?>">
                                <i class="fas fa-edit"></i> Notes
                            </button>
                        </div>
                    </div>
                    <?php if (!empty($piv['feedback'])): ?>
                        <div class="nh-mt-10 nh-p-8-12 nh-bg-sec nh-br-8 nh-fs-12 nh-c-sec">
                            <strong>Interview Feedback:</strong> <?= nl2br(e($piv['feedback'])) ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Feedback Modal -->
<div id="recFeedbackModal" class="modal-overlay" role="dialog" aria-modal="true" aria-label="Interview Feedback and Evaluation" style="display:none; position:fixed; z-index:var(--z-modal, 9999); left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.6); backdrop-filter:blur(4px); align-items:center; justify-content:center;" data-csp-click="closeFeedbackBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-520" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:16px; padding:28px; position:relative; box-shadow:0 20px 40px rgba(0,0,0,0.2);">
        <button type="button" data-csp-click="closeFeedbackModal" style="position:absolute; top:14px; right:14px; background:none; border:none; color:var(--text-muted); font-size:20px; cursor:pointer; min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; border-radius:50%;" aria-label="Close">&times;</button>
        <h3 style="font-size:1.2rem; font-weight:700; margin-bottom:4px; font-family:var(--font-heading);">
            Interview Feedback &amp; Evaluation
        </h3>
        <p class="nh-fs-13 nh-c-muted nh-mb-18" id="feedbackCandidateTitle"></p>

        <form action="<?= url('/recruiter/interview/feedback') ?>" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="schedule_id" id="feedbackScheduleId" value="">

            <div class="form-group nh-mb-16">
                <label for="feedbackStatus" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Interview Status</label>
                <select name="interview_status" id="feedbackStatus" class="form-control nh-w-100">
                    <option value="completed">Completed &bull; Candidate Attended</option>
                    <option value="scheduled">Scheduled &bull; Pending</option>
                    <option value="rescheduled">Rescheduled &bull; Upcoming</option>
                    <option value="no_show">No Show &bull; Candidate Did Not Attend</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>

            <div class="form-group nh-mb-16">
                <label for="feedbackRating" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Candidate Evaluation Rating (Optional)</label>
                <select name="rating" id="feedbackRating" class="form-control nh-w-100">
                    <option value="0">— Skip rating —</option>
                    <option value="5">5 / 5 — Strong Hire / Outstanding</option>
                    <option value="4">4 / 5 — Hire / Good Fit</option>
                    <option value="3">3 / 5 — Neutral / Mixed</option>
                    <option value="2">2 / 5 — Below Expectations</option>
                    <option value="1">1 / 5 — Not Suitable</option>
                </select>
            </div>

            <div class="form-group nh-mb-20">
                <label for="feedbackText" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Detailed Feedback &amp; Score Notes</label>
                <textarea name="feedback" id="feedbackText" rows="4" class="form-control nh-w-100" placeholder="Technical competencies, cultural fit, strengths, areas for improvement..."></textarea>
            </div>

            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-secondary" data-csp-click="closeFeedbackModal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Feedback</button>
            </div>
        </form>
    </div>
</div>

<!-- Reschedule Interview Modal -->
<div id="recRescheduleModal" class="modal-overlay" role="dialog" aria-modal="true" aria-label="Reschedule Interview" style="display:none; position:fixed; z-index:var(--z-modal, 9999); left:0; top:0; width:100%; height:100%; background:rgba(0,0,0,0.6); backdrop-filter:blur(4px); align-items:center; justify-content:center;" data-csp-click="closeRescheduleBackdrop" data-csp-args='["__EVENT__"]'>
    <div class="nh-modal-panel nh-mw-520" style="background:var(--bg-card); border:1px solid var(--border-color); border-radius:16px; padding:28px; position:relative; box-shadow:0 20px 40px rgba(0,0,0,0.2);">
        <button type="button" data-csp-click="closeRescheduleModal" style="position:absolute; top:14px; right:14px; background:none; border:none; color:var(--text-muted); font-size:20px; cursor:pointer; min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; border-radius:50%;" aria-label="Close">&times;</button>
        <h3 style="font-size:1.2rem; font-weight:700; margin-bottom:4px; font-family:var(--font-heading);">
            <i class="fas fa-calendar-alt nh-c-primary nh-mr-6"></i> Reschedule Interview
        </h3>
        <p class="nh-fs-13 nh-c-muted nh-mb-18" id="rescheduleCandidateTitle"></p>

        <form id="recRescheduleForm" action="" method="POST">
            <?= csrf_field() ?>
            <div class="grid grid-2 gap-2 nh-mb-14">
                <div class="form-group">
                    <label for="reschedDate" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">New Date <span class="nh-c-danger">*</span></label>
                    <input type="date" name="interview_date" id="reschedDate" min="<?= date('Y-m-d') ?>" class="form-control nh-w-100" required>
                </div>
                <div class="form-group">
                    <label for="reschedTime" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">New Time <span class="nh-c-danger">*</span></label>
                    <input type="time" name="interview_time" id="reschedTime" class="form-control nh-w-100" required>
                </div>
            </div>
            <div class="form-group nh-mb-14">
                <label for="reschedDuration" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Duration (Minutes)</label>
                <select name="duration_minutes" id="reschedDuration" class="form-control nh-w-100">
                    <option value="15">15 Minutes</option>
                    <option value="30">30 Minutes</option>
                    <option value="45">45 Minutes</option>
                    <option value="60">60 Minutes</option>
                    <option value="90">90 Minutes</option>
                </select>
            </div>
            <div class="form-group nh-mb-20">
                <label for="reschedReason" class="nh-fw-600 nh-fs-13 nh-mb-6 nh-d-block">Reason / Note for Candidate</label>
                <textarea name="reason" id="reschedReason" rows="2" class="form-control nh-w-100" placeholder="Optional note explaining schedule change..."></textarea>
            </div>
            <div class="nh-d-flex nh-jc-end nh-gap-10">
                <button type="button" class="btn btn-secondary" data-csp-click="closeRescheduleModal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-calendar-check"></i> Confirm Reschedule</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
window.switchRecInterviewTab = function(tab) {
    const upcomingBtn = document.getElementById('recTabBtnUpcoming');
    const pastBtn = document.getElementById('recTabBtnPast');
    const secUpcoming = document.getElementById('recSectionUpcoming');
    const secPast = document.getElementById('recSectionPast');

    if (!upcomingBtn || !pastBtn || !secUpcoming || !secPast) return;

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
};

window.openFeedbackModal = function(scheduleId, candidateName, currentStatus, existingFeedback) {
    const sId = document.getElementById('feedbackScheduleId');
    const cTitle = document.getElementById('feedbackCandidateTitle');
    const stSel = document.getElementById('feedbackStatus');
    const fbTxt = document.getElementById('feedbackText');
    const rateSel = document.getElementById('feedbackRating');
    const modal = document.getElementById('recFeedbackModal');
    if (sId) sId.value = scheduleId;
    if (cTitle) cTitle.innerText = 'Candidate: ' + candidateName;
    if (stSel && currentStatus) { stSel.value = currentStatus === 'scheduled' ? 'completed' : currentStatus; stSel.dispatchEvent(new Event('change')); }
    if (fbTxt) fbTxt.value = existingFeedback || '';
    if (rateSel) { rateSel.value = '0'; rateSel.dispatchEvent(new Event('change')); }
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
    }
};
window.openRecFeedbackModal = window.openFeedbackModal;

window.closeFeedbackModal = function() {
    const modal = document.getElementById('recFeedbackModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
};
window.closeRecFeedbackModal = window.closeFeedbackModal;

window.openRescheduleModal = function(scheduleId, candidateName, dateVal, timeVal, durVal) {
    const form = document.getElementById('recRescheduleForm');
    if (form) form.action = '<?= url('/recruiter/interview/reschedule/') ?>' + encodeURIComponent(scheduleId);
    const title = document.getElementById('rescheduleCandidateTitle');
    if (title) title.innerText = 'Candidate: ' + (candidateName || '');
    const dEl = document.getElementById('reschedDate');
    const tEl = document.getElementById('reschedTime');
    const durEl = document.getElementById('reschedDuration');
    const rEl = document.getElementById('reschedReason');
    if (dEl) dEl.value = dateVal || '';
    if (tEl) tEl.value = timeVal || '';
    if (durEl && durVal) { durEl.value = String(durVal); durEl.dispatchEvent(new Event('change')); }
    if (rEl) rEl.value = '';
    const modal = document.getElementById('recRescheduleModal');
    if (modal) {
        modal.style.display = 'flex';
        modal.classList.add('active');
    }
};
window.closeRescheduleModal = function() {
    const modal = document.getElementById('recRescheduleModal');
    if (modal) {
        modal.classList.remove('active');
        modal.style.display = 'none';
    }
};
function closeRescheduleBackdrop(e) {
    const m = document.getElementById('recRescheduleModal');
    if (e && m && e.target === m) window.closeRescheduleModal();
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        window.closeFeedbackModal();
        window.closeRescheduleModal();
    }
});
function closeFeedbackBackdrop(e) {
    const m = document.getElementById('recFeedbackModal');
    if (e && m && e.target === m) window.closeFeedbackModal();
}
window.openCancelInterviewModal = async function(scheduleId, candidateName) {
    const label = candidateName ? ('the interview with ' + candidateName) : 'this interview';
    const ok = typeof window.confirmModal === 'function'
        ? await window.confirmModal({
            title: 'Cancel Interview',
            message: 'Are you sure you want to cancel ' + label + '? The candidate will be notified and the room link will be deactivated.',
            confirmText: 'Cancel Interview',
            cancelText: 'Keep Schedule',
            type: 'danger'
        })
        : true;
    if (!ok) return;

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '<?= url('/recruiter/interview/cancel') ?>/' + encodeURIComponent(String(scheduleId));
    const csrfVal = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '<?= csrf_token() ?>';
    const csrfIn = document.createElement('input');
    csrfIn.type = 'hidden';
    csrfIn.name = '<?= CSRF_TOKEN_NAME ?>';
    csrfIn.value = csrfVal;
    form.appendChild(csrfIn);
    document.body.appendChild(form);
    form.submit();
};
if (window.NexHireActions) {
    window.NexHireActions.register({
        switchRecInterviewTab: window.switchRecInterviewTab,
        openFeedbackModal: window.openFeedbackModal,
        closeFeedbackModal: window.closeFeedbackModal,
        closeFeedbackBackdrop: closeFeedbackBackdrop,
        openRescheduleModal: window.openRescheduleModal,
        closeRescheduleModal: window.closeRescheduleModal,
        closeRescheduleBackdrop: closeRescheduleBackdrop,
        openCancelInterviewModal: window.openCancelInterviewModal
    });
}
</script>
