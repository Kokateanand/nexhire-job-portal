<?php

namespace App\Services\DataTransfer;

use PDO;
use InvalidArgumentException;

/**
 * Entity persistence, snapshot rollback, and streaming export query builders for DataTransferService.
 */
trait DataTransferPersistenceTrait {
    // =========================================================================
    // INTERNAL ENTITY CRUD & SNAPSHOT HELPERS
    // =========================================================================

    private static function captureEntitySnapshot(string $entity, int $recordId, PDO $db): array {
        switch ($entity) {
            case 'jobs':
                $stmt = $db->prepare("SELECT * FROM jobs WHERE id = ?");
                $stmt->execute([$recordId]);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            case 'users':
            case 'recruiters':
                $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$recordId]);
                return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            default:
                return self::captureExtendedSnapshot($entity, $recordId, $db);
        }
    }

    private static function updateEntityRecord(string $entity, int $recordId, array $data, PDO $db, array $allowedFields = []): void {
        switch ($entity) {
            case 'jobs':
                // Check allowable update fields
                $can = fn($f) => empty($allowedFields) || in_array($f, $allowedFields, true);

                $updates = [];
                $params = [];

                if ($can('title') && !empty($data['title'])) {
                    $updates[] = "title = ?";
                    $params[] = $data['title'];
                }
                if ($can('description') && !empty($data['description'])) {
                    $updates[] = "description = ?";
                    $params[] = $data['description'];
                }
                if ($can('requirements') && !empty($data['requirements'])) {
                    $updates[] = "requirements = ?";
                    $params[] = $data['requirements'];
                }
                if ($can('salary_min') && isset($data['salary_min']) && $data['salary_min'] !== '') {
                    $updates[] = "salary_min = ?";
                    $params[] = (float)$data['salary_min'];
                }
                if ($can('salary_max') && isset($data['salary_max']) && $data['salary_max'] !== '') {
                    $updates[] = "salary_max = ?";
                    $params[] = (float)$data['salary_max'];
                }
                if ($can('salary_display') && !empty($data['salary_display'])) {
                    $updates[] = "salary_display = ?";
                    $params[] = $data['salary_display'];
                }
                if ($can('work_type') && !empty($data['work_type'])) {
                    $updates[] = "work_type = ?";
                    $params[] = strtolower($data['work_type']);
                }
                if ($can('job_type') && !empty($data['job_type'])) {
                    $updates[] = "job_type = ?";
                    $params[] = strtolower($data['job_type']);
                }
                if ($can('skills') && !empty($data['skills'])) {
                    $str = trim((string)$data['skills']);
                    if (str_starts_with($str, '[') && str_ends_with($str, ']') && json_decode($str) !== null) {
                        $skillsJson = $str;
                    } else {
                        $parts = array_values(array_filter(array_map('trim', explode(',', $str))));
                        $skillsJson = json_encode($parts, JSON_UNESCAPED_UNICODE);
                    }
                    $updates[] = "skills_required = ?";
                    $params[] = $skillsJson;
                }
                if ($can('vacancies') && !empty($data['vacancies'])) {
                    $updates[] = "vacancies = ?";
                    $params[] = (int)$data['vacancies'];
                }
                if ($can('status') && !empty($data['status'])) {
                    $updates[] = "status = ?";
                    $params[] = strtolower($data['status']);
                }
                if ($can('external_id') && !empty($data['external_id'])) {
                    $updates[] = "external_id = ?";
                    $params[] = trim($data['external_id']);
                }

                if (!empty($updates)) {
                    $updates[] = "updated_at = NOW()";
                    $params[] = $recordId;
                    $sql = "UPDATE jobs SET " . implode(', ', $updates) . " WHERE id = ?";
                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);
                }
                break;

            case 'recruiters':
            case 'users':
                $can = fn($f) => empty($allowedFields) || in_array($f, $allowedFields, true);

                $updates = [];
                $params = [];

                if ($can('full_name') && !empty($data['full_name'])) {
                    $updates[] = "full_name = ?";
                    $params[] = $data['full_name'];
                }
                if ($can('mobile') && !empty($data['mobile'])) {
                    $rawMob = trim((string)$data['mobile']);
                    $updates[] = "mobile = ?";
                    $params[] = \App\Core\Crypto::encryptField($rawMob, 'users.mobile', false);
                    $updates[] = "mobile_hash = ?";
                    $params[] = \App\Core\Crypto::blindIndex($rawMob, 'users.mobile', true);
                }
                if ($can('job_title') && !empty($data['job_title'])) {
                    $updates[] = "job_title = ?";
                    $params[] = $data['job_title'];
                } elseif ($can('job_title') && !empty($data['designation'])) {
                    $updates[] = "job_title = ?";
                    $params[] = $data['designation'];
                }
                if ($can('bio') && !empty($data['bio'])) {
                    $updates[] = "bio = ?";
                    $params[] = $data['bio'];
                }
                if ($can('status') && !empty($data['status'])) {
                    $updates[] = "status = ?";
                    $params[] = strtolower($data['status']);
                }
                if ($can('preferred_language') && !empty($data['preferred_language'])) {
                    $updates[] = "preferred_language = ?";
                    $params[] = strtolower($data['preferred_language']);
                }

                if (!empty($updates)) {
                    $updates[] = "updated_at = NOW()";
                    $params[] = $recordId;
                    $sql = "UPDATE users SET " . implode(', ', $updates) . " WHERE id = ?";
                    $stmt = $db->prepare($sql);
                    $stmt->execute($params);
                }
                break;

            default:
                self::updateExtendedRecord($entity, $recordId, $data, $db, $allowedFields);
                break;
        }
    }

    private static function createEntityRecord(string $entity, array $data, int $currentUserId, PDO $db, bool $sendWelcomeEmail = false, array &$createdMeta = [], array &$runtimeCache = []): int {
        switch ($entity) {
            case 'users':
                $defaultPass = self::generatePlaceholderPasswordHash();
                $stmt = $db->prepare("
                    INSERT INTO users 
                    (full_name, email, mobile, mobile_hash, password_hash, role, status, job_title, bio, preferred_language, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                ");
                $role = !empty($data['role']) && in_array(strtolower((string)$data['role']), ['jobseeker', 'recruiter'], true) ? strtolower((string)$data['role']) : 'jobseeker';
                $status = !empty($data['status']) && in_array(strtolower((string)$data['status']), ['active', 'pending', 'pending_verification', 'unverified', 'suspended'], true) ? strtolower((string)$data['status']) : 'active';
                $rawLang = strtolower((string)($data['preferred_language'] ?? 'en'));
                $lang = in_array($rawLang, ['en', 'hi', 'mr'], true) ? $rawLang : 'en';
                $rawUserMob = !empty($data['mobile']) ? trim((string)$data['mobile']) : null;

                $stmt->execute([
                    $data['full_name'],
                    strtolower($data['email']),
                    $rawUserMob !== null ? \App\Core\Crypto::encryptField($rawUserMob, 'users.mobile', false) : null,
                    $rawUserMob !== null ? \App\Core\Crypto::blindIndex($rawUserMob, 'users.mobile', true) : null,
                    $defaultPass,
                    $role,
                    $status,
                    $data['job_title'] ?? null,
                    $data['bio'] ?? null,
                    $lang
                ]);
                $newUserId = (int)$db->lastInsertId();

                if ($sendWelcomeEmail && class_exists('App\Services\EmailService')) {
                    // Send password reset / welcome email if option enabled
                    // EmailService::sendWelcome($data['email'], $data['full_name']);
                }

                return $newUserId;

            case 'recruiters':
                // 1. Resolve or create Company
                $companyName = trim($data['company_name']);
                $companySlug = slugify($companyName);
                $cStmt = $db->prepare("SELECT id FROM companies WHERE (name = ? OR slug = ?) AND deleted_at IS NULL LIMIT 1");
                $cStmt->execute([$companyName, $companySlug]);
                $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);

                if ($cRow) {
                    $companyId = (int)$cRow['id'];
                } else {
                    if ($companySlug === 'n-a') {
                        $companySlug .= '-' . substr(bin2hex(random_bytes(3)), 0, 5);
                    }
                    $insertComp = $db->prepare("
                        INSERT INTO companies 
                        (name, slug, official_email, phone, industry, website, city, state, country, address, status, created_at, updated_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
                    ");
                    $compStatus = !empty($data['status']) && in_array(strtolower($data['status']), ['active', 'inactive', 'pending'], true) ? strtolower($data['status']) : 'active';
                    $insertComp->execute([
                        $companyName,
                        $companySlug,
                        $data['official_email'] ?? strtolower($data['email']),
                        !empty($data['phone'] ?? ($data['mobile'] ?? null)) ? \App\Core\Crypto::encryptField((string)($data['phone'] ?? $data['mobile']), 'companies.phone', false) : null,
                        $data['industry'] ?? 'General',
                        $data['website'] ?? null,
                        $data['city'] ?? 'Mumbai',
                        $data['state'] ?? 'Maharashtra',
                        $data['country'] ?? 'India',
                        !empty($data['address']) ? \App\Core\Crypto::encryptField((string)$data['address'], 'companies.address', false) : null,
                        $compStatus
                    ]);
                    $companyId = (int)$db->lastInsertId();
                    $createdMeta['_auto_company_id'] = $companyId;
                }

                // 2. Create User account with role recruiter
                $defaultPass = self::generatePlaceholderPasswordHash();
                $uStmt = $db->prepare("
                    INSERT INTO users 
                    (full_name, email, mobile, mobile_hash, password_hash, role, status, job_title, bio, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, 'recruiter', ?, ?, ?, NOW(), NOW())
                ");
                $recStatus = !empty($data['status']) ? strtolower($data['status']) : 'active';
                $rawRecMob = !empty($data['mobile']) ? trim((string)$data['mobile']) : null;
                $uStmt->execute([
                    $data['full_name'],
                    strtolower($data['email']),
                    $rawRecMob !== null ? \App\Core\Crypto::encryptField($rawRecMob, 'users.mobile', false) : null,
                    $rawRecMob !== null ? \App\Core\Crypto::blindIndex($rawRecMob, 'users.mobile', true) : null,
                    $defaultPass,
                    $recStatus,
                    $data['designation'] ?? 'Talent Acquisition',
                    $data['bio'] ?? null
                ]);
                $userId = (int)$db->lastInsertId();

                // 3. Create recruiter_profiles entry
                $rpStmt = $db->prepare("
                    INSERT INTO recruiter_profiles 
                    (user_id, company_id, designation, phone, created_at, updated_at)
                    VALUES (?, ?, ?, ?, NOW(), NOW())
                ");
                $rawRpPhone = $data['mobile'] ?? ($data['phone'] ?? null);
                $rpStmt->execute([
                    $userId,
                    $companyId,
                    $data['designation'] ?? 'Talent Acquisition',
                    !empty($rawRpPhone) ? \App\Core\Crypto::encryptField((string)$rawRpPhone, 'recruiter_profiles.phone', false) : null
                ]);

                return $userId;

            case 'jobs':
                // 1. Resolve Company (scoped to current chunk runtime cache, never stale process-wide statics)
                $companyName = trim($data['company_name']);
                $companyCacheKey = strtolower($companyName);
                $companySlug = slugify($companyName);
                if (isset($runtimeCache['companies'][$companyCacheKey])) {
                    $companyId = $runtimeCache['companies'][$companyCacheKey];
                } else {
                    $cStmt = $db->prepare("SELECT id FROM companies WHERE name = ? LIMIT 1");
                    $cStmt->execute([$companyName]);
                    $cRow = $cStmt->fetch(PDO::FETCH_ASSOC);

                    if ($cRow) {
                        $companyId = (int)$cRow['id'];
                    } else {
                        $slugCheck = $db->prepare("SELECT id FROM companies WHERE slug = ? LIMIT 1");
                        $slugCheck->execute([$companySlug]);
                        if ($companySlug === 'n-a' || $slugCheck->fetchColumn()) {
                            $companySlug .= '-' . substr(bin2hex(random_bytes(3)), 0, 5);
                        }
                        $insertComp = $db->prepare("
                            INSERT INTO companies (name, slug, official_email, city, status, created_at, updated_at)
                            VALUES (?, ?, ?, ?, 'active', NOW(), NOW())
                        ");
                        $insertComp->execute([$companyName, $companySlug, $data['recruiter_email'] ?? 'recruitment@' . $companySlug . '.com', $data['city'] ?? 'Mumbai']);
                        $companyId = (int)$db->lastInsertId();
                        $createdMeta['_auto_company_id'] = $companyId;
                    }
                    $runtimeCache['companies'][$companyCacheKey] = $companyId;
                }

                // 2. Resolve Recruiter ID safely (handling foreign key constraints)
                $recruiterEmail = !empty($data['recruiter_email']) ? strtolower(trim($data['recruiter_email'])) : '';
                $recruiterId = null;
                if ($recruiterEmail !== '') {
                    if (isset($runtimeCache['recruiters'][$recruiterEmail])) {
                        $recruiterId = $runtimeCache['recruiters'][$recruiterEmail];
                    } else {
                        $rStmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                        $rStmt->execute([$recruiterEmail]);
                        $rUser = $rStmt->fetch(PDO::FETCH_ASSOC);
                        if ($rUser) {
                            $recruiterId = (int)$rUser['id'];
                        } else {
                            // Auto-create recruiter account for this email linked to the company
                            $defaultPass = self::generatePlaceholderPasswordHash();
                            $insR = $db->prepare("
                                INSERT INTO users (full_name, email, password_hash, role, status, created_at, updated_at)
                                VALUES (?, ?, ?, 'recruiter', 'active', NOW(), NOW())
                            ");
                            $recName = !empty($data['company_name']) ? trim($data['company_name']) . ' Recruiter' : 'Hiring Manager';
                            $insR->execute([$recName, $recruiterEmail, $defaultPass]);
                            $recruiterId = (int)$db->lastInsertId();
                            $createdMeta['_auto_recruiter_id'] = $recruiterId;

                            $insRp = $db->prepare("
                                INSERT INTO recruiter_profiles (user_id, company_id, designation, created_at, updated_at)
                                VALUES (?, ?, 'Hiring Lead', NOW(), NOW())
                            ");
                            $insRp->execute([$recruiterId, $companyId]);
                        }
                        $runtimeCache['recruiters'][$recruiterEmail] = $recruiterId;
                    }
                }

                if (!$recruiterId) {
                    $uStmt = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
                    $uStmt->execute([$currentUserId]);
                    $uRow = $uStmt->fetch(PDO::FETCH_ASSOC);
                    if ($uRow) {
                        $recruiterId = (int)$uRow['id'];
                    } else {
                        $fallback = $db->query("SELECT id FROM users WHERE role IN ('recruiter', 'admin') ORDER BY id ASC LIMIT 1")->fetchColumn();
                        if ($fallback) {
                            $recruiterId = (int)$fallback;
                        } else {
                            $defaultPass = self::generatePlaceholderPasswordHash();
                            $sysDomain = function_exists('siteDomainHost') ? siteDomainHost() : 'example.invalid';
                            $sysRecEmail = 'system.recruiter@' . $sysDomain;
                            $sysRecStmt = $db->prepare("INSERT INTO users (full_name, email, password_hash, role, status, created_at, updated_at) VALUES ('System Recruiter', ?, ?, 'recruiter', 'active', NOW(), NOW())");
                            $sysRecStmt->execute([$sysRecEmail, $defaultPass]);
                            $recruiterId = (int)$db->lastInsertId();
                            $createdMeta['_auto_recruiter_id'] = $recruiterId;
                        }
                    }
                }

                // 3. Resolve Category ID
                $catId = null;
                if (!empty($data['category'])) {
                    $catName = strtolower(trim($data['category']));
                    if (isset($runtimeCache['categories'][$catName])) {
                        $catId = $runtimeCache['categories'][$catName];
                    } else {
                        $catStmt = $db->prepare("SELECT id FROM job_categories WHERE name = ? LIMIT 1");
                        $catStmt->execute([$catName]);
                        $catRow = $catStmt->fetch(PDO::FETCH_ASSOC);
                        if ($catRow) $catId = (int)$catRow['id'];
                        $runtimeCache['categories'][$catName] = $catId;
                    }
                }

                // 4. Unique Job Slug
                $baseSlug = slugify($data['title']);
                $jobSlug = $baseSlug . '-' . substr(bin2hex(random_bytes(3)), 0, 5);

                $jStmt = $db->prepare("
                    INSERT INTO jobs 
                    (company_id, recruiter_id, title, slug, external_id, description, requirements, category_id,
                     location_text, city, salary_min, salary_max, salary_display, experience_min, experience_max,
                     work_type, job_type, skills_required, vacancies, status, source_type, created_at, updated_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'bulk_import', NOW(), NOW())
                ");

                $status = !empty($data['status']) && in_array(strtolower($data['status']), ['active', 'draft', 'pending_review', 'paused', 'closed', 'expired'], true) ? strtolower($data['status']) : 'active';
                $workType = !empty($data['work_type']) && in_array(strtolower($data['work_type']), ['onsite', 'remote', 'hybrid'], true) ? strtolower($data['work_type']) : 'onsite';
                $jobType = !empty($data['job_type']) && in_array(strtolower($data['job_type']), ['full_time', 'part_time', 'contract', 'internship', 'freelance'], true) ? strtolower($data['job_type']) : 'full_time';

                // Format skills as valid JSON for database check constraint
                $skillsJson = null;
                if (!empty($data['skills'])) {
                    if (is_array($data['skills'])) {
                        $skillsJson = json_encode(array_values($data['skills']), JSON_UNESCAPED_UNICODE);
                    } else {
                        $str = trim((string)$data['skills']);
                        if (str_starts_with($str, '[') && str_ends_with($str, ']') && json_decode($str) !== null) {
                            $skillsJson = $str;
                        } else {
                            $parts = array_values(array_filter(array_map('trim', explode(',', $str))));
                            $skillsJson = json_encode($parts, JSON_UNESCAPED_UNICODE);
                        }
                    }
                }

                $jStmt->execute([
                    $companyId,
                    $recruiterId,
                    $data['title'],
                    $jobSlug,
                    !empty($data['external_id']) ? trim($data['external_id']) : null,
                    $data['description'] ?? "Exciting opportunity for a {$data['title']}.",
                    $data['requirements'] ?? null,
                    $catId,
                    $data['location'] ?? ($data['city'] ?? 'India'),
                    $data['city'] ?? 'Mumbai',
                    isset($data['salary_min']) && $data['salary_min'] !== '' ? (float)$data['salary_min'] : null,
                    isset($data['salary_max']) && $data['salary_max'] !== '' ? (float)$data['salary_max'] : null,
                    $data['salary_display'] ?? null,
                    isset($data['experience_min']) && $data['experience_min'] !== '' ? (float)$data['experience_min'] : 0,
                    isset($data['experience_max']) && $data['experience_max'] !== '' ? (float)$data['experience_max'] : null,
                    $workType,
                    $jobType,
                    $skillsJson,
                    !empty($data['vacancies']) ? (int)$data['vacancies'] : 1,
                    $status
                ]);

                return (int)$db->lastInsertId();

            default:
                if (method_exists(self::class, 'createExtendedRecord')) {
                    return self::createExtendedRecord($entity, $data, $currentUserId, $db, $createdMeta, $runtimeCache);
                }
                throw new InvalidArgumentException("Unknown entity: {$entity}");
        }
    }

    protected static function restoreEntityRecord(string $entity, int $recordId, array $snapshot, PDO $db): void {
        if (empty($snapshot)) return;

        switch ($entity) {
            case 'jobs':
                $stmt = $db->prepare("
                    UPDATE jobs 
                    SET title = ?, description = ?, requirements = ?, salary_min = ?, salary_max = ?, salary_display = ?,
                        work_type = ?, job_type = ?, skills_required = ?, vacancies = ?, status = ?, external_id = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $snapshot['title'],
                    $snapshot['description'],
                    $snapshot['requirements'] ?? null,
                    $snapshot['salary_min'],
                    $snapshot['salary_max'],
                    $snapshot['salary_display'],
                    $snapshot['work_type'],
                    $snapshot['job_type'],
                    $snapshot['skills_required'],
                    $snapshot['vacancies'],
                    $snapshot['status'],
                    $snapshot['external_id'] ?? null,
                    $recordId
                ]);
                break;

            case 'recruiters':
            case 'users':
                $snapMobRaw = !empty($snapshot['mobile']) ? (string)$snapshot['mobile'] : null;
                $snapMobEnc = $snapMobRaw !== null ? \App\Core\Crypto::encryptField($snapMobRaw, 'users.mobile', false) : null;
                $snapMobPlain = $snapMobRaw !== null ? (\App\Core\Crypto::isEncrypted($snapMobRaw) ? \App\Core\Crypto::decrypt($snapMobRaw, 'users.mobile', false) : $snapMobRaw) : '';
                $snapMobHash = $snapMobPlain !== '' ? \App\Core\Crypto::blindIndex($snapMobPlain, 'users.mobile', true) : null;
                $stmt = $db->prepare("
                    UPDATE users 
                    SET full_name = ?, mobile = ?, mobile_hash = ?, job_title = ?, bio = ?, status = ?, preferred_language = ?, updated_at = NOW()
                    WHERE id = ?
                ");
                $stmt->execute([
                    $snapshot['full_name'],
                    $snapMobEnc,
                    $snapMobHash,
                    $snapshot['job_title'],
                    $snapshot['bio'],
                    $snapshot['status'],
                    $snapshot['preferred_language'] ?? 'en',
                    $recordId
                ]);
                break;

            default:
                self::restoreExtendedRecord($entity, $recordId, $snapshot, $db);
                break;
        }
    }

    protected static function buildExportQuery(string $entity, array $filters): array {
        $params = [];
        $where = [];
        $exportAll = !empty($filters['export_all']);

        switch ($entity) {
            case 'jobs':
                $sql = "
                    SELECT j.external_id, j.title, c.name as company_name, u.email as recruiter_email,
                           j.location_text as location, j.city, '' as state, jc.name as category,
                           j.salary_min, j.salary_max, j.salary_display, j.experience_min, j.experience_max,
                           j.work_type, j.job_type, j.skills_required as skills, j.vacancies, j.status,
                           j.description, j.requirements, j.created_at
                    FROM jobs j
                    LEFT JOIN companies c ON c.id = j.company_id
                    LEFT JOIN users u ON u.id = j.recruiter_id
                    LEFT JOIN job_categories jc ON jc.id = j.category_id
                ";
                $where[] = "j.deleted_at IS NULL";

                if (!$exportAll) {
                    if (!empty($filters['status'])) {
                        $where[] = "j.status = ?";
                        $params[] = $filters['status'];
                    }
                    if (!empty($filters['work_type'])) {
                        $where[] = "j.work_type = ?";
                        $params[] = $filters['work_type'];
                    }
                    if (!empty($filters['category'])) {
                        $where[] = "jc.name = ?";
                        $params[] = $filters['category'];
                    }
                    if (!empty($filters['date_from'])) {
                        $where[] = "j.created_at >= ?";
                        $params[] = $filters['date_from'] . ' 00:00:00';
                    }
                    if (!empty($filters['date_to'])) {
                        $where[] = "j.created_at <= ?";
                        $params[] = $filters['date_to'] . ' 23:59:59';
                    }
                    if (!empty($filters['q'])) {
                        $where[] = "(j.title LIKE ? OR c.name LIKE ? OR j.city LIKE ?)";
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                    }
                }

                $sql .= " WHERE " . implode(" AND ", $where);
                $sql .= " ORDER BY j.id DESC";
                break;

            case 'recruiters':
                $sql = "
                    SELECT u.full_name, u.email, u.mobile, c.name as company_name, rp.designation,
                           c.industry, c.website, c.official_email, c.phone, c.city, c.state,
                           c.country, c.address, u.status, u.bio, u.created_at
                    FROM users u
                    JOIN recruiter_profiles rp ON rp.user_id = u.id
                    JOIN companies c ON c.id = rp.company_id
                    WHERE u.role = 'recruiter' AND u.deleted_at IS NULL AND c.deleted_at IS NULL
                ";

                if (!$exportAll) {
                    if (!empty($filters['status'])) {
                        $where[] = "u.status = ?";
                        $params[] = $filters['status'];
                    }
                    if (!empty($filters['industry'])) {
                        $where[] = "c.industry = ?";
                        $params[] = $filters['industry'];
                    }
                    if (!empty($filters['date_from'])) {
                        $where[] = "u.created_at >= ?";
                        $params[] = $filters['date_from'] . ' 00:00:00';
                    }
                    if (!empty($filters['date_to'])) {
                        $where[] = "u.created_at <= ?";
                        $params[] = $filters['date_to'] . ' 23:59:59';
                    }
                    if (!empty($filters['q'])) {
                        $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR c.name LIKE ?)";
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                    }
                }

                if (!empty($where)) {
                    $sql .= " AND " . implode(" AND ", $where);
                }
                $sql .= " ORDER BY u.id DESC";
                break;

            case 'users':
                $sql = "
                    SELECT u.full_name, u.email, u.mobile, u.role, u.status,
                           u.job_title, u.bio, u.preferred_language, u.created_at
                    FROM users u
                    WHERE u.role != 'admin' AND u.deleted_at IS NULL
                ";

                if (!$exportAll) {
                    if (!empty($filters['role'])) {
                        $where[] = "u.role = ?";
                        $params[] = $filters['role'];
                    }
                    if (!empty($filters['status'])) {
                        $where[] = "u.status = ?";
                        $params[] = $filters['status'];
                    }
                    if (!empty($filters['date_from'])) {
                        $where[] = "u.created_at >= ?";
                        $params[] = $filters['date_from'] . ' 00:00:00';
                    }
                    if (!empty($filters['date_to'])) {
                        $where[] = "u.created_at <= ?";
                        $params[] = $filters['date_to'] . ' 23:59:59';
                    }
                    if (!empty($filters['q'])) {
                        $where[] = "(u.full_name LIKE ? OR u.email LIKE ? OR u.job_title LIKE ?)";
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                        $params[] = '%' . $filters['q'] . '%';
                    }
                }

                if (!empty($where)) {
                    $sql .= " AND " . implode(" AND ", $where);
                }
                $sql .= " ORDER BY u.id DESC";
                break;

            default:
                if (method_exists(self::class, 'buildExtendedExportQuery')) {
                    [$extSql, $extParams] = self::buildExtendedExportQuery($entity, $filters);
                    return ['sql' => $extSql, 'params' => $extParams];
                }
                throw new InvalidArgumentException("Unknown entity: {$entity}");
        }

        return ['sql' => $sql, 'params' => $params];
    }

    /**
     * Generate a random unguessable placeholder hash using User::hashPassword (Argon2id OWASP parameters).
     */
    private static function generatePlaceholderPasswordHash(): string {
        $raw = bin2hex(random_bytes(16)) . '!A1';
        $userModelPath = dirname(__DIR__, 2) . '/Models/User.php';
        if (!class_exists('User') && is_file($userModelPath)) {
            $baseModel = dirname(__DIR__, 2) . '/Core/Model.php';
            if (!class_exists('Model') && is_file($baseModel)) {
                require_once $baseModel;
            }
            require_once $userModelPath;
        }
        if (class_exists('User') && method_exists('User', 'hashPassword')) {
            return \User::hashPassword($raw);
        }
        $algo = (defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)) ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        $opts = ($algo === (defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : -1))
            ? ['memory_cost' => 19456, 'time_cost' => 2, 'threads' => 1]
            : ['cost' => 12];
        return password_hash($raw, $algo, $opts);
    }
}
