<?php
/**
 * Trait AdminSettingsTrait
 * Settings, white-label branding customization, password OTP, test mail/SMS, and activity logs.
 */
require_once dirname(__DIR__, 2) . '/Shared/SharedPasswordChangeTrait.php';

trait AdminSettingsTrait {
    use SharedPasswordChangeTrait;

    public function settings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;
        $tab = $this->input('tab', 'header_nav');
        $this->redirect(url('/admin/customization?tab=' . urlencode($tab)));
    }

    public function updateSettings(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->validateCsrf()) return;
        $db = getDB();
        
        // Validate admin_login_path if provided
        if (isset($_POST['admin_login_path'])) {
            $path = trim($_POST['admin_login_path']);
            if (empty($path) || !preg_match('/^[a-zA-Z0-9\-]+$/', $path)) {
                $this->flash('error', 'Error: Admin Secure Login URL Path must be non-empty and contain only letters, numbers, and dashes.');
                $this->redirect(url('/admin/settings'));
                return;
            }
            $reserved = ['login', 'register', 'admin', 'seeker', 'recruiter', 'dashboard', 'tools', 'communities', 'jobs', 'api', 'companies', 'sitemap'];
            if (in_array(strtolower($path), $reserved)) {
                $this->flash('error', 'Error: The path "' . htmlspecialchars($path) . '" is reserved and cannot be used.');
                $this->redirect(url('/admin/settings'));
                return;
            }
            $_POST['admin_login_path'] = $path; // Store normalized value
        }

        $oldSettings = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];

        $this->syncWhiteLabelSettingsOnRename($db);

        $batchRes = \App\Core\SettingsRegistry::saveBatch($db, $_POST, Session::userId(), 'admin_settings');
        foreach ($batchRes['errors'] as $regErr) {
            $this->flash('warning', $regErr);
        }

        $updSettingStmt = $db->prepare(
            "INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
             VALUES (:key, :val, :grp, 'file')
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_type = 'file'"
        );

        // Process File Setting Uploads (such as homepage_hero_image)
        $uploadedFileKeys = [];
        if (!empty($_FILES)) {
            $fileKeys = array_keys(array_filter($_FILES, fn($f) => ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && (int)($f['size'] ?? 0) > 0));
            $oldBeforeFiles = [];
            $settingsMap = [];
            if (!empty($fileKeys)) {
                $oldBeforeFiles = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
                $placeholders = implode(',', array_fill(0, count($fileKeys), '?'));
                $preStmt = $db->prepare("SELECT setting_key, setting_type, setting_value, setting_group FROM site_settings WHERE setting_key IN ($placeholders)");
                $preStmt->execute($fileKeys);
                foreach ($preStmt->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
                    $settingsMap[$sRow['setting_key']] = $sRow;
                }
            }
            foreach ($_FILES as $key => $file) {
                if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK && (int)($file['size'] ?? 0) > 0) {
                    $setting = $settingsMap[$key] ?? null;
                    if (!$setting) {
                        $regDef = \App\Core\SettingsRegistry::getDefinition((string)$key);
                        if (($regDef['type'] ?? '') === 'file') {
                            $setting = [
                                'setting_key'   => (string)$key,
                                'setting_type'  => 'file',
                                'setting_value' => '',
                                'setting_group' => (string)($regDef['group'] ?? 'general'),
                            ];
                        }
                    }
                    if ($setting && $setting['setting_type'] === 'file') {
                        $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/svg+xml', 'image/gif', 'image/x-icon', 'image/vnd.microsoft.icon'];
                        $uploadResult = uploadFile($file, 'images', $allowedMimes, 5 * 1024 * 1024); // 5MB limit
                        if ($uploadResult['success']) {
                            $updSettingStmt->execute([
                                'key' => $key,
                                'val' => $uploadResult['path'],
                                'grp' => (string)($setting['setting_group'] ?: \App\Core\SettingsRegistry::getDefinition((string)$key)['group']),
                            ]);
                            $uploadedFileKeys[] = $key;
                            // Delete old custom file if it exists and is not default asset
                            if (!empty($setting['setting_value']) && !str_contains($setting['setting_value'], 'hero_premium') && str_starts_with($setting['setting_value'], 'images/')) {
                                nhSafeUnlink(UPLOAD_PATH . '/' . trim($setting['setting_value'], '/'));
                            }
                        } else {
                            $this->flash('error', 'File Upload Error: ' . htmlspecialchars($uploadResult['error']));
                        }
                    }
                }
            }
        }

        \App\Core\SettingsRegistry::invalidateCache();
        if (function_exists('applyConfiguredTimezone')) {
            applyConfiguredTimezone();
        }
        if (!empty($uploadedFileKeys)) {
            $newSettings = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            $fileDiff = \App\Services\AuditService::computeDiff($oldBeforeFiles, $newSettings);
            if (!empty($fileDiff['new'])) {
                \App\Services\AuditService::logAdminAction(
                    'settings_updated',
                    'Site media setting(s) updated (' . count($fileDiff['new']) . ' changed)',
                    'settings',
                    null,
                    $fileDiff['old'],
                    $fileDiff['new']
                );
            }
        }
        $this->flash('success', 'Settings saved!'); $this->redirect(url('/admin/settings'));
    }

    public function customization(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('settings') && !AdminScopeService::canAccessModule('cms')) {
            AdminScopeService::assertModuleAccess('settings');
            return;
        }
        $db = getDB();
        $stmt = $db->query("SELECT setting_key, setting_value, setting_group, setting_type, description FROM site_settings WHERE setting_group IN ('branding', 'appearance', 'header', 'homepage', 'chatbot', 'footer', 'contact', 'seo', 'mail', 'security') ORDER BY setting_group, id ASC");
        $allSettings = $stmt->fetchAll();
        $grouped = [];
        foreach ($allSettings as $s) {
            $grouped[$s['setting_group']][$s['setting_key']] = $s;
        }
        $adminUser = (new User())->findById(Session::userId());
        $systemInfo = [
            'php_version' => PHP_VERSION,
            'db_driver' => strtoupper((string)$db->getAttribute(PDO::ATTR_DRIVER_NAME)),
            'upload_dir' => 'uploads/ (Writable: ' . (is_writable(UPLOAD_PATH) ? 'Yes' : 'No') . ')',
            'admin_email' => $adminUser['email'] ?? (function_exists('siteAdminEmail') ? siteAdminEmail() : ''),
            'admin_phone' => $adminUser['mobile'] ?? ''
        ];
        $dbRoleMenus = ['jobseeker' => [], 'recruiter' => []];
        try {
            $mRows = $db->query("SELECT menu_group, label, link_path FROM menus WHERE menu_group IN ('seeker_dashboard', 'recruiter_dashboard') AND is_active = 1 ORDER BY sort_order ASC")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($mRows as $mr) {
                if (str_starts_with((string)$mr['link_path'], '#section:')) continue;
                if ($mr['menu_group'] === 'seeker_dashboard') {
                    $dbRoleMenus['jobseeker'][$mr['link_path']] = $mr['label'];
                } elseif ($mr['menu_group'] === 'recruiter_dashboard') {
                    $dbRoleMenus['recruiter'][$mr['link_path']] = $mr['label'];
                }
            }
        } catch (\Throwable $e) {
            error_log('[AdminSettingsTrait] Role menus query failed: ' . $e->getMessage());
        }
        $activeTab = $this->input('tab', 'header_nav');
        $settingsHistory = \App\Core\SettingsRegistry::getChangeHistory(35);
        $this->view('admin.customization', [
            'pageTitle'       => 'Site Customizer & Settings',
            'settings'        => $grouped,
            'activeTab'       => $activeTab,
            'adminUser'       => $adminUser,
            'systemInfo'      => $systemInfo,
            'roleMenus'       => $dbRoleMenus,
            'settingsHistory' => $settingsHistory,
            'disableLocationJs' => true,
            'disableLazyloadJs' => true,
            'disableModernSelect' => true,
        ], 'dashboard');
    }

    public function updateCustomization(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::canAccessModule('settings') && !AdminScopeService::canAccessModule('cms')) {
            AdminScopeService::assertModuleAccess('settings');
            return;
        }
        if (!$this->validateCsrf()) return;
        $db = getDB();

        if (isset($_POST['role_sidebar_hidden_jobseeker_submitted'])) {
            $_POST['role_sidebar_hidden_jobseeker'] = is_array($_POST['role_sidebar_hidden_jobseeker'] ?? null)
                ? $_POST['role_sidebar_hidden_jobseeker']
                : [];
            unset($_POST['role_sidebar_hidden_jobseeker_submitted']);
        }
        if (isset($_POST['role_sidebar_hidden_recruiter_submitted'])) {
            $_POST['role_sidebar_hidden_recruiter'] = is_array($_POST['role_sidebar_hidden_recruiter'] ?? null)
                ? $_POST['role_sidebar_hidden_recruiter']
                : [];
            unset($_POST['role_sidebar_hidden_recruiter_submitted']);
        }

        $aliases = \App\Core\SettingsRegistry::ALIASES;

        // Auto-sync default symbol & locale when Admin switches ISO currency without overriding symbol/locale
        if (isset($_POST['currency']) && function_exists('currencyDefaultsMap')) {
            $prevCur = strtoupper(trim((string)getSetting('currency', 'INR'))) ?: 'INR';
            $nextCur = strtoupper(trim((string)$_POST['currency'])) ?: 'INR';
            if ($nextCur !== $prevCur) {
                $curMap = currencyDefaultsMap();
                $prevMeta = $curMap[$prevCur] ?? ['symbol' => '', 'locale' => ''];
                $nextMeta = $curMap[$nextCur] ?? null;
                if ($nextMeta) {
                    $subSym = trim((string)($_POST['currency_symbol'] ?? ''));
                    if ($subSym === '' || $subSym === $prevMeta['symbol']) {
                        $_POST['currency_symbol'] = $nextMeta['symbol'];
                    }
                    $subLoc = trim((string)($_POST['currency_locale'] ?? ''));
                    if ($subLoc === '' || $subLoc === $prevMeta['locale']) {
                        $_POST['currency_locale'] = $nextMeta['locale'];
                    }
                }
            }
        }

        $this->syncWhiteLabelSettingsOnRename($db);

        $oldPreBatch = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
        $batchResult = \App\Core\SettingsRegistry::saveBatch($db, $_POST, Session::userId(), 'customization');
        foreach ($batchResult['errors'] as $regErr) {
            $this->flash('warning', $regErr);
        }

        $updStmt = $db->prepare("UPDATE site_settings SET setting_value = :val WHERE setting_key = :key");
        $aliases = \App\Core\SettingsRegistry::ALIASES;

        // Enforce PhonePe INR-only currency compatibility on save
        $savedCurrency = strtoupper(trim((string)($_POST['currency'] ?? getSetting('currency', 'INR'))));
        if ($savedCurrency !== '' && $savedCurrency !== 'INR') {
            $gwStmt = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_key IN ('payment_gateway', 'payment_razorpay_enabled', 'payment_stripe_enabled', 'payment_phonepe_enabled')");
            $gwMap = [];
            foreach ($gwStmt->fetchAll(PDO::FETCH_ASSOC) as $gwr) {
                $gwMap[$gwr['setting_key']] = $gwr['setting_value'];
            }
            if (($gwMap['payment_gateway'] ?? '') === 'phonepe') {
                $fallbackGw = (($gwMap['payment_stripe_enabled'] ?? '0') === '1') ? 'stripe'
                    : ((($gwMap['payment_razorpay_enabled'] ?? '0') === '1') ? 'razorpay' : 'simulated');
                $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = 'payment_gateway'")->execute([$fallbackGw]);
                $this->flash('warning', "PhonePe PG only supports INR. Active gateway was automatically switched to {$fallbackGw} for {$savedCurrency}.");
            } elseif (($gwMap['payment_phonepe_enabled'] ?? '0') === '1' && isset($_POST['payment_phonepe_enabled']) && $_POST['payment_phonepe_enabled'] === '1') {
                $this->flash('warning', "PhonePe UPI checkout is automatically hidden while currency is set to {$savedCurrency} (INR required).");
            }
        }

        // Handle File Setting Uploads (Logos, Favicon, Hero Graphic, Resume, etc.)
        $custFileKeys = [];
        $oldBeforeFiles = [];
        if (!empty($_FILES)) {
            $custFileKeys = array_keys(array_filter($_FILES, fn($f) => isset($f['error']) && $f['error'] === UPLOAD_ERR_OK && ($f['size'] ?? 0) > 0));
            if (!empty($custFileKeys)) {
                $oldBeforeFiles = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            }
            $imageMimes = [
                'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/svg+xml', 
                'image/gif', 'image/x-icon', 'image/vnd.microsoft.icon'
            ];
            $docMimes = [
                'application/pdf', 'application/msword', 
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/octet-stream'
            ];
            $updFileStmt = $db->prepare(
                "INSERT INTO site_settings (setting_key, setting_value, setting_group, setting_type)
                 VALUES (:key, :val, :grp, 'file')
                 ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), setting_type = 'file'"
            );
            $custSettingsMap = [];
            if (!empty($custFileKeys)) {
                $placeholders = implode(',', array_fill(0, count($custFileKeys), '?'));
                $preStmt = $db->prepare("SELECT setting_key, setting_type, setting_value, setting_group FROM site_settings WHERE setting_key IN ($placeholders)");
                $preStmt->execute($custFileKeys);
                foreach ($preStmt->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
                    $custSettingsMap[$sRow['setting_key']] = $sRow;
                }
            }
            foreach ($_FILES as $key => $file) {
                if (isset($file['error']) && $file['error'] === UPLOAD_ERR_OK && $file['size'] > 0) {
                    $setting = $custSettingsMap[$key] ?? null;
                    if (!$setting) {
                        $regDef = \App\Core\SettingsRegistry::getDefinition((string)$key);
                        if (($regDef['type'] ?? '') === 'file') {
                            $setting = [
                                'setting_key'   => (string)$key,
                                'setting_type'  => 'file',
                                'setting_value' => '',
                                'setting_group' => (string)($regDef['group'] ?? 'general'),
                            ];
                        }
                    }
                    if ($setting && $setting['setting_type'] === 'file') {
                        $isDoc = ($key === 'header_resume_file');
                        $destFolder = $isDoc ? 'documents' : 'images';
                        $allowedMimes = $isDoc ? array_merge($imageMimes, $docMimes) : $imageMimes;
                        $uploadResult = uploadFile($file, $destFolder, $allowedMimes, 10 * 1024 * 1024);
                        if ($uploadResult['success']) {
                            $updFileStmt->execute([
                                'key' => $key,
                                'val' => $uploadResult['path'],
                                'grp' => (string)($setting['setting_group'] ?: \App\Core\SettingsRegistry::getDefinition((string)$key)['group']),
                            ]);
                            if (isset($aliases[$key])) {
                                $updStmt->execute([
                                    'val' => $uploadResult['path'],
                                    'key' => $aliases[$key]
                                ]);
                            }
                            // Clean up previous uploaded image if not a default asset
                            if (!empty($setting['setting_value']) && str_starts_with($setting['setting_value'], 'images/') && !str_contains($setting['setting_value'], 'hero_premium') && !str_contains($setting['setting_value'], 'favicon') && !str_contains($setting['setting_value'], 'logo')) {
                                nhSafeUnlink(UPLOAD_PATH . '/' . trim($setting['setting_value'], '/'));
                            }
                        } else {
                            $this->flash('error', 'Upload error for ' . htmlspecialchars($key) . ': ' . htmlspecialchars($uploadResult['error']));
                        }
                    }
                }
            }
        }

        \App\Core\SettingsRegistry::invalidateCache();
        if (function_exists('applyConfiguredTimezone')) {
            applyConfiguredTimezone();
        }
        if (!empty($custFileKeys)) {
            $postSaveAll = $db->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
            $fileDiff = \App\Services\AuditService::computeDiff($oldBeforeFiles, $postSaveAll);
            if (!empty($fileDiff['new'])) {
                \App\Services\AuditService::logAdminAction(
                    'settings_updated',
                    'Site media assets updated (' . count($fileDiff['new']) . ' changed)',
                    'settings',
                    null,
                    $fileDiff['old'],
                    $fileDiff['new']
                );
            }
        }
        logActivity('customization_updated', 'Website appearance and layout customization updated');
        $this->flash('success', 'Customization settings have been saved and applied live across the platform!');
        $activeTab = $this->input('active_tab', 'header_nav');
        $this->redirect(url('/admin/customization?tab=' . urlencode($activeTab)));
    }

    protected function getPasswordChangePolicy(): array {
        return [
            'role'                    => ROLE_ADMIN,
            'redirect'                => '/admin/customization?tab=security',
            'otp_rate_prefix'         => 'pwd_otp_rate_',
            'sms_purpose'             => 'Admin Password Change',
            'mobile_fallback'         => getSetting('admin_phone', ''),
            'otp_identifier_fallback' => 'admin_mobile',
            'email_fail_msg'          => 'SMTP mail dispatch failed. Check SMTP gateway configuration.',
            'admin_flow'              => true,
            'log_action'              => 'admin_password_changed',
            'log_desc'                => 'Admin password changed successfully with mandatory OTP verification',
            'success_message'         => 'Admin password updated successfully with verified OTP! Please sign in with your new password.',
        ];
    }

    public function changePasswordWithOtp(): void {
        $this->changePassword();
    }

    public function sendTestEmail(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['settings', 'system'])) return;
        if (!$this->validateCsrf()) return;

        $targetEmail = trim($this->input('test_email', ''));
        if (!filter_var($targetEmail, FILTER_VALIDATE_EMAIL)) {
            $this->json(['success' => false, 'error' => 'Please enter a valid recipient email address.'], 400);
            return;
        }

        $brandName = function_exists('siteBrandName') ? siteBrandName() : 'Job Portal';
        $subject = "{$brandName} SMTP Test - " . date('Y-m-d H:i:s');
        $body = "<h2>SMTP Gateway Test Successful!</h2><p>This email confirms that your SMTP gateway settings (Host, Port, SSL/TLS, and credentials) are working properly.</p>";

        // Allow testing unsaved form values right before clicking Save
        $formHost = trim((string)$this->input('mail_host', ''));
        $formPort = (int)$this->input('mail_port', 0);
        $formEnc = strtolower(trim((string)$this->input('mail_encryption', '')));
        $formUser = trim((string)$this->input('mail_username', ''));
        $formPass = (string)($_POST['mail_password'] ?? '');
        $formFrom = trim((string)$this->input('from_email', ''));

        if ($formHost !== '' && preg_match('/^[a-zA-Z0-9.-]+$/', $formHost) === 1) {
            $savedCfg = Mailer::getSmtpConfig();
            $testPass = $formPass !== '' ? $formPass : (string)($savedCfg['password'] ?? '');
            $testUser = $formUser !== '' ? $formUser : (string)($savedCfg['username'] ?? '');
            $testPort = ($formPort > 0 && $formPort <= 65535) ? $formPort : (int)($savedCfg['port'] ?? 465);
            $testEnc = in_array($formEnc, ['ssl', 'tls', 'none', ''], true) ? ($formEnc ?: 'ssl') : (string)($savedCfg['encryption'] ?? 'ssl');
            $testFrom = ($formFrom !== '' && filter_var($formFrom, FILTER_VALIDATE_EMAIL))
                ? $formFrom
                : (filter_var($testUser, FILTER_VALIDATE_EMAIL) ? $testUser : (string)($savedCfg['from_email'] ?? ''));

            if ($testPass === '' && !in_array(strtolower($formHost), ['localhost', '127.0.0.1'], true)) {
                $this->json(['success' => false, 'error' => 'Please enter your SMTP Password / 16-character Google App Password before testing.'], 400);
                return;
            }
            $customCfg = [
                'enabled'    => '1',
                'host'       => $formHost,
                'port'       => $testPort,
                'encryption' => $testEnc,
                'username'   => $testUser,
                'password'   => $testPass,
                'from_email' => $testFrom,
                'from_name'  => (string)($savedCfg['from_name'] ?? $brandName),
            ];
            $ok = Mailer::sendWithCustomConfig($customCfg, $targetEmail, 'Admin Tester', $subject, $body);
        } else {
            $ok = Mailer::sendImmediateWithLog($targetEmail, 'Admin Tester', $subject, $body, 'smtp_test', 1);
        }

        if ($ok) {
            $this->json(['success' => true, 'message' => "Test email dispatched successfully to {$targetEmail}! Check your inbox or spam folder."]);
        } else {
            $errDetail = Mailer::getLastError() ?: "Check your SMTP host, port, encryption, and App Password.";
            $this->json(['success' => false, 'error' => "Failed to deliver test email: " . $errDetail]);
        }
    }

    public function sendTestSms(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['settings', 'system'])) return;
        if (!$this->validateCsrf()) return;

        $targetPhone = trim($this->input('test_phone', ''));
        $cleanPhone = SmsService::cleanIndianPhone($targetPhone);
        if (strlen($cleanPhone) !== 10) {
            $this->json(['success' => false, 'error' => 'Please enter a valid 10-digit Indian mobile number.'], 400);
            return;
        }

        $testOtp = (string)random_int(100000, 999999);
        $res = SmsService::sendOTP($cleanPhone, $testOtp, 'gateway test');
        $this->json($res);
    }

    public function activityLog(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['system', 'reports', 'users'])) return;
        $page = max(1, min(1000000, (int) ($this->input('page') ?? 1)));
        $adminPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $offset = ($page - 1) * $adminPerPage;
        $filter = $this->input('filter', 'all');
        $search = trim($this->input('q', ''));
        $db = getDB();

        $whereClauses = [];
        $params = [];

        if ($filter === 'security' || $filter === '403') {
            $whereClauses[] = "(al.category = 'security' OR al.action LIKE 'access_denied%' OR al.action LIKE '%blocked%' OR al.action LIKE '%failed%')";
        } elseif ($filter === 'auth') {
            $whereClauses[] = "(al.category = 'auth' OR al.action IN ('login', 'logout', 'register', 'account_activated', 'admin_login_success', 'admin_login_failed', 'admin_login_blocked'))";
        } elseif ($filter === 'admin') {
            $whereClauses[] = "(al.category = 'admin' OR al.action LIKE 'admin_%' OR al.action LIKE '%_promoted' OR al.action LIKE '%_suspended' OR al.action LIKE 'job_%' OR al.action LIKE 'company_%' OR al.action LIKE 'settings_%')";
        } elseif ($filter === 'billing') {
            $whereClauses[] = "(al.category = 'billing' OR al.action LIKE 'plan_%' OR al.action LIKE 'coupon_%' OR al.action LIKE 'payment_%' OR al.action LIKE 'subscription_%' OR al.action LIKE 'refund_%')";
        }

        if ($search !== '') {
            $whereClauses[] = "(al.description LIKE :q1 OR al.action LIKE :q2 OR u.full_name LIKE :q3 OR u.email LIKE :q4 OR al.ip_address LIKE :q5 OR al.actor_email LIKE :q6)";
            $params['q1'] = "%{$search}%";
            $params['q2'] = "%{$search}%";
            $params['q3'] = "%{$search}%";
            $params['q4'] = "%{$search}%";
            $params['q5'] = "%{$search}%";
            $params['q6'] = "%{$search}%";
        }

        $whereSql = !empty($whereClauses) ? ' WHERE ' . implode(' AND ', $whereClauses) : '';

        // Total count for current filter
        $countStmt = $db->prepare("SELECT COUNT(*) as c FROM activity_log al LEFT JOIN users u ON al.user_id = u.id" . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetch()['c'];

        // Badge counts for tabs
        $secCount = (int) $db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'security' OR action LIKE 'access_denied%' OR action LIKE '%blocked%' OR action LIKE '%failed%'")->fetchColumn();
        $adminCount = (int) $db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'admin' OR action LIKE 'admin_%' OR action LIKE '%_promoted' OR action LIKE '%_suspended' OR action LIKE 'job_%' OR action LIKE 'company_%' OR action LIKE 'settings_%'")->fetchColumn();
        $billingCount = (int) $db->query("SELECT COUNT(*) FROM activity_log WHERE category = 'billing' OR action LIKE 'plan_%' OR action LIKE 'coupon_%' OR action LIKE 'payment_%' OR action LIKE 'subscription_%' OR action LIKE 'refund_%'")->fetchColumn();

        // Fetch logs
        $query = "SELECT al.id, al.user_id, al.actor_email, al.actor_role, al.action, al.category, al.description, al.old_values, al.new_values, al.entity_type, al.entity_id, al.ip_address, al.created_at, 
                         COALESCE(u.full_name, al.actor_email, CONCAT('User #', al.user_id), 'System / Guest') as display_actor_name,
                         COALESCE(al.actor_email, u.email) as user_email,
                         COALESCE(al.actor_role, u.role) as user_role 
                  FROM activity_log al 
                  LEFT JOIN users u ON al.user_id = u.id 
                  {$whereSql} 
                  ORDER BY al.id DESC 
                  LIMIT :lim OFFSET :off";
        $logStmt = $db->prepare($query);
        foreach ($params as $k => $v) {
            $logStmt->bindValue(':' . $k, $v);
        }
        $logStmt->bindValue(':lim', (int)$adminPerPage, PDO::PARAM_INT);
        $logStmt->bindValue(':off', (int)$offset, PDO::PARAM_INT);
        $logStmt->execute();
        $logs = $logStmt->fetchAll();

        $this->view('admin.activity-log', [
            'pageTitle'    => 'Activity Log', 
            'logs'         => $logs, 
            'total'        => $total, 
            'page'         => $page, 
            'totalPages'   => max(1, (int) ceil($total / $adminPerPage)),
            'filter'       => $filter,
            'search'       => $search,
            'secCount'     => $secCount,
            'adminCount'   => $adminCount,
            'billingCount' => $billingCount,
        ], 'dashboard');
    }

    /**
     * Propagate white-label site_name changes across untouched dependent branding copy settings.
     */
    private function syncWhiteLabelSettingsOnRename(PDO $db): void {
        if (!isset($_POST['site_name'])) {
            return;
        }
        $prevBrand = trim((string)getSetting('site_name', ''));
        $nextBrand = trim((string)$_POST['site_name']);
        if ($prevBrand === '' || $nextBrand === '' || strcasecmp($prevBrand, $nextBrand) === 0) {
            return;
        }
        $brandCopyKeys = [
            'seo_meta_title', 'seo_meta_description', 'hero_subtitle', 'homepage_hero_subtitle',
            'footer_cta_subtitle', 'cta_box_subtitle', 'footer_about_text', 'chatbot_name',
            'chatbot_greeting', 'calendar_organizer_name', 'hub_subtitle', 'robots_txt_content',
            'pwa_app_name', 'pwa_short_name', 'pwa_description',
        ];
        $brandPattern = '/\b' . preg_quote($prevBrand, '/') . '\b/i';
        $dbBrandUpd = $db->prepare("UPDATE site_settings SET setting_value = ? WHERE setting_key = ?");
        foreach ($brandCopyKeys as $bKey) {
            $existingVal = (string)getSetting($bKey, '');
            if (isset($_POST[$bKey])) {
                $postedVal = (string)$_POST[$bKey];
                if ($postedVal !== '' && trim($postedVal) === trim($existingVal) && preg_match($brandPattern, $postedVal)) {
                    $_POST[$bKey] = (string)preg_replace($brandPattern, $nextBrand, $postedVal);
                }
            } elseif ($existingVal !== '' && preg_match($brandPattern, $existingVal)) {
                $migrated = (string)preg_replace($brandPattern, $nextBrand, $existingVal);
                $dbBrandUpd->execute([$migrated, $bKey]);
            }
        }
    }

    /**
     * Download JSON bundle of site settings (private/secret keys excluded unless explicitly encrypted & requested).
     */
    public function exportSettingsJson(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;

        $includeSecrets = !empty($_GET['include_secrets']) && (string)$_GET['include_secrets'] === '1';
        $db = getDB();
        $bundle = \App\Core\SettingsRegistry::exportJson($db, $includeSecrets, Session::userId());
        $brandSlug = function_exists('siteBrandSlug') ? siteBrandSlug() : 'portal';
        $filename = $brandSlug . '_settings_' . date('Ymd_His') . '.json';

        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        echo json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (PHP_SAPI !== 'cli') {
            exit;
        }
    }

    /**
     * Dry-run diff preview for settings JSON import (Customizer & Data Exchange).
     */
    public function previewSettingsImport(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->validateCsrf()) return;

        try {
            $rawJson = $this->readSettingsImportPayload();
            $mode = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'update')));
            if (!in_array($mode, ['update', 'skip'], true)) {
                $mode = 'update';
            }
            $allowPrivate = !empty($_POST['allow_private']) && (string)$_POST['allow_private'] === '1';
            $preview = \App\Core\SettingsRegistry::previewImport(getDB(), $rawJson, $mode, $allowPrivate);
            $this->json(['success' => true, 'preview' => $preview]);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Apply validated settings JSON import and record audit trail.
     */
    public function importSettingsJson(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('settings')) return;
        if (!$this->validateCsrf()) return;

        try {
            $rawJson = $this->readSettingsImportPayload();
            $mode = strtolower(trim((string)($_POST['duplicate_rule'] ?? 'update')));
            if (!in_array($mode, ['update', 'skip'], true)) {
                $mode = 'update';
            }
            $allowPrivate = !empty($_POST['allow_private']) && (string)$_POST['allow_private'] === '1';
            $res = \App\Core\SettingsRegistry::importJson(getDB(), $rawJson, $mode, $allowPrivate, Session::userId());
            $this->json($res);
        } catch (\Throwable $e) {
            $this->json(['success' => false, 'error' => $e->getMessage()], 422);
        }
    }

    /**
     * Read uploaded JSON file or raw JSON textarea string safely (max 2MB).
     */
    private function readSettingsImportPayload(): string {
        if (!empty($_FILES['settings_file']['tmp_name']) && (int)($_FILES['settings_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            if ((int)($_FILES['settings_file']['size'] ?? 0) > 2 * 1024 * 1024) {
                throw new \InvalidArgumentException('Settings JSON file exceeds 2 MB limit.');
            }
            $origName = (string)($_FILES['settings_file']['name'] ?? '');
            if (strtolower(pathinfo($origName, PATHINFO_EXTENSION)) !== 'json') {
                throw new \InvalidArgumentException('Only .json files are allowed for settings import.');
            }
            $content = file_get_contents((string)$_FILES['settings_file']['tmp_name']);
            if ($content === false || trim($content) === '') {
                throw new \InvalidArgumentException('Uploaded settings JSON file is empty.');
            }
            return $content;
        }
        $rawText = trim((string)($_POST['settings_json'] ?? ''));
        if ($rawText === '') {
            throw new \InvalidArgumentException('Please upload a settings .json file or paste JSON content.');
        }
        if (strlen($rawText) > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('Settings JSON payload exceeds 2 MB limit.');
        }
        return $rawText;
    }

}
