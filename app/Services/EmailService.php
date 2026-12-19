<?php
/**
 * NexHire - Email Service
 * Encapsulates transactional email dispatching (welcome, OTP, application status,
 * interview invitation, payment receipt) with background queuing.
 */
class EmailService {

    /**
     * Send or enqueue an email (with optional inline attachments persisted in attachments_json)
     */
    public function enqueue(string $to, string $subject, string $htmlBody, string $template = '', array $vars = [], array $attachments = []): bool {
        try {
            if (!class_exists('Mailer')) {
                return false;
            }

            if (!empty($template)) {
                $queued = Mailer::sendTemplate($template, $to, $vars['name'] ?? $to, $vars, 5, $attachments);
                if ($queued !== null) {
                    return true;
                }
            }

            return (bool) Mailer::queue($to, $vars['name'] ?? $to, $subject, $htmlBody, 5, !empty($template) ? $template : null, $attachments);
        } catch (\Throwable $e) {
            error_log("[EmailService::enqueue Error] " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send direct email synchronously
     */
    public function sendDirect(string $to, string $subject, string $htmlBody, string $textBody = ''): bool {
        try {
            if (!class_exists('Mailer')) {
                return false;
            }

            return Mailer::send($to, $subject, $htmlBody, $textBody);
        } catch (\Throwable $e) {
            error_log("[EmailService::sendDirect Error] " . $e->getMessage());
            return false;
        }
    }

    /**
     * Send Welcome Email
     */
    public function sendWelcomeEmail(string $email, string $name, string $role = 'jobseeker'): bool {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'font_sans' => 'Inter, Arial, sans-serif'];
        $btnBg = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $font = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $subject = "Welcome to {$siteName}!";
        $html = "<div style='font-family: {$font}; line-height: 1.6; color: #333;'>
            <h2>Welcome to " . htmlspecialchars($siteName) . ", " . htmlspecialchars($name) . "!</h2>
            <p>Thank you for joining our platform. Your account has been registered successfully as a " . htmlspecialchars(ucfirst($role)) . ".</p>
            <p><a href='" . url('/login') . "' style='display:inline-block; padding:10px 20px; background:{$btnBg}; color:#fff; text-decoration:none; border-radius:5px;'>Log In to Your Dashboard</a></p>
        </div>";

        return $this->enqueue($email, $subject, $html, 'welcome', ['name' => $name, 'role' => $role, 'site_name' => $siteName]);
    }

    /**
     * Send OTP Verification Email
     */
    public function sendOtpEmail(string $email, string $otp, string $purpose = 'verification'): bool {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'font_sans' => 'Inter, Arial, sans-serif'];
        $pColor = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $font = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $subject = "Your {$siteName} Security Code: " . $otp;
        $html = "<div style='font-family: {$font}; line-height: 1.6; color: #333;'>
            <h2>Verification Code</h2>
            <p>Your one-time security code for " . htmlspecialchars($purpose) . " is:</p>
            <h1 style='color:{$pColor}; letter-spacing: 4px;'>" . htmlspecialchars($otp) . "</h1>
            <p>This code expires in " . (function_exists('getOtpExpiryMinutes') ? getOtpExpiryMinutes() : (defined('OTP_EXPIRY_MINUTES') ? OTP_EXPIRY_MINUTES : 10)) . " minutes. Please do not share it with anyone.</p>
        </div>";

        return $this->enqueue($email, $subject, $html, 'otp', ['otp' => $otp, 'purpose' => $purpose, 'site_name' => $siteName]);
    }

    /**
     * Send Application Status Update Email
     */
    public function sendApplicationStatusEmail(string $email, string $name, string $jobTitle, string $status, string $companyName): bool {
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'font_sans' => 'Inter, Arial, sans-serif'];
        $btnBg = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $font = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $subject = "Application Update: {$jobTitle} at {$companyName}";
        $html = "<div style='font-family: {$font}; line-height: 1.6; color: #333;'>
            <h2>Application Status Update</h2>
            <p>Hello " . htmlspecialchars($name) . ",</p>
            <p>Your application status for <strong>" . htmlspecialchars($jobTitle) . "</strong> at <strong>" . htmlspecialchars($companyName) . "</strong> has been updated to: <strong>" . htmlspecialchars($status) . "</strong>.</p>
            <p><a href='" . url('/seeker/applications') . "' style='display:inline-block; padding:10px 20px; background:{$btnBg}; color:#fff; text-decoration:none; border-radius:5px;'>View Application</a></p>
        </div>";

        return $this->enqueue($email, $subject, $html, 'application_status', [
            'name'        => $name,
            'job_title'   => $jobTitle,
            'status'      => $status,
            'company_name'=> $companyName
        ]);
    }

    /**
     * Send Interview Invitation Email (with optional RFC 5545 .ics attachment and Google Calendar link)
     */
    public function sendInterviewInvitationEmail(string $email, string $name, string $jobTitle, string $scheduledAt, string $roomUrl, array $attachments = [], string $googleCalendarUrl = ''): bool {
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'accent' => '#059669', 'font_sans' => 'Inter, Arial, sans-serif'];
        $btnBg = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $accentBg = htmlspecialchars($tokens['accent'], ENT_QUOTES, 'UTF-8');
        $font = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $subject = "Interview Invitation: {$jobTitle}";
        $gcalBlock = $googleCalendarUrl !== ''
            ? " <a href='" . htmlspecialchars($googleCalendarUrl) . "' style='display:inline-block; padding:12px 20px; background:{$btnBg}; color:#fff; text-decoration:none; border-radius:6px; font-weight:bold; margin-left:8px;'>Add to Google Calendar</a>"
            : '';
        $html = "<div style='font-family: {$font}; line-height: 1.6; color: #333;'>
            <h2>You've Been Invited to an Interview!</h2>
            <p>Hello " . htmlspecialchars($name) . ",</p>
            <p>You have an interview scheduled for <strong>" . htmlspecialchars($jobTitle) . "</strong>.</p>
            <p><strong>Scheduled Time:</strong> " . htmlspecialchars($scheduledAt) . "</p>
            <p><a href='" . htmlspecialchars($roomUrl) . "' style='display:inline-block; padding:12px 24px; background:{$accentBg}; color:#fff; text-decoration:none; border-radius:6px; font-weight:bold;'>Join Interview Room</a>{$gcalBlock}</p>
        </div>";

        return $this->enqueue($email, $subject, $html, 'interview_invite', [
            'name'                => $name,
            'job_title'           => $jobTitle,
            'scheduled_at'        => $scheduledAt,
            'room_url'            => $roomUrl,
            'google_calendar_url' => $googleCalendarUrl,
        ], $attachments);
    }

    /**
     * Send Payment Receipt Email
     */
    public function sendPaymentReceiptEmail(string $email, string $name, string $planName, float $amount, string $invoiceId): bool {
        $siteName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $tokens = function_exists('siteThemeTokens') ? siteThemeTokens() : ['primary' => '#6C63FF', 'font_sans' => 'Inter, Arial, sans-serif'];
        $btnBg = htmlspecialchars($tokens['primary'], ENT_QUOTES, 'UTF-8');
        $font = htmlspecialchars($tokens['font_sans'], ENT_QUOTES, 'UTF-8');
        $formattedAmt = function_exists('formatCurrency') ? formatCurrency($amount) : ('₹' . number_format($amount, 2));
        $subject = "Payment Receipt: {$siteName} {$planName} Plan";
        $html = "<div style='font-family: {$font}; line-height: 1.6; color: #333;'>
            <h2>Payment Confirmation</h2>
            <p>Hello " . htmlspecialchars($name) . ",</p>
            <p>We received your payment of <strong>" . htmlspecialchars($formattedAmt) . "</strong> for the <strong>" . htmlspecialchars($planName) . "</strong> plan.</p>
            <p><strong>Invoice ID:</strong> " . htmlspecialchars($invoiceId) . "</p>
            <p><a href='" . url('/recruiter/billing') . "' style='display:inline-block; padding:10px 20px; background:{$btnBg}; color:#fff; text-decoration:none; border-radius:5px;'>View Billing &amp; Invoices</a></p>
        </div>";

        return $this->enqueue($email, $subject, $html, 'payment_receipt', [
            'name'       => $name,
            'plan_name'  => $planName,
            'amount'     => $formattedAmt,
            'invoice_id' => $invoiceId,
            'site_name'  => $siteName
        ]);
    }
}
