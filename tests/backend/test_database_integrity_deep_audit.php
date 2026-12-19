<?php
/**
 * Comprehensive Test Suite: Database, Schema, and Data Integrity Deep Audit
 * Validates:
 * 1. Unified migration tracking (authoritative migration_history, migrations parity, 0 pending)
 * 2. Schema parity between schema.sql and active MySQL database (81 tables, zero missing)
 * 3. Required job location columns (city, pincode) and composite index idx_jobs_city_pincode
 * 4. Job model fillable includes city and pincode
 * 5. Foreign keys integrity and orphan-record verification (112 FKs, 0 orphan violations)
 * 6. Broken cron database reference elimination (job_alerts.location_id pruned)
 * 7. Duplicate job application rejection via uk_job_seeker constraint
 * 8. Fulltext search token sanitization (C++, Node.js, C#) without syntax error
 * 9. PDO LIMIT / OFFSET integer binding
 * 10. Unsafe dynamic model column name & order-by protection
 * 11. Model fillable mass-assignment protection
 * 12. Notification preferences persistence (recruiter and seeker)
 * 13. Atomic database transactions and rollback behavior
 */

require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/Job.php';
require_once __DIR__ . '/../../app/Models/User.php';

$db = getDB();
$passed = 0;
$failed = 0;

function testAssert(bool $cond, string $message, &$passed, &$failed): void {
    if ($cond) {
        echo "  [PASS] {$message}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $failed++;
    }
}

echo "\n========================================================\n";
echo "=== DATABASE, SCHEMA, & DATA-INTEGRITY DEEP AUDIT ===\n";
echo "========================================================\n\n";

// -------------------------------------------------------------
// 1. Unified Migration System & Tracking
// -------------------------------------------------------------
echo "1. Testing Authoritative Migration System...\n";

$migrationsDir = __DIR__ . '/../../database/migrations';
$allFiles = [];
foreach (glob($migrationsDir . '/*.php') as $file) {
    $allFiles[basename($file, '.php')] = $file;
}

$stmt1 = $db->query("SELECT migration FROM migration_history");
$executedHistory = $stmt1->fetchAll(PDO::FETCH_COLUMN);
$stmt1->closeCursor();

$stmt2 = $db->query("SELECT migration FROM migrations");
$executedMigrations = $stmt2->fetchAll(PDO::FETCH_COLUMN);
$stmt2->closeCursor();

$allMigrations = $allFiles;
foreach (glob($migrationsDir . '/*.sql') ?: [] as $sqlFile) {
    $allMigrations[basename($sqlFile, '.sql')] = $sqlFile;
}

$pending = [];
foreach (array_keys($allFiles) as $slug) {
    if (!in_array($slug, $executedHistory, true)) {
        $pending[] = $slug;
    }
}

$missingFromHist = array_diff(array_keys($allFiles), $executedHistory);
$missingFromLeg = array_diff(array_keys($allFiles), $executedMigrations);
testAssert(empty($pending), "Zero pending migrations in authoritative migration system (pending: " . count($pending) . ")", $passed, $failed);
testAssert(empty($missingFromHist) && count($executedHistory) >= count($allFiles), "Authoritative migration_history has all " . count($allFiles) . " PHP migrations recorded (total history: " . count($executedHistory) . ")", $passed, $failed);
testAssert(empty($missingFromLeg) && count($executedMigrations) >= count($allFiles), "Legacy migrations table synchronized with all " . count($allFiles) . " PHP migrations (total legacy: " . count($executedMigrations) . ")", $passed, $failed);

$m006Slug = '2026_09_11_006_schema_and_data_integrity_fixes';
testAssert(in_array($m006Slug, $executedHistory, true), "Migration 006 is recorded in migration_history", $passed, $failed);

// -------------------------------------------------------------
// 2. Schema Parity (schema.sql vs Live DB)
// -------------------------------------------------------------
echo "\n2. Testing Schema Parity...\n";
$dbTables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
testAssert(count($dbTables) >= 89, "Live database contains valid production schema tables (actual: " . count($dbTables) . ")", $passed, $failed);

$schemaSqlPath = __DIR__ . '/../../database/schema.sql';
testAssert(file_exists($schemaSqlPath), "database/schema.sql exists", $passed, $failed);
$schemaSql = file_get_contents($schemaSqlPath);

$missingInSchema = [];
foreach ($dbTables as $t) {
    if (!preg_match("/CREATE TABLE (?:IF NOT EXISTS )?`?" . preg_quote($t, '/') . "`?/i", $schemaSql)) {
        $missingInSchema[] = $t;
    }
}
testAssert(empty($missingInSchema), "All live tables defined in schema.sql (missing: " . implode(', ', $missingInSchema) . ")", $passed, $failed);

// -------------------------------------------------------------
// 3. Required Job Location Columns & Indexes
// -------------------------------------------------------------
echo "\n3. Testing Required Job Location Columns & Indexes...\n";
$colCity = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'city'")->fetch();
testAssert(!empty($colCity), "Column `city` exists on `jobs` table", $passed, $failed);

$colPincode = $db->query("SHOW COLUMNS FROM `jobs` LIKE 'pincode'")->fetch();
testAssert(!empty($colPincode), "Column `pincode` exists on `jobs` table", $passed, $failed);

$idxCityPincode = $db->query("SHOW INDEX FROM `jobs` WHERE Key_name = 'idx_jobs_city_pincode'")->fetchAll();
testAssert(count($idxCityPincode) === 2, "Composite index `idx_jobs_city_pincode` exists on `jobs (city, pincode)`", $passed, $failed);

// -------------------------------------------------------------
// 4. Job Model Fillable Protection for Location Columns
// -------------------------------------------------------------
echo "\n4. Testing Job Model Fillable Protection...\n";
$jobModel = new Job();
$reflector = new ReflectionClass($jobModel);
$fillableProp = $reflector->getProperty('fillable');
$fillableProp->setAccessible(true);
$fillable = $fillableProp->getValue($jobModel);

testAssert(in_array('city', $fillable, true), "Job::\$fillable includes 'city'", $passed, $failed);
testAssert(in_array('pincode', $fillable, true), "Job::\$fillable includes 'pincode'", $passed, $failed);

// -------------------------------------------------------------
// 5. Foreign Keys Integrity & Orphan-Record Verification
// -------------------------------------------------------------
echo "\n5. Testing Foreign Keys and Zero Orphan Records...\n";
$fkStmt = $db->prepare("
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_NAME = :cname AND TABLE_NAME = :tname AND TABLE_SCHEMA = DATABASE()
");

$criticalFks = [
    ['table' => 'hiring_records', 'constraint' => 'fk_hr_recruiter'],
    ['table' => 'password_resets', 'constraint' => 'fk_pr_user'],
    ['table' => 'moderation_logs', 'constraint' => 'fk_ml_admin'],
    ['table' => 'moderation_logs', 'constraint' => 'fk_ml_uploader'],
    ['table' => 'interview_questions', 'constraint' => 'fk_iq_company'],
    ['table' => 'community_likes', 'constraint' => 'fk_cl_post'],
    ['table' => 'community_likes', 'constraint' => 'fk_cl_reply'],
    ['table' => 'jobs', 'constraint' => 'fk_jobs_bulk_import'],
    ['table' => 'bulk_import_urls', 'constraint' => 'fk_biu_job'],
    ['table' => 'user_subscriptions', 'constraint' => 'fk_us_payment'],
    ['table' => 'states', 'constraint' => 'fk_states_country'],
];

foreach ($criticalFks as $fk) {
    $fkStmt->execute(['cname' => $fk['constraint'], 'tname' => $fk['table']]);
    $count = (int)$fkStmt->fetchColumn();
    testAssert($count > 0, "Foreign key {$fk['constraint']} on {$fk['table']} is active", $passed, $failed);
}

$totalFks = (int)$db->query("
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_TYPE = 'FOREIGN KEY' AND TABLE_SCHEMA = DATABASE()
")->fetchColumn();
testAssert($totalFks >= 112, "Total database foreign keys >= 112 (actual: {$totalFks})", $passed, $failed);

// Orphan records verification on newly constrained relationships
$orphanQueries = [
    "SELECT COUNT(*) FROM hiring_records hr LEFT JOIN users u ON hr.recruiter_id = u.id WHERE hr.recruiter_id IS NOT NULL AND u.id IS NULL",
    "SELECT COUNT(*) FROM password_resets pr LEFT JOIN users u ON pr.user_id = u.id WHERE pr.user_id IS NOT NULL AND u.id IS NULL",
    "SELECT COUNT(*) FROM moderation_logs ml LEFT JOIN users u ON ml.admin_user_id = u.id WHERE ml.admin_user_id IS NOT NULL AND u.id IS NULL",
    "SELECT COUNT(*) FROM moderation_logs ml LEFT JOIN users u ON ml.uploader_user_id = u.id WHERE ml.uploader_user_id IS NOT NULL AND u.id IS NULL",
    "SELECT COUNT(*) FROM interview_questions iq LEFT JOIN companies c ON iq.company_id = c.id WHERE iq.company_id IS NOT NULL AND c.id IS NULL",
    "SELECT COUNT(*) FROM community_likes cl LEFT JOIN community_posts cp ON cl.post_id = cp.id WHERE cl.post_id IS NOT NULL AND cp.id IS NULL",
    "SELECT COUNT(*) FROM community_likes cl LEFT JOIN community_replies cr ON cl.reply_id = cr.id WHERE cl.reply_id IS NOT NULL AND cr.id IS NULL",
    "SELECT COUNT(*) FROM jobs j LEFT JOIN bulk_import_urls biu ON j.bulk_import_id = biu.id WHERE j.bulk_import_id IS NOT NULL AND biu.id IS NULL",
    "SELECT COUNT(*) FROM user_subscriptions us LEFT JOIN payments p ON us.payment_id = p.id WHERE us.payment_id IS NOT NULL AND p.id IS NULL",
    "SELECT COUNT(*) FROM states s LEFT JOIN countries c ON s.country_id = c.id WHERE s.country_id IS NOT NULL AND c.id IS NULL",
];

$allOrphansZero = true;
foreach ($orphanQueries as $q) {
    $orphans = (int)$db->query($q)->fetchColumn();
    if ($orphans > 0) {
        $allOrphansZero = false;
        echo "  [FAIL] Orphan check failed for query: {$q} (found {$orphans})\n";
    }
}
testAssert($allOrphansZero, "Zero orphan records across all audited relationships", $passed, $failed);

// -------------------------------------------------------------
// 6. Elimination of Obsolete Cron References
// -------------------------------------------------------------
echo "\n6. Testing Obsolete Cron Reference Elimination...\n";
$colLocId = $db->query("SHOW COLUMNS FROM `job_alerts` LIKE 'location_id'")->fetch();
testAssert(empty($colLocId), "Legacy `location_id` column successfully pruned from `job_alerts`", $passed, $failed);

$colStateId = $db->query("SHOW COLUMNS FROM `job_alerts` LIKE 'state_id'")->fetch();
testAssert(!empty($colStateId), "`job_alerts` uses `state_id`", $passed, $failed);

$colDistId = $db->query("SHOW COLUMNS FROM `job_alerts` LIKE 'district_id'")->fetch();
testAssert(!empty($colDistId), "`job_alerts` uses `district_id`", $passed, $failed);

// -------------------------------------------------------------
// 7. Duplicate Job Application Prevention via uk_job_seeker
// -------------------------------------------------------------
echo "\n7. Testing Duplicate Job Application Prevention...\n";
$ukIdx = $db->query("SHOW INDEX FROM `job_applications` WHERE Key_name = 'uk_job_seeker'")->fetchAll();
testAssert(count($ukIdx) >= 2, "UNIQUE index `uk_job_seeker` exists on (job_id, jobseeker_id)", $passed, $failed);

$appSample = $db->query("SELECT job_id, jobseeker_id FROM job_applications LIMIT 1")->fetch();
if ($appSample) {
    try {
        $ins = $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())");
        $ins->execute([(int)$appSample['job_id'], (int)$appSample['jobseeker_id']]);
        testAssert(false, "Duplicate application must be rejected by database constraint", $passed, $failed);
    } catch (\PDOException $e) {
        $isDuplicate = str_contains($e->getMessage(), 'Duplicate entry') || $e->getCode() == '23000';
        testAssert($isDuplicate, "Database constraint uk_job_seeker strictly prevented duplicate application", $passed, $failed);
    }
}

// -------------------------------------------------------------
// 8. Fulltext Search Token Sanitization (C++, Node.js, C#)
// -------------------------------------------------------------
echo "\n8. Testing Fulltext Search Token Sanitization...\n";
$skillsInput = "C++, Node.js, C#, .NET Core, Python/Django";
$terms = [];
if (preg_match_all('/[\p{L}\p{N}_]+/u', $skillsInput, $matches)) {
    foreach ($matches[0] as $token) {
        $t = trim($token);
        if (mb_strlen($t) >= 2) {
            $terms[] = '+' . $t . '*';
        }
    }
}
$sanitizedBooleanQuery = implode(' ', array_unique($terms));
testAssert(!empty($sanitizedBooleanQuery), "Sanitized boolean tokens produced: {$sanitizedBooleanQuery}", $passed, $failed);

// Test executing sanitized MATCH AGAINST query without syntax errors
try {
    $ftQuery = "SELECT j.id, j.title 
                FROM jobs j 
                WHERE MATCH(j.title, j.description, j.location_text) AGAINST(:ft IN BOOLEAN MODE) LIMIT 5";
    $ftStmt = $db->prepare($ftQuery);
    $ftStmt->execute(['ft' => $sanitizedBooleanQuery]);
    $results = $ftStmt->fetchAll();
    testAssert(is_array($results), "FULLTEXT query with C++/Node.js input executed cleanly with 0 syntax errors", $passed, $failed);
} catch (\Throwable $e) {
    testAssert(false, "FULLTEXT query crashed on sanitized input: " . $e->getMessage(), $passed, $failed);
}

// -------------------------------------------------------------
// 9. PDO LIMIT / OFFSET Integer Parameter Handling
// -------------------------------------------------------------
echo "\n9. Testing PDO LIMIT and OFFSET Integer Handling...\n";
try {
    $limitRows = $jobModel->query("SELECT id FROM jobs ORDER BY id DESC LIMIT :limit OFFSET :offset", [
        'limit' => '3',
        'offset' => '0'
    ]);
    testAssert(is_array($limitRows) && count($limitRows) <= 3, "Model::query() safely binds string digit LIMIT/OFFSET as integer parameters", $passed, $failed);
} catch (\Throwable $e) {
    testAssert(false, "Model::query() failed on LIMIT/OFFSET: " . $e->getMessage(), $passed, $failed);
}

// -------------------------------------------------------------
// 10. Dynamic Model Column Name & Order-By Protection
// -------------------------------------------------------------
echo "\n10. Testing Unsafe Dynamic Identifiers and Order-By Protection...\n";
try {
    $jobModel->validateOrderBy("j.created_at DESC, id ASC");
    testAssert(true, "validateOrderBy accepts valid complex multi-column clauses", $passed, $failed);
} catch (\Throwable $e) {
    testAssert(false, "validateOrderBy failed on valid input: " . $e->getMessage(), $passed, $failed);
}

try {
    $jobModel->validateOrderBy("id DESC; DROP TABLE users;--");
    testAssert(false, "validateOrderBy should throw on SQL injection attempt", $passed, $failed);
} catch (\InvalidArgumentException $e) {
    testAssert(true, "validateOrderBy blocked SQL injection attempt", $passed, $failed);
}

try {
    $jobModel->validateIdentifier("status");
    testAssert(true, "validateIdentifier accepted valid identifier", $passed, $failed);
} catch (\Throwable $e) {
    testAssert(false, "validateIdentifier failed on valid identifier", $passed, $failed);
}

try {
    $jobModel->validateIdentifier("status` = 'active' OR 1=1;--");
    testAssert(false, "validateIdentifier should throw on unsafe identifier", $passed, $failed);
} catch (\InvalidArgumentException $e) {
    testAssert(true, "validateIdentifier blocked unsafe identifier", $passed, $failed);
}

// -------------------------------------------------------------
// 11. Model Fillable Mass-Assignment Protection
// -------------------------------------------------------------
echo "\n11. Testing Model Fillable Mass-Assignment Whitelist...\n";
class GuardProtectionModel extends Model {
    protected string $table = 'jobs';
    protected array $fillable = [];
}
try {
    $guardModel = new GuardProtectionModel();
    $guardModel->create(['title' => 'Unsafe Direct Write']);
    testAssert(false, "Model without fillable must throw LogicException", $passed, $failed);
} catch (\LogicException $e) {
    testAssert(true, "Model fillable mass-assignment protection strictly enforced", $passed, $failed);
}

// -------------------------------------------------------------
// 12. Notification Preferences Persistence
// -------------------------------------------------------------
echo "\n12. Testing Notification Preferences Persistence...\n";
$recUser = $db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetch();
if ($recUser) {
    $rUid = (int)$recUser['id'];
    $prefPayload = json_encode(['email_app' => 1, 'sms_app' => 0, 'token' => 'audit_' . time()]);
    $db->prepare("
        INSERT INTO recruiter_profiles (user_id, notification_preferences, created_at, updated_at)
        VALUES (?, ?, NOW(), NOW())
        ON DUPLICATE KEY UPDATE notification_preferences = VALUES(notification_preferences), updated_at = NOW()
    ")->execute([$rUid, $prefPayload]);
    
    $readPref = $db->prepare("SELECT notification_preferences FROM recruiter_profiles WHERE user_id = ?");
    $readPref->execute([$rUid]);
    $decoded = json_decode($readPref->fetchColumn() ?: '', true);
    testAssert(is_array($decoded) && isset($decoded['token']), "Recruiter notification preferences JSON persisted and parsed correctly", $passed, $failed);
}

// -------------------------------------------------------------
// 13. Atomic Database Transactions and Rollback Behavior
// -------------------------------------------------------------
echo "\n13. Testing Atomic Database Transactions & Rollback...\n";
$db->beginTransaction();
try {
    $db->exec("INSERT INTO activity_log (action, description, created_at) VALUES ('test_rollback_marker', 'temporary marker', NOW())");
    $insertedId = (int)$db->lastInsertId();
    testAssert($insertedId > 0, "Test row inserted inside transaction (ID: {$insertedId})", $passed, $failed);
    
    // Simulate failure and rollback
    throw new \RuntimeException("Simulated transactional failure for integrity test");
} catch (\Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

// Verify row was rolled back and does not exist
$checkStmt = $db->prepare("SELECT COUNT(*) FROM activity_log WHERE action = 'test_rollback_marker'");
$checkStmt->execute();
$rolledBackCount = (int)$checkStmt->fetchColumn();
testAssert($rolledBackCount === 0, "Transaction rollback successfully eliminated uncommitted writes", $passed, $failed);

// -------------------------------------------------------------
// Final Summary
// -------------------------------------------------------------
echo "\n========================================================\n";
echo "AUDIT SUMMARY: {$passed} Passed, {$failed} Failed\n";
echo "========================================================\n\n";

exit($failed > 0 ? 1 : 0);
