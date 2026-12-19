<?php
/**
 * NexHire - Job Match & ATS Scoring Service
 * Calculates match percentage, skill gap breakdown, experience fit, education alignment, and recommendations.
 */

class JobMatchService {
    private static array $cache = [];
    private static array $seekerDataCache = [];
    private static array $jobCache = [];

    /**
     * Clear memoized cache (for testing or CLI workers)
     */
    public static function clearCache(): void {
        self::$cache = [];
        self::$seekerDataCache = [];
        self::$jobCache = [];
    }

    /**
     * Invalidate cached ATS matches for a specific candidate
     */
    public static function invalidateCandidate(int $userId): void {
        unset(self::$seekerDataCache[$userId]);
        foreach (self::$cache as $k => $v) {
            if (str_ends_with($k, "_{$userId}")) {
                unset(self::$cache[$k]);
            }
        }
    }

    /**
     * Invalidate cached ATS matches for a specific job
     */
    public static function invalidateJob(int $jobId): void {
        unset(self::$jobCache[$jobId]);
        foreach (self::$cache as $k => $v) {
            if (str_starts_with($k, "{$jobId}_")) {
                unset(self::$cache[$k]);
            }
        }
    }

    /**
     * Batch preload seeker profiles, skills, education, and experience for multiple candidates
     * Eliminates N+1 database queries when scoring batches of applicants (e.g. Kanban / applicant lists)
     */
    public static function preloadSeekers(array $userIds): void {
        $userIds = array_values(array_filter(array_unique(array_map('intval', $userIds)), fn($id) => $id > 0));
        $missingIds = array_values(array_filter($userIds, fn($id) => !isset(self::$seekerDataCache[$id])));
        if (empty($missingIds)) {
            return;
        }

        $db = getDB();
        $placeholders = implode(',', array_fill(0, count($missingIds), '?'));

        // 1. Single query for all seeker profiles
        $pStmt = $db->prepare("
            SELECT jp.*, u.email, u.mobile 
            FROM jobseeker_profiles jp 
            JOIN users u ON jp.user_id = u.id 
            WHERE jp.user_id IN ({$placeholders})
        ");
        $pStmt->execute($missingIds);
        $profilesByUserId = [];
        $profileIdToUserId = [];
        $profileIds = [];

        while ($p = $pStmt->fetch(PDO::FETCH_ASSOC)) {
            $p = \App\Core\Crypto::decryptRow($p, [
                'mobile'        => 'users.mobile',
                'date_of_birth' => 'jobseeker_profiles.date_of_birth',
                'address'       => 'jobseeker_profiles.address',
            ], false);
            $uid = (int)$p['user_id'];
            $pid = (int)$p['id'];
            $profilesByUserId[$uid] = $p;
            $profileIdToUserId[$pid] = $uid;
            $profileIds[] = $pid;
        }

        // Initialize cache entry for each candidate
        foreach ($missingIds as $uid) {
            self::$seekerDataCache[$uid] = [
                'profile' => $profilesByUserId[$uid] ?? null,
                'skills' => [],
                'education' => [],
                'experience' => []
            ];
        }

        if (empty($profileIds)) {
            return;
        }

        $pIdPlaceholders = implode(',', array_fill(0, count($profileIds), '?'));

        // 2. Single query for all candidate skills
        $skStmt = $db->prepare("
            SELECT profile_id, skill_name, proficiency_level 
            FROM jobseeker_skills 
            WHERE profile_id IN ({$pIdPlaceholders})
        ");
        $skStmt->execute($profileIds);
        while ($sk = $skStmt->fetch(PDO::FETCH_ASSOC)) {
            $pid = (int)$sk['profile_id'];
            $uid = $profileIdToUserId[$pid] ?? null;
            if ($uid && isset(self::$seekerDataCache[$uid])) {
                self::$seekerDataCache[$uid]['skills'][] = $sk;
            }
        }

        // 3. Single query for all candidate education
        $eduStmt = $db->prepare("
            SELECT profile_id, degree, field_of_study, institution 
            FROM jobseeker_education 
            WHERE profile_id IN ({$pIdPlaceholders})
        ");
        $eduStmt->execute($profileIds);
        while ($edu = $eduStmt->fetch(PDO::FETCH_ASSOC)) {
            $pid = (int)$edu['profile_id'];
            $uid = $profileIdToUserId[$pid] ?? null;
            if ($uid && isset(self::$seekerDataCache[$uid])) {
                self::$seekerDataCache[$uid]['education'][] = $edu;
            }
        }

        // 4. Single query for all candidate experience
        $expStmt = $db->prepare("
            SELECT profile_id, designation, company_name, description, from_date, to_date, is_current 
            FROM jobseeker_experience 
            WHERE profile_id IN ({$pIdPlaceholders}) 
            ORDER BY from_date DESC
        ");
        $expStmt->execute($profileIds);
        while ($exp = $expStmt->fetch(PDO::FETCH_ASSOC)) {
            $pid = (int)$exp['profile_id'];
            $uid = $profileIdToUserId[$pid] ?? null;
            if ($uid && isset(self::$seekerDataCache[$uid])) {
                self::$seekerDataCache[$uid]['experience'][] = $exp;
            }
        }
    }

    /**
     * Calculate comprehensive ATS match score between a job and a candidate
     */
    public static function calculate(int $jobId, ?int $userId = null, bool $forceRefresh = false, ?array $jobData = null): array {
        if (!$userId) {
            $userId = Session::get('user_id');
            if (Session::get('user_role') !== ROLE_JOBSEEKER) {
                return ['score' => 0, 'matched' => [], 'missing' => [], 'required' => [], 'has_profile' => false, 'breakdown' => [], 'recommendations' => []];
            }
        }
        if (!$userId) {
            return ['score' => 0, 'matched' => [], 'missing' => [], 'required' => [], 'has_profile' => false, 'breakdown' => [], 'recommendations' => []];
        }
        
        $cacheKey = "{$jobId}_{$userId}";
        if (!$forceRefresh) {
            if (isset(self::$cache[$cacheKey])) {
                return self::$cache[$cacheKey];
            }
            if (!class_exists('Cache')) {
                require_once dirname(__DIR__) . '/Core/Cache.php';
            }
            $persistentKey = "ats_match_{$jobId}_{$userId}";
            $cached = Cache::get($persistentKey);
            if ($cached !== null && is_array($cached)) {
                self::$cache[$cacheKey] = $cached;
                return $cached;
            }
        }
        
        $db = getDB();
        
        // ── 1. Load Job Data (Memoized) ──
        if ($jobData !== null && isset($jobData['id']) && (int)$jobData['id'] === $jobId) {
            $job = $jobData;
        } elseif (!$forceRefresh && isset(self::$jobCache[$jobId])) {
            $job = self::$jobCache[$jobId];
        } else {
            $jobStmt = $db->prepare("SELECT id, title, description, requirements, skills_required, qualification, experience_min, experience_max, work_type, job_type FROM jobs WHERE id = ?");
            $jobStmt->execute([$jobId]);
            $job = $jobStmt->fetch();
            if ($job) {
                self::$jobCache[$jobId] = $job;
            }
        }

        if (!$job) {
            return ['score' => 0, 'matched' => [], 'missing' => [], 'required' => [], 'has_profile' => false, 'breakdown' => [], 'recommendations' => []];
        }
        
        // Extract required skills
        $requiredSkills = json_decode($job['skills_required'] ?? '[]', true) ?: [];
        if (empty($requiredSkills)) {
            $text = strtolower(($job['title'] ?? '') . ' ' . ($job['description'] ?? '') . ' ' . ($job['requirements'] ?? ''));
            $candidates = ['php','javascript','html','css','sql','react','node','python','java','aws','docker','git','typescript','angular','vue','laravel','mongodb','redis','kubernetes','figma','jira','agile','rest','api','linux','c++','c#','swift','kotlin','flutter','django','spring','graphql','nosql','jenkins','terraform','azure','gcp'];
            $found = [];
            foreach ($candidates as $cand) {
                if (str_contains($text, $cand)) {
                    $found[] = in_array($cand, ['php','sql','aws','css','html','api','gcp'], true) ? strtoupper($cand) : ucfirst($cand);
                }
            }
            $requiredSkills = array_values(array_unique($found));
        }
        $requiredSkills = array_values(array_filter(array_map('trim', $requiredSkills)));
        
        // Build combined job text for keyword matching
        $jobText = strtolower(($job['title'] ?? '') . ' ' . ($job['description'] ?? '') . ' ' . ($job['requirements'] ?? ''));
        
        // ── 2. Load Seeker Profile (Memoized at request level to prevent N+1 queries) ──
        if (!$forceRefresh && isset(self::$seekerDataCache[$userId])) {
            $seekerData = self::$seekerDataCache[$userId];
            $profile = $seekerData['profile'];
            $skills = $seekerData['skills'];
            $education = $seekerData['education'];
            $experience = $seekerData['experience'];
        } else {
            $profileStmt = $db->prepare("SELECT jp.*, u.email, u.mobile FROM jobseeker_profiles jp JOIN users u ON jp.user_id = u.id WHERE jp.user_id = ? AND u.deleted_at IS NULL");
            $profileStmt->execute([$userId]);
            $profile = \App\Core\Crypto::decryptRow($profileStmt->fetch() ?: null, [
                'mobile'        => 'users.mobile',
                'date_of_birth' => 'jobseeker_profiles.date_of_birth',
                'address'       => 'jobseeker_profiles.address',
            ], false);
            if (!$profile) {
                self::$seekerDataCache[$userId] = ['profile' => null, 'skills' => [], 'education' => [], 'experience' => []];
                return ['score' => 0, 'matched' => [], 'missing' => $requiredSkills, 'required' => $requiredSkills, 'has_profile' => false, 'breakdown' => [], 'recommendations' => ['Complete your profile to see your ATS match score.']];
            }

            $skillsStmt = $db->prepare("SELECT skill_name, proficiency_level FROM jobseeker_skills WHERE profile_id = ?");
            $skillsStmt->execute([$profile['id']]);
            $skills = $skillsStmt->fetchAll();

            $eduStmt = $db->prepare("SELECT degree, field_of_study, institution FROM jobseeker_education WHERE profile_id = ?");
            $eduStmt->execute([$profile['id']]);
            $education = $eduStmt->fetchAll();

            $expStmt = $db->prepare("SELECT designation, company_name, description, from_date, to_date, is_current FROM jobseeker_experience WHERE profile_id = ? ORDER BY from_date DESC");
            $expStmt->execute([$profile['id']]);
            $experience = $expStmt->fetchAll();

            self::$seekerDataCache[$userId] = [
                'profile' => $profile,
                'skills' => $skills,
                'education' => $education,
                'experience' => $experience
            ];
        }
        
        // ── FACTOR 1: Skills Match (weight: 40%) ──
        $seekerSkillsLower = array_map(fn($s) => strtolower(trim($s['skill_name'])), $skills);
        $matched = [];
        $missing = [];
        foreach ($requiredSkills as $req) {
            $reqLower = strtolower(trim($req));
            $found = false;
            foreach ($seekerSkillsLower as $sk) {
                if ($sk === $reqLower || str_contains($sk, $reqLower) || str_contains($reqLower, $sk)) {
                    $found = true;
                    break;
                }
            }
            if ($found) {
                $matched[] = $req;
            } else {
                $missing[] = $req;
            }
        }
        $totalReq = count($requiredSkills);
        $skillsScore = $totalReq > 0 ? round((count($matched) / $totalReq) * 100) : 50;
        
        $skillsRecs = [];
        if (!empty($missing)) {
            $skillsRecs[] = 'Add these missing skills to your profile: ' . implode(', ', array_slice($missing, 0, 5));
        }
        if (count($skills) < 5) {
            $skillsRecs[] = 'Your profile has very few skills listed. Add at least 10-15 relevant technical skills.';
        }
        
        // ── FACTOR 2: Experience Relevance (weight: 20%) — Fresher-fair ──
        $expScore = 0;
        $expRecs = [];
        $declaredExp = isset($profile['total_experience_years']) ? (float)$profile['total_experience_years'] : 0.0;
        $isFresherProfile = ($declaredExp == 0.0 && empty($experience));
        $jobMinExp = ($job['experience_min'] !== null && $job['experience_min'] !== '') ? (float)$job['experience_min'] : null;
        $jobMaxExp = ($job['experience_max'] !== null && $job['experience_max'] !== '') ? (float)$job['experience_max'] : null;

        if (!empty($experience)) {
            $jdKeywords = [];
            $stopWords = ['the','a','an','is','are','was','were','be','been','have','has','had','do','does','will','would','shall','should','may','might','can','could','and','but','or','nor','not','so','yet','of','at','by','for','with','about','to','from','in','out','on','off','up','down','we','you','our','your','this','that','these','those','all','any','each','every','some','no','only','very','just','also','more','than','other','into','over','after','before','during','between','under','above','such','own','both'];
            $words = preg_split('/[\s,;:.!?()\[\]{}\/\\\\]+/', $jobText);
            foreach ($words as $w) {
                $w = strtolower(trim($w));
                if (strlen($w) >= 3 && !in_array($w, $stopWords) && !is_numeric($w)) {
                    $jdKeywords[$w] = ($jdKeywords[$w] ?? 0) + 1;
                }
            }
            arsort($jdKeywords);
            $topJdKeywords = array_slice(array_keys($jdKeywords), 0, 30);
            
            $expText = '';
            foreach ($experience as $exp) {
                $expText .= strtolower(($exp['designation'] ?? '') . ' ' . ($exp['company_name'] ?? '') . ' ' . ($exp['description'] ?? '')) . ' ';
            }
            
            $expMatchCount = 0;
            foreach ($topJdKeywords as $kw) {
                if (str_contains($expText, $kw)) {
                    $expMatchCount++;
                }
            }
            $expScore = count($topJdKeywords) > 0 ? round(($expMatchCount / count($topJdKeywords)) * 100) : 50;
            
            $actionVerbs = ['developed','built','designed','led','managed','optimized','implemented','created','delivered','architected','automated','reduced','increased','improved','deployed','integrated','streamlined','coordinated'];
            $hasActionVerbs = false;
            foreach ($actionVerbs as $verb) {
                if (str_contains($expText, $verb)) {
                    $hasActionVerbs = true;
                    break;
                }
            }
            if (!$hasActionVerbs) {
                $expRecs[] = 'Use strong action verbs in your experience (e.g., "Developed", "Optimized", "Led") instead of passive descriptions.';
            }
            
            if (!preg_match('/\d+\s*%|\$\s*\d|\d+\s*(users|clients|projects|team|members)/i', $expText)) {
                $expRecs[] = 'Add quantified achievements (e.g., "Reduced load time by 40%", "Managed team of 8") to strengthen your experience section.';
            }
            
            if (count($experience) >= 2) $expScore = min(100, $expScore + 10);
            if ($declaredExp > 0 && ($jobMinExp === null || $declaredExp >= $jobMinExp)) {
                $expScore = min(100, max($expScore, 65));
            }
        } elseif ($isFresherProfile) {
            if ($jobMinExp === null || $jobMinExp <= 1.0 || ($job['job_type'] ?? '') === 'internship') {
                $expScore = !empty($education) ? 80 : 70;
                $expRecs[] = 'Fresher fit! Add academic projects or certifications to highlight practical readiness.';
            } else {
                $expScore = 45;
                $expRecs[] = "Fresher track: this role prefers {$jobMinExp}+ yrs experience, though you may still apply.";
            }
        } else {
            // Candidate declared total_experience_years at registration but has not yet added itemized history
            $inBand = ($jobMinExp === null || $declaredExp + 1.0 >= $jobMinExp) && ($jobMaxExp === null || $declaredExp <= $jobMaxExp + 2.0);
            $expScore = $inBand ? 75 : 50;
            $expRecs[] = 'Add itemized roles under Work Experience on your profile to boost keyword relevance.';
        }
        
        // ── FACTOR 3: Education Fit (weight: 10%) ──
        $eduScore = 0;
        $eduRecs = [];
        if (!empty($education)) {
            $eduScore = 60;
            $jobQualification = strtolower($job['qualification'] ?? '');
            $eduText = '';
            foreach ($education as $edu) {
                $eduText .= strtolower(($edu['degree'] ?? '') . ' ' . ($edu['field_of_study'] ?? '') . ' ' . ($edu['institution'] ?? '')) . ' ';
            }
            
            $degreeKeywords = ['bachelor','master','mba','phd','btech','mtech','bsc','msc','bca','mca','bba','diploma','engineering','computer science','information technology'];
            $matchedDegree = false;
            foreach ($degreeKeywords as $dk) {
                if (!empty($jobQualification) && str_contains($jobQualification, $dk) && str_contains($eduText, $dk)) {
                    $matchedDegree = true;
                    break;
                }
            }
            if ($matchedDegree) $eduScore = 100;
            elseif (count($education) >= 2) $eduScore = 80;
            elseif (!empty($eduText)) $eduScore = 70;
        } else {
            $eduRecs[] = 'Add your education details. Most ATS systems require this section.';
        }
        
        // ── FACTOR 4: Summary Keywords (weight: 15%) ──
        $summaryScore = 0;
        $summaryRecs = [];
        $summary = strtolower($profile['profile_summary'] ?? '');
        if (!empty($summary)) {
            $summaryWordCount = str_word_count($summary);
            
            $summarySkillMatch = 0;
            foreach ($requiredSkills as $req) {
                if (str_contains($summary, strtolower($req))) {
                    $summarySkillMatch++;
                }
            }
            $summaryScore = $totalReq > 0 ? round(($summarySkillMatch / $totalReq) * 70) : 40;
            
            if ($summaryWordCount >= 50) $summaryScore = min(100, $summaryScore + 20);
            elseif ($summaryWordCount >= 25) $summaryScore = min(100, $summaryScore + 10);
            
            $jobTitleLower = strtolower($job['title'] ?? '');
            if (!empty($jobTitleLower) && str_contains($summary, $jobTitleLower)) {
                $summaryScore = min(100, $summaryScore + 10);
            }
            
            if ($summaryWordCount < 30) {
                $summaryRecs[] = 'Your professional summary is too short (' . $summaryWordCount . ' words). Aim for 50-100 words with relevant keywords.';
            }
            if ($summarySkillMatch < min(3, $totalReq)) {
                $summaryRecs[] = 'Include more job-relevant keywords in your summary: ' . implode(', ', array_slice($missing, 0, 3));
            }
        } else {
            $summaryScore = 0;
            $summaryRecs[] = 'Add a professional summary. This is critical — ATS systems scan it heavily for keyword matches.';
        }
        
        // ── FACTOR 5: Profile Completeness (weight: 15%) ──
        $completenessScore = 0;
        $completenessRecs = [];
        $completenessChecks = [
            'email' => !empty($profile['email']),
            'phone' => !empty($profile['mobile']),
            'summary' => !empty($profile['profile_summary']),
            'skills' => count($skills) >= 3,
            'education' => !empty($education),
            'experience' => $isFresherProfile ? (!empty($education) || !empty($profile['city'])) : (!empty($experience) || $declaredExp > 0),
            'city' => !empty($profile['city']),
            'headline' => !empty($profile['profile_headline'] ?? $profile['current_designation'] ?? ''),
        ];
        $passedChecks = array_filter($completenessChecks);
        $completenessScore = round((count($passedChecks) / count($completenessChecks)) * 100);
        
        if (!$completenessChecks['email']) $completenessRecs[] = 'Add your email address — required by all ATS systems.';
        if (!$completenessChecks['phone']) $completenessRecs[] = 'Add your phone number — recruiters need a way to contact you.';
        if (!$completenessChecks['headline']) $completenessRecs[] = 'Add a profile headline (e.g., "Senior PHP Developer | 5 Years Experience").';
        if (!$completenessChecks['skills']) $completenessRecs[] = 'Add at least 3+ skills to your profile for better ATS matching.';
        
        // ── CALCULATE WEIGHTED FINAL SCORE ──
        $finalScore = round(
            ($skillsScore * 0.40) +
            ($expScore * 0.20) +
            ($eduScore * 0.10) +
            ($summaryScore * 0.15) +
            ($completenessScore * 0.15)
        );
        $finalScore = max(5, min(100, $finalScore));
        
        $breakdown = [
            'skills' => ['score' => $skillsScore, 'weight' => 40, 'label' => 'Skills Match', 'icon' => 'fas fa-code', 'recommendations' => $skillsRecs],
            'experience' => ['score' => $expScore, 'weight' => 20, 'label' => 'Experience Relevance', 'icon' => 'fas fa-briefcase', 'recommendations' => $expRecs],
            'education' => ['score' => $eduScore, 'weight' => 10, 'label' => 'Education Fit', 'icon' => 'fas fa-graduation-cap', 'recommendations' => $eduRecs],
            'summary' => ['score' => $summaryScore, 'weight' => 15, 'label' => 'Summary Keywords', 'icon' => 'fas fa-align-left', 'recommendations' => $summaryRecs],
            'completeness' => ['score' => $completenessScore, 'weight' => 15, 'label' => 'Profile Completeness', 'icon' => 'fas fa-user-check', 'recommendations' => $completenessRecs],
        ];
        
        $allRecs = array_merge($skillsRecs, $expRecs, $summaryRecs, $completenessRecs, $eduRecs);
        $allRecs = array_slice($allRecs, 0, 4);
        
        $matchLevel = 'Low';
        if ($finalScore >= 80) $matchLevel = 'Excellent';
        elseif ($finalScore >= 65) $matchLevel = 'Good';
        elseif ($finalScore >= 45) $matchLevel = 'Fair';
        
        $res = [
            'score' => (int)$finalScore,
            'match_level' => $matchLevel,
            'matched' => $matched,
            'missing' => $missing,
            'required' => $requiredSkills,
            'has_profile' => true,
            'breakdown' => $breakdown,
            'recommendations' => $allRecs
        ];
        
        self::$cache[$cacheKey] = $res;
        if (class_exists('Cache')) {
            Cache::set("ats_match_{$jobId}_{$userId}", $res, 300);
        }
        return $res;
    }
}
