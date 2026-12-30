/**
 * NexHire - Modern Auth JavaScript
 * OTP inputs, Password Strength Meter, Password Match, Mobile Sanitizer, Form Submit
 */

document.addEventListener('DOMContentLoaded', function() {
    initOTPInputs();
    initPasswordStrength();
    initPasswordMatch();
    initMobileSanitizer();
    initOTPTimer();
    initAuthCaptchaSubmitGuard();
    initProgressiveAuthControls();
    initCandidateWorkStatusControls();
});

/**
 * OTP input auto-focus and paste handling
 */
function initOTPInputs() {
    const inputs = document.querySelectorAll('.otp-input');
    if (!inputs.length) return;
    
    inputs.forEach((input, index) => {
        // Auto-focus next on input
        input.addEventListener('input', function() {
            const val = this.value.replace(/[^0-9]/g, '');
            this.value = val;
            
            if (val && index < inputs.length - 1) {
                inputs[index + 1].focus();
            }
            
            this.classList.toggle('filled', val.length > 0);
        });
        
        // Handle backspace
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Backspace' && !this.value && index > 0) {
                inputs[index - 1].focus();
                inputs[index - 1].value = '';
            }
        });
        
        // Handle paste (paste full OTP)
        input.addEventListener('paste', function(e) {
            e.preventDefault();
            const paste = (e.clipboardData || window.clipboardData).getData('text').replace(/[^0-9]/g, '');
            
            for (let i = 0; i < Math.min(paste.length, inputs.length); i++) {
                inputs[i].value = paste[i];
                inputs[i].classList.add('filled');
            }
            
            const focusIndex = Math.min(paste.length, inputs.length - 1);
            inputs[focusIndex]?.focus();
        });
    });
    
    // Auto-focus first input
    inputs[0]?.focus();
}

/**
 * Dynamic Password strength meter & live rules checklist
 */
function initPasswordStrength() {
    const pwdInputs = document.querySelectorAll('input[name="password"]');
    if (!pwdInputs.length) return;

    const strengthBars = document.querySelectorAll('.strength-bar');
    const strengthLabel = document.getElementById('passwordStrengthLabel');

    const rulePills = {
        ruleLen: (v) => v.length >= 8,
        ruleUpper: (v) => /[A-Z]/.test(v),
        ruleLower: (v) => /[a-z]/.test(v),
        // A01-BUG-04: Match server Validator::password() requiring BOTH number AND special character
        ruleNumOrSpec: (v) => /[0-9]/.test(v) && /[\W_]/.test(v),
    };

    pwdInputs.forEach(pwdField => {
        pwdField.addEventListener('input', function() {
            const val = this.value;
            let score = 0;

            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val) && /[a-z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[!@#$%^&*_\-?]/.test(val)) score++;

            // Update rule checklist pills if present
            Object.entries(rulePills).forEach(([id, testFn]) => {
                const pill = document.getElementById(id);
                if (pill) {
                    const ok = testFn(val);
                    pill.classList.toggle('valid', ok);
                    const icon = pill.querySelector('i');
                    if (icon) {
                        icon.className = ok ? 'fas fa-check-circle' : 'far fa-circle';
                    }
                }
            });

            // Update strength bars & label
            if (strengthBars.length > 0) {
                strengthBars.forEach((bar, idx) => {
                    bar.className = 'strength-bar';
                    if (val.length > 0 && idx < score) {
                        if (score === 1) bar.classList.add('lvl-weak');
                        else if (score === 2) bar.classList.add('lvl-fair');
                        else if (score === 3) bar.classList.add('lvl-good');
                        else if (score === 4) bar.classList.add('lvl-strong');
                    }
                });
            }

            if (strengthLabel) {
                if (val.length === 0) {
                    strengthLabel.textContent = '';
                } else if (score <= 1) {
                    strengthLabel.textContent = 'Weak';
                    strengthLabel.style.color = '#ef4444';
                } else if (score === 2) {
                    strengthLabel.textContent = 'Fair';
                    strengthLabel.style.color = '#f59e0b';
                } else if (score === 3) {
                    strengthLabel.textContent = 'Good';
                    strengthLabel.style.color = '#3b82f6';
                } else {
                    strengthLabel.textContent = 'Strong ✓';
                    strengthLabel.style.color = '#10b981';
                }
            }

            // Trigger password match check
            checkPasswordMatch();
        });
    });
}

/**
 * Real-time Password Match check
 */
function initPasswordMatch() {
    const pwd = document.getElementById('password') || document.getElementById('pwdField');
    const confirmPwd = document.getElementById('confirmPassword') || document.getElementById('confirm_password');
    if (!confirmPwd || !pwd) return;

    const syncEvents = ['input', 'change', 'blur'];
    syncEvents.forEach(evtName => {
        pwd.addEventListener(evtName, checkPasswordMatch);
        confirmPwd.addEventListener(evtName, checkPasswordMatch);
    });

    if (confirmPwd.value || pwd.value) {
        checkPasswordMatch();
    }

    const parentForm = confirmPwd.closest('form');
    if (parentForm && parentForm.dataset.pwdMatchSubmitBound !== '1') {
        parentForm.dataset.pwdMatchSubmitBound = '1';
        parentForm.addEventListener('submit', function(e) {
            const pVal = pwd.value || '';
            const cVal = confirmPwd.value || '';
            if (pVal !== '' && cVal !== '' && pVal !== cVal) {
                e.preventDefault();
                checkPasswordMatch();
                confirmPwd.classList.add('is-invalid');
                confirmPwd.focus();
                confirmPwd.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    }
}

function checkPasswordMatch() {
    const pwd = document.getElementById('password') || document.getElementById('pwdField');
    const confirmPwd = document.getElementById('confirmPassword') || document.getElementById('confirm_password');
    const badge = document.getElementById('passwordMatchBadge');

    if (!pwd || !confirmPwd || !badge) return;

    if (!confirmPwd.value) {
        badge.className = 'password-match-badge';
        badge.innerHTML = '';
        confirmPwd.classList.remove('is-invalid');
        return;
    }

    if (pwd.value === confirmPwd.value) {
        badge.className = 'password-match-badge matched';
        badge.innerHTML = '<i class="fas fa-check-circle"></i> Passwords match';
        confirmPwd.classList.remove('is-invalid');
    } else {
        badge.className = 'password-match-badge unmatched';
        badge.innerHTML = '<i class="fas fa-times-circle"></i> Passwords do not match';
    }
}

/**
 * Mobile Number Numeric Sanitizer and Counter
 */
function initMobileSanitizer() {
    const mobileInputs = document.querySelectorAll('input[type="tel"][name="mobile"], #mobile');
    mobileInputs.forEach(input => {
        const countEl = document.getElementById('mobileCount') || input.parentElement?.querySelector('.mobile-char-count');
        
        const updateCount = () => {
            const digits = input.value.replace(/[^0-9]/g, '');
            if (input.value !== digits) {
                input.value = digits;
            }
            if (countEl) {
                countEl.textContent = `${digits.length}/10`;
                countEl.classList.toggle('complete', digits.length === 10);
            }
        };

        input.addEventListener('input', updateCount);
        updateCount(); // Initial sync
    });
}

/**
 * Toggle Password Visibility
 */
function togglePassword(inputOrId, btn) {
    let input = typeof inputOrId === 'string' ? document.getElementById(inputOrId) : inputOrId;
    if (!input && typeof inputOrId === 'string') {
        input = document.querySelector(inputOrId);
    }
    if (!input) return;

    if (typeof btn === 'string') {
        btn = document.querySelector(btn);
    }

    if (btn) {
        const now = Date.now();
        if (btn._lastToggled && (now - btn._lastToggled) < 100) return;
        btn._lastToggled = now;
    }

    const isShowing = input.type === 'text';
    const nextType = isShowing ? 'password' : 'text';
    input.type = nextType;

    if (btn) {
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = nextType === 'text' ? 'fas fa-eye-slash' : 'fas fa-eye';
        }

        const newLabel = nextType === 'text' ? 'Hide password' : 'Show password';
        btn.setAttribute('aria-label', newLabel);
        btn.setAttribute('title', newLabel);
        btn.setAttribute('aria-pressed', nextType === 'text' ? 'true' : 'false');
    }

    // Accessible screen reader announcement
    const announcer = document.getElementById('a11y-status-announcer');
    if (announcer) {
        announcer.textContent = nextType === 'text' ? 'Password shown' : 'Password hidden';
    }

    // Maintain cursor position
    try {
        if (document.activeElement === input) {
            const valLen = input.value.length;
            input.setSelectionRange(valLen, valLen);
        }
    } catch (e) {}

    input.dispatchEvent(new CustomEvent('password:toggled', { detail: { type: nextType }, bubbles: true }));
}

/**
 * OTP Resend Timer
 */
function initOTPTimer() {
    const timerEl = document.getElementById('timerValue');
    const timerContainer = document.getElementById('otpTimer');
    const resendBtn = document.getElementById('resendBtn');
    
    if (!timerEl) return;
    
    let seconds = 60;
    
    const interval = setInterval(() => {
        seconds--;
        timerEl.textContent = seconds;
        
        if (seconds <= 0) {
            clearInterval(interval);
            if (timerContainer) timerContainer.style.display = 'none';
            if (resendBtn) resendBtn.style.display = 'inline';
        }
    }, 1000);
}

/**
 * Shared client-side CAPTCHA pre-submit verification guard for login forms
 */
function initAuthCaptchaSubmitGuard() {
    const forms = document.querySelectorAll('#userLoginForm, #adminLoginForm, form[data-captcha-guard="true"]');
    const notifyCaptcha = function(form, msg, isError) {
        if (typeof window.nexhireShowCaptchaNotice === 'function') {
            if (window.nexhireShowCaptchaNotice(form, msg, isError)) return;
        }
        const wrap = form.querySelector('.captcha-widget-wrap');
        if (wrap) {
            let status = wrap.querySelector('.captcha-lazy-status');
            if (!status) {
                status = document.createElement('div');
                status.className = 'captcha-lazy-status';
                status.setAttribute('role', 'status');
                wrap.appendChild(status);
            }
            status.textContent = msg;
            status.style.cssText = 'display:block;margin-top:6px;padding:7px 10px;border-radius:8px;font-size:12px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.45);color:#92400e;';
        }
    };
    forms.forEach(form => {
        if (form.dataset.captchaGuardBound) return;
        form.dataset.captchaGuardBound = '1';
        form.addEventListener('submit', function(e) {
            const gWidget = form.querySelector('.g-recaptcha');
            if (gWidget) {
                if (typeof grecaptcha === 'undefined') {
                    if (typeof window.nexhireLoadCaptcha === 'function') {
                        window.nexhireLoadCaptcha(form);
                    }
                    e.preventDefault();
                    notifyCaptcha(form, 'Loading security verification — complete the check above, then submit again.', false);
                    return false;
                }
                try {
                    const inputVal = form.querySelector('textarea[name="g-recaptcha-response"]')?.value || '';
                    const response = inputVal || grecaptcha.getResponse();
                    if (!response) {
                        e.preventDefault();
                        notifyCaptcha(form, 'Please tick the "I\'m not a robot" security check before proceeding.', true);
                        return false;
                    }
                } catch (err) {}
            }
            const tWidget = form.querySelector('.cf-turnstile');
            if (tWidget) {
                if (typeof turnstile === 'undefined') {
                    if (typeof window.nexhireLoadCaptcha === 'function') {
                        window.nexhireLoadCaptcha(form);
                    }
                    e.preventDefault();
                    notifyCaptcha(form, 'Loading security verification — complete the check above, then submit again.', false);
                    return false;
                }
                try {
                    const inputVal = form.querySelector('input[name="cf-turnstile-response"]')?.value || '';
                    const response = inputVal || turnstile.getResponse(tWidget);
                    if (!response) {
                        e.preventDefault();
                        notifyCaptcha(form, 'Please complete the security verification challenge before proceeding.', true);
                        return false;
                    }
                } catch (err) {}
            }
        });
    });
}

/**
 * Progressive disclosure for password strength checklist and optional fields
 */
function initProgressiveAuthControls() {
    const pwdDrawer = document.getElementById('pwdStrengthDrawer');
    if (pwdDrawer) {
        const pwdInputs = document.querySelectorAll('input[name="password"]');
        pwdInputs.forEach(inp => {
            const syncDrawer = () => {
                if (inp.value.length > 0) {
                    pwdDrawer.classList.add('is-visible');
                }
            };
            inp.addEventListener('focus', () => pwdDrawer.classList.add('is-visible'));
            inp.addEventListener('input', syncDrawer);
            syncDrawer();
        });
    }

    document.querySelectorAll('[data-toggle-target]').forEach(btn => {
        if (btn.dataset.toggleBound) return;
        btn.dataset.toggleBound = '1';
        btn.addEventListener('click', () => {
            const targetId = btn.getAttribute('data-toggle-target');
            const target = targetId ? document.getElementById(targetId) : null;
            if (!target) return;
            const willOpen = target.hidden;
            target.hidden = !willOpen;
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            btn.classList.toggle('is-open', willOpen);
            if (willOpen) {
                const input = target.querySelector('input, select, textarea');
                if (input) input.focus();
            }
        });
    });
}

/**
 * Interactive Candidate Registration Controls:
 * Work Status (Experienced / Fresher), Resume upload preview, Outside India, City suggestions & Job preferences
 */
function initCandidateWorkStatusControls() {
    const form = document.getElementById('candidateRegisterForm');
    if (!form) return;

    const radios = form.querySelectorAll('input[name="work_status"]');
    const detailsWrap = document.getElementById('workStatusDetailsWrap');
    const expYearsGroup = document.getElementById('expYearsGroup');
    const resumeFieldGroup = document.getElementById('resumeFieldGroup');
    const fresherResumeToggleWrap = document.getElementById('fresherResumeToggleWrap');
    const toggleFresherResumeBtn = document.getElementById('toggleFresherResume');
    const cityReqStar = document.getElementById('cityReqStar');
    const cityOptTag = document.getElementById('cityOptTag');
    const cityInput = document.getElementById('currentCityInput');
    const outsideIndiaCheck = document.getElementById('outsideIndiaCheck');
    const citySuggestionsBox = document.getElementById('citySuggestionsBox');
    const workStatusError = document.getElementById('workStatusError');
    const currentCityError = document.getElementById('currentCityError');

    const resumeInput = document.getElementById('candidateResumeInput');
    const resumeChip = document.getElementById('resumeSelectedChip');
    const resumeNameEl = document.getElementById('resumeSelectedName');
    const resumeClearBtn = document.getElementById('resumeClearBtn');
    const resumeClientError = document.getElementById('resumeClientError');
    const submitBtn = document.getElementById('candidateSubmitBtn');
    const maxResumeMb = parseInt(submitBtn?.getAttribute('data-max-resume-mb') || '5', 10) || 5;

    let fresherResumeOpen = false;

    const getSelectedStatus = () => {
        const checked = form.querySelector('input[name="work_status"]:checked');
        return checked ? checked.value : '';
    };

    const syncWorkStatusUI = () => {
        const status = getSelectedStatus();
        form.querySelectorAll('.auth-work-card').forEach(card => {
            const inp = card.querySelector('input[type="radio"]');
            card.classList.toggle('is-selected', Boolean(inp && inp.checked));
        });

        if (!detailsWrap) return;
        if (!status) {
            detailsWrap.hidden = true;
            return;
        }

        detailsWrap.hidden = false;
        if (workStatusError) workStatusError.hidden = true;

        const isExp = status === 'experienced';
        const hasChosenResume = Boolean(resumeInput && resumeInput.files && resumeInput.files.length > 0);

        if (expYearsGroup) expYearsGroup.hidden = !isExp;
        if (resumeFieldGroup) {
            resumeFieldGroup.hidden = !isExp && !fresherResumeOpen && !hasChosenResume;
        }
        if (fresherResumeToggleWrap) {
            fresherResumeToggleWrap.hidden = isExp || fresherResumeOpen || hasChosenResume;
        }
        if (cityReqStar) cityReqStar.hidden = isExp;
        if (cityOptTag) cityOptTag.hidden = !isExp;
        if (cityInput) {
            cityInput.required = !isExp;
        }
    };

    radios.forEach(r => r.addEventListener('change', syncWorkStatusUI));

    if (toggleFresherResumeBtn) {
        toggleFresherResumeBtn.addEventListener('click', () => {
            fresherResumeOpen = true;
            syncWorkStatusUI();
        });
    }

    // Outside India toggle updates city input semantics & hides Indian city suggestions
    const syncCityOutsideState = () => {
        const isOutside = Boolean(outsideIndiaCheck && outsideIndiaCheck.checked);
        if (citySuggestionsBox) {
            citySuggestionsBox.hidden = isOutside;
        }
        if (cityInput) {
            cityInput.placeholder = isOutside ? 'Mention your city & country' : 'Mention the city you live in';
        }
    };

    if (outsideIndiaCheck) {
        outsideIndiaCheck.addEventListener('change', syncCityOutsideState);
    }

    // City suggestion pills
    const cityPills = form.querySelectorAll('.auth-suggestion-pill');
    const syncCityPillActive = () => {
        const curVal = (cityInput?.value || '').trim().toLowerCase();
        cityPills.forEach(pill => {
            const pCity = (pill.getAttribute('data-city') || '').trim().toLowerCase();
            pill.classList.toggle('is-active', curVal !== '' && curVal === pCity);
        });
    };

    cityPills.forEach(pill => {
        pill.addEventListener('click', () => {
            const val = pill.getAttribute('data-city') || '';
            if (outsideIndiaCheck && outsideIndiaCheck.checked) {
                outsideIndiaCheck.checked = false;
                syncCityOutsideState();
            }
            if (cityInput) {
                cityInput.value = val;
                cityInput.classList.remove('is-invalid');
            }
            if (currentCityError) currentCityError.hidden = true;
            syncCityPillActive();
        });
    });

    if (cityInput) {
        cityInput.addEventListener('input', () => {
            if (currentCityError && cityInput.value.trim() !== '') {
                currentCityError.hidden = true;
                cityInput.classList.remove('is-invalid');
            }
            syncCityPillActive();
        });
    }

    // Resume file preview & client-side guard
    const showResumeErr = (msg) => {
        if (!resumeClientError) return;
        const span = resumeClientError.querySelector('span');
        if (span) span.textContent = msg;
        resumeClientError.hidden = !msg;
    };

    const clearResume = () => {
        if (resumeInput) resumeInput.value = '';
        if (resumeChip) resumeChip.hidden = true;
        if (resumeNameEl) resumeNameEl.textContent = '';
        showResumeErr('');
        syncWorkStatusUI();
    };

    if (resumeInput) {
        resumeInput.addEventListener('change', () => {
            showResumeErr('');
            const file = resumeInput.files && resumeInput.files[0];
            if (!file) {
                clearResume();
                return;
            }
            const ext = (file.name.split('.').pop() || '').toLowerCase();
            if (!['pdf', 'doc', 'docx'].includes(ext)) {
                clearResume();
                showResumeErr('Please select a valid PDF, DOC, or DOCX resume file.');
                return;
            }
            if (file.size > maxResumeMb * 1024 * 1024) {
                clearResume();
                showResumeErr(`Resume file size must be ${maxResumeMb} MB or smaller.`);
                return;
            }
            if (resumeNameEl) resumeNameEl.textContent = file.name;
            if (resumeChip) resumeChip.hidden = false;
        });
    }

    if (resumeClearBtn) {
        resumeClearBtn.addEventListener('click', clearResume);
    }

    // Sync pill choices for work mode & categories (cap categories at 5)
    const catCheckboxes = form.querySelectorAll('input[name="preferred_categories[]"]');
    const syncChoicePills = () => {
        form.querySelectorAll('.auth-choice-pill').forEach(pill => {
            const inp = pill.querySelector('input');
            pill.classList.toggle('is-active', Boolean(inp && inp.checked));
        });
    };

    catCheckboxes.forEach(cb => {
        cb.addEventListener('change', () => {
            const checkedCount = form.querySelectorAll('input[name="preferred_categories[]"]:checked').length;
            if (checkedCount > 5) {
                cb.checked = false;
            }
            syncChoicePills();
        });
    });

    form.querySelectorAll('input[name="work_mode_preference"]').forEach(rb => {
        rb.addEventListener('change', syncChoicePills);
    });

    const termsAgreed = document.getElementById('termsAgreed');
    const termsError = document.getElementById('termsError');

    if (termsAgreed) {
        termsAgreed.addEventListener('change', () => {
            if (termsError && termsAgreed.checked) termsError.hidden = true;
        });
    }

    // Clean inline validation before form submit
    form.addEventListener('submit', (e) => {
        if (termsAgreed && !termsAgreed.checked) {
            e.preventDefault();
            if (termsError) termsError.hidden = false;
            termsAgreed.focus();
            termsAgreed.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const status = getSelectedStatus();
        if (!status) {
            e.preventDefault();
            if (workStatusError) workStatusError.hidden = false;
            const targetRadio = document.getElementById('workStatusExperienced');
            targetRadio?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        if (status === 'fresher' && cityInput && cityInput.value.trim() === '') {
            e.preventDefault();
            if (currentCityError) currentCityError.hidden = false;
            cityInput.classList.add('is-invalid');
            cityInput.focus();
            cityInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    });

    syncWorkStatusUI();
    syncCityOutsideState();
    syncCityPillActive();
    syncChoicePills();
}
