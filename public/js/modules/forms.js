/**
 * NexHire - Forms, Validation & Auto-Save Module
 * Submit protection, async AJAX form submission, animated success & error handling,
 * password toggles, pre-upload image compression, and draft auto-saving.
 */
(function (root, factory) {
    if (typeof define === 'function' && define.amd) {
        define([], factory);
    } else if (typeof module === 'object' && module.exports) {
        module.exports = factory();
    } else {
        factory();
    }
}(typeof self !== 'undefined' ? self : this, function () {
    'use strict';

    function escapeHtml(str) {
        if (typeof window.escapeHtml === 'function') return window.escapeHtml(str);
        if (!str && str !== 0) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /**
     * Universal Accessible Toggle Password Visibility Controller
     */
    const togglePassword = function (inputOrId, btn) {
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
                if (nextType === 'text') {
                    icon.className = 'fas fa-eye-slash';
                } else {
                    icon.className = 'fas fa-eye';
                }
            }

            const newLabel = nextType === 'text' ? 'Hide password' : 'Show password';
            btn.setAttribute('aria-label', newLabel);
            btn.setAttribute('title', newLabel);
            btn.setAttribute('aria-pressed', nextType === 'text' ? 'true' : 'false');
        }

        // Accessible live region announcement
        const announcer = document.getElementById('a11y-status-announcer');
        if (announcer) {
            announcer.textContent = nextType === 'text' ? 'Password shown' : 'Password hidden';
        }

        // Maintain cursor position at end of input
        try {
            if (document.activeElement === input) {
                const valLen = input.value.length;
                input.setSelectionRange(valLen, valLen);
            }
        } catch (e) { }

        input.dispatchEvent(new CustomEvent('password:toggled', { detail: { type: nextType }, bubbles: true }));
    };

    /**
     * Global Password Visibility Toggles & Auto-Mount Scanner
     */
    function initPasswordVisibilityToggles() {
        // 1. Delegated click listener for declarative password toggles
        document.addEventListener('click', function (e) {
            const toggleBtn = e.target.closest('.password-toggle, [data-toggle="password"]');
            if (!toggleBtn) return;

            e.preventDefault();

            let input = null;
            if (toggleBtn.dataset.target) {
                input = document.querySelector(toggleBtn.dataset.target);
            } else {
                const container = toggleBtn.closest('.password-toggle-wrapper, .input-icon, .form-group, .field-wrap, .input-wrap');
                if (container) {
                    input = container.querySelector('input');
                }
            }

            if (!input && toggleBtn.previousElementSibling && (toggleBtn.previousElementSibling.tagName === 'INPUT')) {
                input = toggleBtn.previousElementSibling;
            }

            if (input) {
                togglePassword(input, toggleBtn);
            }
        });

        // 2. Auto-mount password visibility toggle for inputs lacking one
        function attachPasswordVisibilityToggles() {
            const pwdInputs = document.querySelectorAll('input[type="password"]:not([data-no-toggle="true"])');
            pwdInputs.forEach(input => {
                if (input.dataset.hasToggle === 'true') return;

                const parent = input.parentElement;
                const existingBtn = parent ? parent.querySelector('.password-toggle, .btn-toggle-pw, .pw-toggle-btn, [data-toggle="password"], button[aria-label*="password" i], button[aria-label*="visibility" i], button[data-csp-click*="toggle" i]') : null;
                if (existingBtn) {
                    input.dataset.hasToggle = 'true';
                    return;
                }

                let wrapper = parent;
                if (!wrapper.classList.contains('input-icon') && !wrapper.classList.contains('password-toggle-wrapper')) {
                    wrapper = document.createElement('div');
                    wrapper.className = 'password-toggle-wrapper';
                    input.parentNode.insertBefore(wrapper, input);
                    wrapper.appendChild(input);
                }

                const toggleBtn = document.createElement('button');
                toggleBtn.type = 'button';
                toggleBtn.className = 'password-toggle';
                toggleBtn.setAttribute('aria-label', 'Show password');
                toggleBtn.setAttribute('aria-pressed', 'false');
                toggleBtn.setAttribute('title', 'Show password');
                toggleBtn.setAttribute('tabindex', '0');
                toggleBtn.innerHTML = '<i class="fas fa-eye"></i>';

                toggleBtn.addEventListener('click', function (e) {
                    e.preventDefault();
                    togglePassword(input, toggleBtn);
                });

                wrapper.appendChild(toggleBtn);
                input.classList.add('has-toggle');
                input.dataset.hasToggle = 'true';
            });
        }

        attachPasswordVisibilityToggles();
        window.attachPasswordVisibilityToggles = attachPasswordVisibilityToggles;
    }

    /**
     * Global Form Submit Protection (delegates to shared app.js initializer when loaded)
     * plus dedicated handler for [data-ajax-form="true"] forms.
     */
    function initFormSubmitProtection() {
        if (typeof window.initGlobalFormSubmitProtection === 'function') {
            window.initGlobalFormSubmitProtection();
        } else if (!window._formSubmitProtectionInitialized) {
            window._formSubmitProtectionInitialized = true;
            document.addEventListener('submit', function (e) {
                const form = e.target;
                if (!(form instanceof HTMLFormElement)) return;
                if (e.defaultPrevented || form.getAttribute('target') === '_blank') return;
                const method = (form.getAttribute('method') || form.method || 'GET').toUpperCase();
                if (method === 'GET' || form.dataset.allowDuplicateSubmit === 'true' || form.dataset.ajaxForm === 'true') return;
                if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
                if (form.dataset.submitting === 'true') {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    return;
                }
                form.dataset.submitting = 'true';
                queueMicrotask(() => {
                    if (e.defaultPrevented) delete form.dataset.submitting;
                });
            });
        }

        if (window._ajaxFormHandlerInitialized) return;
        window._ajaxFormHandlerInitialized = true;

        // Auto-bind AJAX forms decorated with data-ajax-form="true"
        document.addEventListener('submit', async function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement) || form.dataset.ajaxForm !== 'true') return;
            if (e.defaultPrevented) return;
            if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
            e.preventDefault();
            if (form.dataset.submitting === 'true') return;
            form.dataset.submitting = 'true';

            const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
            const originalHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('btn-loading');
                if (submitBtn.tagName === 'BUTTON') {
                    submitBtn.innerHTML = '<span class="spinner-btn"></span> Sending...';
                }
            }

            try {
                const formData = new FormData(form);
                const response = await fetch(form.action || window.location.href, {
                    method: (form.method || 'POST').toUpperCase(),
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json'
                    },
                    body: formData
                });

                const data = await response.json().catch(() => null);
                if (response.ok && data && (data.success !== false)) {
                    const ajaxDraftKey = form.getAttribute('data-autosave');
                    if (ajaxDraftKey && window.AppState && typeof window.AppState.clearDraft === 'function') {
                        window.AppState.clearDraft(ajaxDraftKey);
                    }
                    try { sessionStorage.removeItem('nh_pending_draft_clear'); } catch (e) {}
                    const existingBanner = form.querySelector('.nh-draft-restore-banner');
                    if (existingBanner) existingBanner.remove();
                    if (submitBtn) {
                        setButtonSuccess(submitBtn, 'Success!', 1500);
                    }
                    showFormSuccess(form, {
                        title: data.title || form.dataset.successTitle || 'Success!',
                        message: data.message || form.dataset.successMessage || 'Your submission was received successfully.',
                        referenceId: data.reference_id || data.id || null,
                        actionText: form.dataset.actionText || null,
                        actionUrl: form.dataset.actionUrl || null,
                    });
                } else {
                    if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
                    let errMsg = data?.error || data?.message || 'Submission failed. Please check the form and try again.';
                    if ((response.status === 419 || response.status === 401 || response.status === 403) && form.hasAttribute('data-autosave')) {
                        errMsg += ' Your typed draft has been preserved locally so you will not lose your work.';
                    }
                    showFormAlertSuccess(form, 'Submission Error', errMsg, 'error');
                    if (submitBtn) {
                        submitBtn.disabled = false;
                        submitBtn.classList.remove('btn-loading');
                        if (submitBtn.tagName === 'BUTTON') submitBtn.innerHTML = originalHtml;
                    }
                }
            } catch (err) {
                console.error('[Form Submit] AJAX error:', err);
                if (typeof window.nexhireResetCaptchas === 'function') window.nexhireResetCaptchas();
                showFormAlertSuccess(form, 'Error', 'A network error occurred. Please try again.', 'error');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('btn-loading');
                    if (submitBtn.tagName === 'BUTTON') submitBtn.innerHTML = originalHtml;
                }
            } finally {
                delete form.dataset.submitting;
            }
        });
    }

    /**
     * Universal Form Success State Controller
     */
    function showFormSuccess(formOrSelector, options = {}) {
        const form = typeof formOrSelector === 'string' ? document.querySelector(formOrSelector) : formOrSelector;
        if (!form) return null;

        const opts = {
            title: options.title || 'Success!',
            message: options.message || 'Your submission was received successfully.',
            referenceId: options.referenceId || null,
            resetBtnText: options.resetBtnText !== undefined ? options.resetBtnText : 'Submit Another Response',
            actionText: options.actionText || null,
            actionUrl: options.actionUrl || null,
            onReset: typeof options.onReset === 'function' ? options.onReset : null,
            autoResetMs: options.autoResetMs || 0,
            replaceForm: options.replaceForm !== false, // default true
        };

        // Remove any existing success state container for this form
        const existing = form.parentElement ? form.parentElement.querySelector('.form-success-state') : null;
        if (existing) existing.remove();

        // Create success state element
        const successCard = document.createElement('div');
        successCard.className = 'form-success-state';
        successCard.setAttribute('role', 'status');
        successCard.setAttribute('aria-live', 'polite');
        successCard.setAttribute('tabindex', '-1');

        let detailsHtml = '';
        if (opts.referenceId) {
            detailsHtml = `
                <div class="form-success-details">
                    <div class="form-success-detail-item">
                        <i class="fas fa-hashtag" aria-hidden="true"></i> <span>Reference: <strong>${escapeHtml(String(opts.referenceId))}</strong></span>
                    </div>
                    <div class="form-success-detail-item">
                        <i class="fas fa-check-circle" aria-hidden="true"></i> <span>Status: Confirmed</span>
                    </div>
                </div>`;
        }

        let actionsHtml = '';
        if (opts.resetBtnText) {
            actionsHtml += `<button type="button" class="btn btn-primary form-success-reset-btn"><i class="fas fa-redo" aria-hidden="true"></i> ${escapeHtml(opts.resetBtnText)}</button>`;
        }
        if (opts.actionText && opts.actionUrl) {
            actionsHtml += `<a href="${escapeHtml(opts.actionUrl)}" class="btn btn-outline form-success-action-btn">${escapeHtml(opts.actionText)}</a>`;
        }

        successCard.innerHTML = `
            <div class="form-success-icon-wrap">
                <div class="form-success-icon-ring"></div>
                <div class="form-success-icon"><i class="fas fa-check" aria-hidden="true"></i></div>
            </div>
            <h3 class="form-success-title">${escapeHtml(opts.title)}</h3>
            <p class="form-success-desc">${escapeHtml(opts.message)}</p>
            ${detailsHtml}
            ${actionsHtml ? `<div class="form-success-actions">${actionsHtml}</div>` : ''}
        `;

        // Announce to screen readers
        const announcer = document.getElementById('a11y-status-announcer');
        if (announcer) {
            announcer.textContent = `${opts.title} ${opts.message}`;
        }

        if (opts.replaceForm) {
            form.style.display = 'none';
            form.after(successCard);
        } else {
            form.prepend(successCard);
        }

        // Interactive reset button
        const resetBtn = successCard.querySelector('.form-success-reset-btn');
        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                successCard.remove();
                form.style.display = '';
                form.reset();
                form.dataset.submitting = 'false';
                // Restore submit button
                const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('btn-loading', 'btn-success-state');
                }
                if (opts.onReset) opts.onReset(form);
                // Focus first input
                const firstInput = form.querySelector('input:not([type="hidden"]), textarea, select');
                if (firstInput) firstInput.focus();
            });
        }

        // Auto reset timer if configured
        if (opts.autoResetMs > 0) {
            setTimeout(() => {
                if (resetBtn) resetBtn.click();
            }, opts.autoResetMs);
        }

        // Focus success card for accessibility
        successCard.focus();
        return successCard;
    }

    // Global delegated event listener for form success state reset buttons
    document.addEventListener('click', function (e) {
        const resetBtn = e.target.closest('.form-success-reset-btn, [data-action="reset-form-success"]');
        if (!resetBtn) return;

        const successCard = resetBtn.closest('.form-success-state');
        if (!successCard) return;

        const form = successCard.previousElementSibling?.tagName === 'FORM'
            ? successCard.previousElementSibling
            : successCard.closest('form') || successCard.parentElement?.querySelector('form');

        if (form) {
            successCard.remove();
            form.style.display = '';
            form.reset();
            form.dataset.submitting = 'false';
            const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.classList.remove('btn-loading', 'btn-success-state');
            }
            const firstInput = form.querySelector('input:not([type="hidden"]), textarea, select');
            if (firstInput) firstInput.focus();
        }
    });

    function setButtonSuccess(buttonOrSelector, text = 'Success!', durationMs = 2500) {
        const btn = typeof buttonOrSelector === 'string' ? document.querySelector(buttonOrSelector) : buttonOrSelector;
        if (!btn) return;

        if (!btn.dataset.originalHtml) {
            btn.dataset.originalHtml = btn.innerHTML;
        }

        btn.classList.add('btn-success-state');
        btn.innerHTML = `<i class="fas fa-check" aria-hidden="true"></i> ${escapeHtml(text)}`;

        if (btn._successTimer) clearTimeout(btn._successTimer);
        btn._successTimer = setTimeout(() => {
            btn.classList.remove('btn-success-state');
            if (btn.dataset.originalHtml) {
                btn.innerHTML = btn.dataset.originalHtml;
                delete btn.dataset.originalHtml;
            }
        }, durationMs);
    }

    function showFormAlertSuccess(formOrSelector, title, message, type = 'success') {
        const form = typeof formOrSelector === 'string' ? document.querySelector(formOrSelector) : formOrSelector;
        if (!form) return;

        const existing = form.querySelector('.form-alert');
        if (existing) existing.remove();

        const alert = document.createElement('div');
        alert.className = `form-alert form-alert-${type}`;
        alert.setAttribute('role', 'alert');
        alert.setAttribute('aria-live', 'polite');

        const iconClass = type === 'success' ? 'fas fa-check-circle' :
                          type === 'error' ? 'fas fa-exclamation-circle' :
                          type === 'warning' ? 'fas fa-exclamation-triangle' : 'fas fa-info-circle';

        alert.innerHTML = `
            <div class="form-alert-icon"><i class="${iconClass}" aria-hidden="true"></i></div>
            <div class="form-alert-content">
                ${title ? `<div class="form-alert-title">${escapeHtml(title)}</div>` : ''}
                <div class="form-alert-message">${escapeHtml(message)}</div>
            </div>
            <button type="button" class="form-alert-close" aria-label="Dismiss alert">&times;</button>
        `;

        alert.querySelector('.form-alert-close').addEventListener('click', () => alert.remove());
        form.insertBefore(alert, form.firstChild);

        alert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function markFieldsValid(formOrSelector, fields = []) {
        const form = typeof formOrSelector === 'string' ? document.querySelector(formOrSelector) : formOrSelector;
        if (!form) return;

        const selector = fields.length > 0
            ? fields.map(f => `[name="${f}"], #${f}`).join(', ')
            : 'input:not([type="hidden"]), select, textarea';

        form.querySelectorAll(selector).forEach(input => {
            input.classList.remove('is-invalid');
            input.classList.add('is-valid');
            const feedback = input.parentNode.querySelector('.invalid-feedback');
            if (feedback) feedback.remove();
        });
    }

    function showFormErrors(formOrSelector, errors = {}, options = {}) {
        const form = typeof formOrSelector === 'string' ? document.querySelector(formOrSelector) : formOrSelector;
        if (!form) return;

        clearFormErrors(form);

        const errorEntries = Array.isArray(errors)
            ? errors.map(msg => ({ field: null, message: msg }))
            : Object.entries(errors).map(([field, msg]) => ({
                field,
                message: Array.isArray(msg) ? msg[0] : msg
            }));

        let firstInvalidField = null;

        errorEntries.forEach(({ field, message }) => {
            if (!field) return;

            let input = form.querySelector(`[name="${field}"]`) ||
                        form.querySelector(`[name="${field}[]"]`) ||
                        form.querySelector(`#${field}`) ||
                        form.querySelector(`#contact_${field}`);

            if (input) {
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');

                const feedbackId = `${input.id || field}-error-feedback`;
                input.setAttribute('aria-describedby', feedbackId);

                let feedback = input.parentNode.querySelector('.invalid-feedback');
                if (!feedback) {
                    feedback = document.createElement('div');
                    feedback.className = 'invalid-feedback';
                    feedback.id = feedbackId;
                    feedback.setAttribute('role', 'alert');
                    input.parentNode.appendChild(feedback);
                }
                feedback.innerHTML = `<i class="fas fa-exclamation-circle" aria-hidden="true"></i> ${escapeHtml(message)}`;

                const clearHandler = function () {
                    input.classList.remove('is-invalid');
                    input.removeAttribute('aria-invalid');
                    if (feedback && feedback.parentNode) {
                        feedback.parentNode.removeChild(feedback);
                    }
                    input.removeEventListener('input', clearHandler);
                    input.removeEventListener('change', clearHandler);
                };
                input.addEventListener('input', clearHandler);
                input.addEventListener('change', clearHandler);

                if (!firstInvalidField) {
                    firstInvalidField = input;
                }
            }
        });

        if (errorEntries.length > 0) {
            const alertBanner = document.createElement('div');
            alertBanner.className = 'form-alert form-alert-error';
            alertBanner.setAttribute('role', 'alert');
            alertBanner.setAttribute('aria-live', 'assertive');

            let listHtml = '';
            errorEntries.forEach(({ field, message }) => {
                listHtml += `<li><button type="button" class="form-error-jump-link" data-jump-field="${escapeHtml(field || '')}">${escapeHtml(message)}</button></li>`;
            });

            alertBanner.innerHTML = `
                <div class="form-alert-icon"><i class="fas fa-exclamation-circle"></i></div>
                <div class="form-alert-content">
                    <div class="form-alert-title">Please correct the highlighted errors</div>
                    <ul class="form-error-list">${listHtml}</ul>
                </div>
                <button type="button" class="form-alert-close" aria-label="Dismiss alert">&times;</button>
            `;

            alertBanner.querySelectorAll('.form-error-jump-link').forEach(btn => {
                btn.addEventListener('click', (e) => {
                    e.preventDefault();
                    const targetField = btn.getAttribute('data-jump-field');
                    const targetInput = form.querySelector(`[name="${targetField}"]`) ||
                                        form.querySelector(`#${targetField}`) ||
                                        form.querySelector(`#contact_${targetField}`);
                    if (targetInput) {
                        targetInput.focus();
                    }
                });
            });

            alertBanner.querySelector('.form-alert-close').addEventListener('click', () => {
                alertBanner.remove();
            });

            form.insertBefore(alertBanner, form.firstChild);
        }

        if (firstInvalidField) {
            firstInvalidField.focus();
        }

        const announcer = document.getElementById('a11y-status-announcer') || (typeof window.createToastContainer === 'function' ? window.createToastContainer() : null);
        if (announcer) {
            announcer.textContent = 'Form submission error: Please correct the highlighted errors.';
        }
    }

    function clearFormErrors(formOrSelector) {
        const form = typeof formOrSelector === 'string' ? document.querySelector(formOrSelector) : formOrSelector;
        if (!form) return;

        form.querySelectorAll('.is-invalid').forEach(el => {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });

        form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
        form.querySelectorAll('.form-alert-error').forEach(el => el.remove());
    }

    function setButtonError(button, text = 'Error', duration = 2000) {
        if (!button) return;
        const originalHtml = button.innerHTML;
        button.classList.add('btn-error-state');
        button.innerHTML = `<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ${escapeHtml(text)}`;
        button.disabled = true;

        setTimeout(() => {
            button.classList.remove('btn-error-state');
            button.innerHTML = originalHtml;
            button.disabled = false;
        }, duration);
    }

    /**
     * Universal Client-Side Image Compression Engine
     */
    const compressImageFile = async function (file, maxDimension = 1200, quality = 0.82) {
        if (!file || !file.type.startsWith('image/') || file.type === 'image/svg+xml' || file.type === 'image/gif') {
            return file;
        }
        if (file.size < 150 * 1024) {
            return file;
        }

        return new Promise((resolve) => {
            const reader = new FileReader();
            reader.onload = function (e) {
                const img = new Image();
                img.onload = function () {
                    let width = img.width;
                    let height = img.height;

                    if (width > maxDimension || height > maxDimension) {
                        if (width > height) {
                            height = Math.round(height * (maxDimension / width));
                            width = maxDimension;
                        } else {
                            width = Math.round(width * (maxDimension / height));
                            height = maxDimension;
                        }
                    }

                    const canvas = document.createElement('canvas');
                    canvas.width = width;
                    canvas.height = height;
                    const ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    const exportFormat = 'image/webp';
                    canvas.toBlob((blob) => {
                        if (blob && blob.size < file.size) {
                            const newName = file.name.replace(/\.[^/.]+$/, "") + ".webp";
                            const compressed = new File([blob], newName, {
                                type: exportFormat,
                                lastModified: Date.now()
                            });
                            resolve(compressed);
                        } else {
                            resolve(file);
                        }
                    }, exportFormat, quality);
                };
                img.onerror = function () {
                    resolve(file);
                };
                img.src = e.target.result;
            };
            reader.onerror = function () {
                resolve(file);
            };
            reader.readAsDataURL(file);
        });
    };

    // Global file input image compression listener
    document.addEventListener('change', async function (e) {
        const input = e.target;
        if (input && input.type === 'file' && input.files && input.files[0]) {
            const file = input.files[0];
            const isImage = file.type.startsWith('image/') || /\.(jpg|jpeg|png|webp)$/i.test(file.name);
            if (!isImage || file.size < 200 * 1024) return;
            if (input.dataset.noCompress === 'true') return;

            let maxDim = 1600;
            const nameAttr = (input.name || '').toLowerCase();
            const idAttr = (input.id || '').toLowerCase();
            if (nameAttr.includes('avatar') || nameAttr.includes('photo') || idAttr.includes('avatar')) {
                maxDim = 600;
            } else if (nameAttr.includes('logo') || idAttr.includes('logo')) {
                maxDim = 800;
            }

            try {
                const originalKb = (file.size / 1024).toFixed(0);
                const compressed = await compressImageFile(file, maxDim, 0.82);
                if (compressed && compressed.size < file.size) {
                    if (window.DataTransfer) {
                        const dt = new DataTransfer();
                        dt.items.add(compressed);
                        input.files = dt.files;
                        const compressedKb = (compressed.size / 1024).toFixed(0);
                        const pct = Math.round((1 - compressed.size / file.size) * 100);

                        const toast = document.createElement('div');
                        toast.className = 'image-compress-toast';
                        toast.innerHTML = `<i class="fas fa-check-circle" style="color:#00d9a5; margin-right:6px"></i> Image compressed: <strong>${originalKb}KB &rarr; ${compressedKb}KB (-${pct}%)</strong>`;
                        toast.style.cssText = 'position:fixed; bottom:20px; right:20px; background:#1e293b; color:#fff; padding:10px 16px; border-radius:10px; font-size:12.5px; z-index:99999; box-shadow:0 8px 24px rgba(0,0,0,0.3); border:1px solid rgba(255,255,255,0.1); display:flex; align-items:center;';
                        document.body.appendChild(toast);
                        setTimeout(() => toast.remove(), 3500);
                    }
                }
            } catch (err) {
                if (window.NEXHIRE_DEBUG || window.debugMode) { console.warn('[Image Compressor] Client compression fallback:', err); }
            }
        }
    });

    /**
     * Auto-Save Drafts on forms annotated with data-autosave="draftKey"
     */
    function escapeAttrSelector(str) {
        if (typeof CSS !== 'undefined' && typeof CSS.escape === 'function') {
            return CSS.escape(str);
        }
        return String(str).replace(/["\\]/g, '\\$&');
    }

    function isDraftSensitiveField(el) {
        const lower = (el.name || '').toLowerCase();
        return !el.name || el.disabled || el.type === 'password' || el.type === 'file'
            || lower === '_csrf_token' || lower === 'expected_updated_at' || lower === '_method'
            || lower.includes('token') || lower.includes('secret') || lower.includes('key')
            || lower.includes('password') || lower.includes('card') || lower.includes('cvv');
    }

    function collectFormDraft(form) {
        const formData = {};
        Array.from(form.elements).forEach(el => {
            if (isDraftSensitiveField(el)) return;
            if (el.type === 'radio') {
                if (el.checked) {
                    formData[el.name] = el.value;
                } else if (!(el.name in formData)) {
                    formData[el.name] = '';
                }
            } else if (el.type === 'checkbox') {
                formData[el.name] = Boolean(el.checked);
            } else {
                formData[el.name] = el.value;
            }
        });
        return formData;
    }

    function hasDraftDiff(current, baseline) {
        const keys = new Set([...Object.keys(current || {}), ...Object.keys(baseline || {})]);
        for (const k of keys) {
            if (JSON.stringify(current?.[k] ?? '') !== JSON.stringify(baseline?.[k] ?? '')) {
                return true;
            }
        }
        return false;
    }

    function applyDraftSnapshot(form, snapshot, onlyChangedFrom) {
        let appliedCount = 0;
        if (!snapshot || typeof snapshot !== 'object') return 0;
        Object.entries(snapshot).forEach(([name, val]) => {
            const nodes = form.querySelectorAll(`[name="${escapeAttrSelector(name)}"]`);
            if (!nodes.length) return;
            const first = nodes[0];
            if (isDraftSensitiveField(first)) return;

            if (onlyChangedFrom) {
                const baseVal = onlyChangedFrom[name] ?? '';
                if (first.type === 'checkbox') {
                    if (Boolean(val) === Boolean(baseVal)) return;
                } else {
                    if (val === undefined || val === null || String(val) === '' || String(val) === String(baseVal)) return;
                }
            }

            if (first.type === 'radio') {
                nodes.forEach(r => { r.checked = (r.value === String(val ?? '')); });
                appliedCount++;
            } else if (first.type === 'checkbox') {
                first.checked = Boolean(val);
                appliedCount++;
            } else if (first.tagName === 'SELECT') {
                const strVal = String(val ?? '');
                if (Array.from(first.options).some(opt => opt.value === strVal)) {
                    first.value = strVal;
                    appliedCount++;
                }
            } else {
                first.value = String(val ?? '');
                appliedCount++;
            }
        });
        return appliedCount;
    }

    function initFormAutoSave() {
        if (window.AppState && typeof window.AppState.reconcilePendingDraftClear === 'function') {
            window.AppState.reconcilePendingDraftClear();
        }
        const autoForms = document.querySelectorAll('form[data-autosave]');
        autoForms.forEach(form => {
            if (form.dataset.autosaveBound === '1') return;
            const draftKey = form.getAttribute('data-autosave');
            if (!draftKey) return;
            form.dataset.autosaveBound = '1';

            const initialSnapshot = collectFormDraft(form);
            let isApplyingDraft = false;

            if (window.AppState && typeof window.AppState.getDraft === 'function') {
                const saved = window.AppState.getDraft(draftKey);
                if (saved && typeof saved === 'object') {
                    isApplyingDraft = true;
                    const restoredCount = applyDraftSnapshot(form, saved, initialSnapshot);
                    isApplyingDraft = false;

                    if (restoredCount > 0) {
                        form.dispatchEvent(new CustomEvent('nh:draft-restored', {
                            bubbles: true,
                            detail: { draftKey, restoredCount }
                        }));
                        if (!form.querySelector('.nh-draft-restore-banner')) {
                            const banner = document.createElement('div');
                            banner.className = 'nh-draft-restore-banner';
                            banner.setAttribute('role', 'status');
                            banner.style.cssText = 'display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;margin-bottom:16px;border-radius:10px;background:rgba(79,70,229,0.08);border:1px solid rgba(79,70,229,0.28);font-size:13px;';
                            const msg = document.createElement('span');
                            msg.innerHTML = '<i class="fas fa-history nh-mr-6"></i> <strong>Unsaved draft restored</strong> — your previous unsaved edits were preserved.';
                            const discardBtn = document.createElement('button');
                            discardBtn.type = 'button';
                            discardBtn.className = 'btn btn-outline btn-xs nh-draft-discard-btn';
                            discardBtn.textContent = 'Discard Draft';
                            discardBtn.addEventListener('click', () => {
                                isApplyingDraft = true;
                                applyDraftSnapshot(form, initialSnapshot, null);
                                isApplyingDraft = false;
                                if (window.AppState && typeof window.AppState.clearDraft === 'function') {
                                    window.AppState.clearDraft(draftKey);
                                }
                                try { sessionStorage.removeItem('nh_pending_draft_clear'); } catch (e) {}
                                form.dispatchEvent(new CustomEvent('nh:draft-discarded', {
                                    bubbles: true,
                                    detail: { draftKey }
                                }));
                                banner.remove();
                            });
                            banner.appendChild(msg);
                            banner.appendChild(discardBtn);
                            form.insertBefore(banner, form.firstChild);
                        }
                    }
                }
            }

            const flushDraft = () => {
                if (isApplyingDraft || !window.AppState || typeof window.AppState.saveDraft !== 'function') return;
                const current = collectFormDraft(form);
                if (hasDraftDiff(current, initialSnapshot)) {
                    window.AppState.saveDraft(draftKey, current);
                } else if (typeof window.AppState.clearDraft === 'function') {
                    window.AppState.clearDraft(draftKey);
                }
            };

            let timer = null;
            form.addEventListener('input', () => {
                if (isApplyingDraft) return;
                clearTimeout(timer);
                timer = setTimeout(flushDraft, 350);
            });
            form.addEventListener('change', () => {
                if (isApplyingDraft) return;
                clearTimeout(timer);
                flushDraft();
            });

            form.addEventListener('submit', () => {
                clearTimeout(timer);
                flushDraft();
                if (!form.hasAttribute('data-ajax-form')) {
                    try {
                        sessionStorage.setItem('nh_pending_draft_clear', JSON.stringify({
                            key: draftKey,
                            ts: Date.now()
                        }));
                    } catch (e) {}
                }
            });
        });
    }

    // Export to global scope
    window.showFormSuccess = showFormSuccess;
    window.setButtonSuccess = setButtonSuccess;
    window.showFormAlertSuccess = showFormAlertSuccess;
    window.markFieldsValid = markFieldsValid;
    window.showFormErrors = showFormErrors;
    window.clearFormErrors = clearFormErrors;
    window.setButtonError = setButtonError;
    window.togglePassword = togglePassword;
    window.initPasswordVisibilityToggles = initPasswordVisibilityToggles;
    window.initFormSubmitProtection = initFormSubmitProtection;
    window.compressImageFile = compressImageFile;
    window.initFormAutoSave = initFormAutoSave;

    // Auto initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            initPasswordVisibilityToggles();
            initFormSubmitProtection();
            initFormAutoSave();
        });
    } else {
        initPasswordVisibilityToggles();
        initFormSubmitProtection();
        initFormAutoSave();
    }

    document.addEventListener('tab:loaded', () => {
        initPasswordVisibilityToggles();
        initFormSubmitProtection();
        initFormAutoSave();
    });

    return {
        showFormSuccess,
        setButtonSuccess,
        showFormAlertSuccess,
        markFieldsValid,
        showFormErrors,
        clearFormErrors,
        setButtonError,
        togglePassword,
        initPasswordVisibilityToggles,
        initFormSubmitProtection,
        compressImageFile,
        initFormAutoSave
    };
}));
