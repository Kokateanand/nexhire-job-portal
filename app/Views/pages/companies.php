<div class="page-shell-30">
<div class="container">
    <!-- Header -->
    <div class="text-center mb-4">
        <h1 class="pub-hero-h1">🏢 Top Companies Hiring</h1>
        <p class="nh-c-muted">Browse companies with open positions, verified profiles, and employee reviews</p>
        <?php if (Session::isLoggedIn() && Session::isRole(ROLE_ADMIN)): ?>
        <div class="nh-fw-700 nh-c-accent nh-mt-8 nh-fs-13"><i class="fas fa-shield-alt"></i> <?= number_format($total) ?> Total Companies (Admin View)</div>
        <?php endif; ?>
    </div>

    <!-- Filters -->
    <div class="glass-card mb-4 companies-filter-card">
        <form method="GET" action="<?= url('/companies') ?>" id="companyFilterForm" class="nh-d-flex nh-gap-12 nh-ai-center nh-flex-wrap">
            <div class="input-icon nh-flex-min-240 nh-pos-rel">
                <label for="companySearchInput" class="sr-only">Search company by name</label>
                <i class="fas fa-search"></i>
                <input type="text" name="search" id="companySearchInput" autocomplete="off" class="form-control" placeholder="Search company by name (e.g. Amazon, Google)..." value="<?= e($search) ?>">
                <div id="companySuggestionsBox" class="company-suggestions-box"></div>
            </div>
            <div class="companies-filter-controls">
                <!-- Modern UI Custom Dropdown for Industries -->
                <div class="custom-dropdown-wrap nh-pos-rel nh-mw-185 nh-shrink-0" id="companiesIndustryDropdownWrap">
                    <input type="hidden" name="industry" id="companiesIndustryHidden" value="<?= e($industry) ?>">
                    <button type="button" class="custom-dropdown-btn companies-dropdown-btn" id="companiesIndustryBtn" aria-haspopup="listbox" aria-expanded="false">
                        <span class="nh-maxw-138 companies-dropdown-label" id="companiesIndustryLabel"><?= e($industry ?: 'All Industries') ?></span>
                        <i class="fas fa-chevron-down dropdown-chevron companies-dropdown-chevron"></i>
                    </button>
                    <div class="custom-dropdown-menu companies-dropdown-menu" id="companiesIndustryMenu" role="listbox">
                        <div class="custom-dropdown-item companies-dropdown-item <?= empty($industry) ? 'active' : '' ?>" data-value="">
                            <span>All Industries</span>
                            <?php if (empty($industry)): ?><i class="fas fa-check nh-fs-11 nh-c-primary"></i><?php endif; ?>
                        </div>
                        <?php foreach ($industries as $ind): 
                            $isActive = ($industry === $ind['industry']);
                        ?>
                        <div class="custom-dropdown-item companies-dropdown-item <?= $isActive ? 'active' : '' ?>" data-value="<?= e($ind['industry']) ?>">
                            <span><?= e($ind['industry']) ?></span>
                            <?php if ($isActive): ?><i class="fas fa-check nh-fs-11 nh-c-primary"></i><?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary companies-search-btn"><i class="fas fa-search"></i> Search</button>
                <?php if ($search || $industry || !empty($letter)): ?><a href="<?= url('/companies') ?>" class="btn btn-ghost nh-shrink-0 nh-ws-nowrap">Clear</a><?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Company Grid -->
    <?php
        $pageParams = [];
        if (!empty($search)) $pageParams['search'] = $search;
        if (!empty($industry)) $pageParams['industry'] = $industry;
        if (!empty($letter)) $pageParams['letter'] = $letter;
    ?>
    <?php if (empty($companies)): ?>
    <div class="glass-card">
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-building"></i></div>
            <?php if (!empty($totalPages) && (int)($currentPage ?? 1) > (int)$totalPages): ?>
            <div class="empty-state-title">Page Out of Range</div>
            <p class="empty-state-text">Page <?= (int)$currentPage ?> exceeds the <?= (int)$totalPages ?> available page(s).</p>
            <a href="?<?= e(http_build_query(array_merge($pageParams, ['page' => 1]))) ?>" class="btn btn-primary mt-2">Back to Page 1</a>
            <?php else: ?>
            <div class="empty-state-title">No companies found</div>
            <?php endif; ?>
        </div>
    </div>
    <?php else: ?>
    <div class="grid grid-3 gap-3 stagger-children">
        <?php foreach ($companies as $company): ?>
        <a href="<?= e(url('/companies/' . ($company['slug'] ?? slugify($company['name'])))) ?>" class="glass-card fade-in-up companies-card">
            <div class="nh-d-flex nh-ai-start nh-gap-14 nh-mb-14">
                <div class="companies-card-logo">
                    <?php if ($company['logo_path']): ?>
                    <img loading="lazy" decoding="async" src="<?= e(webpAsset('uploads/' . $company['logo_path'])) ?>" alt="<?= e($company['name']) ?> logo" width="56" height="56" class="nh-w-100 nh-h-100 nh-obj-cover">
                    <?php else: ?>
                    <i class="fas fa-building nh-c-primary nh-fs-22"></i>
                    <?php endif; ?>
                </div>
                <div class="nh-flex-1 nh-min-w-0">
                    <div class="nh-fw-700 nh-fs-15 nh-c-text nh-d-flex nh-ai-center nh-gap-6 nh-flex-wrap">
                        <?= e($company['name']) ?>
                        <?php if ($company['is_verified']): ?><i class="fas fa-check-circle nh-c-accent nh-fs-12" title="Verified"></i><?php endif; ?>
                    </div>
                    <?php if ($company['industry']): ?><div class="nh-fs-12 nh-c-muted nh-mt-2"><?= e($company['industry']) ?></div><?php endif; ?>
                    <?php if ($company['city'] ?? $company['state']): ?><div class="nh-fs-12 nh-c-muted"><i class="fas fa-map-marker-alt"></i> <?= e(($company['city'] ?? '') . ($company['city'] && $company['state'] ? ', ' : '') . ($company['state'] ?? '')) ?></div><?php endif; ?>
                </div>
            </div>
            <div class="nh-d-flex nh-gap-16 nh-fs-13 nh-bt-border nh-pt-12">
                <div>
                    <div class="nh-fw-700 nh-fs-16 nh-c-primary"><?= (int)$company['open_jobs'] ?></div>
                    <div class="nh-c-muted nh-fs-11">Open Jobs</div>
                </div>
                <?php if ($company['review_count'] > 0): ?>
                <div>
                    <div class="nh-fw-700 nh-fs-16 nh-c-warning">⭐ <?= number_format($company['avg_rating'], 1) ?></div>
                    <div class="nh-c-muted nh-fs-11"><?= (int)$company['review_count'] ?> Reviews</div>
                </div>
                <?php endif; ?>
                <?php if ($company['employee_count']): ?>
                <div>
                    <div class="nh-fw-700 nh-fs-13 nh-c-sec"><?= e($company['employee_count']) ?></div>
                    <div class="nh-c-muted nh-fs-11">Employees</div>
                </div>
                <?php endif; ?>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Strict 3-Number Window Pagination (No Total Count / No Last Page Number) -->
    <?php if ($totalPages > 1): 
        $pageParams = [];
        if (!empty($search)) $pageParams['search'] = $search;
        if (!empty($industry)) $pageParams['industry'] = $industry;
        if (!empty($letter)) $pageParams['letter'] = $letter;
    ?>
    <div class="companies-pagination">
        <?php if ($currentPage > 1): ?>
        <a href="?<?= e(http_build_query(array_merge($pageParams, ['page' => $currentPage - 1]))) ?>" class="btn btn-outline btn-sm" aria-label="Previous Page" title="Previous Page">
            <i class="fas fa-chevron-left"></i> Previous
        </a>
        <?php endif; ?>

        <?php
        if ($currentPage <= 2) {
            $startP = 1;
            $endP = min($totalPages, 3);
        } elseif ($currentPage >= $totalPages) {
            $startP = max(1, $totalPages - 2);
            $endP = $totalPages;
        } else {
            $startP = $currentPage - 1;
            $endP = min($totalPages, $currentPage + 1);
        }
        for ($i = $startP; $i <= $endP; $i++): ?>
            <a href="?<?= e(http_build_query(array_merge($pageParams, ['page' => $i]))) ?>" class="btn <?= $i === $currentPage ? 'btn-primary pagination-btn--active' : 'btn-outline' ?> btn-sm"><?= (int)$i ?></a>
        <?php endfor; ?>

        <?php if ($currentPage < $totalPages): ?>
        <a href="?<?= e(http_build_query(array_merge($pageParams, ['page' => $currentPage + 1]))) ?>" class="btn btn-outline btn-sm" aria-label="Next Page" title="Next Page">
            Next <i class="fas fa-chevron-right"></i>
        </a>
        <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php endif; ?>
</div>
</div>
<div class="page-spacer-60"></div>

<script nonce="<?= cspNonce() ?>">
(function() {
    // Custom Industry Dropdown Behavior
    const dropdownWrap = document.getElementById('companiesIndustryDropdownWrap');
    const dropdownBtn = document.getElementById('companiesIndustryBtn');
    const dropdownMenu = document.getElementById('companiesIndustryMenu');
    const hiddenInput = document.getElementById('companiesIndustryHidden');
    const filterForm = document.getElementById('companyFilterForm');

    if (dropdownWrap && dropdownBtn && dropdownMenu) {
        dropdownBtn.addEventListener('click', function(e) {
            e.stopPropagation();
            const isOpen = dropdownWrap.classList.contains('open');
            if (isOpen) {
                dropdownWrap.classList.remove('open');
                dropdownMenu.style.display = 'none';
                dropdownBtn.setAttribute('aria-expanded', 'false');
            } else {
                dropdownWrap.classList.add('open');
                dropdownMenu.style.display = 'block';
                dropdownBtn.setAttribute('aria-expanded', 'true');
            }
        });

        dropdownMenu.querySelectorAll('.custom-dropdown-item').forEach(item => {
            item.addEventListener('click', function(e) {
                e.stopPropagation();
                const val = this.getAttribute('data-value') || '';
                if (hiddenInput) hiddenInput.value = val;
                dropdownWrap.classList.remove('open');
                dropdownMenu.style.display = 'none';
                dropdownBtn.setAttribute('aria-expanded', 'false');
                if (filterForm) {
                    filterForm.submit();
                }
            });
        });

        document.addEventListener('click', function(e) {
            if (!dropdownWrap.contains(e.target)) {
                dropdownWrap.classList.remove('open');
                dropdownMenu.style.display = 'none';
                dropdownBtn.setAttribute('aria-expanded', 'false');
            }
        });
    }

    const input = document.getElementById('companySearchInput');
    const box = document.getElementById('companySuggestionsBox');
    if (!input || !box) return;

    let debounceTimer = null;
    let companyAbortCtrl = null;
    let lastCompanyQuery = '';
    const companyCache = new Map();

    input.addEventListener('input', function() {
        clearTimeout(debounceTimer);
        const q = this.value.trim();

        // Prevent duplicate network calls for unchanged query
        if (q === lastCompanyQuery && q.length >= 1) return;

        // Instant feedback and cancellation on empty input
        if (q.length < 1) {
            if (companyAbortCtrl) {
                companyAbortCtrl.abort();
                companyAbortCtrl = null;
            }
            lastCompanyQuery = '';
            box.style.display = 'none';
            box.innerHTML = '';
            return;
        }

        // Check in-memory cache to prevent redundant requests
        if (companyCache.has(q)) {
            lastCompanyQuery = q;
            renderCompanies(companyCache.get(q));
            return;
        }

        // 300ms debounce
        debounceTimer = setTimeout(() => {
            if (companyAbortCtrl) {
                companyAbortCtrl.abort();
            }
            companyAbortCtrl = new AbortController();

            // Display lightweight accessible skeleton suggestions while fetching
            box.style.display = 'block';
            if (window.NexHireSkeletons) {
                box.innerHTML = window.NexHireSkeletons.suggestions(3);
            }

            fetch('<?= url('/api/companies/search') ?>?q=' + encodeURIComponent(q), {
                signal: companyAbortCtrl.signal
            })
                .then(r => r.json())
                .then(items => {
                    companyCache.set(q, items);
                    lastCompanyQuery = q;
                    renderCompanies(items);
                })
                .catch(err => {
                    if (err && err.name === 'AbortError') return; // Cancelled request ignored
                    box.style.display = 'none';
                });
        }, 300);
    });

    function renderCompanies(items) {
        if (!items || !items.length) {
            box.style.display = 'none';
            box.innerHTML = '';
            return;
        }

        box.innerHTML = '';
        items.forEach(comp => {
            const row = document.createElement('div');
            row.className = 'comp-sugg-row';
            
            const iconHtml = comp.logo_url 
                ? `<img src="${comp.logo_url}" alt="${comp.name}" width="28" height="28" class="comp-sugg-logo" loading="lazy" decoding="async">`
                : `<div class="comp-sugg-icon"><i class="fas fa-building"></i></div>`;

            const openJobsBadge = comp.open_jobs > 0 
                ? `<span class="comp-sugg-badge">${comp.open_jobs} jobs</span>`
                : '';

            row.innerHTML = `
                ${iconHtml}
                <div class="comp-sugg-main">
                    <div class="comp-sugg-name">${comp.name}</div>
                    <div class="comp-sugg-meta">${comp.industry || 'Company'}${comp.city ? ' &bull; ' + comp.city : ''}</div>
                </div>
                ${openJobsBadge}
                <span class="comp-sugg-arrow"><i class="fas fa-arrow-right"></i></span>
            `;

            row.onclick = () => {
                window.location.href = comp.url;
            };

            box.appendChild(row);
        });

        box.style.display = 'block';
    }

    document.addEventListener('click', function(e) {
        if (!input.contains(e.target) && !box.contains(e.target)) {
            box.style.display = 'none';
        }
    });
})();
</script>
