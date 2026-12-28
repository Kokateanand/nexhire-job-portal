/**
 * NexHire - Modals, Accessible Confirmations & Clipboard Engine Module
 * Accessible (WCAG 2.1 AA) focus-trapped dialogs, legacy confirm upgrade, and clipboard copy.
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
     * Universal Accessible Confirmation Modal Engine
     * Replaces native thread-blocking confirm() dialogs with an accessible, themed dialog.
     * Fully WCAG 2.1 AA compliant (focus trap, scroll lock, aria labels, esc dismissal).
     * Returns Promise<boolean> that resolves true on confirm, false on cancel/dismiss.
     */
    function confirmModal(options = {}) {
        if (typeof options === 'string') {
            options = { message: options };
        }

        return new Promise((resolve) => {
            const message = options.message || options.text || options.desc || 'Are you sure you want to proceed?';

            // Auto-detect type if not provided
            let type = options.type;
            if (!type) {
                const lower = (message + ' ' + (options.title || '')).toLowerCase();
                if (/\b(delete|remove|destroy|purge|revoke|reject|terminate|blacklist|ban|discard|erase|drop)\b/.test(lower)) {
                    type = 'danger';
                } else if (/\b(cancel|suspend|reset|deactivate|warning|caution|leave|unsaved|revert)\b/.test(lower)) {
                    type = 'warning';
                } else if (/\b(approve|publish|activate|accept|save|submit|success|restore|verify|complete)\b/.test(lower)) {
                    type = 'success';
                } else {
                    type = 'primary';
                }
            }

            // Title defaults
            let title = options.title;
            if (!title) {
                if (type === 'danger') title = 'Confirm Action';
                else if (type === 'warning') title = 'Warning';
                else if (type === 'success') title = 'Confirm Action';
                else title = 'Please Confirm';
            }

            // Action button texts
            const confirmText = options.confirmText || (
                type === 'danger' ? 'Delete' :
                type === 'warning' ? 'Proceed' :
                type === 'success' ? 'Approve' :
                'Confirm'
            );
            const cancelText = options.cancelText || 'Cancel';

            // FontAwesome icon class
            let iconClass = options.icon;
            if (!iconClass) {
                if (type === 'danger') iconClass = 'fas fa-exclamation-triangle';
                else if (type === 'warning') iconClass = 'fas fa-exclamation-circle';
                else if (type === 'success') iconClass = 'fas fa-check-circle';
                else iconClass = 'fas fa-question-circle';
            }

            // Remove any stale confirmation modal
            const existing = document.getElementById('nexhireConfirmModal');
            if (existing) {
                existing.remove();
            }

            // Remember active element to restore focus on dismiss (WCAG 2.1 AA)
            const previousActiveElement = document.activeElement;

            // Build overlay element
            const overlay = document.createElement('div');
            overlay.id = 'nexhireConfirmModal';
            overlay.className = 'confirm-modal-overlay';
            overlay.setAttribute('role', 'dialog');
            overlay.setAttribute('aria-modal', 'true');
            overlay.setAttribute('aria-labelledby', 'nexhireConfirmModalTitle');
            overlay.setAttribute('aria-describedby', 'nexhireConfirmModalDesc');

            overlay.innerHTML = `
                <div class="confirm-modal-card" role="document">
                    <button type="button" class="confirm-modal-close" id="nexhireConfirmModalCloseBtn" aria-label="Close dialog">
                        <i class="fas fa-times" aria-hidden="true"></i>
                    </button>
                    <div class="confirm-modal-icon-wrap type-${type}">
                        <i class="${iconClass}" aria-hidden="true"></i>
                    </div>
                    <h3 class="confirm-modal-title" id="nexhireConfirmModalTitle">${escapeHtml(title)}</h3>
                    <div class="confirm-modal-desc" id="nexhireConfirmModalDesc">${escapeHtml(message)}</div>
                    <div class="confirm-modal-actions">
                        <button type="button" class="btn btn-cancel" id="nexhireConfirmCancelBtn">
                            ${escapeHtml(cancelText)}
                        </button>
                        <button type="button" class="btn btn-confirm-${type}" id="nexhireConfirmSubmitBtn">
                            ${escapeHtml(confirmText)}
                        </button>
                    </div>
                </div>
            `;

            document.body.appendChild(overlay);

            // Lock background scroll
            const originalOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            document.body.classList.add('confirm-modal-open');

            // Screen reader announcement
            let announcer = document.getElementById('a11y-status-announcer');
            if (announcer) {
                announcer.textContent = `Confirmation required: ${title}. ${message}`;
            }

            // Animate overlay in
            overlay.classList.add('active');

            const cancelBtn = overlay.querySelector('#nexhireConfirmCancelBtn');
            const confirmBtn = overlay.querySelector('#nexhireConfirmSubmitBtn');
            const closeBtn = overlay.querySelector('#nexhireConfirmModalCloseBtn');

            // Accessible focus management
            const focusTarget = (type === 'danger' && cancelBtn) ? cancelBtn : confirmBtn;
            if (focusTarget && typeof focusTarget.focus === 'function') {
                focusTarget.focus();
            }
            setTimeout(() => {
                if (focusTarget && document.activeElement !== focusTarget) {
                    try { focusTarget.focus(); } catch (e) {}
                }
            }, 30);

            let isClosed = false;
            function cleanup(confirmed) {
                if (isClosed) return;
                isClosed = true;

                overlay.classList.remove('active');
                document.body.style.overflow = originalOverflow;
                document.body.classList.remove('confirm-modal-open');
                document.removeEventListener('keydown', handleKeyDown);

                setTimeout(() => {
                    if (overlay.parentNode) {
                        overlay.parentNode.removeChild(overlay);
                    }
                    if (previousActiveElement && typeof previousActiveElement.focus === 'function') {
                        try { previousActiveElement.focus(); } catch (e) {}
                    }
                }, 250);

                if (confirmed) {
                    if (typeof options.onConfirm === 'function') {
                        try { options.onConfirm(); } catch (err) { console.error(err); }
                    }
                } else {
                    if (typeof options.onCancel === 'function') {
                        try { options.onCancel(); } catch (err) { console.error(err); }
                    }
                }

                resolve(confirmed);
            }

            confirmBtn.addEventListener('click', () => cleanup(true));
            cancelBtn.addEventListener('click', () => cleanup(false));
            closeBtn.addEventListener('click', () => cleanup(false));

            overlay.addEventListener('click', (e) => {
                if (e.target === overlay) {
                    cleanup(false);
                }
            });

            function handleKeyDown(e) {
                if (e.key === 'Escape') {
                    e.preventDefault();
                    cleanup(false);
                    return;
                }

                if (e.key === 'Tab') {
                    const focusables = Array.from(overlay.querySelectorAll('button:not([disabled]), [tabindex]:not([tabindex="-1"])'));
                    if (focusables.length === 0) return;
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];

                    if (e.shiftKey) {
                        if (document.activeElement === first || !overlay.contains(document.activeElement)) {
                            e.preventDefault();
                            last.focus();
                        }
                    } else {
                        if (document.activeElement === last || !overlay.contains(document.activeElement)) {
                            e.preventDefault();
                            first.focus();
                        }
                    }
                }
            }

            document.addEventListener('keydown', handleKeyDown);
        });
    }

    /**
     * Legacy confirmAction wrapper
     * Dispatches modern confirmModal and triggers callback if confirmed.
     */
    function confirmAction(message, callback, options = {}) {
        if (typeof options === 'string') options = { title: options };
        return confirmModal({
            message: message,
            onConfirm: callback,
            ...options
        });
    }

    /**
     * Universal Event Delegation for [data-confirm] and automatic upgrade of legacy inline confirms
     */
    function autoUpgradeLegacyConfirmations(root = document) {
        if (!root || !root.querySelectorAll) return;

        // Upgrade forms with onsubmit="return confirm('...')"
        const forms = root.querySelectorAll('form[onsubmit*="confirm("]');
        forms.forEach(form => {
            const attr = form.getAttribute('onsubmit');
            const match = attr && attr.match(/return\s+confirm\s*\(\s*(['"`])([\s\S]*?)\1\s*\)/);
            if (match && match[2]) {
                form.removeAttribute('onsubmit');
                form.setAttribute('data-confirm', match[2]);
            }
        });

        // Upgrade links or buttons with onclick="return confirm('...')"
        const clickables = root.querySelectorAll('a[onclick*="confirm("], button[onclick*="confirm("]');
        clickables.forEach(el => {
            const attr = el.getAttribute('onclick');
            const match = attr && attr.match(/return\s+confirm\s*\(\s*(['"`])([\s\S]*?)\1\s*\)/);
            if (match && match[2]) {
                el.removeAttribute('onclick');
                el.setAttribute('data-confirm', match[2]);
            }
        });
    }

    function initConfirmModalDelegation() {
        if (window._confirmModalDelegationInitialized) return;
        window._confirmModalDelegationInitialized = true;

        // Initial upgrade of legacy confirms
        autoUpgradeLegacyConfirmations(document);

        // Dynamic content observer for PJAX/tabs
        if (typeof MutationObserver !== 'undefined' && document.body) {
            const observer = new MutationObserver(mutations => {
                for (const mutation of mutations) {
                    if (mutation.addedNodes && mutation.addedNodes.length > 0) {
                        mutation.addedNodes.forEach(node => {
                            if (node.nodeType === 1) {
                                autoUpgradeLegacyConfirmations(node);
                            }
                        });
                    }
                }
            });
            observer.observe(document.body, { childList: true, subtree: true });
        }

        // Intercept clicks on [data-confirm]
        document.addEventListener('click', async function (e) {
            const trigger = e.target.closest('[data-confirm]');
            if (!trigger || trigger.tagName.toLowerCase() === 'form') return;

            if (trigger._isConfirmedAction) {
                trigger._isConfirmedAction = false;
                return;
            }

            e.preventDefault();
            e.stopPropagation();

            const message = trigger.getAttribute('data-confirm');
            const title = trigger.getAttribute('data-confirm-title');
            const type = trigger.getAttribute('data-confirm-type');
            const confirmText = trigger.getAttribute('data-confirm-text');
            const cancelText = trigger.getAttribute('data-confirm-cancel');
            const icon = trigger.getAttribute('data-confirm-icon');

            const confirmed = await confirmModal({
                message,
                title,
                type,
                confirmText,
                cancelText,
                icon
            });

            if (confirmed) {
                trigger._isConfirmedAction = true;
                if (trigger.tagName.toLowerCase() === 'a' && trigger.href) {
                    if (trigger.target === '_blank') {
                        window.open(trigger.href, '_blank');
                    } else {
                        window.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
                        window.location.href = trigger.href;
                    }
                } else if (trigger.type === 'submit' && trigger.form) {
                    trigger.form._isConfirmedSubmit = true;
                    if (!trigger.form.hasAttribute('data-ajax') && trigger.form.target !== '_blank') {
                        window.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
                    }
                    if (trigger.name) {
                        let hidden = trigger.form.querySelector(`input[name="${trigger.name}"][data-confirm-temp]`);
                        if (!hidden) {
                            hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = trigger.name;
                            hidden.setAttribute('data-confirm-temp', 'true');
                            trigger.form.appendChild(hidden);
                        }
                        hidden.value = trigger.value;
                    }
                    if (typeof trigger.form.requestSubmit === 'function') {
                        try {
                            trigger.form.requestSubmit(trigger);
                        } catch (err) {
                            trigger.form.submit();
                        }
                    } else {
                        trigger.form.submit();
                    }
                } else {
                    trigger.click();
                }
            }
        }, true);

        // Intercept submit on form[data-confirm]
        document.addEventListener('submit', async function (e) {
            const form = e.target;
            if (!form || !form.getAttribute) return;
            if (form._isConfirmedSubmit) {
                form._isConfirmedSubmit = false;
                return;
            }

            const confirmMsg = form.getAttribute('data-confirm');
            if (!confirmMsg) return;

            e.preventDefault();
            e.stopPropagation();

            const title = form.getAttribute('data-confirm-title');
            const type = form.getAttribute('data-confirm-type');
            const confirmText = form.getAttribute('data-confirm-text');
            const cancelText = form.getAttribute('data-confirm-cancel');
            const icon = form.getAttribute('data-confirm-icon');

            const confirmed = await confirmModal({
                message: confirmMsg,
                title,
                type,
                confirmText,
                cancelText,
                icon
            });

            if (confirmed) {
                form._isConfirmedSubmit = true;
                if (!form.hasAttribute('data-ajax') && form.target !== '_blank') {
                    window.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
                }
                form.submit();
            }
        }, true);
    }

    /**
     * Universal Accessible Copy to Clipboard Engine
     */
    const copyToClipboard = async function (text, triggerBtn = null, options = {}) {
        if (!text && text !== '') return false;
        const opts = Object.assign({
            successMessage: 'Copied to clipboard!',
            errorMessage: 'Failed to copy to clipboard.',
            timeout: 2000,
            silentToast: false,
        }, options);

        if (typeof triggerBtn === 'string') {
            triggerBtn = document.querySelector(triggerBtn);
        }

        let success = false;
        try {
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                success = true;
            } else {
                throw new Error('Clipboard API unavailable');
            }
        } catch (err) {
            // Fallback for older browsers or insecure contexts
            try {
                const textArea = document.createElement('textarea');
                textArea.value = text;
                textArea.style.position = 'fixed';
                textArea.style.top = '-9999px';
                textArea.style.left = '-9999px';
                textArea.style.fontSize = '16px';
                textArea.setAttribute('readonly', '');
                document.body.appendChild(textArea);

                // Cross-browser iOS Safari selection compatibility
                if (navigator.userAgent && /ipad|ipod|iphone/i.test(navigator.userAgent)) {
                    textArea.contentEditable = 'true';
                    textArea.readOnly = false;
                    const range = document.createRange();
                    range.selectNodeContents(textArea);
                    const sel = window.getSelection();
                    if (sel) {
                        sel.removeAllRanges();
                        sel.addRange(range);
                    }
                    textArea.setSelectionRange(0, 999999);
                } else {
                    textArea.focus();
                    textArea.select();
                }
                success = document.execCommand('copy');
                document.body.removeChild(textArea);
            } catch (fallbackErr) {
                console.error('Fallback copy failed:', fallbackErr);
                success = false;
            }
        }

        if (success) {
            if (triggerBtn) {
                if (!triggerBtn.dataset.originalHtml) {
                    triggerBtn.dataset.originalHtml = triggerBtn.innerHTML;
                }
                triggerBtn.classList.add('copied');

                // Find inner text or icon to swap cleanly
                const textSpan = triggerBtn.querySelector('span');
                const icon = triggerBtn.querySelector('i');

                if (textSpan) {
                    textSpan.dataset.origText = textSpan.textContent;
                    textSpan.textContent = 'Copied!';
                } else if (!icon && triggerBtn.children.length === 0) {
                    triggerBtn.textContent = 'Copied!';
                }

                if (icon) {
                    icon.dataset.origClass = icon.className;
                    icon.className = 'fas fa-check';
                }

                // Accessibility announcement
                const announcer = document.getElementById('a11y-status-announcer');
                if (announcer) {
                    announcer.textContent = opts.successMessage;
                }

                // Clear previous timeout if any
                if (triggerBtn._copyTimer) clearTimeout(triggerBtn._copyTimer);
                triggerBtn._copyTimer = setTimeout(() => {
                    triggerBtn.classList.remove('copied');
                    if (triggerBtn.dataset.originalHtml) {
                        triggerBtn.innerHTML = triggerBtn.dataset.originalHtml;
                        delete triggerBtn.dataset.originalHtml;
                    }
                }, opts.timeout);

                triggerBtn.dispatchEvent(new CustomEvent('copied', { detail: { text }, bubbles: true }));
            }

            if (!opts.silentToast && typeof window.showToast === 'function') {
                window.showToast(opts.successMessage, 'success');
            }
        } else {
            if (!opts.silentToast && typeof window.showToast === 'function') {
                window.showToast(opts.errorMessage, 'error');
            }
        }

        return success;
    };

    /**
     * Global Copy Button Handlers & Code Block Snip Mounts
     */
    function initCopyButtons() {
        // 1. Delegated click handler for declarative [data-copy] and [data-copy-target]
        document.addEventListener('click', function (e) {
            const copyTrigger = e.target.closest('[data-copy], [data-copy-target], .btn-copy, .copy-btn');
            if (!copyTrigger) return;

            // If it's a code block copy button, let its dedicated handler handle it
            if (copyTrigger.classList.contains('code-copy-btn')) return;

            let textToCopy = null;

            if (copyTrigger.hasAttribute('data-copy')) {
                textToCopy = copyTrigger.getAttribute('data-copy');
            } else if (copyTrigger.hasAttribute('data-copy-target')) {
                const targetSelector = copyTrigger.getAttribute('data-copy-target');
                const targetEl = document.querySelector(targetSelector);
                if (targetEl) {
                    textToCopy = targetEl.value !== undefined ? targetEl.value : targetEl.innerText;
                }
            } else if (copyTrigger.dataset.clipboardText) {
                textToCopy = copyTrigger.dataset.clipboardText;
            }

            if (textToCopy !== null) {
                e.preventDefault();
                const msg = copyTrigger.getAttribute('data-copy-success') || 'Copied to clipboard!';
                copyToClipboard(textToCopy, copyTrigger, { successMessage: msg });
            }
        });

        // 2. Auto-attach copy button to <pre><code> code blocks
        function attachCodeBlockCopyButtons() {
            const preBlocks = document.querySelectorAll('pre');
            preBlocks.forEach(pre => {
                if (pre.dataset.hasCopyBtn === 'true' || pre.closest('.no-copy')) return;

                // Check if already in wrapper
                let wrapper = pre.parentElement;
                if (!wrapper || !wrapper.classList.contains('code-block-wrapper')) {
                    wrapper = document.createElement('div');
                    wrapper.className = 'code-block-wrapper';
                    pre.parentNode.insertBefore(wrapper, pre);
                    wrapper.appendChild(pre);
                }

                const copyBtn = document.createElement('button');
                copyBtn.type = 'button';
                copyBtn.className = 'code-copy-btn';
                copyBtn.setAttribute('aria-label', 'Copy code to clipboard');
                copyBtn.setAttribute('title', 'Copy code');
                copyBtn.innerHTML = '<i class="far fa-copy"></i> <span>Copy</span>';

                copyBtn.addEventListener('click', () => {
                    const code = pre.querySelector('code') || pre;
                    const text = code.innerText || code.textContent || '';
                    copyToClipboard(text, copyBtn, {
                        successMessage: 'Code copied to clipboard!',
                        timeout: 2000
                    });
                });

                wrapper.appendChild(copyBtn);
                pre.dataset.hasCopyBtn = 'true';
            });
        }

        attachCodeBlockCopyButtons();
        window.attachCodeBlockCopyButtons = attachCodeBlockCopyButtons;
    }

    // Export to global scope
    window.confirmModal = confirmModal;
    window.confirmAction = confirmAction;
    window.autoUpgradeLegacyConfirmations = autoUpgradeLegacyConfirmations;
    window.initConfirmModalDelegation = initConfirmModalDelegation;
    window.copyToClipboard = copyToClipboard;
    window.copyText = copyToClipboard;
    window.initCopyButtons = initCopyButtons;

    // Auto initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            initConfirmModalDelegation();
            initCopyButtons();
        });
    } else {
        initConfirmModalDelegation();
        initCopyButtons();
    }

    document.addEventListener('tab:loaded', () => {
        initConfirmModalDelegation();
        initCopyButtons();
    });

    return {
        confirmModal,
        confirmAction,
        initConfirmModalDelegation,
        copyToClipboard,
        initCopyButtons
    };
}));
