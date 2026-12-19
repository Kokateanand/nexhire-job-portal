<?php
class Company extends Model {
    protected string $table = 'companies';
    protected bool $softDelete = true;

    private const ENCRYPTED_KYC_FIELDS = ['pan', 'gstin', 'cin', 'kyc_document_hash', 'phone', 'address'];
    private const UPPERCASE_KYC_FIELDS = ['pan', 'gstin', 'cin'];

    /**
     * Encrypt company KYC/Tax identifiers before persistence using AES-256-GCM.
     */
    private function encryptWriteData(array $data): array {
        foreach (self::ENCRYPTED_KYC_FIELDS as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === null) {
                continue;
            }
            $raw = trim((string)$data[$field]);
            if ($raw === '') {
                $data[$field] = null;
                continue;
            }
            if (\App\Core\Crypto::isEncrypted($raw)) {
                $data[$field] = $raw;
                continue;
            }
            $normalized = in_array($field, self::UPPERCASE_KYC_FIELDS, true) ? strtoupper($raw) : $raw;
            $data[$field] = \App\Core\Crypto::encrypt($normalized, 'companies.' . $field);
        }
        return $data;
    }

    /**
     * Decrypt encrypted KYC/Tax columns on a company row when read.
     */
    public static function decryptRecord(?array $row): ?array {
        if (!$row) {
            return $row;
        }
        foreach (self::ENCRYPTED_KYC_FIELDS as $field) {
            if (isset($row[$field]) && is_string($row[$field]) && $row[$field] !== '') {
                $row[$field] = \App\Core\Crypto::decrypt($row[$field], 'companies.' . $field, false);
            }
        }
        return $row;
    }

    /**
     * Decrypt a list of company rows.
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
        'name',
        'legal_name',
        'company_type',
        'slug',
        'logo_path',
        'cover_path',
        'website',
        'official_email',
        'phone',
        'industry',
        'description',
        'mission',
        'culture',
        'benefits',
        'headquarters',
        'employee_count',
        'founded_year',
        'city',
        'district',
        'district_id',
        'taluka_id',
        'village_id',
        'state',
        'state_id',
        'country',
        'address',
        'gstin',
        'pan',
        'cin',
        'incorporation_date',
        'pincode',
        'is_verified',
        'verified_at',
        'status',
        'is_active',
        'company_document_path',
        'kyc_document_hash',
        'company_document_status',
        'kyc_status',
        'company_document_notes',
    ];
    
    public function getByRecruiterId(int $userId): ?array {
        $sql = "SELECT c.*, c.phone AS company_phone, rp.account_type, rp.hiring_for, rp.designation, rp.phone AS recruiter_phone,
                       u.full_name AS contact_person, u.email AS user_email, u.mobile AS user_mobile
                FROM companies c 
                JOIN recruiter_profiles rp ON c.id = rp.company_id 
                LEFT JOIN users u ON u.id = rp.user_id 
                WHERE rp.user_id = :uid AND c.deleted_at IS NULL AND (u.id IS NULL OR u.deleted_at IS NULL) LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute(['uid' => $userId]);
        $r = $stmt->fetch();
        if ($r) {
            if (isset($r['company_phone']) && is_string($r['company_phone']) && $r['company_phone'] !== '') {
                $r['phone'] = $r['company_phone'];
                unset($r['company_phone']);
            }
            $r = self::decryptRecord($r);
            $recPhone = !empty($r['recruiter_phone']) ? \App\Core\Crypto::decryptField((string)$r['recruiter_phone'], 'recruiter_profiles.phone', false) : '';
            $userMobile = !empty($r['user_mobile']) ? \App\Core\Crypto::decryptField((string)$r['user_mobile'], 'users.mobile', false) : '';
            unset($r['recruiter_phone']);
            $r['user_mobile'] = $userMobile;
            if ($recPhone !== '' && $recPhone !== null) {
                $r['phone'] = $recPhone;
            }
            $r['contact_phone'] = ($recPhone !== '' && $recPhone !== null) ? $recPhone : ($userMobile !== '' ? $userMobile : ($r['phone'] ?? ''));
            return $r;
        }

        // Auto-heal fallback: If recruiter profile or company association is missing
        $uStmt = $this->db->prepare("SELECT id, full_name, email, mobile, role FROM users WHERE id = :uid AND role = 'recruiter' AND deleted_at IS NULL LIMIT 1");
        $uStmt->execute(['uid' => $userId]);
        $user = $uStmt->fetch();
        if (!$user) {
            return null;
        }
        $userMob = !empty($user['mobile']) ? \App\Core\Crypto::decryptField((string)$user['mobile'], 'users.mobile', false) : '';

        // Check if recruiter profile exists
        $rpStmt = $this->db->prepare("SELECT * FROM recruiter_profiles WHERE user_id = :uid LIMIT 1");
        $rpStmt->execute(['uid' => $userId]);
        $rp = $rpStmt->fetch();

        $companyId = !empty($rp['company_id']) ? (int)$rp['company_id'] : null;
        if (!$companyId && class_exists('TeamAccessService')) {
            $cid = TeamAccessService::getAccessibleCompanyId($userId);
            if ($cid > 0) {
                $companyId = $cid;
            }
        }
        if ($companyId) {
            $cStmt = $this->db->prepare("SELECT * FROM companies WHERE id = :cid AND deleted_at IS NULL LIMIT 1");
            $cStmt->execute(['cid' => $companyId]);
            $comp = $cStmt->fetch();
            if ($comp) {
                $comp = self::decryptRecord($comp);
                $rpPhone = !empty($rp['phone']) ? \App\Core\Crypto::decryptField((string)$rp['phone'], 'recruiter_profiles.phone', false) : '';
                return array_merge($comp, [
                    'account_type' => $rp['account_type'] ?? 'company',
                    'hiring_for'   => $rp['hiring_for'] ?? 'own_company',
                    'designation'  => $rp['designation'] ?? 'Recruiter / Hiring Manager',
                    'phone'        => ($rpPhone !== '' && $rpPhone !== null) ? $rpPhone : ($userMob ?: ($comp['phone'] ?? '')),
                ]);
            }
        }

        return null;
    }

    /**
     * Explicitly provision a default company for a recruiter account
     */
    public function createDefaultCompanyForRecruiter(int $userId): ?array {
        $uStmt = $this->db->prepare("SELECT id, full_name, email, mobile, role FROM users WHERE id = :uid AND role = 'recruiter' AND deleted_at IS NULL LIMIT 1");
        $uStmt->execute(['uid' => $userId]);
        $user = $uStmt->fetch();
        if (!$user) {
            return null;
        }

        $compName = !empty($user['full_name']) ? trim($user['full_name']) . ' Enterprises' : 'Company #' . $userId;
        $companyId = $this->create([
            'name'           => $compName,
            'slug'           => slugify($compName) . '-' . uniqid(),
            'employee_count' => '1-10',
            'industry'       => 'Others',
            'status'         => 'pending',
            'is_verified'    => 0,
        ]);

        $plainMob = !empty($user['mobile']) ? \App\Core\Crypto::decryptField((string)$user['mobile'], 'users.mobile', false) : '';
        $encRpPhone = $plainMob !== '' ? \App\Core\Crypto::encryptField($plainMob, 'recruiter_profiles.phone', false) : '';

        $this->db->prepare("
            INSERT INTO recruiter_profiles (user_id, company_id, designation, phone, account_type, hiring_for, created_at, updated_at)
            VALUES (:uid, :cid, 'Hiring Manager', :phone, 'company', 'own_company', NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                company_id = VALUES(company_id),
                updated_at = NOW()
        ")->execute([
            'uid'   => $userId,
            'cid'   => $companyId,
            'phone' => $encRpPhone,
        ]);

        return $this->getByRecruiterId($userId);
    }
    
    public function createWithRecruiter(array $data, int $userId): int {
        if (empty($data['slug'])) {
            $data['slug'] = slugify($data['name'] ?? 'company') . '-' . uniqid();
        }
        $companyId = $this->create($data);
        // Link to recruiter profile robustly
        $this->execute("
            INSERT INTO recruiter_profiles (user_id, company_id, created_at, updated_at)
            VALUES (:uid, :cid, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                company_id = VALUES(company_id),
                updated_at = NOW()
        ", ['uid' => $userId, 'cid' => $companyId]);
        return $companyId;
    }
    
    public function countActive(): int {
        return $this->count("status = 'active'");
    }
    
    public function getVerified(int $limit = 20): array {
        $limit = max(1, (int) $limit);
        $stmt = $this->db->prepare("SELECT id, name, legal_name, company_type, slug, logo_path, website, official_email, industry, headquarters, employee_count, city, state, country, is_verified, verified_at, status, is_active, created_at FROM companies WHERE is_verified = 1 AND status = 'active' AND deleted_at IS NULL ORDER BY name ASC LIMIT :lim");
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return self::decryptRecords($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Verify foreign-key hierarchy location IDs and resolve state/district names from DB.
     */
    public function resolveOnboardingLocation(
        ?int $stateId,
        ?int $districtId,
        ?int $talukaId,
        ?int $villageId,
        string $customState = '',
        string $customDistrict = ''
    ): array {
        if ($talukaId) {
            $tChk = $this->db->prepare("SELECT id FROM talukas WHERE id = ? LIMIT 1");
            $tChk->execute([$talukaId]);
            if (!$tChk->fetchColumn()) {
                $talukaId = null;
            }
        }
        if ($villageId) {
            $vChk = $this->db->prepare("SELECT name FROM villages WHERE id = ? LIMIT 1");
            $vChk->execute([$villageId]);
            if ($vChk->fetchColumn() === false) {
                $villageId = null;
            }
        }

        $stateName = $customState;
        if ($stateId) {
            $stStmt = $this->db->prepare("SELECT name FROM states WHERE id = ? LIMIT 1");
            $stStmt->execute([$stateId]);
            $foundState = $stStmt->fetchColumn();
            if ($foundState) {
                $stateName = (string)$foundState;
            }
        }

        $districtName = $customDistrict;
        if ($districtId) {
            $dtStmt = $this->db->prepare("SELECT name FROM districts WHERE id = ? LIMIT 1");
            $dtStmt->execute([$districtId]);
            $foundDistrict = $dtStmt->fetchColumn();
            if ($foundDistrict) {
                $districtName = (string)$foundDistrict;
            }
        }

        return [
            'state_id'      => $stateId,
            'district_id'   => $districtId,
            'taluka_id'     => $talukaId,
            'village_id'    => $villageId,
            'state_name'    => $stateName,
            'district_name' => $districtName,
        ];
    }

    /**
     * Find an existing company by name (updating unverified location metadata) or create a new company.
     */
    public function findOrCreateForOnboarding(string $companyName, array $unverifiedUpdates, array $createDefaults): int {
        $stmt = $this->db->prepare("SELECT id, is_verified FROM companies WHERE name = :n AND deleted_at IS NULL LIMIT 1 FOR UPDATE");
        $stmt->execute(['n' => $companyName]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $companyId = (int)$existing['id'];
            if (empty($existing['is_verified'])) {
                $encAddr = !empty($unverifiedUpdates['address'])
                    ? \App\Core\Crypto::encryptField((string)$unverifiedUpdates['address'], 'companies.address', false)
                    : null;
                $upd = $this->db->prepare("UPDATE companies SET
                    city = COALESCE(:city, city),
                    state = COALESCE(:state, state),
                    district = COALESCE(:district, district),
                    state_id = COALESCE(:sid, state_id),
                    district_id = COALESCE(:did, district_id),
                    taluka_id = COALESCE(:tid, taluka_id),
                    village_id = COALESCE(:vid, village_id),
                    pincode = COALESCE(:pin, pincode),
                    address = COALESCE(:addr, address)
                    WHERE id = :cid");
                $upd->execute([
                    'city'     => $unverifiedUpdates['city'] ?? null,
                    'state'    => $unverifiedUpdates['state'] ?? null,
                    'district' => $unverifiedUpdates['district'] ?? null,
                    'sid'      => $unverifiedUpdates['state_id'] ?? null,
                    'did'      => $unverifiedUpdates['district_id'] ?? null,
                    'tid'      => $unverifiedUpdates['taluka_id'] ?? null,
                    'vid'      => $unverifiedUpdates['village_id'] ?? null,
                    'pin'      => $unverifiedUpdates['pincode'] ?? null,
                    'addr'     => $encAddr,
                    'cid'      => $companyId,
                ]);
            }
            return $companyId;
        }

        try {
            return $this->create($createDefaults);
        } catch (\Throwable $compEx) {
            $stmtRe = $this->db->prepare("SELECT id FROM companies WHERE name = :n AND deleted_at IS NULL LIMIT 1");
            $stmtRe->execute(['n' => $companyName]);
            $existingRe = $stmtRe->fetch(PDO::FETCH_ASSOC);
            if ($existingRe) {
                return (int)$existingRe['id'];
            }
            throw $compEx;
        }
    }

    /**
     * Insert or update the recruiter_profiles linkage during onboarding.
     */
    public function upsertRecruiterOnboardingProfile(int $userId, int $companyId, string $designation, string $phone, string $accountType, ?string $hiringFor): void {
        $encPhone = \App\Core\Crypto::encryptField($phone, 'recruiter_profiles.phone', false);
        $this->execute("
            INSERT INTO recruiter_profiles (user_id, company_id, designation, phone, account_type, hiring_for, created_at, updated_at)
            VALUES (:uid, :cid, :des, :phone, :atype, :hfor, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                company_id   = VALUES(company_id),
                designation  = VALUES(designation),
                phone        = VALUES(phone),
                account_type = VALUES(account_type),
                hiring_for   = VALUES(hiring_for),
                updated_at   = NOW()
        ", [
            'uid'   => $userId,
            'cid'   => $companyId,
            'des'   => $designation,
            'phone' => $encPhone,
            'atype' => $accountType,
            'hfor'  => $hiringFor,
        ]);
    }

    /**
     * Resolve fallback default company ID when an admin posts via API without specifying company_id.
     */
    public function getDefaultCompanyId(): int {
        return (int)$this->db->query("SELECT id FROM companies WHERE deleted_at IS NULL ORDER BY id ASC LIMIT 1")->fetchColumn();
    }

    /**
     * Check recruiter company profile status, subscription quota, and KYC verification for job posting.
     *
     * @return array{allowed: bool, error: string, company_id: int, kyc_approved: bool}
     */
    public function checkRecruiterPostingEligibility(int $userId): array {
        $stmt = $this->db->prepare("SELECT company_id FROM recruiter_profiles WHERE user_id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $companyId = (int)$stmt->fetchColumn();

        if (!$companyId) {
            return ['allowed' => false, 'error' => 'You must have an active company profile to post job listings.', 'company_id' => 0, 'kyc_approved' => false];
        }

        $compStmt = $this->db->prepare("SELECT is_active, status FROM companies WHERE id = ? LIMIT 1");
        $compStmt->execute([$companyId]);
        $compRow = $compStmt->fetch(PDO::FETCH_ASSOC);
        if (!$compRow || (int)$compRow['is_active'] === 0 || in_array($compRow['status'] ?? '', ['inactive', 'suspended'], true)) {
            return ['allowed' => false, 'error' => 'Your company profile is currently deactivated or suspended.', 'company_id' => $companyId, 'kyc_approved' => false];
        }

        $subStmt = $this->db->prepare("SELECT us.id, us.jobs_posted, sp.job_post_limit
            FROM user_subscriptions us
            JOIN subscription_plans sp ON sp.id = us.plan_id
            WHERE us.user_id = ? AND us.status = 'active' AND us.ends_at > NOW()
            LIMIT 1");
        $subStmt->execute([$userId]);
        $activeSub = $subStmt->fetch(PDO::FETCH_ASSOC);

        if ($activeSub) {
            if ($activeSub['job_post_limit'] !== null && (int)$activeSub['jobs_posted'] >= (int)$activeSub['job_post_limit']) {
                return ['allowed' => false, 'error' => 'Your plan posting limit has been reached. Please upgrade your plan to post more jobs.', 'company_id' => $companyId, 'kyc_approved' => false];
            }
        } else {
            $freePlanStmt = $this->db->query("SELECT job_post_limit FROM subscription_plans WHERE price = 0 AND is_active = 1 AND deleted_at IS NULL LIMIT 1");
            $freeLimit = (int)($freePlanStmt->fetchColumn() ?: 3);
            $freeCountStmt = $this->db->prepare("SELECT COUNT(*) FROM jobs WHERE recruiter_id = ? AND status IN ('active', 'published', 'pending_review')");
            $freeCountStmt->execute([$userId]);
            if ((int)$freeCountStmt->fetchColumn() >= $freeLimit) {
                return ['allowed' => false, 'error' => "Your free tier job posting limit ({$freeLimit} jobs) has been reached. Please upgrade your plan to post more jobs.", 'company_id' => $companyId, 'kyc_approved' => false];
            }
        }

        $kycStmt = $this->db->prepare("
            SELECT rp.owner_document_status, rp.account_type,
                   c.company_document_status, c.is_verified
            FROM recruiter_profiles rp
            LEFT JOIN companies c ON rp.company_id = c.id
            WHERE rp.user_id = ?
            LIMIT 1
        ");
        $kycStmt->execute([$userId]);
        $kycRow = $kycStmt->fetch(PDO::FETCH_ASSOC);

        $isKycApproved = false;
        if ($kycRow && ($kycRow['owner_document_status'] ?? '') === 'approved') {
            if (($kycRow['account_type'] ?? 'company') === 'individual') {
                $isKycApproved = true;
            } elseif (!empty($kycRow['is_verified']) || in_array($kycRow['company_document_status'] ?? '', ['verified', 'approved'], true)) {
                $isKycApproved = true;
            }
        }

        return [
            'allowed'      => true,
            'error'        => '',
            'company_id'   => $companyId,
            'kyc_approved' => $isKycApproved,
        ];
    }

    /**
     * Fetch active non-deleted companies for mock interview & selector dropdowns.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveDirectory(): array {
        return $this->query(
            "SELECT id, name, slug, industry FROM companies WHERE status = 'active' AND deleted_at IS NULL ORDER BY name ASC"
        );
    }
}
