<?php
$customizationJsCfg = [
    'csrfName' => CSRF_TOKEN_NAME,
    'csrfToken' => csrf_token(),
    'presets' => function_exists('currencyDefaultsMap') ? currencyDefaultsMap() : [],
    'siteNameVal' => getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'Job Portal'),
    'sampleUserName' => trim((string)($adminUser['full_name'] ?? (class_exists('Session') ? Session::get('user_name', '') : ''))) ?: 'Job Seeker',
    'urls' => [
        'testEmail' => url('/admin/customization/test-email'),
        'testSms' => url('/admin/customization/test-sms'),
        'sendOtp' => url('/admin/password/send-otp'),
        'changePwd' => url('/admin/password/change'),
        'adminLogin' => url('/' . ltrim(getSetting('admin_login_path', 'admin-login'), '/')),
        'generateVapid' => url('/admin/push/generate-vapid'),
        'sitemapGen' => url('/admin/sitemap/generate'),
        'pushTest' => url('/api/push/test'),
        'settingsPreview' => url('/admin/data-exchange/settings/preview'),
        'settingsImport' => url('/admin/data-exchange/settings/import'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">window.__NEXHIRE_CUSTOMIZATION_CFG__ = <?= safeJson($customizationJsCfg) ?>;</script>
