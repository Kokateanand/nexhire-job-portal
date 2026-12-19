<?php
/**
 * NexHire - Recruiter Candidate Profile View
 * Comprehensive Candidate Evaluation & Structured Dossier
 */
?>
<div style="padding: 24px 0;">
    <!-- Breadcrumb & Back -->
    <div class="nh-mb-20 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
        <a href="<?= url('/recruiter/talent-search') ?>" class="btn btn-ghost btn-sm nh-d-iflex nh-ai-center nh-gap-8">
            <i class="fas fa-arrow-left"></i> Back to Talent Search
        </a>
        <div class="nh-d-flex nh-gap-10 nh-flex-wrap">
            <form method="POST" action="<?= url('/messages/start') ?>" class="nh-d-inline">
                <?= csrf_field() ?>
                <input type="hidden" name="seeker_id" value="<?= (int)$candidate['user_id'] ?>">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="fas fa-comment"></i> Send Message
                </button>
            </form>
            <?php if (!empty($candidate['resume_path'])): ?>
                <a href="<?= e(url('/resume/download/' . basename($candidate['resume_path']))) ?>" target="_blank" class="btn btn-secondary btn-sm">
                    <i class="fas fa-file-pdf"></i> Download Resume
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Candidate Hero Header -->
    <div class="glass-card mb-4" style="position: relative; overflow: hidden; padding: 30px; border-radius: 16px;">
        <div class="nh-d-flex nh-flex-wrap nh-gap-24 nh-ai-center">
            <!-- Avatar -->
            <div class="nh-square-100 nh-br-50 nh-ov-hidden nh-bg-sec nh-d-flex nh-ai-center nh-jc-center nh-shrink-0" style="border: 3px solid var(--primary);">
                <?php if (!empty($candidate['profile_photo'])): ?>
                    <img loading="lazy" decoding="async" src="<?= e(asset('uploads/' . $candidate['profile_photo'])) ?>" alt="<?= e($candidate['full_name']) ?>" width="100" height="100" class="nh-w-100 nh-h-100 nh-obj-cover">
                <?php else: ?>
                    <span style="font-size: 36px; font-weight: 700; color: var(--primary); font-family: var(--font-display);">
                        <?= e(strtoupper(substr($candidate['full_name'], 0, 1))) ?>
                    </span>
                <?php endif; ?>
            </div>

            <!-- Basic Info -->
            <div class="nh-flex-min-260">
                <div class="nh-d-flex nh-ai-center nh-gap-12 nh-flex-wrap nh-mb-6">
                    <h1 style="font-family: var(--font-heading); font-size: 1.8rem; margin: 0;"><?= e($candidate['full_name']) ?></h1>
                    <?php if (!empty($contactHidden)): ?>
                        <span class="badge" style="background: rgba(245, 158, 11, 0.16); color: #92400e; border: 1px solid rgba(146, 64, 14, 0.3); font-size: 11px; padding: 4px 10px; border-radius: 12px;">
                            <i class="fas fa-user-shield"></i> Contact Protected
                        </span>
                    <?php else: ?>
                        <span class="badge" style="background: rgba(4, 120, 87, 0.14); color: #065f46; border: 1px solid rgba(4, 120, 87, 0.3); font-size: 11px; padding: 4px 10px; border-radius: 12px;">
                            <i class="fas fa-check-circle"></i> Direct Contact Available
                        </span>
                    <?php endif; ?>
                    <span class="badge" style="background: rgba(99, 102, 241, 0.1); color: var(--primary); font-size: 11px; padding: 4px 10px; border-radius: 12px;">
                        <?= (int)($candidate['profile_completion'] ?? 0) ?>% Complete
                    </span>
                </div>

                <p class="nh-fs-16 nh-c-sec nh-mb-10 nh-fw-500">
                    <?= e($candidate['profile_headline'] ?? 'Job Seeker') ?>
                </p>

                <div class="nh-d-flex nh-flex-wrap nh-gap-16 nh-fs-135 nh-c-muted">
                    <?php if (!empty($candidate['city']) || !empty($candidate['state'])): ?>
                        <span><i class="fas fa-map-marker-alt nh-c-primary"></i> <?= e(implode(', ', array_filter([$candidate['city'] ?? '', $candidate['state'] ?? '']))) ?></span>
                    <?php endif; ?>
                    <span><i class="fas fa-briefcase nh-c-warning"></i> <?= (float)($candidate['total_experience_years'] ?? 0) > 0 ? e($candidate['total_experience_years']) . ' Yrs Experience' : 'Fresher / Entry Level' ?></span>
                    <?php if (!empty($candidate['notice_period'])): ?>
                        <span><i class="fas fa-clock" style="color: var(--info);"></i> Notice: <?= e($candidate['notice_period']) ?></span>
                    <?php endif; ?>
                    <?php if (!empty($candidate['work_mode_preference'])): ?>
                        <span><i class="fas fa-laptop-house nh-c-accent"></i> <?= e(ucfirst(str_replace('_', ' ', $candidate['work_mode_preference']))) ?></span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Social & Portfolio Links -->
            <div class="nh-d-flex nh-flex-col nh-gap-8">
                <?php if (!empty($candidate['portfolio_url'])): ?>
                    <a href="<?= e($candidate['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm nh-d-iflex nh-ai-center nh-gap-6">
                        <i class="fas fa-globe"></i> Portfolio / Site
                    </a>
                <?php endif; ?>
                <?php if (!empty($candidate['linkedin_url'])): ?>
                    <a href="<?= e($candidate['linkedin_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm nh-d-iflex nh-ai-center nh-gap-6">
                        <i class="fab fa-linkedin"></i> LinkedIn
                    </a>
                <?php endif; ?>
                <?php if (!empty($candidate['github_url'])): ?>
                    <a href="<?= e($candidate['github_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm nh-d-iflex nh-ai-center nh-gap-6">
                        <i class="fab fa-github"></i> GitHub
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($candidate['profile_summary'])): ?>
            <div class="nh-mt-20 nh-pt-16 nh-bt-border">
                <h4 class="nh-fs-14 nh-tt-upper nh-ls-05 nh-c-muted nh-mb-8">About / Executive Summary</h4>
                <p class="nh-fs-145 nh-lh-16 nh-c-text nh-m-0">
                    <?= nl2br(e($candidate['profile_summary'])) ?>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Main Profile Details Grid -->
    <div class="grid grid-3 gap-3">
        <!-- Left 2 Cols: Main Dossier Sections -->
        <div class="grid-col-2" style="grid-column: span 2;">

            <!-- 1. Work Experience -->
            <div class="glass-card mb-4 nh-p-24">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-18">
                    <i class="fas fa-briefcase nh-fs-18 nh-c-primary"></i>
                    <h3 style="margin: 0; font-size: 1.2rem; font-family: var(--font-heading);">Work Experience</h3>
                </div>

                <?php if (empty($experience)): ?>
                    <div class="nh-p-20 nh-ta-center nh-c-muted nh-bg-sec nh-br-10">
                        <p class="nh-m-0 nh-fs-14">Candidate has not listed past corporate experience (Registered as Fresher / Entry Level).</p>
                    </div>
                <?php else: ?>
                    <div class="timeline-list" style="position: relative; padding-left: 20px; border-left: 2px solid var(--border-color);">
                        <?php foreach ($experience as $exp): ?>
                            <div class="nh-pos-rel nh-mb-20">
                                <span style="position: absolute; left: -26px; top: 4px; width: 10px; height: 10px; border-radius: 50%; background: var(--primary);"></span>
                                <h4 class="nh-mb-4 nh-fs-15 nh-fw-700"><?= e($exp['designation']) ?></h4>
                                <div class="nh-fs-135 nh-c-sec nh-mb-4 nh-fw-500">
                                    <?= e($exp['company_name']) ?>
                                </div>
                                <div class="nh-fs-12 nh-c-muted nh-mb-8">
                                    <?= date('M Y', strtotime($exp['from_date'])) ?> – <?= !empty($exp['is_current']) ? 'Present' : date('M Y', strtotime($exp['to_date'])) ?>
                                </div>
                                <?php if (!empty($exp['description'])): ?>
                                    <p class="nh-fs-135 nh-c-text nh-lh-15 nh-m-0">
                                        <?= nl2br(e($exp['description'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 2. Projects -->
            <div class="glass-card mb-4 nh-p-24">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-18">
                    <i class="fas fa-project-diagram nh-fs-18 nh-c-accent"></i>
                    <h3 style="margin: 0; font-size: 1.2rem; font-family: var(--font-heading);">Key Projects & Portfolio</h3>
                </div>

                <?php if (empty($projects)): ?>
                    <div class="nh-p-20 nh-ta-center nh-c-muted nh-bg-sec nh-br-10">
                        <p class="nh-m-0 nh-fs-14">No dedicated project records submitted.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-16">
                        <?php foreach ($projects as $proj): ?>
                            <div class="nh-p-16 nh-b-border nh-br-12 nh-bg-glass">
                                <div class="nh-d-flex nh-jc-between nh-ai-start nh-flex-wrap nh-gap-8 nh-mb-6">
                                    <div>
                                        <h4 style="margin: 0 0 2px; font-size: 16px; font-weight: 700;"><?= e($proj['title']) ?></h4>
                                        <?php if (!empty($proj['role'])): ?>
                                            <span class="nh-fs-13 nh-c-muted nh-fw-500"><?= e($proj['role']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="nh-d-flex nh-gap-8">
                                        <?php if (!empty($proj['demo_url'])): ?>
                                            <a href="<?= e($proj['demo_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm nh-p-4-8 nh-fs-12">
                                                <i class="fas fa-play"></i> Live Demo
                                            </a>
                                        <?php endif; ?>
                                        <?php if (!empty($proj['github_url'])): ?>
                                            <a href="<?= e($proj['github_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-ghost btn-sm nh-p-4-8 nh-fs-12">
                                                <i class="fab fa-github"></i> Code
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <?php if (!empty($proj['technologies'])): ?>
                                    <div class="nh-mb-8">
                                        <?php foreach (explode(',', $proj['technologies']) as $t): if(trim($t)==='') continue; ?>
                                            <span class="nh-d-iblock nh-bg-sec nh-b-border nh-fs-11 nh-p-2-8 nh-br-6 nh-mr-4">
                                                <?= e(trim($t)) ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <?php if (!empty($proj['description'])): ?>
                                    <p class="nh-fs-135 nh-c-text nh-lh-15 nh-m-0">
                                        <?= nl2br(e($proj['description'])) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 3. Education -->
            <div class="glass-card mb-4 nh-p-24">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-18">
                    <i class="fas fa-graduation-cap" style="font-size: 18px; color: var(--info);"></i>
                    <h3 style="margin: 0; font-size: 1.2rem; font-family: var(--font-heading);">Education</h3>
                </div>

                <?php if (empty($education)): ?>
                    <div class="nh-p-20 nh-ta-center nh-c-muted nh-bg-sec nh-br-10">
                        <p class="nh-m-0 nh-fs-14">No education history listed.</p>
                    </div>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-col nh-gap-14">
                        <?php foreach ($education as $edu): ?>
                            <div class="nh-p-14-18 nh-b-border nh-br-10 nh-bg-glass">
                                <h4 class="nh-mb-4 nh-fs-15 nh-fw-700"><?= e($edu['degree']) ?><?= !empty($edu['field_of_study']) ? ' in ' . e($edu['field_of_study']) : '' ?></h4>
                                <div class="nh-fs-135 nh-c-sec nh-mb-4"><?= e($edu['institution']) ?></div>
                                <div class="nh-fs-12 nh-c-muted">
                                    <?php if (!empty($edu['year_of_passing'])): ?>Graduation: <strong><?= e($edu['year_of_passing']) ?></strong> · <?php endif; ?>
                                    <?php if (!empty($edu['percentage'])): ?>Score: <strong><?= e($edu['percentage']) ?>%</strong><?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- 4. Certifications & Achievements -->
            <?php if (!empty($certifications) || !empty($achievements)): ?>
            <div class="glass-card mb-4 nh-p-24">
                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-mb-18">
                    <i class="fas fa-award nh-fs-18 nh-c-amber"></i>
                    <h3 style="margin: 0; font-size: 1.2rem; font-family: var(--font-heading);">Certifications & Honors</h3>
                </div>

                <?php if (!empty($certifications)): ?>
                    <h5 class="nh-fs-13 nh-tt-upper nh-c-muted nh-mb-10">Certifications</h5>
                    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 260px), 1fr)); gap: 12px; margin-bottom: 20px;">
                        <?php foreach ($certifications as $cert): ?>
                            <div class="nh-p-12-14 nh-b-border nh-br-8 nh-bg-sec">
                                <strong class="nh-fs-14 nh-d-block nh-mb-2"><?= e($cert['title']) ?></strong>
                                <span class="nh-fs-125 nh-c-muted nh-d-block"><?= e($cert['issuing_organization']) ?></span>
                                <?php if (!empty($cert['credential_id'])): ?>
                                    <span class="nh-fs-11 nh-c-muted nh-d-block">ID: <?= e($cert['credential_id']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($cert['credential_url'])): ?>
                                    <a href="<?= e($cert['credential_url']) ?>" target="_blank" rel="noopener noreferrer" class="nh-fs-115 nh-c-primary nh-td-under nh-mt-4 nh-d-iblock">
                                        Verify Credential <i class="fas fa-external-link-alt nh-fs-9"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($achievements)): ?>
                    <h5 class="nh-fs-13 nh-tt-upper nh-c-muted nh-mb-10">Key Achievements</h5>
                    <div class="nh-d-flex nh-flex-col nh-gap-10">
                        <?php foreach ($achievements as $ach): ?>
                            <div style="padding: 12px 16px; border-left: 3px solid #f59e0b; background: var(--bg-glass); border-radius: 0 8px 8px 0;">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-4">
                                    <strong class="nh-fs-14"><?= e($ach['title']) ?></strong>
                                    <?php if (!empty($ach['date_received'])): ?>
                                        <span class="nh-fs-115 nh-c-muted"><?= date('M Y', strtotime($ach['date_received'])) ?></span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($ach['issuer'])): ?>
                                    <div class="nh-fs-12 nh-c-muted nh-mb-4">Conferred by <?= e($ach['issuer']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($ach['description'])): ?>
                                    <p class="nh-fs-13 nh-c-text nh-m-0 nh-lh-14"><?= nl2br(e($ach['description'])) ?></p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <!-- Right 1 Col: Sidebar Panels -->
        <div class="grid-col-1">
            <!-- Contact & Privacy Panel -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 style="margin: 0 0 14px; font-size: 15px; font-family: var(--font-heading); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-address-card nh-c-primary"></i> Contact Details
                </h4>

                <?php if (!empty($contactHidden)): ?>
                    <div style="background: rgba(245, 158, 11, 0.08); border: 1px solid rgba(245, 158, 11, 0.25); border-radius: 8px; padding: 12px; margin-bottom: 14px; font-size: 12px; color: var(--text-secondary); line-height: 1.5;">
                        <i class="fas fa-shield-alt nh-c-amber"></i>
                        <strong>Contact details protected.</strong> This candidate keeps contact information private until they apply for one of your open positions. You may contact them via platform messaging.
                    </div>
                <?php endif; ?>

                <div class="nh-d-flex nh-flex-col nh-gap-12 nh-fs-135">
                    <div>
                        <span class="nh-c-muted nh-fs-11 nh-tt-upper nh-d-block">Email</span>
                        <?php if (empty($contactHidden)): ?>
                            <a href="mailto:<?= e($candidate['email']) ?>" class="nh-c-primary nh-fw-500"><?= e($candidate['email']) ?></a>
                        <?php else: ?>
                            <span style="color: var(--text-muted); font-style: italic;">[Protected by Candidate]</span>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span class="nh-c-muted nh-fs-11 nh-tt-upper nh-d-block">Mobile / Phone</span>
                        <?php if (empty($contactHidden) && !empty($candidate['mobile'])): ?>
                            <a href="tel:<?= e($candidate['mobile']) ?>" class="nh-c-primary nh-fw-500"><?= e($candidate['mobile']) ?></a>
                        <?php else: ?>
                            <span style="color: var(--text-muted); font-style: italic;">[Protected by Candidate]</span>
                        <?php endif; ?>
                    </div>

                    <div>
                        <span class="nh-c-muted nh-fs-11 nh-tt-upper nh-d-block">Location</span>
                        <span><?= e(implode(', ', array_filter([$candidate['city'] ?? '', $candidate['state'] ?? '', $candidate['country'] ?? 'India']))) ?: 'Not specified' ?></span>
                    </div>
                </div>
            </div>

            <!-- Key Skills -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 style="margin: 0 0 14px; font-size: 15px; font-family: var(--font-heading); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-tools" style="color: var(--info);"></i> Key Skills
                </h4>

                <?php if (empty($skills)): ?>
                    <p class="nh-fs-13 nh-c-muted nh-m-0">No skills specified.</p>
                <?php else: ?>
                    <div class="nh-d-flex nh-flex-wrap nh-gap-6">
                        <?php foreach ($skills as $sk): ?>
                            <?php $isVer = !empty($sk['is_verified']); ?>
                            <span style="background: <?= $isVer ? 'rgba(4, 120, 87, 0.12)' : 'var(--bg-secondary)' ?>; border: 1px solid <?= $isVer ? 'rgba(4, 120, 87, 0.35)' : 'var(--border-color)' ?>; color: <?= $isVer ? '#065f46' : 'var(--text-primary)' ?>; padding: 4px 10px; border-radius: 20px; font-size: 12px; font-weight: 500; display: inline-flex; align-items: center; gap: 4px;">
                                <?= e($sk['skill_name']) ?>
                                <?php if (!empty($sk['proficiency_level'])): ?>
                                    <small class="nh-c-muted nh-fs-10">(<?= e(ucfirst($sk['proficiency_level'])) ?>)</small>
                                <?php endif; ?>
                                <?php if ($isVer): ?>
                                    <i class="fas fa-check-circle nh-fs-10" title="Verified Skill"></i>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Languages -->
            <?php if (!empty($languages)): ?>
            <div class="glass-card mb-4 nh-p-20">
                <h4 style="margin: 0 0 14px; font-size: 15px; font-family: var(--font-heading); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-language nh-c-accent"></i> Languages
                </h4>
                <div class="nh-d-flex nh-flex-col nh-gap-8">
                    <?php foreach ($languages as $lng): ?>
                        <div style="display: flex; justify-content: space-between; align-items: center; font-size: 13px; padding-bottom: 6px; border-bottom: 1px dashed var(--border-color);">
                            <strong><?= e($lng['language_name']) ?></strong>
                            <span style="color: var(--text-muted); font-size: 11.5px; text-transform: capitalize;">
                                <?= e($lng['proficiency']) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Work & Availability Preferences -->
            <div class="glass-card mb-4 nh-p-20">
                <h4 style="margin: 0 0 14px; font-size: 15px; font-family: var(--font-heading); display: flex; align-items: center; gap: 8px;">
                    <i class="fas fa-sliders-h nh-c-warning"></i> Preferences
                </h4>

                <div class="nh-d-flex nh-flex-col nh-gap-10 nh-fs-13">
                    <div class="nh-d-flex nh-jc-between">
                        <span class="nh-c-muted">Work Mode:</span>
                        <strong><?= e(ucfirst(str_replace('_', ' ', $candidate['work_mode_preference'] ?? 'Any'))) ?></strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between">
                        <span class="nh-c-muted">Shift:</span>
                        <strong><?= e(ucfirst($candidate['shift_preference'] ?? 'Flexible')) ?></strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between">
                        <span class="nh-c-muted">Availability:</span>
                        <strong><?= e(ucfirst(str_replace('_', ' ', $candidate['availability_status'] ?? 'Immediate'))) ?></strong>
                    </div>
                    <div class="nh-d-flex nh-jc-between">
                        <span class="nh-c-muted">Relocate Willingness:</span>
                        <strong><?= !empty($candidate['willing_to_relocate']) ? 'Yes' : 'No' ?></strong>
                    </div>
                    <?php if (!empty($candidate['expected_salary'])): ?>
                        <?php
                        $candCurCode = function_exists('currencyCode') ? currencyCode() : 'INR';
                        $candExpDisp = ($candCurCode === 'INR')
                            ? ($candidate['expected_salary'] . ' LPA')
                            : (formatCurrency((float)$candidate['expected_salary'], 0) . ' ' . $candCurCode . ' / yr');
                        ?>
                        <div class="nh-d-flex nh-jc-between">
                            <span class="nh-c-muted">Expected Salary:</span>
                            <strong><?= e($candExpDisp) ?></strong>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
