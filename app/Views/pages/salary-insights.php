<?php
// Predefined comprehensive Indian salary benchmarks for fallback & directory
$rolesData = [
    ['title' => 'Software Engineer', 'category' => 'Tech', 'average' => 950000, 'min' => 450000, 'max' => 2500000],
    ['title' => 'Data Analyst', 'category' => 'Tech', 'average' => 600000, 'min' => 350000, 'max' => 1200000],
    ['title' => 'Data Scientist', 'category' => 'Tech', 'average' => 1200000, 'min' => 600000, 'max' => 2200000],
    ['title' => 'DevOps Engineer', 'category' => 'Tech', 'average' => 1000000, 'min' => 500000, 'max' => 2000000],
    ['title' => 'Web Developer', 'category' => 'Tech', 'average' => 650000, 'min' => 300000, 'max' => 1400000],
    ['title' => 'Cloud Engineer', 'category' => 'Tech', 'average' => 1050000, 'min' => 550000, 'max' => 2200000],
    ['title' => 'UI/UX Designer', 'category' => 'Tech', 'average' => 800000, 'min' => 400000, 'max' => 1800000],
    
    ['title' => 'Product Manager', 'category' => 'Management', 'average' => 1800000, 'min' => 1000000, 'max' => 3500000],
    ['title' => 'Project Manager', 'category' => 'Management', 'average' => 1400000, 'min' => 800000, 'max' => 2800000],
    ['title' => 'HR Manager', 'category' => 'Management', 'average' => 900000, 'min' => 500000, 'max' => 1600000],
    ['title' => 'Marketing Manager', 'category' => 'Management', 'average' => 1200000, 'min' => 600000, 'max' => 2200000],
    ['title' => 'Business Analyst', 'category' => 'Management', 'average' => 800000, 'min' => 450000, 'max' => 1500000],
    ['title' => 'MBA Graduate', 'category' => 'Management', 'average' => 1200000, 'min' => 500000, 'max' => 2500000],
    
    ['title' => 'Chartered Accountant', 'category' => 'Finance', 'average' => 800000, 'min' => 500000, 'max' => 2000000],
    ['title' => 'Financial Analyst', 'category' => 'Finance', 'average' => 750000, 'min' => 450000, 'max' => 1400000],
    ['title' => 'Lawyer', 'category' => 'Finance', 'average' => 700000, 'min' => 350000, 'max' => 1800000],
    ['title' => 'Bank PO', 'category' => 'Finance', 'average' => 650000, 'min' => 400000, 'max' => 1000000],
    
    ['title' => 'Civil Engineer', 'category' => 'Engineering', 'average' => 500000, 'min' => 300000, 'max' => 1000000],
    ['title' => 'Mechanical Engineer', 'category' => 'Engineering', 'average' => 450000, 'min' => 250000, 'max' => 900000],
    ['title' => 'Electrical Engineer', 'category' => 'Engineering', 'average' => 520000, 'min' => 300000, 'max' => 1050000],
    ['title' => 'Architect', 'category' => 'Engineering', 'average' => 600000, 'min' => 350000, 'max' => 1300000],
    
    ['title' => 'IAS Officer', 'category' => 'Public', 'average' => 1200000, 'min' => 800000, 'max' => 2400000],
    ['title' => 'Police Officer', 'category' => 'Public', 'average' => 550000, 'min' => 350000, 'max' => 1100000],
    ['title' => 'Railway Engineer', 'category' => 'Public', 'average' => 780000, 'min' => 450000, 'max' => 1400000],
    
    ['title' => 'Teacher', 'category' => 'Education', 'average' => 450000, 'min' => 250000, 'max' => 800000],
    ['title' => 'Nurse', 'category' => 'Education', 'average' => 350000, 'min' => 200000, 'max' => 700000],
    ['title' => 'Pharmacist', 'category' => 'Education', 'average' => 380000, 'min' => 220000, 'max' => 750000],
    ['title' => 'Dentist', 'category' => 'Education', 'average' => 500000, 'min' => 240000, 'max' => 1000000],
    
    ['title' => 'Graphic Designer', 'category' => 'Creative', 'average' => 450000, 'min' => 250000, 'max' => 900000],
    ['title' => 'Content Writer', 'category' => 'Creative', 'average' => 400000, 'min' => 200000, 'max' => 800000],
    ['title' => 'Digital Marketing Manager', 'category' => 'Creative', 'average' => 800000, 'min' => 400000, 'max' => 1600000],
    ['title' => 'MCA Graduate', 'category' => 'Creative', 'average' => 550000, 'min' => 300000, 'max' => 1200000]
];

// Helper to format currency
if (!function_exists('formatLakhs')) {
    function formatLakhs(float $num): string {
        $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
        $curCode = strtoupper(function_exists('currencyCode') ? currencyCode() : 'INR');
        $fmtVal = static fn (string $v): string => function_exists('applyCurrencySymbolPosition')
            ? applyCurrencySymbolPosition($curSym, $v)
            : ($curSym . $v);
        if ($curCode === 'INR') {
            return $fmtVal(number_format($num / 100000, 2) . ' Lakh');
        }
        if ($num >= 1000000) {
            return $fmtVal(number_format($num / 1000000, 2) . 'M');
        }
        return $fmtVal(number_format($num / 1000, 0) . 'K');
    }
}

// Check if specific role search is requested
$searchRole = trim($role ?? '');
$searchLoc = trim($location ?? 'India');
?>
<link rel="stylesheet" href="<?= asset('css/pages-salary-insights.css') ?>">
<?php

if (empty($searchRole)):
    // ----------------------------------------------------
    // LANDING DIRECTORY PAGE: Salary Guide India 2026
    // ----------------------------------------------------
?>
<div class="sal-landing-shell">
    <!-- Green Hero Header Banner -->
    <div class="sal-landing-hero">
        <div class="container container-medium">
            <span class="sal-hero-pill">
                🇮🇳 National Compensation Directory
            </span>
            <h1 class="sal-hero-h1">
                Salary Guide India 2026 — All Roles &amp; Cities
            </h1>
            <p class="nh-maxw-700 sal-hero-sub">
                Reference compensation directory for <?= count($rolesData) ?> roles across India. Compare brackets by experience level, metro benchmarks, and skills to prepare for salary discussions.
            </p>
            
            <!-- Quick Stats Row -->
            <div class="sal-hero-stats">
                <div class="nh-minw-130 sal-stat-box">
                    <div class="sal-stat-val"><?= count($rolesData) ?></div>
                    <div class="sal-stat-label">Roles Covered</div>
                </div>
                <div class="nh-minw-130 sal-stat-box">
                    <div class="sal-stat-val">6+ Cities</div>
                    <div class="sal-stat-label">Metro Areas</div>
                </div>
                <div class="nh-minw-130 sal-stat-box">
                    <div class="sal-stat-val">2026</div>
                    <div class="sal-stat-label">Updated Data</div>
                </div>
            </div>
        </div>
    </div>

    <!-- White Floating Content Block -->
    <div class="container container-medium sal-floating-wrap">
        <div class="glass-card sal-floating-card">
            <h2 class="sal-browse-h2">
                <i class="fas fa-search-dollar nh-c-primary"></i> Browse Salary Guides
            </h2>

            <!-- Filter and Search Row -->
            <div class="sal-filter-row">
                <!-- Search Box -->
                <div class="input-icon nh-flex-min-250">
                    <label for="roleSearchInput" class="sr-only">Search roles</label>
                    <i class="fas fa-search"></i>
                    <input type="text" id="roleSearchInput" class="form-control" placeholder="Search roles (e.g. Software Engineer, IAS Officer)..." data-csp-input="filterRoles">
                </div>
                <!-- Category Tabs -->
                <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                    <button type="button" class="btn btn-sm btn-primary active-tab nh-br-30" data-csp-click="filterCategory" data-csp-arg0="All" data-csp-arg1-type="this">All</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Tech" data-csp-arg1-type="this">Tech &amp; IT</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Management" data-csp-arg1-type="this">Management</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Finance" data-csp-arg1-type="this">Finance</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Engineering" data-csp-arg1-type="this">Engineering</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Public" data-csp-arg1-type="this">Public Sector</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Education" data-csp-arg1-type="this">Education &amp; Medical</button>
                    <button type="button" class="btn btn-sm btn-secondary nh-br-30" data-csp-click="filterCategory" data-csp-arg0="Creative" data-csp-arg1-type="this">Creative</button>
                </div>
            </div>

            <!-- Role Cards Grid -->
            <div class="grid grid-3 gap-3" id="rolesGrid">
                <?php foreach ($rolesData as $rd): ?>
                <div class="glass-card role-guide-card sal-role-card" data-category="<?= e($rd['category']) ?>" data-title="<?= e(strtolower($rd['title'])) ?>">
                    <div>
                        <div class="nh-d-flex nh-jc-between nh-ai-start nh-mb-8">
                            <h3 class="nh-fs-17 nh-fw-700 nh-c-text"><?= e($rd['title']) ?></h3>
                            <span class="sal-cat-badge"><?= e($rd['category']) ?></span>
                        </div>
                        <div class="nh-fs-125 nh-c-muted nh-mb-12">
                            <i class="fas fa-map-marker-alt nh-c-accent nh-mr-4"></i> India
                        </div>
                        
                        <!-- Median Compensation -->
                        <div class="nh-mb-16">
                            <span class="sal-median-amt"><?= formatLakhs($rd['average']) ?></span>
                            <span class="nh-fs-11 nh-c-muted">/yr median</span>
                        </div>
                    </div>

                    <div>
                        <!-- Salary Range Meter -->
                        <div class="nh-mb-20">
                            <div class="nh-d-flex nh-jc-between nh-fs-11 nh-c-muted nh-mb-4">
                                <span>Min: <?= formatLakhs($rd['min']) ?></span>
                                <span>Max: <?= formatLakhs($rd['max']) ?></span>
                            </div>
                            <div class="sal-range-track">
                                <div class="sal-range-fill"></div>
                            </div>
                        </div>

                        <!-- Action Button -->
                        <a href="?role=<?= urlencode($rd['title']) ?>" class="btn btn-secondary btn-sm btn-block nh-fw-600 nh-d-flex nh-jc-center nh-ai-center nh-gap-6">
                            View details <i class="fas fa-arrow-right nh-fs-10"></i>
                        </a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <!-- Resume Optimization Box -->
            <?php if (canViewSeekerCta()): ?>
            <div class="sal-resume-cta">
                <p class="sal-resume-cta-p">
                    Build a resume optimized for higher-paying roles
                </p>
                <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-primary sal-resume-cta-btn">
                    Build Your Resume Free <i class="fas fa-magic nh-ml-8"></i>
                </a>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function filterCategory(cat, btn) {
    // Reset active buttons
    document.querySelectorAll('.active-tab').forEach(b => {
        b.classList.remove('active-tab', 'btn-primary');
        b.classList.add('btn-secondary');
    });
    btn.classList.add('active-tab', 'btn-primary');
    btn.classList.remove('btn-secondary');

    const cards = document.querySelectorAll('.role-guide-card');
    cards.forEach(card => {
        const cardCat = card.getAttribute('data-category');
        if (cat === 'All' || cardCat === cat) {
            card.style.display = 'flex';
        } else {
            card.style.display = 'none';
        }
    });
}

let roleFilterTimer = null;
let lastRoleQuery = '';
function filterRoles() {
    const input = document.getElementById('roleSearchInput');
    if (!input) return;
    const query = input.value.toLowerCase().trim();
    if (query === lastRoleQuery) return;
    clearTimeout(roleFilterTimer);
    if (!query) {
        lastRoleQuery = '';
        const activeTab = document.querySelector('.active-tab');
        const cat = activeTab ? activeTab.textContent.trim() : 'All';
        document.querySelectorAll('.role-guide-card').forEach(card => {
            const cardCat = card.getAttribute('data-category');
            const show = (cat === 'All' || cardCat === cat);
            const targetDisplay = show ? 'flex' : 'none';
            if (card.style.display !== targetDisplay) card.style.display = targetDisplay;
        });
        return;
    }
    roleFilterTimer = setTimeout(() => {
        lastRoleQuery = query;
        const activeTab = document.querySelector('.active-tab');
        const cat = activeTab ? activeTab.textContent.trim() : 'All';
        document.querySelectorAll('.role-guide-card').forEach(card => {
            const title = (card.getAttribute('data-title') || '').toLowerCase();
            const cardCat = card.getAttribute('data-category');
            const catMatches = (cat === 'All' || cardCat === cat);
            const show = catMatches && title.includes(query);
            const targetDisplay = show ? 'flex' : 'none';
            if (card.style.display !== targetDisplay) card.style.display = targetDisplay;
        });
    }, 250);
}
if (window.NexHireActions) {
    window.NexHireActions.register({
        filterCategory: filterCategory,
        filterRoles: filterRoles
    });
}
</script>
<?php
else:
    // ----------------------------------------------------
    // DETAIL VIEW FOR A SPECIFIC ROLE
    // ----------------------------------------------------
    
    // Find role data inside benchmark database
    $predef = null;
    foreach ($rolesData as $rd) {
        if (strcasecmp($rd['title'], $searchRole) === 0) {
            $predef = $rd;
            break;
        }
    }
    
    // Default metrics if not in database
    $predef = $predef ?: ['title' => $searchRole, 'category' => 'General', 'average' => 800000, 'min' => 400000, 'max' => 1800000];
    
    // Average values
    $minVal = $predef['min'];
    $medianVal = $predef['average'];
    $maxVal = $predef['max'];
    $sampleCount = 0;
    
    // If DB results exist, merge them
    if (!empty($salaries)) {
        // Average values from DB
        $dbMin = null;
        $dbMax = null;
        $dbAvg = null;
        $dbCount = 0;
        foreach ($salaries as $sal) {
            if ($sal['min_salary']) {
                $dbMin = ($dbMin === null) ? $sal['min_salary'] : min($dbMin, $sal['min_salary']);
            }
            if ($sal['max_salary']) {
                $dbMax = ($dbMax === null) ? $sal['max_salary'] : max($dbMax, $sal['max_salary']);
            }
            if ($sal['avg_min'] && $sal['avg_max']) {
                $dbAvg = ($dbAvg === null) ? (($sal['avg_min'] + $sal['avg_max']) / 2) : ($dbAvg + (($sal['avg_min'] + $sal['avg_max']) / 2)) / 2;
            }
            $dbCount += $sal['sample_count'] ?? 1;
        }
        if ($dbMin !== null) $minVal = $dbMin;
        if ($dbMax !== null) $maxVal = $dbMax;
        if ($dbAvg !== null) $medianVal = $dbAvg;
        if ($dbCount > 0) $sampleCount = $dbCount;
    }
?>
<div class="sal-detail-shell">
<div class="container">
    <!-- Back to Directory Link -->
    <div class="fade-in-up nh-mb-20">
        <a href="<?= url('/salary-insights') ?>" class="btn btn-ghost btn-sm nh-d-iflex nh-ai-center nh-gap-8 nh-fw-600 nh-c-sec nh-td-none">
            <i class="fas fa-arrow-left"></i> Back to Salary Directory
        </a>
    </div>

    <!-- Hero Header -->
    <div class="text-center mb-4 fade-in-up">
        <h1 class="sal-detail-h1">💰 <?= e($predef['title']) ?> Salary in <?= e($searchLoc) ?> 2026</h1>
        <p class="nh-c-muted">Explore industry benchmarks, company comparisons, experience levels, and high-income skills.</p>
    </div>

    <!-- Search Form -->
    <div class="glass-card mb-4 fade-in-up">
        <form method="GET" class="nh-d-flex nh-gap-12 nh-flex-wrap">
            <div class="input-icon nh-flex-min-200">
                <label for="salaryFilterRole" class="sr-only">Role</label>
                <i class="fas fa-briefcase"></i>
                <input type="text" id="salaryFilterRole" name="role" class="form-control" placeholder="e.g. Software Engineer, Product Manager" value="<?= e($searchRole) ?>">
            </div>
            <div class="input-icon nh-flex-min-180">
                <label for="salaryFilterLocation" class="sr-only">Location</label>
                <i class="fas fa-map-marker-alt"></i>
                <input type="text" id="salaryFilterLocation" name="location" class="form-control" placeholder="e.g. Bengaluru, Pune, India" value="<?= e($location ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-primary nh-fw-600"><i class="fas fa-search"></i> Search Salaries</button>
        </form>
    </div>

    <!-- Core Metrics Row -->
    <div class="grid grid-3 gap-3 mb-4 fade-in-up">
        <!-- Min -->
        <div class="glass-card text-center sal-metric-card sal-metric-card--min">
            <div class="nh-fs-125 nh-c-muted nh-tt-upper nh-ls-1 nh-mb-6">Minimum Salary</div>
            <div class="nh-fs-2r nh-fw-800 nh-c-danger"><?= formatLakhs($minVal) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">Per Annum (Entry Level)</div>
        </div>
        <!-- Median -->
        <div class="glass-card text-center sal-metric-card sal-metric-card--med">
            <div class="nh-fs-125 nh-c-muted nh-tt-upper nh-ls-1 nh-mb-6">Median Average</div>
            <div class="sal-detail-med-val"><?= formatLakhs($medianVal) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">Per Annum (Mid Level)</div>
        </div>
        <!-- Max -->
        <div class="glass-card text-center sal-metric-card sal-metric-card--max">
            <div class="nh-fs-125 nh-c-muted nh-tt-upper nh-ls-1 nh-mb-6">Maximum Salary</div>
            <div class="nh-fs-2r nh-fw-800 nh-c-success"><?= formatLakhs($maxVal) ?></div>
            <div class="nh-fs-11 nh-c-muted nh-mt-4">Per Annum (High End/Lead)</div>
        </div>
    </div>

    <!-- Main Content Layout Split -->
    <div class="grid responsive-split-sidebar sal-detail-split">
        <!-- Left Side: Stats & Lists -->
        <div>
            <!-- Salary by Experience Level -->
            <div class="glass-card mb-4 nh-p-24">
                <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-d-flex nh-ai-center nh-gap-10">
                    <i class="fas fa-chart-line nh-c-primary"></i> Salary by Experience Level
                </h3>
                <div class="nh-d-flex nh-flex-col nh-gap-14">
                    <!-- Intern -->
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-p-12 nh-bg-sec nh-b-border nh-br-8">
                        <div>
                            <span class="nh-fw-700 nh-c-text nh-fs-135">Entry Level (0-1 yrs)</span>
                            <span class="nh-d-block nh-fs-11 nh-c-muted">Stipends / Basic tasks</span>
                        </div>
                        <span class="nh-fw-800 nh-c-text nh-fs-14"><?= formatLakhs($minVal) ?> – <?= formatLakhs($minVal * 1.5) ?> /yr</span>
                    </div>
                    <!-- Junior -->
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-p-12 nh-bg-sec nh-b-border nh-br-8">
                        <div>
                            <span class="nh-fw-700 nh-c-text nh-fs-135">Junior Associate (1-3 yrs)</span>
                            <span class="nh-d-block nh-fs-11 nh-c-muted">Individual contributor, execution builder</span>
                        </div>
                        <span class="nh-fw-800 nh-c-text nh-fs-14"><?= formatLakhs($minVal * 1.5) ?> – <?= formatLakhs($medianVal * 0.8) ?> /yr</span>
                    </div>
                    <!-- Mid -->
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-p-12 nh-bg-sec nh-b-border nh-br-8">
                        <div>
                            <span class="nh-fw-700 nh-c-text nh-fs-135">Mid-Level (3-5 yrs)</span>
                            <span class="nh-d-block nh-fs-11 nh-c-muted">Designs features, coordinates implementations</span>
                        </div>
                        <span class="nh-fw-800 nh-c-text nh-fs-14"><?= formatLakhs($medianVal * 0.8) ?> – <?= formatLakhs($medianVal * 1.5) ?> /yr</span>
                    </div>
                    <!-- Senior -->
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-p-12 nh-bg-sec nh-b-border nh-br-8">
                        <div>
                            <span class="nh-fw-700 nh-c-text nh-fs-135">Senior Architect / Lead (5-8 yrs)</span>
                            <span class="nh-d-block nh-fs-11 nh-c-muted">System architecture, team leading, critical specs</span>
                        </div>
                        <span class="nh-fw-800 nh-c-text nh-fs-14"><?= formatLakhs($medianVal * 1.5) ?> – <?= formatLakhs($maxVal * 0.8) ?> /yr</span>
                    </div>
                    <!-- Lead -->
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-p-12 nh-bg-sec nh-b-border nh-br-8">
                        <div>
                            <span class="nh-fw-700 nh-c-text nh-fs-135">Principal Director (8+ yrs)</span>
                            <span class="nh-d-block nh-fs-11 nh-c-muted">Division strategy, scale operations</span>
                        </div>
                        <span class="nh-fw-800 nh-c-text nh-fs-14"><?= formatLakhs($maxVal * 0.8) ?> – <?= formatLakhs($maxVal) ?> /yr</span>
                    </div>
                </div>
            </div>

            <!-- Salary at Top Companies -->
            <div class="glass-card mb-4 nh-p-24">
                <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-d-flex nh-ai-center nh-gap-10">
                    <i class="fas fa-building nh-c-success"></i> Salary at Top Employers
                </h3>
                <div class="grid grid-2 gap-3">
                    <div class="nh-p-14 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fw-700 nh-c-text">Enterprise Leaders (Tier 1)</div>
                        <div class="sal-tier-range"><?= formatLakhs($medianVal * 1.5) ?> – <?= formatLakhs($maxVal) ?> <span class="nh-fs-11 nh-c-muted">/yr</span></div>
                    </div>
                    <div class="nh-p-14 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fw-700 nh-c-text">Mid-Market Players (Tier 2)</div>
                        <div class="sal-tier-range"><?= formatLakhs($medianVal * 0.9) ?> – <?= formatLakhs($medianVal * 1.4) ?> <span class="nh-fs-11 nh-c-muted">/yr</span></div>
                    </div>
                    <div class="nh-p-14 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fw-700 nh-c-text">Growth Scale Startups</div>
                        <div class="sal-tier-range"><?= formatLakhs($medianVal * 1.1) ?> – <?= formatLakhs($maxVal * 0.9) ?> <span class="nh-fs-11 nh-c-muted">/yr</span></div>
                    </div>
                    <div class="nh-p-14 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fw-700 nh-c-text">BPO / Support Services</div>
                        <div class="sal-tier-range"><?= formatLakhs($minVal) ?> – <?= formatLakhs($minVal * 1.5) ?> <span class="nh-fs-11 nh-c-muted">/yr</span></div>
                    </div>
                </div>
            </div>

            <!-- Salary by City -->
            <div class="glass-card mb-4 nh-p-24">
                <h3 class="nh-ff-heading nh-fs-18 nh-mb-20 nh-d-flex nh-ai-center nh-gap-10">
                    <i class="fas fa-map-marked-alt nh-c-warning"></i> Salary Distribution by City
                </h3>
                <div class="grid grid-4 gap-3 text-center">
                    <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fs-12 nh-c-muted nh-mb-4">Bengaluru</div>
                        <div class="nh-fw-800 nh-c-text"><?= formatLakhs($medianVal * 1.25) ?></div>
                        <small class="nh-c-success">+25% Above Avg</small>
                    </div>
                    <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fs-12 nh-c-muted nh-mb-4">Pune</div>
                        <div class="nh-fw-800 nh-c-text"><?= formatLakhs($medianVal * 0.95) ?></div>
                        <small class="nh-c-muted">-5% Below Avg</small>
                    </div>
                    <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fs-12 nh-c-muted nh-mb-4">Hyderabad</div>
                        <div class="nh-fw-800 nh-c-text"><?= formatLakhs($medianVal * 1.1) ?></div>
                        <small class="nh-c-success">+10% Above Avg</small>
                    </div>
                    <div class="nh-p-16 nh-bg-sec nh-b-border nh-br-10">
                        <div class="nh-fs-12 nh-c-muted nh-mb-4">Mumbai</div>
                        <div class="nh-fw-800 nh-c-text"><?= formatLakhs($medianVal * 1.03) ?></div>
                        <small class="nh-c-success">+3% Above Avg</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Side: Sidebar Guides & Skills -->
        <div>
            <!-- Skills that Boost Salary -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 class="nh-ff-heading nh-mb-14 nh-fs-15"><i class="fas fa-tags nh-c-primary"></i> Skills That Boost Salary</h4>
                <div class="nh-d-flex nh-flex-col nh-gap-10">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-13">
                        <span class="sal-skill-tag">Advanced Analytics</span>
                        <span class="nh-c-success nh-fw-700">+18% Impact</span>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-13">
                        <span class="sal-skill-tag">Architectural Design</span>
                        <span class="nh-c-success nh-fw-700">+15% Impact</span>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-13">
                        <span class="sal-skill-tag">Management Strategy</span>
                        <span class="nh-c-success nh-fw-700">+12% Impact</span>
                    </div>
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-13">
                        <span class="sal-skill-tag">Cloud Frameworks</span>
                        <span class="nh-c-success nh-fw-700">+10% Impact</span>
                    </div>
                </div>
            </div>

            <!-- Salary Negotiation Checklist -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 class="nh-ff-heading nh-mb-14 nh-fs-15"><i class="fas fa-comments-dollar nh-c-accent"></i> Salary Negotiation Tips</h4>
                <ul class="sal-tips-list">
                    <li><strong>Research benchmarks:</strong> Always know the salary brackets for your years of experience in the target city.</li>
                    <li><strong>Lead with value:</strong> Base your salary request on quantifiable metrics from your previous project delivery achievements.</li>
                    <li><strong>Include benefits:</strong> Factor in signing bonuses, health insurance coverage, stock options, and annual increments.</li>
                    <li><strong>Get it in writing:</strong> Ensure offer letters clearly document structural variables before resigning.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Frequently Asked Questions -->
    <div class="glass-card mb-4 nh-p-24">
        <h3 class="nh-ff-heading nh-fs-18 nh-mb-20"><i class="far fa-question-circle"></i> Frequently Asked Questions</h3>
        <div class="nh-d-flex nh-flex-col nh-gap-16">
            <details class="nh-pb-12 nh-bb-border">
                <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-14">What is the average starting salary for <?= e($predef['title']) ?> in India?</summary>
                <p class="nh-mt-8 nh-c-muted nh-fs-135 nh-lh-16">The starting salary ranges between <?= formatLakhs($minVal) ?> to <?= formatLakhs($minVal * 1.5) ?> per annum depending on college placement, skillsets, and geography, with metropolitan tech hubs offering higher starting brackets.</p>
            </details>
            <details class="nh-pb-12 nh-bb-border">
                <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-14">Which skills command the highest salary premiums?</summary>
                <p class="nh-mt-8 nh-c-muted nh-fs-135 nh-lh-16">Specialized credentials, technology automation capabilities, team leadership, and international operations management command the highest premiums.</p>
            </details>
            <details class="nh-pb-12">
                <summary class="nh-fw-700 nh-c-text nh-cur-pointer nh-fs-14">How do cities compare in terms of cost of living and packages?</summary>
                <p class="nh-mt-8 nh-c-muted nh-fs-135 nh-lh-16">Tier-1 metro hubs (Bengaluru, Mumbai) offer the highest average payouts but bear higher costs of living. Tier-2 hubs (Pune, Hyderabad) offer competitive balances.</p>
            </details>
        </div>
    </div>

    <!-- Build Resume CTA Banner -->
    <div class="glass-card text-center sal-bottom-cta">
        <h2 class="sal-bottom-h2">Build Your Resume for a Target Higher Salary</h2>
        <p class="nh-maxw-600 sal-bottom-sub">Use our ATS Optimizer to tailor your summary, align core keywords, and land high-paying job opportunities.</p>
        <div class="nh-d-flex nh-jc-center nh-gap-12">
            <?php if (canViewSeekerCta()): ?>
            <a href="<?= url('/seeker/resume-builder') ?>" class="btn btn-primary nh-fw-600"><i class="fas fa-file-invoice"></i> Build Resume Now</a>
            <?php endif; ?>
            <a href="<?= url('/tools/resume-checker') ?>" class="btn btn-secondary nh-fw-600">Scan Existing Resume</a>
        </div>
    </div>
</div>
</div>
<div class="sal-spacer-60"></div>
<?php endif; ?>
