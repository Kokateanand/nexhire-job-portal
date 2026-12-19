<?php
/**
 * Test: Database Integrity and Consistency
 * Validates:
 * 1. Foreign keys exist on interviews, community_*, job_questions, application_answers, video_interviews, job_alerts
 * 2. UNIQUE constraint uk_job_seeker on job_applications
 * 3. notification_preferences on recruiter_profiles
 * 4. Model::validateOrderBy() protection against SQL injection
 * 5. Model fillable guard protection
 * 6. Job location joins (state, district, city)
 */

require_once __DIR__ . '/../../app/Config/database.php';
require_once __DIR__ . '/../../app/Config/constants.php';
require_once __DIR__ . '/../../app/Core/Model.php';
require_once __DIR__ . '/../../app/Models/Job.php';

$db = getDB();
$passed = 0;
$failed = 0;

function assertCondition(bool $cond, string $message, &$passed, &$failed): void {
    if ($cond) {
        echo "  [PASS] {$message}\n";
        $passed++;
    } else {
        echo "  [FAIL] {$message}\n";
        $failed++;
    }
}

echo "\n--- Starting Database Integrity Tests ---\n";

// 1. Check UNIQUE KEY uk_job_seeker
$stmt = $db->query("SHOW INDEX FROM `job_applications` WHERE Key_name = 'uk_job_seeker'");
$rows = $stmt->fetchAll();
assertCondition(count($rows) >= 2, "uk_job_seeker composite unique index exists on job_applications (job_id, jobseeker_id)", $passed, $failed);

// 2. Check notification_preferences column on recruiter_profiles
$stmt = $db->query("SHOW COLUMNS FROM `recruiter_profiles` LIKE 'notification_preferences'");
$col = $stmt->fetch();
assertCondition(!empty($col), "notification_preferences column exists on recruiter_profiles", $passed, $failed);

// 3. Check Foreign Keys in information_schema
$foreignKeysToCheck = [
    ['table' => 'interviews', 'constraint' => 'fk_interviews_app'],
    ['table' => 'interviews', 'constraint' => 'fk_interviews_schedule'],
    ['table' => 'community_members', 'constraint' => 'fk_cm_community'],
    ['table' => 'community_members', 'constraint' => 'fk_cm_user'],
    ['table' => 'community_posts', 'constraint' => 'fk_cp_community'],
    ['table' => 'community_posts', 'constraint' => 'fk_cp_user'],
    ['table' => 'community_replies', 'constraint' => 'fk_crp_post'],
    ['table' => 'community_replies', 'constraint' => 'fk_crp_user'],
    ['table' => 'community_likes', 'constraint' => 'fk_cl_user'],
    ['table' => 'job_questions', 'constraint' => 'fk_jq_job'],
    ['table' => 'application_answers', 'constraint' => 'fk_aa_app'],
    ['table' => 'application_answers', 'constraint' => 'fk_aa_q'],
    ['table' => 'video_interviews', 'constraint' => 'fk_vi_job'],
    ['table' => 'video_interviews', 'constraint' => 'fk_vi_app'],
    ['table' => 'video_interviews', 'constraint' => 'fk_vi_recruiter'],
    ['table' => 'video_interviews', 'constraint' => 'fk_vi_applicant'],
    ['table' => 'video_interviews', 'constraint' => 'fk_vi_schedule'],
    ['table' => 'job_alerts', 'constraint' => 'fk_ja_state'],
    ['table' => 'job_alerts', 'constraint' => 'fk_ja_district']
];

$fkStmt = $db->prepare("
    SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_NAME = :cname AND TABLE_NAME = :tname AND TABLE_SCHEMA = DATABASE()
");

foreach ($foreignKeysToCheck as $fk) {
    $fkStmt->execute(['cname' => $fk['constraint'], 'tname' => $fk['table']]);
    $count = (int)$fkStmt->fetchColumn();
    assertCondition($count > 0, "Foreign key {$fk['constraint']} on {$fk['table']} exists", $passed, $failed);
}

// 4. Check migration 004 columns and indexes
$stmt = $db->query("SHOW COLUMNS FROM `resume_parse_jobs` LIKE 'file_hash'");
$col = $stmt->fetch();
if (empty($col)) {
    echo "  [INFO] Running migration 004 up() to ensure resume_parse_jobs enhancements...\n";
    $m004 = require __DIR__ . '/../../database/migrations/2026_09_11_004_performance_indexes.php';
    if (is_object($m004) && method_exists($m004, 'up')) {
        $m004->up($db);
    }
    $stmt = $db->query("SHOW COLUMNS FROM `resume_parse_jobs` LIKE 'file_hash'");
    $col = $stmt->fetch();
}
assertCondition(!empty($col), "file_hash column exists on resume_parse_jobs", $passed, $failed);

// 5. Test Model validateOrderBy and validateIdentifier
$jobModel = new Job();
try {
    $safeOrder = $jobModel->validateOrderBy('j.created_at DESC, id ASC');
    assertCondition($safeOrder === 'j.created_at DESC, id ASC', "validateOrderBy accepts valid complex multi-column clauses", $passed, $failed);
} catch (\Throwable $e) {
    assertCondition(false, "validateOrderBy failed on valid input: " . $e->getMessage(), $passed, $failed);
}

try {
    $jobModel->validateOrderBy('id DESC; DROP TABLE users;--');
    assertCondition(false, "validateOrderBy should throw on SQL injection attempt", $passed, $failed);
} catch (\InvalidArgumentException $e) {
    assertCondition(true, "validateOrderBy correctly blocked SQL injection attempt", $passed, $failed);
}

try {
    $jobModel->validateIdentifier('valid_column_name');
    assertCondition(true, "validateIdentifier accepted valid identifier", $passed, $failed);
} catch (\Throwable $e) {
    assertCondition(false, "validateIdentifier failed on valid identifier", $passed, $failed);
}

try {
    $jobModel->validateIdentifier('column` = 1 OR 1=1;--');
    assertCondition(false, "validateIdentifier should throw on unsafe identifier", $passed, $failed);
} catch (\InvalidArgumentException $e) {
    assertCondition(true, "validateIdentifier correctly blocked unsafe identifier", $passed, $failed);
}

// 6. Test Job::findById joins location hierarchy and company
$testJob = $db->query("SELECT id FROM jobs LIMIT 1")->fetch();
if ($testJob) {
    $jobData = $jobModel->findById((int)$testJob['id']);
    assertCondition(is_array($jobData) && array_key_exists('city', $jobData) && array_key_exists('state', $jobData), "Job::findById hydrates city and state from location hierarchy", $passed, $failed);
} else {
    echo "  [SKIP] No jobs in database to test Job::findById\n";
}

// 7. Test Recruiter notification preferences JSON persistence
$testRecruiter = $db->query("SELECT id FROM users WHERE role = 'recruiter' LIMIT 1")->fetch();
if ($testRecruiter) {
    $rUid = (int)$testRecruiter['id'];
    $dummyPrefs = json_encode(['email_new_application' => 1, 'email_daily_digest' => 0, 'test_token' => 'integrity_check']);
    $db->prepare("
        INSERT INTO recruiter_profiles (user_id, notification_preferences, created_at, updated_at)
        VALUES (:uid, :prefs, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            notification_preferences = VALUES(notification_preferences),
            updated_at = NOW()
    ")->execute(['uid' => $rUid, 'prefs' => $dummyPrefs]);

    $readStmt = $db->prepare("SELECT notification_preferences FROM recruiter_profiles WHERE user_id = ?");
    $readStmt->execute([$rUid]);
    $saved = json_decode($readStmt->fetchColumn() ?: '', true);
    assertCondition(is_array($saved) && ($saved['test_token'] ?? '') === 'integrity_check', "Recruiter notification preferences JSON persists and reads back correctly", $passed, $failed);
} else {
    echo "  [SKIP] No recruiter user found for notification preferences test\n";
}

// 8. Test jobs.status enum values
$colStmt = $db->query("SHOW COLUMNS FROM jobs LIKE 'status'");
$colRow = $colStmt->fetch();
$type = $colRow['Type'] ?? '';
echo "  [INFO] jobs.status column Type: {$type}\n";
assertCondition(str_contains($type, "'expired'") || str_contains($type, "'closed'"), "jobs.status supports closure/expiration", $passed, $failed);

// 9. Test Job::getByRecruiter and getFeatured location hierarchy
$recJobs = $jobModel->getByRecruiter(1, 1, 5);
assertCondition(is_array($recJobs) && isset($recJobs['data']), "Job::getByRecruiter returns paginated data structure", $passed, $failed);
if (!empty($recJobs['data'])) {
    $firstJob = $recJobs['data'][0];
    assertCondition(array_key_exists('city', $firstJob) && array_key_exists('state', $firstJob) && array_key_exists('district', $firstJob), "Job::getByRecruiter includes city, state, district aliases", $passed, $failed);
}

$featured = $jobModel->getFeatured(2);
if (!empty($featured)) {
    assertCondition(array_key_exists('city', $featured[0]) && array_key_exists('state', $featured[0]) && array_key_exists('district', $featured[0]), "Job::getFeatured includes city, state, district aliases", $passed, $failed);
}

// 10. Test uk_job_seeker duplicate rejection
$existingApp = $db->query("SELECT job_id, jobseeker_id FROM job_applications LIMIT 1")->fetch();
if ($existingApp) {
    try {
        $insStmt = $db->prepare("INSERT INTO job_applications (job_id, jobseeker_id, status, applied_at) VALUES (?, ?, 'applied', NOW())");
        $insStmt->execute([(int)$existingApp['job_id'], (int)$existingApp['jobseeker_id']]);
        assertCondition(false, "uk_job_seeker should reject duplicate application for same job and jobseeker", $passed, $failed);
    } catch (\PDOException $e) {
        assertCondition(str_contains($e->getMessage(), 'Duplicate entry') || str_contains($e->getMessage(), 'uk_job_seeker') || $e->getCode() == '23000', "uk_job_seeker correctly rejected duplicate job application", $passed, $failed);
    }
}

// 11. Test Model mass-assignment LogicException when fillable is empty
class UnprotectedTestModel extends Model {
    protected string $table = 'jobs';
    protected array $fillable = [];
}
try {
    $unprotected = new UnprotectedTestModel();
    $unprotected->create(['title' => 'Test']);
    assertCondition(false, "Model without fillable should throw LogicException", $passed, $failed);
} catch (\LogicException $e) {
    assertCondition(true, "Model without fillable throws LogicException on create", $passed, $failed);
}

// 12. Test PDO LIMIT and OFFSET parameter integer binding
try {
    $limitRows = $jobModel->query("SELECT id FROM jobs ORDER BY id DESC LIMIT :limit OFFSET :offset", [
        'limit' => '5',
        'offset' => '0'
    ]);
    assertCondition(is_array($limitRows), "query() successfully binds string digit LIMIT/OFFSET as integer parameters", $passed, $failed);
} catch (\Throwable $e) {
    assertCondition(false, "query() failed on LIMIT/OFFSET binding: " . $e->getMessage(), $passed, $failed);
}

echo "\n--- Summary: {$passed} Passed, {$failed} Failed ---\n";
exit($failed > 0 ? 1 : 0);

