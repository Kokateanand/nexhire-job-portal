<?php

namespace App\Services;

use PDO;

/**
 * Crowdsourced interview questions repository & business logic service.
 */
class InterviewQuestionService {

    /**
     * Query filtered public interview questions along with popular filter facets.
     *
     * @return array{
     *     questions: array<int, array<string, mixed>>,
     *     total: int,
     *     popularCompanies: array<int, array<string, mixed>>,
     *     popularRoles: array<int, array<string, mixed>>,
     *     myUpvotes: array<int, int|string>
     * }
     */
    public static function listPublic(
        string $company,
        string $role,
        string $type,
        string $difficulty,
        int $page,
        int $perPage,
        ?int $userId
    ): array {
        $db = getDB();
        $offset = ($page - 1) * $perPage;
        $conditions = ["iq.status = 'approved'"];
        $params = [];

        if ($company !== '') {
            $conditions[] = '(c.name LIKE :comp OR iq.company_name_text LIKE :comp2)';
            $params['comp'] = "%{$company}%";
            $params['comp2'] = "%{$company}%";
        }
        if ($role !== '') {
            $conditions[] = 'iq.role_title LIKE :role';
            $params['role'] = "%{$role}%";
        }
        if ($type !== '') {
            $conditions[] = 'iq.question_type = :qtype';
            $params['qtype'] = $type;
        }
        if ($difficulty !== '') {
            $conditions[] = 'iq.difficulty = :diff';
            $params['diff'] = $difficulty;
        }

        $where = implode(' AND ', $conditions);

        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM interview_questions iq LEFT JOIN companies c ON iq.company_id = c.id WHERE {$where}");
        $countStmt->execute($params);
        $countRow = $countStmt->fetch(PDO::FETCH_ASSOC);
        $total = (int)($countRow['total'] ?? 0);

        $stmt = $db->prepare("
            SELECT iq.*, c.name as company_name, c.logo_path, u.full_name as submitter_name
            FROM interview_questions iq
            LEFT JOIN companies c ON iq.company_id = c.id
            LEFT JOIN users u ON iq.submitted_by = u.id
            WHERE {$where}
            ORDER BY iq.upvotes DESC, iq.created_at DESC
            LIMIT :lim OFFSET :off
        ");
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $popularCompanies = $db->query("
            SELECT COALESCE(c.name, iq.company_name_text) as name, COUNT(*) as cnt 
            FROM interview_questions iq LEFT JOIN companies c ON iq.company_id = c.id
            WHERE iq.status = 'approved' 
            GROUP BY name HAVING name IS NOT NULL
            ORDER BY cnt DESC LIMIT 15
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $popularRoles = $db->query("
            SELECT role_title, COUNT(*) as cnt FROM interview_questions 
            WHERE status = 'approved' GROUP BY role_title ORDER BY cnt DESC LIMIT 15
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $myUpvotes = [];
        if ($userId !== null && $userId > 0) {
            $uStmt = $db->prepare('SELECT question_id FROM interview_question_upvotes WHERE user_id = :uid');
            $uStmt->execute(['uid' => $userId]);
            $myUpvotes = array_column($uStmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'question_id');
        }

        return [
            'questions'        => $questions,
            'total'            => $total,
            'popularCompanies' => $popularCompanies,
            'popularRoles'     => $popularRoles,
            'myUpvotes'        => $myUpvotes,
        ];
    }

    /**
     * Persist a community-submitted interview question awaiting moderation.
     */
    public static function submitQuestion(
        ?string $companyName,
        string $roleTitle,
        string $question,
        ?string $answerHint,
        string $difficulty,
        string $questionType,
        int $userId
    ): void {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO interview_questions (company_name_text, role_title, question, answer_hint, difficulty, question_type, submitted_by, status)
            VALUES (:comp, :role, :q, :hint, :diff, :qtype, :uid, 'pending')
        ");
        $stmt->execute([
            'comp'  => $companyName,
            'role'  => $roleTitle,
            'q'     => $question,
            'hint'  => $answerHint,
            'diff'  => $difficulty,
            'qtype' => $questionType,
            'uid'   => $userId,
        ]);
    }

    /**
     * Toggle upvote state for an approved question and return updated counter, or null if unavailable.
     *
     * @return array{upvoted: bool, upvotes: int}|null
     */
    public static function toggleUpvote(int $questionId, int $userId): ?array {
        $db = getDB();
        $checkQ = $db->prepare("SELECT id, upvotes FROM interview_questions WHERE id = :id AND status = 'approved' LIMIT 1");
        $checkQ->execute(['id' => $questionId]);
        $question = $checkQ->fetch(PDO::FETCH_ASSOC);
        if (!$question) {
            return null;
        }

        $existing = $db->prepare('SELECT id FROM interview_question_upvotes WHERE user_id = :uid AND question_id = :qid LIMIT 1');
        $existing->execute(['uid' => $userId, 'qid' => $questionId]);

        if ($existing->fetch(PDO::FETCH_ASSOC)) {
            $db->prepare('DELETE FROM interview_question_upvotes WHERE user_id = :uid AND question_id = :qid')
               ->execute(['uid' => $userId, 'qid' => $questionId]);
            $db->prepare('UPDATE interview_questions SET upvotes = GREATEST(0, upvotes - 1) WHERE id = :id')
               ->execute(['id' => $questionId]);
            $upvoted = false;
        } else {
            $db->prepare('INSERT INTO interview_question_upvotes (user_id, question_id) VALUES (:uid, :qid)')
               ->execute(['uid' => $userId, 'qid' => $questionId]);
            $db->prepare('UPDATE interview_questions SET upvotes = upvotes + 1 WHERE id = :id')
               ->execute(['id' => $questionId]);
            $upvoted = true;
        }

        $countStmt = $db->prepare('SELECT upvotes FROM interview_questions WHERE id = :id');
        $countStmt->execute(['id' => $questionId]);
        $newCount = (int)$countStmt->fetchColumn();

        return [
            'upvoted' => $upvoted,
            'upvotes' => $newCount,
        ];
    }

    /**
     * Fetch company metadata and grouped approved interview questions for a company slug.
     *
     * @return array{
     *     company: array<string, mixed>,
     *     questionsCount: int,
     *     grouped: array<string, array<int, array<string, mixed>>>
     * }|null
     */
    public static function getCompanyQuestions(string $slug): ?array {
        $db = getDB();
        $cleanSlug = strtolower(trim($slug));
        if ($cleanSlug === '') {
            return null;
        }

        $stmt = $db->prepare("SELECT * FROM companies WHERE slug = :slug AND is_active = 1 AND status = 'active' AND deleted_at IS NULL LIMIT 1");
        $stmt->execute(['slug' => $cleanSlug]);
        $company = $stmt->fetch(PDO::FETCH_ASSOC);

        $curatedCompanies = [
            'tcs'       => 'TCS',
            'infosys'   => 'Infosys',
            'wipro'     => 'Wipro',
            'capgemini' => 'Capgemini',
            'google'    => 'Google',
            'microsoft' => 'Microsoft',
            'amazon'    => 'Amazon',
            'mckinsey'  => 'McKinsey',
            'pwc'       => 'PwC',
            'paytm'     => 'Paytm',
            'phonepe'   => 'PhonePe',
        ];

        if (!$company) {
            $cName = $curatedCompanies[$cleanSlug] ?? null;

            if ($cName === null) {
                $guessName = str_replace('-', ' ', $cleanSlug);
                $chkStmt = $db->prepare("SELECT company_name_text FROM interview_questions WHERE status = 'approved' AND LOWER(company_name_text) = LOWER(:cname) LIMIT 1");
                $chkStmt->execute(['cname' => $guessName]);
                $matchedName = $chkStmt->fetchColumn();
                if (!is_string($matchedName) || trim($matchedName) === '') {
                    return null;
                }
                $cName = trim($matchedName);
            }

            $company = [
                'id'             => null,
                'name'           => $cName,
                'slug'           => $cleanSlug,
                'industry'       => 'Technology / Consulting',
                'description'    => "Detailed interview preparation guide for {$cName}.",
                'employee_count' => '100,000+',
                'founded_year'   => 'N/A',
                'city'           => 'India',
                'state'          => 'India',
            ];
        }

        $qStmt = $db->prepare("
            SELECT iq.*, u.full_name as submitter_name 
            FROM interview_questions iq
            LEFT JOIN users u ON iq.submitted_by = u.id
            WHERE ((:cid IS NOT NULL AND iq.company_id = :cid2) OR LOWER(iq.company_name_text) = LOWER(:cname)) AND iq.status = 'approved'
            ORDER BY iq.upvotes DESC, iq.created_at DESC
        ");
        $qStmt->execute([
            'cid'   => $company['id'],
            'cid2'  => $company['id'],
            'cname' => $company['name'],
        ]);
        $questions = $qStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $groupedQuestions = [
            'technical'  => [],
            'behavioral' => [],
            'hr'         => [],
            'aptitude'   => [],
        ];

        foreach ($questions as $q) {
            $groupedQuestions[$q['question_type']][] = $q;
        }

        return [
            'company'        => $company,
            'questionsCount' => count($questions),
            'grouped'        => $groupedQuestions,
        ];
    }

    /**
     * Fetch interview questions filtered by moderation status along with status counts for admin.
     *
     * @return array{questions: array<int, array<string, mixed>>, counts: array<string, int|string>}
     */
    public static function listForAdmin(string $status): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT iq.*, c.name as company_name, u.full_name as submitter_name FROM interview_questions iq LEFT JOIN companies c ON iq.company_id = c.id LEFT JOIN users u ON iq.submitted_by = u.id WHERE iq.status = :status ORDER BY iq.created_at DESC LIMIT 100");
        $stmt->execute(['status' => $status]);
        $questions = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $countsStmt = $db->query("SELECT status, COUNT(*) as c FROM interview_questions GROUP BY status");
        $counts = $countsStmt ? $countsStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $countMap = [];
        foreach ($counts as $r) {
            $countMap[$r['status']] = $r['c'];
        }
        return ['questions' => $questions, 'counts' => $countMap];
    }

    /**
     * Set moderation status ('approved'|'rejected') on an interview question.
     */
    public static function setQuestionStatus(int $id, string $status): void {
        $db = getDB();
        $db->prepare("UPDATE interview_questions SET status = :status WHERE id = :id")->execute([
            'status' => $status,
            'id' => $id,
        ]);
    }

    /**
     * Update an interview question record from admin moderation UI; returns false if missing.
     */
    public static function updateQuestionForAdmin(
        int $id,
        string $companyName,
        string $roleTitle,
        string $question,
        ?string $answerHint,
        string $difficulty,
        string $questionType
    ): bool {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM interview_questions WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        if (!$stmt->fetch()) {
            return false;
        }

        $companyId = null;
        if ($companyName !== '') {
            $cStmt = $db->prepare("SELECT id FROM companies WHERE name LIKE :name LIMIT 1");
            $cStmt->execute(['name' => $companyName]);
            $c = $cStmt->fetch(PDO::FETCH_ASSOC);
            if ($c) {
                $companyId = $c['id'];
            }
        }

        $db->prepare("UPDATE interview_questions SET 
                        company_id = :cid, 
                        company_name_text = :cname, 
                        role_title = :role, 
                        question = :q, 
                        answer_hint = :hint, 
                        difficulty = :diff, 
                        question_type = :qtype 
                        WHERE id = :id")
           ->execute([
               'cid' => $companyId,
               'cname' => $companyId ? null : $companyName,
               'role' => $roleTitle,
               'q' => $question,
               'hint' => $answerHint,
               'diff' => $difficulty,
               'qtype' => $questionType,
               'id' => $id
           ]);

        return true;
    }

    /**
     * Permanently delete an interview question record.
     */
    public static function deleteQuestionById(int $id): void {
        $db = getDB();
        $db->prepare("DELETE FROM interview_questions WHERE id = :id")->execute(['id' => $id]);
    }
}
