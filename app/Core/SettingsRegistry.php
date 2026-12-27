<?php
/**
 * NexHire - Authoritative Settings Registry
 * Centralized schema (group, key, type, default, validation, visibility, cache),
 * automatic cache invalidation, "who changed what" audit logging, and JSON export/import.
 */

namespace App\Core;

use PDO;
use DateTimeZone;
use Throwable;
use InvalidArgumentException;

class SettingsRegistry {

    public const EXPORT_SCHEMA = 'nexhire.settings.v1';

    /**
     * Allowed date formats shown in Admin Customizer and enforced in validation.
     */
    public const DATE_FORMATS = [
        'd M Y'  => '25 Dec 2026 (d M Y)',
        'M d, Y' => 'Dec 25, 2026 (M d, Y)',
        'd/m/Y'  => '25/12/2026 (DD/MM/YYYY)',
        'm/d/Y'  => '12/25/2026 (MM/DD/YYYY)',
        'Y-m-d'  => '2026-12-25 (YYYY-MM-DD)',
        'j F Y'  => '25 December 2026 (j F Y)',
    ];

    /**
     * Allowed time formats shown in Admin Customizer and enforced in validation.
     */
    public const TIME_FORMATS = [
        'g:i A' => '2:30 PM (12-hour)',
        'h:i A' => '02:30 PM (12-hour padded)',
        'H:i'   => '14:30 (24-hour)',
    ];

    /**
     * Allowed currency display positions.
     */
    public const CURRENCY_POSITIONS = [
        'before'       => 'Prefix ($100.00)',
        'before_space' => 'Prefix with space ($ 100.00)',
        'after'        => 'Suffix (100.00€)',
        'after_space'  => 'Suffix with space (100.00 €)',
    ];

    /**
     * Curated font stack options mapped to loadable Google Font specs.
     */
    public const FONT_OPTIONS = [
        'Inter, sans-serif'                  => ['label' => 'Inter', 'google' => 'Inter:wght@300;400;500;600;700;800'],
        "'Plus Jakarta Sans', sans-serif"    => ['label' => 'Plus Jakarta Sans', 'google' => 'Plus+Jakarta+Sans:wght@400;500;600;700;800'],
        'Poppins, sans-serif'                => ['label' => 'Poppins', 'google' => 'Poppins:wght@400;500;600;700;800'],
        'Roboto, sans-serif'                 => ['label' => 'Roboto', 'google' => 'Roboto:wght@400;500;700'],
        'Outfit, sans-serif'                 => ['label' => 'Outfit', 'google' => 'Outfit:wght@400;500;600;700;800'],
    ];

    /**
     * Supported portal interface languages (directories under app/Config/lang/{code}).
     */
    public const SUPPORTED_LANGUAGES = [
        'en' => 'English',
        'hi' => 'हिन्दी (Hindi)',
        'es' => 'Español (Spanish)',
    ];

    /**
     * Bidirectional alias groups (keeping legacy & canonical setting keys synchronized).
     *
     * @var array<string, string>
     */
    public const ALIASES = [
        'homepage_hero_badge'             => 'hero_badge_text',
        'hero_badge_text'                 => 'homepage_hero_badge',
        'homepage_hero_title'             => 'hero_title',
        'hero_title'                      => 'homepage_hero_title',
        'homepage_hero_subtitle'          => 'hero_subtitle',
        'hero_subtitle'                   => 'homepage_hero_subtitle',
        'homepage_stat1_label'            => 'hero_stat_1_lbl',
        'hero_stat_1_lbl'                 => 'homepage_stat1_label',
        'homepage_stat2_value'            => 'hero_stat_2_val',
        'hero_stat_2_val'                 => 'homepage_stat2_value',
        'homepage_stat2_label'            => 'hero_stat_2_lbl',
        'hero_stat_2_lbl'                 => 'homepage_stat2_label',
        'homepage_stat3_value'            => 'hero_stat_3_val',
        'hero_stat_3_val'                 => 'homepage_stat3_value',
        'homepage_stat3_label'            => 'hero_stat_3_lbl',
        'hero_stat_3_lbl'                 => 'homepage_stat3_label',
        'placement_hub_pill'              => 'hub_badge_text',
        'hub_badge_text'                  => 'placement_hub_pill',
        'placement_hub_title'             => 'hub_title',
        'hub_title'                       => 'placement_hub_title',
        'placement_hub_subtitle'          => 'hub_subtitle',
        'hub_subtitle'                    => 'placement_hub_subtitle',
        'placement_hub_emp_title'         => 'hub_emp_title',
        'hub_emp_title'                   => 'placement_hub_emp_title',
        'placement_hub_emp_desc'          => 'hub_emp_desc',
        'hub_emp_desc'                    => 'placement_hub_emp_desc',
        'placement_hub_emp_btn'           => 'hub_emp_btn',
        'hub_emp_btn'                     => 'placement_hub_emp_btn',
        'placement_hub_skr_title'         => 'hub_seeker_title',
        'hub_seeker_title'                => 'placement_hub_skr_title',
        'placement_hub_skr_desc'          => 'hub_seeker_desc',
        'hub_seeker_desc'                 => 'placement_hub_skr_desc',
        'placement_hub_skr_btn'           => 'hub_seeker_btn',
        'hub_seeker_btn'                  => 'placement_hub_skr_btn',
        'homepage_faq_pill'               => 'faq_badge_text',
        'faq_badge_text'                  => 'homepage_faq_pill',
        'homepage_faq_title'              => 'faq_title',
        'faq_title'                       => 'homepage_faq_title',
        'homepage_faq_subtitle'           => 'faq_subtitle',
        'faq_subtitle'                    => 'homepage_faq_subtitle',
        'header_explore_dropdown_enabled' => 'header_explore_enabled',
        'header_explore_enabled'          => 'header_explore_dropdown_enabled',
        'seo_meta_description'            => 'site_description',
        'site_description'                => 'seo_meta_description',
        'site_logo'                       => 'site_logo_desktop',
        'site_logo_desktop'               => 'site_logo',
        'site_logo_type'                  => 'header_logo_display_type',
        'header_logo_display_type'        => 'site_logo_type',
        'site_logo_badge'                 => 'header_logo_badge_text',
        'header_logo_badge_text'          => 'site_logo_badge',
        'header_resume_button_enabled'    => 'header_resume_enabled',
        'header_resume_enabled'           => 'header_resume_button_enabled',
        'header_resume_button_label'      => 'header_resume_label',
        'header_resume_label'             => 'header_resume_button_label',
        'mail_smtp_enabled'               => 'smtp_enabled',
        'smtp_enabled'                    => 'mail_smtp_enabled',
        'mail_host'                       => 'smtp_host',
        'smtp_host'                       => 'mail_host',
        'mail_port'                       => 'smtp_port',
        'smtp_port'                       => 'mail_port',
        'mail_encryption'                 => 'smtp_encryption',
        'smtp_encryption'                 => 'mail_encryption',
        'mail_username'                   => 'smtp_username',
        'smtp_username'                   => 'mail_username',
        'mail_password'                   => 'smtp_password',
        'smtp_password'                   => 'mail_password',
        'sms_fast2sms_api_key'            => 'sms_gateway_api_key',
        'sms_gateway_api_key'             => 'sms_fast2sms_api_key',
        'seo_ga_id'                       => 'google_analytics_id',
        'google_analytics_id'             => 'seo_ga_id',
        'seo_indexnow_key'                => 'indexnow_api_key',
        'indexnow_api_key'                => 'seo_indexnow_key',
        'company_team_enabled'            => 'company_teams_enabled',
        'company_teams_enabled'           => 'company_team_enabled',
        'homepage_section_featured_ads'   => 'home_section_featured_ads_enabled',
        'home_section_featured_ads_enabled' => 'homepage_section_featured_ads',
        'clarity_project_id'              => 'seo_clarity_project_id',
        'seo_clarity_project_id'          => 'clarity_project_id',
        'font_family'                     => 'theme_font_family',
        'theme_font_family'               => 'font_family',
        'heading_font_family'             => 'theme_heading_font_family',
        'theme_heading_font_family'       => 'heading_font_family',
        'footer_copyright'                => 'footer_copyright_text',
        'footer_copyright_text'           => 'footer_copyright',
        'hero_image'                      => 'homepage_hero_image',
        'homepage_hero_image'             => 'hero_image',
        'site_email'                      => 'contact_email',
        'contact_email'                   => 'site_email',
        'site_phone'                      => 'contact_phone',
        'contact_phone'                   => 'site_phone',
        'site_address'                    => 'contact_address',
        'contact_address'                 => 'site_address',
        'categories_title'                => 'categories_section_title',
        'categories_section_title'        => 'categories_title',
        'categories_subtitle'             => 'categories_section_subtitle',
        'categories_section_subtitle'     => 'categories_subtitle',
        'footer_cta_subtitle'             => 'cta_box_subtitle',
        'cta_box_subtitle'                => 'footer_cta_subtitle',
        'module_ads_enabled'              => 'advertising_enabled',
        'advertising_enabled'             => 'module_ads_enabled',
        'module_profile_boost_enabled'    => 'jobseeker_ads_enabled',
        'jobseeker_ads_enabled'           => 'module_profile_boost_enabled',
        'module_boosts_enabled'           => 'module_profile_boost_enabled',
        'module_chatbot_enabled'          => 'chatbot_enabled',
        'chatbot_enabled'                 => 'module_chatbot_enabled',
        'module_referrals_enabled'        => 'referral_program_enabled',
        'referral_program_enabled'        => 'module_referrals_enabled',
    ];

    /**
     * Multi-target alias fan-out when saving boost/ads/ai/etc.
     *
     * @var array<string, array<int, string>>
     */
    private const MULTI_ALIASES = [
        'module_profile_boost_enabled' => ['jobseeker_ads_enabled', 'module_boosts_enabled'],
        'jobseeker_ads_enabled'        => ['module_profile_boost_enabled', 'module_boosts_enabled'],
        'module_boosts_enabled'        => ['module_profile_boost_enabled', 'jobseeker_ads_enabled'],
    ];

    private static ?array $catalogCache = null;

    /**
     * Authoritative registry of platform settings keyed by setting_key.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array {
        if (self::$catalogCache !== null) {
            return self::$catalogCache;
        }

        $d = static fn(
            string $group,
            string $type,
            string $default = '',
            string|array $validation = '',
            string $visibility = 'public',
            string $label = '',
            string $cache = 'site_settings_all'
        ): array => [
            'group'      => $group,
            'type'       => $type,
            'default'    => $default,
            'validation' => $validation,
            'visibility' => $visibility,
            'label'      => $label,
            'cache'      => $cache,
        ];

        $defs = [
            // Branding & Appearance
            'site_name'                 => $d('branding', 'text', defined('APP_NAME') ? APP_NAME : 'NexHire Job Portal', 'non_empty:200', 'public', 'Site Brand Name'),
            'site_tagline'              => $d('branding', 'text', 'Your Next Career Starts Here', 'max:255', 'public', 'Site Tagline'),
            'site_description'          => $d('branding', 'textarea', 'Discover top talent or find your dream job.', 'max:1000', 'public', 'Site Description'),
            'site_logo'                 => $d('branding', 'file', '', 'media_path', 'public', 'Primary Logo'),
            'site_logo_desktop'         => $d('branding', 'file', '', 'media_path', 'public', 'Desktop Logo'),
            'site_logo_mobile'          => $d('branding', 'file', '', 'media_path', 'public', 'Mobile Logo'),
            'site_logo_footer'          => $d('branding', 'file', '', 'media_path', 'public', 'Footer Logo'),
            'site_favicon'              => $d('branding', 'file', '', 'media_path', 'public', 'Favicon'),
            'site_logo_type'            => $d('header', 'select', 'badge_text', ['in' => ['badge_text', 'image', 'image_text', 'text_only']], 'public', 'Logo Display Mode'),
            'site_logo_badge'           => $d('header', 'text', 'NH', 'max:8', 'public', 'Logo Badge Letters'),
            'header_brand_name'         => $d('header', 'text', 'NexHire', 'max:120', 'public', 'Header Brand Name'),
            'header_logo_display_type'  => $d('header', 'select', 'badge_text', ['in' => ['badge_text', 'image', 'image_text', 'text_only']], 'public', 'Header Logo Type'),
            'header_logo_badge_text'    => $d('header', 'text', 'N', 'max:8', 'public', 'Header Badge Letters'),
            'theme_primary_color'       => $d('appearance', 'color', '#6c63ff', 'hex_color', 'public', 'Primary Theme Color'),
            'theme_primary_dark'        => $d('appearance', 'color', '#4a42d1', 'hex_color', 'public', 'Primary Hover Color'),
            'theme_accent_color'        => $d('appearance', 'color', '#00d9a5', 'hex_color', 'public', 'Accent Theme Color'),
            'font_family'               => $d('appearance', 'select', "'Inter', sans-serif", 'font_stack', 'public', 'Base Font Family'),
            'theme_font_family'         => $d('appearance', 'select', "'Inter', sans-serif", 'font_stack', 'public', 'Base Font Family'),
            'heading_font_family'       => $d('appearance', 'select', "'Outfit', 'Inter', sans-serif", 'font_stack', 'public', 'Heading Font Family'),
            'theme_heading_font_family' => $d('appearance', 'select', "'Outfit', 'Inter', sans-serif", 'font_stack', 'public', 'Heading Font Family'),

            // Localization, Currency, Date & Timezone
            'currency'           => $d('payments', 'text', 'INR', 'currency_iso', 'public', 'Currency Code (ISO-4217)'),
            'currency_symbol'    => $d('payments', 'text', '₹', 'max:12', 'public', 'Currency Symbol'),
            'currency_locale'    => $d('payments', 'text', 'en-IN', 'max:20', 'public', 'Number Formatting Locale'),
            'currency_position'  => $d('payments', 'select', 'before', ['in' => array_keys(self::CURRENCY_POSITIONS)], 'public', 'Currency Symbol Position'),
            'currency_decimals'  => $d('payments', 'select', '2', ['in' => ['0', '2', '3']], 'public', 'Currency Decimal Places'),
            'date_format'        => $d('general', 'select', 'd M Y', ['in' => array_keys(self::DATE_FORMATS)], 'public', 'Date Display Format'),
            'time_format'        => $d('general', 'select', 'g:i A', ['in' => array_keys(self::TIME_FORMATS)], 'public', 'Time Display Format'),
            'site_timezone'      => $d('general', 'select', 'Asia/Kolkata', 'timezone', 'public', 'Portal Timezone'),
            'default_language'   => $d('general', 'select', 'en', ['in' => array_keys(self::SUPPORTED_LANGUAGES)], 'public', 'Default Interface Language'),

            // Invoice Branding Extensions
            'invoice_company_subtitle' => $d('payments', 'text', 'Digital Recruitment & Marketplace Services', 'max:180', 'public', 'Invoice Header Subtitle'),
            'invoice_place_of_supply'  => $d('payments', 'text', '', 'max:120', 'public', 'Invoice Place of Supply'),
            'invoice_jurisdiction'     => $d('payments', 'text', '', 'max:180', 'public', 'Invoice Legal Jurisdiction'),

            // Header Controls
            'header_announcement_enabled'     => $d('header', 'bool', '0', 'bool', 'public', 'Announcement Bar Enabled'),
            'header_announcement_text'        => $d('header', 'text', '', 'max:300', 'public', 'Announcement Text'),
            'header_announcement_link'        => $d('header', 'text', '/jobs', 'safe_path_or_url', 'public', 'Announcement Link'),
            'header_cta_login_text'           => $d('header', 'text', 'Login', 'max:60', 'public', 'Header Login Label'),
            'header_cta_register_text'        => $d('header', 'text', 'Register', 'max:60', 'public', 'Header Register Label'),
            'header_explore_enabled'          => $d('header', 'bool', '1', 'bool', 'public', 'Explore Dropdown Enabled'),
            'header_explore_dropdown_enabled' => $d('header', 'bool', '1', 'bool', 'public', 'Explore Dropdown Enabled'),
            'header_resume_enabled'           => $d('header', 'bool', '0', 'bool', 'public', 'Header Resume Button'),
            'header_resume_button_enabled'    => $d('header', 'bool', '0', 'bool', 'public', 'Header Resume Button'),
            'header_resume_label'             => $d('header', 'text', 'Download Resume', 'max:60', 'public', 'Resume Button Label'),
            'header_resume_button_label'      => $d('header', 'text', 'Download Resume', 'max:60', 'public', 'Resume Button Label'),
            'header_resume_file'              => $d('header', 'file', '', 'media_path', 'public', 'Header Resume File'),
            'header_resume_url'               => $d('header', 'url', '', 'safe_path_or_url', 'public', 'Header Resume URL'),

            // Homepage Section Ordering, Visibility, Copy & Images
            'home_section_order'                => $d('homepage', 'text', 'hero,hiring_banner,categories,featured_ads,featured_jobs,latest_jobs,faq,cta', 'max:255', 'public', 'Homepage Section Order'),
            'home_section_hero_enabled'         => $d('homepage', 'bool', '1', 'bool', 'public', 'Show Hero Section'),
            'home_section_hiring_banner_enabled'=> $d('homepage', 'bool', '1', 'bool', 'public', 'Show Hiring Banner Section'),
            'home_section_categories_enabled'   => $d('homepage', 'bool', '1', 'bool', 'public', 'Show Categories Section'),
            'home_section_featured_ads_enabled' => $d('homepage', 'bool', '1', 'bool', 'public', 'Show Featured Ads Section'),
            'homepage_section_featured_ads'     => $d('homepage', 'bool', '1', 'bool', 'public', 'Legacy Featured Ads Section Toggle Alias'),
            'home_section_featured_jobs_enabled'=> $d('homepage', 'bool', '1', 'bool', 'public', 'Show Featured Jobs Section'),
            'home_section_latest_jobs_enabled'  => $d('homepage', 'bool', '1', 'bool', 'public', 'Show Latest Jobs Section'),
            'home_section_faq_enabled'          => $d('homepage', 'bool', '1', 'bool', 'public', 'Show FAQ Section'),
            'home_section_cta_enabled'          => $d('homepage', 'bool', '1', 'bool', 'public', 'Show CTA Section'),
            'hero_badge_text'                   => $d('homepage', 'text', 'Next-Gen Automated Career Portal', 'max:180', 'public', 'Hero Pill Text'),
            'homepage_hero_badge'               => $d('homepage', 'text', 'Next-Gen Automated Career Portal', 'max:180', 'public', 'Hero Pill Text'),
            'hero_title'                        => $d('homepage', 'text', 'Find Your Dream Job Build Your Future', 'max:255', 'public', 'Hero Heading'),
            'homepage_hero_title'               => $d('homepage', 'text', 'Find Your Dream Job Build Your Future', 'max:255', 'public', 'Hero Heading'),
            'hero_subtitle'                     => $d('homepage', 'textarea', '', 'max:1000', 'public', 'Hero Subtitle'),
            'homepage_hero_subtitle'            => $d('homepage', 'textarea', '', 'max:1000', 'public', 'Hero Subtitle'),
            'hero_search_keyword_placeholder'   => $d('homepage', 'text', 'Job title, keywords, or company...', 'max:120', 'public', 'Hero Keyword Placeholder'),
            'hero_search_location_placeholder'  => $d('homepage', 'text', 'City, village, district...', 'max:120', 'public', 'Hero Location Placeholder'),
            'hero_search_btn_text'              => $d('homepage', 'text', 'Search', 'max:50', 'public', 'Hero Search Button Label'),
            'hero_card1_label'                  => $d('homepage', 'text', 'Updated Live', 'max:80', 'public', 'Hero Floating Card 1 Label'),
            'hero_card2_label'                  => $d('homepage', 'text', 'Verified Hiring Portal', 'max:80', 'public', 'Hero Floating Card 2 Label'),
            'hero_card3_label'                  => $d('homepage', 'text', 'WebRTC Rooms', 'max:80', 'public', 'Hero Floating Card 3 Label'),
            'homepage_hero_image'               => $d('homepage', 'file', 'images/hero_premium.webp', 'media_path', 'public', 'Hero Banner Image'),
            'hero_image'                        => $d('homepage', 'file', 'images/hero_premium.webp', 'media_path', 'public', 'Hero Banner Image'),
            'hiring_banner_image'               => $d('homepage', 'file', 'images/hero_hiring_banner.webp', 'media_path', 'public', 'Placement Hub Banner Image'),
            'cta_banner_image'                  => $d('homepage', 'file', '', 'media_path', 'public', 'Pre-Footer CTA Background/Banner Image'),
            'stats_source_mode'                 => $d('general', 'select', 'live', ['in' => ['live', 'custom']], 'public', 'Stats Mode'),
            'hero_stat_1_val'                   => $d('homepage', 'text', '', 'max:40', 'public', 'Hero Stat 1 Value'),
            'hero_stat_1_lbl'                   => $d('homepage', 'text', 'Total Positions', 'max:80', 'public', 'Hero Stat 1 Label'),
            'hero_stat_2_val'                   => $d('homepage', 'text', '', 'max:40', 'public', 'Hero Stat 2 Value'),
            'hero_stat_2_lbl'                   => $d('homepage', 'text', 'IT Companies', 'max:80', 'public', 'Hero Stat 2 Label'),
            'hero_stat_3_val'                   => $d('homepage', 'text', '', 'max:40', 'public', 'Hero Stat 3 Value'),
            'hero_stat_3_lbl'                   => $d('homepage', 'text', 'Registered Seekers', 'max:80', 'public', 'Hero Stat 3 Label'),
            'hero_stat_4_val'                   => $d('homepage', 'text', '', 'max:40', 'public', 'Hero Stat 4 Value'),
            'hero_stat_4_lbl'                   => $d('homepage', 'text', 'Applications Submitted', 'max:80', 'public', 'Hero Stat 4 Label'),
            'hub_badge_text'                    => $d('homepage', 'text', 'Dual Placement Hub', 'max:100', 'public', 'Hub Pill Text'),
            'hub_title'                         => $d('homepage', 'text', 'Connecting Talent & Employers', 'max:180', 'public', 'Hub Heading'),
            'hub_subtitle'                      => $d('homepage', 'textarea', '', 'max:800', 'public', 'Hub Subtitle'),
            'hub_seeker_title'                  => $d('homepage', 'text', 'For Job Seekers', 'max:100', 'public', 'Hub Seeker Card Title'),
            'hub_seeker_desc'                   => $d('homepage', 'textarea', '', 'max:600', 'public', 'Hub Seeker Description'),
            'hub_seeker_btn'                    => $d('homepage', 'text', 'Get a job', 'max:60', 'public', 'Hub Seeker Button'),
            'hub_emp_title'                     => $d('homepage', 'text', 'For Employers', 'max:100', 'public', 'Hub Employer Card Title'),
            'hub_emp_desc'                      => $d('homepage', 'textarea', '', 'max:600', 'public', 'Hub Employer Description'),
            'hub_emp_btn'                       => $d('homepage', 'text', 'Hire now', 'max:60', 'public', 'Hub Employer Button'),
            'categories_title'                  => $d('homepage', 'text', 'Browse by Category', 'max:160', 'public', 'Categories Section Title'),
            'categories_subtitle'               => $d('homepage', 'text', 'Explore curated opportunities across key tech and design domains.', 'max:400', 'public', 'Categories Section Subtitle'),
            'featured_ads_title'                => $d('homepage', 'text', 'Featured Opportunities', 'max:160', 'public', 'Featured Ads Section Title'),
            'featured_ads_badge'                => $d('homepage', 'text', 'Promoted', 'max:50', 'public', 'Featured Ads Badge Text'),
            'featured_jobs_title'               => $d('homepage', 'text', 'Featured Opportunities', 'max:160', 'public', 'Featured Jobs Title'),
            'featured_jobs_btn_text'            => $d('homepage', 'text', 'View All', 'max:60', 'public', 'Featured Jobs View All Text'),
            'latest_jobs_title'                 => $d('homepage', 'text', 'Latest Jobs', 'max:160', 'public', 'Latest Jobs Title'),
            'latest_jobs_view_all_text'         => $d('homepage', 'text', 'View All', 'max:60', 'public', 'Latest Jobs Top View All Text'),
            'latest_jobs_btn_text'              => $d('homepage', 'text', 'See All Latest Jobs', 'max:80', 'public', 'Latest Jobs Bottom Button'),
            'top_companies_title'               => $d('homepage', 'text', 'Top Hiring Companies', 'max:160', 'public', 'Top Companies Title'),
            'faq_badge_text'                    => $d('homepage', 'text', 'Got Questions?', 'max:80', 'public', 'FAQ Badge Text'),
            'faq_title'                         => $d('homepage', 'text', 'Frequently Asked Questions', 'max:160', 'public', 'FAQ Title'),
            'faq_subtitle'                      => $d('homepage', 'textarea', 'Quick answers to help you navigate our career platform and hiring tools.', 'max:500', 'public', 'FAQ Subtitle'),
            'cta_box_title'                     => $d('homepage', 'text', 'Ready to Take the Next Step?', 'max:180', 'public', 'CTA Heading'),
            'cta_box_subtitle'                  => $d('homepage', 'textarea', '', 'max:600', 'public', 'CTA Subtitle'),
            'cta_box_btn1_text'                 => $d('homepage', 'text', 'Get Started Free', 'max:80', 'public', 'CTA Primary Button Text'),
            'cta_box_btn1_url'                  => $d('homepage', 'text', '/register', 'safe_path_or_url', 'public', 'CTA Primary Button URL'),
            'cta_box_btn2_text'                 => $d('homepage', 'text', 'Browse Jobs', 'max:80', 'public', 'CTA Secondary Button Text'),
            'cta_box_btn2_url'                  => $d('homepage', 'text', '/jobs', 'safe_path_or_url', 'public', 'CTA Secondary Button URL'),

            // Contact & Social
            'contact_email'         => $d('contact', 'email', '', 'email_or_empty', 'public', 'Support Email'),
            'contact_phone'         => $d('contact', 'text', '', 'max:40', 'public', 'Support Phone'),
            'contact_address'       => $d('contact', 'textarea', '', 'max:500', 'public', 'Office Address'),
            'contact_working_hours' => $d('contact', 'text', 'Mon - Sat: 9:00 AM - 7:00 PM', 'max:120', 'public', 'Support Working Hours'),
            'company_cin'           => $d('contact', 'text', '', 'max:80', 'public', 'Business CIN / Tax ID'),
            'social_linkedin'       => $d('contact', 'url', '', 'url_or_empty', 'public', 'LinkedIn Profile URL'),
            'social_twitter'        => $d('contact', 'url', '', 'url_or_empty', 'public', 'Twitter / X Profile URL'),
            'social_facebook'       => $d('contact', 'url', '', 'url_or_empty', 'public', 'Facebook Profile URL'),
            'social_instagram'      => $d('contact', 'url', '', 'url_or_empty', 'public', 'Instagram Profile URL'),
            'social_youtube'        => $d('contact', 'url', '', 'url_or_empty', 'public', 'YouTube Channel URL'),
            'social_custom_url'     => $d('contact', 'url', '', 'url_or_empty', 'public', 'Custom Community / Blog URL'),
            'social_custom_label'   => $d('contact', 'text', 'Blog / Community', 'max:60', 'public', 'Custom Social Link Label'),

            // Footer & Legal Links
            'footer_about_text'          => $d('footer', 'textarea', '', 'max:800', 'public', 'Footer About Text'),
            'footer_copyright'           => $d('footer', 'text', '© {year} {site_name}. All rights reserved.', 'max:250', 'public', 'Footer Copyright'),
            'footer_copyright_text'      => $d('footer', 'text', '© {year} {site_name}. All rights reserved.', 'max:250', 'public', 'Footer Copyright'),
            'footer_bottom_tagline'      => $d('footer', 'text', '', 'max:180', 'public', 'Footer Bottom Tagline'),
            'footer_show_contact'        => $d('footer', 'bool', '1', 'bool', 'public', 'Show Contact Block in Footer'),
            'footer_col_order'           => $d('footer', 'text', 'col1,col2,col3', 'max:60', 'public', 'Footer Columns Order'),
            'footer_col1_enabled'        => $d('footer', 'bool', '1', 'bool', 'public', 'Show Footer Column 1'),
            'footer_col1_title'          => $d('footer', 'text', 'For Job Seekers', 'max:80', 'public', 'Footer Column 1 Title'),
            'footer_col2_enabled'        => $d('footer', 'bool', '1', 'bool', 'public', 'Show Footer Column 2'),
            'footer_col2_title'          => $d('footer', 'text', 'For Employers', 'max:80', 'public', 'Footer Column 2 Title'),
            'footer_col3_enabled'        => $d('footer', 'bool', '1', 'bool', 'public', 'Show Footer Column 3'),
            'footer_col3_title'          => $d('footer', 'text', 'Company', 'max:80', 'public', 'Footer Column 3 Title'),
            'footer_cta_title'           => $d('footer', 'text', 'Ready to Accelerate Your Career?', 'max:180', 'public', 'Pre-Footer CTA Title'),
            'footer_cta_subtitle'        => $d('footer', 'textarea', '', 'max:600', 'public', 'Pre-Footer CTA Subtitle'),
            'footer_cta_btn_text'        => $d('footer', 'text', 'Create Free Account', 'max:80', 'public', 'Pre-Footer CTA Button'),
            'footer_legal_privacy_label' => $d('footer', 'text', 'Privacy Policy', 'max:60', 'public', 'Footer Privacy Link Label'),
            'footer_legal_privacy_url'   => $d('footer', 'text', '/privacy-policy', 'safe_path_or_url', 'public', 'Footer Privacy Link URL'),
            'footer_legal_terms_label'   => $d('footer', 'text', 'Terms of Service', 'max:60', 'public', 'Footer Terms Link Label'),
            'footer_legal_terms_url'     => $d('footer', 'text', '/terms-of-service', 'safe_path_or_url', 'public', 'Footer Terms Link URL'),
            'footer_legal_cookie_label'  => $d('footer', 'text', 'Cookie Policy', 'max:60', 'public', 'Footer Cookie Policy Label'),
            'footer_legal_cookie_url'    => $d('footer', 'text', '/cookie-policy', 'safe_path_or_url', 'public', 'Footer Cookie Policy URL'),
            'footer_legal_sitemap_enabled' => $d('footer', 'bool', '1', 'bool', 'public', 'Show Sitemap in Footer Legal Bar'),
            'footer_legal_sitemap_label'   => $d('footer', 'text', 'Sitemap', 'max:60', 'public', 'Footer Sitemap Link Label'),
            'footer_show_company_fallbacks'=> $d('footer', 'bool', '0', 'bool', 'public', 'Append Fallback Company Links'),

            // About & Auth Showcase Copy
            'about_subtitle'        => $d('about', 'textarea', '', 'max:800', 'public', 'About Page Subtitle'),
            'about_mission_desc'    => $d('about', 'textarea', '', 'max:800', 'public', 'Mission Description'),
            'about_innovation_desc' => $d('about', 'textarea', '', 'max:800', 'public', 'Innovation Description'),
            'about_trust_desc'      => $d('about', 'textarea', '', 'max:800', 'public', 'Trust Description'),
            'reg_seeker_title'      => $d('general', 'text', '', 'max:200', 'public', 'Seeker Register Headline'),
            'reg_seeker_subtitle'   => $d('general', 'text', '', 'max:400', 'public', 'Seeker Register Subtitle'),
            'reg_recruiter_title'   => $d('general', 'text', '', 'max:200', 'public', 'Recruiter Register Headline'),
            'reg_recruiter_subtitle'=> $d('general', 'text', '', 'max:400', 'public', 'Recruiter Register Subtitle'),

            // Feature Module Switches (8 Core Feature Toggles + Auxiliary Content Switches)
            'module_ai_enabled'                  => $d('modules', 'bool', '1', 'bool', 'public', 'Enable AI Career Suite & Tools'),
            'module_tools_enabled'               => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Online Career Tools'),
            'module_resume_builder_enabled'      => $d('modules', 'bool', '1', 'bool', 'public', 'Enable ATS Resume Builder'),
            'module_communities_enabled'         => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Professional Communities'),
            'module_ads_enabled'                 => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Ads & Promotions Marketplace'),
            'advertising_enabled'                => $d('ads', 'bool', '1', 'bool', 'public', 'Enable Employer Advertising'),
            'module_scrapers_enabled'            => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Job Scrapers Engine'),
            'module_interviews_enabled'          => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Video Interviews & Scheduling'),
            'module_interview_questions_enabled' => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Interview Questions Bank'),
            'module_chatbot_enabled'             => $d('modules', 'bool', '1', 'bool', 'public', 'Enable AI Chatbot Widget & API'),
            'chatbot_enabled'                    => $d('chatbot', 'bool', '1', 'bool', 'public', 'Enable AI Chatbot Widget'),
            'module_referrals_enabled'           => $d('modules', 'bool', '0', 'bool', 'public', 'Enable Referral & Wallet Credits Program'),
            'referral_program_enabled'           => $d('general', 'bool', '0', 'bool', 'public', 'Enable Referral & Wallet Credits'),
            'module_boosts_enabled'              => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Candidate Profile Boosts'),
            'module_profile_boost_enabled'       => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Candidate Profile Boosts'),
            'jobseeker_ads_enabled'              => $d('ads', 'bool', '1', 'bool', 'public', 'Enable Candidate Profile Boosts'),
            'module_blogs_enabled'               => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Career Blogs'),
            'module_faqs_enabled'                => $d('modules', 'bool', '1', 'bool', 'public', 'Enable FAQs Center'),
            'module_salary_insights_enabled'     => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Salary Insights'),
            'module_govt_jobs_enabled'           => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Govt Jobs Directory'),
            'module_internships_enabled'         => $d('modules', 'bool', '1', 'bool', 'public', 'Enable Internships Directory'),
            'company_teams_enabled'              => $d('jobs', 'bool', '1', 'bool', 'public', 'Enable Multi-User Company Teams'),
            'company_team_enabled'               => $d('jobs', 'bool', '1', 'bool', 'public', 'Legacy Multi-User Company Teams Alias'),
            'require_job_approval'               => $d('jobs', 'bool', '1', 'bool', 'public', 'Require Admin Approval Before Publishing Jobs'),
            'ad_auto_approval_enabled'           => $d('ads', 'bool', '1', 'bool', 'private', 'Ad Auto Approval'),
            'role_sidebar_hidden_jobseeker'      => $d('modules', 'json', '[]', 'json_array', 'private', 'Hidden Seeker Sidebar Links'),
            'role_sidebar_hidden_recruiter'      => $d('modules', 'json', '[]', 'json_array', 'private', 'Hidden Recruiter Sidebar Links'),

            // Custom Header / Footer Analytics Scripts (Sanitized & CSP-Nonce Bound)
            'custom_scripts_enabled'          => $d('scripts', 'bool', '1', 'bool', 'public', 'Enable Custom Analytics Scripts'),
            'custom_scripts_consent_required' => $d('scripts', 'bool', '0', 'bool', 'public', 'Require Cookie Consent for Custom Scripts'),
            'custom_header_scripts'           => $d('scripts', 'script', '', 'safe_script', 'private', 'Custom Header Analytics Scripts'),
            'custom_footer_scripts'           => $d('scripts', 'script', '', 'safe_script', 'private', 'Custom Footer Analytics Scripts'),

            // SEO, Analytics & Bots
            'seo_meta_title'          => $d('seo', 'text', '', 'max:255', 'public', 'Default SEO Title'),
            'seo_meta_description'    => $d('seo', 'textarea', '', 'max:500', 'public', 'Default SEO Description'),
            'seo_meta_keywords'       => $d('seo', 'text', '', 'max:500', 'public', 'Default SEO Keywords'),
            'seo_robots_index'        => $d('seo', 'select', '1', ['in' => ['0', '1']], 'public', 'Allow Search Indexing'),
            'seo_robots_indexing'     => $d('seo', 'text', 'index, follow', 'max:60', 'public', 'Robots Directive'),
            'seo_ga_id'               => $d('seo', 'text', '', 'max:40', 'public', 'Google Analytics 4 ID'),
            'google_analytics_id'     => $d('seo', 'text', '', 'max:40', 'public', 'Google Analytics 4 ID'),
            'seo_clarity_project_id'  => $d('seo', 'text', '', 'max:40', 'public', 'Microsoft Clarity ID'),
            'clarity_project_id'      => $d('seo', 'text', '', 'max:40', 'public', 'Microsoft Clarity ID'),
            'seo_google_verification' => $d('seo', 'text', '', 'max:150', 'public', 'Google Search Console Token'),
            'seo_bing_verification'   => $d('seo', 'text', '', 'max:150', 'public', 'Bing Verification Token'),
            'seo_yandex_verification' => $d('seo', 'text', '', 'max:150', 'public', 'Yandex Verification Token'),
            'seo_baidu_verification'  => $d('seo', 'text', '', 'max:150', 'public', 'Baidu Verification Token'),
            'seo_naver_verification'  => $d('seo', 'text', '', 'max:150', 'public', 'Naver Verification Token'),
            'seo_analytics_enabled'   => $d('seo', 'bool', '1', 'bool', 'public', 'Analytics Tracking Enabled'),
            'seo_share_image'         => $d('seo', 'file', '', 'media_path', 'public', 'Default Social Share Image'),
            'robots_txt_content'      => $d('seo', 'textarea', '', 'max:10000', 'private', 'Custom robots.txt Content'),
            'indexnow_api_key'        => $d('seo', 'secret', '', 'max:128', 'private', 'IndexNow API Key'),
            'seo_indexnow_key'        => $d('seo', 'secret', '', 'max:128', 'private', 'Legacy IndexNow API Key Alias'),

            // Limits & Policy Numbers
            'items_per_page'                  => $d('general', 'int', '6', ['min' => 4, 'max' => 50], 'public', 'Public Items Per Page'),
            'admin_items_per_page'            => $d('general', 'int', '20', ['min' => 10, 'max' => 100], 'private', 'Admin Table Items Per Page'),
            'min_job_salary'                  => $d('payments', 'int', '10000', ['min' => 0, 'max' => 100000000], 'public', 'Minimum Salary Floor'),
            'tax_percentage'                  => $d('payments', 'float', '18.00', ['min' => 0.0, 'max' => 100.0], 'public', 'Tax / GST Percentage'),
            'wallet_max_checkout_discount_pct'=> $d('payments', 'int', '100', ['min' => 0, 'max' => 100], 'public', 'Max Wallet Checkout Discount %'),
            'referral_referrer_reward'        => $d('general', 'int', '100', ['min' => 0, 'max' => 100000], 'public', 'Referrer Reward Credits'),
            'referral_referee_reward'         => $d('general', 'int', '50', ['min' => 0, 'max' => 100000], 'public', 'Referee Welcome Credits'),
            'referral_reward_trigger'         => $d('general', 'select', 'verified', ['in' => ['verified', 'signup']], 'private', 'Referral Reward Trigger'),
            'referral_max_monthly_per_user'   => $d('general', 'int', '20', ['min' => 1, 'max' => 500], 'private', 'Monthly Referral Cap'),
            'ai_rate_limit_per_min'           => $d('ai_suite', 'int', '10', ['min' => 2, 'max' => 60], 'private', 'AI Requests Per Minute'),
            'chatbot_rate_limit_per_min'      => $d('ai_suite', 'int', '30', ['min' => 5, 'max' => 120], 'private', 'Chatbot Requests Per Minute'),

            // Security & Operational Secrets (Strictly Private Visibility)
            'admin_login_path'         => $d('auth', 'text', 'admin-login', 'admin_path', 'private', 'Admin Login Route Slug'),
            'admin_phone'              => $d('security', 'text', '', 'max:30', 'private', 'Admin Alert Phone'),
            'force_https'              => $d('security', 'bool', '0', 'bool', 'private', 'Force HTTPS Redirect'),
            'csp_report_only'          => $d('security', 'bool', '0', 'bool', 'private', 'CSP Report-Only Mode'),
            'security_emergency_mode'  => $d('security', 'bool', '0', 'bool', 'private', 'Security Emergency Mode'),
            'rate_limit_enabled'       => $d('security', 'bool', '1', 'bool', 'private', 'Global Rate Limiting'),
            'max_login_attempts'       => $d('security', 'int', '5', ['min' => 3, 'max' => 50], 'private', 'Max Login Attempts'),
            'login_max_attempts'       => $d('security', 'int', '5', ['min' => 3, 'max' => 50], 'private', 'Max Login Attempts'),
            'lockout_duration_minutes' => $d('security', 'int', '15', ['min' => 1, 'max' => 1440], 'private', 'Lockout Duration (Minutes)'),
            'otp_expiry_minutes'       => $d('security', 'int', '10', ['min' => 2, 'max' => 60], 'private', 'OTP Expiry (Minutes)'),
            'session_timeout_minutes'  => $d('security', 'int', '120', ['min' => 5, 'max' => 1440], 'private', 'Session Timeout (Minutes)'),
            'remember_me_days'         => $d('security', 'int', '30', ['min' => 1, 'max' => 90], 'private', 'Remember-Me Days'),
            'max_resume_mb'            => $d('security', 'int', '5', ['min' => 1, 'max' => 20], 'public', 'Max Resume Size (MB)'),
            'max_image_mb'             => $d('security', 'int', '2', ['min' => 1, 'max' => 20], 'public', 'Max Image Size (MB)'),
            'max_doc_mb'               => $d('security', 'int', '5', ['min' => 1, 'max' => 20], 'public', 'Max Document Size (MB)'),
            'allowed_upload_extensions'=> $d('security', 'text', 'pdf,doc,docx,jpg,jpeg,png,webp', 'upload_extensions', 'public', 'Allowed Upload Extensions'),
            'captcha_provider'         => $d('security', 'select', 'turnstile', ['in' => ['recaptcha', 'turnstile']], 'public', 'Captcha Provider'),
            'recaptcha_enabled'        => $d('security', 'bool', '0', 'bool', 'public', 'Enable Captcha'),
            'recaptcha_site_key'       => $d('security', 'text', '', 'max:255', 'public', 'reCAPTCHA Site Key'),
            'recaptcha_secret_key'     => $d('security', 'secret', '', 'max:255', 'private', 'reCAPTCHA Secret Key'),
            'turnstile_site_key'       => $d('security', 'text', '', 'max:255', 'public', 'Turnstile Site Key'),
            'turnstile_secret_key'     => $d('security', 'secret', '', 'max:255', 'private', 'Turnstile Secret Key'),
            'hcaptcha_secret_key'      => $d('security', 'secret', '', 'max:255', 'private', 'hCaptcha Secret Key'),

            // AI, Mail, Payment Gateways & Realtime Secrets
            'ai_provider'             => $d('ai_suite', 'select', 'gemini', ['in' => ['gemini', 'chatgpt']], 'private', 'Primary AI Provider'),
            'gemini_api_key'          => $d('ai_suite', 'secret', '', 'max:512', 'private', 'Gemini API Key'),
            'chatgpt_api_key'         => $d('ai_suite', 'secret', '', 'max:512', 'private', 'OpenAI API Key'),
            'chatbot_name'            => $d('chatbot', 'text', 'Career Assistant', 'max:100', 'public', 'Chatbot Name'),
            'chatbot_status'          => $d('chatbot', 'text', 'Online • Ready to Help', 'max:120', 'public', 'Chatbot Status'),
            'chatbot_welcome_message' => $d('chatbot', 'textarea', '', 'max:1000', 'public', 'Chatbot Welcome HTML'),
            'chatbot_greeting'        => $d('ai_suite', 'text', '', 'max:600', 'public', 'Chatbot Greeting'),
            'smtp_enabled'            => $d('mail', 'bool', '0', 'bool', 'private', 'SMTP Enabled'),
            'mail_smtp_enabled'       => $d('mail', 'bool', '0', 'bool', 'private', 'SMTP Enabled'),
            'smtp_host'               => $d('mail', 'text', '', 'max:255', 'private', 'SMTP Host'),
            'mail_host'               => $d('mail', 'text', '', 'max:255', 'private', 'SMTP Host'),
            'smtp_port'               => $d('mail', 'int', '587', ['min' => 1, 'max' => 65535], 'private', 'SMTP Port'),
            'mail_port'               => $d('mail', 'int', '587', ['min' => 1, 'max' => 65535], 'private', 'SMTP Port'),
            'smtp_encryption'         => $d('mail', 'select', 'tls', ['in' => ['tls', 'ssl', 'none', '']], 'private', 'SMTP Encryption'),
            'mail_encryption'         => $d('mail', 'select', 'tls', ['in' => ['tls', 'ssl', 'none', '']], 'private', 'SMTP Encryption'),
            'smtp_username'           => $d('mail', 'text', '', 'max:255', 'private', 'SMTP Username'),
            'mail_username'           => $d('mail', 'text', '', 'max:255', 'private', 'SMTP Username'),
            'smtp_password'           => $d('mail', 'secret', '', 'max:512', 'private', 'SMTP Password'),
            'mail_password'           => $d('mail', 'secret', '', 'max:512', 'private', 'SMTP Password'),
            'from_email'              => $d('mail', 'email', '', 'email_or_empty', 'private', 'Mail From Email'),
            'from_name'               => $d('mail', 'text', '', 'max:120', 'public', 'Mail From Name'),
            'sms_gateway_provider'    => $d('security', 'text', 'none', 'max:50', 'private', 'SMS Gateway Provider'),
            'sms_gateway_api_key'     => $d('security', 'secret', '', 'max:512', 'private', 'SMS Gateway API Key'),
            'sms_gateway_sender_id'   => $d('security', 'text', '', 'max:40', 'private', 'SMS Sender ID'),
            'payment_gateway'         => $d('payments', 'select', 'simulated', ['in' => ['simulated', 'razorpay', 'stripe', 'phonepe']], 'public', 'Default Payment Gateway'),
            'payment_razorpay_enabled'=> $d('payments', 'bool', '1', 'bool', 'public', 'Enable Razorpay'),
            'payment_stripe_enabled'  => $d('payments', 'bool', '1', 'bool', 'public', 'Enable Stripe'),
            'payment_phonepe_enabled' => $d('payments', 'bool', '1', 'bool', 'public', 'Enable PhonePe'),
            'payment_allow_wallet_credits' => $d('payments', 'bool', '0', 'bool', 'public', 'Allow Wallet Credits'),
            'razorpay_key_id'         => $d('payments', 'text', '', 'max:255', 'public', 'Razorpay Key ID'),
            'razorpay_key_secret'     => $d('payments', 'secret', '', 'max:512', 'private', 'Razorpay Key Secret'),
            'razorpay_webhook_secret' => $d('payments', 'secret', '', 'max:512', 'private', 'Razorpay Webhook Secret'),
            'razorpay_payment_capture'=> $d('payments', 'bool', '1', 'bool', 'public', 'Razorpay Auto-Capture Payments'),
            'stripe_publishable_key'  => $d('payments', 'text', '', 'max:255', 'public', 'Stripe Publishable Key'),
            'stripe_secret_key'       => $d('payments', 'secret', '', 'max:512', 'private', 'Stripe Secret Key'),
            'stripe_webhook_secret'   => $d('payments', 'secret', '', 'max:512', 'private', 'Stripe Webhook Secret'),
            'phonepe_merchant_id'     => $d('payments', 'text', '', 'max:255', 'private', 'PhonePe Merchant ID'),
            'phonepe_salt_index'      => $d('payments', 'text', '1', 'max:20', 'private', 'PhonePe Salt Index'),
            'phonepe_salt_key'        => $d('payments', 'secret', '', 'max:512', 'private', 'PhonePe Salt Key'),
            'phonepe_env'             => $d('payments', 'select', 'sandbox', ['in' => ['sandbox', 'production']], 'private', 'PhonePe Environment'),
            'vapid_public_key'        => $d('realtime', 'text', '', 'max:512', 'public', 'VAPID Public Key'),
            'vapid_private_key'       => $d('realtime', 'secret', '', 'max:512', 'private', 'VAPID Private Key'),
            'vapid_subject'           => $d('realtime', 'text', '', 'max:255', 'private', 'VAPID Subject'),
            'turn_credential'         => $d('realtime', 'secret', '', 'max:512', 'private', 'TURN Credential'),
            'turn_static_secret'      => $d('realtime', 'secret', '', 'max:512', 'private', 'TURN HMAC Static Secret'),

            // PWA Manifest
            'pwa_enabled'               => $d('general', 'bool', '1', 'bool', 'public', 'Enable PWA Manifest'),
            'pwa_offline_cache_enabled' => $d('general', 'bool', '1', 'bool', 'public', 'Enable Offline Cache'),
            'pwa_app_name'              => $d('realtime', 'text', '', 'max:120', 'public', 'PWA App Name'),
            'pwa_short_name'            => $d('realtime', 'text', '', 'max:40', 'public', 'PWA Short Name'),
            'pwa_description'           => $d('realtime', 'text', '', 'max:300', 'public', 'PWA Description'),
            'pwa_start_url'             => $d('realtime', 'text', '/', 'pwa_start_url', 'public', 'PWA Start URL'),
            'pwa_display'               => $d('realtime', 'select', 'standalone', ['in' => ['standalone', 'minimal-ui', 'fullscreen', 'browser']], 'public', 'PWA Display Mode'),
            'pwa_theme_color'           => $d('realtime', 'color', '', 'hex_color_or_empty', 'public', 'PWA Theme Color'),
            'pwa_background_color'      => $d('realtime', 'color', '', 'hex_color_or_empty', 'public', 'PWA Background Color'),

            // Extended AI Routing, Security, Calendars, Team Defaults, SEO Crawlers & Remote Backups
            'ai_fallback_enabled'              => $d('ai_suite', 'bool', '1', 'bool', 'private', 'Enable AI Provider Fallback'),
            'ai_fallback_provider'             => $d('ai_suite', 'select', 'chatgpt', ['in' => ['gemini', 'chatgpt', 'openai', 'claude', 'groq', 'custom', 'none']], 'private', 'Fallback AI Provider'),
            'ai_max_tokens'                    => $d('ai_suite', 'int', '1000', ['min' => 100, 'max' => 32000], 'private', 'AI Max Tokens'),
            'ai_temperature'                   => $d('ai_suite', 'float', '0.30', ['min' => 0, 'max' => 2], 'private', 'AI Temperature'),
            'ai_timeout_seconds'               => $d('ai_suite', 'int', '15', ['min' => 3, 'max' => 120], 'private', 'AI Timeout (seconds)'),
            'ai_daily_call_limit'              => $d('ai_suite', 'int', '2000', ['min' => 0, 'max' => 1000000], 'private', 'AI Global Daily Call Limit (0 = Unlimited)'),
            'ai_per_user_daily_limit'          => $d('ai_suite', 'int', '100', ['min' => 0, 'max' => 50000], 'private', 'AI Per-User Daily Call Limit (0 = Unlimited)'),
            'custom_api_key'                   => $d('ai_suite', 'secret', '', 'max:512', 'private', 'Custom AI Endpoint API Key'),
            'ats_webhook_enabled'              => $d('jobs', 'bool', '0', 'bool', 'private', 'Enable ATS Webhook'),
            'ats_webhook_url'                  => $d('jobs', 'url', '', 'url_or_empty', 'private', 'ATS Webhook URL'),
            'ats_webhook_secret'               => $d('jobs', 'secret', '', 'max:512', 'private', 'ATS Webhook Secret'),
            'email_webhook_secret'             => $d('mail', 'secret', '', 'max:512', 'private', 'Email Webhook Secret'),
            'github_webhook_secret'            => $d('general', 'secret', '', 'max:512', 'private', 'GitHub Webhook Secret'),
            'blog_columns'                     => $d('general', 'int', '3', ['min' => 1, 'max' => 6], 'public', 'Blog Grid Columns'),
            'blog_rows'                        => $d('general', 'int', '3', ['min' => 1, 'max' => 24], 'public', 'Blog Grid Rows'),
            'image_optimize_enabled'           => $d('general', 'bool', '1', 'bool', 'private', 'Enable Image WebP Optimization'),
            'calendar_invites_enabled'         => $d('jobs', 'bool', '1', 'bool', 'public', 'Enable Interview Calendar Invites'),
            'calendar_ics_attachment_enabled'  => $d('jobs', 'bool', '1', 'bool', 'public', 'Attach .ics Calendar Invite'),
            'calendar_google_button_enabled'   => $d('jobs', 'bool', '1', 'bool', 'public', 'Show Add to Google Calendar'),
            'calendar_default_duration_minutes'=> $d('jobs', 'int', '45', ['min' => 10, 'max' => 480], 'public', 'Default Interview Duration (min)'),
            'calendar_organizer_name'          => $d('jobs', 'text', 'Portal Interviews', 'max:120', 'private', 'Calendar Organizer Name'),
            'calendar_organizer_email'         => $d('jobs', 'email', '', 'email_or_empty', 'private', 'Calendar Organizer Email'),
            'company_team_allow_panel_auto_invite' => $d('jobs', 'bool', '1', 'bool', 'private', 'Auto-Invite Company Team Panelists'),
            'company_team_default_max_seats'   => $d('jobs', 'int', '5', ['min' => 1, 'max' => 500], 'private', 'Default Company Team Seats'),
            'captcha_enabled'                  => $d('security', 'bool', '0', 'bool', 'public', 'Enable Legacy Captcha Flag'),
            'captcha_localhost_bypass'         => $d('security', 'bool', '0', 'bool', 'private', 'Bypass Captcha on Localhost'),
            'login_otp_required'               => $d('security', 'bool', '0', 'bool', 'private', 'Require Login OTP'),
            'login_otp_channel'                => $d('security', 'select', 'email', ['in' => ['email', 'sms', 'both']], 'private', 'Login OTP Channel'),
            'robots_allow_googlebot'           => $d('seo', 'bool', '1', 'bool', 'private', 'Allow Googlebot'),
            'robots_allow_bingbot'             => $d('seo', 'bool', '1', 'bool', 'private', 'Allow Bingbot'),
            'robots_allow_oai_searchbot'       => $d('seo', 'bool', '1', 'bool', 'private', 'Allow OAI-SearchBot'),
            'robots_allow_gptbot'              => $d('seo', 'bool', '1', 'bool', 'private', 'Allow GPTBot'),
            'robots_allow_chatgpt_user'        => $d('seo', 'bool', '1', 'bool', 'private', 'Allow ChatGPT-User'),
            'robots_allow_claudebot'           => $d('seo', 'bool', '1', 'bool', 'private', 'Allow ClaudeBot'),
            'robots_allow_claude_searchbot'    => $d('seo', 'bool', '1', 'bool', 'private', 'Allow Claude-SearchBot'),
            'robots_allow_claude_user'         => $d('seo', 'bool', '1', 'bool', 'private', 'Allow Claude-User'),
            'robots_allow_perplexitybot'       => $d('seo', 'bool', '1', 'bool', 'private', 'Allow PerplexityBot'),
            'robots_allow_google_extended'     => $d('seo', 'bool', '1', 'bool', 'private', 'Allow Google-Extended'),
            'sitemap_mode'                     => $d('seo', 'select', 'master', ['in' => ['master', 'flat']], 'private', 'XML Sitemap Mode'),
            'sitemap_include_jobs'             => $d('seo', 'bool', '1', 'bool', 'private', 'Include Jobs in Sitemap'),
            'sitemap_include_companies'        => $d('seo', 'bool', '1', 'bool', 'private', 'Include Companies in Sitemap'),
            'sitemap_include_categories'       => $d('seo', 'bool', '1', 'bool', 'private', 'Include Categories in Sitemap'),
            'sitemap_include_pages'            => $d('seo', 'bool', '1', 'bool', 'private', 'Include CMS Pages in Sitemap'),
            'sitemap_include_blogs'            => $d('seo', 'bool', '1', 'bool', 'private', 'Include Blogs in Sitemap'),
            'sitemap_include_communities'      => $d('seo', 'bool', '1', 'bool', 'private', 'Include Communities in Sitemap'),
            'sitemap_include_interviews'       => $d('seo', 'bool', '1', 'bool', 'private', 'Include Interview Q&A in Sitemap'),
            'sitemap_include_tools'            => $d('seo', 'bool', '1', 'bool', 'private', 'Include Tools in Sitemap'),
            'stun_urls'                        => $d('realtime', 'textarea', 'stun:stun.l.google.com:19302', 'max:2000', 'public', 'WebRTC STUN Server URLs'),
            'turn_ttl'                         => $d('realtime', 'int', '3600', ['min' => 60, 'max' => 86400], 'private', 'TURN Credential TTL (sec)'),
            'webrtc_turn_enabled'              => $d('realtime', 'bool', '1', 'bool', 'public', 'Enable WebRTC TURN'),
            'web_push_enabled'                 => $d('realtime', 'bool', '1', 'bool', 'public', 'Enable Web Push Notifications'),
            'web_push_applications_enabled'    => $d('realtime', 'bool', '1', 'bool', 'private', 'Push on Job Applications'),
            'web_push_interviews_enabled'      => $d('realtime', 'bool', '1', 'bool', 'private', 'Push on Interviews'),
            'web_push_job_alerts_enabled'      => $d('realtime', 'bool', '1', 'bool', 'private', 'Push on Job Alerts'),
            'web_push_messages_enabled'        => $d('realtime', 'bool', '1', 'bool', 'private', 'Push on Messages'),
            'web_push_welcome_title'           => $d('realtime', 'text', '', 'max:150', 'public', 'Welcome Push Title'),
            'web_push_welcome_body'            => $d('realtime', 'text', '', 'max:300', 'public', 'Welcome Push Body'),
            'backup_remote_provider'           => $d('backup', 'select', 'none', ['in' => ['none', 's3', 'ftp', 'sftp', 'gdrive', 'dropbox']], 'private', 'Remote Backup Provider'),
            'backup_remote_auto_upload'        => $d('backup', 'bool', '0', 'bool', 'private', 'Auto Upload Backups Off-Site'),
            'backup_s3_access_key'             => $d('backup', 'secret', '', 'max:512', 'private', 'S3 Access Key'),
            'backup_s3_bucket'                 => $d('backup', 'text', '', 'max:255', 'private', 'S3 Bucket Name'),
            'backup_s3_endpoint'               => $d('backup', 'text', '', 'max:255', 'private', 'S3 Endpoint'),
            'backup_s3_path_style'             => $d('backup', 'bool', '0', 'bool', 'private', 'S3 Path-Style URLs'),
            'backup_s3_prefix'                 => $d('backup', 'text', 'portal-backups', 'max:255', 'private', 'S3 Object Key Prefix'),
            'backup_s3_region'                 => $d('backup', 'text', 'us-east-1', 'max:80', 'private', 'S3 Region'),
            'backup_ftp_host'                  => $d('backup', 'text', '', 'max:255', 'private', 'FTP/SFTP Host'),
            'backup_ftp_path'                  => $d('backup', 'text', 'portal-backups', 'max:255', 'private', 'FTP/SFTP Remote Path'),
            'backup_ftp_port'                  => $d('backup', 'int', '21', ['min' => 1, 'max' => 65535], 'private', 'FTP/SFTP Port'),
            'backup_ftp_tls'                   => $d('backup', 'bool', '0', 'bool', 'private', 'FTP Implicit/Explicit TLS'),
            'backup_ftp_username'              => $d('backup', 'secret', '', 'max:255', 'private', 'FTP/SFTP Username'),
            'backup_dropbox_app_key'           => $d('backup', 'secret', '', 'max:512', 'private', 'Dropbox App Key'),
            'backup_dropbox_folder'            => $d('backup', 'text', '/PortalBackups', 'max:255', 'private', 'Dropbox Backup Folder'),
            'backup_gdrive_client_id'          => $d('backup', 'secret', '', 'max:512', 'private', 'Google Drive OAuth Client ID'),
            'backup_gdrive_folder_id'          => $d('backup', 'text', '', 'max:255', 'private', 'Google Drive Folder ID'),
            // Legacy / White-label aliases present in DB seed & schema
            'categories_section_title'         => $d('homepage', 'text', 'Browse by Category', 'max:255', 'public', 'Categories Section Title'),
            'categories_section_subtitle'      => $d('homepage', 'text', '', 'max:500', 'public', 'Categories Section Subtitle'),
            'homepage_faq_pill'                => $d('homepage', 'text', 'FAQ', 'max:80', 'public', 'Homepage FAQ Pill'),
            'homepage_faq_title'               => $d('homepage', 'text', 'Frequently Asked Questions', 'max:255', 'public', 'Homepage FAQ Title'),
            'homepage_faq_subtitle'            => $d('homepage', 'text', '', 'max:500', 'public', 'Homepage FAQ Subtitle'),
            'homepage_stat1_label'             => $d('homepage', 'text', 'Active Jobs', 'max:120', 'public', 'Homepage Stat 1 Label'),
            'homepage_stat2_label'             => $d('homepage', 'text', 'Companies Hiring', 'max:120', 'public', 'Homepage Stat 2 Label'),
            'homepage_stat2_value'             => $d('homepage', 'text', '500+', 'max:80', 'public', 'Homepage Stat 2 Value'),
            'homepage_stat3_label'             => $d('homepage', 'text', 'Successful Hires', 'max:120', 'public', 'Homepage Stat 3 Label'),
            'homepage_stat3_value'             => $d('homepage', 'text', '10K+', 'max:80', 'public', 'Homepage Stat 3 Value'),
            'placement_hub_pill'               => $d('homepage', 'text', 'How It Works', 'max:80', 'public', 'Placement Hub Pill'),
            'placement_hub_title'              => $d('homepage', 'text', 'Your Complete Career Ecosystem', 'max:255', 'public', 'Placement Hub Title'),
            'placement_hub_subtitle'           => $d('homepage', 'text', '', 'max:500', 'public', 'Placement Hub Subtitle'),
            'placement_hub_emp_title'          => $d('homepage', 'text', 'For Employers', 'max:120', 'public', 'Placement Hub Employers Title'),
            'placement_hub_emp_desc'           => $d('homepage', 'text', '', 'max:500', 'public', 'Placement Hub Employers Description'),
            'placement_hub_emp_btn'            => $d('homepage', 'text', 'Post a Job', 'max:80', 'public', 'Placement Hub Employers Button'),
            'placement_hub_skr_title'          => $d('homepage', 'text', 'For Job Seekers', 'max:120', 'public', 'Placement Hub Seekers Title'),
            'placement_hub_skr_desc'           => $d('homepage', 'text', '', 'max:500', 'public', 'Placement Hub Seekers Description'),
            'placement_hub_skr_btn'            => $d('homepage', 'text', 'Explore Jobs', 'max:80', 'public', 'Placement Hub Seekers Button'),
            'site_address'                     => $d('contact', 'textarea', '', 'max:500', 'public', 'Legacy Site Address Alias'),
            'site_email'                       => $d('contact', 'email', '', 'email_or_empty', 'public', 'Legacy Site Email Alias'),
            'site_phone'                       => $d('contact', 'text', '', 'max:40', 'public', 'Legacy Site Phone Alias'),
            'sms_fast2sms_api_key'             => $d('security', 'secret', '', 'max:512', 'private', 'Fast2SMS API Key'),
        ];

        self::$catalogCache = $defs;
        return self::$catalogCache;
    }

    /**
     * Resolve metadata definition for any setting key (with fail-closed private inference for unknown keys).
     *
     * @return array<string, mixed>
     */
    public static function getDefinition(string $key): array {
        $all = self::all();
        if (isset($all[$key])) {
            return ['key' => $key] + $all[$key];
        }

        $isSecretName = preg_match('/(secret|password|passwd|api_key|token|salt|credential|private_key|webhook|backup_s3_|backup_ftp_|smtp_|turn_)/i', $key) === 1;
        return [
            'key'        => $key,
            'group'      => self::inferGroup($key),
            'type'       => $isSecretName ? 'secret' : 'text',
            'default'    => '',
            'validation' => $isSecretName ? 'max:512' : '',
            'visibility' => $isSecretName ? 'private' : 'private',
            'label'      => ucwords(str_replace('_', ' ', $key)),
            'cache'      => 'site_settings_all',
        ];
    }

    public static function isPrivate(string $key): bool {
        $def = self::getDefinition($key);
        if (($def['visibility'] ?? 'private') === 'private' || ($def['type'] ?? '') === 'secret') {
            return true;
        }
        return preg_match('/(secret|password|passwd|api_key|salt_key|credential|private_key|webhook_secret)/i', $key) === 1;
    }

    /**
     * Return all safe public settings (strictly excluding private/secret settings).
     *
     * @return array<string, string>
     */
    public static function getPublicSettings(): array {
        $out = [];
        foreach (self::all() as $key => $meta) {
            if (($meta['visibility'] ?? 'private') !== 'public') {
                continue;
            }
            $out[$key] = function_exists('getSetting')
                ? getSetting($key, (string)($meta['default'] ?? ''))
                : (string)($meta['default'] ?? '');
        }
        return $out;
    }

    /**
     * Validate and normalize a setting value against its registry specification.
     *
     * @return array{valid:bool, value:string, error:?string, skip:bool}
     */
    public static function validate(string $key, mixed $rawValue): array {
        $def = self::getDefinition($key);
        $rule = $def['validation'] ?? '';
        $type = $def['type'] ?? 'text';
        $val = is_array($rawValue) ? json_encode($rawValue) : (is_bool($rawValue) ? ($rawValue ? '1' : '0') : trim((string)$rawValue));
        if ($val === false) {
            $val = '[]';
        }

        if ($type === 'secret' || self::isSecretFieldName($key)) {
            if ($val === '' || str_contains($val, '•') || str_contains($val, '***') || str_contains($val, '[Configured')) {
                return ['valid' => true, 'value' => '', 'error' => null, 'skip' => true];
            }
            if (!str_starts_with($val, 'enc:') && !str_starts_with($val, 'enc2:') && function_exists('encryptSettingSecret')) {
                $val = encryptSettingSecret($val);
            }
            return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
        }

        if ($type === 'bool' || $rule === 'bool') {
            $truthy = in_array(strtolower($val), ['1', 'true', 'on', 'yes'], true);
            return ['valid' => true, 'value' => $truthy ? '1' : '0', 'error' => null, 'skip' => false];
        }

        if ($rule === 'hex_color') {
            if (!preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $val)) {
                return ['valid' => false, 'value' => (string)($def['default'] ?? '#6c63ff'), 'error' => "{$key} must be a valid hex color (e.g. #6c63ff).", 'skip' => false];
            }
            return ['valid' => true, 'value' => strtolower($val), 'error' => null, 'skip' => false];
        }

        if ($rule === 'hex_color_or_empty') {
            if ($val !== '' && !preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $val)) {
                return ['valid' => false, 'value' => '', 'error' => "{$key} must be a valid hex color or empty.", 'skip' => false];
            }
            return ['valid' => true, 'value' => $val === '' ? '' : strtolower($val), 'error' => null, 'skip' => false];
        }

        if ($rule === 'timezone') {
            if (!in_array($val, DateTimeZone::listIdentifiers(), true)) {
                return ['valid' => false, 'value' => 'Asia/Kolkata', 'error' => "Invalid timezone '{$val}'.", 'skip' => false];
            }
            return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
        }

        if ($rule === 'currency_iso') {
            $iso = strtoupper(preg_replace('/[^A-Za-z]/', '', $val) ?? '');
            if (strlen($iso) !== 3) {
                return ['valid' => false, 'value' => 'INR', 'error' => 'Currency code must be a 3-letter ISO-4217 code (e.g. INR, USD).', 'skip' => false];
            }
            return ['valid' => true, 'value' => $iso, 'error' => null, 'skip' => false];
        }

        if ($rule === 'font_stack') {
            $clean = preg_replace('/[;"<>\{\}\n\r\\\\]/', '', $val) ?? '';
            $clean = mb_substr(trim($clean), 0, 140);
            if ($clean === '') {
                $clean = (string)($def['default'] ?? 'Inter, sans-serif');
            }
            return ['valid' => true, 'value' => $clean, 'error' => null, 'skip' => false];
        }

        if ($rule === 'email_or_empty') {
            if ($val !== '' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
                return ['valid' => false, 'value' => '', 'error' => "{$key} must be a valid email address.", 'skip' => false];
            }
            return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
        }

        if ($rule === 'url_or_empty') {
            if ($val !== '' && (!filter_var($val, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $val))) {
                return ['valid' => false, 'value' => '', 'error' => "{$key} must be a valid http:// or https:// URL.", 'skip' => false];
            }
            return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
        }

        if ($rule === 'safe_path_or_url') {
            if ($val !== '') {
                $low = strtolower($val);
                if (str_starts_with($low, 'javascript:') || str_starts_with($low, 'data:') || str_starts_with($low, 'vbscript:')) {
                    return ['valid' => false, 'value' => '/', 'error' => "Unsafe URI scheme rejected for {$key}.", 'skip' => false];
                }
                if (!str_starts_with($val, '/') && !preg_match('#^https?://#i', $val) && $val !== '#') {
                    $val = '/' . ltrim($val, '/');
                }
            }
            return ['valid' => true, 'value' => mb_substr($val, 0, 500), 'error' => null, 'skip' => false];
        }

        if ($rule === 'pwa_start_url') {
            if ($val === '' || !str_starts_with($val, '/') || str_starts_with($val, '//')) {
                $val = '/';
            }
            return ['valid' => true, 'value' => mb_substr($val, 0, 200), 'error' => null, 'skip' => false];
        }

        if ($rule === 'upload_extensions') {
            $safeFloor = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'webp', 'ico'];
            $parts = array_filter(array_map(static fn(string $s): string => strtolower(ltrim(trim($s), '.')), explode(',', $val)));
            $clean = array_values(array_unique(array_intersect($parts, $safeFloor)));
            return ['valid' => true, 'value' => !empty($clean) ? implode(',', $clean) : 'pdf,jpg,jpeg,png', 'error' => null, 'skip' => false];
        }

        if ($rule === 'admin_path') {
            if ($val === '' || !preg_match('/^[a-zA-Z0-9\-]+$/', $val)) {
                return ['valid' => false, 'value' => 'admin-login', 'error' => 'Admin login path must contain only letters, numbers, and dashes.', 'skip' => false];
            }
            $reserved = ['login', 'register', 'admin', 'seeker', 'recruiter', 'dashboard', 'tools', 'communities', 'jobs', 'api', 'companies', 'sitemap'];
            if (in_array(strtolower($val), $reserved, true)) {
                return ['valid' => false, 'value' => 'admin-login', 'error' => "Reserved path '{$val}' cannot be used.", 'skip' => false];
            }
            return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
        }

        if ($rule === 'safe_script') {
            $sanitized = self::sanitizeCustomScripts($val);
            return ['valid' => true, 'value' => $sanitized, 'error' => null, 'skip' => false];
        }

        if (is_array($rule)) {
            if (isset($rule['in'])) {
                if (!in_array($val, $rule['in'], true)) {
                    $defVal = (string)($def['default'] ?? $rule['in'][0]);
                    return ['valid' => false, 'value' => $defVal, 'error' => "Invalid option '{$val}' for {$key}.", 'skip' => false];
                }
                return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
            }
            if (isset($rule['min'], $rule['max'])) {
                $num = $type === 'float' ? (float)$val : (int)$val;
                $clamped = max($rule['min'], min($rule['max'], $num));
                $fmt = $type === 'float' ? number_format((float)$clamped, 2, '.', '') : (string)$clamped;
                return ['valid' => true, 'value' => $fmt, 'error' => null, 'skip' => false];
            }
        }

        if ($key === 'home_section_order' && function_exists('normalizeHomepageSectionOrder')) {
            $arr = is_array($rawValue) ? $rawValue : $val;
            return ['valid' => true, 'value' => implode(',', normalizeHomepageSectionOrder($arr)), 'error' => null, 'skip' => false];
        }
        if ($key === 'footer_col_order' && function_exists('normalizeFooterColumnOrder')) {
            $arr = is_array($rawValue) ? $rawValue : $val;
            return ['valid' => true, 'value' => implode(',', normalizeFooterColumnOrder($arr)), 'error' => null, 'skip' => false];
        }
        if (in_array($key, ['role_sidebar_hidden_jobseeker', 'role_sidebar_hidden_recruiter'], true)) {
            $protected = ['/seeker/dashboard', '/recruiter/dashboard'];
            $arr = is_array($rawValue) ? $rawValue : (json_decode($val, true) ?: []);
            $cleanPaths = [];
            foreach ((array)$arr as $rp) {
                $np = strtolower(trim((string)$rp));
                if ($np !== '' && str_starts_with($np, '/') && !in_array($np, $protected, true)) {
                    $cleanPaths[] = $np;
                }
            }
            return ['valid' => true, 'value' => json_encode(array_values(array_unique($cleanPaths))), 'error' => null, 'skip' => false];
        }

        if (is_string($rule) && str_starts_with($rule, 'non_empty:')) {
            $max = (int)substr($rule, 10);
            if ($val === '') {
                return ['valid' => false, 'value' => (string)($def['default'] ?? ''), 'error' => "{$key} cannot be empty.", 'skip' => false];
            }
            return ['valid' => true, 'value' => mb_substr($val, 0, max(1, $max)), 'error' => null, 'skip' => false];
        }
        if (is_string($rule) && str_starts_with($rule, 'max:')) {
            $max = (int)substr($rule, 4);
            $val = mb_substr($val, 0, max(1, $max));
        }

        return ['valid' => true, 'value' => $val, 'error' => null, 'skip' => false];
    }

    /**
     * Save a batch of settings through validation, alias synchronization, cache clearing, and audit logging.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $options
     * @return array{saved:int, changed:array<int, string>, errors:array<int, string>, old:array<string, mixed>, new:array<string, mixed>}
     */
    public static function saveBatch(PDO $db, array $input, ?int $actorUserId = null, string $source = 'customization', array $options = []): array {
        self::syncToDatabaseSchema($db);
        $oldAll = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $existingMeta = $db->query("SELECT setting_key, setting_type FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $strictInvalid = !empty($options['strict']);
        $errors = [];
        $updStmt = $db->prepare("UPDATE site_settings SET setting_value = :val, updated_at = NOW() WHERE setting_key = :key");
        $insStmt = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES (:key, :val, :grp, :stype, :desc)");

        $persistOne = static function (string $k, string $v) use (&$existingMeta, $updStmt, $insStmt): void {
            if (isset($existingMeta[$k])) {
                $updStmt->execute(['val' => $v, 'key' => $k]);
                return;
            }
            $def = self::getDefinition($k);
            $dbType = match ($def['type'] ?? 'text') {
                'bool'   => 'boolean',
                'int', 'float' => 'number',
                'textarea', 'script' => 'textarea',
                'json'   => 'json',
                'file'   => 'file',
                default  => 'text',
            };
            $insStmt->execute([
                'key'   => $k,
                'val'   => $v,
                'grp'   => (string)($def['group'] ?? self::inferGroup($k)),
                'stype' => $dbType,
                'desc'  => (string)($def['label'] ?? ''),
            ]);
            $existingMeta[$k] = $dbType;
        };

        $saved = 0;
        foreach ($input as $key => $rawValue) {
            if ($key === '' || $key === 'active_tab' || (defined('CSRF_TOKEN_NAME') && $key === CSRF_TOKEN_NAME)) {
                continue;
            }
            if (str_starts_with($key, '_')) {
                continue;
            }

            $check = self::validate($key, $rawValue);
            if (!empty($check['skip'])) {
                continue;
            }
            if (!$check['valid']) {
                $errors[] = (string)$check['error'];
                if ($strictInvalid) {
                    continue;
                }
            }

            $persistOne($key, $check['value']);
            $saved++;

            if (isset(self::ALIASES[$key])) {
                $alias = self::ALIASES[$key];
                $persistOne($alias, $check['value']);
            }
            if (isset(self::MULTI_ALIASES[$key])) {
                foreach (self::MULTI_ALIASES[$key] as $extraAlias) {
                    $persistOne($extraAlias, $check['value']);
                }
            }
        }

        $newAll = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        self::invalidateCache();
        if (function_exists('applyConfiguredTimezone')) {
            applyConfiguredTimezone();
        }
        if (class_exists('\\Lang') && isset($input['default_language'])) {
            \Lang::init(true);
        }

        $changedKeys = [];
        $oldDiff = [];
        $newDiff = [];
        foreach ($newAll as $k => $nVal) {
            $oVal = $oldAll[$k] ?? null;
            if ((string)$oVal !== (string)$nVal) {
                $changedKeys[] = $k;
                if (self::isPrivate($k) && ($k === 'custom_header_scripts' || $k === 'custom_footer_scripts' || !self::isSecretFieldName($k))) {
                    $oldDiff[$k] = mb_substr((string)$oVal, 0, 120);
                    $newDiff[$k] = mb_substr((string)$nVal, 0, 120);
                } elseif (self::isSecretFieldName($k)) {
                    $oldDiff[$k] = $oVal ? '[REDACTED]' : '';
                    $newDiff[$k] = $nVal ? '[REDACTED]' : '';
                } else {
                    $oldDiff[$k] = $oVal;
                    $newDiff[$k] = $nVal;
                }
            }
        }

        if (!empty($changedKeys) && class_exists('App\\Services\\AuditService')) {
            $previewNames = implode(', ', array_slice($changedKeys, 0, 6));
            $moreCount = count($changedKeys) > 6 ? (' +' . (count($changedKeys) - 6) . ' more') : '';
            \App\Services\AuditService::logAdminAction(
                $source === 'import' ? 'settings_imported' : 'settings_updated',
                'Updated ' . count($changedKeys) . " site setting(s) via {$source}: {$previewNames}{$moreCount}",
                'settings',
                null,
                $oldDiff,
                $newDiff,
                $actorUserId
            );
        }

        return [
            'saved'   => $saved,
            'changed' => $changedKeys,
            'errors'  => $errors,
            'old'     => $oldDiff,
            'new'     => $newDiff,
        ];
    }

    /**
     * Guarantee all new dynamic registry settings exist in `site_settings` idempotently.
     */
    public static function syncToDatabaseSchema(PDO $db): void {
        static $synced = false;
        if ($synced) {
            return;
        }
        try {
            $existing = array_flip($db->query("SELECT setting_key FROM site_settings")->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $ins = $db->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value, setting_group, setting_type, description) VALUES (?, ?, ?, ?, ?)");
            foreach (self::all() as $key => $meta) {
                if (isset($existing[$key])) {
                    continue;
                }
                $dbType = match ($meta['type'] ?? 'text') {
                    'bool'   => 'boolean',
                    'int', 'float' => 'number',
                    'textarea', 'script' => 'textarea',
                    'json'   => 'json',
                    'file'   => 'file',
                    default  => 'text',
                };
                $val = (string)($meta['default'] ?? '');
                if ($key === 'module_chatbot_enabled' && isset($existing['chatbot_enabled'])) {
                    $val = function_exists('getSetting') ? getSetting('chatbot_enabled', $val) : $val;
                } elseif ($key === 'module_referrals_enabled' && isset($existing['referral_program_enabled'])) {
                    $val = function_exists('getSetting') ? getSetting('referral_program_enabled', $val) : $val;
                } elseif ($key === 'module_boosts_enabled' && isset($existing['module_profile_boost_enabled'])) {
                    $val = function_exists('getSetting') ? getSetting('module_profile_boost_enabled', $val) : $val;
                }
                $ins->execute([$key, $val, (string)$meta['group'], $dbType, (string)($meta['label'] ?? '')]);
            }
            $synced = true;
        } catch (Throwable $e) {
            error_log('[SettingsRegistry::syncToDatabaseSchema] ' . $e->getMessage());
        }
    }

    /**
     * Invalidate all in-memory, file, menu, stat, and page caches related to site_settings.
     */
    public static function invalidateCache(): void {
        if (function_exists('clearSettingsStaticCache')) {
            clearSettingsStaticCache();
        }
        if (class_exists('CacheInvalidator', false) || file_exists(__DIR__ . '/CacheInvalidator.php')) {
            require_once __DIR__ . '/CacheInvalidator.php';
            \CacheInvalidator::onSettingsMutated();
        } elseif (class_exists('Cache')) {
            \Cache::forget('site_settings_all');
            \Cache::forgetByPrefix('site_settings_');
        }
        if (class_exists('RateLimiter') && function_exists('getSetting') && function_exists('getDB')) {
            try {
                \RateLimiter::setEmergencyModeFlag(getSetting('security_emergency_mode', '0', true) === '1');
            } catch (Throwable $e) {
                error_log('[SettingsRegistry] Emergency mode sync skipped: ' . $e->getMessage());
            }
        }
        if (class_exists('Router')) {
            \Router::clearMenuCache();
        }
    }

    /**
     * Query "who changed what" audit entries for site settings changes.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getChangeHistory(int $limit = 40): array {
        if (!function_exists('getDB')) {
            return [];
        }
        try {
            $db = getDB();
            $lim = max(1, min(200, $limit));
            $stmt = $db->prepare("
                SELECT al.id, al.user_id, al.actor_email, al.actor_role, al.action, al.description,
                       al.old_values, al.new_values, al.ip_address, al.created_at,
                       COALESCE(u.full_name, al.actor_email, 'System') AS actor_name
                FROM activity_log al
                LEFT JOIN users u ON al.user_id = u.id
                WHERE al.entity_type = 'settings'
                   OR al.action IN ('settings_updated', 'settings_imported', 'customization_updated', 'security_settings_updated')
                ORDER BY al.id DESC
                LIMIT :lim
            ");
            $stmt->bindValue(':lim', $lim, PDO::PARAM_INT);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            foreach ($rows as &$row) {
                $oldArr = !empty($row['old_values']) ? json_decode((string)$row['old_values'], true) : [];
                $newArr = !empty($row['new_values']) ? json_decode((string)$row['new_values'], true) : [];
                $diffs = [];
                $oldArr = is_array($oldArr) ? $oldArr : [];
                $newArr = is_array($newArr) ? $newArr : [];
                $allKeys = array_unique(array_merge(array_keys($oldArr), array_keys($newArr)));
                foreach ($allKeys as $dk) {
                    $diffs[] = [
                        'key' => (string)$dk,
                        'old' => (string)($oldArr[$dk] ?? ''),
                        'new' => (string)($newArr[$dk] ?? ''),
                    ];
                }
                $row['diffs'] = $diffs;
            }
            unset($row);
            return $rows;
        } catch (Throwable $e) {
            error_log('[SettingsRegistry::getChangeHistory] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Build structured JSON payload for Settings Export (Data Exchange & Customizer).
     * Excludes private/secret settings by default; when included, keeps ciphertext encrypted at rest.
     *
     * @return array<string, mixed>
     */
    public static function exportJson(?PDO $db = null, bool $includeEncryptedSecrets = false, ?int $actorUserId = null): array {
        $db = $db ?? getDB();
        self::syncToDatabaseSchema($db);
        $rows = $db->query("SELECT setting_key, setting_value, setting_group, setting_type FROM site_settings ORDER BY setting_group, setting_key")
            ->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $exported = [];
        $skippedPrivate = 0;
        foreach ($rows as $r) {
            $k = (string)$r['setting_key'];
            $val = (string)($r['setting_value'] ?? '');
            $isPriv = self::isPrivate($k);
            $isSecret = self::isSecretFieldName($k) || (self::getDefinition($k)['type'] ?? '') === 'secret';

            if ($isPriv && !$includeEncryptedSecrets) {
                $skippedPrivate++;
                continue;
            }

            $storedEncrypted = false;
            if ($isSecret && $val !== '') {
                if (!str_starts_with($val, 'enc2:') && !str_starts_with($val, 'enc:') && function_exists('encryptSettingSecret')) {
                    $val = encryptSettingSecret($val);
                }
                $storedEncrypted = str_starts_with($val, 'enc2:') || str_starts_with($val, 'enc:');
                if (!$storedEncrypted) {
                    // Fail closed if APP_KEY missing or encryption unavailable
                    $skippedPrivate++;
                    continue;
                }
            }

            $def = self::getDefinition($k);
            $exported[$k] = [
                'group'      => (string)($r['setting_group'] ?: $def['group']),
                'type'       => (string)($def['type'] ?? $r['setting_type'] ?? 'text'),
                'visibility' => $isPriv ? 'private' : 'public',
                'encrypted'  => $storedEncrypted,
                'value'      => $val,
            ];
        }

        if (class_exists('App\\Services\\AuditService')) {
            \App\Services\AuditService::logAdminAction(
                'settings_exported',
                'Exported ' . count($exported) . ' site settings as JSON (' . ($includeEncryptedSecrets ? 'with encrypted secrets' : 'public settings only') . ')',
                'settings',
                null,
                null,
                ['count' => count($exported), 'include_encrypted_secrets' => $includeEncryptedSecrets, 'skipped_private' => $skippedPrivate],
                $actorUserId
            );
        }

        return [
            'schema'            => self::EXPORT_SCHEMA,
            'site_name'         => function_exists('siteBrandName') ? siteBrandName() : 'Job Portal',
            'exported_at'       => gmdate('Y-m-d\TH:i:s\Z'),
            'includes_secrets'  => $includeEncryptedSecrets,
            'total_exported'    => count($exported),
            'skipped_private'   => $skippedPrivate,
            'settings'          => $exported,
        ];
    }

    /**
     * Parse and dry-run preview a settings JSON bundle, computing a safe per-key diff before apply.
     *
     * @param string|array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function previewImport(?PDO $db, string|array $payload, string $mode = 'update', bool $allowPrivate = false): array {
        $db = $db ?? getDB();
        $rawArr = is_string($payload) ? json_decode($payload, true) : $payload;
        if (!is_array($rawArr)) {
            throw new InvalidArgumentException('Invalid JSON payload provided for settings import.');
        }

        $entries = isset($rawArr['settings']) && is_array($rawArr['settings']) ? $rawArr['settings'] : $rawArr;
        if (empty($entries)) {
            throw new InvalidArgumentException('No settings entries found inside JSON payload.');
        }

        $currentMap = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $diffRows = [];
        $validToApply = [];
        $errors = [];
        $counts = ['changed' => 0, 'unchanged' => 0, 'skipped_private' => 0, 'invalid' => 0, 'total' => 0];

        foreach ($entries as $key => $entry) {
            if (!is_string($key) || $key === '' || preg_match('/^[a-zA-Z0-9_.-]{1,100}$/', $key) !== 1) {
                continue;
            }
            $counts['total']++;
            $rawVal = is_array($entry) && array_key_exists('value', $entry) ? $entry['value'] : $entry;
            $isPriv = self::isPrivate($key);
            $curVal = $currentMap[$key] ?? null;

            if ($isPriv && !$allowPrivate) {
                $counts['skipped_private']++;
                $diffRows[] = [
                    'key' => $key,
                    'group' => self::getDefinition($key)['group'],
                    'visibility' => 'private',
                    'status' => 'skipped_private',
                    'old' => $curVal !== null && $curVal !== '' ? '[PRIVATE]' : '',
                    'new' => '[PROTECTED]',
                    'reason' => 'Private/secret key excluded unless explicit override is enabled.',
                ];
                continue;
            }

            if ($mode === 'skip' && $curVal !== null && $curVal !== '') {
                $counts['unchanged']++;
                continue;
            }

            $res = self::validate($key, $rawVal);
            if (!empty($res['skip'])) {
                $counts['unchanged']++;
                continue;
            }
            if (!$res['valid']) {
                $counts['invalid']++;
                $errors[] = (string)$res['error'];
                $diffRows[] = [
                    'key' => $key,
                    'group' => self::getDefinition($key)['group'],
                    'visibility' => $isPriv ? 'private' : 'public',
                    'status' => 'invalid',
                    'old' => self::isSecretFieldName($key) ? '[REDACTED]' : (string)($curVal ?? ''),
                    'new' => self::isSecretFieldName($key) ? '[REDACTED]' : (string)$rawVal,
                    'reason' => (string)$res['error'],
                ];
                continue;
            }

            $newNormalized = $res['value'];
            $isChanged = ((string)($curVal ?? '') !== $newNormalized);
            if ($isChanged) {
                $counts['changed']++;
                $validToApply[$key] = $newNormalized;
                $diffRows[] = [
                    'key' => $key,
                    'group' => self::getDefinition($key)['group'],
                    'visibility' => $isPriv ? 'private' : 'public',
                    'status' => $curVal === null ? 'new' : 'changed',
                    'old' => self::isSecretFieldName($key) ? '[REDACTED]' : (string)($curVal ?? ''),
                    'new' => self::isSecretFieldName($key) ? '[REDACTED]' : $newNormalized,
                    'reason' => '',
                ];
            } else {
                $counts['unchanged']++;
            }
        }

        return [
            'valid'        => empty($errors),
            'counts'       => $counts,
            'changes'      => $diffRows,
            'apply_map'    => $validToApply,
            'errors'       => $errors,
            'allow_private'=> $allowPrivate,
        ];
    }

    /**
     * Apply validated settings JSON import with automatic cache flush and "who changed what" audit entry.
     *
     * @param string|array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public static function importJson(?PDO $db, string|array $payload, string $mode = 'update', bool $allowPrivate = false, ?int $actorUserId = null): array {
        $db = $db ?? getDB();
        $preview = self::previewImport($db, $payload, $mode, $allowPrivate);
        if (empty($preview['apply_map'])) {
            return [
                'success' => true,
                'applied' => 0,
                'changed' => [],
                'counts'  => $preview['counts'],
                'errors'  => $preview['errors'],
            ];
        }

        $res = self::saveBatch($db, $preview['apply_map'], $actorUserId, 'import', ['strict' => true]);
        return [
            'success' => true,
            'applied' => count($res['changed']),
            'changed' => $res['changed'],
            'counts'  => $preview['counts'],
            'errors'  => array_values(array_unique(array_merge($preview['errors'], $res['errors']))),
        ];
    }

    /**
     * Sanitize custom analytics header/footer scripts while permitting legitimate tracking tags.
     * Removes inline JS event handlers, dangerous tags (iframe/object/embed/svg/php), and javascript:/data: URIs.
     */
    public static function sanitizeCustomScripts(string $raw): string {
        $raw = trim($raw);
        if ($raw === '') {
            return '';
        }

        // Reject PHP tags & dangerous executable containers completely
        $clean = preg_replace('/<\?(?:php|=)?[\s\S]*?\?>/i', '', $raw) ?? $raw;
        $clean = preg_replace('/<\/?(?:iframe|object|embed|applet|svg|form|input|textarea|button|frame|frameset|base|link|style)\b[^>]*>/is', '', $clean) ?? $clean;

        // Parse top-level safe analytics blocks: <script ...>...</script>, <noscript>...</noscript>, <meta ...>
        $blocks = [];
        $pattern = '/<script\b([^>]*)>(.*?)<\/script>|<noscript\b[^>]*>(.*?)<\/noscript>|<meta\b([^>]*)>/is';
        if (preg_match_all($pattern, $clean, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $full = $m[0];
                if (stripos($full, '<script') === 0) {
                    $attrStr = (string)($m[1] ?? '');
                    $body = (string)($m[2] ?? '');
                    // Strip spoofed nonce or inline on* handlers from <script> attributes
                    $attrStr = preg_replace('/\bnonce\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attrStr) ?? '';
                    $attrStr = preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $attrStr) ?? '';
                    // Validate external src if present: strictly https:// (or same-origin relative /)
                    if (preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrStr, $sm)) {
                        $srcUrl = trim((string)($sm[1] ?: ($sm[2] ?: ($sm[3] ?? ''))));
                        if ($srcUrl === '' || (!preg_match('#^https://[a-z0-9.-]+(?:/|$)#i', $srcUrl) && !str_starts_with($srcUrl, '/'))) {
                            continue;
                        }
                    }
                    // Guard inline script body against obvious document.write/eval/Function sinks
                    if ($body !== '' && preg_match('/\b(?:eval|Function)\s*\(|<\s*\/\s*script/i', $body)) {
                        continue;
                    }
                    $safeAttrs = [];
                    if (preg_match('/\bsrc\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i', $attrStr, $sm)) {
                        $srcUrl = trim((string)($sm[1] ?: ($sm[2] ?: ($sm[3] ?? ''))));
                        $safeAttrs[] = 'src="' . htmlspecialchars($srcUrl, ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (preg_match('/\basync\b/i', $attrStr)) $safeAttrs[] = 'async';
                    if (preg_match('/\bdefer\b/i', $attrStr)) $safeAttrs[] = 'defer';
                    if (preg_match('/\bdata-domain\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrStr, $dm)) {
                        $safeAttrs[] = 'data-domain="' . htmlspecialchars((string)($dm[1] ?: $dm[2]), ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (preg_match('/\bdata-website-id\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $attrStr, $wm)) {
                        $safeAttrs[] = 'data-website-id="' . htmlspecialchars((string)($wm[1] ?: $wm[2]), ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if (preg_match('/\bid\s*=\s*(?:"([a-zA-Z0-9_-]+)"|\'([a-zA-Z0-9_-]+)\')/i', $attrStr, $im)) {
                        $safeAttrs[] = 'id="' . htmlspecialchars((string)($im[1] ?: $im[2]), ENT_QUOTES, 'UTF-8') . '"';
                    }
                    $attrOut = !empty($safeAttrs) ? (' ' . implode(' ', $safeAttrs)) : '';
                    $blocks[] = "<script{$attrOut}>" . trim($body) . '</script>';
                } elseif (stripos($full, '<noscript') === 0) {
                    $inner = strip_tags((string)($m[3] ?? ''), '<img>');
                    $inner = preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $inner) ?? '';
                    if ($inner !== '' && !preg_match('/javascript:|data:|vbscript:/i', $inner)) {
                        $blocks[] = '<noscript>' . $inner . '</noscript>';
                    }
                } elseif (stripos($full, '<meta') === 0) {
                    $metaAttrs = preg_replace('/\bon[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', (string)($m[4] ?? '')) ?? '';
                    if (!preg_match('/http-equiv\s*=\s*["\']?\s*refresh/i', $metaAttrs)) {
                        $blocks[] = '<meta ' . trim($metaAttrs) . '>';
                    }
                }
            }
        }

        return implode("\n", $blocks);
    }

    /**
     * Extract unique HTTPS origin hosts referenced by custom scripts for strict CSP allowlisting.
     *
     * @return array<int, string>
     */
    public static function extractAllowedScriptOrigins(): array {
        if (!function_exists('getSetting') || getSetting('custom_scripts_enabled', '1') === '0') {
            return [];
        }
        $raw = self::sanitizeCustomScripts((string)getSetting('custom_header_scripts', ''))
            . "\n"
            . self::sanitizeCustomScripts((string)getSetting('custom_footer_scripts', ''));
        if (trim($raw) === '') {
            return [];
        }
        $origins = [];
        if (preg_match_all('/\bsrc\s*=\s*(?:"(https:\/\/[^"\s;]+)"|\'(https:\/\/[^\'\s;]+)\')/i', $raw, $m)) {
            $urls = array_merge($m[1], $m[2]);
            foreach ($urls as $u) {
                if ($u === '') continue;
                $parts = parse_url($u);
                if (is_array($parts) && !empty($parts['scheme']) && strtolower($parts['scheme']) === 'https'
                    && !empty($parts['host']) && preg_match('/^[a-z0-9.-]+$/i', (string)$parts['host']) === 1
                ) {
                    $origin = 'https://' . strtolower((string)$parts['host']);
                    if (!empty($parts['port'])) {
                        $origin .= ':' . (int)$parts['port'];
                    }
                    $origins[$origin] = true;
                }
            }
        }
        return array_keys($origins);
    }

    /**
     * Render sanitized custom header/footer scripts with active request CSP nonce injected.
     */
    public static function renderCustomScripts(string $slot = 'header', bool $isAdminVisitor = false): string {
        if ($isAdminVisitor || !function_exists('getSetting')) {
            return '';
        }
        if (getSetting('custom_scripts_enabled', '1') === '0') {
            return '';
        }
        if (getSetting('custom_scripts_consent_required', '0') === '1' && ($_COOKIE['cookie_consent_accepted'] ?? '') !== 'all') {
            return '';
        }
        $key = $slot === 'footer' ? 'custom_footer_scripts' : 'custom_header_scripts';
        $sanitized = self::sanitizeCustomScripts((string)getSetting($key, ''));
        if ($sanitized === '') {
            return '';
        }
        $nonce = function_exists('cspNonce') ? (string)cspNonce() : '';
        $nonceAttr = $nonce !== '' ? ' nonce="' . htmlspecialchars($nonce, ENT_QUOTES, 'UTF-8') . '"' : '';
        return preg_replace('/<script\b/i', '<script' . $nonceAttr, $sanitized) ?? $sanitized;
    }

    public static function isSecretFieldName(string $key): bool {
        $exact = [
            'gemini_api_key', 'chatgpt_api_key', 'custom_api_key', 'razorpay_key_secret', 'razorpay_webhook_secret',
            'stripe_secret_key', 'stripe_webhook_secret', 'phonepe_salt_key', 'vapid_private_key',
            'mail_password', 'smtp_password', 'sms_fast2sms_api_key', 'sms_gateway_api_key',
            'turnstile_secret_key', 'recaptcha_secret_key', 'hcaptcha_secret_key',
            'turn_credential', 'turn_static_secret', 'ats_webhook_secret', 'email_webhook_secret',
            'github_webhook_secret', 'backup_s3_access_key', 'backup_ftp_username',
            'backup_dropbox_app_key', 'backup_gdrive_client_id',
            'scraper_cron_token', 'jwt_secret', 'app_key',
        ];
        if (in_array($key, $exact, true)) {
            return true;
        }
        return str_ends_with($key, '_secret') || str_ends_with($key, '_password');
    }

    private static function inferGroup(string $key): string {
        if (str_starts_with($key, 'header_') || str_starts_with($key, 'site_logo') || str_starts_with($key, 'site_name')) return 'header';
        if (str_starts_with($key, 'hero_') || str_starts_with($key, 'hub_') || str_starts_with($key, 'cta_') || str_starts_with($key, 'featured_') || str_starts_with($key, 'latest_') || str_starts_with($key, 'top_') || str_starts_with($key, 'faq_') || str_starts_with($key, 'home_section_') || str_starts_with($key, 'hiring_banner_') || str_starts_with($key, 'categories_') || str_starts_with($key, 'homepage_') || str_starts_with($key, 'placement_hub_')) return 'homepage';
        if (str_starts_with($key, 'footer_')) return 'footer';
        if (str_starts_with($key, 'contact_') || str_starts_with($key, 'social_') || $key === 'company_cin' || in_array($key, ['site_address', 'site_email', 'site_phone'], true)) return 'contact';
        if (str_starts_with($key, 'about_')) return 'about';
        if (str_starts_with($key, 'custom_scripts_') || str_starts_with($key, 'custom_header_') || str_starts_with($key, 'custom_footer_')) return 'scripts';
        if (str_starts_with($key, 'seo_') || str_starts_with($key, 'google_') || str_starts_with($key, 'sitemap_') || str_starts_with($key, 'robots_') || str_starts_with($key, 'clarity_')) return 'seo';
        if (str_starts_with($key, 'theme_') || str_starts_with($key, 'font_') || str_starts_with($key, 'heading_font_')) return 'appearance';
        if (str_starts_with($key, 'chatbot_') || str_starts_with($key, 'gemini_') || str_starts_with($key, 'chatgpt_') || str_starts_with($key, 'ai_') || $key === 'custom_api_key') return 'ai_suite';
        if (str_starts_with($key, 'payment_') || str_starts_with($key, 'razorpay_') || str_starts_with($key, 'stripe_') || str_starts_with($key, 'phonepe_') || str_starts_with($key, 'wallet_') || str_starts_with($key, 'referral_') || str_starts_with($key, 'currency') || str_starts_with($key, 'invoice_') || $key === 'tax_percentage' || $key === 'min_job_salary') return 'payments';
        if (str_starts_with($key, 'calendar_') || str_starts_with($key, 'company_team') || str_starts_with($key, 'ats_')) return 'jobs';
        if (str_starts_with($key, 'module_') || str_starts_with($key, 'role_sidebar_')) return 'modules';
        if (str_starts_with($key, 'web_push_') || str_starts_with($key, 'vapid_') || str_starts_with($key, 'pwa_') || str_starts_with($key, 'webrtc_') || str_starts_with($key, 'turn_') || str_starts_with($key, 'stun_')) return 'realtime';
        if (str_starts_with($key, 'mail_') || str_starts_with($key, 'smtp_') || str_starts_with($key, 'from_') || $key === 'email_webhook_secret') return 'mail';
        if (str_starts_with($key, 'sms_') || str_starts_with($key, 'login_') || str_starts_with($key, 'max_') || str_starts_with($key, 'recaptcha_') || str_starts_with($key, 'turnstile_') || str_starts_with($key, 'captcha_')) return 'security';
        if (str_starts_with($key, 'backup_')) return 'backup';
        return 'general';
    }
}

if (!class_exists('SettingsRegistry', false)) {
    class_alias('App\\Core\\SettingsRegistry', 'SettingsRegistry');
}
