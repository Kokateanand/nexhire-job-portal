<?php
$roomTokenEnc = rawurlencode((string)$interview['room_token']);
$roomJsCfg = [
    'roomToken' => e((string)$interview['room_token']),
    'currentUserId' => (int)$currentUserId,
    'currentUserName' => e((string)$currentUserName),
    'currentUserRole' => e((string)$currentUserRole),
    'isRecruiter' => (bool)$isRecruiter,
    'isSeeker' => (bool)$isSeeker,
    'csrfTokenName' => CSRF_TOKEN_NAME,
    'csrfToken' => Session::generateCsrfToken(),
    'iceServers' => $iceServers ?? [['urls' => 'stun:stun.l.google.com:19302']],
    'serverStartedAtMs' => (int)(($startedAtTs ?? time()) * 1000),
    'urls' => [
        'heartbeat' => url('/interview/room/' . $roomTokenEnc . '/heartbeat'),
        'dashboard' => url('/dashboard'),
        'seekerApps' => url('/seeker/applications'),
        'roomUrl' => url('/interview/room/' . $roomTokenEnc),
        'leave' => url('/interview/room/' . $roomTokenEnc . '/leave'),
        'notes' => url('/interview/room/' . $roomTokenEnc . '/notes'),
        'invitePanelist' => url('/interview/room/' . $roomTokenEnc . '/invite-panelist'),
        'recruiterApplicants' => url('/recruiter/applicants/' . (int)($interview['job_id'] ?? 0)),
        'endMeeting' => url('/interview/room/' . $roomTokenEnc . '/end-meeting'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">window.__NEXHIRE_ROOM_CFG__ = <?= safeJson($roomJsCfg) ?>;</script>
<script nonce="<?= cspNonce() ?>" src="<?= asset('js/modules/interview-room.js') ?>" defer></script>
