/* NexHire Global Site Search Modal (externalized for caching & lean HTML) */
(function () {
    'use strict';
    const CFG = window.__NEXHIRE_SITE_SEARCH_CFG__ || {};
(function() {
    let searchTimeout = null;
    let activeFilter = 'all';
    let currentResults = null;
    let selectedIndex = -1;
    let searchAbortCtrl = null;
    let lastSearchQuery = null;
    const searchCache = new Map();

    window.openSiteSearch = function() {
        const modal = document.getElementById('siteSearchModal');
        if (!modal) return;
        modal.style.display = 'flex';
        // force reflow
        void modal.offsetWidth;
        modal.classList.add('open');
        document.body.classList.add('site-search-open');
        document.body.style.overflow = 'hidden';

        const input = document.getElementById('siteSearchInput');
        if (input) {
            input.value = '';
            input.focus();
            fetchSearchResults('');
        }
    };

    window.closeSiteSearch = function() {
        if (searchAbortCtrl) {
            searchAbortCtrl.abort();
            searchAbortCtrl = null;
        }
        clearTimeout(searchTimeout);
        const modal = document.getElementById('siteSearchModal');
        if (!modal) return;
        modal.classList.remove('open');
        document.body.classList.remove('site-search-open');
        setTimeout(() => {
            modal.style.display = 'none';
            document.body.style.overflow = '';
        }, 200);
    };

    // Global Key Listener: Ctrl+K / Cmd+K or Slash (/) to open, ESC to close
    document.addEventListener('keydown', function(e) {
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            const modal = document.getElementById('siteSearchModal');
            if (modal && modal.classList.contains('open')) {
                closeSiteSearch();
            } else {
                openSiteSearch();
            }
            return;
        }

        const modal = document.getElementById('siteSearchModal');
        const isOpen = modal && modal.classList.contains('open');

        if (isOpen) {
            if (e.key === 'Escape') {
                e.preventDefault();
                closeSiteSearch();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                navigateResults(1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                navigateResults(-1);
            } else if (e.key === 'Enter') {
                const items = document.querySelectorAll('.site-search-item');
                if (selectedIndex >= 0 && selectedIndex < items.length) {
                    e.preventDefault();
                    items[selectedIndex].click();
                } else {
                    const input = document.getElementById('siteSearchInput');
                    if (input && input.value.trim()) {
                        window.location.href = ((CFG.urls && CFG.urls.search) || '/search') + '?q=' + encodeURIComponent(input.value.trim());
                    }
                }
            }
        } else {
            // Open on '/' key if not focusing an input or textarea
            if (e.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
                e.preventDefault();
                openSiteSearch();
            }
        }
    });

    (function(fn) { if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', fn); } else { fn(); } })(function() {
        const modal = document.getElementById('siteSearchModal');
        const input = document.getElementById('siteSearchInput');
        const clearBtn = document.getElementById('siteSearchClear');
        const viewAllLink = document.getElementById('siteSearchViewAllLink');

        if (modal) {
            modal.addEventListener('click', function(e) {
                if (e.target === modal) closeSiteSearch();
            });
        }

        if (input) {
            input.addEventListener('input', function() {
                const val = this.value.trim();
                clearBtn.style.display = val ? 'flex' : 'none';
                if (viewAllLink) {
                    viewAllLink.href = ((CFG.urls && CFG.urls.search) || '/search') + (val ? '?q=' + encodeURIComponent(val) : '');
                }

                // Prevent duplicate requests if query has not changed
                if (val === lastSearchQuery) return;

                clearTimeout(searchTimeout);

                // Instant feedback for empty input: abort in-flight request, reset results immediately
                if (!val) {
                    if (searchAbortCtrl) {
                        searchAbortCtrl.abort();
                        searchAbortCtrl = null;
                    }
                    lastSearchQuery = '';
                    fetchSearchResults('');
                    return;
                }

                // 300ms debounce to prevent firing on every keystroke
                searchTimeout = setTimeout(() => {
                    fetchSearchResults(val);
                }, 300);
            });
        }

        if (clearBtn) {
            clearBtn.addEventListener('click', function() {
                if (input) {
                    input.value = '';
                    input.focus();
                    clearBtn.style.display = 'none';
                    if (viewAllLink) viewAllLink.href = (CFG.urls && CFG.urls.search) || '/search';
                    clearTimeout(searchTimeout);
                    if (searchAbortCtrl) {
                        searchAbortCtrl.abort();
                        searchAbortCtrl = null;
                    }
                    lastSearchQuery = '';
                    fetchSearchResults('');
                }
            });
        }

        // Filter chips click handling
        document.querySelectorAll('.site-search-chip').forEach(chip => {
            chip.addEventListener('click', function() {
                document.querySelectorAll('.site-search-chip').forEach(c => c.classList.remove('active'));
                this.classList.add('active');
                activeFilter = this.dataset.filter || 'all';
                renderResults();
            });
        });
    });

    function fetchSearchResults(query) {
        // If already rendered for this query, skip fetch
        if (query === lastSearchQuery && currentResults) {
            renderResults();
            return;
        }

        // Check in-memory query cache to avoid duplicate API requests
        if (searchCache.has(query)) {
            lastSearchQuery = query;
            currentResults = searchCache.get(query);
            renderResults();
            return;
        }

        // Cancel previous in-flight request to prevent race conditions & outdated responses
        if (searchAbortCtrl) {
            searchAbortCtrl.abort();
        }
        searchAbortCtrl = new AbortController();

        const spinner = document.getElementById('siteSearchSpinner');
        if (spinner) spinner.style.display = 'flex';

        const container = document.getElementById('siteSearchResults');
        if (container && (!currentResults || query !== lastSearchQuery)) {
            container.innerHTML = (window.NexHireSkeletons && window.NexHireSkeletons.searchResults)
                ? window.NexHireSkeletons.searchResults(4)
                : '<div class="site-search-item skeleton-search-item" style="pointer-events:none;"><div class="skeleton" style="width:36px; height:36px; border-radius:10px;"></div><div style="flex:1; padding-left:12px;"><div class="skeleton" style="width:60%; height:14px; margin-bottom:6px;"></div><div class="skeleton" style="width:40%; height:11px;"></div></div></div>';
        }

        fetch(((CFG.urls && CFG.urls.api) || '/api/site-search') + '?q=' + encodeURIComponent(query), {
            signal: searchAbortCtrl.signal
        })
            .then(res => res.json())
            .then(data => {
                if (spinner) spinner.style.display = 'none';
                if (data && data.success) {
                    lastSearchQuery = query;
                    currentResults = data.results;
                    searchCache.set(query, data.results);
                    renderResults();
                }
            })
            .catch(err => {
                if (err && err.name === 'AbortError') return; // Outdated request ignored cleanly
                if (spinner) spinner.style.display = 'none';
                if (container) {
                    container.innerHTML = `
                        <div class="site-search-empty" role="alert">
                            <i class="fas fa-exclamation-circle" style="font-size:2rem;margin-bottom:8px;color:var(--danger,#ef4444);"></i>
                            <p style="margin:0 0 6px 0;font-weight:600;">Search temporarily unavailable</p>
                            <p style="margin:0;font-size:12px;color:var(--text-muted);">Please check your network connection and try again.</p>
                        </div>
                    `;
                }
            });
    }

    function renderResults() {
        const container = document.getElementById('siteSearchResults');
        if (!container || !currentResults) return;

        selectedIndex = -1;
        let html = '';

        const jobs = (activeFilter === 'all' || activeFilter === 'jobs') ? (currentResults.jobs || []) : [];
        const companies = (activeFilter === 'all' || activeFilter === 'companies') ? (currentResults.companies || []) : [];
        const blogs = (activeFilter === 'all' || activeFilter === 'blogs') ? (currentResults.blogs || []) : [];
        const pages = (activeFilter === 'all' || activeFilter === 'pages') ? (currentResults.pages || []) : [];

        const totalRendered = jobs.length + companies.length + blogs.length + pages.length;

        if (totalRendered === 0) {
            const input = document.getElementById('siteSearchInput');
            const q = input ? input.value.trim() : '';
            if (q) {
                html = `
                    <div class="site-search-empty">
                        <i class="fas fa-search" style="font-size:2rem;margin-bottom:8px;opacity:0.4;"></i>
                        <p style="margin:0 0 6px 0;font-weight:600;">No results found for "${escapeHtml(q)}"</p>
                        <p style="margin:0;font-size:12px;">Try a broader query or browse popular searches:</p>
                        <div class="site-search-popular">
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Engineer">Engineer</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Remote">Remote</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Internship">Internship</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Sarkari">Sarkari</button>
                        </div>
                    </div>
                `;
            } else {
                html = `
                    <div class="site-search-empty">
                        <p style="margin:0 0 10px 0;font-weight:600;font-size:13px;">Popular searches & shortcuts:</p>
                        <div class="site-search-popular">
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Software Engineer"><i class="fas fa-code"></i> Software Engineer</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Remote"><i class="fas fa-laptop-house"></i> Remote</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Internship"><i class="fas fa-graduation-cap"></i> Internships</button>
                            <button type="button" class="site-search-popular-btn" data-csp-click="setSearchValue" data-csp-arg0="Govt Jobs"><i class="fas fa-landmark"></i> Sarkari Jobs</button>
                        </div>
                    </div>
                `;
            }
            container.innerHTML = html;
            return;
        }

        // 1. Jobs Group
        if (jobs.length > 0) {
            html += `<div class="site-search-group"><div class="site-search-group-title">Jobs (${jobs.length})</div>`;
            jobs.forEach(job => {
                html += `
                    <a href="${job.url}" class="site-search-item">
                        <div class="site-search-item-icon"><i class="fas fa-briefcase"></i></div>
                        <div class="site-search-item-content">
                            <div class="site-search-item-title">${escapeHtml(job.title)}</div>
                            <div class="site-search-item-sub">${escapeHtml(job.company)} • ${escapeHtml(job.location)}</div>
                        </div>
                        <span class="site-search-item-badge">${escapeHtml(job.work_type)}</span>
                    </a>
                `;
            });
            html += `</div>`;
        }

        // 2. Companies Group
        if (companies.length > 0) {
            html += `<div class="site-search-group"><div class="site-search-group-title">Companies (${companies.length})</div>`;
            companies.forEach(comp => {
                html += `
                    <a href="${comp.url}" class="site-search-item">
                        <div class="site-search-item-icon company-icon"><i class="fas fa-building"></i></div>
                        <div class="site-search-item-content">
                            <div class="site-search-item-title">${escapeHtml(comp.name)} ${comp.is_verified ? '<i class="fas fa-check-circle" style="color:#10b981;font-size:11px"></i>' : ''}</div>
                            <div class="site-search-item-sub">${escapeHtml(comp.industry)} • ${escapeHtml(comp.location)}</div>
                        </div>
                        <span class="site-search-item-badge">Company</span>
                    </a>
                `;
            });
            html += `</div>`;
        }

        // 3. Articles / Blogs Group
        if (blogs.length > 0) {
            html += `<div class="site-search-group"><div class="site-search-group-title">Career Guides (${blogs.length})</div>`;
            blogs.forEach(blog => {
                html += `
                    <a href="${blog.url}" class="site-search-item">
                        <div class="site-search-item-icon blog-icon"><i class="fas fa-newspaper"></i></div>
                        <div class="site-search-item-content">
                            <div class="site-search-item-title">${escapeHtml(blog.title)}</div>
                            <div class="site-search-item-sub">${escapeHtml(blog.category)} • ${escapeHtml(blog.date)}</div>
                        </div>
                        <span class="site-search-item-badge">Article</span>
                    </a>
                `;
            });
            html += `</div>`;
        }

        // 4. Pages Group
        if (pages.length > 0) {
            html += `<div class="site-search-group"><div class="site-search-group-title">Pages & Tools (${pages.length})</div>`;
            pages.forEach(p => {
                html += `
                    <a href="${p.url}" class="site-search-item">
                        <div class="site-search-item-icon page-icon"><i class="fas ${escapeHtml(p.icon)}"></i></div>
                        <div class="site-search-item-content">
                            <div class="site-search-item-title">${escapeHtml(p.title)}</div>
                            <div class="site-search-item-sub">${escapeHtml(p.description)}</div>
                        </div>
                        <span class="site-search-item-badge">${escapeHtml(p.category)}</span>
                    </a>
                `;
            });
            html += `</div>`;
        }

        container.innerHTML = html;
    }

    function navigateResults(direction) {
        const items = document.querySelectorAll('.site-search-item');
        if (items.length === 0) return;

        items.forEach(i => i.classList.remove('selected'));
        selectedIndex += direction;

        if (selectedIndex >= items.length) selectedIndex = 0;
        if (selectedIndex < 0) selectedIndex = items.length - 1;

        const target = items[selectedIndex];
        if (target) {
            target.classList.add('selected');
            target.scrollIntoView({ block: 'nearest' });
        }
    }

    window.setSearchValue = function(val) {
        const input = document.getElementById('siteSearchInput');
        if (input) {
            input.value = val;
            input.focus();
            document.getElementById('siteSearchClear').style.display = 'flex';
            // A05-BUG-13: Keep "Full Search Page ->" link synced with clicked popular chip
            const viewAll = document.getElementById('siteSearchViewAllLink');
            if (viewAll) {
                viewAll.href = '/search?q=' + encodeURIComponent(val);
            }
            fetchSearchResults(val);
        }
    };
    window.__nexhireSiteSearchLoaded = true;
    function _registerSiteSearchNow() {
        if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
            window.NexHireActions.register({
                openSiteSearch: window.openSiteSearch,
                closeSiteSearch: window.closeSiteSearch,
                setSearchValue: window.setSearchValue
            });
        }
    }
    _registerSiteSearchNow();
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', _registerSiteSearchNow);
    }

    function escapeHtml(text) {
        if (!text) return '';
        const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, m => map[m]);
    }
})();
})();
