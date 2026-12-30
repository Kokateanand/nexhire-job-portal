<link rel="stylesheet" href="<?= asset('css/seeker-dashboard.css') ?>">

<div class="dashboard-container dashboard-container--medium seeker-page-wrap">
    <!-- Page Header -->
    <div class="seeker-alerts-header">
        <div>
            <div class="seeker-kicker-pill">
                <i class="fas fa-bell"></i> Job Alerts & Instant Matching
            </div>
            <h1 class="seeker-page-h1">
                Job Alerts & Instant Preferences
            </h1>
            <p class="nh-c-sec nh-fs-14 nh-m-0">
                Manage your instant category notifications, work mode preferences, and custom keyword alerts.
            </p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <button type="button" class="btn btn-primary seeker-btn-wiz-lg" data-csp-click="openAlertsPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                <i class="fas fa-sliders-h"></i> Update Instant Preferences
            </button>
            <a href="<?= url('/dashboard') ?>" class="btn btn-secondary seeker-btn-dash">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- SECTION 1: INSTANT PREFERENCES & ACTIVE CATEGORIES WIDGET (For Old / Existing Users to update anytime) -->
    <div class="glass-card mb-4 seeker-alerts-hero">
        <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-16 nh-mb-18">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div class="seeker-hero-icon-44">
                    <i class="fas fa-bolt"></i>
                </div>
                <div>
                    <h3 class="seeker-hero-h3">
                        Instant Alert Categories (Real-Time Matching)
                    </h3>
                    <p class="nh-fs-13 nh-c-sec nh-m-0">
                        Whenever an employer posts a job in these categories, an instant notification is sent to your navbar bell &amp; email. Use <strong>Update Instant Preferences</strong> above to customize anytime.
                    </p>
                </div>
            </div>
        </div>

        <!-- Active Category Badges -->
        <div class="nh-d-flex nh-flex-wrap nh-gap-10 nh-ai-center nh-mb-16">
            <?php if (empty($userPrefCats)): ?>
                <div class="seeker-alert-warn-box">
                    <i class="fas fa-exclamation-triangle"></i>
                    <span class="nh-flex-min-220">No preferred categories selected yet! Click <strong>"Update Instant Preferences"</strong> to pick your roles and start receiving instant job alerts.</span>
                    <button type="button" data-csp-click="openAlertsPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number" class="btn btn-primary btn-sm nh-ml-auto nh-br-8 nh-shrink-0">Select Categories</button>
                </div>
            <?php else: ?>
                <?php foreach ($userPrefCats as $ucat): 
                    $uicon = trim($ucat['icon'] ?? '');
                    $uiconClass = empty($uicon) ? 'fas fa-briefcase' : (str_starts_with($uicon, 'fa') ? $uicon : 'fas fa-' . $uicon);
                ?>
                <div class="seeker-cat-pill">
                    <i class="<?= e($uiconClass) ?> nh-c-primary"></i>
                    <?= e($ucat['name']) ?>
                    <span class="seeker-cat-pill-tag">ACTIVE</span>
                </div>
                <?php endforeach; ?>
                <button type="button" data-csp-click="openAlertsPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number" class="seeker-cat-add-btn">
                    <i class="fas fa-plus"></i> Add More
                </button>
            <?php endif; ?>
        </div>

        <!-- Work Mode, Track & Delivery Summary -->
        <?php
            $trackExpLabel = !empty($seekerTrack['is_fresher'])
                ? 'Fresher (0 yrs)'
                : (!empty($seekerTrack['exp_declared']) ? rtrim(rtrim(number_format((float)$seekerTrack['exp_years'], 1), '0'), '.') . ' yrs experience' : 'All Experience Levels');
            $trackCity = trim((string)($seekerTrack['city'] ?? ''));
            $trackCountry = trim((string)($seekerTrack['country'] ?? 'India'));
            $trackLocLabel = $trackCity !== ''
                ? ($trackCity . ($trackCountry === 'Outside India' ? ' (Outside India)' : ''))
                : ($trackCountry === 'Outside India' ? 'Outside India' : 'Anywhere in India');
            $emailJobsActive = !isset($seekerTrack['email_jobs']) || (int)$seekerTrack['email_jobs'] === 1;
        ?>
        <div class="seeker-track-summary">
            <div>
                <strong class="nh-c-text">Career Track:</strong> 
                <span class="badge seeker-track-badge"><?= e($trackExpLabel) ?></span>
            </div>
            <div>
                <strong class="nh-c-text">Location:</strong> 
                <?= e($trackLocLabel) ?>
            </div>
            <div>
                <strong class="nh-c-text">Work Mode:</strong> 
                <?= !empty($preferredWorkTypes) ? e(implode(', ', array_map('ucfirst', $preferredWorkTypes))) : 'Any (All open)' ?>
            </div>
            <div>
                <strong class="nh-c-text">Email Alerts:</strong> 
                <form method="POST" action="<?= url('/seeker/job-alerts/toggle-email') ?>" class="nh-d-iflex nh-ai-center nh-gap-6 nh-m-0">
                    <?= csrf_field() ?>
                    <?php if ($emailJobsActive): ?>
                        <span class="nh-c-emerald nh-fw-700"><i class="fas fa-check-circle"></i> Active</span>
                        <button type="submit" class="nh-bg-none nh-b-none nh-c-muted nh-fs-115 nh-td-under nh-cur-pointer nh-p-0">(Pause)</button>
                    <?php else: ?>
                        <span class="nh-c-warning nh-fw-700"><i class="fas fa-pause-circle"></i> Paused</span>
                        <button type="submit" class="nh-bg-none nh-b-none nh-c-primary nh-fs-115 nh-td-under nh-cur-pointer nh-p-0">(Resume)</button>
                    <?php endif; ?>
                </form>
            </div>
            <div class="nh-ml-auto">
                <a href="<?= url('/seeker/profile') ?>" class="nh-fs-12 nh-fw-600 nh-c-primary nh-td-none"><i class="fas fa-pen"></i> Edit Track / City</a>
            </div>
        </div>
    </div>

    <!-- SECTION 1.5: LIVE MATCHING JOB SUGGESTIONS -->
    <div class="glass-card mb-4 seeker-alerts-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12 nh-mb-16">
            <div>
                <h3 class="seeker-alerts-card-h3">
                    <div class="seeker-icon-sq-32 seeker-icon-sq-32--primary">
                        <i class="fas fa-sparkles"></i>
                    </div>
                    Live Job Suggestions Matching Your Track
                    <span class="badge success seeker-open-now-badge"><?= (int)($totalMatchingCount ?? 0) ?> open now</span>
                </h3>
                <p class="nh-m-0 nh-fs-13 nh-c-sec">
                    Real-time jobs matched against your <?= e($trackExpLabel) ?>, <?= e($trackLocLabel) ?> &amp; alert preferences.
                </p>
            </div>
            <a href="<?= url('/jobs') ?>" class="btn btn-outline btn-sm nh-br-10 nh-fw-600">
                Browse All Jobs <i class="fas fa-arrow-right nh-ml-4 nh-fs-11"></i>
            </a>
        </div>

        <?php if (empty($matchingPreviewJobs)): ?>
        <div class="seeker-match-empty">
            <span><i class="fas fa-bell nh-c-primary nh-mr-6"></i> No active openings strictly match all your current filters right this minute — your alerts are armed and will notify you the instant a match goes live!</span>
            <a href="<?= url('/jobs') ?>" class="btn btn-primary btn-sm nh-br-8">Explore All Open Roles</a>
        </div>
        <?php else: ?>
        <div class="grid grid-2 gap-2">
            <?php foreach ($matchingPreviewJobs as $mJob): ?>
            <div class="seeker-match-card">
                <div>
                    <a href="<?= e(jobUrl($mJob)) ?>" class="nh-fw-700 nh-fs-145 nh-c-text nh-td-none nh-d-block nh-mb-4">
                        <?= e($mJob['title']) ?>
                    </a>
                    <div class="nh-fs-125 nh-c-muted nh-mb-8">
                        <?= e($mJob['company_name'] ?: 'Company') ?> · <?= e($mJob['loc_city'] ?: ($mJob['city'] ?: 'Remote')) ?> · <?= ($mJob['experience_min'] === null || (float)$mJob['experience_min'] <= 1.0) ? 'Fresher Friendly' : (e((string)$mJob['experience_min']) . '-' . e((string)($mJob['experience_max'] ?? ($mJob['experience_min'] + 3))) . ' yrs') ?>
                    </div>
                    <?php if (!empty($mJob['match_badges'])): ?>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-6">
                        <?php foreach ($mJob['match_badges'] as $badgeText): ?>
                        <span class="seeker-match-pill"><?= e($badgeText) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="seeker-match-card-foot">
                    <span class="nh-c-muted"><?= timeAgo($mJob['created_at']) ?></span>
                    <a href="<?= e(jobUrl($mJob)) ?>" class="nh-fw-700 nh-c-primary nh-td-none">View &amp; Apply &rarr;</a>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- SECTION 2: CREATE CUSTOM KEYWORD / LOCATION ALERT (Pre-filled from profile, fully editable) -->
    <?php
        $defaultStateId = !empty($profile['state_id']) ? (int)$profile['state_id'] : 0;
        $defaultDistrictId = !empty($profile['district_id']) ? (int)$profile['district_id'] : 0;
        $defaultWorkType = (count($preferredWorkTypes ?? []) === 1 && in_array(strtolower((string)$preferredWorkTypes[0]), ['remote', 'onsite', 'hybrid'], true))
            ? strtolower((string)$preferredWorkTypes[0])
            : '';
        $defaultJobType = (!empty($preferredJobTypes) && count($preferredJobTypes) === 1 && in_array(strtolower((string)$preferredJobTypes[0]), ['full_time', 'part_time', 'internship', 'freelance', 'contract'], true))
            ? strtolower((string)$preferredJobTypes[0])
            : '';
    ?>
    <div class="glass-card mb-4 seeker-alerts-card">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10 nh-mb-18">
            <h3 class="seeker-alerts-card-h3 seeker-alerts-card-h3--flush">
                <div class="seeker-icon-sq-32 seeker-icon-sq-32--accent">
                    <i class="fas fa-plus-circle"></i>
                </div>
                Create Custom Keyword & Location Alert
            </h3>
            <?php if ($defaultStateId > 0 || $defaultWorkType !== ''): ?>
            <button type="button" data-csp-click="resetCreateAlertDefaults" class="btn btn-outline btn-sm nh-fs-115 nh-br-8">
                Clear to Any Location / Mode
            </button>
            <?php endif; ?>
        </div>
        <form method="POST" action="<?= url('/seeker/job-alerts/create') ?>" id="createAlertForm">
            <?= csrf_field() ?>
            <div class="grid grid-3 gap-2">
                <div class="form-group">
                    <label for="createAlertKeywords" class="form-label nh-fw-600 nh-fs-13">Job Title or Keywords</label>
                    <input type="text" id="createAlertKeywords" name="keywords" class="form-control" placeholder="e.g. PHP Developer, Back Office, BPO..." />
                </div>
                <div class="form-group">
                    <label for="createAlertCategoryId" class="form-label nh-fw-600 nh-fs-13">Category</label>
                    <select id="createAlertCategoryId" name="category_id" class="form-control">
                        <option value="">Any Category</option>
                        <?php foreach ($categories as $cat): ?>
                        <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fw-600 nh-fs-13"><i class="fas fa-map-marker-alt nh-c-primary nh-mr-4"></i> State</label>
                    <select name="state_id" id="alertStateSelect" aria-label="Filter job alert state" class="form-control" data-default-state="<?= (int)$defaultStateId ?>" data-csp-change="loadAlertDistricts" data-csp-arg0-type="value">
                        <option value="">Any State</option>
                        <?php foreach (($states ?? []) as $st): ?>
                        <option value="<?= (int)$st['id'] ?>" <?= (int)$st['id'] === $defaultStateId ? 'selected' : '' ?>><?= e($st['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fw-600 nh-fs-13"><i class="fas fa-city nh-c-primary nh-mr-4"></i> District</label>
                    <select name="district_id" id="alertDistrictSelect" aria-label="Filter job alert district" class="form-control" data-default-district="<?= (int)$defaultDistrictId ?>">
                        <option value="">Any District</option>
                        <?php foreach (($defaultDistricts ?? []) as $dst): ?>
                        <option value="<?= (int)$dst['id'] ?>" <?= (int)$dst['id'] === $defaultDistrictId ? 'selected' : '' ?>><?= e($dst['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fw-600 nh-fs-13">Job Type</label>
                    <select name="job_type" class="form-control" id="createAlertJobType" aria-label="Preferred job type">
                        <option value="">Any Type</option>
                        <option value="full_time" <?= $defaultJobType === 'full_time' ? 'selected' : '' ?>>Full Time</option>
                        <option value="part_time" <?= $defaultJobType === 'part_time' ? 'selected' : '' ?>>Part Time</option>
                        <option value="internship" <?= $defaultJobType === 'internship' ? 'selected' : '' ?>>Internship</option>
                        <option value="freelance" <?= $defaultJobType === 'freelance' ? 'selected' : '' ?>>Freelance</option>
                        <option value="contract" <?= $defaultJobType === 'contract' ? 'selected' : '' ?>>Contract</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label nh-fw-600 nh-fs-13">Work Mode</label>
                    <select name="work_type" class="form-control" id="createAlertWorkType" aria-label="Preferred work mode">
                        <option value="">Any Mode</option>
                        <option value="remote" <?= $defaultWorkType === 'remote' ? 'selected' : '' ?>>Remote</option>
                        <option value="onsite" <?= $defaultWorkType === 'onsite' ? 'selected' : '' ?>>On-site</option>
                        <option value="hybrid" <?= $defaultWorkType === 'hybrid' ? 'selected' : '' ?>>Hybrid</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="createAlertFrequency" class="form-label nh-fw-600 nh-fs-13">Alert Frequency</label>
                    <select id="createAlertFrequency" name="frequency" class="form-control">
                        <option value="daily">Daily Digest</option>
                        <option value="weekly">Weekly Digest</option>
                    </select>
                </div>
            </div>
            <button type="submit" class="btn btn-primary seeker-btn-create-alert">
                <i class="fas fa-bell"></i> Create Alert
            </button>
        </form>
    </div>

    <!-- SECTION 3: EXISTING CUSTOM ALERTS -->
    <div class="glass-card seeker-alerts-card">
        <h3 class="seeker-alerts-card-h3 seeker-alerts-card-h3--mb20">
            <div class="seeker-icon-sq-32 seeker-icon-sq-32--primary">
                <i class="fas fa-list"></i>
            </div>
            Your Custom Saved Alerts
        </h3>
        <?php if (empty($alerts)): ?>
        <div class="empty-state seeker-alerts-empty">
            <div class="empty-state-icon seeker-alerts-empty-icon"><i class="fas fa-bell-slash"></i></div>
            <div class="empty-state-title nh-fw-700 nh-fs-16 nh-mb-6">No custom keyword alerts yet</div>
            <p class="nh-maxw-480 seeker-alerts-empty-desc">
                You can create specific keyword and location alerts above, or use your Instant Categories widget at the top for real-time notifications.
            </p>
        </div>
        <?php else: ?>
        <div class="nh-d-flex nh-flex-col nh-gap-12">
            <?php foreach ($alerts as $alert):
                $alertDisplayTitle = $alert['keywords']
                    ? e($alert['keywords'])
                    : (!empty($alert['category_name'])
                        ? e($alert['category_name']) . ' Openings'
                        : (!empty($trackCity) ? 'Jobs in ' . e($trackCity) : 'All Matching Jobs'));
                $alertLocDisplay = !empty($alert['district_name'])
                    ? $alert['district_name']
                    : (!empty($alert['location_name']) ? $alert['location_name'] : $trackCity);
                $ruleMatchCount = (int)($alert['match_count'] ?? 0);
            ?>
            <div class="seeker-saved-alert-row<?= empty($alert['is_active']) ? ' is-paused' : '' ?>">
                <div>
                    <div class="nh-fw-700 nh-fs-15 nh-c-text nh-mb-6 nh-ff-heading nh-d-flex nh-ai-center nh-gap-8 nh-flex-wrap">
                        <i class="fas fa-search nh-c-primary"></i>
                        <span><?= $alertDisplayTitle ?></span>
                        <?= !empty($alert['is_active']) ? '<span class="badge success seeker-alert-status-pill"><i class="fas fa-check-circle"></i> Active</span>' : '<span class="badge secondary seeker-alert-status-pill"><i class="fas fa-pause-circle"></i> Paused</span>' ?>
                        <span class="badge seeker-alert-matches-pill"><?= (int)$ruleMatchCount ?> active match<?= $ruleMatchCount === 1 ? '' : 'es' ?></span>
                    </div>
                    <div class="nh-d-flex nh-gap-14 nh-fs-13 nh-c-muted nh-flex-wrap">
                        <?php if (!empty($alert['category_name'])): ?><span><i class="fas fa-tag"></i> <?= e($alert['category_name']) ?></span><?php endif; ?>
                        <?php if (!empty($alert['location_name'])): ?><span><i class="fas fa-map-marker-alt"></i> <?= e($alert['location_name']) ?></span><?php endif; ?>
                        <?php if (!empty($alertLocDisplay) && $alertLocDisplay !== ($alert['location_name'] ?? '')): ?><span><i class="fas fa-city"></i> <?= e($alertLocDisplay) ?></span><?php endif; ?>
                        <?php if (!empty($alert['salary_min'])): ?><span><i class="fas fa-money-bill-wave"></i> Min <?= e(formatCurrency((float)$alert['salary_min'], 0)) ?></span><?php endif; ?>
                        <?php if (!empty($alert['job_type'])): ?><span><i class="fas fa-briefcase"></i> <?= e(ucfirst(str_replace('_',' ',$alert['job_type']))) ?></span><?php endif; ?>
                        <?php if (!empty($alert['work_type'])): ?><span><i class="fas fa-home"></i> <?= e(ucfirst($alert['work_type'])) ?></span><?php endif; ?>
                        <span><i class="fas fa-clock"></i> <?= e(ucfirst($alert['frequency'])) ?> alert</span>
                        <?php if (!empty($alert['last_sent_at'])): ?><span><i class="fas fa-check"></i> Last sent: <?= timeAgo($alert['last_sent_at']) ?></span><?php endif; ?>
                    </div>
                </div>
                <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                    <button type="button" class="btn btn-outline btn-sm seeker-alert-edit-btn"
                        data-csp-click="openEditAlertModal" data-csp-arg0-type="this"
                        data-alert='<?= e(json_encode([
                            'id'          => (int)$alert['id'],
                            'keywords'    => (string)($alert['keywords'] ?? ''),
                            'category_id' => (string)($alert['category_id'] ?? ''),
                            'state_id'    => (string)($alert['state_id'] ?? ''),
                            'district_id' => (string)($alert['district_id'] ?? ''),
                            'job_type'    => (string)($alert['job_type'] ?? ''),
                            'work_type'   => (string)($alert['work_type'] ?? ''),
                            'salary_min'  => (string)($alert['salary_min'] ?? '0'),
                            'frequency'   => (string)($alert['frequency'] ?? 'daily'),
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP)) ?>'>
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <form method="POST" action="<?= e(url('/seeker/job-alerts/toggle/' . $alert['id'])) ?>">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline btn-sm seeker-alert-action-btn" aria-label="<?= !empty($alert['is_active']) ? 'Deactivate job alert' : 'Activate job alert' ?>" title="<?= !empty($alert['is_active']) ? 'Deactivate job alert' : 'Activate job alert' ?>">
                            <i class="fas <?= !empty($alert['is_active']) ? 'fa-pause' : 'fa-play' ?>"></i>
                            <?= !empty($alert['is_active']) ? 'Deactivate' : 'Activate' ?>
                        </button>
                    </form>
                    <form method="POST" action="<?= e(url('/seeker/job-alerts/delete/' . $alert['id'])) ?>" data-confirm="Delete this alert?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-danger btn-sm seeker-alert-action-btn"><i class="fas fa-trash"></i> Delete</button>
                    </form>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- =========================================================================
     EDIT SAVED JOB ALERT MODAL
     ========================================================================= -->
<div id="editJobAlertModal" class="modal-overlay seeker-edit-alert-overlay">
    <div class="nh-modal-panel nh-mw-620 seeker-edit-alert-card">
        <div class="nh-p-18-24 nh-bb-border nh-d-flex nh-ai-center nh-jc-between nh-bg-sec">
            <h3 class="seeker-edit-alert-title"><i class="fas fa-edit nh-c-primary nh-mr-6"></i> Edit Job Alert</h3>
            <button type="button" data-csp-click="closeEditAlertModal" class="nh-bg-none nh-b-none nh-fs-18 nh-c-muted nh-cur-pointer" aria-label="Close">&times;</button>
        </div>
        <form method="POST" id="editJobAlertForm" action="">
            <?= csrf_field() ?>
            <div class="seeker-edit-alert-body">
                <div class="grid grid-2 gap-2">
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">Keywords</label>
                        <input type="text" name="keywords" id="editAlertKeywords" class="form-control" placeholder="Job title or skill...">
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">Category</label>
                        <select name="category_id" id="editAlertCategory" class="form-control">
                            <option value="">Any Category</option>
                            <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">State</label>
                        <select name="state_id" id="editAlertState" class="form-control" data-csp-change="loadEditAlertDistricts" data-csp-arg0-type="value" data-csp-arg1="">
                            <option value="">Any State</option>
                            <?php foreach (($states ?? []) as $st): ?>
                            <option value="<?= (int)$st['id'] ?>"><?= e($st['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">District</label>
                        <select name="district_id" id="editAlertDistrict" class="form-control">
                            <option value="">Any District</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">Work Mode</label>
                        <select name="work_type" id="editAlertWorkType" class="form-control">
                            <option value="">Any Mode</option>
                            <option value="remote">Remote</option>
                            <option value="onsite">On-site</option>
                            <option value="hybrid">Hybrid</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">Job Type</label>
                        <select name="job_type" id="editAlertJobType" class="form-control">
                            <option value="">Any Type</option>
                            <option value="full_time">Full Time</option>
                            <option value="part_time">Part Time</option>
                            <option value="internship">Internship</option>
                            <option value="freelance">Freelance</option>
                            <option value="contract">Contract</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label nh-fs-13 nh-fw-600">Min Salary</label>
                        <input type="number" name="salary_min" id="editAlertSalary" min="0" class="form-control" placeholder="0">
                    </div>
                    <div class="form-group">
                        <label for="editAlertFrequency" class="form-label nh-fs-13 nh-fw-600">Frequency</label>
                        <select name="frequency" id="editAlertFrequency" class="form-control">
                            <option value="daily">Daily Digest</option>
                            <option value="weekly">Weekly Digest</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="seeker-edit-alert-foot">
                <button type="button" class="btn btn-outline" data-csp-click="closeEditAlertModal">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================================================================
     3-STEP POPUP MODAL DIALOG (For Old / Existing Users Updating Preferences)
     ========================================================================= -->
<div id="alertsPreferencesWizardModal" class="modal-overlay seeker-wiz-overlay">
    <div class="onboarding-modal-card nh-modal-panel nh-mw-720 seeker-wiz-dialog">
        
        <!-- Modal Top Bar -->
        <div class="seeker-wiz-head">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div class="seeker-wiz-head-icon">
                    <i class="fas fa-sliders-h"></i>
                </div>
                <div>
                    <h3 class="seeker-wiz-head-title">
                        Update Job Preferences & Instant Alerts
                    </h3>
                    <p class="seeker-wiz-head-sub">
                        Select preferred categories and work modes to update your instant job alerts
                    </p>
                </div>
            </div>
            <button type="button" data-csp-click="closeAlertsPopupWizard" class="seeker-wiz-close" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- 3-Step Progress Indicators in Modal -->
        <div class="seeker-wiz-stepper">
            <div class="modal-step-item active nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="alertsModalStep1" data-csp-click="openAlertsPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge is-active">1</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-primary">1. Categories</span>
            </div>

            <div class="mstep-line seeker-wiz-line" id="alertsModalLine1"></div>

            <div class="modal-step-item nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="alertsModalStep2" data-csp-click="openAlertsPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge">2</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-muted">2. Work Mode</span>
            </div>

            <div class="mstep-line seeker-wiz-line" id="alertsModalLine2"></div>

            <div class="modal-step-item nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="alertsModalStep3" data-csp-click="openAlertsPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge">3</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-muted">3. Save & Alerts</span>
            </div>
        </div>

        <!-- MODAL FORM -->
        <form method="POST" action="<?= url('/seeker/preferences') ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="alerts">

            <!-- STEP 1: Job Categories -->
            <div id="alertsPopupStep1" class="seeker-wiz-step">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-10">
                    <div>
                        <h4 class="seeker-wiz-step-h4">
                            Select Your Preferred Job Categories
                        </h4>
                        <p class="nh-m-0 nh-fs-13 nh-c-sec">
                            Select at least 1 category (<span id="alertsModalCountBadge" class="nh-fw-700 nh-c-primary"><?= count($selectedCatIds) ?></span> selected).
                        </p>
                    </div>
                    <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                        <input type="text" id="alertsCategorySearchInput" placeholder="Search..." data-csp-keyup="filterAlertsModalCategories" class="form-control nh-mw-140 seeker-wiz-search">
                        <button type="button" class="btn btn-outline seeker-wiz-chip-btn" data-csp-click="selectAllAlertsCategories" data-csp-arg0="true" data-csp-arg0-type="bool">All</button>
                        <button type="button" class="btn btn-outline seeker-wiz-chip-btn" data-csp-click="selectAllAlertsCategories" data-csp-arg0="false" data-csp-arg0-type="bool">Clear</button>
                    </div>
                </div>

                <div id="alertsCategoryGrid" class="seeker-wiz-cat-grid">
                    <?php foreach ($categories as $cat): 
                        $isSelected = in_array((int)$cat['id'], $selectedCatIds);
                        $rawIcon = trim($cat['icon'] ?? '');
                        $iconClass = empty($rawIcon) ? 'fas fa-briefcase' : (str_starts_with($rawIcon, 'fa') ? $rawIcon : 'fas fa-' . $rawIcon);
                    ?>
                    <label class="modal-cat-card <?= $isSelected ? 'selected' : '' ?>" data-name="<?= e(mb_strtolower((string)$cat['name'])) ?>">
                        <input type="checkbox" name="category_ids[]" value="<?= (int)$cat['id'] ?>" <?= $isSelected ? 'checked' : '' ?> data-csp-change="toggleAlertsCategoryCard" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                        
                        <div class="mcat-icon">
                            <i class="<?= e($iconClass) ?>"></i>
                        </div>

                        <div class="nh-flex-1 nh-min-w-0">
                            <div class="nh-fs-13 nh-fw-600 nh-c-text nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                                <?= e($cat['name']) ?>
                            </div>
                        </div>

                        <div class="mcat-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- STEP 2: Preferred Work Mode -->
            <div id="alertsPopupStep2" class="seeker-wiz-step seeker-wiz-step--hidden">
                <div class="nh-mb-18">
                    <h4 class="seeker-wiz-step-h4">
                        Preferred Work Mode
                    </h4>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Select all work arrangements you are open to:
                    </p>
                </div>

                <div class="nh-d-flex nh-flex-col nh-gap-12">
                    <?php 
                    $modalWorkModes = [
                        'remote' => ['label' => 'Remote / Work from Home', 'icon' => 'fas fa-home', 'desc' => '100% remote job opportunities from anywhere'],
                        'hybrid' => ['label' => 'Hybrid Work Mode', 'icon' => 'fas fa-laptop-house', 'desc' => 'Flexible mix of office days and remote work'],
                        'onsite' => ['label' => 'On-site / In-Office', 'icon' => 'fas fa-building', 'desc' => 'Physical office or company location based']
                    ];
                    foreach ($modalWorkModes as $key => $mode):
                        $isModeSelected = in_array($key, $preferredWorkTypes);
                    ?>
                    <label class="modal-pref-pill <?= $isModeSelected ? 'active' : '' ?>">
                        <div class="nh-d-flex nh-ai-center nh-gap-14">
                            <input type="checkbox" name="work_types[]" value="<?= e($key) ?>" <?= $isModeSelected ? 'checked' : '' ?> data-csp-change="toggleAlertsPillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                            <div class="seeker-wiz-mode-icon">
                                <i class="<?= e($mode['icon']) ?>"></i>
                            </div>
                            <div>
                                <div class="nh-fs-145 nh-fw-600 nh-c-text nh-mb-2"><?= e($mode['label']) ?></div>
                                <div class="nh-fs-12 nh-c-muted"><?= e($mode['desc']) ?></div>
                            </div>
                        </div>
                        <div class="mpref-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- STEP 3: Employment Type & Real-Time Alerts -->
            <div id="alertsPopupStep3" class="seeker-wiz-step seeker-wiz-step--hidden">
                <div class="nh-mb-18">
                    <h4 class="seeker-wiz-step-h4">
                        Employment Type & Alert Activation
                    </h4>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Choose contract types and confirm your real-time notification alerts.
                    </p>
                </div>

                <div class="seeker-wiz-jt-grid">
                    <?php 
                    $modalJobTypes = [
                        'full_time'  => ['label' => 'Full-time Permanent', 'icon' => 'fas fa-briefcase'],
                        'part_time'  => ['label' => 'Part-time Role', 'icon' => 'fas fa-clock'],
                        'contract'   => ['label' => 'Contract / Freelance', 'icon' => 'fas fa-file-contract'],
                        'internship' => ['label' => 'Internship / Trainee', 'icon' => 'fas fa-graduation-cap']
                    ];
                    foreach ($modalJobTypes as $key => $jt):
                        $isJtSelected = in_array($key, $preferredJobTypes);
                    ?>
                    <label class="modal-pref-pill modal-pref-pill--compact <?= $isJtSelected ? 'active' : '' ?>">
                        <div class="nh-d-flex nh-ai-center nh-gap-10">
                            <input type="checkbox" name="job_types[]" value="<?= e($key) ?>" <?= $isJtSelected ? 'checked' : '' ?> data-csp-change="toggleAlertsPillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                            <div class="seeker-wiz-jt-icon">
                                <i class="<?= e($jt['icon']) ?>"></i>
                            </div>
                            <div class="nh-fs-135 nh-fw-600 nh-c-text"><?= e($jt['label']) ?></div>
                        </div>
                        <div class="mpref-check mpref-check--sm">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>

                <div class="seeker-wiz-activated-box">
                    <div class="seeker-wiz-activated-icon">
                        <i class="fas fa-bolt"></i>
                    </div>
                    <div>
                        <div class="nh-fs-14 nh-fw-700 nh-c-text nh-mb-2">
                            Instant Alerts Activated
                        </div>
                        <div class="nh-fs-125 nh-c-sec">
                            You'll receive real-time notifications in your navbar bell and registered email as soon as matching vacancies are posted!
                        </div>
                    </div>
                </div>
            </div>

            <!-- FOOTERS -->
            <div class="seeker-wiz-foot">
                <div id="alertsPopupFooter1" class="nh-d-flex nh-w-100 nh-jc-between nh-ai-center">
                    <button type="button" class="btn btn-ghost nh-c-muted nh-fs-13" data-csp-click="closeAlertsPopupWizard">
                        Close
                    </button>
                    <div class="nh-d-flex nh-gap-10">
                        <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openAlertsPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                            Skip to Next →
                        </button>
                        <button type="button" class="btn btn-primary seeker-wiz-btn-next" data-csp-click="openAlertsPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                            Next: Work Mode →
                        </button>
                    </div>
                </div>

                <div id="alertsPopupFooter2" class="seeker-wiz-foot-hidden">
                    <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openAlertsPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                        ← Back to Step 1
                    </button>
                    <div class="nh-d-flex nh-gap-10">
                        <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openAlertsPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                            Skip to Next →
                        </button>
                        <button type="button" class="btn btn-primary seeker-wiz-btn-next" data-csp-click="openAlertsPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                            Next: Employment Type →
                        </button>
                    </div>
                </div>

                <div id="alertsPopupFooter3" class="seeker-wiz-foot-hidden">
                    <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openAlertsPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                        ← Back to Step 2
                    </button>
                    <button type="submit" class="btn btn-primary seeker-wiz-btn-finish">
                        <i class="fas fa-check-circle"></i> Save Preferences & Update Alerts 🚀
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function openAlertsPopupWizard(step) {
    const modal = document.getElementById('alertsPreferencesWizardModal');
    if (modal) modal.style.display = 'flex';

    document.getElementById('alertsPopupStep1').style.display = (step === 1) ? 'block' : 'none';
    document.getElementById('alertsPopupStep2').style.display = (step === 2) ? 'block' : 'none';
    document.getElementById('alertsPopupStep3').style.display = (step === 3) ? 'block' : 'none';

    document.getElementById('alertsPopupFooter1').style.display = (step === 1) ? 'flex' : 'none';
    document.getElementById('alertsPopupFooter2').style.display = (step === 2) ? 'flex' : 'none';
    document.getElementById('alertsPopupFooter3').style.display = (step === 3) ? 'flex' : 'none';

    for (let i = 1; i <= 3; i++) {
        const item = document.getElementById('alertsModalStep' + i);
        const badge = item.querySelector('.mstep-badge');
        const text = item.querySelector('span');

        if (i < step) {
            item.classList.add('active');
            badge.style.background = '#059669';
            badge.style.color = '#fff';
            badge.style.borderColor = '#059669';
            badge.innerHTML = '<i class="fas fa-check"></i>';
            text.style.color = '#059669';
        } else if (i === step) {
            item.classList.add('active');
            badge.style.background = 'var(--primary)';
            badge.style.color = '#fff';
            badge.style.borderColor = 'var(--primary)';
            badge.innerHTML = i;
            text.style.color = 'var(--primary)';
        } else {
            item.classList.remove('active');
            badge.style.background = 'var(--bg-secondary)';
            badge.style.color = 'var(--text-muted)';
            badge.style.borderColor = 'var(--border-color)';
            badge.innerHTML = i;
            text.style.color = 'var(--text-muted)';
        }
    }

    document.getElementById('alertsModalLine1').style.background = (step > 1) ? '#059669' : 'var(--border-color)';
    document.getElementById('alertsModalLine2').style.background = (step > 2) ? '#059669' : 'var(--border-color)';
}

function closeAlertsPopupWizard() {
    const modal = document.getElementById('alertsPreferencesWizardModal');
    if (modal) modal.style.display = 'none';
}

function toggleAlertsCategoryCard(checkbox) {
    const card = checkbox.closest('.modal-cat-card');
    const icon = card.querySelector('.mcat-icon');
    const checkIcon = card.querySelector('.mcat-check');
    
    if (checkbox.checked) {
        card.classList.add('selected');
        card.style.borderColor = 'var(--primary)';
        card.style.background = 'rgba(108, 99, 255, 0.05)';
        icon.style.background = 'var(--primary)';
        icon.style.color = '#fff';
        if (checkIcon) checkIcon.style.opacity = '1';
    } else {
        card.classList.remove('selected');
        card.style.borderColor = 'var(--border-color)';
        card.style.background = 'var(--bg-card)';
        icon.style.background = 'rgba(108, 99, 255, 0.08)';
        icon.style.color = 'var(--primary)';
        if (checkIcon) checkIcon.style.opacity = '0';
    }
    const count = document.querySelectorAll('#alertsPopupStep1 input[name="category_ids[]"]:checked').length;
    const badge = document.getElementById('alertsModalCountBadge');
    if (badge) badge.textContent = count;
}

function selectAllAlertsCategories(select) {
    const checkboxes = document.querySelectorAll('#alertsPopupStep1 input[name="category_ids[]"]');
    checkboxes.forEach(cb => {
        if (cb.closest('.modal-cat-card').style.display !== 'none') {
            cb.checked = select;
            toggleAlertsCategoryCard(cb);
        }
    });
}

let alertsCatFilterTimer = null;
function filterAlertsModalCategories() {
    clearTimeout(alertsCatFilterTimer);
    alertsCatFilterTimer = setTimeout(() => {
        const query = (document.getElementById('alertsCategorySearchInput')?.value || '').toLowerCase().trim();
        const cards = document.querySelectorAll('#alertsCategoryGrid .modal-cat-card');
        cards.forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const targetDisplay = (!query || name.includes(query)) ? 'flex' : 'none';
            if (card.style.display !== targetDisplay) card.style.display = targetDisplay;
        });
    }, 180);
}

function toggleAlertsPillChoice(checkbox) {
    const label = checkbox.closest('.modal-pref-pill');
    const checkIcon = label.querySelector('.mpref-check');
    if (checkbox.checked) {
        label.classList.add('active');
        label.style.borderColor = 'var(--primary)';
        label.style.background = 'rgba(108, 99, 255, 0.05)';
        if (checkIcon) checkIcon.style.opacity = '1';
    } else {
        label.classList.remove('active');
        label.style.borderColor = 'var(--border-color)';
        label.style.background = 'var(--bg-card)';
        if (checkIcon) checkIcon.style.opacity = '0';
    }
}

// Server-rendered states/districts load at byte 0; fetch only on demand or empty fallback
let alertDistReqSeq = 0;
(function() {
    const stateSel = document.getElementById('alertStateSelect');
    const distSel = document.getElementById('alertDistrictSelect');
    const editStateSel = document.getElementById('editAlertState');
    if (!stateSel && !editStateSel) return;

    const needStatesFetch = (stateSel && stateSel.options.length <= 1) || (editStateSel && editStateSel.options.length <= 1);
    if (!needStatesFetch) {
        if (stateSel && stateSel.value && stateSel.value !== '0' && distSel && distSel.options.length <= 1) {
            loadAlertDistricts(stateSel.value, distSel.getAttribute('data-default-district') || '');
        }
        return;
    }

    fetch('/api/states').then(r => r.json()).then(data => {
        if (stateSel && stateSel.options.length <= 1) {
            const defState = stateSel.getAttribute('data-default-state') || '';
            const defDist = distSel ? (distSel.getAttribute('data-default-district') || '') : '';
            data.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.name;
                if (defState && String(s.id) === String(defState)) opt.selected = true;
                stateSel.appendChild(opt);
            });
            if (defState && defState !== '0') {
                loadAlertDistricts(defState, defDist);
            }
        }
        if (editStateSel && editStateSel.options.length <= 1) {
            data.forEach(s => {
                const opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.name;
                editStateSel.appendChild(opt);
            });
        }
    });
})();

function loadAlertDistricts(stateId, preselectDistId = '') {
    const distSel = document.getElementById('alertDistrictSelect');
    const stateSel = document.getElementById('alertStateSelect');
    if (!distSel) return;
    const reqSeq = ++alertDistReqSeq;
    distSel.innerHTML = '<option value="">Any District</option>';
    if (!stateId || stateId === '0') return;
    fetch('/api/districts?state_id=' + encodeURIComponent(stateId)).then(r => r.json()).then(data => {
        if (reqSeq !== alertDistReqSeq) return;
        if (stateSel && String(stateSel.value || '') !== String(stateId)) return;
        data.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            if (preselectDistId && String(d.id) === String(preselectDistId)) opt.selected = true;
            distSel.appendChild(opt);
        });
    });
}

function resetCreateAlertDefaults() {
    ++alertDistReqSeq;
    const stateSel = document.getElementById('alertStateSelect');
    const distSel = document.getElementById('alertDistrictSelect');
    const wtSel = document.getElementById('createAlertWorkType');
    const jtSel = document.getElementById('createAlertJobType');
    if (stateSel) stateSel.value = '';
    if (distSel) distSel.innerHTML = '<option value="">Any District</option>';
    if (wtSel) wtSel.value = '';
    if (jtSel) jtSel.value = '';
}

function loadEditAlertDistricts(stateId, preselectDistId = '') {
    const distSel = document.getElementById('editAlertDistrict');
    if (!distSel) return;
    distSel.innerHTML = '<option value="">Any District</option>';
    if (!stateId || stateId === '0') return;
    fetch('/api/districts?state_id=' + encodeURIComponent(stateId)).then(r => r.json()).then(data => {
        data.forEach(d => {
            const opt = document.createElement('option');
            opt.value = d.id;
            opt.textContent = d.name;
            if (preselectDistId && String(d.id) === String(preselectDistId)) opt.selected = true;
            distSel.appendChild(opt);
        });
    });
}

function openEditAlertModal(btn) {
    const data = JSON.parse(btn.getAttribute('data-alert') || '{}');
    const modal = document.getElementById('editJobAlertModal');
    const form = document.getElementById('editJobAlertForm');
    if (!modal || !form || !data.id) return;
    form.action = '<?= url('/seeker/job-alerts/update/') ?>' + data.id;
    document.getElementById('editAlertKeywords').value = data.keywords || '';
    document.getElementById('editAlertCategory').value = data.category_id || '';
    document.getElementById('editAlertState').value = data.state_id || '';
    loadEditAlertDistricts(data.state_id || '', data.district_id || '');
    document.getElementById('editAlertWorkType').value = data.work_type || '';
    document.getElementById('editAlertJobType').value = data.job_type || '';
    document.getElementById('editAlertSalary').value = (data.salary_min && data.salary_min !== '0') ? data.salary_min : '';
    document.getElementById('editAlertFrequency').value = data.frequency || 'daily';
    modal.style.display = 'flex';
}

function closeEditAlertModal() {
    const modal = document.getElementById('editJobAlertModal');
    if (modal) modal.style.display = 'none';
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        openAlertsPopupWizard: openAlertsPopupWizard,
        closeAlertsPopupWizard: closeAlertsPopupWizard,
        toggleAlertsCategoryCard: toggleAlertsCategoryCard,
        selectAllAlertsCategories: selectAllAlertsCategories,
        filterAlertsModalCategories: filterAlertsModalCategories,
        toggleAlertsPillChoice: toggleAlertsPillChoice,
        loadAlertDistricts: loadAlertDistricts,
        resetCreateAlertDefaults: resetCreateAlertDefaults,
        loadEditAlertDistricts: loadEditAlertDistricts,
        openEditAlertModal: openEditAlertModal,
        closeEditAlertModal: closeEditAlertModal
    });
}
</script>
