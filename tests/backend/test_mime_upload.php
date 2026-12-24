<?php
declare(strict_types=1);

/**
 * NexHire - Real File Signature & MIME Upload Enforcement Suite
 * Tests FileManager::verifyMagicBytes(), containsScriptExecutionTags(),
 * hasDoubleExtensionAnomaly(), upload(), and delete() inside an isolated sandbox.
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}
if (!defined('IN_UNIT_TEST')) {
    define('IN_UNIT_TEST', true);
}

$repoRoot = dirname(__DIR__, 2);
$uid = bin2hex(random_bytes(4));
$sandboxRoot = sys_get_temp_dir() . '/nh_mime_sandbox_' . $uid;
@mkdir($sandboxRoot . '/public/uploads/resumes', 0755, true);
@mkdir($sandboxRoot . '/writable/uploads/resumes', 0755, true);
@mkdir($sandboxRoot . '/writable/logs', 0755, true);

define('ROOT_PATH', $sandboxRoot);
define('APP_PATH', $repoRoot . '/app');
define('PUBLIC_PATH', $sandboxRoot . '/public');
define('VIEWS_PATH', $repoRoot . '/app/Views');
define('UPLOAD_PATH', $sandboxRoot . '/public/uploads');

require_once __DIR__ . '/../Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once $repoRoot . '/vendor/autoload.php';

require_once $repoRoot . '/app/Config/constants.php';
require_once $repoRoot . '/app/Config/database.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
require_once $repoRoot . '/app/Core/helpers.php';
require_once $repoRoot . '/app/Services/FileManager.php';

$pass = 0;
$fail = 0;

function assertMime(bool $cond, string $msg): void {
    global $pass, $fail;
    if ($cond) {
        $pass++;
        echo "  [PASS] {$msg}\n";
    } else {
        $fail++;
        echo "  [FAIL] {$msg}\n";
    }
}

echo "=== NexHire Real FileManager MIME & Signature Verification Suite ===\n\n";

$tmpDir = $sandboxRoot . '/tmp';
@mkdir($tmpDir, 0755, true);

try {
    // 1. Disguised PHP payload claiming .pdf extension
    $fakePdf = $tmpDir . '/fake_resume.pdf';
    file_put_contents($fakePdf, "<?php echo 'malicious PHP payload'; ?>");
    assertMime(!FileManager::verifyMagicBytes($fakePdf, 'application/pdf', 'pdf'), "FileManager::verifyMagicBytes() rejects PHP payload disguised as .pdf");
    assertMime(FileManager::containsScriptExecutionTags($fakePdf), "FileManager::containsScriptExecutionTags() flags PHP open tag inside file");

    $resFakePdf = FileManager::upload([
        'name' => 'resume.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $fakePdf,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($fakePdf),
    ], 'resumes', ['application/pdf'], 2 * 1024 * 1024);
    assertMime(empty($resFakePdf['success']), "FileManager::upload() refuses spoofed application/pdf PHP script");

    // 2. Double extension anomalies (.php.pdf caught by anomaly scanner; trailing .pdf.php blocked by extension guard)
    $validPdf = $tmpDir . '/clean_cv.pdf';
    file_put_contents($validPdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\ntrailer\n%%EOF");
    assertMime(FileManager::hasDoubleExtensionAnomaly('candidate_cv.php.pdf'), "FileManager::hasDoubleExtensionAnomaly() detects intermediate .php in candidate_cv.php.pdf");

    $resDouble = FileManager::upload([
        'name' => 'candidate_cv.php.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $validPdf,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($validPdf),
    ], 'resumes', ['application/pdf'], 2 * 1024 * 1024);
    assertMime(empty($resDouble['success']), "FileManager::upload() blocks double-extension disguised filename");

    $resTrailingPhp = FileManager::upload([
        'name' => 'candidate_cv.pdf.php',
        'type' => 'application/pdf',
        'tmp_name' => $validPdf,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($validPdf),
    ], 'resumes', ['application/pdf'], 2 * 1024 * 1024);
    assertMime(empty($resTrailingPhp['success']), "FileManager::upload() blocks trailing .pdf.php executable extension");

    // 3. Legitimate minimal PDF accepted into isolated private writable/uploads/resumes
    assertMime(FileManager::verifyMagicBytes($validPdf, 'application/pdf', 'pdf'), "FileManager::verifyMagicBytes() accepts valid %PDF-1.4 header");
    $resValid = FileManager::upload([
        'name' => 'Clean Candidate CV 2026.pdf',
        'type' => 'application/pdf',
        'tmp_name' => $validPdf,
        'error' => UPLOAD_ERR_OK,
        'size' => filesize($validPdf),
    ], 'resumes', ['application/pdf'], 2 * 1024 * 1024);
    assertMime(!empty($resValid['success']) && !empty($resValid['path']), "FileManager::upload() accepts legitimate PDF resume (" . ($resValid['error'] ?? ($resValid['path'] ?? '')) . ")");

    if (!empty($resValid['path'])) {
        $privFile = $sandboxRoot . '/writable/uploads/' . $resValid['path'];
        assertMime(is_file($privFile), "Accepted PDF stored cleanly inside private writable/uploads bucket");
        assertMime(!str_contains(basename($privFile), 'Clean Candidate'), "Original client filename sanitized to unguessable hex name");
        @unlink($privFile);
    }

    // 4. Polyglot image containing inline <?php tag blocked
    $polyPng = $tmpDir . '/poly.png';
    file_put_contents($polyPng, "\x89PNG\r\n\x1a\n" . str_repeat("\x00", 16) . "<?php system('id'); ?>");
    assertMime(FileManager::containsScriptExecutionTags($polyPng), "FileManager::containsScriptExecutionTags() catches PHP polyglot inside PNG binary");
} finally {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sandboxRoot, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $item) {
        $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
    @rmdir($sandboxRoot);
}

echo "\n========================================================\n";
echo " MIME Upload Summary: Passed={$pass}, Failed={$fail}\n";
echo "========================================================\n";
exit($fail > 0 ? 1 : 0);
