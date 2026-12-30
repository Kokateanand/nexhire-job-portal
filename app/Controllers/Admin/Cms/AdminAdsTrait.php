<?php
/**
 * Trait AdminAdsTrait
 * Admin ads marketplace, bookings, placements, packages, and settings.
 */
trait AdminAdsTrait {

    /**
     * Admin Ads & Promotions Management Hub
     */
    public function ads(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('ads')) return;
        $db = getDB();

        AdMarketplaceService::cleanupExpiredHolds();

        $houseAds = $db->query("SELECT id, title, placement, ad_type, image_path, link_url, ad_code, is_active, clicks_count, impressions_count, created_at FROM ads ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

        $pendingBookings   = $this->fetchAdBookingsByStatus($db, 'paid_pending_review', 'b.id ASC');
        $activeBookings    = $this->fetchAdBookingsByStatus($db, 'active', 'b.id DESC');
        $scheduledBookings = $this->fetchAdBookingsByStatus($db, 'scheduled', 'b.start_date ASC');

        // History
        $historyBookings = $db->query("
            SELECT b.*, p.slug as placement_slug, p.name as placement_name,
                   j.title as job_title, c.name as company_name, u.full_name as user_name
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.status IN ('completed', 'rejected_refunded', 'cancelled', 'suspended')
            ORDER BY b.id DESC LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC);

        $placements = $db->query("SELECT id, slug, name, page_module, position, desktop_dimensions, mobile_dimensions, description, max_concurrent, priority, allowed_ad_types, fallback_type, is_active FROM ad_placements ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $packages = $db->query("SELECT pkg.*, p.name as placement_name FROM ad_packages pkg LEFT JOIN ad_placements p ON pkg.placement_id = p.id ORDER BY pkg.id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $blockedDates = $db->query("SELECT b.*, p.name as placement_name FROM ad_blocked_dates b JOIN ad_placements p ON b.placement_id = p.id ORDER BY b.start_date DESC")->fetchAll(PDO::FETCH_ASSOC);

        $totalRevenue = (float)($db->query("
            SELECT COALESCE(SUM(pay.amount - COALESCE(pay.refunded_amount, 0)), 0.00)
            FROM payments pay
            INNER JOIN ad_bookings b ON b.payment_id = pay.id
            WHERE pay.status IN ('paid', 'completed', 'success', 'refund_pending', 'refund_failed')
        ")->fetchColumn() ?: 0.0);

        $adSettings = [
            'advertising_enabled'      => getSetting('advertising_enabled', '1'),
            'jobseeker_ads_enabled'    => getSetting('jobseeker_ads_enabled', '1'),
            'ad_auto_approval_enabled' => getSetting('ad_auto_approval_enabled', '1'),
        ];

        $this->view('admin.ads', [
            'pageTitle'          => 'Ads & Promotions Management Hub',
            'houseAds'           => $houseAds,
            'pendingBookings'    => $pendingBookings,
            'activeBookings'     => $activeBookings,
            'scheduledBookings'  => $scheduledBookings,
            'historyBookings'    => $historyBookings,
            'placements'         => $placements,
            'packages'           => $packages,
            'blockedDates'       => $blockedDates,
            'totalRevenue'       => $totalRevenue,
            'adSettings'         => $adSettings,
        ], 'dashboard');
    }

    /**
     * Extract and validate banner/widget advertisement form fields.
     *
     * @return array{title: string, placement: string, ad_type: string, link_url: string, ad_code: mixed}|null
     */
    private function extractValidatedAdInput(): ?array {
        $title = trim(strip_tags((string)$this->input('title', '')));
        if ($title === '') {
            $this->flash('error', 'Ad title cannot be empty.');
            $this->redirect(url('/admin/ads'));
            return null;
        }

        $placement = strtolower(trim((string)$this->input('placement', 'banner')));
        if (!in_array($placement, ['homepage', 'sidebar', 'banner'], true)) {
            $placement = 'banner';
        }

        $adType = strtolower(trim((string)$this->input('ad_type', 'image')));
        if (!in_array($adType, ['image', 'code'], true)) {
            $adType = 'image';
        }

        $linkUrl = trim((string)$this->input('link_url', ''));
        if ($adType === 'image' && !empty($linkUrl)) {
            $lowerUrl = strtolower($linkUrl);
            $decodedUrl = strtolower(urldecode($linkUrl));
            if (str_starts_with($lowerUrl, 'javascript:') || str_starts_with($decodedUrl, 'javascript:') ||
                str_starts_with($lowerUrl, 'data:') || str_starts_with($decodedUrl, 'data:') ||
                str_starts_with($lowerUrl, 'vbscript:')) {
                $this->flash('error', 'JavaScript and data URLs are strictly forbidden.');
                $this->redirect(url('/admin/ads'));
                return null;
            }
            if (!str_starts_with($linkUrl, '/') && !str_starts_with($linkUrl, 'http://') && !str_starts_with($linkUrl, 'https://')) {
                $this->flash('error', 'Ad link URL must be a valid relative path or http(s) URL.');
                $this->redirect(url('/admin/ads'));
                return null;
            }
        }

        return [
            'title'     => $title,
            'placement' => $placement,
            'ad_type'   => $adType,
            'link_url'  => $linkUrl,
            'ad_code'   => $this->input('ad_code', '', true),
        ];
    }

    /**
     * Add Banner / Widget Ad
     */
    public function addAd(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $fields = $this->extractValidatedAdInput();
        if ($fields === null) return;
        $title = $fields['title'];
        $placement = $fields['placement'];
        $adType = $fields['ad_type'];
        $linkUrl = $fields['link_url'];
        $adCode = $fields['ad_code'];
        
        $imagePath = null;
        if ($adType === 'image') {
            $logo = $this->file('image_file');
            if ($logo && $logo['error'] === UPLOAD_ERR_OK) {
                $maxImg = function_exists('getMaxImageBytes') ? getMaxImageBytes() : MAX_IMAGE_SIZE;
                $result = uploadFile($logo, 'ads', ALLOWED_IMAGE_TYPES, $maxImg);
                if ($result['success']) {
                    $imagePath = $result['path'];
                } else {
                    $this->flash('error', 'Ad image upload failed: ' . $result['error']);
                    $this->redirect(url('/admin/ads'));
                    return;
                }
            }
        }
        
        $db->prepare("INSERT INTO ads (title, placement, ad_type, link_url, ad_code, image_path, is_active, clicks_count, impressions_count) VALUES (:title, :placement, :ad_type, :url, :code, :image_path, 1, 0, 0)")
           ->execute([
               'title' => $title,
               'placement' => $placement,
               'ad_type' => $adType,
               'url' => $adType === 'image' ? $linkUrl : null,
               'code' => $adType === 'code' ? $adCode : null,
               'image_path' => $imagePath
           ]);
        Cache::forget('active_ads_list');
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onAdMutated();
        }
           
        $this->flash('success', 'Advertisement added successfully!');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Update Banner / Widget Ad
     */
    public function updateAd(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM ads WHERE id = ?");
        $stmt->execute([(int)$id]);
        $ad = $stmt->fetch();
        if (!$ad) {
            $this->flash('error', 'Ad not found.');
            $this->redirect(url('/admin/ads'));
            return;
        }
        
        $fields = $this->extractValidatedAdInput();
        if ($fields === null) return;
        $title = $fields['title'];
        $placement = $fields['placement'];
        $adType = $fields['ad_type'];
        $linkUrl = $fields['link_url'];
        $adCode = $fields['ad_code'];
        $isActive = (int)$this->input('is_active', 1);
        
        $imagePath = $ad['image_path'];
        if ($adType === 'image') {
            $logo = $this->file('image_file');
            if ($logo && $logo['error'] === UPLOAD_ERR_OK) {
                $maxImg = function_exists('getMaxImageBytes') ? getMaxImageBytes() : MAX_IMAGE_SIZE;
                $result = uploadFile($logo, 'ads', ALLOWED_IMAGE_TYPES, $maxImg);
                if ($result['success']) {
                    if ($imagePath) {
                        nhSafeUnlink(PUBLIC_PATH . '/' . $imagePath);
                    }
                    $imagePath = $result['path'];
                } else {
                    $this->flash('error', 'Ad image upload failed: ' . $result['error']);
                    $this->redirect(url('/admin/ads'));
                    return;
                }
            }
        }
        
        $db->prepare("UPDATE ads SET title = :title, placement = :placement, ad_type = :ad_type, link_url = :url, ad_code = :code, image_path = :image_path, is_active = :is_active WHERE id = :id")
           ->execute([
               'title' => $title,
               'placement' => $placement,
               'ad_type' => $adType,
               'url' => $adType === 'image' ? $linkUrl : null,
               'code' => $adType === 'code' ? $adCode : null,
               'image_path' => $imagePath,
               'is_active' => $isActive,
               'id' => $ad['id']
           ]);
        Cache::forget('active_ads_list');
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onAdMutated();
        }
           
        $this->flash('success', 'Advertisement updated successfully!');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Delete Ad
     */
    public function deleteAd(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT image_path FROM ads WHERE id = ?");
        $stmt->execute([(int)$id]);
        $ad = $stmt->fetch();
        if ($ad) {
            if (!empty($ad['image_path'])) {
                nhSafeUnlink(PUBLIC_PATH . '/' . $ad['image_path']);
            }
            $db->prepare("DELETE FROM ads WHERE id = ?")->execute([(int)$id]);
            Cache::forget('active_ads_list');
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onAdMutated();
            }
            $this->flash('success', 'Advertisement deleted successfully.');
        } else {
            $this->flash('error', 'Advertisement not found.');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Toggle Ad status
     */
    public function toggleAd(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        $stmt = $db->prepare("SELECT is_active FROM ads WHERE id = ?");
        $stmt->execute([(int)$id]);
        $ad = $stmt->fetch();
        if ($ad) {
            $newStatus = $ad['is_active'] ? 0 : 1;
            $db->prepare("UPDATE ads SET is_active = ? WHERE id = ?")->execute([$newStatus, (int)$id]);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onAdMutated();
            }
            $this->flash('success', 'Ad status updated!');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Approve Ad Booking
     */
    public function approveAdBooking(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $notes = trim((string)$this->input('admin_notes', ''));
        $res = AdMarketplaceService::approveBooking((int)$id, (int)Session::userId(), $notes);
        if (class_exists('Cache')) {
            Cache::forget('admin_kpi_metrics');
        }

        if ($this->isAjax()) {
            $this->json(['success' => !empty($res['success']), 'message' => !empty($res['success']) ? 'Promotion booking approved and activated.' : ($res['error'] ?? 'Failed to approve booking.')], !empty($res['success']) ? 200 : 400);
            return;
        }
        if ($res['success']) {
            $this->flash('success', 'Promotion booking approved and activated.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to approve booking.');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Reject Ad Booking with Refund
     */
    public function rejectAdBooking(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $reason = trim((string)$this->input('rejection_reason', 'Listing did not meet advertising policy guidelines.'));
        $adminNotes = trim((string)$this->input('admin_notes', ''));
        $res = AdMarketplaceService::rejectBooking((int)$id, (int)Session::userId(), $reason, $adminNotes);

        if ($res['success']) {
            $curSym = function_exists('currencySymbol') ? currencySymbol() : '₹';
            $this->flash('success', "Promotion booking rejected. Full refund of {$curSym}" . number_format($res['refunded_amount'], 2) . " has been issued to the employer.");
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to reject booking.');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Cancel / Terminate Campaign
     */
    public function cancelAdBooking(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $reason = trim((string)$this->input('reason', 'Terminated by platform administrator'));
        $res = AdMarketplaceService::cancelBooking((int)$id, (int)Session::userId(), true, $reason);

        if ($res['success']) {
            $this->flash('success', 'Campaign terminated and slot capacity released.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to terminate campaign.');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Suspend Campaign for policy violation
     */
    public function suspendAdBooking(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $reason = trim((string)$this->input('reason', 'Suspended by platform administrator for trust & safety policy review'));
        $res = AdMarketplaceService::suspendBooking((int)$id, (int)Session::userId(), $reason);

        if ($res['success']) {
            $this->flash('success', 'Campaign suspended and removed from public rotation.');
        } else {
            $this->flash('error', $res['error'] ?? 'Failed to suspend campaign.');
        }
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Get Status Audit Trail JSON
     */
    public function statusHistoryAdBooking(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        $history = AdMarketplaceService::getStatusHistory((int)$id);
        $this->json(['success' => true, 'history' => $history]);
    }

    /**
     * Admin: Export all campaign bookings as CSV report
     */
    public function exportAdsReport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;

        $db = getDB();
        $rows = $this->fetchAdBookingsByStatus($db, null, 'b.id DESC', true);

        if (!headers_sent()) {
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="admin_ads_report_' . date('Y-m-d') . '.csv"');
            header('Pragma: no-cache');
            header('Expires: 0');
        }

        $csvCur = function_exists('currencyCode') ? currencyCode() : 'INR';
        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'Booking Reference', 'Campaign Name', 'Ad Type', 'Promoted Type', 'Placement',
            'Package', 'Status', 'Start Date', 'End Date', "Base Price ({$csvCur})", "Tax ({$csvCur})", "Total Paid ({$csvCur})",
            'Impressions', 'Unique Impressions', 'Clicks', 'Unique Clicks', 'CTR (%)',
            'Company', 'Advertiser Name', 'Advertiser Email', 'Payment ID', 'Created At'
        ]);

        foreach ($rows as $r) {
            $imp = (int)($r['impressions_count'] ?? 0);
            $clk = (int)($r['clicks_count'] ?? 0);
            $ctr = $imp > 0 ? round(($clk / $imp) * 100, 2) : 0.00;

            fputcsv($out, [
                $r['booking_reference'],
                $r['campaign_name'] ?: 'N/A',
                $r['ad_type'],
                $r['promoted_type'],
                $r['placement_name'],
                $r['package_name'] ?: 'Custom',
                $r['status'],
                $r['start_date'],
                $r['end_date'],
                number_format((float)$r['price_paid'], 2, '.', ''),
                number_format((float)$r['gst_amount'], 2, '.', ''),
                number_format((float)$r['total_amount'], 2, '.', ''),
                $imp,
                (int)($r['unique_impressions_count'] ?? 0),
                $clk,
                (int)($r['unique_clicks_count'] ?? 0),
                $ctr . '%',
                $r['company_name'] ?: 'Individual',
                $r['user_name'] ?: 'N/A',
                $r['user_email'] ?: 'N/A',
                $r['payment_id'] ?: 'N/A',
                $r['created_at'],
            ]);
        }

        fclose($out);
        exit;
    }

    /**
     * Admin: Block out dates for a placement
     */
    public function blockAdDates(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $placementId = (int)$this->input('placement_id');
        $startDate   = trim((string)$this->input('start_date'));
        $endDate     = trim((string)$this->input('end_date'));
        $reason      = trim((string)$this->input('reason', 'Administrative reservation'));

        if (empty($startDate) || empty($endDate) || $startDate > $endDate) {
            $this->flash('error', 'Please provide valid start and end dates.');
            $this->redirect(url('/admin/ads'));
            return;
        }

        $db = getDB();
        $plCheck = $db->prepare("SELECT id FROM ad_placements WHERE id = ? LIMIT 1");
        $plCheck->execute([$placementId]);
        if ($placementId <= 0 || !$plCheck->fetch()) {
            $this->flash('error', 'Selected ad placement not found.');
            $this->redirect(url('/admin/ads'));
            return;
        }
        // Check for confirmed bookings on these dates
        $stmtConflict = $db->prepare("
            SELECT COUNT(*) FROM ad_bookings 
            WHERE placement_id = ? 
              AND status IN ('active', 'paid_pending_review')
              AND start_date <= ? AND end_date >= ?
        ");
        $stmtConflict->execute([$placementId, $endDate, $startDate]);
        $conflictCount = (int)$stmtConflict->fetchColumn();

        if ($conflictCount > 0) {
            $this->flash('error', "Cannot block dates: {$conflictCount} active or confirmed paid booking(s) exist in this date range.");
            $this->redirect(url('/admin/ads'));
            return;
        }

        $stmt = $db->prepare("INSERT INTO ad_blocked_dates (placement_id, start_date, end_date, reason, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$placementId, $startDate, $endDate, $reason]);

        $this->flash('success', 'Date range successfully blocked out from future bookings.');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Remove blocked date range
     */
    public function unblockAdDates(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $db->prepare("DELETE FROM ad_blocked_dates WHERE id = ?")->execute([(int)$id]);
        $this->flash('success', 'Blocked date range removed.');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Update placement max_concurrent slot inventory
     */
    public function updateAdPlacement(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $maxConcurrent = max(1, (int)$this->input('max_concurrent', 4));
        $isActive = $this->input('is_active') ? 1 : 0;

        $db = getDB();
        $db->prepare("UPDATE ad_placements SET max_concurrent = ?, is_active = ?, updated_at = NOW() WHERE id = ?")
           ->execute([$maxConcurrent, $isActive, (int)$id]);

        $this->flash('success', 'Placement inventory capacity updated.');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Save or update placement slot
     */
    public function saveAdPlacement(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $placementId = (int)$this->input('placement_id', 0);
        $data = [
            'name'               => trim((string)$this->input('name', '')),
            'slug'               => trim((string)$this->input('slug', '')),
            'page_module'        => trim((string)$this->input('page_module', 'general')),
            'position'           => trim((string)$this->input('position', 'middle')),
            'desktop_dimensions' => trim((string)$this->input('desktop_dimensions', '728x90')),
            'mobile_dimensions'  => trim((string)$this->input('mobile_dimensions', '320x50')),
            'description'        => trim((string)$this->input('description', '')),
            'max_concurrent'     => max(1, (int)$this->input('max_concurrent', 4)),
            'priority'           => (int)$this->input('priority', 10),
            'allowed_ad_types'   => trim((string)$this->input('allowed_ad_types', 'sponsored_job,banner_image')),
            'fallback_type'      => trim((string)$this->input('fallback_type', 'house_ad')),
            'is_active'          => $this->input('is_active') ? 1 : 0,
        ];

        $res = AdMarketplaceService::savePlacement($data, $placementId ?: null);
        if ($res['success']) {
            $this->flash('success', $res['message']);
        } else {
            $this->flash('error', $res['error']);
        }

        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Save or update duration package
     */
    public function saveAdPackage(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $pkgId = (int)$this->input('package_id', 0);
        $data = [
            'placement_id'         => $this->input('placement_id') ? (int)$this->input('placement_id') : null,
            'ad_type'              => trim((string)$this->input('ad_type', 'sponsored_job')),
            'name'                 => trim((string)$this->input('name')),
            'duration_days'        => max(1, (int)$this->input('duration_days', 3)),
            'included_impressions' => (int)$this->input('included_impressions', 0),
            'included_clicks'      => (int)$this->input('included_clicks', 0),
            'price'                => max(0.00, (float)$this->input('price', 0.00)),
            'priority'             => (int)$this->input('priority', 0),
            'is_active'            => $this->input('is_active') ? 1 : 0,
        ];

        $res = AdMarketplaceService::savePackage($data, $pkgId ?: null);
        if ($res['success']) {
            $this->flash('success', $res['message']);
        } else {
            $this->flash('error', $res['error']);
        }

        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Delete duration package
     */
    public function deleteAdPackage(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        AdMarketplaceService::deletePackage((int)$id);
        $this->flash('success', 'Duration package removed successfully.');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: Update Global Advertising Settings (Killswitch & Toggles)
     */
    public function updateAdSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        if (!$this->validateCsrf()) return;

        $settings = [
            'advertising_enabled'      => $this->input('advertising_enabled') ? '1' : '0',
            'jobseeker_ads_enabled'    => $this->input('jobseeker_ads_enabled') ? '1' : '0',
            'ad_auto_approval_enabled' => $this->input('ad_auto_approval_enabled') ? '1' : '0',
        ];

        AdMarketplaceService::updateSettings($settings);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onAdMutated();
        }
        $this->flash('success', 'Advertising system configuration updated successfully.');
        $this->redirect(url('/admin/ads'));
    }

    /**
     * Admin: API Preview endpoint for Sandboxed Modal
     */
    public function previewAdAdmin(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['ads'])) return;
        $booking = AdMarketplaceService::getBookingById((int)$id);
        if (!$booking) {
            $this->json(['error' => 'Booking not found.'], 404);
            return;
        }

        $this->json([
            'success' => true,
            'booking' => $booking,
        ]);
    }

    private function fetchAdBookingsByStatus(PDO $db, ?string $status, string $orderBy, bool $forCsvReport = false): array {
        $allowedOrder = [
            'b.id ASC'       => 'b.id ASC',
            'b.id DESC'      => 'b.id DESC',
            'b.start_date ASC' => 'b.start_date ASC',
        ];
        $safeOrder = $allowedOrder[$orderBy] ?? 'b.id DESC';
        $select = $forCsvReport
            ? "b.booking_reference, b.campaign_name, b.ad_type, b.promoted_type, b.status,
               p.name as placement_name, pkg.name as package_name,
               b.start_date, b.end_date, b.price_paid, b.gst_amount, b.total_amount,
               b.impressions_count, b.unique_impressions_count, b.clicks_count, b.unique_clicks_count,
               c.name as company_name, u.full_name as user_name, u.email as user_email,
               b.payment_id, b.created_at"
            : "b.*, p.slug as placement_slug, p.name as placement_name,
               pkg.name as package_name, pkg.duration_days,
               j.title as job_title, j.slug as job_slug, j.status as job_status,
               c.name as company_name, c.is_verified as company_verified,
               u.full_name as user_name, u.email as user_email";
        $sql = "
            SELECT {$select}
            FROM ad_bookings b
            JOIN ad_placements p ON b.placement_id = p.id
            LEFT JOIN ad_packages pkg ON b.package_id = pkg.id
            LEFT JOIN jobs j ON b.promoted_id = j.id AND b.promoted_type = 'job'
            LEFT JOIN companies c ON j.company_id = c.id
            LEFT JOIN users u ON b.user_id = u.id
        ";
        $params = [];
        if ($status !== null) {
            $sql .= " WHERE b.status = :status";
            $params['status'] = $status;
        }
        $sql .= " ORDER BY {$safeOrder}";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

}
