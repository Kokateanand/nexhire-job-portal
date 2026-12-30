        <!-- Left Side: Main content area -->
        <div>
            <!-- Naukri-Style Job Header Card -->
            <div class="naukri-job-header-card">
                <!-- Badges Row -->
                <div class="nh-d-flex nh-gap-6 nh-flex-wrap nh-mb-14">
                    <?php if ($job['is_featured']): ?><span class="job-badge-pill job-badge-featured">⭐ FEATURED</span><?php endif; ?>
                    <?php if ($job['is_urgent'] ?? false): ?><span class="job-badge-pill job-badge-urgent">🔥 URGENT</span><?php endif; ?>
                    <?php if ($job['is_walk_in'] ?? false): ?><span class="job-badge-pill job-badge-walkin">🚶 WALK-IN</span><?php endif; ?>
                    <?php if ($job['work_type'] === 'remote'): ?><span class="job-badge-remote">🏠 REMOTE</span><?php endif; ?>
                </div>

                <div class="naukri-card-top">
                    <div class="naukri-card-info-side">
                        <h1 class="naukri-job-title"><?= e($job['title']) ?></h1>
                        
                        <?php $compSlugOrId = !empty($job['company_slug']) ? $job['company_slug'] : (!empty($job['company_name']) ? slugify($job['company_name']) : ($job['company_id'] ?? ''));
                              $hasPublicCompany = $compSlugOrId !== '' && ($job['company_status'] ?? 'active') === 'active' && (int)($job['company_is_active'] ?? 1) === 1;
                              $compUrl = $hasPublicCompany ? url('/companies/' . $compSlugOrId) : null; ?>
                        <div class="naukri-company-row">
                            <?php if ($compUrl): ?>
                            <a href="<?= e($compUrl) ?>" class="naukri-company-link">
                                <?= e($job['company_name']) ?> <i class="fas fa-chevron-right"></i>
                            </a>
                            <?php else: ?>
                            <span class="naukri-company-link"><?= e($job['company_name']) ?></span>
                            <?php endif; ?>
                            <?php if ($job['company_verified']): ?>
                                <i class="fas fa-check-circle naukri-company-verified" title="Verified Employer"></i>
                            <?php endif; ?>
                            
                            <?php if ($compReviews > 0 && $compRating !== null): ?>
                            <span class="naukri-rating-badge">
                                <i class="fas fa-star"></i> <?= (float)$compRating ?>
                            </span>
                            <span class="naukri-reviews-count">(<?= (int)$compReviews ?> Reviews)</span>
                            <?php endif; ?>
                        </div>
                        <?php if (!empty($job['client_company_name'])): ?>
                            <div class="client-company-note">
                                <i class="fas fa-handshake nh-c-primary"></i>
                                <span>Hiring for Client: <strong class="nh-c-text"><?= e($job['client_company_name']) ?></strong></span>
                                <?php if (!empty($job['client_verified'])): ?>
                                    <span class="badge client-badge-verified">
                                        <i class="fas fa-check-circle"></i> Client Verified
                                    </span>
                                <?php else: ?>
                                    <span class="badge client-badge-unconfirmed" title="Client identity not confirmed">
                                        <i class="fas fa-info-circle"></i> Client Identity Unconfirmed
                                    </span>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Company Logo/Initial Box -->
                    <?php if ($compUrl): ?>
                    <a href="<?= e($compUrl) ?>" class="naukri-logo-box <?= !$job['company_logo'] ? 'letter-initial' : '' ?> nh-td-none nh-d-flex" title="<?= e($job['company_name']) ?>">
                    <?php else: ?>
                    <div class="naukri-logo-box <?= !$job['company_logo'] ? 'letter-initial' : '' ?> nh-d-flex" title="<?= e($job['company_name']) ?>">
                    <?php endif; ?>
                        <?php if ($job['company_logo']): ?>
                            <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name']) ?> logo" width="64" height="64">
                        <?php else: ?>
                            <span><?= e(mb_substr((string)$job['company_name'], 0, 1)) ?></span>
                        <?php endif; ?>
                    <?= $compUrl ? '</a>' : '</div>' ?>
                </div>

                <!-- Parameters list: Experience, Salary, Qualification, Location -->
                <div class="job-params-strip">
                    <span class="nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-briefcase nh-c-muted nh-fs-15"></i>
                        <?= $job['experience_min'] !== null ? e($job['experience_min'] . '-' . ($job['experience_max'] ?? $job['experience_min']) . ' Yrs') : 'Experience not specified' ?>
                    </span>
                    <span class="nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-wallet nh-c-muted nh-fs-15"></i>
                        <?= ($job['salary_min'] || $job['salary_max']) ? e(formatSalaryRange($job['salary_min'], $job['salary_max'])) : "Not Disclosed" ?>
                    </span>
                    <?php if (!empty($job['qualification'])): ?>
                    <span class="nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-graduation-cap nh-c-muted nh-fs-15"></i>
                        <?= e($job['qualification']) ?>
                    </span>
                    <?php endif; ?>
                    <span class="nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-map-marker-alt nh-c-muted nh-fs-15"></i>
                        <?php
                        $hdrCity = trim((string)($job['city'] ?: 'India'));
                        $hdrState = trim((string)($job['state'] ?? ''));
                        $hdrLoc = ($hdrState !== '' && stripos($hdrCity, $hdrState) === false) ? ($hdrCity . ', ' . $hdrState) : $hdrCity;
                        ?>
                        <?= e($hdrLoc) ?>
                    </span>
                </div>

                <!-- Footer row: Metadata & Actions -->
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-bt-border nh-mt-20 nh-pt-16 nh-flex-wrap nh-gap-12">
                    <div class="nh-fs-125 nh-c-muted nh-d-flex nh-gap-12 nh-flex-wrap nh-ai-center">
                        <span>Posted: <strong><time datetime="<?= date('Y-m-d', strtotime($job['created_at'])) ?>"><?= timeAgo($job['created_at']) ?></time></strong></span>
                        <?php if (!empty($job['updated_at']) && strtotime($job['updated_at']) > strtotime($job['created_at'])): ?>
                            <span class="last-updated-badge" title="Refreshed <?= timeAgo($job['updated_at']) ?>">
                                <i class="fas fa-history" aria-hidden="true"></i>
                                <span>Last updated: <time datetime="<?= date('Y-m-d', strtotime($job['updated_at'])) ?>" class="last-updated-date"><?= timeAgo($job['updated_at']) ?></time></span>
                            </span>
                        <?php endif; ?>
                        <span>Openings: <strong><?= (int)($job['vacancies'] ?: 1) ?></strong></span>
                        <span>Applicants: <strong><?= ($job['applications_count'] > 0) ? ((int)$job['applications_count'] . ($job['applications_count'] >= 50 ? '+' : '')) : 'Be the first to apply' ?></strong></span>
                    </div>
                    
                    <div class="nh-d-flex nh-gap-10 nh-ai-center nh-shrink-0">
                        <button type="button" class="btn btn-outline nh-br-30 nh-p-8-16 nh-fs-13 nh-c-muted" data-csp-click="openReportJobModal" data-csp-args='["__EVENT__"]' title="Report suspicious listing">
                            <i class="fas fa-flag"></i> Report
                        </button>
                        <?php if (!empty($isPaused)): ?>
                            <button type="button" class="btn btn-secondary job-action-pill job-action-pill--disabled" disabled>
                                <i class="fas fa-pause-circle"></i> Applications Paused
                            </button>
                        <?php elseif (!empty($isExpired)): ?>
                            <button type="button" class="btn btn-secondary job-action-pill job-action-pill--disabled" disabled>
                                <i class="fas fa-clock"></i> Deadline Passed
                            </button>
                        <?php elseif (!empty($isClosed)): ?>
                            <button type="button" class="btn btn-secondary job-action-pill job-action-pill--disabled" disabled>
                                <i class="fas fa-lock"></i> Position Closed
                            </button>
                        <?php elseif (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
                            <button type="button" class="btn btn-outline btn-save-ajax <?= $isSaved ? 'saved' : '' ?> nh-br-30 nh-p-8-20 nh-fs-13" data-save-job-id="<?= (int)$job['id'] ?>" data-csp-click="toggleSaveJobDetails" data-csp-arg0-type="this" data-csp-arg1="<?= (int)$job['id'] ?>" data-csp-arg1-type="number">
                                <i class="<?= $isSaved ? 'fas text-danger' : 'far' ?> fa-heart icon-heart"></i> 
                                <span><?= $isSaved ? 'Saved' : 'Save' ?></span>
                            </button>
                            
                            <?php if ($hasApplied): ?>
                                <button type="button" class="btn btn-success job-action-pill" disabled>
                                    <i class="fas fa-check"></i> Already Applied
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-primary job-action-pill" data-csp-click="openOneClickApplyModal">
                                    <i class="fas fa-bolt"></i> One-Click Apply
                                </button>
                                <?php if (!empty($job['apply_url'])): ?>
                                    <a href="<?= e(url('/seeker/apply-external/' . $job['id'])) ?>" target="_blank" class="btn btn-outline nh-br-30 nh-p-8-20 nh-fs-13" rel="noopener noreferrer">
                                        <i class="fas fa-external-link-alt"></i> Company Site
                                    </a>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php elseif (!Session::isLoggedIn()): ?>
                            <a href="<?= e(url('/login?intended=' . urlencode('/jobs/' . (!empty($job['slug']) ? $job['slug'] : $job['id'])))) ?>" class="btn btn-primary job-action-pill">
                                <i class="fas fa-sign-in-alt"></i> Login to Apply
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($isPaused)): ?>
            <div class="alert alert-warning job-closed-alert">
                <i class="fas fa-pause-circle alert-icon"></i>
                <div class="nh-fs-13 nh-lh-15">
                    <strong>Applications Paused:</strong> This job posting is temporarily paused by the recruiter while existing candidates are reviewed. Browse similar open roles below.
                </div>
            </div>
            <?php elseif (!empty($isExpired)): ?>
            <div class="alert alert-warning job-closed-alert">
                <i class="fas fa-clock alert-icon"></i>
                <div class="nh-fs-13 nh-lh-15">
                    <strong>Position Expired:</strong> The application deadline<?php if (!empty($job['deadline'])): ?> (<?= e(date('M d, Y', strtotime((string)$job['deadline']))) ?>)<?php endif; ?> for this listing has passed. Applications are no longer accepted.
                </div>
            </div>
            <?php elseif (!empty($isClosed)): ?>
            <div class="alert alert-warning job-closed-alert">
                <i class="fas fa-exclamation-triangle alert-icon"></i>
                <div class="nh-fs-13 nh-lh-15">
                    <strong>Position Closed:</strong> This job posting has been closed by the recruiter. Applications are no longer accepted.
                </div>
            </div>
            <?php endif; ?>

            <!-- Anti-Scam Trust & Safety Banner -->
            <div class="job-safety-banner">
                <i class="fas fa-shield-alt job-safety-banner__icon"></i>
                <div class="nh-fs-13 nh-lh-15 nh-c-sec">
                    <strong class="job-safety-banner__title"><?= e($detSiteName ?? getSetting('site_name', APP_NAME)) ?> Trust & Safety:</strong>
                    Legitimate employers and <?= e($detSiteName ?? getSetting('site_name', APP_NAME)) ?> <strong>never</strong> ask candidates for money, training fees, laptop deposits, or bank OTPs. If anyone demands payment, <a href="#reportJobModal" data-csp-click="openReportJobModal" data-csp-prevent="1" data-csp-args='["__EVENT__"]' class="job-safety-banner__link">Report this job immediately</a>.
                </div>
            </div>

            <!-- Sticky Subnavigation Tab bar -->
            <div class="sticky-tabs-container" id="detailsTabsNav">
                <ul class="details-tabs">
                    <li><a href="#job-details" class="details-tab-item active">Job details</a></li>
                    <li><a href="#about-company" class="details-tab-item">About company</a></li>
                    <?php if (!empty($job['benefits'])): ?>
                        <li><a href="#benefits" class="details-tab-item">Benefits</a></li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- TAB TARGET: Job Details -->
            <div id="job-details" class="tab-section-target tab-section-target-marker">
                <h2 class="section-title"><i class="fas fa-briefcase"></i> Job Details</h2>
                
                <!-- Job Highlights Card -->
                <div class="job-highlights-box">
                    <div class="job-highlights-title">Job highlights</div>
                    <ul class="job-highlights-list">
                        <li>The ideal candidate should possess appropriate qualifications and matching core skills.</li>
                        <li>Proven experience in the respective field, with a strong understanding of industrial standards.</li>
                        <?php if ($job['qualification']): ?><li>Qualification Requirement: <?= e($job['qualification']) ?>.</li><?php endif; ?>
                    </ul>
                </div>

                <!-- Key Parameters Grid list -->
                <div class="stats-grid-list">
                    <!-- Exp -->
                    <div class="stats-grid-item">
                        <i class="fas fa-briefcase"></i>
                        <div class="stats-grid-info">
                            <span class="stats-label"><?= $job['experience_min'] !== null ? e($job['experience_min'] . ($job['experience_max'] !== null ? '-' . $job['experience_max'] : '+') . ' Yrs') : 'Not Specified' ?></span>
                            <span class="stats-sub">Experience</span>
                        </div>
                    </div>
                    <!-- Vacancies -->
                    <div class="stats-grid-item">
                        <i class="fas fa-user-friends"></i>
                        <div class="stats-grid-info">
                            <span class="stats-label"><?= (int)($job['vacancies'] ?: 1) ?> Vacancy</span>
                            <span class="stats-sub">Openings</span>
                        </div>
                    </div>
                    <!-- Salary -->
                    <div class="stats-grid-item">
                        <i class="fas fa-wallet"></i>
                        <div class="stats-grid-info">
                            <span class="stats-label"><?= ($job['salary_min'] || $job['salary_max']) ? e(formatSalaryRange($job['salary_min'], $job['salary_max'])) : "Not Disclosed" ?></span>
                            <span class="stats-sub">Salary CTC</span>
                        </div>
                    </div>
                    <!-- Location -->
                    <div class="stats-grid-item">
                        <i class="fas fa-map-marker-alt"></i>
                        <div class="stats-grid-info">
                            <span class="stats-label"><?php
                                $gCity = trim((string)($job['city'] ?: 'India'));
                                $gState = trim((string)($job['state'] ?? ''));
                                echo e(($gState !== '' && stripos($gCity, $gState) === false) ? ($gCity . ', ' . $gState) : $gCity);
                            ?></span>
                            <span class="stats-sub">Job Location</span>
                        </div>
                    </div>
                </div>

                <!-- Key Skills Required -->
                <?php if ($job['skills_required']): ?>
                <div class="nh-mb-24">
                    <h3 class="nh-mb-12 nh-fw-700 nh-fs-145">Key skills</h3>
                    <div class="skills-pills-container">
                        <?php foreach (json_decode($job['skills_required'], true) ?? [] as $skill): ?>
                        <span class="skill-pill-badge"><?= e($skill) ?></span>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Job Description text -->
                <?php if ($job['description']): ?>
                <div class="nh-mb-24">
                    <h3 class="nh-mb-10 nh-fw-700 nh-fs-145">Job description</h3>
                    <div class="job-rich-content">
                        <?= renderRichContent($job['description']) ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Responsibilities -->
                <?php if ($job['responsibilities']): ?>
                <div class="nh-mb-24">
                    <h3 class="nh-mb-10 nh-fw-700 nh-fs-145">Key Responsibilities</h3>
                    <div class="job-rich-content">
                        <?= renderRichContent($job['responsibilities']) ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Requirements -->
                <?php if ($job['requirements']): ?>
                <div class="nh-mb-24">
                    <h3 class="nh-mb-10 nh-fw-700 nh-fs-145">Job Requirements</h3>
                    <div class="job-rich-content">
                        <?= renderRichContent($job['requirements']) ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Disclaimer -->
                <div class="job-disclaimer">
                    <strong>Disclaimer:</strong> This job posting has been aggregated from recruiter inputs or online public channels. Role details, salary scales, and availability are subject to change. Candidates are advised to confirm the latest specifications and details directly with the recruiter or company representatives.
                </div>

                <!-- Specifications Metadata Grid -->
                <div class="nh-mt-24">
                    <div class="spec-grid">
                        <div class="spec-item">
                            <span class="spec-label">Industry Type</span>
                            <span class="spec-value"><?= e($job['industry'] ?: 'Services / IT Consulting') ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Department</span>
                            <span class="spec-value"><?= e($job['category_name'] ?: 'Software Engineering') ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Role</span>
                            <span class="spec-value"><?= e($job['title']) ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Role Category</span>
                            <span class="spec-value"><?= e($job['category_name'] ?: 'Engineering') ?></span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Employment Type</span>
                            <span class="spec-value">
                                <?php
                                $jt = $job['job_type'];
                                if ($jt === 'full_time') echo 'Full Time, Permanent';
                                elseif ($jt === 'part_time') echo 'Part Time';
                                elseif ($jt === 'contract') echo 'Contract';
                                elseif ($jt === 'internship') echo 'Internship';
                                else echo e(ucfirst((string)$jt));
                                ?>
                            </span>
                        </div>
                        <div class="spec-item">
                            <span class="spec-label">Education</span>
                            <span class="spec-value"><?= e($job['qualification'] ?: 'Not Specified') ?></span>
                        </div>
                    </div>
                </div>
            </div>




            <!-- TAB TARGET: About Company -->
            <div id="about-company" class="tab-section-target tab-section-target-marker">
                <h2 class="section-title"><i class="fas fa-building"></i> About Company</h2>
                <div class="nh-d-flex nh-ai-center nh-gap-12 nh-mb-14">
                    <div class="about-company-logo">
                        <?php if ($job['company_logo']): ?>
                            <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $job['company_logo'])) ?>" alt="<?= e($job['company_name'] ?? 'Company') ?> logo" width="48" height="48" class="nh-w-100 nh-h-100 nh-obj-cover">
                        <?php else: ?>
                            <i class="fas fa-building nh-c-primary"></i>
                        <?php endif; ?>
                    </div>
                    <div>
                        <span class="nh-fw-800 nh-c-text nh-fs-16"><?= e($job['company_name']) ?></span>
                        <?php if ($job['company_verified']): ?><span class="about-company-verified"><i class="fas fa-check-circle"></i> Verified Employer</span><?php endif; ?>
                    </div>
                </div>

                <?php if (!empty($job['company_description'])): ?>
                    <p class="nh-c-sec nh-fs-135 nh-lh-17 nh-mb-14"><?= nl2br(e($job['company_description'])) ?></p>
                <?php elseif (!empty($job['company_verified'])): ?>
                    <p class="nh-c-sec nh-fs-135 nh-lh-17 nh-mb-14">Verified employer hiring through our platform.</p>
                <?php else: ?>
                    <p class="nh-c-sec nh-fs-135 nh-lh-17 nh-mb-14">No company overview provided yet.</p>
                <?php endif; ?>

                <div class="nh-d-flex nh-flex-col nh-gap-8 nh-fs-135 nh-c-sec nh-mb-16">
                    <?php if ($job['industry']): ?><span><i class="fas fa-industry nh-w-18"></i> Industry: <strong><?= e($job['industry']) ?></strong></span><?php endif; ?>
                    <?php if ($job['employee_count']): ?><span><i class="fas fa-users nh-w-18"></i> Company Size: <strong><?= e($job['employee_count']) ?> employees</strong></span><?php endif; ?>
                </div>

                <div class="nh-d-flex nh-gap-10">
                    <?php if ($job['company_website']): ?>
                        <a href="<?= e($job['company_website']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm"><i class="fas fa-globe"></i> Website</a>
                    <?php endif; ?>
                    <?php if (!empty($compUrl)): ?>
                        <a href="<?= e($compUrl) ?>" class="btn btn-ghost btn-sm"><i class="fas fa-building"></i> View Profile</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- TAB TARGET: Benefits -->
            <?php if (!empty($job['benefits'])): ?>
            <div id="benefits" class="tab-section-target tab-section-target-marker">
                <h2 class="section-title"><i class="fas fa-gift"></i> Benefits</h2>
                <p class="nh-c-sec nh-fs-135 nh-mb-14">Employee benefits and perks offered for this role:</p>
                
                <div class="job-benefits-box">
                    <div class="nh-d-flex nh-ai-start nh-gap-12">
                        <i class="fas fa-gift nh-c-primary nh-fs-18 nh-mt-3"></i>
                        <div class="job-benefits-text"><?= nl2br(e($job['benefits'])) ?></div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
        </div>
