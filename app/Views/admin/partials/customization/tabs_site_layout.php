    <!-- ========================================== -->
    <!-- TAB 1: HEADER & NAVIGATION (Matches Screenshot 1) -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_header_nav" style="display:<?= $currentTab === 'header_nav' ? 'block' : 'none' ?>;">
        <div class="cust-grid-2">
            <!-- Left Card: Logo & Branding -->
            <div class="cust-card">
                <div class="cust-card-title">
                    <i class="fas fa-crown nh-c-amber"></i> Logo & Branding
                </div>

                <div class="form-group nh-mb-18">
                    <label class="cust-input-label">Logo Display Type</label>
                    <select aria-label="Site Logo Type" name="site_logo_type" class="form-control nh-br-8">
                        <?php $logoType = getSetting('site_logo_type', 'badge_text'); ?>
                        <option value="badge_text" <?= $logoType === 'badge_text' ? 'selected' : '' ?>>Initial Badge + Brand Text (Default)</option>
                        <option value="image" <?= $logoType === 'image' ? 'selected' : '' ?>>Custom Logo Image Only</option>
                        <option value="image_text" <?= $logoType === 'image_text' ? 'selected' : '' ?>>Logo Image + Brand Text</option>
                        <option value="text_only" <?= $logoType === 'text_only' ? 'selected' : '' ?>>Brand Text Only</option>
                    </select>
                </div>

                <?php $fallbackBrand = defined('APP_NAME') ? APP_NAME : 'Job Portal'; $fallbackBadge = mb_strtoupper(mb_substr($fallbackBrand, 0, 2)); ?>
                <div style="display:grid; grid-template-columns:1fr 2fr; gap:14px; margin-bottom:18px;">
                    <div class="form-group">
                        <label for="custLogoBadge" class="cust-input-label">Logo Badge Text</label>
                        <input aria-label="Site Logo Badge" id="custLogoBadge" type="text" name="site_logo_badge" value="<?= htmlspecialchars(getSetting('site_logo_badge', $fallbackBadge)) ?>" class="form-control nh-br-8" placeholder="<?= htmlspecialchars($fallbackBadge) ?>">
                    </div>
                    <div class="form-group">
                        <label for="custBrandName" class="cust-input-label">Brand Name</label>
                        <input aria-label="Site Name" id="custBrandName" type="text" name="site_name" value="<?= htmlspecialchars(getSetting('site_name', $fallbackBrand)) ?>" class="form-control nh-br-8" placeholder="<?= htmlspecialchars($fallbackBrand) ?>">
                    </div>
                </div>

                <div class="form-group nh-mb-18">
                    <label for="custSiteLogo" class="cust-input-label">Upload Custom Logo Image</label>
                    <input aria-label="Site Logo" type="file" id="custSiteLogo" name="site_logo" accept="image/*" class="form-control nh-br-8">
                    <?php $dLogo = getSetting('site_logo', ''); ?>
                    <?php if (!empty($dLogo)): ?>
                        <div class="nh-mt-8 nh-d-flex nh-ai-center nh-gap-10">
                            <span class="nh-fs-12 nh-c-muted">Current:</span>
                            <img class="nh-maxw-140" loading="lazy" decoding="async" src="<?= htmlspecialchars(getSettingMediaUrl($dLogo)) ?>" alt="Logo" width="140" height="32" style="width:auto; height:auto; max-height:32px; object-fit:contain; background:#f8fafc; padding:4px 8px; border-radius:6px; border:1px solid #e2e8f0">
                        </div>
                    <?php endif; ?>
                </div>

                <div class="form-group nh-mb-18">
                    <label for="custSiteFavicon" class="cust-input-label">Favicon (.ico / .png / .svg)</label>
                    <input aria-label="Site Favicon" type="file" id="custSiteFavicon" name="site_favicon" accept="image/*" class="form-control nh-br-8">
                    <?php $fav = getSetting('site_favicon', ''); ?>
                    <?php if (!empty($fav)): ?>
                        <div class="nh-mt-8 nh-d-flex nh-ai-center nh-gap-10">
                            <span class="nh-fs-12 nh-c-muted">Current Favicon:</span>
                            <img loading="lazy" decoding="async" src="<?= htmlspecialchars(getSettingMediaUrl($fav)) ?>" alt="Favicon" width="20" height="20" style="width:20px; height:20px; object-fit:contain;">
                        </div>
                    <?php endif; ?>
                </div>

                <div style="background:rgba(79, 70, 229, 0.06); border:1px solid rgba(79, 70, 229, 0.15); border-radius:10px; padding:14px; font-size:12.5px; color:var(--text-secondary); line-height:1.5;">
                    <strong class="nh-c-indigo-d nh-d-block nh-mb-4"><i class="fas fa-info-circle"></i> Recommended Logo Dimensions:</strong>
                    <ul style="margin:0; padding-left:18px;">
                        <li>Desktop & Laptop: 200 × 50 px (horizontal logo) or 50 × 50 px (square icon)</li>
                        <li>Mobile & Tablet: Auto-scales smoothly down to 160 × 40 px</li>
                        <li>Best Formats: PNG with transparent background, SVG, or WebP (Max 2MB)</li>
                    </ul>
                </div>
            </div>

            <!-- Right Card: Header Resume Button -->
            <div class="cust-card">
                <div class="cust-card-title">
                    <i class="fas fa-file-pdf nh-c-red"></i> Header Resume Button
                </div>

                <div class="form-group nh-mb-18">
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-14">
                        <input type="hidden" name="header_resume_button_enabled" value="0">
                        <input aria-label="Header Resume Button Enabled" type="checkbox" name="header_resume_button_enabled" value="1" <?= getSetting('header_resume_button_enabled', '0') == '1' ? 'checked' : '' ?> style="width:18px; height:18px;">
                        Show "Download Resume" button in header
                    </label>
                </div>

                <div class="form-group nh-mb-18">
                    <label for="custHeaderResumeLabel" class="cust-input-label">Resume Button Label</label>
                    <input aria-label="Header Resume Button Label" type="text" id="custHeaderResumeLabel" name="header_resume_button_label" value="<?= htmlspecialchars(getSetting('header_resume_button_label', 'Download Resume')) ?>" class="form-control nh-br-8">
                </div>

                <div class="form-group nh-mb-18">
                    <label for="custHeaderResumeFile" class="cust-input-label">Upload New Resume (PDF / DOCX)</label>
                    <input aria-label="Header Resume File" type="file" id="custHeaderResumeFile" name="header_resume_file" accept=".pdf,.doc,.docx" class="form-control nh-br-8">
                    <div class="cust-hint">Maximum upload size: 10MB. Accepted formats: PDF, DOC, DOCX.</div>
                </div>

                <div class="form-group nh-mb-18">
                    <label for="custHeaderResumeUrl" class="cust-input-label">Or Enter Direct Resume URL / Link</label>
                    <input aria-label="Header Resume Url" id="custHeaderResumeUrl" type="text" name="header_resume_url" value="<?= htmlspecialchars(getSetting('header_resume_url', '')) ?>" class="form-control nh-br-8" placeholder="https://drive.google.com/... or /uploads/resume/...">
                </div>

                <?php 
                $rFile = getSetting('header_resume_file', '');
                $rUrl = getSetting('header_resume_url', '');
                $currRes = !empty($rFile) ? getSettingMediaUrl($rFile) : (!empty($rUrl) ? $rUrl : '');
                ?>
                <?php if (!empty($currRes)): ?>
                    <div class="nh-mt-14 nh-p-10-14 nh-bg-sec nh-br-8 nh-d-flex nh-ai-center nh-gap-8">
                        <i class="fas fa-check-circle nh-c-green"></i>
                        <span class="nh-fs-13">Active Resume File configured:</span>
                        <a href="<?= htmlspecialchars($currRes) ?>" target="_blank" class="nh-fs-13 nh-fw-600 nh-c-indigo-d nh-td-under">
                            <i class="fas fa-external-link-alt"></i> View current resume file
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Header Announcement & Navigation Links -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-bullhorn nh-c-indigo-d"></i> Top Announcement Bar & Navigation Actions
            </div>
            <div class="cust-grid-2">
                <div>
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-mb-12">
                        <input type="hidden" name="header_announcement_enabled" value="0">
                        <input aria-label="Header Announcement Enabled" type="checkbox" name="header_announcement_enabled" value="1" <?= getSetting('header_announcement_enabled', '0') == '1' ? 'checked' : '' ?> style="width:18px; height:18px;">
                        Enable Top Announcement Bar
                    </label>
                    <div class="form-group nh-mb-14">
                        <label for="custAnnouncementText" class="cust-input-label">Announcement Text</label>
                        <input aria-label="Header Announcement Text" type="text" id="custAnnouncementText" name="header_announcement_text" value="<?= htmlspecialchars(getSetting('header_announcement_text', '✨ Verified Indian Tech Jobs & AI Resume Builder • Updated Daily')) ?>" class="form-control nh-br-8">
                    </div>
                    <div class="form-group">
                        <label for="custAnnouncementLink" class="cust-input-label">Announcement Target Link</label>
                        <input aria-label="Header Announcement Link" type="text" id="custAnnouncementLink" name="header_announcement_link" value="<?= htmlspecialchars(getSetting('header_announcement_link', '/jobs')) ?>" class="form-control nh-br-8">
                    </div>
                </div>
                <div>
                    <div class="form-group nh-mb-14">
                        <label for="custCtaLoginText" class="cust-input-label">Header Login Button Text</label>
                        <input aria-label="Header Cta Login Text" type="text" id="custCtaLoginText" name="header_cta_login_text" value="<?= htmlspecialchars(getSetting('header_cta_login_text', 'Log In')) ?>" class="form-control nh-br-8">
                    </div>
                    <div class="form-group nh-mb-14">
                        <label for="custCtaRegisterText" class="cust-input-label">Header Register Button Text</label>
                        <input aria-label="Header Cta Register Text" type="text" id="custCtaRegisterText" name="header_cta_register_text" value="<?= htmlspecialchars(getSetting('header_cta_register_text', 'Register')) ?>" class="form-control nh-br-8">
                    </div>
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600">
                        <input type="hidden" name="header_explore_dropdown_enabled" value="0">
                        <input aria-label="Header Explore Dropdown Enabled" type="checkbox" name="header_explore_dropdown_enabled" value="1" <?= getSetting('header_explore_dropdown_enabled', '1') == '1' ? 'checked' : '' ?> style="width:18px; height:18px;">
                        Show "Explore" Services Dropdown in Header
                    </label>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 2: HERO SECTION -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_hero" style="display:<?= $currentTab === 'hero' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-rocket nh-c-indigo"></i> Homepage Hero Section Customization
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Hero Badge / Pill Text</label>
                <input aria-label="Hero Badge Text" type="text" name="hero_badge_text" value="<?= htmlspecialchars(getSetting('hero_badge_text', '🚀 #1 Job & Placement Ecosystem')) ?>" class="form-control nh-br-8">
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Hero Main Title (H1)</label>
                <input aria-label="Hero Title" type="text" name="hero_title" value="<?= htmlspecialchars(getSetting('hero_title', 'Connect with Top Companies & Opportunities')) ?>" class="form-control nh-br-8 nh-fs-16 nh-fw-600">
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Hero Subtitle</label>
                <textarea aria-label="Hero Subtitle" name="hero_subtitle" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('hero_subtitle', 'Browse thousands of verified job vacancies across India with transparent salary ranges, direct recruiter chat, and instant application tracking.')) ?></textarea>
            </div>
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Job Title / Keyword Input Placeholder</label>
                    <input aria-label="Hero Search Keyword Placeholder" type="text" name="hero_search_keyword_placeholder" value="<?= htmlspecialchars(getSetting('hero_search_keyword_placeholder', 'Job title, keywords, or company...')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Location Input Placeholder</label>
                    <input aria-label="Hero Search Location Placeholder" type="text" name="hero_search_location_placeholder" value="<?= htmlspecialchars(getSetting('hero_search_location_placeholder', 'City, state, or Remote')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="cust-grid-2 nh-mt-14">
                <div class="form-group">
                    <label class="cust-input-label">Hero Search Button Label</label>
                    <input aria-label="Hero Search Button Label" type="text" name="hero_search_btn_text" value="<?= htmlspecialchars(getSetting('hero_search_btn_text', 'Search')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Floating Card 1 Badge</label>
                    <input aria-label="Hero Floating Card 1 Label" type="text" name="hero_card1_label" value="<?= htmlspecialchars(getSetting('hero_card1_label', 'Updated Live')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Floating Card 2 Subtitle</label>
                    <input aria-label="Hero Floating Card 2 Label" type="text" name="hero_card2_label" value="<?= htmlspecialchars(getSetting('hero_card2_label', 'Verified Hiring Portal')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Floating Card 3 Pill</label>
                    <input aria-label="Hero Floating Card 3 Label" type="text" name="hero_card3_label" value="<?= htmlspecialchars(getSetting('hero_card3_label', 'WebRTC Rooms')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="form-group" style="margin-top:18px;">
                <label class="cust-input-label">Hero Graphic / Mockup Banner Image</label>
                <input aria-label="Hero Image" type="file" name="hero_image" accept="image/*" class="form-control nh-br-8">
                <?php $hImg = getSetting('hero_image', ''); ?>
                <?php if (!empty($hImg)): ?>
                    <div class="nh-mt-8">
                        <img loading="lazy" decoding="async" src="<?= htmlspecialchars(getSettingMediaUrl($hImg)) ?>" alt="Hero Banner" width="160" height="80" style="width:auto; height:auto; max-height:80px; max-width:100%; border-radius:8px; border:1px solid #e2e8f0;">
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 3: STATS BAR -->
    <!-- ========================================== -->
    <?php $liveStats = getPortalStats(); $statsMode = getSetting('stats_source_mode', 'live'); ?>
    <div class="cust-panel" id="panel_stats" style="display:<?= $currentTab === 'stats' ? 'block' : 'none' ?>;">
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title">
                <i class="fas fa-chart-line nh-c-green"></i> Dynamic Stats &amp; Live Database Counters
            </div>
            <p class="nh-fs-13 nh-c-muted nh-mb-16">Control all Homepage and Registration showcase counters dynamically from Admin Panel. In <strong>Live Database Mode</strong>, counters always show real DB counts with zero fabricated numbers.</p>

            <div class="form-group nh-maxw-520" style="margin-bottom:20px">
                <label class="cust-input-label">Portal Statistics Source Mode</label>
                <select aria-label="Stats Source Mode" name="stats_source_mode" class="form-control nh-br-8">
                    <option value="live" <?= $statsMode === 'live' ? 'selected' : '' ?>>Auto: Live Real-Time Database Counts (Recommended — Zero Fake Numbers)</option>
                    <option value="custom" <?= $statsMode === 'custom' ? 'selected' : '' ?>>Manual Admin Override (Use Custom Values Entered Below)</option>
                </select>
                <div class="cust-hint">Current Live DB Counts: <strong><?= number_format($liveStats['active_jobs']) ?></strong> Active Jobs &bull; <strong><?= number_format($liveStats['total_companies']) ?></strong> Companies &bull; <strong><?= number_format($liveStats['total_seekers']) ?></strong> Active Seekers &bull; <strong><?= number_format($liveStats['total_applications']) ?></strong> Applications.</div>
            </div>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap:18px;">
                <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                    <label class="cust-input-label">Stat 1 Custom Override Value</label>
                    <input aria-label="Hero Stat 1 Val" type="text" name="hero_stat_1_val" value="<?= htmlspecialchars(getSetting('hero_stat_1_val', '')) ?>" placeholder="Live DB: <?= number_format($liveStats['active_jobs']) ?>" class="form-control nh-fw-700 nh-mb-8">
                    <label class="cust-input-label">Stat 1 Label</label>
                    <input aria-label="Hero Stat 1 Lbl" type="text" name="hero_stat_1_lbl" value="<?= htmlspecialchars(getSetting('hero_stat_1_lbl', 'Active Positions')) ?>" class="form-control">
                </div>
                <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                    <label class="cust-input-label">Stat 2 Custom Override Value</label>
                    <input aria-label="Hero Stat 2 Val" type="text" name="hero_stat_2_val" value="<?= htmlspecialchars(getSetting('hero_stat_2_val', '')) ?>" placeholder="Live DB: <?= number_format($liveStats['total_companies']) ?>" class="form-control nh-fw-700 nh-mb-8">
                    <label class="cust-input-label">Stat 2 Label</label>
                    <input aria-label="Hero Stat 2 Lbl" type="text" name="hero_stat_2_lbl" value="<?= htmlspecialchars(getSetting('hero_stat_2_lbl', 'Partner Companies')) ?>" class="form-control">
                </div>
                <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                    <label class="cust-input-label">Stat 3 Custom Override Value</label>
                    <input aria-label="Hero Stat 3 Val" type="text" name="hero_stat_3_val" value="<?= htmlspecialchars(getSetting('hero_stat_3_val', '')) ?>" placeholder="Live DB: <?= number_format($liveStats['total_seekers']) ?>" class="form-control nh-fw-700 nh-mb-8">
                    <label class="cust-input-label">Stat 3 Label</label>
                    <input aria-label="Hero Stat 3 Lbl" type="text" name="hero_stat_3_lbl" value="<?= htmlspecialchars(getSetting('hero_stat_3_lbl', 'Registered Seekers')) ?>" class="form-control">
                </div>
                <div class="nh-p-16 nh-bg-sec nh-br-10 nh-b-border">
                    <label class="cust-input-label">Stat 4 Custom Override Value</label>
                    <input aria-label="Hero Stat 4 Val" type="text" name="hero_stat_4_val" value="<?= htmlspecialchars(getSetting('hero_stat_4_val', '')) ?>" placeholder="Live DB: <?= (int)$liveStats['reviews_count'] > 0 ? (number_format((float)$liveStats['avg_rating'], 1) . ' ★') : number_format((int)$liveStats['total_applications']) ?>" class="form-control nh-fw-700 nh-mb-8">
                    <label class="cust-input-label">Stat 4 Label</label>
                    <input aria-label="Hero Stat 4 Lbl" type="text" name="hero_stat_4_lbl" value="<?= htmlspecialchars(getSetting('hero_stat_4_lbl', $liveStats['reviews_count'] > 0 ? 'Avg Rating' : 'Applications Submitted')) ?>" class="form-control">
                </div>
            </div>
        </div>

        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-user-plus nh-c-indigo"></i> Registration Showcase Content (Candidate &amp; Recruiter Pages)
            </div>
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Candidate Register Headline</label>
                    <input aria-label="Reg Seeker Title" type="text" name="reg_seeker_title" value="<?= htmlspecialchars(getSetting('reg_seeker_title', 'Empower your career with verified opportunities.')) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Candidate Register Subtitle</label>
                    <input aria-label="Reg Seeker Subtitle" type="text" name="reg_seeker_subtitle" value="<?= htmlspecialchars(getSetting('reg_seeker_subtitle', 'Discover matched roles, track your applications in real time, and prepare for interviews seamlessly.')) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Employer Register Headline</label>
                    <input aria-label="Reg Recruiter Title" type="text" name="reg_recruiter_title" value="<?= htmlspecialchars(getSetting('reg_recruiter_title', 'Hire verified talent faster with AI.')) ?>" class="form-control">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Employer Register Subtitle</label>
                    <input aria-label="Reg Recruiter Subtitle" type="text" name="reg_recruiter_subtitle" value="<?= htmlspecialchars(getSetting('reg_recruiter_subtitle', 'Streamline your hiring pipeline from 2-minute job publishing to AI resume screening and browser video interviews.')) ?>" class="form-control">
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 4: ABOUT SECTION & PLACEMENT HUB -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_about" style="display:<?= $currentTab === 'about' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-building nh-c-blue"></i> About Section & Placement Hub
            </div>
            <div class="cust-grid-2 nh-mb-20">
                <div class="form-group">
                    <label class="cust-input-label">Placement Hub Pill Badge</label>
                    <input aria-label="Hub Badge Text" type="text" name="hub_badge_text" value="<?= htmlspecialchars(getSetting('hub_badge_text', 'Placement Hub')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Section Heading</label>
                    <input aria-label="Hub Title" type="text" name="hub_title" value="<?= htmlspecialchars(getSetting('hub_title', "India's Largest Placement Hub")) ?>" class="form-control nh-br-8 nh-fw-600">
                </div>
            </div>
            <?php $custBrandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal'; ?>
            <div class="form-group nh-mb-20">
                <label class="cust-input-label">Section Subtitle / Tagline</label>
                <textarea aria-label="Hub Subtitle" name="hub_subtitle" rows="2" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('hub_subtitle', "Whether you are hiring top talent or seeking your dream career, {$custBrandName} gives you the cutting-edge tools to succeed.")) ?></textarea>
            </div>

            <div class="cust-grid-2">
                <!-- Seeker Card -->
                <div class="nh-p-18 nh-bg-sec nh-br-12 nh-b-border">
                    <h4 class="nh-fs-15 nh-fw-700 nh-mb-12 nh-c-indigo-d"><i class="fas fa-user-graduate"></i> Job Seekers Card</h4>
                    <div class="form-group nh-mb-10">
                        <label class="cust-input-label">Card Title</label>
                        <input aria-label="Hub Seeker Title" type="text" name="hub_seeker_title" value="<?= htmlspecialchars(getSetting('hub_seeker_title', 'For Job Seekers')) ?>" class="form-control">
                    </div>
                    <div class="form-group nh-mb-10">
                        <label class="cust-input-label">Description</label>
                        <textarea aria-label="Hub Seeker Desc" name="hub_seeker_desc" rows="3" class="form-control"><?= htmlspecialchars(getSetting('hub_seeker_desc', 'Explore high-growth tech careers, use AI resume tailoring, and get discovered by premier employers across the nation.')) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Button Label</label>
                        <input aria-label="Hub Seeker Btn" type="text" name="hub_seeker_btn" value="<?= htmlspecialchars(getSetting('hub_seeker_btn', 'Find Jobs Now')) ?>" class="form-control">
                    </div>
                </div>

                <!-- Employer Card -->
                <div class="nh-p-18 nh-bg-sec nh-br-12 nh-b-border">
                    <h4 class="nh-fs-15 nh-fw-700 nh-mb-12 nh-c-green"><i class="fas fa-briefcase"></i> Employers Card</h4>
                    <div class="form-group nh-mb-10">
                        <label class="cust-input-label">Card Title</label>
                        <input aria-label="Hub Emp Title" type="text" name="hub_emp_title" value="<?= htmlspecialchars(getSetting('hub_emp_title', 'For Employers & Recruiters')) ?>" class="form-control">
                    </div>
                    <div class="form-group nh-mb-10">
                        <label class="cust-input-label">Description</label>
                        <textarea aria-label="Hub Emp Desc" name="hub_emp_desc" rows="3" class="form-control"><?= htmlspecialchars(getSetting('hub_emp_desc', 'Post opportunities, streamline candidate screening with AI matching, and connect with qualified talent in real time.')) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Button Label</label>
                        <input aria-label="Hub Emp Btn" type="text" name="hub_emp_btn" value="<?= htmlspecialchars(getSetting('hub_emp_btn', 'Post a Job')) ?>" class="form-control">
                    </div>
                </div>
            </div>
            <div class="form-group nh-mt-16">
                <label class="cust-input-label">Placement Hub Illustration / Banner Image</label>
                <input aria-label="Placement Hub Banner Image" type="file" name="hiring_banner_image" accept="image/*" class="form-control nh-br-8">
                <?php $hbImg = getSetting('hiring_banner_image', ''); ?>
                <?php if (!empty($hbImg)): ?>
                    <div class="nh-mt-8">
                        <img loading="lazy" decoding="async" src="<?= htmlspecialchars(getSettingMediaUrl($hbImg)) ?>" alt="Hiring Hub Banner" width="160" height="80" style="width:auto; height:auto; max-height:80px; max-width:100%; border-radius:8px; border:1px solid #e2e8f0;">
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Card 2: Dedicated About Page (/about) Content -->
        <div class="cust-card nh-mt-20">
            <div class="cust-card-title">
                <i class="fas fa-info-circle nh-c-green"></i> About Us Page Content (<code>/about</code>)
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">About Page Subtitle / Mission Statement</label>
                <textarea aria-label="About Subtitle" name="about_subtitle" rows="2" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('about_subtitle', "Bridging the gap between talented professionals and leading companies. We're on a mission to transform how people find their dream careers.")) ?></textarea>
            </div>
            <div class="cust-grid-2 nh-mb-18">
                <div class="form-group">
                    <label class="cust-input-label">🎯 Our Mission Description</label>
                    <textarea aria-label="About Mission Desc" name="about_mission_desc" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('about_mission_desc', 'To make job searching simple, transparent, and accessible for everyone. We believe the right opportunity can change a life.')) ?></textarea>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">🚀 Innovation Description</label>
                    <textarea aria-label="About Innovation Desc" name="about_innovation_desc" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('about_innovation_desc', 'We use modern technology to match candidates with the right opportunities, saving time for both job seekers and recruiters.')) ?></textarea>
                </div>
            </div>
            <div class="form-group">
                <label class="cust-input-label">🤝 Trust Description</label>
                <textarea aria-label="About Trust Desc" name="about_trust_desc" rows="2" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('about_trust_desc', 'Every company on our platform is verified. We ensure a safe and trustworthy platform for all our users.')) ?></textarea>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 5: SECTION HEADERS & FAQS -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_sections" style="display:<?= $currentTab === 'sections' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-heading" style="color:#8b5cf6;"></i> Section Headers & FAQ Titles
            </div>
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Featured Jobs Section Title</label>
                    <input aria-label="Featured Jobs Title" type="text" name="featured_jobs_title" value="<?= htmlspecialchars(getSetting('featured_jobs_title', 'Featured Opportunities')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Latest Jobs Section Title</label>
                    <input aria-label="Latest Jobs Title" type="text" name="latest_jobs_title" value="<?= htmlspecialchars(getSetting('latest_jobs_title', 'Latest Job Openings')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Top Companies Section Title</label>
                    <input aria-label="Top Companies Title" type="text" name="top_companies_title" value="<?= htmlspecialchars(getSetting('top_companies_title', 'Top Hiring Companies')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">FAQ Section Title</label>
                    <input aria-label="Faq Title" type="text" name="faq_title" value="<?= htmlspecialchars(getSetting('faq_title', 'Frequently Asked Questions')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="form-group nh-mt-14">
                <label class="cust-input-label">FAQ Subtitle</label>
                <input aria-label="Faq Subtitle" type="text" name="faq_subtitle" value="<?= htmlspecialchars(getSetting('faq_subtitle', 'Find answers to common questions about finding jobs and hiring talent.')) ?>" class="form-control nh-br-8">
            </div>
            <div class="cust-grid-2 nh-mt-14">
                <div class="form-group">
                    <label class="cust-input-label">Sponsored Ads Section Title</label>
                    <input aria-label="Featured Ads Title" type="text" name="featured_ads_title" value="<?= htmlspecialchars(getSetting('featured_ads_title', 'Featured Opportunities')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Sponsored Ads Badge Text</label>
                    <input aria-label="Featured Ads Badge" type="text" name="featured_ads_badge" value="<?= htmlspecialchars(getSetting('featured_ads_badge', 'Promoted')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Latest Jobs Top Link Label</label>
                    <input aria-label="Latest Jobs View All Text" type="text" name="latest_jobs_view_all_text" value="<?= htmlspecialchars(getSetting('latest_jobs_view_all_text', 'View All')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Featured Jobs Button Text</label>
                    <input aria-label="Featured Jobs Button Text" type="text" name="featured_jobs_btn_text" value="<?= htmlspecialchars(getSetting('featured_jobs_btn_text', 'View All')) ?>" class="form-control nh-br-8">
                </div>
            </div>
        </div>

        <div class="cust-card nh-mt-20">
            <div class="cust-card-title">
                <i class="fas fa-sort" style="color:#6366f1;"></i> Homepage Section Order &amp; Visibility
            </div>
            <p class="cust-hint nh-mb-14">
                Set the display position (1–8, lower numbers render higher on the homepage) and toggle visibility for each section.
            </p>
            <?php
            $secCatalog = function_exists('homepageSectionCatalog') ? homepageSectionCatalog() : [];
            $secOrder = function_exists('normalizeHomepageSectionOrder') ? normalizeHomepageSectionOrder() : array_keys($secCatalog);
            ?>
            <div class="nh-d-flex nh-flex-col nh-gap-10">
                <?php foreach ($secOrder as $secIdx => $secKey):
                    $secMeta = $secCatalog[$secKey] ?? null;
                    if (!$secMeta) continue;
                    $secEnabled = !function_exists('isHomepageSectionEnabled') || isHomepageSectionEnabled($secKey);
                ?>
                <div class="nh-p-12 nh-bg-sec nh-br-10 nh-b-border nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12">
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0 nh-flex-1">
                        <span class="nh-d-inline-flex nh-ai-center nh-jc-center nh-br-8 nh-bg-card nh-b-border nh-c-indigo-d" style="width:34px; height:34px; flex-shrink:0;">
                            <i class="fas <?= e($secMeta['icon']) ?>"></i>
                        </span>
                        <div class="nh-min-w-0">
                            <div class="nh-fw-700 nh-fs-14 nh-c-text"><?= e($secMeta['label']) ?></div>
                            <div class="nh-fs-12 nh-c-muted"><?= e($secMeta['desc']) ?></div>
                        </div>
                    </div>
                    <div class="nh-d-flex nh-ai-center nh-gap-14">
                        <label class="nh-d-inline-flex nh-ai-center nh-gap-6 nh-fs-12 nh-fw-600 nh-c-text" style="cursor:pointer;">
                            <input type="hidden" name="home_section_<?= e($secKey) ?>_enabled" value="0">
                            <input aria-label="Setting option" type="checkbox" name="home_section_<?= e($secKey) ?>_enabled" value="1" <?= $secEnabled ? 'checked' : '' ?>>
                            <span>Visible</span>
                        </label>
                        <div class="nh-d-inline-flex nh-ai-center nh-gap-6">
                            <label for="homeOrder_<?= e($secKey) ?>" class="nh-fs-12 nh-fw-600 nh-c-sec nh-m-0">Order</label>
                            <input aria-label="Setting option" id="homeOrder_<?= e($secKey) ?>" type="number" min="1" max="8" name="home_section_order[<?= e($secKey) ?>]" value="<?= (int)($secIdx + 1) ?>" class="form-control nh-br-8" style="width:68px; padding:6px 8px; text-align:center;">
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 6: CONTACT & SOCIAL -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_contact" style="display:<?= $currentTab === 'contact' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-envelope-open-text" style="color:#0ea5e9;"></i> Contact Details & Social Media Links
            </div>
            <div class="cust-grid-2 nh-mb-18">
                <div class="form-group">
                    <label class="cust-input-label">Support Email Address</label>
                    <input aria-label="Contact Email" type="email" name="contact_email" value="<?= htmlspecialchars(getSetting('contact_email', function_exists('siteSupportEmail') ? siteSupportEmail() : 'support@example.com')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Support Phone Number</label>
                    <input aria-label="Contact Phone" type="text" name="contact_phone" value="<?= htmlspecialchars(getSetting('contact_phone', '')) ?>" placeholder="e.g. +91 98765 43210" class="form-control nh-br-8">
                </div>
            </div>
            <div class="cust-grid-2 nh-mb-20">
                <div class="form-group">
                    <label class="cust-input-label">Office Address</label>
                    <input aria-label="Contact Address" type="text" name="contact_address" value="<?= htmlspecialchars(getSetting('contact_address', '')) ?>" placeholder="Office street, city, postal code" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Business Registration / CIN / Tax ID</label>
                    <input aria-label="Company Cin" type="text" name="company_cin" value="<?= htmlspecialchars(getSetting('company_cin', '')) ?>" class="form-control nh-br-8" placeholder="e.g. U74999UP2026PTC123456">
                </div>
            </div>

            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label"><i class="fab fa-linkedin" style="color:#0077b5;"></i> LinkedIn URL</label>
                    <input aria-label="Social Linkedin" type="url" name="social_linkedin" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_linkedin', '')) : getSetting('social_linkedin', '')) ?>" placeholder="https://linkedin.com/company/yourcompany" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label"><i class="fab fa-twitter" style="color:#1da1f2;"></i> Twitter / X URL</label>
                    <input aria-label="Social Twitter" type="url" name="social_twitter" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_twitter', '')) : getSetting('social_twitter', '')) ?>" placeholder="https://twitter.com/yourhandle" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label"><i class="fab fa-facebook" style="color:#1877f2;"></i> Facebook URL</label>
                    <input aria-label="Social Facebook" type="url" name="social_facebook" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_facebook', '')) : getSetting('social_facebook', '')) ?>" placeholder="https://facebook.com/yourpage" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label"><i class="fab fa-instagram" style="color:#e4405f;"></i> Instagram URL</label>
                    <input aria-label="Social Instagram" type="url" name="social_instagram" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_instagram', '')) : getSetting('social_instagram', '')) ?>" placeholder="https://instagram.com/yourhandle" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label"><i class="fab fa-youtube" style="color:#ff0000;"></i> YouTube Channel URL</label>
                    <input aria-label="Social YouTube" type="url" name="social_youtube" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_youtube', '')) : getSetting('social_youtube', '')) ?>" placeholder="https://youtube.com/@yourchannel" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label"><i class="fas fa-link nh-c-indigo-d"></i> Custom Social / Community URL</label>
                    <input aria-label="Social Custom URL" type="url" name="social_custom_url" value="<?= htmlspecialchars(function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl(getSetting('social_custom_url', '')) : getSetting('social_custom_url', '')) ?>" placeholder="https://community.yourdomain.com" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Custom Social Link Aria Label</label>
                    <input aria-label="Social Custom Label" type="text" name="social_custom_label" value="<?= htmlspecialchars(getSetting('social_custom_label', 'Blog / Community')) ?>" class="form-control nh-br-8">
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 7: CTA & FOOTER -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_footer" style="display:<?= $currentTab === 'footer' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-paw" style="color:#ec4899;"></i> Pre-Footer CTA Banner & Footer Branding
            </div>
            <div class="cust-grid-2 nh-mb-18">
                <div class="form-group">
                    <label class="cust-input-label">Pre-Footer Banner Heading</label>
                    <input aria-label="Footer Cta Title" type="text" name="footer_cta_title" value="<?= htmlspecialchars(getSetting('footer_cta_title', 'Ready to Accelerate Your Career?')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Pre-Footer Banner Button Text</label>
                    <input aria-label="Footer Cta Btn Text" type="text" name="footer_cta_btn_text" value="<?= htmlspecialchars(getSetting('footer_cta_btn_text', 'Create Free Account')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Footer About Description</label>
                <textarea aria-label="Footer About Text" name="footer_about_text" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('footer_about_text', "{$custBrandName} is a leading career marketplace connecting aspiring talent with certified top-tier organizations.")) ?></textarea>
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Pre-Footer CTA Image (Optional)</label>
                <input aria-label="CTA Banner Image" type="file" name="cta_banner_image" accept="image/*" class="form-control nh-br-8">
                <?php $ctaImg = getSetting('cta_banner_image', ''); ?>
                <?php if (!empty($ctaImg)): ?>
                    <div class="nh-mt-8">
                        <img loading="lazy" decoding="async" src="<?= htmlspecialchars(getSettingMediaUrl($ctaImg)) ?>" alt="CTA Banner" width="160" height="80" style="width:auto; height:auto; max-height:80px; max-width:100%; border-radius:8px; border:1px solid #e2e8f0;">
                    </div>
                <?php endif; ?>
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Dynamic Copyright Text Template</label>
                <input aria-label="Footer Copyright" type="text" name="footer_copyright" value="<?= htmlspecialchars(getSetting('footer_copyright', '© {year} {site_name}. All rights reserved.')) ?>" class="form-control nh-br-8">
                <div class="cust-hint">Use <code>{year}</code> for current year and <code>{site_name}</code> for current brand name.</div>
            </div>
            <div class="cust-grid-2 nh-mb-12">
                <div class="form-group">
                    <label class="cust-input-label">Footer Bottom Tagline (Optional)</label>
                    <input aria-label="Footer Bottom Tagline" type="text" name="footer_bottom_tagline" value="<?= htmlspecialchars(getSetting('footer_bottom_tagline', '')) ?>" placeholder="Leave blank to show copyright only" class="form-control nh-br-8">
                </div>
                <div class="form-group nh-d-flex nh-flex-col nh-jc-end nh-gap-8">
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fw-600 nh-fs-13">
                        <input type="hidden" name="footer_show_contact" value="0">
                        <input aria-label="Show Contact Details in Footer" type="checkbox" name="footer_show_contact" value="1" <?= getSetting('footer_show_contact', '1') !== '0' ? 'checked' : '' ?> style="width:16px; height:16px;">
                        <span>Show Support Contact Block in Footer Brand Column</span>
                    </label>
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fw-600 nh-fs-13">
                        <input type="hidden" name="footer_show_company_fallbacks" value="0">
                        <input aria-label="Append Fallback Company Links" type="checkbox" name="footer_show_company_fallbacks" value="1" <?= getSetting('footer_show_company_fallbacks', '0') === '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                        <span>Append Default How It Works / Cookie Links in Column 3</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="cust-card nh-mt-20">
            <div class="cust-card-title">
                <i class="fas fa-balance-scale" style="color:#10b981;"></i> Footer Legal Strip Links
            </div>
            <p class="cust-hint nh-mb-14">Configure legal links at the bottom of the footer. Clear any label or URL to hide that link (or manage group <code>public_footer_legal</code> in Menus).</p>
            <div class="cust-grid-2 nh-mb-12">
                <div class="form-group">
                    <label class="cust-input-label">Privacy Link Label</label>
                    <input aria-label="Privacy Label" type="text" name="footer_legal_privacy_label" value="<?= htmlspecialchars(getSetting('footer_legal_privacy_label', 'Privacy Policy')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Privacy Link URL</label>
                    <input aria-label="Privacy URL" type="text" name="footer_legal_privacy_url" value="<?= htmlspecialchars(getSetting('footer_legal_privacy_url', '/privacy-policy')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Terms Link Label</label>
                    <input aria-label="Terms Label" type="text" name="footer_legal_terms_label" value="<?= htmlspecialchars(getSetting('footer_legal_terms_label', 'Terms of Service')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Terms Link URL</label>
                    <input aria-label="Terms URL" type="text" name="footer_legal_terms_url" value="<?= htmlspecialchars(getSetting('footer_legal_terms_url', '/terms-of-service')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Cookie Policy Label</label>
                    <input aria-label="Cookie Policy Label" type="text" name="footer_legal_cookie_label" value="<?= htmlspecialchars(getSetting('footer_legal_cookie_label', 'Cookie Policy')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Cookie Policy URL</label>
                    <input aria-label="Cookie Policy URL" type="text" name="footer_legal_cookie_url" value="<?= htmlspecialchars(getSetting('footer_legal_cookie_url', '/cookie-policy')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Sitemap Link Label</label>
                    <input aria-label="Sitemap Link Label" type="text" name="footer_legal_sitemap_label" value="<?= htmlspecialchars(getSetting('footer_legal_sitemap_label', 'Sitemap')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group nh-d-flex nh-ai-end">
                    <label class="nh-d-flex nh-ai-center nh-gap-8 nh-cur-pointer nh-fw-600 nh-fs-13">
                        <input type="hidden" name="footer_legal_sitemap_enabled" value="0">
                        <input aria-label="Show Sitemap in Footer Legal Bar" type="checkbox" name="footer_legal_sitemap_enabled" value="1" <?= getSetting('footer_legal_sitemap_enabled', '1') !== '0' ? 'checked' : '' ?> style="width:16px; height:16px;">
                        <span>Show XML Sitemap Link in Footer Legal Bar</span>
                    </label>
                </div>
            </div>
        </div>

        <div class="cust-card nh-mt-20">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10 nh-mb-14">
                <div class="cust-card-title nh-m-0">
                    <i class="fas fa-columns" style="color:#0ea5e9;"></i> Footer Link Columns (Titles, Visibility &amp; Order)
                </div>
                <a href="<?= url('/admin/menus') ?>" class="btn btn-outline btn-sm" style="border-radius:8px; font-weight:600;">
                    <i class="fas fa-bars"></i> Manage Column Links
                </a>
            </div>
            <p class="cust-hint nh-mb-14">
                Rename any footer link column, hide optional columns, or set their display order (1–3). Manage individual links under Navigation Menus.
            </p>
            <?php
            $ftColCatalog = function_exists('footerColumnCatalog') ? footerColumnCatalog() : [];
            $ftColOrder = function_exists('normalizeFooterColumnOrder') ? normalizeFooterColumnOrder() : array_keys($ftColCatalog);
            ?>
            <div class="nh-d-flex nh-flex-col nh-gap-12">
                <?php foreach ($ftColOrder as $ftIdx => $ftKey):
                    $ftMeta = $ftColCatalog[$ftKey] ?? null;
                    if (!$ftMeta) continue;
                    $ftEnabled = !function_exists('isFooterColumnEnabled') || isFooterColumnEnabled($ftKey);
                ?>
                <div class="nh-p-14 nh-bg-sec nh-br-10 nh-b-border">
                    <div class="nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-12 nh-mb-10">
                        <div class="nh-d-flex nh-ai-center nh-gap-8">
                            <span class="nh-fw-700 nh-fs-14 nh-c-text"><?= e($ftMeta['label']) ?></span>
                            <code class="nh-fs-11"><?= e($ftMeta['menu_group']) ?></code>
                        </div>
                        <div class="nh-d-flex nh-ai-center nh-gap-14">
                            <label class="nh-d-inline-flex nh-ai-center nh-gap-6 nh-fs-12 nh-fw-600 nh-c-text" style="cursor:pointer;">
                                <input type="hidden" name="<?= e($ftMeta['enabled_key']) ?>" value="0">
                                <input aria-label="Setting option" type="checkbox" name="<?= e($ftMeta['enabled_key']) ?>" value="1" <?= $ftEnabled ? 'checked' : '' ?>>
                                <span>Visible</span>
                            </label>
                            <div class="nh-d-inline-flex nh-ai-center nh-gap-6">
                                <label for="ftOrder_<?= e($ftKey) ?>" class="nh-fs-12 nh-fw-600 nh-c-sec nh-m-0">Order</label>
                                <input aria-label="Setting option" id="ftOrder_<?= e($ftKey) ?>" type="number" min="1" max="3" name="footer_col_order[<?= e($ftKey) ?>]" value="<?= (int)($ftIdx + 1) ?>" class="form-control nh-br-8" style="width:68px; padding:6px 8px; text-align:center;">
                            </div>
                        </div>
                    </div>
                    <div class="form-group nh-m-0">
                        <label for="ftTitle_<?= e($ftKey) ?>" class="cust-input-label">Column Heading</label>
                        <input aria-label="Setting option" id="ftTitle_<?= e($ftKey) ?>" type="text" name="<?= e($ftMeta['title_key']) ?>" value="<?= htmlspecialchars(getSetting($ftMeta['title_key'], $ftMeta['default_title'])) ?>" class="form-control nh-br-8">
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

