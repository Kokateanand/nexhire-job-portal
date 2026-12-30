<?php
/**
 * NexHire - Content Management System Controller
 */
class CMSController extends Controller {
    
    /**
     * Display all published blogs
     */
    public function blogs(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $this->normalizedRequestPath() === 'blog') {
            $this->redirectCanonicalAlias('/blogs');
            return;
        }
        if (!$this->requireModuleEnabled('module_blogs_enabled', 'Career Blogs')) return;
        
        $category = (string)($_GET['category'] ?? 'all');
        $page = max(1, (int)($_GET['page'] ?? 1));
        $blogColumns = max(1, (int)getSetting('blog_columns', '3'));
        $blogRows = max(1, (int)getSetting('blog_rows', '3'));
        $perPage = $blogColumns * $blogRows;
        
        $blogData = \App\Services\CmsPublicService::getPaginatedBlogs($category, $page, $perPage);
        $totalBlogs = $blogData['totalBlogs'];
        $blogs = $blogData['blogs'];
        $categories = $blogData['categories'];
        $totalPages = ceil($totalBlogs / $perPage);
        
        $blogsCanonical = url('/blogs');
        if (!empty($_GET)) {
            $allowedBlogsQuery = array_intersect_key($_GET, array_flip(['page', 'category', 'q']));
            if (isset($allowedBlogsQuery['page']) && (int)$allowedBlogsQuery['page'] <= 1) {
                unset($allowedBlogsQuery['page']);
            }
            $allowedBlogsQuery = array_filter($allowedBlogsQuery, static fn($v) => $v !== '' && $v !== null);
            if (!empty($allowedBlogsQuery)) {
                $blogsCanonical .= '?' . http_build_query($allowedBlogsQuery);
            }
        }

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.blogs', [
            'pageTitle'       => 'Career Resources & News',
            'metaDescription' => 'Read expert career advice, interview preparation guides, salary benchmarks, and hiring insights from the ' . $siteName . ' editorial team.',
            'metaKeywords'    => 'career advice, job search tips, resume writing guide, interview preparation, career transition, salary negotiation, tech skills in demand 2026',
            'canonicalUrl'    => $blogsCanonical,
            'blogs'           => $blogs,
            'categories' => $categories,
            'currentCategory' => $category,
            'currentPage' => $page,
            'totalPages' => $totalPages,
            'totalBlogs' => $totalBlogs,
            'blogColumns' => $blogColumns
        ], 'main');
    }
    
    /**
     * Show a single blog post
     */
    public function blogDetail(string $slug): void {
        $cleanSlug = trim($slug);
        if ($cleanSlug === '' || preg_match('/[<>"\'\r\n]/', $cleanSlug) || str_contains($cleanSlug, '..')) {
            if (!headers_sent()) {
                http_response_code(404);
            }
            $this->view('errors.404', ['pageTitle' => 'Blog Not Found'], 'main');
            return;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && str_starts_with($this->normalizedRequestPath(), 'blog/')) {
            $this->redirectCanonicalAlias('/blogs/' . ltrim($cleanSlug, '/'));
            return;
        }
        if (!$this->requireModuleEnabled('module_blogs_enabled', 'Career Blogs')) return;
        $blog = \App\Services\CmsPublicService::findBlogBySlug($cleanSlug);
        
        if (!$blog || ($blog['status'] !== 'published' && !Session::isRole(ROLE_ADMIN))) {
            if (!headers_sent()) {
                http_response_code(404);
            }
            $this->view('errors.404', ['pageTitle' => 'Blog Not Found'], 'main');
            return;
        }
        
        $context = \App\Services\CmsPublicService::getBlogContext(
            (int)$blog['id'],
            !empty($blog['category_id']) ? (int)$blog['category_id'] : null,
            (string)($blog['tags'] ?? '')
        );
        $recent = $context['recent'];
        $related = $context['related'];
        $categories = $context['categories'];
        $comments = $context['comments'];
        
        $blogKws = array_filter([
            $blog['title'] ?? null,
            $blog['category_name'] ?? null,
            $blog['tags'] ?? null,
            'career advice',
            'interview preparation',
            'resume tips',
            'job search guide'
        ]);
        $blogMetaKeywords = implode(', ', array_unique($blogKws));

        $this->view('pages.blog-detail', [
            'pageTitle' => $blog['meta_title'] ?: $blog['title'],
            'metaDescription' => $blog['meta_description'] ?: ($blog['excerpt'] ?: strip_tags(substr($blog['content'], 0, 150))),
            'metaKeywords' => $blogMetaKeywords,
            'canonicalUrl' => url('/blogs/' . $blog['slug']),
            'blog' => $blog,
            'recent' => $recent,
            'related' => $related,
            'categories' => $categories,
            'comments' => $comments
        ], 'main');
    }

    /**
     * Submit a comment on a blog post with anti-bot CAPTCHA protection
     */
    public function submitComment(string $slug): void {
        if (!$this->requireModuleEnabled('module_blogs_enabled', 'Career Blogs')) return;
        if (!$this->validateCsrf()) return;

        // Anti-Bot CAPTCHA Verification
        // Bot trap & Anti-Bot CAPTCHA Verification
        $botCheck = CaptchaService::checkBotTraps('blog_comment', 2);
        if (!$botCheck['success']) {
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $botCheck['error']], 400);
                return;
            }
            $this->flash('error', $botCheck['error']);
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        $captchaToken = CaptchaService::extractTokenFromRequest();
        $verifyResult = CaptchaService::verify($captchaToken);
        if (!$verifyResult['success']) {
            $err = $verifyResult['error'] ?? 'Security verification failed. Please complete the CAPTCHA.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 400);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        $ip = RateLimiter::getClientIp();
        if (!RateLimiter::check('blog_comment_submit_' . $ip, 5, 60)) {
            $err = 'Too many comments submitted. Please wait a moment and try again.';
            if ($this->isAjax()) {
                $this->json(['success' => false, 'error' => $err], 429);
                return;
            }
            $this->flash('error', $err);
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        $blogId = \App\Services\CmsPublicService::findPublishedBlogIdBySlug($slug);
        if ($blogId === null) {
            $this->flash('error', 'Blog post not found.');
            $this->redirect(url('/blogs'));
            return;
        }

        $authorName = trim(strip_tags((string)$this->input('author_name', '')));
        $authorEmail = trim(filter_var((string)$this->input('author_email', ''), FILTER_SANITIZE_EMAIL));
        $comment = trim(strip_tags((string)$this->input('comment', '')));

        if (Session::isLoggedIn()) {
            if ($authorName === '') $authorName = (string)Session::userName();
            if ($authorEmail === '') $authorEmail = (string)(Session::get('email') ?? '');
        }

        if (strlen($authorName) < 2 || strlen($authorName) > 100) {
            $this->flash('error', 'Name must be between 2 and 100 characters.');
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        if (!filter_var($authorEmail, FILTER_VALIDATE_EMAIL)) {
            $this->flash('error', 'Please provide a valid email address.');
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        if (strlen($comment) < 3 || strlen($comment) > 2000) {
            $this->flash('error', 'Comment must be between 3 and 2000 characters.');
            $this->redirect(url('/blogs/' . $slug . '#comment-form'));
            return;
        }

        \App\Services\CmsPublicService::createBlogComment(
            $blogId,
            Session::userId() ?: null,
            $authorName,
            $authorEmail,
            $comment,
            $ip
        );

        if ($this->isAjax()) {
            $this->json(['success' => true, 'message' => 'Thank you! Your comment has been posted successfully.']);
            return;
        }

        $this->flash('success', 'Thank you! Your comment has been posted successfully.');
        $this->redirect(url('/blogs/' . $slug . '#comments'));
    }
    
    /**
     * Display FAQ listings
     */
    public function faqs(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && in_array($this->normalizedRequestPath(), ['faq', 'help'], true)) {
            $this->redirectCanonicalAlias('/faqs');
            return;
        }
        if (!$this->requireModuleEnabled('module_faqs_enabled', 'FAQ Help Center')) return;
        $search = trim((string)($_GET['q'] ?? $_GET['search'] ?? ''));
        $faqData = \App\Services\CmsPublicService::getActiveFaqs($search);
        $faqs = $faqData['faqs'];
        $groupedFaqs = $faqData['groupedFaqs'];
        $categories = $faqData['categories'];

        $siteName = function_exists('getSetting') ? getSetting('site_name', APP_NAME) : APP_NAME;
        $this->view('pages.faqs', [
            'pageTitle' => 'Frequently Asked Questions (FAQ) | ' . $siteName,
            'metaDescription' => 'Got questions about ' . $siteName . '? Find answers to frequently asked questions about job searching, recruiter hiring tools, AI resume optimization, and account security.',
            'canonicalUrl' => url('/faqs'),
            'categories' => $categories,
            'faqs' => $faqs,
            'groupedFaqs' => $groupedFaqs,
            'searchQuery' => $search,
            'extraCss' => ['pages-home.css', 'jobs-cards.css']
        ], 'main');
    }

    private function normalizedRequestPath(): string {
        $reqPath = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
        $basePath = trim((string)parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_PATH), '/');
        if ($basePath !== '' && ($reqPath === $basePath || str_starts_with($reqPath, $basePath . '/'))) {
            $reqPath = ltrim(substr($reqPath, strlen($basePath)), '/');
        }
        return $reqPath;
    }

    private function redirectCanonicalAlias(string $canonicalPath): void {
        $query = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        $target = url($canonicalPath) . ($query !== '' ? '?' . $query : '');
        $this->redirectPermanent($target);
    }
}
