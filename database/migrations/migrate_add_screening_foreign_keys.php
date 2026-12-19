<?php
/**
 * Migration: Add Foreign Key Constraints to Screening Questions & Answers
 * 1. Aligns column types with parent INT(10) UNSIGNED primary keys.
 * 2. Adds FOREIGN KEY constraints with ON DELETE CASCADE for clean cascading deletions.
 */
if (file_exists(__DIR__ . '/../app/Config/database.php')) {
    require_once __DIR__ . '/../app/Config/database.php';
} elseif (file_exists(dirname(__DIR__, 2) . '/app/Config/database.php')) {
    require_once dirname(__DIR__, 2) . '/app/Config/database.php';
} else {
    require_once __DIR__ . '/app/Config/database.php';
}

$db = getDB();

echo "Starting Migration: Add Screening FK Constraints...\n";

try {
    // 1. Align column types to INT(10) UNSIGNED
    $db->exec("ALTER TABLE screening_questions MODIFY job_id INT(10) UNSIGNED NOT NULL");
    $db->exec("ALTER TABLE screening_answers MODIFY application_id INT(10) UNSIGNED NOT NULL");
    echo "  ✅ Aligned job_id and application_id column types to INT(10) UNSIGNED\n";

    // 2. Foreign Key on screening_questions.job_id -> jobs.id
    $checkFk1 = $db->query("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
        WHERE CONSTRAINT_NAME = 'fk_sq_job' AND TABLE_SCHEMA = DATABASE()
    ")->fetchColumn();
    if (!$checkFk1) {
        $db->exec("ALTER TABLE screening_questions ADD CONSTRAINT fk_sq_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE");
        echo "  ✅ Added fk_sq_job on screening_questions(job_id) -> jobs(id) ON DELETE CASCADE\n";
    } else {
        echo "  ℹ️ fk_sq_job already exists.\n";
    }

    // 3. Foreign Key on screening_answers.application_id -> job_applications.id
    $checkFk2 = $db->query("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
        WHERE CONSTRAINT_NAME = 'fk_sa_app' AND TABLE_SCHEMA = DATABASE()
    ")->fetchColumn();
    if (!$checkFk2) {
        $db->exec("ALTER TABLE screening_answers ADD CONSTRAINT fk_sa_app FOREIGN KEY (application_id) REFERENCES job_applications(id) ON DELETE CASCADE");
        echo "  ✅ Added fk_sa_app on screening_answers(application_id) -> job_applications(id) ON DELETE CASCADE\n";
    } else {
        echo "  ℹ️ fk_sa_app already exists.\n";
    }

    // 4. Foreign Key on screening_answers.question_id -> screening_questions.id
    $checkFk3 = $db->query("
        SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS 
        WHERE CONSTRAINT_NAME = 'fk_sa_q' AND TABLE_SCHEMA = DATABASE()
    ")->fetchColumn();
    if (!$checkFk3) {
        $db->exec("ALTER TABLE screening_answers ADD CONSTRAINT fk_sa_q FOREIGN KEY (question_id) REFERENCES screening_questions(id) ON DELETE CASCADE");
        echo "  ✅ Added fk_sa_q on screening_answers(question_id) -> screening_questions(id) ON DELETE CASCADE\n";
    } else {
        echo "  ℹ️ fk_sa_q already exists.\n";
    }

    echo "Migration Complete: Screening foreign keys successfully configured.\n";
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
