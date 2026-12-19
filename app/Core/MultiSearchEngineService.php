<?php
/**
 * NexHire - Multi-Search-Engine & AI Discovery Platform Service
 * 
 * Supports 16 Search Engines & AI Platforms:
 * - 12 Global Engines: Google, Bing, Yahoo, DuckDuckGo, Brave, Yandex, Baidu, Naver, Ecosia, Qwant, AOL, Startpage
 * - 4 AI Platforms: Perplexity, ChatGPT Search, Microsoft Copilot, Google Gemini
 * 
 * Fully manages Webmaster APIs, IndexNow Protocol (Bing, Yandex, Naver), 
 * Baidu Link Push, XML Sitemap discovery, and AI bot discovery standards (llms.txt).
 */

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/SeoService.php';

class MultiSearchEngineService {

    /**
     * Complete Registry of all 16 Search Engines & AI Discovery Platforms
     */
    public static function getPlatformDefinitions(): array {
        return [
            // =================================================================
            // 1. GLOBAL SEARCH ENGINES (12)
            // =================================================================
            'google' => [
                'id' => 'google',
                'name' => 'Google',
                'full_name' => 'Google Search Console',
                'category' => 'global',
                'icon_class' => 'fab fa-google',
                'brand_color' => '#ea4335',
                'brand_bg' => 'rgba(234, 67, 53, 0.12)',
                'discovery_type' => 'direct_api',
                'discovery_label' => 'Official Webmaster API',
                'integration_availability' => 'Official REST API & Verification Meta Tag',
                'indexing_data_support' => 'Full GSC Property Inspection & Clicks/Impressions API',
                'market_share' => '91.4% Global',
                'partner_engine' => null,
                'verification_key' => 'seo_google_verification',
                'verification_tag_name' => 'google-site-verification',
                'supports_indexnow' => false,
                'supports_sitemap_ping' => true,
                'supports_api' => true,
                'setup_guide' => 'Add your property in Google Search Console, copy the HTML Tag verification code, paste it below, and click Save.',
                'portal_url' => 'https://search.google.com/search-console'
            ],
            'bing' => [
                'id' => 'bing',
                'name' => 'Microsoft Bing',
                'full_name' => 'Microsoft Bing Webmaster Tools',
                'category' => 'global',
                'icon_class' => 'fab fa-microsoft',
                'brand_color' => '#00a4ef',
                'brand_bg' => 'rgba(0, 164, 239, 0.12)',
                'discovery_type' => 'indexnow_api',
                'discovery_label' => 'IndexNow & Webmaster API',
                'integration_availability' => 'Official JSON-RPC API & IndexNow Protocol',
                'indexing_data_support' => 'Full Bing Webmaster API & IndexNow Real-Time Telemetry',
                'market_share' => '3.4% Global (Powers Yahoo & DuckDuckGo)',
                'partner_engine' => null,
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => true,
                'supports_api' => true,
                'setup_guide' => 'Add your site in Bing Webmaster Tools, paste your msvalidate.01 code below, or use instant IndexNow synchronization.',
                'portal_url' => 'https://www.bing.com/webmasters'
            ],
            'yahoo' => [
                'id' => 'yahoo',
                'name' => 'Yahoo Search',
                'full_name' => 'Yahoo Search (Powered by Bing)',
                'category' => 'global',
                'icon_class' => 'fab fa-yahoo',
                'brand_color' => '#6001d2',
                'brand_bg' => 'rgba(96, 1, 210, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Powered by Bing Index',
                'integration_availability' => 'Automated via Bing Partnership Alliance',
                'indexing_data_support' => 'Syndicated through Bing Webmaster search telemetry',
                'market_share' => '1.3% Global',
                'partner_engine' => 'Microsoft Bing',
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true, // Propagates via Bing IndexNow
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Yahoo Search uses Microsoft Bing’s search index alliance. Verifying your site on Bing Webmaster Tools and using IndexNow automatically indexes your URLs on Yahoo.',
                'portal_url' => 'https://search.yahoo.com'
            ],
            'duckduckgo' => [
                'id' => 'duckduckgo',
                'name' => 'DuckDuckGo',
                'full_name' => 'DuckDuckGo Privacy Search',
                'category' => 'global',
                'icon_class' => 'fas fa-shield-alt',
                'brand_color' => '#de5833',
                'brand_bg' => 'rgba(222, 88, 51, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Bing Index + DuckDuckBot',
                'integration_availability' => 'Automated via IndexNow & Bing Search Feed',
                'indexing_data_support' => 'Privacy engine: Aggregate telemetry via Bing Webmaster',
                'market_share' => '0.8% Global (Privacy Leader)',
                'partner_engine' => 'Microsoft Bing + DDGBot Crawler',
                'verification_key' => null,
                'verification_tag_name' => null,
                'supports_indexnow' => true, // DuckDuckGo is a founding partner of IndexNow via Bing
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'DuckDuckGo indexes websites through its DuckDuckBot crawler, sitemap discovery in robots.txt, and its direct search alliance with Microsoft Bing. Submitting via IndexNow automatically reaches DuckDuckGo.',
                'portal_url' => 'https://duckduckgo.com'
            ],
            'brave' => [
                'id' => 'brave',
                'name' => 'Brave Search',
                'full_name' => 'Brave Independent Search Index',
                'category' => 'global',
                'icon_class' => 'fab fa-brave',
                'brand_color' => '#fb542b',
                'brand_bg' => 'rgba(251, 84, 43, 0.12)',
                'discovery_type' => 'independent_index',
                'discovery_label' => 'Independent Index + Bravebot',
                'integration_availability' => 'Sitemap discovery & Bravebot Crawler',
                'indexing_data_support' => 'Independent Brave Index (Web Discovery Project)',
                'market_share' => 'Fastest Growing Privacy Search',
                'partner_engine' => null,
                'verification_key' => null,
                'verification_tag_name' => null,
                'supports_indexnow' => false,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Brave operates 100% independent indexing via Bravebot. Ensure Bravebot is allowed in your robots.txt and sitemap.xml is linked. Brave Web Discovery Project automatically indexes high-traffic URLs.',
                'portal_url' => 'https://search.brave.com'
            ],
            'yandex' => [
                'id' => 'yandex',
                'name' => 'Yandex',
                'full_name' => 'Yandex Webmaster',
                'category' => 'global',
                'icon_class' => 'fab fa-yandex',
                'brand_color' => '#fc3f1d',
                'brand_bg' => 'rgba(252, 63, 29, 0.12)',
                'discovery_type' => 'indexnow_api',
                'discovery_label' => 'IndexNow & Yandex Webmaster',
                'integration_availability' => 'Official IndexNow Endpoint & Webmaster API',
                'indexing_data_support' => 'Yandex Webmaster Indexing API & IndexNow Feed',
                'market_share' => '#1 in Eastern Europe / 60%+ RU',
                'partner_engine' => null,
                'verification_key' => 'seo_yandex_verification',
                'verification_tag_name' => 'yandex-verification',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => true,
                'supports_api' => true,
                'setup_guide' => 'Yandex is a core IndexNow co-founder. Enter your yandex-verification code below and URLs submitted via IndexNow are processed immediately.',
                'portal_url' => 'https://webmaster.yandex.com'
            ],
            'baidu' => [
                'id' => 'baidu',
                'name' => 'Baidu',
                'full_name' => 'Baidu Ziyuan Webmaster',
                'category' => 'global',
                'icon_class' => 'fas fa-paw',
                'brand_color' => '#2932e1',
                'brand_bg' => 'rgba(41, 50, 225, 0.12)',
                'discovery_type' => 'token_api',
                'discovery_label' => 'Baidu Link Push Token API',
                'integration_availability' => 'Baidu Real-Time Token Push API',
                'indexing_data_support' => 'Baidu Ziyuan Spider Link Push & Quota Reporting',
                'market_share' => '#1 in China / 65%+ CN',
                'partner_engine' => null,
                'verification_key' => 'seo_baidu_verification',
                'verification_tag_name' => 'baidu-site-verification',
                'supports_indexnow' => false,
                'supports_sitemap_ping' => false,
                'supports_api' => true,
                'setup_guide' => 'Register with Baidu Ziyuan (ziyuan.baidu.com), enter your site verification token and API push token to enable instant link pushing to Baiduspider.',
                'portal_url' => 'https://ziyuan.baidu.com'
            ],
            'naver' => [
                'id' => 'naver',
                'name' => 'Naver',
                'full_name' => 'Naver Search Advisor',
                'category' => 'global',
                'icon_class' => 'fas fa-compass',
                'brand_color' => '#03c75a',
                'brand_bg' => 'rgba(3, 199, 90, 0.12)',
                'discovery_type' => 'indexnow_api',
                'discovery_label' => 'IndexNow & Search Advisor',
                'integration_availability' => 'Official IndexNow Endpoint & Search Advisor',
                'indexing_data_support' => 'Naver Search Advisor & IndexNow Yeti Crawler',
                'market_share' => '#1 in South Korea / 58%+ KR',
                'partner_engine' => null,
                'verification_key' => 'seo_naver_verification',
                'verification_tag_name' => 'naver-site-verification',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => false,
                'supports_api' => true,
                'setup_guide' => 'Naver officially supports IndexNow. Register on Naver Search Advisor, paste your naver-site-verification tag below, and IndexNow sends updates straight to Yeti crawler.',
                'portal_url' => 'https://searchadvisor.naver.com'
            ],
            'ecosia' => [
                'id' => 'ecosia',
                'name' => 'Ecosia',
                'full_name' => 'Ecosia Tree-Planting Search',
                'category' => 'global',
                'icon_class' => 'fas fa-tree',
                'brand_color' => '#008a44',
                'brand_bg' => 'rgba(0, 138, 68, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Powered by Bing Index',
                'integration_availability' => 'Automated via Bing Partnership Alliance',
                'indexing_data_support' => 'Syndicated through Bing Webmaster search telemetry',
                'market_share' => 'Popular Green Search Engine',
                'partner_engine' => 'Microsoft Bing',
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Ecosia search results are completely powered by Microsoft Bing. Keeping your Bing verification active and using IndexNow ensures immediate coverage on Ecosia.',
                'portal_url' => 'https://www.ecosia.org'
            ],
            'qwant' => [
                'id' => 'qwant',
                'name' => 'Qwant',
                'full_name' => 'Qwant European Privacy Search',
                'category' => 'global',
                'icon_class' => 'fas fa-globe-europe',
                'brand_color' => '#5c6ac4',
                'brand_bg' => 'rgba(92, 106, 196, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Bing Index + Qwantify',
                'integration_availability' => 'Automated via Bing Index & Sitemap',
                'indexing_data_support' => 'Bing Index Telemetry + Qwantify Crawler Logs',
                'market_share' => 'European EU Privacy Search',
                'partner_engine' => 'Microsoft Bing + Qwantify Crawler',
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Qwant uses Bing’s index supplemented by its own Qwantify web crawler. Sitemap discovery in robots.txt and Bing IndexNow keep your pages updated on Qwant.',
                'portal_url' => 'https://www.qwant.com'
            ],
            'aol' => [
                'id' => 'aol',
                'name' => 'AOL Search',
                'full_name' => 'AOL Search (Yahoo/Bing Network)',
                'category' => 'global',
                'icon_class' => 'fas fa-envelope-open-text',
                'brand_color' => '#313131',
                'brand_bg' => 'rgba(49, 49, 49, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Powered by Bing Index',
                'integration_availability' => 'Automated via Bing Partnership Alliance',
                'indexing_data_support' => 'Syndicated through Bing Webmaster search telemetry',
                'market_share' => 'Legacy US Search Portal',
                'partner_engine' => 'Microsoft Bing',
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'AOL Search syndicates all organic search results from Microsoft Bing. No separate registration is required; indexing is handled via Bing Webmaster tools.',
                'portal_url' => 'https://search.aol.com'
            ],
            'startpage' => [
                'id' => 'startpage',
                'name' => 'Startpage',
                'full_name' => 'Startpage Private Search',
                'category' => 'global',
                'icon_class' => 'fas fa-user-secret',
                'brand_color' => '#2752e7',
                'brand_bg' => 'rgba(39, 82, 231, 0.12)',
                'discovery_type' => 'partner_index',
                'discovery_label' => 'Google Index Syndication',
                'integration_availability' => 'Automated via Google Search Console',
                'indexing_data_support' => 'Google Index Syndication (Exact match with GSC)',
                'market_share' => 'World’s Most Private Search Engine',
                'partner_engine' => 'Google Search Index',
                'verification_key' => 'seo_google_verification',
                'verification_tag_name' => 'google-site-verification',
                'supports_indexnow' => false,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Startpage delivers real Google search results in privacy. Any URL successfully indexed by Google Search Console is automatically discoverable on Startpage.',
                'portal_url' => 'https://www.startpage.com'
            ],

            // =================================================================
            // 2. AI SEARCH & DISCOVERY PLATFORMS (4)
            // =================================================================
            'perplexity' => [
                'id' => 'perplexity',
                'name' => 'Perplexity AI',
                'full_name' => 'Perplexity AI Conversational Search',
                'category' => 'ai',
                'icon_class' => 'fas fa-brain',
                'brand_color' => '#20b2aa',
                'brand_bg' => 'rgba(32, 178, 170, 0.12)',
                'discovery_type' => 'ai_crawler',
                'discovery_label' => 'PerplexityBot & llms.txt',
                'integration_availability' => 'Autonomous AI Discovery (/llms.txt standard)',
                'indexing_data_support' => 'AI Citations & PerplexityBot crawl logs',
                'market_share' => 'Top AI Answer Engine',
                'partner_engine' => 'PerplexityBot Crawler',
                'verification_key' => null,
                'verification_tag_name' => null,
                'supports_indexnow' => false,
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'Perplexity crawls websites via PerplexityBot to generate AI citations. We provide the public llms.txt standard and allow PerplexityBot in robots.txt.',
                'portal_url' => 'https://www.perplexity.ai'
            ],
            'chatgpt_search' => [
                'id' => 'chatgpt_search',
                'name' => 'ChatGPT Search',
                'full_name' => 'ChatGPT Search (OpenAI OAI-SearchBot)',
                'category' => 'ai',
                'icon_class' => 'fas fa-robot',
                'brand_color' => '#10a37f',
                'brand_bg' => 'rgba(16, 163, 127, 0.12)',
                'discovery_type' => 'ai_crawler',
                'discovery_label' => 'OAI-SearchBot & Bing Index',
                'integration_availability' => 'Autonomous AI Crawler & IndexNow Feed',
                'indexing_data_support' => 'OAI-SearchBot citations & Bing AI search feed',
                'market_share' => '200M+ Weekly Active Users',
                'partner_engine' => 'OpenAI GPTBot + Bing Alliance',
                'verification_key' => null,
                'verification_tag_name' => null,
                'supports_indexnow' => true, // Benefits from Bing real-time feed
                'supports_sitemap_ping' => false,
                'supports_api' => false,
                'setup_guide' => 'ChatGPT Search uses OAI-SearchBot for real-time citations and leverages Bing’s search index. Allowing OAI-SearchBot and using IndexNow makes your jobs visible to ChatGPT.',
                'portal_url' => 'https://chatgpt.com'
            ],
            'microsoft_copilot' => [
                'id' => 'microsoft_copilot',
                'name' => 'Microsoft Copilot',
                'full_name' => 'Microsoft Copilot Search & Answers',
                'category' => 'ai',
                'icon_class' => 'fas fa-bolt',
                'brand_color' => '#0078d4',
                'brand_bg' => 'rgba(0, 120, 212, 0.12)',
                'discovery_type' => 'ai_crawler',
                'discovery_label' => 'Bing Index + Real-Time IndexNow',
                'integration_availability' => 'Official Bing Core AI Pipeline',
                'indexing_data_support' => 'Real-time Bing Grounding & IndexNow Feed',
                'market_share' => 'Built into Windows, Edge & Office',
                'partner_engine' => 'Microsoft Bing AI Core',
                'verification_key' => 'seo_bing_verification',
                'verification_tag_name' => 'msvalidate.01',
                'supports_indexnow' => true,
                'supports_sitemap_ping' => true,
                'supports_api' => true,
                'setup_guide' => 'Microsoft Copilot directly pulls real-time ground truth from the Bing Search Index. Using IndexNow submits your URLs directly into Copilot’s retrieval pipeline.',
                'portal_url' => 'https://copilot.microsoft.com'
            ],
            'google_gemini' => [
                'id' => 'google_gemini',
                'name' => 'Google Gemini',
                'full_name' => 'Google Gemini & AI Overviews',
                'category' => 'ai',
                'icon_class' => 'fas fa-sparkles',
                'brand_color' => '#1a73e8',
                'brand_bg' => 'rgba(26, 115, 232, 0.12)',
                'discovery_type' => 'ai_crawler',
                'discovery_label' => 'Google Search Index & Overviews',
                'integration_availability' => 'Official Google Search & AI Overviews',
                'indexing_data_support' => 'Google Search Index & JobPosting Schema Graph',
                'market_share' => 'Integrated into Google AI Overviews',
                'partner_engine' => 'Googlebot & Google-Extended',
                'verification_key' => 'seo_google_verification',
                'verification_tag_name' => 'google-site-verification',
                'supports_indexnow' => false,
                'supports_sitemap_ping' => true,
                'supports_api' => true,
                'setup_guide' => 'Google Gemini retrieves authoritative sources directly from Google Search Console indexed pages and JobPosting schema. Standard indexing in GSC powers Gemini AI citations.',
                'portal_url' => 'https://gemini.google.com'
            ]
        ];
    }

    /**
     * Get all platforms merged with database configuration and live status
     */
    public static function getAllPlatforms(?string $category = null): array {
        $defs = self::getPlatformDefinitions();
        $db = getDB();

        // Fetch saved integrations
        $rows = [];
        try {
            $rows = $db->query("SELECT * FROM seo_integrations")->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            error_log("[MultiSearchEngineService]: Failed to fetch seo_integrations: " . $e->getMessage());
        }

        $savedByProvider = [];
        foreach ($rows as $r) {
            $savedByProvider[$r['provider']] = $r;
        }

        $result = [];
        foreach ($defs as $key => $platform) {
            if ($category && $platform['category'] !== $category) {
                continue;
            }

            $saved = $savedByProvider[$key] ?? null;
            $creds = !empty($saved['credentials_json']) ? json_decode($saved['credentials_json'], true) : [];

            // Check verification status from site_settings or credentials
            $isVerified = false;
            $verificationVal = '';
            if (!empty($platform['verification_key'])) {
                $verificationVal = getSetting($platform['verification_key'], $creds['verification_tag'] ?? '');
                $isVerified = !empty($verificationVal);
            } elseif ($platform['discovery_type'] === 'partner_index') {
                // E.g. Yahoo, DuckDuckGo, Ecosia use Bing/Google
                $partnerKey = str_contains((string)$platform['partner_engine'], 'Google') ? 'seo_google_verification' : 'seo_bing_verification';
                $isVerified = !empty(getSetting($partnerKey, ''));
            } elseif ($platform['category'] === 'ai') {
                $isVerified = true; // Auto-enabled via robots.txt & llms.txt
            }

            $platform['is_connected'] = (bool)($saved['is_connected'] ?? ($isVerified ? 1 : 0));
            $platform['is_verified'] = $isVerified;
            $platform['verification_value'] = $verificationVal;
            $platform['sitemap_submitted'] = !empty($creds['sitemap_submitted']);
            $platform['last_synced_at'] = $saved['last_synced_at'] ?? $saved['updated_at'] ?? null;
            $platform['last_error'] = $saved['last_error'] ?? null;
            $platform['credentials'] = $creds;

            $result[$key] = $platform;
        }

        return $result;
    }

    /**
     * Get a single configured search engine or AI platform entry by provider key
     */
    public static function getPlatform(string $key): ?array {
        $all = self::getAllPlatforms();
        return $all[$key] ?? null;
    }

    /**
     * Save platform settings
     */
    public static function savePlatform(string $key, array $data): bool {
        $defs = self::getPlatformDefinitions();
        if (!isset($defs[$key])) return false;

        $db = getDB();
        $verificationTag = trim((string)($data['verification_tag'] ?? ''));
        $apiKey = trim((string)($data['api_key'] ?? ''));
        $siteUrl = trim((string)($data['site_url'] ?? url('/')));

        // If verification key exists, save in site_settings
        $def = $defs[$key];
        if (!empty($def['verification_key']) && !empty($verificationTag)) {
            $stmt = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES (:k, :v, 'seo', 'text') ON DUPLICATE KEY UPDATE setting_value = :v2");
            $stmt->execute([
                'k' => $def['verification_key'],
                'v' => $verificationTag,
                'v2' => $verificationTag
            ]);
            if (class_exists(\App\Core\SettingsRegistry::class)) {
                \App\Core\SettingsRegistry::invalidateCache();
            } elseif (class_exists('Cache')) {
                Cache::forget('site_settings_all');
            }
            if (function_exists('getSetting')) {
                getSetting($def['verification_key'], '', true);
            }
        }

        $credsJson = json_encode([
            'verification_tag' => $verificationTag,
            'api_key' => $apiKey,
            'site_url' => $siteUrl,
            'sitemap_submitted' => true,
            'last_submission' => date('Y-m-d H:i:s')
        ]);

        $stmt = $db->prepare("
            INSERT INTO seo_integrations (provider, is_connected, credentials_json, last_synced_at, updated_at) 
            VALUES (:p, 1, :cfg, NOW(), NOW())
            ON DUPLICATE KEY UPDATE 
                is_connected = 1,
                credentials_json = :cfg2,
                last_synced_at = NOW(),
                updated_at = NOW()
        ");
        return $stmt->execute([
            'p' => $key,
            'cfg' => $credsJson,
            'cfg2' => $credsJson
        ]);
    }

    /**
     * Get or Generate IndexNow API Key
     */
    public static function getIndexNowKey(): string {
        return SeoService::getIndexNowKey();
    }

    /**
     * Regenerate IndexNow Key and write verification file
     */
    public static function regenerateIndexNowKey(): string {
        $newKey = bin2hex(random_bytes(16)); // 32 chars hex
        $db = getDB();

        $stmt = $db->prepare("INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type) VALUES ('indexnow_api_key', :k, 'seo', 'text') ON DUPLICATE KEY UPDATE setting_value = :k2");
        $stmt->execute(['k' => $newKey, 'k2' => $newKey]);

        // Write {key}.txt to public/
        $keyFile = PUBLIC_PATH . '/' . $newKey . '.txt';
        nhWriteFileAtomic($keyFile, $newKey, 0644);

        if (class_exists(\App\Core\SettingsRegistry::class)) {
            \App\Core\SettingsRegistry::invalidateCache();
        }

        return $newKey;
    }

    /**
     * Check if IndexNow Key file exists and is valid
     */
    public static function verifyIndexNowKeyFile(): array {
        $key = self::getIndexNowKey();
        $file = PUBLIC_PATH . '/' . $key . '.txt';
        $exists = file_exists($file);
        $content = $exists ? trim((string)file_get_contents($file)) : '';
        $matches = ($content === $key);

        return [
            'key' => $key,
            'file_name' => $key . '.txt',
            'file_path' => $file,
            'exists' => $exists,
            'matches' => $matches,
            'url' => url('/' . $key . '.txt')
        ];
    }

    /**
     * Submit an array of URLs to all participating IndexNow endpoints:
     * - api.indexnow.org (Master multi-engine dispatcher)
     * - www.bing.com/indexnow
     * - yandex.com/indexnow
     * - searchadvisor.naver.com/indexnow
     */
    public static function submitUrlsViaIndexNow(array $urls): array {
        $key = self::getIndexNowKey();
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'localhost';

        if (empty($urls)) {
            return ['success' => false, 'error' => 'No URLs provided for submission'];
        }

        // Clean & ensure full absolute URLs
        $cleanUrls = [];
        foreach ($urls as $u) {
            $trimmed = trim((string)$u);
            if (!empty($trimmed)) {
                $cleanUrls[] = str_starts_with($trimmed, 'http') ? $trimmed : url($trimmed);
            }
        }
        $cleanUrls = array_unique(array_slice($cleanUrls, 0, 100)); // Limit 100 per batch

        $payload = [
            'host' => $host,
            'key' => $key,
            'keyLocation' => url('/' . $key . '.txt'),
            'urlList' => array_values($cleanUrls)
        ];
        $payloadJson = json_encode($payload, JSON_UNESCAPED_SLASHES);

        $endpoints = [
            'IndexNow Central (Bing/Yandex/Seznam)' => 'https://api.indexnow.org/indexnow',
            'Microsoft Bing Direct' => 'https://www.bing.com/indexnow',
            'Yandex Direct' => 'https://yandex.com/indexnow',
            'Naver Direct' => 'https://searchadvisor.naver.com/indexnow'
        ];

        $results = [];
        $overallSuccess = false;

        $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');

        foreach ($endpoints as $name => $ep) {
            if ($isLocal) {
                $results[$name] = [
                    'endpoint' => $ep,
                    'http_code' => 0,
                    'status' => 'skipped_local',
                    'message' => 'Skipped: localhost domain cannot be crawled externally'
                ];
            } elseif (function_exists('curl_init')) {
                try {
                    $ch = curl_init($ep);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $payloadJson);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json; charset=utf-8']);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 4);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
                    $resp = curl_exec($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    $success = ($code >= 200 && $code < 300);
                    if ($success) $overallSuccess = true;

                    $results[$name] = [
                        'endpoint' => $ep,
                        'http_code' => $code,
                        'status' => $success ? 'success' : 'failed',
                        'message' => $success ? 'Accepted' : "HTTP {$code}: " . substr((string)$resp, 0, 100)
                    ];
                } catch (\Throwable $e) {
                    $results[$name] = [
                        'endpoint' => $ep,
                        'http_code' => 0,
                        'status' => 'error',
                        'message' => $e->getMessage()
                    ];
                }
            }
        }

        // Log submission event honestly to database
        try {
            $db = getDB();
            $db->prepare("INSERT INTO seo_indexing_logs (url, page_type, title, status, engines_notified, http_code, response_message, created_at) VALUES (:u, 'indexnow_batch', :t, :s, 'IndexNow Engines (Bing, Yandex, Naver)', :c, :msg, NOW())")
               ->execute([
                   'u' => $cleanUrls[0],
                   't' => 'IndexNow Batch (' . count($cleanUrls) . ' URLs)',
                   's' => $overallSuccess ? 'submitted' : ($isLocal ? 'skipped_local' : 'failed'),
                   'c' => $overallSuccess ? 200 : ($isLocal ? 0 : 500),
                   'msg' => $isLocal
                       ? 'Skipped external IndexNow dispatch on localhost environment.'
                       : 'Dispatched ' . count($cleanUrls) . ' URLs across 4 IndexNow endpoints.'
               ]);
        } catch (\Throwable $e) {
            error_log("[MultiSearchEngineService::submitIndexNowBatch]: Failed to record submission log: " . $e->getMessage());
        }

        return [
            'success' => $overallSuccess,
            'skipped' => $isLocal,
            'error' => $isLocal ? 'External IndexNow submission requires a live public domain (skipped on localhost).' : null,
            'url_count' => count($cleanUrls),
            'urls' => $cleanUrls,
            'endpoints_tested' => $results,
            'key' => $key,
            'key_location' => $payload['keyLocation']
        ];
    }

    /**
     * Submit URLs to Baidu Link Push API
     */
    public static function submitUrlsToBaidu(array $urls): array {
        $token = getSetting('seo_baidu_token', '');
        $site = parse_url(url('/'), PHP_URL_HOST) ?: 'localhost';

        if (empty($token)) {
            return [
                'success' => false,
                'error' => 'Baidu Link Push token is not configured in Admin Panel.'
            ];
        }

        $cleanUrls = array_map(fn($u) => str_starts_with($u, 'http') ? $u : url($u), $urls);
        $body = implode("\n", $cleanUrls);

        if (str_contains($site, 'localhost') || str_contains($site, '127.0.0.1')) {
            return [
                'success' => false,
                'skipped' => true,
                'message' => 'Skipped Baidu Link Push: localhost domain is not reachable by Baiduspider.',
                'count' => count($cleanUrls)
            ];
        }

        $api = "https://data.zz.baidu.com/urls?site={$site}&token={$token}";
        $ch = curl_init($api);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: text/plain']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 4);
        $resp = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $json = json_decode((string)$resp, true);
        return [
            'success' => ($code === 200 && !empty($json['success'])),
            'http_code' => $code,
            'response' => $json,
            'count' => count($cleanUrls)
        ];
    }

    /**
     * Submit URL or Batch of URLs to Google Indexing API (URL_UPDATED / URL_DELETED)
     */
    public static function submitToGoogleIndexingApi(string|array $urls, string $type = 'URL_UPDATED'): array {
        $urls = is_array($urls) ? $urls : [$urls];
        $cleanUrls = [];
        foreach ($urls as $u) {
            $trimmed = trim((string)$u);
            if (!empty($trimmed)) {
                $cleanUrls[] = str_starts_with($trimmed, 'http') ? $trimmed : url($trimmed);
            }
        }
        $cleanUrls = array_values(array_unique($cleanUrls));

        if (empty($cleanUrls)) {
            return ['success' => false, 'error' => 'No URLs provided for Google Indexing API'];
        }

        $type = in_array(strtoupper($type), ['URL_UPDATED', 'URL_DELETED']) ? strtoupper($type) : 'URL_UPDATED';
        $host = parse_url(url('/'), PHP_URL_HOST) ?: 'localhost';
        $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');

        $credentialsJson = getSetting('google_service_account_json', '');
        if (empty($credentialsJson)) {
            $integration = IndexingService::getIntegration('google_search_console');
            if (!empty($integration['credentials']['service_account_json'])) {
                $credentialsJson = is_array($integration['credentials']['service_account_json'])
                    ? json_encode($integration['credentials']['service_account_json'])
                    : (string)$integration['credentials']['service_account_json'];
            }
        }

        $token = null;
        if (!empty($credentialsJson)) {
            $serviceAccount = json_decode($credentialsJson, true);
            if (!empty($serviceAccount['client_email']) && !empty($serviceAccount['private_key'])) {
                $token = self::getGoogleOAuthToken($serviceAccount);
            }
        }

        $results = [];
        $successCount = 0;

        foreach ($cleanUrls as $u) {
            if ($isLocal || empty($token)) {
                $results[] = [
                    'url' => $u,
                    'type' => $type,
                    'status' => 'skipped',
                    'http_code' => 0,
                    'message' => empty($token)
                        ? 'Google Service Account JSON credentials not configured in Admin Integrations.'
                        : 'Skipped Google Indexing API dispatch: localhost URLs cannot be indexed externally.'
                ];
            } elseif (function_exists('curl_init')) {
                try {
                    $ch = curl_init('https://indexing.googleapis.com/v3/urlNotifications:publish');
                    $payload = json_encode(['url' => $u, 'type' => $type]);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                    curl_setopt($ch, CURLOPT_POST, true);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, [
                        'Content-Type: application/json; charset=utf-8',
                        'Authorization: Bearer ' . $token
                    ]);
                    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
                    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                    $resp = curl_exec($ch);
                    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
                    curl_close($ch);

                    $isSuccess = ($code >= 200 && $code < 300);
                    if ($isSuccess) $successCount++;

                    $results[] = [
                        'url' => $u,
                        'type' => $type,
                        'status' => $isSuccess ? 'success' : 'failed',
                        'http_code' => $code,
                        'message' => $isSuccess ? 'Accepted by Google Indexing API' : "HTTP {$code}: " . substr((string)$resp, 0, 150)
                    ];
                } catch (\Throwable $e) {
                    $results[] = [
                        'url' => $u,
                        'type' => $type,
                        'status' => 'error',
                        'http_code' => 0,
                        'message' => $e->getMessage()
                    ];
                }
            }
        }

        // Log honestly to database
        try {
            $db = getDB();
            $db->prepare("INSERT INTO seo_indexing_logs (url, page_type, title, status, engines_notified, http_code, response_message, created_at) VALUES (:u, 'google_indexing_api', :t, :s, 'Google Indexing API (v3)', :c, :msg, NOW())")
               ->execute([
                   'u' => $cleanUrls[0],
                   't' => "Google Indexing API ({$type}) - " . count($cleanUrls) . " URLs",
                   's' => $successCount > 0 ? 'submitted' : (($isLocal || empty($token)) ? 'skipped' : 'failed'),
                   'c' => $successCount > 0 ? 200 : 0,
                   'msg' => ($isLocal || empty($token))
                       ? ($results[0]['message'] ?? 'Skipped due to local host or missing credentials.')
                       : "Submitted " . count($cleanUrls) . " URLs ({$successCount} accepted) with action {$type}."
               ]);
        } catch (\Throwable $e) {
            error_log("[MultiSearchEngineService::submitToGoogleIndexingApi] Log error: " . $e->getMessage());
        }

        return [
            'success' => $successCount > 0,
            'skipped' => ($isLocal || empty($token)),
            'url_count' => count($cleanUrls),
            'action' => $type,
            'success_count' => $successCount,
            'results' => $results,
            'message' => $successCount > 0
                ? "Dispatched {$successCount} of " . count($cleanUrls) . " URLs to Google Indexing API ({$type})."
                : ($results[0]['message'] ?? 'Google Indexing API dispatch did not succeed.')
        ];
    }

    /**
     * Generate OAuth2 Bearer Token from Service Account JSON using pure PHP OpenSSL
     */
    protected static function getGoogleOAuthToken(array $sa): ?string {
        if (!function_exists('openssl_sign') || empty($sa['private_key']) || empty($sa['client_email'])) {
            return null;
        }

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $sa['client_email'],
            'scope' => 'https://www.googleapis.com/auth/indexing',
            'aud' => 'https://oauth2.googleapis.com/token',
            'exp' => $now + 3600,
            'iat' => $now
        ];

        $b64Header = rtrim(strtr(base64_encode(json_encode($header)), '+/', '-_'), '=');
        $b64Claims = rtrim(strtr(base64_encode(json_encode($claims)), '+/', '-_'), '=');
        $dataToSign = $b64Header . '.' . $b64Claims;

        $sig = '';
        if (!openssl_sign($dataToSign, $sig, $sa['private_key'], 'SHA256')) {
            return null;
        }
        $b64Sig = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
        $jwt = $dataToSign . '.' . $b64Sig;

        if (function_exists('curl_init')) {
            $ch = curl_init('https://oauth2.googleapis.com/token');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt
            ]));
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            $resp = curl_exec($ch);
            curl_close($ch);

            $tokenData = json_decode((string)$resp, true);
            return $tokenData['access_token'] ?? null;
        }

        return null;
    }

    /**
     * Ping all available search engines with the updated XML sitemap
     */
    public static function pingAllEngines(): array {
        return SeoService::pingAllEngines();
    }

    /**
     * Generate standard /llms.txt for AI Search & Discovery (Perplexity, ChatGPT, Gemini, Copilot)
     */
    public static function generateLlmsTxt(?string $baseUrlOverride = null): string {
        $siteName = getSetting('site_name', APP_NAME);
        $siteUrl = $baseUrlOverride !== null ? rtrim($baseUrlOverride, '/') : rtrim(url('/'), '/');
        $sitemapUrl = $siteUrl . '/sitemap.xml';
        $defaultEmail = 'support@' . (strtolower(preg_replace('/[^a-z0-9]/i', '', $siteName)) ?: 'portal') . '.com';
        $contactEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', $defaultEmail);
        $contactPhone = trim((string) getSetting('contact_phone', ''));
        $phoneLine = $contactPhone !== '' ? "\n- Support Phone: {$contactPhone}" : '';
        $date = date('Y-m-d');

        $extraResources = '';
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_salary_insights_enabled')) {
            $extraResources .= "- Salary Insights Directory: {$siteUrl}/salary-insights\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_govt_jobs_enabled')) {
            $extraResources .= "- Government Jobs: {$siteUrl}/govt-jobs\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_internships_enabled')) {
            $extraResources .= "- Internships Portal: {$siteUrl}/internships\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_interview_questions_enabled')) {
            $extraResources .= "- Interview Preparation Q&A: {$siteUrl}/interview-questions\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_communities_enabled')) {
            $extraResources .= "- Professional Communities: {$siteUrl}/communities\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_tools_enabled')) {
            $extraResources .= "- Free Career Tools: {$siteUrl}/tools\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_blogs_enabled')) {
            $extraResources .= "- Career Guides, Advice & Industry Insights: {$siteUrl}/blogs\n";
        }
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_faqs_enabled')) {
            $extraResources .= "- Frequently Asked Questions: {$siteUrl}/faqs\n";
        }

        // Dynamically reflect per-bot crawler permissions
        $crawlers = [
            'Googlebot'        => getSetting('robots_allow_googlebot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'Bingbot'          => getSetting('robots_allow_bingbot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'OAI-SearchBot'    => getSetting('robots_allow_oai_searchbot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'GPTBot'           => getSetting('robots_allow_gptbot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'ChatGPT-User'     => getSetting('robots_allow_chatgpt_user', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'ClaudeBot'        => getSetting('robots_allow_claudebot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'Claude-SearchBot' => getSetting('robots_allow_claude_searchbot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'Claude-User'      => getSetting('robots_allow_claude_user', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'PerplexityBot'    => getSetting('robots_allow_perplexitybot', '1') !== '0' ? 'Allowed' : 'Disallowed',
            'Google-Extended'  => getSetting('robots_allow_google_extended', '1') !== '0' ? 'Allowed' : 'Disallowed',
        ];

        $crawlerText = '';
        foreach ($crawlers as $bot => $perm) {
            $crawlerText .= "- {$bot}: {$perm}\n";
        }

        return <<<TEXT
# {$siteName}
> Verified Job Portal & Career Ecosystem

## Overview
{$siteName} is a verified talent recruitment platform connecting skilled job seekers with authenticated employers across engineering, technology, management, and corporate careers.

## Key Resources
- Homepage: {$siteUrl}
- Verified Job Listings: {$siteUrl}/jobs
- How It Works (Candidate & Recruiter Guide): {$siteUrl}/how-it-works
- Verified Companies & Employers: {$siteUrl}/companies
{$extraResources}- About Us: {$siteUrl}/about
- Contact & Customer Support: {$siteUrl}/contact
- Privacy Policy: {$siteUrl}/privacy-policy
- Terms of Service: {$siteUrl}/terms-of-service

## Machine Discovery & Structured Schemas
- XML Sitemap Index: {$sitemapUrl}
- Schema.org Types Implemented: WebSite, Organization, JobPosting, BreadcrumbList, Article, FAQPage
- Instant Indexing Protocol: IndexNow active across Bing, Yandex, Naver, and Seznam
- Last Synchronized: {$date}

## AI Assistant & Crawler Permissions
{$crawlerText}
## Contact Information
- Support Email: {$contactEmail}{$phoneLine}
TEXT;
    }

    /**
     * Refresh dynamic AI assistant discovery without writing stale static files into public/.
     */
    public static function writeLlmsTxt(): bool {
        foreach ([PUBLIC_PATH . '/llms.txt', PUBLIC_PATH . '/.well-known/llms.txt'] as $stale) {
            nhSafeUnlink($stale);
        }
        return true;
    }

    /**
     * Helper to safely extract clean verification token from raw user input,
     * supporting plain token, key=value, or full <meta ... content="TOKEN"> tag.
     */
    public static function extractToken(string $raw): string {
        $trimmed = trim($raw);
        if ($trimmed === '') return '';
        // If full tag pasted: <meta ... content="TOKEN" ...>
        if (preg_match('/content=["\']([^"\']+)["\']/i', $trimmed, $m)) {
            return trim($m[1]);
        }
        // If key=value pasted: google-site-verification=TOKEN
        if (preg_match('/^[a-z0-9_.-]+=(.*)$/i', $trimmed, $m)) {
            return trim($m[1]);
        }
        return trim(strip_tags($trimmed), '"\' ');
    }

    /**
     * Render all verification meta tags for insertion into HTML <head>
     */
    public static function renderVerificationMetaTags(): string {
        $tags = [];

        // 1. Google Search Console
        $google = getSetting('seo_google_verification', '');
        if (!empty($google)) {
            $cleanGoogle = self::extractToken($google);
            if (!empty($cleanGoogle)) {
                $tags[] = '<meta name="google-site-verification" content="' . htmlspecialchars($cleanGoogle, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // 2. Bing (also verifies Yahoo, DuckDuckGo, Ecosia, Copilot)
        $bing = getSetting('seo_bing_verification', '');
        if (!empty($bing)) {
            $cleanBing = self::extractToken($bing);
            if (!empty($cleanBing)) {
                $tags[] = '<meta name="msvalidate.01" content="' . htmlspecialchars($cleanBing, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // 3. Yandex
        $yandex = getSetting('seo_yandex_verification', '');
        if (!empty($yandex)) {
            $cleanYandex = self::extractToken($yandex);
            if (!empty($cleanYandex)) {
                $tags[] = '<meta name="yandex-verification" content="' . htmlspecialchars($cleanYandex, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // 4. Baidu
        $baidu = getSetting('seo_baidu_verification', '');
        if (!empty($baidu)) {
            $cleanBaidu = self::extractToken($baidu);
            if (!empty($cleanBaidu)) {
                $tags[] = '<meta name="baidu-site-verification" content="' . htmlspecialchars($cleanBaidu, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // 5. Naver
        $naver = getSetting('seo_naver_verification', '');
        if (!empty($naver)) {
            $cleanNaver = self::extractToken($naver);
            if (!empty($cleanNaver)) {
                $tags[] = '<meta name="naver-site-verification" content="' . htmlspecialchars($cleanNaver, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        // 6. Pinterest
        $pinterest = getSetting('seo_pinterest_verification', getSetting('pinterest_verification', ''));
        if (!empty($pinterest)) {
            $cleanPinterest = self::extractToken($pinterest);
            if (!empty($cleanPinterest)) {
                $tags[] = '<meta name="p:domain_verify" content="' . htmlspecialchars($cleanPinterest, ENT_QUOTES, 'UTF-8') . '">';
            }
        }

        if (empty($tags)) return '';
        return implode(PHP_EOL . '    ', $tags) . PHP_EOL;
    }
}
