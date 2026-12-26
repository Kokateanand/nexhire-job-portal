        <!-- Right Side: Sidebar content -->
        <aside class="hide-on-mobile">
            <div class="job-sidebar-sticky">
                <!-- ATS / Compatibility Section -->
                <?php if (Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)): ?>
                    <?php
                        $match = calculateJobMatchScore($job['id']);
                        $compatMod = $match['score'] >= 80 ? 'ats-compat-badge--high' : ($match['score'] >= 50 ? 'ats-compat-badge--mid' : 'ats-compat-badge--low');
                    ?>
                    <div class="glass-card nh-p-20">
                        <div class="nh-d-flex nh-ai-center nh-gap-20 nh-flex-wrap">
                            <!-- Circular Mini Gauge -->
                            <div class="ats-gauge-wrap">
                                <svg width="65" height="65" viewBox="0 0 65 65" class="ats-gauge-svg">
                                    <circle cx="32.5" cy="32.5" r="26" stroke="rgba(255,255,255,0.06)" stroke-width="5" fill="none" />
                                    <circle cx="32.5" cy="32.5" r="26" stroke="<?= $match['score'] >= 80 ? 'var(--accent)' : ($match['score'] >= 50 ? 'var(--warning)' : 'var(--danger)') ?>" stroke-width="5" fill="none" 
                                            stroke-dasharray="163" stroke-dashoffset="<?= (float)(163 - (163 * $match['score']) / 100) ?>" class="ats-gauge-ring" />
                                </svg>
                                <div class="nh-pos-abs nh-fs-16 nh-fw-800 nh-c-text"><?= (int)$match['score'] ?>%</div>
                            </div>
                            <div class="nh-flex-min-180">
                                <div class="nh-fs-11 nh-c-muted nh-fw-600 nh-tt-upper nh-ls-05">Resume Compatibility</div>
                                <div class="ats-sidebar-heading">
                                    ATS Match Score 
                                </div>
                                <span class="ats-compat-badge <?= e($compatMod) ?>">
                                    <?= $match['score'] >= 80 ? 'High Compatibility' : ($match['score'] >= 50 ? 'Medium Compatibility' : 'Low Compatibility') ?>
                                </span>
                            </div>
                        </div>
                        
                        <!-- Matching / Missing Skills Pills Preview -->
                        <div class="ats-skills-row">
                            <?php 
                            foreach (array_slice($match['matched'], 0, 3) as $mSkill) {
                                echo '<span class="ats-pill-matched">✓ ' . e($mSkill) . '</span>';
                            }
                            foreach (array_slice($match['missing'], 0, 3) as $mSkill) {
                                echo '<span class="ats-pill-missing">+ ' . e($mSkill) . '</span>';
                            }
                            $rem = (count($match['matched']) + count($match['missing'])) - 6;
                            if ($rem > 0) {
                                echo '<span class="ats-pill-more">+' . (int)$rem . ' more</span>';
                            }
                            ?>
                        </div>
                        
                        <?php if (!function_exists('isModuleEnabled') || isModuleEnabled('module_ai_enabled') || isModuleEnabled('module_tools_enabled')): ?>
                        <div class="nh-d-flex nh-gap-10">
                            <?php if (!function_exists('isModuleEnabled') || (isModuleEnabled('module_ai_enabled') && isModuleEnabled('module_resume_builder_enabled'))): ?>
                            <button type="button" class="btn btn-warning btn-xs btn-tailor-warn" data-csp-click="openTailorModal" data-csp-arg0-type="event" data-csp-arg1="<?= (int)$job['id'] ?>" data-csp-arg1-type="number"><i class="fas fa-magic"></i> Tailor Resume</button>
                            <?php endif; ?>
                            <?php if (!function_exists('isModuleEnabled') || isModuleEnabled('module_tools_enabled')): ?>
                            <a href="<?= url('/tools/resume-checker') ?>" class="btn btn-ghost btn-xs nh-p-6-12 nh-fs-11 nh-br-20"><i class="fas fa-search"></i> Details</a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                <?php elseif (!Session::isLoggedIn() && (!function_exists('isModuleEnabled') || (isModuleEnabled('module_ai_enabled') && isModuleEnabled('module_resume_builder_enabled')))): ?>
                    <div class="glass-card nh-p-20">
                        <div class="nh-d-flex nh-ai-center nh-gap-20 nh-flex-wrap">
                            <div class="ats-gauge-wrap">
                                <svg width="65" height="65" viewBox="0 0 65 65" class="ats-gauge-svg">
                                    <circle cx="32.5" cy="32.5" r="26" stroke="rgba(255,255,255,0.06)" stroke-width="5" fill="none" />
                                    <circle cx="32.5" cy="32.5" r="26" stroke="var(--primary)" stroke-width="5" fill="none" stroke-dasharray="163" stroke-dashoffset="81" />
                                </svg>
                                <div class="nh-pos-abs nh-fs-18 nh-fw-800 nh-c-muted"><i class="fas fa-lock"></i></div>
                            </div>
                            <div class="nh-flex-1">
                                <div class="nh-fs-12 nh-c-muted nh-fw-600 nh-tt-upper nh-ls-05">AI Compatibility</div>
                                <div class="ats-guest-title">Check Your ATS Score</div>
                                <p class="ats-guest-copy">Login to scan your resume text against this job's requirements.</p>
                                <button type="button" class="btn btn-warning btn-xs btn-tailor-warn--sm" data-csp-click="showAuthPromptModal" data-csp-arg0="1-Click AI Resume Tailoring" data-csp-arg1="Unlock automated resume optimizations tailored to the exact requirements of this job post. Log in or register today."><i class="fas fa-magic"></i> Tailor Resume</button>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Featured Opportunities / Sidebar Banner Showcase (Self-Service Ads Marketplace) -->
                <?php if (!empty($sidebarAds)): ?>
                    <div class="glass-card sidebar-promoted-card">
                        <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-12">
                            <span class="sidebar-promoted-title">
                                <i class="fas fa-bullhorn"></i> Featured Opportunities
                            </span>
                            <span class="badge sidebar-promoted-badge">Promoted</span>
                        </div>
                        <?php foreach ($sidebarAds as $sAd): ?>
                            <a href="<?= e(url('/ads/click/' . $sAd['id'] . '?type=marketplace')) ?>" class="nh-td-none nh-d-block nh-p-12 nh-br-10 nh-bg-card nh-b-border nh-mb-10 nh-tr-all-200e">
                                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-8">
                                    <?php if (!empty($sAd['company_logo'])): ?>
                                        <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $sAd['company_logo'])) ?>" alt="Logo" width="32" height="32" class="nh-br-6 nh-obj-cover">
                                    <?php else: ?>
                                        <div class="sidebar-ad-letter">
                                            <?= e(mb_substr((string)$sAd['company_name'] ?? 'C', 0, 1)) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="nh-flex-1 nh-ov-hidden">
                                        <div class="nh-fs-13 nh-fw-700 nh-c-text nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                                            <?= e($sAd['job_title'] ?? 'Promoted Role') ?>
                                        </div>
                                        <div class="nh-fs-11 nh-c-muted nh-ws-nowrap nh-ov-hidden nh-text-ellipsis">
                                            <?= e($sAd['company_name'] ?? 'Employer') ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-fs-11 nh-c-sec">
                                    <span><?= formatSalaryRange($sAd['salary_min'] ?? null, $sAd['salary_max'] ?? null) ?></span>
                                    <span class="nh-c-primary nh-fw-600">View &amp; Apply &rarr;</span>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Safety Alert Banner -->
                <div class="safety-alert-banner">
                    <div class="nh-fw-700 nh-mb-6 nh-d-flex nh-ai-center nh-gap-6 nh-c-amber-d">
                        <i class="fas fa-shield-alt nh-fs-14"></i> Safe Job Search Tips
                    </div>
                    Never pay any money or registration fee to apply for a job! If a recruiter asks for charges, report immediately using the Report action button in the job header above.
                </div>

                <!-- WhatsApp Contact -->
                <?php if (!empty($job['whatsapp_number'])): ?>
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16">
                    <a href="https://wa.me/91<?= e(preg_replace('/\D/', '', (string)$job['whatsapp_number'])) ?>?text=<?= urlencode('Hi, I saw your job posting for ' . $job['title'] . ' and would like to apply.') ?>" 
                       target="_blank" class="btn btn-block btn-whatsapp-hr">
                        <i class="fab fa-whatsapp"></i> Contact HR on WhatsApp
                    </a>
                </div>
                <?php endif; ?>

                <!-- Job Overview -->
                <div class="glass-card nh-p-20">
                    <h3 class="nh-mb-14 nh-fw-700 nh-fs-14">Job Overview</h3>
                    <div class="nh-d-flex nh-flex-col nh-gap-12 nh-fs-135">
                        <?php if ($job['deadline']): ?>
                        <div class="nh-d-flex nh-jc-between nh-ai-center">
                            <span class="nh-c-muted"><i class="fas fa-calendar-alt"></i> Deadline</span>
                            <span class="job-deadline-val <?= strtotime($job['deadline']) < time() ? 'is-expired' : '' ?>"><?= e(formatDate((string)$job['deadline'])) ?></span>
                        </div>
                        <?php endif; ?>
                        <?php 
                            $viewsDisplay = (int)($job['views_count'] ?? 0);
                        ?>
                        <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted"><i class="fas fa-eye"></i> Views</span><span><?= number_format($viewsDisplay) ?></span></div>
                        <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted"><i class="fas fa-file-alt"></i> Applications</span><span><?= number_format($job['applications_count']) ?></span></div>
                        <?php if ($job['vacancies']): ?>
                        <div class="nh-d-flex nh-jc-between"><span class="nh-c-muted"><i class="fas fa-users"></i> Vacancies</span><span><?= (int)$job['vacancies'] ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </aside>
