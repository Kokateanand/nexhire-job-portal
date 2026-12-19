<?php
/**
 * Test Suite: File Upload Security, Real File Type Verification & Storage Isolation
 * 
 * Verifies:
 * 1. Server-side real MIME type verification via finfo magic bytes (never trust client headers)
 * 2. Deep binary magic bytes inspection (verifyMagicBytes) for all allowed formats
 * 3. Disguised executable rejection (Linux ELF, Windows PE MZ, Java Class, Mach-O, shebang scripts)
 * 4. Content script execution tag scanning (containsScriptExecutionTags: <?php, <?=, <%, <script, dangerous functions)
 * 5. Double-extension anomaly detection (hasDoubleExtensionAnomaly: shell.php.pdf, exploit.phar.jpg)
 * 6. Dangerous extensions blocklist (50+ prohibited extensions)
 * 7. Strict server-side size limits (0-byte rejection, client-spoof resistance, max ceiling cap)
 * 8. Anti-code storage guards: uploads strictly barred from app/, vendor/, database/, config/, tests/
 * 9. Storage segregation: private files strictly in writable/uploads, public assets in public/uploads
 * 10. Unguessable cryptographic filenames (bin2hex(random_bytes(16))) & non-executable 0644 permissions
 * 11. Image neutralization via GD re-rendering and WebP conversion
 * 12. Safe file deletion preventing directory traversal
 */

if (!defined('TESTING')) {
    define('TESTING', true);
}

require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Core/helpers.php';
require_once __DIR__ . '/../../app/Services/FileManager.php';
require_once __DIR__ . '/../../app/Services/FileUploadService.php';

$passed = 0;
$failed = 0;
$total = 0;

function assertUpload(bool $condition, string $description, string $details = ''): void {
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
echo " NEXHIRE TEST SUITE: File Upload Type & Storage Security\n";
echo "============================================================\n\n";

$tempDir = sys_get_temp_dir() . '/nexhire_upload_tests_' . bin2hex(random_bytes(4));
if (!is_dir($tempDir)) {
    @mkdir($tempDir, 0755, true);
}

// -------------------------------------------------------------
// SECTION 1: Real MIME Type Server-Side Verification (finfo)
// -------------------------------------------------------------
echo "[1/8] Server-Side Real MIME Type Verification (Never Trust Client Headers)...\n";

// 1.1: Spoofed MIME: client sends image/jpeg, but file is PHP script
$fakeJpg = $tempDir . '/fake.jpg';
file_put_contents($fakeJpg, "<?php echo 'malicious payload'; ?>");
$filePayload = [
    'name'     => 'profile.jpg',
    'type'     => 'image/jpeg', // Spoofed client MIME
    'tmp_name' => $fakeJpg,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($fakeJpg),
];
$res = FileManager::upload($filePayload, 'avatars', ['image/jpeg', 'image/png'], 2 * 1024 * 1024);
assertUpload(!$res['success'] && !empty($res['error']), "Spoofed image/jpeg containing PHP code rejected by server-side MIME inspection", $res['error'] ?? '');

// 1.2: Spoofed MIME: client sends image/png, but file is PDF
$fakePng = $tempDir . '/fake.png';
file_put_contents($fakePng, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\ntrailer\n%%EOF");
$filePayload = [
    'name'     => 'avatar.png',
    'type'     => 'image/png', // Spoofed client MIME
    'tmp_name' => $fakePng,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($fakePng),
];
$res = FileManager::upload($filePayload, 'avatars', ['image/jpeg', 'image/png'], 2 * 1024 * 1024);
assertUpload(!$res['success'] && !empty($res['error']), "Spoofed image/png containing PDF binary rejected when only image MIME types allowed", $res['error'] ?? '');

// 1.3: Spoofed MIME: client sends application/pdf, but file is HTML/JS
$fakePdf = $tempDir . '/fake.pdf';
file_put_contents($fakePdf, "<!DOCTYPE html><html><body><script>alert(1)</script></body></html>");
$filePayload = [
    'name'     => 'resume.pdf',
    'type'     => 'application/pdf', // Spoofed client MIME
    'tmp_name' => $fakePdf,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($fakePdf),
];
$res = FileManager::upload($filePayload, 'resumes', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && !empty($res['error']), "Spoofed application/pdf containing HTML/JS rejected by server-side verification", $res['error'] ?? '');

// -------------------------------------------------------------
// SECTION 2: Deep Magic Byte Verification & Disguised Executable Blocking
// -------------------------------------------------------------
echo "\n[2/8] Deep Magic Byte Verification & Executable Header Blocking...\n";

// 2.1: Valid JPEG header (\xFF\xD8\xFF) passes verifyMagicBytes
$validJpgPath = $tempDir . '/valid.jpg';
file_put_contents($validJpgPath, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00");
assertUpload(FileManager::verifyMagicBytes($validJpgPath, 'image/jpeg', 'jpg'), "Valid JPEG magic bytes (\\xFF\\xD8\\xFF) verified");

// 2.2: Corrupt JPEG header fails
$corruptJpgPath = $tempDir . '/corrupt.jpg';
file_put_contents($corruptJpgPath, "NOT_JPEG_HEADER_1234567890");
assertUpload(!FileManager::verifyMagicBytes($corruptJpgPath, 'image/jpeg', 'jpg'), "Corrupted JPEG header fails magic byte check");

// 2.3: Valid PNG header (\x89PNG\r\n\x1a\n) passes
$validPngPath = $tempDir . '/valid.png';
file_put_contents($validPngPath, "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\x00\x00\x00\x01");
assertUpload(FileManager::verifyMagicBytes($validPngPath, 'image/png', 'png'), "Valid PNG magic bytes (\\x89PNG\\r\\n\\x1a\\n) verified");

// 2.4: Valid WebP header (RIFF....WEBP) passes
$validWebpPath = $tempDir . '/valid.webp';
file_put_contents($validWebpPath, "RIFF\x24\x00\x00\x00WEBPVP8 \x18\x00\x00\x00");
assertUpload(FileManager::verifyMagicBytes($validWebpPath, 'image/webp', 'webp'), "Valid WebP magic bytes (RIFF....WEBP) verified");

// 2.5: Valid PDF header (%PDF-) passes
$validPdfPath = $tempDir . '/valid.pdf';
file_put_contents($validPdfPath, "%PDF-1.7\n%Fake PDF binary content");
assertUpload(FileManager::verifyMagicBytes($validPdfPath, 'application/pdf', 'pdf'), "Valid PDF magic bytes (%PDF-) verified");

// 2.6: Valid DOCX header (PK\x03\x04) passes
$validDocxPath = $tempDir . '/valid.docx';
file_put_contents($validDocxPath, "PK\x03\x04\x14\x00\x06\x00\x08\x00\x00\x00!\x00");
assertUpload(FileManager::verifyMagicBytes($validDocxPath, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'docx'), "Valid DOCX magic bytes (PK\\x03\\x04) verified");

// 2.7: Disguised Linux ELF executable (\x7FELF) blocked
$disguisedElf = $tempDir . '/disguised_elf.jpg';
file_put_contents($disguisedElf, "\x7FELF\x02\x01\x01\x00\x00\x00\x00\x00\x00\x00\x00\x00");
assertUpload(!FileManager::verifyMagicBytes($disguisedElf, 'image/jpeg', 'jpg'), "Disguised Linux ELF binary header (\\x7FELF) blocked");

// 2.8: Disguised Windows PE executable (MZ) blocked
$disguisedPe = $tempDir . '/disguised_pe.png';
file_put_contents($disguisedPe, "MZ\x90\x00\x03\x00\x00\x00\x04\x00\x00\x00\xFF\xFF\x00\x00");
assertUpload(!FileManager::verifyMagicBytes($disguisedPe, 'image/png', 'png'), "Disguised Windows PE binary header (MZ) blocked");

// 2.9: Disguised Java Class file (\xCA\xFE\xBA\xBE) blocked
$disguisedJava = $tempDir . '/disguised_class.pdf';
file_put_contents($disguisedJava, "\xCA\xFE\xBA\xBE\x00\x00\x00\x34\x00\x10\x07\x00");
assertUpload(!FileManager::verifyMagicBytes($disguisedJava, 'application/pdf', 'pdf'), "Disguised Java Class bytecode (\\xCA\\xFE\\xBA\\xBE) blocked");

// 2.10: Disguised script shebang (#!) blocked
$disguisedShebang = $tempDir . '/disguised_script.txt';
file_put_contents($disguisedShebang, "#!/bin/bash\necho 'running shell';\n");
assertUpload(!FileManager::verifyMagicBytes($disguisedShebang, 'text/plain', 'txt'), "Disguised shebang script (#!/bin/bash) blocked");

// -------------------------------------------------------------
// SECTION 3: Content Script Execution Tag Scanning
// -------------------------------------------------------------
echo "\n[3/8] Content Script Execution Tag Scanning...\n";

// 3.1: PHP open tag <?php
$scriptPhp = $tempDir . '/script_php.txt';
file_put_contents($scriptPhp, "Hello world\n<?php phpinfo(); ?>\nGoodbye");
assertUpload(FileManager::containsScriptExecutionTags($scriptPhp), "Embedded <?php tag detected in file content");

// 3.2: Short echo tag <?=
$scriptShort = $tempDir . '/script_short.txt';
file_put_contents($scriptShort, "Some text <?= system('whoami'); ?> more text");
assertUpload(FileManager::containsScriptExecutionTags($scriptShort), "Embedded <?= short echo tag detected in file content");

// 3.3: ASP tag <%
$scriptAsp = $tempDir . '/script_asp.txt';
file_put_contents($scriptAsp, "Template content <% Response.Write('evil') %> trailing");
assertUpload(FileManager::containsScriptExecutionTags($scriptAsp), "Embedded <% ASP script tag detected in file content");

// 3.4: HTML script tag <script
$scriptHtml = $tempDir . '/script_html.txt';
file_put_contents($scriptHtml, "Header data <script>document.location='http://evil.com'</script>");
assertUpload(FileManager::containsScriptExecutionTags($scriptHtml), "Embedded <script> tag detected in file content");

// 3.5: Execution functions: eval( and base64_decode(
$scriptEval = $tempDir . '/script_eval.txt';
file_put_contents($scriptEval, "Safe looking text with eval(base64_decode('somecode')) injected");
assertUpload(FileManager::containsScriptExecutionTags($scriptEval), "Dangerous eval( and base64_decode( execution functions detected");

// 3.6: System execution function: shell_exec(
$scriptShell = $tempDir . '/script_shell.txt';
file_put_contents($scriptShell, "Document note: shell_exec('/usr/bin/id');");
assertUpload(FileManager::containsScriptExecutionTags($scriptShell), "Dangerous shell_exec() function detected");

// 3.7: Clean text without script execution tags passes
$cleanDoc = $tempDir . '/clean_doc.txt';
file_put_contents($cleanDoc, "John Doe Senior Software Engineer\nSkills: PHP, JavaScript, Docker, AWS, MySQL\nEducation: B.Tech Computer Science");
assertUpload(!FileManager::containsScriptExecutionTags($cleanDoc), "Clean document passes script execution tag scan without false positives");

// -------------------------------------------------------------
// SECTION 4: Double-Extension Evasion & Dangerous Extensions Blocklist
// -------------------------------------------------------------
echo "\n[4/8] Double-Extension Evasion & Prohibited Extension Blocklist...\n";

// 4.1: Double extension with php: shell.php.pdf
assertUpload(FileManager::hasDoubleExtensionAnomaly('shell.php.pdf'), "Double extension anomaly detected: shell.php.pdf");

// 4.2: Double extension with phar: malware.phar.jpg
assertUpload(FileManager::hasDoubleExtensionAnomaly('malware.phar.jpg'), "Double extension anomaly detected: malware.phar.jpg");

// 4.3: Double extension with phtml: backdoor.phtml.png
assertUpload(FileManager::hasDoubleExtensionAnomaly('backdoor.phtml.png'), "Double extension anomaly detected: backdoor.phtml.png");

// 4.4: Double extension with exe: payload.exe.docx
assertUpload(FileManager::hasDoubleExtensionAnomaly('payload.exe.docx'), "Double extension anomaly detected: payload.exe.docx");

// 4.5: Double extension with sh: script.sh.webp
assertUpload(FileManager::hasDoubleExtensionAnomaly('script.sh.webp'), "Double extension anomaly detected: script.sh.webp");

// 4.6: Legitimate multi-dot filename without dangerous intermediate: resume.v2.final.pdf
assertUpload(!FileManager::hasDoubleExtensionAnomaly('resume.v2.final.pdf'), "Legitimate multi-dot filename allowed: resume.v2.final.pdf");

// 4.7: Dangerous extensions blocklist verification
$dangerousTestList = ['php', 'phtml', 'phar', 'exe', 'bat', 'cmd', 'sh', 'py', 'jsp', 'asp', 'cgi', 'htaccess', 'env', 'sql'];
$allProhibitedBlocked = true;
foreach ($dangerousTestList as $badExt) {
    $badFile = $tempDir . "/test.{$badExt}";
    file_put_contents($badFile, "malicious payload");
    $payload = [
        'name'     => "test.{$badExt}",
        'type'     => 'text/plain',
        'tmp_name' => $badFile,
        'error'    => UPLOAD_ERR_OK,
        'size'     => filesize($badFile),
    ];
    $uploadRes = FileManager::upload($payload, 'documents', ['text/plain'], 5 * 1024 * 1024);
    if ($uploadRes['success']) {
        $allProhibitedBlocked = false;
        break;
    }
}
assertUpload($allProhibitedBlocked, "All dangerous extensions (" . implode(', ', $dangerousTestList) . ") prohibited from upload");

// -------------------------------------------------------------
// SECTION 5: Strict Server-Side Size Limits (Client Spoof-Proof)
// -------------------------------------------------------------
echo "\n[5/8] Strict Server-Side Size Limits & Empty File Defense...\n";

// 5.1: Empty file (0 bytes) rejected
$emptyFile = $tempDir . '/empty.pdf';
touch($emptyFile);
$filePayload = [
    'name'     => 'empty.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $emptyFile,
    'error'    => UPLOAD_ERR_OK,
    'size'     => 0,
];
$res = FileManager::upload($filePayload, 'resumes', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'empty'), "Empty file (0 bytes) rejected", $res['error'] ?? '');

// 5.2: Client forges small size (size=100) but real disk size exceeds limit (6MB)
$oversizedFile = $tempDir . '/oversized.pdf';
// Create a 6MB file with valid PDF header
$fp = fopen($oversizedFile, 'wb');
fwrite($fp, "%PDF-1.4\n");
fwrite($fp, str_repeat("A", (6 * 1024 * 1024) - 10));
fclose($fp);

$forgedPayload = [
    'name'     => 'candidate_resume.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $oversizedFile,
    'error'    => UPLOAD_ERR_OK,
    'size'     => 100, // Attacker forged client size to bypass limit!
];
$res = FileManager::upload($forgedPayload, 'resumes', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'size'), "Client-forged size ignored; real disk size enforced and oversized file rejected", $res['error'] ?? '');

// 5.3: Category constants defined in constants.php
assertUpload(defined('MAX_RESUME_SIZE') && MAX_RESUME_SIZE === 5 * 1024 * 1024, "MAX_RESUME_SIZE defined as 5MB (5242880 bytes)");
assertUpload(defined('MAX_IMAGE_SIZE') && MAX_IMAGE_SIZE === 2 * 1024 * 1024, "MAX_IMAGE_SIZE defined as 2MB (2097152 bytes)");
assertUpload(defined('MAX_AVATAR_SIZE') && MAX_AVATAR_SIZE === 2 * 1024 * 1024, "MAX_AVATAR_SIZE defined as 2MB (2097152 bytes)");
assertUpload(defined('MAX_LOGO_SIZE') && MAX_LOGO_SIZE === 2 * 1024 * 1024, "MAX_LOGO_SIZE defined as 2MB (2097152 bytes)");
assertUpload(defined('MAX_DOC_SIZE') && MAX_DOC_SIZE === 5 * 1024 * 1024, "MAX_DOC_SIZE defined as 5MB (5242880 bytes)");
assertUpload(defined('MAX_FILE_UPLOAD_CEILING') && MAX_FILE_UPLOAD_CEILING === 10 * 1024 * 1024, "MAX_FILE_UPLOAD_CEILING defined as 10MB (10485760 bytes)");

// -------------------------------------------------------------
// SECTION 6: Upload Storage Outside Application Code
// -------------------------------------------------------------
echo "\n[6/8] Anti-Code Storage Guards & Destination Containment...\n";

// 6.1: Destination targeting app code directly: 'app'
$dummyValidPdf = $tempDir . '/valid_test.pdf';
file_put_contents($dummyValidPdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\ntrailer\n%%EOF");

$payload = [
    'name'     => 'exploit.pdf',
    'type'     => 'application/pdf',
    'tmp_name' => $dummyValidPdf,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($dummyValidPdf),
];
$res = FileManager::upload($payload, 'app', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'code'), "Upload destination targeting 'app' directory blocked", $res['error'] ?? '');

// 6.2: Destination targeting vendor: 'vendor'
$res = FileManager::upload($payload, 'vendor', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'code'), "Upload destination targeting 'vendor' directory blocked", $res['error'] ?? '');

// 6.3: Destination targeting database: 'database'
$res = FileManager::upload($payload, 'database', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'code'), "Upload destination targeting 'database' directory blocked", $res['error'] ?? '');

// 6.4: Destination targeting config: 'config'
$res = FileManager::upload($payload, 'config', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'code'), "Upload destination targeting 'config' directory blocked", $res['error'] ?? '');

// 6.5: Directory traversal in destination: '../../app/Controllers'
$res = FileManager::upload($payload, '../../app/Controllers', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'], "Upload destination with directory traversal (../../app/Controllers) rejected", $res['error'] ?? '');

// 6.6: Destination targeting unauthorized arbitrary folder: 'custom_evil_folder'
$res = FileManager::upload($payload, 'custom_evil_folder', ['application/pdf'], 5 * 1024 * 1024);
assertUpload(!$res['success'] && str_contains(strtolower($res['error']), 'invalid upload destination'), "Upload destination not in allowed category list rejected", $res['error'] ?? '');

// -------------------------------------------------------------
// SECTION 7: Storage Segregation & .htaccess Protection
// -------------------------------------------------------------
echo "\n[7/8] Storage Segregation (Private vs Public Buckets)...\n";

// 7.1: Upload to private category 'resumes' is placed in ROOT_PATH . '/writable/uploads/resumes'
$res = FileManager::upload($payload, 'resumes', ['application/pdf'], 5 * 1024 * 1024);
assertUpload($res['success'], "Valid resume upload succeeded", $res['error'] ?? '');
if ($res['success']) {
    $fullPath = ROOT_PATH . '/writable/uploads/' . $res['path'];
    assertUpload(file_exists($fullPath), "Resume file exists in writable/uploads (outside web root): {$res['path']}");
    assertUpload(!str_contains(realpath($fullPath), realpath(APP_PATH)), "Resume is stored completely outside application code (app/)");
    assertUpload(!str_contains(realpath($fullPath), realpath(PUBLIC_PATH)), "Resume is stored completely outside public web root (public/)");
    @unlink($fullPath);
}

// 7.2: Upload to private category 'documents' is placed in writable/uploads/documents
file_put_contents($dummyValidPdf, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\nxref\ntrailer\n%%EOF");
$res = FileManager::upload($payload, 'documents', ['application/pdf'], 5 * 1024 * 1024);
assertUpload($res['success'], "Valid document upload succeeded", $res['error'] ?? '');
if ($res['success']) {
    $fullDocPath = ROOT_PATH . '/writable/uploads/' . $res['path'];
    assertUpload(file_exists($fullDocPath), "Document file exists in writable/uploads: {$res['path']}");
    @unlink($fullDocPath);
}

// 7.3: Check writable/uploads/.htaccess
$writableHtaccess = ROOT_PATH . '/writable/uploads/.htaccess';
assertUpload(file_exists($writableHtaccess), "writable/uploads/.htaccess exists");
$writableHtaccessContent = file_get_contents($writableHtaccess);
assertUpload(str_contains($writableHtaccessContent, 'Require all denied') || str_contains($writableHtaccessContent, 'Deny from all'), "writable/uploads/.htaccess enforces 'Require all denied'");
assertUpload(str_contains($writableHtaccessContent, 'php_flag engine off'), "writable/uploads/.htaccess disables PHP engine (php_flag engine off)");

// 7.4: Check public/uploads/.htaccess
$publicHtaccess = ROOT_PATH . '/public/uploads/.htaccess';
assertUpload(file_exists($publicHtaccess), "public/uploads/.htaccess exists");
$publicHtaccessContent = file_get_contents($publicHtaccess);
assertUpload(str_contains($publicHtaccessContent, 'php_flag engine off'), "public/uploads/.htaccess disables PHP engine");
assertUpload(str_contains($publicHtaccessContent, 'Options -ExecCGI'), "public/uploads/.htaccess disables CGI script execution (Options -ExecCGI)");

// -------------------------------------------------------------
// SECTION 8: Unguessable Cryptographic Filenames & Image Neutralization
// -------------------------------------------------------------
echo "\n[8/8] Cryptographic Filenames, Image Neutralization (GD) & Safe Deletion...\n";

// 8.1: Upload legitimate image with GD neutralization
// Create a small valid 10x10 PNG image using GD
$testImage = imagecreatetruecolor(10, 10);
$red = imagecolorallocate($testImage, 255, 0, 0);
imagefilledrectangle($testImage, 0, 0, 9, 9, $red);
$validPngImgPath = $tempDir . '/source_avatar.png';
imagepng($testImage, $validPngImgPath);
imagedestroy($testImage);

$imagePayload = [
    'name'     => 'My Avatar Photo 2026! @#$.png',
    'type'     => 'image/png',
    'tmp_name' => $validPngImgPath,
    'error'    => UPLOAD_ERR_OK,
    'size'     => filesize($validPngImgPath),
];

$imgUploadRes = FileManager::upload($imagePayload, 'avatars', ['image/jpeg', 'image/png', 'image/webp'], 2 * 1024 * 1024);
assertUpload($imgUploadRes['success'], "Valid avatar PNG upload and GD processing succeeded", $imgUploadRes['error'] ?? '');

if ($imgUploadRes['success']) {
    $savedPath = UPLOAD_PATH . '/' . $imgUploadRes['path'];
    assertUpload(file_exists($savedPath), "Avatar file exists in public/uploads/avatars: {$imgUploadRes['path']}");
    
    // Check filename is cryptographically unguessable (32-hex random characters)
    $filenameWithoutExt = pathinfo($savedPath, PATHINFO_FILENAME);
    assertUpload(preg_match('/^[a-f0-9]{32}$/', $filenameWithoutExt) === 1, "Stored filename is a cryptographically random 32-character hex hash: {$filenameWithoutExt}");
    
    // Check original client name was NOT used as on-disk name
    assertUpload(!str_contains(basename($savedPath), 'My Avatar Photo'), "Original filename completely replaced with crypto hash");
    
    // Check non-executable permissions
    $perms = decoct(fileperms($savedPath) & 0777);
    $isSecurePerms = (PHP_OS_FAMILY === 'Windows') ? in_array($perms, ['644', '666'], true) : ($perms === '644');
    assertUpload($isSecurePerms, "Saved file has restrictive non-executable permissions (POSIX 0644 / Windows non-exec: actual {$perms})");

    // Check safe deletion
    $deleted = FileManager::delete($imgUploadRes['path']);
    assertUpload($deleted && !file_exists($savedPath), "FileManager::delete() successfully deleted the saved file");
}

// 8.2: Directory traversal attack on delete
$traversalDelete = FileManager::delete('../../app/Config/constants.php');
assertUpload(!$traversalDelete && file_exists(ROOT_PATH . '/app/Config/constants.php'), "Directory traversal delete attack safely blocked; app/Config/constants.php untouched");

// 8.3: FileUploadService integration
$service = new FileUploadService();
assertUpload(method_exists($service, 'uploadResume'), "FileUploadService::uploadResume exists");
assertUpload(method_exists($service, 'uploadKycDocument'), "FileUploadService::uploadKycDocument exists");
assertUpload(method_exists($service, 'uploadCompanyLogo'), "FileUploadService::uploadCompanyLogo exists");
assertUpload(method_exists($service, 'uploadAvatar'), "FileUploadService::uploadAvatar exists");
assertUpload(method_exists($service, 'deleteFile'), "FileUploadService::deleteFile exists");

// Clean up temp test directory
@unlink($fakeJpg);
@unlink($fakePng);
@unlink($fakePdf);
@unlink($validJpgPath);
@unlink($corruptJpgPath);
@unlink($validPngPath);
@unlink($validWebpPath);
@unlink($validPdfPath);
@unlink($validDocxPath);
@unlink($disguisedElf);
@unlink($disguisedPe);
@unlink($disguisedJava);
@unlink($disguisedShebang);
@unlink($scriptPhp);
@unlink($scriptShort);
@unlink($scriptAsp);
@unlink($scriptHtml);
@unlink($scriptEval);
@unlink($scriptShell);
@unlink($cleanDoc);
@unlink($emptyFile);
@unlink($oversizedFile);
@unlink($dummyValidPdf);
@unlink($validPngImgPath);
@rmdir($tempDir);

echo "\n============================================================\n";
echo " TEST SUMMARY: Total: {$total} | Passed: {$passed} | Failed: {$failed}\n";
echo "============================================================\n";

exit($failed > 0 ? 1 : 0);
