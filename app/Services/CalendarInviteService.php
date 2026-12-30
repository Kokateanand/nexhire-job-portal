<?php
/**
 * NexHire - RFC 5545 Calendar Invite (.ics) & Google Calendar Service
 * Respects centralized Admin switches (`calendar_invites_enabled`, `calendar_ics_attachment_enabled`, `calendar_google_button_enabled`).
 */
class CalendarInviteService {

    public static function isEnabled(): bool {
        return !function_exists('getSetting') || getSetting('calendar_invites_enabled', '1') === '1';
    }

    public static function isIcsAttachmentEnabled(): bool {
        return self::isEnabled() && (!function_exists('getSetting') || getSetting('calendar_ics_attachment_enabled', '1') === '1');
    }

    public static function isGoogleButtonEnabled(): bool {
        return self::isEnabled() && (!function_exists('getSetting') || getSetting('calendar_google_button_enabled', '1') === '1');
    }

    public static function getDefaultDurationMinutes(): int {
        $mins = (int)(function_exists('getSetting') ? getSetting('calendar_default_duration_minutes', '45') : 45);
        return max(15, min(240, $mins));
    }

    /**
     * Build standard RFC 5545 text/calendar (.ics) invite content
     */
    public static function buildIcsContent(array $interview, string $method = 'REQUEST'): string {
        $tz = new \DateTimeZone(date_default_timezone_get() ?: 'Asia/Kolkata');
        $utcTz = new \DateTimeZone('UTC');

        $dateStr = trim((string)($interview['interview_date'] ?? date('Y-m-d')));
        $timeStr = trim((string)($interview['interview_time'] ?? '10:00:00'));
        $duration = (int)($interview['duration_minutes'] ?? 0);
        if ($duration <= 0) {
            $duration = self::getDefaultDurationMinutes();
        }

        try {
            $startLocal = new \DateTimeImmutable("{$dateStr} {$timeStr}", $tz);
        } catch (\Throwable $e) {
            $startLocal = new \DateTimeImmutable('now', $tz);
        }
        $endLocal = $startLocal->modify("+{$duration} minutes");

        $dtStartUtc = $startLocal->setTimezone($utcTz)->format('Ymd\THis\Z');
        $dtEndUtc   = $endLocal->setTimezone($utcTz)->format('Ymd\THis\Z');
        $dtStampUtc = gmdate('Ymd\THis\Z');

        $host = parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_HOST) ?: (function_exists('siteDomainHost') ? siteDomainHost() : 'example.com');
        $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $uidId = (int)($interview['id'] ?? $interview['schedule_id'] ?? 0);
        $roomTok = trim((string)($interview['room_token'] ?? ''));
        $uid = ($uidId > 0 ? "{$brandSlug}-interview-{$uidId}" : ("{$brandSlug}-interview-" . ($roomTok ?: bin2hex(random_bytes(6))))) . "@{$host}";

        $jobTitle = trim((string)($interview['job_title'] ?? 'Interview'));
        $compName = trim((string)($interview['company_name'] ?? 'Employer'));
        $summary  = "Interview: {$jobTitle} at {$compName}";

        $joinLink = trim((string)($interview['meeting_link'] ?? ''));
        if ($joinLink === '' && ($interview['type'] ?? '') === 'in_app' && $roomTok !== '') {
            $joinLink = function_exists('url') ? url('/interview/room/' . $roomTok) : ('/interview/room/' . $roomTok);
        }
        $locationVal = trim((string)($interview['location'] ?? ''));
        if ($locationVal === '') {
            $locationVal = $joinLink !== '' ? $joinLink : ($brandName . ' Online Interview');
        }

        $descParts = [
            "Position: {$jobTitle}",
            "Company: {$compName}",
            "Format: " . ucfirst(str_replace('_', ' ', (string)($interview['type'] ?? 'in_app'))),
        ];
        if (!empty($interview['candidate_name'])) {
            $descParts[] = "Candidate: " . $interview['candidate_name'];
        }
        if ($joinLink !== '' && preg_match('#^https?://#i', $joinLink)) {
            $descParts[] = "Meeting Link: {$joinLink}";
        }
        // A14-BUG-02: Never embed internal recruiter notes/scratchpad inside shared .ics calendar DESCRIPTION.
        $description = implode("\n", $descParts);

        $defaultNoreply = function_exists('siteNoreplyEmail') ? siteNoreplyEmail() : 'noreply@' . $host;
        $orgName  = function_exists('getSetting') ? (trim((string)getSetting('calendar_organizer_name', '')) ?: "{$brandName} Interviews") : "{$brandName} Interviews";
        $orgEmail = function_exists('getSetting') ? trim((string)getSetting('calendar_organizer_email', $defaultNoreply)) : $defaultNoreply;
        if (!filter_var($orgEmail, FILTER_VALIDATE_EMAIL)) {
            $orgEmail = $defaultNoreply;
        }

        $statusVal = (strtolower((string)($interview['status'] ?? 'scheduled')) === 'cancelled' || strtoupper($method) === 'CANCEL')
            ? 'CANCELLED'
            : 'CONFIRMED';

        $prodBrand = str_replace(['/', "\r", "\n"], ['', '', ''], $brandName);
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            "PRODID:-//{$prodBrand} Career Portal//Interview Scheduler//EN",
            'CALSCALE:GREGORIAN',
            'METHOD:' . strtoupper($method),
            'BEGIN:VEVENT',
            'UID:' . self::escapeIcsText($uid),
            'DTSTAMP:' . $dtStampUtc,
            'DTSTART:' . $dtStartUtc,
            'DTEND:' . $dtEndUtc,
            'SUMMARY:' . self::escapeIcsText($summary),
            'DESCRIPTION:' . self::escapeIcsText($description),
            'LOCATION:' . self::escapeIcsText($locationVal),
            'ORGANIZER;CN="' . preg_replace('/["\r\n;:]+/', '', $orgName) . '":mailto:' . $orgEmail,
            'STATUS:' . $statusVal,
            'SEQUENCE:' . (int)($interview['calendar_sequence'] ?? $interview['sequence'] ?? 0),
        ];

        if ($joinLink !== '' && filter_var($joinLink, FILTER_VALIDATE_URL)) {
            $lines[] = 'URL:' . $joinLink;
        }
        if (!empty($interview['seeker_email']) && filter_var($interview['seeker_email'], FILTER_VALIDATE_EMAIL)) {
            $sName = preg_replace('/["\r\n;:]+/', '', trim((string)($interview['seeker_name'] ?? 'Candidate')));
            $lines[] = "ATTENDEE;CN=\"{$sName}\";RSVP=TRUE:mailto:" . $interview['seeker_email'];
        }
        if (!empty($interview['recruiter_email']) && filter_var($interview['recruiter_email'], FILTER_VALIDATE_EMAIL)) {
            $rName = str_replace('"', '', trim((string)($interview['recruiter_name'] ?? 'Interviewer')));
            $lines[] = "ATTENDEE;CN=\"{$rName}\";RSVP=TRUE:mailto:" . $interview['recruiter_email'];
        }

        $lines = array_merge($lines, [
            'BEGIN:VALARM',
            'TRIGGER:-PT15M',
            'ACTION:DISPLAY',
            'DESCRIPTION:' . self::escapeIcsText("Reminder: {$summary} starts in 15 minutes"),
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
        ]);

        return implode("\r\n", array_map([self::class, 'foldLine'], $lines)) . "\r\n";
    }

    /**
     * Build one-click Add to Google Calendar template URL
     */
    public static function buildGoogleCalendarUrl(array $interview): string {
        $tz = new \DateTimeZone(date_default_timezone_get() ?: 'Asia/Kolkata');
        $utcTz = new \DateTimeZone('UTC');
        $dateStr = trim((string)($interview['interview_date'] ?? date('Y-m-d')));
        $timeStr = trim((string)($interview['interview_time'] ?? '10:00:00'));
        $duration = (int)($interview['duration_minutes'] ?? 0);
        if ($duration <= 0) {
            $duration = self::getDefaultDurationMinutes();
        }

        try {
            $startLocal = new \DateTimeImmutable("{$dateStr} {$timeStr}", $tz);
        } catch (\Throwable $e) {
            $startLocal = new \DateTimeImmutable('now', $tz);
        }
        $endLocal = $startLocal->modify("+{$duration} minutes");

        $startUtc = $startLocal->setTimezone($utcTz)->format('Ymd\THis\Z');
        $endUtc   = $endLocal->setTimezone($utcTz)->format('Ymd\THis\Z');

        $jobTitle = trim((string)($interview['job_title'] ?? 'Interview'));
        $compName = trim((string)($interview['company_name'] ?? 'Company'));
        $roomTok  = trim((string)($interview['room_token'] ?? ''));
        $joinLink = trim((string)($interview['meeting_link'] ?? ''));
        if ($joinLink === '' && ($interview['type'] ?? '') === 'in_app' && $roomTok !== '') {
            $joinLink = function_exists('url') ? url('/interview/room/' . $roomTok) : ('/interview/room/' . $roomTok);
        }
        $location = trim((string)($interview['location'] ?? '')) ?: $joinLink;
        $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $details = "Scheduled via {$brandName}.\nPosition: {$jobTitle}\nCompany: {$compName}";
        if ($joinLink !== '') {
            $details .= "\nJoin Link: {$joinLink}";
        }
        // Security (BUG-A13-03): Never expose internal interview_schedules.notes in candidate-facing Google Calendar URL.

        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => "Interview: {$jobTitle} at {$compName}",
            'dates'    => "{$startUtc}/{$endUtc}",
            'details'  => $details,
            'location' => $location,
        ]);
    }

    private static function escapeIcsText(string $text): string {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $text);
        return $text;
    }

    private static function foldLine(string $line): string {
        $bytes = strlen($line);
        if ($bytes <= 75) {
            return $line;
        }
        $chunks = [];
        $offset = 0;
        $limit = 75;
        while ($offset < $bytes) {
            $part = mb_strcut($line, $offset, $limit, 'UTF-8');
            if ($part === '') break;
            $chunks[] = ($offset > 0 ? ' ' : '') . $part;
            $offset += strlen($part);
            $limit = 74;
        }
        return implode("\r\n", $chunks);
    }
}
