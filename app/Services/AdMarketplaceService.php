<?php
/**
 * NexHire - Self-Service Ads & Featured Placement Marketplace Service
 * 
 * Production-ready Advertising Engine:
 * - Limited calendar slot inventory with atomic row-level concurrency locking
 * - 15-minute soft-hold reservation TTL
 * - Active jobs, banner images, company spotlight, and candidate profile promotions
 * - Price snapshotting with 18% GST calculation and invoicing
 * - Fast-track auto-approval for verified KYC accounts vs moderation queue
 * - Bot-filtered, 60s rate-limited impression and click tracking with uniqueness metrics
 * - Campaign lifecycle: pause, resume, duplicate, cancel, admin approve/reject with refund
 * - Placements & packages CRUD, blackout date reservations, and global kill switch
 */

class AdMarketplaceService {

    /**
     * Check if global advertising module is enabled
     */
    public static function isAdvertisingEnabled(): bool {
        return getSetting('advertising_enabled', '1') === '1'
            && getSetting('module_ads_enabled', '1') !== '0';
    }

    /**
     * Check if candidate/jobseeker profile boosts are enabled
     */
    public static function isJobseekerAdsEnabled(): bool {
        return getSetting('jobseeker_ads_enabled', '1') === '1'
            && getSetting('module_profile_boost_enabled', '1') !== '0'
            && getSetting('module_boosts_enabled', '1') !== '0';
    }

    /**
     * Check if fast-track auto approval is enabled
     */
    public static function isAutoApprovalEnabled(): bool {
        return getSetting('ad_auto_approval_enabled', '1') === '1';
    }

    /**
     * Update global advertising settings in site_settings table
     */
    public static function updateSettings(array $settings): bool {
        if (!empty($settings)) {
            $db = getDB();
            $placeholders = [];
            $params = [];
            foreach ($settings as $key => $val) {
                $placeholders[] = "(?, ?, 'advertising', 'text', '', NOW())";
                $params[] = (string)$key;
                $params[] = (string)$val;
            }
            $sql = "
                INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type, description, updated_at)
                VALUES " . implode(', ', $placeholders) . "
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()
            ";
            $db->prepare($sql)->execute($params);
        }
        if (class_exists('SettingsRegistry')) {
            \SettingsRegistry::invalidateCache();
        }
        if (function_exists('getSetting')) {
            getSetting('advertising_enabled', '1', true);
            getSetting('jobseeker_ads_enabled', '1', true);
            getSetting('ad_auto_approval_enabled', '1', true);
        }
        return true;
    }

    /**
     * Log status transition into ad_status_history audit trail
     */
    public static function logStatusChange(
        int $bookingId,
        string $toStatus,
        ?string $fromStatus = null,
        ?int $userId = null,
        ?string $reason = null,
        array $metadata = []
    ): void {
        try {
            $db = getDB();
            $metaJson = !empty($metadata) ? json_encode($metadata) : null;
            $stmt = $db->prepare("
                INSERT INTO ad_status_history (booking_id, from_status, to_status, changed_by_user_id, reason, metadata, created_at)
                VALUES (?, ?, ?, ?, ?, ?, NOW())
            ");
            $stmt->execute([$bookingId, $fromStatus, $toStatus, $userId, $reason, $metaJson]);
        } catch (\Throwable $e) {
            error_log("Failed to log ad_status_history: " . $e->getMessage());
        }
    }

    /**
     * Get audit status history for a booking
     */
    public static function getStatusHistory(int $bookingId): array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT h.*, h.changed_by_user_id as actor_id, u.full_name as changer_name, u.full_name as actor_name, u.role as actor_type, u.email as changer_email
            FROM ad_status_history h
            LEFT JOIN users u ON h.changed_by_user_id = u.id
            WHERE h.booking_id = ?
            ORDER BY h.id ASC
        ");
        $stmt->execute([$bookingId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get all placement slots
     */
    public static function getPlacements(bool $onlyActive = true): array {
        $db = getDB();
        $sql = "SELECT id, slug, name, page_module, position, desktop_dimensions, mobile_dimensions, description, max_concurrent, priority, allowed_ad_types, fallback_type, is_active FROM ad_placements" . ($onlyActive ? " WHERE is_active = 1" : "") . " ORDER BY priority DESC, id ASC";
        return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get placement by slug
     */
    public static function getPlacementBySlug(string $slug): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM ad_placements WHERE slug = ? LIMIT 1");
        $stmt->execute([$slug]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get placement by ID
     */
    public static function getPlacementById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM ad_placements WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Save (create or update) ad placement
     */
    public static function savePlacement(array $data, ?int $id = null): array {
        $db = getDB();
        $name = trim($data['name'] ?? '');
        $slug = trim($data['slug'] ?? '');
        if ($name === '') {
            return ['success' => false, 'error' => 'Placement name is required.'];
        }
        if ($slug === '') {
            $slug = preg_replace('/[^a-z0-9_]+/', '_', strtolower($name));
        }

        $pageModule = trim($data['page_module'] ?? 'general');
        $position = trim($data['position'] ?? 'middle');
        $desktopDim = trim($data['desktop_dimensions'] ?? '728x90');
        $mobileDim = trim($data['mobile_dimensions'] ?? '320x50');
        $description = trim($data['description'] ?? '');
        $maxConcurrent = max(1, (int)($data['max_concurrent'] ?? 4));
        $priority = (int)($data['priority'] ?? 10);
        $allowedTypes = trim($data['allowed_ad_types'] ?? 'sponsored_job,banner_image');
        $fallbackType = trim($data['fallback_type'] ?? 'house_ad');
        $isActive = !empty($data['is_active']) ? 1 : 0;

        if ($id && $id > 0) {
            $stmt = $db->prepare("
                UPDATE ad_placements SET
                    name = :name, slug = :slug, page_module = :page_module, position = :position,
                    desktop_dimensions = :desktop_dim, mobile_dimensions = :mobile_dim,
                    description = :desc, max_concurrent = :max_c, priority = :priority,
                    allowed_ad_types = :allowed, fallback_type = :fallback, is_active = :active,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                'name'        => $name,
                'slug'        => $slug,
                'page_module' => $pageModule,
                'position'    => $position,
                'desktop_dim' => $desktopDim,
                'mobile_dim'  => $mobileDim,
                'desc'        => $description,
                'max_c'       => $maxConcurrent,
                'priority'    => $priority,
                'allowed'     => $allowedTypes,
                'fallback'    => $fallbackType,
                'active'      => $isActive,
                'id'          => $id,
            ]);
            return ['success' => true, 'id' => $id, 'message' => 'Placement updated successfully.'];
        } else {
            $stmt = $db->prepare("
                INSERT INTO ad_placements (
                    name, slug, page_module, position, desktop_dimensions, mobile_dimensions,
                    description, max_concurrent, priority, allowed_ad_types, fallback_type,
                    is_active, created_at, updated_at
                ) VALUES (
                    :name, :slug, :page_module, :position, :desktop_dim, :mobile_dim,
                    :desc, :max_c, :priority, :allowed, :fallback,
                    :active, NOW(), NOW()
                )
            ");
            $stmt->execute([
                'name'        => $name,
                'slug'        => $slug,
                'page_module' => $pageModule,
                'position'    => $position,
                'desktop_dim' => $desktopDim,
                'mobile_dim'  => $mobileDim,
                'desc'        => $description,
                'max_c'       => $maxConcurrent,
                'priority'    => $priority,
                'allowed'     => $allowedTypes,
                'fallback'    => $fallbackType,
                'active'      => $isActive,
            ]);
            return ['success' => true, 'id' => (int)$db->lastInsertId(), 'message' => 'Placement created successfully.'];
        }
    }

    /**
     * Get duration packages
     */
    public static function getPackages(?int $placementId = null, bool $onlyActive = true): array {
        $db = getDB();
        $params = [];
        $where = [];
        if ($onlyActive) {
            $where[] = "is_active = 1";
        }
        if ($placementId !== null) {
            $where[] = "(placement_id IS NULL OR placement_id = ?)";
            $params[] = $placementId;
        }
        $whereSql = !empty($where) ? " WHERE " . implode(" AND ", $where) : "";
        $stmt = $db->prepare("SELECT id, placement_id, ad_type, name, duration_days, included_impressions, included_clicks, price, priority, is_active FROM ad_packages {$whereSql} ORDER BY priority DESC, duration_days ASC");
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get package by ID
     */
    public static function getPackageById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM ad_packages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Save (create or update) ad package
     */
    public static function savePackage(array $data, ?int $id = null): array {
        $db = getDB();
        $name = trim($data['name'] ?? '');
        if ($name === '') {
            return ['success' => false, 'error' => 'Package name is required.'];
        }

        $placementId = !empty($data['placement_id']) ? (int)$data['placement_id'] : null;
        $adType = trim($data['ad_type'] ?? 'sponsored_job');
        $durationDays = max(1, (int)($data['duration_days'] ?? 7));
        $includedImpressions = (int)($data['included_impressions'] ?? 0);
        $includedClicks = (int)($data['included_clicks'] ?? 0);
        $price = max(0.0, (float)($data['price'] ?? 0.0));
        $priority = (int)($data['priority'] ?? 0);
        $isActive = !empty($data['is_active']) ? 1 : 0;

        if ($id && $id > 0) {
            $stmt = $db->prepare("
                UPDATE ad_packages SET
                    placement_id = :pid, ad_type = :ad_type, name = :name,
                    duration_days = :days, included_impressions = :imp,
                    included_clicks = :clicks, price = :price, priority = :priority,
                    is_active = :active, updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                'pid'      => $placementId,
                'ad_type'  => $adType,
                'name'     => $name,
                'days'     => $durationDays,
                'imp'      => $includedImpressions,
                'clicks'   => $includedClicks,
                'price'    => $price,
                'priority' => $priority,
                'active'   => $isActive,
                'id'       => $id,
            ]);
            return ['success' => true, 'id' => $id, 'message' => 'Package updated successfully.'];
        } else {
            $stmt = $db->prepare("
                INSERT INTO ad_packages (
                    placement_id, ad_type, name, duration_days, included_impressions,
                    included_clicks, price, priority, is_active, created_at, updated_at
                ) VALUES (
                    :pid, :ad_type, :name, :days, :imp,
                    :clicks, :price, :priority, :active, NOW(), NOW()
                )
            ");
            $stmt->execute([
                'pid'      => $placementId,
                'ad_type'  => $adType,
                'name'     => $name,
                'days'     => $durationDays,
                'imp'      => $includedImpressions,
                'clicks'   => $includedClicks,
                'price'    => $price,
                'priority' => $priority,
                'active'   => $isActive,
            ]);
            return ['success' => true, 'id' => (int)$db->lastInsertId(), 'message' => 'Package created successfully.'];
        }
    }

    /**
     * Delete ad package
     */
    public static function deletePackage(int $id): bool {
        $db = getDB();
        $stmt = $db->prepare("DELETE FROM ad_packages WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Clean up expired cart soft-holds (15-minute TTL), activate scheduled campaigns, and complete expired campaigns
     */
    public static function cleanupExpiredHolds(): int {
        $db = getDB();
        $stmt = $db->prepare("UPDATE ad_bookings SET status = 'expired' WHERE status = 'cart' AND hold_expires_at <= NOW()");
        $stmt->execute();
        $holdsCount = $stmt->rowCount();

        self::activateScheduledCampaigns();
        self::completeExpiredCampaigns();
        return $holdsCount;
    }

    /**
     * Activate scheduled campaigns whose start_date has arrived (start_date <= CURDATE() <= end_date)
     */
    public static function activateScheduledCampaigns(): int {
        $db = getDB();
        $today = date('Y-m-d');
        $stmtFind = $db->prepare("
            SELECT b.id, b.promoted_type, b.promoted_id, b.user_id, b.booking_reference
            FROM ad_bookings b
            WHERE b.status = 'scheduled' AND b.start_date <= ? AND b.end_date >= ?
        ");
        $stmtFind->execute([$today, $today]);
        $scheduled = $stmtFind->fetchAll(PDO::FETCH_ASSOC);

        if (empty($scheduled)) {
            return 0;
        }

        $bookingIds = array_values(array_unique(array_map(static fn ($b): int => (int)$b['id'], $scheduled)));
        $phIds = implode(',', array_fill(0, count($bookingIds), '?'));
        $db->prepare("UPDATE ad_bookings SET status = 'active', updated_at = NOW() WHERE id IN ({$phIds})")->execute($bookingIds);

        $count = 0;
        $featuredJobIds = [];
        foreach ($scheduled as $b) {
            self::logStatusChange((int)$b['id'], 'active', 'scheduled', null, 'Automatic scheduled launch for start date');
            if ($b['promoted_type'] === 'job' && !empty($b['promoted_id'])) {
                $featuredJobIds[] = (int)$b['promoted_id'];
            }
            $count++;

            if (class_exists('NotificationService')) {
                try {
                    $brand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
                    (new NotificationService())->send(
                        (int)$b['user_id'],
                        'Ad Campaign Live Today',
                        "Your scheduled campaign '{$b['booking_reference']}' is now live on {$brand}.",
                        'success',
                        '/recruiter/ads/analytics/' . $b['id'],
                        'fa-bullhorn'
                    );
                } catch (\Throwable $ex) {
                    error_log("[AdMarketplaceService::activateScheduledCampaigns]: Notification error: " . $ex->getMessage());
                }
            }
        }

        if (!empty($featuredJobIds)) {
            $featuredJobIds = array_values(array_unique($featuredJobIds));
            $ph = implode(',', array_fill(0, count($featuredJobIds), '?'));
            $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id IN ({$ph})")->execute($featuredJobIds);
        }
        return $count;
    }

    /**
     * Complete expired active campaigns whose end_date is in the past
     * Frees slot capacity and resets job is_featured if no other active campaign exists
     */
    public static function completeExpiredCampaigns(): int {
        $db = getDB();
        
        $stmtFind = $db->query("SELECT id, promoted_type, promoted_id FROM ad_bookings WHERE status = 'active' AND end_date < CURDATE()");
        $expiredBookings = $stmtFind->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($expiredBookings)) {
            return 0;
        }

        $expiredIds = array_values(array_unique(array_map(static fn ($b): int => (int)$b['id'], $expiredBookings)));
        $phExpired = implode(',', array_fill(0, count($expiredIds), '?'));
        $db->prepare("UPDATE ad_bookings SET status = 'completed', updated_at = NOW() WHERE id IN ({$phExpired})")->execute($expiredIds);

        $jobIdsToCheck = [];
        $count = 0;
        foreach ($expiredBookings as $b) {
            self::logStatusChange((int)$b['id'], 'completed', 'active', null, 'Campaign completed past scheduled end date');
            $count++;
            if ($b['promoted_type'] === 'job' && !empty($b['promoted_id'])) {
                $jobIdsToCheck[] = (int)$b['promoted_id'];
            }
        }

        if (!empty($jobIdsToCheck)) {
            $jobIdsToCheck = array_values(array_unique($jobIdsToCheck));
            $phJobs = implode(',', array_fill(0, count($jobIdsToCheck), '?'));
            $stillStmt = $db->prepare("SELECT DISTINCT promoted_id FROM ad_bookings WHERE promoted_type = 'job' AND status = 'active' AND promoted_id IN ({$phJobs})");
            $stillStmt->execute($jobIdsToCheck);
            $stillActiveJobs = array_map('intval', $stillStmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
            $clearJobIds = array_values(array_diff($jobIdsToCheck, $stillActiveJobs));
            if (!empty($clearJobIds)) {
                $phClear = implode(',', array_fill(0, count($clearJobIds), '?'));
                $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id IN ({$phClear})")->execute($clearJobIds);
            }
        }

        return $count;
    }

    /**
     * Check slot availability across a date range
     */
    public static function checkAvailability(int $placementId, string $startDate, string $endDate, ?int $excludeBookingId = null): array {
        self::cleanupExpiredHolds();
        $db = getDB();

        $placement = self::getPlacementById($placementId);
        if (!$placement || !$placement['is_active']) {
            return [
                'available'           => false,
                'max_concurrent'      => 0,
                'max_overlapping'     => 0,
                'reason'              => 'Placement slot is inactive or not found.',
                'next_available_date' => null,
            ];
        }

        $maxConcurrent = (int)$placement['max_concurrent'];

        // 1. Check for Admin Blackout / Blocked Dates
        $stmtBlock = $db->prepare("SELECT * FROM ad_blocked_dates WHERE placement_id = ? AND start_date <= ? AND end_date >= ? LIMIT 1");
        $stmtBlock->execute([$placementId, $endDate, $startDate]);
        $blocked = $stmtBlock->fetch(PDO::FETCH_ASSOC);
        if ($blocked) {
            $nextDate = date('Y-m-d', strtotime($blocked['end_date'] . ' + 1 day'));
            return [
                'available'           => false,
                'max_concurrent'      => $maxConcurrent,
                'max_overlapping'     => $maxConcurrent,
                'reason'              => 'Dates unavailable: Blackout dates window reserved by administration' . (!empty($blocked['reason']) ? " ({$blocked['reason']})" : "."),
                'next_available_date' => $nextDate,
            ];
        }

        // 2. Fetch all conflicting bookings overlapping the requested date range (active, paid_pending_review, scheduled, or unexpired cart hold)
        $sql = "SELECT id, start_date, end_date, status, hold_expires_at FROM ad_bookings 
                WHERE placement_id = :pid 
                  AND (
                        status IN ('active', 'paid_pending_review', 'scheduled') 
                        OR (status = 'cart' AND hold_expires_at > NOW())
                      )
                  AND start_date <= :end_date 
                  AND end_date >= :start_date";
        $params = [
            'pid'        => $placementId,
            'start_date' => $startDate,
            'end_date'   => $endDate,
        ];

        if ($excludeBookingId !== null) {
            $sql .= " AND id != :ex_id";
            $params['ex_id'] = $excludeBookingId;
        }

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $overlappingBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // 3. Count daily occupancy across each single day of requested range
        $startTs = strtotime($startDate);
        $endTs = strtotime($endDate);
        $maxOverlapping = 0;
        $isAvailable = true;
        $firstFullDate = null;

        for ($curr = $startTs; $curr <= $endTs; $curr += 86400) {
            $currDate = date('Y-m-d', $curr);
            $dayCount = 0;
            foreach ($overlappingBookings as $b) {
                if ($b['start_date'] <= $currDate && $b['end_date'] >= $currDate) {
                    $dayCount++;
                }
            }
            if ($dayCount > $maxOverlapping) {
                $maxOverlapping = $dayCount;
            }
            if ($dayCount >= $maxConcurrent) {
                $isAvailable = false;
                if ($firstFullDate === null) {
                    $firstFullDate = $currDate;
                }
            }
        }

        $nextAvailable = null;
        if (!$isAvailable) {
            // Find next open start date starting 1 day after the conflict using one batched query
            $searchStart = strtotime($firstFullDate . ' + 1 day');
            $requestedDays = max(1, (int)round(($endTs - $startTs) / 86400) + 1);
            $searchStartDate = date('Y-m-d', $searchStart);
            $maxWindowEnd = date('Y-m-d', strtotime(date('Y-m-d', $searchStart + (59 * 86400)) . " + " . ($requestedDays - 1) . " days"));

            $stmtWindow = $db->prepare("SELECT start_date, end_date FROM ad_bookings WHERE placement_id = ?
                AND (status IN ('active', 'paid_pending_review', 'scheduled') OR (status = 'cart' AND hold_expires_at > NOW()))
                AND start_date <= ? AND end_date >= ?");
            $stmtWindow->execute([$placementId, $maxWindowEnd, $searchStartDate]);
            $windowBookings = $stmtWindow->fetchAll(PDO::FETCH_ASSOC);

            for ($offset = 0; $offset < 60; $offset++) {
                $candStart = date('Y-m-d', $searchStart + ($offset * 86400));
                $candEnd = date('Y-m-d', strtotime($candStart . " + " . ($requestedDays - 1) . " days"));
                $cnt = 0;
                foreach ($windowBookings as $wb) {
                    if ($wb['start_date'] <= $candEnd && $wb['end_date'] >= $candStart) {
                        $cnt++;
                        if ($cnt >= $maxConcurrent) break;
                    }
                }
                if ($cnt < $maxConcurrent) {
                    $nextAvailable = $candStart;
                    break;
                }
            }
        }

        return [
            'available'           => $isAvailable,
            'max_concurrent'      => $maxConcurrent,
            'max_overlapping'     => $maxOverlapping,
            'reason'              => $isAvailable ? 'Slots available.' : 'All slots are fully booked for these dates (capacity limit reached).',
            'next_available_date' => $nextAvailable,
        ];
    }

    /**
     * Create a soft-held reservation (15-minute TTL) with atomic row-level locking
     * Supports multi-ad-types: sponsored_job, banner_image, company_spotlight, candidate_profile
     */
    public static function createSoftHold(
        int $userId,
        int $placementId,
        string $promotedType,
        int $promotedId,
        int $packageId,
        string $startDate,
        array $campaignData = []
    ): array {
        if (!self::isAdvertisingEnabled()) {
            return [
                'success' => false,
                'error'   => 'Advertising portal is currently unavailable or disabled by administration.',
            ];
        }

        self::cleanupExpiredHolds();
        $slotTakenFlag = false;
        $db = getDB();
        $db->beginTransaction();

        try {
            // Row-level lock on placement row to prevent concurrent race conditions
            $stmtP = $db->prepare("SELECT * FROM ad_placements WHERE id = ? AND is_active = 1 FOR UPDATE");
            $stmtP->execute([$placementId]);
            $placement = $stmtP->fetch(PDO::FETCH_ASSOC);

            if (!$placement) {
                throw new Exception('Placement not found or currently inactive.');
            }

            // Determine effective ad type
            $adType = $campaignData['ad_type'] ?? null;
            if (empty($adType)) {
                if ($promotedType === 'job') {
                    $adType = 'sponsored_job';
                } elseif ($promotedType === 'candidate_profile') {
                    $adType = 'candidate_profile';
                } elseif ($promotedType === 'banner_image') {
                    $adType = 'banner_image';
                } elseif ($promotedType === 'company_spotlight') {
                    $adType = 'company_spotlight';
                } else {
                    $adType = 'sponsored_job';
                }
            }

            // Validate against placement's allowed ad types
            if (!empty($placement['allowed_ad_types'])) {
                $allowed = array_map('trim', explode(',', strtolower($placement['allowed_ad_types'])));
                if (!in_array(strtolower($adType), $allowed, true) && !in_array(strtolower($promotedType), $allowed, true)) {
                    throw new Exception("Placement '{$placement['name']}' does not allow ad type '{$adType}'.");
                }
            }

            $headline = trim($campaignData['headline'] ?? '');
            $descriptionText = trim($campaignData['description_text'] ?? '');
            $creativePath = trim($campaignData['creative_path'] ?? '');
            $destUrl = trim($campaignData['destination_url'] ?? '');

            // Validate Promoted Item
            if ($promotedType === 'job') {
                $stmtJob = $db->prepare("SELECT j.*, c.name as company_name, c.is_verified as company_verified, c.is_active as company_active 
                                         FROM jobs j 
                                         LEFT JOIN companies c ON j.company_id = c.id 
                                         WHERE j.id = ? LIMIT 1");
                $stmtJob->execute([$promotedId]);
                $job = $stmtJob->fetch(PDO::FETCH_ASSOC);

                if (!$job) {
                    throw new Exception('Selected job does not exist.');
                }
                $canPromoteJob = class_exists('TeamAccessService')
                    ? TeamAccessService::canAccessCompanyResource($userId, (int)$job['recruiter_id'], (int)($job['company_id'] ?? 0), 'manage_ads')
                    : ((int)$job['recruiter_id'] === $userId);
                if (!$canPromoteJob) {
                    throw new Exception('You can only promote your own or your company job listings.');
                }
                if ($job['status'] !== 'active') {
                    throw new Exception("Only active jobs can be promoted. Current status is '{$job['status']}'.");
                }
                if (!empty($job['company_id']) && (int)($job['company_active'] ?? 1) === 0) {
                    throw new Exception('Company account is currently inactive or suspended.');
                }
                if (!empty($job['deadline']) && strtotime($job['deadline']) < strtotime($startDate)) {
                    throw new Exception('Job expiration deadline occurs before requested promotion start date.');
                }

                if ($headline === '') {
                    $headline = $job['title'];
                }
            } elseif ($promotedType === 'candidate_profile') {
                if (!self::isJobseekerAdsEnabled()) {
                    throw new Exception('Candidate profile boosts are currently disabled.');
                }
                if ($promotedId !== $userId) {
                    throw new Exception('You can only boost your own candidate profile.');
                }
                $stmtUser = $db->prepare("SELECT id, status, full_name FROM users WHERE id = ? LIMIT 1");
                $stmtUser->execute([$promotedId]);
                $user = $stmtUser->fetch(PDO::FETCH_ASSOC);
                if (!$user || $user['status'] !== 'active') {
                    throw new Exception('Candidate profile must be active to purchase promotion.');
                }
                if ($headline === '') {
                    $headline = $user['full_name'] . ' — Open to Work';
                }
            } elseif ($promotedType === 'company_spotlight') {
                $stmtComp = $db->prepare("SELECT c.* FROM companies c 
                                          JOIN recruiter_profiles rp ON rp.company_id = c.id 
                                          WHERE c.id = ? AND rp.user_id = ? LIMIT 1");
                $stmtComp->execute([$promotedId, $userId]);
                $comp = $stmtComp->fetch(PDO::FETCH_ASSOC);
                if (!$comp || (int)($comp['is_active'] ?? 1) === 0) {
                    throw new Exception('Company account not found or is currently inactive.');
                }
                if ($headline === '') {
                    $headline = 'Spotlight: ' . $comp['name'];
                }
            } elseif ($promotedType === 'banner_image') {
                // Verify advertiser's company (if associated) is active and not suspended
                $bnCompStmt = $db->prepare("SELECT c.is_active, c.status FROM recruiter_profiles rp JOIN companies c ON rp.company_id = c.id WHERE rp.user_id = ? LIMIT 1");
                $bnCompStmt->execute([$userId]);
                $bnComp = $bnCompStmt->fetch(PDO::FETCH_ASSOC);
                if ($bnComp && ((int)($bnComp['is_active'] ?? 1) === 0 || ($bnComp['status'] ?? 'active') !== 'active')) {
                    throw new Exception('Company account is currently inactive or suspended.');
                }
                if ($headline === '') {
                    throw new Exception('Headline is required for banner advertising campaigns.');
                }
                if ($creativePath === '') {
                    throw new Exception('Ad banner image/creative is required.');
                }
            }

            // Security: Validate destination URL against javascript/data URIs, quotes/angle-brackets, or open redirects
            if ($destUrl !== '') {
                $parsed = parse_url($destUrl);
                if (
                    !$parsed
                    || !isset($parsed['scheme'])
                    || !in_array(strtolower($parsed['scheme']), ['http', 'https'], true)
                    || empty($parsed['host'])
                    || !filter_var($destUrl, FILTER_VALIDATE_URL)
                    || preg_match('/["\'<>`\s]/', $destUrl)
                ) {
                    throw new Exception('Destination URL must be a valid web address starting with http:// or https://');
                }
            }

            // Restrict candidate_profile boosts strictly to the candidate_boost placement
            if ($promotedType === 'candidate_profile') {
                $plStmt = $db->prepare("SELECT slug FROM ad_placements WHERE id = ? LIMIT 1");
                $plStmt->execute([$placementId]);
                $plSlug = strtolower((string)$plStmt->fetchColumn());
                if ($plSlug !== 'candidate_boost') {
                    throw new Exception('Candidate profile boosts can only use the candidate boost placement.');
                }
            }

            // Fetch package details and enforce placement + ad_type binding
            $pkg = self::getPackageById($packageId);
            if (!$pkg || !$pkg['is_active']) {
                throw new Exception('Selected promotion package is inactive or not found.');
            }
            if (!empty($pkg['placement_id']) && (int)$pkg['placement_id'] !== $placementId) {
                throw new Exception('Selected package does not belong to this ad placement.');
            }
            $pkgAdType = strtolower(trim((string)($pkg['ad_type'] ?? 'all')));
            $normPkgAdType = ($pkgAdType === 'sponsored_job') ? 'job' : $pkgAdType;
            $normPromoted = (strtolower($promotedType) === 'sponsored_job') ? 'job' : strtolower($promotedType);
            if ($normPkgAdType !== '' && $normPkgAdType !== 'all' && $normPkgAdType !== $normPromoted) {
                throw new Exception('Selected package is not valid for this ad type.');
            }

            $durationDays = (int)$pkg['duration_days'];
            $endDate = date('Y-m-d', strtotime($startDate . " + " . ($durationDays - 1) . " days"));

            // Check availability inside the locked transaction
            $avail = self::checkAvailability($placementId, $startDate, $endDate);
            if (!$avail['available']) {
                $errMsg = $avail['reason'];
                if (!empty($avail['next_available_date'])) {
                    $errMsg .= " Next available date range begins on {$avail['next_available_date']}.";
                }
                throw new Exception($errMsg);
            }

            // Price snapshotting using Admin-configured tax percentage
            $taxPct = class_exists('PaymentService') ? PaymentService::getTaxPercentage() : (float)(function_exists('getSetting') ? getSetting('tax_percentage', '18.00') : 18.0);
            $basePrice = (float)$pkg['price'];
            $gstAmount = round($basePrice * ($taxPct / 100), 2);
            $totalAmount = round($basePrice + $gstAmount, 2);

            $ref = 'AD-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6)) . '-' . mt_rand(100, 999);
            $holdExpires = date('Y-m-d H:i:s', time() + (15 * 60)); // 15-min soft hold

            $campaignName = trim($campaignData['campaign_name'] ?? '');
            if ($campaignName === '') {
                $campaignName = $headline ?: ('Campaign ' . date('Y-m-d'));
            }
            $campaignObj = trim($campaignData['campaign_objective'] ?? 'traffic');

            // Format target locations, categories, and devices
            $targetLoc = $campaignData['target_locations'] ?? null;
            if (is_array($targetLoc)) {
                $targetLoc = json_encode(array_values(array_filter($targetLoc)));
            }
            $targetCat = $campaignData['target_categories'] ?? null;
            if (is_array($targetCat)) {
                $targetCat = json_encode(array_values(array_filter($targetCat)));
            }
            $targetDev = $campaignData['target_devices'] ?? 'all';
            if (is_array($targetDev)) {
                $targetDev = json_encode(array_values(array_filter($targetDev)));
            }

            $stmtIns = $db->prepare("
                INSERT INTO ad_bookings (
                    booking_reference, placement_id, user_id, campaign_name, campaign_objective,
                    ad_type, headline, description_text, creative_path, destination_url,
                    target_locations, target_categories, target_devices, promoted_type, promoted_id,
                    package_id, start_date, end_date, status, is_paused, terms_accepted_at,
                    price_paid, gst_amount, total_amount, hold_expires_at, created_at, updated_at
                ) VALUES (
                    :ref, :pid, :uid, :cname, :cobj,
                    :ad_type, :head, :desc, :creative, :dest,
                    :loc, :cat, :dev, :ptype, :pitem,
                    :pkg, :sdate, :edate, 'cart', 0, NOW(),
                    :base, :gst, :total, :hold, NOW(), NOW()
                )
            ");
            $stmtIns->execute([
                'ref'      => $ref,
                'pid'      => $placementId,
                'uid'      => $userId,
                'cname'    => $campaignName,
                'cobj'     => $campaignObj,
                'ad_type'  => $adType,
                'head'     => $headline,
                'desc'     => $descriptionText,
                'creative' => $creativePath ?: null,
                'dest'     => $destUrl ?: null,
                'loc'      => $targetLoc,
                'cat'      => $targetCat,
                'dev'      => $targetDev,
                'ptype'    => $promotedType,
                'pitem'    => $promotedId,
                'pkg'      => $packageId,
                'sdate'    => $startDate,
                'edate'    => $endDate,
                'base'     => $basePrice,
                'gst'      => $gstAmount,
                'total'    => $totalAmount,
                'hold'     => $holdExpires,
            ]);

            $bookingId = (int)$db->lastInsertId();
            self::logStatusChange($bookingId, 'cart', null, $userId, 'Created draft reservation with 15-min soft hold');
            $db->commit();

            $booking = self::getBookingById($bookingId);
            return [
                'success' => true,
                'booking' => $booking,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'success'    => false,
                'slot_taken' => $slotTakenFlag,
                'error'      => $e->getMessage(),
            ];
        }
    }

    /**
     * Confirm booking payment, generate invoice, and apply fast-track approval or queue for admin
     */
    public static function confirmBookingPayment(int $bookingId, int $userId, array $paymentData): array {
        $db = getDB();
        $slotTakenFlag = false;
        $db->beginTransaction();

        try {
            $stmtB = $db->prepare("SELECT b.*, p.slug as placement_slug, p.max_concurrent 
                                   FROM ad_bookings b 
                                   JOIN ad_placements p ON b.placement_id = p.id 
                                   WHERE b.id = ? FOR UPDATE");
            $stmtB->execute([$bookingId]);
            $booking = $stmtB->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                throw new Exception('Promotion booking not found.');
            }
            if ((int)$booking['user_id'] !== $userId) {
                throw new Exception('Unauthorized to confirm this promotion booking.');
            }
            // Lock placement row to serialize overlapping slot capacity checks
            $db->prepare("SELECT id FROM ad_placements WHERE id = ? FOR UPDATE")->execute([$booking['placement_id']]);

            if (in_array($booking['status'], ['suspended', 'rejected_refunded'], true)) {
                $db->rollBack();
                return ['success' => false, 'status' => $booking['status'], 'error' => 'This booking is ' . $booking['status'] . ' and cannot be reactivated by payment.'];
            }

            if (in_array($booking['status'], ['active', 'scheduled', 'paid_pending_review', 'completed'], true)) {
                $db->commit();
                return ['success' => true, 'status' => $booking['status'], 'booking' => $booking, 'message' => 'Booking is already paid and confirmed.'];
            }

            // Check if hold expired (<= matches checkout guard & webhook boundary)
            $isHoldExpired = in_array($booking['status'], ['expired', 'cancelled'], true)
                || ($booking['status'] === 'cart' && !empty($booking['hold_expires_at']) && strtotime((string)$booking['hold_expires_at']) <= time());

            if ($isHoldExpired) {
                if (!empty($paymentData['allow_expired_if_slot_free'])) {
                    $avail = self::checkAvailability((int)$booking['placement_id'], (string)$booking['start_date'], (string)$booking['end_date'], $bookingId);
                    if (empty($avail['available'])) {
                        $slotTakenFlag = true;
                        throw new Exception('Ad placement slot was booked by another advertiser after your 15-minute hold expired.');
                    }
                } else {
                    $db->prepare("UPDATE ad_bookings SET status = 'expired' WHERE id = ? AND status = 'cart'")->execute([$bookingId]);
                    throw new Exception('Your 15-minute soft hold has expired. Please select your dates again.');
                }
            }

            // Create record in payments table
            $txId = $paymentData['transaction_id'] ?? ('TXN_AD_' . strtoupper(bin2hex(random_bytes(6))));
            $method = $paymentData['payment_method'] ?? 'online';
            $totalAmount = (float)$booking['total_amount'];
            $netPaid = round($totalAmount, 2);

            $currencyCode = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencyCode() : 'INR';
            $curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('currencySymbol') ? currencySymbol() : '₹');
            if (!class_exists('PaymentService') && file_exists(__DIR__ . '/PaymentService.php')) {
                require_once __DIR__ . '/PaymentService.php';
            }
            $gwSlug = strtolower(strtok((string)$method, ' +') ?: 'razorpay');
            $paymentId = (new PaymentService($db))->promoteOrRecordBookingPayment([
                'user_id'         => $userId,
                'amount'          => $netPaid,
                'discount_amount' => 0.0,
                'currency'        => $currencyCode,
                'payment_method'  => $method,
                'gateway'         => $gwSlug,
                'transaction_id'  => $txId,
                'entity_type'     => $booking['promoted_type'] === 'candidate_profile' ? 'candidate_boost' : 'ad_booking',
                'entity_id'       => $bookingId,
                'status'          => 'paid',
            ]);

            // Fast-track auto-approval evaluation
            $isAutoApproved = false;
            $autoApprovalEnabled = self::isAutoApprovalEnabled();

            if ($autoApprovalEnabled) {
                if ($booking['promoted_type'] === 'job') {
                    $stmtCheckKyc = $db->prepare("
                        SELECT c.is_verified, c.kyc_status,
                               (SELECT COUNT(*) FROM fraud_reports WHERE reported_company_id = c.id AND status IN ('pending', 'under_investigation')) as open_reports
                        FROM jobs j
                        JOIN companies c ON j.company_id = c.id
                        WHERE j.id = ?
                    ");
                    $stmtCheckKyc->execute([$booking['promoted_id']]);
                    $kyc = $stmtCheckKyc->fetch(PDO::FETCH_ASSOC);

                    if ($kyc && (int)$kyc['is_verified'] === 1 && (int)$kyc['open_reports'] === 0) {
                        $isAutoApproved = true;
                    }
                } elseif ($booking['promoted_type'] === 'candidate_profile') {
                    $isAutoApproved = true;
                } elseif ($booking['promoted_type'] === 'company_spotlight') {
                    $stmtComp = $db->prepare("SELECT is_verified FROM companies WHERE id = ? LIMIT 1");
                    $stmtComp->execute([$booking['promoted_id']]);
                    if ((int)$stmtComp->fetchColumn() === 1) {
                        $isAutoApproved = true;
                    }
                }
            }

            if ($isAutoApproved) {
                $isFuture = strtotime($booking['start_date']) > strtotime(date('Y-m-d'));
                $newStatus = $isFuture ? 'scheduled' : 'active';
            } else {
                $newStatus = 'paid_pending_review';
            }

            $adminNotes = $isAutoApproved ? 'Fast-track auto-approved (Verified KYC company with clean safety record)' : null;
            $reviewedAt = $isAutoApproved ? date('Y-m-d H:i:s') : null;

            // Update booking
            $stmtUp = $db->prepare("
                UPDATE ad_bookings SET 
                    status = :status,
                    payment_id = :pay_id,
                    hold_expires_at = NULL,
                    admin_notes = :notes,
                    reviewed_at = :rev_at,
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmtUp->execute([
                'status' => $newStatus,
                'pay_id' => $paymentId,
                'notes'  => $adminNotes,
                'rev_at' => $reviewedAt,
                'id'     => $bookingId,
            ]);

            // If active and starts today or earlier, activate is_featured on target job
            if ($newStatus === 'active' && $booking['promoted_type'] === 'job' && strtotime($booking['start_date']) <= time()) {
                $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$booking['promoted_id']]);
            }

            self::logStatusChange($bookingId, $newStatus, 'cart', $userId, 'Payment confirmed via ' . $method, [
                'transaction_id' => $txId,
                'amount'         => (float)$booking['total_amount'],
                'auto_approved'  => $isAutoApproved,
            ]);

            $db->commit();
            $updated = self::getBookingById($bookingId);

            // In-app notification to advertiser
            if (class_exists('NotificationService')) {
                try {
                    $statusMsg = $isAutoApproved 
                        ? ($newStatus === 'scheduled' ? " Your campaign is scheduled to launch on {$booking['start_date']}." : " Your campaign is now active and live!")
                        : " Your campaign is queued for moderation review.";
                    $curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('currencySymbol') ? currencySymbol() : '₹');
                    $paidFmt = function_exists('formatCurrency') ? formatCurrency((float)$booking['total_amount']) : ($curSym . number_format((float)$booking['total_amount'], 2));
                    $notifMsg = "Payment of {$paidFmt} confirmed for booking {$booking['booking_reference']}." . $statusMsg;
                    (new NotificationService())->send(
                        $userId,
                        'Ad Promotion Payment Confirmed',
                        $notifMsg,
                        'success',
                        '/recruiter/ads/analytics/' . $bookingId,
                        'fa-receipt'
                    );
                } catch (\Throwable $notifEx) {
                    error_log("Failed to send ad payment notification: " . $notifEx->getMessage());
                }
            }

            return [
                'success'       => true,
                'status'        => $newStatus,
                'auto_approved' => $isAutoApproved,
                'booking'       => $updated,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return [
                'success'    => false,
                'slot_taken' => $slotTakenFlag,
                'error'      => $e->getMessage(),
            ];
        }
    }

    /**
     * Admin: Approve a paid booking
     */
    public static function approveBooking(int $bookingId, int $adminUserId, ?string $notes = null): array {
        $db = getDB();
        $db->beginTransaction();

        try {
            $booking = self::getBookingById($bookingId);
            if (!$booking) {
                throw new Exception('Booking not found.');
            }
            if ($booking['status'] !== 'paid_pending_review') {
                throw new Exception("Only bookings in 'paid_pending_review' can be approved. Current status: {$booking['status']}.");
            }

            $isFuture = strtotime($booking['start_date']) > strtotime(date('Y-m-d'));
            $newStatus = $isFuture ? 'scheduled' : 'active';

            $stmt = $db->prepare("
                UPDATE ad_bookings SET 
                    status = :status,
                    reviewed_by = :admin,
                    admin_notes = :notes,
                    reviewed_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                'status' => $newStatus,
                'admin'  => $adminUserId,
                'notes'  => $notes ?: 'Approved by administrator.',
                'id'     => $bookingId,
            ]);

            // If starts today or earlier and is active, set is_featured = 1
            if ($newStatus === 'active' && $booking['promoted_type'] === 'job' && strtotime($booking['start_date']) <= time()) {
                $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$booking['promoted_id']]);
            }

            self::logStatusChange($bookingId, $newStatus, 'paid_pending_review', $adminUserId, $notes ?: 'Approved by administrator.');

            $db->commit();

            // In-app notification to advertiser
            if (class_exists('NotificationService')) {
                try {
                    $brand = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
                    $liveMsg = $newStatus === 'scheduled'
                        ? "Your campaign '{$booking['booking_reference']}' has been approved and is scheduled to launch on {$booking['start_date']}."
                        : "Your campaign '{$booking['booking_reference']}' has been approved and is now live on {$brand}.";
                    (new NotificationService())->send(
                        (int)$booking['user_id'],
                        'Ad Campaign Approved',
                        $liveMsg,
                        'success',
                        '/recruiter/ads/analytics/' . $bookingId,
                        'fa-bullhorn'
                    );
                } catch (\Throwable $notifEx) {
                    error_log("Failed to send ad approval notification: " . $notifEx->getMessage());
                }
            }

            return ['success' => true, 'status' => $newStatus, 'message' => 'Promotion campaign approved' . ($newStatus === 'scheduled' ? ' and scheduled.' : ' and activated.')];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Admin: Reject a paid booking with automatic full refund (3-phase gateway-first flow).
     */
    public static function rejectBooking(int $bookingId, int $adminUserId, string $reason, ?string $adminNotes = null): array {
        $db = getDB();
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Booking not found.'];
        }
        if (!in_array($booking['status'], ['paid_pending_review', 'active', 'scheduled'], true)) {
            return ['success' => false, 'error' => "Cannot reject booking in '{$booking['status']}' state."];
        }

        $previousStatus = (string)$booking['status'];
        $paymentId = !empty($booking['payment_id']) ? (int)$booking['payment_id'] : 0;

        // If a payment is linked, delegate refund strictly to 3-phase PaymentService::refundPayment()
        // OUTSIDE any open DB transaction so gateway API runs without locks and DB is updated ONLY after gateway confirmation.
        if ($paymentId > 0) {
            require_once ROOT_PATH . '/app/Services/PaymentService.php';
            $paySvc = new \PaymentService();
            $refundRes = $paySvc->refundPayment($paymentId, $adminUserId, $reason);
            if (empty($refundRes['success'])) {
                return [
                    'success' => false,
                    'code'    => (int)($refundRes['code'] ?? 502),
                    'status'  => $refundRes['status'] ?? 'refund_failed',
                    'error'   => (string)($refundRes['error'] ?? 'Gateway refund failed; booking was not marked refunded.'),
                ];
            }
        }

        $db->beginTransaction();
        try {
            $stmt = $db->prepare("
                UPDATE ad_bookings SET 
                    status = 'rejected_refunded',
                    rejection_reason = :reason,
                    admin_notes = :notes,
                    reviewed_by = :admin,
                    reviewed_at = NOW(),
                    updated_at = NOW()
                WHERE id = :id
            ");
            $stmt->execute([
                'reason' => $reason,
                'notes'  => $adminNotes ?: 'Rejected during administrative moderation review.',
                'admin'  => $adminUserId,
                'id'     => $bookingId,
            ]);

            // Ensure promoted job loses featured badge only when no other active promotion remains
            if ($booking['promoted_type'] === 'job') {
                self::clearJobFeaturedIfNoOtherActiveBooking($db, (int)$booking['promoted_id'], $bookingId);
            }

            self::logStatusChange($bookingId, 'rejected_refunded', $previousStatus, $adminUserId, $reason, [
                'refunded_amount' => (float)$booking['total_amount'],
                'admin_notes'     => $adminNotes,
                'payment_id'      => $paymentId ?: null,
            ]);

            $db->commit();

            // In-app notification to advertiser
            if (class_exists('NotificationService')) {
                try {
                    $refundAmount = (float)$booking['total_amount'];
                    $curSym = class_exists('PaymentService') ? PaymentService::getConfiguredCurrencySymbol() : (function_exists('currencySymbol') ? currencySymbol() : '₹');
                    $refundFmt = function_exists('formatCurrency') ? formatCurrency($refundAmount) : ($curSym . number_format($refundAmount, 2));
                    $msgText = $paymentId > 0
                        ? "Your campaign '{$booking['booking_reference']}' was rejected: {$reason}. A full refund of {$refundFmt} has been issued."
                        : "Your campaign '{$booking['booking_reference']}' was rejected: {$reason}.";
                    (new NotificationService())->send(
                        (int)$booking['user_id'],
                        $paymentId > 0 ? 'Ad Promotion Rejected & Refunded' : 'Ad Promotion Rejected',
                        $msgText,
                        'warning',
                        ($booking['promoted_type'] === 'candidate_profile') ? '/seeker/boost-profile' : '/recruiter/ads',
                        'fa-times-circle'
                    );
                } catch (\Throwable $notifEx) {
                    error_log("Failed to send ad rejection notification: " . $notifEx->getMessage());
                }
            }

            return [
                'success'         => true,
                'refunded_amount' => $paymentId > 0 ? (float)$booking['total_amount'] : 0.0,
                'message'         => $paymentId > 0
                    ? 'Booking rejected and full refund successfully issued via payment gateway.'
                    : 'Booking rejected.',
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Pause an active campaign
     */
    public static function pauseCampaign(int $bookingId, int $userId, bool $isAdmin = false): array {
        $db = getDB();
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Campaign not found.'];
        }
        if (!$isAdmin && (int)$booking['user_id'] !== $userId) {
            return ['success' => false, 'error' => 'Unauthorized.'];
        }
        if ($booking['status'] !== 'active') {
            return ['success' => false, 'error' => "Only active campaigns can be paused. Current status: {$booking['status']}."];
        }

        $db->prepare("UPDATE ad_bookings SET is_paused = 1, updated_at = NOW() WHERE id = ?")->execute([$bookingId]);

        if ($booking['promoted_type'] === 'job') {
            self::clearJobFeaturedIfNoOtherActiveBooking($db, (int)$booking['promoted_id'], $bookingId);
        }

        self::logStatusChange($bookingId, 'paused', 'active', $userId, 'Campaign paused by user');

        return ['success' => true, 'message' => 'Campaign has been paused.'];
    }

    /**
     * Resume a paused campaign
     */
    public static function resumeCampaign(int $bookingId, int $userId, bool $isAdmin = false): array {
        $db = getDB();
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Campaign not found.'];
        }
        if (!$isAdmin && (int)$booking['user_id'] !== $userId) {
            return ['success' => false, 'error' => 'Unauthorized.'];
        }
        if ($booking['status'] !== 'active') {
            return ['success' => false, 'error' => 'Only active campaigns can be resumed.'];
        }

        $db->prepare("UPDATE ad_bookings SET is_paused = 0, updated_at = NOW() WHERE id = ?")->execute([$bookingId]);

        $todayStr = date('Y-m-d');
        if ($booking['promoted_type'] === 'job' && $booking['start_date'] <= $todayStr && $booking['end_date'] >= $todayStr) {
            $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$booking['promoted_id']]);
        }

        self::logStatusChange($bookingId, 'active', 'paused', $userId, 'Campaign resumed by user');

        return ['success' => true, 'message' => 'Campaign has been resumed.'];
    }

    /**
     * Duplicate a past or existing campaign
     */
    public static function duplicateCampaign(int $bookingId, int $userId, ?string $preferredStartDate = null): array {
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Campaign not found.'];
        }
        if ((int)$booking['user_id'] !== $userId) {
            return ['success' => false, 'error' => 'Unauthorized.'];
        }

        $durationDays = max(1, (int)($booking['duration_days'] ?? 7));
        $startDate = $preferredStartDate ?: date('Y-m-d');
        $endDate = date('Y-m-d', strtotime($startDate . " + " . ($durationDays - 1) . " days"));

        $avail = self::checkAvailability((int)$booking['placement_id'], $startDate, $endDate);
        if (!$avail['available'] && !empty($avail['next_available_date'])) {
            $startDate = $avail['next_available_date'];
        }

        $campaignData = [
            'campaign_name'      => ($booking['campaign_name'] ?: 'Campaign') . ' (Copy)',
            'campaign_objective' => $booking['campaign_objective'] ?? 'traffic',
            'ad_type'            => $booking['ad_type'] ?? 'sponsored_job',
            'headline'           => $booking['headline'] ?? '',
            'description_text'   => $booking['description_text'] ?? '',
            'creative_path'      => $booking['creative_path'] ?? null,
            'destination_url'    => $booking['destination_url'] ?? null,
            'target_locations'   => $booking['target_locations'] ?? null,
            'target_categories'  => $booking['target_categories'] ?? null,
            'target_devices'     => $booking['target_devices'] ?? 'all',
        ];

        return self::createSoftHold(
            $userId,
            (int)$booking['placement_id'],
            $booking['promoted_type'],
            (int)$booking['promoted_id'],
            (int)$booking['package_id'],
            $startDate,
            $campaignData
        );
    }

    /**
     * Extend an active or completed campaign with an additional duration package
     */
    public static function extendCampaign(int $bookingId, int $userId, int $packageId): array {
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Original campaign not found.'];
        }
        if ((int)$booking['user_id'] !== $userId) {
            return ['success' => false, 'error' => 'Unauthorized.'];
        }

        if (!in_array($booking['status'], ['active', 'scheduled', 'completed'], true)) {
            return ['success' => false, 'error' => "Only active, scheduled, or completed campaigns can be extended. Current status: {$booking['status']}."];
        }

        $pkg = self::getPackageById($packageId);
        if (!$pkg || !$pkg['is_active']) {
            return ['success' => false, 'error' => 'Selected package is not active.'];
        }

        $today = date('Y-m-d');
        $startDate = ($booking['end_date'] >= $today) 
            ? date('Y-m-d', strtotime($booking['end_date'] . ' + 1 day')) 
            : $today;

        $campaignData = [
            'campaign_name'      => ($booking['campaign_name'] ?: 'Campaign') . ' (Extension)',
            'campaign_objective' => $booking['campaign_objective'] ?? 'traffic',
            'ad_type'            => $booking['ad_type'] ?? 'sponsored_job',
            'headline'           => $booking['headline'] ?? '',
            'description_text'   => $booking['description_text'] ?? '',
            'creative_path'      => $booking['creative_path'] ?? null,
            'destination_url'    => $booking['destination_url'] ?? null,
            'target_locations'   => $booking['target_locations'] ?? null,
            'target_categories'  => $booking['target_categories'] ?? null,
            'target_devices'     => $booking['target_devices'] ?? 'all',
        ];

        return self::createSoftHold(
            $userId,
            (int)$booking['placement_id'],
            $booking['promoted_type'],
            (int)$booking['promoted_id'],
            $packageId,
            $startDate,
            $campaignData
        );
    }

    /**
     * Recruiter / Admin: Cancel a campaign (locked inside transaction with terminal-state guard)
     */
    public static function cancelBooking(int $bookingId, int $userId, bool $isAdmin = false, ?string $reason = null): array {
        $db = getDB();
        $startedTx = false;
        if (!$db->inTransaction()) {
            $db->beginTransaction();
            $startedTx = true;
        }

        try {
            $stmtB = $db->prepare("SELECT * FROM ad_bookings WHERE id = ? LIMIT 1 FOR UPDATE");
            $stmtB->execute([$bookingId]);
            $booking = $stmtB->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Booking not found.'];
            }
            if (!$isAdmin && (int)$booking['user_id'] !== $userId) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => 'Unauthorized.'];
            }

            $curStatus = (string)($booking['status'] ?? '');
            if (in_array($curStatus, ['completed', 'cancelled', 'expired'], true)) {
                if ($startedTx && nhInTransaction($db)) $db->rollBack();
                return ['success' => false, 'error' => "Campaign cannot be cancelled because it is already '{$curStatus}'."];
            }

            $cleanReason = $reason ?: ($isAdmin ? 'Cancelled by administration' : 'Cancelled by user');
            $stmt = $db->prepare("UPDATE ad_bookings SET status = 'cancelled', rejection_reason = ?, hold_expires_at = NULL, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$cleanReason, $bookingId]);

            if (($booking['promoted_type'] ?? '') === 'job' && !empty($booking['promoted_id'])) {
                self::clearJobFeaturedIfNoOtherActiveBooking($db, (int)$booking['promoted_id'], $bookingId);
            }

            self::logStatusChange($bookingId, 'cancelled', $curStatus, $userId, $cleanReason);

            if ($startedTx && nhInTransaction($db)) {
                $db->commit();
            }

            $refundEligible = !empty($booking['payment_id']) && in_array($curStatus, ['scheduled', 'paid_pending_review', 'active'], true);
            $msg = $refundEligible
                ? 'Campaign cancelled and slot inventory released. This paid booking is flagged for billing refund review.'
                : 'Campaign cancelled and slot inventory released.';
            return ['success' => true, 'refund_review_needed' => $refundEligible, 'message' => $msg];
        } catch (\Throwable $e) {
            if ($startedTx && nhInTransaction($db)) $db->rollBack();
            return ['success' => false, 'error' => 'Failed to cancel campaign: ' . $e->getMessage()];
        }
    }

    /**
     * Admin: Suspend active/scheduled campaign immediately for safety/policy violation
     */
    public static function suspendBooking(int $bookingId, int $adminUserId, string $reason): array {
        $db = getDB();
        $booking = self::getBookingById($bookingId);
        if (!$booking) {
            return ['success' => false, 'error' => 'Booking not found.'];
        }

        $fromStatus = $booking['status'];
        $stmt = $db->prepare("
            UPDATE ad_bookings SET 
                status = 'suspended',
                is_paused = 1,
                rejection_reason = :reason,
                admin_notes = :notes,
                reviewed_by = :admin,
                reviewed_at = NOW(),
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            'reason' => $reason,
            'notes'  => 'Suspended by administration: ' . $reason,
            'admin'  => $adminUserId,
            'id'     => $bookingId,
        ]);

        if ($booking['promoted_type'] === 'job') {
            $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$booking['promoted_id']]);
        }

        self::logStatusChange($bookingId, 'suspended', $fromStatus, $adminUserId, $reason);

        if (class_exists('NotificationService')) {
            try {
                (new NotificationService())->send(
                    (int)$booking['user_id'],
                    'Ad Campaign Suspended',
                    "Your campaign '{$booking['booking_reference']}' was suspended: {$reason}",
                    'danger',
                    '/recruiter/ads',
                    'fa-ban'
                );
            } catch (\Throwable $ex) {
                error_log("[AdMarketplaceService::suspendBooking]: Notification error: " . $ex->getMessage());
            }
        }

        return ['success' => true, 'message' => 'Campaign suspended and removed from public display.'];
    }

    /**
     * Record bot-filtered, rate-limited ad impression with unique counting
     */
    public static function recordImpression(int $bookingId, string $ip, ?string $ua = null, bool $isPreview = false): bool {
        if ($isPreview || $bookingId <= 0) {
            return false;
        }
        if (self::isAutomatedRequest($ua, false)) {
            return false;
        }

        // Global cross-ad burst limit per IP (40 impressions / 60s)
        if (!RateLimiter::check("ad_imp_global_{$ip}", 40, 60)) {
            error_log("[AdFraudGuard] Global impression burst blocked for IP={$ip}");
            return false;
        }

        // Duplicate impression suppression: 1 counted impression per booking per IP per 5 minutes (300s)
        if (!RateLimiter::check("ad_imp_{$bookingId}_{$ip}", 1, 300)) {
            return false;
        }

        // Secondary logged-in user deduplication to block proxy/IP rotation click-farming
        if (class_exists('Session') && Session::isLoggedIn() && Session::userId()) {
            if (!RateLimiter::check("ad_imp_u_{$bookingId}_" . (int)Session::userId(), 1, 300)) {
                return false;
            }
        }

        $db = getDB();
        // Check 24-hour uniqueness per IP
        $isUnique = RateLimiter::check("ad_imp_uniq_{$bookingId}_{$ip}", 1, 86400);

        $sql = "UPDATE ad_bookings SET impressions_count = impressions_count + 1" .
               ($isUnique ? ", unique_impressions_count = unique_impressions_count + 1" : "") .
               " WHERE id = ? AND status = 'active' AND is_paused = 0";
        $stmtImp = $db->prepare($sql);
        $stmtImp->execute([$bookingId]);
        if ($stmtImp->rowCount() === 0) {
            return false;
        }

        $stmtDaily = $db->prepare("
            INSERT INTO ad_analytics_daily (booking_id, date, impressions, clicks) 
            VALUES (?, CURDATE(), 1, 0)
            ON DUPLICATE KEY UPDATE impressions = impressions + 1
        ");
        $stmtDaily->execute([$bookingId]);

        // Check if package has included_impressions limit
        $stmtCap = $db->prepare("
            SELECT b.id, b.impressions_count, b.promoted_type, b.promoted_id, b.user_id, b.booking_reference, pkg.included_impressions
            FROM ad_bookings b
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            WHERE b.id = ? LIMIT 1
        ");
        $stmtCap->execute([$bookingId]);
        $capRow = $stmtCap->fetch(PDO::FETCH_ASSOC);

        if ($capRow && !empty($capRow['included_impressions']) && (int)$capRow['included_impressions'] > 0) {
            if ((int)$capRow['impressions_count'] >= (int)$capRow['included_impressions']) {
                $db->prepare("UPDATE ad_bookings SET status = 'completed', updated_at = NOW() WHERE id = ?")->execute([$bookingId]);
                self::logStatusChange($bookingId, 'completed', 'active', null, 'Target impressions cap reached (' . $capRow['included_impressions'] . ' impressions)');
                if ($capRow['promoted_type'] === 'job') {
                    $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$capRow['promoted_id']]);
                }
                if (class_exists('NotificationService')) {
                    try {
                        (new NotificationService())->send(
                            (int)$capRow['user_id'],
                            'Ad Campaign Impressions Target Reached',
                            "Your campaign '{$capRow['booking_reference']}' delivered all {$capRow['included_impressions']} target impressions and is now complete.",
                            'info',
                            '/recruiter/ads/analytics/' . $bookingId,
                            'fa-flag-checkered'
                        );
                    } catch (\Throwable $ex) {
                        error_log("[AdMarketplaceService::recordImpression]: Target reached notification error: " . $ex->getMessage());
                    }
                }
            }
        }

        return true;
    }

    /**
     * Queue ad impression tracking until after response output flushes so page TTFB stays minimal.
     */
    public static function recordImpressionsDeferred(array $ads, string $ip, ?string $ua = null): void {
        if (empty($ads)) {
            return;
        }
        $ids = [];
        foreach ($ads as $ad) {
            if (!empty($ad['id']) && empty($ad['is_house_ad'])) {
                $ids[] = (int) $ad['id'];
            }
        }
        if (empty($ids)) {
            return;
        }
        if (PHP_SAPI === 'cli') {
            foreach ($ids as $id) {
                self::recordImpression($id, $ip, $ua);
            }
            return;
        }
        register_shutdown_function(static function () use ($ids, $ip, $ua) {
            if (function_exists('fastcgi_finish_request')) {
                nhStreamCall(static fn () => fastcgi_finish_request(), $_);
            }
            foreach ($ids as $id) {
                try {
                    self::recordImpression($id, $ip, $ua);
                } catch (\Throwable $e) {
                    error_log('[DeferredAdImpression] ' . $e->getMessage());
                }
            }
        });
    }

    /**
     * Record bot-filtered, rate-limited ad click with unique counting
     */
    public static function recordClick(int $bookingId, string $ip, ?string $ua = null, bool $isPreview = false): bool {
        if ($isPreview || $bookingId <= 0) {
            return false;
        }
        if (self::isAutomatedRequest($ua, true)) {
            return false;
        }

        // Global cross-ad click burst limit per IP (10 clicks / 60s)
        if (!RateLimiter::check("ad_clk_global_{$ip}", 10, 60)) {
            error_log("[AdFraudGuard] Global click burst blocked for IP={$ip} booking={$bookingId}");
            return false;
        }

        // Duplicate click suppression: 1 counted click per booking per IP per 5 minutes (300s)
        if (!RateLimiter::check("ad_clk_{$bookingId}_{$ip}", 1, 300)) {
            error_log("[AdFraudGuard] Duplicate click suppressed for IP={$ip} booking={$bookingId}");
            return false;
        }

        // Secondary logged-in user deduplication to block proxy/IP rotation click-farming
        if (class_exists('Session') && Session::isLoggedIn() && Session::userId()) {
            if (!RateLimiter::check("ad_clk_u_{$bookingId}_" . (int)Session::userId(), 1, 300)) {
                return false;
            }
        }

        $db = getDB();
        // Check 24-hour uniqueness per IP
        $isUnique = RateLimiter::check("ad_clk_uniq_{$bookingId}_{$ip}", 1, 86400);

        $sql = "UPDATE ad_bookings SET clicks_count = clicks_count + 1" .
               ($isUnique ? ", unique_clicks_count = unique_clicks_count + 1" : "") .
               " WHERE id = ? AND status = 'active' AND is_paused = 0";
        $stmtClk = $db->prepare($sql);
        $stmtClk->execute([$bookingId]);
        if ($stmtClk->rowCount() === 0) {
            return false;
        }

        $stmtDaily = $db->prepare("
            INSERT INTO ad_analytics_daily (booking_id, date, impressions, clicks) 
            VALUES (?, CURDATE(), 0, 1)
            ON DUPLICATE KEY UPDATE clicks = clicks + 1
        ");
        $stmtDaily->execute([$bookingId]);

        // Enforce included_clicks package cap if configured (> 0)
        $capStmt = $db->prepare("
            SELECT b.clicks_count, b.promoted_type, b.promoted_id, COALESCE(pkg.included_clicks, 0) AS included_clicks
            FROM ad_bookings b
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            WHERE b.id = ? AND b.status = 'active' LIMIT 1
        ");
        $capStmt->execute([$bookingId]);
        $capRow = $capStmt->fetch(PDO::FETCH_ASSOC);
        if ($capRow && (int)$capRow['included_clicks'] > 0 && (int)$capRow['clicks_count'] >= (int)$capRow['included_clicks']) {
            $db->prepare("UPDATE ad_bookings SET status = 'completed', updated_at = NOW() WHERE id = ? AND status = 'active'")->execute([$bookingId]);
            if (($capRow['promoted_type'] ?? '') === 'job' && !empty($capRow['promoted_id'])) {
                self::clearJobFeaturedIfNoOtherActiveBooking($db, (int)$capRow['promoted_id'], $bookingId);
            }
            self::logStatusChange($bookingId, 'completed', 'active', 0, 'Reached included clicks quota cap');
        }

        return true;
    }

    /**
     * Clear jobs.is_featured only if no other active/scheduled booking promotes this job.
     */
    private static function clearJobFeaturedIfNoOtherActiveBooking(PDO $db, int $jobId, int $excludeBookingId): void {
        if ($jobId <= 0) {
            return;
        }
        $chk = $db->prepare("
            SELECT COUNT(*) FROM ad_bookings
            WHERE promoted_type = 'job' AND promoted_id = ? AND id != ?
              AND status IN ('active', 'scheduled') AND is_paused = 0 AND end_date >= CURDATE()
        ");
        $chk->execute([$jobId, $excludeBookingId]);
        if ((int)$chk->fetchColumn() === 0) {
            $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$jobId]);
        }
    }

    /**
     * Cascade company suspension: pull all active/paid ad bookings immediately
     */
    public static function cascadeCompanySuspension(int $companyId): int {
        $db = getDB();
        $totalCancelled = 0;

        // 1. Cancel all job promotions for jobs belonging to this company
        $stmtJob = $db->prepare("
            UPDATE ad_bookings b
            JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            SET b.status = 'cancelled',
                b.rejection_reason = 'Company suspended for trust & safety violations',
                b.updated_at = NOW()
            WHERE j.company_id = ? AND b.status IN ('active', 'paid_pending_review', 'scheduled')
        ");
        $stmtJob->execute([$companyId]);
        $totalCancelled += $stmtJob->rowCount();

        // 2. Cancel company spotlight promotions
        $stmtSpotlight = $db->prepare("
            UPDATE ad_bookings
            SET status = 'cancelled',
                rejection_reason = 'Company suspended for trust & safety violations',
                updated_at = NOW()
            WHERE promoted_type = 'company_spotlight' AND promoted_id = ? AND status IN ('active', 'paid_pending_review', 'scheduled')
        ");
        $stmtSpotlight->execute([$companyId]);
        $totalCancelled += $stmtSpotlight->rowCount();

        // 3. Cancel recruiter banner ads belonging to recruiters of this company
        $stmtBanners = $db->prepare("
            UPDATE ad_bookings b
            JOIN recruiter_profiles rp ON b.user_id = rp.user_id
            SET b.status = 'cancelled',
                b.rejection_reason = 'Company suspended for trust & safety violations',
                b.updated_at = NOW()
            WHERE rp.company_id = ? AND b.promoted_type = 'banner_image' AND b.status IN ('active', 'paid_pending_review', 'scheduled')
        ");
        $stmtBanners->execute([$companyId]);
        $totalCancelled += $stmtBanners->rowCount();

        // Reset is_featured on any jobs of this company
        $db->prepare("UPDATE jobs SET is_featured = 0 WHERE company_id = ?")->execute([$companyId]);

        return $totalCancelled;
    }

    /**
     * Cascade job state changes (A12-BUG-03):
     * - 'paused': pause active/scheduled ad bookings so unpausing restores paid campaign.
     * - 'active': resume paused active/scheduled ad bookings and restore is_featured if active ad exists.
     * - terminal states ('closed', 'removed', 'expired', 'rejected', etc.): cancel ad bookings and clear is_featured.
     */
    public static function cascadeJobStateChange(int $jobId, string $newStatus): void {
        $db = getDB();
        if ($newStatus === 'paused') {
            $db->prepare("
                UPDATE ad_bookings
                SET is_paused = 1,
                    updated_at = NOW()
                WHERE promoted_type = 'job' AND promoted_id = ? AND status IN ('active', 'paid_pending_review', 'scheduled')
            ")->execute([$jobId]);
            $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$jobId]);
        } elseif ($newStatus === 'active') {
            $db->prepare("
                UPDATE ad_bookings
                SET is_paused = 0,
                    updated_at = NOW()
                WHERE promoted_type = 'job' AND promoted_id = ? AND status IN ('active', 'scheduled') AND is_paused = 1
            ")->execute([$jobId]);
            $hasActiveAd = $db->prepare("
                SELECT 1 FROM ad_bookings
                WHERE promoted_type = 'job' AND promoted_id = ? AND status = 'active' AND (is_paused IS NULL OR is_paused = 0)
                LIMIT 1
            ");
            $hasActiveAd->execute([$jobId]);
            if ($hasActiveAd->fetchColumn()) {
                $db->prepare("UPDATE jobs SET is_featured = 1 WHERE id = ?")->execute([$jobId]);
            }
        } else {
            $db->prepare("
                UPDATE ad_bookings
                SET status = 'cancelled',
                    rejection_reason = 'Underlying job closed, expired, or removed',
                    updated_at = NOW()
                WHERE promoted_type = 'job' AND promoted_id = ? AND status IN ('active', 'paid_pending_review', 'scheduled')
            ")->execute([$jobId]);
            $db->prepare("UPDATE jobs SET is_featured = 0 WHERE id = ?")->execute([$jobId]);
        }
    }

    /**
     * Fetch active promotions running for a placement, matching context targeting and priority
     */
    public static function getActivePromotionsForPlacement(string $placementSlug, int $limit = 6, array $context = []): array {
        if (!self::isAdvertisingEnabled()) {
            return [];
        }

        require_once __DIR__ . '/AdTargetingService.php';

        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, p.name as placement_name, p.slug as placement_slug, p.desktop_dimensions, p.mobile_dimensions, p.fallback_type,
                   pkg.priority as package_priority,
                   j.title as job_title, j.slug as job_slug, j.salary_min, j.salary_max, j.location_text, j.category_id as job_category_id,
                   COALESCE(c_job.id, c_spot.id) as company_id,
                   COALESCE(c_job.name, c_spot.name) as company_name,
                   COALESCE(c_job.slug, c_spot.slug) as company_slug,
                   COALESCE(c_job.logo_path, c_spot.logo_path) as company_logo,
                   COALESCE(c_job.is_verified, c_spot.is_verified) as company_verified,
                   u_cand.full_name as candidate_name, sp.current_designation as candidate_title
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            LEFT JOIN companies c_job ON b.promoted_type = 'job' AND j.company_id = c_job.id
            LEFT JOIN companies c_spot ON b.promoted_type = 'company_spotlight' AND b.promoted_id = c_spot.id
            LEFT JOIN users u_cand ON (b.promoted_type = 'candidate_profile' AND b.promoted_id = u_cand.id)
            LEFT JOIN jobseeker_profiles sp ON (b.promoted_type = 'candidate_profile' AND b.promoted_id = sp.user_id)
            WHERE p.slug = :slug
              AND b.status = 'active'
              AND (b.is_paused IS NULL OR b.is_paused = 0)
              AND CURDATE() BETWEEN b.start_date AND b.end_date
              AND (j.id IS NULL OR (j.status = 'active' AND (c_job.id IS NULL OR c_job.is_active = 1)))
            ORDER BY COALESCE(pkg.priority, 0) DESC, COALESCE(p.priority, 0) DESC, b.id DESC
        ");
        $stmt->execute(['slug' => $placementSlug]);
        $rawBookings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Apply targeting filters
        $filtered = [];
        foreach ($rawBookings as $b) {
            if (AdTargetingService::matches($b, $context)) {
                $filtered[] = $b;
                if (count($filtered) >= $limit) {
                    break;
                }
            }
        }

        // Fallback: If no paid promotions active or slots under-utilized, fetch fallback house ads
        if (empty($filtered)) {
            $placement = self::getPlacementBySlug($placementSlug);
            if ($placement && ($placement['fallback_type'] ?? 'house_ad') !== 'none') {
                $pos = $placement['page_module'] ?? $placementSlug;
                $remainingLimit = max(1, (int)$limit - count($filtered));
                $stmtHouse = $db->prepare("
                    SELECT id, title, placement, ad_type, image_path, link_url, ad_code 
                    FROM ads 
                    WHERE is_active = 1 
                      AND (placement = :pos OR placement = 'banner' OR placement = 'homepage' OR placement = 'sidebar')
                    ORDER BY (placement = :exact_pos) DESC, id DESC LIMIT " . (int)$remainingLimit . "
                ");
                $stmtHouse->execute(['pos' => $pos, 'exact_pos' => $pos]);
                $houseAds = $stmtHouse->fetchAll(PDO::FETCH_ASSOC);

                foreach ($houseAds as $h) {
                    $filtered[] = [
                        'id'                 => (int)$h['id'],
                        'is_house_ad'        => true,
                        'booking_reference'  => 'HOUSE-' . $h['id'],
                        'placement_id'       => $placement['id'],
                        'placement_name'     => $placement['name'],
                        'placement_slug'     => $placement['slug'],
                        'promoted_type'      => 'banner_image',
                        'ad_type'            => 'banner_image',
                        'headline'           => $h['title'],
                        'description_text'   => '',
                        'creative_path'      => $h['image_path'],
                        'destination_url'    => $h['link_url'],
                        'job_title'          => $h['title'],
                        'job_slug'           => '',
                        'company_name'       => function_exists('siteBrandName') ? siteBrandName() : 'Job Portal',
                        'company_logo'       => '',
                        'company_verified'   => 1,
                        'salary_min'         => null,
                        'salary_max'         => null,
                        'location_text'      => '',
                        'impressions_count'  => 0,
                        'clicks_count'       => 0,
                    ];
                    if (count($filtered) >= $limit) break;
                }
            }
        }

        return $filtered;
    }

    /**
     * Get booking by ID
     */
    public static function getBookingById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, b.price_paid as base_price, p.slug as placement_slug, p.name as placement_name, p.max_concurrent,
                   p.desktop_dimensions, p.mobile_dimensions,
                   pkg.name as package_name, pkg.duration_days, pkg.included_impressions, pkg.included_clicks,
                   j.title as job_title, j.slug as job_slug, j.status as job_status,
                   c.name as company_name, c.logo_path as company_logo, c.slug as company_slug, c.is_verified as company_verified,
                   u.full_name as user_name, u.email as user_email,
                   pay.status as payment_status, pay.payment_method as payment_method, pay.gateway as gateway, pay.refund_id as refund_id,
                   pay.invoice_number as invoice_number, pay.transaction_id as payment_reference
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            LEFT JOIN companies c ON (j.company_id = c.id OR (b.promoted_type = 'company_spotlight' AND b.promoted_id = c.id))
            LEFT JOIN users u ON b.user_id = u.id
            LEFT JOIN payments pay ON b.payment_id = pay.id
            WHERE b.id = ? LIMIT 1
        ");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get booking by reference
     */
    public static function getBookingByReference(string $reference): ?array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, b.price_paid as base_price, p.slug as placement_slug, p.name as placement_name, p.max_concurrent,
                   p.desktop_dimensions, p.mobile_dimensions,
                   pkg.name as package_name, pkg.duration_days, pkg.included_impressions, pkg.included_clicks,
                   j.title as job_title, j.slug as job_slug, j.status as job_status,
                   c.name as company_name, c.logo_path as company_logo, c.slug as company_slug, c.is_verified as company_verified,
                   u.full_name as user_name, u.email as user_email
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            LEFT JOIN companies c ON (j.company_id = c.id OR (b.promoted_type = 'company_spotlight' AND b.promoted_id = c.id))
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.booking_reference = ? LIMIT 1
        ");
        $stmt->execute([$reference]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Get bookings by user ID
     */
    public static function getBookingsByUser(int $userId): array {
        self::cleanupExpiredHolds();
        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, b.price_paid as base_price, p.slug as placement_slug, p.name as placement_name,
                   pkg.name as package_name, pkg.duration_days, pkg.included_impressions, pkg.included_clicks,
                   j.title as job_title, j.slug as job_slug, j.status as job_status
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            WHERE b.user_id = ?
            ORDER BY b.id DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Get daily analytics for a booking
     */
    public static function getDailyAnalytics(int $bookingId): array {
        $db = getDB();
        $stmt = $db->prepare("SELECT id, booking_id, date, impressions, clicks FROM ad_analytics_daily WHERE booking_id = ? ORDER BY date ASC");
        $stmt->execute([$bookingId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Shared bot, headless client, prefetch, and subresource fraud detection.
     */
    public static function isAutomatedRequest(?string $ua = null, bool $blockSubresourceDest = false): bool {
        $trimmedUa = trim((string)$ua);
        // Empty or suspiciously short UAs fail closed as automated traffic
        if ($trimmedUa === '' || strlen($trimmedUa) < 10) {
            return true;
        }

        $botPatterns = '/(bot\b|crawl|spider|slurp|mediapartners|facebookexternalhit|whatsapp|telegrambot|twitterbot|linkedinbot|discordbot|slackbot|applebot|semrush|ahrefs|mj12bot|dotbot|petalbot|bytespider|gptbot|claudebot|curl|wget|python|pycurl|aiohttp|httpx|requests|urllib|\bjava\b|okhttp|axios|node-fetch|undici|go-http-client|\bruby\b|\bperl\b|php\/|guzzle|libwww|httpclient|apachebench|\bwrk\b|\bk6\b|jmeter|postman|insomnia|httpie|headless|phantom|puppeteer|playwright|selenium|webdriver|chromedriver|geckodriver|scrapy|mechanize|zgrab|masscan|nmap|nikto|sqlmap|nuclei)/i';
        if (preg_match($botPatterns, $trimmedUa)) {
            return true;
        }

        // Reject browser prefetch / prerender / preview speculative requests
        foreach (['HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_SEC_PURPOSE', 'HTTP_X_MOZ'] as $headerKey) {
            if (!empty($_SERVER[$headerKey])) {
                $val = strtolower((string)$_SERVER[$headerKey]);
                if (str_contains($val, 'prefetch') || str_contains($val, 'prerender') || str_contains($val, 'preview')) {
                    return true;
                }
            }
        }

        // Reject non-navigation subresource requests on ad click endpoints (e.g. <img src="/ads/click/1">)
        if ($blockSubresourceDest && !empty($_SERVER['HTTP_SEC_FETCH_DEST'])) {
            $dest = strtolower(trim((string)$_SERVER['HTTP_SEC_FETCH_DEST']));
            $disallowedDests = ['image', 'style', 'script', 'font', 'audio', 'video', 'track', 'manifest', 'object', 'embed'];
            if (in_array($dest, $disallowedDests, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Load active promotable jobs for a recruiter/team workspace along with targeting categories.
     *
     * @return array{activeJobs: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>}
     */
    public static function getRecruiterPromoteContext(int $userId, int $companyId, bool $useTeamWorkspace): array {
        $db = getDB();
        if ($companyId > 0 && $useTeamWorkspace) {
            $stmtJobs = $db->prepare("SELECT id, title, slug, status, location_text, created_at FROM jobs WHERE (recruiter_id = ? OR company_id = ?) AND status = 'active' ORDER BY id DESC");
            $stmtJobs->execute([$userId, $companyId]);
        } else {
            $stmtJobs = $db->prepare("SELECT id, title, slug, status, location_text, created_at FROM jobs WHERE recruiter_id = ? AND status = 'active' ORDER BY id DESC");
            $stmtJobs->execute([$userId]);
        }
        $activeJobs = $stmtJobs->fetchAll(PDO::FETCH_ASSOC);
        $categories = $db->query("SELECT id, name, slug FROM job_categories ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);

        return [
            'activeJobs' => $activeJobs,
            'categories' => $categories,
        ];
    }

    /**
     * Fetch candidate profile boost campaigns ordered newest-first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getCandidateBoostCampaigns(int $userId): array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, p.name AS placement_name, pkg.name AS package_name, pkg.duration_days
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            WHERE b.promoted_type = 'candidate_profile' AND b.promoted_id = ?
            ORDER BY b.id DESC
        ");
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch active house banner ads ordered newest-first.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveHouseAds(): array {
        $db = getDB();
        return $db->query(
            "SELECT id, title, placement, ad_type, image_path, link_url, ad_code FROM ads WHERE is_active = 1 ORDER BY id DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch minimal house banner ad metadata by ID for tracking and redirects.
     *
     * @return array<string, mixed>|null
     */
    public static function findHouseAdById(int $adId): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT id, is_active, link_url FROM ads WHERE id = ? LIMIT 1");
        $stmt->execute([$adId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Increment impressions counter for an active house banner ad.
     */
    public static function incrementHouseAdImpression(int $adId): void {
        $db = getDB();
        $db->prepare("UPDATE ads SET impressions_count = impressions_count + 1 WHERE id = ? AND is_active = 1")->execute([$adId]);
    }

    /**
     * Increment clicks counter for an active house banner ad.
     */
    public static function incrementHouseAdClick(int $adId): void {
        $db = getDB();
        $db->prepare("UPDATE ads SET clicks_count = clicks_count + 1 WHERE id = ? AND is_active = 1")->execute([$adId]);
    }
}
