<?= component('dashboard-header', [
    'title'    => 'Welcome back, ' . e(Session::get('user_name', 'User')) . '! 👋',
    'subtitle' => "Here's an overview of your job search activity.",
    'actions'  => [
        ['label' => 'Find Jobs', 'url' => url('/jobs'), 'icon' => 'fas fa-search', 'class' => 'btn btn-primary']
    ]
]) ?>

<!-- Shimmer Skeleton Loading Placeholder for Job Seeker Dashboard -->
<div id="seeker-dashboard-skeleton" class="seeker-hidden" aria-hidden="true">
    <div class="stats-grid nh-mb-24">
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
        <div class="skeleton-card nh-h-100px nh-m-0"><div class="skeleton-line skeleton"></div><div class="skeleton-line short skeleton nh-mt-12"></div></div>
    </div>
    <div class="skeleton-card">
        <div class="skeleton-header">
            <div class="skeleton-avatar skeleton"></div>
            <div class="skeleton-title-group">
                <div class="skeleton-title skeleton"></div>
                <div class="skeleton-subtitle skeleton"></div>
            </div>
        </div>
        <div class="skeleton-body">
            <div class="skeleton-line skeleton"></div>
            <div class="skeleton-line short skeleton"></div>
        </div>
    </div>
</div>

<!-- Profile Completion & Stats -->
<div class="stats-grid">
    <div class="stat-card primary nh-d-flex nh-ai-center nh-gap-20">
        <div class="profile-ring">
            <svg viewBox="0 0 100 100">
                <defs><linearGradient id="ringGradient" x1="0%" y1="0%" x2="100%" y2="0%">
                    <stop offset="0%" class="seeker-stop-primary"/><stop offset="100%" class="seeker-stop-accent"/>
                </linearGradient></defs>
                <circle class="ring-bg" cx="50" cy="50" r="45"/>
                <circle class="ring-fill" cx="50" cy="50" r="45" data-percentage="<?= (int)$completion ?>"/>
            </svg>
            <span class="profile-ring-text"><?= (int)$completion ?>%</span>
        </div>
        <div>
            <div class="stat-card-label">Profile Completion</div>
            <?php if ($completion < 100): ?>
            <a href="<?= url('/seeker/profile') ?>" class="nh-fs-13 nh-c-primary-l">Complete your profile →</a>
            <?php else: ?>
            <span class="nh-fs-13 nh-c-success"><i class="fas fa-check-circle"></i> Profile Complete</span>
            <?php endif; ?>
        </div>
    </div>
    <?= component('stat-card', [
        'title'   => 'Total Applied',
        'value'   => $totalApplied,
        'valueId' => 'seeker-stat-total-applied',
        'icon'    => 'fas fa-paper-plane',
        'variant' => 'info'
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Shortlisted',
        'value'   => (int)($statusCounts['shortlisted'] ?? 0),
        'valueId' => 'seeker-stat-shortlisted',
        'icon'    => 'fas fa-clipboard-check',
        'variant' => 'accent'
    ]) ?>
    <?= component('stat-card', [
        'title'   => 'Under Review',
        'value'   => $statusCounts['under_review'] ?? 0,
        'valueId' => 'seeker-stat-under-review',
        'icon'    => 'fas fa-hourglass-half',
        'variant' => 'warning'
    ]) ?>
</div>

<?php if (!empty($nextInterview) && (!function_exists('isModuleEnabled') || isModuleEnabled('module_interviews_enabled'))): ?>
<!-- High-Visibility Upcoming Interview Alert Callout -->
<div class="glass-card mb-4 seeker-interview-card">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div class="nh-d-flex nh-ai-center nh-gap-16">
            <div class="seeker-interview-icon">
                <i class="fas fa-video"></i>
            </div>
            <div>
                <div class="nh-d-flex nh-ai-center nh-gap-8 nh-mb-2 nh-flex-wrap">
                    <span class="badge seeker-interview-badge">Upcoming Interview</span>
                    <strong class="nh-fs-15 nh-c-text"><?= e($nextInterview['job_title']) ?></strong>
                </div>
                <div class="nh-fs-13 nh-c-sec">
                    With <strong><?= e($nextInterview['company_name'] ?: 'Hiring Team') ?></strong> &bull; <?= e(formatDate((string)$nextInterview['interview_date'])) ?> at <?= e(formatTime((string)$nextInterview['interview_time'])) ?>
                </div>
            </div>
        </div>
        <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
            <?php if ($nextInterview['type'] === 'in_app' && !empty($nextInterview['room_token'])): ?>
                <a href="<?= e(url('/interview/room/' . $nextInterview['room_token'])) ?>" class="btn btn-primary seeker-btn-join">
                    <i class="fas fa-video"></i> Join Room Now
                </a>
            <?php elseif (!empty($nextInterview['meeting_link'])): ?>
                <a href="<?= e($nextInterview['meeting_link']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary seeker-btn-join">
                    <i class="fas fa-external-link-alt"></i> Open Call
                </a>
            <?php endif; ?>
            <?= component('calendar-buttons', ['interview' => $nextInterview, 'fallbackCompany' => $nextInterview['company_name'] ?? 'Hiring Team']) ?>
            <a href="<?= url('/seeker/interviews') ?>" class="btn btn-outline seeker-btn-outline">
                View Details <i class="fas fa-arrow-right nh-fs-11 nh-ml-4"></i>
            </a>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Quick Feature Accessibility Hub Bar -->
<div class="mb-4 seeker-quick-grid">
    <a href="<?= url('/seeker/profile-views') ?>" class="glass-card dash-quick-tile seeker-quick-tile">
        <div class="seeker-tile-icon seeker-tile-icon--primary">
            <i class="fas fa-eye"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text"><?= (int)$totalViews ?> <?= (int)$totalViews === 1 ? 'Profile View' : 'Profile Views' ?></div>
            <div class="nh-fs-115 nh-c-muted">Who viewed my profile &rarr;</div>
        </div>
    </a>

    <?php if (!function_exists('isModuleEnabled') || isModuleEnabled('module_interviews_enabled')): ?>
    <a href="<?= url('/seeker/interviews') ?>" class="glass-card dash-quick-tile seeker-quick-tile">
        <div class="seeker-tile-icon seeker-tile-icon--accent">
            <i class="fas fa-video"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text"><?= (int)$upcomingInterviewsCount ?> <?= (int)$upcomingInterviewsCount === 1 ? 'Interview' : 'Interviews' ?></div>
            <div class="nh-fs-115 nh-c-muted">View schedule &amp; links &rarr;</div>
        </div>
    </a>
    <?php endif; ?>

    <?php if (!function_exists('isModuleEnabled') || (isModuleEnabled('module_ai_enabled') && isModuleEnabled('module_resume_builder_enabled'))): ?>
    <a href="<?= url('/seeker/resume-builder') ?>" class="glass-card dash-quick-tile seeker-quick-tile">
        <div class="seeker-tile-icon seeker-tile-icon--blue">
            <i class="fas fa-file-invoice"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">ATS Resume</div>
            <div class="nh-fs-115 nh-c-muted">AI Resume Builder &rarr;</div>
        </div>
    </a>
    <?php endif; ?>

    <a href="<?= url('/seeker/assessments') ?>" class="glass-card dash-quick-tile seeker-quick-tile">
        <div class="seeker-tile-icon seeker-tile-icon--amber">
            <i class="fas fa-award"></i>
        </div>
        <div>
            <div class="nh-fs-14 nh-fw-700 nh-c-text">Skill Badges</div>
            <div class="nh-fs-115 nh-c-muted">Take skill assessments &rarr;</div>
        </div>
    </a>
</div>

<?php
// User preferred categories provided by controller
$userPrefCats = $userPrefCats ?? [];
?>

<!-- Job Preferences & Real-Time Alert Banner -->
<div class="glass-card mb-4 seeker-prefs-card">
    <div class="nh-d-flex nh-ai-center nh-gap-16">
        <div class="seeker-prefs-icon">
            <i class="fas fa-bell"></i>
        </div>
        <div>
            <div class="seeker-prefs-title-row">
                <h2 class="seeker-prefs-heading">
                    Instant Job Alert Preferences
                </h2>
                <span class="badge seeker-prefs-badge">
                    <i class="fas fa-bolt"></i> Real-time
                </span>
            </div>
            <?php if (!empty($userPrefCats)): ?>
                <div class="nh-fs-13 nh-c-sec nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap nh-mt-4">
                    <span>Active alerts for:</span>
                    <?php foreach ($userPrefCats as $pcat): ?>
                        <span class="seeker-pref-chip">
                            <i class="<?= e($pcat['icon'] ?: 'fas fa-briefcase') ?> nh-fs-10"></i> <?= e($pcat['name']) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="nh-fs-13 nh-c-sec nh-m-0">
                    Select your preferred job types (BPO, Consultancy, Back Office, IT, etc.) to receive instant notifications when matching jobs are posted!
                </p>
            <?php endif; ?>
        </div>
    </div>
    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
        <a href="<?= url('/seeker/job-alerts') ?>" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-10">
            <i class="fas fa-bell"></i> Job Alerts
        </a>
        <a href="<?= url('/seeker/preferences') ?>" class="btn btn-primary seeker-prefs-btn">
            <i class="fas fa-sliders-h"></i> <?= empty($userPrefCats) ? 'Set Preferred Job Types' : 'Edit Preferences' ?>
        </a>
    </div>
</div>

<?php
// Compute average compatibility score and missing skills cloud based on latestJobs
$userId = Session::get('user_id') ?? Session::userId();
$sumScore = 0;
$countJobs = 0;
$missingSkillsCount = [];

// Profile, education, skills, and experience provided by controller
$education = $education ?? [];
$skills = $skills ?? [];
$experience = $experience ?? [];

$completedItems = [
    'photo' => !empty(Session::get('user_photo')),
    'summary' => !empty($profile['profile_summary']),
    'resume' => !empty($profile['resume_path']),
    'education' => !empty($education),
    'skills' => !empty($skills),
    'experience' => !empty($experience)
];

$matchMap = [];
if (!empty($latestJobs)) {
    foreach ($latestJobs as $job) {
        $match = calculateJobMatchScore((int)$job['id'], (int)$userId, false, $job);
        $matchMap[(int)$job['id']] = $match;
        $sumScore += $match['score'] ?? 0;
        $countJobs++;
        if (!empty($match['missing'])) {
            foreach ($match['missing'] as $ms) {
                $missingSkillsCount[$ms] = ($missingSkillsCount[$ms] ?? 0) + 1;
            }
        }
    }
}
$avgCompatibility = $countJobs > 0 ? round($sumScore / $countJobs) : 0;

arsort($missingSkillsCount);
$missingSkillsCloud = array_slice(array_keys($missingSkillsCount), 0, 8);
?>

<!-- Premium Seeker ATS Metrics Panel with Shimmer Skeleton Loaders -->
<div class="dashboard-card mb-3 nh-pos-rel nh-ov-hidden">
    
    <!-- SKELETON PLACEHOLDER -->
    <div id="seeker-ats-placeholder" class="seeker-ats-placeholder">
        <div class="skeleton-header shimmer"></div>
        <div class="grid grid-3 gap-4 nh-mt-24 nh-ai-center">
            <div class="skeleton-circle shimmer"></div>
            <div class="skeleton-lines">
                <div class="skeleton-line shimmer seeker-skel-85"></div>
                <div class="skeleton-line shimmer seeker-skel-65"></div>
                <div class="skeleton-line shimmer seeker-skel-90"></div>
                <div class="skeleton-line shimmer seeker-skel-40"></div>
            </div>
            <div class="skeleton-lines">
                <div class="skeleton-line shimmer seeker-skel-75"></div>
                <div class="skeleton-line shimmer seeker-skel-85"></div>
                <div class="skeleton-line shimmer seeker-skel-55"></div>
                <div class="skeleton-line shimmer seeker-skel-70"></div>
            </div>
        </div>
    </div>
    
    <!-- ACTUAL CONTENT (Initially Hidden) -->
    <div id="seeker-ats-content" class="seeker-hidden">
        <h2 class="dashboard-card-title nh-mb-20 nh-fs-16 nh-d-flex nh-ai-center nh-gap-8">
            <i class="fas fa-chart-line nh-c-primary"></i> 🚀 Seeker ATS Performance & Optimization Hub
        </h2>
        
        <div class="grid grid-3 gap-4 nh-ai-center">
            
            <!-- Compatibility Gauge Column -->
            <div class="nh-d-flex nh-jc-center nh-ai-center nh-flex-col">
                <div class="ats-gauge-ring">
                    <svg viewBox="0 0 100 100" class="nh-square-100">
                        <defs>
                            <linearGradient id="atsGradient" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%" class="seeker-stop-accent"/>
                                <stop offset="100%" class="seeker-stop-primary"/>
                            </linearGradient>
                        </defs>
                        <circle cx="50" cy="50" r="40" class="seeker-ats-track"></circle>
                        <circle class="ring-fill-ats" cx="50" cy="50" r="40" data-score="<?= (int)$avgCompatibility ?>"></circle>
                    </svg>
                    <span class="ats-gauge-text nh-pos-abs nh-fs-20 nh-fw-800 nh-c-text nh-ff-heading"><?= $countJobs > 0 ? ((int)$avgCompatibility . '%') : 'N/A' ?></span>
                </div>
                <div class="nh-fs-12 nh-fw-700 nh-tt-upper nh-c-sec nh-mt-10 nh-ta-center nh-ls-05">Avg. JD Fit Score</div>
            </div>
            
            <!-- Missing Skills Cloud Column -->
            <div>
                <h3 class="seeker-sub-h4"><i class="fas fa-tag nh-c-accent"></i> Missing Critical Skills</h3>
                <p class="seeker-sub-desc">Skills frequently requested in your field but missing from your profile resume:</p>
                <div class="nh-d-flex nh-flex-wrap nh-gap-8">
                    <?php if (empty($missingSkillsCloud)): ?>
                        <span class="nh-fs-12 nh-c-muted">No missing skill gaps computed yet — add skills to your resume and browse active roles to measure real fit.</span>
                    <?php else: ?>
                        <?php foreach ($missingSkillsCloud as $sk): ?>
                            <span class="badge secondary seeker-missing-chip">
                                <i class="fas fa-plus seeker-missing-chip-icon"></i> <?= e($sk) ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Live Completeness Checklist Column -->
            <div>
                <h3 class="seeker-sub-h4"><i class="fas fa-tasks nh-c-warning"></i> 100/100 Profile Completeness</h3>
                <div class="nh-d-flex nh-flex-col nh-gap-8">
                    <?php
                    $checklist = [
                        'photo' => ['label' => 'Upload Professional Photo', 'link' => '/seeker/profile'],
                        'summary' => ['label' => 'Add Profile Headline & Summary', 'link' => '/seeker/profile'],
                        'skills' => ['label' => 'Sync Skills list', 'link' => '/seeker/profile'],
                        'education' => ['label' => 'Add Education Detail', 'link' => '/seeker/profile'],
                        'experience' => ['label' => 'Add Work Experience', 'link' => '/seeker/profile'],
                        'resume' => ['label' => 'Upload & parse resume file', 'link' => '/seeker/profile']
                    ];
                    foreach ($checklist as $key => $item):
                        $done = $completedItems[$key] ?? false;
                    ?>
                        <div class="nh-d-flex nh-ai-center nh-jc-between nh-fs-12">
                            <span class="seeker-chk-label<?= $done ? ' is-done' : '' ?>">
                                <i class="fas <?= $done ? 'fa-check-circle' : 'fa-circle-notch' ?> seeker-chk-icon<?= $done ? ' is-done' : '' ?>"></i>
                                <?= e($item['label']) ?>
                            </span>
                            <?php if (!$done): ?>
                                <a href="<?= e(url($item['link'])) ?>" class="nh-fs-11 nh-c-primary-l nh-fw-600 nh-td-none"><i class="fas fa-plus"></i> Add</a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            
        </div>
    </div>
</div>

<link rel="stylesheet" href="<?= asset('css/seeker-dashboard.css') ?>">

<script nonce="<?= cspNonce() ?>">
document.addEventListener("DOMContentLoaded", function() {
    setTimeout(function() {
        const placeholder = document.getElementById("seeker-ats-placeholder");
        const content = document.getElementById("seeker-ats-content");
        if (placeholder && content) {
            placeholder.style.display = "none";
            content.style.display = "block";
            
            // Animate compatibility gauge
            setTimeout(function() {
                const ring = document.querySelector('.ring-fill-ats');
                if (ring) {
                    const score = parseInt(ring.getAttribute('data-score')) || 0;
                    const radius = 40;
                    const circumference = 2 * Math.PI * radius; // ~251.2
                    const offset = circumference - (score / 100) * circumference;
                    ring.style.strokeDashoffset = offset;
                }
            }, 100);
        }
    }, 1000); // 1-second shimmer duration
});
</script>

<!-- Help & Support Center Card -->
<div class="dashboard-card mb-3">
    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
        <div class="nh-flex-min-240">
            <h2 class="seeker-support-h4"><i class="fas fa-headset nh-c-primary nh-mr-8"></i> Help & Support Center</h2>
            <p class="nh-c-muted nh-fs-12 nh-m-0">Raise a support ticket, register a complaint, or share feedback on site performance and suggestions.</p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <button type="button" data-csp-click="openSupportModal" data-csp-arg0="ticket" class="btn btn-primary btn-sm"><i class="fas fa-ticket-alt"></i> Raise Ticket / Complaint</button>
            <button type="button" data-csp-click="openSupportModal" data-csp-arg0="feedback" class="btn btn-secondary btn-sm"><i class="fas fa-comment-alt"></i> Share Site Feedback</button>
        </div>
    </div>
</div>

<!-- Application Status Pipeline -->
<?php if ($totalApplied > 0): ?>
<div class="dashboard-card mb-3" id="seeker-pipeline-card">
    <div class="dashboard-card-header">
        <h2 class="dashboard-card-title">Application Pipeline</h2>
        <a href="<?= url('/seeker/applications') ?>" class="dashboard-card-action">View All →</a>
    </div>
    <div class="pipeline">
        <?php foreach (['applied'=>'Applied','under_review'=>'Under Review','shortlisted'=>'Shortlisted','interview'=>'Interview','offered'=>'Offered'] as $key => $label):
            $stageCount = ($key === 'offered')
                ? ((int)($statusCounts['offered'] ?? 0) + (int)($statusCounts['selected'] ?? 0))
                : (int)($statusCounts[$key] ?? 0);
        ?>
        <div class="pipeline-stage <?= $stageCount > 0 ? 'active' : '' ?>" id="pipeline-stage-<?= e($key) ?>">
            <span class="pipeline-count" id="pipeline-count-<?= e($key) ?>"><?= $stageCount ?></span>
            <?= e($label) ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Recent Applications & Recommended Jobs -->
<div class="grid grid-2 gap-3">
    <div class="dashboard-card">
        <div class="dashboard-card-header">
            <h2 class="dashboard-card-title">Recent Applications</h2>
        </div>
        <?php if (empty($recentApps)): ?>
        <div class="empty-state seeker-empty-compact" id="seeker-recent-apps-empty">
            <div class="empty-state-icon"><i class="fas fa-file-alt"></i></div>
            <div class="empty-state-title">No applications yet</div>
            <p class="empty-state-text">Start applying to jobs to see them here.</p>
            <a href="<?= url('/jobs') ?>" class="btn btn-primary btn-sm mt-2"><i class="fas fa-search"></i> Find Jobs</a>
        </div>
        <?php endif; ?>
        <ul class="activity-list<?= empty($recentApps) ? ' seeker-hidden' : '' ?>" id="seeker-recent-apps-list">
            <?php if (!empty($recentApps)): ?>
            <?php foreach (array_slice($recentApps, 0, 5) as $app): ?>
            <li class="activity-item" id="seeker-recent-app-<?= (int)$app['id'] ?>">
                <div class="activity-icon blue"><i class="fas fa-briefcase"></i></div>
                <div class="nh-flex-1">
                    <div class="activity-text">
                        <strong><?= e($app['job_title']) ?></strong> at <?= e($app['company_name']) ?>
                    </div>
                    <div class="nh-d-flex nh-gap-8 nh-ai-center nh-mt-4 nh-flex-wrap">
                        <span class="badge <?= e(statusBadgeClass($app['status'])) ?>" id="seeker-recent-badge-<?= (int)$app['id'] ?>"><?= e(statusLabel($app['status'])) ?></span>
                        <span class="activity-time"><?= timeAgo($app['applied_at']) ?></span>
                        <span id="seeker-recent-interview-<?= (int)$app['id'] ?>"></span>
                    </div>
                </div>
            </li>
            <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </div>
    
    <div class="dashboard-card">
        <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8">
            <div>
                <h2 class="dashboard-card-title nh-m-0">Recommended Jobs</h2>
                <?php if (!empty($seekerContext)): ?>
                <div class="nh-fs-12 nh-c-muted nh-mt-2">
                    <?= !empty($seekerContext['is_fresher']) ? 'Tailored for Fresher roles' : ('Matched to ' . e((string)($seekerContext['exp_years'] ?? '1+')) . ' yrs exp') ?><?= !empty($seekerContext['city']) ? ' · ' . e($seekerContext['city']) : '' ?>
                </div>
                <?php endif; ?>
            </div>
            <a href="<?= url('/jobs') ?>" class="nh-fs-125 nh-fw-600 nh-c-primary nh-td-none">Browse All &rarr;</a>
        </div>
        <?php if (empty($latestJobs)): ?>
        <div class="empty-state seeker-empty-compact">
            <div class="empty-state-icon"><i class="fas fa-briefcase"></i></div>
            <div class="empty-state-title">No jobs available</div>
        </div>
        <?php else: ?>
        <ul class="activity-list">
            <?php foreach ($latestJobs as $job): ?>
            <?php $match = $matchMap[(int)$job['id']] ?? calculateJobMatchScore((int)$job['id'], (int)$userId, false, $job); ?>
            <li class="activity-item">
                <div class="activity-icon purple"><i class="fas fa-star"></i></div>
                <div class="nh-flex-1">
                    <a href="<?= e(jobUrl($job)) ?>" class="activity-text nh-d-block">
                        <strong><?= e($job['title']) ?></strong>
                    </a>
                    <div class="activity-time nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap nh-mt-4">
                        <?= e($job['company_name']) ?> · <?= e($job['city'] ?? 'Remote') ?> · <?= ($job['experience_min'] === null || (float)$job['experience_min'] <= 1.0) ? 'Fresher-friendly' : (e((string)$job['experience_min']) . '-' . e((string)($job['experience_max'] ?? ($job['experience_min'] + 3))) . ' yrs') ?> · <?= timeAgo($job['created_at']) ?>
                        <span class="match-badge <?= $match['score'] >= 80 ? 'seeker-match-badge--high' : 'seeker-match-badge--mid' ?>"><i class="fas fa-circle-notch fa-spin-slow seeker-match-spin-icon"></i> <?= (int)$match['score'] ?>% Match</span>
                    </div>
                </div>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
</div>

<?php
// Use categories passed from controller for onboarding popup
$allModalCategories = $allCategories ?? [];
$isOnboarded = !empty($profile['is_onboarded']);
$shouldShowModal = (isset($_GET['onboarding']) && $_GET['onboarding'] == '1') && !$isOnboarded;
?>

<!-- 3-STEP ONBOARDING JOB PREFERENCES POPUP MODAL -->
<div id="onboardingPrefModal" class="modal-overlay seeker-ob-modal-overlay<?= $shouldShowModal ? ' is-open' : '' ?>">
    <div class="modal active nh-modal-panel nh-mw-680 seeker-ob-modal-dialog" style="opacity:1; visibility:visible; position:relative; transform:none;">
        
        <!-- Modal Header -->
        <div class="seeker-ob-modal-head">
            <div class="nh-d-flex nh-ai-center nh-gap-12">
                <div class="seeker-ob-head-icon">
                    <i class="fas fa-magic"></i>
                </div>
                <div>
                    <h2 class="seeker-ob-head-title">
                        Set Your Job Preferences
                    </h2>
                    <p class="seeker-ob-head-sub">
                        Get matched with real-time job openings instantly
                    </p>
                </div>
            </div>
            <button type="button" data-csp-click="closeOnboardingModal" class="nh-bg-none nh-b-none nh-fs-20 nh-c-muted nh-cur-pointer nh-p-4-8 nh-br-8" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Stepper Dots -->
        <div class="seeker-ob-stepper">
            <div id="modalStepDot1" class="seeker-ob-dot is-active"></div>
            <div id="modalStepDot2" class="seeker-ob-dot"></div>
            <div id="modalStepDot3" class="seeker-ob-dot"></div>
        </div>

        <!-- Modal Form Content -->
        <form method="POST" action="<?= url('/seeker/preferences') ?>" id="modalPreferencesForm">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="dashboard">

            <!-- STEP 1: Categories -->
            <div id="modalStep1" class="seeker-ob-step">
                <div class="nh-mb-16">
                    <div class="nh-fs-11 nh-tt-upper nh-fw-700 nh-c-primary nh-ls-05 nh-mb-2">
                        Step 1 of 3 · Job Categories
                    </div>
                    <h3 class="seeker-ob-step-h4">
                        Which type of jobs are you looking for?
                    </h3>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Select at least 1 category (or skip to the next step).
                    </p>
                </div>

                <div class="nh-grid-fill-180 nh-gap-10">
                    <?php foreach ($allModalCategories as $mcat): 
                        $mRawIcon = trim($mcat['icon'] ?? '');
                        $mIconClass = empty($mRawIcon) ? 'fas fa-briefcase' : (str_starts_with($mRawIcon, 'fa') ? $mRawIcon : 'fas fa-' . $mRawIcon);
                    ?>
                    <label class="modal-cat-chip nh-d-flex nh-ai-center nh-gap-10 nh-p-10-14 nh-br-12 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200e">
                        <input type="checkbox" class="seeker-hidden" name="category_ids[]" value="<?= (int)$mcat['id'] ?>" data-csp-change="toggleModalCat" data-csp-arg0-type="this">
                        <div class="mcat-icon seeker-ob-cat-icon">
                            <i class="<?= e($mIconClass) ?>"></i>
                        </div>
                        <span class="nh-fs-13 nh-fw-600 nh-c-text nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                            <?= e($mcat['name']) ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- STEP 2: Work Mode -->
            <div id="modalStep2" class="seeker-ob-step seeker-hidden">
                <div class="nh-mb-18">
                    <div class="nh-fs-11 nh-tt-upper nh-fw-700 nh-c-primary nh-ls-05 nh-mb-2">
                        Step 2 of 3 · Work Arrangement
                    </div>
                    <h3 class="seeker-ob-step-h4">
                        Where do you prefer to work?
                    </h3>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Select all work modes you are comfortable with.
                    </p>
                </div>

                <div class="nh-d-flex nh-flex-col nh-gap-12">
                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-14-18 nh-br-14 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <input type="checkbox" name="work_types[]" value="remote" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                            <div class="seeker-ob-mode-icon">
                                <i class="fas fa-home"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-600 nh-c-text">Remote / Work from Home</div>
                                <div class="nh-fs-115 nh-c-muted">100% remote job opportunities</div>
                            </div>
                        </div>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--lg"></i>
                    </label>

                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-14-18 nh-br-14 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <input type="checkbox" name="work_types[]" value="hybrid" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                            <div class="seeker-ob-mode-icon">
                                <i class="fas fa-laptop-house"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-600 nh-c-text">Hybrid</div>
                                <div class="nh-fs-115 nh-c-muted">Flexible combination of home and office</div>
                            </div>
                        </div>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--lg"></i>
                    </label>

                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-14-18 nh-br-14 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <input type="checkbox" name="work_types[]" value="onsite" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                            <div class="seeker-ob-mode-icon">
                                <i class="fas fa-building"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-600 nh-c-text">On-site / In-Office</div>
                                <div class="nh-fs-115 nh-c-muted">Physical office location based</div>
                            </div>
                        </div>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--lg"></i>
                    </label>
                </div>
            </div>

            <!-- STEP 3: Employment Type -->
            <div id="modalStep3" class="seeker-ob-step seeker-hidden">
                <div class="nh-mb-18">
                    <div class="nh-fs-11 nh-tt-upper nh-fw-700 nh-c-primary nh-ls-05 nh-mb-2">
                        Step 3 of 3 · Employment Type & Alerts
                    </div>
                    <h3 class="seeker-ob-step-h4">
                        Employment Type & Real-Time Alerts
                    </h3>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Select contract types and confirm your notification preferences.
                    </p>
                </div>

                <div class="seeker-ob-type-grid">
                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-12-14 nh-br-12 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <input type="checkbox" name="job_types[]" value="full_time" checked class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                        <span class="nh-fs-13 nh-fw-600 nh-c-text"><i class="fas fa-briefcase nh-c-primary nh-mr-6"></i> Full-time</span>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--sm is-checked"></i>
                    </label>
                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-12-14 nh-br-12 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <input type="checkbox" name="job_types[]" value="part_time" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                        <span class="nh-fs-13 nh-fw-600 nh-c-text"><i class="fas fa-clock nh-c-primary nh-mr-6"></i> Part-time</span>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--sm"></i>
                    </label>
                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-12-14 nh-br-12 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <input type="checkbox" name="job_types[]" value="contract" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                        <span class="nh-fs-13 nh-fw-600 nh-c-text"><i class="fas fa-file-contract nh-c-primary nh-mr-6"></i> Contract</span>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--sm"></i>
                    </label>
                    <label class="modal-mode-card nh-d-flex nh-ai-center nh-jc-between nh-p-12-14 nh-br-12 nh-b-border-15 nh-bg-card nh-cur-pointer nh-tr-all-200">
                        <input type="checkbox" name="job_types[]" value="internship" class="seeker-hidden" data-csp-change="toggleModalPill" data-csp-arg0-type="this">
                        <span class="nh-fs-13 nh-fw-600 nh-c-text"><i class="fas fa-graduation-cap nh-c-primary nh-mr-6"></i> Internship</span>
                        <i class="fas fa-check-circle modal-check-icon seeker-ob-check-icon seeker-ob-check-icon--sm"></i>
                    </label>
                </div>

                <!-- Alert Badge Info -->
                <div class="seeker-ob-alert-box">
                    <i class="fas fa-bell nh-c-emerald nh-fs-18"></i>
                    <div class="nh-fs-125 nh-c-text nh-lh-14">
                        <strong>Instant alerts activated!</strong> You will receive real-time notifications in your navbar bell and email when matching jobs are posted.
                    </div>
                </div>
            </div>

            <!-- Modal Action Footers -->
            <div class="seeker-ob-modal-footer">
                <!-- Step 1 Footer -->
                <div id="modalFooterStep1" class="nh-d-flex nh-w-100 nh-jc-between nh-ai-center">
                    <button type="button" class="btn btn-ghost nh-c-muted nh-fs-13" data-csp-click="closeOnboardingModal">
                        Skip All
                    </button>
                    <div class="nh-d-flex nh-gap-8">
                        <button type="button" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="2" data-csp-arg0-type="number">
                            Skip to Step 2
                        </button>
                        <button type="button" class="btn btn-primary nh-fs-135 nh-p-8-20 nh-fw-600 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="2" data-csp-arg0-type="number">
                            Next: Work Mode →
                        </button>
                    </div>
                </div>

                <!-- Step 2 Footer -->
                <div id="modalFooterStep2" class="seeker-ob-footer-step seeker-hidden">
                    <button type="button" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="1" data-csp-arg0-type="number">
                        ← Back
                    </button>
                    <div class="nh-d-flex nh-gap-8">
                        <button type="button" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="3" data-csp-arg0-type="number">
                            Skip to Step 3
                        </button>
                        <button type="button" class="btn btn-primary nh-fs-135 nh-p-8-20 nh-fw-600 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="3" data-csp-arg0-type="number">
                            Next: Employment Type →
                        </button>
                    </div>
                </div>

                <!-- Step 3 Footer -->
                <div id="modalFooterStep3" class="seeker-ob-footer-step seeker-hidden">
                    <button type="button" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-10" data-csp-click="goToModalStep" data-csp-arg0="2" data-csp-arg0-type="number">
                        ← Back
                    </button>
                    <button type="submit" class="btn btn-primary seeker-ob-finish-btn">
                        <i class="fas fa-check-circle"></i> Save Preferences & Finish
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>



<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    // Strip any residual onboarding parameter from history to prevent back button from re-triggering modal
    if (window.history && window.history.replaceState && window.location.search.includes('onboarding=')) {
        window.history.replaceState(null, document.title, '<?= url('/seeker/dashboard') ?>');
    }
});

function closeOnboardingModal() {
    const modal = document.getElementById('onboardingPrefModal');
    if (modal) modal.style.display = 'none';
    
    // Submit skip to permanently mark is_onboarded = 1
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    fetch('<?= url('/seeker/preferences/skip') ?>', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-CSRF-TOKEN': csrfToken
        },
        body: 'csrf_token=' + encodeURIComponent(csrfToken)
    }).catch(() => {});
}

function goToModalStep(step) {
    document.getElementById('modalStep1').style.display = (step === 1) ? 'block' : 'none';
    document.getElementById('modalStep2').style.display = (step === 2) ? 'block' : 'none';
    document.getElementById('modalStep3').style.display = (step === 3) ? 'block' : 'none';

    document.getElementById('modalFooterStep1').style.display = (step === 1) ? 'flex' : 'none';
    document.getElementById('modalFooterStep2').style.display = (step === 2) ? 'flex' : 'none';
    document.getElementById('modalFooterStep3').style.display = (step === 3) ? 'flex' : 'none';

    document.getElementById('modalStepDot1').style.background = (step >= 1) ? 'var(--primary)' : 'var(--border-color)';
    document.getElementById('modalStepDot2').style.background = (step >= 2) ? 'var(--primary)' : 'var(--border-color)';
    document.getElementById('modalStepDot3').style.background = (step >= 3) ? 'var(--primary)' : 'var(--border-color)';
}

function toggleModalCat(checkbox) {
    const card = checkbox.closest('.modal-cat-chip');
    const icon = card.querySelector('.mcat-icon');
    if (checkbox.checked) {
        card.classList.add('selected');
        card.style.borderColor = 'var(--primary)';
        card.style.background = 'rgba(108, 99, 255, 0.05)';
        icon.style.background = 'var(--primary)';
        icon.style.color = '#fff';
    } else {
        card.classList.remove('selected');
        card.style.borderColor = 'var(--border-color)';
        card.style.background = 'var(--bg-card)';
        icon.style.background = 'rgba(108, 99, 255, 0.08)';
        icon.style.color = 'var(--primary)';
    }
}

function toggleModalPill(checkbox) {
    const card = checkbox.closest('.modal-mode-card');
    const checkIcon = card.querySelector('.modal-check-icon');
    if (checkbox.checked) {
        card.classList.add('selected');
        card.style.borderColor = 'var(--primary)';
        card.style.background = 'rgba(108, 99, 255, 0.05)';
        if (checkIcon) checkIcon.style.opacity = '1';
    } else {
        card.classList.remove('selected');
        card.style.borderColor = 'var(--border-color)';
        card.style.background = 'var(--bg-card)';
        if (checkIcon) checkIcon.style.opacity = '0';
    }
}

// =========================================================================
// JOB SEEKER REAL-TIME REACTIVE ENGINE
// =========================================================================
(function() {
    var bindTab = typeof window.registerTabListener === 'function'
        ? window.registerTabListener
        : function(target, evt, fn, opts) { target.addEventListener(evt, fn, opts); };

    function escHtml(v) {
        return String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function safeLink(rawUrl) {
        var s = String(rawUrl || '').trim();
        if (/^(\/|https?:\/\/)/i.test(s)) return s;
        return '';
    }

    function animateCount(el, newVal) {
        if (!el) return;
        const cur = parseInt(el.textContent) || 0;
        if (cur !== newVal) {
            el.textContent = newVal;
            el.classList.remove('metric-pulse');
            void el.offsetWidth;
            el.classList.add('metric-pulse');
        }
    }

    // 1. Listen for Application Status Updates
    bindTab(window, 'nexhire:status_changed', function(e) {
        const ev = e.detail;
        if (!ev || !ev.application_id) return;

        // Update badge in Recent Applications
        const badge = document.getElementById('seeker-recent-badge-' + ev.application_id);
        if (badge) {
            badge.className = 'badge ' + (ev.status_class || 'badge-primary');
            badge.textContent = ev.status_label || ev.status;
            badge.classList.remove('metric-pulse');
            void badge.offsetWidth;
            badge.classList.add('metric-pulse');
        }

        // Update pipeline badge
        if (ev.status) {
            const pipeCount = document.getElementById('pipeline-count-' + ev.status);
            if (pipeCount) {
                const count = parseInt(pipeCount.textContent) || 0;
                animateCount(pipeCount, count + 1);
                const stage = document.getElementById('pipeline-stage-' + ev.status);
                if (stage) stage.classList.add('active');
            }
        }
    });

    // 2. Listen for Newly Scheduled Interview
    bindTab(window, 'nexhire:interview_scheduled', function(e) {
        const ev = e.detail;
        if (!ev || !ev.application_id) return;

        // Update badge to Interview
        const badge = document.getElementById('seeker-recent-badge-' + ev.application_id);
        if (badge) {
            badge.className = 'badge badge-warning';
            badge.textContent = 'Interview Scheduled';
            badge.classList.add('metric-pulse');
        }

        // Inject direct Call Button
        const actionSpan = document.getElementById('seeker-recent-interview-' + ev.application_id);
        const rawUrl = ev.room_token ? ('<?= url('/interview/room/') ?>/' + encodeURIComponent(ev.room_token)) : ev.meeting_link;
        const joinUrl = safeLink(rawUrl);
        if (actionSpan && joinUrl) {
            actionSpan.innerHTML = `
                <a href="${escHtml(joinUrl)}" class="btn btn-sm btn-primary seeker-join-call-pill">
                    <i class="fas fa-video"></i> Join Call (${escHtml(ev.date || 'Today')})
                </a>
            `;
        }

        // Increment shortlisted/interview metric
        const shortEl = document.getElementById('seeker-stat-shortlisted');
        if (shortEl) {
            animateCount(shortEl, (parseInt(shortEl.textContent) || 0) + 1);
        }
    });

    // 3. Listen for Periodic Seeker Metrics Updates
    bindTab(window, 'nexhire:metrics_updated', function(e) {
        const m = e.detail;
        if (!m) return;

        if (m.total_applied !== undefined) {
            animateCount(document.getElementById('seeker-stat-total-applied'), m.total_applied);
        }
        if (m.shortlisted !== undefined) {
            animateCount(document.getElementById('seeker-stat-shortlisted'), m.shortlisted);
        }
        if (m.under_review !== undefined) {
            animateCount(document.getElementById('seeker-stat-under-review'), m.under_review);
        }
    });
    if (window.NexHireActions) {
        window.NexHireActions.register({
            closeOnboardingModal: closeOnboardingModal,
            goToModalStep: goToModalStep,
            toggleModalCat: toggleModalCat,
            toggleModalPill: toggleModalPill
        });
    }
})();
</script>


