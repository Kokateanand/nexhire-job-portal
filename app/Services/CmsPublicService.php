<?php

namespace App\Services;

use PDO;

/**
 * Public CMS data access service for blogs, comments, and FAQs.
 */
class CmsPublicService {

    /**
     * Fetch paginated published blogs along with categories and total count.
     *
     * @return array{blogs: array<int, array<string, mixed>>, totalBlogs: int, categories: array<int, array<string, mixed>>}
     */
    public static function getPaginatedBlogs(string $category, int $page, int $perPage): array {
        $db = getDB();
        $offset = ($page - 1) * $perPage;
        $whereClause = "WHERE b.status = 'published'";
        $params = [];

        if ($category !== 'all' && $category !== '') {
            if (ctype_digit($category)) {
                $whereClause .= ' AND b.category_id = :category_id';
                $params['category_id'] = (int)$category;
            } else {
                $catStmt = $db->prepare('SELECT id FROM blog_categories WHERE slug = :slug OR LOWER(name) = LOWER(:name) LIMIT 1');
                $catStmt->execute(['slug' => $category, 'name' => $category]);
                $resolvedCatId = $catStmt->fetchColumn();
                $whereClause .= ' AND b.category_id = :category_id';
                $params['category_id'] = $resolvedCatId !== false ? (int)$resolvedCatId : -1;
            }
        }

        $countStmt = $db->prepare("SELECT COUNT(*) as total FROM blogs b $whereClause");
        $countStmt->execute($params);
        $countRow = $countStmt->fetch(PDO::FETCH_ASSOC);
        $totalBlogs = (int)($countRow['total'] ?? 0);

        $blogsQuery = "
            SELECT b.id, b.title, b.slug, b.image_path, b.excerpt,
                   IF(NULLIF(b.excerpt, '') IS NOT NULL, '', LEFT(b.content, 400)) AS content,
                   b.category_id, b.created_at,
                   u.full_name as author_name, bc.name as category_name 
            FROM blogs b 
            JOIN users u ON b.author_id = u.id 
            LEFT JOIN blog_categories bc ON b.category_id = bc.id 
            $whereClause 
            ORDER BY b.created_at DESC 
            LIMIT :limit OFFSET :offset
        ";

        $stmt = $db->prepare($blogsQuery);
        if (isset($params['category_id'])) {
            $stmt->bindValue(':category_id', (int)$params['category_id'], PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $blogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $categories = $db->query('SELECT id, name, slug FROM blog_categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);

        return [
            'blogs'      => $blogs ?: [],
            'totalBlogs' => $totalBlogs,
            'categories' => $categories ?: [],
        ];
    }

    /**
     * Find a single blog post with author profile metadata by slug.
     *
     * @return array<string, mixed>|null
     */
    public static function findBlogBySlug(string $slug): ?array {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT b.*, u.full_name as author_name, u.profile_photo as author_photo,
                   u.bio as author_bio, u.job_title as author_job_title,
                   u.linkedin_url as author_linkedin, u.github_url as author_github,
                   u.website_url as author_website, bc.name as category_name 
            FROM blogs b 
            JOIN users u ON b.author_id = u.id 
            LEFT JOIN blog_categories bc ON b.category_id = bc.id 
            WHERE b.slug = :slug 
            LIMIT 1
        ");
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Fetch recent articles, smart related articles, categories, and approved comments for a blog post.
     *
     * @return array{recent: array<int, array<string, mixed>>, related: array<int, array<string, mixed>>, categories: array<int, array<string, mixed>>, comments: array<int, array<string, mixed>>}
     */
    public static function getBlogContext(int $blogId, ?int $categoryId = null, string $tags = ''): array {
        $db = getDB();
        $recentStmt = $db->prepare("
            SELECT b.id, b.title, b.slug, b.image_path, b.excerpt,
                   LEFT(b.content, 600) AS content, b.category_id, b.created_at,
                   u.full_name as author_name, bc.name as category_name 
            FROM blogs b 
            JOIN users u ON b.author_id = u.id 
            LEFT JOIN blog_categories bc ON b.category_id = bc.id 
            WHERE b.status = 'published' AND b.id != :id 
            ORDER BY b.created_at DESC 
            LIMIT 5
        ");
        $recentStmt->execute(['id' => $blogId]);
        $recent = $recentStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        // Build related posts: prioritize matching category, then matching tags, then newest fallback (max 3)
        $related = [];
        $seenIds = [$blogId => true];
        $tagList = array_values(array_filter(array_map('trim', explode(',', $tags)), static fn(string $t): bool => mb_strlen($t) >= 2));

        if ($categoryId !== null && $categoryId > 0) {
            $catRelStmt = $db->prepare("
                SELECT b.id, b.title, b.slug, b.image_path, b.excerpt,
                       IF(NULLIF(b.excerpt, '') IS NOT NULL, b.excerpt, LEFT(b.content, 400)) AS content,
                       b.category_id, b.created_at,
                       u.full_name as author_name, bc.name as category_name 
                FROM blogs b 
                JOIN users u ON b.author_id = u.id 
                LEFT JOIN blog_categories bc ON b.category_id = bc.id 
                WHERE b.status = 'published' AND b.id != :id AND b.category_id = :cat_id 
                ORDER BY b.created_at DESC 
                LIMIT 3
            ");
            $catRelStmt->execute(['id' => $blogId, 'cat_id' => $categoryId]);
            foreach ($catRelStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $rid = (int)$row['id'];
                if (!isset($seenIds[$rid])) {
                    $seenIds[$rid] = true;
                    $related[] = $row;
                }
            }
        }

        if (count($related) < 3 && !empty($tagList)) {
            $tagConds = [];
            $tagParams = [$blogId];
            foreach (array_slice($tagList, 0, 5) as $tg) {
                $tagConds[] = 'b.tags LIKE ?';
                $tagParams[] = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $tg) . '%';
            }
            $tagSql = "
                SELECT b.id, b.title, b.slug, b.image_path, b.excerpt,
                       IF(NULLIF(b.excerpt, '') IS NOT NULL, b.excerpt, LEFT(b.content, 400)) AS content,
                       b.category_id, b.created_at,
                       u.full_name as author_name, bc.name as category_name 
                FROM blogs b 
                JOIN users u ON b.author_id = u.id 
                LEFT JOIN blog_categories bc ON b.category_id = bc.id 
                WHERE b.status = 'published' AND b.id != ? AND (" . implode(' OR ', $tagConds) . ")
                ORDER BY b.created_at DESC 
                LIMIT 6
            ";
            $tagStmt = $db->prepare($tagSql);
            $tagStmt->execute($tagParams);
            foreach ($tagStmt->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
                $rid = (int)$row['id'];
                if (!isset($seenIds[$rid])) {
                    $seenIds[$rid] = true;
                    $related[] = $row;
                    if (count($related) >= 3) {
                        break;
                    }
                }
            }
        }

        if (count($related) < 3) {
            foreach ($recent as $row) {
                $rid = (int)$row['id'];
                if (!isset($seenIds[$rid])) {
                    $seenIds[$rid] = true;
                    $related[] = $row;
                    if (count($related) >= 3) {
                        break;
                    }
                }
            }
        }

        $categories = $db->query("
            SELECT bc.id, bc.name, bc.slug, COUNT(b.id) AS post_count
            FROM blog_categories bc
            INNER JOIN blogs b ON b.category_id = bc.id AND b.status = 'published'
            GROUP BY bc.id, bc.name, bc.slug
            HAVING COUNT(b.id) > 0
            ORDER BY post_count DESC, bc.name ASC
        ")->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $commentsStmt = $db->prepare("
            SELECT c.id, c.blog_id, c.user_id, c.author_name, c.comment, c.status, c.created_at,
                   u.profile_photo as user_avatar 
            FROM blog_comments c 
            LEFT JOIN users u ON c.user_id = u.id 
            WHERE c.blog_id = :bid AND c.status = 'approved' 
            ORDER BY c.created_at ASC
        ");
        $commentsStmt->execute(['bid' => $blogId]);
        $comments = $commentsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'recent'     => $recent,
            'related'    => $related,
            'categories' => $categories,
            'comments'   => $comments,
        ];
    }

    /**
     * Resolve published blog ID by slug for comment submission.
     */
    public static function findPublishedBlogIdBySlug(string $slug): ?int {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM blogs WHERE slug = :slug AND status = 'published' LIMIT 1");
        $stmt->execute(['slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? (int)$row['id'] : null;
    }

    /**
     * Store a newly approved blog comment.
     */
    public static function createBlogComment(
        int $blogId,
        ?int $userId,
        string $authorName,
        string $authorEmail,
        string $comment,
        string $ip
    ): void {
        $db = getDB();
        $ins = $db->prepare("
            INSERT INTO blog_comments (blog_id, user_id, author_name, author_email, comment, status, ip_address) 
            VALUES (:bid, :uid, :name, :email, :comment, 'approved', :ip)
        ");
        $ins->execute([
            'bid'     => $blogId,
            'uid'     => $userId,
            'name'    => $authorName,
            'email'   => $authorEmail,
            'comment' => $comment,
            'ip'      => $ip,
        ]);
    }

    /**
     * Fetch active FAQs, grouped FAQs by category name, and ordered FAQ categories.
     *
     * @return array{faqs: array<int, array<string, mixed>>, groupedFaqs: array<string, array<int, array<string, mixed>>>, categories: array<int, array<string, mixed>>}
     */
    public static function getActiveFaqs(string $search): array {
        $db = getDB();
        $whereSql = 'WHERE f.is_active = 1';
        $params = [];
        if ($search !== '') {
            $whereSql .= ' AND (f.question LIKE :s1 OR f.answer LIKE :s2)';
            $params['s1'] = "%{$search}%";
            $params['s2'] = "%{$search}%";
        }

        $stmt = $db->prepare("
            SELECT f.id, f.category_id, f.question, f.answer, f.sort_order, f.is_active,
                   fc.name as category_name, fc.slug as category_slug 
            FROM faqs f 
            LEFT JOIN faq_categories fc ON f.category_id = fc.id 
            {$whereSql} 
            ORDER BY fc.id ASC, f.sort_order ASC, f.id DESC
        ");
        $stmt->execute($params);
        $faqs = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $groupedFaqs = [];
        foreach ($faqs as $f) {
            $cat = $f['category_name'] ?: 'General Information';
            $groupedFaqs[$cat][] = $f;
        }

        $categories = $db->query('SELECT id, name, slug FROM faq_categories ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC) ?: [];

        return [
            'faqs'        => $faqs,
            'groupedFaqs' => $groupedFaqs,
            'categories'  => $categories,
        ];
    }

    /**
     * Fetch SEO settings grouped under setting_group = 'seo'.
     *
     * @return array<string, mixed>
     */
    public static function getSeoGroupSettings(): array {
        $db = getDB();
        $stmt = $db->query("SELECT * FROM site_settings WHERE setting_group = 'seo'");
        $settings = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        $grouped = [];
        foreach ($settings as $s) {
            $grouped[$s['setting_key']] = $s['setting_value'];
        }
        return $grouped;
    }

    /**
     * Batch-update SEO group settings from admin POST inputs.
     *
     * @param array<string, mixed> $postData
     */
    public static function updateSeoSettingsFromPost(array $postData, string $csrfTokenKey): void {
        $db = getDB();
        $updStmt = $db->prepare("UPDATE site_settings SET setting_value = :val WHERE setting_key = :key AND setting_group = 'seo'");
        foreach ($postData as $key => $value) {
            if ($key === $csrfTokenKey) {
                continue;
            }
            $updStmt->execute(['val' => $value, 'key' => $key]);
            if ($key === 'robots_txt_content' && function_exists('nhSafeUnlink') && defined('PUBLIC_PATH')) {
                nhSafeUnlink(PUBLIC_PATH . '/robots.txt');
            }
        }
    }

    /**
     * Check whether a CMS page slug already exists (optionally excluding a page ID).
     */
    public static function pageSlugExists(string $slug, ?int $excludeId = null): bool {
        $db = getDB();
        if ($excludeId !== null) {
            $chk = $db->prepare("SELECT id FROM pages WHERE slug = :slug AND id != :id LIMIT 1");
            $chk->execute(['slug' => $slug, 'id' => $excludeId]);
            return (bool)$chk->fetch();
        }
        $chk = $db->prepare("SELECT id FROM pages WHERE slug = :slug LIMIT 1");
        $chk->execute(['slug' => $slug]);
        return (bool)$chk->fetch();
    }

    /**
     * Inspect `pages` schema columns for optional extended fields.
     *
     * @return array<int, string>
     */
    public static function getPagesColumns(): array {
        $db = getDB();
        $stmt = $db->query("DESCRIBE pages");
        return $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];
    }

    /**
     * List all CMS pages ordered by sort order and last modification time.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function listAdminCmsPages(): array {
        $db = getDB();
        try {
            $stmt = $db->query("SELECT id, title, slug, subtitle, version_label, (TRIM(COALESCE(content, '')) != '') AS has_content, meta_title, meta_description, status, sort_order, updated_at, created_at FROM pages ORDER BY sort_order ASC, updated_at DESC, id DESC");
            return $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        } catch (\Throwable $e) {
            error_log('[CmsPublicService::listAdminCmsPages] ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Insert or update a CMS page record supporting optional extended columns.
     *
     * @param array<string, mixed> $payload
     */
    public static function persistCmsPageRecord(array $payload, ?int $pageId = null, ?int $creatorUserId = null): void {
        $db = getDB();
        $params = [
            'title'   => $payload['title'],
            'slug'    => $payload['slug'],
            'content' => $payload['content'],
            'mt'      => $payload['meta_title'],
            'md'      => $payload['meta_desc'],
            'st'      => $payload['status'],
        ];
        if (!empty($payload['has_extra_cols'])) {
            $params['sub'] = $payload['subtitle'];
            $params['ver'] = $payload['version_label'];
        }

        if ($pageId === null) {
            $params['uid'] = $creatorUserId;
            $sql = !empty($payload['has_extra_cols'])
                ? "INSERT INTO pages (title, slug, subtitle, version_label, content, meta_title, meta_description, status, created_by, created_at, updated_at)
                   VALUES (:title, :slug, :sub, :ver, :content, :mt, :md, :st, :uid, NOW(), NOW())"
                : "INSERT INTO pages (title, slug, content, meta_title, meta_description, status, created_by, created_at, updated_at)
                   VALUES (:title, :slug, :content, :mt, :md, :st, :uid, NOW(), NOW())";
        } else {
            $params['id'] = $pageId;
            $sql = !empty($payload['has_extra_cols'])
                ? "UPDATE pages SET title = :title, slug = :slug, subtitle = :sub, version_label = :ver,
                    content = :content, meta_title = :mt, meta_description = :md, status = :st, updated_at = NOW() WHERE id = :id"
                : "UPDATE pages SET title = :title, slug = :slug, content = :content, meta_title = :mt,
                    meta_description = :md, status = :st, updated_at = NOW() WHERE id = :id";
        }
        $db->prepare($sql)->execute($params);
    }

    /**
     * Find a CMS page by primary ID.
     *
     * @return array<string, mixed>|null
     */
    public static function findCmsPageById(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM pages WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * Toggle published/draft status of a CMS page; returns ['slug' => string, 'status' => string] or null.
     *
     * @return array{slug: string, status: string}|null
     */
    public static function toggleCmsPageStatus(int $id): ?array {
        $db = getDB();
        $stmt = $db->prepare("SELECT id, slug, status FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }
        $next = ($row['status'] === 'published') ? 'draft' : 'published';
        $db->prepare("UPDATE pages SET status = ?, updated_at = NOW() WHERE id = ?")->execute([$next, $id]);
        return ['slug' => (string)$row['slug'], 'status' => $next];
    }

    /**
     * Delete a CMS page by ID and return its previous slug if known.
     */
    public static function deleteCmsPageById(int $id): ?string {
        $db = getDB();
        $stmt = $db->prepare("SELECT slug FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $slug = (string)$stmt->fetchColumn();
        $db->prepare("DELETE FROM pages WHERE id = ?")->execute([$id]);
        return $slug !== '' ? $slug : null;
    }
}
