<?php

namespace App\Services\DataTransfer;

use InvalidArgumentException;

/**
 * Unified declarative metadata, role permission mapping, templates, sample rows,
 * and per-column validation rules for all 20 Data Exchange entities
 * (18 Import+Export + 2 Export-Only).
 */
trait EntityRegistryTrait {

    /**
     * Declarative registry for all supported Data Exchange entities.
     * Each entity specifies its AdminScopeService module permission, group label,
     * importable/export_only flags, canonical headers, updatable columns, and validation spec.
     *
     * @var array<string, array<string, mixed>>
     */
    private const ENTITY_CATALOG = [
        'jobs' => [
            'label' => 'Jobs',
            'group' => 'Core Marketplace',
            'module' => 'jobs',
            'table' => 'jobs',
            'importable' => true,
            'export_only' => false,
            'description' => 'Bulk create, update, deduplicate and export job listings.',
            'headers' => [
                'external_id', 'title', 'company_name', 'recruiter_email', 'location', 'city', 'state',
                'category', 'salary_min', 'salary_max', 'salary_display', 'experience_min',
                'experience_max', 'work_type', 'job_type', 'skills', 'vacancies', 'status',
                'description', 'requirements',
            ],
            'updatable_fields' => [
                'title', 'description', 'requirements', 'salary_min', 'salary_max',
                'salary_display', 'work_type', 'job_type', 'skills', 'vacancies',
                'status', 'external_id',
            ],
        ],
        'recruiters' => [
            'label' => 'Recruiters',
            'group' => 'Core Marketplace',
            'module' => 'users',
            'table' => 'users',
            'importable' => true,
            'export_only' => false,
            'description' => 'Onboard or update recruiter accounts, profiles and linked companies.',
            'headers' => [
                'full_name', 'email', 'mobile', 'company_name', 'designation', 'industry',
                'website', 'official_email', 'phone', 'city', 'state', 'country',
                'address', 'status', 'bio',
            ],
            'updatable_fields' => ['full_name', 'mobile', 'job_title', 'bio', 'status'],
        ],
        'users' => [
            'label' => 'Users & Jobseekers',
            'group' => 'Core Marketplace',
            'module' => 'users',
            'table' => 'users',
            'importable' => true,
            'export_only' => false,
            'description' => 'Manage jobseeker/recruiter member accounts (admin elevation blocked).',
            'headers' => ['full_name', 'email', 'mobile', 'role', 'status', 'job_title', 'bio', 'preferred_language'],
            'updatable_fields' => ['full_name', 'mobile', 'job_title', 'bio', 'status', 'preferred_language'],
        ],
        'companies' => [
            'label' => 'Companies',
            'group' => 'Core Marketplace',
            'module' => 'companies',
            'table' => 'companies',
            'importable' => true,
            'export_only' => false,
            'description' => 'Employer directory records (KYC hashes/secrets excluded from export).',
            'headers' => [
                'name', 'legal_name', 'company_type', 'slug', 'official_email', 'phone',
                'industry', 'website', 'headquarters', 'employee_count', 'founded_year',
                'city', 'state', 'country', 'address', 'pincode', 'description',
                'mission', 'culture', 'benefits', 'is_verified', 'status', 'is_active',
            ],
            'updatable_fields' => [
                'name', 'legal_name', 'company_type', 'official_email', 'phone', 'industry',
                'website', 'headquarters', 'employee_count', 'founded_year', 'city', 'state',
                'country', 'address', 'pincode', 'description', 'mission', 'culture',
                'benefits', 'is_verified', 'status', 'is_active',
            ],
            'rules' => [
                'required' => ['name'],
                'max_len' => ['name' => 200, 'legal_name' => 255, 'slug' => 200, 'official_email' => 150, 'industry' => 100, 'city' => 100, 'state' => 100, 'country' => 100, 'pincode' => 10],
                'emails' => ['official_email'],
                'urls' => ['website'],
                'enums' => [
                    'company_type' => ['company', 'consultancy', 'agency', 'startup', 'enterprise'],
                    'status' => ['active', 'inactive', 'pending'],
                ],
                'ints' => ['founded_year' => [1800, 2100]],
                'booleans' => ['is_verified', 'is_active'],
            ],
        ],
        'applications' => [
            'label' => 'Job Applications',
            'group' => 'Core Marketplace',
            'module' => 'hiring',
            'table' => 'job_applications',
            'importable' => true,
            'export_only' => false,
            'description' => 'Candidate applications linked via job slug/external ID and applicant email.',
            'headers' => [
                'job_slug', 'job_external_id', 'job_title', 'company_name', 'jobseeker_email',
                'status', 'recruiter_notes', 'rating', 'offered_salary', 'cover_letter',
                'rejection_reason', 'applied_at',
            ],
            'updatable_fields' => ['status', 'recruiter_notes', 'rating', 'offered_salary', 'cover_letter', 'rejection_reason'],
            'rules' => [
                'required' => ['jobseeker_email'],
                'required_any' => [['job_slug', 'job_external_id', 'job_title', 'job_id']],
                'emails' => ['jobseeker_email'],
                'enums' => [
                    'status' => ['applied', 'under_review', 'shortlisted', 'interview', 'interview_missed', 'offered', 'hired', 'joined', 'rejected', 'withdrawn', 'offer_rescinded', 'selected'],
                ],
                'ints' => ['rating' => [1, 5]],
                'decimals' => ['offered_salary' => [0, 9999999999.99]],
                'max_len' => ['job_slug' => 255, 'job_external_id' => 100],
            ],
        ],
        'job_alerts' => [
            'label' => 'Job Alerts',
            'group' => 'Core Marketplace',
            'module' => 'jobs',
            'table' => 'job_alerts',
            'importable' => true,
            'export_only' => false,
            'description' => 'Candidate job notification subscriptions matched by user email and criteria.',
            'headers' => [
                'user_email', 'keywords', 'state_name', 'district_name', 'category_name',
                'job_type', 'work_type', 'salary_min', 'frequency', 'is_active', 'cooldown_minutes',
            ],
            'updatable_fields' => ['keywords', 'job_type', 'work_type', 'salary_min', 'frequency', 'is_active', 'cooldown_minutes'],
            'rules' => [
                'required' => ['user_email'],
                'emails' => ['user_email'],
                'enums' => [
                    'frequency' => ['daily', 'weekly'],
                    'work_type' => ['onsite', 'remote', 'hybrid'],
                    'job_type' => ['full_time', 'part_time', 'contract', 'internship', 'freelance'],
                ],
                'ints' => ['salary_min' => [0, 100000000], 'cooldown_minutes' => [5, 43200]],
                'booleans' => ['is_active'],
                'max_len' => ['keywords' => 255],
            ],
        ],
        'categories' => [
            'label' => 'Job Categories',
            'group' => 'Taxonomy & Geo',
            'module' => 'jobs',
            'table' => 'job_categories',
            'importable' => true,
            'export_only' => false,
            'description' => 'Job taxonomy tree supporting parent categories, icons and ordering.',
            'headers' => ['name', 'slug', 'parent_slug', 'icon', 'sort_order', 'is_active'],
            'updatable_fields' => ['name', 'parent_slug', 'icon', 'sort_order', 'is_active'],
            'rules' => [
                'required' => ['name'],
                'max_len' => ['name' => 100, 'slug' => 100, 'icon' => 50],
                'ints' => ['sort_order' => [0, 100000]],
                'booleans' => ['is_active'],
            ],
        ],
        'locations' => [
            'label' => 'Locations & Pincodes',
            'group' => 'Taxonomy & Geo',
            'module' => 'locations',
            'table' => 'villages',
            'importable' => true,
            'export_only' => false,
            'description' => 'Normalized Country -> State -> District -> Taluka -> Village/Pincode hierarchy.',
            'headers' => ['country_name', 'state_name', 'district_name', 'taluka_name', 'village_name', 'pincode'],
            'updatable_fields' => ['pincode', 'village_name'],
            'rules' => [
                'required' => ['state_name', 'district_name'],
                'required_any' => [['village_name', 'pincode']],
                'max_len' => ['country_name' => 100, 'state_name' => 120, 'district_name' => 120, 'taluka_name' => 120, 'village_name' => 150, 'pincode' => 10],
            ],
        ],
        'blogs' => [
            'label' => 'Blog Posts',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'blogs',
            'importable' => true,
            'export_only' => false,
            'description' => 'Career articles with categories, tags, author attribution and SEO meta.',
            'headers' => [
                'title', 'slug', 'category_name', 'excerpt', 'content', 'tags',
                'image_path', 'author_email', 'status', 'meta_title', 'meta_description',
            ],
            'updatable_fields' => ['title', 'excerpt', 'content', 'tags', 'image_path', 'status', 'meta_title', 'meta_description'],
            'rules' => [
                'required' => ['title', 'content'],
                'max_len' => ['title' => 255, 'slug' => 255, 'meta_title' => 255],
                'emails' => ['author_email'],
                'enums' => ['status' => ['draft', 'published']],
            ],
        ],
        'blog_categories' => [
            'label' => 'Blog Categories',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'blog_categories',
            'importable' => true,
            'export_only' => false,
            'description' => 'Editorial categories for blog articles.',
            'headers' => ['name', 'slug'],
            'updatable_fields' => ['name'],
            'rules' => [
                'required' => ['name'],
                'max_len' => ['name' => 100, 'slug' => 100],
            ],
        ],
        'faqs' => [
            'label' => 'FAQs',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'faqs',
            'importable' => true,
            'export_only' => false,
            'description' => 'Help center frequently asked questions linked to FAQ categories.',
            'headers' => ['question', 'answer', 'category_name', 'sort_order', 'is_active'],
            'updatable_fields' => ['answer', 'sort_order', 'is_active'],
            'rules' => [
                'required' => ['question', 'answer'],
                'ints' => ['sort_order' => [0, 100000]],
                'booleans' => ['is_active'],
            ],
        ],
        'faq_categories' => [
            'label' => 'FAQ Categories',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'faq_categories',
            'importable' => true,
            'export_only' => false,
            'description' => 'Topic groups organizing FAQ entries.',
            'headers' => ['name', 'slug'],
            'updatable_fields' => ['name'],
            'rules' => [
                'required' => ['name'],
                'max_len' => ['name' => 100, 'slug' => 100],
            ],
        ],
        'pages' => [
            'label' => 'CMS Pages',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'pages',
            'importable' => true,
            'export_only' => false,
            'description' => 'Static legal, about and landing pages with SEO meta tags.',
            'headers' => ['title', 'slug', 'subtitle', 'version_label', 'content', 'meta_title', 'meta_description', 'status', 'sort_order'],
            'updatable_fields' => ['title', 'subtitle', 'version_label', 'content', 'meta_title', 'meta_description', 'status', 'sort_order'],
            'rules' => [
                'required' => ['title'],
                'max_len' => ['title' => 200, 'slug' => 200, 'subtitle' => 255, 'version_label' => 50, 'meta_title' => 200],
                'enums' => ['status' => ['published', 'draft']],
                'ints' => ['sort_order' => [0, 100000]],
            ],
        ],
        'menus' => [
            'label' => 'Navigation Menus',
            'group' => 'Content & CMS',
            'module' => 'cms',
            'table' => 'menus',
            'importable' => true,
            'export_only' => false,
            'description' => 'Header and footer navigation links with role visibility scope.',
            'headers' => ['menu_group', 'label', 'link_path', 'icon_class', 'sort_order', 'is_active', 'visibility_scope'],
            'updatable_fields' => ['icon_class', 'sort_order', 'is_active', 'visibility_scope'],
            'rules' => [
                'required' => ['menu_group', 'label', 'link_path'],
                'max_len' => ['menu_group' => 50, 'label' => 120, 'link_path' => 255, 'icon_class' => 80, 'visibility_scope' => 50],
                'urls' => ['link_path'],
                'ints' => ['sort_order' => [0, 100000]],
                'booleans' => ['is_active'],
            ],
        ],
        'plans' => [
            'label' => 'Subscription Plans',
            'group' => 'Monetization & Mail',
            'module' => 'subscriptions',
            'table' => 'subscription_plans',
            'importable' => true,
            'export_only' => false,
            'description' => 'Recruiter pricing tiers, quotas, duration and JSON features list.',
            'headers' => [
                'name', 'slug', 'plan_name', 'description', 'price', 'duration_days',
                'job_post_limit', 'resume_view_limit', 'featured_jobs', 'urgent_jobs',
                'max_team_seats', 'features', 'is_popular', 'is_active', 'sort_order',
            ],
            'updatable_fields' => [
                'name', 'plan_name', 'description', 'price', 'duration_days',
                'job_post_limit', 'resume_view_limit', 'featured_jobs', 'urgent_jobs',
                'max_team_seats', 'features', 'is_popular', 'is_active', 'sort_order',
            ],
            'rules' => [
                'required' => ['name'],
                'max_len' => ['name' => 100, 'slug' => 100, 'plan_name' => 100],
                'decimals' => ['price' => [0, 10000000]],
                'ints' => [
                    'duration_days' => [1, 3650],
                    'job_post_limit' => [0, 1000000],
                    'resume_view_limit' => [0, 1000000],
                    'featured_jobs' => [0, 100000],
                    'urgent_jobs' => [0, 100000],
                    'max_team_seats' => [1, 10000],
                    'sort_order' => [0, 100000],
                ],
                'booleans' => ['is_popular', 'is_active'],
            ],
        ],
        'email_templates' => [
            'label' => 'Email Templates',
            'group' => 'Monetization & Mail',
            'module' => 'settings',
            'table' => 'email_templates',
            'importable' => true,
            'export_only' => false,
            'description' => 'Transactional email subjects, bodies and placeholder variable schemas.',
            'headers' => ['template_key', 'slug', 'name', 'subject', 'body', 'variables', 'is_active'],
            'updatable_fields' => ['template_key', 'name', 'subject', 'body', 'variables', 'is_active'],
            'rules' => [
                'required' => ['name', 'subject', 'body'],
                'required_any' => [['slug', 'template_key', 'name']],
                'max_len' => ['template_key' => 100, 'slug' => 100, 'name' => 150, 'subject' => 200],
                'booleans' => ['is_active'],
            ],
        ],
        'seo_page_metadata' => [
            'label' => 'SEO Page Metadata',
            'group' => 'SEO & Routing',
            'module' => 'seo',
            'table' => 'seo_page_metadata',
            'importable' => true,
            'export_only' => false,
            'description' => 'Per-URL titles, meta descriptions, OpenGraph, Twitter & canonical overrides.',
            'headers' => [
                'page_url', 'page_title', 'page_type', 'seo_title', 'meta_description',
                'focus_keyword', 'secondary_keywords', 'canonical_url', 'meta_robots',
                'og_title', 'og_description', 'og_image', 'twitter_card',
                'twitter_title', 'twitter_description', 'twitter_image', 'is_indexed',
            ],
            'updatable_fields' => [
                'page_title', 'page_type', 'seo_title', 'meta_description', 'focus_keyword',
                'secondary_keywords', 'canonical_url', 'meta_robots', 'og_title',
                'og_description', 'og_image', 'twitter_card', 'twitter_title',
                'twitter_description', 'twitter_image', 'is_indexed',
            ],
            'rules' => [
                'required' => ['page_url'],
                'max_len' => ['page_url' => 255, 'seo_title' => 255, 'meta_robots' => 50],
                'urls' => ['page_url', 'canonical_url', 'og_image', 'twitter_image'],
                'booleans' => ['is_indexed'],
            ],
        ],
        'redirects' => [
            'label' => 'URL Redirects',
            'group' => 'SEO & Routing',
            'module' => 'seo',
            'table' => 'redirects',
            'importable' => true,
            'export_only' => false,
            'description' => '301/302/307/308 URL redirect rules for SEO migrations.',
            'headers' => ['source_url', 'target_url', 'status_code'],
            'updatable_fields' => ['target_url', 'status_code'],
            'rules' => [
                'required' => ['source_url', 'target_url'],
                'max_len' => ['source_url' => 500, 'target_url' => 500],
                'urls' => ['source_url', 'target_url'],
                'enums' => ['status_code' => ['301', '302', '307', '308']],
            ],
        ],
        'contact_messages' => [
            'label' => 'Contact Messages',
            'group' => 'Inbox & Moderation (Export Only)',
            'module' => 'contacts',
            'table' => 'contact_messages',
            'importable' => false,
            'export_only' => true,
            'description' => 'Inbound support & contact inquiries (Export Only; phone decrypted safely).',
            'headers' => ['id', 'name', 'email', 'phone', 'subject', 'message', 'status', 'ticket_type', 'priority', 'admin_reply', 'resolution_notes', 'replied_at', 'created_at'],
            'updatable_fields' => [],
        ],
        'reports' => [
            'label' => 'Fraud & Safety Reports',
            'group' => 'Inbox & Moderation (Export Only)',
            'module' => 'fraud',
            'table' => 'fraud_reports',
            'importable' => false,
            'export_only' => true,
            'description' => 'Moderation and fraud case audit logs (Export Only; PII-minimized).',
            'headers' => [
                'id', 'report_reference', 'reporter_email', 'target_type', 'target_id',
                'reported_user_email', 'reported_company_name', 'reported_job_title',
                'category', 'description', 'status', 'action_taken', 'enforcement_scope',
                'admin_notes', 'appeal_notes', 'is_appealed', 'resolved_at', 'created_at',
            ],
            'updatable_fields' => [],
        ],
    ];

    /**
     * Get catalog entry for a registered entity key.
     *
     * @return array<string, mixed>|null
     */
    public static function getEntityDefinition(string $entity): ?array {
        return self::ENTITY_CATALOG[$entity] ?? null;
    }

    /**
     * List all registered Data Exchange entities keyed by slug.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getAllEntities(bool $includeExportOnly = true): array {
        if ($includeExportOnly) {
            return self::ENTITY_CATALOG;
        }
        return array_filter(self::ENTITY_CATALOG, static fn(array $def) => !empty($def['importable']));
    }

    public static function isSupportedEntity(string $entity): bool {
        return isset(self::ENTITY_CATALOG[$entity]);
    }

    public static function isImportableEntity(string $entity): bool {
        return !empty(self::ENTITY_CATALOG[$entity]['importable']);
    }

    /**
     * Return required AdminScopeService module permission for an entity.
     */
    public static function getRequiredModule(string $entity): string {
        return (string)(self::ENTITY_CATALOG[$entity]['module'] ?? 'system');
    }

    /**
     * Canonical header list for an entity.
     *
     * @return array<int, string>
     */
    public static function getEntityHeaders(string $entity): array {
        return self::ENTITY_CATALOG[$entity]['headers'] ?? [];
    }

    /**
     * Validate a single extended-entity row using declarative rules + entity-specific guards.
     *
     * @param array<string, mixed> $clean Trimmed row values
     * @return array{valid: bool, errors: array<int, string>, data: array<string, mixed>}
     */
    protected static function validateExtendedRow(string $entity, array $clean, int $rowNum): array {
        $def = self::ENTITY_CATALOG[$entity] ?? null;
        if ($def === null) {
            return ['valid' => false, 'errors' => ["Row {$rowNum}: Unsupported entity type '{$entity}'."], 'data' => $clean];
        }
        if (!empty($def['export_only'])) {
            return ['valid' => false, 'errors' => ["Row {$rowNum}: Entity '{$entity}' is export-only."], 'data' => $clean];
        }

        $rules = $def['rules'] ?? [];
        $errors = [];

        foreach (($rules['required'] ?? []) as $req) {
            if (!isset($clean[$req]) || trim((string)$clean[$req]) === '') {
                $errors[] = "Row {$rowNum}: '{$req}' is required.";
            }
        }

        foreach (($rules['required_any'] ?? []) as $group) {
            $satisfied = false;
            foreach ($group as $candidate) {
                if (isset($clean[$candidate]) && trim((string)$clean[$candidate]) !== '') {
                    $satisfied = true;
                    break;
                }
            }
            if (!$satisfied) {
                $errors[] = "Row {$rowNum}: Provide at least one of: " . implode(', ', $group) . '.';
            }
        }

        foreach (($rules['max_len'] ?? []) as $col => $maxLen) {
            if (isset($clean[$col]) && $clean[$col] !== '' && mb_strlen((string)$clean[$col], 'UTF-8') > $maxLen) {
                $errors[] = "Row {$rowNum}: '{$col}' exceeds maximum length of {$maxLen} characters.";
            }
        }

        foreach (($rules['emails'] ?? []) as $col) {
            if (!empty($clean[$col])) {
                $clean[$col] = strtolower(trim((string)$clean[$col]));
                if (!filter_var($clean[$col], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = "Row {$rowNum}: Invalid email in '{$col}' ('{$clean[$col]}').";
                }
            }
        }

        foreach (($rules['urls'] ?? []) as $col) {
            if (!empty($clean[$col])) {
                $u = trim((string)$clean[$col]);
                if (preg_match('/[\r\n]/', $u) || preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $u)) {
                    $errors[] = "Row {$rowNum}: Unsafe or malformed URL/path in '{$col}'.";
                } elseif (preg_match('/^([a-zA-Z][a-zA-Z0-9+\-.]*):/', $u, $sm) && (!in_array(strtolower($sm[1]), ['http', 'https'], true) || !filter_var($u, FILTER_VALIDATE_URL))) {
                    $errors[] = "Row {$rowNum}: '{$col}' must be a relative path or valid http(s) URL.";
                } else {
                    $clean[$col] = $u;
                }
            }
        }

        foreach (($rules['enums'] ?? []) as $col => $allowed) {
            if (isset($clean[$col]) && $clean[$col] !== '') {
                $val = strtolower(trim((string)$clean[$col]));
                if (!in_array($val, $allowed, true)) {
                    $errors[] = "Row {$rowNum}: Invalid '{$col}' ('{$clean[$col]}'). Allowed: " . implode(', ', $allowed) . '.';
                } else {
                    $clean[$col] = $val;
                }
            }
        }

        foreach (($rules['ints'] ?? []) as $col => [$minV, $maxV]) {
            if (isset($clean[$col]) && $clean[$col] !== '') {
                if (!is_numeric($clean[$col]) || (int)$clean[$col] != (float)$clean[$col]) {
                    $errors[] = "Row {$rowNum}: '{$col}' must be an integer.";
                } else {
                    $iv = (int)$clean[$col];
                    if ($iv < $minV || $iv > $maxV) {
                        $errors[] = "Row {$rowNum}: '{$col}' must be between {$minV} and {$maxV}.";
                    }
                    $clean[$col] = (string)$iv;
                }
            }
        }

        foreach (($rules['decimals'] ?? []) as $col => [$minV, $maxV]) {
            if (isset($clean[$col]) && $clean[$col] !== '') {
                if (!is_numeric($clean[$col])) {
                    $errors[] = "Row {$rowNum}: '{$col}' must be numeric.";
                } else {
                    $fv = (float)$clean[$col];
                    if ($fv < $minV || $fv > $maxV) {
                        $errors[] = "Row {$rowNum}: '{$col}' must be between {$minV} and {$maxV}.";
                    }
                }
            }
        }

        foreach (($rules['booleans'] ?? []) as $col) {
            if (isset($clean[$col]) && $clean[$col] !== '') {
                $rawB = strtolower(trim((string)$clean[$col]));
                if (in_array($rawB, ['1', 'true', 'yes', 'y', 'active'], true)) {
                    $clean[$col] = '1';
                } elseif (in_array($rawB, ['0', 'false', 'no', 'n', 'inactive'], true)) {
                    $clean[$col] = '0';
                } else {
                    $errors[] = "Row {$rowNum}: '{$col}' must be 1/0 or true/false.";
                }
            }
        }

        // Entity-specific extra integrity checks
        if ($entity === 'locations' && !empty($clean['pincode'])) {
            $pin = trim((string)$clean['pincode']);
            if (!preg_match('/^[A-Za-z0-9\- ]{3,10}$/', $pin)) {
                $errors[] = "Row {$rowNum}: Invalid 'pincode' format '{$pin}'.";
            }
        }
        if ($entity === 'companies' && !empty($clean['phone'])) {
            $digits = preg_replace('/[^0-9]/', '', (string)$clean['phone']) ?? '';
            if (strlen($digits) < 7 || strlen($digits) > 15) {
                $errors[] = "Row {$rowNum}: Company 'phone' must contain 7 to 15 digits.";
            }
        }
        if ($entity === 'redirects' && !empty($clean['source_url']) && !empty($clean['target_url'])) {
            if (rtrim($clean['source_url'], '/') === rtrim($clean['target_url'], '/')) {
                $errors[] = "Row {$rowNum}: Redirect 'source_url' and 'target_url' cannot point to the exact same path.";
            }
        }
        if ($entity === 'job_alerts') {
            $hasCriteria = false;
            foreach (['keywords', 'state_name', 'district_name', 'category_name', 'job_type', 'work_type'] as $ck) {
                if (!empty($clean[$ck])) {
                    $hasCriteria = true;
                    break;
                }
            }
            if (!$hasCriteria) {
                $errors[] = "Row {$rowNum}: Provide at least one alert filter (keywords, state_name, district_name, category_name, job_type, or work_type).";
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'data' => $clean,
        ];
    }

    /**
     * Build sample rows (inclusive of realistic UTF-8 / Hindi example where applicable) for templates & samples.
     *
     * @return array<int, array<int, string|int|float>>
     */
    protected static function getExtendedSampleRows(string $entity): array {
        return match ($entity) {
            'companies' => [
                ['TechCraft Solutions Pvt Ltd', 'TechCraft Solutions Private Limited', 'company', 'techcraft-solutions', 'hr@techcraft.example.com', '+919876543210', 'Software Engineering', 'https://techcraft.example.com', 'Bengaluru', '120', '2019', 'Bengaluru', 'Karnataka', 'India', 'Indiranagar 100ft Rd', '560038', 'Enterprise cloud product team', 'Build resilient software', 'Hybrid & open', 'Health insurance, ESOPs', '1', 'active', '1'],
            ],
            'applications' => [
                ['senior-backend-engineer', 'EXT-1001', 'Senior Backend Engineer', 'TechNova Systems Pvt Ltd', 'candidate@example.com', 'shortlisted', 'Strong PHP/MySQL architecture skills', '5', '1800000.00', 'Excited to contribute cleanly.', '', '2026-12-01 10:30:00'],
            ],
            'categories' => [
                ['Software Engineering', 'software-engineering', '', 'fa-code', '10', '1'],
                ['Backend Development', 'backend-development', 'software-engineering', 'fa-server', '11', '1'],
            ],
            'locations' => [
                ['India', 'Maharashtra', 'Pune', 'Haveli', 'Kothrud', '411038'],
                ['India', 'Maharashtra', 'Pune', 'Haveli', 'Baner', '411045'],
            ],
            'blogs' => [
                ['नौकरी इंटरव्यू की तैयारी कैसे करें', 'interview-prep-guide-hi', 'Career Advice', 'Practical tips for engineering interviews.', '<p>Structured guide covering DSA, PHP architecture, and system design.</p>', 'career,interview,php', '', '', 'published', 'Interview Guide', 'Prepare for technical hiring rounds.'],
            ],
            'blog_categories' => [
                ['Career Advice', 'career-advice'],
                ['Hiring Trends', 'hiring-trends'],
            ],
            'faqs' => [
                ['How do I reset my password?', 'Click Forgot Password on the login page to receive a secure reset link.', 'Account & Security', '10', '1'],
            ],
            'faq_categories' => [
                ['Account & Security', 'account-security'],
                ['Employer Billing', 'employer-billing'],
            ],
            'pages' => [
                ['Privacy Notice', 'privacy-notice', 'Updated for 2026', 'v2.0', '<p>Your personal data is protected under strict encryption policies.</p>', 'Privacy Notice', 'Read our privacy commitments.', 'published', '20'],
            ],
            'menus' => [
                ['header_primary', 'Find Jobs', '/jobs', 'fa-briefcase', '1', '1', 'all'],
                ['footer_col_1', 'Companies', '/companies', 'fa-building', '2', '1', 'all'],
            ],
            'plans' => [
                ['Growth Recruiter', 'growth-recruiter', 'Growth Plan', 'Ideal for scaling teams.', '2999.00', '30', '25', '250', '5', '2', '5', '25 Job Posts|250 Resume Views|Priority Listing', '1', '1', '20'],
            ],
            'email_templates' => [
                ['welcome_recruiter', 'welcome-recruiter', 'Recruiter Welcome Email', 'Welcome to {{site_name}}', '<p>Hello {{name}}, your employer workspace is active.</p>', 'site_name,name,login_url', '1'],
            ],
            'seo_page_metadata' => [
                ['/jobs', 'Browse Verified Jobs', 'dynamic', 'Latest Jobs in India | Job Portal', 'Explore verified full-time, hybrid and remote opportunities.', 'verified jobs india', 'remote jobs,it jobs', '/jobs', 'index, follow', 'Browse Latest Jobs', 'Discover curated job openings.', '', 'summary_large_image', 'Browse Latest Jobs', 'Discover curated openings.', '', '1'],
            ],
            'redirects' => [
                ['/old-careers-page', '/jobs', '301'],
            ],
            'job_alerts' => [
                ['candidate@example.com', 'PHP Laravel', 'Maharashtra', 'Pune', 'Software Engineering', 'full_time', 'hybrid', '800000', 'daily', '1', '60'],
            ],
            'contact_messages' => [
                ['1', 'Amit Kulkarni', 'amit@example.com', '+919876543210', 'Account verification help', 'Please verify my employer profile.', 'new', 'support', 'normal', '', '', '', '2026-12-01 09:00:00'],
            ],
            'reports' => [
                ['1', 'RPT-202612-001', 'reporter@example.com', 'job', '42', '', 'Sample Corp', 'Sample Role', 'spam', 'Duplicate solicitation reported', 'pending', 'none', 'target_only', '', '', '0', '', '2026-12-01 12:00:00'],
            ],
            default => [],
        };
    }
}
