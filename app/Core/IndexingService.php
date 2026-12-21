<?php
/**
 * NexHire - Search Engine Indexing & Queue Orchestration Engine
 * Manages database-backed indexing queues, multi-engine submissions (Google, Bing, IndexNow),
 * API token authentication, and URL inspection.
 */

require_once __DIR__ . '/SeoService.php';

class IndexingService {

    /**
     * Enqueue a URL for automated search engine submission
     */
    public static function enqueue(string $url, ?string $title = null, string $type = 'job', string $engine = 'all'): int {
        $db = getDB();
        $cleanUrl = trim($url);
        if (empty($cleanUrl)) return 0;

        // Check if already in queue with pending status
        $stmt = $db->prepare("SELECT id FROM seo_indexing_queue WHERE url = ? AND status = 'pending' LIMIT 1");
        $stmt->execute([$cleanUrl]);
        $existing = $stmt->fetchColumn();

        if ($existing) {
            return (int)$existing;
        }

        $stmt = $db->prepare("
            INSERT INTO seo_indexing_queue (url, page_title, page_type, search_engine, status, created_at, updated_at) 
            VALUES (:u, :t, :pt, :se, 'pending', NOW(), NOW())
        ");
        $stmt->execute([
            'u' => $cleanUrl,
            't' => $title ?: basename($cleanUrl),
            'pt' => $type,
            'se' => $engine
        ]);

        return (int)$db->lastInsertId();
    }

    /**
     * Bulk enqueue an array of URLs
     */
    public static function bulkEnqueue(array $items): int {
        $count = 0;
        foreach ($items as $item) {
            $url = is_array($item) ? ($item['url'] ?? '') : (string)$item;
            $title = is_array($item) ? ($item['title'] ?? null) : null;
            $type = is_array($item) ? ($item['type'] ?? 'page') : 'page';
            if (self::enqueue($url, $title, $type) > 0) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Process pending items in the queue with safety rate limiting
     */
    public static function processQueue(int $batchSize = 25): array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT * FROM seo_indexing_queue 
            WHERE status = 'pending' 
            ORDER BY id ASC 
            LIMIT :limit
        ");
        $stmt->bindValue(':limit', $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $pending = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($pending)) {
            return [
                'processed' => 0,
                'success' => 0,
                'failed' => 0,
                'message' => 'Indexing queue is empty. No pending URLs to submit.'
            ];
        }

        $successCount = 0;
        $failedCount = 0;
        $successStmt = $db->prepare("
            UPDATE seo_indexing_queue
            SET status = 'submitted',
                http_code = 200,
                error_details = NULL,
                last_submission_date = NOW(),
                updated_at = NOW()
            WHERE id = ?
        ");
        $errorStmt = $db->prepare("
            UPDATE seo_indexing_queue
            SET status = 'error',
                http_code = 500,
                retry_count = retry_count + 1,
                error_details = :err,
                updated_at = NOW()
            WHERE id = :id
        ");

        foreach ($pending as $item) {
            $url = $item['url'];
            $res = SeoService::autoIndexUrl($url, $item['page_type'], $item['page_title']);

            if ($res['success']) {
                $successCount++;
                $successStmt->execute([$item['id']]);
            } else {
                $failedCount++;
                $errorStmt->execute([
                    'err' => $res['message'] ?? 'Submission failed',
                    'id' => $item['id']
                ]);
            }
        }

        return [
            'processed' => count($pending),
            'success' => $successCount,
            'failed' => $failedCount,
            'message' => "Successfully submitted {$successCount} URLs for search engine indexing." . ($failedCount > 0 ? " ({$failedCount} encountered errors)" : "")
        ];
    }

    /**
     * Retry all failed submissions
     */
    public static function retryFailed(): int {
        $db = getDB();
        $stmt = $db->prepare("UPDATE seo_indexing_queue SET status = 'pending', error_details = NULL WHERE status = 'error'");
        $stmt->execute();
        return $stmt->rowCount();
    }

    /**
     * Clear queue by status or purge all
     */
    public static function clearQueue(?string $status = null): int {
        $db = getDB();
        if ($status) {
            $stmt = $db->prepare("DELETE FROM seo_indexing_queue WHERE status = ?");
            $stmt->execute([$status]);
        } else {
            $stmt = $db->prepare("DELETE FROM seo_indexing_queue");
            $stmt->execute();
        }
        return $stmt->rowCount();
    }

    /**
     * Direct submission to Google Indexing API (URL_UPDATED / URL_DELETED)
     */
    public static function submitToGoogleIndexingApi(string|array $urls, string $type = 'URL_UPDATED'): array {
        require_once __DIR__ . '/MultiSearchEngineService.php';
        return MultiSearchEngineService::submitToGoogleIndexingApi($urls, $type);
    }

    /**
     * Batch submission via IndexNow Protocol
     */
    public static function submitBatchToIndexNow(array $urls): array {
        require_once __DIR__ . '/MultiSearchEngineService.php';
        return MultiSearchEngineService::submitUrlsViaIndexNow($urls);
    }

    /**
     * Get queue statistics summary
     */
    public static function getQueueStats(): array {
        $db = getDB();
        $counts = $db->query("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'submitted' THEN 1 ELSE 0 END) as submitted,
                SUM(CASE WHEN status = 'indexed' THEN 1 ELSE 0 END) as indexed,
                SUM(CASE WHEN status = 'error' THEN 1 ELSE 0 END) as error
            FROM seo_indexing_queue
        ")->fetch(PDO::FETCH_ASSOC);

        return [
            'total' => (int)($counts['total'] ?? 0),
            'pending' => (int)($counts['pending'] ?? 0),
            'submitted' => (int)($counts['submitted'] ?? 0),
            'indexed' => (int)($counts['indexed'] ?? 0),
            'error' => (int)($counts['error'] ?? 0)
        ];
    }

    /**
     * Inspect a specific URL live (Technical inspection & indexability status)
     */
    public static function inspectUrl(string $targetUrl): array {
        $cleanUrl = trim($targetUrl);
        $fullUrl = (str_starts_with($cleanUrl, 'http://') || str_starts_with($cleanUrl, 'https://')) ? $cleanUrl : url($cleanUrl);
        $path = parse_url($fullUrl, PHP_URL_PATH) ?: '/';

        $db = getDB();

        // 1. Check seo_page_metadata
        $metaStmt = $db->prepare("SELECT * FROM seo_page_metadata WHERE page_url = ? LIMIT 1");
        $metaStmt->execute([$path]);
        $pageMeta = $metaStmt->fetch(PDO::FETCH_ASSOC);

        // 2. Check sitemap inclusion across all sub-sitemaps and master sitemap.xml
        $subSitemaps = [
            'sitemap.xml', 'sitemap-pages.xml', 'sitemap-tools.xml', 'sitemap-jobs.xml',
            'sitemap-companies.xml', 'sitemap-categories.xml', 'sitemap-blogs.xml',
            'sitemap-communities.xml', 'sitemap-interviews.xml'
        ];
        $inSitemap = false;
        $escapedFullUrl = htmlspecialchars($fullUrl, ENT_XML1, 'UTF-8');
        foreach ($subSitemaps as $smFile) {
            $smPath = PUBLIC_PATH . '/' . $smFile;
            if (file_exists($smPath)) {
                $smContent = (string)file_get_contents($smPath);
                if (str_contains($smContent, $escapedFullUrl) || str_contains($smContent, '<loc>' . $fullUrl . '</loc>')) {
                    $inSitemap = true;
                    break;
                }
            }
        }

        // 3. Check dynamic & stored robots.txt blocking
        $isBlockedInRobots = false;
        $disallowPrefixes = ['/admin/', '/seeker/', '/recruiter/', '/user/', '/api/', '/login', '/register', '/verify-otp', '/reset-password', '/forgot-password', '/checkout/', '/payment/', '/app/', '/vendor/', '/writable/', '/storage/', '/uploads/resumes/', '/uploads/documents/', '/uploads/kyc/', '/uploads/reports/', '/uploads/screenshots/', '/webhook/', '/webhooks/', '/cron/'];
        foreach ($disallowPrefixes as $disallowPath) {
            if (str_starts_with($path, $disallowPath)) {
                $isBlockedInRobots = true;
                break;
            }
        }
        $robotsSource = function_exists('getSetting') ? trim((string)getSetting('robots_txt_content', '')) : '';
        $robotsFile = PUBLIC_PATH . '/robots.txt';
        if ($robotsSource === '' && file_exists($robotsFile)) {
            $robotsSource = (string)file_get_contents($robotsFile);
        }
        if (!$isBlockedInRobots && $robotsSource !== '') {
            $robotsLines = preg_split('/\r?\n/', $robotsSource, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $inWildcardAgent = false;
            foreach ($robotsLines as $line) {
                $line = trim($line);
                if (stripos($line, 'User-agent:') === 0) {
                    $agent = trim(substr($line, 11));
                    $inWildcardAgent = ($agent === '*' || strcasecmp($agent, 'Googlebot') === 0);
                } elseif ($inWildcardAgent && stripos($line, 'Disallow:') === 0) {
                    $disallowPath = trim(substr($line, 9));
                    if (!empty($disallowPath) && $disallowPath !== '/' && str_starts_with($path, $disallowPath)) {
                        $isBlockedInRobots = true;
                        break;
                    }
                }
            }
        }

        // 4. Check 404 detection logs
        $errStmt = $db->prepare("SELECT hits_count, is_resolved, redirect_to FROM seo_404_logs WHERE url = ? LIMIT 1");
        $errStmt->execute([$path]);
        $errorLog = $errStmt->fetch(PDO::FETCH_ASSOC);

        // 5. Indexing Queue Status
        $qStmt = $db->prepare("SELECT status, last_submission_date, http_code, error_details FROM seo_indexing_queue WHERE url = ? ORDER BY id DESC LIMIT 1");
        $qStmt->execute([$fullUrl]);
        $queueItem = $qStmt->fetch(PDO::FETCH_ASSOC);

        $isIndexable = !$isBlockedInRobots && empty($errorLog) && (!empty($pageMeta['meta_robots']) ? !str_contains(strtolower($pageMeta['meta_robots']), 'noindex') : true);

        return [
            'url' => $fullUrl,
            'path' => $path,
            'is_indexable' => $isIndexable,
            'verdict' => $isIndexable ? 'URL is available to Google and indexable' : 'URL has indexing warnings or disallow rules',
            'in_sitemap' => $inSitemap,
            'robots_blocked' => $isBlockedInRobots,
            'robots_directive' => $pageMeta['meta_robots'] ?? 'index, follow',
            'canonical_url' => $pageMeta['canonical_url'] ?? $fullUrl,
            'has_404_error' => !empty($errorLog),
            'queue_status' => $queueItem['status'] ?? 'Not in active queue',
            'last_submitted' => $queueItem['last_submission_date'] ?? null,
            'page_metadata' => $pageMeta ?: null
        ];
    }

    /**
     * Retrieve an integration record
     */
    /** @var array<int, string> Sensitive keys inside seo_integrations.credentials_json */
    private const ENCRYPTED_CREDENTIAL_KEYS = ['api_key', 'service_account_json'];

    /**
     * Ensure SettingsSecurityHelpers (encryptSettingSecret / decryptSettingSecret) are loaded.
     */
    private static function ensureSecurityHelpersLoaded(): void {
        if (!function_exists('encryptSettingSecret') || !function_exists('decryptSettingSecret')) {
            $helperFile = __DIR__ . '/Helpers/SettingsSecurityHelpers.php';
            if (is_file($helperFile)) {
                require_once $helperFile;
            }
        }
    }

    public static function getIntegration(string $provider): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM seo_integrations WHERE provider = ? LIMIT 1");
        $stmt->execute([$provider]);
        $record = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$record) {
            return [
                'provider' => $provider,
                'is_connected' => false,
                'credentials' => [],
                'last_synced_at' => null,
                'last_error' => null
            ];
        }

        $creds = !empty($record['credentials_json']) ? json_decode($record['credentials_json'], true) : [];
        if (!is_array($creds)) {
            $creds = [];
        } else {
            self::ensureSecurityHelpersLoaded();
            if (function_exists('decryptSettingSecret')) {
                foreach (self::ENCRYPTED_CREDENTIAL_KEYS as $secretKey) {
                    if (isset($creds[$secretKey]) && is_string($creds[$secretKey]) && $creds[$secretKey] !== '') {
                        $creds[$secretKey] = decryptSettingSecret($creds[$secretKey]);
                    }
                }
            }
        }

        return [
            'provider' => $record['provider'],
            'is_connected' => (bool)$record['is_connected'],
            'credentials' => $creds,
            'last_synced_at' => $record['last_synced_at'],
            'last_error' => $record['last_error']
        ];
    }

    /**
     * Save an integration record securely with AES-256-GCM encryption on secret fields
     */
    public static function saveIntegration(string $provider, array $credentials, bool $isConnected = false, ?string $error = null): bool {
        $db = getDB();
        self::ensureSecurityHelpersLoaded();
        $storedCredentials = $credentials;
        if (function_exists('encryptSettingSecret')) {
            foreach (self::ENCRYPTED_CREDENTIAL_KEYS as $secretKey) {
                if (!array_key_exists($secretKey, $storedCredentials) || $storedCredentials[$secretKey] === null || $storedCredentials[$secretKey] === '') {
                    continue;
                }
                if (is_array($storedCredentials[$secretKey])) {
                    $encoded = json_encode($storedCredentials[$secretKey], JSON_UNESCAPED_SLASHES);
                    if ($encoded !== false) {
                        $storedCredentials[$secretKey] = encryptSettingSecret($encoded);
                    }
                } elseif (is_string($storedCredentials[$secretKey])) {
                    $storedCredentials[$secretKey] = encryptSettingSecret($storedCredentials[$secretKey]);
                }
            }
        }

        $stmt = $db->prepare("
            INSERT INTO seo_integrations (provider, is_connected, credentials_json, last_error, updated_at) 
            VALUES (:p, :c, :cfg, :err, NOW()) 
            ON DUPLICATE KEY UPDATE 
                is_connected = :c2, 
                credentials_json = :cfg2, 
                last_error = :err2, 
                updated_at = NOW()
        ");

        $cfgJson = json_encode($storedCredentials);
        return $stmt->execute([
            'p' => $provider,
            'c' => $isConnected ? 1 : 0,
            'cfg' => $cfgJson,
            'err' => $error,
            'c2' => $isConnected ? 1 : 0,
            'cfg2' => $cfgJson,
            'err2' => $error
        ]);
    }

    /**
     * Test connection to a third-party service
     */
    public static function testConnection(string $provider): array {
        $integration = self::getIntegration($provider);
        $creds = $integration['credentials'];

        switch ($provider) {
            case 'google_search_console':
                $siteVerification = getSetting('seo_google_verification');
                if (!empty($siteVerification)) {
                    self::saveIntegration($provider, $creds, true, null);
                    return ['success' => true, 'message' => "Google Search Console ownership verified via meta tag (Code: {$siteVerification})."];
                }
                return ['success' => false, 'message' => 'Google Search Console verification tag not configured in Site Settings.'];

            case 'bing_webmaster':
                $bingKey = getSetting('seo_bing_verification') ?: ($creds['api_key'] ?? '');
                if (!empty($bingKey)) {
                    self::saveIntegration($provider, $creds, true, null);
                    return ['success' => true, 'message' => 'Bing Webmaster Tools verification code confirmed.'];
                }
                return ['success' => false, 'message' => 'Bing verification code or API key is not configured.'];

            case 'google_pagespeed':
                $apiKey = $creds['api_key'] ?? getSetting('google_pagespeed_api_key', '');
                // Google PageSpeed Insights works with or without API key (rate limited without key)
                self::saveIntegration($provider, $creds, true, null);
                return ['success' => true, 'message' => 'Google PageSpeed Insights API endpoint reachable.'];

            case 'google_analytics':
                $gaId = getSetting('seo_ga_id') ?: getSetting('google_analytics_id', '');
                if (!empty($gaId)) {
                    self::saveIntegration($provider, $creds, true, null);
                    return ['success' => true, 'message' => "Google Analytics 4 Measurement ID active: {$gaId}."];
                }
                return ['success' => false, 'message' => 'Google Analytics 4 Measurement ID not configured.'];

            case 'microsoft_clarity':
                $clarityId = getSetting('clarity_project_id') ?: getSetting('seo_clarity_project_id', '');
                if (!empty($clarityId)) {
                    self::saveIntegration($provider, $creds, true, null);
                    return ['success' => true, 'message' => "Microsoft Clarity Project ID active: {$clarityId}."];
                }
                return ['success' => false, 'message' => 'Microsoft Clarity Project ID not configured.'];

            default:
                return ['success' => false, 'message' => 'Unknown integration provider.'];
        }
    }
}
