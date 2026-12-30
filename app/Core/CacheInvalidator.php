<?php
/**
 * NexHire - Centralized Cache Invalidation Service
 * 
 * Coordinates multi-tiered cache invalidation (In-Memory, Redis, Filesystem, and LiteSpeed/CDN tags)
 * whenever database mutations (INSERT, UPDATE, DELETE) occur.
 */
class CacheInvalidator {
    
    /**
     * Invalidate job-related caches on creation, update, approval, or deletion
     */
    public static function onJobMutated(?int $jobId = null, ?string $slug = null): void {
        if (!class_exists('Cache')) {
            return;
        }

        // 1. Homepage & global job listings
        Cache::forget('homepage_stats_summary');
        Cache::forget('homepage_featured_jobs_6');
        Cache::forget('homepage_latest_jobs_8');
        Cache::forget('jobs_public_page_1');
        Cache::forget('jobs_active_count');
        Cache::forgetByPrefix('jobs_latest_');
        Cache::forgetByPrefix('jobs_featured_');
        Cache::forgetByPrefix('jobs_public_');
        Cache::forget('active_categories_with_counts');
        Cache::forget('active_categories_api_list');
        Cache::forget('active_categories_all');
        Cache::forget('api:categories:all');
        Cache::forget('active_ads_homepage');
        Cache::forget('active_ads_list');
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
        Cache::forget('salary_insights_default_50');
        Cache::forget('salary_insights_cat_averages');
        Cache::forget('internships_default_list');
        Cache::forget('govt_jobs_default_list');
        Cache::forget('admin_kpi_metrics');
        Cache::forget('admin_dashboard_metrics');
        Cache::forget('admin_job_status_stats');
        Cache::forget('admin_recent_activity');
        Cache::forgetByPrefix('rec_kpi_');
        
        // 2. Specific job detail & relations if provided
        if ($jobId !== null && $jobId > 0) {
            Cache::forget("job_detail_id_{$jobId}");
            Cache::forget("job_related_{$jobId}");
            Cache::forget("job_screening_{$jobId}");
            Cache::forgetByPrefix("ats_match_{$jobId}_");
        }
        
        if (!empty($slug)) {
            Cache::forget('job_detail_slug_' . md5($slug));
            Cache::forget("job_detail_slug_{$slug}");
        }

        // 3. Purge LiteSpeed cache tag if server supports it and headers not sent
        self::purgeLiteSpeedTags(['jobs', 'public_page']);
    }

    /**
     * Invalidate category-related caches
     */
    public static function onCategoryMutated(?int $categoryId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('active_categories_with_counts');
        Cache::forget('active_categories_api_list');
        Cache::forget('active_categories_all');
        Cache::forget('api:categories:all');
        Cache::forgetByPrefix('category_');
        self::purgeLiteSpeedTags(['categories', 'public_page']);
    }

    /**
     * Invalidate user and profile completeness caches
     */
    public static function onUserMutated(?int $userId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('homepage_stats_summary');
        Cache::forget('admin_user_aggregates');
        Cache::forget('admin_user_agg_counts');
        Cache::forget('admin_kpi_metrics');
        Cache::forget('admin_dashboard_metrics');
        Cache::forget('admin_growth_stats');
        Cache::forget('admin_demo_accounts_warning');
        Cache::forget('admin_recent_activity');

        if ($userId !== null && $userId > 0) {
            Cache::forget("candidate_completeness_{$userId}");
            Cache::forget("recruiter_completeness_{$userId}");
            Cache::forget("dash_comp_{$userId}");
            Cache::forget("notif_sync_fp_{$userId}");
            Cache::forget("rec_kpi_{$userId}");
            Cache::forget("seeker_kpi_{$userId}");
            Cache::forget("sync_user_check_{$userId}");
            Cache::forgetByPrefix("ats_match_"); // clear ATS scores involving this user
        }
        if (class_exists('Controller')) {
            Controller::clearCachedCurrentUser();
        }
        if (function_exists('clearUserSidebarCache')) {
            clearUserSidebarCache($userId);
        }
        if (class_exists('AdminScopeService', false)) {
            AdminScopeService::clearUserContextCache($userId);
        }
    }

    /**
     * Invalidate location reference caches
     */
    public static function onLocationMutated(?int $stateId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('all_states_dropdown');
        Cache::forget('location_states');
        if ($stateId !== null && $stateId > 0) {
            Cache::forget("districts_state_{$stateId}");
        }
        Cache::forgetByPrefix('districts_');
    }

    /**
     * Invalidate site settings
     */
    public static function onSettingsMutated(): void {
        if (function_exists('clearSettingsStaticCache')) {
            clearSettingsStaticCache();
        }
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('site_settings_all');
        Cache::forgetByPrefix('site_settings_');
        Cache::forgetByPrefix('menus_');
        Cache::forget('jobs_public_page_1');
        Cache::forget('portal_live_stats');
        Cache::forget('homepage_stats_summary');
        Cache::forget('homepage_faqs');
        Cache::forget('public_manifest_json');
        Cache::forget('public_robots_txt');
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
        Cache::forget('active_subscription_plans');
        if (function_exists('clearMenuCache')) {
            $GLOBALS['_nexhire_menu_mem_cache'] = [];
        }
        if (class_exists('PageCache', false) || file_exists(__DIR__ . '/PageCache.php')) {
            require_once __DIR__ . '/PageCache.php';
            PageCache::purgeAll();
        }
        self::purgeLiteSpeedTags(['public_page', 'settings']);
    }

    /**
     * Clear all public page and configuration caches cleanly.
     */
    public static function clearAllPublicCache(): void {
        self::onSettingsMutated();
        if (class_exists('PageCache', false) || file_exists(__DIR__ . '/PageCache.php')) {
            require_once __DIR__ . '/PageCache.php';
            PageCache::purgeAll();
        }
    }

    /**
     * Invalidate CMS custom/legal pages caches
     */
    public static function onCmsPageMutated(?string $slug = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forgetByPrefix('cms_page_');
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
        if ($slug) {
            Cache::forget('cms_page_' . strtolower(trim($slug)));
        }
        self::purgeLiteSpeedTags(['public_page']);
    }

    /**
     * Invalidate navigation menus
     */
    public static function onMenuMutated(?string $group = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        if ($group) {
            Cache::forget("menus_{$group}");
        } else {
            Cache::forgetByPrefix('menus_');
        }
        Cache::forget('disabled_menus_list');
        self::purgeLiteSpeedTags(['public_page']);
    }

    /**
     * Invalidate FAQs
     */
    public static function onFaqMutated(): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('homepage_faqs');
        self::purgeLiteSpeedTags(['public_page']);
    }

    /**
     * Invalidate company caches
     */
    public static function onCompanyMutated(?int $companyId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('active_company_industries');
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
        Cache::forget('admin_kpi_metrics');
        Cache::forgetByPrefix('rec_kpi_');
        if ($companyId !== null && $companyId > 0) {
            Cache::forget("company_detail_{$companyId}");
        }
        self::purgeLiteSpeedTags(['companies', 'public_page']);
    }

    /**
     * Invalidate application & KPI caches when an application is created, withdrawn, or transitioned
     */
    public static function onApplicationMutated(?int $seekerId = null, ?int $recruiterId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('admin_kpi_metrics');
        Cache::forget('admin_dashboard_metrics');
        Cache::forget('admin_total_applications_count');
        Cache::forget('admin_recent_activity');
        if ($seekerId !== null && $seekerId > 0) {
            Cache::forget("seeker_kpi_{$seekerId}");
            Cache::forget("notif_sync_fp_{$seekerId}");
        }
        if ($recruiterId !== null && $recruiterId > 0) {
            Cache::forget("rec_kpi_{$recruiterId}");
            Cache::forget("notif_sync_fp_{$recruiterId}");
        }
    }

    /**
     * Invalidate messaging sync fingerprint caches immediately
     */
    public static function onMessageMutated(int $userId, int $recipientId = 0): void {
        if (!class_exists('Cache')) {
            return;
        }
        if ($userId > 0) {
            Cache::forget("notif_sync_fp_{$userId}");
        }
        if ($recipientId > 0) {
            Cache::forget("notif_sync_fp_{$recipientId}");
        }
    }

    /**
     * Invalidate blog caches
     */
    public static function onBlogMutated(?int $blogId = null): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('public_sitemap_xml_data');
        Cache::forgetByPrefix('public_sitemap_');
        Cache::forget('homepage_latest_blogs');
        if ($blogId !== null && $blogId > 0) {
            Cache::forget("blog_detail_{$blogId}");
        }
        self::purgeLiteSpeedTags(['blogs', 'public_page']);
    }

    /**
     * Invalidate Ads / promotions
     */
    public static function onAdMutated(): void {
        if (!class_exists('Cache')) {
            return;
        }
        Cache::forget('active_ads_homepage');
        Cache::forget('active_ads_list');
        Cache::forgetByPrefix('active_ads_');
        self::purgeLiteSpeedTags(['public_page']);
    }

    /**
     * Generic table mutation dispatcher hooked into Model CRUD
     */
    public static function onTableMutated(string $table, ?int $id = null, string $action = 'update'): void {
        $table = strtolower(trim($table));
        match ($table) {
            'jobs' => self::onJobMutated($id),
            'companies', 'company_profiles' => self::onCompanyMutated($id),
            'blogs', 'blog_posts', 'posts' => self::onBlogMutated($id),
            'job_categories', 'categories' => self::onCategoryMutated($id),
            'users', 'user_profiles', 'candidate_profiles', 'recruiter_profiles', 'profiles' => self::onUserMutated($id),
            'states', 'districts', 'talukas', 'villages' => self::onLocationMutated($id),
            'site_settings', 'settings' => self::onSettingsMutated(),
            'menus', 'menu_items' => self::onMenuMutated(),
            'faqs' => self::onFaqMutated(),
            'ads', 'ad_campaigns' => self::onAdMutated(),
            default => null,
        };
    }

    /**
     * Send LiteSpeed cache purge header if supported and headers have not yet been sent
     */
    private static function purgeLiteSpeedTags(array $tags): void {
        if (empty($tags)) {
            return;
        }
        if (class_exists('PageCache', false) || file_exists(__DIR__ . '/PageCache.php')) {
            require_once __DIR__ . '/PageCache.php';
            PageCache::purgeAll();
        }
        if (headers_sent() || php_sapi_name() === 'cli') {
            return;
        }
        $tagList = implode(',', $tags);
        header("X-LiteSpeed-Purge: {$tagList}");
    }
}
