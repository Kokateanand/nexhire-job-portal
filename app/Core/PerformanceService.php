<?php
/**
 * NexHire - Website Performance & Core Web Vitals Auditing Engine
 * Integrates Google PageSpeed Insights API, audits Core Web Vitals (LCP, INP, CLS),
 * tracks lab diagnostics, and records performance history across mobile and desktop.
 */

require_once __DIR__ . '/helpers.php';

class PerformanceService {

    /**
     * Run performance audit on a target URL
     * 
     * @param string $targetUrl URL to analyze
     * @param string $device 'mobile' or 'desktop'
     * @return array Performance and Core Web Vitals audit result
     */
    public static function auditUrl(string $targetUrl, string $device = 'mobile'): array {
        $cleanUrl = trim($targetUrl);
        $fullUrl = (str_starts_with($cleanUrl, 'http://') || str_starts_with($cleanUrl, 'https://')) ? $cleanUrl : url($cleanUrl);
        $device = in_array(strtolower($device), ['mobile', 'desktop']) ? strtolower($device) : 'mobile';

        // Check if external API key configured (setting or seo_integrations)
        $apiKey = trim((string)getSetting('google_pagespeed_api_key', ''));
        if ($apiKey === '') {
            try {
                $dbTmp = getDB();
                $intRow = $dbTmp->query("SELECT credentials_json, is_connected FROM seo_integrations WHERE provider = 'google_pagespeed' LIMIT 1")->fetch(PDO::FETCH_ASSOC);
                if ($intRow && !empty($intRow['is_connected'])) {
                    $creds = json_decode((string)$intRow['credentials_json'], true);
                    if (!empty($creds['api_key'])) {
                        $apiKey = trim((string)$creds['api_key']);
                    }
                }
            } catch (\Throwable $e) {
                error_log('[PerformanceService] PageSpeed key lookup failed: ' . $e->getMessage());
            }
        }
        $isLiveDomain = !str_contains($fullUrl, 'localhost') && !str_contains($fullUrl, '127.0.0.1');

        $score = null;
        $lcp = null;
        $inp = null;
        $cls = null;
        $fcp = null;
        $ttfb = null;
        $speedIndex = null;
        $tbt = null;
        $diagnostics = [];
        $source = '';
        $psiOk = false;

        // Try Google PageSpeed Insights API on publicly reachable domains
        if ($isLiveDomain && function_exists('curl_init')) {
            $psiUrl = "https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=" . urlencode($fullUrl) . "&strategy=" . $device;
            if (!empty($apiKey)) {
                $psiUrl .= "&key=" . urlencode($apiKey);
            }

            try {
                $ch = curl_init($psiUrl);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_TIMEOUT, 20);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
                $resp = curl_exec($ch);
                $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);

                if ($httpCode === 200 && !empty($resp)) {
                    $json = json_decode((string)$resp, true);
                    if (isset($json['lighthouseResult']['categories']['performance']['score'])) {
                        $psiOk = true;
                        $source = 'Google PageSpeed Insights API';
                        $score = (int)round((float)$json['lighthouseResult']['categories']['performance']['score'] * 100);

                        $audits = $json['lighthouseResult']['audits'] ?? [];
                        if (isset($audits['largest-contentful-paint']['numericValue'])) {
                            $lcp = (int)round((float)$audits['largest-contentful-paint']['numericValue']);
                        }
                        if (isset($json['loadingExperience']['metrics']['INTERACTION_TO_NEXT_PAINT']['percentile'])) {
                            $inp = (int)round((float)$json['loadingExperience']['metrics']['INTERACTION_TO_NEXT_PAINT']['percentile']);
                        } elseif (isset($audits['interaction-to-next-paint']['numericValue'])) {
                            $inp = (int)round((float)$audits['interaction-to-next-paint']['numericValue']);
                        }
                        if (isset($audits['cumulative-layout-shift']['numericValue'])) {
                            $cls = round((float)$audits['cumulative-layout-shift']['numericValue'], 3);
                        }
                        if (isset($audits['first-contentful-paint']['numericValue'])) {
                            $fcp = (int)round((float)$audits['first-contentful-paint']['numericValue']);
                        }
                        if (isset($audits['server-response-time']['numericValue'])) {
                            $ttfb = (int)round((float)$audits['server-response-time']['numericValue']);
                        }
                        if (isset($audits['speed-index']['numericValue'])) {
                            $speedIndex = (int)round((float)$audits['speed-index']['numericValue']);
                        }
                        if (isset($audits['total-blocking-time']['numericValue'])) {
                            $tbt = (int)round((float)$audits['total-blocking-time']['numericValue']);
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log("[PerformanceService::runAudit]: PSI benchmark fetch error: " . $e->getMessage());
            }
        }

        if (!$psiOk || $score === null) {
            return [
                'success' => false,
                'url' => $fullUrl,
                'device' => $device,
                'error' => !$isLiveDomain
                    ? 'Cannot audit localhost/private URLs via Google PageSpeed Insights. Run against a public domain URL or local Lighthouse CLI.'
                    : 'Google PageSpeed Insights API did not return Lighthouse results (check API key configuration and URL public reachability).'
            ];
        }

        // Save verified report to database
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO seo_performance_reports (url, device, performance_score, lcp_ms, inp_ms, cls, fcp_ms, ttfb_ms, speed_index_ms, tbt_ms, diagnostics_json, tested_at) 
            VALUES (:u, :dev, :score, :lcp, :inp, :cls, :fcp, :ttfb, :si, :tbt, :diag, NOW())
        ");
        $stmt->execute([
            'u' => $fullUrl,
            'dev' => $device,
            'score' => $score,
            'lcp' => $lcp,
            'inp' => $inp,
            'cls' => $cls,
            'fcp' => $fcp,
            'ttfb' => $ttfb,
            'si' => $speedIndex,
            'tbt' => $tbt,
            'diag' => json_encode(['source' => $source, 'details' => $diagnostics])
        ]);

        return [
            'success' => true,
            'id' => (int)$db->lastInsertId(),
            'url' => $fullUrl,
            'device' => $device,
            'performance_score' => $score,
            'lcp_ms' => $lcp,
            'lcp_status' => $lcp === null ? 'Not measured' : ($lcp <= 2500 ? 'Good' : ($lcp <= 4000 ? 'Needs Improvement' : 'Poor')),
            'inp_ms' => $inp,
            'inp_status' => $inp === null ? 'Not measured' : ($inp <= 200 ? 'Good' : ($inp <= 500 ? 'Needs Improvement' : 'Poor')),
            'cls' => $cls,
            'cls_status' => $cls === null ? 'Not measured' : ($cls <= 0.1 ? 'Good' : ($cls <= 0.25 ? 'Needs Improvement' : 'Poor')),
            'fcp_ms' => $fcp,
            'ttfb_ms' => $ttfb,
            'speed_index_ms' => $speedIndex,
            'tbt_ms' => $tbt,
            'source' => $source
        ];
    }

    /**
     * Get recent performance audits
     */
    public static function getRecentAudits(int $limit = 20): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM seo_performance_reports ORDER BY id DESC LIMIT ?");
        $stmt->bindValue(1, max(1, (int)$limit), PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Check if Google PageSpeed Insights API is configured with a valid key
     */
    public static function isConfigured(): bool {
        $apiKey = getSetting('google_pagespeed_api_key', '');
        if (!empty($apiKey)) return true;
        
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT credentials_json, is_connected FROM seo_integrations WHERE provider = 'google_pagespeed' LIMIT 1");
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $creds = !empty($row['credentials_json']) ? json_decode($row['credentials_json'], true) : [];
                return !empty($creds['api_key']);
            }
        } catch (\Throwable $e) {
            error_log('[PerformanceService] hasApiKey check failed: ' . $e->getMessage());
        }

        return false;
    }

    /**
     * Get aggregate performance metrics for Dashboard
     */
    public static function getAggregateStats(): array {
        $db = getDB();
        $stats = $db->query("
            SELECT 
                COUNT(*) as total_tests,
                AVG(performance_score) as avg_score,
                AVG(CASE WHEN device = 'mobile' THEN performance_score ELSE NULL END) as avg_mobile_score,
                AVG(CASE WHEN device = 'desktop' THEN performance_score ELSE NULL END) as avg_desktop_score,
                AVG(lcp_ms) as avg_lcp,
                AVG(inp_ms) as avg_inp,
                AVG(cls) as avg_cls,
                AVG(ttfb_ms) as avg_ttfb
            FROM seo_performance_reports
        ")->fetch(PDO::FETCH_ASSOC);

        $totalTests = (int)($stats['total_tests'] ?? 0);
        $isConfigured = self::isConfigured();

        return [
            'total_tests'       => $totalTests,
            'is_configured'     => $isConfigured,
            'avg_score'         => ($totalTests > 0 && $stats['avg_score'] !== null) ? (int)round((float)$stats['avg_score']) : null,
            'avg_mobile_score'  => ($totalTests > 0 && $stats['avg_mobile_score'] !== null) ? (int)round((float)$stats['avg_mobile_score']) : null,
            'avg_desktop_score' => ($totalTests > 0 && $stats['avg_desktop_score'] !== null) ? (int)round((float)$stats['avg_desktop_score']) : null,
            'avg_lcp'           => ($totalTests > 0 && $stats['avg_lcp'] !== null) ? (int)round((float)$stats['avg_lcp']) : null,
            'avg_inp'           => ($totalTests > 0 && $stats['avg_inp'] !== null) ? (int)round((float)$stats['avg_inp']) : null,
            'avg_cls'           => ($totalTests > 0 && $stats['avg_cls'] !== null) ? round((float)$stats['avg_cls'], 3) : null,
            'avg_ttfb'          => ($totalTests > 0 && $stats['avg_ttfb'] !== null) ? (int)round((float)$stats['avg_ttfb']) : null
        ];
    }
}
