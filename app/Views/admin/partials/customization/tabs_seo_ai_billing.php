    <!-- ========================================== -->
    <!-- TAB 8: SEO & SEARCH ENGINES -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_seo" style="display:<?= $currentTab === 'seo' ? 'block' : 'none' ?>;">
        <!-- Live SERP & Indexing Report Quick-Launch Banner -->
        <div class="cust-card" style="background:linear-gradient(135deg, rgba(79, 70, 229, 0.08), rgba(6, 182, 212, 0.06)); border:1.5px solid rgba(79, 70, 229, 0.25); margin-bottom:20px;">
            <div class="nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-16">
                <div>
                    <h3 style="font-size:16px; font-weight:800; color:var(--text-primary); margin:0 0 6px 0; display:flex; align-items:center; gap:8px;">
                        <i class="fab fa-google" style="color:#ea4335;"></i> Google Search Console &amp; 6 Search Engines Indexing Report
                    </h3>
                    <p class="nh-fs-13 nh-c-sec nh-m-0">
                        Inspect which pages are indexed in Google Search Console, which pages are ranking, organic impressions, and auto-dispatch to Google, Bing, Yahoo!, DuckDuckGo, Yandex &amp; Baidu.
                    </p>
                </div>
                <a href="<?= url('/admin/seo/report') ?>" class="btn btn-primary" style="background:linear-gradient(135deg, #4f46e5, #06b6d4); border:none; border-radius:10px; font-weight:700; padding:10px 20px; text-decoration:none; display:inline-flex; align-items:center; gap:8px; box-shadow:0 4px 14px rgba(79, 70, 229, 0.3);">
                    <i class="fas fa-chart-line"></i> View Live Indexing &amp; SERP Report →
                </a>
            </div>
        </div>

        <!-- Card 1: SEO Meta Tags -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-search nh-c-green"></i> Search Engine Meta Information (Google SERP)
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Default SEO Meta Title</label>
                <input aria-label="Seo Meta Title" type="text" name="seo_meta_title" value="<?= htmlspecialchars(getSetting('seo_meta_title', "{$custBrandName} - Leading Job Portal & Career Hub")) ?>" class="form-control nh-br-8">
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">SEO Meta Description</label>
                <textarea aria-label="Seo Meta Description" name="seo_meta_description" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('seo_meta_description', 'Discover verified IT and corporate job vacancies across India with transparent salary ranges, direct recruiter chat, and instant application tracking.')) ?></textarea>
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">SEO Meta Keywords (comma separated)</label>
                <input aria-label="Seo Meta Keywords" type="text" name="seo_meta_keywords" value="<?= htmlspecialchars(getSetting('seo_meta_keywords', 'jobs in india, it jobs, software engineer jobs, hire talent, tech placement')) ?>" class="form-control nh-br-8">
            </div>
            <div class="form-group">
                <label class="cust-input-label">Search Engines Indexing (Robots Meta Tag)</label>
                <select aria-label="Seo Robots Index" name="seo_robots_index" class="form-control nh-maxw-440" style="border-radius:8px">
                    <option value="1" <?= getSetting('seo_robots_index', '1') == '1' ? 'selected' : '' ?>>Index & Follow (Recommended for Google ranking)</option>
                    <option value="0" <?= getSetting('seo_robots_index', '1') == '0' ? 'selected' : '' ?>>Noindex, Nofollow (Development / Private Mode)</option>
                </select>
            </div>
        </div>

        <!-- Card 2: Google Search Console & Google Analytics 4 -->
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fab fa-google" style="color:#ea4335;"></i> Google Search Console & Google Analytics 4 (GA4)
            </div>

            <div class="cust-grid-2 nh-mb-20">
                <!-- Google Search Console -->
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                        <h4 class="nh-fs-145 nh-fw-700 nh-c-text nh-m-0">
                            <i class="fab fa-google" style="color:#4285f4; margin-right:6px;"></i> Google Search Console
                        </h4>
                        <a href="https://search.google.com/search-console" target="_blank" class="btn btn-outline btn-sm nh-fs-12 nh-p-4-10 nh-br-6">
                            <i class="fas fa-external-link-alt"></i> Open Console
                        </a>
                    </div>
                    <p class="nh-fs-125 nh-c-muted nh-lh-14 nh-mb-12">
                        Verify domain ownership with Google to monitor keyword indexing, organic impressions, clicks, and page experience.
                    </p>
                    <label class="cust-input-label">HTML Tag Verification Code</label>
                    <input aria-label="Seo Google Verification" type="text" name="seo_google_verification" value="<?= htmlspecialchars(getSetting('seo_google_verification', '')) ?>" class="form-control nh-br-8" placeholder="e.g. google-site-verification=abc123xyz...">
                    <div class="cust-hint">Paste either the full meta tag or just the verification code token.</div>
                </div>

                <!-- Google Analytics 4 -->
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                        <h4 class="nh-fs-145 nh-fw-700 nh-c-text nh-m-0">
                            <i class="fas fa-chart-line nh-c-amber nh-mr-6"></i> Google Analytics 4 (GA4)
                        </h4>
                        <a href="https://analytics.google.com" target="_blank" class="btn btn-outline btn-sm nh-fs-12 nh-p-4-10 nh-br-6">
                            <i class="fas fa-external-link-alt"></i> Open GA4
                        </a>
                    </div>
                    <p class="nh-fs-125 nh-c-muted nh-lh-14 nh-mb-12">
                        Tracks real-time visitor traffic, candidate job applications, recruiter postings, and page views across the platform.
                    </p>
                    <label class="cust-input-label">GA4 Measurement ID</label>
                    <input aria-label="Seo Ga Id" type="text" name="seo_ga_id" value="<?= htmlspecialchars(function_exists('getConfiguredGa4Id') ? getConfiguredGa4Id() : '') ?>" class="form-control nh-br-8" placeholder="G-XXXXXXXXXX">
                    <div class="cust-hint">Format: <code>G-XXXXXXXXXX</code> (Found in GA4 Admin → Data Streams).</div>
                </div>

                <!-- Microsoft Clarity -->
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-18">
                    <div class="nh-d-flex nh-jc-between nh-ai-center nh-mb-10">
                        <h4 class="nh-fs-145 nh-fw-700 nh-c-text nh-m-0">
                            <i class="fab fa-microsoft" style="color:#00a4ef; margin-right:6px;"></i> Microsoft Clarity
                        </h4>
                        <a href="https://clarity.microsoft.com" target="_blank" class="btn btn-outline btn-sm nh-fs-12 nh-p-4-10 nh-br-6">
                            <i class="fas fa-external-link-alt"></i> Open Clarity
                        </a>
                    </div>
                    <p class="nh-fs-125 nh-c-muted nh-lh-14 nh-mb-12">
                        Free heatmaps, session recordings, click tracking, and user frustration metrics across your job portal.
                    </p>
                    <label class="cust-input-label">Clarity Project ID</label>
                    <input aria-label="Clarity Project Id" type="text" name="clarity_project_id" value="<?= htmlspecialchars(getSetting('clarity_project_id', getSetting('seo_clarity_project_id', ''))) ?>" class="form-control nh-br-8" placeholder="e.g. j65z1r81h5">
                    <div class="cust-hint">Format: 10-character Project ID from Settings &rarr; Overview in Microsoft Clarity.</div>
                </div>
            </div>

            <!-- Bing Webmaster & Robots -->
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Bing Webmaster Tools Verification Code</label>
                    <input aria-label="Seo Bing Verification" type="text" name="seo_bing_verification" value="<?= htmlspecialchars(getSetting('seo_bing_verification', '')) ?>" class="form-control nh-br-8" placeholder="Bing verification code">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Robots File</label>
                    <div style="display:flex; align-items:center; gap:10px; padding-top:6px;">
                        <a href="<?= url('/robots.txt') ?>" target="_blank" class="btn btn-outline btn-sm nh-br-8">
                            <i class="fas fa-file-alt"></i> View Live robots.txt
                        </a>
                        <span class="nh-fs-125 nh-c-muted">Configured with Sitemap path.</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card 3: XML Sitemap Generator & Search Console Submission -->
        <div class="cust-card">
            <div class="cust-card-title nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-10">
                <span><i class="fas fa-sitemap nh-c-indigo"></i> XML Sitemap Generator &amp; Google Search Console Submission</span>
                <a href="<?= url('/admin/seo/sitemap') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600">
                    <i class="fas fa-sliders-h"></i> Module Toggles &amp; Validator &rarr;
                </a>
            </div>

            <p class="nh-fs-13 nh-c-muted nh-mb-16">
                Generate a single <strong>Master Sitemap</strong> containing every enabled module on the platform (Pages, Career Tools, Jobs, Companies, Categories, Blogs, Communities, Interview Q&amp;A), or switch to <strong>Individual Module Sitemaps</strong>.
            </p>

            <div class="form-group nh-mb-16">
                <label class="cust-input-label" for="custSitemapModeSelect">Sitemap Architecture Mode</label>
                <?php $curSmMode = getSetting('sitemap_mode', 'master'); ?>
                <select aria-label="Sitemap Mode" name="sitemap_mode" id="custSitemapModeSelect" class="form-control nh-br-8">
                    <option value="master" <?= $curSmMode !== 'individual' ? 'selected' : '' ?>>Master Unified Sitemap (Recommended &mdash; One sitemap.xml with all site modules)</option>
                    <option value="individual" <?= $curSmMode === 'individual' ? 'selected' : '' ?>>Individual Module Sitemaps (sitemap.xml Index + separate per-module .xml files)</option>
                </select>
            </div>

            <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-18 nh-mb-20">
                <label class="cust-input-label nh-mb-8">Live XML Sitemap Endpoint:</label>
                <div class="nh-d-flex nh-gap-10 nh-ai-center nh-flex-wrap">
                    <input aria-label="Sitemap Live Url Input" type="text" id="sitemapLiveUrlInput" value="<?= url('/sitemap.xml') ?>" readonly class="form-control nh-flex-min-240 nh-ff-mono nh-bg-input nh-c-text nh-fs-13 nh-fw-600">
                    <button type="button" class="btn btn-outline btn-sm nh-br-8" data-csp-click="copySitemapUrl" id="btnCopySitemap">
                        <i class="fas fa-copy"></i> Copy Link
                    </button>
                    <a href="<?= url('/sitemap.xml') ?>" target="_blank" class="btn btn-outline btn-sm nh-br-8">
                        <i class="fas fa-external-link-alt"></i> View XML
                    </a>
                    <button type="button" class="btn btn-primary btn-sm" data-csp-click="rebuildSitemap" id="btnRebuildSitemap" style="border-radius:8px; background:#4f46e5; border:none; padding:8px 16px;">
                        <i class="fas fa-sync-alt" id="sitemapSpinner"></i> Rebuild XML Sitemap
                    </button>
                </div>
                <div id="sitemapStatusMessage" style="margin-top:12px; font-size:13px; display:none;"></div>
            </div>

            <!-- Google Search Console Submission Guide -->
            <div style="background:rgba(99, 102, 241, 0.06); border:1px solid rgba(99, 102, 241, 0.2); border-radius:12px; padding:16px 20px; font-size:13px; color:var(--text-secondary); line-height:1.6;">
                <strong class="nh-c-indigo-d nh-fs-14 nh-d-block nh-mb-8">
                    <i class="fas fa-info-circle"></i> How to submit your Sitemap to Google Search Console:
                </strong>
                <ol style="margin:0; padding-left:20px;">
                    <li>Log in to <a href="https://search.google.com/search-console" target="_blank" class="nh-c-indigo-d nh-fw-600 nh-td-under">Google Search Console</a> and select your verified domain property.</li>
                    <li>In the left sidebar navigation, click on <strong>Sitemaps</strong>.</li>
                    <li>Under <strong>"Add a new sitemap"</strong>, enter: <code style="background:#fff; padding:2px 6px; border-radius:4px; font-weight:700; color:#1e293b;">sitemap.xml</code> and click <strong>Submit</strong>.</li>
                    <li>Google will automatically crawl all enabled modules (Jobs, Companies, Categories, Blogs, Tools, Communities &amp; Pages)!</li>
                </ol>
            </div>
        </div>

        <!-- Card 4: Custom Header & Footer Analytics Scripts (Sanitized & CSP Nonce-Protected) -->
        <div class="cust-card nh-mt-20">
            <div class="cust-card-title">
                <i class="fas fa-code" style="color:#6366f1;"></i> Custom Header &amp; Footer Analytics Scripts
            </div>
            <p class="nh-fs-13 nh-c-muted nh-mb-16">
                Inject analytics snippets (e.g., Plausible, Umami, Meta Pixel, custom verification meta tags). Dangerous HTML/PHP, inline <code>on*=</code> handlers, non-HTTPS scripts, and <code>eval()</code> calls are stripped automatically; active <code>&lt;script&gt;</code> tags receive the request CSP <strong>nonce</strong> and have their HTTPS script origin allowlisted automatically. Never runs inside Admin sessions.
            </p>
            <div class="cust-grid-2 nh-mb-16">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="custom_scripts_enabled" value="0">
                    <input aria-label="Enable Custom Analytics Scripts" type="checkbox" name="custom_scripts_enabled" value="1" <?= getSetting('custom_scripts_enabled', '1') !== '0' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    <span>Enable Custom Header/Footer Scripts Globally</span>
                </label>
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-13">
                    <input type="hidden" name="custom_scripts_consent_required" value="0">
                    <input aria-label="Require Cookie Consent for Custom Scripts" type="checkbox" name="custom_scripts_consent_required" value="1" <?= getSetting('custom_scripts_consent_required', '0') === '1' ? 'checked' : '' ?> style="width:16px; height:16px;">
                    <span>Only Inject Scripts After Cookie Consent</span>
                </label>
            </div>
            <div class="form-group nh-mb-16">
                <label class="cust-input-label" for="customHeaderScriptsInput">Custom Header Scripts (rendered before <code>&lt;/head&gt;</code>)</label>
                <textarea id="customHeaderScriptsInput" aria-label="Custom Header Scripts" name="custom_header_scripts" rows="4" class="form-control nh-br-8 nh-ff-mono nh-fs-125" placeholder="&lt;script defer data-domain=&quot;example.com&quot; src=&quot;https://plausible.io/js/script.js&quot;&gt;&lt;/script&gt;"><?= htmlspecialchars(getSetting('custom_header_scripts', '')) ?></textarea>
            </div>
            <div class="form-group nh-mb-0">
                <label class="cust-input-label" for="customFooterScriptsInput">Custom Footer Scripts (rendered before <code>&lt;/body&gt;</code>)</label>
                <textarea id="customFooterScriptsInput" aria-label="Custom Footer Scripts" name="custom_footer_scripts" rows="4" class="form-control nh-br-8 nh-ff-mono nh-fs-125" placeholder="&lt;script src=&quot;https://analytics.example.com/tracker.js&quot; async&gt;&lt;/script&gt;"><?= htmlspecialchars(getSetting('custom_footer_scripts', '')) ?></textarea>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 9: COLORS & FONTS -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_appearance" style="display:<?= $currentTab === 'appearance' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-palette nh-c-indigo"></i> Theme Color Palette & Typography
            </div>
            <div class="cust-grid-2 nh-mb-20">
                <div class="form-group">
                    <label class="cust-input-label">Primary Brand Color</label>
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-flex-wrap">
                        <input aria-label="Theme Primary Color" type="color" name="theme_primary_color" id="theme_primary_color" value="<?= htmlspecialchars(getSetting('theme_primary_color', '#4f46e5')) ?>" style="width:48px; min-width:48px; height:44px; min-height:44px; flex:0 0 48px; border:none; border-radius:8px; cursor:pointer;">
                        <input aria-label="Primary Hex" type="text" id="primary_hex" value="<?= htmlspecialchars(getSetting('theme_primary_color', '#4f46e5')) ?>" class="form-control nh-flex-1 cust-hex-input cust-hex-input--capped nh-ff-mono" data-csp-input="syncThemeColor" data-csp-arg0="theme_primary_color" data-csp-arg1-type="value">
                    </div>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Accent / Highlight Color</label>
                    <div class="nh-d-flex nh-ai-center nh-gap-12 nh-flex-wrap">
                        <input aria-label="Theme Accent Color" type="color" name="theme_accent_color" id="theme_accent_color" value="<?= htmlspecialchars(getSetting('theme_accent_color', '#06b6d4')) ?>" style="width:48px; min-width:48px; height:44px; min-height:44px; flex:0 0 48px; border:none; border-radius:8px; cursor:pointer;">
                        <input aria-label="Accent Hex" type="text" id="accent_hex" value="<?= htmlspecialchars(getSetting('theme_accent_color', '#06b6d4')) ?>" class="form-control nh-flex-1 cust-hex-input cust-hex-input--capped nh-ff-mono" data-csp-input="syncThemeColor" data-csp-arg0="theme_accent_color" data-csp-arg1-type="value">
                    </div>
                </div>
            </div>
            <div class="cust-grid-2">
                <div class="form-group">
                    <label class="cust-input-label">Base Font Family</label>
                    <select aria-label="Font Family" name="font_family" class="form-control nh-br-8">
                        <?php $font = getSetting('font_family', 'Inter, sans-serif'); ?>
                        <option value="Inter, sans-serif" <?= str_contains($font, 'Inter') ? 'selected' : '' ?>>Inter (Clean & Modern SaaS)</option>
                        <option value="'Plus Jakarta Sans', sans-serif" <?= str_contains($font, 'Jakarta') ? 'selected' : '' ?>>Plus Jakarta Sans (High-end Corporate)</option>
                        <option value="Poppins, sans-serif" <?= str_contains($font, 'Poppins') ? 'selected' : '' ?>>Poppins (Friendly & Rounded)</option>
                        <option value="Roboto, sans-serif" <?= str_contains($font, 'Roboto') ? 'selected' : '' ?>>Roboto (Standard Android/Web)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Heading Font Family</label>
                    <select aria-label="Heading Font Family" name="heading_font_family" class="form-control nh-br-8">
                        <?php $hFont = getSetting('heading_font_family', 'Inter, sans-serif'); ?>
                        <option value="Inter, sans-serif" <?= str_contains($hFont, 'Inter') ? 'selected' : '' ?>>Inter</option>
                        <option value="Outfit, sans-serif" <?= str_contains($hFont, 'Outfit') ? 'selected' : '' ?>>Outfit</option>
                        <option value="'Plus Jakarta Sans', sans-serif" <?= str_contains($hFont, 'Jakarta') ? 'selected' : '' ?>>Plus Jakarta Sans</option>
                        <option value="Poppins, sans-serif" <?= str_contains($hFont, 'Poppins') ? 'selected' : '' ?>>Poppins</option>
                        <option value="Roboto, sans-serif" <?= str_contains($hFont, 'Roboto') ? 'selected' : '' ?>>Roboto</option>
                    </select>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 10: AI CHATBOT -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_chatbot" style="display:<?= $currentTab === 'chatbot' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-robot nh-c-green"></i> AI Chatbot Assistant Configuration
            </div>
            <div class="form-group nh-mb-18">
                <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600">
                    <input type="hidden" name="chatbot_enabled" value="0">
                    <input aria-label="Chatbot Enabled" type="checkbox" name="chatbot_enabled" value="1" data-sync-toggle="chatbot_switch" <?= (function_exists('isModuleEnabled') ? isModuleEnabled('module_chatbot_enabled') : getSetting('chatbot_enabled', '1') == '1') ? 'checked' : '' ?> style="width:18px; height:18px;">
                    Enable AI Chatbot Widget Across Portal
                </label>
            </div>
            <div class="cust-grid-2 nh-mb-18">
                <div class="form-group">
                    <label class="cust-input-label">Chatbot Display Name</label>
                    <input aria-label="Chatbot Name" type="text" name="chatbot_name" value="<?= htmlspecialchars(getSetting('chatbot_name', "{$custBrandName} Assistant")) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Status Tagline</label>
                    <input aria-label="Chatbot Status" type="text" name="chatbot_status" value="<?= htmlspecialchars(getSetting('chatbot_status', 'Online • Ready to Help')) ?>" class="form-control nh-br-8">
                </div>
            </div>
            <div class="form-group nh-mb-18">
                <label class="cust-input-label">Welcome Greeting Message</label>
                <textarea aria-label="Chatbot Greeting" name="chatbot_greeting" rows="3" class="form-control nh-br-8"><?= htmlspecialchars(getSetting('chatbot_greeting', "Hi there! 👋 Welcome to {$custBrandName}. How can I help you discover verified jobs, tailor resumes, or post vacancies today?")) ?></textarea>
            </div>

            <!-- AI Engine API Keys -->
            <div class="nh-pt-16 nh-bt-border nh-mt-20">
                <h4 class="nh-fs-145 nh-fw-700 nh-c-text nh-mb-12 nh-d-flex nh-ai-center nh-gap-8">
                    <i class="fas fa-brain" style="color:#8b5cf6;"></i> AI Model Engine &amp; API Keys (Resume Tailoring &amp; Chatbot)
                </h4>
                <div class="cust-grid-2 nh-mb-16">
                    <div class="form-group">
                        <label class="cust-input-label">Active AI Model Provider</label>
                        <?php $aiProv = getSetting('ai_provider', 'gemini'); ?>
                        <select aria-label="Ai Provider" name="ai_provider" class="form-control nh-br-8">
                            <option value="gemini" <?= $aiProv === 'gemini' ? 'selected' : '' ?>>Google Gemini AI (Gemini 1.5 Pro / Flash - Recommended)</option>
                            <option value="chatgpt" <?= $aiProv === 'chatgpt' ? 'selected' : '' ?>>OpenAI ChatGPT (GPT-4o / GPT-4o-mini)</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Google Gemini API Key</label>
                        <?php $existingGeminiKey = getSetting('gemini_api_key', ''); ?>
                        <input aria-label="Gemini Api Key" type="password" name="gemini_api_key" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingGeminiKey) ? (maskSecret($existingGeminiKey) . ' (Configured - leave blank to keep unchanged)') : 'AIzaSy••••••••••••••••' ?>">
                        <div class="cust-hint">Powers resume parsing, AI mock interviews, and conversational suggestions.</div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">OpenAI API Key (Optional)</label>
                    <?php $existingChatgptKey = getSetting('chatgpt_api_key', ''); ?>
                    <input aria-label="Chatgpt Api Key" type="password" name="chatgpt_api_key" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingChatgptKey) ? (maskSecret($existingChatgptKey) . ' (Configured - leave blank to keep unchanged)') : 'sk-proj-••••••••••••••••' ?>">
                    <div class="cust-hint">Used if ChatGPT provider is selected.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ========================================== -->
    <!-- TAB 11: PAYMENTS & BILLING -->
    <!-- ========================================== -->
    <div class="cust-panel" id="panel_payments" style="display:<?= $currentTab === 'payments' ? 'block' : 'none' ?>;">
        <div class="cust-card">
            <div class="cust-card-title">
                <i class="fas fa-credit-card nh-c-green"></i> Payment Gateway & Subscription Billing
            </div>
            
            <div class="cust-grid-2 nh-mb-20">
                <div class="form-group">
                    <label class="cust-input-label">Active Payment Gateway</label>
                    <?php $pg = getSetting('payment_gateway', 'simulated'); ?>
                    <select aria-label="Payment Gateway" name="payment_gateway" class="form-control nh-br-8">
                        <option value="simulated" <?= $pg === 'simulated' ? 'selected' : '' ?>>Simulated / Test Mode (Instant Sandbox)</option>
                        <option value="razorpay" <?= $pg === 'razorpay' ? 'selected' : '' ?>>Razorpay (Recommended for India: UPI, Cards, Netbanking)</option>
                        <option value="stripe" <?= $pg === 'stripe' ? 'selected' : '' ?>>Stripe Gateway (International Credit/Debit Cards)</option>
                        <option value="phonepe" <?= $pg === 'phonepe' ? 'selected' : '' ?>>PhonePe PG (Indian UPI & Wallets)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Currency &amp; Symbol</label>
                    <div style="display:grid; grid-template-columns:1.2fr 0.8fr 1.2fr; gap:8px;">
                        <input aria-label="Currency" type="text" name="currency" id="custCurrencyCode" list="currencyIsoPresets" value="<?= htmlspecialchars(getSetting('currency', 'INR')) ?>" class="form-control nh-br-8 nh-tt-upper" placeholder="INR" title="ISO 4217 Code (e.g. INR, USD, EUR, GBP)" maxlength="3">
                        <datalist id="currencyIsoPresets">
                            <option value="INR">Indian Rupee (₹)</option>
                            <option value="USD">US Dollar ($)</option>
                            <option value="EUR">Euro (€)</option>
                            <option value="GBP">British Pound (£)</option>
                            <option value="AED">UAE Dirham (د.إ)</option>
                            <option value="SGD">Singapore Dollar (S$)</option>
                            <option value="CAD">Canadian Dollar (C$)</option>
                            <option value="AUD">Australian Dollar (A$)</option>
                            <option value="JPY">Japanese Yen (¥)</option>
                            <option value="CHF">Swiss Franc (CHF)</option>
                            <option value="SAR">Saudi Riyal (﷼)</option>
                        </datalist>
                        <input aria-label="Currency Symbol" type="text" name="currency_symbol" id="custCurrencySymbol" value="<?= htmlspecialchars(getSetting('currency_symbol', '₹')) ?>" class="form-control nh-br-8 nh-ta-center" placeholder="₹" title="Display Symbol">
                        <?php $curLoc = getSetting('currency_locale', 'en-IN'); ?>
                        <select aria-label="Currency Locale" name="currency_locale" id="custCurrencyLocale" class="form-control nh-br-8" title="Number Formatting Locale">
                            <option value="en-IN" <?= $curLoc === 'en-IN' ? 'selected' : '' ?>>en-IN (1,00,000)</option>
                            <option value="en-US" <?= $curLoc === 'en-US' ? 'selected' : '' ?>>en-US (100,000)</option>
                            <option value="en-GB" <?= $curLoc === 'en-GB' ? 'selected' : '' ?>>en-GB (100,000)</option>
                            <option value="en-IE" <?= $curLoc === 'en-IE' ? 'selected' : '' ?>>en-IE (EUR €)</option>
                            <option value="de-DE" <?= $curLoc === 'de-DE' ? 'selected' : '' ?>>de-DE (100.000)</option>
                            <option value="fr-FR" <?= $curLoc === 'fr-FR' ? 'selected' : '' ?>>fr-FR (100 000)</option>
                            <option value="en-CA" <?= $curLoc === 'en-CA' ? 'selected' : '' ?>>en-CA (C$)</option>
                            <option value="en-AU" <?= $curLoc === 'en-AU' ? 'selected' : '' ?>>en-AU (A$)</option>
                            <option value="en-SG" <?= $curLoc === 'en-SG' ? 'selected' : '' ?>>en-SG (S$)</option>
                            <option value="en-AE" <?= $curLoc === 'en-AE' ? 'selected' : '' ?>>en-AE (AED)</option>
                            <option value="ja-JP" <?= $curLoc === 'ja-JP' ? 'selected' : '' ?>>ja-JP (¥)</option>
                        </select>
                    </div>
                    <small class="nh-fs-11 nh-c-muted nh-d-block nh-mt-4">Note: Stripe &amp; Razorpay support multiple currencies; PhonePe PG requires <code>INR</code> and auto-hides for non-INR currencies.</small>
                </div>
            </div>

            <div class="cust-grid-3 nh-mb-16 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Currency Symbol Position</label>
                    <?php $curPos = getSetting('currency_position', 'before'); ?>
                    <select aria-label="Currency Position" name="currency_position" class="form-control nh-br-8">
                        <option value="before" <?= $curPos === 'before' ? 'selected' : '' ?>>Before ($100 / ₹100)</option>
                        <option value="before_space" <?= $curPos === 'before_space' ? 'selected' : '' ?>>Before with space (EUR 100)</option>
                        <option value="after" <?= $curPos === 'after' ? 'selected' : '' ?>>After (100€)</option>
                        <option value="after_space" <?= $curPos === 'after_space' ? 'selected' : '' ?>>After with space (100 €)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Currency Decimals</label>
                    <?php $curDec = (string)getSetting('currency_decimals', '2'); ?>
                    <select aria-label="Currency Decimals" name="currency_decimals" class="form-control nh-br-8">
                        <option value="0" <?= $curDec === '0' ? 'selected' : '' ?>>0 decimals (₹1,000)</option>
                        <option value="2" <?= $curDec === '2' ? 'selected' : '' ?>>2 decimals (₹1,000.00)</option>
                        <option value="3" <?= $curDec === '3' ? 'selected' : '' ?>>3 decimals (BHD 1.000)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Invoice Company Subtitle</label>
                    <input aria-label="Invoice Company Subtitle" type="text" name="invoice_company_subtitle" value="<?= htmlspecialchars(getSetting('invoice_company_subtitle', 'Enterprise Recruitment & Talent Acquisition Platform')) ?>" class="form-control nh-br-8" placeholder="Enterprise Recruitment Platform">
                </div>
            </div>

            <div class="cust-grid-2 nh-mb-20 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Invoice Place of Supply</label>
                    <input aria-label="Invoice Place of Supply" type="text" name="invoice_place_of_supply" value="<?= htmlspecialchars(getSetting('invoice_place_of_supply', 'India')) ?>" class="form-control nh-br-8" placeholder="Karnataka, India / California, US">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Invoice Legal Jurisdiction</label>
                    <input aria-label="Invoice Legal Jurisdiction" type="text" name="invoice_jurisdiction" value="<?= htmlspecialchars(getSetting('invoice_jurisdiction', '')) ?>" class="form-control nh-br-8" placeholder="e.g., Bengaluru Courts (optional)">
                </div>
            </div>

            <div class="cust-grid-3 nh-mb-20 nh-gap-14">
                <div class="form-group">
                    <label class="cust-input-label">Applicable Tax / GST (%)</label>
                    <input aria-label="Tax Percentage" type="number" step="0.01" name="tax_percentage" value="<?= htmlspecialchars(getSetting('tax_percentage', '18.00')) ?>" class="form-control nh-br-8">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">Minimum Job Salary Floor</label>
                    <input aria-label="Min Job Salary" type="number" min="0" step="100" name="min_job_salary" value="<?= htmlspecialchars(getSetting('min_job_salary', '10000')) ?>" class="form-control nh-br-8" placeholder="10000">
                </div>
                <div class="form-group">
                    <label class="cust-input-label">PhonePe Environment</label>
                    <?php $ppEnv = getSetting('phonepe_env', 'sandbox'); ?>
                    <select aria-label="Phonepe Env" name="phonepe_env" class="form-control nh-br-8">
                        <option value="sandbox" <?= $ppEnv === 'sandbox' ? 'selected' : '' ?>>Sandbox / Pre-Production Testing</option>
                        <option value="production" <?= $ppEnv === 'production' ? 'selected' : '' ?>>Production / Live Payments</option>
                    </select>
                </div>
            </div>

            <!-- Enabled Checkouts & Wallet Credit Policy -->
            <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-mb-20">
                <h4 class="nh-fs-14 nh-fw-700 nh-mb-12 nh-c-text"><i class="fas fa-toggle-on nh-c-indigo-d"></i> Multi-Gateway Checkout &amp; Credit Controls</h4>
                <div class="cust-grid-2 nh-gap-12">
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                        <input type="hidden" name="payment_razorpay_enabled" value="0">
                        <input aria-label="Payment Razorpay Enabled" type="checkbox" name="payment_razorpay_enabled" value="1" <?= getSetting('payment_razorpay_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                        Allow Razorpay on Checkout
                    </label>
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                        <input type="hidden" name="payment_stripe_enabled" value="0">
                        <input aria-label="Payment Stripe Enabled" type="checkbox" name="payment_stripe_enabled" value="1" <?= getSetting('payment_stripe_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                        Allow Stripe on Checkout
                    </label>
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                        <input type="hidden" name="payment_phonepe_enabled" value="0">
                        <input aria-label="Payment Phonepe Enabled" type="checkbox" name="payment_phonepe_enabled" value="1" <?= getSetting('payment_phonepe_enabled', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                        Allow PhonePe UPI on Checkout
                    </label>
                    <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135">
                        <input type="hidden" name="payment_allow_wallet_credits" value="0">
                        <input aria-label="Payment Allow Wallet Credits" type="checkbox" name="payment_allow_wallet_credits" value="1" <?= getSetting('payment_allow_wallet_credits', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                        Allow Wallet / Referral Credits at Checkout
                    </label>
                </div>
            </div>

            <!-- Razorpay, Stripe & PhonePe Credentials -->
            <div class="nh-pt-16 nh-bt-border">
                <h4 class="nh-fs-14 nh-fw-700 nh-mb-12 nh-c-text"><i class="fas fa-key"></i> Gateway API Credentials</h4>
                <div class="cust-grid-2 nh-mb-14">
                    <div class="form-group">
                        <label class="cust-input-label">Razorpay Key ID</label>
                        <input aria-label="Razorpay Key Id" type="text" name="razorpay_key_id" value="<?= htmlspecialchars(getSetting('razorpay_key_id', '')) ?>" class="form-control nh-br-8" placeholder="rzp_test_...">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Razorpay Key Secret</label>
                        <?php $existingRzpSecret = getSetting('razorpay_key_secret', ''); ?>
                        <input aria-label="Razorpay Key Secret" type="password" name="razorpay_key_secret" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingRzpSecret) ? (maskSecret($existingRzpSecret) . ' (Configured - leave blank to keep)') : '••••••••••••••' ?>">
                    </div>
                </div>
                <div class="cust-grid-2 nh-mb-14">
                    <div class="form-group">
                        <label class="cust-input-label">Razorpay Webhook Secret</label>
                        <?php $existingRzpWh = getSetting('razorpay_webhook_secret', ''); ?>
                        <input aria-label="Razorpay Webhook Secret" type="password" name="razorpay_webhook_secret" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingRzpWh) ? (maskSecret($existingRzpWh) . ' (Configured - leave blank to keep)') : '••••••••••••••' ?>">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Razorpay Capture Mode</label>
                        <label class="nh-d-flex nh-ai-center nh-gap-10 nh-cur-pointer nh-fw-600 nh-fs-135 nh-mt-6">
                            <input type="hidden" name="razorpay_payment_capture" value="0">
                            <input aria-label="Razorpay Payment Capture" type="checkbox" name="razorpay_payment_capture" value="1" <?= getSetting('razorpay_payment_capture', '1') == '1' ? 'checked' : '' ?> style="width:17px; height:17px;">
                            Auto-Capture Razorpay Payments (`payment_capture=1`)
                        </label>
                        <div class="cust-hint">Recommended ON. Only payments with status <code>captured</code> activate plans; uncaptured <code>authorized</code> payments wait for capture.</div>
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Stripe Webhook Secret</label>
                        <?php $existingWhSecret = getSetting('stripe_webhook_secret', ''); ?>
                        <input aria-label="Stripe Webhook Secret" type="password" name="stripe_webhook_secret" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingWhSecret) ? (maskSecret($existingWhSecret) . ' (Configured - leave blank to keep)') : 'whsec_...' ?>">
                        <div class="cust-hint">Used to verify incoming subscription renewal and checkout webhook events.</div>
                    </div>
                </div>
                <div class="cust-grid-2 nh-mb-14">
                    <div class="form-group">
                        <label class="cust-input-label">Stripe Publishable Key</label>
                        <input aria-label="Stripe Publishable Key" type="text" name="stripe_publishable_key" value="<?= htmlspecialchars(getSetting('stripe_publishable_key', '')) ?>" class="form-control nh-br-8" placeholder="pk_test_...">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">Stripe Secret Key</label>
                        <?php $existingStripeSecret = getSetting('stripe_secret_key', ''); ?>
                        <input aria-label="Stripe Secret Key" type="password" name="stripe_secret_key" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingStripeSecret) ? (maskSecret($existingStripeSecret) . ' (Configured - leave blank to keep)') : 'sk_test_...' ?>">
                    </div>
                </div>
                <div class="cust-grid-2 nh-mb-14">
                    <div class="form-group">
                        <label class="cust-input-label">PhonePe Merchant ID</label>
                        <input aria-label="Phonepe Merchant Id" type="text" name="phonepe_merchant_id" value="<?= htmlspecialchars(getSetting('phonepe_merchant_id', '')) ?>" class="form-control nh-br-8" placeholder="MERCHANTUAT">
                    </div>
                    <div class="form-group">
                        <label class="cust-input-label">PhonePe Salt Index</label>
                        <input aria-label="Phonepe Salt Index" type="number" name="phonepe_salt_index" value="<?= htmlspecialchars(getSetting('phonepe_salt_index', '1')) ?>" class="form-control nh-br-8" placeholder="1">
                    </div>
                </div>
                <div class="cust-grid-2 nh-mb-14">
                    <div class="form-group">
                        <label class="cust-input-label">PhonePe Salt Key</label>
                        <?php $existingPpKey = getSetting('phonepe_salt_key', ''); ?>
                        <input aria-label="Phonepe Salt Key" type="password" name="phonepe_salt_key" value="" class="form-control nh-br-8" placeholder="<?= !empty($existingPpKey) ? (maskSecret($existingPpKey) . ' (Configured - leave blank to keep)') : '••••••••••••••' ?>">
                    </div>
                </div>

                <!-- Subscription Plans Link -->
                <div class="nh-bg-sec nh-b-border nh-br-12 nh-p-16 nh-mt-16 nh-d-flex nh-jc-between nh-ai-center nh-flex-wrap nh-gap-12">
                    <div>
                        <strong class="nh-c-text nh-fs-14 nh-d-block"><i class="fas fa-layer-group nh-c-indigo-d"></i> Recruiter Subscription Plans &amp; Pricing</strong>
                        <span class="nh-fs-125 nh-c-muted">Manage Free, Growth, and Enterprise subscription plans, pricing, job posting limits, team seats, and candidate resume views.</span>
                    </div>
                    <a href="<?= url('/admin/subscriptions') ?>" class="btn btn-outline btn-sm nh-br-8 nh-fw-600 nh-ws-nowrap">
                        <i class="fas fa-cog"></i> Manage Subscription Plans &rarr;
                    </a>
                </div>
            </div>
        </div>
    </div>

