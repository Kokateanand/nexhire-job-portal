<?php
/**
 * NexHire — Mailer (SMTP Email System)
 * Secure email sending with queue support and HTML templates
 */
class Mailer {
    private static bool $smtpOffline = false;
    private static string $lastError = '';

    public static function setSmtpOffline(bool $offline): void {
        self::$smtpOffline = $offline;
    }

    public static function isSmtpOffline(): bool {
        return self::$smtpOffline;
    }

    public static function getLastError(): string {
        return self::$lastError;
    }

    public static function setLastError(string $error): void {
        self::$lastError = $error;
    }
    
    public static function wrapBrandedHtml(string $bodyHtml, ?string $title = null): string {
        if ($bodyHtml === '' || str_contains($bodyHtml, 'data-brand-wrapped="1"') || preg_match('/<!doctype|<html\b/i', $bodyHtml)) {
            return $bodyHtml;
        }
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : [
            'primary'      => '#6C63FF',
            'primary_dark' => '#5A52E0',
            'accent'       => '#00D2D3',
            'font_sans'    => 'Inter, Arial, sans-serif',
            'font_heading' => 'Outfit, Arial, sans-serif',
        ];
        $brandName = function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $safeBrand = htmlspecialchars($brandName, ENT_QUOTES, 'UTF-8');
        $tagline = function_exists('getSetting') ? trim((string)getSetting('site_tagline', '')) : '';
        $safeTagline = htmlspecialchars($tagline, ENT_QUOTES, 'UTF-8');
        $logoUrl = function_exists('siteBrandLogoUrl') ? siteBrandLogoUrl('desktop') : '';
        $badgeText = function_exists('getSetting') ? trim((string)getSetting('site_logo_badge', '')) : '';
        if ($badgeText === '') {
            $badgeText = mb_strtoupper(mb_substr($brandName, 0, 1));
        }
        $safeBadge = htmlspecialchars($badgeText, ENT_QUOTES, 'UTF-8');
        $supportEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : '';
        $safeSupport = htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8');
        $copyright = function_exists('renderCopyrightText') ? renderCopyrightText() : ('© ' . date('Y') . ' ' . $safeBrand . '. All rights reserved.');
        $pColor = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $aColor = htmlspecialchars($tokens['accent'], ENT_QUOTES, 'UTF-8');
        $fontSans = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $fontHead = htmlspecialchars($tokens['font_heading'], ENT_QUOTES, 'UTF-8');

        $logoBlock = $logoUrl !== ''
            ? '<img src="' . htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8') . '" alt="' . $safeBrand . '" width="144" height="36" style="max-height:36px;max-width:100%;width:auto;height:auto;vertical-align:middle;border:0;">'
            : '<span style="display:inline-block;padding:6px 12px;border-radius:8px;background:' . $pColor . ';color:#ffffff;font-family:' . $fontHead . ';font-weight:800;font-size:15px;margin-right:8px;vertical-align:middle;">' . $safeBadge . '</span>'
              . '<span style="font-family:' . $fontHead . ';font-size:19px;font-weight:800;color:#0f172a;vertical-align:middle;">' . $safeBrand . '</span>';

        return '<div data-brand-wrapped="1" style="margin:0;padding:24px 12px;background:#f8fafc;font-family:' . $fontSans . ';color:#1e293b;line-height:1.6;">'
            . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;">'
            . '<div style="height:4px;background:linear-gradient(90deg,' . $pColor . ',' . $aColor . ');"></div>'
            . '<div style="padding:18px 24px;border-bottom:1px solid #f1f5f9;">'
            . $logoBlock
            . ($safeTagline !== '' ? '<div style="font-size:12px;color:#64748b;margin-top:4px;">' . $safeTagline . '</div>' : '')
            . '</div>'
            . '<div style="padding:24px;font-family:' . $fontSans . ';">' . $bodyHtml . '</div>'
            . '<div style="padding:16px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;text-align:center;">'
            . '<div>' . $copyright . '</div>'
            . ($safeSupport !== '' ? '<div style="margin-top:4px;">Support: <a href="mailto:' . $safeSupport . '" style="color:' . $pColor . ';text-decoration:none;">' . $safeSupport . '</a></div>' : '')
            . '</div>'
            . '</div>'
            . '</div>';
    }

    /**
     * Check whether an email address is suppressed (hard bounce or spam complaint).
     */
    public static function isEmailSuppressed(string $email, ?PDO $db = null): bool {
        $clean = strtolower(trim($email));
        if ($clean === '') return false;
        $db = $db ?? getDB();
        try {
            $stmt = $db->prepare("SELECT 1 FROM email_suppressions WHERE email = ? LIMIT 1");
            $stmt->execute([$clean]);
            return (bool)$stmt->fetchColumn();
        } catch (\Throwable $e) {
            error_log('Mailer::isEmailSuppressed failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Add an email address to email_suppressions (bounce, spam complaint, manual block).
     */
    public static function recordSuppression(string $email, string $reason = 'bounce', string $details = '', ?PDO $db = null): bool {
        $clean = strtolower(trim($email));
        if ($clean === '' || !filter_var($clean, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $allowedReasons = ['bounce', 'spam_complaint', 'manual'];
        if (!in_array($reason, $allowedReasons, true)) {
            $reason = 'bounce';
        }
        $db = $db ?? getDB();
        try {
            $stmt = $db->prepare("
                INSERT INTO email_suppressions (email, reason, details, created_at)
                VALUES (?, ?, ?, NOW())
                ON DUPLICATE KEY UPDATE reason = VALUES(reason), details = VALUES(details)
            ");
            return $stmt->execute([$clean, $reason, mb_substr(trim($details), 0, 480)]);
        } catch (\Throwable $e) {
            error_log('Mailer::recordSuppression error: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Queue an email for sending (with optional inline attachments persisted in attachments_json)
     */
    public static function queue(string $toEmail, string $toName, string $subject, string $bodyHtml, int $priority = 5, ?string $templateKey = null, array $attachments = []): int {
        // Sanitize headers to prevent Email Header Injection (Checklist Item 2)
        $toEmail = str_replace(["\r", "\n"], '', $toEmail);
        $toName = str_replace(["\r", "\n"], '', $toName);
        $subject = str_replace(["\r", "\n"], '', $subject);
        $bodyHtml = self::wrapBrandedHtml($bodyHtml, $subject);

        $db = getDB();
        if (self::isEmailSuppressed($toEmail, $db)) {
            $stmtSupp = $db->prepare("INSERT INTO email_queue (to_email, to_name, subject, template_key, body_html, priority, status, error_message) VALUES (:to, :name, :sub, :tkey, :body, :pri, 'failed', 'Suppressed: address previously bounced or reported spam')");
            $stmtSupp->execute([
                'to' => $toEmail, 'name' => $toName, 'sub' => $subject,
                'tkey' => $templateKey, 'body' => $bodyHtml, 'pri' => $priority,
            ]);
            return (int)$db->lastInsertId();
        }

        $encodedAttachments = null;
        if (!empty($attachments)) {
            $norm = [];
            foreach ($attachments as $att) {
                if (is_array($att) && !empty($att['filename']) && isset($att['content'])) {
                    $norm[] = [
                        'filename'       => preg_replace('/[^a-zA-Z0-9._\-]/', '_', (string)$att['filename']),
                        'content_base64' => base64_encode((string)$att['content']),
                        'mime'           => (string)($att['mime'] ?? 'application/octet-stream'),
                    ];
                }
            }
            if (!empty($norm)) {
                $encodedAttachments = json_encode($norm);
            }
        }

        $db = getDB();
        $stmt = $db->prepare("INSERT INTO email_queue (to_email, to_name, subject, template_key, body_html, attachments_json, priority, status) VALUES (:to, :name, :sub, :tkey, :body, :att, :pri, 'pending')");
        $stmt->execute([
            'to' => $toEmail, 'name' => $toName, 'sub' => $subject,
            'tkey' => $templateKey, 'body' => $bodyHtml, 'att' => $encodedAttachments, 'pri' => $priority,
        ]);
        return (int) $db->lastInsertId();
    }

    /**
     * Send email using template
     */
    public static function sendTemplate(string $templateKey, string $toEmail, string $toName, array $vars = [], int $priority = 5, array $attachments = []): ?int {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM email_templates WHERE (template_key = :key OR slug = :key2) AND is_active = 1 LIMIT 1");
        $stmt->execute(['key' => $templateKey, 'key2' => $templateKey]);
        $template = $stmt->fetch();
        
        if (!$template) return null;
        
        // Replace variables in subject and body
        $subject = $template['subject'];
        $body = $template['body'];
        
        // Add site-wide and default variables
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'accent' => '#00D2D3', 'font_sans' => 'Inter, sans-serif'];
        $appNameDef = defined('APP_NAME') ? (string)APP_NAME : 'Job Portal';
        $baseUrlDef = defined('BASE_URL') ? (string)BASE_URL : 'http://localhost';
        $vars['site_name'] = $vars['site_name'] ?? (function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', $appNameDef));
        $vars['site_url'] = $vars['site_url'] ?? $baseUrlDef;
        $vars['currency_symbol'] = $vars['currency_symbol'] ?? (function_exists('currencySymbol') ? currencySymbol() : getSetting('currency_symbol', '₹'));
        $vars['currency_code'] = $vars['currency_code'] ?? (function_exists('currencyCode') ? currencyCode() : strtoupper((string)getSetting('currency', 'INR')));
        $vars['brand_primary_color'] = $vars['brand_primary_color'] ?? $tokens['primary'];
        $vars['brand_accent_color'] = $vars['brand_accent_color'] ?? $tokens['accent'];
        $vars['brand_font_family'] = $vars['brand_font_family'] ?? $tokens['font_sans'];
        $vars['brand_logo_url'] = $vars['brand_logo_url'] ?? (function_exists('siteBrandLogoUrl') ? siteBrandLogoUrl('desktop') : '');
        $vars['support_email'] = $vars['support_email'] ?? (function_exists('siteSupportEmail') ? siteSupportEmail() : '');
        $vars['email'] = $vars['email'] ?? $toEmail;
        $vars['name'] = $vars['name'] ?? $toName;
        $vars['user_name'] = $vars['user_name'] ?? $toName;
        
        foreach ($vars as $key => $value) {
            $valStr = (string)$value;
            $subjectVal = preg_replace('/[\r\n]+/', ' ', strip_tags($valStr));
            $subject = str_replace('{{' . $key . '}}', $subjectVal, $subject);

            $isRawHtml = str_ends_with($key, '_html') || str_ends_with($key, '_cards') || in_array($key, ['job_cards', 'body_content', 'html_content']);
            $bodyVal = $isRawHtml ? $valStr : htmlspecialchars($valStr, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $body = str_replace('{{' . $key . '}}', $bodyVal, $body);
        }
        
        if (!empty($attachments)) {
            return self::queue($toEmail, $toName, $subject, $body, $priority, $templateKey, $attachments);
        }
        return self::queue($toEmail, $toName, $subject, $body, $priority, $templateKey);
    }

    private static function isPlaceholderValue(string $val): bool {
        $lower = strtolower(trim($val));
        if ($lower === '') {
            return true;
        }
        return str_starts_with($lower, 'your_')
            || str_starts_with($lower, 'change_this')
            || str_contains($lower, '_placeholder')
            || $lower === 'noreply@yourdomain.com'
            || str_ends_with($lower, '@yourdomain.com');
    }

    /**
     * Resolve effective SMTP configuration (explicit DB settings take priority over .env defaults).
     */
    public static function getSmtpConfig(): array {
        $dbEnabled = getSetting('smtp_enabled', '');
        if ($dbEnabled === '') {
            $dbEnabled = getSetting('mail_smtp_enabled', '');
        }
        $envEnabled = function_exists('env') ? env('MAIL_ENABLED') : null;
        if ($dbEnabled !== '') {
            $enabled = ($dbEnabled === '1') ? '1' : '0';
        } elseif ($envEnabled !== null && $envEnabled !== '') {
            $enabled = in_array(strtolower((string)$envEnabled), ['1', 'true', 'yes', 'on'], true) ? '1' : '0';
        } else {
            $enabled = '0';
        }

        $host = trim((string)(getSetting('smtp_host', '') ?: getSetting('mail_host', '') ?: (function_exists('env') ? env('MAIL_HOST', '') : '')));
        $port = (int)(getSetting('smtp_port', '') ?: getSetting('mail_port', '') ?: (function_exists('env') ? env('MAIL_PORT', '587') : '587'));
        if ($port <= 0) {
            $port = 587;
        }
        $encryption = strtolower(trim((string)(getSetting('smtp_encryption', '') ?: getSetting('mail_encryption', '') ?: (function_exists('env') ? env('MAIL_ENCRYPTION', 'tls') : 'tls'))));
        if ($port === 465 && ($encryption === '' || $encryption === 'tls')) {
            $encryption = 'ssl';
        } elseif ($port === 587 && ($encryption === '' || $encryption === 'ssl')) {
            $encryption = 'tls';
        }

        $username = trim((string)(getSetting('smtp_username', '') ?: getSetting('mail_username', '') ?: (function_exists('env') ? env('MAIL_USERNAME', '') : '')));
        if (self::isPlaceholderValue($username)) {
            $username = '';
        }
        $rawPassword = (string)(getSetting('smtp_password', '') ?: getSetting('mail_password', '') ?: (function_exists('env') ? env('MAIL_PASSWORD', '') : ''));
        $password = self::decryptSmtpPassword($rawPassword);
        if (self::isPlaceholderValue($password)) {
            $password = '';
        }
        if ($password !== '' && (str_contains(strtolower($host), 'gmail.com') || str_contains(strtolower($host), 'googlemail.com'))) {
            // Google displays 16-character App Passwords grouped with spaces ("xxxx xxxx xxxx xxxx")
            $password = preg_replace('/\s+/', '', $password) ?? $password;
        }

        $siteNameFallback = function_exists('siteBrandName') ? siteBrandName() : (defined('APP_NAME') ? APP_NAME : 'Portal');
        $siteDomainSlug = preg_replace('/[^a-z0-9]+/i', '', strtolower((string)$siteNameFallback)) ?: 'portal';
        $dbFromRaw = trim((string)(getSetting('from_email', '') ?: getSetting('mail_from_address', '')));
        $envFromRaw = trim((string)(function_exists('env') ? (env('MAIL_FROM_ADDRESS') ?: env('MAIL_FROM_EMAIL') ?: '') : ''));
        $fromEmailRaw = $dbFromRaw !== '' ? $dbFromRaw : (!self::isPlaceholderValue($envFromRaw) ? $envFromRaw : '');
        if (($fromEmailRaw === '' || str_contains(strtolower($host), 'gmail.com')) && filter_var($username, FILTER_VALIDATE_EMAIL)) {
            if ($fromEmailRaw === '' || self::isPlaceholderValue($fromEmailRaw) || str_contains(strtolower($host), 'gmail.com')) {
                $fromEmailRaw = $username;
            }
        }
        $fromEmail = str_replace(["\r", "\n"], '', trim((string)$fromEmailRaw) ?: ('noreply@' . $siteDomainSlug . '.com'));
        $fromNameRaw = getSetting('from_name', '') ?: (function_exists('env') ? (env('MAIL_FROM_NAME') ?: '') : '');
        $fromName = str_replace(["\r", "\n"], '', trim((string)$fromNameRaw) ?: $siteNameFallback);

        return [
            'enabled'    => $enabled,
            'host'       => $host,
            'port'       => $port,
            'encryption' => $encryption,
            'username'   => $username,
            'password'   => $password,
            'from_email' => $fromEmail,
            'from_name'  => $fromName,
        ];
    }

    /**
     * Check whether authenticated SMTP is enabled and ready to send.
     */
    public static function isSmtpConfigured(): bool {
        $cfg = self::getSmtpConfig();
        if ($cfg['enabled'] !== '1' || $cfg['host'] === '') {
            return false;
        }
        if (in_array(strtolower($cfg['host']), ['localhost', '127.0.0.1'], true)) {
            return true;
        }
        return $cfg['username'] !== '' && $cfg['password'] !== '';
    }

    /**
     * Update an existing email_queue row to reflect real delivery outcome.
     */
    private static function updateQueueStatus(int $queueId, bool $sent, string $error = ''): void {
        if ($queueId <= 0) {
            return;
        }
        try {
            $db = getDB();
            if ($sent) {
                $db->prepare("UPDATE email_queue SET status = 'sent', attempts = attempts + 1, sent_at = NOW(), error_message = NULL, updated_at = NOW() WHERE id = ?")
                   ->execute([$queueId]);
            } else {
                $cleanErr = mb_substr(trim($error !== '' ? $error : 'SMTP delivery failed or not configured.'), 0, 500);
                // Keep immediate dispatch failure queued for automatic retries until max_attempts is reached
                $db->prepare("
                    UPDATE email_queue
                    SET attempts = attempts + 1,
                        status = IF(attempts + 1 < GREATEST(1, COALESCE(max_attempts, 3)), 'queued', 'failed'),
                        error_message = ?,
                        updated_at = NOW()
                    WHERE id = ?
                ")->execute([$cleanErr, $queueId]);
            }
        } catch (\Throwable $e) {
            error_log('[Mailer::updateQueueStatus] ' . $e->getMessage());
        }
    }

    /**
     * Log email to email_queue, attempt immediate SMTP dispatch, and record truthful status.
     */
    public static function sendImmediateWithLog(
        string $to,
        ?string $toName,
        string $subject,
        string $body,
        string $templateKey = 'system',
        int $priority = 1,
        array $attachments = []
    ): bool {
        self::$lastError = '';
        $queueId = 0;
        try {
            $queueId = self::queue($to, (string)($toName ?? ''), $subject, $body, $priority, $templateKey, $attachments);
        } catch (\Throwable $e) {
            error_log("Mailer: Failed to log outbox email ({$templateKey}): " . $e->getMessage());
        }

        $ok = self::sendSmtp($to, $toName, $subject, $body, $attachments);
        self::updateQueueStatus($queueId, $ok, self::$lastError);
        return $ok;
    }

    /**
     * Compatibility alias for PhpMailerAdapter and EmailService callers.
     */
    public static function sendImmediate(string $to, ?string $toName, string $subject, string $body): bool {
        return self::sendImmediateWithLog($to, $toName, $subject, $body, 'transactional', 1);
    }

    public static function send(string $to, string $subject, string $htmlBody, string $textBody = ''): bool {
        return self::sendImmediateWithLog($to, '', $subject, $htmlBody, 'direct', 1);
    }

    public static function sendRaw(string $to, string $subject, string $body): bool {
        return self::sendImmediateWithLog($to, '', $subject, $body, 'security_alert', 1);
    }

    /**
     * Send verification OTP immediately (with queue backup and honest outbox telemetry)
     */
    public static function sendOTP(string $email, string $otp, string $name, int $expiry): bool {
        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $safeOtp  = htmlspecialchars($otp, ENT_QUOTES, 'UTF-8');
        $safeSite = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');

        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6c63ff', 'font_sans' => 'Inter,sans-serif'];
        $safePrimary = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $safeFont = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $subject = "Your Verification Code - {$siteName}";
        $body = "
        <div style='font-family:{$safeFont};'>
            <div style='text-align:center;margin-bottom:20px'>
                <h2 style='color:{$safePrimary};margin:0'>{$safeSite} Verification</h2>
            </div>
            <div style='background:#fff;padding:24px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.02)'>
                <p>Hi {$safeName},</p>
                <p>Use the following security code to verify your email address:</p>
                <div style='background:#f1f3f9;padding:15px;text-align:center;font-size:24px;font-weight:700;letter-spacing:4px;color:#333;margin:20px 0;border-radius:6px;border:1px dashed {$safePrimary}'>
                    {$safeOtp}
                </div>
                <p style='font-size:13px;color:#666'>This code is valid for <strong>" . intval($expiry) . "</strong> minutes.</p>
                <p style='font-size:12px;color:#999;margin-top:20px'>If you did not request this, please ignore this email.</p>
            </div>
        </div>";

        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT subject, body FROM email_templates WHERE (template_key = 'otp' OR slug = 'otp' OR slug = 'otp-verification') AND is_active = 1 LIMIT 1");
            $stmt->execute();
            $tpl = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($tpl && !empty($tpl['body'])) {
                $curCode = function_exists('currencyCode') ? currencyCode() : (function_exists('getSetting') ? getSetting('currency', 'INR') : 'INR');
                $curSym  = function_exists('currencySymbol') ? currencySymbol() : (function_exists('getSetting') ? getSetting('currency_symbol', '₹') : '₹');
                $vars = [
                    'name'            => $name,
                    'otp'             => $otp,
                    'expiry_minutes'  => (string)intval($expiry),
                    'purpose'         => 'verification',
                    'site_name'       => $siteName,
                    'site_url'        => defined('APP_URL') ? APP_URL : '',
                    'currency_code'   => $curCode,
                    'currency_symbol' => $curSym,
                ];
                $rawSubject = (string)($tpl['subject'] ?? $subject);
                $rawBody = (string)$tpl['body'];
                foreach ($vars as $k => $v) {
                    $rawSubject = str_replace('{{' . $k . '}}', str_replace(["\r", "\n"], '', (string)$v), $rawSubject);
                    $rawBody = str_replace('{{' . $k . '}}', htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'), $rawBody);
                }
                $subject = $rawSubject;
                $body = $rawBody;
            }
        } catch (\Throwable $e) {
            error_log("[Mailer::sendOTP Template Fallback] " . $e->getMessage());
        }

        return self::sendImmediateWithLog($email, $name, $subject, $body, 'otp_verification', 1);
    }

    /**
     * Send email directly / immediately using active SMTP configuration
     */
    public static function sendImmediateDirect(string $to, ?string $toName, string $subject, string $body): bool {
        return self::sendImmediateWithLog($to, $toName, $subject, $body, 'direct_test', 1);
    }

    /**
     * Send test email using an explicit SMTP configuration array (without mutating global settings).
     */
    public static function sendWithCustomConfig(array $cfg, string $to, ?string $toName, string $subject, string $body): bool {
        self::$lastError = '';
        $to = str_replace(["\r", "\n"], '', trim($to));
        $toName = $toName ? str_replace(["\r", "\n"], '', $toName) : null;
        $subject = str_replace(["\r", "\n"], '', $subject);
        $fromEmail = str_replace(["\r", "\n"], '', trim((string)($cfg['from_email'] ?? $cfg['username'] ?? '')));
        $fromName = str_replace(["\r", "\n"], '', trim((string)($cfg['from_name'] ?? 'Portal Support')));
        $branded = self::wrapBrandedHtml($body, $subject);
        $fullHtml = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#f0f2f5">' . $branded . '</body></html>';
        return self::sendViaSmtp($to, $toName, $subject, $fullHtml, $fromEmail, $fromName, $cfg);
    }

    /**
     * Send password reset code or link immediately (with queue backup and honest outbox telemetry)
     */
    public static function sendPasswordReset(string $email, string $otpOrLink, string $name, int $expiry = 60): bool {
        if (str_starts_with($otpOrLink, 'http://') || str_starts_with($otpOrLink, 'https://') || str_contains($otpOrLink, '/reset-password')) {
            return self::sendPasswordResetLink($email, $otpOrLink, $name, $expiry);
        }

        $siteName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $subject = "Reset Your Password - {$siteName}";
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6366f1', 'font_sans' => 'Inter,sans-serif'];
        $safeFont = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $body = "
        <div style='font-family:{$safeFont};max-width:500px;margin:0 auto;padding:30px;background:#f8f9fa;border-radius:12px;border:1px solid #e2e8f0'>
            <div style='text-align:center;margin-bottom:20px'>
                <h2 style='color:#e74c3c;margin:0'>Password Reset Request</h2>
            </div>
            <div style='background:#fff;padding:24px;border-radius:8px;box-shadow:0 2px 4px rgba(0,0,0,0.02)'>
                <p>Hi " . htmlspecialchars($name) . ",</p>
                <p>You requested to reset your password. Use the following recovery code:</p>
                <div style='background:#fff0f0;padding:15px;text-align:center;font-size:24px;font-weight:700;letter-spacing:4px;color:#e74c3c;margin:20px 0;border-radius:6px;border:1px dashed #e74c3c'>
                    " . htmlspecialchars($otpOrLink) . "
                </div>
                <p style='font-size:13px;color:#666'>This code is valid for <strong>" . intval($expiry) . "</strong> minutes.</p>
                <p style='font-size:12px;color:#999;margin-top:20px'>If you did not request this, please secure your account immediately.</p>
            </div>
        </div>";
        return self::sendImmediateWithLog($email, $name, $subject, $body, 'password_reset', 1);
    }

    /**
     * Send password reset link with cryptographically secure random token (with queue backup and honest outbox telemetry)
     */
    public static function sendPasswordResetLink(string $email, string $resetLink, string $name, int $expiryMinutes = 60): bool {
        $appName = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : (defined('APP_NAME') ? APP_NAME : 'Job Portal');
        $subject = "Reset Your Password - " . $appName;
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6366f1', 'font_sans' => 'Inter,sans-serif'];
        $safePrimary = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $safeFont = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $body = "
        <div style='font-family:{$safeFont};color:#1e293b'>
            <div style='text-align:center;margin-bottom:20px'>
                <h2 style='color:#e74c3c;margin:0;font-size:22px;font-weight:700'>Password Reset Request</h2>
            </div>
            <div style='background:#ffffff;padding:20px;border-radius:8px;border:1px solid #edf2f7'>
                <p style='font-size:15px;line-height:1.5;margin-top:0'>Hello <strong>{$safeName}</strong>,</p>
                <p style='font-size:14px;line-height:1.6;color:#475569'>We received a request to reset the password for your {$appName} account. Click the button below to choose a new password:</p>
                <div style='text-align:center;margin:28px 0'>
                    <a href='{$safeLink}' style='background-color:{$safePrimary};color:#ffffff;padding:12px 28px;font-size:15px;font-weight:600;text-decoration:none;border-radius:6px;display:inline-block;'>Reset Password</a>
                </div>
                <p style='font-size:13px;line-height:1.6;color:#64748b;margin-bottom:8px'>Or copy and paste this secure link into your browser:</p>
                <p style='font-size:12px;word-break:break-all;background:#f1f5f9;padding:10px 14px;border-radius:6px;border:1px solid #e2e8f0;color:#334155;margin-top:0'>{$safeLink}</p>
                <div style='margin-top:24px;padding-top:16px;border-top:1px solid #f1f5f9;font-size:13px;color:#64748b'>
                    <p style='margin:4px 0'>&#9201;&#65039; This link is single-use and will expire in <strong>{$expiryMinutes} minutes</strong>.</p>
                    <p style='margin:4px 0'>&#128274; If you did not request a password reset, no action is needed and your account remains secure.</p>
                </div>
            </div>
        </div>";

        return self::sendImmediateWithLog($email, $name, $subject, $body, 'password_reset_link', 1);
    }

    /**
     * Process pending emails in queue (called by cron)
     * Follows strict state machine:
     * queued -> reserved -> sending -> sent
     * On failure: sending -> queued (retry) -> failed permanently (attempts >= max_attempts)
     */
    public static function processQueue(int $batchSize = 20): array {
        $db = getDB();
        $results = ['sent' => 0, 'failed' => 0, 'skipped' => 0];
        $consecutiveFailures = 0;
        
        // 1. Recover stale reserved or sending emails (crash/timeout recovery)
        $db->exec("
            UPDATE email_queue 
            SET status = IF(attempts < max_attempts, 'queued', 'failed'),
                error_message = IF(attempts < max_attempts, 'Previous send attempt timed out, retrying', 'Max attempts reached after worker timeout')
            WHERE status IN ('reserved', 'sending') 
              AND updated_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ");

        // 2. Get pending, queued, or legacy blank-status emails within retry budget
        $stmt = $db->prepare("SELECT id, to_email, to_name, subject, body_html, attachments_json, priority, status, attempts, max_attempts
                              FROM email_queue 
                               WHERE (status IN ('pending', 'queued') OR status = '')
                                 AND attempts < GREATEST(1, COALESCE(max_attempts, 3))
                                 AND (attempts = 0 OR updated_at <= DATE_SUB(NOW(), INTERVAL POW(2, LEAST(attempts, 6)) MINUTE))
                               ORDER BY priority ASC, created_at ASC 
                               LIMIT :batch");
        $stmt->bindValue(':batch', $batchSize, PDO::PARAM_INT);
        $stmt->execute();
        $emails = $stmt->fetchAll();

        $claimStmt = $db->prepare("
            UPDATE email_queue
            SET status = 'reserved', attempts = attempts + 1, updated_at = NOW()
            WHERE id = :id AND (status IN ('pending', 'queued') OR status = '')
        ");
        $sendingStmt = $db->prepare("UPDATE email_queue SET status = 'sending', updated_at = NOW() WHERE id = :id");
        $invalidEmailStmt = $db->prepare("UPDATE email_queue SET status = 'failed', error_message = 'Invalid recipient email format', updated_at = NOW() WHERE id = :id");
        $sentStmt = $db->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW(), error_message = NULL, updated_at = NOW() WHERE id = :id");
        $retryStmt = $db->prepare("UPDATE email_queue SET status = :s, error_message = :err, updated_at = NOW() WHERE id = :id");
        
        foreach ($emails as $email) {
            // Atomic reservation: status queued/pending -> reserved
            $claimStmt->execute(['id' => $email['id']]);
            if ($claimStmt->rowCount() === 0) {
                // Another concurrent worker claimed this email
                $results['skipped']++;
                continue;
            }

            // Reserved -> sending
            $sendingStmt->execute(['id' => $email['id']]);

            // Validate recipient format & bounce/spam suppression before network dispatch
            if (!filter_var($email['to_email'], FILTER_VALIDATE_EMAIL)) {
                $invalidEmailStmt->execute(['id' => $email['id']]);
                $results['failed']++;
                continue;
            }
            if (self::isEmailSuppressed((string)$email['to_email'], $db)) {
                $retryStmt->execute([
                    's'   => 'failed',
                    'err' => 'Suppressed address (bounce / spam complaint)',
                    'id'  => $email['id'],
                ]);
                $results['failed']++;
                continue;
            }
            
            $sent = false;
            $errorMsg = 'SMTP delivery failed';
            try {
                $queuedAttachments = [];
                if (!empty($email['attachments_json'])) {
                    $decodedAtt = json_decode((string)$email['attachments_json'], true);
                    if (is_array($decodedAtt)) {
                        foreach ($decodedAtt as $att) {
                            if (!empty($att['filename']) && !empty($att['content_base64'])) {
                                $queuedAttachments[] = [
                                    'filename' => (string)$att['filename'],
                                    'content'  => (string)base64_decode((string)$att['content_base64']),
                                    'mime'     => (string)($att['mime'] ?? 'application/octet-stream'),
                                ];
                            }
                        }
                    }
                }
                $sent = self::sendSmtp($email['to_email'], $email['to_name'], $email['subject'], $email['body_html'], $queuedAttachments);
                if (!$sent) {
                    $errorMsg = self::getLastError() ?: 'SMTP delivery failed';
                }
            } catch (Throwable $e) {
                $errorMsg = $e->getMessage();
                $sent = false;
            }
            
            if ($sent) {
                // sending -> sent
                $sentStmt->execute(['id' => $email['id']]);
                $results['sent']++;
                $consecutiveFailures = 0;
            } else {
                // Detect permanent hard bounces (5xx mailbox unknown) or spam rejections -> record suppression
                $lowErr = strtolower($errorMsg);
                if (preg_match('/\b55[0-4]\b|user unknown|no such user|mailbox unavailable|recipient rejected/i', $lowErr)) {
                    self::recordSuppression((string)$email['to_email'], 'bounce', $errorMsg, $db);
                } elseif (preg_match('/spam|complaint|blocked for abuse|blacklisted/i', $lowErr)) {
                    self::recordSuppression((string)$email['to_email'], 'spam_complaint', $errorMsg, $db);
                }

                $maxAttempts = max(1, (int)($email['max_attempts'] ?? 3));
                $newAttempts = ((int)($email['attempts'] ?? 0)) + 1;
                $isPermanent = ($newAttempts >= $maxAttempts);
                $newStatus = $isPermanent ? 'failed' : 'queued';
                $retryStmt->execute([
                    's' => $newStatus,
                    'err' => mb_substr($errorMsg, 0, 500),
                    'id' => $email['id']
                ]);
                $results['failed']++;
                $consecutiveFailures++;

                // Circuit breaker: If 3 consecutive emails fail due to SMTP network/connection failure, pause batch to prevent worker execution timeout
                if ($consecutiveFailures >= 3) {
                    error_log("Mailer: 3 consecutive SMTP delivery failures encountered. Halting queue processing early to conserve worker runtime.");
                    break;
                }
            }
        }
        
        return $results;
    }

    /**
     * Send via SMTP (uses PHP mail() or configured SMTP)
     */
    /**
     * Decrypt an encrypted SMTP password ('enc2:' AES-256-GCM or legacy 'enc:' AES-256-CBC)
     */
    public static function decryptSmtpPassword(string $password): string {
        if (str_starts_with($password, 'enc2:') || str_starts_with($password, 'enc:')) {
            $appKey = (defined('APP_KEY') && !empty(APP_KEY)) ? APP_KEY : (function_exists('env') ? (string)env('APP_KEY', '') : '');
            if (empty($appKey)) {
                throw new RuntimeException("APP_KEY must be configured in environment for SMTP encryption.");
            }
            if (function_exists('decryptSettingSecret')) {
                return decryptSettingSecret($password);
            }
        }
        return $password;
    }

    /**
     * Encrypt an SMTP password for secure database storage using authenticated AES-256-GCM
     */
    public static function encryptSmtpPassword(string $password): string {
        $appKey = (defined('APP_KEY') && !empty(APP_KEY)) ? APP_KEY : (function_exists('env') ? (string)env('APP_KEY', '') : '');
        if (empty($appKey)) {
            throw new RuntimeException("APP_KEY must be configured in environment for SMTP encryption.");
        }
        if (function_exists('encryptSettingSecret')) {
            return encryptSettingSecret($password);
        }
        if (!class_exists(\App\Core\Crypto::class) && file_exists(__DIR__ . '/Crypto.php')) {
            require_once __DIR__ . '/Crypto.php';
        }
        return \App\Core\Crypto::encrypt($password, 'setting');
    }

    private static function sendSmtp(string $to, ?string $toName, string $subject, string $body, array $attachments = []): bool {
        if (self::$smtpOffline) {
            self::$lastError = 'SMTP gateway is temporarily paused due to repeated connection failures.';
            return false;
        }
        // Sanitize headers to prevent Email Header Injection
        $to = str_replace(["\r", "\n"], '', $to);
        $toName = $toName ? str_replace(["\r", "\n"], '', $toName) : null;
        $subject = str_replace(["\r", "\n"], '', $subject);

        $cfg = self::getSmtpConfig();
        $fromEmail = $cfg['from_email'];
        $fromName = $cfg['from_name'];

        // Wrap body in full HTML document
        $fullHtml = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;padding:0;background:#f0f2f5">' . $body . '</body></html>';

        if (self::isSmtpConfigured()) {
            return self::sendViaSmtp($to, $toName, $subject, $fullHtml, $fromEmail, $fromName, $cfg, $attachments);
        }

        if ($cfg['enabled'] === '1') {
            self::$lastError = 'SMTP is enabled, but host/username/password credentials are not configured in Admin -> Site Customization -> OTP & Gateways.';
            return false;
        }

        // Only attempt local PHP mail() if a real local sendmail binary is configured
        $sendmailPath = trim((string) ini_get('sendmail_path'));
        if (!function_exists('mail') || $sendmailPath === '') {
            self::$lastError = 'SMTP email delivery is disabled or unconfigured. Configure SMTP host, port, username, and password in Admin Settings.';
            return false;
        }

        $headers = "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
        $headers .= "From: {$fromName} <{$fromEmail}>\r\n";
        $headers .= "Reply-To: {$fromEmail}\r\n";
        $headers .= "X-Mailer: " . (function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal') . "-mailer/1.0\r\n";

        $mailErr = null;
        $ok = (bool) (function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => mail($to, $subject, $fullHtml, $headers), $mailErr)
            : mail($to, $subject, $fullHtml, $headers));
        if (!$ok) {
            self::$lastError = 'SMTP is not enabled in settings and local mail() delivery failed. Configure SMTP in Admin Settings.';
            if ($mailErr !== null) {
                error_log("[Mailer] PHP mail() delivery failed: {$mailErr}");
            }
        }
        return $ok;
    }

    /**
     * Send via SMTP server using PHPMailer primary, with strict reply-code verification on socket fallback
     */
    private static function sendViaSmtp(string $to, ?string $toName, string $subject, string $body, string $fromEmail, string $fromName, ?array $cfg = null, array $attachments = []): bool {
        if (self::$smtpOffline) {
            self::$lastError = 'SMTP gateway offline.';
            return false;
        }

        $cfg = $cfg ?? self::getSmtpConfig();
        $host = trim((string)($cfg['host'] ?? ''));
        $port = (int)($cfg['port'] ?? 587);
        $encryption = strtolower(trim((string)($cfg['encryption'] ?? 'tls')));
        if ($port === 465 && ($encryption === '' || $encryption === 'tls')) {
            $encryption = 'ssl';
        } elseif ($port === 587 && ($encryption === '' || $encryption === 'ssl')) {
            $encryption = 'tls';
        }
        $username = trim((string)($cfg['username'] ?? ''));
        $password = (string)($cfg['password'] ?? '');
        if ($password !== '' && (str_contains(strtolower($host), 'gmail.com') || str_contains(strtolower($host), 'googlemail.com'))) {
            $password = preg_replace('/\s+/', '', $password) ?? $password;
        }

        if ($host === '' || (!in_array(strtolower($host), ['localhost', '127.0.0.1'], true) && ($username === '' || $password === ''))) {
            self::$lastError = 'SMTP host, username, and password are required before sending.';
            return false;
        }

        // 1. Primary Driver: PHPMailer (industry-standard, RFC compliant, full TLS verification)
        if (class_exists(\PHPMailer\PHPMailer\PHPMailer::class)) {
            try {
                $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
                $mail->isSMTP();
                $mail->Host = $host;
                $mail->Port = $port;
                $mail->Timeout = 8;
                $mail->SMTPAuth = !empty($username);
                if (!empty($username)) {
                    $mail->Username = $username;
                    $mail->Password = $password;
                }
                if ($encryption === 'tls') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                } elseif ($encryption === 'ssl') {
                    $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
                } else {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                }
                $mail->setFrom($fromEmail, $fromName);
                $mail->addReplyTo($fromEmail, $fromName);
                $mail->addAddress($to, $toName ?: '');
                $mail->isHTML(true);
                $mail->CharSet = 'UTF-8';
                $mail->Subject = $subject;
                $mail->Body = $body;
                $mail->AltBody = trim(html_entity_decode(strip_tags((string)preg_replace('/<(br|p|div|li|tr|h[1-6])[^>]*>/i', "\n", $body)), ENT_QUOTES, 'UTF-8'));
                foreach ($attachments as $att) {
                    if (!empty($att['filename']) && isset($att['content'])) {
                        $mime = (string)($att['mime'] ?? 'application/octet-stream');
                        $mail->addStringAttachment((string)$att['content'], (string)$att['filename'], 'base64', $mime);
                        if (str_contains($mime, 'text/calendar') && empty($mail->Ical)) {
                            $mail->Ical = (string)$att['content'];
                        }
                    }
                }
                $sent = $mail->send();
                if ($sent) {
                    return true;
                }
                self::$lastError = $mail->ErrorInfo ?: 'PHPMailer failed to deliver email.';
                return false;
            } catch (\Throwable $e) {
                $err = trim($e->getMessage());
                if ((str_contains(strtolower($host), 'gmail.com') || str_contains(strtolower($host), 'googlemail.com')) && preg_match('/authenticate|535|5\.7\.8|password/i', $err)) {
                    $err .= ' (Gmail requires 2-Step Verification enabled and a 16-character Google App Password — regular Gmail passwords are rejected by Google SMTP.)';
                }
                self::$lastError = $err;
                error_log("PHPMailer dispatch failed: " . self::$lastError);
                return false;
            }
        }

        // 2. Secondary Driver: Socket fallback ONLY if PHPMailer is unavailable
        $socket = null;
        try {
            $prefix = ($encryption === 'ssl') ? 'ssl://' : '';
            $sockErr = null;
            $errno = 0;
            $errstr = '';
            $socket = function_exists('nhStreamCall')
                ? nhStreamCall(static function () use ($prefix, $host, $port, &$errno, &$errstr) {
                    return fsockopen($prefix . $host, $port, $errno, $errstr, 4);
                }, $sockErr)
                : fsockopen($prefix . $host, $port, $errno, $errstr, 4);
            if (!$socket) {
                self::$smtpOffline = true;
                self::$lastError = "SMTP connection failed ({$host}:{$port}): " . ($errstr ?: ($sockErr ?? 'unknown')) . " ({$errno})";
                error_log(self::$lastError);
                return false;
            }

            $banner = self::smtpRead($socket);
            if (!str_starts_with($banner, '220')) {
                throw new \RuntimeException("Unexpected SMTP banner: " . trim($banner));
            }
            $ehlo = self::smtpCmd($socket, "EHLO " . (gethostname() ?: 'localhost'));
            if (!str_starts_with($ehlo, '250')) {
                throw new \RuntimeException("SMTP EHLO rejected: " . trim($ehlo));
            }

            if ($encryption === 'tls') {
                $tlsResp = self::smtpCmd($socket, "STARTTLS");
                if (!str_starts_with($tlsResp, '220')) {
                    throw new \RuntimeException("SMTP STARTTLS failed: " . trim($tlsResp));
                }
                $tlsErr = null;
                $tlsOk = (bool) (function_exists('nhStreamCall')
                    ? nhStreamCall(static fn () => stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT), $tlsErr)
                    : stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT));
                if (!$tlsOk) {
                    throw new \RuntimeException("Failed to negotiate TLS encryption with SMTP server" . ($tlsErr ? ": {$tlsErr}" : '.'));
                }
                self::smtpCmd($socket, "EHLO " . (gethostname() ?: 'localhost'));
            }

            if ($username !== '') {
                $auth1 = self::smtpCmd($socket, "AUTH LOGIN");
                $auth2 = self::smtpCmd($socket, base64_encode($username));
                $auth3 = self::smtpCmd($socket, base64_encode($password));
                if (!str_starts_with($auth1, '334') || !str_starts_with($auth2, '334') || !str_starts_with($auth3, '235')) {
                    throw new \RuntimeException("SMTP authentication failed: " . trim($auth3 ?: $auth1));
                }
            }

            $mailFrom = self::smtpCmd($socket, "MAIL FROM:<{$fromEmail}>");
            if (!str_starts_with($mailFrom, '250')) {
                throw new \RuntimeException("SMTP MAIL FROM rejected: " . trim($mailFrom));
            }
            $rcptTo = self::smtpCmd($socket, "RCPT TO:<{$to}>");
            if (!str_starts_with($rcptTo, '250') && !str_starts_with($rcptTo, '251')) {
                throw new \RuntimeException("SMTP RCPT TO rejected: " . trim($rcptTo));
            }
            $dataResp = self::smtpCmd($socket, "DATA");
            if (!str_starts_with($dataResp, '354')) {
                throw new \RuntimeException("SMTP DATA rejected: " . trim($dataResp));
            }

            $data = "From: {$fromName} <{$fromEmail}>\r\n";
            $data .= "To: " . ($toName ? "{$toName} <{$to}>" : $to) . "\r\n";
            $data .= "Subject: {$subject}\r\n";
            $data .= "MIME-Version: 1.0\r\n";
            $data .= "Content-Type: text/html; charset=UTF-8\r\n";
            $data .= "X-Mailer: " . (function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal') . "-mailer/1.0\r\n\r\n";
            $data .= $body . "\r\n.\r\n";

            fwrite($socket, $data);
            $sendResp = self::smtpRead($socket);
            self::smtpCmd($socket, "QUIT");
            fclose($socket);

            if (!str_starts_with($sendResp, '250')) {
                self::$lastError = "SMTP message rejected: " . trim($sendResp);
                return false;
            }
            return true;
        } catch (\Throwable $e) {
            self::$lastError = $e->getMessage();
            error_log("Native SMTP dispatch failed: " . self::$lastError);
            if (is_resource($socket)) {
                fclose($socket);
            }
            return false;
        }
    }
    
    private static function smtpCmd($socket, string $cmd): string {
        fwrite($socket, $cmd . "\r\n");
        return self::smtpRead($socket);
    }
    
    private static function smtpRead($socket): string {
        $response = '';
        while ($line = fgets($socket, 515)) {
            $response .= $line;
            if (substr($line, 3, 1) === ' ') break;
        }
        return $response;
    }

    /**
     * Get queue statistics for admin
     */
    public static function getQueueStats(): array {
        $db = getDB();
        $stats = $db->query("SELECT status, COUNT(*) as cnt FROM email_queue GROUP BY status")->fetchAll();
        $result = ['pending' => 0, 'sent' => 0, 'failed' => 0, 'total' => 0];
        foreach ($stats as $s) {
            $result[$s['status']] = (int) $s['cnt'];
            $result['total'] += (int) $s['cnt'];
        }
        return $result;
    }

    /**
     * Send immediate job alerts to matching subscribers when a job is posted or approved
     */
    public static function sendImmediateJobAlerts(int $jobId): void {
        try {
            if (!class_exists('SeekerPreferenceService')) {
                $prefServicePath = dirname(__DIR__) . '/Services/SeekerPreferenceService.php';
                if (file_exists($prefServicePath)) {
                    require_once $prefServicePath;
                }
            }

            $db = getDB();
            
            // 1. Fetch job details (must be active and non-expired)
            $jobStmt = $db->prepare("SELECT j.*, c.name as company_name,
                                            st.name as loc_state, dst.name as loc_district,
                                            COALESCE(NULLIF(j.city,''), NULLIF(vl.name,''), NULLIF(tk.name,''), NULLIF(dst.name,''), j.location_text) as loc_name
                                     FROM jobs j 
                                     LEFT JOIN companies c ON j.company_id = c.id 
                                     LEFT JOIN states st ON j.state_id = st.id
                                     LEFT JOIN districts dst ON j.district_id = dst.id
                                     LEFT JOIN talukas tk ON j.taluka_id = tk.id
                                     LEFT JOIN villages vl ON j.village_id = vl.id
                                     WHERE j.id = :id AND j.status = 'active' AND (j.deadline IS NULL OR j.deadline >= CURDATE()) LIMIT 1");
            $jobStmt->execute(['id' => $jobId]);
            $job = $jobStmt->fetch(PDO::FETCH_ASSOC);
            if (!$job) return;

            // 2. Query active matching alerts (filtered cleanly for category; location/aliases/experience verified via SeekerPreferenceService)
            $catId = (int)($job['category_id'] ?? 0);
            $query = "SELECT ja.*, u.email, u.full_name, cat.name as cat_name,
                             st.name as state_name, dst.name as district_name,
                             jp.city as jp_city, jp.district as jp_district, jp.district_id as jp_district_id,
                             jp.state as jp_state, jp.state_id as jp_state_id, jp.country as jp_country,
                             jp.total_experience_years, jp.preferred_work_type, jp.work_mode_preference,
                             jp.preferred_job_type, jp.notification_preferences,
                             (SELECT COUNT(*) FROM jobseeker_experience je WHERE je.profile_id = jp.id) as exp_records
                      FROM job_alerts ja
                      JOIN users u ON ja.user_id = u.id AND u.status = 'active'
                      LEFT JOIN jobseeker_profiles jp ON u.id = jp.user_id
                      LEFT JOIN job_categories cat ON ja.category_id = cat.id
                      LEFT JOIN states st ON ja.state_id = st.id
                      LEFT JOIN districts dst ON ja.district_id = dst.id
                      WHERE ja.is_active = 1
                        AND u.id != :recruiter_id
                        AND (ja.category_id = :cat_id OR ja.category_id IS NULL OR ja.category_id = 0)";
            $alertStmt = $db->prepare($query);
            $alertStmt->execute([
                'recruiter_id' => (int)($job['recruiter_id'] ?? 0),
                'cat_id'       => $catId,
            ]);
            
            // 3. Build single job card HTML
            $jobUrl = (defined('BASE_URL') ? rtrim(BASE_URL, '/') : 'http://localhost') . '/jobs/' . $job['slug'];
            $salary = '';
            if (!empty($job['salary_min'])) {
                if (function_exists('formatCurrency')) {
                    $salary = formatCurrency((float)$job['salary_min']);
                    if (!empty($job['salary_max'])) $salary .= ' - ' . formatCurrency((float)$job['salary_max']);
                } else {
                    $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
                    $salary = $curSym . number_format((float)$job['salary_min']);
                    if (!empty($job['salary_max'])) $salary .= ' - ' . $curSym . number_format((float)$job['salary_max']);
                }
            }
            $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6c63ff', 'accent' => '#00d9a5'];
            $safePrimary = htmlspecialchars($tokens['primary'] ?? '#6c63ff', ENT_QUOTES, 'UTF-8');
            $safeAccent = htmlspecialchars($tokens['accent'] ?? '#00d9a5', ENT_QUOTES, 'UTF-8');
            $locDisplay = $job['loc_name'] ?: (!empty($job['location_text']) ? $job['location_text'] : 'Remote / India');
            $jobCards = '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:16px;margin:10px 0">';
            $jobCards .= '<h3 style="margin:0 0 4px;font-size:16px;color:#1a1a2e"><a href="' . htmlspecialchars($jobUrl) . '" style="color:' . $safePrimary . ';text-decoration:none">' . htmlspecialchars($job['title']) . '</a></h3>';
            $jobCards .= '<p style="margin:0;font-size:13px;color:#666">' . htmlspecialchars($job['company_name'] ?? 'Company') . ' · ' . htmlspecialchars($locDisplay) . '</p>';
            if ($salary) $jobCards .= '<p style="margin:4px 0 0;font-size:14px;font-weight:700;color:' . $safeAccent . '">' . $salary . '</p>';
            $jobCards .= '</div>';
            
            $sentAlertIds = [];
            $emailedUsers = [];
            while ($alert = $alertStmt->fetch(PDO::FETCH_ASSOC)) {
                try {
                    $uid = (int)$alert['user_id'];
                    $ctx = class_exists('SeekerPreferenceService')
                        ? SeekerPreferenceService::buildContextFromJoinedRow($alert, $uid)
                        : null;

                    $nPrefs = $ctx !== null
                        ? ($ctx['notification_prefs'] ?? ['email_jobs' => 1])
                        : (function () use ($alert) {
                            $decoded = !empty($alert['notification_preferences']) ? json_decode($alert['notification_preferences'], true) : [];
                            return ['email_jobs' => (is_array($decoded) && isset($decoded['email_jobs']) && (int)$decoded['email_jobs'] === 0) ? 0 : 1];
                        })();

                    if ((int)($nPrefs['email_jobs'] ?? 1) === 0) {
                        continue;
                    }

                    if (class_exists('SeekerPreferenceService')) {
                        if (!SeekerPreferenceService::doesJobMatchAlertOrProfile($job, $alert, $ctx)) {
                            continue;
                        }
                    }

                    // Avoid duplicate alert emails to the same user for the same job
                    if (isset($emailedUsers[$uid])) {
                        $sentAlertIds[] = (int)$alert['id'];
                        continue;
                    }
                    $emailedUsers[$uid] = true;

                    // Match found! Send email alert
                    $alertLoc = !empty($alert['district_name']) ? $alert['district_name'] : (!empty($ctx['city']) ? $ctx['city'] : (!empty($alert['state_name']) ? $alert['state_name'] : ''));
                    $alertLabel = $alert['keywords'] ?: ($alert['cat_name'] ?: ($alertLoc ? "Jobs in {$alertLoc}" : 'Matching Jobs'));
                    
                    self::sendTemplate('job_alert', $alert['email'], $alert['full_name'], [
                        'alert_keywords' => $alertLabel,
                        'job_cards' => $jobCards,
                    ], 1); // Set priority = 1 for immediate dispatch
                    
                    $sentAlertIds[] = (int) $alert['id'];
                } catch (\Throwable $recipientEx) {
                    error_log("Failed sending alert email to {$alert['email']}: " . $recipientEx->getMessage());
                }
            }

            // Batch update all sent alerts in a single query (eliminates per-row UPDATE statements)
            if (!empty($sentAlertIds)) {
                $inIds = implode(',', array_fill(0, count($sentAlertIds), '?'));
                $db->prepare("UPDATE job_alerts SET last_sent_at = NOW() WHERE id IN ($inIds)")->execute($sentAlertIds);
            }
        } catch (\Throwable $e) {
            error_log("Failed sending immediate job alerts: " . $e->getMessage());
        }
    }
}
