(function (global) {
    'use strict';

    const registry = Object.create(null);

    function register(nameOrMap, fn) {
        if (typeof nameOrMap === 'string' && typeof fn === 'function') {
            registry[nameOrMap] = fn;
        } else if (nameOrMap && typeof nameOrMap === 'object') {
            Object.keys(nameOrMap).forEach(function (key) {
                if (typeof nameOrMap[key] === 'function') {
                    registry[key] = nameOrMap[key];
                }
            });
        }
    }

    function resolveTypedArg(val, type) {
        if (type === 'number') return Number(val);
        if (type === 'bool') return val === 'true' || val === '1';
        if (type === 'null') return null;
        if (type === 'json') {
            try { return JSON.parse(val); } catch (e) { return null; }
        }
        return val;
    }

    function parseArgs(el, eventName, event) {
        const prefix = 'data-csp-' + eventName + '-arg';
        const args = [];
        let hasIndexed = false;
        for (let i = 0; i < 12; i++) {
            const specificVal = el.getAttribute(prefix + i);
            const genericVal = el.getAttribute('data-csp-arg' + i);
            const specificType = el.getAttribute(prefix + i + '-type');
            const genericType = el.getAttribute('data-csp-arg' + i + '-type');
            const type = specificType !== null ? specificType : genericType;
            const rawVal = specificVal !== null ? specificVal : genericVal;
            if (rawVal === null && type === null) {
                if (hasIndexed) break;
                continue;
            }
            hasIndexed = true;
            if (type === 'this') args.push(el);
            else if (type === 'event') args.push(event);
            else if (type === 'value') args.push(el.value);
            else if (type === 'checked') args.push(Boolean(el.checked));
            else args.push(resolveTypedArg(rawVal || '', type || 'string'));
        }
        if (hasIndexed) {
            return args;
        }

        const specificAttr = 'data-csp-' + eventName + '-args';
        const raw = el.getAttribute(specificAttr) ?? el.getAttribute('data-csp-args');
        if (!raw) {
            return [];
        }
        let parsed;
        try {
            parsed = JSON.parse(raw);
        } catch (e) {
            return [];
        }
        if (!Array.isArray(parsed)) {
            return [parsed];
        }
        return parsed.map(function (arg) {
            if (arg === '__THIS__') return el;
            if (arg === '__EVENT__') return event;
            if (arg === '__VALUE__') return el.value;
            if (arg === '__CHECKED__') return Boolean(el.checked);
            return arg;
        });
    }

    function invokeRegistered(el, eventName, event) {
        const actionAttr = 'data-csp-' + eventName;
        const target = el.closest ? el.closest('[' + actionAttr + ']') : null;
        if (!target) return;

        if ((eventName === 'keydown' || eventName === 'keyup' || eventName === 'keypress') && target.dataset.cspEnter === '1' && event.key !== 'Enter') {
            return;
        }

        if (target.dataset.cspStop === '1') {
            event.stopPropagation();
        }
        if (target.dataset.cspPrevent === '1') {
            event.preventDefault();
        }

        const fnName = target.getAttribute(actionAttr);
        const fn = fnName ? registry[fnName] : null;
        if (typeof fn !== 'function') {
            return;
        }
        const args = parseArgs(target, eventName, event);
        const res = fn.apply(target, args);
        if (res === false) {
            event.preventDefault();
        }
    }

    function togglePasswordFallback(inputOrId, btn) {
        const input = typeof inputOrId === 'string' ? document.getElementById(inputOrId) : inputOrId;
        if (!input) return;
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        const icon = btn ? btn.querySelector('i') : null;
        if (icon) {
            icon.classList.toggle('fa-eye', !show);
            icon.classList.toggle('fa-eye-slash', show);
        }
    }

    function ensureFullFontAwesomeIfNeeded(faLink) {
        if (!faLink || faLink.dataset.faChecked === '1') return;
        const fullHref = faLink.getAttribute('data-full-fa-href');
        if (!fullHref) return;

        const runCheck = function () {
            if (faLink.dataset.faChecked === '1') return;
            faLink.dataset.faChecked = '1';
            const ignoreClasses = {
                'fa': 1, 'fas': 1, 'far': 1, 'fab': 1, 'fal': 1, 'fat': 1, 'fad': 1,
                'fa-solid': 1, 'fa-regular': 1, 'fa-brands': 1, 'fa-classic': 1, 'fa-sharp': 1,
                'fa-fw': 1, 'fa-spin': 1, 'fa-pulse': 1, 'fa-border': 1,
                'fa-xs': 1, 'fa-sm': 1, 'fa-lg': 1, 'fa-xl': 1, 'fa-2x': 1, 'fa-3x': 1,
                'fa-pull-left': 1, 'fa-pull-right': 1, 'fa-inverse': 1
            };
            const checkedGlyphs = Object.create(null);
            const icons = document.querySelectorAll('.fas, .far, .fab, .fa, .fa-solid, .fa-regular, .fa-brands');
            for (let i = 0; i < icons.length; i++) {
                const el = icons[i];
                let glyphClass = '';
                for (let j = 0; j < el.classList.length; j++) {
                    const cls = el.classList[j];
                    if (cls.startsWith('fa-') && !ignoreClasses[cls]) {
                        glyphClass = cls;
                        break;
                    }
                }
                if (!glyphClass || checkedGlyphs[glyphClass]) continue;
                checkedGlyphs[glyphClass] = true;
                const content = global.getComputedStyle(el, '::before').content;
                if (!content || content === 'none' || content === 'normal' || content === '""' || content === "''") {
                    if (!document.querySelector('link[data-full-fa-loaded="1"]')) {
                        const fallbackLink = document.createElement('link');
                        fallbackLink.rel = 'stylesheet';
                        fallbackLink.href = fullHref;
                        fallbackLink.setAttribute('data-full-fa-loaded', '1');
                        document.head.appendChild(fallbackLink);
                    }
                    return;
                }
            }
        };

        const scheduleIdle = function () {
            if (typeof global.requestIdleCallback === 'function') {
                global.requestIdleCallback(runCheck, { timeout: 3000 });
            } else {
                setTimeout(runCheck, 2000);
            }
        };

        if (faLink.sheet) {
            scheduleIdle();
        } else {
            faLink.addEventListener('load', scheduleIdle, { once: true });
        }
    }

    function activateAsyncGroup(mode) {
        const selector = (mode === 'webfont')
            ? 'link[data-async-style="webfont"]'
            : ((mode === 'font')
                ? 'link[data-async-style="font"]'
                : 'link[data-async-style="core"], link[data-async-style="1"]');
        const links = Array.from(document.querySelectorAll(selector)).filter(function (link) {
            return link.media !== 'all';
        });
        if (!links.length) return;
        links.forEach(function (link) {
            link.media = 'all';
            if (link.getAttribute('data-fa-core') === '1') {
                ensureFullFontAwesomeIfNeeded(link);
            }
        });
    }

    function activateAsyncStylesheets() {
        const coreLinks = Array.from(document.querySelectorAll('link[data-async-style="core"], link[data-async-style="1"]'));
        if (coreLinks.length) {
            coreLinks.forEach(function (link) {
                if (link.media === 'all' || Boolean(link.sheet) || link.dataset.asyncDone === '1') {
                    link.media = 'all';
                    return;
                }
                if (link.dataset.asyncBound === '1') return;
                link.dataset.asyncBound = '1';
                const promote = function () {
                    link.dataset.asyncDone = '1';
                    link.media = 'all';
                };
                link.addEventListener('load', promote, { once: true });
                link.addEventListener('error', promote, { once: true });
            });
            setTimeout(function () { activateAsyncGroup('core'); }, 800);
        }
    }

    window.addEventListener('load', function () {
        activateAsyncGroup('core');
        if (typeof global.requestAnimationFrame === 'function') {
            global.requestAnimationFrame(function () {
                setTimeout(function () {
                    activateAsyncGroup('font');
                    setTimeout(function () {
                        activateAsyncGroup('webfont');
                    }, 180);
                }, 40);
            });
        } else {
            activateAsyncGroup('font');
            setTimeout(function () {
                activateAsyncGroup('webfont');
            }, 220);
        }
    }, { once: true });

    const loadedCaptchaScripts = Object.create(null);

    function getActiveScriptNonce() {
        const s = document.querySelector('script[nonce]');
        return (s && s.nonce) ? s.nonce : '';
    }

    function ensureCaptchaStatusEl(wrap) {
        if (!wrap) return null;
        let status = wrap.querySelector('.captcha-lazy-status');
        if (!status) {
            status = document.createElement('div');
            status.className = 'captcha-lazy-status';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            status.style.cssText = 'display:none;margin-top:6px;padding:7px 10px;border-radius:8px;font-size:12px;line-height:1.4;';
            wrap.appendChild(status);
        }
        return status;
    }

    function showCaptchaNotice(scope, message, isError) {
        const root = (scope && scope.querySelector) ? scope : document;
        const wrap = (root.classList && root.classList.contains('captcha-widget-wrap'))
            ? root
            : root.querySelector('.captcha-widget-wrap[data-captcha-script]');
        if (!wrap) return false;
        const status = ensureCaptchaStatusEl(wrap);
        if (!status) return false;
        if (!message) {
            status.style.display = 'none';
            status.textContent = '';
            return true;
        }
        status.textContent = message;
        status.style.display = 'block';
        status.style.background = isError ? 'rgba(245,158,11,0.12)' : 'rgba(79,70,229,0.08)';
        status.style.border = isError ? '1px solid rgba(245,158,11,0.45)' : '1px solid rgba(79,70,229,0.28)';
        status.style.color = isError ? '#92400e' : '#3730a3';
        return true;
    }

    function renderDeferredCaptchaWidget(wrap) {
        if (!wrap) return;
        const gEl = wrap.querySelector('.g-recaptcha');
        if (gEl && !gEl.querySelector('iframe, textarea[name="g-recaptcha-response"]') && typeof global.grecaptcha !== 'undefined') {
            const doRenderRecaptcha = function () {
                if (wrap.querySelector('iframe, textarea[name="g-recaptcha-response"]') || gEl.childElementCount > 0) return;
                if (typeof global.grecaptcha.render === 'function') {
                    try {
                        const widgetId = global.grecaptcha.render(gEl, {
                            sitekey: gEl.getAttribute('data-sitekey') || ''
                        });
                        gEl.dataset.widgetId = String(widgetId);
                    } catch (err) {}
                }
            };
            if (typeof global.grecaptcha.ready === 'function') {
                try { global.grecaptcha.ready(doRenderRecaptcha); } catch (err) { doRenderRecaptcha(); }
            } else {
                doRenderRecaptcha();
            }
        }
        const tEl = wrap.querySelector('.cf-turnstile');
        if (tEl && !tEl.querySelector('iframe, input[name="cf-turnstile-response"]') && typeof global.turnstile !== 'undefined') {
            const doRenderTurnstile = function () {
                if (wrap.querySelector('iframe, input[name="cf-turnstile-response"]') || tEl.childElementCount > 0) return;
                if (typeof global.turnstile.render === 'function') {
                    try {
                        global.turnstile.render(tEl, {
                            sitekey: tEl.getAttribute('data-sitekey') || '',
                            theme: tEl.getAttribute('data-theme') || 'light'
                        });
                    } catch (err) {}
                }
            };
            if (typeof global.turnstile.ready === 'function') {
                try { global.turnstile.ready(doRenderTurnstile); } catch (err) { doRenderTurnstile(); }
            } else {
                doRenderTurnstile();
            }
        }
    }

    function hideCaptchaHintsWhenReady(wrap) {
        if (!wrap) return;
        const hideHint = function () {
            const hint = wrap.querySelector('.captcha-lazy-hint');
            if (hint) {
                hint.style.display = 'none';
            }
            const status = wrap.querySelector('.captcha-lazy-status');
            if (status && wrap.dataset.captchaLoadingNotice === '1') {
                status.style.display = 'none';
                delete wrap.dataset.captchaLoadingNotice;
            }
        };
        if (wrap.querySelector('iframe, input[name="cf-turnstile-response"], textarea[name="g-recaptcha-response"]')) {
            hideHint();
            return;
        }
        if (typeof MutationObserver !== 'undefined') {
            const obs = new MutationObserver(function () {
                if (wrap.querySelector('iframe, input[name="cf-turnstile-response"], textarea[name="g-recaptcha-response"]')) {
                    hideHint();
                    obs.disconnect();
                }
            });
            obs.observe(wrap, { childList: true, subtree: true });
            setTimeout(function () { obs.disconnect(); }, 15000);
        }
    }

    function loadCaptchaScriptForContainer(scope) {
        const root = (scope && scope.querySelector) ? scope : document;
        const wraps = (root.classList && root.classList.contains('captcha-widget-wrap'))
            ? [root]
            : Array.from(root.querySelectorAll('.captcha-widget-wrap[data-captcha-script]'));
        if (!wraps.length) return false;

        wraps.forEach(function (wrap) {
            const src = wrap.getAttribute('data-captcha-script');
            if (!src) return;
            wrap.dataset.captchaLoading = '1';
            const hint = wrap.querySelector('.captcha-lazy-hint span');
            if (hint) {
                hint.textContent = 'Loading security verification...';
            }
            hideCaptchaHintsWhenReady(wrap);

            const state = loadedCaptchaScripts[src];
            if (!state) {
                loadedCaptchaScripts[src] = 'loading';
                const s = document.createElement('script');
                const n = getActiveScriptNonce();
                if (n) s.setAttribute('nonce', n);
                s.src = src;
                s.async = true;
                s.defer = true;
                s.onload = function () {
                    loadedCaptchaScripts[src] = 'loaded';
                    document.querySelectorAll('.captcha-widget-wrap[data-captcha-script]').forEach(function (w) {
                        w.dataset.captchaLoaded = '1';
                        delete w.dataset.captchaLoading;
                        renderDeferredCaptchaWidget(w);
                    });
                    if (wrap.dataset.captchaLoadingNotice === '1') {
                        showCaptchaNotice(wrap, 'Security verification loaded. Please complete the check above and submit again.', false);
                    }
                };
                s.onerror = function () {
                    loadedCaptchaScripts[src] = false;
                    delete wrap.dataset.captchaLoading;
                    const h = wrap.querySelector('.captcha-lazy-hint span');
                    if (h) {
                        h.textContent = 'Could not load security check. Click to retry.';
                    }
                    showCaptchaNotice(wrap, 'Could not load security verification. Please check your connection and click "Load check" to retry.', true);
                };
                document.head.appendChild(s);
            } else if (state === 'loaded') {
                wrap.dataset.captchaLoaded = '1';
                delete wrap.dataset.captchaLoading;
                renderDeferredCaptchaWidget(wrap);
            }
        });
        return true;
    }

    function checkFormCaptchaReady(form) {
        if (!form || !form.querySelectorAll) return { ok: true };
        const wraps = form.querySelectorAll('.captcha-widget-wrap[data-captcha-script]');
        if (!wraps.length) return { ok: true };
        for (let i = 0; i < wraps.length; i++) {
            const wrap = wraps[i];
            const gWidget = wrap.querySelector('.g-recaptcha');
            if (gWidget) {
                if (typeof global.grecaptcha === 'undefined' || !wrap.querySelector('iframe, textarea[name="g-recaptcha-response"]')) {
                    return { ok: false, reason: 'not_loaded', wrap: wrap };
                }
                let gResp = (wrap.querySelector('textarea[name="g-recaptcha-response"]')?.value || '').trim();
                if (!gResp && typeof global.grecaptcha.getResponse === 'function') {
                    try {
                        const wid = gWidget.dataset.widgetId;
                        gResp = (wid !== undefined && wid !== '')
                            ? String(global.grecaptcha.getResponse(Number(wid)) || '').trim()
                            : String(global.grecaptcha.getResponse() || '').trim();
                    } catch (err) {}
                }
                if (!gResp) {
                    return { ok: false, reason: 'incomplete', wrap: wrap, label: 'Please tick the "I\'m not a robot" security check before submitting.' };
                }
            }
            const tWidget = wrap.querySelector('.cf-turnstile');
            if (tWidget) {
                if (typeof global.turnstile === 'undefined' || !wrap.querySelector('iframe, input[name="cf-turnstile-response"]')) {
                    return { ok: false, reason: 'not_loaded', wrap: wrap };
                }
                let tResp = (wrap.querySelector('input[name="cf-turnstile-response"]')?.value || '').trim();
                if (!tResp && typeof global.turnstile.getResponse === 'function') {
                    try {
                        tResp = String(global.turnstile.getResponse(tWidget) || '').trim();
                    } catch (err) {}
                }
                if (!tResp) {
                    return { ok: false, reason: 'incomplete', wrap: wrap, label: 'Please complete the security verification check before submitting.' };
                }
            }
        }
        return { ok: true };
    }

    let captchaUserGestureSeen = false;
    ['pointerdown', 'keydown', 'touchstart'].forEach(function (gEvt) {
        document.addEventListener(gEvt, function () {
            captchaUserGestureSeen = true;
        }, { once: true, capture: true, passive: true });
    });

    function initLazyCaptchas() {
        const wraps = document.querySelectorAll('.captcha-widget-wrap[data-captcha-script]');
        if (!wraps.length) return;
        wraps.forEach(function (wrap) {
            if (wrap.dataset.captchaBound === '1') return;
            wrap.dataset.captchaBound = '1';
            const form = wrap.closest('form');
            let triggered = false;
            const trigger = function (evt) {
                if (triggered) return;
                if (evt && evt.type === 'focusin' && !captchaUserGestureSeen && evt.target && evt.target.hasAttribute && evt.target.hasAttribute('autofocus')) {
                    return;
                }
                triggered = true;
                loadCaptchaScriptForContainer(form || wrap);
            };
            if (form) {
                ['focusin', 'pointerdown', 'keydown', 'input'].forEach(function (evt) {
                    form.addEventListener(evt, trigger, { passive: true });
                });
            }
            wrap.addEventListener('pointerdown', trigger, { once: true, passive: true });
        });
    }

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        const check = checkFormCaptchaReady(form);
        if (check.ok) {
            return;
        }
        e.preventDefault();
        if (typeof e.stopImmediatePropagation === 'function') {
            e.stopImmediatePropagation();
        }
        if (check.reason === 'not_loaded') {
            check.wrap.dataset.captchaLoadingNotice = '1';
            loadCaptchaScriptForContainer(form);
            showCaptchaNotice(check.wrap, 'Loading security verification — complete the check above, then submit again.', false);
        } else {
            showCaptchaNotice(check.wrap, check.label || 'Please complete the security verification check before submitting.', true);
        }
        try {
            check.wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        } catch (err) {}
    }, true);

    function readConfirmOptions(el, defaultMessage) {
        return {
            message: el.getAttribute('data-confirm') || defaultMessage,
            title: el.getAttribute('data-confirm-title'),
            type: el.getAttribute('data-confirm-type'),
            confirmText: el.getAttribute('data-confirm-text'),
            cancelText: el.getAttribute('data-confirm-cancel'),
            icon: el.getAttribute('data-confirm-icon')
        };
    }

    function submitConfirmedForm(form) {
        form._isConfirmedSubmit = true;
        if (!form.hasAttribute('data-ajax') && form.target !== '_blank') {
            global.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
        }
        form.submit();
    }

    function invokeDeferredConfirm(targetEl, e, options, onConfirmed) {
        if (global._confirmModalDelegationInitialized || e.defaultPrevented) {
            return false;
        }
        e.preventDefault();
        e.stopPropagation();
        if (targetEl._confirmPending) return true;
        targetEl._confirmPending = true;

        const runFallbackConfirm = function () {
            if (global.confirm(options.message)) {
                onConfirmed();
            }
        };

        const openModal = function () {
            if (typeof global.confirmModal === 'function') {
                return Promise.resolve(global.confirmModal(options)).then(function (confirmed) {
                    if (confirmed) onConfirmed();
                });
            }
            runFallbackConfirm();
            return Promise.resolve();
        };

        let pending;
        if (typeof global.confirmModal === 'function') {
            pending = openModal();
        } else if (global.NexHire && typeof global.NexHire.loadChunk === 'function') {
            pending = global.NexHire.loadChunk('modals').then(openModal, runFallbackConfirm);
        } else if (document.readyState === 'loading') {
            pending = new Promise(function (resolve) {
                document.addEventListener('DOMContentLoaded', function onReady() {
                    document.removeEventListener('DOMContentLoaded', onReady);
                    if (typeof global.confirmModal === 'function') {
                        openModal().then(resolve, resolve);
                    } else if (global.NexHire && typeof global.NexHire.loadChunk === 'function') {
                        global.NexHire.loadChunk('modals').then(openModal, runFallbackConfirm).then(resolve, resolve);
                    } else {
                        runFallbackConfirm();
                        resolve();
                    }
                });
            });
        } else {
            pending = Promise.resolve().then(runFallbackConfirm);
        }

        Promise.resolve(pending).finally(function () {
            delete targetEl._confirmPending;
        });
        return true;
    }

    document.addEventListener('click', function (e) {
        const el = e.target;
        if (!el || !el.closest) return;

        if (el.closest('[data-stop-prop="1"]')) {
            e.stopPropagation();
        }

        const confirmBtn = el.closest('[data-confirm]');
        if (confirmBtn && confirmBtn.tagName !== 'FORM') {
            if (confirmBtn._isConfirmedAction) return;
            if (invokeDeferredConfirm(confirmBtn, e, readConfirmOptions(confirmBtn, 'Are you sure?'), function () {
                confirmBtn._isConfirmedAction = true;
                if (confirmBtn.tagName.toLowerCase() === 'a' && confirmBtn.href) {
                    if (confirmBtn.target === '_blank') {
                        global.open(confirmBtn.href, '_blank');
                    } else {
                        global.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
                        global.location.href = confirmBtn.href;
                    }
                } else if (confirmBtn.type === 'submit' && confirmBtn.form) {
                    confirmBtn.form._isConfirmedSubmit = true;
                    if (!confirmBtn.form.hasAttribute('data-ajax') && confirmBtn.form.target !== '_blank') {
                        global.dispatchEvent(new CustomEvent('nexhire:navigating', { detail: { target: 'confirm' } }));
                    }
                    if (confirmBtn.name) {
                        let hidden = confirmBtn.form.querySelector('input[name="' + confirmBtn.name + '"][data-confirm-temp]');
                        if (!hidden) {
                            hidden = document.createElement('input');
                            hidden.type = 'hidden';
                            hidden.name = confirmBtn.name;
                            hidden.setAttribute('data-confirm-temp', 'true');
                            confirmBtn.form.appendChild(hidden);
                        }
                        hidden.value = confirmBtn.value;
                    }
                    if (typeof confirmBtn.form.requestSubmit === 'function') {
                        try {
                            confirmBtn.form.requestSubmit(confirmBtn);
                        } catch (err) {
                            submitConfirmedForm(confirmBtn.form);
                        }
                    } else {
                        submitConfirmedForm(confirmBtn.form);
                    }
                } else {
                    confirmBtn.click();
                }
            })) {
                return;
            }
        }

        const emptyHrefToast = el.closest('[data-empty-href-toast]');
        if (emptyHrefToast) {
            const href = emptyHrefToast.getAttribute('href') || '';
            if (href === '#' || href === '') {
                e.preventDefault();
                const msg = emptyHrefToast.dataset.emptyHrefToast || 'No item selected yet.';
                if (typeof global.showToast === 'function') global.showToast(msg, 'info');
                else window.alert(msg);
                return;
            }
        }

        const dismissClosest = el.closest('[data-dismiss-closest]');
        if (dismissClosest) {
            const box = dismissClosest.closest(dismissClosest.dataset.dismissClosest);
            if (box) box.remove();
            return;
        }

        const dismissSelf = el.closest('[data-dismiss-self]');
        if (dismissSelf) {
            dismissSelf.remove();
            return;
        }

        const pwdBtn = el.closest('[data-toggle-password]');
        if (pwdBtn) {
            const targetId = pwdBtn.dataset.togglePassword;
            if (typeof global.togglePassword === 'function') {
                global.togglePassword(targetId, pwdBtn);
            } else {
                togglePasswordFallback(targetId, pwdBtn);
            }
            return;
        }

        const toggleDisp = el.closest('[data-toggle-display]');
        if (toggleDisp) {
            const box = document.getElementById(toggleDisp.dataset.toggleDisplay);
            if (box) {
                box.style.display = (box.style.display === 'none' || !box.style.display) ? 'block' : 'none';
            }
            return;
        }

        const hideTarget = el.closest('[data-hide-target]');
        if (hideTarget) {
            const box = document.getElementById(hideTarget.dataset.hideTarget);
            if (box) box.style.display = 'none';
            return;
        }

        const showTarget = el.closest('[data-show-target]');
        if (showTarget) {
            const box = document.getElementById(showTarget.dataset.showTarget);
            if (box) box.style.display = showTarget.dataset.showDisplay || 'block';
            return;
        }

        if (el.hasAttribute && el.hasAttribute('data-backdrop-hide') && e.target === el) {
            const id = el.dataset.backdropHide || el.id;
            const modal = id ? document.getElementById(id) : el;
            if (modal) modal.style.display = 'none';
            return;
        }

        const copyEl = el.closest('[data-copy-text]');
        if (copyEl && navigator.clipboard) {
            navigator.clipboard.writeText(copyEl.dataset.copyText || '').then(function () {
                if (copyEl.dataset.copiedLabel) {
                    copyEl.innerText = copyEl.dataset.copiedLabel;
                }
            }).catch(function () {});
            return;
        }

        const printBtn = el.closest('[data-print]');
        if (printBtn) {
            window.print();
            return;
        }

        const scrollTopBtn = el.closest('[data-scroll-top="1"]');
        if (scrollTopBtn) {
            window.scrollTo({ top: 0, behavior: 'smooth' });
            return;
        }

        const dropdownToggle = el.closest('[data-toggle-dropdown="1"]');
        if (dropdownToggle && dropdownToggle.parentElement) {
            const active = dropdownToggle.parentElement.classList.toggle('active');
            dropdownToggle.setAttribute('aria-expanded', active ? 'true' : 'false');
            return;
        }

        const reloadBtn = el.closest('[data-reload]');
        if (reloadBtn) {
            window.location.reload();
            return;
        }

        const backBtn = el.closest('[data-history-back]');
        if (backBtn) {
            e.preventDefault();
            if (window.history.length > 1) {
                window.history.back();
            } else if (backBtn.dataset.fallbackUrl) {
                window.location.href = backBtn.dataset.fallbackUrl;
            }
            return;
        }

        const submitFormBtn = el.closest('[data-submit-form]');
        if (submitFormBtn) {
            e.preventDefault();
            const f = document.getElementById(submitFormBtn.dataset.submitForm);
            if (f) f.submit();
            return;
        }

        const submitSelfBtn = el.closest('[data-submit-self]');
        if (submitSelfBtn && submitSelfBtn.form) {
            if (submitSelfBtn.dataset.loadingHtml) {
                submitSelfBtn.innerHTML = submitSelfBtn.dataset.loadingHtml;
            }
            submitSelfBtn.disabled = true;
            submitSelfBtn.form.submit();
            return;
        }

        const clearEl = el.closest('[data-clear-target]');
        if (clearEl) {
            const tgt = document.getElementById(clearEl.dataset.clearTarget);
            if (tgt) tgt.innerHTML = clearEl.dataset.clearText || '';
            return;
        }

        const hrefEl = el.closest('[data-href]');
        if (hrefEl && !el.closest('a,button,input,select,textarea')) {
            const dest = hrefEl.dataset.href || '';
            if (dest && (dest.startsWith('/') || dest.startsWith(window.location.origin))) {
                window.location.href = dest;
            }
            return;
        }

        invokeRegistered(el, 'click', e);
    });

    document.addEventListener('change', function (e) {
        const el = e.target;
        if (!el) return;
        if (el.dataset && el.dataset.autoSubmit === '1' && el.form) {
            el.form.submit();
            return;
        }
        if (el.dataset && el.dataset.submitForm) {
            const f = document.getElementById(el.dataset.submitForm);
            if (f) f.submit();
            return;
        }
        if (el.dataset && el.dataset.selectRedirect === '1') {
            const val = (el.value || '').trim();
            if (val.startsWith('/') || val.startsWith('http://') || val.startsWith('https://')) {
                window.location.href = val;
            }
            return;
        }
        invokeRegistered(el, 'change', e);
    });

    document.addEventListener('input', function (e) {
        const el = e.target;
        if (!el) return;
        if (el.dataset && el.dataset.bindText) {
            const target = document.getElementById(el.dataset.bindText);
            if (target) {
                target.textContent = (el.dataset.bindPrefix || '') + el.value + (el.dataset.bindSuffix || '');
            }
        }
        invokeRegistered(el, 'input', e);
    });

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        if (form.dataset && form.dataset.confirm) {
            if (form._isConfirmedSubmit) return;
            if (invokeDeferredConfirm(form, e, readConfirmOptions(form, 'Are you sure?'), function () {
                submitConfirmedForm(form);
            })) {
                return;
            }
        }
        if (form.dataset && form.dataset.btnLoading === '1') {
            if (typeof form.checkValidity !== 'function' || form.checkValidity()) {
                const btn = form.querySelector('button[type="submit"], button:not([type])');
                if (btn) {
                    btn.classList.add('btn-loading');
                    btn.setAttribute('aria-busy', 'true');
                    if (form.dataset.loadingDisable === '1') {
                        btn.disabled = true;
                    }
                    if (form.dataset.loadingHtml) {
                        btn.innerHTML = form.dataset.loadingHtml;
                    }
                }
            }
        }
        invokeRegistered(form, 'submit', e);
    });

    document.addEventListener('keydown', function (e) {
        const el = e.target;
        if (!el) return;
        if (el.dataset && el.dataset.escapeDismiss === '1' && e.key === 'Escape') {
            el.remove();
            return;
        }
        invokeRegistered(el, 'keydown', e);
    });

    document.addEventListener('keyup', function (e) {
        if (e.target) invokeRegistered(e.target, 'keyup', e);
    });

    document.addEventListener('keypress', function (e) {
        if (e.target) invokeRegistered(e.target, 'keypress', e);
    });

    document.addEventListener('focusin', function (e) {
        if (e.target) invokeRegistered(e.target, 'focus', e);
    });

    document.addEventListener('focusout', function (e) {
        if (e.target) invokeRegistered(e.target, 'blur', e);
    });

    document.addEventListener('dragstart', function (e) {
        if (e.target) invokeRegistered(e.target, 'dragstart', e);
    });

    document.addEventListener('dragover', function (e) {
        const dropZone = e.target && e.target.closest ? e.target.closest('[data-csp-drop]') : null;
        if (dropZone && dropZone.dataset.cspDragoverPrevent !== '0') {
            e.preventDefault();
        }
    });

    document.addEventListener('drop', function (e) {
        if (e.target) invokeRegistered(e.target, 'drop', e);
    });

    activateAsyncStylesheets();
    initLazyCaptchas();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            activateAsyncStylesheets();
            initLazyCaptchas();
        });
    }

    register('triggerLazyCaptcha', function (btn) {
        const scope = (btn && btn.closest) ? (btn.closest('form') || btn.closest('.captcha-widget-wrap')) : document;
        loadCaptchaScriptForContainer(scope);
    });

    global.nexhireLoadCaptcha = loadCaptchaScriptForContainer;
    global.nexhireInitLazyCaptchas = initLazyCaptchas;
    global.nexhireShowCaptchaNotice = showCaptchaNotice;
    if (Array.isArray(global._nhActionQueue)) {
        global._nhActionQueue.forEach(function (item) {
            if (Array.isArray(item)) {
                register(item[0], item[1]);
            }
        });
        global._nhActionQueue = [];
    }
    global.NexHireActions = {
        register: register,
        has: function (name) { return typeof registry[name] === 'function'; }
    };
})(window);
