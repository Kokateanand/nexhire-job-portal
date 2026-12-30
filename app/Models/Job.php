<?php
require_once __DIR__ . '/../Core/Cache.php';
/**
 * NexHire - Job Model
 * All location data now comes from hierarchy tables (states/districts/talukas/villages)
 */
class Job extends Model {
    protected string $table = 'jobs';
    protected bool $softDelete = true;
    
    protected array $fillable = [
        'company_id',
        'recruiter_id',
        'title',
        'slug',
        'description',
        'source_url',
        'apply_url',
        'source_type',
        'bulk_import_id',
        'requirements',
        'responsibilities',
        'category_id',
        'location_text',
        'city',
        'pincode',
        'state_id',
        'district_id',
        'taluka_id',
        'village_id',
        'salary_min',
        'salary_max',
        'salary_display',
        'experience_min',
        'experience_max',
        'work_type',
        'job_type',
        'skills_required',
        'qualification',
        'vacancies',
        'status',
        'is_featured',
        'is_urgent',
        'deadline',
        'views_count',
        'applications_count',
        'approved_by',
        'approved_at',
        'client_company_name',
        'client_verified',
        'rejection_reason',
        'rejected_at',
        'whatsapp_number',
        'is_walk_in',
        'has_screening',
        'benefits',
    ];
    
    /**
     * Get active jobs with company info
     */
    public function getActiveJobs(int $page = 1, ?int $perPage = null, array $filters = []): array {
        $page = max(1, min(1000000, $page));
        $resolvedPerPage = $perPage ?? (function_exists('getItemsPerPage') ? getItemsPerPage() : (defined('ITEMS_PER_PAGE') ? (int)ITEMS_PER_PAGE : 6));
        $perPage = max(1, min(100, $resolvedPerPage));
        $conditions = [
            "j.status = 'active'",
            "j.deleted_at IS NULL",
            "(j.deadline IS NULL OR j.deadline >= CURDATE())",
            "(c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND c.status = 'active' AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')))",
            "(u.id IS NULL OR (u.deleted_at IS NULL AND u.status = 'active'))"
        ];
        $params = [];
        
        if (!empty($filters['search'])) {
            $searchTerm = trim((string)$filters['search']);
            $escapedLike = addcslashes($searchTerm, '%_\\');

            // Extract word tokens (letters/numbers, >= 2 chars) excluding noise words for safe MySQL BOOLEAN MODE
            $noiseWords = ['or', 'and', 'in', 'on', 'at', 'to', 'by', 'of', 'is', 'it', 'if', 'as', 'an'];
            preg_match_all('/[\p{L}\p{N}_]+/u', $searchTerm, $matches);
            $words = array_filter($matches[0], function($w) use ($noiseWords) {
                return mb_strlen($w) >= 2 && !in_array(strtolower($w), $noiseWords, true);
            });

            $isSqlite = false;
            try {
                $isSqlite = ($this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite');
            } catch (\Throwable $e) {
                $isSqlite = false;
            }

            if (!$isSqlite && !empty($words)) {
                $ftTokens = array_map(fn($w) => '+' . $w . '*', $words);
                $searchFt = implode(' ', $ftTokens);
                $conditions[] = "(MATCH(j.title, j.description, j.location_text) AGAINST(:search_ft IN BOOLEAN MODE) OR j.title LIKE :search OR j.slug LIKE :search_slug OR j.city LIKE :search_city OR c.name LIKE :search2 OR j.skills_required LIKE :search_skills)";
                $params['search_ft']     = $searchFt;
                $params['search']        = "%{$escapedLike}%";
                $params['search_slug']   = "%{$escapedLike}%";
                $params['search_city']   = "%{$escapedLike}%";
                $params['search2']       = "%{$escapedLike}%";
                $params['search_skills'] = "%{$escapedLike}%";
            } else {
                // If SQLite, or query has only punctuation, noise words, or short chars (e.g. "C++", "*", "@"), fallback to safe literal LIKE
                $conditions[] = "(j.title LIKE :search OR j.slug LIKE :search_slug OR j.description LIKE :search_desc OR j.location_text LIKE :search_loc OR j.city LIKE :search_city OR c.name LIKE :search2 OR j.skills_required LIKE :search_skills)";
                $params['search']        = "%{$escapedLike}%";
                $params['search_slug']   = "%{$escapedLike}%";
                $params['search_desc']   = "%{$escapedLike}%";
                $params['search_loc']    = "%{$escapedLike}%";
                $params['search_city']   = "%{$escapedLike}%";
                $params['search2']       = "%{$escapedLike}%";
                $params['search_skills'] = "%{$escapedLike}%";
            }
        }
        
        if (isset($filters['category_id']) && $filters['category_id'] !== '') {
            $catId = is_numeric($filters['category_id']) ? (int)$filters['category_id'] : -1;
            $conditions[] = "j.category_id = :cat";
            $params['cat'] = $catId;
        }
        
        // Location filter — use hierarchy (state_id / district_id) with text/city alias fallback for legacy/city-only rows
        if (isset($filters['state_id']) && $filters['state_id'] !== '') {
            if (is_numeric($filters['state_id'])) {
                $stateId = (int)$filters['state_id'];
                $lookupStateName = function () use ($stateId): string {
                    $stStmt = $this->db->prepare("SELECT name FROM states WHERE id = ? LIMIT 1");
                    $stStmt->execute([$stateId]);
                    return trim((string)($stStmt->fetchColumn() ?: ''));
                };
                $stName = class_exists('Cache')
                    ? (string)Cache::remember("state_name_{$stateId}", 3600, $lookupStateName)
                    : $lookupStateName();
                if ($stName !== '') {
                    $stLike = '%' . addcslashes(strtolower($stName), '%_\\') . '%';
                    $stateOr = ["j.state_id = :state_id"];
                    $params['state_id'] = $stateId;
                    $stateOr[] = "(j.state_id IS NULL AND (LOWER(COALESCE(j.location_text, '')) LIKE :st_loc_like OR LOWER(COALESCE(j.city, '')) LIKE :st_city_like))";
                    $params['st_loc_like'] = $stLike;
                    $params['st_city_like'] = $stLike;
                    // Also match city aliases belonging to districts in that state (e.g., Karnataka <-> Bangalore)
                    if (class_exists('SeekerPreferenceService')) {
                        $lookupDistrictNames = function () use ($stateId): array {
                            $distCheckStmt = $this->db->prepare("SELECT name FROM districts WHERE state_id = ? LIMIT 40");
                            $distCheckStmt->execute([$stateId]);
                            return $distCheckStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
                        };
                        $districtNames = class_exists('Cache')
                            ? (array)Cache::remember("state_district_names_{$stateId}", 3600, $lookupDistrictNames)
                            : $lookupDistrictNames();
                        $stateAliases = [];
                        foreach ($districtNames as $dNameRow) {
                            $dBase = strtolower(trim((string)preg_replace('/\s+(urban|rural|suburban|city)$/i', '', (string)$dNameRow)));
                            foreach (SeekerPreferenceService::getCityAliasPatterns($dBase) as $al) {
                                if (mb_strlen($al) >= 3) {
                                    $stateAliases[$al] = true;
                                }
                            }
                        }
                        if (!empty($stateAliases)) {
                            $alIdx = 0;
                            $alClauses = [];
                            foreach (array_keys($stateAliases) as $alToken) {
                                $pkc = "st_al_c_{$alIdx}";
                                $pkl = "st_al_l_{$alIdx}";
                                $alVal = '%' . addcslashes($alToken, '%_\\') . '%';
                                $params[$pkc] = $alVal;
                                $params[$pkl] = $alVal;
                                $alClauses[] = "LOWER(COALESCE(j.city, '')) LIKE :{$pkc} OR LOWER(COALESCE(j.location_text, '')) LIKE :{$pkl}";
                                $alIdx++;
                            }
                            $stateOr[] = "(j.state_id IS NULL AND (" . implode(' OR ', $alClauses) . "))";
                        }
                    }
                    $conditions[] = '(' . implode(' OR ', $stateOr) . ')';
                } else {
                    $conditions[] = "j.state_id = :state_id";
                    $params['state_id'] = $stateId;
                }
            } else {
                $conditions[] = "j.state_id = :state_id";
                $params['state_id'] = -1;
            }
        }
        if (isset($filters['district_id']) && $filters['district_id'] !== '') {
            if (is_numeric($filters['district_id'])) {
                $distId = (int)$filters['district_id'];
                $lookupDistName = function () use ($distId): string {
                    $dtStmt = $this->db->prepare("SELECT name FROM districts WHERE id = ? LIMIT 1");
                    $dtStmt->execute([$distId]);
                    return trim((string)($dtStmt->fetchColumn() ?: ''));
                };
                $dtName = class_exists('Cache')
                    ? (string)Cache::remember("district_name_{$distId}", 3600, $lookupDistName)
                    : $lookupDistName();
                $aliases = ($dtName !== '' && class_exists('SeekerPreferenceService'))
                    ? SeekerPreferenceService::getCityAliasPatterns($dtName)
                    : ($dtName !== '' ? [$dtName] : []);
                if (!empty($aliases)) {
                    $dtOr = ["j.district_id = :district_id"];
                    $params['district_id'] = $distId;
                    $alClauses = [];
                    foreach (array_slice($aliases, 0, 4) as $idx => $al) {
                        $pkc = "dt_al_c_{$idx}";
                        $pkl = "dt_al_l_{$idx}";
                        $alVal = '%' . addcslashes(strtolower($al), '%_\\') . '%';
                        $params[$pkc] = $alVal;
                        $params[$pkl] = $alVal;
                        $alClauses[] = "LOWER(COALESCE(j.city, '')) LIKE :{$pkc} OR LOWER(COALESCE(j.location_text, '')) LIKE :{$pkl}";
                    }
                    $dtOr[] = "(j.district_id IS NULL AND (" . implode(' OR ', $alClauses) . "))";
                    $conditions[] = '(' . implode(' OR ', $dtOr) . ')';
                } else {
                    $conditions[] = "j.district_id = :district_id";
                    $params['district_id'] = $distId;
                }
            } else {
                $conditions[] = "j.district_id = :district_id";
                $params['district_id'] = -1;
            }
        }
        
        if (!empty($filters['work_type'])) {
            $validWorkTypes = ['onsite', 'remote', 'hybrid'];
            $wType = strtolower(trim((string)$filters['work_type']));
            if (in_array($wType, $validWorkTypes, true)) {
                $conditions[] = "j.work_type = :wtype";
                $params['wtype'] = $wType;
            } else {
                $conditions[] = "1 = 0";
            }
        }
        
        if (!empty($filters['job_type'])) {
            $validJobTypes = ['full_time', 'part_time', 'contract', 'internship', 'freelance'];
            $jType = strtolower(trim((string)$filters['job_type']));
            if (in_array($jType, $validJobTypes, true)) {
                $conditions[] = "j.job_type = :jtype";
                $params['jtype'] = $jType;
            } else {
                $conditions[] = "1 = 0";
            }
        }
        
        if (isset($filters['salary_min']) && $filters['salary_min'] !== '') {
            if (is_numeric($filters['salary_min'])) {
                $conditions[] = "j.salary_max >= :smin";
                $params['smin'] = (float)$filters['salary_min'];
            } else {
                $conditions[] = "1 = 0";
            }
        }
        
        if (isset($filters['experience_max']) && $filters['experience_max'] !== '') {
            if (is_numeric($filters['experience_max']) && (float)$filters['experience_max'] >= 0) {
                $conditions[] = "(j.experience_min IS NULL OR j.experience_min <= :expmax)";
                $params['expmax'] = (float)$filters['experience_max'];
            } else {
                $conditions[] = "1 = 0";
            }
        }

        if (!empty($filters['education'])) {
            $edu = trim($filters['education']);
            // Safe parameterized lookup without ReDoS catastrophic backtracking risk
            $conditions[] = "(j.qualification = :edu_exact OR j.qualification LIKE :edu_wild OR j.requirements LIKE :edu_wild2)";
            $params['edu_exact'] = $edu;
            $params['edu_wild']  = "%{$edu}%";
            $params['edu_wild2'] = "%{$edu}%";
        }
        
        if (isset($filters['is_urgent']) && in_array(strtolower((string)$filters['is_urgent']), ['1', 'true', 'on', 'yes'], true)) {
            $conditions[] = "j.is_urgent = 1";
        }
        
        if (isset($filters['is_walk_in']) && in_array(strtolower((string)$filters['is_walk_in']), ['1', 'true', 'on', 'yes'], true)) {
            $conditions[] = "j.is_walk_in = 1";
        }
        
        if (!empty($filters['viewer_seeker_id']) && is_numeric($filters['viewer_seeker_id'])) {
            $conditions[] = "NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = :blocked_viewer_id AND bc.company_id = j.company_id)";
            $params['blocked_viewer_id'] = (int)$filters['viewer_seeker_id'];
        }

        // Support Keyset (cursor-based) pagination for high-scale deep pagination (50L users)
        if (!empty($filters['last_id']) && is_numeric($filters['last_id'])) {
            $conditions[] = "j.id < :last_id";
            $params['last_id'] = (int) $filters['last_id'];
            $offset = 0;
        } elseif (!empty($filters['cursor']) && is_numeric($filters['cursor'])) {
            $conditions[] = "j.id < :cursor";
            $params['cursor'] = (int) $filters['cursor'];
            $offset = 0;
        } else {
            $offset = max(0, ($page - 1) * $perPage);
        }

        $where = implode(' AND ', $conditions);
        
        // Count total
        $countSql = "SELECT COUNT(*) as total FROM jobs j LEFT JOIN companies c ON j.company_id = c.id LEFT JOIN users u ON j.recruiter_id = u.id WHERE {$where}";
        $countStmt = $this->db->prepare($countSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetch()['total'];
        $totalPages = (int) ceil($total / $perPage);
        
        // Get jobs
        $orderParams = [];
        if (($filters['sort'] ?? '') === 'recommended' && !empty($filters['seeker_context']) && is_array($filters['seeker_context'])) {
            $ranking = SeekerPreferenceService::buildSeekerRankingClause($filters['seeker_context'], 'rk');
            $orderParams = $ranking['params'];
            $orderBy = $ranking['expr'] . ' DESC, j.is_featured DESC, j.created_at DESC, j.id DESC';
        } else {
            $orderBy = match($filters['sort'] ?? 'latest') {
                'salary_high' => 'j.salary_max DESC, j.id DESC',
                'salary_low'  => 'j.salary_min IS NULL ASC, j.salary_min ASC, j.id DESC',
                default       => 'j.is_featured DESC, j.created_at DESC, j.id DESC',
            };
        }
        
        $sql = "SELECT j.id, j.title, j.slug, j.recruiter_id, j.company_id, j.category_id,
                       j.work_type, j.job_type, j.salary_min, j.salary_max,
                       j.experience_min, j.experience_max, j.qualification,
                       j.skills_required, j.skills_required as skills,
                       j.is_featured, j.is_urgent, j.is_walk_in, j.status, j.created_at, j.deadline,
                       LEFT(j.description, 300) as description,
                       c.name as company_name, c.slug as company_slug, c.logo_path as company_logo, c.is_verified as company_verified,
                       c.status as company_status, c.is_active as company_is_active,
                       cat.name as category_name,
                       st.name as state, dt.name as district,
                       COALESCE(NULLIF(j.city,''), vl.name, tk.name, dt.name, j.location_text) as city,
                       u.status as recruiter_status
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN users u ON j.recruiter_id = u.id
                LEFT JOIN job_categories cat ON j.category_id = cat.id
                LEFT JOIN states st ON j.state_id = st.id
                LEFT JOIN districts dt ON j.district_id = dt.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                WHERE {$where}
                ORDER BY {$orderBy}
                LIMIT :lim OFFSET :off";
        
        $stmt = $this->db->prepare($sql);
        foreach (array_merge($params, $orderParams) as $k => $v) {
            $stmt->bindValue(':' . ltrim((string)$k, ':'), $v);
        }
        $stmt->bindValue(':lim', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        // Batch-load approved company review aggregates for only this page's company IDs
        // instead of executing 2 correlated subqueries per row in the main SELECT.
        $companyIds = array_values(array_unique(array_filter(array_map(
            static fn(array $r): int => (int)($r['company_id'] ?? 0),
            $rows
        ))));
        $reviewAggByCompany = [];
        if (!empty($companyIds)) {
            $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
            $revStmt = $this->db->prepare(
                "SELECT company_id, ROUND(AVG(overall_rating), 1) AS rating, COUNT(*) AS reviews_count
                 FROM company_reviews
                 WHERE company_id IN ({$placeholders}) AND status = 'approved'
                 GROUP BY company_id"
            );
            $revStmt->execute($companyIds);
            foreach ($revStmt->fetchAll() as $agg) {
                $reviewAggByCompany[(int)$agg['company_id']] = [
                    'rating' => $agg['rating'] !== null ? (float)$agg['rating'] : null,
                    'count'  => (int)$agg['reviews_count'],
                ];
            }
        }
        foreach ($rows as &$row) {
            $cid = (int)($row['company_id'] ?? 0);
            $agg = $reviewAggByCompany[$cid] ?? null;
            $row['company_rating'] = $agg ? $agg['rating'] : null;
            $row['company_reviews_count'] = $agg ? $agg['count'] : 0;
        }
        unset($row);

        $lastRow = !empty($rows) ? end($rows) : null;
        
        return [
            'data'         => $rows,
            'jobs'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1 && $totalPages > 0,
            'has_next'     => $page < $totalPages,
            'next_cursor'  => $lastRow ? (int) $lastRow['id'] : null,
        ];
    }
    
    /**
     * Fetch a single job with full company, review aggregates, category, location hierarchy, and recruiter join.
     *
     * @param array<string, mixed> $params
     */
    private function findSingleJobWhere(string $whereClause, array $params): ?array {
        $sql = "SELECT j.*, c.name as company_name, c.slug as company_slug, c.logo_path as company_logo, c.website as company_website,
                       c.industry, c.employee_count, c.description as company_description, c.is_verified as company_verified,
                       c.company_document_status, c.status as company_status, c.is_active as company_is_active,
                       (SELECT ROUND(AVG(cr.overall_rating), 1) FROM company_reviews cr WHERE cr.company_id = c.id AND cr.status = 'approved') as company_rating,
                       (SELECT COUNT(*) FROM company_reviews cr WHERE cr.company_id = c.id AND cr.status = 'approved') as company_reviews_count,
                       cat.name as category_name,
                       st.name as state, dt.name as district,
                       COALESCE(vl.name, tk.name, j.location_text) as city,
                       u.full_name as recruiter_name,
                       u.status as recruiter_status
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN job_categories cat ON j.category_id = cat.id
                LEFT JOIN states st ON j.state_id = st.id
                LEFT JOIN districts dt ON j.district_id = dt.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                LEFT JOIN users u ON j.recruiter_id = u.id
                WHERE {$whereClause} LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Find a job by ID with full company and location hierarchy joined
     */
    public function findById(int $id): ?array {
        try {
            $sd = $this->resolveSoftDeleteClause('j');
            $where = "j.id = :id" . ($sd !== '' ? " AND {$sd}" : '');
            return $this->findSingleJobWhere($where, ['id' => $id]);
        } finally {
            $this->resetSoftDeleteScope();
        }
    }

    /**
     * Get job detail with company info
     */
    public function getJobBySlug(string $slug, bool $includeDeleted = false): ?array {
        $id = is_numeric($slug) ? (int)$slug : 0;
        $deletedCond = $includeDeleted ? '' : ' AND j.deleted_at IS NULL';
        $where = 'j.slug = :slug' . $deletedCond;
        $params = ['slug' => $slug];
        if ($id > 0) {
            $where = '(j.slug = :slug OR j.id = :id)' . $deletedCond;
            $params['id'] = $id;
        }
        return $this->findSingleJobWhere($where, $params);
    }
    
    /**
     * Increment view count (Unique session-tracked view)
     */
    public function incrementViews(int $jobId): void {
        if (!isset($_SESSION['viewed_jobs']) || !is_array($_SESSION['viewed_jobs'])) {
            $_SESSION['viewed_jobs'] = [];
        }
        if (!in_array($jobId, $_SESSION['viewed_jobs'], true)) {
            $_SESSION['viewed_jobs'][] = $jobId;
            $this->execute("UPDATE jobs SET views_count = views_count + 1 WHERE id = :id", ['id' => $jobId]);
        }
    }
    
    /**
     * Get jobs by recruiter (or shared company workspace for active team members)
     */
    public function getByRecruiter(int $recruiterId, int $page = 1, ?int $perPage = null): array {
        $page = max(1, $page);
        $resolvedPerPage = $perPage ?? (function_exists('getItemsPerPage') ? getItemsPerPage() : (defined('ITEMS_PER_PAGE') ? (int)ITEMS_PER_PAGE : 6));
        $perPage = max(1, min(100000, $resolvedPerPage));
        $offset = ($page - 1) * $perPage;

        $companyId = 0;
        if (class_exists('TeamAccessService') && TeamAccessService::isEnabled()) {
            $ctx = TeamAccessService::getMemberContext($recruiterId);
            if ($ctx && !empty($ctx['company_id'])) {
                $companyId = (int)$ctx['company_id'];
            }
        }

        if ($companyId > 0) {
            $countSql = "SELECT COUNT(*) as total FROM jobs WHERE (recruiter_id = :rid OR company_id = :cid) AND deleted_at IS NULL";
            $cStmt = $this->db->prepare($countSql);
            $cStmt->execute(['rid' => $recruiterId, 'cid' => $companyId]);
        } else {
            $countSql = "SELECT COUNT(*) as total FROM jobs WHERE recruiter_id = :rid AND deleted_at IS NULL";
            $cStmt = $this->db->prepare($countSql);
            $cStmt->execute(['rid' => $recruiterId]);
        }
        $total = (int) $cStmt->fetch()['total'];
        $totalPages = (int) ceil($total / $perPage);

        $whereOwner = $companyId > 0 ? "(j.recruiter_id = :rid OR j.company_id = :cid) AND j.deleted_at IS NULL" : "j.recruiter_id = :rid AND j.deleted_at IS NULL";
        $sql = "SELECT j.*, c.name as company_name, c.slug as company_slug, c.logo_path as company_logo,
                       st.name as state, dt.name as district,
                       COALESCE(vl.name, tk.name, j.location_text) as city
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN states st ON j.state_id = st.id
                LEFT JOIN districts dt ON j.district_id = dt.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                WHERE {$whereOwner}
                ORDER BY j.created_at DESC
                LIMIT :lim OFFSET :off";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':rid', $recruiterId, PDO::PARAM_INT);
        if ($companyId > 0) {
            $stmt->bindValue(':cid', $companyId, PDO::PARAM_INT);
        }
        $stmt->bindValue(':lim', (int)$perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'total_pages'  => $totalPages,
            'has_prev'     => $page > 1 && $totalPages > 0,
            'has_next'     => $page < $totalPages,
        ];
    }
    
    /**
     * Invalidate cached featured and latest job listings
     */
    public static function invalidateJobCaches(): void {
        foreach ([6, 8, 10, 12, 16, 20, 24, 50, 100] as $lim) {
            Cache::forget("jobs_featured_{$lim}");
            Cache::forget("jobs_latest_{$lim}");
        }
        Cache::forget('jobs_active_count');
    }

    /**
     * Get featured jobs
     */
    public function getFeatured(int $limit = 6): array {
        $limit = max(1, (int) $limit);
        return Cache::remember("jobs_featured_{$limit}", 60, function() use ($limit) {
            $sql = "SELECT j.*, c.name as company_name, c.slug as company_slug, c.logo_path as company_logo, c.is_verified as company_verified,
                           st.name as state, dt.name as district,
                           COALESCE(vl.name, tk.name, j.location_text) as city
                    FROM jobs j
                    LEFT JOIN companies c ON j.company_id = c.id
                    LEFT JOIN users u ON j.recruiter_id = u.id
                    LEFT JOIN states st ON j.state_id = st.id
                    LEFT JOIN districts dt ON j.district_id = dt.id
                    LEFT JOIN talukas tk ON j.taluka_id = tk.id
                    LEFT JOIN villages vl ON j.village_id = vl.id
                    WHERE j.status = 'active' AND j.is_featured = 1 AND j.deleted_at IS NULL
                      AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                      AND (u.id IS NULL OR (u.deleted_at IS NULL AND u.status = 'active'))
                      AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')))
                    ORDER BY j.created_at DESC LIMIT :lim";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        });
    }
    
    /**
     * Get latest jobs
     */
    public function getLatest(int $limit = 8): array {
        $limit = max(1, (int) $limit);
        return Cache::remember("jobs_latest_{$limit}", 60, function() use ($limit) {
            $sql = "SELECT j.*, c.name as company_name, c.slug as company_slug, c.logo_path as company_logo, c.is_verified as company_verified,
                           st.name as state, dt.name as district,
                           COALESCE(vl.name, tk.name, j.location_text) as city
                    FROM jobs j
                    LEFT JOIN companies c ON j.company_id = c.id
                    LEFT JOIN users u ON j.recruiter_id = u.id
                    LEFT JOIN states st ON j.state_id = st.id
                    LEFT JOIN districts dt ON j.district_id = dt.id
                    LEFT JOIN talukas tk ON j.taluka_id = tk.id
                    LEFT JOIN villages vl ON j.village_id = vl.id
                    WHERE j.status = 'active' AND j.deleted_at IS NULL
                      AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                      AND (u.id IS NULL OR (u.deleted_at IS NULL AND u.status = 'active'))
                      AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')))
                    ORDER BY j.created_at DESC LIMIT :lim";
            $stmt = $this->db->prepare($sql);
            $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        });
    }
    
    /**
     * Get related jobs
     */
    public function getRelated(int $jobId, int $categoryId, int $limit = 4): array {
        $limit = max(1, (int) $limit);
        $sql = "SELECT j.*, c.name as company_name, c.slug as company_slug, c.logo_path as company_logo,
                       st.name as state, dt.name as district,
                       COALESCE(vl.name, tk.name, j.location_text) as city
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                LEFT JOIN users u ON j.recruiter_id = u.id
                LEFT JOIN states st ON j.state_id = st.id
                LEFT JOIN districts dt ON j.district_id = dt.id
                LEFT JOIN talukas tk ON j.taluka_id = tk.id
                LEFT JOIN villages vl ON j.village_id = vl.id
                WHERE j.status = 'active' AND j.id != :jid AND j.category_id = :cat AND j.deleted_at IS NULL
                  AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                  AND (u.id IS NULL OR (u.deleted_at IS NULL AND u.status = 'active'))
                  AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected')))
                ORDER BY j.created_at DESC LIMIT :lim";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':jid', $jobId, PDO::PARAM_INT);
        $stmt->bindValue(':cat', $categoryId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Count active non-expired jobs
     */
    public function countActive(): int {
        return $this->count("status = 'active' AND (deadline IS NULL OR deadline >= CURDATE())");
    }

    /**
     * Search active jobs with filters (alias for getActiveJobs)
     */
    public function search(array $filters = [], int $page = 1, int $perPage = 20): array {
        return $this->getActiveJobs($page, $perPage, $filters);
    }

    /**
     * Fetch ordered screening questions configured for a job listing.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getScreeningQuestions(int $jobId): array {
        return $this->query(
            "SELECT * FROM screening_questions WHERE job_id = :jid ORDER BY sort_order ASC, id ASC",
            ['jid' => $jobId]
        );
    }

    /**
     * Fetch active job title and company name autocomplete suggestions for public search.
     *
     * @return array{titles: array<int, string>, companies: array<int, array<string, mixed>>}
     */
    public function getAutocompleteSuggestions(string $query, int $viewerSeekerId = 0): array {
        $escapedQ = addcslashes($query, '%_\\');
        $likeVal = '%' . $escapedQ . '%';
        $prefixVal = $escapedQ . '%';
        if ($viewerSeekerId === 0 && class_exists('Session') && Session::isLoggedIn() && Session::isRole(ROLE_JOBSEEKER)) {
            $viewerSeekerId = (int)Session::userId();
        }
        $blockedClause = $viewerSeekerId > 0
            ? " AND NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = ? AND bc.company_id = j.company_id)"
            : "";
        $sqlTitles = "
            SELECT DISTINCT j.title FROM jobs j
            LEFT JOIN companies c ON j.company_id = c.id
            WHERE j.status = 'active' AND j.deleted_at IS NULL
              AND (j.deadline IS NULL OR j.deadline >= CURDATE())
              AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND c.status = 'active' AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected'))){$blockedClause}
              AND j.title LIKE ? ESCAPE '\\\\'
            ORDER BY (CASE WHEN LOWER(j.title) LIKE LOWER(?) ESCAPE '\\\\' THEN 1 ELSE 2 END) ASC, j.title ASC
            LIMIT 7
        ";
        $stmt = $this->db->prepare($sqlTitles);
        $titleParams = $viewerSeekerId > 0 ? [$viewerSeekerId, $likeVal, $prefixVal] : [$likeVal, $prefixVal];
        $stmt->execute($titleParams);
        $rawTitles = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $titles = [];
        foreach ($rawTitles as $t) {
            $cleaned = trim((string)preg_replace('/\s+/', ' ', (string)$t));
            if ($cleaned !== '' && !in_array($cleaned, $titles, true)) {
                $titles[] = $cleaned;
            }
        }

        $compBlocked = $viewerSeekerId > 0
            ? " AND NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = ? AND bc.company_id = companies.id)"
            : "";
        $stmtComp = $this->db->prepare("
            SELECT name, slug FROM companies
            WHERE status = 'active' AND is_active = 1 AND deleted_at IS NULL{$compBlocked} AND name LIKE ? ESCAPE '\\\\'
            ORDER BY (CASE WHEN LOWER(name) LIKE LOWER(?) ESCAPE '\\\\' THEN 1 ELSE 2 END) ASC, name ASC
            LIMIT 4
        ");
        $compParams = $viewerSeekerId > 0 ? [$viewerSeekerId, $likeVal, $prefixVal] : [$likeVal, $prefixVal];
        $stmtComp->execute($compParams);
        $rawCompanies = $stmtComp->fetchAll(PDO::FETCH_ASSOC);
        $companies = [];
        foreach ($rawCompanies as $c) {
            $c['name'] = trim((string)preg_replace('/\s+/', ' ', (string)$c['name']));
            $companies[] = $c;
        }

        return [
            'titles'    => $titles,
            'companies' => $companies,
        ];
    }
}
