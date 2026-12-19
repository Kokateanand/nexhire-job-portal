<div class="dashboard-header">
    <div>
        <h1 class="dashboard-title">Career Portal Scrapers</h1>
        <p class="dashboard-subtitle">Manage external IT company career websites and RSS portals to automatically crawl and import job postings.</p>
    </div>
    <div class="nh-d-flex nh-gap-10">
        <form method="POST" action="<?= url('/admin/scrapers/run') ?>" class="nh-m-0" data-btn-loading="1" data-loading-disable="1" data-loading-html="<i class='fas fa-spinner fa-spin'></i> Scraping...">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn-primary"><i class="fas fa-sync-alt"></i> Run All Scrapers Now</button>
        </form>
    </div>
</div>

<div style="display:grid; grid-template-columns: 1fr 2fr; gap:24px; align-items:start;">
    <!-- Left Column: Add Scraper Link -->
    <div class="nh-min-w-0">
        <div class="dashboard-card">
            <h3 style="margin-bottom:16px; font-family:var(--font-display)">Add Career Portal Link</h3>
            
            <form action="<?= url('/admin/scrapers/add') ?>" method="POST">
                <?= csrf_field() ?>
                
                <div class="form-group">
                    <label for="companyName">Company Name <span class="nh-c-danger">*</span></label>
                    <input type="text" name="company_name" id="companyName" required placeholder="e.g. Google / Microsoft / TCS">
                </div>
                
                <div class="form-group">
                    <label for="portalUrl">API Slug / RSS / Page URL <span class="nh-c-danger">*</span></label>
                    <input type="text" name="portal_url" id="portalUrl" required placeholder="e.g. google OR https://server/feed.xml">
                    <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">For Lever/Greenhouse, enter their board slug (e.g. 'leverdemo'). For RSS/HTML, enter the absolute URL.</span>
                </div>
                
                <div class="form-group">
                    <label for="parserType">Parser Engine</label>
                    <select name="parser_type" id="parserType" required>
                        <option value="lever">Lever API Parser</option>
                        <option value="greenhouse">Greenhouse API Parser</option>
                        <option value="rss" selected>RSS Feed Parser (XML)</option>
                        <option value="generic_html">HTML Page Crawler (Fallback)</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-plus"></i> Add Scraper Source</button>
            </form>
        </div>
        
        <div class="dashboard-card nh-mt-20">
            <h3 style="margin-bottom:16px; font-family:var(--font-display)">Import Scraper Feed Sources</h3>
            
            <a href="<?= url('/admin/scrapers/download-template') ?>" class="btn scraper-dl-tpl-btn" style="display:inline-flex; align-items:center; justify-content:center; gap:8px; width:100%; padding:10px 16px; font-size:13px; font-weight:600; border:1px solid #1D7044; border-radius:6px; background:#f4f9f5; color:#1D7044; transition:all 0.2s ease; text-decoration:none; margin-bottom:20px; text-align:center; white-space:normal; height:auto;">
                <i class="fas fa-file-excel" style="font-size:15px; color:#1D7044;"></i> Download Excel / CSV Template
            </a>
            
            <form action="<?= url('/admin/scrapers/bulk-import') ?>" method="POST" enctype="multipart/form-data">
                <?= csrf_field() ?>
                
                <div class="form-group">
                    <label for="defaultParserType">Default Engine</label>
                    <select name="default_parser_type" id="defaultParserType" required>
                        <option value="rss" selected>RSS Feed Parser (XML)</option>
                        <option value="lever">Lever API Parser</option>
                        <option value="greenhouse">Greenhouse API Parser</option>
                        <option value="generic_html">HTML Page Crawler (Fallback)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="bulkFile">Upload CSV File</label>
                    <div class="nh-pos-rel nh-d-block">
                        <input type="file" name="bulk_file" id="bulkFile" accept=".csv" style="position:absolute; top:0; left:0; width:100%; height:100%; opacity:0; cursor:pointer; z-index:2;">
                        <div style="display:flex; align-items:center; gap:10px; border:1px dashed var(--border-color); padding:10px; border-radius:6px; background:var(--background-secondary); color:var(--text-color); font-size:13px; min-height:42px;">
                            <span class="btn btn-ghost" style="padding:4px 8px; font-size:12px; border:1px solid var(--border-color); background:var(--background-primary); pointer-events:none;"><i class="fas fa-folder-open"></i> Choose File</span>
                            <span id="fileNameSpan" class="nh-c-sec nh-fs-13 nh-text-ellipsis nh-ws-nowrap nh-ov-hidden">No file chosen</span>
                        </div>
<link rel="stylesheet" href="<?= asset('css/admin/scrapers.css') ?>">
<script nonce="<?= cspNonce() ?>">
document.getElementById('bulkFile')?.addEventListener('change', function () {
    const s = document.getElementById('fileNameSpan');
    if (s) s.innerText = this.files[0] ? this.files[0].name : 'No file chosen';
});
</script>
                    </div>
                    <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Upload your CSV template file edited in Excel.</span>
                </div>

                <div class="form-group">
                    <label for="bulkData">Or Paste Bulk Sources (one per line)</label>
                    <textarea name="bulk_data" id="bulkData" rows="6" placeholder="Format 1: Company Name, URL/Slug, Engine&#10;Format 2: https://weworkremotely.com/...&#10;Format 3: leverdemo" class="nh-w-100 nh-ff-mono nh-fs-12"></textarea>
                    <span class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">You can paste multiple lines here. Comma-separated columns (Company, URL, Engine) override the default parser engine selected above.</span>
                </div>
                
                <button type="submit" class="btn btn-secondary btn-block" style="background:var(--accent); color:#000; border-color:var(--accent); font-weight:700;"><i class="fas fa-file-import"></i> Import Feed Sources</button>
            </form>
        </div>
    </div>
    
    <!-- Right Column: Active Scrapers List -->
    <div>
        <div class="dashboard-card">
            <div class="dashboard-card-header">
                <h3 class="dashboard-card-title">Scraper Sources</h3>
            </div>
            
            <?php if (empty($scrapers)): ?>
                <div class="empty-state" style="padding:40px 20px">
                    <div class="empty-state-icon"><i class="fas fa-spider"></i></div>
                    <div class="empty-state-title">No scrapers configured</div>
                    <p class="empty-state-text">Add your first IT career board URL on the left.</p>
                </div>
            <?php else: ?>
                <div class="nh-ovx-auto">
                    <table class="table nh-w-100 nh-b-collapse nh-ta-left">
                        <thead>
                            <tr class="nh-bb-border nh-c-muted">
                                <th scope="col" class="nh-p-16">Company</th>
                                <th scope="col" class="nh-p-16">Source URL / ID</th>
                                <th scope="col" class="nh-p-16">Engine</th>
                                <th scope="col" class="nh-p-16">Last Run</th>
                                <th scope="col" class="nh-p-16 nh-ta-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($scrapers as $s): ?>
                                <tr class="nh-bb-border">
                                    <td class="nh-p-16">
                                        <strong style="color:var(--text-color)"><?= e($s['company_name']) ?></strong>
                                    </td>
                                    <td class="nh-maxw-200" style="padding:16px; font-family:monospace; font-size:12px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap" title="<?= e($s['portal_url']) ?>">
                                        <?= e($s['portal_url']) ?>
                                    </td>
                                    <td class="nh-p-16">
                                        <span class="badge secondary nh-fs-11 nh-tt-upper">
                                            <?= e($s['parser_type']) ?>
                                        </span>
                                    </td>
                                    <td class="nh-p-16 nh-fs-13 nh-c-muted">
                                        <?= !empty($s['last_scraped_at']) ? e(formatDateTime((string)$s['last_scraped_at'])) : 'Never' ?>
                                    </td>
                                    <td class="nh-p-16 nh-ta-right">
                                        <form action="<?= e(url('/admin/scrapers/delete/' . $s['id'])) ?>" method="POST" class="nh-m-0" data-confirm="Remove this scraper link?">
                                            <?= csrf_field() ?>
                                            <button type="submit" class="btn btn-ghost nh-p-6-12 nh-fs-13 nh-c-danger" title="Remove Link">
                                                <i class="fas fa-trash-alt"></i> Delete
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
