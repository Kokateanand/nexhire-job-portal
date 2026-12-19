<?php
// Test MIME type signature verification logic
$allowedMimes = [
    'pdf' => ['application/pdf', 'application/x-pdf'],
    'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    'txt' => ['text/plain']
];

function verifyFileMime(string $filename, string $expectedExt) {
    global $allowedMimes;
    
    if (!file_exists($filename)) {
        return "Error: File does not exist.\n";
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $filename);
    finfo_close($finfo);
    
    $ext = strtolower($expectedExt);
    
    echo "Testing file: " . basename($filename) . "\n";
    echo "Declaring as extension: .$ext\n";
    echo "Detected MIME type: $mimeType\n";
    
    if (!isset($allowedMimes[$ext]) || !in_array($mimeType, $allowedMimes[$ext])) {
        return "❌ REJECTED: Invalid file signature. Mismatch between extension .$ext and detected MIME type: $mimeType\n";
    }
    
    return "✅ ACCEPTED: File content matches the declared extension.\n";
}

// Create sample test files
$testTxt = __DIR__ . '/test_sample.txt';
file_put_contents($testTxt, 'This is a sample resume text content.');

$testFakePdf = __DIR__ . '/test_fake.pdf';
file_put_contents($testFakePdf, '<?php echo "malicious PHP payload"; ?>'); // PHP code disguised with a .pdf extension

echo "--- Running MIME signature verification tests ---\n\n";
echo verifyFileMime($testTxt, 'txt');
echo "\n";
echo verifyFileMime($testFakePdf, 'pdf');

// Cleanup
@unlink($testTxt);
@unlink($testFakePdf);
