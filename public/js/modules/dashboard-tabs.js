/**
 * NexHire - Turbo Tab Engine & Dashboard Navigation Module
 * Provides 0ms instant tab navigation, in-memory fragment caching, background prefetching,
 * and keyboard accessible sidebar controls without inline script execution.
 */

// Standard component lifecycle triggered on Turbo/PJAX page transitions
window.addEventListener('tab:loaded', function(e) {
    const hasLocSelector = !!document.querySelector('.location-selector');
    if (hasLocSelector && typeof window.initLocationSelector === 'function') {
        document.querySelectorAll('.location-selector').forEach(window.initLocationSelector);
    } else if (hasLocSelector && !document.querySelector('script[data-dynamic-loc-sel]')) {
        const isMin = !!document.querySelector('script[src*="app.min.js"], script[src*="dashboard-tabs.min.js"]');
        const s = document.createElement('script');
        s.dataset.dynamicLocSel = '1';
        const nonceEl = document.querySelector('script[nonce]');
        if (nonceEl && nonceEl.nonce) s.nonce = nonceEl.nonce;
        const dashSrc = (document.querySelector('script[src*="dashboard-tabs"]') || {}).src || '/js/modules/dashboard-tabs.js';
        s.src = dashSrc.replace(/modules\/dashboard-tabs(\.min)?\.js.*$/, isMin ? 'location-selector.min.js' : 'location-selector.js');
        s.onload = function() {
            if (typeof window.initLocationSelector === 'function') {
                document.querySelectorAll('.location-selector').forEach(window.initLocationSelector);
            }
        };
        document.body.appendChild(s);
    }
    if (document.querySelector('select') && typeof window.upgradeAllSelects === 'function') {
        window.upgradeAllSelects();
    }
    if (typeof window.initDashboard === 'function') {
        try { window.initDashboard(); } catch (err) { console.error('Dashboard init error:', err); }
    }
});

document.addEventListener('click', function(e) {
    document.querySelectorAll('.dropdown.active').forEach(d => {
        if (!d.contains(e.target)) d.classList.remove('active');
    });
});

// Keyboard activation for accessible custom buttons
document.addEventListener('keydown', function(e) {
    if (e.key === 'Enter' || e.key === ' ') {
        const userBtn = e.target.closest('.nav-user');
        if (userBtn) {
            e.preventDefault();
            userBtn.parentElement.classList.toggle('active');
            userBtn.setAttribute('aria-expanded', userBtn.parentElement.classList.contains('active') ? 'true' : 'false');
            return;
        }
        const toggleBtn = e.target.closest('.nav-toggle');
        if (toggleBtn) {
            e.preventDefault();
            document.querySelector('.sidebar')?.classList.toggle('active');
            return;
        }
    }
    if (e.key === 'Escape') {
        document.querySelectorAll('.dropdown.active').forEach(d => d.classList.remove('active'));
    }
});

window.toggleSidebarCollapse = function() {
    const body = document.body;
    body.classList.toggle('sidebar-collapsed');
    const isCollapsed = body.classList.contains('sidebar-collapsed') ? '1' : '0';
    localStorage.setItem('nexhire_sidebar_collapsed', isCollapsed);
};

// Global sidebar submenu toggle
window.toggleSidebarSubmenu = function(el) {
    if (!el) return;
    el.classList.toggle('open');
    const submenu = el.nextElementSibling;
    if (submenu) {
        const isOpen = submenu.style.display === 'block'
            || (submenu.style.display === '' && (submenu.classList.contains('is-open') || window.getComputedStyle(submenu).display === 'block'));
        submenu.style.display = isOpen ? 'none' : 'block';
        submenu.classList.toggle('is-open', !isOpen);
    }
};
if (window.NexHireActions) {
    window.NexHireActions.register('toggleSidebarSubmenu', window.toggleSidebarSubmenu);
}

// =========================================================================
// ULTRA-FAST INSTANT TAB ENGINE (Turbo Fragment + In-Memory Cache + Prefetch)
// =========================================================================
(function() {
    window.__tabCache = window.__tabCache || new Map();
    window.__tabPrefetching = window.__tabPrefetching || new Set();

    let progressBarTimer = null;
    let currentAbortController = null;
    let renderSequence = 0;

    function getCleanUrlKey(rawUrl) {
        try {
            const u = new URL(rawUrl, window.location.origin);
            return u.pathname + (u.search || '');
        } catch (e) {
            return rawUrl;
        }
    }

    function getCleanPath(rawUrl) {
        try {
            const u = new URL(rawUrl, window.location.origin);
            return u.pathname.replace(/\/$/, '') || '/';
        } catch (e) {
            return rawUrl.split('?')[0].replace(/\/$/, '') || '/';
        }
    }

    function getBasePath() {
        const brandLink = document.querySelector('.nav-brand');
        if (brandLink) {
            try {
                const hrefAttr = brandLink.getAttribute('href');
                const urlObj = new URL(hrefAttr, window.location.origin);
                return urlObj.pathname.replace(/\/$/, '');
            } catch (e) {
                if (window.NEXHIRE_DEBUG || window.debugMode) { console.debug("Invalid base path URL:", e); }
            }
        }
        return '';
    }

    const basePath = getBasePath();

    function isEligibleTabUrl(href, linkElement) {
        if (!href || href === '#' || href.startsWith('#') || href.startsWith('javascript:')) return false;
        if (linkElement) {
            if (linkElement.getAttribute('onclick') || 
                linkElement.getAttribute('target') === '_blank' || 
                linkElement.hasAttribute('download') || 
                linkElement.classList.contains('no-pjax')) {
                return false;
            }
        }

        let targetPath = "";
        try {
            const targetUrl = new URL(href, window.location.origin);
            if (targetUrl.origin !== window.location.origin) return false;
            targetPath = targetUrl.pathname;
        } catch (err) {
            targetPath = href.split('?')[0];
        }

        let relativePath = targetPath;
        if (basePath && relativePath.startsWith(basePath)) {
            relativePath = relativePath.substring(basePath.length);
        }
        if (!relativePath.startsWith('/')) {
            relativePath = '/' + relativePath;
        }

        const isDashboardUrl = relativePath.startsWith('/seeker') || 
                               relativePath.startsWith('/recruiter') || 
                               relativePath.startsWith('/admin') || 
                               relativePath.startsWith('/messages') || 
                               relativePath.startsWith('/notifications');

        if (!isDashboardUrl) return false;

        if (href.includes('logout') || href.includes('export') || href.includes('download')) {
            return false;
        }

        return true;
    }

    // Top gradient progress line
    function startProgress() {
        clearTimeout(progressBarTimer);
        progressBarTimer = setTimeout(() => {
            const bar = document.getElementById('tab-progress-bar');
            if (bar) {
                bar.style.opacity = '1';
                bar.style.width = '40%';
                setTimeout(() => {
                    if (bar.style.opacity === '1') bar.style.width = '75%';
                }, 120);
            }
        }, 40);
    }

    function endProgress() {
        clearTimeout(progressBarTimer);
        const bar = document.getElementById('tab-progress-bar');
        if (bar) {
            bar.style.width = '100%';
            setTimeout(() => {
                bar.style.opacity = '0';
                setTimeout(() => { bar.style.width = '0%'; }, 200);
            }, 100);
        }
    }

    // Background prefetch for instant navigation on click (never prefetch stateful/side-effect URLs)
    function prefetchTab(url) {
        if (!url) return;
        const key = getCleanUrlKey(url);
        if (/\/(take|room|checkout|hold|delete|archive|logout|export|download|unsubscribe|verify)\b/i.test(key) || /\/messages\/\d+/i.test(key)) {
            return;
        }
        if (window.__tabCache.has(key) || window.__tabPrefetching.has(key)) return;

        window.__tabPrefetching.add(key);
        fetch(url, {
            redirect: 'manual',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-PJAX': 'true',
                'X-Fragment': '1',
                'X-Prefetch': '1'
            },
            credentials: 'same-origin'
        })
        .then(res => {
            if (!res.ok || res.redirected) throw new Error('Prefetch error');
            const contentType = res.headers.get('content-type') || '';
            if (!contentType.includes('text/html')) throw new Error('Non-HTML');
            const pjaxTitle = res.headers.get('X-PJAX-Title') || '';
            return res.text().then(html => ({ html, title: pjaxTitle }));
        })
        .then(result => {
            if (result && result.html) {
                window.__tabCache.set(key, {
                    html: result.html,
                    title: result.title,
                    cachedAt: Date.now()
                });
            }
        })
        .catch(() => {})
        .finally(() => {
            window.__tabPrefetching.delete(key);
        });
    }

    // Parse document title
    function extractTitle(html, fallbackTitle) {
        if (fallbackTitle) return fallbackTitle;
        const metaMatch = html.match(/id=["']pjax-meta["'][^>]*data-title=["']([^"']+)["']/i);
        if (metaMatch && metaMatch[1]) return metaMatch[1];
        const titleMatch = html.match(/<title[^>]*>([^<]+)<\/title>/i);
        if (titleMatch && titleMatch[1]) return titleMatch[1];
        return document.title;
    }

    // Parse fragment HTML or extract from full layout
    function extractTabHtml(rawHtml, targetUrl) {
        if (!rawHtml) return null;
        
        // If Turbo fragment response
        if (rawHtml.includes('id="pjax-meta"') || (!rawHtml.includes('<!DOCTYPE') && !rawHtml.includes('<html'))) {
            return rawHtml;
        }

        // Full HTML fallback (strip <head>/<style> before DOMParser to avoid CSP style-src-elem violations)
        const parser = new DOMParser();
        const safeRawHtml = rawHtml.replace(/<head\b[^>]*>[\s\S]*?<\/head>/gi, '').replace(/<style\b[^>]*>[\s\S]*?<\/style>/gi, '');
        const doc = parser.parseFromString(safeRawHtml, 'text/html');

        const tabContent = doc.getElementById('dashboard-tab-content');
        if (tabContent) return tabContent.innerHTML;

        const mainContent = doc.querySelector('.dashboard-content');
        if (mainContent) return mainContent.innerHTML;

        return null;
    }

    // Execute inline and external scripts sequentially (preserving active CSP nonce & waiting for external bundles)
    function executeContentScripts(container, stagedScripts = null, activeNonce = '') {
        if (!container) return null;
        const resolvedNonce = activeNonce || (document.querySelector('script[nonce]')?.nonce || '');

        const items = (Array.isArray(stagedScripts) && stagedScripts.length > 0)
            ? stagedScripts.map(({ marker, oldScript, hasNonce }) => ({ target: marker, oldScript, hasNonce }))
            : Array.from(container.querySelectorAll('script')).map(oldScript => ({
                target: oldScript,
                oldScript,
                hasNonce: oldScript.hasAttribute('nonce') || Boolean(oldScript.nonce),
            }));

        const hasExternal = items.some(item => item.oldScript && item.oldScript.src && !item.oldScript.hasAttribute('async'));
        const buildScript = (oldScript, hasNonce) => {
            const newScript = document.createElement('script');
            const keepAsync = oldScript.hasAttribute('async');
            Array.from(oldScript.attributes).forEach(attr => {
                if (attr.name !== 'nonce' && attr.name !== 'defer') {
                    newScript.setAttribute(attr.name, attr.value);
                }
            });
            if (hasNonce && resolvedNonce) {
                newScript.setAttribute('nonce', resolvedNonce);
                newScript.nonce = resolvedNonce;
            }
            if (oldScript.src) {
                newScript.async = keepAsync;
                newScript.src = oldScript.src;
            } else {
                newScript.textContent = oldScript.textContent;
            }
            return newScript;
        };

        if (!hasExternal) {
            items.forEach(({ target, oldScript, hasNonce }) => {
                if (!target || !target.parentNode) return;
                target.parentNode.replaceChild(buildScript(oldScript, hasNonce), target);
            });
            return null;
        }

        const runIndex = (idx) => {
            while (idx < items.length) {
                const { target, oldScript, hasNonce } = items[idx++];
                if (!target || !target.parentNode) continue;
                const newScript = buildScript(oldScript, hasNonce);
                if (!oldScript.src || oldScript.hasAttribute('async')) {
                    target.parentNode.replaceChild(newScript, target);
                    continue;
                }
                return new Promise(resolve => {
                    let done = false;
                    const finish = () => {
                        if (done) return;
                        done = true;
                        clearTimeout(timer);
                        resolve();
                    };
                    const timer = setTimeout(finish, 5000);
                    newScript.addEventListener('load', finish, { once: true });
                    newScript.addEventListener('error', finish, { once: true });
                    target.parentNode.replaceChild(newScript, target);
                }).then(() => runIndex(idx));
            }
            return Promise.resolve();
        };

        return runIndex(0);
    }

    // Update active state in sidebar navigation (A15-BUG-08 + A02-BUG-05: preserve query string & normalize aliases)
    const SEEKER_PATH_ALIASES = {
        '/jobseeker': '/seeker/dashboard',
        '/jobseeker/dashboard': '/seeker/dashboard',
        '/jobseeker/profile': '/seeker/profile',
        '/jobseeker/applications': '/seeker/applications',
        '/jobseeker/saved-jobs': '/seeker/saved-jobs',
        '/jobseeker/job-alerts': '/seeker/job-alerts',
        '/jobseeker/alerts': '/seeker/job-alerts',
        '/jobseeker/settings': '/seeker/settings',
        '/resume-builder': '/seeker/resume-builder',
    };
    function updateActiveSidebarLink(currentUrl) {
        const rawClean = getCleanPath(currentUrl);
        const currentPath = SEEKER_PATH_ALIASES[rawClean] || rawClean;
        let currentFull = currentPath;
        try {
            const u = new URL(currentUrl, window.location.origin);
            currentFull = u.pathname.replace(/\/+$/, '') + (u.search || '');
        } catch (e) {}
        const allLinks = Array.from(document.querySelectorAll('.sidebar-link, .sidebar-submenu-link'));
        const hasExactQueryMatch = allLinks.some(link => {
            const href = link.getAttribute('href');
            if (!href || !href.includes('?')) return false;
            try {
                const lu = new URL(href, window.location.origin);
                return (lu.pathname.replace(/\/+$/, '') + (lu.search || '')) === currentFull;
            } catch (e) {
                return false;
            }
        });
        allLinks.forEach(link => {
            const href = link.getAttribute('href');
            if (!href) return;
            if (hasExactQueryMatch) {
                try {
                    const lu = new URL(href, window.location.origin);
                    const linkFull = lu.pathname.replace(/\/+$/, '') + (lu.search || '');
                    link.classList.toggle('active', linkFull === currentFull);
                } catch (e) {
                    link.classList.remove('active');
                }
            } else {
                const linkPath = getCleanPath(href);
                link.classList.toggle('active', !href.includes('?') && linkPath === currentPath);
            }
        });
    }

    // Render tab HTML into page
    function renderTab(html, title, url, pushState = true) {
        const container = document.getElementById('dashboard-tab-content') || document.querySelector('.dashboard-content');
        if (!container) {
            window.location.href = url;
            return;
        }

        const tabHtml = extractTabHtml(html, url);
        if (!tabHtml) {
            window.location.href = url;
            return;
        }

        // Teardown previous tab lifecycle listeners & components
        if (window.__tabAbortController) {
            try { window.__tabAbortController.abort(); } catch (e) {}
        }
        window.__tabAbortController = new AbortController();
        document.dispatchEvent(new CustomEvent('tab:unload', { detail: { nextUrl: url } }));

        // Smooth instant transition with CSP nonce harmonization on inert fragment
        const activeNonce = document.querySelector('script[nonce]')?.nonce || '';
        const tmpl = document.createElement('template');
        tmpl.innerHTML = tabHtml;
        const stagedScripts = [];
        if (activeNonce) {
            tmpl.content.querySelectorAll('style[nonce]').forEach(styleEl => {
                if (styleEl.hasAttribute('nonce') || Boolean(styleEl.nonce)) {
                    styleEl.setAttribute('nonce', activeNonce);
                }
            });
        }
        tmpl.content.querySelectorAll('script').forEach(oldScript => {
            const hasNonce = oldScript.hasAttribute('nonce') || Boolean(oldScript.nonce);
            const marker = document.createComment('pjax-script');
            oldScript.parentNode.replaceChild(marker, oldScript);
            stagedScripts.push({ marker, oldScript, hasNonce });
        });

        container.setAttribute('aria-busy', 'false');
        container.style.opacity = '1';
        container.style.pointerEvents = '';
        container.replaceChildren(tmpl.content);

        const myRenderSeq = ++renderSequence;

        // Sync title
        const resolvedTitle = extractTitle(html, title);
        if (resolvedTitle) {
            document.title = resolvedTitle;
        }

        // Sync history BEFORE executing scripts so init handlers see the target URL & query params
        if (pushState) {
            history.pushState({ pjax: true, url }, '', url);
        }

        // Sync sidebar highlight
        updateActiveSidebarLink(url);

        // Auto-close mobile sidebar if open
        const sidebar = document.querySelector('.sidebar');
        if (sidebar && sidebar.classList.contains('active')) {
            sidebar.classList.remove('active');
        }

        // Scroll to top
        window.scrollTo({ top: 0, behavior: 'instant' });

        const finalizeRender = () => {
            if (myRenderSeq !== renderSequence) return;

            // Re-trigger DOM lifecycle events and reinitialize global components
            setTimeout(() => {
                if (myRenderSeq !== renderSequence) return;
                try {
                    document.dispatchEvent(new CustomEvent('DOMContentLoaded', { bubbles: true }));
                    window.dispatchEvent(new CustomEvent('load', { bubbles: true }));
                } catch (e) {}

                if (typeof initDropdownsAndToasts === 'function') initDropdownsAndToasts();
                if (typeof initCounters === 'function') initCounters();
                if (typeof initScrollAnimations === 'function') initScrollAnimations();
                if (typeof initFaqAccordions === 'function') initFaqAccordions();
            }, 15);

            // Dispatch global notification events on both document and window
            const tabEvt = new CustomEvent('tab:loaded', { detail: { url } });
            const pageEvt = new CustomEvent('page:updated', { detail: { url } });
            document.dispatchEvent(tabEvt);
            window.dispatchEvent(tabEvt);
            document.dispatchEvent(pageEvt);
            window.dispatchEvent(pageEvt);
        };

        // Re-execute scripts with active shell nonce
        const scriptPromise = executeContentScripts(container, stagedScripts, activeNonce);
        if (scriptPromise && typeof scriptPromise.then === 'function') {
            scriptPromise.then(finalizeRender);
        } else {
            finalizeRender();
        }
    }

    // Monotonic sequence guard to discard stale PJAX responses (A02-BUG-03)
    let navSeq = 0;

    // Navigate to tab
    function navigateToTab(url, pushState = true) {
        const key = getCleanUrlKey(url);
        navSeq++;

        // Always abort any pending in-flight tab fetch so stale responses cannot overwrite this navigation
        if (currentAbortController) {
            currentAbortController.abort();
            currentAbortController = null;
        }
        endProgress();

        // 1. IN-MEMORY CACHE HIT: 0ms INSTANT NAVIGATION
        if (window.__tabCache.has(key)) {
            const cached = window.__tabCache.get(key);
            const tabContainer = document.getElementById('dashboard-tab-content') || document.querySelector('.dashboard-content');
            if (tabContainer) {
                tabContainer.setAttribute('aria-busy', 'false');
                tabContainer.style.opacity = '1';
                tabContainer.style.pointerEvents = '';
            }
            renderTab(cached.html, cached.title, url, pushState);

            // Non-blocking background revalidation if older than 20s
            if (Date.now() - cached.cachedAt > 20000) {
                fetchFreshTab(url, false);
            }
            return;
        }

        // 2. CACHE MISS: Fetch immediately
        fetchFreshTab(url, pushState);
    }

    function fetchFreshTab(url, pushState = true) {
        startProgress();
        const myNavSeq = navSeq;

        if (currentAbortController) {
            currentAbortController.abort();
        }
        currentAbortController = new AbortController();

        const key = getCleanUrlKey(url);

        const tabContainer = document.getElementById('dashboard-tab-content') || document.querySelector('.dashboard-content');
        if (tabContainer) {
            tabContainer.setAttribute('aria-busy', 'true');
            tabContainer.style.transition = 'opacity 0.12s ease';
            tabContainer.style.opacity = '0.75';
        }

        fetch(url, {
            signal: currentAbortController.signal,
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-PJAX': 'true',
                'X-Fragment': '1'
            },
            credentials: 'same-origin'
        })
        .then(response => {
            if (!response.ok) throw new Error('HTTP error ' + response.status);
            if (response.redirected && !isEligibleTabUrl(response.url, null)) {
                window.location.href = response.url;
                return null;
            }
            const contentType = response.headers.get('content-type') || '';
            if (!contentType.includes('text/html')) {
                throw new Error('Non-HTML response');
            }
            const pjaxTitle = response.headers.get('X-PJAX-Title') || '';
            return response.text().then(html => ({
                html,
                title: pjaxTitle,
                finalUrl: response.redirected ? response.url : url,
                redirected: response.redirected
            }));
        })
        .then(result => {
            if (!result || myNavSeq !== navSeq) return;
            const { html, title, finalUrl, redirected } = result;

            if (redirected) {
                window.__tabCache.delete(key);
                window.__tabCache.delete(getCleanUrlKey(finalUrl));
            } else {
                window.__tabCache.set(key, {
                    html,
                    title,
                    cachedAt: Date.now()
                });
            }

            endProgress();
            renderTab(html, title, finalUrl, pushState);
        })
        .catch(err => {
            if (err.name === 'AbortError') return;
            endProgress();
            if (tabContainer) {
                tabContainer.setAttribute('aria-busy', 'false');
                tabContainer.style.opacity = '1';
                tabContainer.style.pointerEvents = '';
            }
            if (window.NEXHIRE_DEBUG || window.debugMode) { console.warn('Tab navigation fallback:', err); }
            window.location.href = url;
        });
    }

    // Initialization on DOMContentLoaded
    document.addEventListener('DOMContentLoaded', function() {
        // Populate current active page in cache
        const initialContainer = document.getElementById('dashboard-tab-content');
        if (initialContainer) {
            const currentKey = getCleanUrlKey(window.location.href);
            window.__tabCache.set(currentKey, {
                html: initialContainer.innerHTML,
                title: document.title,
                cachedAt: Date.now()
            });
        }

        // Prefetch on hover (150ms-300ms before click completes)
        document.addEventListener('mouseover', function(e) {
            const link = e.target.closest('a');
            if (link && isEligibleTabUrl(link.getAttribute('href'), link)) {
                prefetchTab(link.href);
            }
        }, { passive: true });

        // Prefetch on pointerdown/touchstart (early touch start)
        document.addEventListener('pointerdown', function(e) {
            const link = e.target.closest('a');
            if (link && isEligibleTabUrl(link.getAttribute('href'), link)) {
                prefetchTab(link.href);
            }
        }, { passive: true });

        // Click handler
        document.body.addEventListener('click', function(e) {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
                return;
            }

            const link = e.target.closest('a');
            if (!link) return;

            const href = link.getAttribute('href');
            if (!isEligibleTabUrl(href, link)) return;

            e.preventDefault();
            navigateToTab(link.href, true);
        });

        // Browser back/forward
        window.addEventListener('popstate', function() {
            navigateToTab(window.location.href, false);
        });

        // Auto-hide static server toasts after 5 seconds
        document.querySelectorAll('.toast').forEach(toast => {
            setTimeout(() => { toast.classList.add('hiding'); setTimeout(() => toast.remove(), 300); }, 5000);
        });
    });
})();
