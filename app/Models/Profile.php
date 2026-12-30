<?php
class Profile extends Model {
    protected string $table = 'jobseeker_profiles';

    private const ENCRYPTED_PII_FIELDS = [
        'date_of_birth' => 'jobseeker_profiles.date_of_birth',
        'address'       => 'jobseeker_profiles.address',
    ];

    /**
     * Encrypt sensitive jobseeker PII fields before persistence.
     */
    private function encryptWriteData(array $data): array {
        foreach (self::ENCRYPTED_PII_FIELDS as $field => $aad) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            $data[$field] = \App\Core\Crypto::encryptField(
                $data[$field] !== null ? (string)$data[$field] : null,
                $aad,
                false
            );
        }
        return $data;
    }

    /**
     * Decrypt encrypted jobseeker PII fields on a profile row.
     */
    public static function decryptRecord(?array $row): ?array {
        return \App\Core\Crypto::decryptRow($row, self::ENCRYPTED_PII_FIELDS, false);
    }

    /**
     * Decrypt a list of jobseeker profile rows.
     */
    public static function decryptRecords(array $rows): array {
        return array_map([self::class, 'decryptRecord'], $rows);
    }

    protected function prepareWriteDataForPersistence(array $data): array {
        return $this->encryptWriteData($data);
    }

    protected function afterHydrateRecord(?array $row): ?array {
        return self::decryptRecord($row);
    }
    
    protected array $fillable = [
        'user_id',
        'date_of_birth',
        'gender',
        'address',
        'city',
        'district',
        'district_id',
        'taluka_id',
        'village_id',
        'state',
        'state_id',
        'country',
        'pincode',
        'current_company',
        'current_designation',
        'current_salary',
        'expected_salary',
        'total_experience_years',
        'resume_path',
        'resume_original_name',
        'portfolio_url',
        'linkedin_url',
        'github_url',
        'profile_headline',
        'profile_summary',
        'profile_completion',
        'is_actively_looking',
        'is_onboarded',
        'preferred_locations',
        'preferred_categories',
        'preferred_work_type',
        'notice_period',
        'willing_to_relocate',
        'work_mode_preference',
        'shift_preference',
        'availability_status',
        'is_visible_to_recruiters',
        'hide_contact_info',
        'preferred_job_type',
        'notification_preferences',
        'last_report_sent_at',
    ];
    
    public function getByUserId(int $userId): ?array {
        return $this->findBy('user_id', $userId);
    }
    
    public function findByUserId(int $userId): ?array {
        return $this->getByUserId($userId);
    }
    
    public function createOrUpdate(int $userId, array $data): void {
        $existing = $this->getByUserId($userId);
        if ($existing) {
            $this->update($existing['id'], $data);
        } else {
            $data['user_id'] = $userId;
            $this->create($data);
        }
    }
    
    public function calculateCompletion(int $userId): int {
        require_once __DIR__ . '/../Services/CandidateProfileService.php';
        $res = CandidateProfileService::calculateCompleteness($userId, true);
        return (int) ($res['score'] ?? 0);
    }
    
    public function getEducation(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_education WHERE profile_id = :pid ORDER BY year_of_passing DESC", ['pid' => $profileId]);
    }
    
    public function findEducationById(int $id, int $profileId): ?array {
        $rows = $this->query("SELECT * FROM jobseeker_education WHERE id = :id AND profile_id = :pid LIMIT 1", [
            'id' => $id,
            'pid' => $profileId
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    public function addEducation(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $stmt = $this->db->prepare("INSERT INTO jobseeker_education (profile_id, degree, field_of_study, institution, year_of_passing, percentage) VALUES (:profile_id, :degree, :field_of_study, :institution, :year_of_passing, :percentage)");
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function updateEducation(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['degree', 'field_of_study', 'institution', 'year_of_passing', 'percentage'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_education SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function hasDuplicateEducation(int $profileId, string $degree, ?string $field, string $institution, ?int $year, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM jobseeker_education 
                WHERE profile_id = :pid 
                  AND LOWER(TRIM(degree)) = LOWER(TRIM(:degree))
                  AND LOWER(TRIM(COALESCE(field_of_study, ''))) = LOWER(TRIM(:field))
                  AND LOWER(TRIM(institution)) = LOWER(TRIM(:institution))
                  AND (year_of_passing = :year OR (year_of_passing IS NULL AND :year_null = 1))";
        $params = [
            'pid' => $profileId,
            'degree' => $degree,
            'field' => $field ?? '',
            'institution' => $institution,
            'year' => $year ?? 0,
            'year_null' => $year === null ? 1 : 0,
        ];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }
    
    public function deleteEducation(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_education WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }
    
    public function getSkills(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_skills WHERE profile_id = :pid", ['pid' => $profileId]);
    }
    
    public function syncSkills(int $profileId, array $skills): void {
        // Find existing verified skills AND their assessment-awarded proficiency levels (A03-BUG-05)
        $existing = $this->query("SELECT skill_name, proficiency_level FROM jobseeker_skills WHERE profile_id = :pid AND is_verified = 1", ['pid' => $profileId]);
        $verifiedMap = [];
        foreach ($existing as $row) {
            $verifiedMap[strtolower((string)$row['skill_name'])] = strtolower((string)($row['proficiency_level'] ?? 'intermediate'));
        }
        
        $this->execute("DELETE FROM jobseeker_skills WHERE profile_id = :pid", ['pid' => $profileId]);
        $seen = [];
        $validLevels = ['beginner', 'intermediate', 'advanced', 'expert'];
        $placeholders = [];
        $params = [];

        foreach ($skills as $skill) {
            if (empty(trim($skill['name'] ?? ''))) continue;
            $name = trim($skill['name']);
            $lower = strtolower($name);
            if (isset($seen[$lower])) {
                continue; // Deduplicate case-insensitively
            }
            $seen[$lower] = true;
            $isVerified = array_key_exists($lower, $verifiedMap) ? 1 : 0;
            if ($isVerified) {
                $level = in_array($verifiedMap[$lower], $validLevels, true) ? $verifiedMap[$lower] : 'intermediate';
            } else {
                $level = strtolower(trim($skill['level'] ?? 'intermediate'));
                if (!in_array($level, $validLevels, true)) {
                    $level = 'intermediate';
                }
            }
            $placeholders[] = '(?, ?, ?, ?)';
            $params[] = $profileId;
            $params[] = mb_substr($name, 0, 100);
            $params[] = $level;
            $params[] = $isVerified;
        }

        if (!empty($placeholders)) {
            $sql = "INSERT INTO jobseeker_skills (profile_id, skill_name, proficiency_level, is_verified) VALUES " . implode(', ', $placeholders);
            $this->db->prepare($sql)->execute($params);
        }
    }
    
    public function getExperience(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_experience WHERE profile_id = :pid ORDER BY from_date DESC", ['pid' => $profileId]);
    }
    
    public function findExperienceById(int $id, int $profileId): ?array {
        $rows = $this->query("SELECT * FROM jobseeker_experience WHERE id = :id AND profile_id = :pid LIMIT 1", [
            'id' => $id,
            'pid' => $profileId
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    public function addExperience(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $stmt = $this->db->prepare("INSERT INTO jobseeker_experience (profile_id, company_name, designation, from_date, to_date, is_current, description) VALUES (:profile_id, :company_name, :designation, :from_date, :to_date, :is_current, :description)");
        $stmt->execute($data);
        return (int) $this->db->lastInsertId();
    }

    public function updateExperience(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['company_name', 'designation', 'from_date', 'to_date', 'is_current', 'description'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_experience SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function hasDuplicateExperience(int $profileId, string $company, string $designation, string $fromDate, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM jobseeker_experience 
                WHERE profile_id = :pid 
                  AND LOWER(TRIM(company_name)) = LOWER(TRIM(:company))
                  AND LOWER(TRIM(designation)) = LOWER(TRIM(:designation))
                  AND from_date = :from_date";
        $params = [
            'pid' => $profileId,
            'company' => $company,
            'designation' => $designation,
            'from_date' => $fromDate,
        ];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }
    
    public function deleteExperience(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_experience WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // PROJECTS MODULE
    // ==========================================

    public function getProjects(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_projects WHERE profile_id = :pid ORDER BY start_date DESC, id DESC", ['pid' => $profileId]);
    }

    public function findProjectById(int $id, int $profileId): ?array {
        $rows = $this->query("SELECT * FROM jobseeker_projects WHERE id = :id AND profile_id = :pid LIMIT 1", [
            'id' => $id,
            'pid' => $profileId
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    public function addProject(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $fields = ['profile_id', 'title', 'role', 'technologies', 'project_url', 'github_url', 'demo_url', 'start_date', 'end_date', 'is_ongoing', 'description'];
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $cols[] = "`{$f}`";
                $placeholders[] = ":{$f}";
                $params[$f] = $data[$f];
            }
        }
        $sql = "INSERT INTO jobseeker_projects (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function updateProject(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['title', 'role', 'technologies', 'project_url', 'github_url', 'demo_url', 'start_date', 'end_date', 'is_ongoing', 'description'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_projects SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function hasDuplicateProject(int $profileId, string $title, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM jobseeker_projects WHERE profile_id = :pid AND LOWER(TRIM(title)) = LOWER(TRIM(:title))";
        $params = ['pid' => $profileId, 'title' => $title];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    public function deleteProject(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_projects WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // CERTIFICATIONS MODULE
    // ==========================================

    public function getCertifications(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_certifications WHERE profile_id = :pid ORDER BY issue_date DESC, id DESC", ['pid' => $profileId]);
    }

    public function findCertificationById(int $id, int $profileId): ?array {
        $rows = $this->query("SELECT * FROM jobseeker_certifications WHERE id = :id AND profile_id = :pid LIMIT 1", [
            'id' => $id,
            'pid' => $profileId
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    public function addCertification(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $fields = ['profile_id', 'title', 'issuing_organization', 'issue_date', 'expiry_date', 'does_not_expire', 'credential_id', 'credential_url'];
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $cols[] = "`{$f}`";
                $placeholders[] = ":{$f}";
                $params[$f] = $data[$f];
            }
        }
        $sql = "INSERT INTO jobseeker_certifications (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function updateCertification(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['title', 'issuing_organization', 'issue_date', 'expiry_date', 'does_not_expire', 'credential_id', 'credential_url'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_certifications SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function hasDuplicateCertification(int $profileId, string $title, string $issuer, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM jobseeker_certifications 
                WHERE profile_id = :pid 
                  AND LOWER(TRIM(title)) = LOWER(TRIM(:title))
                  AND LOWER(TRIM(issuing_organization)) = LOWER(TRIM(:issuer))";
        $params = ['pid' => $profileId, 'title' => $title, 'issuer' => $issuer];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    public function deleteCertification(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_certifications WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // LANGUAGES MODULE
    // ==========================================

    public function getLanguages(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_languages WHERE profile_id = :pid ORDER BY language_name ASC", ['pid' => $profileId]);
    }

    public function addLanguage(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $fields = ['profile_id', 'language_name', 'can_read', 'can_write', 'can_speak', 'proficiency'];
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $cols[] = "`{$f}`";
                $placeholders[] = ":{$f}";
                $params[$f] = $data[$f];
            }
        }
        $sql = "INSERT INTO jobseeker_languages (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function updateLanguage(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['language_name', 'can_read', 'can_write', 'can_speak', 'proficiency'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_languages SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function hasDuplicateLanguage(int $profileId, string $languageName, ?int $excludeId = null): bool {
        $sql = "SELECT id FROM jobseeker_languages WHERE profile_id = :pid AND LOWER(TRIM(language_name)) = LOWER(TRIM(:lang))";
        $params = ['pid' => $profileId, 'lang' => $languageName];
        if ($excludeId !== null) {
            $sql .= " AND id != :exclude_id";
            $params['exclude_id'] = $excludeId;
        }
        $sql .= " LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetch();
    }

    public function deleteLanguage(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_languages WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // ACHIEVEMENTS MODULE
    // ==========================================

    public function getAchievements(int $profileId): array {
        return $this->query("SELECT * FROM jobseeker_achievements WHERE profile_id = :pid ORDER BY date_received DESC, id DESC", ['pid' => $profileId]);
    }

    public function findAchievementById(int $id, int $profileId): ?array {
        $rows = $this->query("SELECT * FROM jobseeker_achievements WHERE id = :id AND profile_id = :pid LIMIT 1", [
            'id' => $id,
            'pid' => $profileId
        ]);
        return !empty($rows) ? $rows[0] : null;
    }

    public function addAchievement(int $profileId, array $data): int {
        $data['profile_id'] = $profileId;
        $fields = ['profile_id', 'title', 'issuer', 'date_received', 'description'];
        $cols = [];
        $placeholders = [];
        $params = [];
        foreach ($fields as $f) {
            if (array_key_exists($f, $data)) {
                $cols[] = "`{$f}`";
                $placeholders[] = ":{$f}";
                $params[$f] = $data[$f];
            }
        }
        $sql = "INSERT INTO jobseeker_achievements (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $this->db->lastInsertId();
    }

    public function updateAchievement(int $id, int $profileId, array $data): bool {
        $fields = [];
        $params = ['id' => $id, 'pid' => $profileId];
        foreach (['title', 'issuer', 'date_received', 'description'] as $f) {
            if (array_key_exists($f, $data)) {
                $fields[] = "`{$f}` = :{$f}";
                $params[$f] = $data[$f];
            }
        }
        if (empty($fields)) {
            return false;
        }
        $sql = "UPDATE jobseeker_achievements SET " . implode(', ', $fields) . " WHERE id = :id AND profile_id = :pid";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute($params);
    }

    public function deleteAchievement(int $id, int $profileId): bool {
        $stmt = $this->db->prepare("DELETE FROM jobseeker_achievements WHERE id = :id AND profile_id = :pid");
        $stmt->execute(['id' => $id, 'pid' => $profileId]);
        return $stmt->rowCount() > 0;
    }

    // ==========================================
    // AGGREGATE CANDIDATE PROFILE
    // ==========================================

    public function getFullCandidateProfile(int $userId): ?array {
        $profile = $this->getByUserId($userId);
        if (!$profile) {
            return null;
        }

        $profileId = (int) $profile['id'];

        $userStmt = $this->db->prepare("SELECT id, full_name, email, mobile, profile_photo, profile_photo AS profile_picture, created_at FROM users WHERE id = ? LIMIT 1");
        $userStmt->execute([$userId]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        require_once __DIR__ . '/../Services/CandidateProfileService.php';
        $completeness = CandidateProfileService::calculateCompleteness($userId);

        return [
            'user'           => $user,
            'profile'        => $profile,
            'education'      => $this->getEducation($profileId),
            'experience'     => $this->getExperience($profileId),
            'skills'         => $this->getSkills($profileId),
            'projects'       => $this->getProjects($profileId),
            'certifications' => $this->getCertifications($profileId),
            'languages'      => $this->getLanguages($profileId),
            'achievements'   => $this->getAchievements($profileId),
            'completeness'   => $completeness,
        ];
    }

    /**
     * Resolve state and district names from master hierarchy tables with custom text fallbacks.
     */
    public function resolveStateAndDistrictNames(?int $stateId, ?int $districtId, string $customState = '', string $customDistrict = ''): array {
        $stateName = $customState;
        if ($stateId) {
            $stStmt = $this->db->prepare("SELECT name FROM states WHERE id = ? LIMIT 1");
            $stStmt->execute([$stateId]);
            $stRow = $stStmt->fetch();
            if ($stRow) {
                $stateName = (string)$stRow['name'];
            }
        }

        $districtName = $customDistrict;
        if ($districtId) {
            $dstStmt = $this->db->prepare("SELECT name FROM districts WHERE id = ? LIMIT 1");
            $dstStmt->execute([$districtId]);
            $dstRow = $dstStmt->fetch();
            if ($dstRow) {
                $districtName = (string)$dstRow['name'];
            }
        }

        return [
            'state'    => $stateName,
            'district' => $districtName,
        ];
    }

    /**
     * Lock the candidate profile row within an active transaction and return its updated_at timestamp.
     */
    public function lockUpdatedAtForUpdate(int $userId): ?string {
        $stmt = $this->db->prepare("SELECT updated_at FROM jobseeker_profiles WHERE user_id = ? LIMIT 1 FOR UPDATE");
        $stmt->execute([$userId]);
        $val = $stmt->fetchColumn();
        if ($val === false || $val === null || $val === '') {
            return null;
        }
        return (string)$val;
    }
}
