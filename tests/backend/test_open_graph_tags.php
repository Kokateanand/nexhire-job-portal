<?php
/**
 * NexHire - Open Graph & Social Sharing Protocol Test Suite
 * 
 * Verifies standard-compliant Open Graph (ogp.me) and Twitter Card metadata:
 * 1. Required core Open Graph tags: og:site_name, og:type, og:locale, og:url, og:title, og:description, og:image
 * 2. High-DPI image dimension tags: og:image:secure_url, og:image:width (1200), og:image:height (630), og:image:type, og:image:alt
 * 3. Article schema extensions: article:published_time, article:modified_time, article:author, article:section, article:tag
 * 4. Twitter Card tags: twitter:card, twitter:title, twitter:description, twitter:image, twitter:image:alt
 * 5. Layout coverage across main.php, auth.php, and dashboard.php
 * 6. SeoService metadata resolution with og:title and og:description custom overrides
 */

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Core/SeoService.php';

$passed = 0;
$failed = 0;
$testNum = 0;

function assertOgTest(bool $condition, string $description, string $detail = ''): void {
    global $passed, $failed, $testNum;
    $testNum++;
    if ($condition) {
        $passed++;
        echo "  [PASS] #{$testNum} - {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] #{$testNum} - {$description} " . ($detail ? "({$detail})" : "") . "\n";
    }
}

echo "====================================================================\n";
echo " NexHire Open Graph & Social Sharing Metadata Test Suite\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// 1. Auditing main.php Layout for Comprehensive Open Graph Tags
// -------------------------------------------------------------
echo "1. Auditing main.php Layout for Open Graph Tags...\n";
$mainLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/main.php');

assertOgTest(str_contains($mainLayout, '<meta property="og:site_name"'), "main.php contains og:site_name meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:type"'), "main.php contains og:type meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:locale"'), "main.php contains og:locale meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:url"'), "main.php contains og:url meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:title"'), "main.php contains og:title meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:description"'), "main.php contains og:description meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:image"'), "main.php contains og:image meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:image:secure_url"'), "main.php contains og:image:secure_url meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:image:width" content="1200">'), "main.php specifies 1200px og:image:width");
assertOgTest(str_contains($mainLayout, '<meta property="og:image:height" content="630">'), "main.php specifies 630px og:image:height");
assertOgTest(str_contains($mainLayout, '<meta property="og:image:type"'), "main.php contains og:image:type meta tag");
assertOgTest(str_contains($mainLayout, '<meta property="og:image:alt"'), "main.php contains og:image:alt meta tag");

// -------------------------------------------------------------
// 2. Auditing Article Extensions & Twitter Cards in main.php
// -------------------------------------------------------------
echo "\n2. Auditing Article Extensions & Twitter Cards in main.php...\n";
assertOgTest(str_contains($mainLayout, '<meta property="article:published_time"'), "main.php supports article:published_time for blogs");
assertOgTest(str_contains($mainLayout, '<meta property="article:modified_time"'), "main.php supports article:modified_time for blogs");
assertOgTest(str_contains($mainLayout, '<meta property="article:author"'), "main.php supports article:author for blogs");
assertOgTest(str_contains($mainLayout, '<meta property="article:section"'), "main.php supports article:section for blogs");
assertOgTest(str_contains($mainLayout, '<meta property="article:tag"'), "main.php supports article:tag for blogs");

assertOgTest(str_contains($mainLayout, '<meta name="twitter:card" content="summary_large_image">'), "main.php enforces summary_large_image Twitter card");
assertOgTest(str_contains($mainLayout, '<meta name="twitter:url"'), "main.php contains twitter:url meta tag");
assertOgTest(str_contains($mainLayout, '<meta name="twitter:title"'), "main.php contains twitter:title meta tag");
assertOgTest(str_contains($mainLayout, '<meta name="twitter:description"'), "main.php contains twitter:description meta tag");
assertOgTest(str_contains($mainLayout, '<meta name="twitter:image"'), "main.php contains twitter:image meta tag");
assertOgTest(str_contains($mainLayout, '<meta name="twitter:image:alt"'), "main.php contains twitter:image:alt meta tag");

// -------------------------------------------------------------
// 3. Auditing auth.php and dashboard.php Layouts
// -------------------------------------------------------------
echo "\n3. Auditing auth.php and dashboard.php Layouts...\n";
$authLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/auth.php');
$dashLayout = file_get_contents(__DIR__ . '/../../app/Views/layouts/dashboard.php');

assertOgTest(str_contains($authLayout, '<meta property="og:site_name"'), "auth.php contains og:site_name meta tag");
assertOgTest(str_contains($authLayout, '<meta property="og:type" content="website">'), "auth.php contains og:type website meta tag");
assertOgTest(str_contains($authLayout, '<meta property="og:title"'), "auth.php contains og:title meta tag");
assertOgTest(str_contains($authLayout, '<meta property="og:description"'), "auth.php contains og:description meta tag");
assertOgTest(str_contains($authLayout, '<meta property="og:image"'), "auth.php contains og:image meta tag");
assertOgTest(str_contains($authLayout, '<meta property="og:image:width" content="1200">'), "auth.php specifies 1200px og:image:width");
assertOgTest(str_contains($authLayout, '<meta name="twitter:card" content="summary_large_image">'), "auth.php specifies summary_large_image Twitter card");

assertOgTest(str_contains($dashLayout, '<meta property="og:site_name"'), "dashboard.php contains og:site_name meta tag");
assertOgTest(str_contains($dashLayout, '<meta property="og:type" content="website">'), "dashboard.php contains og:type website meta tag");
assertOgTest(str_contains($dashLayout, '<meta property="og:title"'), "dashboard.php contains og:title meta tag");
assertOgTest(str_contains($dashLayout, '<meta property="og:description"'), "dashboard.php contains og:description meta tag");
assertOgTest(str_contains($dashLayout, '<meta property="og:image"'), "dashboard.php contains og:image meta tag");

// -------------------------------------------------------------
// 4. Testing SeoService Open Graph Overrides
// -------------------------------------------------------------
echo "\n4. Testing SeoService Open Graph Overrides...\n";
$mockSeoMeta = [
    'seo_title' => 'Standard SEO Title',
    'meta_description' => 'Standard Description',
    'og_title' => 'Custom Social Share Title',
    'og_description' => 'Custom Social Share Description',
    'og_image' => 'https://example.com/social-preview.png',
];

$headTags = \App\Services\SeoService::computeHeadTags($mockSeoMeta, 'Default Title', 'Default Desc');
assertOgTest($headTags['og_title'] === 'Custom Social Share Title', "SeoService extracts custom og_title override");
assertOgTest($headTags['og_description'] === 'Custom Social Share Description', "SeoService extracts custom og_description override");
assertOgTest($headTags['share_image'] === 'https://example.com/social-preview.png', "SeoService extracts custom og_image URL");

$fallbackSeoMeta = [
    'seo_title' => 'Only Title Present',
    'meta_description' => 'Only Description Present',
];
$fallbackTags = \App\Services\SeoService::computeHeadTags($fallbackSeoMeta, 'Default Title', 'Default Desc');
assertOgTest($fallbackTags['og_title'] === 'Only Title Present', "SeoService falls back to seo_title when og_title is empty");
assertOgTest($fallbackTags['og_description'] === 'Only Description Present', "SeoService falls back to meta_description when og_description is empty");

echo "\n====================================================================\n";
echo " Results: {$passed} Passed, {$failed} Failed\n";
echo "====================================================================\n";

if ($failed > 0) {
    echo "VERDICT: FAIL - {$failed} Open Graph check(s) failed.\n";
    exit(1);
} else {
    echo "VERDICT: PASS - 100% of Open Graph & Twitter Card tags verified.\n";
    exit(0);
}
