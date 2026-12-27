<?php
$h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
$defaultDbHost = (string)($existingEnv['DB_HOST'] ?? 'localhost');
$defaultDbPort = (string)($existingEnv['DB_PORT'] ?? '3306');
$defaultDbName = (string)($existingEnv['DB_NAME'] ?? '');
$defaultDbUser = (string)($existingEnv['DB_USER'] ?? '');
$defaultSiteUrl = (string)($existingEnv['APP_URL'] ?? $detectedUrl);
$defaultTz = (string)($existingEnv['APP_TIMEZONE'] ?? 'Asia/Kolkata');
$totpKey = (string)($totpSetupSecret ?? '');
$defaultSiteName = trim((string)($existingEnv['APP_NAME'] ?? '')) ?: 'Job Portal';
$issuerLabel = preg_replace('/[^A-Za-z0-9 _.-]/', '', $defaultSiteName) ?: 'JobPortal';
$otpAuthUri = $totpKey !== '' ? ('otpauth://totp/' . rawurlencode($issuerLabel . ':SuperAdmin') . '?secret=' . rawurlencode($totpKey) . '&issuer=' . rawurlencode($issuerLabel)) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Setup &amp; Migration Wizard</title>
    <style nonce="<?= $h($nonce) ?>">
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            background: #f1f5f9;
            color: #0f172a;
            line-height: 1.5;
            padding: 32px 16px;
        }
        .inst-wrap { max-width: 820px; margin: 0 auto; }
        .inst-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 16px;
            padding: 28px 32px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.06);
            margin-bottom: 20px;
        }
        .inst-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px; }
        .inst-title { margin: 0; font-size: 1.65rem; font-weight: 800; color: #0f172a; }
        .inst-badge { font-size: 12px; font-weight: 700; background: rgba(67, 56, 202, 0.1); color: #4338ca; padding: 5px 10px; border-radius: 999px; }
        .inst-sec { margin-top: 22px; padding-top: 20px; border-top: 1px solid #e2e8f0; }
        .inst-sec-title { margin: 0 0 12px 0; font-size: 1.05rem; font-weight: 700; color: #1e293b; }
        .inst-grid-2 { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 14px; }
        label { display: block; font-size: 12.5px; font-weight: 700; color: #334155; margin-bottom: 5px; }
        input[type="text"], input[type="email"], input[type="password"], input[type="url"], input[type="number"], select, textarea {
            width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px;
            font-size: 14px; color: #0f172a; background: #fff;
        }
        input:focus, select:focus, textarea:focus { outline: 2px solid rgba(79, 70, 229, 0.3); border-color: #4f46e5; }
        .inst-checks { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: 8px; }
        .inst-check-item {
            display: flex; justify-content: space-between; align-items: center; gap: 8px;
            padding: 8px 12px; border-radius: 8px; font-size: 12.5px;
            border: 1px solid #e2e8f0; background: #f8fafc;
        }
        .inst-ok { color: #047857; font-weight: 700; text-align: right; }
        .inst-warn { color: #92400e; font-weight: 700; text-align: right; }
        .inst-fail { color: #b91c1c; font-weight: 700; text-align: right; }
        .inst-btn {
            display: inline-flex; align-items: center; gap: 8px; border-radius: 9px;
            min-height: 44px; padding: 11px 20px; font-size: 14px; font-weight: 700; cursor: pointer; border: 1px solid transparent;
            text-decoration: none;
        }
        .inst-btn-primary { background: #4338ca; color: #fff; }
        .inst-btn-primary:hover { background: #3730a3; }
        .inst-btn-outline { background: #fff; color: #1e293b; border-color: #cbd5e1; }
        .inst-btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .inst-msg { padding: 12px 14px; border-radius: 8px; font-size: 13.5px; margin-top: 12px; display: none; }
        .inst-msg.ok { display: block; background: rgba(16, 185, 129, 0.1); border: 1px solid rgba(16, 185, 129, 0.35); color: #065f46; }
        .inst-msg.err { display: block; background: rgba(239, 68, 68, 0.08); border: 1px solid rgba(239, 68, 68, 0.35); color: #991b1b; }
        .inst-note { font-size: 12px; color: #475569; margin-top: 4px; }
        .inst-row-actions { margin-top: 12px; display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
        .inst-mt-10 { margin-top: 10px; }
        .inst-mt-14 { margin-top: 14px; }
        .inst-footer { margin-top: 22px; display: flex; justify-content: flex-end; }
        .inst-checkbox-row { display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 600; font-size: 13.5px; color: #1e293b; margin: 0; }
        .inst-box { margin-top: 12px; padding: 14px; border-radius: 10px; border: 1px solid #cbd5e1; background: #f8fafc; display: none; }
        .inst-box.active { display: block; }
        .inst-code { display: block; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 13px; background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; padding: 8px 10px; word-break: break-all; }
        .inst-env-panel { margin-top: 16px; padding: 16px; border-radius: 12px; border: 1px solid #f59e0b; background: #fffbeb; display: none; }
        .inst-env-panel.active { display: block; }
        .inst-env-textarea { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 12.5px; min-height: 210px; margin-top: 8px; }
    </style>
</head>
<body>
<main class="inst-wrap">
    <div class="inst-card">
        <div class="inst-head">
            <div>
                <h1 class="inst-title">Portal Web Installer</h1>
                <div class="inst-note">Self-locking Hostinger setup &amp; migration wizard — locks permanently on completion (HTTP 404).</div>
            </div>
            <span class="inst-badge">Pure PHP 8.x</span>
        </div>

        <h2 class="inst-sec-title">1. Server &amp; PHP Readiness</h2>
        <div class="inst-checks">
            <?php foreach ($reqs['checks'] as $chk):
                $cls = !$chk['ok'] ? 'inst-fail' : (!empty($chk['advisory']) ? 'inst-warn' : 'inst-ok');
                $statusTxt = !$chk['ok'] ? 'MISSING' : (!empty($chk['advisory']) ? 'WARN' : 'OK');
            ?>
            <div class="inst-check-item">
                <span><?= $h($chk['label']) ?></span>
                <span class="<?= $h($cls) ?>"><?= $h($statusTxt) ?> (<?= $h($chk['detail']) ?>)</span>
            </div>
            <?php endforeach; ?>
        </div>

        <form id="installerForm" enctype="multipart/form-data">
            <input type="hidden" name="_installer_csrf" value="<?= $h($csrfToken) ?>">

            <div class="inst-sec">
                <h2 class="inst-sec-title">2. Site, HTTPS URL &amp; Timezone</h2>
                <div class="inst-grid-2">
                    <div>
                        <label for="instSiteName">Portal Name</label>
                        <input id="instSiteName" type="text" name="site_name" placeholder="My Job Portal" value="<?= $h($defaultSiteName) ?>" required>
                    </div>
                    <div>
                        <label for="instAppUrl">Live Site URL (HTTPS in Production)</label>
                        <input id="instAppUrl" type="url" name="app_url" value="<?= $h($defaultSiteUrl) ?>" placeholder="https://yourdomain.com" required>
                    </div>
                    <div>
                        <label for="instAppEnv">Environment Mode</label>
                        <select id="instAppEnv" name="app_env">
                            <option value="production" selected>Production (Hostinger Live - HTTPS Required)</option>
                            <option value="local">Local Development</option>
                        </select>
                    </div>
                    <div>
                        <label for="instTimezone">Default Platform Timezone</label>
                        <select id="instTimezone" name="site_timezone" required>
                            <?php foreach (($timezones ?? ['Asia/Kolkata', 'UTC']) as $tz): ?>
                            <option value="<?= $h($tz) ?>" <?= $tz === $defaultTz ? 'selected' : '' ?>><?= $h($tz) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <div class="inst-sec">
                <h2 class="inst-sec-title">3. MySQL / MariaDB Connection</h2>
                <div class="inst-grid-2">
                    <div>
                        <label for="instDbHost">Database Host</label>
                        <input id="instDbHost" type="text" name="db_host" value="<?= $h($defaultDbHost) ?>" required>
                    </div>
                    <div>
                        <label for="instDbPort">Port</label>
                        <input id="instDbPort" type="number" name="db_port" value="<?= $h($defaultDbPort) ?>" required>
                    </div>
                    <div>
                        <label for="instDbName">Database Name</label>
                        <input id="instDbName" type="text" name="db_name" value="<?= $h($defaultDbName) ?>" placeholder="uXXXX_nexhire_db" required>
                    </div>
                    <div>
                        <label for="instDbUser">Database User</label>
                        <input id="instDbUser" type="text" name="db_user" value="<?= $h($defaultDbUser) ?>" placeholder="uXXXX_app" required>
                    </div>
                    <div>
                        <label for="instDbPass">Database Password</label>
                        <input id="instDbPass" type="password" name="db_pass" autocomplete="new-password" placeholder="Strong MySQL password">
                    </div>
                </div>
                <div class="inst-row-actions">
                    <button type="button" id="testDbBtn" class="inst-btn inst-btn-outline">Test Database Connection</button>
                    <span class="inst-note">Creates all canonical tables on empty databases and runs pending migrations automatically.</span>
                </div>
                <div id="dbTestMsg" class="inst-msg"></div>
            </div>

            <div class="inst-sec">
                <h2 class="inst-sec-title">4. Mail (SMTP) Settings &amp; Test Email</h2>
                <div class="inst-mt-10">
                    <label class="inst-checkbox-row" for="instSmtpEnabled">
                        <input id="instSmtpEnabled" type="checkbox" name="smtp_enabled" value="1">
                        <span>Enable Authenticated SMTP Email Delivery</span>
                    </label>
                </div>
                <div class="inst-grid-2 inst-mt-10">
                    <div>
                        <label for="instSmtpHost">SMTP Host</label>
                        <input id="instSmtpHost" type="text" name="smtp_host" placeholder="smtp.hostinger.com">
                    </div>
                    <div>
                        <label for="instSmtpPort">SMTP Port</label>
                        <input id="instSmtpPort" type="number" name="smtp_port" value="587" min="1" max="65535">
                    </div>
                    <div>
                        <label for="instSmtpEnc">Encryption</label>
                        <select id="instSmtpEnc" name="smtp_encryption">
                            <option value="tls" selected>TLS (Port 587)</option>
                            <option value="ssl">SSL (Port 465)</option>
                            <option value="none">None</option>
                        </select>
                    </div>
                    <div>
                        <label for="instSmtpUser">SMTP Username</label>
                        <input id="instSmtpUser" type="text" name="smtp_username" placeholder="noreply@yourdomain.com">
                    </div>
                    <div>
                        <label for="instSmtpPass">SMTP Password</label>
                        <input id="instSmtpPass" type="password" name="smtp_password" autocomplete="new-password" placeholder="SMTP password or app password">
                    </div>
                    <div>
                        <label for="instFromEmail">From Email Address</label>
                        <input id="instFromEmail" type="email" name="from_email" placeholder="noreply@yourdomain.com">
                    </div>
                    <div>
                        <label for="instFromName">From Display Name</label>
                        <input id="instFromName" type="text" name="from_name" placeholder="Portal Support">
                    </div>
                    <div>
                        <label for="instTestEmailTo">Test Recipient Email</label>
                        <input id="instTestEmailTo" type="email" name="test_email_to" placeholder="you@yourdomain.com">
                    </div>
                </div>
                <div class="inst-row-actions">
                    <button type="button" id="testEmailBtn" class="inst-btn inst-btn-outline">Send Test Email</button>
                    <label class="inst-checkbox-row" for="instSendTestOnSetup">
                        <input id="instSendTestOnSetup" type="checkbox" name="send_test_email" value="1">
                        <span>Also verify test email when finishing installation</span>
                    </label>
                </div>
                <div id="emailTestMsg" class="inst-msg"></div>
            </div>

            <div class="inst-sec">
                <h2 class="inst-sec-title">5. Optional Site Package / Backup Import (Migrating From Another Server)</h2>
                <div class="inst-grid-2">
                    <div>
                        <label for="instBackupFile">Upload Site Package / Backup Archive (.zip or .zip.enc)</label>
                        <input id="instBackupFile" type="file" name="backup_archive" accept=".zip,.zip.enc">
                    </div>
                    <div>
                        <label for="instSourceUrl">Old Site URL in Backup (Auto-detected from manifest if blank)</label>
                        <input id="instSourceUrl" type="url" name="source_url" placeholder="https://oldsite.example.com">
                    </div>
                </div>
                <div class="inst-grid-2 inst-mt-10">
                    <div>
                        <label for="instBackupPassphrase">Backup Encryption Passphrase (NXHBKP2 Site Package)</label>
                        <input id="instBackupPassphrase" type="password" name="backup_passphrase" autocomplete="off" placeholder="Passphrase set when exporting Site Package">
                    </div>
                    <div>
                        <label for="instAppKey">Original APP_KEY (Only for legacy NXHBKP1 .zip.enc archives)</label>
                        <input id="instAppKey" type="text" name="existing_app_key" placeholder="Leave blank for fresh installs to generate random 64-char keys">
                    </div>
                </div>
            </div>

            <div class="inst-sec">
                <h2 class="inst-sec-title">6. Create Initial Super Administrator (Strong Password + Optional 2FA)</h2>
                <div class="inst-grid-2">
                    <div>
                        <label for="instAdminName">Full Name</label>
                        <input id="instAdminName" type="text" name="admin_name" placeholder="Site Owner" required>
                    </div>
                    <div>
                        <label for="instAdminEmail">Admin Email</label>
                        <input id="instAdminEmail" type="email" name="admin_email" placeholder="owner@yourdomain.com" required>
                    </div>
                    <div>
                        <label for="instAdminPass">Strong Password (10+ chars, upper/lower/number)</label>
                        <input id="instAdminPass" type="password" name="admin_password" autocomplete="new-password" minlength="10" required>
                    </div>
                    <div>
                        <label for="instAdminPassConfirm">Confirm Password</label>
                        <input id="instAdminPassConfirm" type="password" name="admin_password_confirm" autocomplete="new-password" minlength="10" required>
                    </div>
                </div>

                <?php if ($totpKey !== ''): ?>
                <div class="inst-mt-14">
                    <label class="inst-checkbox-row" for="instEnable2fa">
                        <input id="instEnable2fa" type="checkbox" name="enable_2fa" value="1">
                        <span>Configure Optional Authenticator App TOTP 2FA Now</span>
                    </label>
                    <div id="inst2faBox" class="inst-box">
                        <div class="inst-grid-2">
                            <div>
                                <label for="instTotpSecret">Manual TOTP Secret Key (Enter into Authenticator app)</label>
                                <code id="instTotpSecret" class="inst-code"><?= $h($totpKey) ?></code>
                                <div class="inst-note">Setup URI: <code><?= $h($otpAuthUri) ?></code></div>
                            </div>
                            <div>
                                <label for="instTotpCode">6-Digit Verification Code</label>
                                <input id="instTotpCode" type="text" name="totp_code" maxlength="6" inputmode="numeric" placeholder="000000" autocomplete="one-time-code">
                                <div class="inst-note">Enter the live 6-digit code shown in your Authenticator app to activate 2FA immediately.</div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <div id="installResultMsg" class="inst-msg"></div>

            <div id="manualEnvPanel" class="inst-env-panel">
                <strong>Manual .env Save Required (Folder Not Writable)</strong>
                <p class="inst-note">
                    Your server root prevented writing <code>.env</code> automatically. Copy the generated configuration below (including <code>APP_KEY</code> and <code>JWT_SECRET</code>) and save it as <code>.env</code> (`0600`) in your project root before signing in.
                </p>
                <label for="manualEnvTextarea">Generated .env Contents</label>
                <textarea id="manualEnvTextarea" class="inst-env-textarea" readonly></textarea>
                <div class="inst-row-actions">
                    <button type="button" id="copyEnvBtn" class="inst-btn inst-btn-outline">Copy .env Content</button>
                    <a id="proceedLoginLink" href="/admin-login" class="inst-btn inst-btn-primary">Continue to Admin Login</a>
                </div>
            </div>

            <div class="inst-footer">
                <button type="submit" id="runInstallBtn" class="inst-btn inst-btn-primary" <?= !$reqs['passed'] ? 'disabled' : '' ?>>
                    Complete Installation &amp; Lock Wizard
                </button>
            </div>
        </form>
    </div>
</main>

<script nonce="<?= $h($nonce) ?>">
(function() {
    const form = document.getElementById('installerForm');
    const testBtn = document.getElementById('testDbBtn');
    const testEmailBtn = document.getElementById('testEmailBtn');
    const dbMsg = document.getElementById('dbTestMsg');
    const emailMsg = document.getElementById('emailTestMsg');
    const resMsg = document.getElementById('installResultMsg');
    const submitBtn = document.getElementById('runInstallBtn');
    const enable2fa = document.getElementById('instEnable2fa');
    const box2fa = document.getElementById('inst2faBox');
    const manualPanel = document.getElementById('manualEnvPanel');
    const manualText = document.getElementById('manualEnvTextarea');
    const copyEnvBtn = document.getElementById('copyEnvBtn');
    const proceedLink = document.getElementById('proceedLoginLink');

    function showMsg(el, ok, text) {
        if (!el) return;
        el.className = 'inst-msg ' + (ok ? 'ok' : 'err');
        el.textContent = text;
    }

    if (enable2fa && box2fa) {
        enable2fa.addEventListener('change', function() {
            box2fa.classList.toggle('active', !!enable2fa.checked);
        });
    }

    if (copyEnvBtn && manualText) {
        copyEnvBtn.addEventListener('click', function() {
            manualText.select();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(manualText.value).catch(function() {
                    document.execCommand('copy');
                });
            } else {
                document.execCommand('copy');
            }
            copyEnvBtn.textContent = 'Copied!';
        });
    }

    if (testBtn && form) {
        testBtn.addEventListener('click', async function() {
            testBtn.disabled = true;
            showMsg(dbMsg, true, 'Testing MySQL connection...');
            try {
                const resp = await fetch('/install/test-db', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form)
                });
                const data = await resp.json();
                showMsg(dbMsg, !!data.success, data.success ? data.message : (data.error || 'Connection failed'));
            } catch (e) {
                showMsg(dbMsg, false, 'Request error: ' + e.message);
            } finally {
                testBtn.disabled = false;
            }
        });
    }

    if (testEmailBtn && form) {
        testEmailBtn.addEventListener('click', async function() {
            testEmailBtn.disabled = true;
            showMsg(emailMsg, true, 'Sending test email via configured SMTP...');
            try {
                const resp = await fetch('/install/test-email', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form)
                });
                const data = await resp.json();
                showMsg(emailMsg, !!data.success, data.success ? data.message : (data.error || 'Test email failed'));
            } catch (e) {
                showMsg(emailMsg, false, 'Request error: ' + e.message);
            } finally {
                testEmailBtn.disabled = false;
            }
        });
    }

    if (form) {
        form.addEventListener('submit', async function(e) {
            e.preventDefault();
            if (submitBtn) submitBtn.disabled = true;
            showMsg(resMsg, true, 'Installing database, configuring environment, creating Super Admin, and locking setup...');
            try {
                const resp = await fetch('/install/setup', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new FormData(form)
                });
                const data = await resp.json();
                if (data.success) {
                    if (data.env_manual_required && manualPanel && manualText) {
                        showMsg(resMsg, true, data.message + ' Copy the generated .env values below before signing in.');
                        manualText.value = data.env_manual_content || '';
                        manualPanel.classList.add('active');
                        if (proceedLink) {
                            proceedLink.setAttribute('href', data.login_url || '/admin-login');
                        }
                    } else {
                        showMsg(resMsg, true, data.message + ' Redirecting to admin login...');
                        setTimeout(function() {
                            window.location.href = data.login_url || '/admin-login';
                        }, 1200);
                    }
                } else {
                    showMsg(resMsg, false, data.error || 'Installation failed.');
                    if (submitBtn) submitBtn.disabled = false;
                }
            } catch (err) {
                showMsg(resMsg, false, 'Installation failed: ' + err.message);
                if (submitBtn) submitBtn.disabled = false;
            }
        });
    }
})();
</script>
</body>
</html>
