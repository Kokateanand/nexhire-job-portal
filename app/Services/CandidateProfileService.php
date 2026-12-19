<?php
/**
 * NexHire - Candidate Profile Subsystem Service
 *
 * Provides core business logic for Jobseeker Candidate Profiles:
 * 1. Fair & Dynamic Profile Completeness Engine (Fair to freshers, max 100%, actionable missing tips)
 * 2. Strict URL validation (Anti-SSRF, scheme validation, private IP blocking)
 * 3. Date chronology and range validation
 * 4. Text and rich content sanitization
 * 5. Safe recruiter representation & contact privacy masking
 */

require_once __DIR__ . '/../Config/database.php';

class CandidateProfileService {

    /**
     * Clear completeness cache for a candidate
     */
    public static function clearCompletenessCache(int $userId): void {
        if (!class_exists('Cache')) {
            require_once dirname(__DIR__) . '/Core/Cache.php';
        }
        Cache::forget("candidate_completeness_{$userId}");
    }

    /**
     * Alias for clearCompletenessCache
     */
    public static function invalidateCompletenessCache(int $userId): void {
        self::clearCompletenessCache($userId);
    }

    /**
     * Calculate dynamic profile completeness score and section breakdown.
     * Guaranteed 0-100% range, perfectly fair to both experienced candidates and freshers.
     *
     * @param int $userId
     * @param bool $forceRefresh
     * @return array
     */
    public static function calculateCompleteness(int $userId, bool $forceRefresh = false): array {
        if (!class_exists('Cache')) {
            require_once dirname(__DIR__) . '/Core/Cache.php';
        }
        $cacheKey = "candidate_completeness_{$userId}";
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if ($cached !== null && is_array($cached)) {
                return $cached;
            }
        }

        $db = getDB();

        // 1. Fetch profile & user details
        $stmt = $db->prepare("
            SELECT p.*, u.full_name, u.email, u.mobile, u.profile_photo 
            FROM jobseeker_profiles p
            JOIN users u ON u.id = p.user_id
            WHERE p.user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($profile) {
            $profile = \App\Core\Crypto::decryptRow($profile, [
                'mobile'        => 'users.mobile',
                'date_of_birth' => 'jobseeker_profiles.date_of_birth',
                'address'       => 'jobseeker_profiles.address',
            ], false);
        }

        if (!$profile) {
            $emptyRes = [
                'score'       => 0,
                'is_fresher'  => true,
                'sections'    => [],
                'missing'     => [
                    [
                        'key'         => 'basic_profile',
                        'title'       => 'Create Your Profile',
                        'description' => 'Complete basic information to start applying for jobs.',
                        'tab'         => 'personal',
                        'points'      => 20
                    ]
                ]
            ];
            Cache::set($cacheKey, $emptyRes, 300);
            return $emptyRes;
        }

        $profileId = (int) $profile['id'];

        // Determine if candidate is a fresher (0 years experience or marked)
        $expYears = isset($profile['total_experience_years']) ? (float)$profile['total_experience_years'] : 0.0;
        
        // Consolidated single query to fetch all 7 entity counts simultaneously (eliminates N+1 loop queries)
        $aggStmt = $db->prepare("
            SELECT 
                (SELECT COUNT(*) FROM jobseeker_education WHERE profile_id = :p1) as education,
                (SELECT COUNT(*) FROM jobseeker_experience WHERE profile_id = :p2) as experience,
                (SELECT COUNT(*) FROM jobseeker_skills WHERE profile_id = :p3) as skills,
                (SELECT COUNT(*) FROM jobseeker_projects WHERE profile_id = :p4) as projects,
                (SELECT COUNT(*) FROM jobseeker_certifications WHERE profile_id = :p5) as certifications,
                (SELECT COUNT(*) FROM jobseeker_languages WHERE profile_id = :p6) as languages,
                (SELECT COUNT(*) FROM jobseeker_achievements WHERE profile_id = :p7) as achievements
        ");
        $aggStmt->execute([
            'p1' => $profileId,
            'p2' => $profileId,
            'p3' => $profileId,
            'p4' => $profileId,
            'p5' => $profileId,
            'p6' => $profileId,
            'p7' => $profileId,
        ]);
        $countsRow = $aggStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $counts = [
            'education'      => (int)($countsRow['education'] ?? 0),
            'experience'     => (int)($countsRow['experience'] ?? 0),
            'skills'         => (int)($countsRow['skills'] ?? 0),
            'projects'       => (int)($countsRow['projects'] ?? 0),
            'certifications' => (int)($countsRow['certifications'] ?? 0),
            'languages'      => (int)($countsRow['languages'] ?? 0),
            'achievements'   => (int)($countsRow['achievements'] ?? 0)
        ];

        $isFresher = ($expYears == 0.0 && $counts['experience'] === 0);

        // Sections and dynamic weights (Total = 100 points)
        // 1. Personal & Contact Details: 15 pts
        // 2. Professional Headline & Summary: 10 pts
        // 3. Resume Document: 15 pts
        // 4. Key Skills (>= 3): 15 pts
        // 5. Education (>= 1): 15 pts
        // 6. Experience OR Project (Fresher-fair): 15 pts
        // 7. Profile Picture: 10 pts
        // 8. Languages Known (>= 1): 5 pts
        // 9. Career Preferences & Availability: 5 pts

        $sections = [];
        $missing = [];
        $totalEarned = 0;

        // 1. Personal & Contact (15 pts) - fair for Outside India international cities too
        $isOutsideIndia = strtolower(trim((string)($profile['country'] ?? 'India'))) === 'outside india';
        $hasLocDetails = $isOutsideIndia
            ? !empty($profile['city'])
            : ((!empty($profile['city']) || !empty($profile['district']) || !empty($profile['district_id'])) && (!empty($profile['state']) || !empty($profile['state_id'])));
        $personalComplete = (
            !empty($profile['date_of_birth']) &&
            !empty($profile['gender']) &&
            $hasLocDetails
        );
        $personalScore = $personalComplete ? 15 : (!empty($profile['gender']) || !empty($profile['city']) ? 7 : 0);
        $totalEarned += $personalScore;
        $sections['personal'] = [
            'label'    => 'Personal & Contact Details',
            'weight'   => 15,
            'earned'   => $personalScore,
            'complete' => $personalComplete,
            'tab'      => 'personal'
        ];
        if (!$personalComplete) {
            $missing[] = [
                'key'         => 'personal',
                'title'       => 'Complete Personal Information',
                'description' => 'Add your date of birth, gender, and location details.',
                'tab'         => 'personal',
                'points'      => 15 - $personalScore
            ];
        }

        // 2. Headline & Summary (10 pts)
        $hasHeadline = !empty(trim($profile['profile_headline'] ?? ''));
        $hasSummary  = !empty(trim($profile['profile_summary'] ?? ''));
        $headlineScore = ($hasHeadline && $hasSummary) ? 10 : ($hasHeadline || $hasSummary ? 5 : 0);
        $totalEarned += $headlineScore;
        $sections['headline_summary'] = [
            'label'    => 'Headline & About Summary',
            'weight'   => 10,
            'earned'   => $headlineScore,
            'complete' => ($hasHeadline && $hasSummary),
            'tab'      => 'about'
        ];
        if (!($hasHeadline && $hasSummary)) {
            $missing[] = [
                'key'         => 'headline_summary',
                'title'       => 'Add Professional Headline & Summary',
                'description' => 'Describe your core expertise and career background.',
                'tab'         => 'about',
                'points'      => 10 - $headlineScore
            ];
        }

        // 3. Resume (15 pts)
        $hasResume = !empty($profile['resume_path']);
        $resumeScore = $hasResume ? 15 : 0;
        $totalEarned += $resumeScore;
        $sections['resume'] = [
            'label'    => 'Resume / CV',
            'weight'   => 15,
            'earned'   => $resumeScore,
            'complete' => $hasResume,
            'tab'      => 'resume'
        ];
        if (!$hasResume) {
            $missing[] = [
                'key'         => 'resume',
                'title'       => 'Upload Your Resume',
                'description' => 'Recruiters prioritize candidates with an uploaded resume (PDF/DOCX).',
                'tab'         => 'resume',
                'points'      => 15
            ];
        }

        // 4. Skills (15 pts)
        $skillsCount = $counts['skills'];
        $skillsScore = $skillsCount >= 3 ? 15 : ($skillsCount > 0 ? 8 : 0);
        $totalEarned += $skillsScore;
        $sections['skills'] = [
            'label'    => 'Key Skills',
            'weight'   => 15,
            'earned'   => $skillsScore,
            'complete' => ($skillsCount >= 3),
            'tab'      => 'skills'
        ];
        if ($skillsCount < 3) {
            $missing[] = [
                'key'         => 'skills',
                'title'       => 'Add Key Skills',
                'description' => $skillsCount === 0 ? 'Add at least 3 skills with proficiency levels.' : 'Add ' . (3 - $skillsCount) . ' more skill(s) to reach full skill weight.',
                'tab'         => 'skills',
                'points'      => 15 - $skillsScore
            ];
        }

        // 5. Education (15 pts)
        $eduCount = $counts['education'];
        $eduScore = $eduCount >= 1 ? 15 : 0;
        $totalEarned += $eduScore;
        $sections['education'] = [
            'label'    => 'Education',
            'weight'   => 15,
            'earned'   => $eduScore,
            'complete' => ($eduCount >= 1),
            'tab'      => 'education'
        ];
        if ($eduCount === 0) {
            $missing[] = [
                'key'         => 'education',
                'title'       => 'Add Education History',
                'description' => 'Add your highest qualification, college/university, and graduation year.',
                'tab'         => 'education',
                'points'      => 15
            ];
        }

        // 6. Experience / Practical Work (15 pts) - Fair to Freshers!
        $expComplete = false;
        $expScore = 0;
        if (!$isFresher) {
            // Experienced track: requires work experience entries
            $expComplete = ($counts['experience'] >= 1);
            $expScore = $expComplete ? 15 : 0;
            if (!$expComplete) {
                $missing[] = [
                    'key'         => 'experience',
                    'title'       => 'Add Work Experience',
                    'description' => 'List your previous and current employment history.',
                    'tab'         => 'experience',
                    'points'      => 15
                ];
            }
        } else {
            // Fresher track: Can earn 15 points via academic/personal projects or professional certifications!
            $hasProjectsOrCerts = ($counts['projects'] >= 1 || $counts['certifications'] >= 1);
            $expComplete = $hasProjectsOrCerts;
            $expScore = $hasProjectsOrCerts ? 15 : 0;
            if (!$hasProjectsOrCerts) {
                $missing[] = [
                    'key'         => 'projects',
                    'title'       => 'Add Projects or Certifications',
                    'description' => 'As a fresher, showcase capstone projects, internships, or certifications to demonstrate practical skills.',
                    'tab'         => 'projects',
                    'points'      => 15
                ];
            }
        }
        $totalEarned += $expScore;
        $sections['experience'] = [
            'label'    => $isFresher ? 'Projects & Practical Work (Fresher)' : 'Work Experience',
            'weight'   => 15,
            'earned'   => $expScore,
            'complete' => $expComplete,
            'tab'      => $isFresher ? 'projects' : 'experience'
        ];

        // 7. Profile Photo (10 pts)
        $hasPhoto = !empty($profile['profile_photo']);
        $photoScore = $hasPhoto ? 10 : 0;
        $totalEarned += $photoScore;
        $sections['photo'] = [
            'label'    => 'Profile Photo',
            'weight'   => 10,
            'earned'   => $photoScore,
            'complete' => $hasPhoto,
            'tab'      => 'photo'
        ];
        if (!$hasPhoto) {
            $missing[] = [
                'key'         => 'photo',
                'title'       => 'Upload Profile Picture',
                'description' => 'A clear, professional headshot increases recruiter view rates.',
                'tab'         => 'photo',
                'points'      => 10
            ];
        }

        // 8. Languages Known (5 pts)
        $langCount = $counts['languages'];
        $langScore = $langCount >= 1 ? 5 : 0;
        $totalEarned += $langScore;
        $sections['languages'] = [
            'label'    => 'Languages Known',
            'weight'   => 5,
            'earned'   => $langScore,
            'complete' => ($langCount >= 1),
            'tab'      => 'languages'
        ];
        if ($langCount === 0) {
            $missing[] = [
                'key'         => 'languages',
                'title'       => 'Add Languages',
                'description' => 'List languages you can read, write, or speak.',
                'tab'         => 'languages',
                'points'      => 5
            ];
        }

        // 9. Career Preferences & Availability (5 pts)
        $prefComplete = (
            !empty($profile['availability_status']) ||
            !empty($profile['work_mode_preference']) ||
            !empty($profile['preferred_job_type'])
        );
        $prefScore = $prefComplete ? 5 : 0;
        $totalEarned += $prefScore;
        $sections['preferences'] = [
            'label'    => 'Career Preferences & Availability',
            'weight'   => 5,
            'earned'   => $prefScore,
            'complete' => $prefComplete,
            'tab'      => 'preferences'
        ];
        if (!$prefComplete) {
            $missing[] = [
                'key'         => 'preferences',
                'title'       => 'Set Career Preferences',
                'description' => 'Indicate your availability, work mode, and relocation preference.',
                'tab'         => 'preferences',
                'points'      => 5
            ];
        }

        // Cap at 100%
        $finalScore = min(100, max(0, $totalEarned));

        // Persist computed completion in jobseeker_profiles table
        try {
            $upd = $db->prepare("UPDATE jobseeker_profiles SET profile_completion = ? WHERE id = ?");
            $upd->execute([$finalScore, $profileId]);
        } catch (\Throwable $e) {
            error_log("Failed to persist profile completion: " . $e->getMessage());
        }

        $result = [
            'score'       => $finalScore,
            'is_fresher'  => $isFresher,
            'sections'    => $sections,
            'missing'     => $missing,
            'counts'      => $counts
        ];

        if (class_exists('Cache')) {
            Cache::set($cacheKey, $result, 300);
        }
        return $result;
    }

    /**
     * Validate an external URL for security and correctness:
     * - Must have http or https scheme
     * - Must not target localhost, private IPs, link-local, or cloud metadata endpoints
     * - Scheme cannot be javascript:, data:, phar:, file:
     *
     * @param string|null $url
     * @return bool
     */
    public static function validateSafeUrl(?string $url): bool {
        if ($url === null || trim($url) === '') {
            return true; // Optional fields can be empty
        }

        $url = trim($url);

        // Check format
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parsed = parse_url($url);
        if (!$parsed || empty($parsed['scheme']) || empty($parsed['host'])) {
            return false;
        }

        $scheme = strtolower($parsed['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parsed['host']);

        // Check prohibited host patterns
        if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1'], true)) {
            return false;
        }

        if (str_ends_with($host, '.local') || str_ends_with($host, '.internal') || str_ends_with($host, '.lan')) {
            return false;
        }

        // Check for cloud metadata IP (AWS, GCP, Azure 169.254.169.254)
        if ($host === '169.254.169.254') {
            return false;
        }

        // Check if host is direct IP address and block private IP ranges
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Validate date range chronology:
     * - Start date must be valid and >= 1950 and <= current year + 1
     * - If ongoing / current, end date must be null/empty
     * - If not ongoing, end date must be >= start date and <= current year + 10
     *
     * @param string|null $startDate YYYY-MM-DD
     * @param string|null $endDate   YYYY-MM-DD
     * @param bool        $isOngoing
     * @return array ['valid' => bool, 'error' => ?string]
     */
    public static function validateDateRange(?string $startDate, ?string $endDate, bool $isOngoing = false): array {
        if (empty($startDate)) {
            return ['valid' => true, 'error' => null];
        }

        $startTs = strtotime($startDate);
        if ($startTs === false) {
            return ['valid' => false, 'error' => 'Invalid start date format.'];
        }

        $startYear = (int) date('Y', $startTs);
        $currentYear = (int) date('Y');

        if ($startYear < 1950) {
            return ['valid' => false, 'error' => 'Start date cannot be earlier than 1950.'];
        }

        if ($startYear > $currentYear + 1) {
            return ['valid' => false, 'error' => 'Start date cannot be in the future.'];
        }

        if ($isOngoing) {
            return ['valid' => true, 'error' => null];
        }

        if (!empty($endDate)) {
            $endTs = strtotime($endDate);
            if ($endTs === false) {
                return ['valid' => false, 'error' => 'Invalid end date format.'];
            }

            if ($endTs < $startTs) {
                return ['valid' => false, 'error' => 'End date cannot be earlier than start date.'];
            }

            $endYear = (int) date('Y', $endTs);
            if ($endYear > $currentYear + 10) {
                return ['valid' => false, 'error' => 'End date cannot exceed 10 years in the future.'];
            }
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * Sanitize general user input strings
     *
     * @param string|null $text
     * @param int $maxLength
     * @return string
     */
    public static function sanitizeText(?string $text, int $maxLength = 0): string {
        if ($text === null) return '';
        $clean = trim(strip_tags($text));
        if ($maxLength > 0 && mb_strlen($clean) > $maxLength) {
            $clean = mb_substr($clean, 0, $maxLength);
        }
        return $clean;
    }

    /**
     * Check if contact information should be hidden from a recruiter:
     * - If hide_contact_info is disabled (0), contact is visible.
     * - If hide_contact_info is enabled (1), contact is hidden UNLESS the candidate has applied to a job by this recruiter.
     *
     * @param array $profile
     * @param int $candidateUserId
     * @param int $recruiterUserId
     * @return bool True if contact should be masked/hidden, False if visible
     */
    public static function isContactHiddenForRecruiter(array $profile, int $candidateUserId, int $recruiterUserId): bool {
        // If candidate hasn't chosen to hide contact info, allow recruiter view
        if (empty($profile['hide_contact_info'])) {
            return false;
        }

        // Check if candidate has submitted an application to any job posted by this recruiter
        $db = getDB();
        $stmt = $db->prepare("
            SELECT a.id 
            FROM job_applications a
            JOIN jobs j ON j.id = a.job_id
            WHERE a.jobseeker_id = ? 
              AND (j.recruiter_id = ? OR j.company_id IN (
                  SELECT rp.company_id FROM recruiter_profiles rp WHERE rp.user_id = ?
              ))
            LIMIT 1
        ");
        $stmt->execute([$candidateUserId, $recruiterUserId, $recruiterUserId]);
        $hasApplied = (bool) $stmt->fetch();

        // If applied, contact info is unmasked; otherwise, it is hidden
        return !$hasApplied;
    }

    /**
     * Project a candidate profile safely for recruiter view, masking sensitive/hidden fields.
     *
     * @param array $profile
     * @param array $user
     * @param int $recruiterUserId
     * @return array
     */
    public static function formatForRecruiter(array $profile, array $user, int $recruiterUserId): array {
        $candidateUserId = (int) $user['id'];
        $hideContact = self::isContactHiddenForRecruiter($profile, $candidateUserId, $recruiterUserId);

        // Sanitize base user record
        $safeUser = [
            'id'              => $user['id'],
            'full_name'       => $user['full_name'],
            'profile_photo'   => $user['profile_photo'] ?? null,
            'role'            => 'jobseeker',
            'created_at'      => $user['created_at'] ?? null,
        ];

        if ($hideContact) {
            $safeUser['email'] = '[Protected by Candidate]';
            $safeUser['mobile'] = '[Protected by Candidate]';
            $safeUser['contact_hidden'] = true;
        } else {
            $safeUser['email'] = $user['email'];
            $safeUser['mobile'] = $user['mobile'] ?? '';
            $safeUser['contact_hidden'] = false;
        }

        // Sanitize profile record
        $safeProfile = $profile;
        if ($hideContact) {
            $safeProfile['address'] = '[Protected]';
            $safeProfile['contact_hidden'] = true;
        } else {
            $safeProfile['contact_hidden'] = false;
        }

        return [
            'user'           => $safeUser,
            'profile'        => $safeProfile,
            'contact_hidden' => $hideContact
        ];
    }

    /**
     * Execute a candidate personal profile update inside a row-locked transaction with optimistic concurrency check.
     *
     * @param callable(Profile): void $updater
     * @return array{success: bool, conflict: bool, error: string}
     */
    public static function savePersonalProfileAtomically(int $userId, string $expectedUpdatedAt, callable $updater): array {
        $profileModel = new Profile();
        $profileModel->beginTransaction();
        try {
            $lockedUpdatedAt = $profileModel->lockUpdatedAtForUpdate($userId);
            if ($expectedUpdatedAt !== '' && $lockedUpdatedAt !== null && !hash_equals($lockedUpdatedAt, $expectedUpdatedAt)) {
                $profileModel->rollBack();
                return [
                    'success'  => false,
                    'conflict' => true,
                    'error'    => 'Your profile was updated in another tab. Please reload the page to review changes before saving.',
                ];
            }

            $updater($profileModel);
            $profileModel->commit();
            return ['success' => true, 'conflict' => false, 'error' => ''];
        } catch (\Throwable $e) {
            if ($profileModel->inTransaction()) {
                $profileModel->rollBack();
            }
            error_log('Failed to update personal profile: ' . $e->getMessage());
            return ['success' => false, 'conflict' => false, 'error' => 'Database error occurred while updating profile.'];
        }
    }
}
