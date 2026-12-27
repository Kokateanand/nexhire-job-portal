<!-- ============================================
     JAVASCRIPT SUITE LOGIC
     ============================================ -->
<?php
$eqBrand = function_exists('siteBrandName') ? siteBrandName() : getSetting('site_name', 'Job Portal');
$eqCopyright = function_exists('renderCopyrightText')
    ? renderCopyrightText()
    : '&copy; ' . date('Y') . ' ' . e($eqBrand) . '. All rights reserved.';
$emailQueueJsCfg = [
    'templates' => $templates ?? [],
    'csrfName' => defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf_token',
    'csrfToken' => csrf_token(),
    'cspNonce' => cspNonce(),
    'previewCssUrl' => function_exists('asset') ? asset('css/email-preview.css') : '/css/email-preview.css',
    'previewSiteName' => getSetting('site_name', defined('APP_NAME') ? APP_NAME : 'Job Portal'),
    'previewCurrencySymbol' => function_exists('currencySymbol') ? currencySymbol() : '₹',
    'previewCurCode' => function_exists('currencyCode') ? currencyCode() : 'INR',
    'sampleEmail' => 'alex.rivera@' . (function_exists('siteDomainHost') ? siteDomainHost() : 'example.com'),
    'footerHtml' => 'Sent automatically by ' . e($eqBrand) . '. ' . $eqCopyright,
    'chartData' => $chartData ?? ['labels' => [], 'sent' => [], 'failed' => []],
    'urls' => [
        'updateBase' => url('/admin/email-templates/update'),
        'deleteBase' => url('/admin/email-templates/delete'),
    ],
];
?>
<script nonce="<?= cspNonce() ?>">window.__NEXHIRE_EMAIL_QUEUE_CFG__ = <?= safeJson($emailQueueJsCfg) ?>;</script>
