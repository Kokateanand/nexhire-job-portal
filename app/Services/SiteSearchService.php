<?php

namespace App\Services;

use PDO;
use Throwable;

/**
 * Global Unified Site Search Service.
 * Queries active jobs, verified companies, published blogs, and FAQs cleanly.
 */
class SiteSearchService {

    /**
     * Execute cross-entity search queries (excluding static curated site pages).
     *
     * @return array{jobs: array<int, array<string, mixed>>, companies: array<int, array<string, mixed>>, blogs: array<int, array<string, mixed>>, faqs: array<int, array<string, mixed>>}
     */
    public static function searchEntities(string $q, int $limitJobs, int $limitCompanies, int $limitBlogs, int $limitFaqs): array {
        $db = getDB();
        $escapedQ = addcslashes($q, '%_\\');
        $paramLike = '%' . $escapedQ . '%';
        $viewerSeekerId = (class_exists('\Session') && \Session::isLoggedIn() && \Session::isRole(ROLE_JOBSEEKER)) ? (int)\Session::userId() : 0;

        $jobs = [];
        $companies = [];
        $blogs = [];
        $faqs = [];

        // 1. Search Active Jobs (A05-BUG-02/03/04/10: escape LIKE, enforce deadline/company status, exclude blocked companies)
        try {
            $blockedJobClause = $viewerSeekerId > 0
                ? " AND NOT EXISTS (SELECT 1 FROM blocked_companies bc WHERE bc.user_id = :viewer_sid AND bc.company_id = j.company_id)"
                : "";
            $jobSql = "
                SELECT j.id, j.title, j.slug, j.city, j.work_type, j.job_type, j.salary_display,
                       COALESCE(c.name, j.client_company_name, 'Verified Employer') AS company_name,
                       c.logo_path AS company_logo
                FROM jobs j
                LEFT JOIN companies c ON j.company_id = c.id
                WHERE j.status = 'active'
                  AND j.deleted_at IS NULL
                  AND (j.deadline IS NULL OR j.deadline >= CURDATE())
                  AND (c.id IS NULL OR (c.deleted_at IS NULL AND c.is_active = 1 AND c.status = 'active' AND (c.company_document_status IS NULL OR c.company_document_status != 'rejected'))){$blockedJobClause}
                  AND (
                      j.title LIKE :q1 ESCAPE '\\\\'
                      OR j.skills_required LIKE :q2 ESCAPE '\\\\'
                      OR j.city LIKE :q3 ESCAPE '\\\\'
                      OR c.name LIKE :q4 ESCAPE '\\\\'
                      OR j.client_company_name LIKE :q5 ESCAPE '\\\\'
                      OR j.slug LIKE :q6 ESCAPE '\\\\'
                  )
                ORDER BY j.is_featured DESC, j.created_at DESC
                LIMIT :limit
            ";
            $stmt = $db->prepare($jobSql);
            $stmt->bindValue(':q1', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q2', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q3', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q4', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q5', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q6', $paramLike, PDO::PARAM_STR);
            if ($viewerSeekerId > 0) {
                $stmt->bindValue(':viewer_sid', $viewerSeekerId, PDO::PARAM_INT);
            }
            $stmt->bindValue(':limit', $limitJobs, PDO::PARAM_INT);
            $stmt->execute();
            $rawJobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rawJobs as $job) {
                $jobs[] = [
                    'id'        => (int)$job['id'],
                    'title'     => $job['title'],
                    'company'   => $job['company_name'],
                    'location'  => $job['city'] ?: 'Multiple Locations',
                    'work_type' => ucfirst($job['work_type'] ?? 'Onsite'),
                    'job_type'  => ucwords(str_replace('_', ' ', $job['job_type'] ?? 'Full Time')),
                    'salary'    => $job['salary_display'] ?: 'Competitive',
                    'url'       => url('/jobs/' . $job['slug']),
                    'logo'      => $job['company_logo'] ? asset('uploads/' . $job['company_logo']) : null,
                ];
            }
        } catch (Throwable $e) {
            error_log("SiteSearchService::jobs error: " . $e->getMessage());
        }

        // 2. Search Companies
        try {
            $compSql = "
                SELECT id, name, slug, industry, city, logo_path, is_verified
                FROM companies
                WHERE status = 'active'
                  AND is_active = 1
                  AND deleted_at IS NULL
                  AND (company_document_status IS NULL OR company_document_status != 'rejected')
                  AND (name LIKE :q1 ESCAPE '\\\\' OR industry LIKE :q2 ESCAPE '\\\\' OR city LIKE :q3 ESCAPE '\\\\')
                ORDER BY is_verified DESC, name ASC
                LIMIT :limit
            ";
            $stmt = $db->prepare($compSql);
            $stmt->bindValue(':q1', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q2', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':q3', $paramLike, PDO::PARAM_STR);
            $stmt->bindValue(':limit', $limitCompanies, PDO::PARAM_INT);
            $stmt->execute();
            $rawCompanies = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rawCompanies as $c) {
                $companies[] = [
                    'id'          => (int)$c['id'],
                    'name'        => $c['name'],
                    'industry'    => $c['industry'] ?: 'Technology & Services',
                    'location'    => $c['city'] ?: 'India',
                    'is_verified' => (bool)$c['is_verified'],
                    'url'         => url('/companies/' . $c['slug']),
                    'logo'        => $c['logo_path'] ? asset('uploads/' . $c['logo_path']) : null,
                ];
            }
        } catch (Throwable $e) {
            error_log("SiteSearchService::companies error: " . $e->getMessage());
        }

        // 3. Search Blogs / Articles
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_blogs_enabled')) {
            try {
                $blogSql = "
                    SELECT b.id, b.title, b.slug, b.excerpt, b.image_path, b.created_at,
                           COALESCE(bc.name, 'Career Guide') AS category_name
                    FROM blogs b
                    LEFT JOIN blog_categories bc ON b.category_id = bc.id
                    WHERE b.status = 'published'
                      AND (b.title LIKE :q1 ESCAPE '\\\\' OR b.excerpt LIKE :q2 ESCAPE '\\\\' OR b.tags LIKE :q3 ESCAPE '\\\\')
                    ORDER BY b.created_at DESC
                    LIMIT :limit
                ";
                $stmt = $db->prepare($blogSql);
                $stmt->bindValue(':q1', $paramLike, PDO::PARAM_STR);
                $stmt->bindValue(':q2', $paramLike, PDO::PARAM_STR);
                $stmt->bindValue(':q3', $paramLike, PDO::PARAM_STR);
                $stmt->bindValue(':limit', $limitBlogs, PDO::PARAM_INT);
                $stmt->execute();
                $rawBlogs = $stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rawBlogs as $b) {
                    $blogs[] = [
                        'id'       => (int)$b['id'],
                        'title'    => $b['title'],
                        'excerpt'  => !empty($b['excerpt']) ? mb_strimwidth(strip_tags($b['excerpt']), 0, 110, '...') : '',
                        'category' => $b['category_name'],
                        'date'     => date('M d, Y', strtotime($b['created_at'])),
                        'url'      => url('/blogs/' . $b['slug']),
                        'image'    => $b['image_path'] ? asset('uploads/' . $b['image_path']) : null,
                    ];
                }
            } catch (Throwable $e) {
                error_log("SiteSearchService::blogs error: " . $e->getMessage());
            }
        }

        // 4. Search FAQs
        if (!function_exists('isModuleEnabled') || isModuleEnabled('module_faqs_enabled')) {
            try {
                $faqSql = "
                    SELECT id, question, answer
                    FROM faqs
                    WHERE is_active = 1
                      AND (question LIKE :q1 ESCAPE '\\\\' OR answer LIKE :q2 ESCAPE '\\\\')
                    ORDER BY sort_order ASC
                    LIMIT :limit
                ";
                $stmt = $db->prepare($faqSql);
                $stmt->bindValue(':q1', $paramLike, PDO::PARAM_STR);
                $stmt->bindValue(':q2', $paramLike, PDO::PARAM_STR);
                $stmt->bindValue(':limit', $limitFaqs, PDO::PARAM_INT);
                $stmt->execute();
                $rawFaqs = $stmt->fetchAll(PDO::FETCH_ASSOC);

                foreach ($rawFaqs as $f) {
                    $faqs[] = [
                        'id'       => (int)$f['id'],
                        'question' => $f['question'],
                        'answer'   => mb_strimwidth(strip_tags($f['answer']), 0, 130, '...'),
                        'url'      => url('/faqs'),
                    ];
                }
            } catch (Throwable $e) {
                error_log("SiteSearchService::faqs error: " . $e->getMessage());
            }
        }

        return [
            'jobs'      => $jobs,
            'companies' => $companies,
            'blogs'     => $blogs,
            'faqs'      => $faqs,
        ];
    }
}
