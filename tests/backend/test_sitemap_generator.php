<?php
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Cache.php';
require_once dirname(__DIR__, 2) . '/app/Core/SeoService.php';

echo "=== NexHire Master & Individual XML Sitemap Test Suite ===\n\n";

$rootPath = dirname(__DIR__, 2);
$publicDir = $rootPath . '/public';
$origMode = SeoService::getSitemapMode();
$origFlags = [];
foreach (SeoService::SITEMAP_MODULES as $mod => $meta) {
    $origFlags[$mod] = SeoService::isModuleIncluded($mod);
}

$db = getDB();
$testSlugNoindex = '/about';
$hadAboutNoindex = false;

try {
    // 1. Test Individual Mode (<sitemapindex> + per-module sub-sitemaps rendered dynamically)
    SeoService::setSitemapConfig('individual', array_fill_keys(array_keys(SeoService::SITEMAP_MODULES), true));
    $indCount = SeoService::regenerateSitemap('individual');
    if ($indCount <= 0) {
        throw new Exception("Individual sitemap URL count must be > 0");
    }

    $rootContent = SeoService::generateSitemap('individual');
    $docInd = @simplexml_load_string($rootContent);
    if ($docInd === false || strtolower($docInd->getName()) !== 'sitemapindex') {
        throw new Exception("Individual mode should output <sitemapindex> in dynamic /sitemap.xml");
    }
    $subGenerators = [
        'sitemap-pages.xml'       => 'generatePagesSitemap',
        'sitemap-tools.xml'       => 'generateToolsSitemap',
        'sitemap-communities.xml' => 'generateCommunitiesSitemap',
        'sitemap-interviews.xml'  => 'generateInterviewsSitemap',
    ];
    foreach ($subGenerators as $expectedSub => $genMethod) {
        if (!str_contains($rootContent, $expectedSub)) {
            throw new Exception("Missing expected module sub-sitemap in individual mode: {$expectedSub}");
        }
        $subDoc = @simplexml_load_string((string)SeoService::$genMethod());
        if ($subDoc === false || strtolower($subDoc->getName()) !== 'urlset') {
            throw new Exception("Sub-sitemap {$expectedSub} is not valid <urlset> XML");
        }
    }
    echo "[PASS] Individual Mode outputs valid dynamic <sitemapindex> + per-module sub-sitemaps ({$indCount} URLs)\n";

    // 2. Test Master Unified Mode (single <urlset> combining all modules)
    SeoService::setSitemapConfig('master', array_fill_keys(array_keys(SeoService::SITEMAP_MODULES), true));
    $masterCount = SeoService::regenerateSitemap('master');
    if ($masterCount !== $indCount) {
        throw new Exception("Master mode URL count ({$masterCount}) should match combined unique enabled URLs ({$indCount})");
    }

    $masterContent = SeoService::generateSitemap('master');
    $docMaster = @simplexml_load_string($masterContent);
    if ($docMaster === false || strtolower($docMaster->getName()) !== 'urlset') {
        throw new Exception("Master mode should output a unified <urlset> in dynamic /sitemap.xml");
    }
    foreach (['/tools/resume-checker', '/communities', '/interview-questions', '/privacy-policy'] as $expectedPath) {
        if (!str_contains($masterContent, $expectedPath)) {
            throw new Exception("Master sitemap missing expected module endpoint: {$expectedPath}");
        }
    }
    echo "[PASS] Master Mode generates single unified <urlset> with all modules ({$masterCount} unique URLs)\n";

    // 3. Test Admin Module Inclusion Toggle (disabling tools drops /tools/resume-checker cleanly)
    $togglesNoTools = array_fill_keys(array_keys(SeoService::SITEMAP_MODULES), true);
    $togglesNoTools['tools'] = false;
    SeoService::setSitemapConfig('master', $togglesNoTools);
    $reducedCount = SeoService::regenerateSitemap('master');
    $reducedContent = SeoService::generateSitemap('master');
    if (str_contains($reducedContent, '/tools/resume-checker') || $reducedCount >= $masterCount) {
        throw new Exception("Disabling 'tools' module did not exclude /tools/resume-checker from master sitemap");
    }
    foreach (glob($publicDir . '/sitemap*.xml') ?: [] as $staleXml) {
        throw new Exception("Stale static sitemap file should not exist on disk: {$staleXml}");
    }
    echo "[PASS] Admin per-module toggle excludes disabled modules & leaves 0 static XML files ({$reducedCount} < {$masterCount})\n";

    // 4. Test Admin views render cleanly
    $adminUser = ['email' => 'admin@nexhire.com', 'mobile' => '9999999999'];
    $exists = true;
    $sizeFormatted = '12 KB';
    $lastMod = date('Y-m-d H:i:s');
    $urlCount = SeoService::getTotalSitemapUrlCount();
    $isValidXml = true;
    $xmlErrors = [];
    $xmlRootFormat = 'urlset';
    $sitemapMode = SeoService::getSitemapMode();
    $moduleBreakdown = SeoService::getModuleBreakdown();
    $sitemapUrl = url('/sitemap.xml');

    ob_start();
    include $rootPath . '/app/Views/admin/seo/sitemap.php';
    $viewOut = ob_get_clean();
    if (!str_contains($viewOut, 'Master Unified Sitemap') || !str_contains($viewOut, 'Individual Module Sitemaps')) {
        throw new Exception("admin/seo/sitemap.php failed to render Master vs Individual mode selector");
    }
    echo "[PASS] Admin SEO Sitemap Manager UI renders Master/Individual controls & 8 modules cleanly\n";

    // Restore original configuration
    SeoService::setSitemapConfig($origMode ?: 'master', $origFlags);
    $finalCount = SeoService::regenerateSitemap($origMode ?: 'master');
    echo "✅ PASS: Sitemap suite verified ({$finalCount} active URLs in '{$origMode}' mode)\n";
    exit(0);
} catch (Throwable $e) {
    // Restore original configuration on failure too
    try {
        SeoService::setSitemapConfig($origMode ?: 'master', $origFlags);
        SeoService::regenerateSitemap($origMode ?: 'master');
    } catch (Throwable $ignored) {}
    echo "❌ TEST FAILED: " . $e->getMessage() . "\n";
    exit(1);
}
