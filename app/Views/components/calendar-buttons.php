<?php
/**
 * Shared "Add to Calendar" & ".ics" action buttons for dashboards and interview views.
 * Expects $interview (array) and optional $fallbackCompany (string).
 */
if (class_exists('CalendarInviteService') || file_exists(APP_PATH . '/Services/CalendarInviteService.php')) {
    require_once APP_PATH . '/Services/CalendarInviteService.php';
}
$calIv = is_array($interview ?? null) ? $interview : [];
$calEnabled = !empty($calIv) && class_exists('CalendarInviteService') && CalendarInviteService::isEnabled();
$gcalEnabled = $calEnabled && CalendarInviteService::isGoogleButtonEnabled();
if ($calEnabled):
    $calPayload = array_merge($calIv, [
        'company_name' => $calIv['company_name'] ?? ($fallbackCompany ?? 'Company'),
    ]);
    $gcalUrl = $gcalEnabled ? CalendarInviteService::buildGoogleCalendarUrl($calPayload) : '';
    $icsTok = !empty($calIv['room_token']) ? $calIv['room_token'] : ('id-' . (int)($calIv['id'] ?? 0));
    $icsUrl = url('/interview/' . $icsTok . '/calendar.ics');
?>
    <?php if ($gcalEnabled && $gcalUrl !== ''): ?>
        <a href="<?= e($gcalUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm nh-p-8-14 nh-fs-125 nh-fw-600 nh-br-10 nh-d-iflex nh-ai-center nh-gap-6" title="Add this interview to Google Calendar">
            <i class="fab fa-google" style="color:#4285f4;"></i> Add to Calendar
        </a>
    <?php endif; ?>
    <a href="<?= e($icsUrl) ?>" class="btn btn-outline btn-sm no-prerender nh-p-8-14 nh-fs-125 nh-fw-600 nh-br-10 nh-d-iflex nh-ai-center nh-gap-6" download title="Download standard .ics calendar invite (Outlook / Apple / Google)">
        <i class="far fa-calendar-plus nh-c-primary"></i> .ics Invite
    </a>
<?php endif; ?>
