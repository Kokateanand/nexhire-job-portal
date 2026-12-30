<?php
/**
 * Trait AdminCategoryScraperTrait
 * Job categories CRUD and automated job scraper source execution.
 */
trait AdminCategoryScraperTrait {

    public function categories(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'jobs'])) return;
        $categories = (new Category())->getActive();
        $this->view('admin.categories', ['pageTitle' => 'Categories', 'categories' => $categories], 'dashboard');
    }

    private function validateCategoryPayload(?int $excludeId = null): ?array {
        $name = trim(strip_tags((string) $this->input('name')));
        if ($name === '' || mb_strlen($name) > 100) {
            $this->flash('error', 'Category name is required and must be 100 characters or fewer.');
            $this->redirect(url('/admin/categories'));
            return null;
        }

        $slug = slugify($name);
        if ($slug === '' || ($slug === 'n-a' && !preg_match('/[a-z0-9]/i', $name))) {
            $this->flash('error', 'Category name must contain at least one letter or number.');
            $this->redirect(url('/admin/categories'));
            return null;
        }

        if ((new Category())->existsDuplicate($slug, $name, $excludeId)) {
            $this->flash('error', 'A category with this name or slug already exists.');
            $this->redirect(url('/admin/categories'));
            return null;
        }

        $icon = trim(strip_tags((string) $this->input('icon', 'fa-briefcase'))) ?: 'fa-briefcase';
        return [
            'name' => $name,
            'slug' => $slug,
            'icon' => mb_substr($icon, 0, 50),
            'sort_order' => (int) $this->input('sort_order', 0),
        ];
    }

    private function invalidateCategoryCaches(): void {
        if (class_exists('Cache')) {
            Cache::forget('active_categories_with_counts');
            Cache::forget('active_categories_api_list');
            Cache::forget('active_categories_all');
            Cache::forget('api:categories:all');
            Cache::forget('homepage_categories');
            if (method_exists('Cache', 'forgetTag')) {
                Cache::forgetTag('categories');
            }
            if (method_exists('Cache', 'forgetByTag')) {
                Cache::forgetByTag('categories');
            }
        }
        if (class_exists('PageCache') && method_exists('PageCache', 'clear')) {
            PageCache::clear();
        }
    }

    public function storeCategory(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'jobs'])) return;
        if (!$this->validateCsrf()) return;
        $data = $this->validateCategoryPayload();
        if ($data === null) return;
        try {
            (new Category())->create($data);
        } catch (\PDOException $e) {
            $this->flash('error', 'Unable to create category: duplicate or invalid data.');
            $this->redirect(url('/admin/categories'));
            return;
        }
        $this->invalidateCategoryCaches();
        $this->flash('success', 'Category created!'); $this->redirect(url('/admin/categories'));
    }

    public function updateCategory(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'jobs'])) return;
        if (!$this->validateCsrf()) return;
        $catId = (int) $id;
        $catModel = new Category();
        if ($catId <= 0 || !$catModel->findById($catId)) {
            $this->flash('error', 'Category not found.');
            $this->redirect(url('/admin/categories'));
            return;
        }
        $data = $this->validateCategoryPayload($catId);
        if ($data === null) return;
        try {
            $catModel->update($catId, $data);
        } catch (\PDOException $e) {
            $this->flash('error', 'Unable to update category: duplicate or invalid data.');
            $this->redirect(url('/admin/categories'));
            return;
        }
        $this->invalidateCategoryCaches();
        $this->flash('success', 'Category updated!'); $this->redirect(url('/admin/categories'));
    }

    public function deleteCategory(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'jobs'])) return;
        if (!$this->validateCsrf()) return;
        $catId = (int) $id;
        $catModel = new Category();
        if ($catId <= 0 || !$catModel->findById($catId)) {
            $this->flash('error', 'Category not found.');
            $this->redirect(url('/admin/categories'));
            return;
        }
        $catModel->delete($catId);
        $this->invalidateCategoryCaches();
        $this->flash('success', 'Category deleted.'); $this->redirect(url('/admin/categories'));
    }

    public function scrapers(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        $scrapers = JobIngestionService::listCareerPortals();
        $this->view('admin.scrapers', ['pageTitle' => 'Job Scrapers', 'scrapers' => $scrapers], 'dashboard');
    }

    /**
     * Validate a scraper source entry; returns error message or null when valid.
     */
    private function validateScraperSource(string $companyName, string $portalUrl, string $parserType): ?string {
        if ($companyName === '' || mb_strlen($companyName) > 150) {
            return 'Company name is required and must be 150 characters or fewer.';
        }
        if ($portalUrl === '' || mb_strlen($portalUrl) > 500) {
            return 'Portal URL or board slug is required and must be 500 characters or fewer.';
        }
        $allowedEngines = ['lever', 'greenhouse', 'rss', 'generic_html'];
        if (!in_array($parserType, $allowedEngines, true)) {
            return 'Unsupported scraper parser engine selected.';
        }
        if (in_array($parserType, ['rss', 'generic_html'], true)) {
            $scheme = strtolower((string) parse_url($portalUrl, PHP_URL_SCHEME));
            if (!filter_var($portalUrl, FILTER_VALIDATE_URL) || !in_array($scheme, ['http', 'https'], true)) {
                return 'RSS and HTML scrapers require a valid http:// or https:// URL.';
            }
            if (function_exists('isSafeRemoteUrl') && !isSafeRemoteUrl($portalUrl)) {
                return 'Scraper URL points to a disallowed or internal network address.';
            }
        }
        return null;
    }

    public function addScraper(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        if (!$this->validateCsrf()) return;
        $companyName = trim(strip_tags((string) $this->input('company_name')));
        $portalUrl = trim((string) $this->input('portal_url'));
        $parserType = strtolower(trim((string) $this->input('parser_type')));

        if ($err = $this->validateScraperSource($companyName, $portalUrl, $parserType)) {
            $this->flash('error', $err);
            $this->redirect(url('/admin/scrapers'));
            return;
        }

        JobIngestionService::addCareerPortal($companyName, $portalUrl, $parserType);
        $this->flash('success', 'Scraper source added!');
        $this->redirect(url('/admin/scrapers'));
    }

    public function bulkImportScrapers(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        if (!$this->validateCsrf()) return;
        
        $input = $this->input('bulk_data', '');
        $defaultType = $this->input('default_parser_type', 'rss');
        
        // Handle CSV File upload
        if (isset($_FILES['bulk_file']) && (int)$_FILES['bulk_file']['error'] === UPLOAD_ERR_OK) {
            $validatedTmp = $this->validateUploadedCsvFile('bulk_file', '/admin/scrapers', 'scraper feed import');
            if ($validatedTmp === null) {
                return;
            }
            $fileContent = file_get_contents($validatedTmp);
            if ($fileContent !== false) {
                if (!empty($input)) {
                    $input = trim($input) . "\n" . trim($fileContent);
                } else {
                    $input = trim($fileContent);
                }
            }
        }
        
        $lines = explode("\n", $input);
        $rows = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Skip header line if present
            if (str_contains(strtolower($line), 'company name') || str_contains(strtolower($line), 'portal url') || str_contains(strtolower($line), 'parser engine')) {
                continue;
            }
            
            $parts = str_getcsv($line);
            $name = "";
            $url = "";
            $type = $defaultType;
            
            if (count($parts) >= 2) {
                $name = trim($parts[0]);
                $url = trim($parts[1]);
                if (isset($parts[2]) && in_array(trim($parts[2]), ['lever', 'greenhouse', 'rss', 'generic_html'])) {
                    $type = trim($parts[2]);
                }
            } else {
                $url = trim($parts[0]);
                if (filter_var($url, FILTER_VALIDATE_URL)) {
                    $host = parse_url($url, PHP_URL_HOST);
                    $name = str_replace('www.', '', $host);
                    $name = explode('.', $name)[0];
                    $name = ucfirst($name);
                } else {
                    $name = ucfirst($url);
                }
            }
            
            $name = trim(strip_tags($name));
            $type = strtolower(trim($type));
            if ($this->validateScraperSource($name, $url, $type) !== null) {
                continue;
            }
            $rows[] = [$name, $url, $type];
        }

        if (empty($rows)) {
            $this->flash('error', 'No valid scraper entries found to import.');
            $this->redirect(url('/admin/scrapers'));
            return;
        }

        try {
            $added = JobIngestionService::bulkAddCareerPortals($rows);
            $this->flash('success', "Successfully imported {$added} scraper sources!");
        } catch (Exception $e) {
            $this->flash('error', "Import failed: " . $e->getMessage());
        }
        
        $this->redirect(url('/admin/scrapers'));
    }

    public function downloadScraperTemplate(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=scrapers_bulk_template.csv');
        
        $output = fopen('php://output', 'w');
        
        // Output CSV headers
        fputcsv($output, ['Company Name', 'Portal URL or Board Slug', 'Parser Engine']);
        
        // Output some sample rows
        fputcsv($output, ['Google', 'google', 'lever']);
        fputcsv($output, ['Greenhouse Board', 'greenhouseboard', 'greenhouse']);
        fputcsv($output, ['WeWorkRemotely', 'https://weworkremotely.com/categories/remote-programming-jobs.rss', 'rss']);
        fputcsv($output, ['Generic Portal', 'https://example.com/careers', 'generic_html']);
        
        fclose($output);
        exit();
    }

    public function deleteScraper(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        if (!$this->validateCsrf()) return;
        JobIngestionService::deleteCareerPortal((int) $id);
        $this->flash('success', 'Scraper source deleted.');
        $this->redirect(url('/admin/scrapers'));
    }

    public function runScrapers(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        if (!$this->validateCsrf()) {
            return;
        }
        $results = JobScraper::runAll();
        $this->flash('success', "Scraper job completed! Added {$results['total_added']} jobs across {$results['total_processed']} sources.");
        $this->redirect(url('/admin/scrapers'));
    }

    public function apiCheckScrapersRun(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['scrapers'])) return;
        $lastScraped = JobIngestionService::getLastScrapedTimestamp();
        
        $trigger = false;
        if (empty($lastScraped)) {
            $trigger = true;
        } else {
            $lastTime = strtotime((string)$lastScraped);
            $elapsed = time() - $lastTime;
            if ($elapsed > 300) { // 5 minutes
                $trigger = true;
            }
        }
        
        $this->json([
            'trigger' => $trigger,
            'last_scraped' => $lastScraped
        ]);
    }

    public function apiRunScrapers(): void {
        // Allow execution via CLI mode, securely configured API token parameter, or authenticated Admin session
        $token = $this->input('token');
        $validToken = defined('SCRAPER_CRON_TOKEN') ? trim((string)SCRAPER_CRON_TOKEN) : '';
        
        $blockedPlaceholders = ['nexhire_cron_token', 'nexhire_scraper_secret_token', 'generate_random_64_char_secure_token_for_cron'];
        $isTokenAuth = $validToken !== ''
            && strlen($validToken) >= 32
            && !in_array(strtolower($validToken), $blockedPlaceholders, true)
            && !str_starts_with(strtolower($validToken), 'change_this_to_')
            && hash_equals($validToken, (string)$token);
        
        if (!defined('CLI_MODE') && !$isTokenAuth) {
            $this->requireRole(ROLE_ADMIN);
            if (!Session::isLoggedIn() || !Session::isRole(ROLE_ADMIN)) {
                return;
            }
        }
        if (!defined('CLI_MODE') && !$this->isPost()) {
            $this->json(['success' => false, 'code' => 405, 'error' => 'Method Not Allowed. Use POST to trigger scrapers.'], 405);
            return;
        }
        if (!defined('CLI_MODE') && !$isTokenAuth && !$this->validateCsrf()) {
            return;
        }
        try {
            $results = JobScraper::runAll();
            $this->json($results);
        } catch (Throwable $e) {
            $this->json([
                'success' => false,
                'total_processed' => 0,
                'total_added' => 0,
                'details' => [],
                'error' => $e->getMessage()
            ], 500);
        }
    }

}
