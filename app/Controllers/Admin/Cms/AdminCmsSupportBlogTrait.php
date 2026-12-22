<?php
/**
 * Trait AdminCmsSupportBlogTrait
 * Contact messages, chatbot feedback, and blog/category management.
 */
trait AdminCmsSupportBlogTrait {

    private function bindAndFetchPaginated(PDO $db, string $sql, array $params, int $limit, int $offset): array {
        $stmt = $db->prepare($sql);
        foreach ($params as $k => $v) {
            $stmt->bindValue(':' . $k, $v);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function contactMessages(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('contacts')) return;
        $page = max(1, (int) ($this->input('page') ?? 1));
        $db = getDB();
        $adminPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $offset = ($page - 1) * $adminPerPage;
        
        $type = $this->input('type', 'all');
        $whereSql = "";
        $params = [];
        if ($type && in_array($type, ['ticket', 'inquiry', 'suggestion'])) {
            $whereSql = " WHERE ticket_type = :type";
            $params['type'] = $type;
        }
        
        $messagesQuery = "SELECT id, name, email, phone, subject, message, status, admin_reply, replied_at, ip_address, created_at, ticket_type, priority, resolution_notes FROM contact_messages" . $whereSql . " ORDER BY created_at DESC LIMIT :lim OFFSET :off";
        $totalQuery = "SELECT COUNT(*) as c FROM contact_messages" . $whereSql;
        
        $messages = $this->bindAndFetchPaginated($db, $messagesQuery, $params, (int)$adminPerPage, (int)$offset);
        foreach ($messages as &$mRow) {
            if (!empty($mRow['phone']) && is_string($mRow['phone'])) {
                $mRow['phone'] = \App\Core\Crypto::decryptField($mRow['phone'], 'contact_messages.phone', false);
            }
        }
        unset($mRow);
        
        $stmtTotal = $db->prepare($totalQuery);
        $stmtTotal->execute($params);
        $total = $stmtTotal->fetch()['c'];
        
        $this->view('admin.contact-messages', ['pageTitle' => 'Contact Messages', 'messages' => $messages, 'total' => $total, 'page' => $page], 'dashboard');
    }

    public function replyContactMessage(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['contacts'])) return;
        if (!$this->validateCsrf()) return;
        
        $msgId = (int) $this->input('message_id');
        $reply = trim($this->input('admin_reply', ''));
        $status = $this->input('status', 'resolved');
        $resolutionNotes = trim($this->input('resolution_notes', ''));
        
        if (!in_array($status, ['new', 'open', 'in-progress', 'resolved', 'closed'])) {
            $status = 'resolved';
        }
        
        if (!$reply) {
            $this->flash('error', 'Reply message cannot be empty.');
            $this->redirect(url('/admin/contact-messages'));
            return;
        }
        
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM contact_messages WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $msgId]);
        $msg = \App\Core\Crypto::decryptRow($stmt->fetch() ?: null, ['phone' => 'contact_messages.phone'], false);
        
        if (!$msg) {
            $this->flash('error', 'Contact message not found.');
            $this->redirect(url('/admin/contact-messages'));
            return;
        }
        
        $db->prepare("UPDATE contact_messages SET status = :status, admin_reply = :reply, resolution_notes = :notes, replied_at = NOW() WHERE id = :id")
           ->execute([
               'status' => $status,
               'reply' => $reply,
               'notes' => $resolutionNotes ?: null,
               'id' => $msgId
           ]);
           
        $msgType = $msg['ticket_type'] ?? 'inquiry';
        $idPrefix = match($msgType) {
            'ticket' => 'TKT',
            'suggestion' => 'SUG',
            default => 'INQ'
        };
        $formattedId = sprintf('#%s-%04d', $idPrefix, $msg['id']);
        
        $helpdeskSite = function_exists('getSetting') ? (trim((string)getSetting('site_name', APP_NAME)) ?: APP_NAME) : APP_NAME;
        $subject = "Update on your {$helpdeskSite} request " . $formattedId . " - " . ucwords(str_replace('_', ' ', $status));
        
        // Priority HTML if it's a ticket
        $priorityHtml = '';
        if ($msgType === 'ticket') {
            $priorityVal = strtoupper($msg['priority'] ?? 'MEDIUM');
            $priorityColor = match($msg['priority'] ?? 'medium') {
                'high' => '#ef4444',
                'medium' => '#f59e0b',
                'low' => '#3b82f6',
                default => '#f59e0b'
            };
            $priorityHtml = "<strong>Priority:</strong> <span style='color:{$priorityColor}; font-weight:bold;'>{$priorityVal}</span><br>";
        }

        // Resolution Notes HTML if resolved/closed and notes exist
        $resolutionHtml = '';
        if (($status === 'resolved' || $status === 'closed') && !empty($resolutionNotes)) {
            $resolutionHtml = "
            <div style='margin-top:20px; padding:16px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:8px; border-left:4px solid #22c55e'>
                <h4 style='margin:0 0 8px 0; color:#15803d; font-size:14px;'>Resolution Notes:</h4>
                <p style='margin:0; font-size:13.5px; color:#1e293b; line-height:1.5; white-space:pre-wrap;'>" . htmlspecialchars($resolutionNotes) . "</p>
            </div>";
        }

        $statusBadgeColor = match($status) {
            'new' => '#f59e0b',
            'open' => '#0ea5e9',
            'in-progress' => '#6366f1',
            'resolved' => '#10b981',
            'closed' => '#64748b',
            default => '#64748b'
        };

        $statusLabel = ucwords(str_replace('-', ' ', $status));

        $emailBody = "
        <div style='font-family:\"Inter\", sans-serif, system-ui; max-width:600px; margin:0 auto; padding:30px; background:#f8fafc; border-radius:16px; border:1px solid #e2e8f0'>
            <div style='text-align:center; margin-bottom:24px'>
                <h2 style='color:#6366f1; margin:0; font-size:24px; font-weight:700;'>" . htmlspecialchars($helpdeskSite, ENT_QUOTES, 'UTF-8') . " Helpdesk</h2>
                <p style='color:#64748b; margin:4px 0 0 0; font-size:14px;'>Status Update: Ref {$formattedId}</p>
            </div>
            <div style='background:#ffffff; padding:28px; border-radius:12px; box-shadow:0 4px 6px -1px rgba(0,0,0,0.05), 0 2px 4px -2px rgba(0,0,0,0.05); border:1px solid #f1f5f9'>
                <p style='margin-top:0; font-size:15px; color:#1e293b;'>Hello " . htmlspecialchars($msg['name']) . ",</p>
                <p style='font-size:14px; color:#475569; line-height:1.6;'>We have processed your request. The status has been updated to:</p>
                
                <div style='margin:16px 0; display:inline-block;'>
                    <span style='background:{$statusBadgeColor}; color:#ffffff; padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:700; text-transform:uppercase; letter-spacing:0.5px;'>
                        {$statusLabel}
                    </span>
                </div>

                <div style='margin-bottom:20px; font-size:13px; color:#64748b; line-height:1.5;'>
                    <strong>Request ID:</strong> {$formattedId}<br>
                    <strong>Type:</strong> " . e(ucfirst($msgType)) . "<br>
                    {$priorityHtml}
                    <strong>Date Submitted:</strong> " . e(date('d M Y H:i', strtotime($msg['created_at']))) . "
                </div>

                <div style='background:#f8fafc; padding:18px; border-radius:8px; border-left:4px solid #6366f1; margin:20px 0;'>
                    <h4 style='margin:0 0 8px 0; color:#4f46e5; font-size:14px;'>Support Team Reply:</h4>
                    <p style='margin:0; font-size:14px; color:#1e293b; line-height:1.6; white-space:pre-wrap;'>" . htmlspecialchars($reply) . "</p>
                </div>

                {$resolutionHtml}

                <hr style='border:0; border-top:1px solid #e2e8f0; margin:24px 0'>
                
                <h4 style='margin:0 0 8px 0; color:#64748b; font-size:12px; text-transform:uppercase; letter-spacing:0.5px;'>Original Message Details:</h4>
                <p style='margin:0 0 4px 0; font-size:13px; color:#1e293b;'><strong>Subject:</strong> " . htmlspecialchars($msg['subject']) . "</p>
                <div style='background:#f8fafc; padding:12px; border-radius:6px; font-size:13px; color:#475569; line-height:1.5; white-space:pre-wrap;'>" . htmlspecialchars($msg['message']) . "</div>
            </div>
            <div style='text-align:center; margin-top:20px; font-size:12px; color:#52526B;'>
                This is an automated notification from " . htmlspecialchars($helpdeskSite, ENT_QUOTES, 'UTF-8') . " Support. Please do not reply directly to this email.
            </div>
        </div>";
        
        Mailer::queue($msg['email'], $msg['name'], $subject, $emailBody);

        // Send in-app real-time notification if sender is a registered user
        try {
            $uStmt = $db->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(?) AND status != 'deleted' LIMIT 1");
            $uStmt->execute([$msg['email']]);
            $targetUserId = (int) ($uStmt->fetchColumn() ?: 0);
            if ($targetUserId > 0 && class_exists('Notification')) {
                (new Notification())->send(
                    $targetUserId,
                    "Support Update {$formattedId} ({$statusLabel})",
                    mb_strimwidth($reply, 0, 140, '...'),
                    'support_reply',
                    url('/notifications'),
                    'fa-headset'
                );
            }
            if (class_exists('Cache')) {
                Cache::forget('admin_kpi_metrics');
            }
        } catch (\Throwable $e) {
            error_log('replyContactMessage in-app notify error: ' . $e->getMessage());
        }
        
        logActivity('contact_replied', "Replied to contact message #{$msgId} from {$msg['email']}", 'contact_messages', $msgId);

        if ($this->isAjax()) {
            $this->json([
                'success' => true,
                'id' => $msgId,
                'status' => $status,
                'status_label' => $statusLabel,
                'admin_reply' => $reply,
                'resolution_notes' => $resolutionNotes,
                'message' => 'Reply sent and user notified!'
            ]);
            return;
        }
        
        $this->flash('success', 'Reply sent and queued for email delivery!');
        $this->redirect(url('/admin/contact-messages'));
    }

    public function chatbotFeedback(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertModuleAccess('chatbot')) return;
        $page = max(1, (int) ($this->input('page') ?? 1));
        $ratingFilter = $this->input('rating', '');
        
        $db = getDB();
        $adminPerPage = function_exists('getAdminItemsPerPage') ? getAdminItemsPerPage() : ADMIN_ITEMS_PER_PAGE;
        $offset = ($page - 1) * $adminPerPage;
        
        // Stats counts
        $totalFeedback = $db->query("SELECT COUNT(*) as c FROM chatbot_feedback")->fetch()['c'];
        $totalLikes = $db->query("SELECT COUNT(*) as c FROM chatbot_feedback WHERE rating = 'like'")->fetch()['c'];
        $totalDislikes = $db->query("SELECT COUNT(*) as c FROM chatbot_feedback WHERE rating = 'dislike'")->fetch()['c'];
        
        // Base Query
        $sql = "SELECT cf.*, u.full_name, u.email FROM chatbot_feedback cf LEFT JOIN users u ON cf.user_id = u.id";
        $params = [];
        
        if (in_array($ratingFilter, ['like', 'dislike'])) {
            $sql .= " WHERE cf.rating = :rating";
            $params['rating'] = $ratingFilter;
            $countStmt = $db->prepare("SELECT COUNT(*) as c FROM chatbot_feedback WHERE rating = :rating");
            $countStmt->execute($params);
            $totalFiltered = $countStmt->fetch()['c'];
        } else {
            $totalFiltered = $totalFeedback;
        }
        
        $sql .= " ORDER BY cf.created_at DESC LIMIT :lim OFFSET :off";
        $feedback = $this->bindAndFetchPaginated($db, $sql, $params, (int)$adminPerPage, (int)$offset);
        
        $this->view('admin.chatbot-feedback', [
            'pageTitle' => 'AI Chatbot Feedback Logs',
            'feedback' => $feedback,
            'total' => $totalFiltered,
            'totalFeedback' => $totalFeedback,
            'totalLikes' => $totalLikes,
            'totalDislikes' => $totalDislikes,
            'ratingFilter' => $ratingFilter,
            'page' => $page,
            'totalPages' => max(1, (int) ceil($totalFiltered / $adminPerPage))
        ], 'dashboard');
    }

    public function deleteChatbotFeedback(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['chatbot'])) return;
        if (!$this->validateCsrf()) return;
        
        getDB()->prepare("DELETE FROM chatbot_feedback WHERE id = :id")->execute(['id' => (int)$id]);
        $this->flash('success', 'Feedback entry deleted.');
        $this->redirect(url('/admin/chatbot-feedback'));
    }

    /**
     * Admin CMS Manager
     */
    public function cmsRedirect(): void {
        $this->requireRole(ROLE_ADMIN);
        $this->redirect(url('/admin/cms/blogs'));
    }

    public function blogsList(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $db = getDB();

        $page = max(1, (int)($this->input('page') ?? 1));
        $perPage = max(10, min(100, (int)($this->input('per_page') ?? 25)));
        $offset = ($page - 1) * $perPage;

        $totalBlogs = (int) $db->query("SELECT COUNT(*) FROM blogs")->fetchColumn();
        $totalPages = max(1, (int) ceil($totalBlogs / $perPage));

        $stmt = $db->prepare("
            SELECT b.id, b.title, b.slug, b.image_path, b.status, b.category_id, b.created_at,
                   u.full_name as author_name, bc.name as category_name 
            FROM blogs b 
            JOIN users u ON b.author_id = u.id 
            LEFT JOIN blog_categories bc ON b.category_id = bc.id 
            ORDER BY b.created_at DESC
            LIMIT :limit OFFSET :offset
        ");
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $blogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $this->view('admin.cms.blogs_index', [
            'pageTitle'    => 'Manage Blogs / Posts',
            'blogs'        => $blogs,
            'currentPage'  => $page,
            'totalPages'   => $totalPages,
            'totalRecords' => $totalBlogs,
            'perPage'      => $perPage,
            'queryParams'  => ['per_page' => $perPage]
        ], 'dashboard');
    }

    public function createBlogView(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $categories = getDB()->query("SELECT id, name, slug FROM blog_categories ORDER BY name ASC")->fetchAll();
        $this->view('admin.cms.blogs_create', [
            'pageTitle' => 'Write a New Blog Post',
            'categories' => $categories
        ], 'dashboard');
    }

    /**
     * Extract and validate common blog post input fields.
     *
     * @return array{title: string, content: string, status: string, category_id: ?int, excerpt: string, tags: string, meta_title: string, meta_description: string}|null
     */
    private function extractValidatedBlogInput(): ?array {
        $title = trim(strip_tags((string)$this->input('title', '')));
        if ($title === '') {
            $this->flash('error', 'Blog title cannot be empty.');
            $this->back();
            return null;
        }

        $rawContent = (string)$this->input('content', '', true);
        $content = $this->sanitizeRichTextHtml($rawContent);

        $status = strtolower(trim((string)$this->input('status', 'draft')));
        if (!in_array($status, ['draft', 'published'], true)) {
            $status = 'draft';
        }

        return [
            'title'            => $title,
            'content'          => $content,
            'status'           => $status,
            'category_id'      => (int)$this->input('category_id') ?: null,
            'excerpt'          => trim(strip_tags((string)$this->input('excerpt', ''))),
            'tags'             => trim(strip_tags((string)$this->input('tags', ''))),
            'meta_title'       => trim(strip_tags((string)$this->input('meta_title', ''))),
            'meta_description' => trim(strip_tags((string)$this->input('meta_description', ''))),
        ];
    }

    private function generateUniqueBlogSlug(PDO $db, string $title, ?int $excludeId = null, ?string $existingSlug = null): string {
        $rawSlug = trim((string)$this->input('slug', ''));
        $baseSlug = slugify(!empty($rawSlug) ? $rawSlug : $title);
        if (empty($baseSlug)) {
            $baseSlug = $existingSlug ?: ('post-' . ($excludeId ?? uniqid()));
        }

        $slug = $baseSlug;
        $counter = 1;
        $checkSql = $excludeId !== null
            ? "SELECT id FROM blogs WHERE slug = :slug AND id != :id LIMIT 1"
            : "SELECT id FROM blogs WHERE slug = :slug LIMIT 1";
        $checkStmt = $db->prepare($checkSql);
        while (true) {
            $params = $excludeId !== null ? ['slug' => $slug, 'id' => $excludeId] : ['slug' => $slug];
            $checkStmt->execute($params);
            if (!$checkStmt->fetch()) {
                return $slug;
            }
            $slug = $baseSlug . '-' . (++$counter);
        }
    }

    /**
     * @return array{ok: bool, path: ?string}
     */
    private function processBlogImageUpload(?string $currentImagePath, string $errorRedirect): array {
        $blogImage = $this->file('blog_image');
        if (!$blogImage || $blogImage['error'] !== UPLOAD_ERR_OK) {
            return ['ok' => true, 'path' => $currentImagePath];
        }
        $maxImg = function_exists('getMaxImageBytes') ? getMaxImageBytes() : MAX_IMAGE_SIZE;
        $result = uploadFile($blogImage, 'blogs', ALLOWED_IMAGE_TYPES, $maxImg);
        if ($result['success']) {
            if ($currentImagePath) {
                nhSafeUnlink(PUBLIC_PATH . '/' . $currentImagePath);
            }
            return ['ok' => true, 'path' => $result['path']];
        }
        $this->flash('error', 'Failed to upload blog image: ' . $result['error']);
        $this->redirect(url($errorRedirect));
        return ['ok' => false, 'path' => $currentImagePath];
    }

    public function addBlog(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $db = getDB();
        $bf = $this->extractValidatedBlogInput();
        if ($bf === null) return;

        $slug = $this->generateUniqueBlogSlug($db, $bf['title']);
        $upload = $this->processBlogImageUpload(null, '/admin/cms/blogs/create');
        if (!$upload['ok']) return;

        $this->persistBlogRecord($db, $bf, $slug, $upload['path']);

        // Auto-Index new blog across Google, Bing, Yandex, Yahoo, DuckDuckGo & Baidu
        if ($bf['status'] === 'published') {
            try {
                SeoService::autoIndexUrl(url('/blogs/' . $slug), 'blog', $bf['title']);
            } catch (\Throwable $e) {
                error_log("[SEO] Auto-indexing error on blog create: " . $e->getMessage());
            }
        }
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onBlogMutated();
        }

        $this->flash('success', 'Blog post published/drafted successfully! Sitemap automatically regenerated.');
        $this->redirect(url('/admin/cms/blogs'));
    }

    private function findBlogOrRedirect(PDO $db, int $id): ?array {
        $stmt = $db->prepare("SELECT * FROM blogs WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $blog = $stmt->fetch();
        if (!$blog) {
            $this->flash('error', 'Blog post not found.');
            $this->redirect(url('/admin/cms/blogs'));
            return null;
        }
        return $blog;
    }

    private function persistBlogRecord(PDO $db, array $bf, string $slug, ?string $imagePath, ?int $id = null): void {
        $params = [
            'title'            => $bf['title'],
            'slug'             => $slug,
            'content'          => $bf['content'],
            'image_path'       => $imagePath,
            'status'           => $bf['status'],
            'category_id'      => $bf['category_id'],
            'excerpt'          => $bf['excerpt'],
            'tags'             => $bf['tags'],
            'meta_title'       => $bf['meta_title'],
            'meta_description' => $bf['meta_description'],
        ];
        if ($id === null) {
            $params['uid'] = Session::userId();
            $db->prepare("INSERT INTO blogs (title, slug, content, image_path, author_id, status, category_id, excerpt, tags, meta_title, meta_description, created_at, updated_at) VALUES (:title, :slug, :content, :image_path, :uid, :status, :category_id, :excerpt, :tags, :meta_title, :meta_description, NOW(), NOW())")
               ->execute($params);
            return;
        }
        $params['id'] = $id;
        $db->prepare("UPDATE blogs SET title = :title, slug = :slug, content = :content, image_path = :image_path, status = :status, category_id = :category_id, excerpt = :excerpt, tags = :tags, meta_title = :meta_title, meta_description = :meta_description, updated_at = NOW() WHERE id = :id")
           ->execute($params);
    }

    public function editBlogView(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $db = getDB();
        $blog = $this->findBlogOrRedirect($db, (int)$id);
        if (!$blog) return;
        $categories = $db->query("SELECT id, name, slug FROM blog_categories ORDER BY name ASC")->fetchAll();
        $this->view('admin.cms.blogs_create', [
            'pageTitle' => 'Edit Blog Post',
            'blog' => $blog,
            'categories' => $categories
        ], 'dashboard');
    }

    public function updateBlog(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;

        $bf = $this->extractValidatedBlogInput();
        if ($bf === null) return;

        $db = getDB();
        $blog = $this->findBlogOrRedirect($db, (int)$id);
        if (!$blog) return;
        if (!$this->assertOptimisticLock($db, 'blogs', (int)$id, '/admin/cms/blogs/edit/' . $id, 'blog post', false)) return;

        $slug = $this->generateUniqueBlogSlug($db, $bf['title'], (int)$id, $blog['slug'] ?? null);
        $upload = $this->processBlogImageUpload($blog['image_path'] ?? null, '/admin/cms/blogs/edit/' . $id);
        if (!$upload['ok']) return;

        $this->persistBlogRecord($db, $bf, $slug, $upload['path'], (int)$id);

        // Auto-Index updated blog if published
        if ($bf['status'] === 'published') {
            try {
                SeoService::autoIndexUrl(url('/blogs/' . $slug), 'blog', $bf['title']);
            } catch (\Throwable $e) {
                error_log("[SEO] Auto-indexing error on blog update: " . $e->getMessage());
            }
        }
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onBlogMutated((int)$id);
        }
            
        $this->flash('success', 'Blog post updated successfully! Search engine index pinged.');
        $this->redirect(url('/admin/cms/blogs'));
    }

    public function deleteBlog(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $stmt = $db->prepare("SELECT image_path FROM blogs WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $blog = $stmt->fetch();
        
        if ($blog) {
            // Delete featured image file if exists
            if (!empty($blog['image_path'])) {
                nhSafeUnlink(PUBLIC_PATH . '/' . $blog['image_path']);
            }
            
            $db->prepare("DELETE FROM blogs WHERE id = :id")->execute(['id' => (int)$id]);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onBlogMutated((int)$id);
            }
            $this->flash('success', 'Blog post deleted successfully.');
        } else {
            $this->flash('error', 'Blog post not found.');
        }
        
        $this->redirect(url('/admin/cms/blogs'));
    }

    public function toggleBlogStatus(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        
        $db = getDB();
        $stmt = $db->prepare("SELECT status FROM blogs WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => (int)$id]);
        $blog = $stmt->fetch();
        
        if ($blog) {
            $newStatus = ($blog['status'] === 'published') ? 'draft' : 'published';
            $db->prepare("UPDATE blogs SET status = :status WHERE id = :id")
               ->execute(['status' => $newStatus, 'id' => (int)$id]);

            if ($newStatus === 'published') {
                $bStmt = $db->prepare("SELECT slug, title FROM blogs WHERE id = ? LIMIT 1");
                $bStmt->execute([(int)$id]);
                $bRow = $bStmt->fetch();
                if ($bRow) {
                    try {
                        SeoService::autoIndexUrl(url('/blogs/' . $bRow['slug']), 'blog', $bRow['title']);
                    } catch (\Throwable $e) {
                        error_log("[AdminCmsTrait::toggleBlogStatus]: Auto-index failed: " . $e->getMessage());
                    }
                }
            }

            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onBlogMutated((int)$id);
            }

            $this->flash('success', 'Blog post status toggled to ' . $newStatus . '!');
        } else {
            $this->flash('error', 'Blog post not found.');
        }
        
        $this->redirect(url('/admin/cms/blogs'));
    }

    public function blogCategories(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        $db = getDB();
        $categories = $db->query("
            SELECT bc.*, (SELECT COUNT(*) FROM blogs WHERE category_id = bc.id) as blog_count 
            FROM blog_categories bc 
            ORDER BY bc.name ASC
        ")->fetchAll();
        $this->view('admin.cms.blogs_categories', [
            'pageTitle' => 'Blog Categories Manager',
            'categories' => $categories
        ], 'dashboard');
    }

    public function addBlogCategory(): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        $name = trim($this->input('name', ''));
        if (empty($name)) {
            $this->flash('error', 'Category name is required.');
            $this->redirect(url('/admin/cms/blogs/categories'));
            return;
        }
        $slug = slugify($name);
        try {
            getDB()->prepare("INSERT INTO blog_categories (name, slug) VALUES (:name, :slug)")
               ->execute(['name' => $name, 'slug' => $slug]);
            if (class_exists('CacheInvalidator')) {
                CacheInvalidator::onBlogMutated();
            }
            $this->flash('success', 'Blog category added!');
        } catch (PDOException $e) {
            $this->flash('error', 'Category already exists or database error occurred.');
        }
        $this->redirect(url('/admin/cms/blogs/categories'));
    }

    public function deleteBlogCategory(string $id): void {
        $this->requireRole(ROLE_ADMIN);
        if (!AdminScopeService::assertAnyModuleAccess(['cms'])) return;
        if (!$this->validateCsrf()) return;
        getDB()->prepare("DELETE FROM blog_categories WHERE id = :id")->execute(['id' => (int)$id]);
        if (class_exists('CacheInvalidator')) {
            CacheInvalidator::onBlogMutated();
        }
        $this->flash('success', 'Blog category deleted successfully.');
        $this->redirect(url('/admin/cms/blogs/categories'));
    }

}
