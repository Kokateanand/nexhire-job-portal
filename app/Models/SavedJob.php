<?php
/**
 * NexHire - SavedJob Model
 */
class SavedJob extends Model {
    protected string $table = 'saved_jobs';
    
    protected array $fillable = [
        'jobseeker_id',
        'job_id',
        'saved_at',
    ];
    
    public function isSaved(int $seekerId, int $jobId): bool {
        return $this->count("jobseeker_id = :sid AND job_id = :jid", ['sid' => $seekerId, 'jid' => $jobId]) > 0;
    }
    
    public function saveJob(int $seekerId, int $jobId): void {
        if (!$this->isSaved($seekerId, $jobId)) {
            $this->create(['jobseeker_id' => $seekerId, 'job_id' => $jobId]);
        }
    }
    
    public function unsaveJob(int $seekerId, int $jobId): void {
        $this->execute("DELETE FROM saved_jobs WHERE jobseeker_id = :sid AND job_id = :jid", ['sid' => $seekerId, 'jid' => $jobId]);
    }
    
    public function getSavedByUser(int $seekerId, int $page = 1, ?int $perPage = null): array {
        $page = max(1, $page);
        $resolvedPerPage = $perPage ?? (function_exists('getItemsPerPage') ? getItemsPerPage() : (defined('ITEMS_PER_PAGE') ? (int)ITEMS_PER_PAGE : 6));
        $perPage = max(4, min(100, $resolvedPerPage));
        $offset = ($page - 1) * $perPage;
        $total = $this->count("jobseeker_id = :sid", ['sid' => $seekerId]);
        $totalPages = max(1, (int) ceil($total / $perPage));
        $limit = (int) $perPage;
        $safeOffset = (int) $offset;
        
        $sql = "SELECT s.id AS saved_id, s.job_id, s.jobseeker_id, s.saved_at,
                       j.id, j.title, j.slug, j.salary_min, j.salary_max, j.work_type, j.created_at as job_posted, j.status as job_status,
                       j.description, j.requirements, j.skills_required, j.qualification, j.experience_min, j.experience_max,
                       c.name as company_name, c.logo_path as company_logo, COALESCE(vl.name, tk.name, j.location_text) as city
                FROM saved_jobs s
                JOIN jobs j ON s.job_id = j.id
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                WHERE s.jobseeker_id = :sid
                ORDER BY s.saved_at DESC LIMIT :lim OFFSET :off";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':sid', $seekerId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $safeOffset, PDO::PARAM_INT);
        $stmt->execute();
        return [
            'data'         => $stmt->fetchAll(),
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1,
            'has_next'     => $page < $totalPages,
        ];
    }

    /**
     * Filter a list of job IDs down to those bookmarked by a seeker.
     *
     * @param array<int, int|string> $jobIds
     * @return array<int, int|string>
     */
    public function getSavedJobIdsForSeeker(int $seekerId, array $jobIds): array {
        $cleanIds = array_values(array_filter(array_map('intval', $jobIds), static fn(int $id): bool => $id > 0));
        if ($seekerId <= 0 || empty($cleanIds)) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db->prepare("SELECT job_id FROM saved_jobs WHERE jobseeker_id = ? AND job_id IN ({$placeholders})");
        $stmt->execute(array_merge([$seekerId], $cleanIds));
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
