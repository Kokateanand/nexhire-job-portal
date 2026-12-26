<?php
/**
 * NexHire - Seeker Registration Preference & Personalized Job Discovery Service
 *
 * Centralizes:
 * 1. Candidate work status, city/location resolution, and career preference persistence during registration
 * 2. Lightweight seeker preference context loading for /jobs & /seeker/dashboard
 * 3. Experience- & location-weighted SQL ranking (prioritizes relevant jobs without blocking applications)
 */

class SeekerPreferenceService {

    /** @var array<int, array|null> */
    private static array $contextCache = [];

    public static function clearContextCache(?int $userId = null): void {
        if ($userId === null) {
            self::$contextCache = [];
        } else {
            unset(self::$contextCache[$userId]);
        }
    }

    /**
     * Curated high-demand Indian city suggestions for quick 1-click onboarding
     */
    public static function getRegistrationSuggestedCities(): array {
        return [
            'New Delhi',
            'Bengaluru',
            'Mumbai',
            'Pune',
            'Chennai',
            'Hyderabad',
            'Gurugram',
            'Noida',
            'Ahmedabad',
            'Kolkata',
        ];
    }

    /**
     * Expand common Indian city spelling variants (e.g., Bengaluru <-> Bangalore)
     *
     * @return string[]
     */
    public static function getCityAliasPatterns(string $city): array {
        $clean = trim($city);
        if ($clean === '') {
            return [];
        }

        $lower = strtolower($clean);
        $baseStripped = trim((string)preg_replace('/\s+(urban|rural|suburban|city)$/i', '', $lower));
        $aliasGroups = [
            ['bengaluru', 'bangalore', 'bengaluru urban', 'bengaluru rural'],
            ['mumbai', 'mumbai city', 'mumbai suburban', 'bombay'],
            ['new delhi', 'delhi', 'central delhi', 'south delhi', 'east delhi', 'west delhi', 'north delhi', 'ncr'],
            ['gurugram', 'gurgaon'],
            ['noida', 'gautam buddha nagar', 'greater noida'],
            ['kolkata', 'calcutta'],
            ['chennai', 'madras'],
            ['pune'],
            ['hyderabad'],
            ['ahmedabad'],
        ];

        $tokens = [$clean];
        if ($baseStripped !== '' && $baseStripped !== $lower) {
            $tokens[] = $baseStripped;
        }
        foreach ($aliasGroups as $group) {
            if (in_array($lower, $group, true) || ($baseStripped !== '' && in_array($baseStripped, $group, true))) {
                foreach ($group as $variant) {
                    $tokens[] = $variant;
                }
            }
        }

        return array_values(array_unique(array_filter(array_map('trim', $tokens))));
    }

    /**
     * Resolve typed/suggested city to DB state_id & district_id when in India.
     */
    public static function resolveCityLocation(?PDO $db, string $city, bool $outsideIndia = false): array {
        $db = $db ?? getDB();
        $cleanCity = mb_substr(trim(strip_tags($city)), 0, 100);
        if ($outsideIndia) {
            return [
                'city'        => $cleanCity !== '' ? $cleanCity : null,
                'country'     => 'Outside India',
                'state_id'    => null,
                'state'       => null,
                'district_id' => null,
                'district'    => null,
            ];
        }

        $result = [
            'city'        => $cleanCity !== '' ? $cleanCity : null,
            'country'     => 'India',
            'state_id'    => null,
            'state'       => null,
            'district_id' => null,
            'district'    => null,
        ];

        if ($cleanCity === '') {
            return $result;
        }

        try {
            $aliases = self::getCityAliasPatterns($cleanCity);
            $placeholders = implode(',', array_fill(0, count($aliases), '?'));
            $lowerAliases = array_map('strtolower', $aliases);
            $params = array_merge([strtolower($cleanCity)], $lowerAliases);

            $stmt = $db->prepare("
                SELECT d.id AS district_id, d.name AS district_name, s.id AS state_id, s.name AS state_name
                FROM districts d
                JOIN states s ON d.state_id = s.id
                WHERE LOWER(d.name) IN ({$placeholders})
                ORDER BY
                    CASE
                        WHEN LOWER(d.name) = ? THEN 0
                        WHEN LOWER(d.name) LIKE '%urban%' OR LOWER(d.name) LIKE '%city%' THEN 1
                        WHEN LOWER(d.name) LIKE '%rural%' OR LOWER(d.name) LIKE '%suburban%' THEN 3
                        ELSE 2
                    END ASC,
                    LENGTH(d.name) ASC,
                    d.id ASC
                LIMIT 1
            ");
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                // Fallback partial prefix match against district name (preferring urban/city districts)
                $stmtLike = $db->prepare("
                    SELECT d.id AS district_id, d.name AS district_name, s.id AS state_id, s.name AS state_name
                    FROM districts d
                    JOIN states s ON d.state_id = s.id
                    WHERE LOWER(d.name) LIKE ?
                    ORDER BY
                        CASE
                            WHEN LOWER(d.name) LIKE '%urban%' OR LOWER(d.name) LIKE '%city%' THEN 0
                            WHEN LOWER(d.name) LIKE '%rural%' OR LOWER(d.name) LIKE '%suburban%' THEN 2
                            ELSE 1
                        END ASC,
                        LENGTH(d.name) ASC,
                        d.id ASC
                    LIMIT 1
                ");
                $stmtLike->execute([strtolower($cleanCity) . '%']);
                $row = $stmtLike->fetch(PDO::FETCH_ASSOC);
            }

            if ($row) {
                $result['district_id'] = (int)$row['district_id'];
                $result['district']    = $row['district_name'];
                $result['state_id']    = (int)$row['state_id'];
                $result['state']       = $row['state_name'];
            }
        } catch (\Throwable $e) {
            error_log('SeekerPreferenceService::resolveCityLocation error: ' . $e->getMessage());
        }

        return $result;
    }

    /**
     * Save structured work status, location, job preferences, and optional resume on candidate signup.
     */
    public static function applyRegistrationProfile(?PDO $db, int $userId, array $post, ?array $uploadedResume = null): array {
        $db = $db ?? getDB();
        $rawWorkStatus = strtolower(trim((string)($post['work_status'] ?? '')));
        $workStatus = in_array($rawWorkStatus, ['experienced', 'fresher'], true) ? $rawWorkStatus : '';

        $outsideIndia = isset($post['outside_india']) && (string)$post['outside_india'] === '1';
        $rawCity = trim((string)($post['current_city'] ?? ''));
        $loc = self::resolveCityLocation($db, $rawCity, $outsideIndia);

        $expYears = null;
        if ($workStatus === 'fresher') {
            $expYears = 0.0;
        } elseif ($workStatus === 'experienced') {
            $rawExp = $post['experience_years'] ?? '1';
            $parsedExp = is_numeric($rawExp) ? (float)$rawExp : 1.0;
            $expYears = round(max(0.5, min(40.0, $parsedExp)), 1);
        }

        // Preferred work mode (accepts DB enum or job work_type terms)
        $rawWorkMode = strtolower(trim((string)($post['work_mode_preference'] ?? 'any')));
        $workModeMap = [
            'remote'  => ['enum' => 'remote',  'list' => ['remote']],
            'hybrid'  => ['enum' => 'hybrid',  'list' => ['hybrid']],
            'onsite'  => ['enum' => 'on_site', 'list' => ['onsite']],
            'on_site' => ['enum' => 'on_site', 'list' => ['onsite']],
        ];
        $workModeEnum = $workModeMap[$rawWorkMode]['enum'] ?? 'any';
        $preferredWorkList = $workModeMap[$rawWorkMode]['list'] ?? [];

        // Initial job type preferences seeded cleanly by career track
        $preferredJobTypes = [];
        if ($workStatus === 'fresher') {
            $preferredJobTypes = ['full_time', 'internship'];
        } elseif ($workStatus === 'experienced') {
            $preferredJobTypes = ['full_time'];
        }

        // Validate optional preferred categories (max 5) against active DB categories
        $categoryIds = [];
        $rawCats = $post['preferred_categories'] ?? [];
        if (is_array($rawCats) && !empty($rawCats)) {
            $candidateIds = array_values(array_unique(array_filter(array_map('intval', $rawCats), fn($id) => $id > 0)));
            $candidateIds = array_slice($candidateIds, 0, 5);
            if (!empty($candidateIds)) {
                $in = implode(',', array_fill(0, count($candidateIds), '?'));
                $catStmt = $db->prepare("SELECT id FROM job_categories WHERE id IN ({$in}) AND is_active = 1");
                $catStmt->execute($candidateIds);
                $categoryIds = array_map('intval', $catStmt->fetchAll(PDO::FETCH_COLUMN));
            }
        }

        // Communication / notification preferences
        $updatesOptIn = !empty($post['job_updates_optin']) ? 1 : 0;
        $notifPrefs = [
            'email_jobs'      => $updatesOptIn,
            'email_apps'      => 1,
            'email_marketing' => $updatesOptIn,
        ];

        $profileData = [
            'user_id'                  => $userId,
            'city'                     => $loc['city'],
            'state'                    => $loc['state'],
            'state_id'                 => $loc['state_id'],
            'district'                 => $loc['district'],
            'district_id'              => $loc['district_id'],
            'country'                  => $loc['country'],
            'total_experience_years'   => $expYears,
            'preferred_locations'      => $loc['city'] !== null ? json_encode([$loc['city']], JSON_UNESCAPED_UNICODE) : null,
            'preferred_categories'     => !empty($categoryIds) ? json_encode($categoryIds) : null,
            'preferred_work_type'      => !empty($preferredWorkList) ? json_encode($preferredWorkList) : null,
            'work_mode_preference'     => $workModeEnum,
            'preferred_job_type'       => !empty($preferredJobTypes) ? json_encode($preferredJobTypes) : null,
            'availability_status'      => 'immediate',
            'is_actively_looking'      => 1,
            'is_visible_to_recruiters' => 1,
            'is_onboarded'             => ($workStatus !== '' || $loc['city'] !== null || !empty($categoryIds)) ? 1 : 0,
            'notification_preferences' => json_encode($notifPrefs, JSON_UNESCAPED_SLASHES),
        ];

        if (!empty($uploadedResume['path'])) {
            $profileData['resume_path'] = $uploadedResume['path'];
            $profileData['resume_original_name'] = $uploadedResume['original_name'] ?? basename($uploadedResume['path']);
        }

        $profileModel = new Profile();
        $profileModel->createOrUpdate($userId, $profileData);
        self::clearContextCache($userId);

        // Mirror preferred categories & initial job alert preferences (batched)
        if (!empty($categoryIds)) {
            $uniqueCids = array_values(array_unique(array_filter(array_map('intval', $categoryIds), static fn (int $v): bool => $v > 0)));
            if (!empty($uniqueCids)) {
                $phCat = implode(', ', array_fill(0, count($uniqueCids), '(?, ?, NOW())'));
                $catParams = [];
                foreach ($uniqueCids as $cidInt) {
                    $catParams[] = $userId;
                    $catParams[] = $cidInt;
                }
                $db->prepare("INSERT IGNORE INTO jobseeker_preferred_categories (user_id, category_id, created_at) VALUES {$phCat}")
                   ->execute($catParams);

                if ($updatesOptIn === 1) {
                    $existingAlertStmt = $db->prepare("SELECT category_id FROM job_alerts WHERE user_id = :uid AND category_id IS NOT NULL");
                    $existingAlertStmt->execute(['uid' => $userId]);
                    $existingAlertCats = array_flip(array_map('intval', $existingAlertStmt->fetchAll(PDO::FETCH_COLUMN) ?: []));
                    $missingCids = array_values(array_filter($uniqueCids, static fn (int $cid): bool => !isset($existingAlertCats[$cid])));
                    if (!empty($missingCids)) {
                        $alertWorkType = $preferredWorkList[0] ?? '';
                        $phAlert = implode(', ', array_fill(0, count($missingCids), "(?, ?, ?, ?, ?, 'daily', 1, NOW())"));
                        $alertParams = [];
                        foreach ($missingCids as $cidInt) {
                            array_push($alertParams, $userId, $cidInt, $loc['state_id'], $loc['district_id'], $alertWorkType);
                        }
                        $db->prepare("INSERT INTO job_alerts (user_id, category_id, state_id, district_id, work_type, frequency, is_active, created_at) VALUES {$phAlert}")
                           ->execute($alertParams);
                    }
                }
            }
        } elseif ($updatesOptIn === 1 && ($loc['state_id'] !== null || $loc['district_id'] !== null || $loc['city'] !== null || ($preferredWorkList[0] ?? '') !== '' || $workStatus !== '')) {
            // Create a profile-backed alert even if categories were left optional or user is Outside India
            $chkProfileAlert = $db->prepare("SELECT id FROM job_alerts WHERE user_id = :uid AND category_id IS NULL LIMIT 1");
            $chkProfileAlert->execute(['uid' => $userId]);
            if (!$chkProfileAlert->fetch()) {
                $alertIns = $db->prepare("INSERT INTO job_alerts (user_id, state_id, district_id, work_type, frequency, is_active, created_at) VALUES (:uid, :sid, :did, :wt, 'daily', 1, NOW())");
                $alertIns->execute([
                    'uid' => $userId,
                    'sid' => $loc['state_id'],
                    'did' => $loc['district_id'],
                    'wt'  => $preferredWorkList[0] ?? '',
                ]);
            }
        }

        return [
            'work_status'    => $workStatus,
            'exp_years'      => $expYears,
            'location'       => $loc,
            'category_ids'   => $categoryIds,
        ];
    }

    /**
     * Load lightweight seeker context for /jobs feed ranking and /seeker/dashboard.
     */
    public static function getSeekerContext(int $userId): ?array {
        if ($userId <= 0) {
            return null;
        }
        if (array_key_exists($userId, self::$contextCache)) {
            return self::$contextCache[$userId];
        }

        $db = getDB();
        $stmt = $db->prepare("
            SELECT id, city, district, district_id, state, state_id, country,
                   total_experience_years, preferred_locations, preferred_categories,
                   preferred_work_type, work_mode_preference, preferred_job_type,
                   notification_preferences, is_onboarded
            FROM jobseeker_profiles
            WHERE user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$profile) {
            return self::$contextCache[$userId] = null;
        }

        $profileId = (int)$profile['id'];
        $expCountStmt = $db->prepare("SELECT COUNT(*) FROM jobseeker_experience WHERE profile_id = ?");
        $expCountStmt->execute([$profileId]);
        $expRecords = (int)$expCountStmt->fetchColumn();

        $catStmt = $db->prepare("SELECT category_id FROM jobseeker_preferred_categories WHERE user_id = ?");
        $catStmt->execute([$userId]);
        $prefCatIds = array_map('intval', $catStmt->fetchAll(PDO::FETCH_COLUMN));

        if (empty($prefCatIds) && !empty($profile['preferred_categories'])) {
            $decodedCats = json_decode((string)$profile['preferred_categories'], true);
            if (is_array($decodedCats)) {
                $prefCatIds = array_values(array_filter(array_map('intval', $decodedCats)));
            }
        }

        $skillStmt = $db->prepare("SELECT skill_name FROM jobseeker_skills WHERE profile_id = ? LIMIT 10");
        $skillStmt->execute([$profileId]);
        $skills = array_values(array_filter(array_map('trim', $skillStmt->fetchAll(PDO::FETCH_COLUMN))));

        $blockedCompanyIds = [];
        try {
            $blkStmt = $db->prepare("SELECT company_id FROM blocked_companies WHERE user_id = ?");
            $blkStmt->execute([$userId]);
            $blockedCompanyIds = array_values(array_unique(array_filter(array_map('intval', $blkStmt->fetchAll(PDO::FETCH_COLUMN)))));
        } catch (\Throwable $e) {
            $blockedCompanyIds = [];
        }

        return self::$contextCache[$userId] = self::buildContextArray($userId, $profile, $expRecords, $prefCatIds, $skills, $blockedCompanyIds);
    }

    /**
     * Populate the per-request seeker context cache using data already fetched by a controller.
     */
    public static function primeSeekerContextFromProfile(
        int $userId,
        array $profile,
        array $skills = [],
        int $expRecords = 0,
        ?array $prefCatIds = null
    ): ?array {
        if ($userId <= 0) {
            return null;
        }
        if (array_key_exists($userId, self::$contextCache)) {
            return self::$contextCache[$userId];
        }

        $skillNames = [];
        foreach (array_slice($skills, 0, 10) as $sk) {
            $name = is_array($sk) ? trim((string)($sk['skill_name'] ?? '')) : trim((string)$sk);
            if ($name !== '') {
                $skillNames[] = $name;
            }
        }

        if ($prefCatIds === null) {
            $prefCatIds = [];
            if (!empty($profile['preferred_categories'])) {
                $decodedCats = json_decode((string)$profile['preferred_categories'], true);
                if (is_array($decodedCats)) {
                    $prefCatIds = array_values(array_filter(array_map('intval', $decodedCats)));
                }
            }
        } else {
            $prefCatIds = array_values(array_filter(array_map('intval', $prefCatIds)));
            if (empty($prefCatIds) && !empty($profile['preferred_categories'])) {
                $decodedCats = json_decode((string)$profile['preferred_categories'], true);
                if (is_array($decodedCats)) {
                    $prefCatIds = array_values(array_filter(array_map('intval', $decodedCats)));
                }
            }
        }

        return self::$contextCache[$userId] = self::buildContextArray($userId, $profile, max(0, $expRecords), $prefCatIds, $skillNames);
    }

    /**
     * Normalize seeker profile + signal arrays into the standard ranking context payload.
     */
    private static function buildContextArray(
        int $userId,
        array $profile,
        int $expRecords,
        array $prefCatIds,
        array $skills,
        array $blockedCompanyIds = []
    ): array {
        $expYears = isset($profile['total_experience_years'])
            ? (float)$profile['total_experience_years']
            : null;
        $isFresher = ($expYears === null && $expRecords === 0) || ($expYears !== null && $expYears <= 0.5 && $expRecords === 0);

        $workTypes = [];
        if (!empty($profile['preferred_work_type'])) {
            $wtParsed = json_decode((string)$profile['preferred_work_type'], true);
            $workTypes = is_array($wtParsed) ? $wtParsed : array_map('trim', explode(',', (string)$profile['preferred_work_type']));
        } elseif (!empty($profile['work_mode_preference']) && $profile['work_mode_preference'] !== 'any') {
            $workTypes = [$profile['work_mode_preference'] === 'on_site' ? 'onsite' : $profile['work_mode_preference']];
        }
        $workTypes = array_values(array_intersect(array_map('strtolower', $workTypes), ['remote', 'hybrid', 'onsite']));

        $jobTypes = [];
        if (!empty($profile['preferred_job_type'])) {
            $jtParsed = json_decode((string)$profile['preferred_job_type'], true);
            $jobTypes = is_array($jtParsed) ? $jtParsed : array_map('trim', explode(',', (string)$profile['preferred_job_type']));
        }
        $jobTypes = array_values(array_intersect(array_map('strtolower', $jobTypes), ['full_time', 'part_time', 'contract', 'internship', 'freelance']));

        $city = trim((string)($profile['city'] ?? ''));
        $notifPrefs = self::parseNotificationPreferences($profile['notification_preferences'] ?? null);
        $hasPersonalSignals = ($expYears !== null) || $city !== '' || !empty($prefCatIds) || !empty($workTypes) || !empty($skills);

        return [
            'user_id'            => $userId,
            'has_signals'        => $hasPersonalSignals,
            'is_fresher'         => $isFresher,
            'exp_years'          => $expYears ?? ($expRecords > 0 ? 1.0 : 0.0),
            'exp_declared'       => $expYears !== null,
            'exp_records'        => $expRecords,
            'city'               => $city,
            'city_aliases'       => self::getCityAliasPatterns($city),
            'district'           => trim((string)($profile['district'] ?? '')),
            'state'              => trim((string)($profile['state'] ?? '')),
            'country'            => trim((string)($profile['country'] ?? 'India')),
            'state_id'           => !empty($profile['state_id']) ? (int)$profile['state_id'] : null,
            'district_id'        => !empty($profile['district_id']) ? (int)$profile['district_id'] : null,
            'category_ids'       => $prefCatIds,
            'work_types'         => $workTypes,
            'work_mode_pref'     => trim((string)($profile['work_mode_preference'] ?? 'any')),
            'job_types'          => $jobTypes,
            'skills'              => $skills,
            'blocked_company_ids' => $blockedCompanyIds,
            'notification_prefs'  => $notifPrefs,
        ];
    }

    /**
     * Build a parameterized SQL relevance scoring expression for active jobs (`j` alias).
     * Never excludes rows; sorts highest-relevance jobs for the seeker's profile first.
     *
     * @return array{expr: string, params: array<string, mixed>}
     */
    public static function buildSeekerRankingClause(array $ctx, string $prefix = 'rk'): array {
        $terms = [];
        $params = [];

        if (!empty($ctx['is_fresher'])) {
            // Freshers see 0-1 yr, entry-level, internship, and open-experience jobs first
            $terms[] = "(CASE
                WHEN j.job_type = 'internship' OR j.experience_min IS NULL OR j.experience_min <= 0.5 THEN 55
                WHEN j.experience_min <= 1.5 THEN 30
                ELSE 0
            END)";
        } else {
            $exp = max(0.5, (float)($ctx['exp_years'] ?? 1.0));
            $params["{$prefix}_exp_exact_hi"] = $exp + 1.0;
            $params["{$prefix}_exp_low"] = max(0.0, $exp - 1.5);
            $params["{$prefix}_exp_hi1"] = $exp + 2.0;
            $params["{$prefix}_exp_hi2"] = $exp + 2.0;
            $terms[] = "(CASE
                WHEN (j.experience_min IS NULL OR j.experience_min <= :{$prefix}_exp_hi1)
                     AND (j.experience_max IS NULL OR j.experience_max >= :{$prefix}_exp_low)
                     AND (j.experience_min IS NULL OR j.experience_min <= :{$prefix}_exp_exact_hi) THEN 55
                WHEN j.experience_min IS NULL OR j.experience_min <= :{$prefix}_exp_hi2 THEN 25
                ELSE 0
            END)";
        }

        // Preferred categories boost
        if (!empty($ctx['category_ids'])) {
            $catChecks = [];
            foreach (array_slice($ctx['category_ids'], 0, 5) as $idx => $cid) {
                $pk = "{$prefix}_cat_{$idx}";
                $params[$pk] = (int)$cid;
                $catChecks[] = "j.category_id = :{$pk}";
            }
            if (!empty($catChecks)) {
                $terms[] = "(CASE WHEN (" . implode(' OR ', $catChecks) . ") THEN 30 ELSE 0 END)";
            }
        }

        // City / district / state location boost (with Indian city alias matching)
        $locChecks = [];
        if (!empty($ctx['district_id'])) {
            $params["{$prefix}_did"] = (int)$ctx['district_id'];
            $locChecks[] = "j.district_id = :{$prefix}_did";
        }
        if (!empty($ctx['city_aliases'])) {
            foreach (array_slice($ctx['city_aliases'], 0, 3) as $idx => $alias) {
                $likeVal = '%' . addcslashes(strtolower($alias), '%_\\') . '%';
                $pkC = "{$prefix}_city_c_{$idx}";
                $pkL = "{$prefix}_city_l_{$idx}";
                $params[$pkC] = $likeVal;
                $params[$pkL] = $likeVal;
                $locChecks[] = "(LOWER(COALESCE(j.city, '')) LIKE :{$pkC} OR LOWER(COALESCE(j.location_text, '')) LIKE :{$pkL})";
            }
        }
        if (!empty($locChecks)) {
            $stateFallback = '';
            if (!empty($ctx['state_id'])) {
                $params["{$prefix}_sid"] = (int)$ctx['state_id'];
                $stateFallback = "WHEN j.state_id = :{$prefix}_sid THEN 12 ";
            }
            $terms[] = "(CASE WHEN (" . implode(' OR ', $locChecks) . ") THEN 28 {$stateFallback}ELSE 0 END)";
        } elseif (!empty($ctx['state_id'])) {
            $params["{$prefix}_sid"] = (int)$ctx['state_id'];
            $terms[] = "(CASE WHEN j.state_id = :{$prefix}_sid THEN 16 ELSE 0 END)";
        }

        // Work mode preference boost
        if (!empty($ctx['work_types'])) {
            $wtChecks = [];
            foreach (array_slice($ctx['work_types'], 0, 3) as $idx => $wt) {
                $pk = "{$prefix}_wt_{$idx}";
                $params[$pk] = $wt;
                $wtChecks[] = "j.work_type = :{$pk}";
            }
            if (!empty($wtChecks)) {
                $terms[] = "(CASE WHEN (" . implode(' OR ', $wtChecks) . ") THEN 14 ELSE 0 END)";
            }
        }

        // Preferred job types boost
        if (!empty($ctx['job_types'])) {
            $jtChecks = [];
            foreach (array_slice($ctx['job_types'], 0, 3) as $idx => $jt) {
                $pk = "{$prefix}_jt_{$idx}";
                $params[$pk] = $jt;
                $jtChecks[] = "j.job_type = :{$pk}";
            }
            if (!empty($jtChecks)) {
                $terms[] = "(CASE WHEN (" . implode(' OR ', $jtChecks) . ") THEN 10 ELSE 0 END)";
            }
        }

        // Skills keyword boost (up to 4 top skills)
        if (!empty($ctx['skills'])) {
            $skChecks = [];
            foreach (array_slice($ctx['skills'], 0, 4) as $idx => $sk) {
                if (mb_strlen($sk) < 2) continue;
                $skVal = '%' . addcslashes(strtolower($sk), '%_\\') . '%';
                $pkT = "{$prefix}_sk_t_{$idx}";
                $pkR = "{$prefix}_sk_r_{$idx}";
                $params[$pkT] = $skVal;
                $params[$pkR] = $skVal;
                $skChecks[] = "(LOWER(j.title) LIKE :{$pkT} OR LOWER(COALESCE(j.skills_required, '')) LIKE :{$pkR})";
            }
            if (!empty($skChecks)) {
                $terms[] = "(CASE WHEN (" . implode(' OR ', $skChecks) . ") THEN 20 ELSE 0 END)";
            }
        }

        $expr = '(' . implode(' + ', $terms) . ')';
        return ['expr' => $expr, 'params' => $params];
    }

    /**
     * Fetch personalized recommended jobs for a seeker's dashboard.
     */
    public static function getRecommendedJobsForSeeker(int $userId, int $limit = 6): array {
        $limit = max(1, min(20, $limit));
        $ctx = self::getSeekerContext($userId);
        $jobModel = new Job();
        if (!$ctx) {
            $res = $jobModel->getActiveJobs(1, $limit, [
                'sort'             => 'latest',
                'viewer_seeker_id' => $userId,
            ]);
            return $res['data'] ?? [];
        }

        $res = $jobModel->getActiveJobs(1, $limit, [
            'sort'             => 'recommended',
            'seeker_context'   => $ctx,
            'viewer_seeker_id' => $userId,
        ]);

        return $res['data'] ?? [];
    }

    /**
     * Parse notification_preferences JSON safely with opt-in defaults.
     *
     * @return array{email_jobs:int, email_apps:int, email_marketing:int}
     */
    public static function parseNotificationPreferences(?string $json): array {
        $defaults = [
            'email_jobs'      => 1,
            'email_apps'      => 1,
            'email_marketing' => 0,
        ];
        if ($json === null || trim($json) === '') {
            return $defaults;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $defaults;
        }
        return [
            'email_jobs'      => isset($decoded['email_jobs']) ? ((int)$decoded['email_jobs'] === 0 ? 0 : 1) : 1,
            'email_apps'      => isset($decoded['email_apps']) ? ((int)$decoded['email_apps'] === 0 ? 0 : 1) : 1,
            'email_marketing' => !empty($decoded['email_marketing']) ? 1 : 0,
        ];
    }

    /**
     * Build lightweight seeker context directly from an already-fetched SQL row (avoids N+1 queries).
     */
    public static function buildContextFromJoinedRow(array $row, ?int $userId = null): ?array {
        $uid = $userId ?? (int)($row['user_id'] ?? $row['matched_user_id'] ?? 0);
        $hasProfile = array_key_exists('total_experience_years', $row)
            || array_key_exists('jp_city', $row)
            || array_key_exists('city', $row)
            || array_key_exists('preferred_work_type', $row)
            || array_key_exists('notification_preferences', $row);

        if (!$hasProfile && $uid > 0) {
            return self::getSeekerContext($uid);
        }

        $rawExp = $row['total_experience_years'] ?? null;
        $expDeclared = ($rawExp !== null && $rawExp !== '');
        $expYears = $expDeclared ? (float)$rawExp : null;
        $expRecords = (int)($row['exp_records'] ?? 0);
        $isFresher = $expDeclared && $expYears <= 0.5 && $expRecords === 0;

        $city = trim((string)($row['jp_city'] ?? $row['city'] ?? ''));
        $workRaw = $row['preferred_work_type'] ?? '';
        $workTypes = [];
        if ($workRaw !== '') {
            $parsed = json_decode((string)$workRaw, true);
            $workTypes = is_array($parsed) ? $parsed : array_map('trim', explode(',', (string)$workRaw));
        } elseif (!empty($row['work_mode_preference']) && $row['work_mode_preference'] !== 'any') {
            $workTypes = [$row['work_mode_preference'] === 'on_site' ? 'onsite' : $row['work_mode_preference']];
        }
        $workTypes = array_values(array_intersect(array_map('strtolower', $workTypes), ['remote', 'hybrid', 'onsite']));

        $jobRaw = $row['preferred_job_type'] ?? '';
        $jobTypes = [];
        if ($jobRaw !== '') {
            $parsed = json_decode((string)$jobRaw, true);
            $jobTypes = is_array($parsed) ? $parsed : array_map('trim', explode(',', (string)$jobRaw));
        }
        $jobTypes = array_values(array_intersect(array_map('strtolower', $jobTypes), ['full_time', 'part_time', 'contract', 'internship', 'freelance']));

        return [
            'user_id'            => $uid,
            'has_signals'        => $expDeclared || $city !== '' || !empty($workTypes),
            'is_fresher'         => $isFresher,
            'exp_years'          => $expYears ?? ($expRecords > 0 ? 1.0 : 0.0),
            'exp_declared'       => $expDeclared,
            'exp_records'        => $expRecords,
            'city'               => $city,
            'city_aliases'       => self::getCityAliasPatterns($city),
            'district'           => trim((string)($row['jp_district'] ?? $row['district'] ?? '')),
            'state'              => trim((string)($row['jp_state'] ?? $row['state'] ?? '')),
            'country'            => trim((string)($row['jp_country'] ?? $row['country'] ?? 'India')),
            'state_id'           => !empty($row['jp_state_id'] ?? $row['profile_state_id'] ?? null) ? (int)($row['jp_state_id'] ?? $row['profile_state_id']) : null,
            'district_id'        => !empty($row['jp_district_id'] ?? $row['profile_district_id'] ?? null) ? (int)($row['jp_district_id'] ?? $row['profile_district_id']) : null,
            'work_types'         => $workTypes,
            'work_mode_pref'     => trim((string)($row['work_mode_preference'] ?? 'any')),
            'job_types'          => $jobTypes,
            'notification_prefs' => self::parseNotificationPreferences($row['notification_preferences'] ?? null),
        ];
    }

    /**
     * Determine whether a job's experience range matches the candidate's declared career track.
     */
    public static function isExperienceCompatible(array $job, ?array $seekerCtx = null, bool $explicitOverride = false): bool {
        if ($explicitOverride || $seekerCtx === null || empty($seekerCtx['exp_declared'])) {
            return true;
        }

        $jobType = strtolower(trim((string)($job['job_type'] ?? '')));
        $expMinRaw = $job['experience_min'] ?? null;
        $expMaxRaw = $job['experience_max'] ?? null;
        $expMin = ($expMinRaw !== null && $expMinRaw !== '') ? (float)$expMinRaw : null;
        $expMax = ($expMaxRaw !== null && $expMaxRaw !== '') ? (float)$expMaxRaw : null;

        if (!empty($seekerCtx['is_fresher'])) {
            if ($jobType === 'internship' || $expMin === null || $expMin <= 1.5) {
                return true;
            }
            if ($expMin <= 2.0 && preg_match('/\b(fresher|entry|junior|jr\.?|trainee|intern|graduate|associate)\b/i', (string)($job['title'] ?? ''))) {
                return true;
            }
            return false;
        }

        $expYears = max(0.5, (float)($seekerCtx['exp_years'] ?? 1.0));
        if ($jobType === 'internship' && $expYears >= 2.0 && !in_array('internship', $seekerCtx['job_types'] ?? [], true)) {
            return false;
        }
        if ($expMin !== null && $expMin > ($expYears + 2.0)) {
            return false;
        }
        if ($expMax !== null && $expMax > 0.0 && $expMax < max(0.0, $expYears - 2.5)) {
            return false;
        }

        return true;
    }

    /**
     * Evaluate location compatibility across explicit district/state IDs, Indian city aliases, remote, and Outside India profiles.
     */
    public static function isLocationCompatibleForAlert(array $job, array $alert = [], ?array $seekerCtx = null): bool {
        $alertStateId = (int)($alert['state_id'] ?? 0);
        $alertDistId = (int)($alert['district_id'] ?? 0);
        $jobStateId = (int)($job['state_id'] ?? 0);
        $jobDistId = (int)($job['district_id'] ?? 0);
        $jobWorkType = strtolower(trim((string)($job['work_type'] ?? '')));

        $jobLocText = strtolower(trim(implode(' ', array_filter([
            (string)($job['city'] ?? ''),
            (string)($job['location_text'] ?? ''),
            (string)($job['loc_city'] ?? ''),
            (string)($job['loc_district'] ?? ''),
            (string)($job['loc_state'] ?? ''),
            (string)($job['loc_name'] ?? ''),
        ]))));

        $matchesAliasList = static function (array $aliases) use ($jobLocText): bool {
            if ($jobLocText === '' || empty($aliases)) {
                return false;
            }
            foreach ($aliases as $alias) {
                $token = strtolower(trim((string)$alias));
                if (mb_strlen($token) < 2) {
                    continue;
                }
                if (str_contains($jobLocText, $token)) {
                    return true;
                }
            }
            return false;
        };

        $seekerRemoteFriendly = $seekerCtx !== null && (in_array('remote', $seekerCtx['work_types'] ?? [], true) || (($seekerCtx['work_mode_pref'] ?? 'any') === 'remote'));
        $alertWantsRemote = strtolower(trim((string)($alert['work_type'] ?? ''))) === 'remote';

        if ($alertDistId > 0) {
            if ($jobDistId > 0) {
                return $jobDistId === $alertDistId;
            }
            $aliases = [];
            if (!empty($alert['district_name'])) {
                $aliases = array_merge($aliases, self::getCityAliasPatterns((string)$alert['district_name']));
            }
            if (empty($aliases) && $seekerCtx !== null && (int)($seekerCtx['district_id'] ?? 0) === $alertDistId && !empty($seekerCtx['city_aliases'])) {
                $aliases = array_merge($aliases, $seekerCtx['city_aliases']);
            }
            if ($matchesAliasList($aliases)) {
                return true;
            }
            if ($jobWorkType === 'remote' && ($alertWantsRemote || (empty($alert['work_type']) && $seekerRemoteFriendly))) {
                return true;
            }
            return false;
        }

        if ($alertStateId > 0) {
            if ($jobStateId > 0) {
                return $jobStateId === $alertStateId;
            }
            $aliases = [];
            if (!empty($alert['state_name'])) {
                $aliases[] = (string)$alert['state_name'];
            }
            if ($seekerCtx !== null && (int)($seekerCtx['state_id'] ?? 0) === $alertStateId && !empty($seekerCtx['city_aliases'])) {
                $aliases = array_merge($aliases, $seekerCtx['city_aliases']);
            }
            if ($matchesAliasList($aliases)) {
                return true;
            }
            if ($jobWorkType === 'remote' && ($alertWantsRemote || (empty($alert['work_type']) && $seekerRemoteFriendly))) {
                return true;
            }
            return false;
        }

        $isExplicitManualOverride = !empty($alert['keywords']) || !empty($alert['salary_min']) || !empty($alert['job_type']);
        if ($isExplicitManualOverride) {
            return true;
        }

        if ($seekerCtx !== null && trim((string)($seekerCtx['city'] ?? '')) !== '') {
            $seekerStrictlyNonRemote = !empty($seekerCtx['work_types']) && !in_array('remote', $seekerCtx['work_types'], true);
            if ($jobWorkType === 'remote' && !$seekerStrictlyNonRemote) {
                return true;
            }
            if (!empty($seekerCtx['district_id']) && $jobDistId > 0) {
                return $jobDistId === (int)$seekerCtx['district_id'];
            }
            if ($matchesAliasList($seekerCtx['city_aliases'] ?? [])) {
                return true;
            }
            return false;
        }

        return true;
    }

    /**
     * Unified matcher evaluating alert rules + seeker registration profile (location, experience, work mode, category).
     */
    public static function doesJobMatchAlertOrProfile(array $job, array $alert = [], ?array $seekerCtx = null): bool {
        if (($job['status'] ?? 'active') !== 'active') {
            return false;
        }
        $deadline = trim((string)($job['deadline'] ?? ''));
        if ($deadline !== '' && $deadline < date('Y-m-d')) {
            return false;
        }

        $seekerUid = (int)($seekerCtx['user_id'] ?? $alert['user_id'] ?? 0);
        if ($seekerUid > 0 && (int)($job['recruiter_id'] ?? 0) === $seekerUid) {
            return false;
        }
        if (!empty($seekerCtx['blocked_company_ids']) && !empty($job['company_id']) && in_array((int)$job['company_id'], $seekerCtx['blocked_company_ids'], true)) {
            return false;
        }

        $alertCatId = (int)($alert['category_id'] ?? 0);
        if ($alertCatId > 0 && (int)($job['category_id'] ?? 0) !== $alertCatId) {
            return false;
        }

        $alertSalaryMin = (float)($alert['salary_min'] ?? 0);
        if ($alertSalaryMin > 0) {
            $jobMax = (float)($job['salary_max'] ?? $job['salary_min'] ?? 0);
            $jobMin = (float)($job['salary_min'] ?? 0);
            if ($jobMax < $alertSalaryMin && $jobMin < $alertSalaryMin) {
                return false;
            }
        }

        $keywords = trim((string)($alert['keywords'] ?? ''));
        if ($keywords !== '') {
            $kwLower = strtolower($keywords);
            $haystack = strtolower(
                (string)($job['title'] ?? '') . ' ' .
                (string)($job['description'] ?? '') . ' ' .
                (string)($job['skills_required'] ?? '')
            );
            if (!str_contains($haystack, $kwLower)) {
                return false;
            }
        }

        $alertJobType = strtolower(trim((string)($alert['job_type'] ?? '')));
        if ($alertJobType !== '' && strtolower(trim((string)($job['job_type'] ?? ''))) !== $alertJobType) {
            return false;
        }

        $alertWorkType = strtolower(trim((string)($alert['work_type'] ?? '')));
        $jobWorkType = strtolower(trim((string)($job['work_type'] ?? '')));
        if ($alertWorkType !== '') {
            if ($jobWorkType !== $alertWorkType) {
                return false;
            }
        } elseif ($keywords === '' && $alertSalaryMin <= 0 && $seekerCtx !== null && !empty($seekerCtx['work_types'])) {
            // For profile-derived/auto alerts with no explicit alert work_type, respect chosen work mode track
            if ($jobWorkType !== '' && !in_array($jobWorkType, $seekerCtx['work_types'], true)) {
                return false;
            }
        }

        if (!self::isLocationCompatibleForAlert($job, $alert, $seekerCtx)) {
            return false;
        }

        $explicitOverride = ($keywords !== '' || $alertSalaryMin > 0 || $alertJobType !== '');
        if (!self::isExperienceCompatible($job, $seekerCtx, $explicitOverride)) {
            return false;
        }

        return true;
    }

    /**
     * Compute human-readable match badges explaining why a job fits the seeker's registration & alert choices.
     *
     * @return string[]
     */
    public static function getJobMatchBadges(array $job, ?array $seekerCtx): array {
        if (!$seekerCtx) {
            return [];
        }
        $badges = [];
        $expMin = ($job['experience_min'] !== null && $job['experience_min'] !== '') ? (float)$job['experience_min'] : null;

        if (!empty($seekerCtx['is_fresher'])) {
            if (($job['job_type'] ?? '') === 'internship' || $expMin === null || $expMin <= 1.5) {
                $badges[] = 'Fresher Friendly';
            }
        } elseif (!empty($seekerCtx['exp_declared']) && self::isExperienceCompatible($job, $seekerCtx, false)) {
            $badges[] = 'Experience Match';
        }

        $cityMatched = false;
        if (!empty($seekerCtx['city_aliases'])) {
            $locStr = strtolower((string)($job['city'] ?? '') . ' ' . (string)($job['location_text'] ?? ''));
            foreach ($seekerCtx['city_aliases'] as $alias) {
                if (mb_strlen($alias) >= 2 && str_contains($locStr, strtolower($alias))) {
                    $cityMatched = true;
                    break;
                }
            }
        }
        if ($cityMatched && !empty($seekerCtx['city'])) {
            $badges[] = $seekerCtx['city'];
        } elseif (($job['work_type'] ?? '') === 'remote') {
            $badges[] = 'Remote';
        }

        $jwt = strtolower(trim((string)($job['work_type'] ?? '')));
        if ($jwt !== '' && in_array($jwt, $seekerCtx['work_types'] ?? [], true) && !in_array(ucfirst($jwt), $badges, true)) {
            $badges[] = ucfirst($jwt);
        }

        if (!empty($job['category_id']) && in_array((int)$job['category_id'], $seekerCtx['category_ids'] ?? [], true) && !empty($job['category_name'])) {
            $badges[] = $job['category_name'];
        }

        return array_slice($badges, 0, 4);
    }

    /**
     * Evaluate live active jobs against a seeker's active alerts + registration profile.
     *
     * @return array{total_matches:int, jobs:array<int,array<string,mixed>>, alert_counts:array<int,int>, track_summary:array<string,mixed>}
     */
    public static function countMatchingJobsForUser(int $userId, int $limit = 6): array {
        $db = getDB();
        $ctx = self::getSeekerContext($userId);

        $alertsStmt = $db->prepare("
            SELECT ja.*, cat.name as category_name, st.name as state_name, dst.name as district_name
            FROM job_alerts ja
            LEFT JOIN job_categories cat ON ja.category_id = cat.id
            LEFT JOIN states st ON ja.state_id = st.id
            LEFT JOIN districts dst ON ja.district_id = dst.id
            WHERE ja.user_id = ?
            ORDER BY ja.created_at DESC
        ");
        $alertsStmt->execute([$userId]);
        $alerts = $alertsStmt->fetchAll(PDO::FETCH_ASSOC);

        // Load active non-expired jobs (bounded safely for Shared Hosting speed)
        $jobsSql = "
            SELECT j.*, c.name as company_name, cat.name as category_name,
                   st.name as loc_state, dst.name as loc_district,
                   COALESCE(NULLIF(j.city,''), vl.name, tk.name, dst.name, j.location_text) as loc_city
            FROM jobs j
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN job_categories cat ON j.category_id = cat.id
            LEFT JOIN states st ON j.state_id = st.id
            LEFT JOIN districts dst ON j.district_id = dst.id
            LEFT JOIN talukas tk ON j.taluka_id = tk.id
            LEFT JOIN villages vl ON j.village_id = vl.id
            WHERE j.status = 'active'
              AND (j.deadline IS NULL OR j.deadline >= CURDATE())
            ORDER BY j.created_at DESC
            LIMIT 400
        ";
        $activeJobs = $db->query($jobsSql)->fetchAll(PDO::FETCH_ASSOC);

        $alertCounts = [];
        $matchedJobMap = [];

        foreach ($alerts as $alert) {
            $aid = (int)$alert['id'];
            $alertCounts[$aid] = 0;
            foreach ($activeJobs as $job) {
                $mockCheckJob = $job;
                if (self::doesJobMatchAlertOrProfile($mockCheckJob, $alert, $ctx)) {
                    $alertCounts[$aid]++;
                    if (!empty($alert['is_active'])) {
                        $jid = (int)$job['id'];
                        if (!isset($matchedJobMap[$jid])) {
                            $job['match_badges'] = self::getJobMatchBadges($job, $ctx);
                            $matchedJobMap[$jid] = $job;
                        }
                    }
                }
            }
        }

        // Also include profile-preference track matches if user opted into categories/track without a matching alert row yet
        if ($ctx && (!empty($ctx['has_signals']) || !empty($ctx['category_ids']))) {
            $profileRules = !empty($ctx['category_ids'])
                ? array_map(fn($cid) => ['category_id' => $cid, 'state_id' => $ctx['state_id'], 'district_id' => $ctx['district_id']], $ctx['category_ids'])
                : [['state_id' => $ctx['state_id'], 'district_id' => $ctx['district_id']]];

            foreach ($activeJobs as $job) {
                $jid = (int)$job['id'];
                if (isset($matchedJobMap[$jid])) {
                    continue;
                }
                foreach ($profileRules as $rule) {
                    if (self::doesJobMatchAlertOrProfile($job, $rule, $ctx)) {
                        $job['match_badges'] = self::getJobMatchBadges($job, $ctx);
                        $matchedJobMap[$jid] = $job;
                        break;
                    }
                }
            }
        }

        $matchedList = array_values($matchedJobMap);
        $totalMatches = count($matchedList);

        return [
            'total_matches' => $totalMatches,
            'jobs'          => array_slice($matchedList, 0, max(1, min(20, $limit))),
            'alert_counts'  => $alertCounts,
            'track_summary' => [
                'is_fresher'   => !empty($ctx['is_fresher']),
                'exp_declared' => !empty($ctx['exp_declared']),
                'exp_years'    => (float)($ctx['exp_years'] ?? 0.0),
                'city'         => $ctx['city'] ?? '',
                'country'      => $ctx['country'] ?? 'India',
                'work_types'   => $ctx['work_types'] ?? [],
                'category_ids' => $ctx['category_ids'] ?? [],
                'email_jobs'   => (int)($ctx['notification_prefs']['email_jobs'] ?? 1),
            ],
        ];
    }

    /**
     * Dispatch an initial activation notification showing live job matches tailored to registration choices.
     */
    public static function sendInitialActivationMatchNotification(?PDO $db, int $userId): int {
        if ($userId <= 0 || !class_exists('Notification')) {
            return 0;
        }
        $db = $db ?? getDB();

        try {
            $ctx = self::getSeekerContext($userId);
            if (!$ctx) {
                return 0;
            }

            // Dedup if an activation job match notification was already created
            $dup = $db->prepare("
                SELECT id FROM notifications
                WHERE user_id = ? AND type = 'job_alert' AND title LIKE 'Tailored Matches%'
                LIMIT 1
            ");
            $dup->execute([$userId]);
            if ($dup->fetch()) {
                return 0;
            }

            $summary = self::countMatchingJobsForUser($userId, 5);
            $count = (int)$summary['total_matches'];
            $trackLabel = !empty($ctx['is_fresher'])
                ? 'Fresher'
                : (!empty($ctx['exp_declared']) ? rtrim(rtrim(number_format((float)$ctx['exp_years'], 1), '0'), '.') . ' yrs exp' : 'Your Profile');
            $locLabel = !empty($ctx['city']) ? $ctx['city'] : (!empty($ctx['country']) && $ctx['country'] !== 'India' ? $ctx['country'] : 'India');

            if ($count > 0) {
                $title = "Tailored Matches Ready: {$count} Jobs Found ({$trackLabel})";
                $msg = "Based on your {$trackLabel} · {$locLabel} preferences, {$count} active job" . ($count === 1 ? ' is' : 's are') . " open right now. Your alerts are active!";
                $targetUrl = function_exists('url') ? url('/jobs') : '/jobs';
            } else {
                $title = "Tailored Matches Armed ({$trackLabel} · {$locLabel})";
                $msg = "We'll alert you via notification bell and email as soon as matching {$trackLabel} roles go live in {$locLabel}.";
                $targetUrl = function_exists('url') ? url('/seeker/job-alerts') : '/seeker/job-alerts';
            }

            return (new Notification())->send(
                $userId,
                $title,
                $msg,
                'job_alert',
                $targetUrl,
                'fa-bolt'
            );
        } catch (\Throwable $e) {
            error_log('SeekerPreferenceService::sendInitialActivationMatchNotification error: ' . $e->getMessage());
            return 0;
        }
    }
}
