<?php
/**
 * NexHire - Universal Site Footer Component
 * Shared identically across Public pages (main.php), Dashboards (dashboard.php), and Auth flows (auth.php)
 */
$siteTaglineFooter = $siteTagline ?? getSetting('site_tagline', 'Your Next Career Starts Here');
$cleanFootSocial = static fn(string $key): string => function_exists('cleanSocialProfileUrl')
    ? cleanSocialProfileUrl(getSetting($key, ''))
    : trim((string) getSetting($key, ''));
$footFacebook = $cleanFootSocial('social_facebook');
$footTwitter = $cleanFootSocial('social_twitter');
$footLinkedin = $cleanFootSocial('social_linkedin');
$footInstagram = $cleanFootSocial('social_instagram');
$footYoutube = $cleanFootSocial('social_youtube');
$footCustomUrl = $cleanFootSocial('social_custom_url');
$footCustomLabel = getSetting('social_custom_label', 'Blog / Community');
$hasFooterSocial = ($footFacebook !== '' || $footTwitter !== '' || $footLinkedin !== '' || $footInstagram !== '' || $footYoutube !== '' || $footCustomUrl !== '');
$footerIsLoggedIn = class_exists('Session') && Session::isLoggedIn();
$footerUserRole = $footerIsLoggedIn ? (string)Session::userRole() : '';
$isFooterLinkAllowed = static function (string $linkPath) use ($footerIsLoggedIn, $footerUserRole): bool {
    if (!$footerIsLoggedIn) {
        return true;
    }
    $path = '/' . trim((string)parse_url($linkPath, PHP_URL_PATH), '/');
    if ($path === '/register') {
        return false;
    }
    if (str_starts_with($path, '/seeker/') || $path === '/seeker') {
        return $footerUserRole === ROLE_JOBSEEKER;
    }
    if (str_starts_with($path, '/recruiter/') || $path === '/recruiter') {
        return $footerUserRole === ROLE_RECRUITER;
    }
    if (str_starts_with($path, '/admin/') || $path === '/admin') {
        return $footerUserRole === ROLE_ADMIN;
    }
    return true;
};
?>
<?php
$footerColCatalog = function_exists('footerColumnCatalog') ? footerColumnCatalog() : [
    'col1' => ['title_key' => 'footer_col1_title', 'default_title' => 'For Job Seekers', 'menu_group' => 'public_footer_seekers',   'enabled_key' => 'footer_col1_enabled'],
    'col2' => ['title_key' => 'footer_col2_title', 'default_title' => 'For Employers',   'menu_group' => 'public_footer_employers', 'enabled_key' => 'footer_col2_enabled'],
    'col3' => ['title_key' => 'footer_col3_title', 'default_title' => 'Company',         'menu_group' => 'public_footer_company',   'enabled_key' => 'footer_col3_enabled'],
];
$orderedFooterCols = function_exists('normalizeFooterColumnOrder') ? normalizeFooterColumnOrder() : array_keys($footerColCatalog);
$activeFooterCols = array_values(array_filter(
    $orderedFooterCols,
    static fn(string $ck): bool => isset($footerColCatalog[$ck]) && (!function_exists('isFooterColumnEnabled') || isFooterColumnEnabled($ck))
));
$activeFooterColCount = count($activeFooterCols);
$footerGridClass = 'footer-grid' . ($activeFooterColCount < 3 ? ' footer-grid-cols-' . $activeFooterColCount : '');
?>
    <!-- Universal Footer -->
    <footer class="footer">
        <div class="container">
            <div class="<?= e($footerGridClass) ?>">
                <div class="footer-brand">
                    <a href="<?= url('/') ?>" class="nav-brand nh-mb-8">
                        <?= renderSiteLogo('footer') ?>
                    </a>
                    <p><?= e(getSetting('footer_about_text', $siteTaglineFooter . '. Connect with top companies and find opportunities that match your skills and aspirations.')) ?></p>
                    <?php
                    $showFooterContact = getSetting('footer_show_contact', '1') !== '0';
                    $footContactEmail = trim((string)getSetting('contact_email', getSetting('site_email', '')));
                    $footContactPhone = trim((string)getSetting('contact_phone', getSetting('site_phone', '')));
                    $footContactAddr  = trim((string)getSetting('contact_address', getSetting('site_address', '')));
                    ?>
                    <?php if ($showFooterContact && ($footContactEmail !== '' || $footContactPhone !== '' || $footContactAddr !== '')): ?>
                    <div class="footer-contact nh-mt-12 nh-fs-125 nh-d-flex nh-flex-col nh-gap-6" style="line-height:1.5; color:#cbd5e1;">
                        <?php if ($footContactEmail !== ''): ?>
                            <a href="mailto:<?= e($footContactEmail) ?>" class="nh-td-none nh-d-inline-flex nh-ai-center nh-gap-6" style="color:#cbd5e1;">
                                <i class="fas fa-envelope nh-fs-11" aria-hidden="true"></i>
                                <span><?= e($footContactEmail) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($footContactPhone !== ''): ?>
                            <a href="tel:<?= e(preg_replace('/[^+\d]/', '', $footContactPhone)) ?>" class="nh-td-none nh-d-inline-flex nh-ai-center nh-gap-6" style="color:#cbd5e1;">
                                <i class="fas fa-phone-alt nh-fs-11" aria-hidden="true"></i>
                                <span><?= e($footContactPhone) ?></span>
                            </a>
                        <?php endif; ?>
                        <?php if ($footContactAddr !== ''): ?>
                            <div class="nh-d-inline-flex nh-ai-start nh-gap-6" style="color:#cbd5e1;">
                                <i class="fas fa-map-marker-alt nh-fs-11 nh-mt-4" aria-hidden="true"></i>
                                <span><?= e($footContactAddr) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                    <?php if ($hasFooterSocial): ?>
                    <div class="footer-social">
                        <?php if (!empty($footFacebook)): ?>
                            <a href="<?= e($footFacebook) ?>" target="_blank" rel="noopener noreferrer" aria-label="Facebook"><i class="fab fa-facebook-f" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($footTwitter)): ?>
                            <a href="<?= e($footTwitter) ?>" target="_blank" rel="noopener noreferrer" aria-label="Twitter"><i class="fab fa-twitter" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($footLinkedin)): ?>
                            <a href="<?= e($footLinkedin) ?>" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn"><i class="fab fa-linkedin-in" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($footInstagram)): ?>
                            <a href="<?= e($footInstagram) ?>" target="_blank" rel="noopener noreferrer" aria-label="Instagram"><i class="fab fa-instagram" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($footYoutube)): ?>
                            <a href="<?= e($footYoutube) ?>" target="_blank" rel="noopener noreferrer" aria-label="YouTube"><i class="fab fa-youtube" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <?php if (!empty($footCustomUrl)): ?>
                            <a href="<?= e($footCustomUrl) ?>" target="_blank" rel="noopener noreferrer" aria-label="<?= e($footCustomLabel) ?>" title="<?= e($footCustomLabel) ?>"><i class="fas fa-link" aria-hidden="true"></i></a>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php
                $renderFooterItems = static function (string $groupName) use ($isFooterLinkAllowed): void {
                    foreach (getMenusByGroup($groupName) as $menu):
                        $lp = (string)($menu['link_path'] ?? '');
                        if (!$isFooterLinkAllowed($lp)) {
                            continue;
                        }
                ?>
                            <li>
                                <a href="<?= e(url($lp)) ?>">
                                    <?php if (!empty($menu['icon_class'])): ?><i class="<?= e($menu['icon_class']) ?> nh-mr-6"></i><?php endif; ?>
                                    <?= e($menu['label']) ?>
                                </a>
                            </li>
                <?php
                    endforeach;
                };
                ?>
                <?php foreach ($activeFooterCols as $footerColKey):
                    $footerColMeta = $footerColCatalog[$footerColKey];
                ?>
                <div data-footer-col="<?= e($footerColKey) ?>">
                    <h2 class="footer-title"><?= e(getSetting($footerColMeta['title_key'], $footerColMeta['default_title'])) ?></h2>
                    <ul class="footer-links">
                        <?php if ($footerColKey === 'col3'): ?>
                            <?php
                            $bottomLegalPaths = ['/privacy-policy', '/privacy', '/terms-of-service', '/terms', '/sitemap.xml', '/sitemap'];
                            $companySeenPaths = [];
                            foreach (getMenusByGroup($footerColMeta['menu_group']) as $menu):
                                $normPath = '/' . trim((string)parse_url((string)($menu['link_path'] ?? ''), PHP_URL_PATH), '/');
                                if (in_array($normPath, $bottomLegalPaths, true) || isset($companySeenPaths[$normPath])) {
                                    continue;
                                }
                                if (!$isFooterLinkAllowed((string)($menu['link_path'] ?? ''))) {
                                    continue;
                                }
                                $companySeenPaths[$normPath] = true;
                            ?>
                                <li>
                                    <a href="<?= e(url($menu['link_path'])) ?>">
                                        <?php if ($menu['icon_class']): ?><i class="<?= e($menu['icon_class']) ?> nh-mr-6"></i><?php endif; ?>
                                        <?= e($menu['label']) ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                            <?php if (empty($companySeenPaths) || getSetting('footer_show_company_fallbacks', '0') === '1'): ?>
                                <?php if (!isset($companySeenPaths['/how-it-works'])): ?>
                                <li><a href="<?= url('/how-it-works') ?>"><i class="fas fa-route nh-mr-6"></i>How It Works</a></li>
                                <?php endif; ?>
                                <?php if (!isset($companySeenPaths['/cookie-policy']) && !isset($companySeenPaths['/cookies'])): ?>
                                <li><a href="<?= url('/cookie-policy') ?>"><i class="fas fa-cookie-bite nh-mr-6"></i>Cookie Policy</a></li>
                                <?php endif; ?>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $renderFooterItems($footerColMeta['menu_group']); ?>
                        <?php endif; ?>
                    </ul>
                </div>
                <?php endforeach; ?>
            </div>
            <?php
            $footBottomTagline = trim((string)getSetting('footer_bottom_tagline', ''));
            $legalLinks = [];
            foreach (getMenusByGroup('public_footer_legal') as $lMenu) {
                $lPath = (string)($lMenu['link_path'] ?? '');
                if ($lPath !== '' && $isFooterLinkAllowed($lPath)) {
                    $legalLinks[] = ['label' => (string)($lMenu['label'] ?? ''), 'url' => url($lPath)];
                }
            }
            if (empty($legalLinks)) {
                $privLabel = trim((string)getSetting('footer_legal_privacy_label', 'Privacy Policy'));
                $privUrl   = trim((string)getSetting('footer_legal_privacy_url', '/privacy-policy'));
                if ($privLabel !== '' && $privUrl !== '') {
                    $legalLinks[] = ['label' => $privLabel, 'url' => str_starts_with($privUrl, 'http') ? $privUrl : url($privUrl)];
                }
                $termsLabel = trim((string)getSetting('footer_legal_terms_label', 'Terms of Service'));
                $termsUrl   = trim((string)getSetting('footer_legal_terms_url', '/terms-of-service'));
                if ($termsLabel !== '' && $termsUrl !== '') {
                    $legalLinks[] = ['label' => $termsLabel, 'url' => str_starts_with($termsUrl, 'http') ? $termsUrl : url($termsUrl)];
                }
                $cookieLabel = trim((string)getSetting('footer_legal_cookie_label', 'Cookie Policy'));
                $cookieUrl   = trim((string)getSetting('footer_legal_cookie_url', '/cookie-policy'));
                if ($cookieLabel !== '' && $cookieUrl !== '') {
                    $legalLinks[] = ['label' => $cookieLabel, 'url' => str_starts_with($cookieUrl, 'http') ? $cookieUrl : url($cookieUrl)];
                }
                if (getSetting('footer_legal_sitemap_enabled', '1') !== '0') {
                    $smapLabel = trim((string)getSetting('footer_legal_sitemap_label', 'Sitemap'));
                    if ($smapLabel !== '') {
                        $legalLinks[] = ['label' => $smapLabel, 'url' => url('/sitemap.xml')];
                    }
                }
            }
            ?>
            <div class="footer-bottom">
                <div class="footer-bottom-inner">
                    <p><?= renderCopyrightText() ?><?php if ($footBottomTagline !== ''): ?> <?= e($footBottomTagline) ?><?php endif; ?></p>
                    <?php if (!empty($legalLinks)): ?>
                    <div class="footer-bottom-legal">
                        <?php foreach ($legalLinks as $lIdx => $lItem): ?>
                            <?php if ($lIdx > 0): ?><span class="footer-bottom-divider">•</span><?php endif; ?>
                            <a href="<?= e($lItem['url']) ?>"><?= e($lItem['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </footer>
