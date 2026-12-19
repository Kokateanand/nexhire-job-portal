<!-- Global Site Search Command Palette Modal -->
<div id="siteSearchModal" class="site-search-backdrop" role="dialog" aria-modal="true" aria-label="Global Site Search" style="display: none;">
    <div class="site-search-dialog" data-stop-prop="1">
        
        <!-- Search Input Bar -->
        <div class="site-search-header">
            <div class="site-search-input-wrap">
                <i class="fas fa-search site-search-icon" aria-hidden="true"></i>
                <input type="search" id="siteSearchInput" class="site-search-input" 
                       placeholder="Search jobs, skills, companies, guides, pages..." 
                       autocomplete="off" spellcheck="false" 
                       aria-autocomplete="list" aria-controls="siteSearchResults">
                <div id="siteSearchSpinner" class="site-search-spinner" style="display: none;">
                    <i class="fas fa-circle-notch fa-spin"></i>
                </div>
                <button type="button" id="siteSearchClear" class="site-search-clear-btn" aria-label="Clear search" style="display: none;" title="Clear input">
                    <i class="fas fa-times-circle"></i>
                </button>
            </div>
            <div class="site-search-header-actions">
                <kbd class="site-search-esc-kbd hide-on-mobile">ESC</kbd>
                <button type="button" id="siteSearchCloseBtn" class="site-search-close-btn" aria-label="Close search dialog" title="Close search (Esc)" data-csp-click="closeSiteSearch">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>

        <!-- Filter Chips -->
        <div class="site-search-filters">
            <button type="button" class="site-search-chip active" data-filter="all"><span>All</span></button>
            <button type="button" class="site-search-chip" data-filter="jobs"><i class="fas fa-briefcase"></i> <span>Jobs</span></button>
            <button type="button" class="site-search-chip" data-filter="companies"><i class="fas fa-building"></i> <span>Companies</span></button>
            <button type="button" class="site-search-chip" data-filter="blogs"><i class="fas fa-newspaper"></i> <span>Guides</span></button>
            <button type="button" class="site-search-chip" data-filter="pages"><i class="fas fa-compass"></i> <span>Pages</span></button>
        </div>

        <!-- Results Container -->
        <div id="siteSearchResults" class="site-search-body" role="listbox">
            <!-- Populated via JavaScript -->
        </div>

        <!-- Footer -->
        <div class="site-search-footer">
            <div class="site-search-shortcuts hide-on-mobile">
                <span><kbd>↑</kbd> <kbd>↓</kbd> Navigate</span>
                <span><kbd>↵</kbd> Select</span>
                <span><kbd>ESC</kbd> Close</span>
            </div>
            <button type="button" class="site-search-mobile-close-btn show-on-mobile" data-csp-click="closeSiteSearch" aria-label="Close search">
                <i class="fas fa-times"></i> Close Search
            </button>
            <a href="<?= url('/search') ?>" id="siteSearchViewAllLink" class="site-search-view-all">
                Full Search Page <i class="fas fa-arrow-right"></i>
            </a>
        </div>
    </div>
</div>


<?php
$siteSearchJsCfg = [
    'urls' => [
        'search' => url('/search'),
        'api' => url('/api/site-search'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">
window.__NEXHIRE_SITE_SEARCH_CFG__ = <?= safeJson($siteSearchJsCfg) ?>;
(function () {
    var src = <?= safeJson(asset('js/modules/site-search.js')) ?>;
    var nonce = <?= safeJson(cspNonce()) ?>;
    var loading = null;
    function loadSiteSearch(openAfter, initialVal) {
        if (window.__nexhireSiteSearchLoaded) {
            if (openAfter && typeof window.openSiteSearch === 'function') window.openSiteSearch();
            if (initialVal !== undefined && typeof window.setSearchValue === 'function') window.setSearchValue(initialVal);
            return;
        }
        if (!loading) {
            loading = new Promise(function (resolve) {
                var s = document.createElement('script');
                s.src = src;
                if (nonce) s.nonce = nonce;
                s.onload = resolve;
                s.onerror = resolve;
                document.head.appendChild(s);
            });
        }
        if (openAfter) {
            loading.then(function () {
                if (typeof window.openSiteSearch === 'function') window.openSiteSearch();
                if (initialVal !== undefined && typeof window.setSearchValue === 'function') window.setSearchValue(initialVal);
            });
        }
    }
    window.openSiteSearch = function () { loadSiteSearch(true); };
    window.closeSiteSearch = function () {};
    window.setSearchValue = function (val) { loadSiteSearch(true, val); };
    function regStub() {
        if (window.__nexhireSiteSearchLoaded) return;
        if (window.NexHireActions && typeof window.NexHireActions.register === 'function') {
            window.NexHireActions.register({
                openSiteSearch: window.openSiteSearch,
                closeSiteSearch: window.closeSiteSearch,
                setSearchValue: window.setSearchValue
            });
        }
    }
    regStub();
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', regStub);
    document.addEventListener('keydown', function (e) {
        if (window.__nexhireSiteSearchLoaded) return;
        if ((e.ctrlKey || e.metaKey) && (e.key === 'k' || e.key === 'K')) {
            e.preventDefault();
            loadSiteSearch(true);
            return;
        }
        var tag = document.activeElement && document.activeElement.tagName;
        if (e.key === '/' && ['INPUT', 'TEXTAREA', 'SELECT'].indexOf(tag) === -1) {
            e.preventDefault();
            loadSiteSearch(true);
        }
    });
    document.addEventListener('pointerover', function (e) {
        if (window.__nexhireSiteSearchLoaded) return;
        if (e.target && e.target.closest && e.target.closest('[data-csp-click="openSiteSearch"]')) {
            loadSiteSearch(false);
        }
    }, { passive: true });
})();
</script>
