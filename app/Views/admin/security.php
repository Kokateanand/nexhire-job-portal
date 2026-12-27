<?php
$requestedSecTab = strtolower(trim((string) ($_GET['tab'] ?? 'access')));
$activeSecTab = in_array($requestedSecTab, ['access', 'recaptcha', 'scan'], true) ? $requestedSecTab : 'access';
$topCaptchaWarn = class_exists('CaptchaService') ? CaptchaService::getAdminWarning() : null;
$isEmergencyActive = class_exists('RateLimiter') && RateLimiter::isEmergencyMode();
?>
<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Security Shield Control</h1>
        <p class="dashboard-subtitle">Configure brute force security, toggle forms reCAPTCHA validation, and run real-time file safety scans.</p>
    </div>
</div>

<?php if ($isEmergencyActive): ?>
<div class="alert alert-danger" id="securityEmergencyBanner" style="background:#fef2f2; color:#991b1b; border:1px solid #fecaca; border-radius:12px; padding:14px 18px; margin-bottom:20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;" role="alert">
    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0">
        <i class="fas fa-exclamation-triangle" style="font-size:20px; color:#dc2626; flex-shrink:0;"></i>
        <div>
            <div class="nh-fw-700 nh-fs-14 nh-mb-2">Security Emergency Mode Is ACTIVE</div>
            <div style="font-size:12.5px; opacity:0.92;">Stricter global &amp; per-IP rate limits, halved PHP concurrency slots, paused public registrations, and strict CAPTCHA enforcement are currently active.</div>
        </div>
    </div>
    <button type="button" data-csp-click="openSecurityTab" data-csp-arg0="access" class="btn btn-danger btn-sm" style="background:#b91c1c; color:#fff; border:none; padding:8px 14px; border-radius:8px; font-weight:700; flex-shrink:0;">
        <i class="fas fa-shield-alt"></i> Manage Emergency Switch
    </button>
</div>
<?php endif; ?>

<?php if ($topCaptchaWarn): ?>
<?php $isTopCapCrit = ($topCaptchaWarn['severity'] ?? '') === 'critical'; ?>
<div class="alert <?= $isTopCapCrit ? 'alert-danger' : 'alert-warning' ?>" id="securityTopCaptchaWarning" style="background:<?= $isTopCapCrit ? '#fef2f2' : '#fff3cd' ?>; color:<?= $isTopCapCrit ? '#991b1b' : '#78350f' ?>; border:1px solid <?= $isTopCapCrit ? '#fecaca' : '#ffeeba' ?>; border-radius:12px; padding:14px 18px; margin-bottom:20px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;" role="alert">
    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-min-w-0">
        <i class="fas fa-shield-alt" style="font-size:20px; color:<?= $isTopCapCrit ? '#b91c1c' : '#92400e' ?>; flex-shrink:0;"></i>
        <div>
            <div class="nh-fw-700 nh-fs-14 nh-mb-2"><?= e($topCaptchaWarn['title']) ?></div>
            <div style="font-size:12.5px; opacity:0.92;"><?= e($topCaptchaWarn['message']) ?></div>
        </div>
    </div>
    <button type="button" data-csp-click="openSecurityTab" data-csp-arg0="recaptcha" class="btn <?= $isTopCapCrit ? 'btn-danger' : 'btn-warning' ?> btn-sm" style="background:<?= $isTopCapCrit ? '#b91c1c' : '#92400e' ?>; color:#fff; border:none; padding:8px 14px; border-radius:8px; font-weight:700; flex-shrink:0;">
        <i class="fas fa-sliders-h"></i> Configure CAPTCHA
    </button>
</div>
<?php endif; ?>

<div class="grid grid-3 gap-3">
    <!-- Left Navigation Sidebar for Groups -->
    <div class="grid-col-1">
        <div class="dashboard-card nh-p-10">
            <ul class="profile-tabs nh-list-none nh-p-0 nh-m-0" role="tablist">
                <li class="profile-tab <?= $activeSecTab === 'access' ? 'active' : '' ?> nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="access">
                    <i class="fas fa-key" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>Access Control</strong>
                </li>
                <li class="profile-tab <?= $activeSecTab === 'recaptcha' ? 'active' : '' ?> nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="recaptcha">
                    <i class="fas fa-shield-alt" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>CAPTCHA & Anti-Bot</strong>
                </li>
                <li class="profile-tab <?= $activeSecTab === 'scan' ? 'active' : '' ?> nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="scan">
                    <i class="fas fa-user-shield" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>Shield & Live Scan</strong>
                </li>
            </ul>
        </div>
    </div>
    
    <!-- Right Content Panel -->
    <div class="grid-col-2">
        <form action="<?= url('/admin/security/update') ?>" method="POST">
            <?= csrf_field() ?>
            
            <!-- Tab: Access Control -->
            <div class="tab-content-panel <?= $activeSecTab === 'access' ? 'active' : '' ?>" id="tab-access" style="display: <?= $activeSecTab === 'access' ? 'block' : 'none' ?>">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title">Brute Force & Access Control</h3>
                    </div>
                    
                    <div class="form-group" style="margin-bottom:20px; padding:14px 16px; border-radius:10px; border:1px solid <?= ($security['security_emergency_mode'] ?? '0') === '1' ? '#ef4444' : 'var(--border-color)' ?>; background:<?= ($security['security_emergency_mode'] ?? '0') === '1' ? 'rgba(239,68,68,0.06)' : 'var(--bg-body)' ?>;">
                        <label for="sec_emergency_mode" class="nh-fw-700 nh-mb-4 nh-d-block" style="color:<?= ($security['security_emergency_mode'] ?? '0') === '1' ? '#b91c1c' : 'var(--text-primary)' ?>;">
                            <i class="fas fa-radiation-alt nh-mr-6" style="color:#dc2626;"></i>Security Emergency Mode (Under-Attack Defense)
                        </label>
                        <select id="sec_emergency_mode" name="security_emergency_mode" class="nh-w-100">
                            <option value="0" <?= ($security['security_emergency_mode'] ?? '0') !== '1' ? 'selected' : '' ?>>Normal Mode &mdash; Standard rate limits &amp; open user registrations</option>
                            <option value="1" <?= ($security['security_emergency_mode'] ?? '0') === '1' ? 'selected' : '' ?>>EMERGENCY MODE ACTIVE &mdash; Strict rate limits, pause new registrations, force strict CAPTCHA &amp; tighten worker slots</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Activate immediately during active credential-stuffing or spam waves. Existing users can still log in; new candidate &amp; employer signups pause automatically. If locked out, recover via <code>php bin/admin_recovery.php</code> over SSH.</span>
                    </div>

                    <div class="form-group nh-mb-20">
                        <label for="sec_admin_login_path" class="nh-fw-600 nh-mb-4 nh-d-block">Secure Admin Login URL Path</label>
                        <input type="text" id="sec_admin_login_path" name="admin_login_path" value="<?= e($security['admin_login_path'] ?? 'admin-login') ?>" required class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Obfuscates the default admin login path to prevent scanners from detecting it. Access URL will be: <code><?= url('/') ?>/[path]</code>.</span>
                    </div>

                    <div class="form-group nh-mb-20 nh-d-flex nh-gap-16">
                        <div class="nh-flex-1">
                            <label for="sec_max_login_attempts" class="nh-fw-600 nh-mb-4 nh-d-block">Max Login Attempts</label>
                            <input type="number" id="sec_max_login_attempts" name="max_login_attempts" value="<?= e($security['max_login_attempts'] ?? '5') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Retries allowed before blocking IP.</span>
                        </div>
                        <div class="nh-flex-1">
                            <label for="sec_lockout_duration_minutes" class="nh-fw-600 nh-mb-4 nh-d-block">Lockout Duration (Minutes)</label>
                            <input type="number" id="sec_lockout_duration_minutes" name="lockout_duration_minutes" value="<?= e($security['lockout_duration_minutes'] ?? '15') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Temporary block release duration.</span>
                        </div>
                    </div>

                    <div class="form-group nh-mb-20 nh-d-flex nh-gap-16 nh-flex-wrap">
                        <div class="nh-flex-min-180">
                            <label for="sec_otp_expiry_minutes" class="nh-fw-600 nh-mb-4 nh-d-block">Verification OTP Expiry (Minutes)</label>
                            <input type="number" id="sec_otp_expiry_minutes" min="2" max="60" name="otp_expiry_minutes" value="<?= e($security['otp_expiry_minutes'] ?? '10') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Email &amp; SMS OTP verification code lifespan (2–60 min).</span>
                        </div>
                        <div class="nh-flex-min-180">
                            <label for="sec_session_timeout_minutes" class="nh-fw-600 nh-mb-4 nh-d-block">Session Idle Timeout (Minutes)</label>
                            <input type="number" id="sec_session_timeout_minutes" min="5" max="1440" name="session_timeout_minutes" value="<?= e($security['session_timeout_minutes'] ?? '120') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Auto-logout window after inactivity (default 120 min = 2h).</span>
                        </div>
                        <div class="nh-flex-min-180">
                            <label for="sec_remember_me_days" class="nh-fw-600 nh-mb-4 nh-d-block">Remember-Me Cookie (Days)</label>
                            <input type="number" id="sec_remember_me_days" min="1" max="90" name="remember_me_days" value="<?= e($security['remember_me_days'] ?? '30') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Persistent login cookie lifespan (1–90 days).</span>
                        </div>
                    </div>

                    <hr style="border:0; border-top:1px solid var(--border-color); margin:20px 0">
                    <h4 class="nh-fs-14 nh-fw-700 nh-mb-12 nh-c-text"><i class="fas fa-cloud-upload-alt nh-c-primary"></i> File Upload Policy Limits</h4>

                    <div class="form-group nh-mb-16">
                        <label for="sec_allowed_upload_extensions" class="nh-fw-600 nh-mb-4 nh-d-block">Allowed File Upload Extensions</label>
                        <input type="text" id="sec_allowed_upload_extensions" name="allowed_upload_extensions" value="<?= e($security['allowed_upload_extensions'] ?? 'pdf,doc,docx,jpg,jpeg,png,webp') ?>" required class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Safe comma-separated whitelist enforced server-side (only subsets of non-executable formats are accepted).</span>
                    </div>

                    <div class="form-group nh-mb-16 nh-d-flex nh-gap-16 nh-flex-wrap">
                        <div class="nh-flex-min-150">
                            <label for="sec_max_resume_mb" class="nh-fw-600 nh-mb-4 nh-d-block">Max Resume Size (MB)</label>
                            <input type="number" id="sec_max_resume_mb" min="1" max="20" name="max_resume_mb" value="<?= e($security['max_resume_mb'] ?? '5') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Candidate resumes (default 5 MB).</span>
                        </div>
                        <div class="nh-flex-min-150">
                            <label for="sec_max_image_mb" class="nh-fw-600 nh-mb-4 nh-d-block">Max Image / Avatar (MB)</label>
                            <input type="number" id="sec_max_image_mb" min="1" max="20" name="max_image_mb" value="<?= e($security['max_image_mb'] ?? '2') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Logos, avatars, blogs, ads (default 2 MB).</span>
                        </div>
                        <div class="nh-flex-min-150">
                            <label for="sec_max_doc_mb" class="nh-fw-600 nh-mb-4 nh-d-block">Max KYC / Proof Doc (MB)</label>
                            <input type="number" id="sec_max_doc_mb" min="1" max="20" name="max_doc_mb" value="<?= e($security['max_doc_mb'] ?? '5') ?>" required class="nh-w-100">
                            <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">KYC &amp; report proofs (default 5 MB).</span>
                        </div>
                    </div>

                    <?php $srvPhpInfo = function_exists('getServerPhpUploadInfo') ? getServerPhpUploadInfo() : ['upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'), 'effective_max_mb' => 10]; ?>
                    <div style="background:rgba(59,130,246,0.06); border:1px solid rgba(59,130,246,0.2); border-radius:10px; padding:10px 14px; margin-bottom:18px; font-size:12px; color:var(--text-secondary);">
                        <i class="fas fa-server nh-c-blue"></i>
                        <strong>Hostinger PHP Server Ceiling:</strong>
                        <code>upload_max_filesize = <?= e((string)$srvPhpInfo['upload_max_filesize']) ?></code> &bull;
                        <code>post_max_size = <?= e((string)$srvPhpInfo['post_max_size']) ?></code> &bull;
                        Effective app cap: <strong><?= (int)$srvPhpInfo['effective_max_mb'] ?> MB</strong>. PHP can enforce smaller limits below this ceiling, never above.
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Access Rules</button>
                </div>

                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title"><i class="fas fa-cloud" style="color:#f38020;"></i> Cloudflare (Free Plan) Front-End DDoS &amp; WAF Guide</h3>
                    </div>
                    <p class="nh-fs-13 nh-c-sec nh-mb-12 nh-lh-15">
                        Before flood traffic ever reaches your Hostinger PHP workers, place Cloudflare Free in front of your domain:
                    </p>
                    <ul class="nh-fs-125 nh-c-sec" style="padding-left:18px; line-height:1.7; margin-bottom:0;">
                        <li><strong>Proxy &amp; Real Visitor IP:</strong> Set DNS record to <em>Proxied</em> (orange cloud), SSL/TLS to <em>Full (strict)</em>, and set <code>CLOUDFLARE_ENABLED=true</code> in <code>.env</code> so rate limits isolate individual visitors via <code>CF-Connecting-IP</code>.</li>
                        <li><strong>Free Plan Rate-Limiting Rule (1 rule included):</strong> Protect <code>POST</code> requests matching <code>(http.request.uri.path in {"/login" "/admin-login" "/register" "/register/recruiter" "/forgot-password" "/verify-otp" "/api/v1/auth/token"} and http.request.method eq "POST")</code> at <code>10 requests / 10 seconds</code> with action <em>Managed Challenge</em> or <em>Block</em>.</li>
                        <li><strong>Under Attack Mode:</strong> During an active botnet surge, enable <em>Security &rarr; Overview &rarr; I'm Under Attack Mode</em> in Cloudflare alongside <?= e(function_exists('siteBrandName') ? siteBrandName() : 'the platform') ?>'s <strong>Emergency Mode</strong> switch above.</li>
                        <li><strong>Emergency CLI Break-Glass:</strong> If misconfigured CAPTCHA/2FA/Emergency Mode ever locks out admins, run <code>php bin/admin_recovery.php --all</code> via Hostinger SSH.</li>
                    </ul>
                </div>
            </div>
            
            <!-- Tab: Anti-Bot CAPTCHA Protection -->
            <div class="tab-content-panel <?= $activeSecTab === 'recaptcha' ? 'active' : '' ?>" id="tab-recaptcha" style="display: <?= $activeSecTab === 'recaptcha' ? 'block' : 'none' ?>">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center">
                        <h3 class="dashboard-card-title">Real Anti-Bot CAPTCHA Verification</h3>
                        <?php if (CaptchaService::isLocalhostBypassActive()): ?>
                            <span class="badge" style="background:#92400e; color:#fff; padding:6px 14px; border-radius:20px; font-size:12px; font-weight:700;">
                                <i class="fas fa-laptop-code"></i> Localhost Bypass Active (Production Enforces Strict)
                            </span>
                        <?php elseif (CaptchaService::isEnabled() && CaptchaService::isConfigured()): ?>
                            <span class="badge" style="background:#047857; color:#fff; padding:6px 14px; border-radius:20px; font-size:12px; font-weight:700;">
                                <i class="fas fa-shield-check"></i> Active &amp; Server-Verified (<?= e(ucfirst(CaptchaService::getProvider())) ?>)
                            </span>
                        <?php elseif (CaptchaService::isEnabled()): ?>
                            <span class="badge" style="background:<?= CaptchaService::isProductionEnv() ? '#b91c1c' : '#92400e' ?>; color:#fff; padding:6px 14px; border-radius:20px; font-size:12px; font-weight:700;">
                                <i class="fas fa-exclamation-triangle"></i> <?= CaptchaService::isProductionEnv() ? 'Fail-Closed — Provider Keys Missing' : 'Inactive — Provider Keys Missing' ?>
                            </span>
                        <?php else: ?>
                            <span class="badge" style="background:#b91c1c; color:#fff; padding:6px 14px; border-radius:20px; font-size:12px; font-weight:700;">
                                <i class="fas fa-times-circle"></i> <?= CaptchaService::isProductionEnv() ? 'Disabled — Production Fails Closed' : 'Disabled Locally' ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <?php $captchaWarn = $topCaptchaWarn; ?>
                    <?php if ($captchaWarn): ?>
                    <?php $isCapCrit = ($captchaWarn['severity'] ?? '') === 'critical'; ?>
                    <div class="alert <?= $isCapCrit ? 'alert-danger' : 'alert-warning' ?>" style="background:<?= $isCapCrit ? '#fef2f2' : '#fff3cd' ?>; color:<?= $isCapCrit ? '#991b1b' : '#856404' ?>; border:1px solid <?= $isCapCrit ? '#fecaca' : '#ffeeba' ?>; border-radius:10px; padding:12px 16px; margin-bottom:18px; font-size:13px;" role="alert">
                        <i class="fas fa-exclamation-triangle" style="color:<?= $isCapCrit ? '#b91c1c' : '#92400e' ?>;"></i>
                        <strong><?= e($captchaWarn['title']) ?>:</strong> <?= e($captchaWarn['message']) ?>
                    </div>
                    <?php endif; ?>

                    <p class="nh-fs-13 nh-c-sec nh-mb-20 nh-lh-15">
                        Server-side fail-closed bot protection. Every submitted token is verified against the chosen provider endpoint with hostname validation and single-use replay protection. In production (<code>APP_ENV=production</code>), disabling CAPTCHA, missing provider keys, or leaving localhost bypass enabled results in fail-closed blocking across login, registration, admin login, and public forms until valid keys are active.
                    </p>
                    
                    <div class="form-group nh-mb-20">
                        <label for="sec_recaptcha_enabled" class="nh-fw-600 nh-mb-4 nh-d-block">Enable CAPTCHA Bot Challenge</label>
                        <select id="sec_recaptcha_enabled" name="recaptcha_enabled" class="nh-w-100">
                            <option value="1" <?= ($security['recaptcha_enabled'] ?? '1') == '1' ? 'selected' : '' ?>>Enabled / Yes (Required in Production &amp; Active Across All Forms)</option>
                            <option value="0" <?= ($security['recaptcha_enabled'] ?? '1') == '0' ? 'selected' : '' ?>>Disabled / No (Local Dev Only — Production Fails Closed Until Re-Enabled)</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Require visitors to pass the selected provider widget site-wide before login, registration, job apply, contact, comments, reviews, or support requests.</span>
                    </div>

                    <div class="form-group" style="margin-bottom:20px; padding:14px 16px; border-radius:10px; border:1px solid var(--border-color); background:var(--bg-body);">
                        <label for="sec_captcha_localhost_bypass" class="nh-fw-600 nh-mb-4 nh-d-block"><i class="fas fa-laptop-code nh-c-blue nh-mr-6"></i>Localhost Testing Mode (Bypass "I'm not a robot" on Localhost Only)</label>
                        <select id="sec_captcha_localhost_bypass" name="captcha_localhost_bypass" class="nh-w-100">
                            <option value="0" <?= ($security['captcha_localhost_bypass'] ?? '0') === '0' ? 'selected' : '' ?>>Disabled &mdash; Enforce CAPTCHA Strictly Everywhere (Use to test CAPTCHA on localhost too)</option>
                            <option value="1" <?= ($security['captcha_localhost_bypass'] ?? '0') === '1' ? 'selected' : '' ?>>Enabled &mdash; Bypass on Localhost (127.0.0.1 / localhost) Only, Ignored in Production</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">For local development &amp; QA convenience only. Live production servers strictly ignore this toggle and verify real tokens. Keep disabled in production.</span>
                    </div>

                    <?php $activeProvider = ($security['captcha_provider'] ?? 'recaptcha') === 'turnstile' ? 'turnstile' : 'recaptcha'; ?>
                    <?php
                    $meta = $captchaMeta ?? [];
                    $recapSrc = $meta['recaptcha_source'] ?? 'none';
                    $turnSrc  = $meta['turnstile_source'] ?? 'none';
                    $srcBadge = static function(string $src): string {
                        return match($src) {
                            'db'  => '<span style="background:#047857;color:#fff;font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:12px;">Admin DB Keys</span>',
                            'env' => '<span style="background:#1d4ed8;color:#fff;font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:12px;">.env Keys Active</span>',
                            default => '<span style="background:#b45309;color:#fff;font-size:10.5px;font-weight:700;padding:2px 8px;border-radius:12px;">Keys Not Set</span>',
                        };
                    };
                    ?>

                    <div class="form-group nh-mb-18">
                        <label for="captcha_provider_select" class="nh-fw-600 nh-mb-8 nh-d-block">One-Click Active CAPTCHA Provider (Updates Entire Site Instantly)</label>
                        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap:10px; margin-bottom:10px;">
                            <button type="button" id="card_provider_recaptcha" data-csp-click="selectCaptchaProvider" data-csp-arg0="recaptcha" style="text-align:left; padding:12px 14px; border-radius:10px; cursor:pointer; border:2px solid <?= $activeProvider === 'recaptcha' ? '#4285f4' : 'var(--border-color)' ?>; background:<?= $activeProvider === 'recaptcha' ? 'rgba(66,133,244,0.08)' : 'var(--bg-body)' ?>;">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-gap-6 nh-mb-4">
                                    <strong class="nh-fs-13 nh-c-text"><i class="fab fa-google" style="color:#4285f4;"></i> Google reCAPTCHA v2</strong>
                                    <?= $srcBadge($recapSrc) ?>
                                </div>
                                <div class="nh-fs-115 nh-c-muted">"I'm not a robot" Checkbox</div>
                            </button>
                            <button type="button" id="card_provider_turnstile" data-csp-click="selectCaptchaProvider" data-csp-arg0="turnstile" style="text-align:left; padding:12px 14px; border-radius:10px; cursor:pointer; border:2px solid <?= $activeProvider === 'turnstile' ? '#f38020' : 'var(--border-color)' ?>; background:<?= $activeProvider === 'turnstile' ? 'rgba(243,128,32,0.08)' : 'var(--bg-body)' ?>;">
                                <div class="nh-d-flex nh-jc-between nh-ai-center nh-gap-6 nh-mb-4">
                                    <strong class="nh-fs-13 nh-c-text"><i class="fas fa-cloud" style="color:#f38020;"></i> Cloudflare Turnstile</strong>
                                    <?= $srcBadge($turnSrc) ?>
                                </div>
                                <div class="nh-fs-115 nh-c-muted">Modern Privacy-First Widget</div>
                            </button>
                        </div>
                        <select name="captcha_provider" id="captcha_provider_select" class="nh-w-100" data-csp-change="toggleProviderFields" data-csp-arg0-type="value">
                            <option value="recaptcha" <?= $activeProvider === 'recaptcha' ? 'selected' : '' ?>>Google reCAPTCHA v2 Checkbox ("I'm not a robot")</option>
                            <option value="turnstile" <?= $activeProvider === 'turnstile' ? 'selected' : '' ?>>Cloudflare Turnstile (Managed / Checkbox)</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Paste keys below and save. Admin Panel keys override <code>.env</code> defaults and switch every form across the portal in one click.</span>
                    </div>

                    <!-- Google reCAPTCHA Section -->
                    <div id="recaptcha_fields" style="border:1px solid var(--border-color); border-radius:10px; padding:18px; margin-bottom:20px; background:var(--bg-body);">
                        <div class="nh-fw-700 nh-mb-12 nh-c-text nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-8">
                            <span><i class="fab fa-google" style="color:#4285f4;"></i> Google reCAPTCHA v2 Configuration</span>
                            <a href="https://www.google.com/recaptcha/admin/create" target="_blank" rel="noopener" class="nh-fs-115 nh-fw-600 nh-c-blue nh-td-under">Get reCAPTCHA v2 Keys &rarr;</a>
                        </div>
                        <div class="form-group nh-mb-16">
                            <label for="sec_recaptcha_site_key" class="nh-fw-600 nh-mb-4 nh-d-block">Site Key (Public)</label>
                            <input type="text" id="sec_recaptcha_site_key" name="recaptcha_site_key" value="<?= e($security['recaptcha_site_key'] ?? '') ?>" placeholder="<?= !empty($meta['recaptcha_env_site_key']) ? e('.env active: ' . $meta['recaptcha_env_site_key'] . ' (enter here to override)') : 'e.g. 6LeIxAcTAAAAAJcZVRqyHh71UMIEGNQ_MXjiZKhI' ?>" class="nh-w-100">
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Rendered on login and public forms. Leave blank to use <code>.env</code> if configured.</span>
                        </div>
                        <div class="form-group nh-mb-10">
                            <label for="sec_recaptcha_secret_key" class="nh-fw-600 nh-mb-4 nh-d-block">Secret Key (Server-Only, Encrypted in DB)</label>
                            <?php $maskedRecaptchaSecret = $meta['recaptcha_masked_secret'] ?? ''; ?>
                            <input type="password" id="sec_recaptcha_secret_key" name="recaptcha_secret_key" value="" placeholder="<?= !empty($maskedRecaptchaSecret) ? e($maskedRecaptchaSecret . ' (Active via ' . ($meta['recaptcha_secret_source'] === 'db' ? 'Admin DB' : '.env') . ' - leave blank to keep)') : 'Enter Google reCAPTCHA Secret Key' ?>" autocomplete="new-password" class="nh-w-100">
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Used strictly on server for <code>siteverify</code> calls. Never exposed to browser or git.</span>
                        </div>
                        <?php if (!empty($meta['recaptcha_has_db_keys'])): ?>
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-fs-12 nh-c-red nh-cur-pointer nh-mt-8">
                            <input type="checkbox" name="clear_recaptcha_keys" value="1"> Clear stored Admin DB reCAPTCHA keys (revert to <code>.env</code> or unset)
                        </label>
                        <?php endif; ?>
                    </div>

                    <!-- Cloudflare Turnstile Section -->
                    <div id="turnstile_fields" style="border:1px solid var(--border-color); border-radius:10px; padding:18px; margin-bottom:20px; background:var(--bg-body);">
                        <div class="nh-fw-700 nh-mb-12 nh-c-text nh-d-flex nh-ai-center nh-jc-between nh-flex-wrap nh-gap-8">
                            <span><i class="fas fa-cloud" style="color:#f38020;"></i> Cloudflare Turnstile Configuration</span>
                            <a href="https://dash.cloudflare.com/" target="_blank" rel="noopener" style="font-size:11.5px; font-weight:600; color:#c2410c; text-decoration:underline;">Get Turnstile Keys &rarr;</a>
                        </div>
                        <div class="form-group nh-mb-16">
                            <label for="sec_turnstile_site_key" class="nh-fw-600 nh-mb-4 nh-d-block">Site Key (Public)</label>
                            <input type="text" id="sec_turnstile_site_key" name="turnstile_site_key" value="<?= e($security['turnstile_site_key'] ?? '') ?>" placeholder="<?= !empty($meta['turnstile_env_site_key']) ? e('.env active: ' . $meta['turnstile_env_site_key'] . ' (enter here to override)') : 'e.g. 0x4AAAAAAABBBBBBBCCCCCDD' ?>" class="nh-w-100">
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Cloudflare Turnstile widget site key. Leave blank to use <code>.env</code> if configured.</span>
                        </div>
                        <div class="form-group nh-mb-10">
                            <label for="sec_turnstile_secret_key" class="nh-fw-600 nh-mb-4 nh-d-block">Secret Key (Server-Only, Encrypted in DB)</label>
                            <?php $maskedTurnstileSecret = $meta['turnstile_masked_secret'] ?? ''; ?>
                            <input type="password" id="sec_turnstile_secret_key" name="turnstile_secret_key" value="" placeholder="<?= !empty($maskedTurnstileSecret) ? e($maskedTurnstileSecret . ' (Active via ' . ($meta['turnstile_secret_source'] === 'db' ? 'Admin DB' : '.env') . ' - leave blank to keep)') : 'Enter Cloudflare Turnstile Secret Key' ?>" autocomplete="new-password" class="nh-w-100">
                            <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Used strictly on server for Cloudflare <code>siteverify</code> endpoint.</span>
                        </div>
                        <?php if (!empty($meta['turnstile_has_db_keys'])): ?>
                        <label class="nh-d-flex nh-ai-center nh-gap-8 nh-fs-12 nh-c-red nh-cur-pointer nh-mt-8">
                            <input type="checkbox" name="clear_turnstile_keys" value="1"> Clear stored Admin DB Turnstile keys (revert to <code>.env</code> or unset)
                        </label>
                        <?php endif; ?>
                    </div>

                    <div style="background:rgba(59,130,246,0.06); border:1px solid rgba(59,130,246,0.2); border-radius:10px; padding:12px 14px; margin-bottom:18px; font-size:12px; color:var(--text-secondary);">
                        <strong class="nh-d-block nh-c-text nh-mb-4"><i class="fas fa-sitemap nh-c-blue"></i> Synced Across Every Protected Form Automatically:</strong>
                        User/Seeker/Recruiter Login &bull; Admin Login &bull; Candidate Registration &bull; Recruiter Registration &bull; Forgot Password &bull; Contact Us &bull; Job Apply Modal &bull; Job Report Modal &bull; Support Ticket Modal &bull; Blog Comments &bull; Company Reviews &bull; Community Posts &amp; Replies.
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save CAPTCHA &amp; Security Settings</button>
                </div>
            </div>

            <!-- Tab: Shield & Live Scan -->
            <div class="tab-content-panel <?= $activeSecTab === 'scan' ? 'active' : '' ?>" id="tab-scan" style="display: <?= $activeSecTab === 'scan' ? 'block' : 'none' ?>">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title">SSL & Protocol Security</h3>
                    </div>
                    
                    <div class="form-group nh-mb-20">
                        <label for="sec_force_https" class="nh-fw-600 nh-mb-4 nh-d-block">Force Secure HTTPS Redirections</label>
                        <select id="sec_force_https" name="force_https" class="nh-w-100">
                            <option value="1" <?= ($security['force_https'] ?? '0') == '1' ? 'selected' : '' ?>>Enabled / Yes</option>
                            <option value="0" <?= ($security['force_https'] ?? '0') == '0' ? 'selected' : '' ?>>Disabled / No</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Automatically redirect non-secure <code>http://</code> traffic to <code>https://</code>.</span>
                    </div>

                    <div class="form-group nh-mb-20">
                        <label for="sec_csp_report_only" class="nh-fw-600 nh-mb-4 nh-d-block">Content-Security-Policy (CSP) Mode</label>
                        <select id="sec_csp_report_only" name="csp_report_only" class="nh-w-100">
                            <option value="0" <?= ($security['csp_report_only'] ?? '0') === '0' ? 'selected' : '' ?>>Enforcing Mode (Recommended &mdash; Block Unauthorized Scripts &amp; Frames)</option>
                            <option value="1" <?= ($security['csp_report_only'] ?? '0') === '1' ? 'selected' : '' ?>>Report-Only Rollout Mode (Log Violations to /csp-report Without Blocking)</option>
                        </select>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Use Report-Only mode first when auditing new third-party integrations before switching back to strict enforcement. Violations log to <code>writable/logs/csp_violations.log</code>.</span>
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Protocol Settings</button>
                </div>
            </div>
        </form>

        <!-- Live Scanner Panel & Logs (Only visible in Scan Tab) -->
        <div class="tab-content-panel <?= $activeSecTab === 'scan' ? 'active' : '' ?>" id="tab-scan-extra" style="display: <?= $activeSecTab === 'scan' ? 'block' : 'none' ?>; margin-top:20px">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header nh-d-flex nh-jc-between nh-ai-center">
                    <h3 class="dashboard-card-title">Real-time Vulnerability Scanner</h3>
                    <form action="<?= url('/admin/maintenance/security-fix') ?>" method="POST" class="nh-m-0" data-confirm="Do you want to automatically resolve fixable security vulnerabilities?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-accent btn-sm" <?= empty($issues) ? 'disabled' : '' ?>><i class="fas fa-magic"></i> Auto Resolve Issues</button>
                    </form>
                </div>
                
                <div class="nh-p-0">
                    <div tabindex="0" style="display:flex; flex-direction:column; gap:12px; margin-bottom:20px; max-height:280px; overflow-y:auto">
                        <?php if (empty($issues)): ?>
                            <div style="text-align:center; padding:30px 10px; border:1px solid var(--border-color); border-radius:12px; background:rgba(16,185,129,0.05); color:#047857; font-weight:600">
                                <i class="fas fa-check-circle" style="font-size:1.5rem; display:block; margin-bottom:8px"></i> No security threats or exposed files detected!
                            </div>
                        <?php else: ?>
                            <?php foreach ($issues as $issue): ?>
                                <div style="border:1px solid var(--border-color); border-radius:10px; padding:14px; background:var(--bg-body); border-left:4px solid <?= match($issue['severity']) { 'critical' => '#B91C1C', 'warning' => '#92400E', default => '#1D4ED8' } ?>;">
                                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-6">
                                        <strong class="nh-c-text"><?= e($issue['title']) ?></strong>
                                        <span style="font-size:10px; font-weight:700; text-transform:uppercase; color:<?= match($issue['severity']) { 'critical' => '#B91C1C', 'warning' => '#92400E', default => '#1D4ED8' } ?>"><?= e($issue['severity']) ?></span>
                                    </div>
                                    <p class="nh-fs-13 nh-c-sec nh-m-0 nh-lh-14"><?= e($issue['description']) ?></p>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Security Audit Logs -->
            <div class="dashboard-card">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Recent Security Events</h3>
                </div>
                
                <div class="table-responsive">
                    <table class="table nh-w-100 nh-fs-13">
                        <thead>
                            <tr>
                                <th scope="col">Event Type</th>
                                <th scope="col">Description</th>
                                <th scope="col">Timestamp</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($logs)): ?>
                                <tr>
                                    <td colspan="3" class="nh-ta-center nh-p-20 nh-c-muted">No recent security log entries found.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td><span class="badge" style="background:#5856d6; color:white; font-size:10px"><?= e($log['action']) ?></span></td>
                                        <td class="nh-c-sec"><?= e($log['description'] ?? '') ?></td>
                                        <td class="nh-c-muted"><?= e($log['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function toggleProviderFields(provider) {
    const recaptchaBox = document.getElementById('recaptcha_fields');
    const turnstileBox = document.getElementById('turnstile_fields');
    const cardRecap = document.getElementById('card_provider_recaptcha');
    const cardTurn = document.getElementById('card_provider_turnstile');

    const isTurnstile = (provider === 'turnstile');
    if (recaptchaBox) recaptchaBox.style.display = !isTurnstile ? 'block' : 'none';
    if (turnstileBox) turnstileBox.style.display = isTurnstile ? 'block' : 'none';
    if (cardRecap) {
        cardRecap.style.borderColor = !isTurnstile ? '#4285f4' : 'var(--border-color)';
        cardRecap.style.background = !isTurnstile ? 'rgba(66,133,244,0.08)' : 'var(--bg-body)';
    }
    if (cardTurn) {
        cardTurn.style.borderColor = isTurnstile ? '#f38020' : 'var(--border-color)';
        cardTurn.style.background = isTurnstile ? 'rgba(243,128,32,0.08)' : 'var(--bg-body)';
    }
}

function selectCaptchaProvider(provider) {
    const select = document.getElementById('captcha_provider_select');
    if (select) {
        select.value = provider;
        select.dispatchEvent(new Event('change'));
    }
    toggleProviderFields(provider);
}

function openSecurityTab(tabName) {
    const tabEl = document.querySelector(`.profile-tab[data-tab="${tabName}"]`);
    if (tabEl) {
        tabEl.click();
        tabEl.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
}

(function initSecurityShieldTabs() {
    const select = document.getElementById('captcha_provider_select');
    if (select) {
        toggleProviderFields(select.value);
    }

    const tabs = document.querySelectorAll('.profile-tab');
    const panels = document.querySelectorAll('.tab-content-panel');
    const scanExtra = document.getElementById('tab-scan-extra');

    function activateTab(tabEl) {
        if (!tabEl) return;
        tabs.forEach(t => {
            t.classList.remove('active');
            t.setAttribute('aria-selected', 'false');
        });
        panels.forEach(p => p.style.display = 'none');

        tabEl.classList.add('active');
        tabEl.setAttribute('aria-selected', 'true');
        const target = tabEl.dataset.tab;
        const targetPanel = document.getElementById(`tab-${target}`);
        if (targetPanel) targetPanel.style.display = 'block';

        // Show scanning panel only under scan tab
        if (scanExtra) {
            scanExtra.style.display = (target === 'scan') ? 'block' : 'none';
        }
    }

    tabs.forEach(tab => {
        if (tab.dataset.secBound === '1') return;
        tab.dataset.secBound = '1';
        tab.setAttribute('tabindex', '0');
        tab.setAttribute('role', 'tab');
        tab.addEventListener('click', function() {
            activateTab(this);
        });
        tab.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                activateTab(this);
            }
        });
    });
})();
if (window.NexHireActions) {
    window.NexHireActions.register({
        openSecurityTab: openSecurityTab,
        selectCaptchaProvider: selectCaptchaProvider,
        toggleProviderFields: toggleProviderFields
    });
}
</script>
