<?php
require_once __DIR__ . '/Shared/SharedProfilePhotoTrait.php';

class ProfileController extends Controller {
    use SharedProfilePhotoTrait;

    public function __construct() {
        $this->requireRole(ROLE_JOBSEEKER);
    }

    protected function getProfilePhotoPolicy(): array {
        return [
            'role'             => ROLE_JOBSEEKER,
            'redirect'         => '/seeker/profile',
            'require_existing' => true,
        ];
    }

    public function show(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        $userId = Session::userId();
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId($userId);
        $profileId = $profile ? (int)$profile['id'] : 0;

        $education = $profileId ? $profileModel->getEducation($profileId) : [];
        $skills = $profileId ? $profileModel->getSkills($profileId) : [];
        $experience = $profileId ? $profileModel->getExperience($profileId) : [];
        $projects = $profileId ? $profileModel->getProjects($profileId) : [];
        $certifications = $profileId ? $profileModel->getCertifications($profileId) : [];
        $languages = $profileId ? $profileModel->getLanguages($profileId) : [];
        $achievements = $profileId ? $profileModel->getAchievements($profileId) : [];

        require_once dirname(__DIR__) . '/Services/CandidateProfileService.php';
        $completenessDetails = CandidateProfileService::calculateCompleteness($userId);
        $completion = $completenessDetails['score'];
        
        $this->view('jobseeker.profile', [
            'pageTitle'           => 'My Profile',
            'profile'             => $profile,
            'education'           => $education,
            'skills'              => $skills,
            'experience'          => $experience,
            'projects'            => $projects,
            'certifications'      => $certifications,
            'languages'           => $languages,
            'achievements'        => $achievements,
            'completenessDetails' => $completenessDetails,
            'completion'          => $completion,
            'user'                => $this->currentUser(),
        ], 'dashboard');
    }
    
    public function updatePersonal(): void {
        $this->requireRole(ROLE_JOBSEEKER); if (!$this->validateCsrf()) return;
        
        // Validate DOB: must be a valid calendar date and at least 18 years old (A03-BUG-08: AJAX JSON support)
        $dob = $this->input('date_of_birth');
        if ($dob) {
            $parsedDate = DateTime::createFromFormat('Y-m-d', $dob);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== $dob) {
                $msg = 'Invalid date of birth format. Please enter a valid date (YYYY-MM-DD).';
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $msg], 422); return; }
                Validator::make($_POST)->flashErrors();
                $this->flash('error', $msg);
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $today = new DateTime();
            if ($parsedDate > $today) {
                $msg = 'Date of birth cannot be in the future.';
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $msg], 422); return; }
                Validator::make($_POST)->flashErrors();
                $this->flash('error', $msg);
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $age = $today->diff($parsedDate)->y;
            if ($age < 18) {
                $msg = 'You must be at least 18 years old. Current age from DOB: ' . $age . ' years.';
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $msg], 422); return; }
                Validator::make($_POST)->flashErrors();
                $this->flash('error', $msg);
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }
        
        // Validate pincode format and location mapping
        $pincode     = $this->input('pincode');
        $rawState    = $this->input('state_id');
        $rawDistrict = $this->input('district_id');
        $rawTaluka   = $this->input('taluka_id');
        $rawVillage  = $this->input('village_id');

        $stateId     = ($rawState && is_numeric($rawState) && (int)$rawState > 0) ? (int)$rawState : null;
        $districtId  = ($rawDistrict && is_numeric($rawDistrict) && (int)$rawDistrict > 0) ? (int)$rawDistrict : null;
        $talukaId    = ($rawTaluka && is_numeric($rawTaluka) && (int)$rawTaluka > 0) ? (int)$rawTaluka : null;
        $villageId   = ($rawVillage && is_numeric($rawVillage) && (int)$rawVillage > 0) ? (int)$rawVillage : null;

        $customState    = trim($this->input('state_custom', ''));
        $customDistrict = trim($this->input('district_custom', ''));
        $customTaluka   = trim($this->input('taluka_custom', ''));
        $customVillage  = trim($this->input('village_custom', ''));
        $villageText    = trim($this->input('village_text', '')) ?: $customVillage;
        
        if ($pincode) {
            $countryVal = strtolower(trim((string)$this->input('country', 'India')));
            $pincodeClean = preg_replace('/[^0-9]/', '', (string)$pincode);
            // A03-BUG-06: Validate Indian pincode format unconditionally when country != Outside India
            if ($countryVal !== 'outside india' && !preg_match('/^[1-9]\d{5}$/', $pincodeClean)) {
                $err = 'Please enter a valid 6-digit Indian pincode.';
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $err], 422); return; }
                Validator::make($_POST)->flashErrors();
                $this->flash('error', $err);
                $this->redirect(url('/seeker/profile'));
                return;
            }
            require_once dirname(__DIR__) . '/Core/LocationService.php';
            if ($stateId && $districtId) {
                $err = LocationService::verifyLocationMapping((int)$stateId, (int)$districtId, (int)$talukaId, (int)$villageId, $pincodeClean);
                if ($err) {
                    if ($this->isAjax()) { $this->json(['success' => false, 'error' => $err], 422); return; }
                    Validator::make($_POST)->flashErrors();
                    $this->flash('error', $err);
                    $this->redirect(url('/seeker/profile'));
                    return;
                }
            }
        }

        // Resolve names from database tables or custom values
        $profileModel = new Profile();
        $resolvedNames = $profileModel->resolveStateAndDistrictNames($stateId, $districtId, $customState, $customDistrict);
        $stateName = $resolvedNames['state'];
        $districtName = $resolvedNames['district'];
        
        $cityName = trim((string)($villageText ?: $customVillage ?: $this->input('city', '')));
        
        $headline = trim((string)$this->input('profile_headline', ''));
        $headline = $headline !== '' ? mb_substr($headline, 0, 255) : null;
        
        $summary = trim((string)$this->input('profile_summary', ''));
        $summary = $summary !== '' ? mb_substr($summary, 0, 3000) : null;

        $address = trim((string)$this->input('address', ''));
        $address = $address !== '' ? mb_substr($address, 0, 500) : null;

        $currentCompany = trim((string)$this->input('current_company', ''));
        $currentCompany = $currentCompany !== '' ? mb_substr($currentCompany, 0, 150) : null;

        $currentDesignation = trim((string)$this->input('current_designation', ''));
        $currentDesignation = $currentDesignation !== '' ? mb_substr($currentDesignation, 0, 150) : null;

        $currentSalary = $this->input('current_salary');
        if ($currentSalary !== null && trim((string)$currentSalary) !== '') {
            if (!is_numeric($currentSalary) || (float)$currentSalary < 0 || (float)$currentSalary > 99999999.99) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Current salary must be 0 or a positive number.'], 422); return; }
                $this->flash('error', 'Current salary must be 0 or a positive number.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $currentSalary = (float)$currentSalary;
        } else {
            $currentSalary = null;
        }

        $expectedSalary = $this->input('expected_salary');
        if ($expectedSalary !== null && trim((string)$expectedSalary) !== '') {
            if (!is_numeric($expectedSalary) || (float)$expectedSalary < 0 || (float)$expectedSalary > 99999999.99) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Expected salary must be 0 or a positive number.'], 422); return; }
                $this->flash('error', 'Expected salary must be 0 or a positive number.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $expectedSalary = (float)$expectedSalary;
        } else {
            $expectedSalary = null;
        }

        if ($currentSalary !== null && $expectedSalary !== null && $currentSalary > $expectedSalary) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Expected salary must be greater than or equal to current salary.'], 422); return; }
            $this->flash('error', 'Expected salary must be greater than or equal to current salary.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $expYears = $this->input('total_experience_years');
        if ($expYears !== null && trim((string)$expYears) !== '') {
            if (!is_numeric($expYears) || (float)$expYears < 0 || (float)$expYears > 70) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Total experience years must be between 0 and 70.'], 422); return; }
                $this->flash('error', 'Total experience years must be between 0 and 70.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $expYears = (float)$expYears;
        } else {
            $expYears = null;
        }

        $userUpdates = [];
        $name = trim((string)$this->input('full_name', ''));
        if ($name !== '') {
            $userUpdates['full_name'] = mb_substr($name, 0, 100);
            Session::set('user_name', $userUpdates['full_name']);
        }

        require_once dirname(__DIR__) . '/Services/CandidateProfileService.php';

        $portfolioUrl = trim((string)$this->input('portfolio_url', $this->input('website_url', '')));
        if ($portfolioUrl !== '') {
            if (!CandidateProfileService::validateSafeUrl($portfolioUrl)) {
                $err = 'Invalid website URL format (must include http:// or https://).';
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $err], 422); return; }
                $this->flash('error', $err);
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $userUpdates['website_url'] = mb_substr($portfolioUrl, 0, 255);
        } else if ($this->input('portfolio_url') !== null || $this->input('website_url') !== null) {
            $userUpdates['website_url'] = null;
        }

        $linkedinUrl = trim((string)$this->input('linkedin_url', ''));
        if ($linkedinUrl !== '') {
            if (!CandidateProfileService::validateSafeUrl($linkedinUrl)) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid LinkedIn profile URL.'], 422); return; }
                $this->flash('error', 'Invalid LinkedIn profile URL.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $githubUrl = trim((string)$this->input('github_url', ''));
        if ($githubUrl !== '') {
            if (!CandidateProfileService::validateSafeUrl($githubUrl)) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid GitHub URL format (must include http:// or https://).'], 422); return; }
                $this->flash('error', 'Invalid GitHub URL format (must include http:// or https://).');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $userUpdates['github_url'] = mb_substr($githubUrl, 0, 255);
        } else if ($this->input('github_url') !== null) {
            $userUpdates['github_url'] = null;
        }

        $hasGenderPost = array_key_exists('gender', $_POST);
        $validatedGender = null;
        if ($hasGenderPost) {
            $rawGender = strtolower(trim((string)$this->input('gender', '')));
            // A03-BUG-07: Allowlist gender ENUM values before starting DB transaction
            if ($rawGender !== '' && !in_array($rawGender, ['male', 'female', 'other'], true)) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please select a valid gender option.'], 422); return; }
                $this->flash('error', 'Please select a valid gender option.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $validatedGender = $rawGender !== '' ? $rawGender : null;
        }

        $expectedUpdatedAt = trim((string)$this->input('expected_updated_at', ''));

        $saveRes = CandidateProfileService::savePersonalProfileAtomically(
            (int)Session::userId(),
            $expectedUpdatedAt,
            function (Profile $profileModel) use (
                $cityName,
                &$stateId,
                &$districtId,
                $talukaId,
                $villageId,
                &$stateName,
                &$districtName,
                $dob,
                $address,
                $pincode,
                $headline,
                $summary,
                $portfolioUrl,
                $linkedinUrl,
                $githubUrl,
                $currentCompany,
                $currentDesignation,
                $currentSalary,
                $expectedSalary,
                $expYears,
                $hasGenderPost,
                $validatedGender,
                $userUpdates
            ): void {
                $existingProfile = $profileModel->getByUserId(Session::userId());
                $submittedCountry = trim((string)$this->input('country', ''));
                $resolvedCountry = $submittedCountry !== '' ? mb_substr($submittedCountry, 0, 100) : ($existingProfile['country'] ?? 'India');
                if ($cityName !== '' && $stateId === null && $districtId === null && class_exists('SeekerPreferenceService')) {
                    $resolvedLoc = SeekerPreferenceService::resolveCityLocation(null, $cityName, $resolvedCountry === 'Outside India');
                    if ($resolvedCountry === 'Outside India') {
                        $stateId = null;
                        $districtId = null;
                        $stateName = null;
                        $districtName = null;
                    } else {
                        $stateId = $resolvedLoc['state_id'];
                        $districtId = $resolvedLoc['district_id'];
                        $stateName = $stateName ?: $resolvedLoc['state'];
                        $districtName = $districtName ?: $resolvedLoc['district'];
                    }
                }
                $prefLocsJson = $existingProfile['preferred_locations'] ?? null;
                if ($cityName !== '') {
                    $existingLocsArr = !empty($prefLocsJson) ? json_decode((string)$prefLocsJson, true) : [];
                    if (!is_array($existingLocsArr) || count($existingLocsArr) <= 1) {
                        $prefLocsJson = json_encode([$cityName], JSON_UNESCAPED_UNICODE);
                    }
                }

                // Partial-tab safe merge: only overwrite columns belonging to the submitted form section
                $updatePayload = [];
                if (array_key_exists('date_of_birth', $_POST)) $updatePayload['date_of_birth'] = $dob ?: null;
                if ($hasGenderPost) {
                    $updatePayload['gender'] = $validatedGender;
                }
                if (array_key_exists('address', $_POST)) $updatePayload['address'] = $address;
                if (array_key_exists('state_id', $_POST) || array_key_exists('district_id', $_POST) || array_key_exists('village_text', $_POST) || array_key_exists('village_custom', $_POST) || array_key_exists('country', $_POST) || array_key_exists('city', $_POST)) {
                    $updatePayload['city'] = $cityName !== '' ? $cityName : ($existingProfile['city'] ?? null);
                    $updatePayload['state'] = $stateName !== '' ? $stateName : ($resolvedCountry === 'Outside India' ? null : ($existingProfile['state'] ?? null));
                    $updatePayload['district'] = $districtName !== '' ? $districtName : ($resolvedCountry === 'Outside India' ? null : ($existingProfile['district'] ?? null));
                    $updatePayload['state_id'] = $stateId ?: ($resolvedCountry === 'Outside India' ? null : ($existingProfile['state_id'] ?? null));
                    $updatePayload['district_id'] = $districtId ?: ($resolvedCountry === 'Outside India' ? null : ($existingProfile['district_id'] ?? null));
                    $updatePayload['taluka_id'] = $talukaId ?: null;
                    $updatePayload['village_id'] = $villageId ?: null;
                    $updatePayload['country'] = $resolvedCountry;
                    $updatePayload['preferred_locations'] = $prefLocsJson;
                }
                if (array_key_exists('pincode', $_POST)) $updatePayload['pincode'] = $pincode ?: null;
                if (array_key_exists('profile_headline', $_POST)) $updatePayload['profile_headline'] = $headline;
                if (array_key_exists('profile_summary', $_POST)) $updatePayload['profile_summary'] = $summary;
                if (array_key_exists('portfolio_url', $_POST) || array_key_exists('website_url', $_POST)) {
                    $updatePayload['portfolio_url'] = $portfolioUrl !== '' ? mb_substr($portfolioUrl, 0, 255) : null;
                }
                if (array_key_exists('linkedin_url', $_POST)) {
                    $updatePayload['linkedin_url'] = $linkedinUrl !== '' ? mb_substr($linkedinUrl, 0, 255) : null;
                }
                if (array_key_exists('github_url', $_POST)) {
                    $updatePayload['github_url'] = $githubUrl !== '' ? mb_substr($githubUrl, 0, 255) : null;
                }
                if (array_key_exists('current_company', $_POST)) $updatePayload['current_company'] = $currentCompany;
                if (array_key_exists('current_designation', $_POST)) $updatePayload['current_designation'] = $currentDesignation;
                if (array_key_exists('current_salary', $_POST)) $updatePayload['current_salary'] = $currentSalary;
                if (array_key_exists('expected_salary', $_POST)) $updatePayload['expected_salary'] = $expectedSalary;
                if (array_key_exists('total_experience_years', $_POST)) $updatePayload['total_experience_years'] = $expYears;
                if (array_key_exists('notice_period', $_POST)) $updatePayload['notice_period'] = $this->input('notice_period') ?: null;

                if (!empty($updatePayload)) {
                    $profileModel->createOrUpdate(Session::userId(), $updatePayload);
                }

                if (!empty($userUpdates)) {
                    if (!class_exists('AccountSecurityService', false)) {
                        require_once dirname(__DIR__) . '/Services/AccountSecurityService.php';
                    }
                    AccountSecurityService::updateBaseUserProfile((int) Session::userId(), $userUpdates);
                }
            }
        );

        if (!$saveRes['success']) {
            if (!empty($saveRes['conflict'])) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $saveRes['error'], 'code' => 409], 409); return; }
            } else {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => $saveRes['error']], 500); return; }
            }
            $this->flash('error', $saveRes['error']);
            $this->redirect(url('/seeker/profile'));
            return;
        }
        
        $profileModel->calculateCompletion(Session::userId());
        logActivity('profile_updated', 'Personal info updated', 'user', Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Profile updated successfully!']);
            return;
        }
        $this->flash('success', 'Profile updated successfully!');
        $this->redirect(url('/seeker/profile'));
    }
    
    public function updateEducation(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal info first.'], 422); return; }
            $this->flash('error', 'Please complete personal info first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $eduId = $this->input('id') ?: $this->input('education_id');
        $isEdit = !empty($eduId) && is_numeric($eduId);

        if ($isEdit) {
            $existing = $profileModel->findEducationById((int)$eduId, (int)$profile['id']);
            if (!$existing) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Education record not found or access denied.'], 404); return; }
                $this->flash('error', 'Education record not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            $existingEdu = $profileModel->getEducation($profile['id']);
            if (count($existingEdu) >= 15) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 15 education entries reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 15 education entries reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $degree = trim((string)$this->input('degree', ''));
        if ($degree === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Degree / Qualification is required.'], 422); return; }
            $this->flash('error', 'Degree / Qualification is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $degree = mb_substr($degree, 0, 150);

        $institution = trim((string)$this->input('institution', ''));
        if ($institution === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Institution / School is required.'], 422); return; }
            $this->flash('error', 'Institution / School is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $institution = mb_substr($institution, 0, 200);

        $fieldOfStudy = trim((string)$this->input('field_of_study', ''));
        $fieldOfStudy = $fieldOfStudy !== '' ? mb_substr($fieldOfStudy, 0, 150) : null;

        $rawYear = $this->input('year_of_passing');
        $yearOfPassing = null;
        if ($rawYear !== null && trim((string)$rawYear) !== '') {
            $trimYear = trim((string)$rawYear);
            if (!is_numeric($trimYear) || !ctype_digit($trimYear)) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Year of passing must be a valid 4-digit year.'], 422); return; }
                $this->flash('error', 'Year of passing must be a valid 4-digit year.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $yearInt = (int)$trimYear;
            $maxYear = (int)date('Y') + 7;
            if ($yearInt < 1950 || $yearInt > $maxYear) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => "Invalid year of passing. Year must be between 1950 and {$maxYear}."], 422); return; }
                $this->flash('error', "Invalid year of passing. Year must be between 1950 and {$maxYear}.");
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $yearOfPassing = $yearInt;
        }

        $rawPercentage = $this->input('percentage');
        $percentage = null;
        if ($rawPercentage !== null && trim((string)$rawPercentage) !== '') {
            if (!is_numeric($rawPercentage)) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Percentage must be a valid number between 0 and 100.'], 422); return; }
                $this->flash('error', 'Percentage must be a valid number between 0 and 100.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $pctFloat = (float)$rawPercentage;
            if ($pctFloat < 0 || $pctFloat > 100) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Percentage must be between 0 and 100.'], 422); return; }
                $this->flash('error', 'Percentage must be between 0 and 100.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $percentage = round($pctFloat, 2);
        }

        // Duplicate education check
        $excludeId = $isEdit ? (int)$eduId : null;
        if ($profileModel->hasDuplicateEducation($profile['id'], $degree, $fieldOfStudy, $institution, $yearOfPassing, $excludeId)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'A duplicate education record already exists.'], 422); return; }
            $this->flash('error', 'A duplicate education record already exists.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $eduData = [
            'degree' => $degree,
            'field_of_study' => $fieldOfStudy,
            'institution' => $institution,
            'year_of_passing' => $yearOfPassing,
            'percentage' => $percentage,
        ];

        if ($isEdit) {
            $profileModel->updateEducation((int)$eduId, (int)$profile['id'], $eduData);
            $msg = 'Education updated successfully!';
        } else {
            $profileModel->addEducation($profile['id'], $eduData);
            $msg = 'Education added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }
    
    public function updateSkills(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal info first.'], 422); return; }
            $this->flash('error', 'Please complete personal info first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        
        $skills = [];
        $names = array_slice($_POST['skill_name'] ?? [], 0, 50);
        $levels = $_POST['skill_level'] ?? [];
        $allowedLevels = ['beginner', 'intermediate', 'advanced', 'expert'];
        $seen = [];

        foreach ($names as $i => $name) {
            $cleanName = mb_substr(trim(strip_tags((string)$name)), 0, 50);
            $lower = strtolower($cleanName);
            if (!empty($cleanName) && !isset($seen[$lower])) {
                $seen[$lower] = true;
                $lvl = strtolower(trim((string)($levels[$i] ?? 'intermediate')));
                $level = in_array($lvl, $allowedLevels, true) ? $lvl : 'intermediate';
                $skills[] = ['name' => $cleanName, 'level' => $level];
            }
        }
        $profileModel->syncSkills($profile['id'], $skills);
        $profileModel->calculateCompletion(Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Skills updated successfully!']);
            return;
        }
        $this->flash('success', 'Skills updated!');
        $this->redirect(url('/seeker/profile'));
    }
    
    public function updateExperience(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal info first.'], 422); return; }
            $this->flash('error', 'Please complete personal info first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $expId = $this->input('id') ?: $this->input('experience_id');
        $isEdit = !empty($expId) && is_numeric($expId);

        if ($isEdit) {
            $existing = $profileModel->findExperienceById((int)$expId, (int)$profile['id']);
            if (!$existing) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Experience record not found or access denied.'], 404); return; }
                $this->flash('error', 'Experience record not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            $existingExp = $profileModel->getExperience($profile['id']);
            if (count($existingExp) >= 20) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 20 experience entries reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 20 experience entries reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $companyName = trim((string)$this->input('company_name', ''));
        if ($companyName === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Company name is required.'], 422); return; }
            $this->flash('error', 'Company name is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $companyName = mb_substr($companyName, 0, 200);

        $designation = trim((string)$this->input('designation', ''));
        if ($designation === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Designation is required.'], 422); return; }
            $this->flash('error', 'Designation is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $designation = mb_substr($designation, 0, 150);

        $fromDate = trim((string)$this->input('from_date', ''));
        if ($fromDate === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Start date is required.'], 422); return; }
            $this->flash('error', 'Start date is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $parsedFrom = DateTime::createFromFormat('Y-m-d', $fromDate);
        if (!$parsedFrom || $parsedFrom->format('Y-m-d') !== $fromDate) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid start date format (YYYY-MM-DD required).'], 422); return; }
            $this->flash('error', 'Invalid start date format (YYYY-MM-DD required).');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        if ($parsedFrom > new DateTime()) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Start date cannot be in the future.'], 422); return; }
            $this->flash('error', 'Start date cannot be in the future.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $isCurrent = $this->input('is_current') ? 1 : 0;
        $toDate = null;
        if (!$isCurrent) {
            $rawTo = trim((string)$this->input('to_date', ''));
            if ($rawTo !== '') {
                $parsedTo = DateTime::createFromFormat('Y-m-d', $rawTo);
                if (!$parsedTo || $parsedTo->format('Y-m-d') !== $rawTo) {
                    if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid end date format (YYYY-MM-DD required).'], 422); return; }
                    $this->flash('error', 'Invalid end date format (YYYY-MM-DD required).');
                    $this->redirect(url('/seeker/profile'));
                    return;
                }
                if ($parsedTo > new DateTime()) {
                    if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'End date cannot be in the future for past roles.'], 422); return; }
                    $this->flash('error', 'End date cannot be in the future for past roles.');
                    $this->redirect(url('/seeker/profile'));
                    return;
                }
                if ($parsedTo < $parsedFrom) {
                    if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'To Date cannot be earlier than From Date.'], 422); return; }
                    $this->flash('error', 'To Date cannot be earlier than From Date.');
                    $this->redirect(url('/seeker/profile'));
                    return;
                }
                $toDate = $rawTo;
            }
        }

        $description = trim((string)$this->input('description', ''));
        $description = $description !== '' ? mb_substr($description, 0, 3000) : null;

        // Duplicate experience check
        $excludeId = $isEdit ? (int)$expId : null;
        if ($profileModel->hasDuplicateExperience($profile['id'], $companyName, $designation, $fromDate, $excludeId)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'A duplicate work experience record already exists.'], 422); return; }
            $this->flash('error', 'A duplicate work experience record already exists.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $expData = [
            'company_name' => $companyName,
            'designation' => $designation,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'is_current' => $isCurrent,
            'description' => $description,
        ];

        if ($isEdit) {
            $profileModel->updateExperience((int)$expId, (int)$profile['id'], $expData);
            $msg = 'Experience updated successfully!';
        } else {
            $profileModel->addExperience($profile['id'], $expData);
            $msg = 'Experience added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }
    
    public function uploadResume(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        if (!RateLimiter::acquireConcurrencySlot('upload', 6)) {
            RateLimiter::respond503(3, 'Upload service is temporarily busy. Please retry in a few seconds.');
            return;
        }
        $file = $this->file('resume');
        // A04-BUG-04: Distinguish UPLOAD_ERR_NO_FILE from size/server upload errors
        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please select a resume file.'], 400); return; }
            $this->flash('error', 'Please select a resume file.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $maxMb = function_exists('getMaxResumeMb') ? getMaxResumeMb() : 5;
            $errMsg = match ($file['error']) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => "Resume file exceeds the maximum allowed upload size ({$maxMb}MB).",
                UPLOAD_ERR_PARTIAL => 'Resume upload was interrupted. Please try again.',
                default => 'Resume upload failed (error code ' . (int)$file['error'] . ').',
            };
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $errMsg], 400); return; }
            $this->flash('error', $errMsg);
            $this->redirect(url('/seeker/profile'));
            return;
        }
        
        $maxResume = function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : MAX_RESUME_SIZE;
        $result = uploadFile($file, 'resumes', ALLOWED_RESUME_TYPES, $maxResume);
        if (!$result['success']) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $result['error']], 400); return; }
            $this->flash('error', $result['error']);
            $this->redirect(url('/seeker/profile'));
            return;
        }
        
        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if ($profile && !empty($profile['resume_path'])) {
            $oldPath = (string)$profile['resume_path'];
            // Preserve old resume file if any existing application still references it
            $inUseByApps = (new Application())->countBySeekerResume((int)Session::userId(), $oldPath);
            if ($inUseByApps === 0) {
                foreach ([ROOT_PATH . '/writable/uploads/' . ltrim($oldPath, '/'), UPLOAD_PATH . '/' . ltrim($oldPath, '/')] as $op) {
                    nhSafeUnlink($op);
                }
            }
        }

        $profileModel->createOrUpdate(Session::userId(), [
            'resume_path' => $result['path'],
            'resume_original_name' => $result['original_name']
        ]);
        if (class_exists('CandidateProfileService')) {
            CandidateProfileService::clearCompletenessCache((int)Session::userId());
        }
        $profileModel->calculateCompletion(Session::userId());
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated((int)Session::userId());
        }
        logActivity('resume_uploaded', 'Resume uploaded: ' . $result['original_name'], 'user', Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Resume uploaded successfully!', 'path' => $result['path']]);
            return;
        }
        $this->flash('success', 'Resume uploaded successfully!');
        $this->redirect(url('/seeker/profile'));
    }

    public function removeResume(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile || empty($profile['resume_path'])) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'No resume to remove.'], 404);
                return;
            }
            $this->flash('error', 'No resume to remove.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $resumeFile = (string)$profile['resume_path'];
        $inUseByApps = (new Application())->countBySeekerResume((int)Session::userId(), $resumeFile);
        if ($inUseByApps === 0) {
            $candidatePaths = [
                ROOT_PATH . '/writable/uploads/' . ltrim($resumeFile, '/'),
                UPLOAD_PATH . '/' . ltrim($resumeFile, '/'),
            ];
            foreach ($candidatePaths as $p) {
                nhSafeUnlink($p);
            }
        }

        $profileModel->createOrUpdate(Session::userId(), [
            'resume_path' => null,
            'resume_original_name' => null
        ]);
        if (class_exists('CandidateProfileService')) {
            CandidateProfileService::clearCompletenessCache((int)Session::userId());
        }
        $profileModel->calculateCompletion(Session::userId());
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onUserMutated((int)Session::userId());
        }
        logActivity('resume_deleted', 'Profile resume removed', 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Resume removed.']);
            return;
        }
        $this->flash('success', 'Resume removed.');
        $this->redirect(url('/seeker/profile'));
    }
    
    public function uploadPhoto(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;
        $file = $this->file('photo');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please select a photo.'], 400); return; }
            $this->flash('error', 'Please select a photo.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $userId = (int) Session::userId();
        $result = AccountSecurityService::replaceUserAvatar($userId, $file);
        if (!$result['success']) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $result['error']], 400); return; }
            $this->flash('error', $result['error']);
            $this->redirect(url('/seeker/profile'));
            return;
        }

        logActivity('photo_uploaded', 'Profile photo updated', 'user', $userId);

        if ($this->isAjax()) {
            $this->json(['success' => true, 'path' => asset('uploads/' . $result['path']), 'message' => 'Photo updated!']);
            return;
        }
        $this->flash('success', 'Photo updated!');
        $this->redirect(url('/seeker/profile'));
    }

    public function removePhoto(): void {
        $userId = (int) Session::userId();
        $hadPhoto = !empty((new User())->findById($userId)['profile_photo']);
        $this->removeProfilePhoto();
        if ($hadPhoto) {
            logActivity('photo_removed', 'Profile photo removed', 'user', $userId);
        }
    }

    /**
     * Delete an education entry
     */
    public function deleteEducation(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteEducation((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Education record not found or access denied.'], 404);
                return;
            }
            $this->flash('error', 'Education record not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('education_deleted', 'Education record deleted (ID: ' . (int)$id . ')', 'user', Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Education record removed.']);
            return;
        }
        $this->flash('success', 'Education record removed.');
        $this->redirect(url('/seeker/profile'));
    }

    /**
     * Delete a work experience entry
     */
    public function deleteExperience(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteExperience((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'Experience record not found or access denied.'], 404);
                return;
            }
            $this->flash('error', 'Experience record not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('experience_deleted', 'Experience record deleted (ID: ' . (int)$id . ')', 'user', Session::userId());
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Experience record removed.']);
            return;
        }
        $this->flash('success', 'Experience record removed.');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // PROJECTS HANDLERS
    // ===================================================

    public function updateProject(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal profile first.'], 422); return; }
            $this->flash('error', 'Please complete personal profile first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $projId = $this->input('id') ?: $this->input('project_id');
        $isEdit = !empty($projId) && is_numeric($projId);

        if ($isEdit) {
            $existing = $profileModel->findProjectById((int)$projId, (int)$profile['id']);
            if (!$existing) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Project not found or access denied.'], 404); return; }
                $this->flash('error', 'Project not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            $existingList = $profileModel->getProjects((int)$profile['id']);
            if (count($existingList) >= 20) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 20 projects reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 20 projects reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $title = trim((string)$this->input('title', ''));
        if ($title === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Project title is required.'], 422); return; }
            $this->flash('error', 'Project title is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $title = mb_substr($title, 0, 200);

        require_once dirname(__DIR__) . '/Services/CandidateProfileService.php';

        $projectUrl = trim((string)$this->input('project_url', ''));
        if ($projectUrl !== '' && !CandidateProfileService::validateSafeUrl($projectUrl)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid Project URL format or target.'], 422); return; }
            $this->flash('error', 'Invalid Project URL format or target.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $githubUrl = trim((string)$this->input('github_url', ''));
        if ($githubUrl !== '' && !CandidateProfileService::validateSafeUrl($githubUrl)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid GitHub repository URL format or target.'], 422); return; }
            $this->flash('error', 'Invalid GitHub repository URL format or target.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $demoUrl = trim((string)$this->input('demo_url', ''));
        if ($demoUrl !== '' && !CandidateProfileService::validateSafeUrl($demoUrl)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid Live Demo URL format or target.'], 422); return; }
            $this->flash('error', 'Invalid Live Demo URL format or target.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $isOngoing = (int)$this->input('is_ongoing', 0) === 1;
        $startDate = $this->input('start_date') ?: null;
        $endDate   = $isOngoing ? null : ($this->input('end_date') ?: null);

        $dateCheck = CandidateProfileService::validateDateRange($startDate, $endDate, $isOngoing);
        if (!$dateCheck['valid']) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $dateCheck['error']], 422); return; }
            $this->flash('error', $dateCheck['error']);
            $this->redirect(url('/seeker/profile'));
            return;
        }

        // Duplicate check
        $excludeId = $isEdit ? (int)$projId : null;
        if ($profileModel->hasDuplicateProject((int)$profile['id'], $title, $excludeId)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'A project with this title already exists.'], 422); return; }
            $this->flash('error', 'A project with this title already exists.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $data = [
            'title'        => $title,
            'role'         => trim((string)$this->input('role', '')) !== '' ? mb_substr(trim((string)$this->input('role')), 0, 150) : null,
            'technologies' => trim((string)$this->input('technologies', '')) !== '' ? mb_substr(trim((string)$this->input('technologies')), 0, 255) : null,
            'project_url'  => $projectUrl !== '' ? mb_substr($projectUrl, 0, 255) : null,
            'github_url'   => $githubUrl !== '' ? mb_substr($githubUrl, 0, 255) : null,
            'demo_url'     => $demoUrl !== '' ? mb_substr($demoUrl, 0, 255) : null,
            'start_date'   => $startDate,
            'end_date'     => $endDate,
            'is_ongoing'   => $isOngoing ? 1 : 0,
            'description'  => trim((string)$this->input('description', '')) !== '' ? mb_substr(trim((string)$this->input('description')), 0, 3000) : null,
        ];

        if ($isEdit) {
            $profileModel->updateProject((int)$projId, (int)$profile['id'], $data);
            $msg = 'Project updated successfully!';
        } else {
            $profileModel->addProject((int)$profile['id'], $data);
            $msg = 'Project added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('project_saved', "Project {$title} saved", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }

    public function deleteProject(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteProject((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Project not found or access denied.'], 404); return; }
            $this->flash('error', 'Project not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('project_deleted', "Project ID {$id} deleted", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Project deleted successfully.']);
            return;
        }
        $this->flash('success', 'Project deleted successfully.');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // CERTIFICATIONS HANDLERS
    // ===================================================

    public function updateCertification(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal profile first.'], 422); return; }
            $this->flash('error', 'Please complete personal profile first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $certId = $this->input('id') ?: $this->input('certification_id');
        $isEdit = !empty($certId) && is_numeric($certId);

        if ($isEdit) {
            $existing = $profileModel->findCertificationById((int)$certId, (int)$profile['id']);
            if (!$existing) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Certification not found or access denied.'], 404); return; }
                $this->flash('error', 'Certification not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            $existingList = $profileModel->getCertifications((int)$profile['id']);
            if (count($existingList) >= 20) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 20 certifications reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 20 certifications reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $title = trim((string)$this->input('title', ''));
        if ($title === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Certification title is required.'], 422); return; }
            $this->flash('error', 'Certification title is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $title = mb_substr($title, 0, 200);

        $issuer = trim((string)$this->input('issuing_organization', ''));
        if ($issuer === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Issuing organization is required.'], 422); return; }
            $this->flash('error', 'Issuing organization is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $issuer = mb_substr($issuer, 0, 200);

        require_once dirname(__DIR__) . '/Services/CandidateProfileService.php';

        $credUrl = trim((string)$this->input('credential_url', ''));
        if ($credUrl !== '' && !CandidateProfileService::validateSafeUrl($credUrl)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid Credential URL format or target.'], 422); return; }
            $this->flash('error', 'Invalid Credential URL format or target.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $doesNotExpire = (int)$this->input('does_not_expire', 0) === 1;
        $issueDate     = $this->input('issue_date') ?: null;
        $expiryDate    = $doesNotExpire ? null : ($this->input('expiry_date') ?: null);

        $dateCheck = CandidateProfileService::validateDateRange($issueDate, $expiryDate, $doesNotExpire);
        if (!$dateCheck['valid']) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => $dateCheck['error']], 422); return; }
            $this->flash('error', $dateCheck['error']);
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $excludeId = $isEdit ? (int)$certId : null;
        if ($profileModel->hasDuplicateCertification((int)$profile['id'], $title, $issuer, $excludeId)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'This certification is already recorded on your profile.'], 422); return; }
            $this->flash('error', 'This certification is already recorded on your profile.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $data = [
            'title'                => $title,
            'issuing_organization' => $issuer,
            'issue_date'           => $issueDate,
            'expiry_date'          => $expiryDate,
            'does_not_expire'      => $doesNotExpire ? 1 : 0,
            'credential_id'        => trim((string)$this->input('credential_id', '')) !== '' ? mb_substr(trim((string)$this->input('credential_id')), 0, 150) : null,
            'credential_url'       => $credUrl !== '' ? mb_substr($credUrl, 0, 255) : null,
        ];

        if ($isEdit) {
            $profileModel->updateCertification((int)$certId, (int)$profile['id'], $data);
            $msg = 'Certification updated successfully!';
        } else {
            $profileModel->addCertification((int)$profile['id'], $data);
            $msg = 'Certification added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('certification_saved', "Certification {$title} saved", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }

    public function deleteCertification(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteCertification((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Certification not found or access denied.'], 404); return; }
            $this->flash('error', 'Certification not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('certification_deleted', "Certification ID {$id} deleted", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Certification deleted successfully.']);
            return;
        }
        $this->flash('success', 'Certification deleted successfully.');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // LANGUAGES HANDLERS
    // ===================================================

    public function updateLanguages(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal profile first.'], 422); return; }
            $this->flash('error', 'Please complete personal profile first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $langId = $this->input('id') ?: $this->input('language_id');
        $isEdit = !empty($langId) && is_numeric($langId);

        if ($isEdit) {
            $ownStmt = getDB()->prepare("SELECT id FROM jobseeker_languages WHERE id = ? AND profile_id = ? LIMIT 1");
            $ownStmt->execute([(int)$langId, (int)$profile['id']]);
            if (!$ownStmt->fetchColumn()) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Language not found or access denied.'], 404); return; }
                $this->flash('error', 'Language not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            // A03-BUG-09: Match maximum record cap enforced on other profile modules
            $existingLangs = $profileModel->getLanguages((int)$profile['id']);
            if (count($existingLangs) >= 20) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 20 languages reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 20 languages reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }
        $name = trim((string)$this->input('language_name', ''));
        if ($name === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Language name is required.'], 422); return; }
            $this->flash('error', 'Language name is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $name = mb_substr($name, 0, 100);

        $validProf = ['basic', 'conversational', 'fluent', 'native'];
        $prof = strtolower(trim((string)$this->input('proficiency', 'conversational')));
        if (!in_array($prof, $validProf, true)) {
            $prof = 'conversational';
        }

        $excludeId = $isEdit ? (int)$langId : null;
        if ($profileModel->hasDuplicateLanguage((int)$profile['id'], $name, $excludeId)) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Language already added.'], 422); return; }
            $this->flash('error', 'Language already added.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $data = [
            'language_name' => $name,
            'can_read'      => (int)$this->input('can_read', 0) === 1 ? 1 : 0,
            'can_write'     => (int)$this->input('can_write', 0) === 1 ? 1 : 0,
            'can_speak'     => (int)$this->input('can_speak', 0) === 1 ? 1 : 0,
            'proficiency'   => $prof,
        ];

        if ($isEdit) {
            $profileModel->updateLanguage((int)$langId, (int)$profile['id'], $data);
            $msg = 'Language updated successfully!';
        } else {
            $profileModel->addLanguage((int)$profile['id'], $data);
            $msg = 'Language added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('language_saved', "Language {$name} saved", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }

    public function deleteLanguage(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteLanguage((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Language not found or access denied.'], 404); return; }
            $this->flash('error', 'Language not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('language_deleted', "Language ID {$id} deleted", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Language removed successfully.']);
            return;
        }
        $this->flash('success', 'Language removed successfully.');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // ACHIEVEMENTS HANDLERS
    // ===================================================

    public function updateAchievement(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Please complete personal profile first.'], 422); return; }
            $this->flash('error', 'Please complete personal profile first.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $achId = $this->input('id') ?: $this->input('achievement_id');
        $isEdit = !empty($achId) && is_numeric($achId);

        if ($isEdit) {
            $existing = $profileModel->findAchievementById((int)$achId, (int)$profile['id']);
            if (!$existing) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Achievement not found or access denied.'], 404); return; }
                $this->flash('error', 'Achievement not found or access denied.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        } else {
            $existingList = $profileModel->getAchievements((int)$profile['id']);
            if (count($existingList) >= 20) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Maximum limit of 20 achievements reached.'], 422); return; }
                $this->flash('error', 'Maximum limit of 20 achievements reached.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $title = trim((string)$this->input('title', ''));
        if ($title === '') {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Achievement title is required.'], 422); return; }
            $this->flash('error', 'Achievement title is required.');
            $this->redirect(url('/seeker/profile'));
            return;
        }
        $title = mb_substr($title, 0, 200);

        $issuer = trim((string)$this->input('issuer', ''));
        $issuer = $issuer !== '' ? mb_substr($issuer, 0, 200) : null;

        $dateReceived = $this->input('date_received') ?: null;
        if ($dateReceived) {
            $ts = strtotime($dateReceived);
            if ($ts === false || (int)date('Y', $ts) < 1950 || $ts > strtotime('+1 year')) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Invalid date received.'], 422); return; }
                $this->flash('error', 'Invalid date received.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
        }

        $data = [
            'title'         => $title,
            'issuer'        => $issuer,
            'date_received' => $dateReceived,
            'description'   => trim((string)$this->input('description', '')) !== '' ? mb_substr(trim((string)$this->input('description')), 0, 2000) : null,
        ];

        // A03-BUG-12: Prevent exact duplicate achievement records
        $dupAchSql = "SELECT id FROM jobseeker_achievements WHERE profile_id = ? AND LOWER(TRIM(title)) = LOWER(TRIM(?)) AND COALESCE(LOWER(TRIM(issuer)), '') = LOWER(TRIM(?)) AND COALESCE(date_received, '') = ?";
        $dupAchParams = [(int)$profile['id'], $title, (string)($issuer ?? ''), (string)($dateReceived ?? '')];
        if ($isEdit) {
            $dupAchSql .= " AND id != ?";
            $dupAchParams[] = (int)$achId;
        }
        $dupAchStmt = getDB()->prepare($dupAchSql . " LIMIT 1");
        $dupAchStmt->execute($dupAchParams);
        if ($dupAchStmt->fetchColumn()) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'A duplicate achievement record already exists.'], 422); return; }
            $this->flash('error', 'A duplicate achievement record already exists.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        if ($isEdit) {
            $profileModel->updateAchievement((int)$achId, (int)$profile['id'], $data);
            $msg = 'Achievement updated successfully!';
        } else {
            $profileModel->addAchievement((int)$profile['id'], $data);
            $msg = 'Achievement added successfully!';
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('achievement_saved', "Achievement {$title} saved", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg]);
            return;
        }
        $this->flash('success', $msg);
        $this->redirect(url('/seeker/profile'));
    }

    public function deleteAchievement(string $id): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $profileModel = new Profile();
        $profile = $profileModel->getByUserId(Session::userId());
        if (!$profile) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Profile not found.'], 404); return; }
            $this->flash('error', 'Profile not found.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $deleted = $profileModel->deleteAchievement((int)$id, (int)$profile['id']);
        if (!$deleted) {
            if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Achievement not found or access denied.'], 404); return; }
            $this->flash('error', 'Achievement not found or access denied.');
            $this->redirect(url('/seeker/profile'));
            return;
        }

        $profileModel->calculateCompletion(Session::userId());
        logActivity('achievement_deleted', "Achievement ID {$id} deleted", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Achievement deleted successfully.']);
            return;
        }
        $this->flash('success', 'Achievement deleted successfully.');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // CAREER PREFERENCES & AVAILABILITY
    // ===================================================

    public function updateCareerPreferences(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $validModes = ['on_site', 'hybrid', 'remote', 'any'];
        $workMode = strtolower(trim((string)$this->input('work_mode_preference', 'any')));
        if (!in_array($workMode, $validModes, true)) {
            $workMode = 'any';
        }

        $validShifts = ['day', 'night', 'flexible'];
        $shift = strtolower(trim((string)$this->input('shift_preference', 'flexible')));
        if (!in_array($shift, $validShifts, true)) {
            $shift = 'flexible';
        }

        $validAvail = ['immediate', '15_days', '1_month', '2_months', '3_months', 'serving_notice'];
        $avail = strtolower(trim((string)$this->input('availability_status', 'immediate')));
        if (!in_array($avail, $validAvail, true)) {
            $avail = 'immediate';
        }

        $expectedSalary = $this->input('expected_salary');
        if ($expectedSalary !== null && trim((string)$expectedSalary) !== '') {
            if (!is_numeric($expectedSalary) || (float)$expectedSalary < 0 || (float)$expectedSalary > 99999999.99) {
                if ($this->isAjax()) { $this->json(['success' => false, 'error' => 'Expected salary must be 0 or a positive number.'], 422); return; }
                $this->flash('error', 'Expected salary must be 0 or a positive number.');
                $this->redirect(url('/seeker/profile'));
                return;
            }
            $expectedSalary = (float)$expectedSalary;
        } else {
            $expectedSalary = null;
        }

        $profileModel = new Profile();
        $workTypeSyncMap = [
            'remote'  => json_encode(['remote']),
            'hybrid'  => json_encode(['hybrid']),
            'on_site' => json_encode(['onsite']),
        ];
        $data = [
            'work_mode_preference' => $workMode,
            'preferred_work_type'  => $workTypeSyncMap[$workMode] ?? null,
            'shift_preference'     => $shift,
            'availability_status'  => $avail,
            'notice_period'        => trim((string)$this->input('notice_period', '')) !== '' ? mb_substr(trim((string)$this->input('notice_period')), 0, 50) : null,
            'willing_to_relocate'  => (int)$this->input('willing_to_relocate', 0) === 1 ? 1 : 0,
            'preferred_job_type'   => trim((string)$this->input('preferred_job_type', '')) !== '' ? mb_substr(trim((string)$this->input('preferred_job_type')), 0, 50) : null,
            'is_actively_looking'  => (int)$this->input('is_actively_looking', 1) === 1 ? 1 : 0,
            'expected_salary'      => $expectedSalary,
        ];

        $profileModel->createOrUpdate(Session::userId(), $data);
        $profileModel->calculateCompletion(Session::userId());
        logActivity('career_preferences_updated', 'Career preferences updated', 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Career preferences saved successfully!']);
            return;
        }
        $this->flash('success', 'Career preferences saved successfully!');
        $this->redirect(url('/seeker/profile'));
    }

    // ===================================================
    // PRIVACY & VISIBILITY CONTROLS
    // ===================================================

    public function updatePrivacy(): void {
        $this->requireRole(ROLE_JOBSEEKER);
        if (!$this->validateCsrf()) return;

        $isVisible = (int)$this->input('is_visible_to_recruiters', 0) === 1 ? 1 : 0;
        $hideContact = (int)$this->input('hide_contact_info', 0) === 1 ? 1 : 0;

        $profileModel = new Profile();
        $profileModel->createOrUpdate(Session::userId(), [
            'is_visible_to_recruiters' => $isVisible,
            'hide_contact_info'        => $hideContact,
        ]);

        logActivity('privacy_settings_updated', "Profile privacy updated: visible={$isVisible}, hideContact={$hideContact}", 'user', Session::userId());

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Privacy settings updated successfully!']);
            return;
        }
        $this->flash('success', 'Privacy settings updated successfully!');
        $this->redirect(url('/seeker/profile'));
    }
}

