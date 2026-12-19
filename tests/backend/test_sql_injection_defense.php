<?php
/**
 * NexHire - Comprehensive SQL Injection Penetration & Defense Test Suite
 */
define('APP_DEBUG', true);
require_once dirname(__DIR__, 2) . '/app/Config/database.php';
require_once dirname(__DIR__, 2) . '/app/Config/constants.php';
require_once dirname(__DIR__, 2) . '/app/Core/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Core/Session.php';
require_once dirname(__DIR__, 2) . '/app/Core/Controller.php';
require_once dirname(__DIR__, 2) . '/app/Core/Model.php';
require_once dirname(__DIR__, 2) . '/app/Models/User.php';
require_once dirname(__DIR__, 2) . '/app/Models/Job.php';
require_once dirname(__DIR__, 2) . '/app/Models/Company.php';
require_once dirname(__DIR__, 2) . '/app/Models/OTP.php';
require_once dirname(__DIR__, 2) . '/app/Models/Profile.php';
require_once dirname(__DIR__, 2) . '/app/Models/Application.php';

echo "=== NexHire SQL Injection Vulnerability & Defense Test Suite ===\n\n";

try {
    $db = getDB();
} catch (\Throwable $e) {
    $testDb = new PDO('sqlite::memory:');
    $testDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $testDb->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $testDb->sqliteCreateFunction('CURDATE', fn() => date('Y-m-d'));
    $testDb->sqliteCreateFunction('NOW', fn() => date('Y-m-d H:i:s'));
    $testDb->sqliteCreateFunction('MATCH', fn() => 1);
    $testDb->sqliteCreateFunction('AGAINST', fn() => 1);
    $testDb->sqliteCreateFunction('LEFT', fn($str, $len) => substr((string)$str, 0, (int)$len));
    $testDb->exec("CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, email TEXT, password TEXT, password_hash TEXT, mobile TEXT, role TEXT, full_name TEXT, status TEXT, remember_token TEXT, created_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS jobs (id INTEGER PRIMARY KEY, title TEXT, slug TEXT, recruiter_id INTEGER, company_id INTEGER, category_id INTEGER, salary_min REAL, salary_max REAL, experience_min INTEGER, experience_max INTEGER, qualification TEXT, requirements TEXT, skills_required TEXT, work_type TEXT, job_type TEXT, is_featured INTEGER, is_urgent INTEGER, is_walk_in INTEGER, status TEXT, deadline TEXT, description TEXT, location_text TEXT, state_id INTEGER, district_id INTEGER, taluka_id INTEGER, village_id INTEGER, created_at TEXT, updated_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS companies (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, logo_path TEXT, is_verified INTEGER, is_active INTEGER, company_document_status TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS job_categories (id INTEGER PRIMARY KEY, name TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS states (id INTEGER PRIMARY KEY, name TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS districts (id INTEGER PRIMARY KEY, name TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS talukas (id INTEGER PRIMARY KEY, name TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS villages (id INTEGER PRIMARY KEY, name TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS otp_codes (id INTEGER PRIMARY KEY, identifier TEXT, code TEXT, type TEXT, is_used INTEGER, expires_at TEXT, created_at TEXT)");
    $db = getDB(false, $testDb);
}
$passed = 0;
$failed = 0;

function assertTest(bool $condition, string $testName, string $details = '') {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  ✅ PASS: {$testName}\n";
        if ($details) echo "         ({$details})\n";
    } else {
        $failed++;
        echo "  ❌ FAIL: {$testName}\n";
        if ($details) echo "         [Error: {$details}]\n";
    }
}

// -------------------------------------------------------------
// Test 1: Model Identifier Injection Protection
// -------------------------------------------------------------
echo "1. Testing Model Table & Column Identifier Validation against SQLi...\n";

$userModel = new User();

// 1a: Attempt malicious column injection in findBy
$caught1a = false;
try {
    $userModel->findBy("email` = 'a' OR 1=1; --", "attacker");
} catch (\InvalidArgumentException $e) {
    $caught1a = true;
}
assertTest($caught1a, "Model::findBy() rejects malicious column identifier payload");

// 1b: Attempt stacked query identifier
$caught1b = false;
try {
    $userModel->findBy("id; DROP TABLE users; --", "1");
} catch (\InvalidArgumentException $e) {
    $caught1b = true;
}
assertTest($caught1b, "Model::findBy() rejects stacked query injection in column name");

// -------------------------------------------------------------
// Test 2: ORDER BY Clause Injection Protection
// -------------------------------------------------------------
echo "\n2. Testing ORDER BY Clause Injection Defense...\n";

// 2a: Subquery time-delay injection payload in ORDER BY
$caught2a = false;
try {
    $userModel->all("id ASC, (SELECT 1 FROM (SELECT SLEEP(5))a)");
} catch (\InvalidArgumentException $e) {
    $caught2a = true;
}
assertTest($caught2a, "Model::validateOrderBy() blocks nested subquery injection");

// 2b: Stacked query in ORDER BY
$caught2b = false;
try {
    $userModel->all("id DESC; DELETE FROM users;");
} catch (\InvalidArgumentException $e) {
    $caught2b = true;
}
assertTest($caught2b, "Model::validateOrderBy() blocks stacked command in ORDER BY");

// 2c: Legitimate ORDER BY strings should work smoothly
$validOrderByWorked = false;
try {
    $sanitized = $userModel->validateOrderBy("created_at DESC");
    $validOrderByWorked = ($sanitized === "created_at DESC");
} catch (\Throwable $e) {
    $validOrderByWorked = false;
}
assertTest($validOrderByWorked, "Model::validateOrderBy() permits legitimate 'created_at DESC'");

// -------------------------------------------------------------
// Test 3: Search Filter SQL Injection Hardening (Job Search)
// -------------------------------------------------------------
echo "\n3. Testing Job Search Filtering with Malicious SQL Injection Payloads...\n";

$jobModel = new Job();

$sqlInjectionPayloads = [
    "' OR '1'='1",
    "1' UNION SELECT 1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28--",
    "admin'--",
    "'; DROP TABLE jobs; --",
    "1' AND SLEEP(2)--",
    "NaN' OR 1=1#"
];

foreach ($sqlInjectionPayloads as $idx => $payload) {
    try {
        $result = $jobModel->getActiveJobs(1, 5, [
            'search'    => $payload,
            'sort'      => $payload, // Should safely fallback to default via match()
            'category_id'=> $payload,
            'job_type'  => $payload,
            'work_type' => $payload,
            'salary_min'=> $payload,
            'last_id'   => $payload
        ]);
        
        // Search should execute safely with prepared statements without crashing and without SQL error
        assertTest(is_array($result) && isset($result['jobs']), "Job::getActiveJobs() neutralizes payload #{$idx}: " . substr($payload, 0, 25));
    } catch (\Throwable $e) {
        assertTest(false, "Job::getActiveJobs() crashed on payload #{$idx}", $e->getMessage());
    }
}

// -------------------------------------------------------------
// Test 4: OTP Verification & Generation Injection Defense
// -------------------------------------------------------------
echo "\n4. Testing OTP Model Parameterization & SQLi Defense...\n";

$otpModel = new OTP();

// 4a: Malicious identifier in OTP lookup
$maliciousIdentifier = "victim@example.com' OR '1'='1";
$maliciousType = "registration' UNION SELECT 1,2,3,4,5,6,7--";

try {
    $verifyRes = $otpModel->verifyOTP($maliciousIdentifier, '123456', $maliciousType);
    assertTest($verifyRes === false, "OTP::verifyOTP() safely handles malicious identifier and type injection");
} catch (\Throwable $e) {
    assertTest(false, "OTP::verifyOTP() failed with exception", $e->getMessage());
}

// 4b: Malicious identifier in canResend
try {
    $resendRes = $otpModel->canResend($maliciousIdentifier, $maliciousType);
    assertTest(is_bool($resendRes), "OTP::canResend() safely handles malicious inputs without SQL syntax error");
} catch (\Throwable $e) {
    assertTest(false, "OTP::canResend() threw SQL error on injection", $e->getMessage());
}

// -------------------------------------------------------------
// Test 5: Authentication & User Lookup Injection Defense
// -------------------------------------------------------------
echo "\n5. Testing Auth User Lookup with SQL Injection Authentication Bypass...\n";

$authPayloads = [
    "' OR '1'='1",
    "admin' --",
    "' OR ''='",
    "\" OR \"\"=\""
];

foreach ($authPayloads as $idx => $p) {
    $user = $userModel->findBy('email', $p);
    // User should simply not be found or return matching literal email, never leak unauthorized user
    assertTest($user === null, "User::findBy('email') prevents auth bypass with payload: " . $p);
}

// -------------------------------------------------------------
// Test 6: Database Health & Integrity Verification
// -------------------------------------------------------------
echo "\n6. Verifying Database Tables Integrity After Attack Simulations...\n";

$isSqlite = ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
$tablesCheck = $isSqlite ? $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='users'")->fetch() : $db->query("SHOW TABLES LIKE 'users'")->fetch();
assertTest(!empty($tablesCheck), "users table exists and remained intact");

$jobsCheck = $isSqlite ? $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='jobs'")->fetch() : $db->query("SHOW TABLES LIKE 'jobs'")->fetch();
assertTest(!empty($jobsCheck), "jobs table exists and remained intact");

$otpCheck = $isSqlite ? $db->query("SELECT name FROM sqlite_master WHERE type='table' AND name='otp_codes'")->fetch() : $db->query("SHOW TABLES LIKE 'otp_codes'")->fetch();
assertTest(!empty($otpCheck), "otp_codes table exists and remained intact");

echo "\n-------------------------------------------------------------\n";
echo "SQL Injection Test Results: {$passed} passed, {$failed} failed.\n";
if ($failed === 0) {
    echo "🛡️ ALL SQL INJECTION DEFENSES PASSED WITH ZERO VULNERABILITIES!\n";
    exit(0);
} else {
    echo "⚠️ SQL INJECTION VULNERABILITIES DETECTED!\n";
    exit(1);
}
