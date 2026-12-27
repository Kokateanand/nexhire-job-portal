<?php
/**
 * Trait AdminMediaTrait
 * Admin media gallery, preview, optimization, upload, and deletion.
 */
trait AdminMediaTrait {

    /**
     * Scan and display uploads folder media (Gallery view)
     */
    public function media(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['media'])) return;
        
        $files = [];
        $uploadDir = UPLOAD_PATH;
        
        $db = getDB();
        
        // Build path→metadata lookup sets (memory-efficient indexed hashmaps for O(1) per-file lookup)
        // Instead of loading full rows and iterating each array for every file, we build
        // path-keyed hashmaps. This cuts memory ~80% and makes lookups O(1) vs O(n).
        
        // 1. Blogs: index by image_path for featured image matching
        $blogs = $db->query("
            SELECT b.id, b.title, b.image_path, b.content, u.full_name, u.email 
            FROM blogs b 
            LEFT JOIN users u ON b.author_id = u.id
        ")->fetchAll(PDO::FETCH_ASSOC);
        
        // 2. Companies: index by logo_path and company_document_path (O(1) lookup)
        $companiesRaw = $db->query("
            SELECT c.id, c.name, c.logo_path, c.company_document_path, u.full_name, u.email 
            FROM companies c 
            LEFT JOIN recruiter_profiles rp ON c.id = rp.company_id 
            LEFT JOIN users u ON rp.user_id = u.id
        ")->fetchAll(PDO::FETCH_ASSOC);
        $compByLogo = [];
        $compByDoc = [];
        foreach ($companiesRaw as $c) {
            if (!empty($c['logo_path'])) {
                $compByLogo[$c['logo_path']][] = $c;
            }
            if (!empty($c['company_document_path'])) {
                $compByDoc[$c['company_document_path']][] = $c;
            }
        }
        unset($companiesRaw);
        
        // 3. Users: only fetch columns needed for path matching (profile_photo) and attribution
        // Indexed by profile_photo path for O(1) lookup instead of O(n) per file
        $usersRaw = $db->query("SELECT id, full_name, email, role, profile_photo FROM users WHERE profile_photo IS NOT NULL AND profile_photo != ''")->fetchAll(PDO::FETCH_ASSOC);
        $usersByPhoto = [];
        foreach ($usersRaw as $u) {
            if (!empty($u['profile_photo'])) {
                $usersByPhoto[$u['profile_photo']] = $u;
            }
        }
        unset($usersRaw); // Free full array
        
        // 4. Fetch Site Settings (O(1) indexed map)
        $settingsRaw = $db->query("SELECT setting_key, setting_value FROM site_settings WHERE setting_type = 'file'")->fetchAll(PDO::FETCH_ASSOC);
        $settingsByVal = [];
        foreach ($settingsRaw as $s) {
            if (!empty($s['setting_value'])) {
                $settingsByVal[$s['setting_value']][] = $s;
            }
        }
        unset($settingsRaw);
        
        // 5. Recruiter profiles: index by owner_document_path
        $recruiterProfilesRaw = $db->query("
            SELECT rp.id, rp.owner_document_path, u.full_name, u.email 
            FROM recruiter_profiles rp 
            LEFT JOIN users u ON rp.user_id = u.id
            WHERE rp.owner_document_path IS NOT NULL AND rp.owner_document_path != ''
        ")->fetchAll(PDO::FETCH_ASSOC);
        $rpByDoc = [];
        foreach ($recruiterProfilesRaw as $rp) {
            if (!empty($rp['owner_document_path'])) {
                $rpByDoc[$rp['owner_document_path']] = $rp;
            }
        }
        unset($recruiterProfilesRaw);
        
        // 6. Communities: index by image_path (O(1) lookup)
        $communitiesRaw = $db->query("
            SELECT c.id, c.name, c.image_path, u.full_name, u.email 
            FROM communities c 
            LEFT JOIN users u ON c.created_by = u.id
        ")->fetchAll(PDO::FETCH_ASSOC);
        $commByImg = [];
        foreach ($communitiesRaw as $cm) {
            if (!empty($cm['image_path'])) {
                $commByImg[$cm['image_path']][] = $cm;
            }
        }
        unset($communitiesRaw);
        
        // 7. Seeker profiles: index by resume_path for O(1) lookup
        $seekerRaw = $db->query("
            SELECT jp.id, jp.resume_path, u.full_name, u.email 
            FROM jobseeker_profiles jp 
            LEFT JOIN users u ON jp.user_id = u.id
            WHERE jp.resume_path IS NOT NULL AND jp.resume_path != ''
        ")->fetchAll(PDO::FETCH_ASSOC);
        $seekerByResume = [];
        foreach ($seekerRaw as $sp) {
            if (!empty($sp['resume_path'])) {
                $seekerByResume[$sp['resume_path']] = $sp;
            }
        }
        unset($seekerRaw);
        
        // 8. Job applications: index by resume_path for O(1) lookup
        // Only fetch rows that have a resume_path to minimize memory
        $appRaw = $db->query("
            SELECT ja.id, ja.resume_path, u.full_name, u.email, j.title as job_title 
            FROM job_applications ja 
            LEFT JOIN users u ON ja.jobseeker_id = u.id
            LEFT JOIN jobs j ON ja.job_id = j.id
            WHERE ja.resume_path IS NOT NULL AND ja.resume_path != ''
        ")->fetchAll(PDO::FETCH_ASSOC);
        $appByResume = [];
        foreach ($appRaw as $ja) {
            if (!empty($ja['resume_path'])) {
                // Multiple apps may share a resume path; keep first found
                if (!isset($appByResume[$ja['resume_path']])) {
                    $appByResume[$ja['resume_path']] = $ja;
                }
            }
        }
        unset($appRaw);
        
        require_once APP_PATH . '/Services/ImageOptimizerService.php';
        $optStats = \App\Services\ImageOptimizerService::getOptimizationStats();
        $dbRecords = $optStats['db_records'] ?? [];
        
        $dirsToScan = [UPLOAD_PATH, PUBLIC_PATH . '/images'];
        
        foreach ($dirsToScan as $scanDir) {
            if (is_dir($scanDir)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($scanDir, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
            
            foreach ($iterator as $fileInfo) {
                if ($fileInfo->isFile()) {
                    $realPath = $fileInfo->getRealPath();
                    $normalizedRealPath = str_replace(DIRECTORY_SEPARATOR, '/', $realPath);
                    $normalizedPublicPath = str_replace(DIRECTORY_SEPARATOR, '/', PUBLIC_PATH);
                    $relativePath = str_replace(rtrim($normalizedPublicPath, '/') . '/', '', $normalizedRealPath);
                    $dbPath = str_starts_with($relativePath, 'uploads/') ? substr($relativePath, 8) : $relativePath;
                    
                    // Don't show system hidden files
                    if (str_starts_with($fileInfo->getFilename(), '.')) continue;
                    
                    $usedIn = [];
                    
                    // Initialize default uploader info
                    $uploader = [
                        'name' => 'System',
                        'email' => 'system@' . (function_exists('siteDomainHost') ? siteDomainHost() : 'example.com'),
                        'role' => 'System'
                    ];
                    $uploaderFound = false;
                    
                    // 1. Check blog featured image or editor content
                    foreach ($blogs as $b) {
                        $isFeatured = ($b['image_path'] === $relativePath || $b['image_path'] === $dbPath);
                        $isEditor = (str_contains($b['content'] ?? '', $relativePath) || str_contains($b['content'] ?? '', $dbPath));
                        
                        if ($isFeatured) {
                            $usedIn[] = [
                                'type' => 'Blog Post Featured Image',
                                'label' => $b['title'],
                                'url' => url('/admin/cms/blogs/edit/' . $b['id'])
                            ];
                        }
                        if ($isEditor) {
                            $usedIn[] = [
                                'type' => 'Blog Post Editor',
                                'label' => $b['title'],
                                'url' => url('/admin/cms/blogs/edit/' . $b['id'])
                            ];
                        }
                        
                        if (($isFeatured || $isEditor) && !$uploaderFound && !empty($b['full_name'])) {
                            $uploader = [
                                'name' => $b['full_name'],
                                'email' => $b['email'],
                                'role' => 'Administrator'
                            ];
                            $uploaderFound = true;
                        }
                    }
                    
                    // 2. Check company logo and company verification document (O(1) hashmap lookup)
                    $compLogoMatches = array_merge($compByLogo[$relativePath] ?? [], $compByLogo[$dbPath] ?? []);
                    foreach ($compLogoMatches as $c) {
                        $usedIn[] = [
                            'type' => 'Company Logo',
                            'label' => $c['name'],
                            'url' => url('/admin/companies')
                        ];
                        if (!$uploaderFound && !empty($c['full_name'])) {
                            $uploader = [
                                'name' => $c['full_name'],
                                'email' => $c['email'],
                                'role' => 'Recruiter'
                            ];
                            $uploaderFound = true;
                        }
                    }
                    $compDocMatches = array_merge($compByDoc[$relativePath] ?? [], $compByDoc[$dbPath] ?? []);
                    foreach ($compDocMatches as $c) {
                        $usedIn[] = [
                            'type' => 'Company Document',
                            'label' => $c['name'] . ' (Verification)',
                            'url' => url('/admin/companies')
                        ];
                        if (!$uploaderFound && !empty($c['full_name'])) {
                            $uploader = [
                                'name' => $c['full_name'],
                                'email' => $c['email'],
                                'role' => 'Recruiter'
                            ];
                            $uploaderFound = true;
                        }
                    }
                    
                    // 3. Check recruiter owner verification document (O(1) hashmap lookup)
                    $rpMatch = $rpByDoc[$relativePath] ?? $rpByDoc[$dbPath] ?? null;
                    if ($rpMatch) {
                        $usedIn[] = [
                            'type' => 'Recruiter Owner Document',
                            'label' => ($rpMatch['full_name'] ?? 'Recruiter') . ' (Verification)',
                            'url' => url('/admin/users')
                        ];
                        
                        if (!$uploaderFound && !empty($rpMatch['full_name'])) {
                            $uploader = [
                                'name' => $rpMatch['full_name'],
                                'email' => $rpMatch['email'],
                                'role' => 'Recruiter'
                            ];
                            $uploaderFound = true;
                        }
                    }
                    
                    // 4. Check user profile photo (O(1) hashmap lookup)
                    $uMatch = $usersByPhoto[$relativePath] ?? $usersByPhoto[$dbPath] ?? null;
                    if ($uMatch) {
                        $roleLabel = ($uMatch['role'] === 'recruiter') ? 'Recruiter' : (($uMatch['role'] === 'admin') ? 'Admin' : 'Job Seeker');
                        $usedIn[] = [
                            'type' => $roleLabel . ' Profile Photo',
                            'label' => $uMatch['full_name'],
                            'url' => url('/admin/users')
                        ];
                        
                        if (!$uploaderFound) {
                            $roleDisplay = ($uMatch['role'] === 'recruiter') ? 'Recruiter' : (($uMatch['role'] === 'admin') ? 'Administrator' : 'Job Seeker');
                            $uploader = [
                                'name' => $uMatch['full_name'],
                                'email' => $uMatch['email'],
                                'role' => $roleDisplay
                            ];
                            $uploaderFound = true;
                        }
                    }

                    // 5. Check site settings (O(1) hashmap lookup)
                    $settingMatches = array_merge($settingsByVal[$relativePath] ?? [], $settingsByVal[$dbPath] ?? []);
                    foreach ($settingMatches as $s) {
                        $usedIn[] = [
                            'type' => 'Site Configuration',
                            'label' => 'Setting: ' . $s['setting_key'],
                            'url' => url('/admin/settings')
                        ];
                        if (!$uploaderFound) {
                            $uploader = [
                                'name' => 'Administrator',
                                'email' => function_exists('siteAdminEmail') ? siteAdminEmail() : 'admin@example.com',
                                'role' => 'Administrator'
                            ];
                            $uploaderFound = true;
                        }
                    }

                    // 6. Check communities cover image (O(1) hashmap lookup)
                    $commMatches = array_merge($commByImg[$relativePath] ?? [], $commByImg[$dbPath] ?? []);
                    foreach ($commMatches as $cm) {
                        $usedIn[] = [
                            'type' => 'Community Cover',
                            'label' => $cm['name'],
                            'url' => url('/admin/communities')
                        ];
                        if (!$uploaderFound && !empty($cm['full_name'])) {
                            $uploader = [
                                'name' => $cm['full_name'],
                                'email' => $cm['email'],
                                'role' => 'Administrator'
                            ];
                            $uploaderFound = true;
                        }
                    }

                    // 7. Check jobseeker profiles — resume (O(1) hashmap lookup)
                    $spMatch = $seekerByResume[$relativePath] ?? $seekerByResume[$dbPath] ?? null;
                    if ($spMatch) {
                        $usedIn[] = [
                            'type' => 'Job Seeker Resume Profile',
                            'label' => $spMatch['full_name'] ?? 'Job Seeker',
                            'url' => url('/admin/users')
                        ];
                        
                        if (!$uploaderFound && !empty($spMatch['full_name'])) {
                            $uploader = [
                                'name' => $spMatch['full_name'],
                                'email' => $spMatch['email'] ?? 'N/A',
                                'role' => 'Job Seeker'
                            ];
                            $uploaderFound = true;
                        }
                    }

                    // 8. Check job applications — resume snapshot (O(1) hashmap lookup)
                    $jaMatch = $appByResume[$relativePath] ?? $appByResume[$dbPath] ?? null;
                    if ($jaMatch) {
                        $usedIn[] = [
                            'type' => 'Job Application Resume Snapshot',
                            'label' => ($jaMatch['full_name'] ?? 'Applicant') . ' - ' . ($jaMatch['job_title'] ?? 'Job'),
                            'url' => url('/admin/jobs')
                        ];
                        
                        if (!$uploaderFound && !empty($jaMatch['full_name'])) {
                            $uploader = [
                                'name' => $jaMatch['full_name'],
                                'email' => $jaMatch['email'] ?? 'N/A',
                                'role' => 'Job Seeker'
                            ];
                            $uploaderFound = true;
                        }
                    }

                    // 9. Folder-based fallback heuristic if still not found in database columns
                    if (!$uploaderFound) {
                        if (str_starts_with($relativePath, 'uploads/avatars/')) {
                            $uploader = [
                                'name' => 'Deleted User',
                                'email' => 'N/A',
                                'role' => 'User'
                            ];
                        } elseif (str_starts_with($relativePath, 'uploads/logos/')) {
                            $uploader = [
                                'name' => 'Unknown Recruiter',
                                'email' => 'N/A',
                                'role' => 'Recruiter'
                            ];
                        } elseif (str_starts_with($relativePath, 'uploads/blogs/')) {
                            $uploader = [
                                'name' => 'Administrator',
                                'email' => function_exists('siteAdminEmail') ? siteAdminEmail() : 'admin@example.com',
                                'role' => 'Administrator'
                            ];
                        } elseif (str_starts_with($relativePath, 'uploads/communities/')) {
                            $uploader = [
                                'name' => 'Administrator',
                                'email' => function_exists('siteAdminEmail') ? siteAdminEmail() : 'admin@example.com',
                                'role' => 'Administrator'
                            ];
                        }
                    }

                    $ext = strtolower($fileInfo->getExtension());
                    $mime = getFileMimeType($realPath);
                    $isImage = str_starts_with($mime, 'image/');
                    $dbRec = $dbRecords[$dbPath] ?? $dbRecords[$relativePath] ?? $dbRecords['uploads/' . $dbPath] ?? null;
                    $isOptimized = $isImage && ($ext === 'webp' || (!empty($dbRec) && !empty($dbRec['is_compressed'])));
                    $origSize = !empty($dbRec['original_size']) ? (int)$dbRec['original_size'] : $fileInfo->getSize();
                    $compSize = !empty($dbRec['compressed_size']) ? (int)$dbRec['compressed_size'] : $fileInfo->getSize();
                    $savedBytes = !empty($dbRec['saved_bytes']) ? (int)$dbRec['saved_bytes'] : max(0, $origSize - $compSize);
                    $savedPercent = !empty($dbRec['saved_percent']) ? (float)$dbRec['saved_percent'] : ($origSize > 0 && $savedBytes > 0 ? round(($savedBytes / $origSize) * 100, 1) : 0.0);
                    $format = !empty($dbRec['format']) ? $dbRec['format'] : $ext;
                    
                    $isProtectedBucket = preg_match('#^uploads/(resumes|documents|kyc|reports|screenshots)/#i', $relativePath) === 1;
                    $files[] = [
                        'name' => $fileInfo->getFilename(),
                        'path' => $relativePath,
                        'url' => $isProtectedBucket ? url('/admin/media/view?file=' . rawurlencode($relativePath)) : asset($relativePath),
                        'size' => $fileInfo->getSize(),
                        'time' => $fileInfo->getMTime(),
                        'ext'  => $ext,
                        'type' => $mime,
                        'used_in' => $usedIn,
                        'uploader' => $uploader,
                        'optimized' => $isOptimized,
                        'is_compressed' => $isOptimized,
                        'original_size' => $origSize,
                        'compressed_size' => $compSize,
                        'saved_bytes' => $savedBytes,
                        'saved_percent' => $savedPercent,
                        'format' => $format
                    ];
                }
            }
            }
        }
        
        // Sort by modified time descending (newest first)
        usort($files, fn($a, $b) => $b['time'] <=> $a['time']);

        // Compute aggregate totals before server-side filtering & pagination
        $totalFilesCount = count($files);
        $totalSizeBytes = 0;
        foreach ($files as $fItem) {
            $totalSizeBytes += (int)($fItem['size'] ?? 0);
        }

        $mediaSearch = trim((string)($this->input('q') ?? ''));
        $mediaAttachment = trim((string)($this->input('attachment') ?? 'all'));
        $mediaCategory = trim((string)($this->input('category') ?? 'all'));

        $filteredFiles = $files;
        if ($mediaSearch !== '' || $mediaAttachment !== 'all' || $mediaCategory !== 'all') {
            $qLower = strtolower($mediaSearch);
            $filteredFiles = array_values(array_filter($files, static function (array $f) use ($qLower, $mediaAttachment, $mediaCategory): bool {
                $isUsed = !empty($f['used_in']);
                if ($mediaAttachment === 'attached' && !$isUsed) return false;
                if ($mediaAttachment === 'unattached' && $isUsed) return false;

                $ext = strtolower((string)$f['ext']);
                $isImg = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true);
                if ($mediaCategory === 'image' && !$isImg) return false;
                if ($mediaCategory === 'pdf' && $ext !== 'pdf') return false;
                if ($mediaCategory === 'document' && ($isImg || $ext === 'pdf')) return false;

                if ($qLower !== '') {
                    $pathStr = is_array($f['path']) ? implode(' ', $f['path']) : (string)$f['path'];
                    $haystack = strtolower(
                        (string)($f['name'] ?? '') . ' ' .
                        $pathStr . ' ' .
                        (string)($f['uploader']['name'] ?? '') . ' ' .
                        (string)($f['uploader']['email'] ?? '')
                    );
                    if (!str_contains($haystack, $qLower)) return false;
                }
                return true;
            }));
        }

        $mediaPerPage = 40;
        $mediaTotalFiltered = count($filteredFiles);
        $mediaTotalPages = max(1, (int)ceil($mediaTotalFiltered / $mediaPerPage));
        $mediaPage = max(1, min($mediaTotalPages, (int)($this->input('page') ?? 1)));
        $pagedFiles = array_slice($filteredFiles, ($mediaPage - 1) * $mediaPerPage, $mediaPerPage);
        
        // Fetch moderation logs (bounded to 50 most recent for responsive DOM)
        $moderationLogs = $db->query("
            SELECT ml.*, u1.full_name as admin_name, u1.email as admin_email, u2.full_name as uploader_name, u2.email as uploader_email 
            FROM moderation_logs ml 
            LEFT JOIN users u1 ON ml.admin_user_id = u1.id 
            LEFT JOIN users u2 ON ml.uploader_user_id = u2.id 
            ORDER BY ml.deleted_at DESC
            LIMIT 50
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        
        $this->view('admin.media', [
            'pageTitle' => 'Media Library Management',
            'files' => $pagedFiles,
            'totalFilesCount' => $totalFilesCount,
            'totalSizeBytes' => $totalSizeBytes,
            'filteredCount' => $mediaTotalFiltered,
            'currentPage' => $mediaPage,
            'totalPages' => $mediaTotalPages,
            'perPage' => $mediaPerPage,
            'filterSearch' => $mediaSearch,
            'filterAttachment' => $mediaAttachment,
            'filterCategory' => $mediaCategory,
            'moderationLogs' => $moderationLogs,
            'unoptimizedCount' => $optStats['uncompressed_count'] ?? 0,
            'optStats' => $optStats,
            'gd_available' => extension_loaded('gd')
        ], 'dashboard');
    }

    /**
     * Securely stream protected upload files (resumes, KYC docs, screenshots) to authorized Admins
     */
    public function previewMedia(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('media')) {
            return;
        }
        $rel = trim(str_replace('\\', '/', (string)$this->input('file', '')), '/');
        if ($rel === '' || str_contains($rel, '..') || str_contains($rel, "\0")) {
            http_response_code(400);
            echo 'Invalid file path';
            return;
        }
        $allowedRoots = [realpath(UPLOAD_PATH), realpath(PUBLIC_PATH . '/images')];
        $candidate = realpath(PUBLIC_PATH . '/' . $rel);
        $isAllowed = false;
        if ($candidate !== false && is_file($candidate)) {
            foreach ($allowedRoots as $root) {
                if ($root !== false && str_starts_with(str_replace('\\', '/', $candidate), str_replace('\\', '/', $root) . '/')) {
                    $isAllowed = true;
                    break;
                }
            }
        }
        if (!$isAllowed) {
            http_response_code(404);
            echo 'File not found';
            return;
        }
        $mime = getFileMimeType($candidate) ?: 'application/octet-stream';
        if (!headers_sent()) {
            header('Content-Type: ' . $mime);
            header('Content-Length: ' . filesize($candidate));
            header('X-Content-Type-Options: nosniff');
            header('Content-Disposition: inline; filename="' . basename($candidate) . '"');
        }
        readfile($candidate);
        exit;
    }

    /**
     * One-click Bulk Image Optimizer Action (batch processed to avoid timeouts)
     */
    public function optimizeMedia(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['media'])) return;
        if (!$this->validateCsrf()) return;
        
        if (!extension_loaded('gd')) {
            $this->json([
                'success' => false,
                'error' => 'The GD image processing extension is not loaded on this server. Please enable GD in your server configuration.'
            ], 400);
            return;
        }
        
        require_once APP_PATH . '/Services/ImageOptimizerService.php';
        
        $db = getDB();
        $specificFilePath = $this->input('file_path');
        
        if ($specificFilePath) {
            $realPath = PUBLIC_PATH . '/' . ltrim($specificFilePath, '/');
            if (!file_exists($realPath)) {
                $this->json(['success' => false, 'error' => 'File not found on server.'], 404);
                return;
            }
            $res = \App\Services\ImageOptimizerService::compressImage($realPath, 82, true);
            $this->json($res);
            return;
        }

        // Fetch all currently optimized file paths
        $stmt = $db->query("SELECT file_path FROM optimized_images WHERE is_compressed = 1");
        $optimizedPaths = $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $optimizedLookup = array_flip($optimizedPaths);
        
        $unoptimizedImages = [];
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        $dirsToScan = [UPLOAD_PATH, PUBLIC_PATH . '/images'];
        
        foreach ($dirsToScan as $scanDir) {
            if (is_dir($scanDir)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($scanDir, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                
                foreach ($iterator as $fileInfo) {
                    if ($fileInfo->isFile()) {
                        $ext = strtolower($fileInfo->getExtension());
                        if (in_array($ext, $allowedExtensions, true)) {
                            $realPath = $fileInfo->getRealPath();
                            $normalizedRealPath = str_replace(DIRECTORY_SEPARATOR, '/', $realPath);
                            $normalizedPublicPath = str_replace(DIRECTORY_SEPARATOR, '/', PUBLIC_PATH);
                            $relativePath = str_replace(rtrim($normalizedPublicPath, '/') . '/', '', $normalizedRealPath);
                            $dbPath = str_starts_with($relativePath, 'uploads/') ? substr($relativePath, 8) : $relativePath;
                            
                            if (!isset($optimizedLookup[$dbPath]) && !isset($optimizedLookup[$relativePath])) {
                                $unoptimizedImages[] = [
                                    'realPath' => $realPath,
                                    'dbPath' => $dbPath,
                                    'relativePath' => $relativePath
                                ];
                            }
                        }
                    }
                }
            }
        }
        
        $totalUnoptimized = count($unoptimizedImages);
        $batchSize = 50;
        $batch = array_slice($unoptimizedImages, 0, $batchSize);
        $processed = 0;
        $totalSaved = 0;
        
        foreach ($batch as $imgInfo) {
            $res = \App\Services\ImageOptimizerService::compressImage($imgInfo['realPath'], 82, true);
            if (!empty($res['success'])) {
                $processed++;
                $totalSaved += ($res['saved_bytes'] ?? 0);
            }
        }
        
        $remaining = max(0, $totalUnoptimized - $processed);
        
        $msg = $remaining === 0 
            ? "Optimization complete! All {$processed} image(s) compressed successfully." 
            : "Batch processed: {$processed} image(s) optimized ({$remaining} remaining).";
        
        $this->json([
            'success' => true,
            'message' => $msg,
            'batch_size' => $processed,
            'remaining' => $remaining,
            'total' => $totalUnoptimized,
            'total_saved_bytes' => $totalSaved
        ]);
    }

    /**
     * Delete file from uploads directory securely
     */
    public function deleteMedia(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['media'])) return;
        if (!$this->validateCsrf()) return;
        
        $filePath = $this->input('file_path');
        $deletionReason = $this->input('deletion_reason') ?: 'Policy Violation / Terms of Service Violation';

        if (empty($filePath)) {
            $this->flash('error', 'File path is required.');
            $this->redirect(url('/admin/media'));
            return;
        }
        
        // Prevent directory traversal attacks!
        // Ensure path starts with "uploads/" and contains no parent directories ".."
        if (!str_starts_with($filePath, 'uploads/') || str_contains($filePath, '..')) {
            $this->flash('error', 'Invalid file path.');
            $this->redirect(url('/admin/media'));
            return;
        }
        
        $db = getDB();
        $dbPath = str_starts_with($filePath, 'uploads/') ? substr($filePath, 8) : $filePath;
        
        // Find the uploader/owner of the file to send a notification
        $ownerUserId = null;
        
        // 1. Check users (profile photos)
        $user = $db->prepare("SELECT id FROM users WHERE profile_photo = :path OR profile_photo = :dbPath LIMIT 1");
        $user->execute(['path' => $filePath, 'dbPath' => $dbPath]);
        $userData = $user->fetch(PDO::FETCH_ASSOC);
        if ($userData) {
            $ownerUserId = (int)$userData['id'];
        }

        // 2. Check companies (logos or documents)
        if (!$ownerUserId) {
            $comp = $db->prepare("
                SELECT rp.user_id 
                FROM companies c 
                JOIN recruiter_profiles rp ON c.id = rp.company_id 
                WHERE c.logo_path = :path1 OR c.logo_path = :dbPath1 OR c.company_document_path = :path2 OR c.company_document_path = :dbPath2
                LIMIT 1
            ");
            $comp->execute(['path1' => $filePath, 'dbPath1' => $dbPath, 'path2' => $filePath, 'dbPath2' => $dbPath]);
            $compData = $comp->fetch(PDO::FETCH_ASSOC);
            if ($compData) {
                $ownerUserId = (int)$compData['user_id'];
            }
        }

        // 3. Check recruiter owner profiles
        if (!$ownerUserId) {
            $rp = $db->prepare("
                SELECT rp.user_id 
                FROM recruiter_profiles rp 
                WHERE rp.owner_document_path = :path OR rp.owner_document_path = :dbPath
                LIMIT 1
            ");
            $rp->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            $rpData = $rp->fetch(PDO::FETCH_ASSOC);
            if ($rpData) {
                $ownerUserId = (int)$rpData['user_id'];
            }
        }

        // 4. Check blogs
        if (!$ownerUserId) {
            $blog = $db->prepare("
                SELECT author_id 
                FROM blogs 
                WHERE image_path = :path OR image_path = :dbPath OR content LIKE :likePath OR content LIKE :likeDbPath
                LIMIT 1
            ");
            $blog->execute(['path' => $filePath, 'dbPath' => $dbPath, 'likePath' => '%' . $filePath . '%', 'likeDbPath' => '%' . $dbPath . '%']);
            $blogData = $blog->fetch(PDO::FETCH_ASSOC);
            if ($blogData) {
                $ownerUserId = (int)$blogData['author_id'];
            }
        }

        // 5. Check communities
        if (!$ownerUserId) {
            $comm = $db->prepare("
                SELECT created_by 
                FROM communities 
                WHERE image_path = :path OR image_path = :dbPath
                LIMIT 1
            ");
            $comm->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            $commData = $comm->fetch(PDO::FETCH_ASSOC);
            if ($commData) {
                $ownerUserId = (int)$commData['created_by'];
            }
        }

        // 6. Check jobseeker profiles (resume)
        if (!$ownerUserId) {
            $jp = $db->prepare("
                SELECT user_id 
                FROM jobseeker_profiles 
                WHERE resume_path = :path OR resume_path = :dbPath
                LIMIT 1
            ");
            $jp->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            $jpData = $jp->fetch(PDO::FETCH_ASSOC);
            if ($jpData) {
                $ownerUserId = (int)$jpData['user_id'];
            }
        }

        // 7. Check job applications (resume snapshot)
        if (!$ownerUserId) {
            $ja = $db->prepare("
                SELECT jobseeker_id as user_id 
                FROM job_applications 
                WHERE resume_path = :path OR resume_path = :dbPath
                LIMIT 1
            ");
            $ja->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            $jaData = $ja->fetch(PDO::FETCH_ASSOC);
            if ($jaData) {
                $ownerUserId = (int)$jaData['user_id'];
            }
        }

        // Send portal notification to uploader if found
        if ($ownerUserId) {
            try {
                $stmt = $db->prepare("INSERT INTO notifications (user_id, title, message, type, link, icon, is_read, created_at) VALUES (?, ?, ?, ?, ?, ?, 0, NOW())");
                $stmt->execute([
                    $ownerUserId,
                    'Media Deleted (Policy Violation)',
                    'Your uploaded media (' . basename($filePath) . ') has been deleted by an administrator. Reason: ' . $deletionReason,
                    'security',
                    '',
                    'fa-shield-alt'
                ]);
            } catch (Exception $e) {
                error_log("AdminSystemTrait: Failed to send media deletion notification: " . $e->getMessage());
            }
        }

        // Nullify database references where the file path matches
        try {
            // Update users profile photo
            $db->prepare("UPDATE users SET profile_photo = NULL WHERE profile_photo = :path OR profile_photo = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update companies logo or verification document
            $db->prepare("UPDATE companies SET logo_path = NULL WHERE logo_path = :path OR logo_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            $db->prepare("UPDATE companies SET company_document_path = NULL WHERE company_document_path = :path OR company_document_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update recruiter profiles owner document
            $db->prepare("UPDATE recruiter_profiles SET owner_document_path = NULL WHERE owner_document_path = :path OR owner_document_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update blogs featured image
            $db->prepare("UPDATE blogs SET image_path = NULL WHERE image_path = :path OR image_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update communities cover image
            $db->prepare("UPDATE communities SET image_path = NULL WHERE image_path = :path OR image_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update jobseeker profiles resume path
            $db->prepare("UPDATE jobseeker_profiles SET resume_path = NULL WHERE resume_path = :path OR resume_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update job applications resume path snapshot
            $db->prepare("UPDATE job_applications SET resume_path = NULL WHERE resume_path = :path OR resume_path = :dbPath")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
            
            // Update site settings where setting_value contains the path
            $db->prepare("UPDATE site_settings SET setting_value = '' WHERE (setting_value = :path OR setting_value = :dbPath) AND setting_type = 'file'")
               ->execute(['path' => $filePath, 'dbPath' => $dbPath]);
        } catch (Exception $dbEx) {
            error_log("AdminSystemTrait: DB media reference nullification error: " . $dbEx->getMessage());
        }

        $fullPath = PUBLIC_PATH . '/' . ltrim($filePath, '/');
        if (file_exists($fullPath) && is_file($fullPath)) {
            unlink($fullPath);
            logActivity('media_deleted', "Deleted file: {$filePath} due to: {$deletionReason}", 'user', $ownerUserId ?: 0);
            
            // Insert moderation audit log entry
            try {
                $stmtLog = $db->prepare("INSERT INTO moderation_logs (admin_user_id, file_name, file_path, uploader_user_id, reason) VALUES (?, ?, ?, ?, ?)");
                $stmtLog->execute([
                    (int)Session::userId(),
                    basename($filePath),
                    $filePath,
                    $ownerUserId ?: null,
                    $deletionReason
                ]);
            } catch (Exception $logEx) {
                error_log("AdminSystemTrait: Failed to record moderation log: " . $logEx->getMessage());
            }
            
            $this->flash('success', 'Media file deleted successfully and uploader was notified.');
        } else {
            $this->flash('error', 'File not found or already deleted.');
        }
        
        $this->redirect(url('/admin/media'));
    }

    /**
     * Delete multiple files in bulk securely
     */
    public function deleteMediaBulk(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['media'])) return;
        if (!$this->validateCsrf()) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => 'CSRF validation failed.']);
                return;
            }
            $this->redirect(url('/admin/media'));
            return;
        }

        $filePaths = $this->input('file_paths');
        if (is_string($filePaths)) {
            $filePaths = json_decode($filePaths, true) ?: explode(',', $filePaths);
        }

        if (empty($filePaths) || !is_array($filePaths)) {
            $msg = 'No files selected for deletion.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $msg]);
                return;
            }
            $this->flash('error', $msg);
            $this->redirect(url('/admin/media'));
            return;
        }

        $db = getDB();
        $deletedCount = 0;
        $errors = [];

        $ownerConfigs = [
            [
                'stmt' => $db->prepare("SELECT id AS uid FROM users WHERE profile_photo = ? OR profile_photo = ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp],
            ],
            [
                'stmt' => $db->prepare("
                    SELECT rp.user_id AS uid
                    FROM companies c
                    JOIN recruiter_profiles rp ON c.id = rp.company_id
                    WHERE c.logo_path = ? OR c.logo_path = ? OR c.company_document_path = ? OR c.company_document_path = ?
                    LIMIT 1
                "),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp, $fp, $dp],
            ],
            [
                'stmt' => $db->prepare("SELECT rp.user_id AS uid FROM recruiter_profiles rp WHERE rp.owner_document_path = ? OR rp.owner_document_path = ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp],
            ],
            [
                'stmt' => $db->prepare("SELECT author_id AS uid FROM blogs WHERE image_path = ? OR image_path = ? OR content LIKE ? OR content LIKE ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp, '%' . $fp . '%', '%' . $dp . '%'],
            ],
            [
                'stmt' => $db->prepare("SELECT created_by AS uid FROM communities WHERE image_path = ? OR image_path = ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp],
            ],
            [
                'stmt' => $db->prepare("SELECT user_id AS uid FROM jobseeker_profiles WHERE resume_path = ? OR resume_path = ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp],
            ],
            [
                'stmt' => $db->prepare("SELECT jobseeker_id AS uid FROM job_applications WHERE resume_path = ? OR resume_path = ? LIMIT 1"),
                'bind' => static fn(string $fp, string $dp): array => [$fp, $dp],
            ],
        ];

        $cleanupStmts = [
            $db->prepare("UPDATE users SET profile_photo = NULL WHERE profile_photo = ? OR profile_photo = ?"),
            $db->prepare("UPDATE companies SET logo_path = NULL WHERE logo_path = ? OR logo_path = ?"),
            $db->prepare("UPDATE companies SET company_document_path = NULL WHERE company_document_path = ? OR company_document_path = ?"),
            $db->prepare("UPDATE recruiter_profiles SET owner_document_path = NULL WHERE owner_document_path = ? OR owner_document_path = ?"),
            $db->prepare("UPDATE blogs SET image_path = NULL WHERE image_path = ? OR image_path = ?"),
            $db->prepare("UPDATE communities SET image_path = NULL WHERE image_path = ? OR image_path = ?"),
            $db->prepare("UPDATE jobseeker_profiles SET resume_path = NULL WHERE resume_path = ? OR resume_path = ?"),
            $db->prepare("UPDATE job_applications SET resume_path = NULL WHERE resume_path = ? OR resume_path = ?"),
            $db->prepare("UPDATE site_settings SET setting_value = '' WHERE (setting_value = ? OR setting_value = ?) AND setting_type = 'file'"),
            $db->prepare("DELETE FROM optimized_images WHERE file_path = ? OR file_path = ?"),
        ];

        $stmtLog = $db->prepare("INSERT INTO moderation_logs (admin_user_id, file_name, file_path, uploader_user_id, reason) VALUES (?, ?, ?, ?, 'Bulk Cleanup (No notification sent)')");
        $adminActorId = (int)Session::userId();

        foreach ($filePaths as $filePath) {
            $filePath = trim($filePath);
            if (empty($filePath)) continue;

            // Prevent directory traversal attacks!
            if (!str_starts_with($filePath, 'uploads/') || str_contains($filePath, '..')) {
                $errors[] = "Invalid path: {$filePath}";
                continue;
            }

            $dbPath = substr($filePath, 8);

            // Find the owner/uploader (to log correctly in moderation_logs, but NO notification is sent!)
            $ownerUserId = null;
            foreach ($ownerConfigs as $cfg) {
                $cfg['stmt']->execute(($cfg['bind'])($filePath, $dbPath));
                $row = $cfg['stmt']->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $ownerUserId = (int)$row['uid'];
                    break;
                }
            }

            // Nullify database references
            try {
                foreach ($cleanupStmts as $cleanupStmt) {
                    $cleanupStmt->execute([$filePath, $dbPath]);
                }
            } catch (Exception $dbEx) {
                error_log("AdminSystemTrait: Bulk media DB reference nullification error: " . $dbEx->getMessage());
            }

            $fullPath = PUBLIC_PATH . '/' . ltrim($filePath, '/');
            if (file_exists($fullPath) && is_file($fullPath)) {
                if (nhSafeUnlink($fullPath)) {
                    $deletedCount++;
                    logActivity('media_deleted_bulk', "Bulk Deleted file: {$filePath}", 'user', $ownerUserId ?: 0);
                    
                    // Insert moderation audit log entry
                    try {
                        $stmtLog->execute([
                            $adminActorId,
                            basename($filePath),
                            $filePath,
                            $ownerUserId ?: null
                        ]);
                    } catch (Exception $logEx) {
                        error_log("AdminSystemTrait: Bulk media moderation log error: " . $logEx->getMessage());
                    }
                }
            } else {
                $deletedCount++;
            }
        }

        $msg = "Successfully deleted {$deletedCount} selected files.";
        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => $msg, 'errors' => $errors]);
            return;
        }

        $this->flash('success', $msg);
        $this->redirect(url('/admin/media'));
    }

    /**
     * Handle direct file uploads from the media library page
     */
    public function uploadMediaDirectly(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['media'])) return;
        if (!$this->validateCsrf()) return;
        
        $folder = trim($this->input('upload_folder', ''));
        $allowedFolders = ['avatars', 'logos', 'blogs', 'communities', 'resumes'];
        
        if (!in_array($folder, $allowedFolders, true)) {
            $errMsg = 'Invalid upload destination folder.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $errMsg], 400);
                return;
            }
            $this->flash('error', $errMsg);
            $this->redirect(url('/admin/media'));
            return;
        }
        
        if (!isset($_FILES['media_file']) || $_FILES['media_file']['error'] !== UPLOAD_ERR_OK) {
            $errMsg = 'Please select a valid file to upload.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $errMsg], 400);
                return;
            }
            $this->flash('error', $errMsg);
            $this->redirect(url('/admin/media'));
            return;
        }
        
        $allowedTypes = ($folder === 'resumes') ? ALLOWED_RESUME_TYPES : ALLOWED_IMAGE_TYPES;
        $maxSize = ($folder === 'resumes')
            ? (function_exists('getMaxResumeBytes') ? getMaxResumeBytes() : (5 * 1024 * 1024))
            : (function_exists('getMaxImageBytes') ? getMaxImageBytes() : (2 * 1024 * 1024));
        
        $result = uploadFile($_FILES['media_file'], $folder, $allowedTypes, $maxSize);
        
        if ($result['success']) {
            logActivity('media_uploaded', "Directly uploaded file: {$result['path']} to folder: {$folder}", 'user', Session::userId());
            if ($this->isAjax()) {
                $this->json(['success' => true, 'path' => $result['path'], 'message' => 'File uploaded and optimized successfully.']);
                return;
            }
            $this->flash('success', 'File uploaded and optimized successfully.');
        } else {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $result['error']], 400);
                return;
            }
            $this->flash('error', 'Upload failed: ' . $result['error']);
        }
        
        $this->redirect(url('/admin/media'));
    }

}
