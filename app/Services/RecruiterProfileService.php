<?php
/**
 * NexHire - Recruiter & Employer Profile Service
 * 
 * Enforces business logic and strict separation of:
 * 1. Recruiter User Account
 * 2. Recruiter Personal & Professional Profile
 * 3. Company / Employer Profile
 * 4. Company Verification & KYC Lifecycle
 * 5. Subscription & Quota Orthogonality
 * 6. Job Posting Permissions
 */

class RecruiterProfileService {

    /**
     * Supported Employer / Business Types
     */
    public const COMPANY_TYPES = [
        'company'            => 'Company (General)',
        'individual'         => 'Individual Employer',
        'consultancy'        => 'Consultancy / Staffing Agency',
        'recruitment_agency' => 'Recruitment Agency',
        'startup'            => 'Startup',
        'proprietorship'     => 'Sole Proprietorship',
        'partnership'        => 'Partnership Firm',
        'llp'                => 'Limited Liability Partnership (LLP)',
        'pvt_ltd'            => 'Private Limited Company',
        'public_ltd'         => 'Public Limited Company',
    ];

    /**
     * Get all supported company types
     */
    public static function getCompanyTypes(): array {
        return self::COMPANY_TYPES;
    }

    /**
     * Required KYC Documents and Legal details per company type
     */
    public static function getRequirementsForType(string $type): array {
        return match ($type) {
            'individual' => [
                'requires_company_doc' => false,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'PAN Card / Aadhaar Card / Passport',
                'company_doc_types'    => null,
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => 'Individual Employer',
                'description'          => 'Personal identity verification required (PAN / Aadhaar). Business registration is optional.',
            ],
            'proprietorship' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Proprietor PAN Card / Aadhaar',
                'company_doc_types'    => 'Shop Act License / GST Certificate / MSME Udyam',
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => 'Sole Proprietorship',
                'description'          => 'Proprietor identity + business registration (GST or Shop Act or MSME/Udyam) required.',
            ],
            'partnership' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Partner PAN Card / Govt Photo ID',
                'company_doc_types'    => 'Partnership Deed / GST Certificate / Registration Certificate',
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => 'Partnership Firm',
                'description'          => 'Partnership deed and firm PAN/GST required.',
            ],
            'llp' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Designated Partner PAN / Aadhaar',
                'company_doc_types'    => 'LLP Agreement / Certificate of Incorporation / GST Certificate',
                'requires_gstin'       => true,
                'requires_pan'         => true,
                'requires_cin'         => true, // LLPIN
                'label'                => 'Limited Liability Partnership (LLP)',
                'description'          => 'MCA Incorporation Certificate (LLPIN), Firm PAN, and GST Certificate required.',
            ],
            'pvt_ltd', 'public_ltd' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Director / Authorised Signatory PAN',
                'company_doc_types'    => 'Certificate of Incorporation (COI) / GST Certificate / PAN',
                'requires_gstin'       => true,
                'requires_pan'         => true,
                'requires_cin'         => true,
                'label'                => ($type === 'public_ltd') ? 'Public Limited Company' : 'Private Limited Company',
                'description'          => 'CIN (Corporate Identification Number), Certificate of Incorporation, and Company PAN/GSTIN required.',
            ],
            'consultancy', 'recruitment_agency' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Authorized Recruiter Govt Photo ID / PAN',
                'company_doc_types'    => 'Agency License / GST Certificate / Shop Act / MSME Certificate',
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => ($type === 'recruitment_agency') ? 'Recruitment Agency' : 'Consultancy / Staffing Agency',
                'description'          => 'Consultancy registration/GST certificate and recruiter identity verification required.',
            ],
            'startup' => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Founder / Director Govt Photo ID',
                'company_doc_types'    => 'DPIIT Recognition Certificate / COI / GST Certificate',
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => 'Startup',
                'description'          => 'Startup registration (DPIIT/COI/GST) and founder verification required.',
            ],
            default => [
                'requires_company_doc' => true,
                'requires_owner_doc'   => true,
                'owner_doc_types'      => 'Authorized Representative Photo ID',
                'company_doc_types'    => 'GST / MSME / Business Registration Certificate',
                'requires_gstin'       => false,
                'requires_pan'         => true,
                'requires_cin'         => false,
                'label'                => 'Company (General)',
                'description'          => 'Company registration certificate and authorized recruiter verification required.',
            ],
        };
    }

    /**
     * Validate Indian GSTIN format (15 characters)
     * Format: 2 digits state code + 10 chars PAN + 1 char entity code + 'Z' + 1 checksum digit/char
     */
    public static function validateGstin(?string $gstin): bool {
        if (empty($gstin)) return true; // Optional field unless strictly enforced
        $clean = strtoupper(trim($gstin));
        return (bool) preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $clean);
    }

    /**
     * Validate Indian Permanent Account Number (PAN) format (10 characters)
     * Format: 5 uppercase letters + 4 digits + 1 uppercase letter
     */
    public static function validatePan(?string $pan): bool {
        if (empty($pan)) return true;
        $clean = strtoupper(trim($pan));
        return (bool) preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]{1}$/', $clean);
    }

    /**
     * Validate Corporate Identification Number (CIN) or Registration Number
     * Standard Indian CIN: 21 characters (e.g. U72200MH2020PTC123456)
     * Or alphanumeric registration code 6-25 characters
     */
    public static function validateCin(?string $cin): bool {
        if (empty($cin)) return true;
        $clean = strtoupper(trim($cin));
        if (preg_match('/^[LU][0-9]{5}[A-Z]{2}[0-9]{4}[A-Z]{3}[0-9]{6}$/', $clean)) {
            return true;
        }
        // General company/LLP registration code
        return (bool) preg_match('/^[A-Z0-9\-\/]{6,25}$/', $clean);
    }

    /**
     * Calculate dynamic profile completeness for recruiter & employer
     * 
     * Mathematically weighted:
     * - Recruiter Personal & Professional Information: 40%
     * - Company Profile Details & Locations: 40%
     * - Legal Information & KYC Verification: 20%
     * 
     * Returns itemized breakdown so dashboard and profile screens can guide the user.
     */
    /**
     * Clear recruiter completeness cache
     */
    public static function clearCompletenessCache(int $userId): void {
        if (!class_exists('Cache')) {
            require_once dirname(__DIR__) . '/Core/Cache.php';
        }
        Cache::forget("recruiter_completeness_{$userId}");
    }

    /**
     * Calculate dynamic completeness score for Recruiter + Company profile (0-100%).
     * 
     * Breakdown:
     * - Recruiter Profile Details: 40%
     * - Company Profile Details & Locations: 40%
     * - Legal Information & KYC Verification: 20%
     * 
     * Returns itemized breakdown so dashboard and profile screens can guide the user.
     */
    public static function calculateCompleteness(int $userId, bool $forceRefresh = false): array {
        if (!class_exists('Cache')) {
            require_once dirname(__DIR__) . '/Core/Cache.php';
        }
        $cacheKey = "recruiter_completeness_{$userId}";
        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if ($cached !== null && is_array($cached)) {
                return $cached;
            }
        }

        $db = getDB();

        // 1. Fetch User data
        $uStmt = $db->prepare("SELECT id, full_name, email, mobile, profile_photo, bio, linkedin_url FROM users WHERE id = ?");
        $uStmt->execute([$userId]);
        $user = \App\Core\Crypto::decryptRow($uStmt->fetch(PDO::FETCH_ASSOC) ?: null, ['mobile' => 'users.mobile'], false) ?: [];

        // 2. Fetch Recruiter Profile data
        $rpStmt = $db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = ?");
        $rpStmt->execute([$userId]);
        $rp = \App\Core\Crypto::decryptRow($rpStmt->fetch(PDO::FETCH_ASSOC) ?: null, [
            'phone'           => 'recruiter_profiles.phone',
            'alternate_phone' => 'recruiter_profiles.alternate_phone',
        ], false) ?: [];

        // 3. Fetch Company data
        $company = null;
        if (!empty($rp['company_id'])) {
            if (!class_exists('Company', false)) {
                require_once dirname(__DIR__) . '/Models/Company.php';
            }
            $cStmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
            $cStmt->execute([$rp['company_id']]);
            $rawCompany = $cStmt->fetch(PDO::FETCH_ASSOC);
            $company = $rawCompany ? Company::decryptRecord($rawCompany) : null;
        }

        $missingItems = [];

        // SECTION 1: Recruiter Personal & Professional Profile (40 pts max)
        $recruiterScore = 0;
        $recruiterMax = 40;

        if (!empty($user['full_name'])) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Full Name';
        }

        if (!empty($user['profile_photo'])) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Profile Photo / Avatar';
        }

        if (!empty($user['mobile']) || !empty($rp['phone'])) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Contact Mobile Number';
        }

        if (!empty($rp['designation'])) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Professional Designation';
        }

        if (!empty($rp['department'])) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Department';
        }

        $bio = trim((string)($rp['bio'] ?? $user['bio'] ?? ''));
        if (!empty($bio)) {
            $recruiterScore += 5;
        } else {
            $missingItems[] = 'Professional Bio';
        }

        if (!empty($rp['experience_years']) && (int)$rp['experience_years'] > 0) {
            $recruiterScore += 4;
        } else {
            $missingItems[] = 'Years of Recruiting Experience';
        }

        $specialties = trim((string)($rp['hiring_specialties'] ?? ''));
        if (!empty($specialties)) {
            $recruiterScore += 3;
        } else {
            $missingItems[] = 'Hiring Specialties / Roles';
        }

        $linkedin = trim((string)($rp['linkedin_url'] ?? $user['linkedin_url'] ?? ''));
        if (!empty($linkedin)) {
            $recruiterScore += 3;
        } else {
            $missingItems[] = 'LinkedIn Profile URL';
        }

        // SECTION 2: Company / Employer Profile (40 pts max)
        $companyScore = 0;
        $companyMax = 40;

        if ($company) {
            if (!empty($company['name'])) {
                $companyScore += 5;
            } else {
                $missingItems[] = 'Company Display Name';
            }

            if (!empty($company['legal_name'])) {
                $companyScore += 5;
            } else {
                $missingItems[] = 'Legal Entity Name';
            }

            if (!empty($company['company_type'])) {
                $companyScore += 4;
            } else {
                $missingItems[] = 'Business / Entity Type';
            }

            if (!empty($company['industry'])) {
                $companyScore += 5;
            } else {
                $missingItems[] = 'Industry';
            }

            if (!empty($company['employee_count'])) {
                $companyScore += 4;
            } else {
                $missingItems[] = 'Company Size';
            }

            if (!empty($company['logo_path'])) {
                $companyScore += 5;
            } else {
                $missingItems[] = 'Company Brand Logo';
            }

            $desc = trim((string)($company['description'] ?? ''));
            if (!empty($desc) && mb_strlen($desc) >= 30) {
                $companyScore += 5;
            } else {
                $missingItems[] = 'Company Description / About Us';
            }

            $hasLoc = (!empty($company['address']) && (!empty($company['state_id']) || !empty($company['state'])) && (!empty($company['district_id']) || !empty($company['district'])));
            if ($hasLoc) {
                $companyScore += 7;
            } else {
                $missingItems[] = 'Company Office Location & Address';
            }
        } else {
            $missingItems[] = 'Company Profile (Not setup yet)';
        }

        // SECTION 3: Legal & Verification / KYC (20 pts max)
        $kycScore = 0;
        $kycMax = 20;

        $hasLegalId = false;
        if ($company && (!empty($company['gstin']) || !empty($company['pan']) || !empty($company['cin']))) {
            $hasLegalId = true;
        }
        if ($hasLegalId) {
            $kycScore += 10;
        } else {
            $missingItems[] = 'Legal Identification (GSTIN / PAN / CIN)';
        }

        $ownerStatus = $rp['owner_document_status'] ?? 'not_submitted';
        $compStatus  = $company['company_document_status'] ?? 'not_submitted';
        $isVerified  = !empty($company['is_verified']) && (int)$company['is_verified'] === 1;

        if ($isVerified || ($ownerStatus === 'approved' && $compStatus === 'approved')) {
            $kycScore += 10;
        } elseif ($ownerStatus === 'pending' || $compStatus === 'pending') {
            $kycScore += 5; // Under review
        } else {
            $missingItems[] = 'KYC Documents Upload';
        }

        $totalScore = $recruiterScore + $companyScore + $kycScore;
        $totalMax = $recruiterMax + $companyMax + $kycMax;
        $percentage = (int) round(($totalScore / $totalMax) * 100);

        // Next recommended action
        $nextAction = ['url' => url('/recruiter/profile'), 'label' => 'Edit Recruiter Profile'];
        if (empty($company)) {
            $nextAction = ['url' => url('/recruiter/company'), 'label' => 'Create Company Profile'];
        } elseif (!$isVerified && $ownerStatus === 'not_submitted') {
            $nextAction = ['url' => url('/recruiter/approval'), 'label' => 'Submit KYC Verification'];
        } elseif ($percentage < 80) {
            $nextAction = ['url' => url('/recruiter/company'), 'label' => 'Complete Company Details'];
        }

        $result = [
            'percentage'       => $percentage,
            'recruiter_score'  => $recruiterScore,
            'recruiter_max'    => $recruiterMax,
            'company_score'    => $companyScore,
            'company_max'      => $companyMax,
            'kyc_score'        => $kycScore,
            'kyc_max'          => $kycMax,
            'missing_items'    => $missingItems,
            'is_kyc_approved'  => $isVerified,
            'kyc_status_badge' => $isVerified ? 'verified' : ($ownerStatus === 'pending' || $compStatus === 'pending' ? 'under_review' : 'action_needed'),
            'next_action'      => $nextAction,
        ];

        if (class_exists('Cache')) {
            Cache::set($cacheKey, $result, 300);
        }
        return $result;
    }

    /**
     * Sanitize rich text input safely to prevent XSS without corrupting formatting
     */
    public static function sanitizeRichText(?string $input): ?string {
        if ($input === null) return null;
        $trimmed = trim($input);
        if ($trimmed === '') return '';

        // Strip dangerous tags (scripts, iframes, styles, objects, inputs)
        $stripped = preg_replace('#<script(.*?)>(.*?)</script>#is', '', $trimmed);
        $stripped = preg_replace('#<iframe(.*?)>(.*?)</iframe>#is', '', $stripped);
        $stripped = preg_replace('#<style(.*?)>(.*?)</style>#is', '', $stripped);
        $stripped = preg_replace('#<object(.*?)>(.*?)</object>#is', '', $stripped);
        $stripped = preg_replace('#<embed(.*?)>(.*?)</embed>#is', '', $stripped);
        $stripped = preg_replace('#<form(.*?)>(.*?)</form>#is', '', $stripped);
        
        // Strip javascript: pseudo-protocol and on* event handlers
        $stripped = preg_replace('/\b(on\w+)\s*=\s*(["\'][^"\']*["\']|[^\s>]+)/i', '', $stripped);
        $stripped = preg_replace('/href\s*=\s*["\']\s*javascript:[^"\']*["\']/i', 'href="#"', $stripped);

        // Sanitize allowed HTML tags: p, br, b, strong, i, em, ul, ol, li, h2, h3, h4
        return strip_tags($stripped, '<p><br><b><strong><i><em><ul><ol><li><h2><h3><h4>');
    }
}
