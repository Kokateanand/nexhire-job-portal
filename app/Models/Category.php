<?php
/**
 * NexHire - Category Model
 */
class Category extends Model {
    protected string $table = 'job_categories';
    
    protected array $fillable = [
        'name',
        'slug',
        'icon',
        'parent_id',
        'sort_order',
        'is_active',
    ];
    
    /**
     * Get active job categories with active job count (optimized single-pass join)
     */
    public function getActive(): array {
        $fetch = function (): array {
            return $this->query("
                SELECT jc.*, COUNT(j.id) as job_count 
                FROM job_categories jc 
                LEFT JOIN jobs j
                    ON j.category_id = jc.id
                   AND j.status = 'active'
                   AND j.deleted_at IS NULL
                   AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                   AND (
                       j.company_id IS NULL
                       OR EXISTS (
                           SELECT 1 FROM companies c
                           WHERE c.id = j.company_id
                             AND c.deleted_at IS NULL
                             AND c.is_active = 1
                             AND c.status = 'active'
                             AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')
                       )
                   )
                   AND (
                       j.recruiter_id IS NULL
                       OR EXISTS (
                           SELECT 1 FROM users u
                           WHERE u.id = j.recruiter_id
                             AND u.deleted_at IS NULL
                             AND u.status = 'active'
                       )
                   )
                WHERE jc.is_active = 1 
                GROUP BY jc.id 
                ORDER BY jc.sort_order ASC
            ");
        };
        if (class_exists('Cache')) {
            return Cache::remember('active_categories_with_counts', 180, $fetch, ['categories', 'jobs']);
        }
        return $fetch();
    }

    /**
     * Count active job categories
     */
    public function countActive(): int {
        return $this->count("is_active = 1");
    }

    /**
     * Fetch active job categories with active jobs_count ordered for API responses
     */
    public function getActiveApiList(): array {
        $fetch = function (): array {
            return $this->query("
                SELECT id, name, slug, icon, (
                    SELECT COUNT(*) FROM jobs j
                    WHERE j.category_id = jc.id
                      AND j.status = 'active'
                      AND j.deleted_at IS NULL
                      AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                      AND (
                          j.company_id IS NULL
                          OR EXISTS (
                              SELECT 1 FROM companies c
                              WHERE c.id = j.company_id
                                AND c.deleted_at IS NULL
                                AND c.is_active = 1
                                AND c.status = 'active'
                                AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')
                          )
                      )
                      AND (
                          j.recruiter_id IS NULL
                          OR EXISTS (
                              SELECT 1 FROM users u
                              WHERE u.id = j.recruiter_id
                                AND u.deleted_at IS NULL
                                AND u.status = 'active'
                          )
                      )
                ) as jobs_count
                FROM job_categories jc
                WHERE is_active = 1
                ORDER BY sort_order ASC, name ASC
            ");
        };
        if (class_exists('Cache')) {
            return Cache::remember('active_categories_api_list', 180, $fetch, ['categories', 'jobs']);
        }
        return $fetch();
    }

    /**
     * Check whether another category already uses the same slug or name.
     */
    public function existsDuplicate(string $slug, string $name, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM {$this->table} WHERE (slug = ? OR LOWER(name) = LOWER(?))";
        $params = [$slug, $name];
        if ($excludeId !== null && $excludeId > 0) {
            $sql .= " AND id != ?";
            $params[] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }
}
