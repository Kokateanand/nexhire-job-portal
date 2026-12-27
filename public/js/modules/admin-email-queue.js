/* NexHire Admin Email Queue & Template Studio (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_EMAIL_QUEUE_CFG__ || {};
    function getLiveCsrf() {
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        const inp = document.querySelector('input[name="_csrf_token"], input[name="' + (CFG.csrfName || '_csrf_token') + '"]');
        if (inp && inp.value) return inp.value;
        return CFG.csrfToken || '';
    }
    function getLiveNonce() {
        const meta = document.querySelector('meta[name="csp-nonce"]');
        return (meta && meta.content) ? meta.content : (CFG.cspNonce || '');
    }
    let savedLinkRange = null;
// Open Modal dialog
function openModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'flex';
    el.setAttribute('aria-hidden', 'false');
    const firstInput = el.querySelector('input:not([type="hidden"]), select, textarea, button:not(.modal-close-btn)');
    if (firstInput && typeof firstInput.focus === 'function') {
        setTimeout(() => firstInput.focus(), 20);
    }
}
// Close Modal dialog
function closeModal(id) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'none';
    el.setAttribute('aria-hidden', 'true');
}

// Global Templates Repository
const emailTemplatesData = Array.isArray(CFG.templates) ? CFG.templates : [];

function selectTemplateById(id) {
    const tpl = emailTemplatesData.find(t => t.id == id);
    if (tpl) {
        selectTemplate(tpl);
    }
}

// Select layout template in list view
let selectedTplId = null;
let currentEditorMode = 'visual';
let currentCategoryFilter = 'all';

// Visual formatting command helper
function execFormat(cmd, value = null) {
    const canvas = document.getElementById('visualEmailCanvas');
    if (!canvas) return;
    canvas.focus();
    document.execCommand(cmd, false, value);
    syncFromVisual();
}

// Prompt to insert a link or action URL without native prompt()
function promptInsertLink() {
    const sel = window.getSelection();
    savedLinkRange = (sel && sel.rangeCount > 0) ? sel.getRangeAt(0).cloneRange() : null;
    const urlInput = document.getElementById('insertLinkUrlInput');
    if (urlInput) urlInput.value = 'https://';
    openModal('insertLinkModal');
}

function applyInsertLink() {
    const urlInput = document.getElementById('insertLinkUrlInput');
    const url = urlInput ? urlInput.value.trim() : '';
    closeModal('insertLinkModal');
    if (!url || !/^https?:\/\//i.test(url)) {
        if (typeof window.showToast === 'function') {
            window.showToast('Please enter a valid http:// or https:// URL.', 'warning');
        }
        return;
    }
    const canvas = document.getElementById('visualEmailCanvas');
    if (canvas) {
        canvas.focus();
        if (savedLinkRange) {
            const sel = window.getSelection();
            if (sel) {
                sel.removeAllRanges();
                sel.addRange(savedLinkRange);
            }
        }
    }
    savedLinkRange = null;
    execFormat('createLink', url);
}

// Sync Visual Designer HTML -> Raw Textarea & Live Client Preview
function toVisualCanvasHtml(rawHtml) {
    return String(rawHtml || '')
        .replace(/<h1(\b[^>]*)>/gi, '<div data-eml-h1="1" role="heading" aria-level="2" style="font-size:1.75em;font-weight:800;margin:0.5em 0;"$1>')
        .replace(/<\/h1>/gi, '</div>');
}

function fromVisualCanvasHtml(canvasHtml) {
    const tmp = document.createElement('div');
    tmp.innerHTML = String(canvasHtml || '');
    tmp.querySelectorAll('[data-eml-h1="1"]').forEach(el => {
        const h1 = document.createElement('h1');
        Array.from(el.attributes).forEach(attr => {
            if (!['data-eml-h1', 'role', 'aria-level', 'style'].includes(attr.name)) {
                h1.setAttribute(attr.name, attr.value);
            }
        });
        h1.innerHTML = el.innerHTML;
        el.replaceWith(h1);
    });
    return tmp.innerHTML;
}

function syncFromVisual() {
    const canvas = document.getElementById('visualEmailCanvas');
    const textarea = document.getElementById('editTplBody');
    if (canvas && textarea) {
        textarea.value = fromVisualCanvasHtml(canvas.innerHTML);
        updateLivePreview();
    }
}

// Sync Raw Textarea HTML -> Visual Designer & Live Client Preview
function syncFromCode() {
    const canvas = document.getElementById('visualEmailCanvas');
    const textarea = document.getElementById('editTplBody');
    if (canvas && textarea) {
        canvas.innerHTML = toVisualCanvasHtml(textarea.value);
        updateLivePreview();
    }
}

// Toggle between Visual Designer and Raw HTML Source
function setEditorMode(mode) {
    currentEditorMode = mode;
    const visualWrapper = document.getElementById('visualEditorWrapper');
    const codeWrapper = document.getElementById('codeEditorWrapper');
    const btnVisual = document.getElementById('btnModeVisual');
    const btnCode = document.getElementById('btnModeCode');
    const canvas = document.getElementById('visualEmailCanvas');
    const textarea = document.getElementById('editTplBody');
    
    if (mode === 'visual') {
        // Sync code -> visual canvas
        if (canvas && textarea) {
            canvas.innerHTML = toVisualCanvasHtml(textarea.value);
        }
        
        if (visualWrapper) visualWrapper.style.display = 'flex';
        if (codeWrapper) codeWrapper.style.display = 'none';
        
        btnVisual?.classList.add('active');
        btnCode?.classList.remove('active');
    } else {
        // Sync visual canvas -> code
        if (canvas && textarea) {
            textarea.value = fromVisualCanvasHtml(canvas.innerHTML);
        }
        
        if (visualWrapper) visualWrapper.style.display = 'none';
        if (codeWrapper) codeWrapper.style.display = 'flex';
        
        btnCode?.classList.add('active');
        btnVisual?.classList.remove('active');
    }
    
    updateLivePreview();
}

function selectTemplate(tplOrId) {
    let tpl = tplOrId;
    if (typeof tplOrId === 'number' || typeof tplOrId === 'string') {
        tpl = emailTemplatesData.find(t => t.id == tplOrId);
    }
    if (!tpl) return;
    selectedTplId = tpl.id;
    
    // Toggle active sidebar states
    document.querySelectorAll('.template-sidebar-item').forEach(item => {
        item.classList.remove('active');
    });
    const selectedItem = document.getElementById('sidebar-item-' + tpl.id);
    if (selectedItem) selectedItem.classList.add('active');
    
    // Switch state from welcome to form workspace
    const noSel = document.getElementById('noSelectionState');
    if (noSel) noSel.style.display = 'none';
    const form = document.getElementById('templateEditForm');
    if (form) form.style.display = 'flex';
    
    // Set field values
    const key = tpl.template_key || tpl.slug || '';
    const nameEl = document.getElementById('workspaceTemplateName');
    if (nameEl) nameEl.textContent = tpl.name;
    const keyEl = document.getElementById('workspaceTemplateKey');
    if (keyEl) keyEl.textContent = 'Key: ' + key;
    
    document.getElementById('editTplName').value = tpl.name;
    document.getElementById('editTplKey').value = key;
    document.getElementById('editTplSubject').value = tpl.subject;
    
    // Set template body in both textarea and visual canvas
    const bodyContent = tpl.body || '';
    document.getElementById('editTplBody').value = bodyContent;
    const canvas = document.getElementById('visualEmailCanvas');
    if (canvas) {
        canvas.innerHTML = toVisualCanvasHtml(bodyContent);
    }
    
    document.getElementById('editTplActive').value = tpl.is_active || 1;
    
    // Ensure Visual Designer is default mode and visible
    setEditorMode('visual');
    
    // Update action urls dynamically
    form.action = ((CFG.urls && CFG.urls.updateBase) || "/admin/email-templates/update") + "/" + tpl.id;
    
    // Bind form submit sync
    form.onsubmit = function() {
        if (currentEditorMode === 'visual') {
            syncFromVisual();
        }
        return true;
    };
    
    const delBtn = document.getElementById('deleteTemplateBtn');
    if (delBtn) {
        delBtn.onclick = function() {
            const submitDelete = function() {
                const tempForm = document.createElement('form');
                tempForm.method = 'POST';
                tempForm.action = ((CFG.urls && CFG.urls.deleteBase) || "/admin/email-templates/delete") + "/" + tpl.id;

                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = CFG.csrfName || '_csrf_token';
                csrfInput.value = getLiveCsrf();

                tempForm.appendChild(csrfInput);
                document.body.appendChild(tempForm);
                tempForm.submit();
            };
            if (typeof window.confirmModal === 'function') {
                window.confirmModal({
                    title: 'Delete Email Template',
                    message: 'Delete template "' + (tpl.name || '') + '"?',
                    confirmText: 'Delete Template',
                    type: 'danger'
                }).then(function(ok) {
                    if (ok) submitDelete();
                });
            }
        };
    }
    
    updateLivePreview();
}

// Filter templates by category
function setCategoryFilter(cat, btn) {
    currentCategoryFilter = cat;
    document.querySelectorAll('.tpl-filter-pill').forEach(p => p.classList.remove('active'));
    if (btn) btn.classList.add('active');
    filterTemplates();
}

// Search and filter templates list
function filterTemplates() {
    const query = (document.getElementById('tplSearchInput')?.value || '').toLowerCase().trim();
    let visibleCount = 0;
    
    document.querySelectorAll('.template-sidebar-item').forEach(item => {
        const name = item.getAttribute('data-name') || '';
        const key = item.getAttribute('data-key') || '';
        const category = item.getAttribute('data-category') || 'system';
        
        const matchesCategory = (currentCategoryFilter === 'all' || category === currentCategoryFilter);
        const matchesQuery = (!query || name.includes(query) || key.includes(query));
        
        if (matchesCategory && matchesQuery) {
            item.style.display = 'block';
            visibleCount++;
        } else {
            item.style.display = 'none';
        }
    });
    
    const badge = document.getElementById('templateCountBadge');
    if (badge) {
        badge.textContent = visibleCount + ' templates found';
    }
}

// Insert placeholder token at cursor
function insertToken(token) {
    if (currentEditorMode === 'visual') {
        const canvas = document.getElementById('visualEmailCanvas');
        if (canvas) {
            canvas.focus();
            document.execCommand('insertText', false, token);
            syncFromVisual();
        }
    } else {
        const textarea = document.getElementById('editTplBody');
        if (textarea) {
            const start = textarea.selectionStart;
            const end = textarea.selectionEnd;
            const val = textarea.value;
            textarea.value = val.substring(0, start) + token + val.substring(end);
            textarea.selectionStart = textarea.selectionEnd = start + token.length;
            textarea.focus();
            syncFromCode();
        }
    }
    
    // Feedback toast
    const toast = document.getElementById('tokenInsertedToast');
    if (toast) {
        toast.textContent = 'Inserted ' + token + '!';
        toast.style.display = 'inline-block';
        setTimeout(() => { toast.style.display = 'none'; }, 2000);
    }
}

// Open Test Email Modal
function openTestEmailModal() {
    syncTestBody();
    openModal('testEmailModal');
}

// Sync content for test email dispatch
function syncTestBody() {
    if (currentEditorMode === 'visual') {
        syncFromVisual();
    }
    document.getElementById('testEmailSubject').value = document.getElementById('editTplSubject').value;
    document.getElementById('testEmailBody').value = document.getElementById('editTplBody').value;
}

// Update sandbox iframe preview dynamically
function updateLivePreview() {
    const bodyInput = document.getElementById('editTplBody');
    const subjectInput = document.getElementById('editTplSubject');
    const iframe = document.getElementById('previewIframe');
    if (!bodyInput || !iframe) return;
    
    const bodyCode = bodyInput.value;
    const subjectCode = subjectInput ? subjectInput.value : '';
    
    const previewSiteName = String(CFG.previewSiteName || 'Job Portal');
    const previewCurrencySymbol = String(CFG.previewCurrencySymbol || '₹');
    const escHtml = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const previewCurCode = String(CFG.previewCurCode || 'INR');
    const previewSalLabel = (previewCurCode === 'INR')
        ? (escHtml(previewCurrencySymbol) + '18 - ' + escHtml(previewCurrencySymbol) + '24 LPA')
        : (escHtml(previewCurrencySymbol) + '90K - ' + escHtml(previewCurrencySymbol) + '120K / yr');

    // Sample variable substitutions
    const replacements = {
        '{{user_name}}': 'Alex Rivera',
        '{{name}}': 'Alex Rivera',
        '{{email}}': String(CFG.sampleEmail || 'alex.rivera@example.com'),
        '{{seeker_name}}': 'Alex Rivera',
        '{{recruiter_name}}': 'Sarah Jenkins',
        '{{applicant_name}}': 'Alex Rivera',
        '{{applicant_url}}': window.location.origin + '/recruiter/applicants',
        '{{otp}}': '749204',
        '{{expiry}}': '15',
        '{{expiry_minutes}}': '10',
        '{{expires_in}}': '10',
        '{{job_title}}': 'Senior Full Stack Architect',
        '{{company}}': previewSiteName + ' Enterprise',
        '{{company_name}}': previewSiteName + ' Enterprise',
        '{{status}}': 'Interview Scheduled',
        '{{date}}': 'Monday, 14 Sept 2026',
        '{{time}}': '02:30 PM IST',
        '{{interview_date}}': 'Monday, 14 Sept 2026',
        '{{interview_time}}': '02:30 PM IST',
        '{{interview_type}}': 'Google Meet Video Call',
        '{{type}}': 'Google Meet Video Call',
        '{{site_name}}': previewSiteName,
        '{{currency_symbol}}': previewCurrencySymbol,
        '{{currency_code}}': previewCurCode,
        '{{site_url}}': window.location.origin,
        '{{action_url}}': window.location.origin + '/dashboard',
        '{{reset_url}}': window.location.origin + '/reset-password?token=sample_token',
        '{{alert_keywords}}': 'Full Stack, React, Cloud Architect',
        '{{job_cards}}': '<div style="border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; margin: 12px 0; background: #ffffff; box-shadow: 0 2px 6px rgba(0,0,0,0.03);"><h3 style="margin: 0 0 4px; font-size: 15px; color: #1a1a24; font-family: sans-serif;">Lead Cloud Solutions Architect</h3><p style="margin: 0; font-size: 13px; color: #64748b; font-family: sans-serif;">' + escHtml(previewSiteName) + ' Enterprise · Remote · ' + previewSalLabel + '</p></div>'
    };
    
    let parsedSubject = subjectCode;
    let parsedBody = bodyCode;
    
    for (const [key, val] of Object.entries(replacements)) {
        parsedSubject = parsedSubject.split(key).join(val);
        parsedBody = parsedBody.split(key).join(val);
    }
    
    // Update live subject preview in inbox sneak peek
    const subPreview = document.getElementById('liveSubjectPreview');
    if (subPreview) {
        subPreview.textContent = parsedSubject || 'No Subject Defined';
    }
    
    // Check if body is already a styled container or full HTML document
    let finalHtml = parsedBody;
    if (!parsedBody.includes('<html') && !parsedBody.includes('<body')) {
        const hasCardContainer = parsedBody.includes('<div') && (parsedBody.includes('style=') || parsedBody.includes('background') || parsedBody.includes('max-width'));
        if (hasCardContainer) {
            // Already contains styled email card container; wrap in minimal clean HTML5 scaffold
            finalHtml = `<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style nonce="${getLiveNonce()}">
        * { box-sizing: border-box; }
        body { margin: 0; padding: 16px 8px; background: #F8FAFC; font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; color: #1A1A24; }
        img { max-width: 100%; height: auto; }
        a:not(.btn):not([style*="background" i]) { color: #1d4ed8 !important; text-decoration: underline !important; }
        a[style*="6C63FF" i] { background-color: #4338CA !important; background: #4338CA !important; color: #ffffff !important; text-decoration: none !important; }
        strong[style*="6C63FF" i], span[style*="6C63FF" i] { color: #4338CA !important; }
    </style>
</head>
<body>
    <main>${parsedBody}</main>
</body>
</html>`;
        } else {
            // Raw text or simple paragraph without styled card
            finalHtml = `<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style nonce="${getLiveNonce()}">
        * { box-sizing: border-box; }
        body { margin: 0; padding: 16px; background: #F4F6F9; font-family: 'Inter', -apple-system, sans-serif; color: #1A1A24; }
        .wrapper { max-width: 580px; margin: 0 auto; background: #FFFFFF; border-radius: 16px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); overflow: hidden; border: 1px solid #E2E8F0; }
        .hdr { background: linear-gradient(135deg, #6C63FF, #8B5CF6); padding: 24px; text-align: center; color: #FFFFFF; }
        .hdr h1 { margin: 0; font-size: 20px; font-weight: 800; color: #FFF; }
        .bdy { padding: 28px 24px; font-size: 14px; line-height: 1.6; }
        .ftr { background: #F8FAFC; padding: 16px 24px; text-align: center; font-size: 11px; color: #475569; border-top: 1px solid #E2E8F0; }
        a:not(.btn):not([style*="background" i]) { color: #1d4ed8 !important; text-decoration: underline !important; }
        a[style*="6C63FF" i] { background-color: #4338CA !important; background: #4338CA !important; color: #ffffff !important; text-decoration: none !important; }
        strong[style*="6C63FF" i], span[style*="6C63FF" i] { color: #4338CA !important; }
    </style>
</head>
<body>
    <main class="wrapper">
        <div class="hdr"><h1>${escHtml(previewSiteName)} Notification</h1></div>
        <div class="bdy">${parsedBody}</div>
        <div class="ftr">${CFG.footerHtml || ""}</div>
    </main>
</body>
</html>`;
        }
    }
    
    // Set srcdoc for consistent iframe rendering across device viewports
    iframe.srcdoc = finalHtml;
}

// Change device container dimensions inside preview sandbox
function setDeviceMode(mode) {
    const bezel = document.getElementById('deviceBezelWrapper');
    if (!bezel) return;
    
    document.querySelectorAll('.device-switch-btn').forEach(btn => btn.classList.remove('active'));
    bezel.classList.remove('mode-tablet', 'mode-mobile');
    
    if (mode === 'desktop') {
        document.getElementById('deviceDesktopBtn')?.classList.add('active');
    } else if (mode === 'tablet') {
        bezel.classList.add('mode-tablet');
        document.getElementById('deviceTabletBtn')?.classList.add('active');
    } else if (mode === 'mobile') {
        bezel.classList.add('mode-mobile');
        document.getElementById('deviceMobileBtn')?.classList.add('active');
    }
    
    // Re-render into iframe to ensure zero flicker or dimension mismatch
    updateLivePreview();
}

// Setup on load (supports both initial page load and PJAX tab swaps)
function initEmailQueueWorkspace() {
    // Bind canvas event listeners for instant 2-way sync
    const canvas = document.getElementById('visualEmailCanvas');
    if (canvas && canvas.dataset.eqBound !== '1') {
        canvas.dataset.eqBound = '1';
        canvas.addEventListener('input', syncFromVisual);
        canvas.addEventListener('keyup', syncFromVisual);
        canvas.addEventListener('blur', syncFromVisual);
        canvas.addEventListener('click', (e) => {
            if (e.target.closest('a')) e.preventDefault();
        });
    }

    // Bind backdrop click & Escape dismissal for NexMail modals
    document.querySelectorAll('.admin-modal-overlay').forEach(overlay => {
        if (overlay.dataset.eqOverlayBound === '1') return;
        overlay.dataset.eqOverlayBound = '1';
        overlay.addEventListener('click', (e) => {
            if (e.target === overlay && overlay.id) {
                closeModal(overlay.id);
            }
        });
    });

    const escHandler = (e) => {
        if (e.key !== 'Escape') return;
        document.querySelectorAll('.admin-modal-overlay').forEach(overlay => {
            if (overlay.style.display === 'flex' && overlay.id) {
                closeModal(overlay.id);
            }
        });
    };
    if (typeof window.registerTabListener === 'function') {
        window.registerTabListener(document, 'keydown', escHandler);
    } else if (!document.body.dataset.eqEscBound) {
        document.body.dataset.eqEscBound = '1';
        document.addEventListener('keydown', escHandler);
    }

    const urlParams = new URLSearchParams(window.location.search);
    const tabParam = urlParams.get('tab');

    // Automatically select first template in list if on templates page
    if (tabParam === 'templates') {
        const firstItem = document.querySelector('.template-sidebar-item');
        if (firstItem && !firstItem.classList.contains('active')) {
            firstItem.click();
        }
    }

    // Initialize chart if canvas element exists & Chart.js is ready
    function initEmailQueueChart() {
        const ctx = document.getElementById('growthChart');
        if (!ctx || typeof Chart === 'undefined' || ctx.dataset.chartInitialized === '1') {
            return;
        }
        ctx.dataset.chartInitialized = '1';
        const gradientPrimary = ctx.getContext('2d').createLinearGradient(0, 0, 0, 300);
        gradientPrimary.addColorStop(0, 'rgba(108, 99, 255, 0.45)');
        gradientPrimary.addColorStop(1, 'rgba(108, 99, 255, 0.0)');

        const gradientAccent = ctx.getContext('2d').createLinearGradient(0, 0, 0, 300);
        gradientAccent.addColorStop(0, 'rgba(0, 217, 165, 0.35)');
        gradientAccent.addColorStop(1, 'rgba(0, 217, 165, 0.0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: (CFG.chartData && CFG.chartData.labels) || [],
                datasets: [
                    {
                        label: 'Sent Emails',
                        data: (CFG.chartData && CFG.chartData.sent) || [],
                        borderColor: '#6C63FF',
                        borderWidth: 3,
                        pointBackgroundColor: '#6C63FF',
                        pointBorderColor: '#FFF',
                        pointHoverRadius: 6,
                        backgroundColor: gradientPrimary,
                        fill: true,
                        tension: 0.4
                    },
                    {
                        label: 'Failed / Undelivered',
                        data: (CFG.chartData && CFG.chartData.failed) || [],
                        borderColor: '#00D9A5',
                        borderWidth: 2.5,
                        pointBackgroundColor: '#00D9A5',
                        pointBorderColor: '#FFF',
                        pointHoverRadius: 5,
                        backgroundColor: gradientAccent,
                        fill: true,
                        tension: 0.4,
                        hidden: false
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(26, 26, 36, 0.95)',
                        padding: 12,
                        cornerRadius: 8,
                        titleFont: { family: "'Outfit', sans-serif", size: 13, weight: '700' },
                        bodyFont: { family: "'Inter', sans-serif", size: 12 }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { color: '#52526B', font: { family: "'Inter', sans-serif", size: 11, weight: '600' } }
                    },
                    y: {
                        grid: { color: 'rgba(0, 0, 0, 0.05)' },
                        ticks: { color: '#52526B', font: { family: "'Inter', sans-serif", size: 11 } }
                    }
                }
            }
        });
    }
    initEmailQueueChart();
    if (typeof Chart === 'undefined') {
        const chartTag = document.getElementById('chartJsCdn');
        if (chartTag) {
            chartTag.addEventListener('load', initEmailQueueChart, { once: true });
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initEmailQueueWorkspace, { once: true });
} else {
    initEmailQueueWorkspace();
}

function execFormatAndReset(cmd, selectEl) {
    if (!selectEl) return;
    execFormat(cmd, selectEl.value);
    selectEl.selectedIndex = 0;
}

function toggleScheduleTimeInput(isChecked) {
    const el = document.getElementById('scheduleTimeInput');
    if (el) el.style.display = isChecked ? 'block' : 'none';
}

if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
    window.NexHireActions.register({
        openModal: openModal,
        closeModal: closeModal,
        filterTemplates: filterTemplates,
        setCategoryFilter: setCategoryFilter,
        selectTemplateById: selectTemplateById,
        openTestEmailModal: openTestEmailModal,
        updateLivePreview: updateLivePreview,
        insertToken: insertToken,
        setEditorMode: setEditorMode,
        execFormat: execFormat,
        execFormatAndReset: execFormatAndReset,
        promptInsertLink: promptInsertLink,
        applyInsertLink: applyInsertLink,
        syncFromCode: syncFromCode,
        setDeviceMode: setDeviceMode,
        toggleScheduleTimeInput: toggleScheduleTimeInput,
        syncTestBody: syncTestBody
    });
}
})();
