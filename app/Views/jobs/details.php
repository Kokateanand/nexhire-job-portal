<?php 
// Seeker profile, user, and skills passed from JobController
$seekerProfile = $seekerProfile ?? null;
$seekerUser = $seekerUser ?? null;
$seekerSkills = $seekerSkills ?? [];

// Real approved company review stats (no synthetic/simulated ratings)
$compReviews = (int)($job['company_reviews_count'] ?? 0);
$compRating = ($compReviews > 0 && isset($job['company_rating'])) ? number_format((float)$job['company_rating'], 1) : null;

// Build Google JobPosting JSON-LD Schema
$employmentTypeMap = [
    'full_time' => 'FULL_TIME',
    'part_time' => 'PART_TIME',
    'contract'  => 'CONTRACT',
    'internship'=> 'INTERN',
    'remote'    => 'FULL_TIME',
    'freelance' => 'CONTRACT',
];
$schemaEmploymentType = $employmentTypeMap[$job['job_type'] ?? $job['work_type'] ?? 'full_time'] ?? 'FULL_TIME';

$datePosted = !empty($job['created_at']) ? date('c', strtotime($job['created_at'])) : date('c');
$validThrough = !empty($job['deadline']) ? date('c', strtotime($job['deadline'])) : date('c', strtotime('+60 days', strtotime($datePosted)));

$isRemote = (($job['work_mode'] ?? '') === 'remote') || (!empty($job['is_remote'])) || (($job['job_type'] ?? '') === 'remote');
$logoUrl = !empty($job['company_logo']) ? (str_starts_with($job['company_logo'], 'http') ? $job['company_logo'] : asset($job['company_logo'])) : asset('images/og-share.webp');

$jobPostingSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'JobPosting',
    'title' => $job['title'] ?? 'Job Opening',
    'description' => cleanSnippet($job['description'] ?? '', 300),
    'datePosted' => $datePosted,
    'validThrough' => $validThrough,
    'employmentType' => $schemaEmploymentType,
    'hiringOrganization' => [
        '@type' => 'Organization',
        'name' => $job['company_name'] ?? 'Company',
        'sameAs' => !empty($job['company_website']) ? $job['company_website'] : (defined('BASE_URL') ? BASE_URL : ''),
        'logo' => $logoUrl,
    ],
    'jobLocation' => [
        '@type' => 'Place',
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => $job['city'] ?? $job['location_text'] ?? 'India',
            'addressRegion' => $job['state'] ?? 'India',
            'addressCountry' => 'IN',
        ],
    ],
];

if ($isRemote) {
    $jobPostingSchema['jobLocationType'] = 'TELECOMMUTE';
    $jobPostingSchema['applicantLocationRequirements'] = [
        '@type' => 'Country',
        'name' => 'IN',
    ];
}

if (!empty($job['salary_min']) || !empty($job['salary_max'])) {
    $salaryPeriod = strtolower($job['salary_period'] ?? $job['salary_type'] ?? 'month');
    $unitText = str_contains($salaryPeriod, 'year') || str_contains($salaryPeriod, 'ann') ? 'YEAR' : (str_contains($salaryPeriod, 'hour') ? 'HOUR' : 'MONTH');
    
    $jobPostingSchema['baseSalary'] = [
        '@type' => 'MonetaryAmount',
        'currency' => (function_exists('currencyCode') ? currencyCode() : 'INR'),
        'value' => [
            '@type' => 'QuantitativeValue',
            'minValue' => (float)($job['salary_min'] ?? $job['salary_max']),
            'maxValue' => (float)($job['salary_max'] ?? $job['salary_min']),
            'unitText' => $unitText,
        ],
    ];
}
?>

<!-- Mobile Top Navigation Bar -->
<div class="mobile-details-top-bar">
    <div class="top-left">
        <a href="<?= url('/jobs') ?>" aria-label="Back to Jobs"><i class="fas fa-arrow-left"></i></a>
    </div>
    <div class="top-right">
        <?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
            <button type="button" class="btn-save-ajax <?= $isSaved ? 'saved' : '' ?>" data-save-job-id="<?= (int)$job['id'] ?>" data-csp-click="toggleSaveJobDetails" data-csp-arg0-type="this" data-csp-arg1="<?= (int)$job['id'] ?>" data-csp-arg1-type="number" aria-label="<?= $isSaved ? 'Unsave Job' : 'Save Job' ?>">
                <i class="<?= $isSaved ? 'fas text-danger' : 'far' ?> fa-bookmark"></i>
            </button>
        <?php endif; ?>
        
        <?php
        $jobBaseUrl = url('/jobs/' . $job['slug']);
        $waShareUrl = utm_share_url($jobBaseUrl, 'whatsapp', 'job_share');
        $shareText = urlencode($job['title'] . ' at ' . $job['company_name'] . '. Apply here: ' . $waShareUrl);
        ?>
        <a href="https://wa.me/?text=<?= e($shareText) ?>" target="_blank" rel="noopener noreferrer" aria-label="Share this job on WhatsApp"><i class="fas fa-share-alt"></i></a>
        <?php $detSiteName = getSetting('site_name', APP_NAME); ?>
        <a href="<?= url('/') ?>" class="install-app-btn" data-csp-click="promptInstallApp" data-csp-args='["__EVENT__"]' aria-label="Install app: <?= e($detSiteName) ?>">Install app</a>
    </div>
</div>

<div class="job-details-page-wrapper job-details-wrapper-spaced">
<div class="container">
    
    <!-- Semantic Visual Breadcrumb Navigation -->
    <nav aria-label="Breadcrumb" class="site-breadcrumbs">
        <ol class="nh-d-flex nh-flex-wrap nh-ai-center nh-gap-8 nh-list-none nh-p-0 nh-m-0">
            <li><a href="<?= url('/') ?>" class="nh-c-muted nh-td-none"><i class="fas fa-home" aria-hidden="true"></i> Home</a></li>
            <li aria-hidden="true" class="site-breadcrumbs__sep">/</li>
            <li><a href="<?= url('/jobs') ?>" class="nh-c-muted nh-td-none">Jobs</a></li>
            <?php if (!empty($job['category_name'])): ?>
            <li aria-hidden="true" class="site-breadcrumbs__sep">/</li>
            <li><a href="<?= e(url('/jobs?category=' . urlencode($job['category_slug'] ?? $job['category_name']))) ?>" class="nh-c-muted nh-td-none"><?= e($job['category_name']) ?></a></li>
            <?php endif; ?>
            <li aria-hidden="true" class="site-breadcrumbs__sep">/</li>
            <li aria-current="page" class="nh-c-text nh-fw-600"><?= e(truncate($job['title'], 45)) ?></li>
        </ol>
    </nav>
    
    <div class="grid job-details-grid nh-gap-30">
        <?php require __DIR__ . '/partials/details/main_content.php'; ?>

        <?php require __DIR__ . '/partials/details/sidebar.php'; ?>
    </div>

    <!-- Similar Jobs Section -->
    <?php if (!empty($relatedJobs)): ?>
    <div id="similar-jobs" class="similar-jobs-section">
        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-24">
            <h2 class="nh-ff-heading">🔍 Similar Jobs You May Like</h2>
            <a href="<?= e(url('/jobs?category_id=' . $job['category_id'])) ?>" class="btn btn-outline btn-sm">View More <i class="fas fa-arrow-right"></i></a>
        </div>
        <div class="grid grid-4 gap-2 stagger-children">
            <?php foreach ($relatedJobs as $rj): ?>
            <a href="<?= e(jobUrl($rj)) ?>" class="job-card fade-in-up nh-td-none nh-bg-card nh-b-border nh-br-16 nh-p-18 nh-tr-all-200">
                <div class="job-card-header">
                    <div class="job-card-logo nh-w-38 nh-h-38">
                        <?php if (!empty($rj['company_logo'])): ?>
                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $rj['company_logo'])) ?>" alt="<?= e($rj['company_name'] ?? '') ?> logo" width="38" height="38">
                        <?php else: ?>
                        <i class="fas fa-building"></i>
                        <?php endif; ?>
                    </div>
                    <div class="job-card-info">
                        <div class="job-card-title nh-fs-14 nh-fw-600"><?= e($rj['title']) ?></div>
                        <div class="job-card-company nh-fs-12"><?= e($rj['company_name']) ?></div>
                    </div>
                </div>
                <?php if (!empty($rj['city'])): ?>
                <div class="similar-job-city"><i class="fas fa-map-marker-alt"></i> <?= e($rj['city']) ?></div>
                <?php endif; ?>
                <div class="job-card-meta nh-bt-border nh-pt-10 nh-mt-8">
                    <span class="nh-fs-13 nh-fw-700 nh-c-accent"><?= formatSalaryRange($rj['salary_min'], $rj['salary_max']) ?></span>
                </div>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
</div>

<?php require __DIR__ . '/partials/details/mobile_bar_and_helper.php'; ?>

<?php require __DIR__ . '/partials/details/one_click_apply_modal.php'; ?>

<?php require __DIR__ . '/partials/details/report_modal.php'; ?>
