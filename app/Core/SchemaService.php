<?php
/**
 * NexHire - Schema.org JSON-LD Structured Data Engine
 * Generates verified, standard-compliant schema markup for Google Rich Results,
 * Google for Jobs, Organization Knowledge Graphs, and Breadcrumbs.
 */

class SchemaService {

    /**
     * Cache for schema settings
     */
    protected static ?array $settingsCache = null;

    /**
     * Check if a specific schema type is enabled
     */
    public static function isEnabled(string $type): bool {
        $settings = self::getSettings();
        if (!array_key_exists($type, $settings)) {
            return $type === 'faq';
        }
        return !empty($settings[$type]['is_enabled']);
    }

    /**
     * Get settings for all schema types
     */
    public static function getSettings(): array {
        if (self::$settingsCache !== null) {
            return self::$settingsCache;
        }

        try {
            $db = getDB();
            $rows = $db->query("SELECT schema_type, is_enabled, config_data FROM seo_schema_settings")->fetchAll(PDO::FETCH_ASSOC);
            $settings = [];
            foreach ($rows as $r) {
                $settings[$r['schema_type']] = [
                    'is_enabled' => (bool)$r['is_enabled'],
                    'config' => !empty($r['config_data']) ? json_decode($r['config_data'], true) : []
                ];
            }
            self::$settingsCache = $settings;
            return $settings;
        } catch (\Throwable $e) {
            error_log('SchemaService::getSettings failed: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Generate WebSite Schema with Sitelinks Search Box
     */
    public static function getWebSiteSchema(): array {
        $siteName = getSetting('site_name', APP_NAME);
        $siteUrl = url('/');

        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $siteName,
            'url' => $siteUrl,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => [
                    '@type' => 'EntryPoint',
                    'urlTemplate' => url('/jobs?q={search_term_string}')
                ],
                'query-input' => 'required name=search_term_string'
            ]
        ];
    }

    /**
     * Generate Organization Schema
     */
    public static function getOrganizationSchema(): array {
        $siteName = getSetting('site_name', APP_NAME);
        $siteUrl = url('/');
        $logo = getSetting('site_logo');
        $logoUrl = !empty($logo) ? getSettingMediaUrl($logo) : asset('images/og-share.webp');

        $siteSlug = preg_replace('/[^a-z0-9]+/i', '', strtolower((string)$siteName)) ?: 'portal';

        $cleanSocial = static function (string $key): string {
            $raw = getSetting($key, '');
            return function_exists('cleanSocialProfileUrl') ? cleanSocialProfileUrl($raw) : trim((string) $raw);
        };
        $contactPhone = trim((string) getSetting('contact_phone', ''));
        $contactPoint = [
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'email' => function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', 'support@' . $siteSlug . '.com'),
        ];
        if ($contactPhone !== '') {
            $contactPoint['telephone'] = $contactPhone;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => $siteName,
            'url' => $siteUrl,
            'logo' => $logoUrl,
            'sameAs' => array_values(array_filter([
                $cleanSocial('social_facebook'),
                $cleanSocial('social_twitter'),
                $cleanSocial('social_linkedin'),
            ], static fn($v) => $v !== '')),
            'contactPoint' => $contactPoint,
        ];
    }

    /**
     * Generate Google for Jobs JobPosting Schema (Schema.org / Google Rich Results compliant)
     */
    public static function getJobPostingSchema(array $job): array {
        $title = $job['title'] ?? 'Job Opening';
        $desc = self::stripHtmlSafely($job['description'] ?? '');
        $datePosted = !empty($job['created_at']) ? date('c', strtotime($job['created_at'])) : date('c');
        $rawDeadline = trim((string)($job['deadline'] ?? ''));
        if ($rawDeadline !== '') {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDeadline)) {
                $rawDeadline .= ' 23:59:59';
            }
            $validThrough = date('c', strtotime($rawDeadline));
        } else {
            $validThrough = date('c', strtotime('+60 days'));
        }
        
        $companyName = $job['company_name'] ?? getSetting('site_name', APP_NAME);
        $location = $job['city'] ?? ($job['location_text'] ?? ($job['location'] ?? 'India'));
        $workType = strtolower(trim((string)($job['work_type'] ?? '')));
        $jobType = strtolower(trim((string)($job['job_type'] ?? ($job['employment_type'] ?? 'full_time'))));
        $isRemote = !empty($job['is_remote']) || $workType === 'remote' || $jobType === 'remote' || str_contains(strtolower($location), 'remote');

        $mappedEmpType = match($jobType) {
            'part_time', 'part-time', 'part time' => 'PART_TIME',
            'contract', 'contractor', 'freelance' => 'CONTRACTOR',
            'internship', 'intern' => 'INTERN',
            'temporary', 'temp' => 'TEMPORARY',
            'per_diem', 'per diem' => 'PER_DIEM',
            default => 'FULL_TIME'
        };

        $org = [
            '@type' => 'Organization',
            'name' => $companyName,
            'sameAs' => !empty($job['company_website']) ? $job['company_website'] : url('/')
        ];
        $companyLogo = $job['company_logo'] ?? ($job['logo_path'] ?? null);
        if (!empty($companyLogo)) {
            $logoUrl = (str_starts_with($companyLogo, 'http://') || str_starts_with($companyLogo, 'https://'))
                ? $companyLogo 
                : getSettingMediaUrl($companyLogo);
            $org['logo'] = $logoUrl;
        }

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $title,
            'description' => $desc,
            'directApply' => true,
            'identifier' => [
                '@type' => 'PropertyValue',
                'name' => $companyName,
                'value' => (string)($job['id'] ?? '')
            ],
            'datePosted' => $datePosted,
            'validThrough' => $validThrough,
            'employmentType' => $mappedEmpType,
            'hiringOrganization' => $org,
            'jobLocation' => [
                '@type' => 'Place',
                'address' => [
                    '@type' => 'PostalAddress',
                    'addressLocality' => $location,
                    'addressRegion' => $job['state_name'] ?? ($job['state'] ?? 'India'),
                    'addressCountry' => 'IN'
                ]
            ]
        ];

        if (!empty($job['pincode']) || !empty($job['postal_code'])) {
            $schema['jobLocation']['address']['postalCode'] = (string)($job['pincode'] ?? $job['postal_code']);
        }

        if (!empty($job['category_name'])) {
            $schema['occupationalCategory'] = $job['category_name'];
        }

        // Add salary if present (supports salary_min/salary_max and min_salary/max_salary)
        $salMin = $job['salary_min'] ?? ($job['min_salary'] ?? null);
        $salMax = $job['salary_max'] ?? ($job['max_salary'] ?? null);
        if (!empty($salMin) || !empty($salMax)) {
            $min = (float)($salMin ?? $salMax);
            $max = (float)($salMax ?? $salMin);
            $period = strtoupper($job['salary_period'] ?? 'YEAR');
            $unit = in_array($period, ['MONTH', 'MONTHLY']) ? 'MONTH' : (in_array($period, ['HOUR', 'HOURLY']) ? 'HOUR' : 'YEAR');
            $schema['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => $job['currency'] ?? (function_exists('currencyCode') ? currencyCode() : 'INR'),
                'value' => [
                    '@type' => 'QuantitativeValue',
                    'minValue' => $min,
                    'maxValue' => $max,
                    'unitText' => $unit
                ]
            ];
        }

        // Telecommute / remote flag & applicantLocationRequirements
        if ($isRemote) {
            $schema['jobLocationType'] = 'TELECOMMUTE';
            $schema['applicantLocationRequirements'] = [
                '@type' => 'Country',
                'name' => 'India'
            ];
        }

        $rawExp = $job['experience_min'] ?? ($job['experience_required'] ?? ($job['min_experience'] ?? null));
        if ($rawExp !== null && $rawExp !== '') {
            $schema['experienceRequirements'] = [
                '@type' => 'OccupationalExperienceRequirements',
                'monthsOfExperience' => is_numeric($rawExp) ? ((int)$rawExp * 12) : 0
            ];
        }

        return $schema;
    }

    /**
     * Generate Article / BlogPosting Schema
     */
    public static function getArticleSchema(array $blog): array {
        $title = $blog['title'] ?? '';
        $desc = self::stripHtmlSafely($blog['excerpt'] ?? $blog['content'] ?? '');
        $datePublished = !empty($blog['created_at']) ? date('c', strtotime($blog['created_at'])) : date('c');
        $dateModified = !empty($blog['updated_at']) ? date('c', strtotime($blog['updated_at'])) : $datePublished;
        $authorName = $blog['author_name'] ?? getSetting('site_name', APP_NAME);
        $blogImgRaw = trim((string)($blog['image_path'] ?? ($blog['featured_image'] ?? '')));
        if ($blogImgRaw !== '') {
            $imageUrl = str_starts_with($blogImgRaw, 'http://') || str_starts_with($blogImgRaw, 'https://')
                ? $blogImgRaw
                : (function_exists('getSettingMediaUrl') ? getSettingMediaUrl($blogImgRaw) : asset(ltrim($blogImgRaw, '/')));
        } else {
            $imageUrl = asset('images/og-share.webp');
        }

        $authorSameAs = array_values(array_filter([
            $blog['author_linkedin'] ?? null,
            $blog['author_github'] ?? null,
            $blog['author_website'] ?? null,
        ]));
        $authorObj = [
            '@type' => 'Person',
            'name' => $authorName
        ];
        if (!empty($blog['author_job_title'])) {
            $authorObj['jobTitle'] = $blog['author_job_title'];
        }
        if (!empty($blog['author_bio'])) {
            $authorObj['description'] = $blog['author_bio'];
        }
        if (!empty($authorSameAs)) {
            $authorObj['sameAs'] = $authorSameAs;
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'headline' => $title,
            'description' => mb_strimwidth($desc, 0, 200, '...'),
            'image' => [$imageUrl],
            'datePublished' => $datePublished,
            'dateModified' => $dateModified,
            'author' => $authorObj,
            'publisher' => [
                '@type' => 'Organization',
                'name' => getSetting('site_name', APP_NAME),
                'logo' => [
                    '@type' => 'ImageObject',
                    'url' => (function_exists('getSetting') && getSetting('site_logo')) ? (function_exists('getSettingMediaUrl') ? getSettingMediaUrl(getSetting('site_logo')) : asset(ltrim(getSetting('site_logo'), '/'))) : asset('images/og-share.webp')
                ]
            ],
            'mainEntityOfPage' => [
                '@type' => 'WebPage',
                '@id' => url('/blogs/' . ($blog['slug'] ?? ''))
            ]
        ];
    }

    /**
     * Generate BreadcrumbList Schema
     */
    public static function getBreadcrumbSchema(array $crumbs): array {
        $items = [];
        $pos = 1;
        foreach ($crumbs as $c) {
            $items[] = [
                '@type' => 'ListItem',
                'position' => $pos++,
                'name' => $c['name'],
                'item' => $c['url']
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $items
        ];
    }

    /**
     * Generate FAQPage Schema
     */
    public static function getFaqSchema(array $faqs): array {
        $entities = [];
        foreach ($faqs as $f) {
            if (!empty($f['question']) && !empty($f['answer'])) {
                $entities[] = [
                    '@type' => 'Question',
                    'name' => self::stripHtmlSafely($f['question'] ?? ''),
                    'acceptedAnswer' => [
                        '@type' => 'Answer',
                        'text' => self::stripHtmlSafely($f['answer'] ?? '')
                    ]
                ];
            }
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $entities
        ];
    }

    /**
     * Strip HTML tags safely while removing complete script/style tag bodies first.
     */
    private static function stripHtmlSafely(?string $html): string {
        $raw = (string)$html;
        if ($raw === '') {
            return '';
        }
        $noExec = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $raw);
        $plain = html_entity_decode(strip_tags((string)$noExec), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string)preg_replace('/\s+/', ' ', $plain));
    }

    /**
     * Render HTML script tags for schema JSON-LD
     */
    public static function renderHtml(array $schema): string {
        if (empty($schema)) return '';
        $json = json_encode(
            $schema,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        return '<script type="application/ld+json">' . PHP_EOL . $json . PHP_EOL . '</script>' . PHP_EOL;
    }
}
