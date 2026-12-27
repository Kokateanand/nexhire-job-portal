/* NexHire Admin Customization & Settings Sync (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_CUSTOMIZATION_CFG__ || {};
    function getLiveCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const inp = document.querySelector('input[name="_csrf_token"], input[name="' + (CFG.csrfName || '_csrf_token') + '"]');
        if (inp && inp.value) return inp.value;
        return CFG.csrfToken || '';
    }
    function escHtml(v) {
        return String(v == null ? '' : v)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }
    (function () {
function scrollCustTabs(delta) {
    const el = document.getElementById('custTabsNav');
    if (el) el.scrollBy({ left: delta, behavior: 'smooth' });
}

// Tab Switching Controller
function switchTab(tabId) {
    document.querySelectorAll('.cust-panel').forEach(p => p.style.display = 'none');
    document.querySelectorAll('.cust-horizontal-btn').forEach(b => b.classList.remove('active'));

    const targetPanel = document.getElementById('panel_' + tabId);
    const targetBtn = document.getElementById('tabBtn_' + tabId);
    if (targetPanel) targetPanel.style.display = 'block';
    if (targetBtn) targetBtn.classList.add('active');

    const formInput = document.getElementById('formActiveTab');
    if (formInput) formInput.value = tabId;

    const saveBar = document.getElementById('custSaveBar');
    if (saveBar) {
        saveBar.style.display = (tabId === 'security' || tabId === 'settings_sync') ? 'none' : 'flex';
    }

    // Scroll active button into view
    if (targetBtn) {
        targetBtn.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
    }

    // Upgrade all select elements in the newly visible tab to modern dropdowns
    if (typeof upgradeAllSelects === 'function') {
        setTimeout(upgradeAllSelects, 20);
    }
}

// Send Test Email AJAX
async function sendTestEmail() {
    const btn = document.getElementById('btnTestEmail');
    const status = document.getElementById('testEmailStatus');
    const emailInput = document.getElementById('testEmailRecipient');
    const targetEmail = emailInput ? emailInput.value.trim() : '';
    btn.disabled = true;
    status.innerHTML = '<span style="color:#3b82f6;"><i class="fas fa-spinner fa-spin"></i> Dispatching test email...</span>';

    try {
        const panel = document.getElementById('panel_gateways');
        const payload = {
            [CFG.csrfName || 'csrf_token']: getLiveCsrf(),
            'test_email': targetEmail
        };
        if (panel) {
            ['mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'from_email'].forEach(field => {
                const el = panel.querySelector(`[name="${field}"]`);
                if (el && el.value !== '') {
                    payload[field] = el.value;
                }
            });
        }
        const bodyParams = new URLSearchParams(payload);
        const res = await fetch((CFG.urls && CFG.urls.testEmail) || '/admin/customization/test-email', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: bodyParams
        });
        const data = await res.json();
        if (data.success) {
            status.innerHTML = '<span style="color:#10b981;"><i class="fas fa-check-circle"></i> ' + escHtml(data.message || 'Email dispatched successfully!') + '</span>';
        } else {
            status.innerHTML = '<span style="color:#ef4444;"><i class="fas fa-times-circle"></i> ' + escHtml(data.error || 'Failed to dispatch email') + '</span>';
        }
    } catch (e) {
        status.innerHTML = '<span style="color:#ef4444;"><i class="fas fa-times-circle"></i> Connection error: ' + escHtml(e.message) + '</span>';
    } finally {
        btn.disabled = false;
    }
}

// Send Test SMS AJAX
async function sendTestSms() {
    const btn = document.getElementById('btnTestSms');
    const status = document.getElementById('testSmsStatus');
    const phoneInput = document.getElementById('testSmsRecipient');
    const targetPhone = phoneInput ? phoneInput.value.trim() : '';
    btn.disabled = true;
    status.innerHTML = '<span style="color:#3b82f6;"><i class="fas fa-spinner fa-spin"></i> Dispatching test SMS...</span>';

    try {
        const bodyParams = new URLSearchParams({
            [CFG.csrfName || 'csrf_token']: getLiveCsrf(),
            'test_phone': targetPhone
        });
        const res = await fetch((CFG.urls && CFG.urls.testSms) || '/admin/customization/test-sms', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: bodyParams
        });
        const data = await res.json();
        if (data.success) {
            status.innerHTML = '<span style="color:#10b981;"><i class="fas fa-check-circle"></i> ' + escHtml(data.message || 'SMS dispatched successfully!') + '</span>';
        } else {
            status.innerHTML = '<span style="color:#ef4444;"><i class="fas fa-times-circle"></i> ' + escHtml(data.error || 'Failed to dispatch SMS') + '</span>';
        }
    } catch (e) {
        status.innerHTML = '<span style="color:#ef4444;"><i class="fas fa-times-circle"></i> Connection error: ' + escHtml(e.message) + '</span>';
    } finally {
        btn.disabled = false;
    }
}

// Send Admin Password OTP AJAX
async function sendAdminPasswordOtp() {
    const btn = document.getElementById('btnSendAdminOtp');
    const countdown = document.getElementById('adminOtpCountdown');
    const msg = document.getElementById('adminOtpMessage');
    const channelInput = document.querySelector('input[name="otp_channel"]:checked');
    const channel = channelInput ? channelInput.value : 'email';

    btn.disabled = true;
    msg.style.display = 'block';
    msg.style.background = 'rgba(59, 130, 246, 0.1)';
    msg.style.color = '#2563eb';
    msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating and sending OTP code...';

    try {
        const res = await fetch((CFG.urls && CFG.urls.sendOtp) || '/admin/password/send-otp', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: encodeURIComponent(CFG.csrfName || 'csrf_token') + '=' + encodeURIComponent(getLiveCsrf()) + '&channel=' + encodeURIComponent(channel)
        });
        const data = await res.json();
        if (data.success) {
            msg.style.background = 'rgba(16, 185, 129, 0.1)';
            msg.style.color = '#059669';
            let devInfo = data.dev_otp ? ' [DEV SIMULATION CODE: <strong>' + escHtml(data.dev_otp) + '</strong>]' : '';
            msg.innerHTML = '<i class="fas fa-check-circle"></i> ' + escHtml(data.message || 'OTP sent successfully!') + devInfo;

            // Start 60-second cooldown
            let left = 60;
            countdown.textContent = `(Resend in ${left}s)`;
            const cd = setInterval(() => {
                left--;
                if (left <= 0) {
                    clearInterval(cd);
                    countdown.textContent = '';
                    btn.disabled = false;
                } else {
                    countdown.textContent = `(Resend in ${left}s)`;
                }
            }, 1000);
        } else {
            msg.style.background = 'rgba(239, 68, 68, 0.1)';
            msg.style.color = '#dc2626';
            msg.innerHTML = '<i class="fas fa-exclamation-triangle"></i> ' + escHtml(data.error || 'Failed to dispatch OTP.');
            btn.disabled = false;
        }
    } catch (e) {
        msg.style.background = 'rgba(239, 68, 68, 0.1)';
        msg.style.color = '#dc2626';
        msg.innerHTML = '<i class="fas fa-times-circle"></i> Network error: ' + escHtml(e.message);
        btn.disabled = false;
    }
}

// Submit Admin Password Change with Mandatory OTP
function showAdminPwdStatus(text, isSuccess) {
    const msg = document.getElementById('adminOtpMessage');
    if (msg) {
        msg.style.display = 'block';
        msg.style.background = isSuccess ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)';
        msg.style.color = isSuccess ? '#059669' : '#dc2626';
        msg.textContent = text;
    }
    if (typeof window.showToast === 'function') {
        window.showToast(text, isSuccess ? 'success' : 'error');
    }
}

async function submitAdminPasswordChange(e) {
    e.preventDefault();
    const btn = document.getElementById('btnUpdatePassword');
    const newPwd = document.getElementById('admin_new_pwd').value;
    const confPwd = document.getElementById('admin_conf_pwd').value;
    const otp = document.getElementById('admin_otp_code').value.trim();

    if (newPwd !== confPwd) {
        showAdminPwdStatus('New password and confirmation password do not match.', false);
        return;
    }
    if (!otp || otp.length !== 6) {
        showAdminPwdStatus('Please enter the mandatory 6-digit OTP verification code.', false);
        document.getElementById('admin_otp_code').focus();
        return;
    }

    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Verifying OTP & Updating Password...';

    const formData = new FormData(document.getElementById('adminPasswordChangeForm'));
    const liveCsrf = getLiveCsrf();
    if (liveCsrf) {
        formData.set(CFG.csrfName || '_csrf_token', liveCsrf);
    }

    try {
        const res = await fetch((CFG.urls && CFG.urls.changePwd) || '/admin/password/change', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': liveCsrf
            },
            body: formData
        });
        const data = await res.json();
        if (data.success) {
            showAdminPwdStatus(data.message || 'Password changed successfully! Redirecting to login...', true);
            window.location.href = data.redirect || (CFG.urls && CFG.urls.adminLogin) || '/admin-login';
        } else {
            showAdminPwdStatus('Error: ' + (data.error || 'Failed to update password'), false);
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-shield-alt"></i> Update Password';
        }
    } catch (err) {
        showAdminPwdStatus('Network request error: ' + err.message, false);
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-shield-alt"></i> Update Password';
    }
}

// Color picker hex sync
document.getElementById('theme_primary_color')?.addEventListener('input', function() {
    const hexInput = document.getElementById('primary_hex');
    if (hexInput) hexInput.value = this.value;
});
document.getElementById('theme_accent_color')?.addEventListener('input', function() {
    const hexInput = document.getElementById('accent_hex');
    if (hexInput) hexInput.value = this.value;
});

// Copy Sitemap URL to clipboard
function copySitemapUrl() {
    const input = document.getElementById('sitemapLiveUrlInput');
    const btn = document.getElementById('btnCopySitemap');
    input.select();
    input.setSelectionRange(0, 99999);
    navigator.clipboard.writeText(input.value).then(() => {
        btn.innerHTML = '<i class="fas fa-check" style="color:#10b981;"></i> Copied!';
        setTimeout(() => {
            btn.innerHTML = '<i class="fas fa-copy"></i> Copy Link';
        }, 2000);
    });
}

// Rotate VAPID Web Push Keys safely outside nested form
function rotateVapidKeys() {
    const msg = 'Rotate EC P-256 VAPID Web Push keys? Existing browser push subscriptions will need to re-subscribe.';
    const submitRotation = function () {
        const f = document.createElement('form');
        f.method = 'POST';
        f.action = (CFG.urls && CFG.urls.generateVapid) || '/admin/push/generate-vapid';
        const inp = document.createElement('input');
        inp.type = 'hidden';
        inp.name = CFG.csrfName || 'csrf_token';
        inp.value = getLiveCsrf();
        f.appendChild(inp);
        document.body.appendChild(f);
        f.submit();
    };
    if (typeof window.confirmModal === 'function') {
        window.confirmModal({
            title: 'Rotate VAPID Keys',
            message: msg,
            confirmText: 'Rotate Keys',
            type: 'warning'
        }).then(function (ok) {
            if (ok) submitRotation();
        });
    }
}

// Rebuild & Regenerate XML Sitemap AJAX
async function rebuildSitemap() {
    const btn = document.getElementById('btnRebuildSitemap');
    const spinner = document.getElementById('sitemapSpinner');
    const msg = document.getElementById('sitemapStatusMessage');

    btn.disabled = true;
    spinner.className = 'fas fa-sync-alt fa-spin';
    msg.style.display = 'block';
    msg.style.color = '#4f46e5';
    msg.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Crawling and rebuilding XML Sitemap...';

    try {
        const smSelect = document.getElementById('custSitemapModeSelect');
        const smMode = smSelect ? smSelect.value : 'master';
        const res = await fetch((CFG.urls && CFG.urls.sitemapGen) || '/admin/sitemap/generate', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: encodeURIComponent(CFG.csrfName || 'csrf_token') + '=' + encodeURIComponent(getLiveCsrf()) + '&sitemap_mode=' + encodeURIComponent(smMode)
        });
        const data = await res.json();
        if (data.success) {
            msg.style.color = '#059669';
            msg.innerHTML = '<i class="fas fa-check-circle"></i> ' + escHtml(data.message || 'XML Sitemap rebuilt successfully!');
        } else {
            msg.style.color = '#dc2626';
            msg.innerHTML = '<i class="fas fa-times-circle"></i> ' + escHtml(data.error || 'Failed to rebuild sitemap.');
        }
    } catch (e) {
        msg.style.color = '#dc2626';
        msg.innerHTML = '<i class="fas fa-times-circle"></i> Network request error: ' + escHtml(e.message);
    } finally {
        btn.disabled = false;
        spinner.className = 'fas fa-sync-alt';
    }
}

// Auto-sync display symbol & locale when Admin enters/selects an ISO currency preset
(function initCurrencyAutoSync() {
    const codeInput = document.getElementById('custCurrencyCode');
    const symInput  = document.getElementById('custCurrencySymbol');
    const locSelect = document.getElementById('custCurrencyLocale');
    if (!codeInput || !symInput || !locSelect) return;

    const presets = CFG.presets || {};
    codeInput.addEventListener('change', function() {
        const code = String(this.value || '').trim().toUpperCase();
        this.value = code;
        if (presets[code]) {
            symInput.value = presets[code].symbol;
            if ([...locSelect.options].some(o => o.value === presets[code].locale)) {
                locSelect.value = presets[code].locale;
            }
        }
    });
})();

// Sync PWA Theme/Background color pickers with hex text inputs & live Push preview
(function initPwaCustomizationControls() {
    const syncColorPair = function(pickerId, textId) {
        const picker = document.getElementById(pickerId);
        const input = document.getElementById(textId);
        if (!picker || !input) return;
        picker.addEventListener('input', function() {
            input.value = picker.value;
        });
        input.addEventListener('input', function() {
            const v = input.value.trim();
            if (/^#[0-9a-f]{6}$/i.test(v)) {
                picker.value = v;
            }
        });
    };
    syncColorPair('pwaThemeColorPicker', 'pwaThemeColorInput');
    syncColorPair('pwaBgColorPicker', 'pwaBgColorInput');

    const titleInput = document.getElementById('webPushWelcomeTitleInput');
    const bodyInput = document.getElementById('webPushWelcomeBodyInput');
    const prevTitle = document.getElementById('pushWelcomePreviewTitle');
    const prevBody = document.getElementById('pushWelcomePreviewBody');
    const siteNameVal = String(CFG.siteNameVal || 'Job Portal');
    const sampleUserName = String(CFG.sampleUserName || 'Job Seeker');

    const expandTokens = function(raw) {
        return String(raw || '')
            .replace(/\{\{?(?:site_name|site name)\}\}?/gi, siteNameVal)
            .replace(/\{\{?(?:user_name|user name|name)\}\}?/gi, sampleUserName);
    };

    const renderPushPreview = function() {
        if (!prevTitle || !prevBody) return;
        const rawT = titleInput && titleInput.value.trim() ? titleInput.value.trim() : (siteNameVal + ' Push Alerts Active');
        const rawB = bodyInput && bodyInput.value.trim() ? bodyInput.value.trim() : ('Your browser is now receiving real-time job alerts, messages & interview updates from ' + siteNameVal + '.');
        prevTitle.textContent = expandTokens(rawT);
        prevBody.textContent = expandTokens(rawB);
    };

    if (titleInput) titleInput.addEventListener('input', renderPushPreview);
    if (bodyInput) bodyInput.addEventListener('input', renderPushPreview);
    renderPushPreview();
})();

// Send Test Welcome Push using current form draft (or saved defaults)
async function sendTestWelcomePush() {
    const btn = document.getElementById('btnSendTestPush');
    const statusEl = document.getElementById('testPushStatusMsg');
    const titleInput = document.getElementById('webPushWelcomeTitleInput');
    const bodyInput = document.getElementById('webPushWelcomeBodyInput');
    if (!btn || !statusEl) return;

    btn.disabled = true;
    statusEl.style.display = 'block';
    statusEl.style.color = '#4f46e5';
    statusEl.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Dispatching test push...';

    try {
        const res = await fetch((CFG.urls && CFG.urls.pushTest) || '/api/push/test', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getLiveCsrf(),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                title: titleInput ? titleInput.value.trim() : '',
                body: bodyInput ? bodyInput.value.trim() : ''
            })
        });
        const data = await res.json();
        if (data && data.success) {
            const noSubs = typeof data.sent === 'number' && data.sent === 0;
            statusEl.style.color = noSubs ? '#b45309' : '#059669';
            statusEl.innerHTML = (noSubs ? '<i class="fas fa-info-circle"></i> ' : '<i class="fas fa-check-circle"></i> ') + escHtml(data.message || 'Test push processed.');
        } else {
            statusEl.style.color = '#dc2626';
            statusEl.innerHTML = '<i class="fas fa-exclamation-circle"></i> ' + escHtml((data && (data.message || data.error)) || 'No active push subscription found on your account.');
        }
    } catch (e) {
        statusEl.style.color = '#dc2626';
        statusEl.innerHTML = '<i class="fas fa-times-circle"></i> Request failed: ' + escHtml(e.message);
    } finally {
        btn.disabled = false;
    }
}

function syncThemeColor(targetId, val) {
    const el = document.getElementById(targetId);
    if (el) el.value = val;
}

document.addEventListener('change', function(evt) {
    const t = evt.target;
    if (!t || !t.matches('input[type="checkbox"][data-sync-toggle]')) return;
    const grp = t.getAttribute('data-sync-toggle');
    if (!grp) return;
    document.querySelectorAll('input[type="checkbox"][data-sync-toggle="' + grp + '"]').forEach(function(peer) {
        if (peer !== t) peer.checked = t.checked;
    });
});

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        scrollCustTabs: scrollCustTabs,
        switchTab: switchTab,
        copySitemapUrl: copySitemapUrl,
        rebuildSitemap: rebuildSitemap,
        syncThemeColor: syncThemeColor,
        rotateVapidKeys: rotateVapidKeys,
        sendTestWelcomePush: sendTestWelcomePush,
        sendTestEmail: sendTestEmail,
        sendTestSms: sendTestSms,
        submitAdminPasswordChange: submitAdminPasswordChange,
        sendAdminPasswordOtp: sendAdminPasswordOtp
    });
}
    })();
    (function () {
(function() {
    function buildSettingsFormData() {
        const fd = new FormData();
        fd.append(CFG.csrfName || 'csrf_token', getLiveCsrf());
        const fileEl = document.getElementById('settingsImportFile');
        const txtEl = document.getElementById('settingsImportJson');
        const ruleEl = document.getElementById('settingsImportRule');
        const privEl = document.getElementById('settingsAllowPrivate');
        if (fileEl && fileEl.files && fileEl.files[0]) {
            fd.append('settings_file', fileEl.files[0]);
        } else if (txtEl) {
            fd.append('settings_json', txtEl.value.trim());
        }
        fd.append('duplicate_rule', ruleEl ? ruleEl.value : 'update');
        fd.append('allow_private', privEl && privEl.checked ? '1' : '0');
        return fd;
    }

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, function(c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    window.previewSettingsJsonImport = async function() {
        const statusEl = document.getElementById('settingsImportStatus');
        const diffCard = document.getElementById('settingsDiffCard');
        const diffBody = document.getElementById('settingsDiffBody');
        const diffSummary = document.getElementById('settingsDiffSummary');
        const applyBtn = document.getElementById('btnApplySettingsImport');
        if (!statusEl) return;

        statusEl.innerHTML = '<span class="nh-c-indigo-d"><i class="fas fa-spinner fa-spin"></i> Running dry-run diff preview...</span>';
        try {
            const res = await fetch((CFG.urls && CFG.urls.settingsPreview) || '/admin/data-exchange/settings/preview', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: buildSettingsFormData()
            });
            const data = await res.json();
            if (!data.success || !data.preview) {
                statusEl.innerHTML = '<span class="nh-c-red"><i class="fas fa-times-circle"></i> ' + esc(data.error || 'Preview failed') + '</span>';
                if (diffCard) diffCard.style.display = 'none';
                if (applyBtn) applyBtn.disabled = true;
                return;
            }
            const p = data.preview;
            const c = p.counts || {};
            if (diffSummary) {
                diffSummary.innerHTML = '<strong>Changed:</strong> ' + (c.changed || 0)
                    + ' &bull; <strong>Unchanged:</strong> ' + (c.unchanged || 0)
                    + ' &bull; <strong>Private Skipped:</strong> ' + (c.skipped_private || 0)
                    + ' &bull; <strong>Invalid:</strong> ' + (c.invalid || 0);
            }
            if (diffBody) {
                diffBody.innerHTML = (p.changes || []).map(function(row) {
                    return '<tr class="nh-bb-border">'
                        + '<td class="nh-p-10"><code>' + esc(row.key) + '</code></td>'
                        + '<td class="nh-p-10">' + esc(row.group) + ' <span class="badge">' + esc(row.visibility) + '</span></td>'
                        + '<td class="nh-p-10">' + esc(row.old || '—') + '</td>'
                        + '<td class="nh-p-10"><strong>' + esc(row.new || '—') + '</strong></td>'
                        + '<td class="nh-p-10">' + esc(row.status) + (row.reason ? ' (' + esc(row.reason) + ')' : '') + '</td>'
                        + '</tr>';
                }).join('') || '<tr><td colspan="5" class="nh-p-10 nh-c-muted">No differing values found.</td></tr>';
            }
            if (diffCard) diffCard.style.display = 'block';
            if (applyBtn) applyBtn.disabled = !(p.apply_map && Object.keys(p.apply_map).length > 0);
            statusEl.innerHTML = '<span class="nh-c-green"><i class="fas fa-check-circle"></i> Dry-run complete. Review diff below and click Apply Import.</span>';
        } catch (err) {
            statusEl.innerHTML = '<span class="nh-c-red"><i class="fas fa-times-circle"></i> Error: ' + esc(err.message) + '</span>';
        }
    };

    window.applySettingsJsonImport = async function() {
        const statusEl = document.getElementById('settingsImportStatus');
        const applyBtn = document.getElementById('btnApplySettingsImport');
        if (!statusEl) return;
        if (applyBtn) applyBtn.disabled = true;
        statusEl.innerHTML = '<span class="nh-c-indigo-d"><i class="fas fa-spinner fa-spin"></i> Importing settings & clearing caches...</span>';
        try {
            const res = await fetch((CFG.urls && CFG.urls.settingsImport) || '/admin/data-exchange/settings/import', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: buildSettingsFormData()
            });
            const data = await res.json();
            if (data.success) {
                statusEl.innerHTML = '<span class="nh-c-green"><i class="fas fa-check-circle"></i> Imported ' + (data.applied || 0) + ' setting(s) and cleared caches cleanly!</span>';
            } else {
                statusEl.innerHTML = '<span class="nh-c-red"><i class="fas fa-times-circle"></i> ' + esc(data.error || 'Import failed') + '</span>';
            }
        } catch (err) {
            statusEl.innerHTML = '<span class="nh-c-red"><i class="fas fa-times-circle"></i> Error: ' + esc(err.message) + '</span>';
        }
    };

    if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
        window.NexHireActions.register({
            previewSettingsJsonImport: window.previewSettingsJsonImport,
            applySettingsJsonImport: window.applySettingsJsonImport
        });
    }
})();
    })();
})();
