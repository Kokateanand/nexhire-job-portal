<?php
/**
 * NexHire - Security Alert & Anomaly Spike Detection Service
 *
 * Monitors velocity of critical security events:
 * - auth.login_failed (brute force & credential stuffing)
 * - auth.password_reset (account takeover velocity & enumeration)
 * - security.access_denied_403 (directory traversal, probe & vulnerability scanning)
 * - admin.action (anomalous admin activity velocity)
 *
 * Enforces sliding-window event thresholds, manages alert cooldowns,
 * writes structured audit logs to writable/logs/security_alerts.log,
 * and dispatches administrator security notifications.
 */

namespace App\Services;

use RateLimiter;
use Mailer;
use Throwable;

class SecurityAlertService {

    /**
     * Threshold configurations: count of events within window seconds
     */
    protected static array $thresholds = [
        'auth.login_failed' => [
            'threshold' => 10,
            'window'    => 300, // 5 minutes
            'label'     => 'Failed Login Spike (Possible Brute-Force / Credential Stuffing)',
            'severity'  => 'HIGH',
            'action'    => 'Investigate IP for credential brute-forcing. Consider temporary IP blocking.',
        ],
        'auth.password_reset' => [
            'threshold' => 5,
            'window'    => 300, // 5 minutes
            'label'     => 'Password Reset Velocity Spike (Possible Account Takeover / Enumeration)',
            'severity'  => 'HIGH',
            'action'    => 'Review target accounts. Enforce CAPTCHA on password recovery.',
        ],
        'security.access_denied_403' => [
            'threshold' => 15,
            'window'    => 300, // 5 minutes
            'label'     => 'HTTP 403 Forbidden Access Spike (Possible Path Traversal / Vulnerability Scanning)',
            'severity'  => 'HIGH',
            'action'    => 'Review Web Application Firewall (WAF) logs and consider blocking the remote IP.',
        ],
        'admin.action' => [
            'threshold' => 25,
            'window'    => 300, // 5 minutes
            'label'     => 'Unusual Admin Action Velocity Spike',
            'severity'  => 'MEDIUM',
            'action'    => 'Verify that administrative operations are authorized by administrative personnel.',
        ],
    ];

    /**
     * Cooldown in seconds before dispatching duplicate external notifications for the same event type
     */
    protected const ALERT_COOLDOWN_SECONDS = 900; // 15 minutes

    /**
     * Record a security event, update sliding window counters, and check for unusual spikes
     *
     * @param string $eventType Event identifier (e.g. auth.login_failed, security.access_denied_403)
     * @param string|null $ip Remote IP address
     * @param array $details Context details (redacted in audit log when AuditService is loaded; callers should omit secrets)
     * @return array Status containing spiked, count, threshold, window
     */
    public static function recordEvent(string $eventType, ?string $ip = null, array $details = []): array {
        $normalizedType = self::normalizeEventType($eventType);
        if (!isset(self::$thresholds[$normalizedType])) {
            return ['spiked' => false, 'count' => 0];
        }

        $config = self::$thresholds[$normalizedType];
        $threshold = $config['threshold'];
        $window = $config['window'];
        $ip = $ip ?: (class_exists('RateLimiter') ? RateLimiter::getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));

        // 1. Increment IP-specific sliding window counter
        $ipKey = 'spike_' . md5($normalizedType . '_' . $ip);
        $ipCount = self::incrementSlidingWindow($ipKey, $window);

        // 2. Increment Global system-wide sliding window counter
        $globalKey = 'spike_global_' . md5($normalizedType);
        $globalCount = self::incrementSlidingWindow($globalKey, $window);

        $spiked = false;
        $activeCount = max($ipCount, $globalCount);
        $triggerSource = ($ipCount >= $threshold) ? "IP: {$ip}" : "Global Velocity ({$globalCount} across system)";

        // Global threshold is set at 2x IP threshold to detect distributed attacks
        if ($ipCount >= $threshold || $globalCount >= ($threshold * 2)) {
            $spiked = true;
            self::triggerSpikeAlert($normalizedType, $activeCount, $threshold, $ip, $triggerSource, $details);
        }

        return [
            'spiked'     => $spiked,
            'event_type' => $normalizedType,
            'ip'         => $ip,
            'count'      => $activeCount,
            'threshold'  => $threshold,
            'window'     => $window,
        ];
    }

    /**
     * Thread-safe atomic sliding-window counter using JSON storage in writable/rate_limits
     */
    protected static function incrementSlidingWindow(string $key, int $window): int {
        $dir = dirname(__DIR__, 2) . '/writable/rate_limits';
        nhEnsureDir($dir, 0755);

        $file = $dir . '/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $key) . '.json';
        $now = time();
        $cutoff = $now - $window;
        $timestamps = [];

        $fp = nhStreamCall(static fn () => fopen($file, 'c+'), $_);
        if (!$fp) {
            return 1;
        }

        if (flock($fp, LOCK_EX)) {
            $raw = '';
            while (!feof($fp)) {
                $raw .= fread($fp, 1024);
            }
            if (!empty($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $t) {
                        if ($t >= $cutoff) {
                            $timestamps[] = (int)$t;
                        }
                    }
                }
            }
            $timestamps[] = $now;
            $count = count($timestamps);

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, json_encode($timestamps));
            flock($fp, LOCK_UN);
            fclose($fp);
            return $count;
        }

        fclose($fp);
        return 1;
    }

    /**
     * Handle spike alert: write log, record audit event, and dispatch notifications
     */
    protected static function triggerSpikeAlert(
        string $eventType,
        int $count,
        int $threshold,
        string $ip,
        string $triggerSource,
        array $details = []
    ): void {
        $cooldownKey = 'alert_cooldown_' . md5($eventType);
        $cooldownFile = dirname(__DIR__, 2) . '/writable/rate_limits/' . $cooldownKey . '.json';
        $now = time();
        $inCooldown = false;

        if (file_exists($cooldownFile)) {
            $lastSent = (int)(nhReadFile($cooldownFile) ?? 0);
            if (($now - $lastSent) < self::ALERT_COOLDOWN_SECONDS) {
                $inCooldown = true;
            }
        }

        if (!$inCooldown) {
            nhWriteFileAtomic($cooldownFile, (string)$now, 0640);
        }

        // 1. Write structured record to writable/logs/security_alerts.log
        self::writeAlertLog($eventType, $count, $threshold, $ip, $triggerSource, $details, $inCooldown);

        // 2. High-priority system error log for syslog/WAF log ingestion
        error_log("[NEXHIRE SECURITY ALERT] {$eventType} threshold breached! {$count} events in 5m from {$triggerSource}." . ($inCooldown ? ' (Cooldown Active)' : ''));

        // 3. Dispatch external alerts if not in cooldown
        if (!$inCooldown) {
            // Record audit trail entry
            if (class_exists('App\Services\AuditService')) {
                AuditService::log(
                    'security.spike_alert_triggered',
                    "Security Spike Alert: {$eventType} reached {$count} events in 5 minutes (threshold: {$threshold}) from {$triggerSource}",
                    'security_alert',
                    null,
                    null,
                    [
                        'event_type'     => $eventType,
                        'count'          => $count,
                        'threshold'      => $threshold,
                        'ip'             => $ip,
                        'trigger_source' => $triggerSource,
                        'details'        => AuditService::redactArray($details),
                    ],
                    AuditService::CATEGORY_SECURITY
                );
            }

            self::dispatchEmailAlert($eventType, $count, $threshold, $ip, $triggerSource, $details);
            self::dispatchWebhookAlert($eventType, $count, $threshold, $ip, $triggerSource, $details);
        }
    }

    /**
     * Append structured entry to writable/logs/security_alerts.log
     */
    protected static function writeAlertLog(
        string $eventType,
        int $count,
        int $threshold,
        string $ip,
        string $triggerSource,
        array $details,
        bool $inCooldown
    ): void {
        $logDir = dirname(__DIR__, 2) . '/writable/logs';
        nhEnsureDir($logDir, 0755);

        $logFile = $logDir . '/security_alerts.log';
        $config = self::$thresholds[$eventType] ?? ['label' => $eventType, 'severity' => 'HIGH', 'action' => 'Investigate anomaly'];
        
        $sanitizedDetails = class_exists('App\Services\AuditService') 
            ? AuditService::redactArray($details) 
            : $details;

        $logEntry = sprintf(
            "[%s] [%s] [SPIKE_ALERT%s] Event: %s | Count: %d (Threshold: %d/300s) | Source: %s | Action: %s | Context: %s\n",
            date('Y-m-d H:i:s'),
            $config['severity'],
            $inCooldown ? '_THROTTLED' : '',
            $eventType,
            $count,
            $threshold,
            $triggerSource,
            $config['action'],
            json_encode($sanitizedDetails, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        );

        nhStreamCall(static fn () => file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX), $_);
    }

    /**
     * Dispatch email notification to site administrator or security address
     */
    protected static function dispatchEmailAlert(
        string $eventType,
        int $count,
        int $threshold,
        string $ip,
        string $triggerSource,
        array $details
    ): void {
        $adminEmail = function_exists('getSetting') 
            ? getSetting('security_alert_email', getSetting('admin_email', '')) 
            : '';

        if (empty($adminEmail) && function_exists('env')) {
            $adminEmail = env('SECURITY_ALERT_EMAIL') ?: env('ADMIN_EMAIL', '');
        }

        if (empty($adminEmail)) {
            return;
        }

        // Avoid blocking SMTP or socket timeouts during testing or array mail driver
        if (defined('TESTING') || (function_exists('env') && (env('APP_ENV') === 'testing' || env('MAIL_DRIVER') === 'array'))) {
            return;
        }

        $config = self::$thresholds[$eventType] ?? ['label' => $eventType, 'severity' => 'HIGH', 'action' => 'Investigate anomaly'];
        $brandName = function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $subject = "[SECURITY ALERT] " . $config['label'] . " detected on " . $brandName;

        $body = "SECURITY ANOMALY SPIKE DETECTED\n"
              . "===============================================\n"
              . "Severity   : " . $config['severity'] . "\n"
              . "Event Type : " . $eventType . " (" . $config['label'] . ")\n"
              . "Volume     : " . $count . " occurrences within 5 minutes\n"
              . "Threshold  : " . $threshold . " occurrences\n"
              . "Source     : " . $triggerSource . "\n"
              . "Time       : " . date('Y-m-d H:i:s T') . "\n\n"
              . "Recommended Action:\n"
              . $config['action'] . "\n\n"
              . "Context Details:\n"
              . json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n"
              . "===============================================\n"
              . "This alert is throttled to at most once every 15 minutes per event type.\n";

        try {
            if (class_exists('Mailer')) {
                // Queue alert asynchronously via email_queue table (non-blocking for HTTP request lifecycle)
                Mailer::queue(
                    $adminEmail,
                    'Administrator',
                    $subject,
                    '<pre style="font-family:monospace;white-space:pre-wrap;">' . htmlspecialchars($body, ENT_QUOTES, 'UTF-8') . '</pre>',
                    1,
                    'security_alert'
                );
            } elseif (function_exists('mail') && PHP_OS_FAMILY !== 'Windows') {
                $hostDom = function_exists('siteDomainHost') ? siteDomainHost() : 'example.com';
                $mailErr = null;
                $mailFn = static fn (): bool => mail($adminEmail, $subject, $body, "From: security@" . ($_SERVER['HTTP_HOST'] ?? $hostDom));
                $sent = function_exists('nhStreamCall') ? nhStreamCall($mailFn, $mailErr) : $mailFn();
                if (!$sent && $mailErr !== null) {
                    error_log("[SecurityAlertService] Security alert mail() failed: {$mailErr}");
                }
            }
        } catch (Throwable $e) {
            error_log("Failed to dispatch security alert email: " . $e->getMessage());
        }
    }

    /**
     * Dispatch optional webhook notification (Slack, Discord, PagerDuty, SIEM)
     */
    protected static function dispatchWebhookAlert(
        string $eventType,
        int $count,
        int $threshold,
        string $ip,
        string $triggerSource,
        array $details
    ): void {
        $webhookUrl = function_exists('getSetting') 
            ? getSetting('security_alert_webhook', '') 
            : '';

        if (empty($webhookUrl) && function_exists('env')) {
            $webhookUrl = env('SECURITY_ALERT_WEBHOOK', '');
        }

        if (empty($webhookUrl) || !filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
            return;
        }
        $ssrfErr = null;
        if (function_exists('isSafeRemoteUrl') && !isSafeRemoteUrl((string)$webhookUrl, false, $ssrfErr)) {
            error_log('[SecurityAlertService] Blocked unsafe alert webhook URL: ' . ($ssrfErr ?: 'restricted target'));
            return;
        }

        $payload = json_encode([
            'text' => "[SECURITY ALERT] " . (self::$thresholds[$eventType]['label'] ?? $eventType),
            'event_type' => $eventType,
            'count' => $count,
            'threshold' => $threshold,
            'source' => $triggerSource,
            'timestamp' => date('c'),
            'details' => $details,
        ]);

        if (function_exists('curl_init')) {
            $ch = curl_init($webhookUrl);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            curl_exec($ch);
            curl_close($ch);
        }
    }

    /**
     * Normalize event names to registered threshold keys
     */
    protected static function normalizeEventType(string $eventType): string {
        $lower = strtolower($eventType);
        if (str_contains($lower, 'login_failed') || str_contains($lower, 'login_fail')) {
            return 'auth.login_failed';
        }
        if (str_contains($lower, 'password_reset') || str_contains($lower, 'reset_password') || str_contains($lower, 'forgot_password')) {
            return 'auth.password_reset';
        }
        if (str_contains($lower, '403') || str_contains($lower, 'access_denied') || str_contains($lower, 'forbidden')) {
            return 'security.access_denied_403';
        }
        if (str_starts_with($lower, 'admin.') || str_starts_with($lower, 'admin_')) {
            return 'admin.action';
        }
        return $eventType;
    }

    /**
     * Get configured thresholds
     */
    public static function getThresholds(): array {
        return self::$thresholds;
    }

    /**
     * Reset counters for a given key (used for tests and admin resets)
     */
    public static function resetCounters(string $eventType, ?string $ip = null): void {
        $normalizedType = self::normalizeEventType($eventType);
        $dir = dirname(__DIR__, 2) . '/writable/rate_limits';
        $ip = $ip ?: '127.0.0.1';
        $ipKey = 'spike_' . md5($normalizedType . '_' . $ip);
        $globalKey = 'spike_global_' . md5($normalizedType);
        $cooldownKey = 'alert_cooldown_' . md5($normalizedType);

        nhSafeUnlink($dir . '/' . $ipKey . '.json');
        nhSafeUnlink($dir . '/' . $globalKey . '.json');
        nhSafeUnlink($dir . '/' . $cooldownKey . '.json');
    }
}

// Global class alias
if (!class_exists('SecurityAlertService', false)) {
    class_alias('App\\Services\\SecurityAlertService', 'SecurityAlertService');
}
