    <!-- ========================================== -->
    <!-- TAB 10B: CALENDAR INVITES, TEAMS, REFERRALS & PWA WEB PUSH -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_growth_pwa" style="display:<?= $currentTab === 'growth_pwa' ? 'block' : 'none' ?>;">
        <!-- 1. Interview Calendar Invites -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title">
                <i class="fas fa-calendar-check nh-c-indigo-d"></i> Interview Calendar Invites (.ics &amp; Google Calendar)
            </div>
            <div class="cust-grid-3 nh-mb-18 nh-gap-14">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="calendar_invites_enabled" value="0">
                    <input aria-label="Calendar Invites Enabled" type="checkbox" name="calendar_invites_enabled" value="1" <?= getSetting('calendar_invites_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable Interview Calendar Invites
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="calendar_ics_attachment_enabled" value="0">
                    <input aria-label="Calendar Ics Attachment Enabled" type="checkbox" name="calendar_ics_attachment_enabled" value="1" <?= getSetting('calendar_ics_attachment_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Attach .ics File to Emails
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="calendar_google_button_enabled" value="0">
                    <input aria-label="Calendar Google Button Enabled" type="checkbox" name="calendar_google_button_enabled" value="1" <?= getSetting('calendar_google_button_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Show "Add to Google Calendar" Button
                </label>
            </div>
            <div class="cust-grid-3 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Default Interview Duration (Minutes)</label>
                    <input aria-label="Calendar Default Duration Minutes" type="number" min="15" max="240" name="calendar_default_duration_minutes" value="<?= htmlspecialchars(getSetting('calendar_default_duration_minutes', '45')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Calendar Organizer Name</label>
                    <input aria-label="Calendar Organizer Name" type="text" name="calendar_organizer_name" value="<?= htmlspecialchars(getSetting('calendar_organizer_name', "{$custBrandName} Interviews")) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Calendar Organizer Email</label>
                    <input aria-label="Calendar Organizer Email" type="email" name="calendar_organizer_email" value="<?= htmlspecialchars(getSetting('calendar_organizer_email', function_exists('siteNoreplyEmail') ? siteNoreplyEmail() : 'noreply@example.com')) ?>" class="form-control nh-br-8">
                </div>
            </div>
        </div>

        <!-- 2. Multi-User Company Teams -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <span><i class="fas fa-users-cog" style="color:#0ea5e9;"></i> Multi-User Company Teams &amp; Seat Quotas</span>
                <a href="<?= url('/admin/teams') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600">
                    <i class="fas fa-external-link-alt"></i> Manage All Company Teams &rarr;
                </a>
            </div>
            <div class="cust-grid-3 nh-gap-16 nh-ai-center">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="company_teams_enabled" value="0">
                    <input aria-label="Company Teams Enabled" type="checkbox" name="company_teams_enabled" value="1" <?= getSetting('company_teams_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable Multi-User Recruiter Teams
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="company_team_allow_panel_auto_invite" value="0">
                    <input aria-label="Company Team Allow Panel Auto Invite" type="checkbox" name="company_team_allow_panel_auto_invite" value="1" <?= getSetting('company_team_allow_panel_auto_invite', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Allow @Teammate Kanban Mentions
                </label>
                <div class="form-group">
                    <label class="cust-input-label">Fallback Team Seats (Default Quota)</label>
                    <input aria-label="Company Team Default Max Seats" type="number" min="1" max="100" name="company_team_default_max_seats" value="<?= htmlspecialchars(getSetting('company_team_default_max_seats', '5')) ?>" class="form-control nh-br-8">
                </div>
            </div>
        </div>

        <!-- 3. Referral & Credit Rewards Engine -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <span><i class="fas fa-gift nh-c-amber"></i> Referral &amp; Credit Rewards Engine</span>
                <a href="<?= url('/admin/referrals') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600">
                    <i class="fas fa-wallet"></i> Moderation &amp; Wallets Console &rarr;
                </a>
            </div>
            <div class="cust-grid-2 nh-mb-16 nh-gap-14">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="referral_program_enabled" value="0">
                    <input aria-label="Referral Program Enabled" type="checkbox" name="referral_program_enabled" value="1" data-sync-toggle="referral_switch" <?= (function_exists('isModuleEnabled') ? isModuleEnabled('module_referrals_enabled') : getSetting('referral_program_enabled', '1') == '1') ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable Referral &amp; Wallet Credit Program
                </label>
                <div class="form-group">
                    <label class="cust-input-label">Reward Trigger</label>
                    <?php $refTrigger = getSetting('referral_reward_trigger', 'verified'); ?>
                    <select aria-label="Referral Reward Trigger" name="referral_reward_trigger" class="form-control nh-br-8">
                        <option value="verified" <?= $refTrigger === 'verified' ? 'selected' : '' ?>>Verified Account (After Email/OTP Verification — Anti-Abuse)</option>
                        <option value="signup" <?= $refTrigger === 'signup' ? 'selected' : '' ?>>Instant on Signup</option>
                    </select>
                </div>
            </div>
            <?php $growthCurSym = htmlspecialchars(function_exists('currencySymbol') ? currencySymbol() : '₹'); ?>
            <div class="cust-grid-2 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Referrer Bonus Credits (<?= e($growthCurSym) ?>)</label>
                    <input aria-label="Referral Referrer Reward" type="number" step="1" min="0" name="referral_referrer_reward" value="<?= htmlspecialchars(getSetting('referral_referrer_reward', '100')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">New User Welcome Credits (<?= e($growthCurSym) ?>)</label>
                    <input aria-label="Referral Referee Reward" type="number" step="1" min="0" name="referral_referee_reward" value="<?= htmlspecialchars(getSetting('referral_referee_reward', '50')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Monthly Reward Cap per Referrer</label>
                    <input aria-label="Referral Max Monthly Per User" type="number" min="1" max="500" name="referral_max_monthly_per_user" value="<?= htmlspecialchars(getSetting('referral_max_monthly_per_user', '20')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Max Wallet Discount per Checkout (%)</label>
                    <input aria-label="Wallet Max Checkout Discount Pct" type="number" min="0" max="100" name="wallet_max_checkout_discount_pct" value="<?= htmlspecialchars(getSetting('wallet_max_checkout_discount_pct', '100')) ?>" class="form-control nh-br-8">
                </div>
            </div>
        </div>

        <!-- 4. PWA & Pure-PHP Web Push Notifications -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title">
                <i class="fas fa-bell nh-c-green"></i> True PWA &amp; Pure-PHP Web Push Notifications
            </div>
            <div class="cust-grid-3 nh-mb-16 nh-gap-12">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="pwa_enabled" value="0">
                    <input aria-label="Pwa Enabled" type="checkbox" name="pwa_enabled" value="1" <?= getSetting('pwa_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable PWA Install &amp; Service Worker
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="pwa_offline_cache_enabled" value="0">
                    <input aria-label="Pwa Offline Cache Enabled" type="checkbox" name="pwa_offline_cache_enabled" value="1" <?= getSetting('pwa_offline_cache_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable Offline Asset Caching
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="web_push_enabled" value="0">
                    <input aria-label="Web Push Enabled" type="checkbox" name="web_push_enabled" value="1" <?= getSetting('web_push_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable Browser Web Push Alerts
                </label>
            </div>
            <div class="cust-grid-2 nh-mb-16 nh-gap-12 nh-p-14 nh-bg-sec nh-br-10 nh-b-border">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="web_push_messages_enabled" value="0">
                    <input aria-label="Web Push Messages Enabled" type="checkbox" name="web_push_messages_enabled" value="1" <?= getSetting('web_push_messages_enabled', '1') == '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    Push on Direct Messages
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="web_push_interviews_enabled" value="0">
                    <input aria-label="Web Push Interviews Enabled" type="checkbox" name="web_push_interviews_enabled" value="1" <?= getSetting('web_push_interviews_enabled', '1') == '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    Push on Interview Invites &amp; Reminders
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="web_push_job_alerts_enabled" value="0">
                    <input aria-label="Web Push Job Alerts Enabled" type="checkbox" name="web_push_job_alerts_enabled" value="1" <?= getSetting('web_push_job_alerts_enabled', '1') == '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    Push on Matching Job Alerts
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="web_push_applications_enabled" value="0">
                    <input aria-label="Web Push Applications Enabled" type="checkbox" name="web_push_applications_enabled" value="1" <?= getSetting('web_push_applications_enabled', '1') == '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    Push on Application Status Updates
                </label>
            </div>
            <div style="margin:16px 0; padding:14px; background:var(--bg-secondary); border-radius:10px; border:1px solid var(--border-color);">
                <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-8 nh-mb-12">
                    <div class="nh-fs-135 nh-fw-700 nh-c-text">
                        <i class="fas fa-mobile-alt" style="color:#6c63ff;"></i> Installable PWA Manifest Settings
                    </div>
                    <a href="<?= url('/site.webmanifest') ?>" target="_blank" rel="noopener" class="nh-fs-12 nh-fw-600 nh-c-indigo-d nh-td-none">
                        <i class="fas fa-external-link-alt"></i> Preview Live Manifest
                    </a>
                </div>
                <div class="cust-grid-2 nh-gap-14">
                    <div class="form-group">
                        <label class="cust-input-label">PWA App Full Name</label>
                        <input aria-label="Pwa App Name" type="text" name="pwa_app_name" value="<?= htmlspecialchars(getSetting('pwa_app_name', '')) ?>" class="form-control nh-br-8" placeholder="{site_name} - Career Platform">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PWA Home Screen Short Name</label>
                        <input aria-label="Pwa Short Name" type="text" name="pwa_short_name" value="<?= htmlspecialchars(getSetting('pwa_short_name', '')) ?>" class="form-control nh-br-8" placeholder="Defaults to Site Name (e.g. concise 12-char label)">
                    </div>
                    <div class="form-group" style="grid-column:1 / -1;">
                        <label class="cust-input-label">PWA App Description (supports <code>{site_name}</code>)</label>
                        <input aria-label="Pwa Description" type="text" name="pwa_description" value="<?= htmlspecialchars(getSetting('pwa_description', '')) ?>" class="form-control nh-br-8" placeholder="Defaults to Site Tagline / SEO Description">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PWA Start URL (same-origin path)</label>
                        <input aria-label="Pwa Start Url" type="text" name="pwa_start_url" value="<?= htmlspecialchars(getSetting('pwa_start_url', '/')) ?>" class="form-control nh-br-8" placeholder="/">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PWA Display Mode</label>
                        <?php $curPwaDisplay = strtolower(trim((string)getSetting('pwa_display', 'standalone'))); ?>
                        <select aria-label="Pwa Display" name="pwa_display" class="form-control nh-br-8">
                            <option value="standalone" <?= $curPwaDisplay === 'standalone' ? 'selected' : '' ?>>Standalone (Native App Feel)</option>
                            <option value="minimal-ui" <?= $curPwaDisplay === 'minimal-ui' ? 'selected' : '' ?>>Minimal UI</option>
                            <option value="fullscreen" <?= $curPwaDisplay === 'fullscreen' ? 'selected' : '' ?>>Fullscreen</option>
                            <option value="browser" <?= $curPwaDisplay === 'browser' ? 'selected' : '' ?>>Standard Browser Tab</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PWA Theme Color Override</label>
                        <?php
                        $pwaThemeVal = trim((string)getSetting('pwa_theme_color', ''));
                        $effectivePwaTheme = $pwaThemeVal !== '' ? $pwaThemeVal : (getSetting('theme_primary_color', '#6C63FF') ?: '#6C63FF');
                        ?>
                        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                            <input type="color" id="pwaThemeColorPicker" value="<?= htmlspecialchars($effectivePwaTheme) ?>" aria-label="Pick PWA theme color" style="width:48px; min-width:48px; height:44px; min-height:44px; flex:0 0 48px; border-radius:8px; border:1px solid var(--border-color); padding:2px; cursor:pointer;">
                            <input aria-label="Pwa Theme Color" type="text" id="pwaThemeColorInput" name="pwa_theme_color" value="<?= htmlspecialchars($pwaThemeVal) ?>" class="form-control nh-br-8 nh-ff-mono nh-flex-1 cust-hex-input" placeholder="Blank = inherit Theme Primary Color">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PWA Splash Background Color</label>
                        <?php
                        $pwaBgVal = trim((string)getSetting('pwa_background_color', ''));
                        $effectivePwaBg = $pwaBgVal !== '' ? $pwaBgVal : '#ffffff';
                        ?>
                        <div class="nh-d-flex nh-gap-8 nh-ai-center nh-flex-wrap">
                            <input type="color" id="pwaBgColorPicker" value="<?= htmlspecialchars($effectivePwaBg) ?>" aria-label="Pick PWA background color" style="width:48px; min-width:48px; height:44px; min-height:44px; flex:0 0 48px; border-radius:8px; border:1px solid var(--border-color); padding:2px; cursor:pointer;">
                            <input aria-label="Pwa Background Color" type="text" id="pwaBgColorInput" name="pwa_background_color" value="<?= htmlspecialchars($pwaBgVal) ?>" class="form-control nh-br-8 nh-ff-mono nh-flex-1 cust-hex-input" placeholder="#ffffff">
                        </div>
                    </div>
                </div>
            </div>
            <?php
            $defaultVapidEmail = trim((string)getSetting('contact_email', ''));
            if ($defaultVapidEmail === '') {
                $hostPart = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? 'example.com'));
                $defaultVapidEmail = 'admin@' . ($hostPart ?: 'example.com');
            }
            $defaultVapidSubject = 'mailto:' . $defaultVapidEmail;
            ?>
            <div class="cust-grid-2" style="gap:14px; align-items:end;">
                <div class="form-group">
                    <label class="cust-input-label">VAPID Contact Subject (mailto: or https://)</label>
                    <input aria-label="Vapid Subject" type="text" name="vapid_subject" value="<?= htmlspecialchars(getSetting('vapid_subject', $defaultVapidSubject)) ?>" placeholder="<?= htmlspecialchars($defaultVapidSubject) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Active EC P-256 VAPID Public Key</label>
                    <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                        <input aria-label="Active EC P-256 VAPID Public Key" type="text" readonly value="<?= htmlspecialchars(getSetting('vapid_public_key', 'Not generated yet')) ?>" class="form-control nh-br-8 nh-ff-mono nh-fs-12 nh-flex-1 nh-flex-min-180">
                        <button type="button" class="btn btn-outline btn-sm nh-ws-nowrap nh-shrink-0 nh-br-8 nh-fw-600" data-csp-click="rotateVapidKeys">
                            <i class="fas fa-sync-alt"></i> Rotate Keys
                        </button>
                    </div>
                </div>
            </div>
            <div class="cust-grid-2 nh-gap-14 nh-mt-14">
                <div class="form-group">
                    <label class="cust-input-label">Test / Welcome Push Title (supports <code>{site_name}</code>, <code>{user_name}</code>)</label>
                    <input aria-label="Web Push Welcome Title" type="text" id="webPushWelcomeTitleInput" name="web_push_welcome_title" value="<?= htmlspecialchars(getSetting('web_push_welcome_title', '')) ?>" class="form-control nh-br-8" placeholder="{site_name} Push Alerts Active">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Test / Welcome Push Message (supports <code>{site_name}</code>, <code>{user_name}</code>)</label>
                    <input aria-label="Web Push Welcome Body" type="text" id="webPushWelcomeBodyInput" name="web_push_welcome_body" value="<?= htmlspecialchars(getSetting('web_push_welcome_body', '')) ?>" class="form-control nh-br-8" placeholder="Welcome {user_name}! Browser push alerts are active for {site_name}.">
                </div>
            </div>
            <div class="nh-mt-12 nh-p-12-14 nh-br-10 nh-bg-sec nh-b-border nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                <div class="nh-flex-min-220">
                    <div style="font-size:11.5px; text-transform:uppercase; letter-spacing:.04em; color:var(--text-muted); font-weight:700; margin-bottom:2px;">Live Push Preview</div>
                    <div id="pushWelcomePreviewTitle" class="nh-fw-700 nh-fs-135 nh-c-text"></div>
                    <div id="pushWelcomePreviewBody" class="nh-fs-125 nh-c-sec"></div>
                </div>
                <div class="nh-d-flex nh-flex-col nh-ai-end nh-gap-6">
                    <button type="button" id="btnSendTestPush" class="btn btn-outline btn-sm nh-br-8 nh-fw-600 nh-ws-nowrap" data-csp-click="sendTestWelcomePush">
                        <i class="fas fa-paper-plane"></i> Send Test Welcome Push
                    </button>
                    <div id="testPushStatusMsg" style="font-size:12px; display:none;"></div>
                </div>
            </div>
        </div>

        <!-- 4B. Global Feature Module Toggles -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title">
                <i class="fas fa-sliders-h" style="color:#ec4899;"></i> Platform Feature Modules (Global Enable / Disable)
            </div>
            <p class="cust-hint nh-mb-14">
                Toggle individual portal modules on or off globally. Disabled modules are hidden from public &amp; dashboard menus, excluded from XML sitemaps, and return HTTP 404 when visited directly.
            </p>
            <div class="cust-grid-3 nh-gap-12">
                <?php
                $moduleToggles = [
                    'module_ai_enabled'                  => 'AI Career Suite & Tools',
                    'module_communities_enabled'         => 'Communities & Forums',
                    'module_ads_enabled'                 => 'Employer Ads Marketplace',
                    'module_scrapers_enabled'            => 'Automated Job Scrapers',
                    'module_interviews_enabled'          => 'Video Interviews & Scheduling',
                    'module_chatbot_enabled'             => 'AI Chatbot Widget & API',
                    'module_referrals_enabled'           => 'Referral & Wallet Credits',
                    'module_profile_boost_enabled'       => 'Candidate Profile Boosts',
                    'module_tools_enabled'               => 'Online Career Tools',
                    'module_resume_builder_enabled'      => 'ATS Resume Builder',
                    'module_interview_questions_enabled' => 'Interview Questions Q&A',
                    'module_salary_insights_enabled'     => 'Salary Insights Guide',
                    'module_govt_jobs_enabled'           => 'Govt / Sarkari Jobs',
                    'module_internships_enabled'         => 'Internships Directory',
                    'module_blogs_enabled'               => 'Career Blogs & Guides',
                    'module_faqs_enabled'                => 'FAQ Help Center',
                ];
                $syncGroupMap = [
                    'module_chatbot_enabled'   => 'chatbot_switch',
                    'module_referrals_enabled' => 'referral_switch',
                ];
                foreach ($moduleToggles as $mKey => $mLabel):
                    $isOn = function_exists('isModuleEnabled') ? isModuleEnabled($mKey) : (getSetting($mKey, '1') !== '0');
                    $syncGrp = $syncGroupMap[$mKey] ?? '';
                ?>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13 nh-p-10-12 nh-bg-sec nh-b-border nh-br-10">
                    <input type="hidden" name="<?= e($mKey) ?>" value="0">
                    <input aria-label="<?= e($mLabel) ?>" type="checkbox" name="<?= e($mKey) ?>" value="1"<?= $syncGrp !== '' ? ' data-sync-toggle="' . e($syncGrp) . '"' : '' ?> <?= $isOn ? 'checked' : '' ?> style="width:16px; height:16px; flex-shrink:0;">
                    <span><?= e($mLabel) ?></span>
                </label>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- 5. WebRTC Video Interviews & TURN Relay Configuration -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-video" style="color:#8b5cf6;"></i> WebRTC Video Interviews &amp; TURN Relay Servers
            </div>
            <p class="cust-hint nh-mb-14">
                Configure an external TURN relay (Cloudflare TURN, Metered.ca, Twilio NTS, or a separate Coturn server) for NAT traversal behind corporate firewalls or mobile 4G/5G networks. Credentials remain stored encrypted server-side and are never committed in client code.
            </p>
            <div class="cust-grid-2 nh-mb-16 nh-gap-14">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                    <input type="hidden" name="webrtc_turn_enabled" value="0">
                    <input aria-label="Webrtc Turn Enabled" type="checkbox" name="webrtc_turn_enabled" value="1" <?= getSetting('webrtc_turn_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                    Enable TURN Relay Injection for Video Interviews
                </label>
                <div class="form-group">
                    <label class="cust-input-label">Ephemeral TURN Credential TTL (Seconds)</label>
                    <input aria-label="Turn Ttl" type="number" min="300" max="86400" name="turn_ttl" value="<?= htmlspecialchars(getSetting('turn_ttl', '3600')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="cust-grid-2 nh-mb-16 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">STUN Server URLs (Comma or newline separated)</label>
                    <textarea aria-label="Stun Urls" name="stun_urls" rows="2" class="form-control nh-br-8 nh-ff-mono nh-fs-12" placeholder="stun:stun.l.google.com:19302, stun:global.stun.twilio.com:3478"><?= htmlspecialchars(getSetting('stun_urls', 'stun:stun.l.google.com:19302, stun:stun1.l.google.com:19302, stun:global.stun.twilio.com:3478')) ?></textarea>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">TURN / TURNS Relay URLs (Comma or newline separated)</label>
                    <textarea aria-label="Turn Urls" name="turn_urls" rows="2" class="form-control nh-br-8 nh-ff-mono nh-fs-12" placeholder="turn:global.relay.metered.ca:80, turns:global.relay.metered.ca:443?transport=tcp"><?= htmlspecialchars(getSetting('turn_urls', '')) ?></textarea>
                </div>
            </div>
            <div class="cust-grid-3 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Static TURN Username</label>
                    <input aria-label="Turn Username" type="text" name="turn_username" value="<?= htmlspecialchars(getSetting('turn_username', '')) ?>" class="form-control nh-br-8" placeholder="Static TURN username (if not using HMAC secret)">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Static TURN Credential (Encrypted)</label>
                    <?php $hasTurnCred = getSetting('turn_credential', '') !== ''; ?>
                    <input aria-label="Turn Credential" type="password" name="turn_credential" value="" class="form-control nh-br-8" placeholder="<?= $hasTurnCred ? '•••••••••••• (Configured - leave blank to keep)' : 'Enter TURN credential' ?>">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Coturn HMAC Static Secret (Recommended)</label>
                    <?php $hasTurnSecret = getSetting('turn_static_secret', '') !== ''; ?>
                    <input aria-label="Turn Static Secret" type="password" name="turn_static_secret" value="" class="form-control nh-br-8" placeholder="<?= $hasTurnSecret ? '•••••••••••• (Configured - leave blank to keep)' : 'Auto-generates short-lived HMAC-SHA1 credentials' ?>">
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 10C: RUNTIME POLICY LIMITS & ROLE SIDEBAR VISIBILITY -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_policies" style="display:<?= $currentTab === 'policies' ? 'block' : 'none' ?>;">
        <!-- 1. Operational Limits, Timezone & Pagination -->
        <div class="cust-card nh-mb-20">
            <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <span><i class="fas fa-tachometer-alt nh-c-indigo-d"></i> Runtime Operational Limits, Pagination &amp; Timezone</span>
                <a href="<?= url('/admin/security') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600">
                    <i class="fas fa-shield-alt"></i> Auth, Session &amp; Upload Limits &rarr;
                </a>
            </div>
            <p class="cust-hint nh-mb-16">
                Adjust live pagination sizes, timezone formatting, and AI request throttles without touching server code. Security session timeouts, OTP expiry, lockout thresholds, and upload sizes are managed in <a href="<?= url('/admin/security') ?>" class="nh-c-indigo-d nh-fw-600">Security Shield</a>.
            </p>

            <div class="cust-grid-3 nh-gap-14 nh-mb-16">
                <div class="form-group">
                    <label class="cust-input-label">Portal Timezone</label>
                    <?php
                    $currTz = getSetting('site_timezone', 'Asia/Kolkata');
                    $commonTzs = [
                        'Asia/Kolkata'      => 'Asia/Kolkata (IST, UTC+5:30)',
                        'UTC'               => 'UTC (Coordinated Universal Time)',
                        'Asia/Dubai'        => 'Asia/Dubai (GST, UTC+4:00)',
                        'Asia/Singapore'    => 'Asia/Singapore (SGT, UTC+8:00)',
                        'Europe/London'     => 'Europe/London (GMT/BST)',
                        'Europe/Berlin'     => 'Europe/Berlin (CET/CEST)',
                        'America/New_York'  => 'America/New_York (EST/EDT)',
                        'America/Chicago'   => 'America/Chicago (CST/CDT)',
                        'America/Los_Angeles' => 'America/Los_Angeles (PST/PDT)',
                        'Australia/Sydney'  => 'Australia/Sydney (AEST/AEDT)',
                    ];
                    if ($currTz !== '' && !isset($commonTzs[$currTz]) && in_array($currTz, DateTimeZone::listIdentifiers(), true)) {
                        $commonTzs[$currTz] = $currTz;
                    }
                    ?>
                    <select aria-label="Site Timezone" name="site_timezone" class="form-control nh-br-8">
                        <?php foreach ($commonTzs as $tzVal => $tzLabel): ?>
                            <option value="<?= e($tzVal) ?>" <?= $currTz === $tzVal ? 'selected' : '' ?>><?= e($tzLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Public Listings Per Page</label>
                    <input aria-label="Items Per Page" type="number" min="4" max="50" name="items_per_page" value="<?= htmlspecialchars((string)(function_exists('getItemsPerPage') ? getItemsPerPage() : 6)) ?>" class="form-control nh-br-8">
                    <div class="cust-hint">Jobs, applications &amp; saved jobs per page (4–50).</div>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Admin Tables Per Page</label>
                    <input aria-label="Admin Items Per Page" type="number" min="10" max="100" name="admin_items_per_page" value="<?= htmlspecialchars((string)(function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : 20)) ?>" class="form-control nh-br-8">
                    <div class="cust-hint">Admin directory &amp; moderation table rows (10–100).</div>
                </div>
            </div>

            <div class="cust-grid-3 nh-gap-14 nh-mb-16">
                <div class="form-group">
                    <label class="cust-input-label">Date Display Format</label>
                    <?php $currDateFmt = getSetting('date_format', 'd M Y'); ?>
                    <select aria-label="Date Display Format" name="date_format" class="form-control nh-br-8">
                        <option value="d M Y" <?= $currDateFmt === 'd M Y' ? 'selected' : '' ?>>16 Dec 2026 (d M Y)</option>
                        <option value="M d, Y" <?= $currDateFmt === 'M d, Y' ? 'selected' : '' ?>>Dec 16, 2026 (M d, Y)</option>
                        <option value="Y-m-d" <?= $currDateFmt === 'Y-m-d' ? 'selected' : '' ?>>2026-12-16 (Y-m-d)</option>
                        <option value="d/m/Y" <?= $currDateFmt === 'd/m/Y' ? 'selected' : '' ?>>16/12/2026 (d/m/Y)</option>
                        <option value="m/d/Y" <?= $currDateFmt === 'm/d/Y' ? 'selected' : '' ?>>12/16/2026 (m/d/Y)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Time Display Format</label>
                    <?php $currTimeFmt = getSetting('time_format', 'h:i A'); ?>
                    <select aria-label="Time Display Format" name="time_format" class="form-control nh-br-8">
                        <option value="h:i A" <?= $currTimeFmt === 'h:i A' ? 'selected' : '' ?>>12-hour (02:30 PM)</option>
                        <option value="H:i" <?= $currTimeFmt === 'H:i' ? 'selected' : '' ?>>24-hour (14:30)</option>
                        <option value="g:i a" <?= $currTimeFmt === 'g:i a' ? 'selected' : '' ?>>12-hour lowercase (2:30 pm)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Default Interface Language</label>
                    <?php $currLang = getSetting('default_language', 'en'); ?>
                    <select aria-label="Default Interface Language" name="default_language" class="form-control nh-br-8">
                        <option value="en" <?= $currLang === 'en' ? 'selected' : '' ?>>English (en)</option>
                        <option value="hi" <?= $currLang === 'hi' ? 'selected' : '' ?>>हिन्दी — Hindi (hi)</option>
                        <option value="es" <?= $currLang === 'es' ? 'selected' : '' ?>>Español — Spanish (es)</option>
                    </select>
                </div>
            </div>

            <div class="cust-grid-2 nh-gap-14 nh-mb-16">
                <div class="form-group">
                    <label class="cust-input-label">AI Career Tools Limit (Requests / Minute / User)</label>
                    <input aria-label="Ai Rate Limit Per Min" type="number" min="2" max="60" name="ai_rate_limit_per_min" value="<?= htmlspecialchars((string)(function_exists('getAiRateLimitPerMin') ? getAiRateLimitPerMin() : 10)) ?>" class="form-control nh-br-8">
                    <div class="cust-hint">Applies to AI cover letter, interview prep, URL import, resume tailor &amp; parser (2–60/min).</div>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">AI Chatbot Limit (Messages / Minute / User)</label>
                    <input aria-label="Chatbot Rate Limit Per Min" type="number" min="5" max="120" name="chatbot_rate_limit_per_min" value="<?= htmlspecialchars((string)(function_exists('getChatbotRateLimitPerMin') ? getChatbotRateLimitPerMin() : 30)) ?>" class="form-control nh-br-8">
                    <div class="cust-hint">Protects chatbot endpoint from spam (5–120/min).</div>
                </div>
            </div>

            <div class="nh-bg-sec nh-b-border nh-br-10 nh-p-12-16 nh-d-flex nh-flex-wrap nh-gap-18 nh-fs-125 nh-c-sec">
                <span><strong>Session Timeout:</strong> <?= function_exists('getSessionTimeoutMinutes') ? getSessionTimeoutMinutes() : 120 ?>m</span>
                <span><strong>OTP Expiry:</strong> <?= function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : 10 ?>m</span>
                <span><strong>Remember-Me:</strong> <?= function_exists('getRememberMeDays') ? getRememberMeDays() : 30 ?>d</span>
                <span><strong>Max Resume:</strong> <?= function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5 ?>MB</span>
                <span><strong>Max Image:</strong> <?= function_exists('getMaxImageMb') ? getMaxImageMb() : 2 ?>MB</span>
                <span><strong>Max Doc:</strong> <?= function_exists('getMaxDocMb') ? getMaxDocMb() : 5 ?>MB</span>
            </div>
        </div>

        <!-- 2. Role-Based Sidebar Link Visibility Controls -->
        <div class="cust-card">
            <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <span><i class="fas fa-eye-slash" style="color:#ec4899;"></i> Role-Based Dashboard Sidebar Visibility</span>
                <div class="nh-d-flex nh-gap-8 nh-flex-wrap">
                    <a href="<?= url('/admin/menus') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600"><i class="fas fa-bars"></i> Menu Visibility Scopes</a>
                    <a href="<?= url('/admin/users') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600"><i class="fas fa-users"></i> Per-User Overrides</a>
                </div>
            </div>
            <p class="cust-hint nh-mb-16">
                Check any optional navigation links to <strong>hide</strong> from all users in that role's dashboard sidebar (and quick navigation drawers). Core Dashboard overview links stay always enabled. For per-user overrides or Admin access tiers, open <a href="<?= url('/admin/users') ?>" class="nh-c-indigo-d nh-fw-600">Admin &rarr; Users &rarr; Manage</a>.
            </p>

            <?php
            $dbRoleMenus = (is_array($roleMenus ?? null)) ? $roleMenus : ['jobseeker' => [], 'recruiter' => []];
            if (empty($dbRoleMenus['jobseeker'])) {
                $dbRoleMenus['jobseeker'] = [
                    '/seeker/profile' => 'My Profile', '/jobs' => 'Find Jobs', '/companies' => 'Companies',
                    '/seeker/boost-profile' => 'Boost My Profile', '/seeker/ai-tools' => 'AI Tools Suite',
                    '/seeker/ai-tailor-wizard' => 'AI Resume Tailor', '/seeker/resume-builder' => 'ATS Resume Builder',
                    '/seeker/assessments' => 'Skill Assessments', '/seeker/applications' => 'My Applications',
                    '/seeker/interviews' => 'My Interviews', '/seeker/saved-jobs' => 'Saved Jobs',
                    '/seeker/job-alerts' => 'Job Alerts', '/seeker/profile-views' => 'Profile Insights',
                    '/seeker/preferences' => 'Job Preferences', '/messages' => 'Messages',
                    '/notifications' => 'Notifications', '/seeker/referrals' => 'Referrals & Credits',
                    '/seeker/settings' => 'Settings', '/seeker/blocked-companies' => 'Blocked Companies',
                    '/seeker/fraud-reports' => 'My Fraud Reports',
                ];
            }
            if (empty($dbRoleMenus['recruiter'])) {
                $dbRoleMenus['recruiter'] = [
                    '/recruiter/profile' => 'My Profile', '/recruiter/company' => 'Company Profile',
                    '/recruiter/team' => 'Team & Roles', '/recruiter/approval' => 'KYC Verification',
                    '/recruiter/jobs/create' => 'Post a Job', '/recruiter/jobs' => 'Manage Jobs',
                    '/recruiter/talent-search' => 'Talent Search', '/recruiter/interviews' => 'Interviews Hub',
                    '/recruiter/analytics' => 'Analytics', '/recruiter/reports' => 'Performance Reports',
                    '/messages' => 'Messages', '/recruiter/plans' => 'Upgrade Pricing Plans',
                    '/recruiter/ads' => 'Promote / Ads', '/recruiter/billing' => 'Billing & Invoices',
                    '/recruiter/referrals' => 'Referrals & Credits', '/notifications' => 'Notifications',
                    '/recruiter/settings' => 'Settings',
                ];
            }
            $hiddenSeekerRole = function_exists('getRoleHiddenSidebarLinks') ? getRoleHiddenSidebarLinks('jobseeker') : [];
            $hiddenRecruiterRole = function_exists('getRoleHiddenSidebarLinks') ? getRoleHiddenSidebarLinks('recruiter') : [];
            ?>

            <div class="cust-grid-2 nh-gap-20">
                <div class="nh-b-border nh-br-12 nh-p-16 nh-bg-sec">
                    <h4 style="margin:0 0 10px 0; font-size:14px; font-weight:700; color:var(--text-primary);"><i class="fas fa-user-graduate nh-c-indigo-d"></i> Hide Links for Job Seekers</h4>
                    <input type="hidden" name="role_sidebar_hidden_jobseeker_submitted" value="1">
                    <div class="nh-grid-fill-190 nh-gap-8" style="max-height:280px; overflow-y:auto;">
                        <?php foreach ($dbRoleMenus['jobseeker'] as $mPath => $mLabel):
                            $normP = strtolower(trim($mPath));
                            if ($normP === '/seeker/dashboard') continue;
                            $isHidden = in_array($normP, $hiddenSeekerRole, true);
                        ?>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer; padding:6px 8px; border-radius:8px; background:var(--bg-card); border:1px solid var(--border-color);">
                            <input aria-label="Role Sidebar Hidden Jobseeker" type="checkbox" name="role_sidebar_hidden_jobseeker[]" value="<?= e($normP) ?>" <?= $isHidden ? 'checked' : '' ?> style="width:15px; height:15px; flex-shrink:0;">
                            <span class="nh-ov-hidden nh-text-ellipsis nh-ws-nowrap" title="<?= e($mPath) ?>"><?= e($mLabel) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="nh-b-border nh-br-12 nh-p-16 nh-bg-sec">
                    <h4 style="margin:0 0 10px 0; font-size:14px; font-weight:700; color:var(--text-primary);"><i class="fas fa-user-tie nh-c-green"></i> Hide Links for Recruiters</h4>
                    <input type="hidden" name="role_sidebar_hidden_recruiter_submitted" value="1">
                    <div class="nh-grid-fill-190 nh-gap-8" style="max-height:280px; overflow-y:auto;">
                        <?php foreach ($dbRoleMenus['recruiter'] as $mPath => $mLabel):
                            $normP = strtolower(trim($mPath));
                            if ($normP === '/recruiter/dashboard') continue;
                            $isHidden = in_array($normP, $hiddenRecruiterRole, true);
                        ?>
                        <label style="display:flex; align-items:center; gap:8px; font-size:12.5px; cursor:pointer; padding:6px 8px; border-radius:8px; background:var(--bg-card); border:1px solid var(--border-color);">
                            <input aria-label="Role Sidebar Hidden Recruiter" type="checkbox" name="role_sidebar_hidden_recruiter[]" value="<?= e($normP) ?>" <?= $isHidden ? 'checked' : '' ?> style="width:15px; height:15px; flex-shrink:0;">
                            <span class="nh-ov-hidden nh-text-ellipsis nh-ws-nowrap" title="<?= e($mPath) ?>"><?= e($mLabel) ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 11: OTP DELIVERY GATEWAYS (Matches Screenshot 2 & 3) -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_gateways" style="display:<?= $currentTab === 'gateways' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title nh-mb-8">
                <i class="fas fa-paper-plane nh-c-blue"></i> OTP Delivery Gateways (Email SMTP & Indian SMS)
            </div>
            <p class="nh-fs-135 nh-c-muted nh-mb-20">
                Configure real-time delivery to your email (<strong><?= htmlspecialchars($adminEmail) ?></strong>) and Indian mobile number (<strong><?= htmlspecialchars($adminMobile) ?></strong>).
            </p>

            <div style="background:rgba(59, 130, 246, 0.08); border:1px solid rgba(59, 130, 246, 0.2); border-radius:12px; padding:16px 20px; margin-bottom:24px; font-size:13px; color:var(--text-primary); line-height:1.6;">
                <strong style="color:#2563eb; display:block; margin-bottom:6px;"><i class="fas fa-info-circle"></i> Why do you need this?</strong>
                <ul style="margin:0; padding-left:20px;">
                    <li><strong>Email (Gmail/Hostinger SMTP):</strong> On local PC (Windows), PHP cannot send emails directly without SMTP. Adding a Gmail App Password or Hostinger SMTP ensures OTP emails land in your Gmail inbox instantly.</li>
                    <li><strong>SMS (India Telecom):</strong> Telecom laws in India require SMS to be sent via an authorized gateway. Adding a free Fast2SMS.com API key will deliver instant SMS to your phone <?= htmlspecialchars($adminMobile) ?>.</li>
                </ul>
            </div>

            <!-- 1. Email SMTP Settings -->
            <div style="padding-bottom:24px; margin-bottom:24px; border-bottom:1px solid var(--border-color);">
                <h4 class="nh-fs-15 nh-fw-700 nh-c-text nh-mb-14 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-envelope nh-c-indigo-d"></i> 1. Email SMTP Settings (For <?= htmlspecialchars($adminEmail) ?>)
                </h4>

                <div class="form-group nh-mb-16">
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600">
                        <input type="hidden" name="mail_smtp_enabled" value="0">
                        <input aria-label="Mail Smtp Enabled" type="checkbox" name="mail_smtp_enabled" value="1" <?= getSetting('mail_smtp_enabled', '0') == '1' ? 'checked' : '' ?> style="width:18px; height:18px;">
                        Enable Authenticated SMTP Mailer (Recommended for 100% inbox delivery)
                    </label>
                </div>

                <div class="cust-grid-2 nh-mb-16">
                    <div class="form-group">
                        <label class="cust-input-label">SMTP Host</label>
                        <input aria-label="Mail Host" type="text" name="mail_host" value="<?= htmlspecialchars(getSetting('mail_host', 'smtp.gmail.com')) ?>" class="form-control nh-br-8" placeholder="smtp.gmail.com">
                        <div class="cust-hint">Gmail: smtp.gmail.com | Hostinger: smtp.hostinger.com</div>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">SMTP Port</label>
                        <input aria-label="Mail Port" type="number" name="mail_port" value="<?= htmlspecialchars(getSetting('mail_port', '465')) ?>" class="form-control nh-br-8" placeholder="465">
                        <div class="cust-hint">Usually 465 for SSL or 587 for TLS.</div>
                    </div>
                </div>

                <div class="cust-grid-2 nh-mb-16">
                    <!-- Encryption Dropdown (Matches Screenshot 3) -->
                    <div class="form-group">
                        <label class="cust-input-label">SMTP Encryption</label>
                        <?php $enc = getSetting('mail_encryption', 'ssl'); ?>
                        <select aria-label="Mail Encryption" name="mail_encryption" class="form-control" style="border-radius:8px; background:#0f172a; color:#fff; border:1px solid #3b82f6;">
                            <option value="ssl" <?= $enc === 'ssl' ? 'selected' : '' ?>>SSL (Port 465 - Recommended)</option>
                            <option value="tls" <?= $enc === 'tls' ? 'selected' : '' ?>>TLS (Port 587)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">SMTP Username / Sender Email</label>
                        <input aria-label="Mail Username" type="text" name="mail_username" value="<?= htmlspecialchars(getSetting('mail_username', $adminEmail)) ?>" class="form-control nh-br-8">
                    </div>
                </div>

                <div class="form-group nh-mb-16">
                    <label class="cust-input-label">SMTP Password / Google App Password</label>
                    <input aria-label="Mail Password" type="password" name="mail_password" value="" class="form-control nh-br-8" placeholder="•••••••••••••• (Leave blank to keep current)">
                    <div class="cust-hint">For Gmail: Generate a 16-letter App Password at <strong>Google Account → Security → App Passwords</strong>.</div>
                </div>

                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                    <input aria-label="Test Email Recipient" type="email" id="testEmailRecipient" value="<?= htmlspecialchars($adminEmail) ?>" placeholder="recipient@example.com" class="form-control nh-maxw-260" style="border-radius:8px; height:36px; font-size:13px">
                    <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fw-600" data-csp-click="sendTestEmail" id="btnTestEmail">
                        <i class="fas fa-paper-plane"></i> Send Test Verification Email
                    </button>
                    <span id="testEmailStatus" class="nh-fs-13 nh-fw-600"></span>
                </div>
            </div>

            <!-- 2. Indian SMS Gateway Settings -->
            <div style="padding-bottom:24px; margin-bottom:24px; border-bottom:1px solid var(--border-color);">
                <h4 class="nh-fs-15 nh-fw-700 nh-c-text nh-mb-14 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-comment-dots nh-c-green"></i> 2. Indian SMS Gateway Settings (For <?= htmlspecialchars($adminMobile) ?>)
                </h4>

                <div class="cust-grid-2 nh-mb-16">
                    <div class="form-group">
                        <label class="cust-input-label">SMS Gateway Provider</label>
                        <?php $smsProv = getSetting('sms_gateway_provider', 'none'); ?>
                        <select aria-label="Sms Gateway Provider" name="sms_gateway_provider" class="form-control nh-br-8">
                            <option value="none" <?= $smsProv === 'none' ? 'selected' : '' ?>>Disabled / Log to server only</option>
                            <option value="fast2sms" <?= $smsProv === 'fast2sms' ? 'selected' : '' ?>>Fast2SMS (Recommended for India)</option>
                            <option value="twilio" <?= $smsProv === 'twilio' ? 'selected' : '' ?>>Twilio (International SMS)</option>
                        </select>
                        <div class="cust-hint">Select Fast2SMS for instant delivery to Indian numbers.</div>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Fast2SMS API Key</label>
                        <?php $existingSmsKey = getSetting('sms_fast2sms_api_key', ''); ?>
                        <input aria-label="Sms Fast2sms Api Key" type="password" name="sms_fast2sms_api_key" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingSmsKey) ? (maskSecret($existingSmsKey) . ' (Configured - leave blank to keep)') : 'Paste your Fast2SMS API Key' ?>">
                        <div class="cust-hint">Get a free key from <strong>Fast2SMS.com</strong> (Dev API tab).</div>
                    </div>
                </div>

                <div class="nh-d-flex nh-ai-center nh-gap-10 nh-flex-wrap">
                    <input aria-label="Test Sms Recipient" type="text" id="testSmsRecipient" value="<?= htmlspecialchars($adminMobile) ?>" placeholder="10-digit Indian mobile" class="form-control nh-maxw-220" style="border-radius:8px; height:36px; font-size:13px">
                    <button type="button" class="btn btn-outline btn-sm nh-br-8 nh-fw-600" data-csp-click="sendTestSms" id="btnTestSms">
                        <i class="fas fa-sms"></i> Send Test Verification SMS
                    </button>
                    <span id="testSmsStatus" class="nh-fs-13 nh-fw-600"></span>
                </div>
            </div>

            <!-- 3. Dynamic Login OTP Enforcement Policy -->
            <div>
                <h4 class="nh-fs-15 nh-fw-700 nh-c-text nh-mb-14 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-user-lock nh-c-red"></i> 3. Dynamic Login OTP Enforcement Policy
                </h4>
                <div class="form-group nh-maxw-440" >
                    <label class="cust-input-label">Require Mandatory OTP Verification on Login</label>
                    <?php $reqOtp = getSetting('login_otp_required', '0'); ?>
                    <select aria-label="Login Otp Required" name="login_otp_required" class="form-control nh-br-8">
                        <option value="0" <?= $reqOtp === '0' ? 'selected' : '' ?>>Disabled (Standard password login)</option>
                        <option value="admin_only" <?= $reqOtp === 'admin_only' ? 'selected' : '' ?>>Admins Only (High Security)</option>
                        <option value="1" <?= in_array($reqOtp, ['1', 'all', 'all_users'], true) ? 'selected' : '' ?>>All Users (Admin, Recruiter & Job Seeker)</option>
                    </select>
                    <div class="cust-hint">When enabled, users receive a 6-digit OTP code to their registered Gmail and phone number before accessing the portal.</div>
                </div>
            </div>
        </div>
    </div>

