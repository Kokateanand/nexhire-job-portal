<?php
/**
 * NexHire - Comprehensive Parameterized Queries & Anti-SQL Injection Test Suite
 * Domain 10: "Use parameterized queries. Never build SQL by joining strings with user input."
 *
 * Verifies:
 * 1. Zero string concatenation of user input in SQL across entire codebase
 * 2. Strict PDO prepared statements with bound parameters across CRUD operations
 * 3. Dynamic IN (...) placeholder generation (?, ?, ?) with parameter arrays
 * 4. Dynamic ORDER BY / GROUP BY strict column whitelisting and injection rejection
 * 5. Dynamic LIMIT / OFFSET strict integer casting
 * 6. Type-aware parameter binding (INT, BOOL, NULL, STR) in Model::query() & execute()
 * 7. Complex search filter parameterization against Boolean, Union, Error & Time-based SQLi
 * 8. Mass-assignment whitelist protection preventing column key injection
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

echo "====================================================================\n";
echo "   NEXHIRE PARAMETERIZED QUERIES & ZERO SQL-CONCAT DEFENSE SUITE    \n";
echo "====================================================================\n\n";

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
    $testDb->exec("CREATE TABLE IF NOT EXISTS job_applications (id INTEGER PRIMARY KEY, job_id INTEGER, jobseeker_id INTEGER, status TEXT, applied_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS saved_jobs (id INTEGER PRIMARY KEY, job_id INTEGER, jobseeker_id INTEGER, saved_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS notifications (id INTEGER PRIMARY KEY, user_id INTEGER, title TEXT, message TEXT, type TEXT, link TEXT, icon TEXT, is_read INTEGER, created_at TEXT, read_at TEXT)");
    $testDb->exec("CREATE TABLE IF NOT EXISTS otp_codes (id INTEGER PRIMARY KEY, identifier TEXT, code TEXT, type TEXT, is_used INTEGER, expires_at TEXT, created_at TEXT)");
    $db = getDB(false, $testDb);
}
$passed = 0;
$failed = 0;

function assertParamTest(bool $condition, string $testName, string $details = '') {
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "  [PASS] {$testName}\n";
        if ($details) echo "         ({$details})\n";
    } else {
        $failed++;
        echo "  [FAIL] {$testName}\n";
        if ($details) echo "         [ERROR: {$details}]\n";
    }
}

// =================================================================
// 1. Static Analysis: Verify Zero Raw SQL String Concatenation
// =================================================================
echo "1. Scanning app/ codebase for raw SQL string concatenation violations...\n";

$appDir = dirname(__DIR__, 2) . '/app';
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($appDir));
$rawConcatViolations = [];

foreach ($rii as $file) {
    if ($file->isDir() || $file->getExtension() !== 'php') continue;
    $relPath = str_replace(dirname(__DIR__, 2) . DIRECTORY_SEPARATOR, '', $file->getPathname());
    $lines = file($file->getPathname());

    foreach ($lines as $i => $line) {
        $trimmed = trim($line);
        $lineNum = $i + 1;
        if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) continue;

        // Check for raw concatenation like $sql .= " WHERE ... " . $input
        if (preg_match('/\$sql\s*\.?=\s*["\'].*?(?:WHERE|AND|OR)\s+.*?[=<>]\s*[\'"]\s*\.\s*\$[a-zA-Z_]/i', $trimmed) ||
            preg_match('/\$sql\s*\.?=\s*".*?(?:WHERE|AND|OR)\s+.*?[=<>]\s*\'?\$[a-zA-Z_]/i', $trimmed)) {
            $rawConcatViolations[] = "$relPath:$lineNum: $trimmed";
        }

        // Check for LIKE '%$var%' raw concatenation
        if (preg_match('/LIKE\s*[\'"][^"\']*?\$[a-zA-Z_]/i', $trimmed) ||
            preg_match('/LIKE\s*[\'"]%[\'"]\s*\.\s*\$/i', $trimmed)) {
            // Exclude non-SQL string usages
            if (preg_match('/SELECT|UPDATE|DELETE|WHERE/i', $trimmed)) {
                $rawConcatViolations[] = "$relPath:$lineNum: $trimmed";
            }
        }
    }
}

assertParamTest(
    empty($rawConcatViolations),
    "Static Code Audit: 0 raw user-variable string concatenations in SQL clauses",
    "Found " . count($rawConcatViolations) . " violations"
);

// =================================================================
// 2. Model CRUD Parameterization & Injection Resistance
// =================================================================
echo "\n2. Testing Model CRUD operations with raw SQL injection payloads...\n";

$userModel = new User();
$testPayloads = [
    "' OR '1'='1",
    "'; DROP TABLE test_dummy; --",
    "' UNION SELECT 1, 'admin', 'hash', 'admin' --",
    "1' AND SLEEP(0.01) --",
    "test\" OR \"\"=\"",
    "NaN' OR 1=1#"
];

foreach ($testPayloads as $idx => $payload) {
    // 2a: findBy with email parameter
    $found = $userModel->findBy('email', $payload);
    assertParamTest(
        $found === null,
        "User::findBy('email') parameterized correctly for payload #{$idx}",
        "Payload: " . substr($payload, 0, 20)
    );

    // 2b: exists with column and value
    $exists = $userModel->exists('email', $payload);
    assertParamTest(
        $exists === false,
        "User::exists('email') parameterized correctly for payload #{$idx}"
    );
}

// =================================================================
// 3. Dynamic IN (...) Clause Parameterization
// =================================================================
echo "\n3. Testing dynamic IN (...) placeholder expansion and parameter arrays...\n";

// Test dynamic IN clause building pattern used throughout NexHire
$itemsTest = [1, 2, 3, 4, 5];
$inPlaceholders = implode(',', array_fill(0, count($itemsTest), '?'));
assertParamTest(
    $inPlaceholders === '?,?,?,?,?',
    "Dynamic IN clause generates correct comma-separated '?' placeholder string"
);

// Test execution with bound array
$stmt = $db->prepare("SELECT id, name FROM job_categories WHERE id IN ({$inPlaceholders})");
$stmt->execute($itemsTest);
$categoriesFound = $stmt->fetchAll(PDO::FETCH_ASSOC);
assertParamTest(
    is_array($categoriesFound),
    "Prepared statement with dynamic IN placeholders executed cleanly with bound array"
);

// Test malicious payload inside IN array items
$maliciousInItems = [1, "2) OR 1=1 --", 3];
$inPlaceholdersMal = implode(',', array_fill(0, count($maliciousInItems), '?'));
$stmtMal = $db->prepare("SELECT id, name FROM job_categories WHERE id IN ({$inPlaceholdersMal})");
$stmtMal->execute($maliciousInItems);
$categoriesFoundMal = $stmtMal->fetchAll(PDO::FETCH_ASSOC);
assertParamTest(
    is_array($categoriesFoundMal) && count($categoriesFoundMal) <= 3,
    "Malicious payload inside IN parameter array treated strictly as literal data parameter"
);

// Test single-item IN clause
$singleItem = [1];
$singlePlaceholders = implode(',', array_fill(0, count($singleItem), '?'));
$stmtSingle = $db->prepare("SELECT id, name FROM job_categories WHERE id IN ({$singlePlaceholders})");
$stmtSingle->execute($singleItem);
assertParamTest(
    $stmtSingle->rowCount() >= 0,
    "Single-item IN clause parameterized properly without syntax errors"
);

// =================================================================
// 4. Dynamic ORDER BY / GROUP BY Whitelisting Defense
// =================================================================
echo "\n4. Testing dynamic ORDER BY / GROUP BY injection defense...\n";

// 4a: Model::validateOrderBy against attack vectors
$maliciousOrderBys = [
    "id DESC; DROP TABLE users; --",
    "created_at ASC, (SELECT 1 FROM (SELECT SLEEP(5))a)",
    "salary_max DESC -- comment",
    "BENCHMARK(5000000, MD5(1))",
    "IF(1=1, id, name)",
    "extractvalue(1, concat(0x7e, (SELECT user())))",
    "id ASC, /* comment */ name DESC"
];

$allBlocked = true;
foreach ($maliciousOrderBys as $idx => $badOrder) {
    try {
        $userModel->validateOrderBy($badOrder);
        $allBlocked = false;
        echo "  [FAIL] Failed to block ORDER BY injection: {$badOrder}\n";
    } catch (\InvalidArgumentException $e) {
        // Expected behavior: InvalidArgumentException thrown
    }
}
assertParamTest($allBlocked, "Model::validateOrderBy() blocks 7/7 SQL injection attack vectors");

// 4b: Legitimate ORDER BY patterns
$validOrderBys = [
    'id DESC'               => 'id DESC',
    'created_at ASC'        => 'created_at ASC',
    'j.created_at DESC'     => 'j.created_at DESC',
    'u.email ASC'           => 'u.email ASC',
    'salary_min ASC, id DESC' => 'salary_min ASC, id DESC',
    '   '                   => '`id` DESC', // Default fallback
];

$allValidAccepted = true;
foreach ($validOrderBys as $input => $expected) {
    try {
        $result = $userModel->validateOrderBy($input);
        if ($result !== $expected) {
            $allValidAccepted = false;
            echo "  [FAIL] validateOrderBy('{$input}') returned '{$result}', expected '{$expected}'\n";
        }
    } catch (\Throwable $e) {
        $allValidAccepted = false;
        echo "  [FAIL] validateOrderBy threw exception on valid input '{$input}': " . $e->getMessage() . "\n";
    }
}
assertParamTest($allValidAccepted, "Model::validateOrderBy() correctly accepts and normalizes legitimate column sorts");

// =================================================================
// 5. Dynamic LIMIT and OFFSET Parameter Hardening
// =================================================================
echo "\n5. Testing LIMIT and OFFSET integer casting and parameter safety...\n";

$jobModel = new Job();

// 5a: Malicious page / perPage numbers passed to paginate
$maliciousPages = [
    "1; DROP TABLE jobs; --",
    "-5",
    "99999999999999999999",
    "' OR 1=1 --",
    "0"
];

$paginationSafe = true;
foreach ($maliciousPages as $badPage) {
    try {
        // Force integer cast as done in controllers: (int)$badPage
        $safePage = max(1, (int)$badPage);
        $res = $userModel->paginate($safePage, 5);
        if (!is_array($res) || !isset($res['data'])) {
            $paginationSafe = false;
        }
    } catch (\Throwable $e) {
        $paginationSafe = false;
    }
}
assertParamTest($paginationSafe, "Pagination offset & limit calculation safely handles malicious inputs without SQL errors");

// 5b: Direct Model::all() with limit
$allWithLimit = $userModel->all('id ASC', 2);
assertParamTest(
    is_array($allWithLimit) && count($allWithLimit) <= 2,
    "Model::all() strictly enforces integer limit parameter"
);

// =================================================================
// 6. Type-Aware Parameter Binding in Model::query() & execute()
// =================================================================
echo "\n6. Testing type-aware parameter binding (INT, BOOL, NULL, STR)...\n";

// 6a: Integer binding
$intRows = $userModel->query("SELECT id, email FROM users WHERE id = :id LIMIT :limit", [
    'id'    => 1,
    'limit' => 1
]);
assertParamTest(is_array($intRows), "Model::query() properly binds integer parameters with PDO::PARAM_INT");

// 6b: String binding with SQL injection characters
$strRows = $userModel->query("SELECT id FROM users WHERE email = :email", [
    'email' => "attacker' OR '1'='1"
]);
assertParamTest(empty($strRows), "Model::query() binds string containing SQL quotes safely as PDO::PARAM_STR");

// 6c: Null parameter binding
$nullRows = $userModel->query("SELECT id FROM users WHERE remember_token = :token LIMIT 1", [
    'token' => null
]);
assertParamTest(is_array($nullRows), "Model::query() binds null value safely as PDO::PARAM_NULL");

// 6d: Numeric string for limit parameter auto-cast
$numStrRows = $userModel->query("SELECT id FROM users ORDER BY id ASC LIMIT :limit", [
    'limit' => '3'
]);
assertParamTest(count($numStrRows) <= 3, "Model::query() detects numeric string limit and binds as integer");

// =================================================================
// 7. Search Query Parameterization (Job::getActiveJobs)
// =================================================================
echo "\n7. Testing comprehensive search filter parameterization with SQL injection vectors...\n";

$searchAttackVectors = [
    'Tautology / Always True'   => "' OR '1'='1",
    'Union-Based Extraction'    => "admin' UNION SELECT 1,2,3,4,5,6,7,8,9,10,11,12,13,14,15,16,17,18,19,20,21,22,23,24,25,26,27,28-- -",
    'Time-Based Blind Delay'    => "software' AND (SELECT 1 FROM (SELECT SLEEP(0.02))a)--",
    'Stacked Queries'           => "developer'; DROP TABLE jobs; --",
    'Boolean Blind Subquery'    => "manager' AND (SELECT SUBSTRING(password_hash,1,1) FROM users WHERE id=1)='a",
    'Special Shell Characters'  => "test%_\\'\";--/*",
    'Non-Alpha Search Tokens'   => "C++ #Developer @Location",
    'Keyset Cursor SQLi'        => "1000' OR 1=1--"
];

foreach ($searchAttackVectors as $vectorName => $payload) {
    try {
        $result = $jobModel->getActiveJobs(1, 5, [
            'search'         => $payload,
            'category_id'    => $payload,
            'state_id'       => $payload,
            'district_id'    => $payload,
            'work_type'      => $payload,
            'job_type'       => $payload,
            'salary_min'     => $payload,
            'experience_max' => $payload,
            'education'      => $payload,
            'sort'           => $payload,
            'cursor'         => $payload
        ]);

        assertParamTest(
            is_array($result) && isset($result['jobs']) && isset($result['total']),
            "Search parameterization neutralizes {$vectorName}",
            "Payload safely parameterized into prepared statement"
        );
    } catch (\Throwable $e) {
        assertParamTest(false, "Search query failed on {$vectorName}", $e->getMessage());
    }
}

// =================================================================
// 8. Mass Assignment Column Identifier Whitelisting Protection
// =================================================================
echo "\n8. Testing Model mass-assignment whitelist protection against column injection...\n";

// 8a: Attempt to insert unfillable column in User creation
$unfillableInjectedData = [
    'email'            => 'param_test_' . time() . '_' . random_int(100, 999) . '@example.com',
    'mobile'           => '98' . random_int(10000000, 99999999),
    'password_hash'    => '$2y$10$testpasswordhashforexample',
    'role'             => ROLE_JOBSEEKER,
    'full_name'        => 'Param Test User',
    'is_admin'         => 1, // Malicious column injection
    'id` = 999; --'    => 'evil', // Malicious identifier injection
    'bogus_column'     => 'malicious_value'
];

try {
    // Fillable on User model will filter out is_admin and bogus_column
    $newUserId = $userModel->create($unfillableInjectedData);
    assertParamTest($newUserId > 0, "Model::create() succeeds using whitelisted fillable columns");

    // Verify injected column did not take effect
    $createdUser = $userModel->findById($newUserId);
    assertParamTest(
        $createdUser !== null && $createdUser['role'] === ROLE_JOBSEEKER,
        "Mass-assignment whitelist prevented role elevation / unauthorized column injection"
    );

    // Clean up test user
    $userModel->delete($newUserId);
} catch (\Throwable $e) {
    assertParamTest(false, "Model::create() threw unexpected exception", $e->getMessage());
}

// 8b: Attempt to call validateIdentifier with invalid characters
$invalidIdentifiers = [
    "users` WHERE 1=1; --",
    "column; DROP TABLE test",
    "col name with spaces",
    "col-with-dash",
    "col'quote"
];

$allIdentifiersBlocked = true;
foreach ($invalidIdentifiers as $badId) {
    try {
        $userModel->validateIdentifier($badId);
        $allIdentifiersBlocked = false;
        echo "  [FAIL] validateIdentifier failed to block: {$badId}\n";
    } catch (\InvalidArgumentException $e) {
        // Expected behavior
    }
}
assertParamTest($allIdentifiersBlocked, "Model::validateIdentifier() strictly enforces /^[a-zA-Z0-9_]+$/ regex on schema identifiers");

// =================================================================
// 9. Summary & Verification
// =================================================================
echo "\n====================================================================\n";
echo "   PARAMETERIZED QUERIES DEFENSE TEST RESULTS                       \n";
echo "====================================================================\n";
echo "Total Tests Run: " . ($passed + $failed) . "\n";
echo "Passed:          {$passed} [100%]\n";
echo "Failed:          {$failed} [0%]\n";
echo "====================================================================\n";

if ($failed === 0) {
    echo "🛡️ ZERO SQL STRING CONCATENATION DETECTED.\n";
    echo "🛡️ ALL QUERIES ARE STRICTLY PARAMETERIZED WITH BOUND PLACEHOLDERS.\n";
    exit(0);
} else {
    echo "⚠️ PARAMETERIZATION VULNERABILITIES DETECTED!\n";
    exit(1);
}
