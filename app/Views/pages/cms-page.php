<?php
/**
 * Dynamic CMS Page Renderer (used when Admin publishes custom content in `pages` table)
 */
$pageSiteName = function_exists('siteBrandName') ? siteBrandName() : (function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME);
$rawTitle = (string)($cmsPage['title'] ?? 'Information');
$rawSub   = trim((string)($cmsPage['subtitle'] ?? ''));
$rawVer   = trim((string)($cmsPage['version_label'] ?? ''));
$pageTitleText = function_exists('renderCmsTokens') ? renderCmsTokens($rawTitle) : $rawTitle;
$pageSubtitle  = $rawSub !== '' ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawSub) : $rawSub) : '';
$pageVersion   = $rawVer !== '' ? (function_exists('renderCmsTokens') ? renderCmsTokens($rawVer) : $rawVer) : '';
$pageUpdatedAt = function_exists('formatDate') ? formatDate((string)($cmsPage['updated_at'] ?? 'now')) : (!empty($cmsPage['updated_at']) ? date('F j, Y', strtotime((string)$cmsPage['updated_at'])) : date('F j, Y'));
$sanitizedBody = function_exists('sanitizeHtml')
    ? sanitizeHtml((string)($cmsPage['content'] ?? ''))
    : strip_tags((string)($cmsPage['content'] ?? ''), '<h1><h2><h3><h4><p><ul><ol><li><strong><em><a><blockquote><br><hr><code><pre><table><thead><tbody><tfoot><tr><th><td>');
if (function_exists('renderCmsTokens')) {
    $sanitizedBody = renderCmsTokens($sanitizedBody, true);
}
if (stripos($sanitizedBody, '<table') !== false) {
    $sanitizedBody = preg_replace_callback('/(<div\b[^>]*class="[^"]*table-responsive[^"]*"[^>]*>\s*<table\b.*?<\/table>\s*<\/div>)|(<table\b[^>]*>.*?<\/table>)/is', static function (array $m): string {
        return !empty($m[1]) ? $m[0] : '<div class="table-responsive">' . $m[2] . '</div>';
    }, $sanitizedBody);
}
?>
<section class="hero" style="padding-bottom:40px">
    <div class="container text-center">
        <h1 class="hero-title fade-in-up"><?= e($pageTitleText) ?></h1>
        <?php if ($pageSubtitle !== ''): ?>
            <p class="hero-subtitle fade-in-up" style="animation-delay:0.1s"><?= e($pageSubtitle) ?></p>
        <?php endif; ?>
    </div>
</section>

<section class="section" style="padding-top:0">
    <div class="container">
        <div class="glass-card cms-dynamic-body nh-maxw-860" style="padding:clamp(18px, 4vw, 40px); margin:0 auto; line-height:1.75; color:var(--text-secondary)">
            <div class="last-updated-meta nh-mb-24">
                <span><i class="fas fa-calendar-check" aria-hidden="true"></i> Updated <?= e($pageUpdatedAt) ?></span>
                <?php if ($pageVersion !== ''): ?>
                    <span class="last-updated-version"><i class="fas fa-file-contract" aria-hidden="true"></i> <?= e($pageVersion) ?></span>
                <?php endif; ?>
            </div>

            <div class="cms-rich-content">
                <?= $sanitizedBody ?>
            </div>

            <?php
            $legalOrg = getSetting('company_legal_name', $pageSiteName);
            $legalEmail = function_exists('siteSupportEmail') ? siteSupportEmail() : getSetting('contact_email', getSetting('site_email', 'support@example.com'));
            $legalAddress = getSetting('contact_address', '');
            $legalCin = getSetting('company_cin', '');
            ?>
            <hr style="margin:40px 0; border:none; border-top:1px dashed var(--border-color)">
            <p style="text-align:center; font-size:0.9rem; color:var(--text-muted)">
                <?= e($legalOrg) ?><br>
                Contact: <?= e($legalEmail) ?><?php if ($legalAddress !== ''): ?> | <?= e($legalAddress) ?><?php endif; ?><?php if ($legalCin !== ''): ?> | CIN: <?= e($legalCin) ?><?php endif; ?>
            </p>
        </div>
    </div>
</section>
