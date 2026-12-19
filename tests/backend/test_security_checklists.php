<?php
/**
 * NexHire - Verification Test Script for Security Hardening Checklist
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Core/Lang.php';
require_once dirname(__DIR__, 2) . '/app/Core/RateLimiter.php';
require_once dirname(__DIR__, 2) . '/app/Core/Validator.php';
require_once dirname(__DIR__, 2) . '/app/Core/Router.php';
require_once dirname(__DIR__, 2) . '/app/Core/Mailer.php';

echo "=== NexHire Security Hardening Test Suite ===\n\n";

$db = getDB();

// -------------------------------------------------------------
// Test 1: Email Header Injection Sanitization
// -------------------------------------------------------------
echo "1. Testing Email Header Injection Prevention...\n";
$maliciousEmail = "test@example.com\nBcc: victim@example.com";
$maliciousName = "John\rDoe";
$maliciousSubject = "Urgent!\nInvoice Attachment";
$body = "Plain text body";

// Queue email using the static method which calls sendSmtp / sendViaSmtp sanitizers indirectly
$queueId = Mailer::queue($maliciousEmail, $maliciousName, $maliciousSubject, $body);

if ($queueId > 0) {
    $stmt = $db->prepare("SELECT * FROM email_queue WHERE id = ?");
    $stmt->execute([$queueId]);
    $row = $stmt->fetch();
    
    if ($row) {
        $toEmailClean = $row['to_email'];
        $toNameClean = $row['to_name'];
        $subjectClean = $row['subject'];
        
        $hasNewlines = str_contains($toEmailClean, "\n") || str_contains($toEmailClean, "\r") ||
                       str_contains($toNameClean, "\n") || str_contains($toNameClean, "\r") ||
                       str_contains($subjectClean, "\n") || str_contains($subjectClean, "\r");
                       
        if (!$hasNewlines) {
            echo "  ✅ PASS: Newlines and carriage returns stripped successfully from database email queue.\n";
            echo "    Sanitized to_email: '$toEmailClean'\n";
            echo "    Sanitized to_name: '$toNameClean'\n";
            echo "    Sanitized subject: '$subjectClean'\n";
        } else {
            echo "  ❌ FAIL: Newline character detected in email records!\n";
            exit(1);
        }
    } else {
        echo "  ❌ FAIL: Email was not queued correctly.\n";
        exit(1);
    }
    // Clean up test entry
    $db->prepare("DELETE FROM email_queue WHERE id = ?")->execute([$queueId]);
} else {
    echo "  ❌ FAIL: Failed to queue test email.\n";
    exit(1);
}

// -------------------------------------------------------------
// Test 2: File Upload Extension Validation Allowlist & Blocklist
// -------------------------------------------------------------
echo "\n2. Testing Secure File Upload Extensions...\n";

// Case 2a: Blocked double extension (e.g. test.pdf.php)
$fileDoubleExt = [
    'name' => 'malicious_cv.pdf.php',
    'tmp_name' => __FILE__,
    'size' => 1024,
    'error' => UPLOAD_ERR_OK
];
$res2a = uploadFile($fileDoubleExt, 'resumes', ALLOWED_RESUME_TYPES, MAX_RESUME_SIZE);
if (!$res2a['success'] && (str_contains($res2a['error'], 'prohibited') || str_contains($res2a['error'], 'not allowed'))) {
    echo "  ✅ PASS: Double extension execution script rejected: '{$res2a['error']}'\n";
} else {
    echo "  ❌ FAIL: Double extension script was not rejected properly!\n";
    print_r($res2a);
    exit(1);
}

// Case 2b: Blocked binary extension (e.g. test.exe)
$fileExe = [
    'name' => 'payload.exe',
    'tmp_name' => __FILE__,
    'size' => 1024,
    'error' => UPLOAD_ERR_OK
];
$res2b = uploadFile($fileExe, 'resumes', ALLOWED_RESUME_TYPES, MAX_RESUME_SIZE);
if (!$res2b['success'] && (str_contains($res2b['error'], 'prohibited') || str_contains($res2b['error'], 'not allowed'))) {
    echo "  ✅ PASS: Executable binary file rejected: '{$res2b['error']}'\n";
} else {
    echo "  ❌ FAIL: Executable binary file was not rejected properly!\n";
    print_r($res2b);
    exit(1);
}

// Case 2c: Non-allowlisted extension for category (e.g. txt in resumes)
$fileTxtResume = [
    'name' => 'notes.txt',
    'tmp_name' => __FILE__,
    'size' => 1024,
    'error' => UPLOAD_ERR_OK
];
$res2c = uploadFile($fileTxtResume, 'resumes', ALLOWED_RESUME_TYPES, MAX_RESUME_SIZE);
if (!$res2c['success'] && str_contains($res2c['error'], 'not allowed')) {
    echo "  ✅ PASS: Unallowed category extension (.txt in resumes destination) rejected: '{$res2c['error']}'\n";
} else {
    echo "  ❌ FAIL: Allowed category extension filter did not reject unlisted extension!\n";
    print_r($res2c);
    exit(1);
}

// -------------------------------------------------------------
// Test 3: Rate Limiting Functionality
// -------------------------------------------------------------
echo "\n3. Testing Rate Limiting Middleware...\n";
$rateLimitKey = 'test_security_harness_' . uniqid();
$maxRequests = 5;
$window = 10; // short window for testing

// Clear rate limits for clean run
$cacheKey = "rl_" . md5($rateLimitKey . "_127.0.0.1");
$storageFile = dirname(__DIR__, 1) . '/writable/rate_limits/' . $cacheKey . '.json';
if (file_exists($storageFile)) {
    @unlink($storageFile);
}
if (function_exists('apcu_delete')) {
    apcu_delete($cacheKey);
}

$allPassed = true;
for ($i = 1; $i <= 7; $i++) {
    $res = RateLimiter::check($rateLimitKey, $maxRequests, $window);
    if ($i <= $maxRequests) {
        if (!$res) {
            echo "  ❌ FAIL: Request $i of $maxRequests was blocked prematurely!\n";
            $allPassed = false;
            break;
        }
    } else {
        if ($res) {
            echo "  ❌ FAIL: Request $i exceeded limit of $maxRequests but was allowed!\n";
            $allPassed = false;
            break;
        }
    }
}
if ($allPassed) {
    echo "  ✅ PASS: Rate limiter correctly restricts requests beyond limit ($maxRequests allowed, subsequent blocked).\n";
} else {
    exit(1);
}

// Clean up files
if (file_exists($storageFile)) {
    @unlink($storageFile);
}

// -------------------------------------------------------------
// Test 4: API Versioning Routes Definition
// -------------------------------------------------------------
echo "\n4. Testing API Versioning Route Registrations...\n";
$router = new Router();
require dirname(__DIR__, 2) . '/app/Config/routes.php';

$ref = new ReflectionClass($router);
$prop = $ref->getProperty('routes');
$prop->setAccessible(true);
$routes = $prop->getValue($router);

$requiredEndpoints = [
    'POST' => [
        '/api/v1/seeker/ai-tools/generate-cover-letter',
        '/api/v1/seeker/ai-tools/generate-interview-prep',
        '/api/v1/seeker/ai-tools/tailor-resume',
        '/api/v1/seeker/ai-tools/tailor-for-job',
        '/api/v1/seeker/ai-tools/import-url',
        '/api/v1/tools/resume-checker/analyze',
        '/api/v1/tools/linkedin-optimizer/analyze',
        '/api/v1/tools/mock-interview/start',
        '/api/v1/recruiter/applicants/status',
        '/api/v1/recruiter/applicants/save-notes'
    ],
    'GET' => [
        '/api/v1/seeker/resumes/list',
        '/api/v1/seeker/resumes/get/{id}',
        '/api/v1/seeker/resumes/fetch-profile',
        '/api/v1/recruiter/applicants/details/{id}'
    ]
];

$missingRoutes = [];

foreach ($requiredEndpoints as $method => $paths) {
    if (!isset($routes[$method])) {
        echo "  ❌ FAIL: No routes registered for method $method!\n";
        exit(1);
    }
    
    $registeredPaths = array_column($routes[$method], 'path');
    
    foreach ($paths as $path) {
        if (!in_array($path, $registeredPaths)) {
            $missingRoutes[] = "$method $path";
        }
    }
}

if (empty($missingRoutes)) {
    echo "  ✅ PASS: All required v1 API endpoints are successfully registered in the Router configuration.\n";
} else {
    echo "  ❌ FAIL: The following versioned routes are missing in routes.php:\n";
    foreach ($missingRoutes as $missing) {
        echo "    - $missing\n";
    }
    exit(1);
}

echo "\n🎉 All security hardening tests completed successfully!\n";
exit(0);
