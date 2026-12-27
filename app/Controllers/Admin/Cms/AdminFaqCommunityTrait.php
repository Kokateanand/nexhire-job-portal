<?php
/**
 * Trait AdminFaqCommunityTrait
 * FAQs, communities, message monitor, sitemaps, and navigation menus.
 */
trait AdminFaqCommunityTrait {

    public function faqsList(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $db = getDB();

        $page = max(1, (int)($this->input('page') ?? 1));
        $perPage = max(10, min(100, (int)($this->input('per_page') ?? 25)));
        $offset = ($page - 1) * $perPage;

        $totalFaqs = (int) $db->query("SELECT COUNT(*) FROM faqs")->fetchColumn();
        $totalPages = max(1, (int) ceil($totalFaqs / $perPage));

        $stmt = $db->prepare("
            SELECT f.*, fc.name as category_name 
            FROM faqs f 
            LEFT JOIN faq_categories fc ON f.category_id = fc.id 
            ORDER BY f.sort_order ASC, f.id DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $faqs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $categories = $db->query("SELECT id, name, slug FROM faq_categories ORDER BY name ASC")->fetchAll();
        $this->view('admin.cms.faqs_index', [
            'pageTitle'    => 'Manage FAQs',
            'faqs'         => $faqs,
            'categories'   => $categories,
            'currentPage'  => $page,
            'totalPages'   => $totalPages,
            'totalRecords' => $totalFaqs,
            'perPage'      => $perPage,
            'queryParams'  => ['per_page' => $perPage]
        ], 'dashboard');
    }

    public function createFaqView(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $categories = getDB()->query("SELECT id, name, slug FROM faq_categories ORDER BY name ASC")->fetchAll();
        $this->view('admin.cms.faqs_create', [
            'pageTitle' => 'Add New FAQ',
            'categories' => $categories
        ], 'dashboard');
    }

    /**
     * Validate FAQ question, rich-text answer, category, and sort order inputs.
     *
     * @return array{question: string, answer: string, category_id: ?int, sort_order: int}|null
     */
    private function extractValidatedFaqInput(string $errorRedirect): ?array {
        $question = trim(strip_tags((string)$this->input('question', '')));
        if ($question === '') {
            $this->flash('error', 'FAQ question cannot be empty.');
            $this->redirect(url($errorRedirect));
            return null;
        }

        $answer = $this->sanitizeRichTextHtml((string)$this->input('answer', '', true));
        if (trim(strip_tags($answer)) === '') {
            $this->flash('error', 'FAQ answer cannot be empty.');
            $this->redirect(url($errorRedirect));
            return null;
        }

        return [
            'question'    => $question,
            'answer'      => $answer,
            'category_id' => (int) $this->input('category_id') ?: null,
            'sort_order'  => (int) $this->input('sort_order', 0),
        ];
    }

    private function invalidateFaqCaches(): void {
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onFaqMutated();
        } elseif (class_exists('Cache')) {
            Cache::forget('homepage_faqs');
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_faqs_cache']);
        }
    }

    public function addFaq(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $faqInput = $this->extractValidatedFaqInput('/admin/cms/faqs/create');
        if ($faqInput === null) return;

        $db = getDB();
        $dupStmt = $db->prepare("SELECT id FROM faqs WHERE question = :q LIMIT 1");
        $dupStmt->execute(['q' => $faqInput['question']]);
        if ($dupStmt->fetch()) {
            $this->flash('error', 'A FAQ with this question already exists.');
            $this->redirect(url('/admin/cms/faqs/create'));
            return;
        }

        $db->prepare("INSERT INTO faqs (question, answer, sort_order, category_id, is_active) VALUES (:q, :a, :sort, :category_id, 1)")
           ->execute([
               'q'           => $faqInput['question'],
               'a'           => $faqInput['answer'],
               'sort'        => $faqInput['sort_order'],
               'category_id' => $faqInput['category_id'],
           ]);

        $this->invalidateFaqCaches();
        $this->flash('success', 'FAQ question added successfully!');
        $this->redirect(url('/admin/cms/faqs'));
    }

    public function updateFaq(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $faqInput = $this->extractValidatedFaqInput('/admin/cms/faqs');
        if ($faqInput === null) return;

        $isActive = ((int)$this->input('is_active', 1)) === 1 ? 1 : 0;

        $db = getDB();
        $existStmt = $db->prepare("SELECT id FROM faqs WHERE id = :id LIMIT 1");
        $existStmt->execute(['id' => (int)$id]);
        if (!$existStmt->fetch()) {
            $this->flash('error', 'FAQ not found.');
            $this->redirect(url('/admin/cms/faqs'));
            return;
        }
        $dupStmt = $db->prepare("SELECT id FROM faqs WHERE question = :q AND id != :id LIMIT 1");
        $dupStmt->execute(['q' => $faqInput['question'], 'id' => (int)$id]);
        if ($dupStmt->fetch()) {
            $this->flash('error', 'A FAQ with this question already exists.');
            $this->redirect(url('/admin/cms/faqs'));
            return;
        }

        $db->prepare("UPDATE faqs SET question = :q, answer = :a, sort_order = :s, category_id = :category_id, is_active = :is_active WHERE id = :id")
           ->execute([
               'q'           => $faqInput['question'],
               'a'           => $faqInput['answer'],
               's'           => $faqInput['sort_order'],
               'category_id' => $faqInput['category_id'],
               'is_active'   => $isActive,
               'id'          => (int)$id,
           ]);

        $this->invalidateFaqCaches();
        $this->flash('success', 'FAQ updated successfully!');
        $this->redirect(url('/admin/cms/faqs'));
    }

    public function deleteFaq(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM faqs WHERE id = :id")->execute(['id' => (int)$id]);
        $this->invalidateFaqCaches();
        $this->flash('success', 'FAQ deleted successfully.');
        $this->redirect(url('/admin/cms/faqs'));
    }

    public function faqCategories(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $db = getDB();
        $categories = $db->query("
            SELECT fc.*, (SELECT COUNT(*) FROM faqs WHERE category_id = fc.id) as faq_count 
            FROM faq_categories fc 
            ORDER BY fc.name ASC
        ")->fetchAll();
        $this->view('admin.cms.faqs_categories', [
            'pageTitle' => 'FAQ Categories Manager',
            'categories' => $categories
        ], 'dashboard');
    }

    public function addFaqCategory(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $name = trim($this->input('name', ''));
        if (empty($name)) {
            $this->flash('error', 'Category name is required.');
            $this->redirect(url('/admin/cms/faqs/categories'));
            return;
        }
        $slug = slugify($name);
        try {
            getDB()->prepare("INSERT INTO faq_categories (name, slug) VALUES (:name, :slug)")
               ->execute(['name' => $name, 'slug' => $slug]);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onFaqMutated();
            }
            $this->flash('success', 'FAQ category added successfully!');
        } catch (PDOException $e) {
            $this->flash('error', 'FAQ Category already exists or database error occurred.');
        }
        $this->redirect(url('/admin/cms/faqs/categories'));
    }

    public function deleteFaqCategory(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM faq_categories WHERE id = :id")->execute(['id' => (int)$id]);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onFaqMutated();
        }
        $this->flash('success', 'FAQ category deleted successfully.');
        $this->redirect(url('/admin/cms/faqs/categories'));
    }

    public function messagesMonitor(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['contacts', 'fraud'])) return;
        $conversations = getDB()->query("
            SELECT cv.*, cv.last_message_at as updated_at,
                   u1.full_name as user1_name, u1.email as user1_email,
                   u2.full_name as user2_name, u2.email as user2_email,
                   (SELECT COUNT(*) FROM messages WHERE conversation_id = cv.id) as message_count,
                   (SELECT body FROM messages WHERE conversation_id = cv.id ORDER BY created_at DESC LIMIT 1) as last_message
            FROM conversations cv
            JOIN users u1 ON cv.seeker_id = u1.id
            JOIN users u2 ON cv.recruiter_id = u2.id
            ORDER BY cv.last_message_at DESC
            LIMIT 100
        ")->fetchAll();
        $this->view('admin.messages-monitor', ['pageTitle' => 'Messages Monitor', 'conversations' => $conversations], 'dashboard');
    }

    public function communitiesAdmin(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $communities = getDB()->query("SELECT c.*, (SELECT COUNT(*) FROM community_members WHERE community_id = c.id) as real_members, (SELECT COUNT(*) FROM community_posts WHERE community_id = c.id) as real_posts FROM communities c ORDER BY c.created_at DESC")->fetchAll();
        $this->view('admin.communities', ['pageTitle' => 'Communities Management', 'communities' => $communities], 'dashboard');
    }

    /**
     * Validate community name and category inputs.
     *
     * @return array{name: string, category: string}|null
     */
    private function extractValidatedCommunityInput(): ?array {
        $name = trim(strip_tags((string)$this->input('name', '')));
        if ($name === '') {
            $this->flash('error', 'Community name is required.');
            $this->redirect(url('/admin/communities'));
            return null;
        }
        $rawCat = strtolower(trim((string)$this->input('category', 'general')));
        $category = in_array($rawCat, ['industry', 'skill', 'career', 'general'], true) ? $rawCat : 'general';
        return ['name' => $name, 'category' => $category];
    }

    /**
     * Process optional uploaded community_image file and replace previous image when succeeded.
     */
    private function handleCommunityImageUpload(?string $currentImagePath, ?string $oldStoredPath = null): ?string {
        if (!isset($_FILES['community_image']) || $_FILES['community_image']['error'] !== UPLOAD_ERR_OK) {
            return $currentImagePath;
        }
        $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/svg+xml', 'image/gif'];
        $maxImg = function_exists('getMaxImageBytes') ? getMaxImageBytes() : (2 * 1024 * 1024);
        $uploadResult = uploadFile($_FILES['community_image'], 'communities', $allowedMimes, $maxImg);
        if ($uploadResult['success']) {
            if (!empty($oldStoredPath) && $currentImagePath !== null) {
                deleteFile($oldStoredPath);
            }
            return $uploadResult['path'];
        }
        $this->flash('error', 'Image Upload Error: ' . htmlspecialchars($uploadResult['error']));
        return $currentImagePath;
    }

    private function invalidateCommunityCaches(): void {
        if (class_exists('Cache')) {
            Cache::forget('public_sitemap_xml_data');
            Cache::forgetByPrefix('public_sitemap_');
        }
        if (class_exists('PageCache', false) || file_exists(APP_PATH . '/Core/PageCache.php')) {
            require_once APP_PATH . '/Core/PageCache.php';
            PageCache::purgeAll();
        }
    }

    public function addCommunity(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $commInput = $this->extractValidatedCommunityInput();
        if ($commInput === null) return;

        $db = getDB();
        $slug = slugify($commInput['name']) ?: ('community-' . time());
        $dupStmt = $db->prepare("SELECT id FROM communities WHERE slug = :slug LIMIT 1");
        $dupStmt->execute(['slug' => $slug]);
        if ($dupStmt->fetch()) {
            $this->flash('error', 'A community with this name or slug already exists.');
            $this->redirect(url('/admin/communities'));
            return;
        }

        $imagePath = $this->handleCommunityImageUpload(null);
        $params = $this->buildCommunityPayload($commInput, $imagePath);
        $params['slug'] = $slug;
        $params['uid'] = Session::userId();

        try {
            $db->prepare("INSERT INTO communities (name, slug, description, icon, cover_color, category, image_path, created_by) VALUES (:name, :slug, :desc, :icon, :color, :cat, :image, :uid)")
               ->execute($params);
            $this->invalidateCommunityCaches();
            $this->flash('success', 'Community created successfully!');
        } catch (PDOException $e) {
            $this->flash('error', 'A community with this name or slug already exists.');
        }
        $this->redirect(url('/admin/communities'));
    }

    private function buildCommunityPayload(array $commInput, ?string $imagePath): array {
        return [
            'name'  => $commInput['name'],
            'slug'  => slugify($commInput['name']),
            'desc'  => $this->input('description', ''),
            'icon'  => $this->input('icon', 'fa-users'),
            'color' => $this->input('cover_color', '#6c63ff'),
            'cat'   => $commInput['category'],
            'image' => $imagePath,
        ];
    }

    public function toggleCommunity(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $c = $db->prepare("SELECT is_active FROM communities WHERE id = :id LIMIT 1"); $c->execute(['id' => (int)$id]); $row = $c->fetch();
        if ($row) {
            $db->prepare("UPDATE communities SET is_active = :val WHERE id = :id")->execute(['val' => $row['is_active'] ? 0 : 1, 'id' => (int)$id]);
            $this->invalidateCommunityCaches();
        }
        $this->flash('success', 'Community status toggled.'); $this->redirect(url('/admin/communities'));
    }

    public function updateCommunity(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT image_path FROM communities WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $row = $stmt->fetch();
        if (!$row) {
            $this->flash('error', 'Community not found.');
            $this->redirect(url('/admin/communities'));
            return;
        }

        $commInput = $this->extractValidatedCommunityInput();
        if ($commInput === null) return;

        $slug = slugify($commInput['name']) ?: ('community-' . (int)$id);
        $dupStmt = $db->prepare("SELECT id FROM communities WHERE slug = :slug AND id != :id LIMIT 1");
        $dupStmt->execute(['slug' => $slug, 'id' => (int)$id]);
        if ($dupStmt->fetch()) {
            $this->flash('error', 'Another community already uses this name or slug.');
            $this->redirect(url('/admin/communities'));
            return;
        }

        $imagePath = $row['image_path'];

        // Handle explicit image removal
        if ($this->input('remove_image') === '1') {
            if (!empty($row['image_path'])) {
                deleteFile($row['image_path']);
            }
            $imagePath = null;
        }

        // Handle new image upload
        $imagePath = $this->handleCommunityImageUpload($imagePath, $row['image_path'] ?? null);

        $params = $this->buildCommunityPayload($commInput, $imagePath);
        $params['slug'] = $slug;
        $params['id'] = (int)$id;
        try {
            $db->prepare("UPDATE communities SET name = :name, slug = :slug, description = :desc, icon = :icon, cover_color = :color, category = :cat, image_path = :image WHERE id = :id")
               ->execute($params);
            $this->invalidateCommunityCaches();
            $this->flash('success', 'Community updated successfully!');
        } catch (PDOException $e) {
            $this->flash('error', 'Failed to update community: duplicate name or slug.');
        }
        $this->redirect(url('/admin/communities'));
    }

    public function deleteCommunity(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT image_path FROM communities WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $row = $stmt->fetch();
        if ($row && !empty($row['image_path'])) {
            deleteFile($row['image_path']);
        }
        $db->prepare("DELETE FROM communities WHERE id = :id")->execute(['id' => (int)$id]);
        $this->invalidateCommunityCaches();
        $this->flash('success', 'Community deleted.'); $this->redirect(url('/admin/communities'));
    }

    public function generateSitemap(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['seo', 'cms'])) return;
        if (!$this->isPost() || !$this->validateCsrf()) return;

        require_once APP_PATH . '/Core/SeoService.php';

        $requestedMode = trim((string)$this->input('sitemap_mode', ''));
        if (in_array($requestedMode, ['master', 'individual'], true)) {
            SeoService::setSitemapConfig($requestedMode, null);
        }

        $activeMode = SeoService::getSitemapMode();
        $urlCount = SeoService::regenerateSitemap($activeMode);
        $xmlPreview = SeoService::generateSitemap($activeMode);
        $ok = $xmlPreview !== '';
        $modeLabel = $activeMode === 'individual' ? 'Individual Module Sitemaps (Index)' : 'Master Unified Sitemap';
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        if ($ok) {
            logActivity('sitemap_generated', "XML Sitemap rebuilt ({$modeLabel}, {$urlCount} URLs)");
            $msg = "{$modeLabel} generated successfully! {$urlCount} unique active URLs indexed across enabled modules.";
            if ($isAjax) {
                $this->json([
                    'success' => true,
                    'mode'    => $activeMode,
                    'message' => $msg,
                    'count'   => $urlCount,
                    'url'     => url('/sitemap.xml')
                ]);
                return;
            }
            $this->flash('success', $msg);
        } else {
            if ($isAjax) {
                $this->json(['success' => false, 'error' => 'Failed to generate XML Sitemap. Please verify folder write permissions.'], 500);
                return;
            }
            $this->flash('error', 'Failed to generate XML Sitemap. Please verify folder write permissions.');
        }

        $this->back();
    }

    public function menus(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('cms') && !AdminScopeService::canAccessModule('settings')) {
            AdminScopeService::assertModuleAccess('cms');
            return;
        }
        $db = getDB();
        $stmt = $db->query("SELECT id, menu_group, label, link_path, icon_class, sort_order, is_active, visibility_scope FROM menus ORDER BY menu_group, sort_order ASC");
        $allMenus = $stmt->fetchAll();
        
        $grouped = [
            'public_header' => [],
            'public_footer_seekers' => [],
            'public_footer_employers' => [],
            'public_footer_company' => [],
            'public_tools' => [],
            'seeker_dashboard' => [],
            'recruiter_dashboard' => []
        ];
        
        foreach ($allMenus as $menu) {
            $grouped[$menu['menu_group']][] = $menu;
        }
        
        $this->view('admin.menus', [
            'pageTitle' => 'Navigation Menus Settings',
            'menus' => $grouped
        ], 'dashboard');
    }

    /**
     * Validate and sanitize a menu link path
     */
    private function validateMenuLink(string $linkPath): array {
        $clean = trim($linkPath);
        if ($clean === '') {
            return ['valid' => false, 'error' => 'Link path cannot be empty.'];
        }

        // Strictly reject dangerous schemes (case-insensitive, normalized, URL-decoded)
        $lower = strtolower($clean);
        $decoded = strtolower(urldecode($clean));
        if (str_starts_with($lower, 'javascript:') || str_starts_with($decoded, 'javascript:') ||
            str_starts_with($lower, 'vbscript:') || str_starts_with($decoded, 'vbscript:') ||
            str_starts_with($lower, 'data:') || str_starts_with($decoded, 'data:')) {
            return ['valid' => false, 'error' => 'JavaScript and data URLs are strictly forbidden.'];
        }

        // Protocol-relative URLs (//evil.com) forbidden
        if (str_starts_with($clean, '//')) {
            return ['valid' => false, 'error' => 'Protocol-relative URLs are not permitted.'];
        }

        // Reject newlines/CRLF injection
        if (preg_match('/[\r\n]/', $clean)) {
            return ['valid' => false, 'error' => 'Link path contains invalid control characters.'];
        }

        // Allow relative internal paths starting with / or #
        if (str_starts_with($clean, '/') || str_starts_with($clean, '#')) {
            if (preg_match('/[<>"\']/', $clean)) {
                return ['valid' => false, 'error' => 'Link path contains invalid characters.'];
            }
            return ['valid' => true, 'path' => $clean];
        }

        // Allow external URLs with http:// or https://
        if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
            if (!filter_var($clean, FILTER_VALIDATE_URL)) {
                return ['valid' => false, 'error' => 'External URL is malformed or invalid.'];
            }
            return ['valid' => true, 'path' => $clean];
        }

        return ['valid' => false, 'error' => 'Link path must start with /, #, http://, or https://.'];
    }

    /**
     * Authorize CMS/Settings menu access, validate CSRF, and return validated menu fields.
     *
     * @return array{group: string, label: string, link_path: string, icon_class: string, sort_order: int, is_active: int, visibility_scope: string}|null
     */
    private function extractValidatedMenuInput(bool $requireGroup = false): ?array {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('cms') && !AdminScopeService::canAccessModule('settings')) {
            AdminScopeService::assertModuleAccess('cms');
            return null;
        }
        if (!$this->validateCsrf()) return null;

        $group = trim((string)$this->input('menu_group', ''));
        $label = trim(strip_tags((string)$this->input('label', '')));
        $linkPath = trim((string)$this->input('link_path', ''));
        $iconClass = trim(strip_tags((string)$this->input('icon_class', '')));
        $sortOrder = (int)$this->input('sort_order', 0);
        $isActive = (int)$this->input('is_active', 1);
        $visOptions = function_exists('getMenuVisibilityOptions')
            ? array_keys(getMenuVisibilityOptions())
            : ['all', 'guest', 'authenticated', 'jobseeker', 'recruiter', 'recruiter_owner_admin', 'recruiter_hiring'];
        $visibilityScope = strtolower(trim((string)$this->input('visibility_scope', 'all')));
        if (!in_array($visibilityScope, $visOptions, true)) {
            $visibilityScope = 'all';
        }

        if (($requireGroup && $group === '') || $label === '' || $linkPath === '') {
            $this->flash('error', $requireGroup ? 'Group, Label, and Link Path are required.' : 'Label and Link Path are required.');
            $this->back();
            return null;
        }

        $linkVal = $this->validateMenuLink($linkPath);
        if (!$linkVal['valid']) {
            $this->flash('error', $linkVal['error']);
            $this->back();
            return null;
        }

        return [
            'group'            => $group,
            'label'            => $label,
            'link_path'        => $linkVal['path'],
            'icon_class'       => $iconClass,
            'sort_order'       => $sortOrder,
            'is_active'        => $isActive,
            'visibility_scope' => $visibilityScope,
        ];
    }

    private function flushMenuGroupCache(string $group): void {
        if (function_exists('clearMenuCache')) {
            clearMenuCache($group);
        } elseif (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['_menu_cache']);
        }
    }

    public function storeMenu(): void {
        $m = $this->extractValidatedMenuInput(true);
        if ($m === null) return;

        $db = getDB();
        // Prevent duplicate link_path in the same group
        $dup = $db->prepare("SELECT id FROM menus WHERE menu_group = :group AND link_path = :path LIMIT 1");
        $dup->execute(['group' => $m['group'], 'path' => $m['link_path']]);
        if ($dup->fetch()) {
            $this->flash('error', "A menu item with link path '{$m['link_path']}' already exists in '{$m['group']}'.");
            $this->back();
            return;
        }

        $stmt = $db->prepare("INSERT INTO menus (menu_group, label, link_path, icon_class, sort_order, is_active, visibility_scope) VALUES (:group, :label, :link_path, :icon_class, :sort_order, :is_active, :visibility_scope)");
        $stmt->execute([
            'group'            => $m['group'],
            'label'            => $m['label'],
            'link_path'        => $m['link_path'],
            'icon_class'       => $m['icon_class'],
            'sort_order'       => $m['sort_order'],
            'is_active'        => $m['is_active'],
            'visibility_scope' => $m['visibility_scope'],
        ]);

        $this->flushMenuGroupCache($m['group']);
        logActivity('menu_created', "Created menu item '{$m['label']}' in '{$m['group']}'");
        $this->flash('success', 'Menu item added successfully!');
        $this->redirect(url('/admin/menus?group=' . $m['group']));
    }

    public function updateMenu(string $id): void {
        $m = $this->extractValidatedMenuInput(false);
        if ($m === null) return;

        $db = getDB();
        $stmtExist = $db->prepare("SELECT id, menu_group FROM menus WHERE id = :id LIMIT 1");
        $stmtExist->execute(['id' => (int)$id]);
        $menu = $stmtExist->fetch();
        if (!$menu) {
            $this->flash('error', 'Menu item not found.');
            $this->back();
            return;
        }
        $group = $menu['menu_group'];

        // Prevent duplicate link_path in the same group excluding current item
        $dup = $db->prepare("SELECT id FROM menus WHERE menu_group = :group AND link_path = :path AND id != :id LIMIT 1");
        $dup->execute(['group' => $group, 'path' => $m['link_path'], 'id' => (int)$id]);
        if ($dup->fetch()) {
            $this->flash('error', "A menu item with link path '{$m['link_path']}' already exists in '{$group}'.");
            $this->back();
            return;
        }

        $stmt = $db->prepare("UPDATE menus SET label = :label, link_path = :link_path, icon_class = :icon_class, sort_order = :sort_order, is_active = :is_active, visibility_scope = :visibility_scope WHERE id = :id");
        $stmt->execute([
            'label'            => $m['label'],
            'link_path'        => $m['link_path'],
            'icon_class'       => $m['icon_class'],
            'sort_order'       => $m['sort_order'],
            'is_active'        => $m['is_active'],
            'visibility_scope' => $m['visibility_scope'],
            'id'               => (int)$id,
        ]);

        $this->flushMenuGroupCache($group);
        logActivity('menu_updated', "Updated menu item #{$id} ({$m['label']})");
        $this->flash('success', 'Menu item updated successfully!');
        $this->redirect(url('/admin/menus?group=' . $group));
    }

    public function deleteMenu(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $menuStmt = $db->prepare("SELECT label, menu_group FROM menus WHERE id = ?");
        $menuStmt->execute([(int)$id]);
        $menu = $menuStmt->fetch();
        if ($menu) {
            $db->prepare("DELETE FROM menus WHERE id = :id")->execute(['id' => (int)$id]);
            if (function_exists('clearMenuCache')) {
                clearMenuCache($menu['menu_group']);
            } elseif (session_status() === PHP_SESSION_ACTIVE) {
                unset($_SESSION['_menu_cache']);
            }
            logActivity('menu_deleted', "Deleted menu item #{$id} ({$menu['label']})");
            $this->flash('success', 'Menu item deleted successfully.');
            $this->redirect(url('/admin/menus?group=' . $menu['menu_group']));
        } else {
            $this->flash('error', 'Menu item not found.');
            $this->back();
        }
    }

    public function reorderMenus(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms', 'settings'])) return;
        if (!$this->validateCsrf()) return;
        
        $orders = $this->input('sort_orders');
        if (is_array($orders)) {
            $db = getDB();
            $db->beginTransaction();
            try {
                $stmt = $db->prepare("UPDATE menus SET sort_order = :sort WHERE id = :id");
                foreach ($orders as $id => $sort) {
                    $idInt = (int)$id;
                    if ($idInt > 0) {
                        $stmt->execute([
                            'sort' => (int)$sort,
                            'id' => $idInt
                        ]);
                    }
                }
                $db->commit();
                if (function_exists('clearMenuCache')) {
                    clearMenuCache();
                } elseif (session_status() === PHP_SESSION_ACTIVE) {
                    unset($_SESSION['_menu_cache']);
                }
                logActivity('menus_reordered', "Reordered navigation menus");
                $this->flash('success', 'Menu sequences updated successfully!');
            } catch (\Throwable $e) {
                $db->rollBack();
                $this->flash('error', 'Failed to update menu sequences.');
            }
        }
        $this->back();
    }

}
