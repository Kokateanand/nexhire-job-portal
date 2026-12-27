<?php
/**
 * Trait AdminCmsPagesSeoTrait
 * Legacy SEO settings, 404 logs, and CMS custom/legal page CRUD.
 */
trait AdminCmsPagesSeoTrait {

    public function seo(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $grouped = \App\Services\CmsPublicService::getSeoGroupSettings();
        $this->view('admin.seo', ['pageTitle' => 'SEO Optimizer Settings', 'seo' => $grouped], 'dashboard');
    }

    public function updateSeo(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;
        \App\Services\CmsPublicService::updateSeoSettingsFromPost($_POST, CSRF_TOKEN_NAME);
        
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::clearAllPublicCache();
        } else {
            if (class_exists(\App\Core\SettingsRegistry::class)) {
                \App\Core\SettingsRegistry::invalidateCache();
            } elseif (class_exists('Cache')) {
                Cache::forget('site_settings_all');
            }
            if (class_exists('PageCache', false) || file_exists(APP_PATH . '/Core/PageCache.php')) {
                require_once APP_PATH . '/Core/PageCache.php';
                PageCache::purgeAll();
            }
        }
        logActivity('seo_settings_updated', 'SEO & Sitemap configurations updated');
        $this->flash('success', 'SEO configurations saved successfully!');
        $this->redirect(url('/admin/seo'));
    }

    public function seoReport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        $reportData = SeoService::getIndexingReportData();
        $this->view('admin.seo_report', [
            'pageTitle' => 'Search Engine Indexing & SERP Performance Report',
            'report' => $reportData
        ], 'dashboard');
    }

    public function pingSeoUrl(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $targetUrl = trim((string)$this->input('url', ''));
        $title = trim((string)$this->input('title', ''));
        $type = trim((string)$this->input('type', 'page'));

        if (empty($targetUrl)) {
            $this->json(['success' => false, 'error' => 'URL is required'], 400);
            return;
        }

        $res = SeoService::autoIndexUrl($targetUrl, $type, $title);
        $this->json($res);
    }

    public function pingAllSeoEngines(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $res = SeoService::pingAllEngines();
        $this->json($res);
    }

    private function respond404Result(bool $ok, string $successMsg, string $errorMsg, int $errorCode = 500): void {
        if ($this->isAjax()) {
            $this->json($ok ? ['success' => true, 'message' => $successMsg] : ['success' => false, 'error' => $errorMsg], $ok ? 200 : $errorCode);
            return;
        }
        $this->flash($ok ? 'success' : 'error', $ok ? $successMsg : $errorMsg);
        $this->redirect(url('/admin/seo/redirects?tab=404s'));
    }

    public function resolve404Error(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        $redirectTo = trim((string)$this->input('redirect_to', ''));
        if ($id <= 0) {
            $this->respond404Result(false, '', 'Invalid 404 error log ID.', 400);
            return;
        }

        $res = SeoService::resolve404($id, $redirectTo ?: null);
        if ($res && class_exists('CacheInvalidator')) {
            CacheInvalidator::clearAllPublicCache();
        }
        $msg = !empty($redirectTo)
            ? '404 error marked as resolved with 301 redirect to ' . htmlspecialchars($redirectTo)
            : '404 error marked as resolved.';
        $this->respond404Result((bool)$res, $msg, 'Failed to resolve 404 error log.');
    }

    public function delete404Error(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $id = (int)$this->input('id', 0);
        if ($id <= 0) {
            $this->respond404Result(false, '', 'Invalid 404 error log ID.', 400);
            return;
        }

        $res = SeoService::delete404($id);
        $this->respond404Result((bool)$res, '404 error log entry deleted.', 'Failed to delete 404 error log.');
    }

    public function clearAll404Errors(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->validateCsrf()) return;

        $onlyResolved = (bool)$this->input('only_resolved', false);
        $res = SeoService::clear404Logs($onlyResolved);
        $msg = $onlyResolved ? 'Resolved 404 logs cleared.' : 'All 404 logs cleared successfully.';
        $this->respond404Result((bool)$res, $msg, 'Failed to clear 404 error logs.');
    }

    // =========================================================================
    // ADMIN CMS: STATIC / LEGAL PAGES MANAGER (/admin/cms/pages)
    // =========================================================================

    private function getBuiltInPagePresets(): array {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        return [
            'about' => [
                'slug' => 'about',
                'title' => 'About {site_name}',
                'subtitle' => 'Bridging the gap between talented professionals and verified employers.',
                'version_label' => 'Corporate Overview',
                'content' => "<h2>Our Mission</h2>\n<p>At {site_name}, we believe hiring should be fast, transparent, and trustworthy for both candidates and employers.</p>\n<h2>Why Choose {site_name}?</h2>\n<ul>\n<li><strong>Verified Employers:</strong> KYC-vetted organizations and transparent job descriptions.</li>\n<li><strong>Smart Career Tools:</strong> Built-in ATS resume optimization, AI mock interviews, and automated job matching.</li>\n</ul>",
            ],
            'contact' => [
                'slug' => 'contact',
                'title' => 'Get in Touch with {site_name}',
                'subtitle' => 'Have a question, feedback, or partnership proposal? Reach out using our helpdesk form below or email {support_email}.',
                'version_label' => 'Support Helpdesk',
                'content' => "<h3>Helpdesk &amp; Employer Support</h3>\n<p>Our dedicated team reviews all candidate and employer inquiries submitted via {site_name}. For urgent privacy or compliance matters, write directly to <a href=\"mailto:{support_email}\">{support_email}</a>.</p>",
            ],
            'privacy-policy' => [
                'slug' => 'privacy-policy',
                'title' => 'Privacy Policy',
                'subtitle' => 'How {site_name} collects, safeguards, and processes your personal information.',
                'version_label' => 'Version 2.4 • Active Policy ({year})',
                'content' => "<h2>1. Information We Collect</h2>\n<p>{site_name} collects registration details, resume/profile information, and security telemetry strictly needed to deliver recruitment services.</p>\n<h2>2. How We Use Your Data</h2>\n<p>Your information powers job matching, employer communication, security verification, and account notifications.</p>\n<h2>3. Your Rights &amp; Data Deletion</h2>\n<p>You may request account updates or deletion at any time through your account settings or by emailing <a href=\"mailto:{support_email}\">{support_email}</a>.</p>",
            ],
            'terms-of-service' => [
                'slug' => 'terms-of-service',
                'title' => 'Terms of Service',
                'subtitle' => 'Rules and terms governing access to {site_name}.',
                'version_label' => 'Version 3.1 • Active Terms ({year})',
                'content' => "<h2>1. Acceptance of Terms</h2>\n<p>By using {site_name}, you agree to follow platform guidelines, provide truthful profile/company information, and comply with applicable laws.</p>\n<h2>2. Billing &amp; Subscriptions</h2>\n<p>Paid subscriptions and promotions are governed by posted plan limits and refund policies. Questions? Contact <a href=\"mailto:{support_email}\">{support_email}</a>.</p>",
            ],
            'cookie-policy' => [
                'slug' => 'cookie-policy',
                'title' => 'Cookie Policy',
                'subtitle' => 'How essential security cookies and optional analytics preferences work on {site_name}.',
                'version_label' => 'Active Policy',
                'content' => "<h2>1. Essential Cookies</h2>\n<p>Strictly required for login sessions (<code>HttpOnly</code>), CSRF security tokens, and theme preferences.</p>\n<h2>2. Optional Analytics Cookies</h2>\n<p>Analytics scripts load only after explicit consent via the cookie banner. Privacy contact: <a href=\"mailto:{support_email}\">{support_email}</a>.</p>",
            ],
            'how-it-works' => [
                'slug' => 'how-it-works',
                'title' => 'How {site_name} Works',
                'subtitle' => 'Step-by-step guide for candidates and employers on ' . $siteName . '.',
                'version_label' => 'Platform Guide',
                'content' => "<h2>For Job Seekers</h2>\n<p>Create your {site_name} profile, score/tailor your resume with ATS tools, and apply cleanly in one click.</p>\n<h2>For Employers</h2>\n<p>Verify your company, post jobs, invite hiring teammates, and schedule interviews with calendar invites.</p>",
            ],
        ];
    }

    /**
     * Extract, normalize, and sanitize CMS page POST payload shared between create and update flows.
     */
    private function extractValidatedPagePayload(?int $excludeId = null): ?array {
        $title = trim(strip_tags((string)$this->input('title', '')));
        $rawSlug = trim((string)$this->input('slug', ''));
        $slug = preg_replace('/[^a-z0-9\-]/', '', strtolower(preg_replace('/[^a-z0-9\-]+/i', '-', $rawSlug ?: $title)));
        $slug = trim((string)$slug, '-');

        if ($title === '' || $slug === '') {
            $this->flash('error', 'Both Page Title and Slug are required.');
            $this->back();
            return null;
        }

        if (\App\Services\CmsPublicService::pageSlugExists($slug, $excludeId)) {
            if ($excludeId !== null) {
                $this->flash('error', "Another page already uses slug '{$slug}'.");
                $this->back();
            } else {
                $this->flash('error', "A page with slug '{$slug}' already exists. Please edit it instead.");
                $this->redirect(url('/admin/cms/pages'));
            }
            return null;
        }

        $cols = \App\Services\CmsPublicService::getPagesColumns();
        return [
            'title'          => $title,
            'slug'           => $slug,
            'subtitle'       => trim(strip_tags((string)$this->input('subtitle', ''))) ?: null,
            'version_label'  => trim(strip_tags((string)$this->input('version_label', ''))) ?: null,
            'content'        => $this->sanitizeRichTextHtml((string)$this->input('content', '', true)),
            'meta_title'     => trim(strip_tags((string)$this->input('meta_title', ''))) ?: null,
            'meta_desc'      => trim(strip_tags((string)$this->input('meta_description', ''))) ?: null,
            'status'         => strtolower(trim((string)$this->input('status', 'published'))) === 'draft' ? 'draft' : 'published',
            'has_extra_cols' => in_array('subtitle', $cols, true) && in_array('version_label', $cols, true),
        ];
    }

    public function pagesList(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $pages = \App\Services\CmsPublicService::listAdminCmsPages();
        $this->view('admin.cms.pages_index', [
            'pageTitle' => 'Pages & Legal CMS',
            'pages'     => $pages,
        ], 'dashboard');
    }

    public function createPageView(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $presetKey = strtolower(trim((string)($this->input('preset') ?? '')));
        $presets = $this->getBuiltInPagePresets();
        $this->view('admin.cms.pages_create', [
            'pageTitle' => 'Create / Customize Page',
            'cmsPage'   => null,
            'preset'    => $presets[$presetKey] ?? [],
        ], 'dashboard');
    }

    public function addPage(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $payload = $this->extractValidatedPagePayload();
        if (!$payload) return;

        \App\Services\CmsPublicService::persistCmsPageRecord($payload, null, Session::userId());

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCmsPageMutated($payload['slug']);
        }
        $this->flash('success', "Page '{$payload['title']}' saved cleanly!");
        $this->redirect(url('/admin/cms/pages'));
    }

    private function findCmsPageOrRedirect(int $id): ?array {
        $cmsPage = \App\Services\CmsPublicService::findCmsPageById($id);
        if (!$cmsPage) {
            $this->flash('error', 'CMS page not found.');
            $this->redirect(url('/admin/cms/pages'));
            return null;
        }
        return $cmsPage;
    }

    public function editPageView(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $cmsPage = $this->findCmsPageOrRedirect((int)$id);
        if (!$cmsPage) return;
        $this->view('admin.cms.pages_create', [
            'pageTitle' => 'Edit CMS Page',
            'cmsPage'   => $cmsPage,
            'preset'    => [],
        ], 'dashboard');
    }

    public function updatePage(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $existing = $this->findCmsPageOrRedirect((int)$id);
        if (!$existing) return;
        if (!$this->assertOptimisticLock(getDB(), 'pages', (int)$id, '/admin/cms/pages/edit/' . $id, 'CMS page', false)) return;

        $payload = $this->extractValidatedPagePayload((int)$id);
        if (!$payload) return;

        \App\Services\CmsPublicService::persistCmsPageRecord($payload, (int)$id, Session::userId());

        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCmsPageMutated((string)$existing['slug']);
            CacheInvalidator::onCmsPageMutated($payload['slug']);
        }
        $this->flash('success', "Page '{$payload['title']}' updated!");
        $this->redirect(url('/admin/cms/pages'));
    }

    public function togglePageStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $res = \App\Services\CmsPublicService::toggleCmsPageStatus((int)$id);
        if ($res) {
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onCmsPageMutated($res['slug']);
            }
            $this->flash('success', 'Page status changed to ' . ucfirst($res['status']) . '.');
        }
        $this->redirect(url('/admin/cms/pages'));
    }

    public function deletePage(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $slug = \App\Services\CmsPublicService::deleteCmsPageById((int)$id);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onCmsPageMutated($slug);
        }
        $this->flash('success', 'CMS page deleted.');
        $this->redirect(url('/admin/cms/pages'));
    }

}
