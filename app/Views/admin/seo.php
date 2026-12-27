<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">SEO Optimizer Management</h1>
        <p class="dashboard-subtitle">Control the metadata index parameters, edit index routing rules (robots.txt), and rebuild sitemaps.</p>
    </div>
</div>

<div class="grid grid-3 gap-3">
    <!-- Left Navigation Sidebar for Groups -->
    <div class="grid-col-1">
        <div class="dashboard-card nh-p-10">
            <ul class="profile-tabs nh-list-none nh-p-0 nh-m-0">
                <li class="profile-tab active nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="meta">
                    <i class="fas fa-tags" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>Meta Configuration</strong>
                </li>
                <li class="profile-tab nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="sitemaps">
                    <i class="fas fa-sitemap" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>Sitemap & Robots</strong>
                </li>
                <li class="profile-tab nh-p-12-16 nh-br-8 nh-cur-pointer nh-d-flex nh-ai-center nh-gap-12 nh-tr-300 nh-mb-4" data-tab="analytics">
                    <i class="fas fa-chart-line" style="width:20px; text-align:center; color:var(--primary)"></i>
                    <strong>Analytics & Trackers</strong>
                </li>
            </ul>
        </div>
    </div>
    
    <!-- Right Content Panel -->
    <div class="grid-col-2">
        <form action="<?= url('/admin/seo/update') ?>" method="POST">
            <?= csrf_field() ?>
            
            <!-- Tab: Meta Configuration -->
            <div class="tab-content-panel active nh-d-block" id="tab-meta">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title">Default HTML Metadata</h3>
                    </div>
                    
                    <div class="form-group nh-mb-20">
                        <label for="legacySeoTitle" class="nh-fw-600 nh-mb-4 nh-d-block">Default Page Title Template</label>
                        <input id="legacySeoTitle" type="text" name="seo_meta_title" value="<?= e($seo['seo_meta_title'] ?? '') ?>" required class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Title fallback pattern used across search engine ranking tabs.</span>
                    </div>

                    <div class="form-group nh-mb-20">
                        <label for="legacySeoDesc" class="nh-fw-600 nh-mb-4 nh-d-block">Default Search Index Description</label>
                        <textarea id="legacySeoDesc" name="seo_meta_description" rows="4" class="nh-w-100" required><?= e($seo['seo_meta_description'] ?? '') ?></textarea>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Brief overview snippet index fallback for indexing crawler search results.</span>
                    </div>

                    <div class="form-group nh-mb-20">
                        <label for="legacySeoKw" class="nh-fw-600 nh-mb-4 nh-d-block">Default Search Keywords</label>
                        <input id="legacySeoKw" type="text" name="seo_meta_keywords" value="<?= e($seo['seo_meta_keywords'] ?? '') ?>" class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Comma-separated key phrases matching index rankings.</span>
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Meta Settings</button>
                </div>
            </div>
            
            <!-- Tab: Sitemap & Robots -->
            <div class="tab-content-panel" id="tab-sitemaps" style="display: none">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title">Robots Rules & Search Maps</h3>
                    </div>
                    
                    <div class="form-group nh-mb-20">
                        <label for="legacyRobotsContent" class="nh-fw-600 nh-mb-4 nh-d-block">Live robots.txt Configuration</label>
                        <textarea id="legacyRobotsContent" name="robots_txt_content" rows="10" class="nh-w-100 nh-ff-mono nh-lh-15" required><?= e($seo['robots_txt_content'] ?? '') ?></textarea>
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Configure direct crawler routing. Changes apply instantly to public <code>/robots.txt</code>.</span>
                    </div>
                    
                    <button type="submit" class="btn btn-primary nh-mb-20"><i class="fas fa-save"></i> Save Robots Configurations</button>
                </div>
            </div>

            <!-- Tab: Analytics & Trackers -->
            <div class="tab-content-panel" id="tab-analytics" style="display: none">
                <div class="dashboard-card mb-3">
                    <div class="dashboard-card-header">
                        <h3 class="dashboard-card-title">Analytics & Site Verification</h3>
                    </div>
                    
                    <div class="form-group nh-mb-20">
                        <label for="legacyGaId" class="nh-fw-600 nh-mb-4 nh-d-block">Google Analytics Measurement ID (GA4)</label>
                        <input id="legacyGaId" type="text" name="google_analytics_id" value="<?= e($seo['google_analytics_id'] ?? '') ?>" placeholder="e.g. G-XXXXXXXXXX" class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Used to track visits, user sessions, and sources dynamically.</span>
                    </div>

                    <div class="form-group nh-mb-20">
                        <label for="legacyClarityId" class="nh-fw-600 nh-mb-4 nh-d-block">Microsoft Clarity Project ID</label>
                        <input id="legacyClarityId" type="text" name="clarity_project_id" value="<?= e(getSetting('clarity_project_id', getSetting('seo_clarity_project_id', $seo['clarity_project_id'] ?? ''))) ?>" placeholder="e.g. j65z1r81h5" class="nh-w-100">
                        <span class="nh-fs-12 nh-c-muted nh-d-block nh-mt-4">Free behavioral analytics: heatmaps, scroll depth, session recordings, and click frustration metrics from Microsoft Clarity.</span>
                    </div>
                    
                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Tracking Settings</button>
                </div>
            </div>
        </form>

        <!-- Dynamic XML Sitemap generator panel (only visible in Sitemap tab) -->
        <div class="tab-content-panel" id="tab-sitemaps-extra" style="display: none; margin-top:20px">
            <div class="dashboard-card mb-3">
                <div class="dashboard-card-header">
                    <h3 class="dashboard-card-title">Dynamic XML Sitemap</h3>
                </div>
                <div class="nh-p-0">
                    <p class="nh-c-sec nh-mb-20 nh-fs-14 nh-lh-16">
                        Rebuild the platform's search engine sitemap dynamically. The generated file is written to the root directory as <code>public/sitemap.xml</code> and includes links to static pages, active job listings, and verified companies.
                    </p>
                    
                    <div class="nh-d-flex nh-ai-center nh-gap-16 nh-flex-wrap">
                        <form action="<?= url('/admin/sitemap/generate') ?>" method="POST" class="nh-m-0">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn-accent"><i class="fas fa-sync-alt"></i> Rebuild XML Sitemap Now</button>
                        </form>
                        
                        <a href="<?= url('/sitemap.xml') ?>" target="_blank" class="btn btn-outline nh-td-none"><i class="fas fa-external-link-alt"></i> View Sitemap.xml</a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script nonce="<?= cspNonce() ?>">
(function() {
    var tabs = document.querySelectorAll('.profile-tab');
    var panels = document.querySelectorAll('.tab-content-panel');
    var sitemapsExtra = document.getElementById('tab-sitemaps-extra');

    function activateTab(tabEl) {
        if (!tabEl) return;
        tabs.forEach(function(t) {
            t.classList.remove('active');
            t.setAttribute('aria-selected', 'false');
        });
        panels.forEach(function(p) { p.style.display = 'none'; });

        tabEl.classList.add('active');
        tabEl.setAttribute('aria-selected', 'true');
        var target = tabEl.dataset.tab;
        var targetPanel = document.getElementById('tab-' + target);
        if (targetPanel) targetPanel.style.display = 'block';

        if (sitemapsExtra) {
            sitemapsExtra.style.display = (target === 'sitemaps') ? 'block' : 'none';
        }
    }

    tabs.forEach(function(tab) {
        tab.setAttribute('tabindex', '0');
        tab.setAttribute('role', 'tab');
        tab.addEventListener('click', function() {
            activateTab(this);
        });
        tab.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                activateTab(this);
            }
        });
    });
})();
</script>
