<link rel="stylesheet" href="<?= asset('css/seeker-dashboard.css') ?>">

<div class="dashboard-container dashboard-container--medium seeker-page-wrap">
    <!-- Top Header -->
    <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-24 nh-flex-wrap nh-gap-16">
        <div>
            <div class="seeker-kicker-pill seeker-kicker-pill--pref">
                <i class="fas fa-sliders-h"></i> Job Seeker Preferences & Alerts
            </div>
            <h1 class="seeker-page-h1 seeker-page-h1--pref">
                Job Preferences & Instant Alerts
            </h1>
            <p class="nh-maxw-680 seeker-page-lead">
                Choose the job categories and roles you want to pursue. Whenever a recruiter or company posts a matching job, you will receive an instant notification in your bell menu and email!
            </p>
        </div>
        <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
            <button type="button" class="btn btn-primary seeker-btn-wiz-lg seeker-btn-wiz-lg--pref" data-csp-click="openPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                <i class="fas fa-magic"></i> Open Step-by-Step Popup
            </button>
            <a href="<?= url('/seeker/job-alerts') ?>" class="btn btn-outline nh-fs-13 nh-p-8-16 nh-br-12">
                <i class="fas fa-bell"></i> Manage Email Alerts
            </a>
            <a href="<?= url('/dashboard') ?>" class="btn btn-secondary nh-fs-13 nh-p-8-16 nh-br-12">
                <i class="fas fa-arrow-left"></i> Dashboard
            </a>
        </div>
    </div>

    <!-- Alert / Quick Wizard Trigger Banner -->
    <div class="glass-card seeker-prefs-hero">
        <div class="nh-d-flex nh-ai-center nh-gap-16">
            <div class="seeker-hero-icon-44">
                <i class="fas fa-bullhorn"></i>
            </div>
            <div>
                <h3 class="seeker-prefs-hero-h3">
                    🎉 Instant Matching Engine Active
                </h3>
                <p class="nh-fs-135 nh-c-sec nh-m-0">
                    Select at least 1 category below directly (or skip if not interested), or click <strong>Open Step-by-Step Popup</strong> in the header above.
                </p>
            </div>
        </div>
    </div>

    <!-- MAIN PAGE FORM (For direct on-page editing anytime) -->
    <form method="POST" action="<?= url('/seeker/preferences') ?>" id="pagePreferencesForm">
        <?= csrf_field() ?>

        <!-- SECTION 1: Job Categories -->
        <div class="dashboard-card seeker-pref-sec1">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-20 nh-flex-wrap nh-gap-12">
                <div>
                    <h2 class="seeker-pref-sec-h2">
                        <span class="seeker-step-num seeker-step-num--28">1</span>
                        Job Categories & Industries
                    </h2>
                    <p class="nh-fs-135 nh-c-sec nh-m-0">
                        Select all job types that match your skills and interests (<span id="pageSelectedCountBadge" class="nh-fw-700 nh-c-primary"><?= count($selectedCatIds) ?></span> selected).
                    </p>
                </div>
                <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                    <div class="nh-pos-rel nh-mw-220">
                        <label for="pageCategorySearchInput" class="sr-only">Search categories</label>
                        <i class="fas fa-search seeker-pref-search-icon"></i>
                        <input type="text" id="pageCategorySearchInput" placeholder="Search categories..." data-csp-keyup="filterPageCategories" class="form-control seeker-pref-search-input">
                    </div>
                    <button type="button" class="btn btn-outline nh-fs-12 nh-p-6-12 nh-br-20" data-csp-click="selectAllPageCategories" data-csp-arg0="true" data-csp-arg0-type="bool">
                        Select All
                    </button>
                    <button type="button" class="btn btn-outline nh-fs-12 nh-p-6-12 nh-br-20" data-csp-click="selectAllPageCategories" data-csp-arg0="false" data-csp-arg0-type="bool">
                        Clear
                    </button>
                </div>
            </div>

            <!-- Categories Grid -->
            <div id="pageCategoryGrid" class="seeker-pref-cat-grid">
                <?php foreach ($categories as $cat): 
                    $isSelected = in_array((int)$cat['id'], $selectedCatIds);
                    $rawIcon = trim($cat['icon'] ?? '');
                    if (empty($rawIcon)) {
                        $iconClass = 'fas fa-briefcase';
                    } elseif (str_starts_with($rawIcon, 'fas ') || str_starts_with($rawIcon, 'far ') || str_starts_with($rawIcon, 'fab ')) {
                        $iconClass = $rawIcon;
                    } elseif (str_starts_with($rawIcon, 'fa-')) {
                        $iconClass = 'fas ' . $rawIcon;
                    } else {
                        $iconClass = 'fas fa-' . $rawIcon;
                    }
                ?>
                <label class="category-choice-card <?= $isSelected ? 'selected' : '' ?>" data-name="<?= e(mb_strtolower((string)$cat['name'])) ?>">
                    <input type="checkbox" name="category_ids[]" value="<?= (int)$cat['id'] ?>" <?= $isSelected ? 'checked' : '' ?> data-csp-change="toggleCategoryCard" data-csp-arg0-type="this" class="seeker-pref-abs-check">
                    
                    <div class="cat-icon-circle">
                        <i class="<?= e($iconClass) ?>"></i>
                    </div>

                    <div class="nh-flex-1 nh-min-w-0">
                        <div class="nh-fw-600 nh-fs-145 nh-c-text nh-ff-heading nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                            <?= e($cat['name']) ?>
                        </div>
                        <div class="nh-fs-115 nh-c-muted">
                            Instant job alerts
                        </div>
                    </div>

                    <div class="cat-check-badge">
                        <i class="fas fa-check"></i>
                    </div>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- SECTION 2: Work Mode & Employment Type -->
        <div class="grid grid-2 gap-3 nh-mb-24">
            <!-- Work Mode -->
            <div class="dashboard-card seeker-pref-sec2">
                <h3 class="seeker-pref-sec-h3">
                    <span class="seeker-step-num seeker-step-num--26">2</span>
                    Preferred Work Mode
                </h3>
                <p class="nh-fs-13 nh-c-sec nh-mb-18">
                    Select the work arrangements you are open to:
                </p>
                <div class="nh-d-flex nh-flex-col nh-gap-10">
                    <?php 
                    $workModes = [
                        'remote' => ['label' => 'Remote / Work from Home', 'icon' => 'fas fa-home', 'desc' => '100% remote job opportunities'],
                        'hybrid' => ['label' => 'Hybrid', 'icon' => 'fas fa-laptop-house', 'desc' => 'Flexible mix of office and home'],
                        'onsite' => ['label' => 'On-site / In-Office', 'icon' => 'fas fa-building', 'desc' => 'Physical office/location based']
                    ];
                    foreach ($workModes as $key => $mode):
                        $isModeSelected = in_array($key, $preferredWorkTypes);
                    ?>
                    <label class="pref-pill-choice <?= $isModeSelected ? 'active' : '' ?>">
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <input type="checkbox" name="work_types[]" value="<?= e($key) ?>" <?= $isModeSelected ? 'checked' : '' ?> data-csp-change="togglePillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                            <div class="seeker-wiz-jt-icon">
                                <i class="<?= e($mode['icon']) ?>"></i>
                            </div>
                            <div>
                                <div class="nh-fs-14 nh-fw-600 nh-c-text"><?= e($mode['label']) ?></div>
                                <div class="nh-fs-115 nh-c-muted"><?= e($mode['desc']) ?></div>
                            </div>
                        </div>
                        <div class="pref-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Employment Type -->
            <div class="dashboard-card seeker-pref-sec2">
                <h3 class="seeker-pref-sec-h3">
                    <span class="seeker-step-num seeker-step-num--26">3</span>
                    Employment Type
                </h3>
                <p class="nh-fs-13 nh-c-sec nh-mb-18">
                    Types of employment contracts you are interested in:
                </p>
                <div class="nh-d-flex nh-flex-col nh-gap-10">
                    <?php 
                    $jobTypes = [
                        'full_time'  => ['label' => 'Full-time Permanent', 'icon' => 'fas fa-briefcase'],
                        'part_time'  => ['label' => 'Part-time', 'icon' => 'fas fa-clock'],
                        'contract'   => ['label' => 'Contractual / Freelance', 'icon' => 'fas fa-file-contract'],
                        'internship' => ['label' => 'Internship / Trainee', 'icon' => 'fas fa-graduation-cap']
                    ];
                    foreach ($jobTypes as $key => $jt):
                        $isJtSelected = in_array($key, $preferredJobTypes);
                    ?>
                    <label class="pref-pill-choice <?= $isJtSelected ? 'active' : '' ?>">
                        <div class="nh-d-flex nh-ai-center nh-gap-12">
                            <input type="checkbox" name="job_types[]" value="<?= e($key) ?>" <?= $isJtSelected ? 'checked' : '' ?> data-csp-change="togglePillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                            <div class="seeker-wiz-jt-icon">
                                <i class="<?= e($jt['icon']) ?>"></i>
                            </div>
                            <div class="nh-fs-14 nh-fw-600 nh-c-text"><?= e($jt['label']) ?></div>
                        </div>
                        <div class="pref-check">
                            <i class="fas fa-check-circle"></i>
                        </div>
                    </label>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- SECTION 3: Save Actions Banner -->
        <div class="dashboard-card seeker-pref-save-card">
            <div class="nh-d-flex nh-ai-center nh-gap-16">
                <div class="seeker-pref-save-icon">
                    <i class="fas fa-bell"></i>
                </div>
                <div>
                    <h4 class="seeker-pref-save-h4">
                        Real-Time Notification Delivery
                    </h4>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Matches are instantly delivered to your top navbar bell <i class="fas fa-bell nh-c-primary"></i> and registered email.
                    </p>
                </div>
            </div>

            <div class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
                <button type="submit" name="redirect_to" value="preferences" class="btn btn-primary seeker-pref-btn-primary">
                    <i class="fas fa-save"></i> Save Preferences
                </button>
                <button type="submit" name="redirect_to" value="dashboard" class="btn btn-outline seeker-pref-btn-outline">
                    Save & Go to Dashboard <i class="fas fa-arrow-right nh-ml-6"></i>
                </button>
            </div>
        </div>
    </form>
</div>

<!-- =========================================================================
     3-STEP POPUP MODAL DIALOG (First Popup -> Second Popup -> Third Popup)
     ========================================================================= -->
<div id="preferencesWizardModal" class="modal-overlay seeker-wiz-overlay<?= !empty($isOnboarding) ? ' is-open' : '' ?>">
    <div class="onboarding-modal-card nh-modal-panel nh-mw-720 seeker-wiz-dialog">
        
        <!-- Modal Top Bar -->
        <div class="seeker-wiz-head">
            <div class="nh-d-flex nh-ai-center nh-gap-14">
                <div class="seeker-wiz-head-icon">
                    <i class="fas fa-sliders-h"></i>
                </div>
                <div>
                    <h3 class="seeker-wiz-head-title">
                        Job Preferences & Instant Alerts
                    </h3>
                    <p class="seeker-wiz-head-sub">
                        Set your preferences to get instant job matching notifications
                    </p>
                </div>
            </div>
            <button type="button" data-csp-click="closePopupWizard" class="seeker-wiz-close" aria-label="Close">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- 3-Step Progress Indicators in Modal -->
        <div class="seeker-wiz-stepper">
            <!-- Step 1 Dot -->
            <div class="modal-step-item active nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="modalStepIndicator1" data-csp-click="openPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge is-active">1</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-primary">1. Categories</span>
            </div>

            <div class="mstep-line seeker-wiz-line" id="modalLine1"></div>

            <!-- Step 2 Dot -->
            <div class="modal-step-item nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="modalStepIndicator2" data-csp-click="openPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge">2</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-muted">2. Work Mode</span>
            </div>

            <div class="mstep-line seeker-wiz-line" id="modalLine2"></div>

            <!-- Step 3 Dot -->
            <div class="modal-step-item nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer" id="modalStepIndicator3" data-csp-click="openPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                <div class="mstep-badge seeker-wiz-badge">3</div>
                <span class="nh-fs-125 nh-fw-600 nh-c-muted">3. Alerts & Finish</span>
            </div>
        </div>

        <!-- MODAL FORM -->
        <form method="POST" action="<?= url('/seeker/preferences') ?>" id="modalPreferencesForm">
            <?= csrf_field() ?>
            <input type="hidden" name="redirect_to" value="dashboard">

            <!-- =======================================================
                 FIRST POPUP (STEP 1): Job Categories & Industries
                 ======================================================= -->
            <div id="popupStep1" class="seeker-wiz-step">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-16 nh-flex-wrap nh-gap-10">
                    <div>
                        <h4 class="seeker-wiz-step-h4">
                            What type of jobs are you looking for?
                        </h4>
                        <p class="nh-m-0 nh-fs-13 nh-c-sec">
                            Select at least 1 category (<span id="modalSelectedCountBadge" class="nh-fw-700 nh-c-primary"><?= count($selectedCatIds) ?></span> selected). You can skip if not interested.
                        </p>
                    </div>
                    <div class="nh-d-flex nh-gap-8 nh-ai-center">
                        <input type="text" id="modalCategorySearchInput" placeholder="Search categories..." data-csp-keyup="filterModalCategories" class="form-control nh-mw-160 seeker-wiz-search">
                        <button type="button" class="btn btn-outline seeker-wiz-chip-btn" data-csp-click="selectAllModalCategories" data-csp-arg0="true" data-csp-arg0-type="bool">Select All</button>
                        <button type="button" class="btn btn-outline seeker-wiz-chip-btn" data-csp-click="selectAllModalCategories" data-csp-arg0="false" data-csp-arg0-type="bool">Clear</button>
                    </div>
                </div>

                <div id="modalCategoryGrid" class="seeker-wiz-cat-grid">
                    <?php foreach ($categories as $cat): 
                        $isSelected = in_array((int)$cat['id'], $selectedCatIds);
                        $rawIcon = trim($cat['icon'] ?? '');
                        $iconClass = empty($rawIcon) ? 'fas fa-briefcase' : (str_starts_with($rawIcon, 'fa') ? $rawIcon : 'fas fa-' . $rawIcon);
                    ?>
                    <label class="modal-cat-card <?= $isSelected ? 'selected' : '' ?>" data-name="<?= e(mb_strtolower((string)$cat['name'])) ?>">
                        <input type="checkbox" name="category_ids[]" value="<?= (int)$cat['id'] ?>" <?= $isSelected ? 'checked' : '' ?> data-csp-change="toggleModalCategoryCard" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
                        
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

            <!-- =======================================================
                 SECOND POPUP (STEP 2): Preferred Work Mode
                 ======================================================= -->
            <div id="popupStep2" class="seeker-wiz-step seeker-wiz-step--hidden">
                <div class="nh-mb-18">
                    <h4 class="seeker-wiz-step-h4">
                        Where do you prefer to work?
                    </h4>
                    <p class="nh-m-0 nh-fs-13 nh-c-sec">
                        Select all work arrangements you are open to (or skip to Step 3).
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
                            <input type="checkbox" name="work_types[]" value="<?= e($key) ?>" <?= $isModeSelected ? 'checked' : '' ?> data-csp-change="toggleModalPillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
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

            <!-- =======================================================
                 THIRD POPUP (STEP 3): Employment Type & Real-Time Alerts
                 ======================================================= -->
            <div id="popupStep3" class="seeker-wiz-step seeker-wiz-step--hidden">
                <div class="nh-mb-18">
                    <h4 class="seeker-wiz-step-h4">
                        Employment Type & Real-Time Alerts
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
                            <input type="checkbox" name="job_types[]" value="<?= e($key) ?>" <?= $isJtSelected ? 'checked' : '' ?> data-csp-change="toggleModalPillChoice" data-csp-arg0-type="this" class="seeker-wiz-hidden-input">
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

                <!-- Instant Notification Banner Inside Step 3 -->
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

            <!-- =======================================================
                 POPUP ACTION FOOTERS
                 ======================================================= -->
            <div class="seeker-wiz-foot">
                
                <!-- Popup 1 Footer -->
                <div id="popupFooter1" class="nh-d-flex nh-w-100 nh-jc-between nh-ai-center">
                    <button type="button" class="btn btn-ghost nh-c-muted nh-fs-13" data-csp-click="skipPreferencesOnboarding">
                        <i class="fas fa-forward nh-mr-4"></i> Skip All & Go to Dashboard
                    </button>
                    <div class="nh-d-flex nh-gap-10">
                        <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                            Skip to Next →
                        </button>
                        <button type="button" class="btn btn-primary seeker-wiz-btn-next" data-csp-click="openPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                            Next: Work Mode →
                        </button>
                    </div>
                </div>

                <!-- Popup 2 Footer -->
                <div id="popupFooter2" class="seeker-wiz-foot-hidden">
                    <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openPopupWizard" data-csp-arg0="1" data-csp-arg0-type="number">
                        ← Back to Step 1
                    </button>
                    <div class="nh-d-flex nh-gap-10">
                        <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                            Skip to Next →
                        </button>
                        <button type="button" class="btn btn-primary seeker-wiz-btn-next" data-csp-click="openPopupWizard" data-csp-arg0="3" data-csp-arg0-type="number">
                            Next: Employment Type →
                        </button>
                    </div>
                </div>

                <!-- Popup 3 Footer -->
                <div id="popupFooter3" class="seeker-wiz-foot-hidden">
                    <button type="button" class="btn btn-outline seeker-wiz-btn-outline" data-csp-click="openPopupWizard" data-csp-arg0="2" data-csp-arg0-type="number">
                        ← Back to Step 2
                    </button>
                    <button type="submit" class="btn btn-primary seeker-wiz-btn-finish">
                        <i class="fas fa-check-circle"></i> Save Preferences & Finish 🚀
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Hidden Skip Onboarding Form -->
<form method="POST" action="<?= url('/seeker/preferences/skip') ?>" id="skipOnboardingForm" class="seeker-skip-form">
    <?= csrf_field() ?>
</form>


<script nonce="<?= cspNonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    <?php if (!empty($isOnboarding)): ?>
    openPopupWizard(1);
    // Replace state in browser history immediately so pressing 'Back' will not reload onboarding URL
    if (window.history && window.history.replaceState) {
        window.history.replaceState({ page: 'preferences' }, document.title, '<?= url('/seeker/preferences') ?>');
    }
    <?php elseif (!empty($isOnboarded)): ?>
    // Strip any residual onboarding parameter from history for onboarded users
    if (window.history && window.history.replaceState && window.location.search.includes('onboarding=')) {
        window.history.replaceState(null, document.title, '<?= url('/seeker/preferences') ?>');
    }
    <?php endif; ?>
});

function openPopupWizard(step) {
    const modal = document.getElementById('preferencesWizardModal');
    if (modal) modal.style.display = 'flex';
    
    // Switch Steps
    document.getElementById('popupStep1').style.display = (step === 1) ? 'block' : 'none';
    document.getElementById('popupStep2').style.display = (step === 2) ? 'block' : 'none';
    document.getElementById('popupStep3').style.display = (step === 3) ? 'block' : 'none';

    document.getElementById('popupFooter1').style.display = (step === 1) ? 'flex' : 'none';
    document.getElementById('popupFooter2').style.display = (step === 2) ? 'flex' : 'none';
    document.getElementById('popupFooter3').style.display = (step === 3) ? 'flex' : 'none';

    // Step Badges & Connectors
    for (let i = 1; i <= 3; i++) {
        const item = document.getElementById('modalStepIndicator' + i);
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

    document.getElementById('modalLine1').style.background = (step > 1) ? '#059669' : 'var(--border-color)';
    document.getElementById('modalLine2').style.background = (step > 2) ? '#059669' : 'var(--border-color)';
}

function closePopupWizard() {
    const modal = document.getElementById('preferencesWizardModal');
    <?php if (!empty($isOnboarding)): ?>
    skipPreferencesOnboarding();
    return;
    <?php endif; ?>
    if (modal) modal.style.display = 'none';
}

function skipPreferencesOnboarding() {
    const form = document.getElementById('skipOnboardingForm');
    if (form) {
        form.submit();
    } else {
        window.location.href = '<?= url('/dashboard') ?>';
    }
}

function toggleModalCategoryCard(checkbox) {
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
    updateModalSelectedCount();
    syncFormInputs('category_ids[]', checkbox.value, checkbox.checked);
}

function updateModalSelectedCount() {
    const count = document.querySelectorAll('#popupStep1 input[name="category_ids[]"]:checked').length;
    const badge = document.getElementById('modalSelectedCountBadge');
    if (badge) badge.textContent = count;
}

function selectAllModalCategories(select) {
    const checkboxes = document.querySelectorAll('#popupStep1 input[name="category_ids[]"]');
    checkboxes.forEach(cb => {
        if (cb.closest('.modal-cat-card').style.display !== 'none') {
            cb.checked = select;
            toggleModalCategoryCard(cb);
        }
    });
}

let modalCatFilterTimer = null;
function filterModalCategories() {
    clearTimeout(modalCatFilterTimer);
    modalCatFilterTimer = setTimeout(() => {
        const query = (document.getElementById('modalCategorySearchInput')?.value || '').toLowerCase().trim();
        const cards = document.querySelectorAll('#modalCategoryGrid .modal-cat-card');
        cards.forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const targetDisplay = (!query || name.includes(query)) ? 'flex' : 'none';
            if (card.style.display !== targetDisplay) card.style.display = targetDisplay;
        });
    }, 180);
}

function toggleModalPillChoice(checkbox) {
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
    syncFormInputs(checkbox.name, checkbox.value, checkbox.checked);
}

function syncFormInputs(inputName, value, checked) {
    // Keep page form and modal form in sync
    const otherForm = document.getElementById('pagePreferencesForm');
    if (!otherForm) return;
    const inputs = otherForm.querySelectorAll(`input[name="${inputName}"][value="${value}"]`);
    inputs.forEach(input => {
        input.checked = checked;
        if (inputName === 'category_ids[]') {
            const card = input.closest('.category-choice-card');
            if (card) {
                if (checked) {
                    card.classList.add('selected');
                    card.style.borderColor = 'var(--primary)';
                    card.style.background = 'rgba(108, 99, 255, 0.05)';
                    const ic = card.querySelector('.cat-icon-circle');
                    if (ic) { ic.style.background = 'linear-gradient(135deg, var(--primary), #8B5CF6)'; ic.style.color = '#fff'; }
                    const cb = card.querySelector('.cat-check-badge');
                    if (cb) { cb.style.background = 'var(--primary)'; cb.style.borderColor = 'var(--primary)'; cb.querySelector('i').style.opacity = '1'; }
                } else {
                    card.classList.remove('selected');
                    card.style.borderColor = 'var(--border-color)';
                    card.style.background = 'var(--bg-card)';
                    const ic = card.querySelector('.cat-icon-circle');
                    if (ic) { ic.style.background = 'rgba(108, 99, 255, 0.08)'; ic.style.color = 'var(--primary)'; }
                    const cb = card.querySelector('.cat-check-badge');
                    if (cb) { cb.style.background = 'transparent'; cb.style.borderColor = 'var(--border-color)'; cb.querySelector('i').style.opacity = '0'; }
                }
            }
            updatePageSelectedCount();
        }
    });
}

function toggleCategoryCard(checkbox) {
    const card = checkbox.closest('.category-choice-card');
    const iconCircle = card.querySelector('.cat-icon-circle');
    const checkBadge = card.querySelector('.cat-check-badge');
    const checkIcon = checkBadge ? checkBadge.querySelector('i') : null;
    
    if (checkbox.checked) {
        card.classList.add('selected');
        card.style.borderColor = 'var(--primary)';
        card.style.background = 'rgba(108, 99, 255, 0.05)';
        if (iconCircle) { iconCircle.style.background = 'linear-gradient(135deg, var(--primary), #8B5CF6)'; iconCircle.style.color = '#ffffff'; }
        if (checkBadge) { checkBadge.style.background = 'var(--primary)'; checkBadge.style.borderColor = 'var(--primary)'; }
        if (checkIcon) checkIcon.style.opacity = '1';
    } else {
        card.classList.remove('selected');
        card.style.borderColor = 'var(--border-color)';
        card.style.background = 'var(--bg-card)';
        if (iconCircle) { iconCircle.style.background = 'rgba(108, 99, 255, 0.08)'; iconCircle.style.color = 'var(--primary)'; }
        if (checkBadge) { checkBadge.style.background = 'transparent'; checkBadge.style.borderColor = 'var(--border-color)'; }
        if (checkIcon) checkIcon.style.opacity = '0';
    }
    updatePageSelectedCount();
}

function updatePageSelectedCount() {
    const count = document.querySelectorAll('#pagePreferencesForm input[name="category_ids[]"]:checked').length;
    const badge = document.getElementById('pageSelectedCountBadge');
    if (badge) badge.textContent = count;
}

function selectAllPageCategories(select) {
    const checkboxes = document.querySelectorAll('#pagePreferencesForm input[name="category_ids[]"]');
    checkboxes.forEach(cb => {
        if (cb.closest('.category-choice-card').style.display !== 'none') {
            cb.checked = select;
            toggleCategoryCard(cb);
        }
    });
}

let pageCatFilterTimer = null;
function filterPageCategories() {
    clearTimeout(pageCatFilterTimer);
    pageCatFilterTimer = setTimeout(() => {
        const query = (document.getElementById('pageCategorySearchInput')?.value || '').toLowerCase().trim();
        const cards = document.querySelectorAll('#pageCategoryGrid .category-choice-card');
        cards.forEach(card => {
            const name = card.getAttribute('data-name') || '';
            const targetDisplay = (!query || name.includes(query)) ? 'flex' : 'none';
            if (card.style.display !== targetDisplay) card.style.display = targetDisplay;
        });
    }, 180);
}

function togglePillChoice(checkbox) {
    const label = checkbox.closest('.pref-pill-choice');
    const checkIcon = label.querySelector('.pref-check');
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
if (window.NexHireActions) {
    window.NexHireActions.register({
        openPopupWizard: openPopupWizard,
        closePopupWizard: closePopupWizard,
        skipPreferencesOnboarding: skipPreferencesOnboarding,
        toggleModalCategoryCard: toggleModalCategoryCard,
        selectAllModalCategories: selectAllModalCategories,
        filterModalCategories: filterModalCategories,
        toggleModalPillChoice: toggleModalPillChoice,
        toggleCategoryCard: toggleCategoryCard,
        selectAllPageCategories: selectAllPageCategories,
        filterPageCategories: filterPageCategories,
        togglePillChoice: togglePillChoice
    });
}
</script>
