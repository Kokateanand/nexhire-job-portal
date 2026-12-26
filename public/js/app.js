/**
 * NexHire - Main JavaScript (Streamlined Modular Core)
 * Global functionality, universal dynamic chunk loader, and reactive state engine.
 */

// Global PJAX & Dynamic DOM Lifecycle Hook
// Ensures DOMContentLoaded and window load listeners execute reliably even during PJAX/tab navigation
(function () {
    const origDocAdd = document.addEventListener;
    const origWinAdd = window.addEventListener;

    document.addEventListener = function (type, listener, options) {
        if (type === 'DOMContentLoaded' && document.readyState === 'complete') {
            setTimeout(() => {
                try {
                    listener.call(document, new Event('DOMContentLoaded'));
                } catch (err) {
                    console.error('Error in deferred DOMContentLoaded listener:', err);
                }
            }, 1);
            return;
        }
        return origDocAdd.call(document, type, listener, options);
    };

    window.addEventListener = function (type, listener, options) {
        if ((type === 'DOMContentLoaded' || type === 'load') && document.readyState === 'complete') {
            setTimeout(() => {
                try {
                    listener.call(window, new Event(type));
                } catch (err) {
                    console.error('Error in deferred window load listener:', err);
                }
            }, 1);
        }
        return origWinAdd.call(window, type, listener, options);
    };
})();

/* ============================================
   NexHire Universal Dynamic Chunk Loader
   Asynchronously downloads modular JS chunks on demand with CSP nonce inheritance
   ============================================ */
window.NexHire = window.NexHire || {};
(function () {
    const loadedChunks = new Map();

    function getModulesBaseUrl() {
        const appScript = document.querySelector('script[src*="app.js"], script[src*="app.min.js"]');
        if (appScript && appScript.src) {
            return appScript.src.substring(0, appScript.src.lastIndexOf('/')) + '/modules/';
        }
        return '/js/modules/';
    }

    const modulesBase = getModulesBaseUrl();
    const appScriptEl = document.querySelector('script[src*="app.min.js"], script[src*="app.js"]');
    const isMinified = !!(appScriptEl && appScriptEl.src.includes('app.min.js'));
    const versionQuery = (function () {
        if (!appScriptEl || !appScriptEl.src) return '';
        const qIdx = appScriptEl.src.indexOf('?');
        return qIdx !== -1 ? appScriptEl.src.slice(qIdx) : '';
    })();

    NexHire.loadChunk = function (name) {
        if (loadedChunks.has(name)) {
            return loadedChunks.get(name);
        }

        const promise = new Promise((resolve, reject) => {
            const existing = document.querySelector(`script[data-chunk="${name}"]`);
            if (existing) {
                resolve();
                return;
            }

            const script = document.createElement('script');
            script.type = 'text/javascript';
            script.src = `${modulesBase}${name}${isMinified ? '.min.js' : '.js'}${versionQuery}`;
            script.async = true;
            script.dataset.chunk = name;

            // Inherit CSP nonce from any loaded script
            const nonceScript = document.querySelector('script[nonce]');
            if (nonceScript && nonceScript.nonce) {
                script.nonce = nonceScript.nonce;
            }

            script.onload = () => resolve();
            script.onerror = (err) => {
                if (isMinified && !script.dataset.retried) {
                    script.dataset.retried = 'true';
                    script.src = `${modulesBase}${name}.js${versionQuery}`;
                    return;
                }
                console.error(`[NexHire Chunk Loader] Failed to load module "${name}":`, err);
                reject(err);
            };

            document.head.appendChild(script);
        });

        loadedChunks.set(name, promise);
        return promise;
    };

    NexHire.isChunkLoaded = function (name) {
        return loadedChunks.has(name) || !!document.querySelector(`script[data-chunk="${name}"]`);
    };
})();

/* ============================================
   Backward-Compatibility Non-Blocking Shims
   Ensures legacy templates or inline scripts calling modular functions work seamlessly
   ============================================ */
window.initModernSelect = function (el) {
    return NexHire.loadChunk('modern-select').then(() => {
        if (window.initModernSelect) return window.initModernSelect(el);
    });
};
window.upgradeAllSelects = function (container) {
    return NexHire.loadChunk('modern-select').then(() => {
        if (window.upgradeAllSelects) return window.upgradeAllSelects(container);
    });
};
window.initLazyLoading = function (container) {
    return NexHire.loadChunk('lazyload').then(() => {
        if (window.initLazyLoading) return window.initLazyLoading(container);
    });
};
window.refreshLazyLoading = function () {
    return NexHire.loadChunk('lazyload').then(() => {
        if (window.refreshLazyLoading) return window.refreshLazyLoading();
    });
};
window.confirmModal = function (options) {
    return NexHire.loadChunk('modals').then(() => {
        if (window.confirmModal) return window.confirmModal(options);
    });
};
window.confirmAction = function (msg, cb, options) {
    return NexHire.loadChunk('modals').then(() => {
        if (window.confirmAction) return window.confirmAction(msg, cb, options);
    });
};
window.copyToClipboard = function (text, triggerBtn, options) {
    return NexHire.loadChunk('modals').then(() => {
        if (window.copyToClipboard) return window.copyToClipboard(text, triggerBtn, options);
    });
};
window.copyText = window.copyToClipboard;
window.initCopyButtons = function () {
    return NexHire.loadChunk('modals').then(() => {
        if (window.initCopyButtons) return window.initCopyButtons();
    });
};
window.showFormSuccess = function (...args) {
    return NexHire.loadChunk('forms').then(() => {
        if (window.showFormSuccess) return window.showFormSuccess(...args);
    });
};
window.showFormErrors = function (...args) {
    return NexHire.loadChunk('forms').then(() => {
        if (window.showFormErrors) return window.showFormErrors(...args);
    });
};
window.clearFormErrors = function (...args) {
    return NexHire.loadChunk('forms').then(() => {
        if (window.clearFormErrors) return window.clearFormErrors(...args);
    });
};
window.togglePassword = function (...args) {
    return NexHire.loadChunk('forms').then(() => {
        if (window.togglePassword) return window.togglePassword(...args);
    });
};
window.compressImageFile = function (...args) {
    return NexHire.loadChunk('forms').then(() => {
        if (window.compressImageFile) return window.compressImageFile(...args);
    });
};

/* ============================================
   Core UI Controllers
   ============================================ */

/**
 * Sticky Navbar Scroll Controller
 */
function initNavbarScroll() {
    const navbar = document.getElementById('navbar') || document.querySelector('.navbar');
    if (!navbar) return;

    let lastScrollY = window.scrollY || 0;
    let ticking = false;

    function update() {
        const currentScrollY = window.scrollY || document.documentElement.scrollTop || 0;
        const isSticky = currentScrollY > 20;

        navbar.classList.toggle('scrolled', isSticky);
        navbar.classList.toggle('is-sticky', isSticky);

        if (currentScrollY > 120 && currentScrollY > lastScrollY) {
            navbar.classList.add('nav-scroll-down');
            navbar.classList.remove('nav-scroll-up');
        } else if (currentScrollY < lastScrollY) {
            navbar.classList.add('nav-scroll-up');
            navbar.classList.remove('nav-scroll-down');
        }

        if (currentScrollY <= 20) {
            navbar.classList.remove('nav-scroll-down', 'nav-scroll-up');
        }

        lastScrollY = currentScrollY;
        ticking = false;
    }

    window.addEventListener('scroll', () => {
        if (!ticking) {
            window.requestAnimationFrame(update);
            ticking = true;
        }
    }, { passive: true });

    if ((window.scrollY || 0) > 20) {
        window.requestAnimationFrame(update);
    }
}

/**
 * Accessible Skip to Content Keyboard Focus Handler (WCAG 2.4.1)
 */
function initSkipToContent() {
    document.addEventListener('click', function (e) {
        const skipLink = e.target.closest('.skip-to-content');
        if (!skipLink) return;

        const targetHref = skipLink.getAttribute('href');
        if (!targetHref || !targetHref.startsWith('#')) return;

        const targetEl = document.querySelector(targetHref);
        if (targetEl) {
            targetEl.setAttribute('tabindex', '-1');
            targetEl.focus({ preventScroll: true });
            targetEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
}

/**
 * Mobile Navigation Toggle, Off-Canvas Drawer, Backdrop & Keyboard Accessibility
 */
function initNavToggle() {
    const navToggle = document.getElementById('navToggle');
    const navMenu = document.getElementById('navMenu');

    let initialIsMobile = window.innerWidth <= 1024;
    let backdrop = document.getElementById('navBackdrop');
    if (!backdrop && navMenu) {
        backdrop = document.createElement('div');
        backdrop.id = 'navBackdrop';
        backdrop.className = 'mobile-nav-backdrop';
        document.body.appendChild(backdrop);
    }

    function syncDrawerInert(forceMobileFlag) {
        if (!navMenu) return;
        const isMobile = typeof forceMobileFlag === 'boolean' ? forceMobileFlag : (window.innerWidth <= 1024);
        const isOpen = navMenu.classList.contains('active');
        if (isMobile && !isOpen) {
            navMenu.inert = true;
            navMenu.setAttribute('aria-hidden', 'true');
        } else {
            navMenu.inert = false;
            navMenu.removeAttribute('aria-hidden');
        }
    }

    syncDrawerInert(initialIsMobile);
    window.addEventListener('resize', () => syncDrawerInert(), { passive: true });

    function openMobileMenu() {
        if (!navMenu) return;
        navMenu.classList.add('active');
        navMenu.inert = false;
        navMenu.removeAttribute('aria-hidden');
        if (navToggle) {
            navToggle.classList.add('active');
            navToggle.setAttribute('aria-expanded', 'true');
        }
        if (backdrop) backdrop.classList.add('active');
        document.body.classList.add('mobile-menu-open');
        const btmBtn = document.getElementById('mobileBottomNavMenuBtn');
        if (btmBtn) btmBtn.setAttribute('aria-expanded', 'true');
    }

    function closeMobileMenu() {
        if (!navMenu) return;
        navMenu.classList.remove('active');
        syncDrawerInert();
        if (navToggle) {
            navToggle.classList.remove('active');
            navToggle.setAttribute('aria-expanded', 'false');
        }
        if (backdrop) backdrop.classList.remove('active');
        document.body.classList.remove('mobile-menu-open');
        const btmBtn = document.getElementById('mobileBottomNavMenuBtn');
        if (btmBtn) btmBtn.setAttribute('aria-expanded', 'false');
    }

    window.openMobileMenu = openMobileMenu;
    window.closeMobileMenu = closeMobileMenu;
    window.toggleMobileNav = function () {
        const sidebar = document.querySelector('.sidebar');
        if (sidebar && window.innerWidth <= 1024) {
            sidebar.classList.toggle('active');
            const isOpen = sidebar.classList.contains('active');
            document.body.classList.toggle('mobile-menu-open', isOpen);
            const btmBtn = document.getElementById('mobileBottomNavMenuBtn');
            if (btmBtn) btmBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            return;
        }
        if (navMenu && navMenu.classList.contains('active')) {
            closeMobileMenu();
        } else if (navMenu) {
            openMobileMenu();
        } else if (navToggle) {
            navToggle.click();
        }
    };

    if (navToggle && navMenu) {
        navToggle.addEventListener('click', function (e) {
            e.stopPropagation();
            if (navMenu.classList.contains('active')) {
                closeMobileMenu();
            } else {
                openMobileMenu();
            }
        });
    }

    if (backdrop) {
        backdrop.addEventListener('click', function (e) {
            e.stopPropagation();
            closeMobileMenu();
        });
    }

    const closeBtn = document.getElementById('mobileNavClose') || (navMenu ? navMenu.querySelector('.mobile-nav-close') : null);
    if (closeBtn) {
        closeBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            closeMobileMenu();
        });
    }

    if (navMenu) {
        navMenu.querySelectorAll('a:not(.dropdown-toggle)').forEach(link => {
            link.addEventListener('click', function () {
                if (window.innerWidth <= 1024) {
                    closeMobileMenu();
                }
            });
        });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && navMenu && navMenu.classList.contains('active')) {
            closeMobileMenu();
            if (navToggle) navToggle.focus();
        }
    });
}

/**
 * Dark / Light Theme Controller & LocalStorage Persistence
 */
function initThemeToggle() {
    let savedTheme = 'light';
    try {
        savedTheme = localStorage.getItem('nexhire_theme') || (window.AppState ? window.AppState.get('theme') : 'light') || 'light';
    } catch (e) { }

    function applyTheme(theme, isInitialSync) {
        if (document.documentElement.getAttribute('data-theme') !== theme) {
            document.documentElement.setAttribute('data-theme', theme);
        }
        try {
            if (localStorage.getItem('nexhire_theme') !== theme) {
                localStorage.setItem('nexhire_theme', theme);
            }
        } catch (e) { }

        if (window.AppState && window.AppState.get('theme') !== theme) {
            window.AppState.setState({ theme }, false);
        }

        if (isInitialSync && theme === 'light') {
            return;
        }

        const icons = document.querySelectorAll('.theme-toggle-icon, #mobileDrawerThemeIcon');
        const labels = document.querySelectorAll('.theme-toggle-label, #mobileDrawerThemeLabel');
        const btns = document.querySelectorAll('.theme-toggle-btn, #mobileThemeToggleBtn');

        icons.forEach(icon => {
            icon.className = theme === 'dark' ? 'fas fa-sun theme-toggle-icon' : 'fas fa-moon theme-toggle-icon';
            icon.style.color = theme === 'dark' ? '#f59e0b' : '';
        });
        labels.forEach(label => {
            label.textContent = theme === 'dark' ? 'Light Theme' : 'Dark Theme';
        });
        btns.forEach(btn => {
            btn.classList.toggle('active', theme === 'dark');
            btn.setAttribute('aria-label', theme === 'dark' ? 'Switch to light theme' : 'Switch to dark theme');
        });
        window.dispatchEvent(new CustomEvent('themeChanged', { detail: { theme } }));
    }

    applyTheme(savedTheme, true);

    window.toggleTheme = function () {
        if (window.AppState) {
            const next = window.AppState.toggleTheme();
            applyTheme(next);
            return next;
        }
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'light';
        const nextTheme = currentTheme === 'dark' ? 'light' : 'dark';
        applyTheme(nextTheme);
        return nextTheme;
    };
    if (window.NexHireActions) {
        window.NexHireActions.register({
            toggleTheme: window.toggleTheme,
            toggleMobileNav: window.toggleMobileNav,
            closeMobileMenu: window.closeMobileMenu,
            toggleSidebarCollapse: window.toggleSidebarCollapse,
            openMobileSiteSearch: function () {
                closeMobileMenu();
                if (typeof window.openSiteSearch === 'function') window.openSiteSearch();
            },
            toggleMobileOrDashboardNav: function () {
                if (typeof window.toggleDashboardSidebar === 'function') {
                    window.toggleDashboardSidebar();
                } else if (typeof window.toggleMobileNav === 'function') {
                    window.toggleMobileNav();
                }
            }
        });
    }
}

/**
 * Auto-hide static server toasts & close dropdowns on outside click
 */
function initDropdownsAndToasts() {
    document.querySelectorAll('.toast').forEach(toast => {
        if (toast.classList.contains('alert-error')) {
            return; // Keep critical error notifications visible until explicitly closed
        }
        const delayMs = toast.classList.contains('alert-warning') ? 12000 : 5000;
        setTimeout(() => { toast.classList.add('hiding'); setTimeout(() => toast.remove(), 300); }, delayMs);
    });

    document.addEventListener('click', function (e) {
        const bannerCloseBtn = e.target.closest('[data-dismiss="auth-banner"]');
        if (bannerCloseBtn) {
            const banner = bannerCloseBtn.closest('.auth-flash-banner');
            if (banner) banner.remove();
            return;
        }
        const closeBtn = e.target.closest('[data-dismiss="toast"], .toast-close, .toast .btn-ghost');
        if (closeBtn) {
            const toast = closeBtn.closest('.toast');
            if (toast) {
                toast.classList.add('hiding');
                setTimeout(() => toast.remove(), 250);
            }
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const activeToast = document.querySelector('.toast:focus-within, .toast:focus');
            if (activeToast) {
                activeToast.classList.add('hiding');
                setTimeout(() => activeToast.remove(), 250);
            }

            // WCAG 2.2 SC 1.4.13 & SC 2.1.1: Dismiss active dropdowns on Escape and restore trigger focus
            const activeDropdowns = document.querySelectorAll('.dropdown.active');
            activeDropdowns.forEach(d => {
                d.classList.remove('active');
                const trigger = d.querySelector('[aria-expanded]');
                if (trigger) {
                    trigger.setAttribute('aria-expanded', 'false');
                    if (d.contains(document.activeElement)) {
                        trigger.focus();
                    }
                }
            });

            // Universal Modal Dismissal on ESC
            document.querySelectorAll('.modal, .modal-wrapper, [role="dialog"], [id$="Modal"]').forEach(m => {
                if (m.style && m.style.display && m.style.display !== 'none' && m.id !== 'preJoinModal') {
                    const closeBtn = m.querySelector('.modal-close-btn, .modal-close, .site-search-close-btn, [aria-label*="Close" i]');
                    if (closeBtn) {
                        closeBtn.click();
                    } else {
                        m.style.display = 'none';
                    }
                }
            });
        }
    });

    document.addEventListener('click', function (e) {
        // Universal Backdrop Click Dismissal
        if (e.target && (e.target.matches('.modal-wrapper, .modal-backdrop, .meet-modal-backdrop') || (e.target.id && e.target.id.endsWith('Modal') && e.target.style && e.target.style.position === 'fixed'))) {
            const closeBtn = e.target.querySelector('.modal-close-btn, .modal-close, .site-search-close-btn, [aria-label*="Close" i]');
            if (closeBtn) {
                closeBtn.click();
            } else {
                e.target.style.display = 'none';
            }
        }
        const activeDropdowns = document.querySelectorAll('.dropdown.active');
        if (!activeDropdowns.length) return;
        activeDropdowns.forEach(d => {
            if (!d.contains(e.target)) {
                d.classList.remove('active');
                const trigger = d.querySelector('[aria-expanded]');
                if (trigger) trigger.setAttribute('aria-expanded', 'false');
            }
        });
    });
}

/**
 * Show toast notification
 */
function showToast(message, type = 'info', title = '') {
    const container = document.querySelector('.toast-container') || createToastContainer();
    const icons = {
        success: 'fa-check-circle',
        error: 'fa-exclamation-circle',
        warning: 'fa-exclamation-triangle',
        info: 'fa-info-circle',
        primary: 'fa-bell'
    };

    const toast = document.createElement('div');
    toast.className = `toast alert-${type}`;
    toast.setAttribute('role', type === 'error' ? 'alert' : 'status');
    toast.setAttribute('aria-atomic', 'true');
    toast.style.display = 'flex';
    toast.style.alignItems = 'center';
    toast.style.gap = '10px';
    toast.style.position = 'relative';
    toast.style.padding = '12px 16px';

    const iconClass = icons[type] || icons.info;

    let contentHtml = `<i class="alert-icon fas ${iconClass}"></i>`;
    if (title) {
        contentHtml += `<div style="flex: 1; min-width: 0;"><strong style="display:block; font-size:13.5px; margin-bottom:2px;">${escapeHtml(title)}</strong><span style="font-size:12px; opacity:0.95;">${escapeHtml(message)}</span></div>`;
    } else {
        contentHtml += `<span style="flex: 1; font-size:13px;">${escapeHtml(message)}</span>`;
    }

    contentHtml += `<button type="button" class="toast-close-btn" aria-label="Close notification" style="background:none; border:none; color:inherit; font-size:18px; cursor:pointer; opacity:0.85; margin-left:auto; padding:0 4px; line-height:1; display:flex; align-items:center; transition:opacity 0.2s;">&times;</button>`;

    toast.innerHTML = contentHtml;

    const closeBtn = toast.querySelector('.toast-close-btn');
    if (closeBtn) {
        closeBtn.onclick = (e) => {
            e.stopPropagation();
            toast.remove();
        };
    }

    toast.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            e.preventDefault();
            toast.remove();
        }
    });

    container.appendChild(toast);

    if (type !== 'error') {
        const autoHideMs = type === 'warning' ? 12000 : 6000;
        setTimeout(() => {
            toast.classList.add('hiding');
            setTimeout(() => toast.remove(), 300);
        }, autoHideMs);
    }
}
window.showToast = showToast;

function createToastContainer() {
    const container = document.createElement('div');
    container.className = 'toast-container';
    container.setAttribute('role', 'region');
    container.setAttribute('aria-label', 'Notifications');
    container.setAttribute('aria-live', 'polite');
    container.setAttribute('aria-atomic', 'true');
    document.body.appendChild(container);
    return container;
}
window.createToastContainer = createToastContainer;

/**
 * Safe HTML string escaping
 */
function escapeHtml(str) {
    if (!str && str !== 0) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}
window.escapeHtml = escapeHtml;

// Client-side DOMPurify sanitizer compatibility implementation
if (typeof window.DOMPurify === 'undefined') {
    window.DOMPurify = {
        sanitize: function (dirty, options = {}) {
            if (!dirty) return '';
            const doc = new DOMParser().parseFromString(dirty, 'text/html');
            const allowedTags = options.ALLOWED_TAGS || [
                'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'code',
                'hr', 'a', 'span', 'div', 'table', 'thead', 'tbody', 'tr', 'th', 'td'
            ];
            const allowedAttrs = options.ALLOWED_ATTR || ['class', 'title', 'alt', 'href', 'target', 'rel'];

            function cleanNode(node) {
                const toRemove = [];
                for (let i = 0; i < node.childNodes.length; i++) {
                    const child = node.childNodes[i];
                    if (child.nodeType === Node.ELEMENT_NODE) {
                        const tag = child.tagName.toLowerCase();
                        if (!allowedTags.includes(tag)) {
                            toRemove.push(child);
                            continue;
                        }
                        const attrs = Array.from(child.attributes);
                        for (const attr of attrs) {
                            const name = attr.name.toLowerCase();
                            const val = attr.value;
                            if (name.startsWith('on') || !allowedAttrs.includes(name)) {
                                child.removeAttribute(attr.name);
                            } else if (name === 'href' || name === 'src') {
                                const cleanVal = val.replace(/[\x00-\x20\s]+/g, '').toLowerCase();
                                if (cleanVal.startsWith('javascript:') || cleanVal.startsWith('data:') || cleanVal.startsWith('vbscript:')) {
                                    child.removeAttribute(attr.name);
                                }
                            }
                        }
                        cleanNode(child);
                    } else if (child.nodeType !== Node.TEXT_NODE && child.nodeType !== Node.COMMENT_NODE) {
                        toRemove.push(child);
                    }
                }
                for (const el of toRemove) {
                    el.remove();
                }
            }
            cleanNode(doc.body);
            return doc.body.innerHTML;
        }
    };
}

/**
 * Format file size helper
 */
function formatFileSize(bytes) {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1048576) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / 1048576).toFixed(1) + ' MB';
}
window.formatFileSize = formatFileSize;

/**
 * Set button loading state with sanitized loading text
 */
function setButtonLoading(button, isLoading, loadingText = 'Processing...') {
    if (!button) return;
    if (isLoading) {
        button.dataset.originalHtml = button.innerHTML;
        button.disabled = true;
        button.classList.add('loading');
        button.innerHTML = `<span class="spinner-btn" aria-hidden="true"></span> ${escapeHtml(loadingText)}`;
    } else {
        if (button.dataset.originalHtml !== undefined) {
            button.innerHTML = button.dataset.originalHtml;
            delete button.dataset.originalHtml;
        }
        button.disabled = false;
        button.classList.remove('loading');
    }
}
window.setButtonLoading = setButtonLoading;

/**
 * Global Double-Submit Prevention Engine
 * Coordinated with forms.js via shared initialization guard so only one handler binds to document.
 */
window.initGlobalFormSubmitProtection = function () {
    if (window._formSubmitProtectionInitialized) return;
    window._formSubmitProtectionInitialized = true;

    document.addEventListener('submit', function (e) {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        if (e.defaultPrevented || form.getAttribute('target') === '_blank') return;

        // Only apply to mutating form submissions (not GET filter/search forms)
        const method = (form.getAttribute('method') || form.method || 'GET').toUpperCase();
        if (method === 'GET') return;

        // Dedicated AJAX forms and explicit opt-outs manage their own lifecycle
        if (form.dataset.allowDuplicateSubmit === 'true' || form.dataset.ajaxForm === 'true') return;
        if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;

        // Prevent duplicate submit while an active request is in flight
        if (form.dataset.submitting === 'true') {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }

        form.dataset.submitting = 'true';

        // If a later document-level listener cancels submission (e.g. inline fetch or validation), release immediately
        queueMicrotask(() => {
            if (e.defaultPrevented) {
                delete form.dataset.submitting;
            }
        });

        const submitBtn = form.querySelector('button[type="submit"], input[type="submit"]');
        const originalText = submitBtn ? (submitBtn.innerHTML || submitBtn.value || '') : '';
        if (submitBtn && !submitBtn.disabled) {
            submitBtn.setAttribute('data-original-text', originalText);
            const originalWidth = submitBtn.offsetWidth;
            if (originalWidth > 0 && submitBtn.tagName === 'BUTTON') {
                submitBtn.style.minWidth = originalWidth + 'px';
            }

            // Defer disabling until native form submission completes capturing button state
            setTimeout(() => {
                if (e.defaultPrevented || form.dataset.submitting !== 'true') return;
                submitBtn.disabled = true;
                submitBtn.classList.add('loading');
                if (window.PageLoader && typeof window.PageLoader.start === 'function') {
                    window.PageLoader.start();
                }
            }, 15);
        }

        // Auto-reset after timeout in case navigation is aborted or stalls
        setTimeout(() => {
            if (form.dataset.submitting === 'true') {
                delete form.dataset.submitting;
                if (submitBtn && submitBtn.hasAttribute('data-original-text')) {
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('loading', 'btn-loading');
                    if (submitBtn.tagName === 'BUTTON') {
                        submitBtn.innerHTML = submitBtn.getAttribute('data-original-text') || originalText;
                    }
                    submitBtn.style.minWidth = '';
                }
                if (window.PageLoader && typeof window.PageLoader.done === 'function') {
                    window.PageLoader.done();
                }
            }
        }, 12000);
    }, false);

    window.addEventListener('pageshow', function () {
        if (window.PageLoader && typeof window.PageLoader.done === 'function') {
            window.PageLoader.done();
        }
        document.querySelectorAll('form[data-submitting="true"]').forEach(form => {
            delete form.dataset.submitting;
            const btn = form.querySelector('.loading, .btn-loading, button[data-original-text], input[data-original-text]');
            if (btn) {
                btn.disabled = false;
                btn.classList.remove('loading', 'btn-loading');
                if (btn.tagName === 'BUTTON' && btn.hasAttribute('data-original-text')) {
                    btn.innerHTML = btn.getAttribute('data-original-text');
                }
                btn.style.minWidth = '';
            }
        });
    });
};
window.initGlobalFormSubmitProtection();

/**
 * Debounce function with cancel support and immediate execution option
 */
function debounce(func, wait = 300, immediate = false) {
    let timeout;
    function debounced(...args) {
        const context = this;
        const callNow = immediate && !timeout;
        clearTimeout(timeout);
        timeout = setTimeout(() => {
            timeout = null;
            if (!immediate) func.apply(context, args);
        }, wait);
        if (callNow) func.apply(context, args);
    }
    debounced.cancel = function () {
        clearTimeout(timeout);
        timeout = null;
    };
    return debounced;
}
window.debounce = debounce;

/**
 * Resilient AJAX / Fetch Network Engine
 */
window.addEventListener('unhandledrejection', function (event) {
    if (window.NEXHIRE_DEBUG || window.debugMode) {
        console.warn('[NexHire Async Promise Error]:', event.reason);
    }
});

window.addEventListener('offline', function () {
    if (typeof window.showToast === 'function') {
        window.showToast('You are currently offline. Please check your internet connection.', 'warning');
    }
});

window.addEventListener('online', function () {
    if (typeof window.showToast === 'function') {
        window.showToast('Internet connection restored.', 'success');
    }
});

/* ============================================
   NexHire Universal Client-Side API Response Cache Engine
   Memory + SessionStorage multi-tier caching with TTL, ETag 304 revalidation,
   Stale-While-Revalidate (SWR), in-flight request deduplication, and auto-invalidation on mutations.
   ============================================ */
window.apiCache = (function () {
    const memory = new Map();
    const inFlightRequests = new Map();
    const PREFIX = 'nex_apicache_';
    const MAX_MEMORY_ITEMS = 150;

    function getStorageKey(key) {
        return PREFIX + key;
    }

    return {
        get(key) {
            const now = Date.now();
            if (memory.has(key)) {
                const entry = memory.get(key);
                if (now < entry.expiresAt) {
                    return { data: entry.data, etag: entry.etag, isStale: false };
                }
                if (now < entry.swrExpiresAt) {
                    return { data: entry.data, etag: entry.etag, isStale: true };
                }
                memory.delete(key);
            }

            try {
                const raw = sessionStorage.getItem(getStorageKey(key));
                if (raw) {
                    const parsed = JSON.parse(raw);
                    if (now < parsed.expiresAt) {
                        memory.set(key, parsed);
                        return { data: parsed.data, etag: parsed.etag, isStale: false };
                    }
                    if (now < (parsed.swrExpiresAt || parsed.expiresAt + 60000)) {
                        memory.set(key, parsed);
                        return { data: parsed.data, etag: parsed.etag, isStale: true };
                    }
                    sessionStorage.removeItem(getStorageKey(key));
                }
            } catch (e) {}

            return null;
        },

        set(key, data, ttlMs = 60000, etag = null, swrMs = null) {
            const now = Date.now();
            const expiresAt = now + ttlMs;
            const swrExpiresAt = now + (swrMs !== null ? swrMs : ttlMs * 2);

            const entry = { data, etag, expiresAt, swrExpiresAt, timestamp: now };

            if (memory.size >= MAX_MEMORY_ITEMS) {
                const firstKey = memory.keys().next().value;
                memory.delete(firstKey);
            }

            memory.set(key, entry);

            try {
                sessionStorage.setItem(getStorageKey(key), JSON.stringify(entry));
            } catch (e) {}
        },

        has(key) {
            const item = this.get(key);
            return item !== null && !item.isStale;
        },

        delete(key) {
            memory.delete(key);
            try { sessionStorage.removeItem(getStorageKey(key)); } catch (e) {}
        },

        clear() {
            memory.clear();
            try {
                const toRemove = [];
                for (let i = 0; i < sessionStorage.length; i++) {
                    const k = sessionStorage.key(i);
                    if (k && k.startsWith(PREFIX)) toRemove.push(k);
                }
                toRemove.forEach(k => sessionStorage.removeItem(k));
            } catch (e) {}
        },

        invalidatePattern(pattern) {
            const regex = typeof pattern === 'string' ? new RegExp(pattern) : pattern;
            memory.forEach((_, key) => {
                if (regex.test(key)) memory.delete(key);
            });
            try {
                const toRemove = [];
                for (let i = 0; i < sessionStorage.length; i++) {
                    const k = sessionStorage.key(i);
                    if (k && k.startsWith(PREFIX)) {
                        const cleanKey = k.substring(PREFIX.length);
                        if (regex.test(cleanKey)) toRemove.push(k);
                    }
                }
                toRemove.forEach(k => sessionStorage.removeItem(k));
            } catch (e) {}
        },

        inFlight: inFlightRequests
    };
})();

window.apiFetch = async function (url, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const isGet = method === 'GET';

    // Cache configuration defaults
    const useCache = options.cache !== undefined ? Boolean(options.cache) : isGet;
    const ttlMs = options.ttl !== undefined ? Number(options.ttl) : 60000;
    const forceRefresh = Boolean(options.forceRefresh);
    const swr = options.staleWhileRevalidate !== false;
    const cacheKey = options.cacheKey || (method + ':' + url);

    // Invalidate caches automatically on mutating requests (POST, PUT, DELETE, PATCH)
    if (!isGet) {
        if (url.includes('/jobs')) {
            window.apiCache.invalidatePattern(/\/jobs/);
        } else if (url.includes('/categories')) {
            window.apiCache.invalidatePattern(/\/categories/);
        } else if (url.includes('/notifications')) {
            window.apiCache.invalidatePattern(/\/notifications/);
        } else if (url.includes('/applications')) {
            window.apiCache.invalidatePattern(/\/applications/);
        } else if (url.includes('/messages')) {
            window.apiCache.invalidatePattern(/\/messages/);
        }
        if (options.invalidate) {
            window.apiCache.invalidatePattern(options.invalidate);
        }
    }

    // Check client-side cache for GET requests
    if (isGet && useCache && !forceRefresh) {
        const cached = window.apiCache.get(cacheKey);
        if (cached) {
            if (!cached.isStale) {
                return cached.data;
            }
            if (swr) {
                setTimeout(() => {
                    executeApiNetworkFetch(url, options, cacheKey, ttlMs, useCache, cached.etag).catch(() => {});
                }, 10);
                return cached.data;
            }
        }
    }

    // Deduplicate in-flight concurrent requests for the exact same endpoint
    if (isGet && window.apiCache.inFlight.has(cacheKey) && !forceRefresh) {
        return window.apiCache.inFlight.get(cacheKey);
    }

    const previousEtag = (isGet && useCache) ? window.apiCache.get(cacheKey)?.etag : null;
    const fetchPromise = executeApiNetworkFetch(url, options, cacheKey, ttlMs, useCache, previousEtag);

    if (isGet) {
        window.apiCache.inFlight.set(cacheKey, fetchPromise);
        fetchPromise.finally(() => window.apiCache.inFlight.delete(cacheKey));
    }

    return fetchPromise;
};

async function executeApiNetworkFetch(url, options, cacheKey, ttlMs, useCache, previousEtag) {
    const opts = Object.assign({
        headers: {},
    }, options);

    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';
    if (csrfToken && !opts.headers['X-CSRF-TOKEN']) {
        opts.headers['X-CSRF-TOKEN'] = csrfToken;
    }
    if (!opts.headers['X-Requested-With']) {
        opts.headers['X-Requested-With'] = 'XMLHttpRequest';
    }

    // Conditional ETag revalidation header
    if (previousEtag && !opts.headers['If-None-Match']) {
        opts.headers['If-None-Match'] = previousEtag;
    }

    try {
        const response = await fetch(url, opts);

        // Handle 304 Not Modified
        if (response.status === 304 && useCache) {
            const cached = window.apiCache.get(cacheKey);
            if (cached) {
                window.apiCache.set(cacheKey, cached.data, ttlMs, previousEtag);
                return cached.data;
            }
        }

        const contentType = response.headers.get('content-type') || '';
        let data = null;
        if (contentType.includes('application/json')) {
            data = await response.json();
        } else {
            const text = await response.text();
            data = { success: response.ok, rawText: text, message: response.statusText };
        }

        if (!response.ok) {
            const errMsg = (data && (data.error || data.message)) || `Server returned HTTP ${response.status}`;
            return { success: false, error: errMsg, status: response.status, data };
        }

        // Cache successful response
        if (useCache && response.ok && data) {
            const responseEtag = response.headers.get('ETag') || response.headers.get('etag');
            window.apiCache.set(cacheKey, data, ttlMs, responseEtag);
        }

        return data;
    } catch (networkError) {
        console.error('[NexHire API Network Failure]:', networkError);
        if (useCache) {
            const fallbackCached = window.apiCache.get(cacheKey);
            if (fallbackCached) {
                return fallbackCached.data;
            }
        }
        const errorMsg = !navigator.onLine 
            ? 'Network offline. Please check your connection and try again.'
            : 'Unable to reach the server. Please try again.';
        return { success: false, error: errorMsg, networkError: true };
    }
}

/**
 * NexHire - Reactive Global Application State Store (AppState)
 */
class AppStateStore {
    constructor() {
        const dehydrated = (window.__APP_INITIAL_STATE__ && typeof window.__APP_INITIAL_STATE__ === 'object')
            ? window.__APP_INITIAL_STATE__
            : {};

        let localTheme = 'light';
        try {
            localTheme = localStorage.getItem('nexhire_theme') || dehydrated.theme || 'light';
        } catch (e) {}

        this._state = {
            theme: localTheme,
            user: dehydrated.user || {
                id: null,
                role: null,
                name: '',
                email: '',
                isLoggedIn: false
            },
            csrf: dehydrated.csrf || {
                name: '_csrf_token',
                token: ''
            },
            notifications: Object.assign({
                unreadCount: 0,
                soundEnabled: true,
                panelOpen: false
            }, dehydrated.notifications || {}),
            sidebar: {
                collapsed: false,
                mobileOpen: false
            },
            activeModal: null,
            network: {
                isOnline: navigator.onLine !== false
            },
            flashes: dehydrated.flashes || [],
            custom: {}
        };

        this._listeners = new Set();
        this._keyListeners = new Map();

        try {
            const savedSidebar = localStorage.getItem('nexhire_sidebar_collapsed');
            if (savedSidebar !== null) {
                this._state.sidebar.collapsed = savedSidebar === 'true';
            }
        } catch (e) {}

        window.addEventListener('online', () => this.setState({ network: { isOnline: true } }));
        window.addEventListener('offline', () => this.setState({ network: { isOnline: false } }));
    }

    getState(path = null) {
        if (!path) {
            return JSON.parse(JSON.stringify(this._state));
        }
        return this._getByPath(this._state, path);
    }

    get(path = null) {
        return this.getState(path);
    }

    setState(updater, persist = false) {
        const prevState = JSON.parse(JSON.stringify(this._state));
        const updates = typeof updater === 'function' ? updater(this._state) : updater;

        if (!updates || typeof updates !== 'object') return;

        const changedKeys = [];

        Object.keys(updates).forEach(key => {
            if (typeof updates[key] === 'object' && updates[key] !== null && !Array.isArray(updates[key])) {
                this._state[key] = Object.assign({}, this._state[key] || {}, updates[key]);
            } else {
                this._state[key] = updates[key];
            }
            changedKeys.push(key);
        });

        if (updates.theme !== undefined || persist) {
            try {
                localStorage.setItem('nexhire_theme', this._state.theme);
                document.documentElement.setAttribute('data-theme', this._state.theme);
            } catch (e) {}
        }

        if (updates.sidebar && updates.sidebar.collapsed !== undefined) {
            try {
                localStorage.setItem('nexhire_sidebar_collapsed', String(this._state.sidebar.collapsed));
            } catch (e) {}
        }

        changedKeys.forEach(k => {
            if (this._keyListeners.has(k)) {
                this._keyListeners.get(k).forEach(fn => {
                    try { fn(this._state[k], prevState[k]); } catch (err) { console.error(err); }
                });
            }
        });

        this._listeners.forEach(fn => {
            try { fn(this._state, prevState, changedKeys); } catch (err) { console.error(err); }
        });

        try {
            document.dispatchEvent(new CustomEvent('app:state-changed', {
                detail: { state: this._state, prevState, changedKeys }
            }));
        } catch (e) {}
    }

    subscribe(keyOrFn, optionalFn) {
        if (typeof keyOrFn === 'string' && typeof optionalFn === 'function') {
            const key = keyOrFn;
            const fn = optionalFn;
            if (!this._keyListeners.has(key)) {
                this._keyListeners.set(key, new Set());
            }
            this._keyListeners.get(key).add(fn);
            return () => {
                const listeners = this._keyListeners.get(key);
                if (listeners) listeners.delete(fn);
            };
        }

        if (typeof keyOrFn === 'function') {
            const fn = keyOrFn;
            this._listeners.add(fn);
            return () => this._listeners.delete(fn);
        }

        return () => {};
    }

    toggleTheme() {
        const next = this._state.theme === 'dark' ? 'light' : 'dark';
        this.setState({ theme: next }, true);
        return next;
    }

    setNotificationCount(count) {
        const unread = Math.max(0, parseInt(count, 10) || 0);
        this.setState({
            notifications: { unreadCount: unread }
        });

        const badges = document.querySelectorAll('.notification-badge, #headerNotifBadge');
        badges.forEach(b => {
            b.textContent = unread > 99 ? '99+' : unread;
            b.style.display = unread > 0 ? 'inline-flex' : 'none';
        });
    }

    saveDraft(formKey, data) {
        try {
            const payload = {
                data,
                updatedAt: Date.now()
            };
            localStorage.setItem(`nexhire_draft_${formKey}`, JSON.stringify(payload));
            return true;
        } catch (e) {
            return false;
        }
    }

    getDraft(formKey, maxAgeMs = 7 * 86400 * 1000) {
        try {
            const item = localStorage.getItem(`nexhire_draft_${formKey}`);
            if (!item) return null;
            const parsed = JSON.parse(item);
            if (Date.now() - parsed.updatedAt > maxAgeMs) {
                this.clearDraft(formKey);
                return null;
            }
            return parsed.data;
        } catch (e) {
            return null;
        }
    }

    clearDraft(formKey) {
        try {
            localStorage.removeItem(`nexhire_draft_${formKey}`);
        } catch (e) {}
    }

    reconcilePendingDraftClear() {
        try {
            const raw = sessionStorage.getItem('nh_pending_draft_clear');
            if (!raw) return;
            const pending = JSON.parse(raw);
            const path = (window.location.pathname || '').toLowerCase();
            const body = document.body;
            const isErrorPage = !!(body && Array.from(body.classList).some(c => c.startsWith('nh-err-')));
            const isAuthPage = /\/(login|admin-login|register|verify-otp|forgot-password|reset-password|2fa)/.test(path);
            const hasErrorSignal = !!document.querySelector('.alert-danger, .alert-error, .toast.alert-danger, .toast.alert-error, .form-error, .is-invalid');

            if (isErrorPage || isAuthPage || hasErrorSignal) {
                sessionStorage.removeItem('nh_pending_draft_clear');
                return;
            }

            const successNodes = document.querySelectorAll('.toast.alert-success, .alert.alert-success:not(.keep-draft), .toast-success');
            const hasNonAuthSuccess = Array.from(successNodes).some(node => {
                const txt = (node.textContent || '').trim();
                return txt !== '' && !/welcome back|logged in|signed in|two-factor/i.test(txt);
            });

            if (hasNonAuthSuccess && pending && pending.key) {
                this.clearDraft(pending.key);
            }
            sessionStorage.removeItem('nh_pending_draft_clear');
        } catch (e) {
            try { sessionStorage.removeItem('nh_pending_draft_clear'); } catch (ignored) {}
        }
    }

    _getByPath(obj, path) {
        const segments = path.split('.');
        let current = obj;
        for (const seg of segments) {
            if (current === null || current === undefined || typeof current !== 'object') {
                return undefined;
            }
            current = current[seg];
        }
        return current;
    }
}

window.AppState = new AppStateStore();
window.Store = window.AppState;

/**
 * Lightweight Loading Skeleton UI Component Suite
 */
window.NexHireSkeletons = {
    table: function(rows = 5, cols = 4) {
        let headersHtml = '';
        for (let c = 0; c < cols; c++) {
            headersHtml += `<th style="padding:16px;"><div class="skeleton skeleton-cell" style="width:${c === 0 ? '60%' : '75%'};" aria-hidden="true"></div></th>`;
        }
        let rowsHtml = '';
        for (let r = 0; r < rows; r++) {
            let cellsHtml = '';
            for (let c = 0; c < cols; c++) {
                cellsHtml += `<td style="padding:16px;"><div class="skeleton skeleton-cell" style="width:${c === 0 ? '70%' : (c === cols - 1 ? '45%' : '80%')};" aria-hidden="true"></div></td>`;
            }
            rowsHtml += `<tr>${cellsHtml}</tr>`;
        }
        return `
            <div class="table-responsive skeleton-table-container" role="status" aria-busy="true" aria-label="Loading table data">
                <table class="table skeleton-table" style="width:100%;">
                    <thead><tr>${headersHtml}</tr></thead>
                    <tbody>${rowsHtml}</tbody>
                </table>
            </div>
        `;
    },

    cards: function(count = 3) {
        let cardsHtml = '';
        for (let i = 0; i < count; i++) {
            cardsHtml += `
                <div class="skeleton-card" role="status" aria-busy="true" aria-label="Loading card content">
                    <div class="skeleton-header">
                        <div class="skeleton skeleton-avatar" aria-hidden="true"></div>
                        <div class="skeleton-title-group">
                            <div class="skeleton skeleton-title" aria-hidden="true"></div>
                            <div class="skeleton skeleton-subtitle" aria-hidden="true"></div>
                        </div>
                    </div>
                    <div class="skeleton-body">
                        <div class="skeleton skeleton-line" aria-hidden="true"></div>
                        <div class="skeleton skeleton-line short" aria-hidden="true"></div>
                    </div>
                    <div class="skeleton-badges">
                        <div class="skeleton skeleton-badge" aria-hidden="true"></div>
                        <div class="skeleton skeleton-badge" aria-hidden="true"></div>
                        <div class="skeleton skeleton-badge" style="width:90px;" aria-hidden="true"></div>
                    </div>
                    <div class="skeleton-footer">
                        <div class="skeleton skeleton-line" style="width:30%; height:12px;" aria-hidden="true"></div>
                        <div class="skeleton skeleton-btn" aria-hidden="true"></div>
                    </div>
                </div>
            `;
        }
        return cardsHtml;
    },

    stats: function(count = 4) {
        let statsHtml = '';
        for (let i = 0; i < count; i++) {
            statsHtml += `
                <div class="skeleton-stat-card" role="status" aria-busy="true" aria-label="Loading metric">
                    <div class="skeleton skeleton-stat-icon" aria-hidden="true"></div>
                    <div class="skeleton-stat-info">
                        <div class="skeleton skeleton-stat-num" aria-hidden="true"></div>
                        <div class="skeleton skeleton-stat-label" aria-hidden="true"></div>
                    </div>
                </div>
            `;
        }
        return `<div class="skeleton-stats-grid">${statsHtml}</div>`;
    },

    searchResults: function(count = 4) {
        let itemsHtml = '';
        for (let i = 0; i < count; i++) {
            itemsHtml += `
                <div class="site-search-item skeleton-search-item" style="pointer-events:none;" role="status" aria-busy="true">
                    <div class="skeleton" style="width:36px; height:36px; border-radius:10px; flex-shrink:0;" aria-hidden="true"></div>
                    <div style="flex:1; display:flex; flex-direction:column; gap:6px;">
                        <div class="skeleton" style="width:65%; height:14px; border-radius:4px;" aria-hidden="true"></div>
                        <div class="skeleton" style="width:40%; height:11px; border-radius:4px;" aria-hidden="true"></div>
                    </div>
                    <div class="skeleton" style="width:55px; height:20px; border-radius:12px;" aria-hidden="true"></div>
                </div>
            `;
        }
        return itemsHtml;
    },

    suggestions: function(count = 3) {
        let itemsHtml = '';
        for (let i = 0; i < count; i++) {
            itemsHtml += `
                <div style="display:flex; align-items:center; gap:10px; padding:10px 14px; pointer-events:none;" role="status" aria-busy="true">
                    <div class="skeleton" style="width:18px; height:18px; border-radius:4px; flex-shrink:0;" aria-hidden="true"></div>
                    <div class="skeleton" style="flex:1; height:14px; border-radius:4px;" aria-hidden="true"></div>
                </div>
            `;
        }
        return itemsHtml;
    }
};

/* ============================================
   Core Initialization & Intelligent Chunk Auto-Loading
   ============================================ */
function initCore() {
    if (window.AppState && typeof window.AppState.reconcilePendingDraftClear === 'function') {
        window.AppState.reconcilePendingDraftClear();
    }

    // Mobile navigation drawer & backdrop (read viewport before navbar class writes to prevent forced reflow)
    initNavToggle();

    // Navbar scroll effect
    initNavbarScroll();

    // Dark / Light Theme Controller
    initThemeToggle();

    // Dropdowns and server toast auto-dismiss
    initDropdownsAndToasts();

    // Accessible Skip to Content focus transfer controller
    initSkipToContent();

    // Intelligent Chunk Auto-Loading based on DOM elements
    const hiddenModalSelectAncestor = '.modal:not(.show), #floatingContactModal, #authPromptModal, #oneClickApplyModal, #reportModal, #reportJobModal, #supportModal, #invitePanelistModal, #endFeedbackModal, template, .template-row';
    const isMobileFilterHidden = typeof window.matchMedia === 'function' ? window.matchMedia('(max-width: 991px)').matches : (window.innerWidth <= 991);
    if (!window.NEXHIRE_DISABLE_MODERN_SELECT) {
        const hasVisibleSelect = Array.from(document.querySelectorAll('select:not([multiple]):not([hidden]):not([data-native-select="true"]):not([data-no-modern="true"]):not([data-no-modern-select="true"]):not(.modern-select-hidden)')).some(function (sel) {
            if (sel.closest(hiddenModalSelectAncestor)) return false;
            if (isMobileFilterHidden && sel.closest('.filters-aside')) return false;
            return true;
        });
        if (hasVisibleSelect) {
            NexHire.loadChunk('modern-select');
        } else if (document.querySelector('select') && !window.__nexhireLazySelectBound) {
            window.__nexhireLazySelectBound = true;
            const loadSelectChunkOnce = function () {
                if (!window.NEXHIRE_DISABLE_MODERN_SELECT && window.NexHire && typeof NexHire.loadChunk === 'function') {
                    NexHire.loadChunk('modern-select').then(function () {
                        if (typeof window.upgradeAllSelects === 'function') window.upgradeAllSelects();
                    });
                }
            };
            document.addEventListener('shown.bs.modal', loadSelectChunkOnce, { once: true });
            document.addEventListener('click', function onMobileFilterTrig(e) {
                if (e.target && e.target.closest && e.target.closest('.mobile-filter-trigger')) {
                    document.removeEventListener('click', onMobileFilterTrig);
                    loadSelectChunkOnce();
                }
            });
            document.addEventListener('focusin', function onSelFocus(e) {
                if (e.target && e.target.tagName === 'SELECT') {
                    document.removeEventListener('focusin', onSelFocus);
                    loadSelectChunkOnce();
                }
            });
        }
    }

    if (!window.NEXHIRE_DISABLE_LAZYLOAD && document.querySelector('[data-src], [data-bg], [data-background], img[data-lazy], iframe[data-src]')) {
        NexHire.loadChunk('lazyload');
    }

    if (document.querySelector('form[data-autosave]')) {
        NexHire.loadChunk('forms');
    }

    // Schedule optional interactive enhancement chunks cleanly after first paint
    const scheduleEnhancements = function () {
        const isAuthShell = !!(document.body && document.body.classList.contains('auth-layout-body'));
        if (document.querySelector('[data-confirm], [data-copy], [data-copy-target], .btn-copy, .copy-btn, form[onsubmit*="confirm("], a[onclick*="confirm("]')) {
            NexHire.loadChunk('modals');
        }
        if ((!isAuthShell && document.querySelector('form[method="post" i]:not(#floatingContactForm form), input[type="password"]'))
            || document.querySelector('form[data-autosave], form[data-ajax], input[type="file"], .strength-bar, .password-strength-bar')) {
            NexHire.loadChunk('forms');
        }
        if (document.querySelector('[data-count], .fade-in, .fade-in-up, time.last-updated-date, [data-last-updated], #scrollProgressBar, .faq-accordion-toggle, .faq-item, #floatingContactWrapper, #floatingContactBtn')) {
            NexHire.loadChunk('widgets');
        }
    };
    if (typeof requestIdleCallback === 'function') {
        requestIdleCallback(scheduleEnhancements, { timeout: 1500 });
    } else {
        setTimeout(scheduleEnhancements, 0);
    }
}

function initInstantPrefetch() {
    if (window.__nexhirePrefetchBooted || document.getElementById('dashboard-tab-content')) return;
    window.__nexhirePrefetchBooted = true;

    const prefetched = new Set([window.location.pathname + window.location.search]);
    const blockedPrefixes = ['/logout', '/login', '/register', '/api/', '/admin', '/recruiter', '/seeker', '/messages', '/notifications', '/checkout', '/payment', '/interview'];
    let hoverTimer = null;

    function shouldPrefetch(link) {
        if (!link || prefetched.size >= 16) return null;
        const href = link.getAttribute('href');
        if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) return null;
        if (link.target === '_blank' || link.hasAttribute('download') || link.classList.contains('no-prerender') || link.getAttribute('onclick')) return null;
        try {
            const url = new URL(href, window.location.origin);
            if (url.origin !== window.location.origin) return null;
            const path = url.pathname;
            if (blockedPrefixes.some(p => path.startsWith(p))) return null;
            const fullKey = path + url.search;
            if (prefetched.has(fullKey)) return null;
            return { url: url.href, key: fullKey };
        } catch (e) {
            return null;
        }
    }

    function doPrefetch(link) {
        const target = shouldPrefetch(link);
        if (!target) return;
        prefetched.add(target.key);
        const el = document.createElement('link');
        el.rel = 'prefetch';
        el.as = 'document';
        el.href = target.url;
        document.head.appendChild(el);
    }

    document.addEventListener('mouseover', (e) => {
        const link = e.target && e.target.closest ? e.target.closest('a') : null;
        if (!link) return;
        clearTimeout(hoverTimer);
        hoverTimer = setTimeout(() => doPrefetch(link), 65);
    }, { passive: true });

    document.addEventListener('pointerdown', (e) => {
        const link = e.target && e.target.closest ? e.target.closest('a') : null;
        if (link) doPrefetch(link);
    }, { passive: true });
}

document.addEventListener('DOMContentLoaded', function() {
    initCore();
    initInstantPrefetch();
    document.querySelectorAll('.table-responsive, .nh-ovx-auto').forEach(function(el, idx) {
        if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '0');
        if (!el.hasAttribute('role')) el.setAttribute('role', 'region');
        if (!el.hasAttribute('aria-label')) el.setAttribute('aria-label', 'Scrollable data table ' + (idx + 1));
    });
});

document.addEventListener('tab:loaded', () => {
    initCore();
    document.querySelectorAll('.table-responsive, .nh-ovx-auto').forEach(function(el, idx) {
        if (!el.hasAttribute('tabindex')) el.setAttribute('tabindex', '0');
        if (!el.hasAttribute('role')) el.setAttribute('role', 'region');
        if (!el.hasAttribute('aria-label')) el.setAttribute('aria-label', 'Scrollable data table ' + (idx + 1));
    });
    if (document.querySelector('select') && window.upgradeAllSelects) {
        window.upgradeAllSelects();
    }
    if (document.querySelector('img, iframe, [data-src], [data-bg]') && window.refreshLazyLoading) {
        window.refreshLazyLoading();
    }
});
