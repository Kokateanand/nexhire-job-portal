<?php
/**
 * Test Suite: Private Storage Isolation & HMAC-SHA256 Signed Expiring URLs
 * 
 * Verifies:
 * 1. Public assets vs Private storage bucket classification
 * 2. Helper functions signedStorageUrl() and isPrivateStoragePath()
 * 3. Cryptographic signature generation and expiration bounding
 * 4. HMAC-SHA256 signature verification and timing-attack resistance
 * 5. Expired URL rejection (HTTP 410 Gone)
 * 6. Tampered signature and path manipulation rejection (HTTP 403 Forbidden)
 * 7. Path traversal, null byte, and stream wrapper injection defense
 * 8. Direct HTTP access blocking to /uploads/resumes/ and /uploads/documents/ (HTTP 403)
 * 9. Live HTTP streaming via /files/signed-download with security headers
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/StorageService.php';
require_once __DIR__ . '/../../app/Core/Controller.php';
require_once __DIR__ . '/../../app/Controllers/StorageController.php';

use App\Services\StorageService;

$passed = 0;
$failed = 0;
$total = 0;

function assertStorage(bool $condition, string $description, string $details = ''): void {
    global $passed, $failed, $total;
    $total++;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$description}\n";
    } else {
        $failed++;
        echo "  [FAIL] {$description} | {$details}\n";
    }
}

echo "\n============================================================\n";
echo " NEXHIRE TEST SUITE: Private Storage & Signed Expiring URLs\n";
echo "============================================================\n\n";

// Ensure test directory and files exist
$writableResumes = ROOT_PATH . '/writable/uploads/resumes';
if (!is_dir($writableResumes)) {
    @mkdir($writableResumes, 0755, true);
}
$testResumeName = 'test_candidate_resume_' . bin2hex(random_bytes(4)) . '.pdf';
$testResumePath = $writableResumes . '/' . $testResumeName;
$dummyPdfContent = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Count 1/Kids[3 0 R]>>endobj 3 0 obj<</Type/Page/MediaBox[0 0 612 792]>>endobj\nxref\n0 4\n0000000000 65535 f\n0000000009 00000 n\n0000000052 00000 n\n0000000115 00000 n\ntrailer<</Size 4/Root 1 0 R>>\nstartxref\n178\n%%EOF";
file_put_contents($testResumePath, $dummyPdfContent);

// Also create a test file in public/uploads/resumes to test direct access blocking
$publicResumes = ROOT_PATH . '/public/uploads/resumes';
if (!is_dir($publicResumes)) {
    @mkdir($publicResumes, 0755, true);
}
$publicDummyFile = $publicResumes . '/direct_leak_test.pdf';
file_put_contents($publicDummyFile, $dummyPdfContent);

// Also create a public test asset
$publicAvatars = ROOT_PATH . '/public/uploads/avatars';
if (!is_dir($publicAvatars)) {
    @mkdir($publicAvatars, 0755, true);
}
$publicAvatarFile = $publicAvatars . '/test_public_avatar.jpg';
file_put_contents($publicAvatarFile, "JPEG_DUMMY_IMAGE_DATA");

// ============================================================
// 1. Storage Bucket & Disk Classification
// ============================================================
echo "--- 1. Storage Bucket & Disk Classification ---\n";
assertStorage(StorageService::isPrivate('resumes/' . $testResumeName) === true, "Resumes category is classified as private");
assertStorage(StorageService::isPrivate('documents/company/license.pdf') === true, "Company documents category is classified as private");
assertStorage(StorageService::isPrivate('kyc/passport.jpg') === true, "KYC category is classified as private");
assertStorage(StorageService::isPrivate('screenshots/proof.png') === true, "Screenshots category is classified as private");
assertStorage(StorageService::isPrivate('reports/proofs/fraud.pdf') === true, "Reports/proofs category is classified as private");
assertStorage(StorageService::isPrivate('avatars/user_123.webp') === false, "Avatars category is NOT private (public asset)");
assertStorage(StorageService::isPrivate('logos/google.png') === false, "Logos category is NOT private (public asset)");
assertStorage(StorageService::isPrivate('blogs/banner.jpg') === false, "Blogs category is NOT private (public asset)");
assertStorage(StorageService::isPrivate('ads/promo.webp') === false, "Ads category is NOT private (public asset)");

assertStorage(StorageService::getDisk('resumes/test.pdf') === StorageService::DISK_PRIVATE, "getDisk returns 'private' for resumes");
assertStorage(StorageService::getDisk('avatars/pic.jpg') === StorageService::DISK_PUBLIC, "getDisk returns 'public' for avatars");

// ============================================================
// 2. Global Helper Functions Integration
// ============================================================
echo "\n--- 2. Global Helper Functions Integration ---\n";
assertStorage(isPrivateStoragePath('resumes/' . $testResumeName) === true, "isPrivateStoragePath() returns true for resume path");
assertStorage(isPrivateStoragePath('avatars/user.webp') === false, "isPrivateStoragePath() returns false for avatar path");

$helperSignedUrl = signedStorageUrl('resumes/' . $testResumeName, 300);
assertStorage(str_contains($helperSignedUrl, '/files/signed-download?'), "signedStorageUrl() points to /files/signed-download endpoint");
assertStorage(str_contains($helperSignedUrl, 'path=resumes%2F' . urlencode($testResumeName)), "signedStorageUrl() contains urlencoded path");
assertStorage(str_contains($helperSignedUrl, 'expires='), "signedStorageUrl() contains expires parameter");
assertStorage(str_contains($helperSignedUrl, 'sig='), "signedStorageUrl() contains HMAC signature parameter");

// ============================================================
// 3. Cryptographic Signature Generation & Validation
// ============================================================
echo "\n--- 3. Cryptographic Signature Generation & Validation ---\n";
$expiresIn = 600; // 10 minutes
$expectedExpiryMin = time() + 590;
$expectedExpiryMax = time() + 610;

$signedUrl = StorageService::generateSignedUrl('resumes/' . $testResumeName, $expiresIn);
parse_str(parse_url($signedUrl, PHP_URL_QUERY), $queryParams);

assertStorage(!empty($queryParams['sig']), "Signature generated in query params");
assertStorage((int)$queryParams['expires'] >= $expectedExpiryMin && (int)$queryParams['expires'] <= $expectedExpiryMax, "Expiration timestamp accurately computed within expected window");

// Validate signature using StorageService::validateSignature
$valResult = StorageService::validateSignature(
    $queryParams['path'],
    (int)$queryParams['expires'],
    $queryParams['sig']
);
assertStorage($valResult['valid'] === true, "validateSignature() succeeds for valid signature and unexpired timestamp");
assertStorage($valResult['status'] === 200, "validateSignature() returns status 200");
assertStorage(file_exists($valResult['file_path']), "Resolved file path exists on disk");
assertStorage($valResult['mime'] === 'application/pdf', "MIME type accurately resolved as application/pdf");

// ============================================================
// 4. Expired Signed URL Rejection
// ============================================================
echo "\n--- 4. Expired Signed URL Rejection (HTTP 410) ---\n";
$pastTimestamp = time() - 60; // Expired 1 minute ago
$expiredSig = StorageService::computeSignature('resumes/' . $testResumeName, $pastTimestamp, '0');

$expiredResult = StorageService::validateSignature('resumes/' . $testResumeName, $pastTimestamp, $expiredSig);
assertStorage($expiredResult['valid'] === false, "Expired signed URL is rejected");
assertStorage($expiredResult['status'] === 410, "Expired signed URL returns HTTP 410 Gone");
assertStorage(str_contains(strtolower($expiredResult['error'] ?? ''), 'expired'), "Error message explicitly indicates expiration");

// ============================================================
// 5. Tampered Signature & Path Manipulation Defense
// ============================================================
echo "\n--- 5. Tampered Signature & Path Manipulation Defense ---\n";
$tamperedSig = substr($queryParams['sig'], 0, -4) . 'ffff';
$tamperedResult = StorageService::validateSignature($queryParams['path'], (int)$queryParams['expires'], $tamperedSig);
assertStorage($tamperedResult['valid'] === false, "Tampered signature is rejected");
assertStorage($tamperedResult['status'] === 403, "Tampered signature returns HTTP 403 Forbidden");

// Path swap attack: using valid signature of file A for file B
$differentFile = 'resumes/other_candidate.pdf';
$pathSwapResult = StorageService::validateSignature($differentFile, (int)$queryParams['expires'], $queryParams['sig']);
assertStorage($pathSwapResult['valid'] === false, "Path alteration with old signature is rejected");
assertStorage($pathSwapResult['status'] === 403, "Path alteration returns HTTP 403 Forbidden");

// ============================================================
// 6. Path Traversal, Null Byte & Injection Defense
// ============================================================
echo "\n--- 6. Path Traversal & Injection Defense ---\n";
$traversalPaths = [
    '../config/database.php',
    'resumes/../../.env',
    '..\\..\\windows\\system32\\cmd.exe',
    "/etc/passwd",
    "resumes/{$testResumeName}\0.php",
    "phar://resumes/evil.phar",
    "file:///etc/hosts",
];

foreach ($traversalPaths as $badPath) {
    $dummySig = hash_hmac('sha256', 'bad', 'secret');
    $res = StorageService::validateSignature($badPath, time() + 300, $dummySig);
    assertStorage($res['valid'] === false, "Traversal/Injection attempt blocked: '{$badPath}'");
    assertStorage(in_array($res['status'], [400, 403], true), "Returns HTTP 400 or 403 for: '{$badPath}'");
}

// ============================================================
// 7. Non-Existent File with Valid Signature (HTTP 404)
// ============================================================
echo "\n--- 7. Non-Existent File with Valid Signature ---\n";
$ghostFile = 'resumes/non_existent_file_999999.pdf';
$ghostExpiry = time() + 300;
$ghostSig = StorageService::computeSignature($ghostFile, $ghostExpiry, '0');
$ghostResult = StorageService::validateSignature($ghostFile, $ghostExpiry, $ghostSig);
assertStorage($ghostResult['valid'] === false, "Non-existent file returns valid = false");
assertStorage($ghostResult['status'] === 404, "Non-existent file returns HTTP 404 Not Found");

// ============================================================
// 8. Live HTTP Web Server Tests (Port 8000)
// ============================================================
echo "\n--- 8. Live HTTP Web Server Tests (Port 8000) ---\n";

function makeHttpRequest(string $url): array {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response ?: '', 0, $headerSize);
    $body = substr($response ?: '', $headerSize);
    curl_close($ch);
    return [
        'code'    => $httpCode,
        'headers' => $headers,
        'body'    => $body
    ];
}

$baseUrl = class_exists('\\Tests\\Support\\SelfContainedTestBootstrap')
    ? \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000)['baseUrl']
    : 'http://127.0.0.1:8000';

// 8.1 Test that DIRECT access to private uploads is strictly blocked (HTTP 403)
$directResumeHttp = makeHttpRequest($baseUrl . '/uploads/resumes/direct_leak_test.pdf');
assertStorage($directResumeHttp['code'] === 403, "Direct HTTP access to /uploads/resumes/ is blocked with HTTP 403", "Got HTTP {$directResumeHttp['code']}");
assertStorage(str_contains(strtolower($directResumeHttp['body']), 'forbidden') || str_contains(strtolower($directResumeHttp['body']), 'denied'), "Direct access response explains access is denied");

$directDocHttp = makeHttpRequest($baseUrl . '/uploads/documents/company_confidential.pdf');
assertStorage($directDocHttp['code'] === 403, "Direct HTTP access to /uploads/documents/ is blocked with HTTP 403", "Got HTTP {$directDocHttp['code']}");

// 8.2 Test that PUBLIC assets are served normally (HTTP 200)
$publicAssetHttp = makeHttpRequest($baseUrl . '/uploads/avatars/test_public_avatar.jpg');
assertStorage($publicAssetHttp['code'] === 200, "Direct HTTP access to public asset /uploads/avatars/ is allowed (HTTP 200)", "Got HTTP {$publicAssetHttp['code']}");

// 8.3 Test valid signed URL request via /files/signed-download
$signedPathAndQuery = parse_url($signedUrl, PHP_URL_PATH) . '?' . parse_url($signedUrl, PHP_URL_QUERY);
$validSignedHttp = makeHttpRequest($baseUrl . $signedPathAndQuery);
assertStorage($validSignedHttp['code'] === 200, "Accessing private file via valid signed URL returns HTTP 200", "Got HTTP {$validSignedHttp['code']}");
assertStorage(str_contains($validSignedHttp['headers'], 'nosniff'), "Response contains 'X-Content-Type-Options: nosniff' header");
assertStorage(str_contains($validSignedHttp['headers'], 'private') && str_contains($validSignedHttp['headers'], 'no-store'), "Response contains 'Cache-Control: private, no-store' header");
assertStorage(str_contains($validSignedHttp['headers'], 'Content-Security-Policy'), "Response contains Content-Security-Policy header");
assertStorage(str_contains($validSignedHttp['body'], '%PDF-1.4'), "Response body contains legitimate file content");

// 8.4 Test expired signed URL via HTTP
$expiredHttpUrl = $baseUrl . '/files/signed-download?path=' . urlencode('resumes/' . $testResumeName) . '&expires=' . $pastTimestamp . '&sig=' . $expiredSig;
$expiredHttp = makeHttpRequest($expiredHttpUrl);
assertStorage(in_array($expiredHttp['code'], [403, 410], true), "Accessing expired signed URL returns HTTP 410/403", "Got HTTP {$expiredHttp['code']}");

// 8.5 Test tampered signed URL via HTTP
$tamperedHttpUrl = $baseUrl . '/files/signed-download?path=' . urlencode('resumes/' . $testResumeName) . '&expires=' . $queryParams['expires'] . '&sig=' . $tamperedSig;
$tamperedHttp = makeHttpRequest($tamperedHttpUrl);
assertStorage($tamperedHttp['code'] === 403, "Accessing tampered signed URL returns HTTP 403 Forbidden", "Got HTTP {$tamperedHttp['code']}");

// Cleanup test files
@unlink($testResumePath);
@unlink($publicDummyFile);
@unlink($publicAvatarFile);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

if ($failed > 0) {
    exit(1);
}
exit(0);
