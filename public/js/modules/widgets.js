/**
 * NexHire - Interactive Widgets & Attribution Engine Module
 * Animated counters, scroll depth progress bar, route transition bar,
 * WCAG accessible FAQ accordions with deep linking, speed-dial floating contact, and UTM marketing tracker.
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
     * Animated number counter (High-Performance RAF with Timestamp Interpolation)
     */
    function initCounters() {
        const counters = document.querySelectorAll('[data-count]');
        if (!counters.length) return;

        const vh = window.innerHeight || 800;
        if (typeof IntersectionObserver !== 'undefined') {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        animateCounter(entry.target);
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.5 });

            // Skip animating SSR numbers already visible above the initial fold to avoid 2s Hero paint churn
            counters.forEach(counter => {
                if (counter.getBoundingClientRect().top >= vh) {
                    observer.observe(counter);
                }
            });
        }
    }

    function animateCounter(element) {
        const target = parseInt(element.getAttribute('data-count'), 10) || 0;
        const duration = 2000;
        const startTime = performance.now();

        function step(currentTime) {
            const elapsed = currentTime - startTime;
            const progress = Math.min(elapsed / duration, 1);
            const easeOut = progress * (2 - progress);
            const current = Math.floor(easeOut * target);
            element.textContent = formatNumber(current);

            if (progress < 1) {
                requestAnimationFrame(step);
            } else {
                element.textContent = formatNumber(target);
            }
        }

        requestAnimationFrame(step);
    }

    function formatNumber(num) {
        if (num >= 1000) return (num / 1000).toFixed(num >= 10000 ? 0 : 1) + 'K+';
        return num.toString();
    }

    /**
     * Scroll animations
     */
    function initScrollAnimations() {
        // Fade animations run on CSS compositor without JS style/layout thrash
        return;
    }

    /**
     * Universal Last Updated Date Formatter & Live Relative Tooltip Sync
     */
    function initLastUpdatedDates() {
        const timeElements = document.querySelectorAll('time.last-updated-date[datetime], [data-last-updated]');
        timeElements.forEach(el => {
            const dtStr = el.getAttribute('datetime') || el.dataset.lastUpdated;
            if (!dtStr) return;

            const dt = new Date(dtStr);
            if (isNaN(dt.getTime())) return;

            if (!el.getAttribute('title')) {
                const now = new Date();
                const diffSec = Math.floor((now.getTime() - dt.getTime()) / 1000);
                let rel = '';
                if (diffSec < 60) rel = 'Updated just now';
                else if (diffSec < 3600) rel = `Updated ${Math.floor(diffSec / 60)}m ago`;
                else if (diffSec < 86400) rel = `Updated ${Math.floor(diffSec / 3600)}h ago`;
                else if (diffSec < 604800) rel = `Updated ${Math.floor(diffSec / 86400)}d ago`;
                else rel = `Updated on ${dt.toLocaleDateString(undefined, { year: 'numeric', month: 'short', day: 'numeric' })}`;

                el.setAttribute('title', rel);
            }
        });
    }

    const formatLastUpdatedDate = function (dateInput) {
        if (!dateInput) return null;
        const dt = new Date(dateInput);
        if (isNaN(dt.getTime())) return null;

        const iso = dt.toISOString().split('T')[0];
        const formatted = dt.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
        const now = new Date();
        const diffSec = Math.floor((now.getTime() - dt.getTime()) / 1000);
        let relative = '';
        if (diffSec < 60) relative = 'Just now';
        else if (diffSec < 3600) relative = `${Math.floor(diffSec / 60)}m ago`;
        else if (diffSec < 86400) relative = `${Math.floor(diffSec / 3600)}h ago`;
        else if (diffSec < 604800) relative = `${Math.floor(diffSec / 86400)}d ago`;
        else relative = formatted;

        return { iso, formatted, relative };
    };

    /**
     * Top Page Transition Progress Bar & Loading Controllers
     */
    const PageLoader = {
        bar: null,
        timer: null,
        doneTimer: null,
        resetTimer: null,
        progress: 0,
        getBar() {
            if (!this.bar) {
                this.bar = document.getElementById('pageLoadingBar');
                if (!this.bar) {
                    this.bar = document.createElement('div');
                    this.bar.id = 'pageLoadingBar';
                    this.bar.className = 'page-loading-bar';
                    this.bar.setAttribute('role', 'progressbar');
                    this.bar.setAttribute('aria-hidden', 'true');
                    document.body.prepend(this.bar);
                }
            }
            return this.bar;
        },
        start() {
            const bar = this.getBar();
            if (!bar) return;
            clearInterval(this.timer);
            clearTimeout(this.doneTimer);
            clearTimeout(this.resetTimer);
            this.progress = 14;
            bar.style.width = this.progress + '%';
            bar.classList.add('active');
            this.timer = setInterval(() => {
                if (this.progress < 65) {
                    this.progress += Math.random() * 12 + 6;
                } else if (this.progress < 90) {
                    this.progress += Math.random() * 4 + 1;
                }
                bar.style.width = Math.min(this.progress, 92) + '%';
            }, 180);
        },
        set(percent) {
            const bar = this.getBar();
            if (!bar) return;
            this.progress = Math.min(Math.max(percent, 0), 100);
            bar.style.width = this.progress + '%';
            if (this.progress >= 100) {
                this.done();
            } else {
                bar.classList.add('active');
            }
        },
        done() {
            const bar = this.getBar();
            if (!bar) return;
            clearInterval(this.timer);
            clearTimeout(this.doneTimer);
            clearTimeout(this.resetTimer);
            bar.style.width = '100%';
            this.doneTimer = setTimeout(() => {
                bar.classList.remove('active');
                this.resetTimer = setTimeout(() => {
                    bar.style.width = '0%';
                    this.progress = 0;
                }, 250);
            }, 180);
        }
    };

    /**
     * Element / Container Loading Overlay Helpers
     */
    const showLoadingOverlay = function (element, message = 'Loading...') {
        if (typeof element === 'string') element = document.querySelector(element);
        if (!element) return;
        element.style.position = 'relative';
        let overlay = element.querySelector(':scope > .loading-overlay');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.className = 'loading-overlay';
            overlay.innerHTML = `
                <div class="spinner-dual"></div>
                <div class="loading-overlay-msg">${escapeHtml(message)}</div>
            `;
            element.appendChild(overlay);
        } else {
            const msgEl = overlay.querySelector('.loading-overlay-msg');
            if (msgEl) msgEl.textContent = message;
        }
        requestAnimationFrame(() => overlay.classList.add('active'));
    };

    const hideLoadingOverlay = function (element) {
        if (typeof element === 'string') element = document.querySelector(element);
        if (!element) return;
        const overlay = element.querySelector(':scope > .loading-overlay');
        if (overlay) {
            overlay.classList.remove('active');
            setTimeout(() => overlay.remove(), 250);
        }
    };

    /**
     * Programmatic Button Loading Helper
     */
    const setButtonLoading = function (button, isLoading, loadingText = 'Processing...') {
        if (typeof button === 'string') button = document.querySelector(button);
        if (!button) return;
        if (isLoading) {
            if (!button.dataset.origHtml) {
                button.dataset.origHtml = button.innerHTML;
            }
            button.style.minWidth = button.offsetWidth + 'px';
            button.disabled = true;
            button.classList.add('btn-loading');
            button.innerHTML = `<span class="spinner-btn"></span> ${escapeHtml(loadingText)}`;
        } else {
            button.disabled = false;
            button.classList.remove('btn-loading');
            if (button.dataset.origHtml) {
                button.innerHTML = button.dataset.origHtml;
                delete button.dataset.origHtml;
            }
        }
    };

    /**
     * Initialize Internal Link Interception for Smooth Route Loading Bar
     */
    function initPageLoader() {
        document.addEventListener('click', function (e) {
            const link = e.target.closest('a[href]');
            if (!link) return;

            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) return;
            if (link.getAttribute('target') === '_blank' || link.hasAttribute('download')) return;
            if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            if (link.hasAttribute('data-no-loader')) return;

            try {
                const url = new URL(link.href, window.location.origin);
                if (url.origin === window.location.origin && (url.pathname !== window.location.pathname || url.search !== window.location.search)) {
                    PageLoader.start();
                }
            } catch (err) { }
        });

        window.addEventListener('pageshow', function () {
            PageLoader.done();
        });
    }

    /**
     * Global Scroll Reading Depth Progress Bar Controller
     */
    function initScrollProgressBar() {
        const bar = document.getElementById('scrollProgressBar');
        if (!bar) return;

        let ticking = false;

        function update() {
            const scrollTop = window.scrollY || document.documentElement.scrollTop || 0;
            if (scrollTop <= 10) {
                bar.style.width = '0%';
                bar.setAttribute('aria-valuenow', '0');
                bar.style.opacity = '0';
                ticking = false;
                return;
            }
            const scrollHeight = document.documentElement.scrollHeight - window.innerHeight;
            const pct = scrollHeight > 0 ? Math.min(Math.max((scrollTop / scrollHeight) * 100, 0), 100) : 0;

            bar.style.width = pct + '%';
            bar.setAttribute('aria-valuenow', Math.round(pct));
            bar.style.opacity = '1';
            ticking = false;
        }

        window.addEventListener('scroll', function () {
            if (!ticking) {
                window.requestAnimationFrame(update);
                ticking = true;
            }
        }, { passive: true });

        window.addEventListener('resize', function () {
            window.requestAnimationFrame(update);
        }, { passive: true });

        if ((window.scrollY || document.documentElement.scrollTop || 0) > 10) {
            window.requestAnimationFrame(update);
        }
    }

    /**
     * Global FAQ Accordion Toggle & Interactive Filter Engine
     */
    function initFaqAccordions() {
        if (window.__faqAccordionsInitialized) return;
        window.__faqAccordionsInitialized = true;

        // 1. Accordion Toggle Click Delegation
        document.addEventListener('click', function (e) {
            const toggle = e.target.closest('.faq-accordion-toggle, .faq-question, .accordion-header, .accordion-button');
            if (toggle) {
                e.preventDefault();
                toggleFaqAccordion(toggle);
                return;
            }

            // Expand / Collapse All Button
            const toggleAllBtn = e.target.closest('#faqToggleAllBtn, .btn-faq-action-toggle-all');
            if (toggleAllBtn) {
                e.preventDefault();
                toggleAllFaqs();
                return;
            }

            // Category Filter Pills
            const categoryBtn = e.target.closest('.faq-category-btn');
            if (categoryBtn) {
                e.preventDefault();
                const parent = categoryBtn.closest('.faq-categories-nav') || document;
                parent.querySelectorAll('.faq-category-btn').forEach(btn => {
                    btn.classList.remove('active');
                    btn.setAttribute('aria-selected', 'false');
                });
                categoryBtn.classList.add('active');
                categoryBtn.setAttribute('aria-selected', 'true');
                filterFaqs();
                return;
            }

            // Clear Search Button
            const clearBtn = e.target.closest('#faqClearSearchBtn');
            if (clearBtn) {
                e.preventDefault();
                const searchInput = document.getElementById('faqSearchInput');
                if (searchInput) {
                    searchInput.value = '';
                    clearBtn.style.display = 'none';
                    searchInput.focus();
                    filterFaqs();
                }
                return;
            }

            // Reset Search Button in Empty State
            const resetBtn = e.target.closest('#faqResetSearchBtn');
            if (resetBtn) {
                e.preventDefault();
                const searchInput = document.getElementById('faqSearchInput');
                if (searchInput) searchInput.value = '';
                const clearBtnEl = document.getElementById('faqClearSearchBtn');
                if (clearBtnEl) clearBtnEl.style.display = 'none';

                const allCatBtn = document.querySelector('.faq-category-btn[data-category="all"]');
                if (allCatBtn) {
                    document.querySelectorAll('.faq-category-btn').forEach(btn => {
                        btn.classList.remove('active');
                        btn.setAttribute('aria-selected', 'false');
                    });
                    allCatBtn.classList.add('active');
                    allCatBtn.setAttribute('aria-selected', 'true');
                }
                if (searchInput) searchInput.focus();
                filterFaqs();
                return;
            }
        });

        // 2. Keyboard Navigation
        document.addEventListener('keydown', function (e) {
            const toggle = e.target.closest('.faq-accordion-toggle, .faq-question, .accordion-header, .accordion-button');
            if (!toggle) return;

            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                toggleFaqAccordion(toggle);
                return;
            }

            if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) {
                const container = toggle.closest('.faq-list, .accordion, section') || document;
                const allToggles = Array.from(container.querySelectorAll('.faq-accordion-toggle, .faq-question, .accordion-button'))
                    .filter(t => {
                        const item = t.closest('.faq-accordion-item, .faq-item, .accordion-item');
                        return !item || !item.classList.contains('faq-item-hidden');
                    });

                if (allToggles.length <= 1) return;
                const currentIndex = allToggles.indexOf(toggle);
                if (currentIndex === -1) return;

                let nextIndex = currentIndex;
                if (e.key === 'ArrowDown') {
                    nextIndex = (currentIndex + 1) % allToggles.length;
                } else if (e.key === 'ArrowUp') {
                    nextIndex = (currentIndex - 1 + allToggles.length) % allToggles.length;
                } else if (e.key === 'Home') {
                    nextIndex = 0;
                } else if (e.key === 'End') {
                    nextIndex = allToggles.length - 1;
                }

                e.preventDefault();
                allToggles[nextIndex].focus();
            }
        });

        // 3. Search Input Event Listener
        const searchInput = document.getElementById('faqSearchInput');
        if (searchInput) {
            let debounceTimer = null;
            searchInput.addEventListener('input', function () {
                const clearBtn = document.getElementById('faqClearSearchBtn');
                if (clearBtn) {
                    clearBtn.style.display = searchInput.value.trim() ? 'block' : 'none';
                }
                clearTimeout(debounceTimer);
                debounceTimer = setTimeout(() => {
                    filterFaqs();
                }, 120);
            });
        }

        // 4. URL Deep-Linking & Initial Filter
        initFaqDeepLinking();
    }

    function initFaqDeepLinking() {
        try {
            const params = new URLSearchParams(window.location.search);
            const searchQuery = params.get('search') || params.get('q');
            const categorySlug = params.get('category') || params.get('cat');

            if (categorySlug) {
                const targetCatBtn = document.querySelector(`.faq-category-btn[data-category="${categorySlug}"]`);
                if (targetCatBtn) {
                    document.querySelectorAll('.faq-category-btn').forEach(btn => {
                        btn.classList.remove('active');
                        btn.setAttribute('aria-selected', 'false');
                    });
                    targetCatBtn.classList.add('active');
                    targetCatBtn.setAttribute('aria-selected', 'true');
                }
            }

            if (searchQuery) {
                const searchInput = document.getElementById('faqSearchInput');
                if (searchInput) {
                    searchInput.value = searchQuery;
                    const clearBtn = document.getElementById('faqClearSearchBtn');
                    if (clearBtn) clearBtn.style.display = 'block';
                }
            }

            if (searchQuery || categorySlug) {
                filterFaqs();
            }

            if (window.location.hash) {
                const hash = window.location.hash.replace(/^#/, '');
                let targetItem = document.getElementById(hash);
                if (!targetItem) {
                    const num = hash.replace(/^[^\d]+/, '');
                    if (num) {
                        targetItem = document.getElementById(`faq-item-${num}`) || document.getElementById(`faq-${num}`);
                    }
                }

                if (targetItem) {
                    const toggle = targetItem.querySelector('.faq-accordion-toggle, .faq-question, .accordion-button');
                    if (toggle) {
                        setTimeout(() => {
                            toggleFaqAccordion(toggle, true);
                            targetItem.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            toggle.focus();
                        }, 250);
                    }
                }
            }
        } catch (e) {
            if (window.NEXHIRE_DEBUG || window.debugMode) { console.warn('FAQ deep-linking error:', e); }
        }
    }

    const toggleFaqAccordion = function (trigger, forceState = null, keepSiblings = false) {
        if (!trigger) return;
        const item = trigger.closest('.faq-accordion-item, .faq-item, .accordion-item');
        if (!item) return;

        const content = item.querySelector('.faq-accordion-content, .faq-answer, .accordion-collapse, .accordion-body');
        const isCurrentlyActive = item.classList.contains('active') || item.classList.contains('open') || item.classList.contains('show');
        const shouldOpen = forceState !== null ? forceState : !isCurrentlyActive;

        if (shouldOpen && !keepSiblings) {
            const container = item.closest('.faq-list, .accordion, section') || item.parentElement;
            if (container) {
                container.querySelectorAll('.faq-accordion-item, .faq-item, .accordion-item').forEach(sibling => {
                    if (sibling !== item) {
                        sibling.classList.remove('active', 'open', 'show');
                        const sibToggle = sibling.querySelector('.faq-accordion-toggle, .faq-question, .accordion-button, .accordion-header');
                        if (sibToggle) sibToggle.setAttribute('aria-expanded', 'false');
                        const sibContent = sibling.querySelector('.faq-accordion-content, .faq-answer, .accordion-collapse, .accordion-body');
                        if (sibContent) {
                            sibContent.style.maxHeight = '0px';
                            if (sibContent.classList.contains('faq-answer')) sibContent.style.display = 'none';
                        }
                    }
                });
            }
        }

        if (shouldOpen) {
            item.classList.add('active', 'open');
            trigger.setAttribute('aria-expanded', 'true');
            if (content) {
                if (content.classList.contains('faq-answer')) content.style.display = 'block';
                content.style.maxHeight = Math.max(350, content.scrollHeight + 60) + 'px';
            }
        } else {
            item.classList.remove('active', 'open', 'show');
            trigger.setAttribute('aria-expanded', 'false');
            if (content) {
                content.style.maxHeight = '0px';
                if (content.classList.contains('faq-answer')) content.style.display = 'none';
            }
        }
    };

    const toggleAllFaqs = function (container = null, forceOpen = null) {
        const root = container || document.getElementById('faqAccordionList') || document.querySelector('.faq-list') || document;
        const items = Array.from(root.querySelectorAll('.faq-accordion-item, .faq-item, .accordion-item'))
            .filter(item => !item.classList.contains('faq-item-hidden'));

        if (items.length === 0) return;

        const toggleAllBtn = document.getElementById('faqToggleAllBtn');
        let shouldOpen;
        if (forceOpen !== null) {
            shouldOpen = forceOpen;
        } else if (toggleAllBtn) {
            shouldOpen = toggleAllBtn.getAttribute('data-state') !== 'expanded';
        } else {
            const anyClosed = items.some(item => !item.classList.contains('active'));
            shouldOpen = anyClosed;
        }

        items.forEach(item => {
            const toggle = item.querySelector('.faq-accordion-toggle, .faq-question, .accordion-button');
            if (toggle) {
                toggleFaqAccordion(toggle, shouldOpen, true);
            }
        });

        if (toggleAllBtn) {
            toggleAllBtn.setAttribute('data-state', shouldOpen ? 'expanded' : 'collapsed');
            const textEl = document.getElementById('faqToggleAllText');
            if (textEl) textEl.textContent = shouldOpen ? 'Collapse All' : 'Expand All';
            const iconEl = toggleAllBtn.querySelector('i');
            if (iconEl) {
                iconEl.className = shouldOpen ? 'fas fa-compress-alt' : 'fas fa-layer-group';
            }
        }
    };

    const filterFaqs = function (queryText = null, categorySlug = null) {
        const searchInput = document.getElementById('faqSearchInput');
        const query = (queryText !== null ? queryText : (searchInput ? searchInput.value : '')).trim().toLowerCase();

        const activeCatBtn = document.querySelector('.faq-category-btn.active');
        const category = categorySlug !== null ? categorySlug : (activeCatBtn ? activeCatBtn.getAttribute('data-category') : 'all');

        const root = document.getElementById('faqAccordionList') || document.querySelector('.faq-list') || document;
        const allItems = root.querySelectorAll('.faq-accordion-item, .faq-item');
        if (allItems.length === 0) return;

        let visibleCount = 0;
        const isSearchActive = query.length >= 2;

        allItems.forEach(item => {
            const itemCat = item.getAttribute('data-category') || 'all';
            const matchesCategory = category === 'all' || itemCat === category;

            const questionEl = item.querySelector('.faq-question-text');
            const answerEl = item.querySelector('.faq-answer-inner, .faq-accordion-content');
            const qText = questionEl ? questionEl.textContent.toLowerCase() : '';
            const aText = answerEl ? answerEl.textContent.toLowerCase() : '';

            const matchesQuery = !query || qText.includes(query) || aText.includes(query);

            if (matchesCategory && matchesQuery) {
                item.classList.remove('faq-item-hidden');
                visibleCount++;

                if (isSearchActive) {
                    const toggle = item.querySelector('.faq-accordion-toggle');
                    if (toggle) toggleFaqAccordion(toggle, true, true);
                }
            } else {
                item.classList.add('faq-item-hidden');
            }
        });

        const countEl = document.getElementById('faqVisibleCount');
        if (countEl) countEl.textContent = visibleCount;

        const emptyState = document.getElementById('faqEmptyState');
        const searchTermEl = document.getElementById('faqEmptySearchTerm');
        if (emptyState) {
            if (visibleCount === 0) {
                emptyState.style.display = 'block';
                if (searchTermEl) searchTermEl.textContent = query || category;
            } else {
                emptyState.style.display = 'none';
            }
        }

        const announcer = document.getElementById('faqLiveAnnouncer');
        if (announcer) {
            announcer.textContent = `${visibleCount} question${visibleCount === 1 ? '' : 's'} available.`;
        }
    };

    /**
     * Universal Marketing Attribution & UTM Tracker
     */
    function initUtmTracking() {
        const UTM_PARAMS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
        const CLICK_PARAMS = ['gclid', 'fbclid', 'msclkid', 'ttclid', 'ref'];
        const ALL_PARAMS = [...UTM_PARAMS, ...CLICK_PARAMS];

        function getCookie(name) {
            const matches = document.cookie.match(new RegExp('(?:^|; )' + name.replace(/([\.$?*|{}\(\)\[\]\\\/\+^])/g, '\\$1') + '=([^;]*)'));
            return matches ? decodeURIComponent(matches[1]) : null;
        }

        function setCookie(name, value, days = 30) {
            const d = new Date();
            d.setTime(d.getTime() + (days * 24 * 60 * 60 * 1000));
            const secure = window.location.protocol === 'https:' ? '; SameSite=Lax; Secure' : '; SameSite=Lax';
            document.cookie = name + '=' + encodeURIComponent(value) + '; expires=' + d.toUTCString() + '; path=/' + secure;
        }

        try {
            const urlParams = new URLSearchParams(window.location.search);
            let hasIncoming = false;
            const captured = {};

            ALL_PARAMS.forEach(param => {
                const val = urlParams.get(param);
                if (val) {
                    hasIncoming = true;
                    captured[param] = val.trim().substring(0, 150);
                }
            });

            if (!captured.utm_source && captured.gclid) {
                captured.utm_source = 'google';
                captured.utm_medium = 'cpc';
            } else if (!captured.utm_source && captured.fbclid) {
                captured.utm_source = 'facebook';
                captured.utm_medium = 'cpc';
            } else if (!captured.utm_source && captured.ref) {
                captured.utm_source = captured.ref;
                captured.utm_medium = 'referral';
            }

            if (hasIncoming) {
                captured.landing_url = window.location.pathname + window.location.search;
                captured.referrer_url = document.referrer || '';
                captured.captured_at = new Date().toISOString();

                const jsonStr = JSON.stringify(captured);
                try {
                    localStorage.setItem('nexhire_utm_last', jsonStr);
                    setCookie('nexhire_utm_last', jsonStr, 30);

                    if (!localStorage.getItem('nexhire_utm_first')) {
                        const existingCookie = getCookie('nexhire_utm_first');
                        localStorage.setItem('nexhire_utm_first', existingCookie || jsonStr);
                        if (!existingCookie) {
                            setCookie('nexhire_utm_first', jsonStr, 30);
                        }
                    }
                } catch (storageErr) {
                    setCookie('nexhire_utm_last', jsonStr, 30);
                }
            }
        } catch (e) {
            if (window.NEXHIRE_DEBUG || window.debugMode) { console.warn('[UTM Tracker] Error capturing URL parameters:', e); }
        }

        window.getUtmAttribution = function () {
            let last = null;
            let first = null;
            try {
                const rawLast = localStorage.getItem('nexhire_utm_last') || getCookie('nexhire_utm_last');
                if (rawLast) last = JSON.parse(rawLast);

                const rawFirst = localStorage.getItem('nexhire_utm_first') || getCookie('nexhire_utm_first');
                if (rawFirst) first = JSON.parse(rawFirst);
            } catch (e) { }
            return {
                last_touch: last,
                first_touch: first || last
            };
        };

        window.buildUtmUrl = function (targetUrl, params = {}) {
            try {
                const u = new URL(targetUrl, window.location.origin);
                Object.entries(params).forEach(([k, v]) => {
                    if (v !== null && v !== undefined && v !== '') {
                        u.searchParams.set(k, v);
                    }
                });
                return u.toString();
            } catch (e) {
                return targetUrl;
            }
        };

        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!form || !form.tagName || form.tagName.toLowerCase() !== 'form') return;

            const method = (form.getAttribute('method') || 'GET').toUpperCase();
            if (method === 'GET') return;

            const attr = window.getUtmAttribution();
            const active = attr.last_touch || attr.first_touch;
            if (!active) return;

            const keysToInject = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'click_id'];
            keysToInject.forEach(k => {
                const val = active[k] || (k === 'click_id' ? (active.gclid || active.fbclid || active.msclkid || active.ttclid || '') : '');
                if (val && !form.querySelector(`input[name="${k}"]`)) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = k;
                    hidden.value = val;
                    hidden.className = 'utm-auto-injected';
                    form.appendChild(hidden);
                }
            });
        }, true);
    }

    /**
     * Universal Floating Contact Widget Controller
     */
    function initFloatingContact() {
        if (window.__floatingContactInitialized) return;
        window.__floatingContactInitialized = true;

        const wrapper = document.getElementById('floatingContactWrapper');
        const trigger = document.getElementById('floatingContactBtn');
        const closeBtn = document.getElementById('floatingContactCloseBtn');

        if (!wrapper || !trigger) return;

        trigger.addEventListener('click', function (e) {
            e.preventDefault();
            toggleFloatingContact();
        });

        if (closeBtn) {
            closeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                closeFloatingContact();
            });
        }

        document.addEventListener('click', function (e) {
            if (!wrapper.classList.contains('is-open')) return;
            if (!wrapper.contains(e.target)) {
                closeFloatingContact();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (!wrapper.classList.contains('is-open')) return;

            if (e.key === 'Escape') {
                e.preventDefault();
                closeFloatingContact();
                return;
            }

            if (e.key === 'ArrowDown' || e.key === 'ArrowUp' || e.key === 'Home' || e.key === 'End') {
                const menu = document.getElementById('floatingContactMenu');
                if (!menu) return;
                const items = Array.from(menu.querySelectorAll('a.floating-contact-item, button.floating-contact-close-btn'));
                if (items.length === 0) return;

                const currentIndex = items.indexOf(document.activeElement);
                let nextIndex = 0;

                if (e.key === 'ArrowDown') {
                    nextIndex = currentIndex === -1 ? 0 : (currentIndex + 1) % items.length;
                } else if (e.key === 'ArrowUp') {
                    nextIndex = currentIndex === -1 ? items.length - 1 : (currentIndex - 1 + items.length) % items.length;
                } else if (e.key === 'Home') {
                    nextIndex = 0;
                } else if (e.key === 'End') {
                    nextIndex = items.length - 1;
                }

                e.preventDefault();
                items[nextIndex].focus();
            }
        });
    }

    const toggleFloatingContact = function (forceState = null) {
        const wrapper = document.getElementById('floatingContactWrapper');
        const trigger = document.getElementById('floatingContactBtn');
        const menu = document.getElementById('floatingContactMenu');
        if (!wrapper || !trigger) return;

        const isOpen = wrapper.classList.contains('is-open');
        const shouldOpen = forceState !== null ? Boolean(forceState) : !isOpen;

        if (shouldOpen) {
            wrapper.classList.add('is-open');
            trigger.setAttribute('aria-expanded', 'true');
            if (menu) {
                menu.setAttribute('aria-hidden', 'false');
                const firstItem = menu.querySelector('a.floating-contact-item, button');
                if (firstItem) setTimeout(() => firstItem.focus(), 50);
            }
            if (typeof window.announceToScreenReader === 'function') {
                window.announceToScreenReader('Contact options opened.');
            }
        } else {
            wrapper.classList.remove('is-open');
            trigger.setAttribute('aria-expanded', 'false');
            if (menu) {
                menu.setAttribute('aria-hidden', 'true');
            }
            trigger.focus();
            if (typeof window.announceToScreenReader === 'function') {
                window.announceToScreenReader('Contact options closed.');
            }
        }
    };

    const openFloatingContact = function () {
        toggleFloatingContact(true);
    };

    const closeFloatingContact = function () {
        toggleFloatingContact(false);
    };

    // Export to global scope
    window.initCounters = initCounters;
    window.animateCounter = animateCounter;
    window.formatNumber = formatNumber;
    window.initScrollAnimations = initScrollAnimations;
    window.initLastUpdatedDates = initLastUpdatedDates;
    window.formatLastUpdatedDate = formatLastUpdatedDate;
    window.PageLoader = PageLoader;
    window.startPageLoading = () => PageLoader.start();
    window.stopPageLoading = () => PageLoader.done();
    window.setPageLoadingProgress = (p) => PageLoader.set(p);
    window.showLoadingOverlay = showLoadingOverlay;
    window.hideLoadingOverlay = hideLoadingOverlay;
    window.setButtonLoading = setButtonLoading;
    window.initPageLoader = initPageLoader;
    window.initScrollProgressBar = initScrollProgressBar;
    window.initFaqAccordions = initFaqAccordions;
    window.initFaqDeepLinking = initFaqDeepLinking;
    window.toggleFaqAccordion = toggleFaqAccordion;
    window.toggleAllFaqs = toggleAllFaqs;
    window.filterFaqs = filterFaqs;
    window.initUtmTracking = initUtmTracking;
    window.initFloatingContact = initFloatingContact;
    window.toggleFloatingContact = toggleFloatingContact;
    window.openFloatingContact = openFloatingContact;
    window.closeFloatingContact = closeFloatingContact;

    function bootWidgetsInSlices(includeUtmAndLoader) {
        initFloatingContact();
        initFaqAccordions();
        if (includeUtmAndLoader) {
            initPageLoader();
            initScrollProgressBar();
        } else {
            initScrollProgressBar();
        }
        setTimeout(() => {
            initScrollAnimations();
            initCounters();
            setTimeout(() => {
                initLastUpdatedDates();
                if (includeUtmAndLoader) {
                    initUtmTracking();
                }
            }, 0);
        }, 0);
    }

    // Auto initialize
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => bootWidgetsInSlices(true));
    } else {
        bootWidgetsInSlices(true);
    }

    document.addEventListener('tab:loaded', () => bootWidgetsInSlices(false));

    return {
        initCounters,
        animateCounter,
        initScrollAnimations,
        initLastUpdatedDates,
        PageLoader,
        showLoadingOverlay,
        hideLoadingOverlay,
        setButtonLoading,
        initPageLoader,
        initScrollProgressBar,
        initFaqAccordions,
        toggleFaqAccordion,
        toggleAllFaqs,
        filterFaqs,
        initUtmTracking,
        initFloatingContact
    };
}));
