<!-- Support & Feedback Modal -->
<div id="supportCenterModal" class="nh-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="supportModalTitle" aria-describedby="supportModalSubtitle" style="display:none;" data-backdrop-hide="supportCenterModal">
    <div class="nh-modal-panel nh-mw-520 nh-support-modal">
        <div class="nh-modal-head">
            <div class="nh-modal-head-info">
                <div id="supportModalIconWrap" class="nh-modal-icon-badge nh-modal-icon-badge--primary">
                    <i id="supportModalIcon" class="fas fa-headset" aria-hidden="true"></i>
                </div>
                <div class="nh-modal-title-group">
                    <h3 id="supportModalTitle" class="nh-modal-title">Support Center</h3>
                    <p id="supportModalSubtitle" class="nh-modal-subtitle"></p>
                </div>
            </div>
            <button type="button" data-csp-click="closeSupportModal" class="modal-close-btn" aria-label="Close support modal" title="Close (Esc)"><i class="fas fa-times" aria-hidden="true"></i></button>
        </div>

        <div class="nh-modal-divider"></div>

        <form id="supportCenterForm" data-csp-submit="submitSupportCenterForm" data-csp-args='["__EVENT__"]'>
            <input type="hidden" id="supportType" value="ticket">

            <?php if (!Session::isLoggedIn()): ?>
            <div class="nh-d-flex nh-flex-wrap nh-gap-12 nh-mb-16">
                <div class="form-group nh-flex-1 nh-mb-0">
                    <label for="supportGuestName" class="form-label">Your Name <span class="nh-c-danger">*</span></label>
                    <input type="text" id="supportGuestName" class="form-control nh-w-100" placeholder="Enter your full name" required>
                </div>
                <div class="form-group nh-flex-1 nh-mb-0">
                    <label for="supportGuestEmail" class="form-label">Your Email Address <span class="nh-c-danger">*</span></label>
                    <input type="email" id="supportGuestEmail" class="form-control nh-w-100" placeholder="name@example.com" required>
                </div>
            </div>
            <?php endif; ?>

            <div class="form-group nh-mb-16" id="supportCategoryGroup">
                <label for="supportSubjectSelect" class="form-label">Category / Subject</label>
                <select id="supportSubjectSelect" class="form-control nh-w-100" data-csp-change="handleSupportSubjectChange" data-csp-args='["__THIS__"]'>
                    <!-- Options populated dynamically -->
                </select>
                <input type="text" id="supportCustomSubject" class="form-control nh-mt-8" placeholder="Describe the issue briefly..." style="display:none" required>
            </div>

            <div class="form-group nh-mb-16" id="supportPriorityGroup" style="display:none">
                <label for="supportPrioritySelect" class="form-label">Priority Level</label>
                <select id="supportPrioritySelect" class="form-control nh-w-100">
                    <option value="low">Low - General query, advice, or feedback</option>
                    <option value="medium" selected>Medium - Normal system issue or error</option>
                    <option value="high">High - Urgent issue blocking critical features</option>
                </select>
            </div>

            <div class="form-group nh-mb-0">
                <label id="supportMessageLabel" for="supportMessage" class="form-label">Details</label>
                <textarea id="supportMessage" class="form-control" rows="4" placeholder="" style="width:100%; resize:vertical; min-height:112px" required></textarea>
            </div>

            <div id="supportCaptchaContainer" class="nh-mt-16">
                <?= CaptchaService::renderWidget('support_modal') ?>
            </div>

            <div class="nh-modal-footer">
                <button type="button" data-csp-click="closeSupportModal" class="btn btn-secondary">Cancel</button>
                <button type="submit" id="supportSubmitBtn" class="btn btn-primary">Submit Request</button>
            </div>
        </form>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
function openSupportModal(type) {
    const modal = document.getElementById('supportCenterModal');
    const title = document.getElementById('supportModalTitle');
    const subtitle = document.getElementById('supportModalSubtitle');
    const iconWrap = document.getElementById('supportModalIconWrap');
    const iconEl = document.getElementById('supportModalIcon');
    const msgLabel = document.getElementById('supportMessageLabel');
    const msgInput = document.getElementById('supportMessage');
    const select = document.getElementById('supportSubjectSelect');
    const customSubject = document.getElementById('supportCustomSubject');
    const submitBtn = document.getElementById('supportSubmitBtn');

    document.getElementById('supportType').value = type;
    customSubject.style.display = 'none';
    customSubject.value = '';

    // Clear form
    select.innerHTML = '';
    msgInput.value = '';

    if (type === 'ticket') {
        document.getElementById('supportPriorityGroup').style.display = 'block';
        if (iconWrap) {
            iconWrap.className = 'nh-modal-icon-badge nh-modal-icon-badge--primary';
        }
        if (iconEl) {
            iconEl.className = 'fas fa-headset';
        }
        title.innerText = 'Raise Support Ticket / Complaint';
        subtitle.innerText = 'Report platform errors, register complaints, or request technical support.';
        msgLabel.innerText = 'Describe your complaint or request';
        msgInput.placeholder = 'Provide details such as steps to reproduce the issue, error codes, or details of your complaint...';
        submitBtn.innerText = 'Submit Support Ticket';

        // Add ticket categories
        const categories = [
            { value: 'Technical Issue', text: 'Technical issue with tools (Resume Builder, AI Suite)' },
            { value: 'Account / Login Problem', text: 'Account or sign-in problems' },
            { value: 'Job Posting / Apply Error', text: 'Issues applying to or posting jobs' },
            { value: 'Billing / Subscription Question', text: 'Billing or subscription plan queries' },
            { value: 'Complaint / Abuse Report', text: 'Register a complaint or report abuse' },
            { value: 'Other Support Query', text: 'Other support queries (Specify below)' }
        ];
        categories.forEach(cat => {
            const opt = document.createElement('option');
            opt.value = cat.value;
            opt.innerText = cat.text;
            select.appendChild(opt);
        });
    } else {
        document.getElementById('supportPriorityGroup').style.display = 'none';
        if (iconWrap) {
            iconWrap.className = 'nh-modal-icon-badge nh-modal-icon-badge--accent';
        }
        if (iconEl) {
            iconEl.className = 'fas fa-comment-dots';
        }
        title.innerText = 'Share Site Feedback & Suggestions';
        subtitle.innerText = 'Help us improve by sharing performance suggestions, feature requests, or general feedback.';
        msgLabel.innerText = 'Your suggestions / feedback';
        msgInput.placeholder = 'How is the platform performance? Share your suggestions, ideas, or overall feedback...';
        submitBtn.innerText = 'Send Feedback';

        // Add feedback categories
        const categories = [
            { value: 'Platform Performance Suggestions', text: 'Site speed and performance suggestions' },
            { value: 'Feature Recommendation', text: 'Recommend a new feature or improvement' },
            { value: 'UI/UX Design Feedback', text: 'User interface and design feedback' },
            { value: 'General Experience Rating', text: 'General platform experience feedback' }
        ];
        categories.forEach(cat => {
            const opt = document.createElement('option');
            opt.value = cat.value;
            opt.innerText = cat.text;
            select.appendChild(opt);
        });
    }

    modal.style.display = 'flex';
}

function handleSupportSubjectChange(select) {
    const customSubject = document.getElementById('supportCustomSubject');
    if (select.value === 'Other Support Query') {
        customSubject.style.display = 'block';
        customSubject.focus();
    } else {
        customSubject.style.display = 'none';
        customSubject.value = '';
    }
}

function closeSupportModal() {
    document.getElementById('supportCenterModal').style.display = 'none';
}

function submitSupportCenterForm(event) {
    event.preventDefault();
    
    const submitBtn = document.getElementById('supportSubmitBtn');
    const select = document.getElementById('supportSubjectSelect');
    const customSubject = document.getElementById('supportCustomSubject');
    const msg = document.getElementById('supportMessage').value.trim();
    const type = document.getElementById('supportType').value;
    const prioritySelect = document.getElementById('supportPrioritySelect');
    const priority = prioritySelect ? prioritySelect.value : 'low';
    
    let subject = select.value;
    if (subject === 'Other Support Query' && customSubject.value.trim()) {
        subject = 'Support: ' + customSubject.value.trim();
    }
    
    const guestNameInput = document.getElementById('supportGuestName');
    const guestEmailInput = document.getElementById('supportGuestEmail');
    const guestName = guestNameInput ? guestNameInput.value.trim() : '';
    const guestEmail = guestEmailInput ? guestEmailInput.value.trim() : '';

    const gRecaptchaInput = document.querySelector('#supportCenterModal textarea[name="g-recaptcha-response"]');
    const cfTurnstileInput = document.querySelector('#supportCenterModal input[name="cf-turnstile-response"]');
    const websiteHpInput = document.querySelector('#supportCenterModal input[name="website_hp"]');
    const formTsInput = document.querySelector('#supportCenterModal input[name="_form_ts"]');
    const formSigInput = document.querySelector('#supportCenterModal input[name="_form_sig"]');
    const formKeyInput = document.querySelector('#supportCenterModal input[name="_form_key"]');

    let gToken = gRecaptchaInput ? gRecaptchaInput.value.trim() : '';
    let cfToken = cfTurnstileInput ? cfTurnstileInput.value.trim() : '';
    if (!gToken && typeof grecaptcha !== 'undefined' && typeof grecaptcha.getResponse === 'function') {
        try { gToken = grecaptcha.getResponse() || ''; } catch (e) {}
    }
    if (!cfToken && typeof turnstile !== 'undefined' && typeof turnstile.getResponse === 'function') {
        try {
            const tEl = document.querySelector('#supportCenterModal .cf-turnstile');
            cfToken = (tEl ? turnstile.getResponse(tEl) : turnstile.getResponse()) || '';
        } catch (e) {}
    }

    submitBtn.disabled = true;
    submitBtn.innerText = 'Submitting...';

    const params = new URLSearchParams({
        "subject": subject,
        "message": msg,
        "type": type === 'ticket' ? 'ticket' : 'suggestion',
        "priority": type === 'ticket' ? priority : 'low',
        "_csrf_token": document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
    });

    if (guestName) params.append('name', guestName);
    if (guestEmail) params.append('email', guestEmail);
    if (websiteHpInput) params.append('website_hp', websiteHpInput.value);
    if (formTsInput) params.append('_form_ts', formTsInput.value);
    if (formSigInput) params.append('_form_sig', formSigInput.value);
    if (formKeyInput) params.append('_form_key', formKeyInput.value);
    if (gToken) params.append('g-recaptcha-response', gToken);
    if (cfToken) params.append('cf-turnstile-response', cfToken);
    if (gToken || cfToken) params.append('captcha_token', gToken || cfToken);
    
    fetch("<?= url('/api/chatbot/ticket') ?>", {
        method: "POST",
        headers: {
            "Content-Type": "application/x-www-form-urlencoded",
            "X-Requested-With": "XMLHttpRequest"
        },
        body: params
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert(type === 'ticket' ? 'Your ticket/complaint has been raised successfully. Support team will review it.' : 'Thank you! Your feedback and performance suggestions have been received.');
            closeSupportModal();
        } else {
            if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
            alert('Error: ' + (data.error || 'Failed to submit. Please try again.'));
        }
    })
    .catch(err => {
        if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
        alert('An error occurred. Please try again later.');
    })
    .finally(() => {
        submitBtn.disabled = false;
        submitBtn.innerText = type === 'ticket' ? 'Submit Support Ticket' : 'Send Feedback';
    });
}

document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        const modal = document.getElementById('supportCenterModal');
        if (modal && modal.style.display !== 'none') {
            closeSupportModal();
        }
    }
});
window.addEventListener('DOMContentLoaded', function() {
    if (window.NexHireActions) {
        window.NexHireActions.register({
            openSupportModal: openSupportModal,
            closeSupportModal: closeSupportModal,
            handleSupportSubjectChange: handleSupportSubjectChange,
            submitSupportCenterForm: submitSupportCenterForm
        });
    }
});
</script>
