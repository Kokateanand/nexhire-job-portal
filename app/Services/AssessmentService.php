<?php

namespace App\Services;

use PDO;
use Profile;

/**
 * Skill Assessments listing, timer session management, grading, and verified skill badge awarding.
 */
class AssessmentService {

    /**
     * Load active skill assessments and the seeker's attempts grouped by assessment slug.
     *
     * @return array{
     *     assessments: array<int, array<string, mixed>>,
     *     attemptsBySlug: array<string, array<int, array<string, mixed>>>
     * }
     */
    public static function getListingData(int $userId): array {
        $db = getDB();
        $stmt = $db->query('SELECT id, title, slug, description, duration_minutes, passing_score, is_active, created_at, cooldown_minutes FROM skill_assessments WHERE is_active = 1 ORDER BY id ASC');
        $assessments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $attStmt = $db->prepare('
            SELECT aa.*, sa.slug 
            FROM assessment_attempts aa 
            JOIN skill_assessments sa ON aa.assessment_id = sa.id 
            WHERE aa.user_id = :uid 
              AND aa.status IN (\'completed\', \'expired\')
            ORDER BY aa.taken_at DESC
        ');
        $attStmt->execute(['uid' => $userId]);
        $attempts = $attStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $attemptsBySlug = [];
        foreach ($attempts as $att) {
            $attemptsBySlug[$att['slug']][] = $att;
        }

        return [
            'assessments'    => $assessments,
            'attemptsBySlug' => $attemptsBySlug,
        ];
    }

    /**
     * Prepare, resume, or start a timed assessment attempt, enforcing cooldowns.
     *
     * @return array{
     *     status: 'not_found'|'cooldown'|'ready',
     *     remainingHours?: float,
     *     assessment?: array<string, mixed>,
     *     questions?: array<int, array<string, mixed>>,
     *     attemptId?: int,
     *     attemptToken?: string,
     *     durationSeconds?: int,
     *     remainingSeconds?: int
     * }
     */
    public static function prepareAttempt(int $userId, string $slug): array {
        $db = getDB();
        $stmt = $db->prepare('SELECT * FROM skill_assessments WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $assessment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$assessment) {
            return ['status' => 'not_found'];
        }

        $cooldownMinutes = isset($assessment['cooldown_minutes']) ? (int)$assessment['cooldown_minutes'] : 1440;
        if ($cooldownMinutes > 0) {
            $lastAttempt = self::findLatestAttempt($db, $userId, (int)$assessment['id'], 'completed');
            if ($lastAttempt && !empty($lastAttempt['taken_at'])) {
                $elapsedSec = time() - strtotime((string)$lastAttempt['taken_at']);
                $cooldownSec = $cooldownMinutes * 60;
                if ($elapsedSec < $cooldownSec) {
                    return [
                        'status'         => 'cooldown',
                        'remainingHours' => ceil(($cooldownSec - $elapsedSec) / 3600),
                    ];
                }
            }
        }

        $durationSeconds = ((int)($assessment['duration_minutes'] ?: 5)) * 60;
        $activeAttempt = self::findLatestAttempt($db, $userId, (int)$assessment['id'], 'in_progress');

        if ($activeAttempt && !empty($activeAttempt['started_at'])) {
            $elapsed = time() - strtotime((string)$activeAttempt['started_at']);
            if ($elapsed > ($durationSeconds + 30)) {
                $db->prepare("UPDATE assessment_attempts SET status = 'expired', score = 0, passed = 0 WHERE id = ?")
                   ->execute([(int)$activeAttempt['id']]);
                $created = self::createInProgressAttempt($db, $userId, (int)$assessment['id']);
                $attemptToken = $created['token'];
                $attemptId = $created['id'];
                $remainingSeconds = $durationSeconds;
            } else {
                $attemptToken = (string)$activeAttempt['attempt_token'];
                $attemptId = (int)$activeAttempt['id'];
                $remainingSeconds = max(0, $durationSeconds - $elapsed);
            }
        } else {
            $created = self::createInProgressAttempt($db, $userId, (int)$assessment['id']);
            $attemptToken = $created['token'];
            $attemptId = $created['id'];
            $remainingSeconds = $durationSeconds;
        }

        $qStmt = $db->prepare('SELECT id, question_text, option_a, option_b, option_c, option_d FROM assessment_questions WHERE assessment_id = ? ORDER BY id ASC');
        $qStmt->execute([(int)$assessment['id']]);
        $questions = $qStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'status'           => 'ready',
            'assessment'       => $assessment,
            'questions'        => $questions,
            'attemptId'        => $attemptId,
            'attemptToken'     => $attemptToken,
            'durationSeconds'  => $durationSeconds,
            'remainingSeconds' => $remainingSeconds,
        ];
    }

    /**
     * Grade an assessment submission server-side, persist idempotently, and award verified skill badge on pass.
     *
     * @param array<mixed> $submittedAnswers
     * @return array{
     *     status: 'not_found'|'already_submitted'|'cooldown'|'graded',
     *     remainingHours?: float,
     *     assessment?: array<string, mixed>,
     *     score?: int,
     *     passed?: int,
     *     isExpired?: bool,
     *     correctCount?: int,
     *     totalQuestions?: int
     * }
     */
    public static function gradeAndRecordSubmission(
        int $userId,
        string $slug,
        ?string $token,
        array $submittedAnswers
    ): array {
        $db = getDB();
        $stmt = $db->prepare('SELECT * FROM skill_assessments WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $assessment = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$assessment) {
            return ['status' => 'not_found'];
        }

        $attempt = null;
        if (!empty($token)) {
            $attStmt = $db->prepare('SELECT * FROM assessment_attempts WHERE attempt_token = ? AND user_id = ? AND assessment_id = ? LIMIT 1');
            $attStmt->execute([$token, $userId, (int)$assessment['id']]);
            $attempt = $attStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        } else {
            $attempt = self::findLatestAttempt($db, $userId, (int)$assessment['id'], 'in_progress');
        }

        if ($attempt && ($attempt['status'] ?? '') === 'completed') {
            return ['status' => 'already_submitted'];
        }

        $cooldownMinutes = isset($assessment['cooldown_minutes']) ? (int)$assessment['cooldown_minutes'] : 1440;
        if (!$attempt && $cooldownMinutes > 0) {
            $lastAttempt = self::findLatestAttempt($db, $userId, (int)$assessment['id'], 'completed');
            if ($lastAttempt && !empty($lastAttempt['taken_at'])) {
                $elapsedSec = time() - strtotime((string)$lastAttempt['taken_at']);
                $cooldownSec = $cooldownMinutes * 60;
                if ($elapsedSec < $cooldownSec) {
                    return [
                        'status'         => 'cooldown',
                        'remainingHours' => ceil(($cooldownSec - $elapsedSec) / 3600),
                    ];
                }
            }
        }

        $durationSeconds = ((int)($assessment['duration_minutes'] ?: 5)) * 60;
        $isExpired = false;
        if ($attempt && !empty($attempt['started_at'])) {
            $elapsed = time() - strtotime((string)$attempt['started_at']);
            if ($elapsed > ($durationSeconds + 30)) {
                $isExpired = true;
            }
        }

        $qStmt = $db->prepare('SELECT id, correct_option FROM assessment_questions WHERE assessment_id = ? ORDER BY id ASC');
        $qStmt->execute([(int)$assessment['id']]);
        $questions = $qStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $correctCount = 0;
        $totalQuestions = count($questions);
        $validOptions = ['A', 'B', 'C', 'D'];

        if (!$isExpired) {
            foreach ($questions as $q) {
                $qId = $q['id'];
                if (!isset($submittedAnswers[$qId])) {
                    continue;
                }
                $ans = strtoupper(trim((string)$submittedAnswers[$qId]));
                if (!in_array($ans, $validOptions, true)) {
                    continue;
                }
                if ($ans === strtoupper(trim((string)$q['correct_option']))) {
                    $correctCount++;
                }
            }
        }

        $score = ($totalQuestions > 0 && !$isExpired) ? (int)round(($correctCount / $totalQuestions) * 100) : 0;
        $passed = ($score >= (int)$assessment['passing_score'] && !$isExpired) ? 1 : 0;
        $finalStatus = $isExpired ? 'expired' : 'completed';

        if ($attempt && !empty($attempt['id'])) {
            $db->prepare('UPDATE assessment_attempts SET score = ?, passed = ?, status = ?, taken_at = NOW() WHERE id = ?')
               ->execute([$score, $passed, $finalStatus, (int)$attempt['id']]);
        } else {
            $db->prepare('INSERT INTO assessment_attempts (user_id, assessment_id, score, passed, status, started_at, taken_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())')
               ->execute([$userId, (int)$assessment['id'], $score, $passed, $finalStatus]);
        }

        if ($passed === 1) {
            self::awardVerifiedSkillBadge($db, $userId, $slug);
        }

        return [
            'status'         => 'graded',
            'assessment'     => $assessment,
            'score'          => $score,
            'passed'         => $passed,
            'isExpired'      => $isExpired,
            'correctCount'   => $correctCount,
            'totalQuestions' => $totalQuestions,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findLatestAttempt(PDO $db, int $userId, int $assessmentId, string $status): ?array {
        $stmt = $db->prepare('SELECT * FROM assessment_attempts WHERE user_id = ? AND assessment_id = ? AND status = ? ORDER BY id DESC LIMIT 1');
        $stmt->execute([$userId, $assessmentId, $status]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @return array{id: int, token: string}
     */
    private static function createInProgressAttempt(PDO $db, int $userId, int $assessmentId): array {
        $attemptToken = bin2hex(random_bytes(16));
        $insStmt = $db->prepare("INSERT INTO assessment_attempts (user_id, assessment_id, attempt_token, started_at, score, passed, status) VALUES (?, ?, ?, NOW(), 0, 0, 'in_progress')");
        $insStmt->execute([$userId, $assessmentId, $attemptToken]);
        return [
            'id'    => (int)$db->lastInsertId(),
            'token' => $attemptToken,
        ];
    }

    private static function awardVerifiedSkillBadge(PDO $db, int $userId, string $slug): void {
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId($userId);
        if (!$profile) {
            return;
        }

        $skillName = match ($slug) {
            'php-core-basics'       => 'PHP',
            'javascript-fundamentals' => 'JavaScript',
            'sql-database-design'   => 'SQL',
            default                 => ucwords(str_replace('-', ' ', $slug)),
        };

        $chkSkill = $db->prepare('SELECT id FROM jobseeker_skills WHERE profile_id = ? AND LOWER(skill_name) = LOWER(?) LIMIT 1');
        $chkSkill->execute([(int)$profile['id'], $skillName]);
        $existingSkill = $chkSkill->fetch(PDO::FETCH_ASSOC);

        if ($existingSkill) {
            $db->prepare("UPDATE jobseeker_skills SET is_verified = 1, proficiency_level = 'expert' WHERE id = ?")
               ->execute([(int)$existingSkill['id']]);
        } else {
            $db->prepare("INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level, is_verified) VALUES (?, ?, 'expert', 1)")
               ->execute([(int)$profile['id'], $skillName]);
        }

        $profileModel->calculateCompletion($userId);
    }
}
