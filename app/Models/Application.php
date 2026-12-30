<?php
class Application extends Model {
    protected string $table = 'job_applications';
    protected bool $softDelete = true;
    
    protected array $fillable = [
        'job_id',
        'jobseeker_id',
        'resume_path',
        'cover_letter',
        'submission_screenshot_path',
        'status',
        'recruiter_notes',
        'rating',
        'applied_at',
        'shortlisted_at',
        'interview_at',
        'selected_at',
        'hired_at',
        'joined_at',
        'offered_salary',
        'rejection_reason',
        'withdrawal_reason',
        'withdrawn_at',
    ];
    
    public function apply(int $jobId, int $seekerId, ?string $resumePath = null, ?string $coverLetter = null, array $screeningAnswers = []): int {
        $startedTx = false;
        if (!$this->db->inTransaction()) {
            $this->db->beginTransaction();
            $startedTx = true;
        }
        try {
            $id = $this->create([
                'job_id'       => $jobId,
                'jobseeker_id' => $seekerId,
                'resume_path'  => $resumePath,
                'cover_letter' => $coverLetter,
                'status'       => 'applied',
            ]);

            // Save screening answers if provided
            if (!empty($screeningAnswers)) {
                $ansStmt = $this->db->prepare("INSERT INTO screening_answers (application_id, question_id, answer_text, created_at) VALUES (?, ?, ?, NOW())");
                foreach ($screeningAnswers as $qid => $ans) {
                    $ansText = is_array($ans) ? implode(', ', $ans) : trim((string)$ans);
                    if ($ansText !== '') {
                        $ansStmt->execute([$id, (int)$qid, $ansText]);
                    }
                }
            }

            // Increment application count on job
            $this->execute("UPDATE jobs SET applications_count = applications_count + 1 WHERE id = :jid", ['jid' => $jobId]);
            // Log initial status transition
            $this->execute(
                "INSERT INTO application_status_history (application_id, from_status, to_status, changed_by, notes, changed_at) 
                 VALUES (:app_id, NULL, 'applied', :by, 'Initial application submitted', NOW())",
                ['app_id' => $id, 'by' => $seekerId]
            );
            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->commit();
            }
            return $id;
        } catch (\PDOException $e) {
            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->rollBack();
            }
            // Idempotently handle duplicate application race condition
            if ($e->getCode() === '23000' || str_contains($e->getMessage(), 'Duplicate entry')) {
                return 0;
            }
            throw $e;
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($this->db)) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
    
    public function hasApplied(int $jobId, int $seekerId): bool {
        return $this->count("job_id = :jid AND jobseeker_id = :sid", ['jid' => $jobId, 'sid' => $seekerId]) > 0;
    }
    
    /**
     * Batch-load the latest interview schedule row per application ID using an indexed IN lookup,
     * avoiding full-table GROUP BY derived scans across interview_schedules.
     *
     * @param array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function attachLatestInterviews(array $rows): array {
        if (empty($rows)) {
            return $rows;
        }
        $appIds = array_values(array_unique(array_filter(array_map(
            static fn(array $r): int => (int)($r['id'] ?? 0),
            $rows
        ))));
        $byAppId = [];
        if (!empty($appIds)) {
            $ph = implode(',', array_fill(0, count($appIds), '?'));
            $ivStmt = $this->db->prepare(
                "SELECT i.application_id, i.id AS interview_id, i.interview_date, i.interview_time,
                        i.type AS interview_type, i.location AS interview_location,
                        i.meeting_link AS interview_link, i.notes AS interview_notes, i.status AS interview_status
                 FROM interview_schedules i
                 INNER JOIN (
                     SELECT application_id, MAX(id) AS max_id
                     FROM interview_schedules
                     WHERE application_id IN ({$ph})
                     GROUP BY application_id
                 ) latest ON latest.max_id = i.id"
            );
            $ivStmt->execute($appIds);
            foreach ($ivStmt->fetchAll(PDO::FETCH_ASSOC) as $ivRow) {
                $byAppId[(int)$ivRow['application_id']] = $ivRow;
            }
        }
        foreach ($rows as &$r) {
            $iv = $byAppId[(int)($r['id'] ?? 0)] ?? null;
            $r['interview_date']     = $iv['interview_date'] ?? null;
            $r['interview_time']     = $iv['interview_time'] ?? null;
            $r['interview_type']     = $iv['interview_type'] ?? null;
            $r['interview_location'] = $iv['interview_location'] ?? null;
            $r['interview_link']     = $iv['interview_link'] ?? null;
            $r['interview_notes']    = $iv['interview_notes'] ?? null;
            $r['interview_status']   = $iv['interview_status'] ?? null;
            $r['interview_id']       = $iv['interview_id'] ?? null;
        }
        unset($r);
        return $rows;
    }

    public function getBySeeker(int $seekerId, int $page = 1, ?int $perPage = null): array {
        $resolvedPerPage = $perPage !== null && $perPage > 0 ? $perPage : (function_exists('getItemsPerPage') ? getItemsPerPage() : (int)ITEMS_PER_PAGE);
        $perPage = max(1, min(100, (int)$resolvedPerPage));
        $page = max(1, min(1000000, (int)$page));
        $offset = (int)(($page - 1) * $perPage);
        $total = $this->count("jobseeker_id = :sid", ['sid' => $seekerId]);
        $sql = "SELECT a.id, a.job_id, a.jobseeker_id, a.resume_path, a.cover_letter, a.status,
                       a.submission_screenshot_path, a.hiring_for_client_snapshot,
                       a.withdrawal_reason, a.withdrawn_at, a.applied_at, a.updated_at,
                       j.title as job_title, j.slug as job_slug, j.work_type, c.name as company_name, c.logo_path as company_logo,
                       j.description as job_description, j.requirements as job_requirements, j.skills_required as job_skills_required, j.qualification as job_qualification, j.experience_min as job_experience_min, j.experience_max as job_experience_max
                FROM job_applications a
                JOIN jobs j ON a.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE a.jobseeker_id = :sid AND a.deleted_at IS NULL
                ORDER BY a.applied_at DESC LIMIT :lim OFFSET :off";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':sid', $seekerId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $this->attachLatestInterviews($stmt->fetchAll());
        $totalPages = max(1, (int) ceil($total / $perPage));
        return [
            'data'         => $rows,
            'total'        => $total,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1,
            'has_next'     => $page < $totalPages,
        ];
    }
    
    public function getByJob(int $jobId, int $page = 1, string $status = '', ?int $perPage = null): array {
        $resolvedPerPage = $perPage !== null && $perPage > 0 ? $perPage : (function_exists('getItemsPerPage') ? getItemsPerPage() : (int)ITEMS_PER_PAGE);
        $perPage = max(1, min(100, (int)$resolvedPerPage));
        $page = max(1, min(1000000, (int)$page));
        $offset = (int)(($page - 1) * $perPage);
        $conditions = ["a.job_id = :jid"];
        $params = ['jid' => $jobId];
        if ($status) { $conditions[] = "a.status = :status"; $params['status'] = $status; }
        $where = implode(' AND ', $conditions);
        $total = $this->count(str_replace('a.', '', $where), $params);
        
        $sql = "SELECT a.*, u.full_name, u.email, u.mobile, u.profile_photo, p.current_company, p.current_designation, p.total_experience_years, p.resume_path as profile_resume
                FROM job_applications a
                JOIN users u ON a.jobseeker_id = u.id
                LEFT JOIN jobseeker_profiles p ON u.id = p.user_id
                WHERE {$where} AND a.deleted_at IS NULL
                ORDER BY a.applied_at DESC LIMIT :lim OFFSET :off";
        $stmt = $this->db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . ltrim($k, ':'), $v);
        }
        $stmt->bindValue(':lim', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $this->attachLatestInterviews($stmt->fetchAll());
        foreach ($rows as &$r) {
            if (!empty($r['mobile']) && is_string($r['mobile'])) {
                $r['mobile'] = \App\Core\Crypto::decryptField($r['mobile'], 'users.mobile', false);
            }
        }
        unset($r);
        $totalPages = max(1, (int) ceil($total / $perPage));
        return [
            'data'         => $rows,
            'total'        => $total,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1,
            'has_next'     => $page < $totalPages,
        ];
    }
    
    public function getAllByJob(int $jobId): array {
        $sql = "SELECT a.*, u.full_name, u.email, u.mobile, u.profile_photo, p.current_company, p.current_designation, p.total_experience_years, p.resume_path as profile_resume
                FROM job_applications a
                JOIN users u ON a.jobseeker_id = u.id
                LEFT JOIN jobseeker_profiles p ON u.id = p.user_id
                WHERE a.job_id = :jid AND a.deleted_at IS NULL
                ORDER BY a.applied_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['jid' => $jobId]);
        $rows = $this->attachLatestInterviews($stmt->fetchAll());
        foreach ($rows as &$r) {
            if (!empty($r['mobile']) && is_string($r['mobile'])) {
                $r['mobile'] = \App\Core\Crypto::decryptField($r['mobile'], 'users.mobile', false);
            }
        }
        unset($r);
        return $rows;
    }
    
    
    public function updateStatus(int $appId, string $status, ?string $notes = null, ?int $changedBy = null, ?float $offeredSalary = null): bool {
        if (!class_exists('ApplicationService')) {
            require_once __DIR__ . '/../Services/ApplicationService.php';
        }
        $userId = !empty($changedBy) ? $changedBy : (Session::isLoggedIn() ? (int)Session::userId() : 0);
        $salaryStr = $offeredSalary !== null ? (string)$offeredSalary : null;
        $isSystemAdmin = ($userId === 0);
        $res = (new ApplicationService())->updateStatus($appId, $status, $userId, (string)($notes ?? ''), $salaryStr, null, $isSystemAdmin);
        if ($res['success'] && ($status === 'hired' || $status === 'joined')) {
            $this->createHiringRecord($appId);
        }
        return (bool)($res['success'] ?? false);
    }
    
    /**
     * Create a denormalized hiring record for admin reporting
     */
    private function createHiringRecord(int $appId): void {
        $app = $this->query(
            "SELECT a.*, j.title as job_title, j.company_id, j.recruiter_id,
                    u.full_name as candidate_name, c.name as company_name
             FROM job_applications a
             JOIN jobs j ON a.job_id = j.id
             JOIN users u ON a.jobseeker_id = u.id
             LEFT JOIN companies c ON j.company_id = c.id
             WHERE a.id = :aid AND a.deleted_at IS NULL",
            ['aid' => $appId]
        );
        
        if (empty($app)) return;
        $a = $app[0];
        
        // Avoid duplicate hiring records
        $existing = $this->query(
            "SELECT id FROM hiring_records WHERE application_id = :aid", ['aid' => $appId]
        );
        if (!empty($existing)) return;
        
        $this->execute(
            "INSERT INTO hiring_records 
                (application_id, candidate_id, company_id, job_id, recruiter_id,
                 candidate_name, company_name, job_title,
                 applied_date, shortlisted_date, interview_date, selected_date, hired_date,
                 offered_salary, status)
             VALUES
                (:app_id, :cand_id, :comp_id, :job_id, :rec_id,
                 :cand_name, :comp_name, :job_title,
                 :applied, :shortlisted, :interview, :selected, CURDATE(),
                 :salary, 'hired')",
            [
                'app_id'     => $appId,
                'cand_id'    => $a['jobseeker_id'],
                'comp_id'    => $a['company_id'],
                'job_id'     => $a['job_id'],
                'rec_id'     => $a['recruiter_id'] ?? null,
                'cand_name'  => $a['candidate_name'],
                'comp_name'  => $a['company_name'],
                'job_title'  => $a['job_title'],
                'applied'    => $a['applied_at'] ? date('Y-m-d', strtotime($a['applied_at'])) : date('Y-m-d'),
                'shortlisted'=> $a['shortlisted_at'] ? date('Y-m-d', strtotime($a['shortlisted_at'])) : null,
                'interview'  => $a['interview_at'] ? date('Y-m-d', strtotime($a['interview_at'])) : null,
                'selected'   => $a['selected_at'] ? date('Y-m-d', strtotime($a['selected_at'])) : null,
                'salary'     => $a['offered_salary'],
            ]
        );
    }
    
    /**
     * Get the full status history for an application
     */
    public function getStatusHistory(int $appId): array {
        return $this->query(
            "SELECT h.*, u.full_name as changed_by_name
             FROM application_status_history h
             JOIN users u ON h.changed_by = u.id
             WHERE h.application_id = :aid
             ORDER BY h.changed_at ASC",
            ['aid' => $appId]
        );
    }

    
    public function countByStatus(int $jobId): array {
        $sql = "SELECT status, COUNT(*) as cnt FROM job_applications WHERE job_id = :jid AND deleted_at IS NULL GROUP BY status";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['jid' => $jobId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) { $result[$row['status']] = (int) $row['cnt']; }
        return $result;
    }
    
    public function countBySeekerStatus(int $seekerId): array {
        $sql = "SELECT status, COUNT(*) as cnt FROM job_applications WHERE jobseeker_id = :sid AND deleted_at IS NULL GROUP BY status";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['sid' => $seekerId]);
        $result = [];
        foreach ($stmt->fetchAll() as $row) { $result[$row['status']] = (int) $row['cnt']; }
        return $result;
    }

    /**
     * Get paginated applications submitted to jobs owned by a recruiter.
     *
     * @return array{total: int, data: array}
     */
    public function getRecruiterApplicationsPage(int $recruiterId, int $page, int $perPage): array {
        $stmtTotal = $this->db->prepare("
            SELECT COUNT(*)
            FROM job_applications a
            JOIN jobs j ON j.id = a.job_id
            WHERE j.recruiter_id = ? AND j.deleted_at IS NULL AND a.deleted_at IS NULL
        ");
        $stmtTotal->execute([$recruiterId]);
        $total = (int)$stmtTotal->fetchColumn();

        $offset = max(0, ($page - 1) * $perPage);
        $stmt = $this->db->prepare("
            SELECT a.*, j.title as job_title, u.full_name as candidate_name, u.email as candidate_email
            FROM job_applications a
            JOIN jobs j ON j.id = a.job_id
            JOIN users u ON u.id = a.jobseeker_id
            WHERE j.recruiter_id = ? AND j.deleted_at IS NULL AND a.deleted_at IS NULL
            ORDER BY a.applied_at DESC
            LIMIT ? OFFSET ?
        ");
        $stmt->bindValue(1, $recruiterId, PDO::PARAM_INT);
        $stmt->bindValue(2, $perPage, PDO::PARAM_INT);
        $stmt->bindValue(3, $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'total' => $total,
            'data'  => $stmt->fetchAll(),
        ];
    }

    /**
     * Count how many applications by a candidate still reference a specific resume path.
     */
    public function countBySeekerResume(int $seekerId, string $resumePath): int {
        $normalized = ltrim(trim($resumePath), '/');
        if ($normalized === '') {
            return 0;
        }
        $base = basename($normalized);
        $candidates = array_values(array_unique(array_filter([$resumePath, $normalized, $base, 'resumes/' . $base])));
        $placeholders = implode(', ', array_fill(0, count($candidates), '?'));
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM job_applications WHERE jobseeker_id = ? AND resume_path IN ({$placeholders}) AND deleted_at IS NULL");
        $stmt->execute(array_merge([$seekerId], $candidates));
        return (int)$stmt->fetchColumn();
    }

    /**
     * Fetch a single application row verified to belong to the specified jobseeker.
     */
    public function findOwnedBySeeker(int $appId, int $seekerId): ?array {
        $stmt = $this->db->prepare("SELECT * FROM job_applications WHERE id = ? AND jobseeker_id = ? AND deleted_at IS NULL LIMIT 1");
        $stmt->execute([$appId, $seekerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Persist the proof-of-submission screenshot path for an application.
     */
    public function updateSubmissionScreenshot(int $appId, string $path): bool {
        $stmt = $this->db->prepare("UPDATE job_applications SET submission_screenshot_path = ? WHERE id = ? AND deleted_at IS NULL");
        return $stmt->execute([$path, $appId]);
    }

    /**
     * Filter a list of job IDs down to those a seeker has already applied to.
     *
     * @param array<int, int|string> $jobIds
     * @return array<int, int|string>
     */
    public function getAppliedJobIdsForSeeker(int $seekerId, array $jobIds): array {
        $cleanIds = array_values(array_filter(array_map('intval', $jobIds), static fn(int $id): bool => $id > 0));
        if ($seekerId <= 0 || empty($cleanIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db->prepare("SELECT job_id FROM job_applications WHERE jobseeker_id = ? AND deleted_at IS NULL AND job_id IN ({$placeholders})");
        $stmt->execute(array_merge([$seekerId], $cleanIds));
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
