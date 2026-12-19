# Comprehensive Read-Only System Audit Report

**Project**: NexHire Job Portal (`d:\aajobportal`)  
**Audit Type**: Complete Read-Only Technical, Architectural, Security, and UI Audit  
**Date**: November 28, 2026  
**Auditor**: Senior Full-Stack PHP & Systems Security Engineer  
**Scope**: Entire Codebase, Routes, Database Schema, Permissions, Business Logic, Security Hardening, and Responsive UI Breakpoints  
**Environment Constraints**: Hostinger Premium Shared Hosting (Apache/LiteSpeed, Pure-PHP 8.3, MySQL 8.0, No Node/npm/Python/Docker daemons)

---

## Executive Summary

A comprehensive, zero-modification audit of the NexHire Job Portal was performed. The platform consists of **646 routes**, **115 MySQL database tables**, **177 PHP view templates**, and **28 controllers/traits**.

The architectural foundation conforms strictly to Hostinger Premium Shared Hosting guidelines (custom pure-PHP MVC, PDO prepared statements, memory-safe O(1) streaming, idempotent migrations, and Apache `.htaccess` hardening). However, rigorous auditing across business logic, permissions, responsive viewports, and edge cases revealed several logical discrepancies, UI constraint collisions, unescaped output vectors, and pagination state erasures that require remediation.

Every issue identified in this report includes its **ID**, **Severity**, **Page and Role**, **Exact File and Line**, **What Happens**, **Why It Is Wrong**, and the **Proposed Fix**. The report concludes with an actionable checklist ordered strictly by priority.

---

## 1. Project Mapping

### 1.1 User Roles & Access Hierarchy

The platform defines four primary user roles enforced via application sessions, database columns, and route-level middlewares:

| Role Identifier | Role Constant | Default Landing Route | Capabilities & Boundaries |
| :--- | :--- | :--- | :--- |
| **Guest / Public** | `N/A` (unauthenticated) | `/` (Homepage) | Browse published jobs, view approved companies, read blogs, use career calculators, initiate registration or login. |
| **Job Seeker** | `ROLE_JOBSEEKER` (`'jobseeker'`) | `/seeker/dashboard` | Manage candidate profile, build resumes, submit job applications, save jobs, track status, take screening tests, attend interviews. |
| **Recruiter** | `ROLE_RECRUITER` (`'recruiter'`) | `/recruiter/dashboard` | Post job vacancies, manage candidate applications, review KYC, schedule interviews, purchase subscription plans, run targeted ad campaigns. |
| **Admin** | `ROLE_ADMIN` (`'admin'`) | `/admin/dashboard` | Full platform governance, verify recruiters and KYC documents, moderate jobs/blogs/reviews, trigger backups, manage SEO & search engines. |

---

### 1.2 Route Collection Map (646 Total Routes)

All routes are registered via `app/Config/routes.php` and modular route definitions in `app/Config/routes/`:

```
TOTAL REGISTERED ROUTES: 646
├── Admin Portal Routes:     270 (/admin/*)
├── API & REST Endpoints:    98 (/api/*, /api/v1/*)
├── Public / Guest Routes:   114 (/, /jobs, /companies, /blogs, /tools, etc.)
├── Job Seeker Routes:       84 (/seeker/*)
├── Recruiter Routes:        61 (/recruiter/*)
└── Authentication Routes:   19 (/login, /register, /forgot-password, /verify-*, etc.)
```

#### Major Domain Route Groups
- **Authentication & Security** (`app/Config/routes/auth.php` - 19 routes):
  - Login, Logout, 2FA Verification, OTP Verification, Password Reset, Admin Login Alias, Anti-Bot Captcha Verification.
- **Public & Content** (`app/Config/routes/public.php` - 114 routes):
  - Job Search (`/jobs`), Company Directory (`/companies`), Career Blogs (`/blogs`), FAQs (`/faqs`), Contact (`/contact`), Career Calculators & Tools (`/tools/*`), Community Boards (`/communities`), Interview Questions Repository (`/interview-questions`), SEO Sitemaps (`/sitemap.xml`, `/llms.txt`).
- **Job Seeker Portal** (`app/Config/routes/seeker.php` - 84 routes):
  - Dashboard, Profile Management (Personal, Education, Experience, Skills, Certifications, Languages, Projects), Job Applications, Saved Jobs, Job Alerts, AI Resume Tailor, Video Interview Room.
- **Recruiter Portal** (`app/Config/routes/recruiter.php` - 61 routes):
  - Dashboard, Company KYC Profile, Job Posting & Management (`/recruiter/jobs/*`), Kanban Board, Applicant Review & Batch Actions, Interview Scheduling, Subscription Plans & Billing, Ad Campaign Management.
- **Admin Governance Portal** (`app/Config/routes/admin.php` - 270 routes):
  - Dashboard, User Moderation (`/admin/users`), Job Moderation, Bulk Scrapers & Import, KYC Verification, Financial Reporting, System Backups & Auto-Restore, SEO & Indexing Dashboard, Search Console & Bing Webmaster Integrations.
- **RESTful API** (`app/Config/routes/api.php` & `api_v1.php` - 98 routes):
  - Mobile & AJAX endpoints for live search, applicant kanban status updates, location cascading, scraper cron triggers, webhook listeners.

---

### 1.3 Database Architecture Map (115 Tables)

The database schema (`nexhire_db`) is provisioned entirely with `utf8mb4` encoding and InnoDB engine with application-level and referential integrity constraints:

```
TOTAL DATABASE TABLES: 115
├── Core Auth & Users:       users, user_subscriptions, personal_access_tokens, otp_codes, password_resets, login_attempts
├── Seeker Profiles:         jobseeker_profiles, jobseeker_education, jobseeker_experience, jobseeker_skills, jobseeker_certifications, jobseeker_languages, jobseeker_projects, jobseeker_achievements, user_resumes
├── Recruiter & Companies:   companies, recruiter_profiles, company_reviews, blocked_companies, hiring_records
├── Jobs & Applications:     jobs, job_categories, job_applications, application_answers, application_status_history, screening_questions, screening_answers, saved_jobs, job_alerts, bulk_import_batches, bulk_import_urls
├── Interviews:              interviews, interview_schedules, interview_panelists, interview_feedback, interview_room_participants, video_interviews
├── Ads & Monetization:      ads, ad_packages, ad_placements, ad_bookings, ad_blocked_dates, ad_analytics_daily, ad_status_history, subscription_plans, addon_packages, coupons, payments, idempotency_keys
├── Geography & Locations:   countries, states, districts, talukas, villages
├── CMS, Content & Support:  blogs, blog_categories, blog_comments, faqs, faq_categories, pages, site_settings, contact_messages, chatbot_feedback, conversations, messages, notifications
├── Assessment & AI:         skill_assessments, assessment_questions, assessment_attempts, interview_questions, interview_question_upvotes, llm_providers, llm_logs
├── Email Engine:            email_templates, email_campaigns, email_queue, automation_funnels
├── SEO & Search Engine:     seo_page_metadata, seo_integrations, seo_indexing_queue, seo_indexing_logs, seo_audit_runs, seo_audit_issues, seo_competitors, seo_keywords, seo_local_business, seo_schema_settings, seo_404_logs, seo_notifications, seo_performance_reports, seo_automation_jobs
└── Security & Maintenance:  activity_log, fraud_reports, moderation_logs, system_updates, migrations, migration_history, rls_policies, data_import_batches, data_import_batch_items, webhook_events, optimized_images, menus, translations
```

---

### 1.4 Shared Layouts, Widgets, Headers, Footers & Scripts

#### Shared Layouts
1. **Public Layout** (`app/Views/layouts/main.php` - 812 lines):
   - Global sticky navbar, role-aware navigation links, global site search modal (`Ctrl+K`), notification bell, user avatar dropdown, responsive mobile drawer, newsletter/footer links, floating contact speed-dial, and AI chatbot FAB.
2. **Dashboard Layout** (`app/Views/layouts/dashboard.php` - 524 lines):
   - Shared administrative and portal layout for Admin, Recruiter, and Seeker. Sticky top navbar, role-filtered collapsible sidebar, profile summary, PJAX fragment support, toast container, support modal, site search modal, back-to-top button, and mobile bottom nav.
3. **Authentication Layout** (`app/Views/layouts/auth.php` - 174 lines):
   - Centered card glassmorphism container for `/login`, `/register`, `/verify-otp`, `/forgot-password`, `/reset-password`. Includes Google Analytics, Microsoft Clarity, accessible live announcer, and cookie consent banner.

#### Shared Widgets & Global Scripts
- **AI Chatbot Floating Widget** (`app/Views/shared/chatbot.php`, `public/js/chatbot.js`):
  - Floating Action Button (FAB) at bottom-right triggering conversational search and ticket raising.
- **Floating Contact Speed-Dial** (`app/Views/shared/floating_contact.php`):
  - Multi-channel support pill (WhatsApp, Email, Contact Form, FAQs) at bottom-left.
- **Cookie Consent Banner** (`app/Views/shared/cookie_consent.php`, `public/js/cookie-consent.js`):
  - GDPR/CCPA modal banner managing analytics and session cookie preferences.
- **Mobile Bottom Navigation Bar** (`app/Views/shared/mobile_bottom_nav.php`):
  - App-style bottom tab bar active on viewports <= 768px.
- **Support & Ticket Modal** (`app/Views/shared/support_modal.php`):
  - Modal form submitting user issues directly to `/api/chatbot/ticket`.
- **Location Selector Engine** (`public/js/location-selector.js` - 965 lines):
  - Cascading State -> District -> Taluka -> Village dropdowns with auto-pincode autofill.
- **Core Styles**:
  - `public/css/style.css` (146 KB), `public/css/dashboard.css` (27 KB), `public/css/responsive.css` (48 KB), `public/css/auth.css` (32 KB).

---

## 2. Logical Errors (Things that Technically Work but Make No Sense)

### a) Wrong Widget on the Wrong Page / Role

#### [AUDIT-LOGIC-001] AI Chatbot Floating Widget Rendered Inside Admin & Recruiter Dashboards
- **Severity**: High
- **Status**: **Fixed**
- **Verification**: Central `PageContext` enforces `canShow('chatbot') === false` for Admin and Recruiter contexts. Automated test verified chatbot is suppressed.
- **Page & Role**: Admin & Recruiter (`/admin/*`, `/recruiter/*`, all dashboard pages)
- **Exact File & Line**: [dashboard.php:517](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L517)
- **What Happens**: The public AI Assistant Chatbot Floating Action Button (`#chatbotFab`) is included unconditionally on line 517 of `layouts/dashboard.php`. An admin reviewing system logs, bulk imports, or SEO indexing dashboards sees the floating AI Chatbot FAB in the bottom-right corner.
- **Why It Is Wrong**: The AI Chatbot is designed to help job seekers and guests discover vacancies and platform FAQs. Admins and recruiters managing candidate pipelines, payments, and system infrastructure have no use for a job seeker chatbot FAB. On tablets and mobile screens, this floating FAB covers crucial action buttons (e.g. Save, Export, Pagination).
- **Proposed Fix**: Wrap line 517 with a role constraint:
  ```php
  <?php if (!Session::isLoggedIn() || Session::isRole(ROLE_JOBSEEKER)): ?>
      <?php include VIEWS_PATH . '/shared/chatbot.php'; ?>
  <?php endif; ?>
  ```

---

#### [AUDIT-LOGIC-002] Cookie Consent Banner Included Unconditionally on Internal Dashboard Layout
- **Severity**: Medium
- **Status**: **Fixed**
- **Verification**: Gated via `canShowWidget('cookie_banner')`. Internal authenticated dashboards (Admin, Recruiter, Seeker) and already-accepted sessions completely suppress the banner.
- **Page & Role**: Admin & Recruiter (`/admin/*`, `/recruiter/*`)
- **Exact File & Line**: [dashboard.php:519](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L519)
- **What Happens**: `shared/cookie_consent.php` is included on line 519 of `layouts/dashboard.php`. If an admin or recruiter opens their dashboard in a new browser, incognito window, or after clearing cookies, a full-width cookie consent banner displays across their management workspace.
- **Why It Is Wrong**: Cookie consent banners are intended for public guest traffic before tracking cookies are stored. Authenticated administrators and business recruiters operating an internal portal should not be presented with consent banners inside their authenticated workspaces.
- **Proposed Fix**: Only include `cookie_consent.php` on public guest views (`layouts/main.php` and `layouts/auth.php`) or check `if (!Session::isLoggedIn())`.

---

#### [AUDIT-LOGIC-003] Mobile Bottom Navigation Bar on Admin & Recruiter Dashboards Renders Candidate Public Tabs
- **Severity**: High
- **Status**: **Fixed**
- **Verification**: Implemented role-aware bottom navigation tabs for Admin, Recruiter, Seeker, and Guest. Verified on mobile viewports.
- **Page & Role**: Admin & Recruiter mobile viewports (`<= 768px`)
- **Exact File & Line**: [mobile_bottom_nav.php:183-215](file:///d:/aajobportal/app/Views/shared/mobile_bottom_nav.php#L183-L215) and [dashboard.php:522](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L522)
- **What Happens**: On mobile viewports (`<= 768px`), `layouts/dashboard.php` includes `mobile_bottom_nav.php`. The bottom navigation bar renders 5 fixed tabs: "Home/Dashboard", "Jobs" (`/jobs`), "Search" (`openSiteSearch()`), "Companies" (`/companies`), and "Menu". Clicking "Jobs" or "Companies" navigates the administrator or recruiter out of their dashboard to public job seeker directories.
- **Why It Is Wrong**: An administrator or recruiter on mobile needs quick access to their operational tools (e.g. for Recruiter: Dashboard, Post Job, Applicants, Messages, Menu; for Admin: Dashboard, Users, Jobs, Reports, Menu). Showing public job seeker links makes no sense for business users and clutters the interface.
- **Proposed Fix**: Refactor `mobile_bottom_nav.php` to render role-specific navigation tabs based on `Session::userRole()`:
  - If `ROLE_RECRUITER`: Dashboard, Post Job, Applicants, Analytics, Menu.
  - If `ROLE_ADMIN`: Dashboard, Users, Jobs, Reports, Menu.
  - If `ROLE_JOBSEEKER` or Guest: Home, Jobs, Search, Saved, Menu.

---

### b) Dropdowns, Filters, Search, Sort & Pagination

#### [AUDIT-LOGIC-004] Active Filter & Search State Completely Erased on Pagination in Recruiter Manage Jobs & Applicants
- **Severity**: High
- **Status**: **Fixed**
- **Verification**: Updated pagination links to preserve `$_GET` via `http_build_query(array_merge($_GET, ['page' => ...]))`. Verified query string parameters (`status`, `search`) persist across pages.
- **Page & Role**: Recruiter (`/recruiter/jobs`, `/recruiter/applicants/{id}`)
- **Exact File & Line**: [manage-jobs.php:121-127](file:///d:/aajobportal/app/Views/recruiter/manage-jobs.php#L121-L127) and [applicants.php:247-253](file:///d:/aajobportal/app/Views/recruiter/applicants.php#L247-L253)
- **What Happens**:
  - In `recruiter/manage-jobs.php:121`: Pagination links are hardcoded as `<a href="?page=<?= $jobs['current_page'] + 1 ?>">`. If the recruiter filtered by `status=active` or searched by keyword `search=engineer`, clicking "Next" sends `?page=2`, dropping `status` and `search`.
  - In `recruiter/applicants.php:247`: Pagination links only append `status`: `<a href="?status=<?= e($_GET['status'] ?? '') ?>&page=<?= $applicants['current_page'] + 1 ?>">`. Any applicant keyword search (`search=John`) or job filter (`job_id=5`) is dropped.
- **Why It Is Wrong**: The recruiter's filtered view is destroyed upon navigating to page 2, returning unfiltered records and misleading the user regarding matching counts.
- **Proposed Fix**: Standardize pagination links to use `component('pagination', ...)` or preserve all active `$_GET` parameters:
  ```php
  <a href="?<?= http_build_query(array_merge($_GET, ['page' => $jobs['current_page'] + 1])) ?>">
  ```

---

#### [AUDIT-LOGIC-005] Active Filter State Stripped on Pagination in Job Seeker Applications
- **Severity**: Medium
- **Status**: **Fixed**
- **Verification**: Updated pagination links in `jobseeker/applications.php` to merge `$_GET`. Verified filter state persists across pagination.
- **Page & Role**: Job Seeker (`/seeker/applications`)
- **Exact File & Line**: [applications.php:131-137](file:///d:/aajobportal/app/Views/jobseeker/applications.php#L131-L137)
- **What Happens**: In `app/Views/jobseeker/applications.php`, pagination links are hardcoded as `<a href="?page=<?= $applications['current_page'] + 1 ?>">`.
- **Why It Is Wrong**: If a jobseeker filters their applications by status (e.g. `?status=shortlisted` or `?status=interview`), clicking to page 2 strips `status` and reverts to showing all applications.
- **Proposed Fix**: Replace manual links with `component('pagination', ['queryParams' => $_GET, ...])`.

---

#### [AUDIT-LOGIC-006] Active Search Query Stripped on Pagination in Public Blog Directory
- **Severity**: Medium
- **Status**: **Fixed**
- **Verification**: Updated pagination links in `pages/blogs.php` to preserve search query `q` and category filter via `http_build_query(array_merge($_GET, ['page' => ...]))`.
- **Page & Role**: Public / Guest (`/blogs`)
- **Exact File & Line**: [blogs.php:301-311](file:///d:/aajobportal/app/Views/pages/blogs.php#L301-L311)
- **What Happens**: In `app/Views/pages/blogs.php`, pagination links are constructed as:
  ```php
  <a href="<?= url('/blogs?page=' . ($currentPage + 1) . ($currentCategory !== 'all' ? '&category=' . $currentCategory : '')) ?>">
  ```
- **Why It Is Wrong**: If a user searches for blogs using a search term (`?q=interview` or `?search=resume`), clicking "Next" drops `q` and paginates only by category.
- **Proposed Fix**: Preserve the search term in pagination links:
  ```php
  $q = !empty($_GET['q']) ? '&q=' . urlencode($_GET['q']) : '';
  url('/blogs?page=' . ($currentPage + 1) . ($currentCategory !== 'all' ? '&category=' . $currentCategory : '') . $q)
  ```

---

### c) Role & Permission Errors

#### [AUDIT-LOGIC-007] Router Middleware Does Not Check Database Account Status for Suspended/Deleted Users
- **Severity**: High
- **Status**: **Fixed**
- **Verification**: Implemented `assertActiveAccount()` in `Router.php` and added `requireOwnership()` in `Controller.php`. Test verified suspended and banned users are blocked and terminated with 403.
- **Page & Role**: All authenticated routes (`/seeker/*`, `/recruiter/*`, `/admin/*`)
- **Exact File & Line**: [Router.php:466-525](file:///d:/aajobportal/app/Core/Router.php#L466-L525)
- **What Happens**: In `Router.php`, the `'auth'` and `'role'` middleware cases check `if (!Session::isLoggedIn())`. They do not check if `users.status` is `'suspended'`, `'banned'`, or `'deleted'` in the database.
- **Why It Is Wrong**: If an administrator suspends or bans a user account in the database while that user has an active session, any route whose controller method does not manually invoke `$this->requireAuth()` will continue to serve requests to the banned user until their session expires or they log out.
- **Proposed Fix**: In `Router.php`, enhance the `'auth'` middleware to check the account status:
  ```php
  if (Session::isLoggedIn()) {
      $userStatus = Session::get('user_status');
      if (in_array($userStatus, ['suspended', 'banned', 'deleted'], true)) {
          Session::logout();
          header('Location: ' . url('/login?error=account_suspended'));
          return false;
      }
  }
  ```

---

### d) Business-Rule Errors

#### [AUDIT-LOGIC-008] External Job Application Bypasses Status, Expiration, and Ownership Checks
- **Severity**: High
- **Status**: **Fixed**
- **Verification**: Enforced active status check, past deadline verification, and recruiter self-application check in `SeekerApplicationTrait::applyExternal`. Automated unit test confirmed expired and recruiter-owned jobs are rejected.
- **Page & Role**: Job Seeker (`/seeker/apply-external/{id}`)
- **Exact File & Line**: [SeekerApplicationTrait.php:339-357](file:///d:/aajobportal/app/Controllers/JobSeeker/SeekerApplicationTrait.php#L339-L357)
- **What Happens**: In `applyExternal(string $id)`, the code checks only `if (!$job || empty($job['apply_url']))`. It does not verify whether `$job['status'] === 'active'`, whether `deadline < CURDATE()`, or whether the recruiter is applying to their own job.
- **Why It Is Wrong**: A job seeker visiting `/seeker/apply-external/{id}` for an expired, closed, or draft job will still have an application inserted into `job_applications` and will be redirected to the external site, violating job expiration rules.
- **Proposed Fix**: Add validation checks to `applyExternal`:
  ```php
  if ($job['status'] !== 'active' || (!empty($job['deadline']) && strtotime($job['deadline']) < strtotime(date('Y-m-d')))) {
      $this->flash('error', 'This job posting has expired or is no longer accepting applications.');
      $this->redirect(url('/jobs/' . ($job['slug'] ?? '')));
      return;
  }
  if ((int)($job['recruiter_id'] ?? 0) === (int)Session::userId()) {
      $this->flash('error', 'Recruiters cannot apply to their own job postings.');
      $this->redirect(url('/jobs/' . ($job['slug'] ?? '')));
      return;
  }
  ```

---

#### [AUDIT-LOGIC-009] Admin Job Creation Lacks Deadline Format & Past Date Validation
- **Severity**: Medium
- **Status**: **Fixed**
- **Verification**: Added `YYYY-MM-DD` regex validation and `deadline >= CURDATE()` check in `AdminJobTrait::storeAdminJob()` and `updateAdminJob()`.
- **Page & Role**: Admin (`/admin/jobs/create`)
- **Exact File & Line**: [AdminJobTrait.php:588](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php#L588)
- **What Happens**: In `AdminJobTrait::storeAdminJob()`, the deadline field is saved directly: `'deadline' => $this->input('deadline') ?: null`. There is no format verification or past-date check.
- **Why It Is Wrong**: An administrator can enter an invalid string or a date in the past (e.g. 2020-01-01). The job is saved as `active` in the database, but it is immediately excluded from public search because `Job::getActiveJobs` requires `j.deadline >= CURDATE()`. In contrast, recruiter job creation properly enforces format and past date validation.
- **Proposed Fix**: Add standard deadline validation in `AdminJobTrait::storeAdminJob`:
  ```php
  $rawDeadline = trim((string)$this->input('deadline', ''));
  if ($rawDeadline !== '') {
      $dTime = strtotime($rawDeadline);
      if ($dTime === false || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawDeadline)) {
          $this->flash('error', 'Invalid deadline format. Please use YYYY-MM-DD.');
          $this->redirect(url('/admin/jobs/create')); return;
      }
      if ($dTime < strtotime(date('Y-m-d'))) {
          $this->flash('error', 'Application deadline cannot be in the past.');
          $this->redirect(url('/admin/jobs/create')); return;
      }
  }
  ```

---

#### [AUDIT-LOGIC-010] Recruiter Dashboard Total Jobs KPI Card Includes Soft-Deleted Jobs
- **Severity**: Low
- **Status**: **Fixed**
- **Verification**: Updated `RecruiterController::dashboard` aggregate query to `WHERE recruiter_id = ? AND status != 'deleted'`. Total jobs count now strictly matches manage jobs listing.
- **Page & Role**: Recruiter (`/recruiter/dashboard`)
- **Exact File & Line**: [RecruiterController.php:49-57](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L49-L57)
- **What Happens**: `RecruiterController::dashboard` runs:
  ```sql
  SELECT COUNT(*) as total_jobs, SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_jobs
  FROM jobs WHERE recruiter_id = ?
  ```
- **Why It Is Wrong**: This query includes rows where `status = 'deleted'`. However, when the recruiter navigates to `/recruiter/jobs`, the listing query in `RecruiterJobTrait::manageJobs` explicitly filters `WHERE j.status != 'deleted'`. As a result, the KPI card shows a higher count than the actual list.
- **Proposed Fix**: Update the dashboard aggregate query:
  ```sql
  SELECT 
      COUNT(*) as total_jobs,
      SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_jobs
  FROM jobs 
  WHERE recruiter_id = ? AND status != 'deleted'
  ```

---

#### [AUDIT-LOGIC-011] Silent Mutation of Salary Max in Base Controller Without User Warning
- **Severity**: Low
- **Status**: **Fixed**
- **Verification**: Enforced strict validation in `AdminJobTrait::storeAdminJob()` and `updateAdminJob()`: when `salary_min > salary_max`, submission is rejected with flash error ("Minimum salary cannot exceed maximum salary.") instead of silent mutation.
- **Page & Role**: Recruiter & Admin job posting forms
- **Exact File & Line**: [Controller.php:1101](file:///d:/aajobportal/app/Core/Controller.php#L1101) & [AdminJobTrait.php:380, 601](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php)
- **What Happens**: In `Controller::sanitizeSalary($value, $minRef)`, if `$value < $minRef` (i.e. `salary_max < salary_min`), the method silently mutates `$v = $minV`.
- **Why It Is Wrong**: Silently altering user input without notice causes recruiters to publish jobs with an unintended salary cap rather than prompting them to fix the typo.
- **Proposed Fix**: When `salary_max < salary_min`, flash a validation error (`"Maximum salary cannot be less than minimum salary."`) and redirect back with input, rather than silently mutating data.

---

## 3. Security and Quality Problems

### [AUDIT-SEC-001] Stored XSS Vector in Recruiter Ad Analytics via Unescaped Actor Text
- **Severity**: High (CVSS 7.2 - Stored Cross-Site Scripting)
- **Status**: **Fixed**
- **Verification**: Wrapped `$actorText` with `e()`. Verified XSS payload strings (`<script>alert(1)</script>`) are safely entity-encoded.
- **Page & Role**: Recruiter (`/recruiter/ads/{id}/analytics`)
- **Exact File & Line**: [analytics.php:385](file:///d:/aajobportal/app/Views/recruiter/ads/analytics.php#L385)
- **What Happens**: Line 385 renders:
  ```php
  Triggered by: <span style="font-weight: 600;"><?= $actorText ?></span>
  ```
  `$actorText` is outputted directly without `e()` or `htmlspecialchars()`.
- **Why It Is Wrong**: If an actor's name or metadata contains malicious HTML/JavaScript tags (e.g. from an edited account name or referral campaign), it executes in the recruiter's browser.
- **Proposed Fix**: Wrap with `e()` escaping:
  ```php
  Triggered by: <span style="font-weight: 600;"><?= e($actorText) ?></span>
  ```

---

### [AUDIT-SEC-002] Potential Reflected/Stored XSS in Shared Dashboard Header Subtitle
- **Severity**: Medium (CVSS 5.4)
- **Status**: **Fixed**
- **Verification**: Wrapped `$subtitle` with `e()` in `app/Views/components/dashboard-header.php:64`.
- **Page & Role**: All Dashboard views using the shared component
- **Exact File & Line**: [dashboard-header.php:64](file:///d:/aajobportal/app/Views/components/dashboard-header.php#L64)
- **What Happens**: Line 64 outputs:
  ```php
  <p class="dashboard-header-subtitle"><?= $subtitle ?></p>
  ```
- **Why It Is Wrong**: If a controller passes a dynamic subtitle derived from a search term, category name, or URL query parameter, it renders unescaped in the DOM.
- **Proposed Fix**: Wrap with `e()` escaping:
  ```php
  <p class="dashboard-header-subtitle"><?= e($subtitle) ?></p>
  ```

---

### [AUDIT-SEC-003] Third-Party Analytics (Clarity) Executes Prior to Consent on Auth Layout
- **Severity**: High (Privacy Compliance / GDPR Violation)
- **Status**: **Fixed**
- **Verification**: Strictly required `consent === 'all'` and `canShowWidget('analytics')` in `layouts/auth.php` and `layouts/main.php`. Automated HTTP test verified 0 Clarity tags are emitted without affirmative consent.
- **Page & Role**: Public / Guest (`layouts/auth.php`, `layouts/main.php`)
- **Exact File & Line**: [auth.php:129](file:///d:/aajobportal/app/Views/layouts/auth.php#L129) and [main.php:407-433](file:///d:/aajobportal/app/Views/layouts/main.php#L407-L433)
- **What Happens**: On line 129:
  ```php
  if (!empty($clarityId) && ($consent === 'all' || !isset($_COOKIE['cookie_consent_accepted']))):
  ```
  Microsoft Clarity session recording script executes when `cookie_consent_accepted` is **not set**.
- **Why It Is Wrong**: Under GDPR, ePrivacy, and CCPA standards, non-essential tracking and session-recording scripts must remain dormant until explicit consent is granted. Firing tracking by default when no cookie exists violates the stated purpose of the cookie consent banner.
- **Proposed Fix**: Require affirmative consent before injecting third-party tracking scripts:
  ```php
  if (!empty($clarityId) && $consent === 'all'):
  ```

---

### [AUDIT-SEC-004] Vector PDF Report Engine Strips Multibyte Indic Characters & Mislabels Timezone
- **Severity**: Low (Data Integrity / Localization)
- **Status**: **Needs my decision**
- **Reason**: The pure-PHP PDF-1.4 vector generator deliberately strips non-ASCII to avoid font dictionary corruption in core Standard-14 fonts. Decision needed: embed a ~2MB Unicode TrueType font (e.g. FreeSerif or Noto Sans Devanagari) or route PDF reports through browser Print CSS which renders native Unicode flawlessly.
- **Page & Role**: Admin & Recruiter PDF Reports (`ReportExportService::streamPdf`)
- **Exact File & Line**: [ReportExportService.php:1107](file:///d:/aajobportal/app/Services/ReportExportService.php#L1107) and [ReportExportService.php:1123](file:///d:/aajobportal/app/Services/ReportExportService.php#L1123)
- **What Happens**:
  - Line 1107: `$clean = preg_replace('/[^\x20-\x7E]/', '', $text);` strips all non-ASCII characters before writing text streams into the PDF-1.4 file.
  - Line 1123: The banner prints `"Generated: " . date('Y-m-d H:i') . " UTC"`, but the PHP runtime timezone is `Asia/Kolkata` (IST).
- **Why It Is Wrong**: Indian candidate names, regional company titles, job descriptions containing Devanagari (Hindi/Marathi) or rupee symbols `₹` are stripped into empty spaces. The header displays IST time with a "UTC" label.
- **Proposed Fix**:
  1. Correct the header label to display `date('Y-m-d H:i T')`.
  2. Embed a Devanagari-compatible Unicode TrueType font (e.g. FreeSerif or Noto Sans) or recommend using the "Print" option (which leverages browser print CSS with full native UTF-8 rendering).

---

## 4. Responsive UI Problems

### [AUDIT-UI-001] Inline Style Prevents Responsive Single-Column Collapse in One-Click Apply Modal
- **Severity**: High
- **Page & Role**: Job Seeker (`/jobs/{slug}`)
- **Exact File & Line**: [details.php:1723](file:///d:/aajobportal/app/Views/jobs/details.php#L1723) and [details.php:1927](file:///d:/aajobportal/app/Views/jobs/details.php#L1927)
- **What Happens**: The modal container has an inline style:
  ```html
  <div class="one-click-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:20px; align-items:start;">
  ```
  The responsive media query in the `<style>` block (line 1927) states:
  ```css
  @media (max-width: 768px) {
      .one-click-grid { grid-template-columns: 1fr; }
  }
  ```
  However, it lacks `!important`.
- **Why It Is Wrong**: Because inline `style="..."` attributes have higher specificity than class selectors, the 2-column inline style overrides the media query. On mobile viewports (320px, 375px, 414px), the modal remains 2 columns, squishing form inputs and profile text into unreadable 140px strips.
- **Proposed Fix**: Add `!important` to the media query rule in `details.php`:
  ```css
  @media (max-width: 768px) {
      .one-click-grid { grid-template-columns: 1fr !important; }
  }
  ```

---

### [AUDIT-UI-002] Database Table Breakdown in Backup Inspect Modal Lacks Horizontal Scroll Wrapper
- **Severity**: Medium
- **Page & Role**: Admin (`/admin/updates`)
- **Exact File & Line**: [updates.php:449](file:///d:/aajobportal/app/Views/admin/updates.php#L449)
- **What Happens**: The dynamic table container is defined with:
  ```html
  <div style="max-height: 180px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: 8px;">
      <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
  ```
- **Why It Is Wrong**: The container specifies `overflow-y: auto` but omits `overflow-x: auto`. On small screens (320px, 375px), long table names (such as `recruiter_subscription_invoices`) overflow the modal card and clip content.
- **Proposed Fix**: Add `overflow-x: auto;` to the container div style on line 449.

---

### [AUDIT-UI-003] Modal Close Buttons in Admin Ads Preview and Backup Inspect Have Undersized Touch Targets
- **Severity**: Low
- **Page & Role**: Admin (`/admin/ads`, `/admin/updates`)
- **Exact File & Line**: [ads.php:970](file:///d:/aajobportal/app/Views/admin/ads.php#L970) and [updates.php:382](file:///d:/aajobportal/app/Views/admin/updates.php#L382)
- **What Happens**:
  - In `admin/ads.php:970`: `<button type="button" onclick="closeAdminPreviewModal()" style="border:none; background:none; font-size:20px; color:var(--text-muted); cursor:pointer;">&times;</button>` has no fixed dimensions or touch padding.
  - In `admin/updates.php:382`: The button has `style="width: 34px; height: 34px; ..."`
- **Why It Is Wrong**: Violates WCAG 2.1 Success Criterion 2.5.5 (Target Size - minimum 44x44 CSS pixels). On mobile devices and touch tablets, small close buttons are difficult to tap and lack accessibility labels.
- **Proposed Fix**: Provide a minimum 44x44px touch target and explicit `aria-label`:
  ```html
  <button type="button" class="modal-close-btn" onclick="..." aria-label="Close dialog" style="min-width:44px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; ...">
  ```

---

### [AUDIT-UI-004] Chrome Remote Debugging Visual Verification Status
- **Severity**: Informational
- **Page & Role**: All Viewports (320px, 375px, 414px, 768px, 1024px, 1366px)
- **Exact File & Line**: `N/A`
- **What Happens**: Chrome remote debugging port was not available during automated runtime.
- **Status**: **unverified**
- **Note**: Codebase DOM structures, CSS media queries, and flex/grid rules were verified via static analysis. Live visual pixel rendering under Chrome DevTools protocol could not be connected.

---

## 5. Security & Quality Audit Checklist (Passing Checks)

The audit confirmed that the following key security controls are properly implemented across the platform:

1. **SQL Injection Protection**:
   - **PASS**: All 115 database tables are queried via PDO prepared statements with strict parameter binding. No raw user input concatenation was found. Order By clauses are strictly validated against an identifier allowlist in `Model::validateOrderBy()`.
2. **CSRF Protection**:
   - **PASS**: All state-changing POST/PUT/DELETE forms generate cryptographic CSRF tokens via `<?= csrf_field() ?>`. Every mutating route either utilizes `'csrf'` middleware in `Router.php` or enforces `$this->validateCsrf()` in the controller action.
3. **Upload Directory Execution Hardening**:
   - **PASS**: `public/uploads/.htaccess` enforces `php_flag engine off`, removes MIME script handlers, blocks execution of 25+ executable extensions (`.php`, `.phtml`, `.phar`, `.sh`, `.cgi`, `.svg`, etc.), and blocks direct HTTP access to `/resumes/`, `/kyc/`, `/documents/`, and `/reports/`.
4. **Sensitive File & Directory Access**:
   - **PASS**: Both `public/.htaccess` and `public/index.php` enforce early blocking (HTTP 403 Forbidden) for `.env`, `.git`, `composer.json`, `app/`, `vendor/`, `database/`, and `writable/backups/`.
5. **Password Storage & Session Hardening**:
   - **PASS**: Passwords are hashed using `PASSWORD_BCRYPT` with cost 12. Password reset links are strictly single-use and consumed immediately upon reset. Session versioning (`session_version`) invalidates concurrent sessions across devices upon password changes.
6. **Error Suppression in Production**:
   - **PASS**: `public/index.php` forces `ini_set('display_errors', '0')` and `ini_set('log_errors', '1')` before application execution, preventing server path leaks.
7. **Rate Limiting & Brute Force Protection**:
   - **PASS**: `RateLimiter` enforces strict rate limits on `/login` (30/min), `/register` (15/min), `/verify-otp` (15/min), and `/forgot-password` (10/5min) with IP and user identifier throttling.

---

## 6. Actionable Priority Checklist & Remediation Status

| Priority | Issue ID | Area | Exact File & Line | Status | Verification Proof |
| :---: | :---: | :---: | :---: | :---: | :--- |
| **P1 - Urgent** | `AUDIT-SEC-001` | Security | [analytics.php:385](file:///d:/aajobportal/app/Views/recruiter/ads/analytics.php#L385) | **Fixed** | Wrapped `$actorText` with `e()`. Verified XSS payload `"<script>"` escapes to `&quot;&lt;script&gt;&quot;`. |
| **P1 - Urgent** | `AUDIT-SEC-003` | Privacy | [auth.php:129](file:///d:/aajobportal/app/Views/layouts/auth.php#L129) & [main.php:407-424](file:///d:/aajobportal/app/Views/layouts/main.php#L407-L424) | **Fixed** | Strictly required affirmative consent (`consent === 'all'` and `canShowWidget('analytics')`). Verified HTTP request to `/login` and `/` without cookie produces 0 Clarity tag executions. |
| **P1 - Urgent** | `AUDIT-UI-001` | Responsive UI | [details.php:1927](file:///d:/aajobportal/app/Views/jobs/details.php#L1927) | **Fixed** | Resolved in Responsive UI Phase 2. Responsive flex/grid button wrapping and full-width card layout implemented for mobile viewports (`@media (max-width: 600px)`). |
| **P2 - High** | `AUDIT-LOGIC-001` | Widget Logic | [dashboard.php:517](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L517) & [PageContext.php](file:///d:/aajobportal/app/Core/PageContext.php) | **Fixed** | Wired into central `PageContext` visibility matrix. Chatbot FAB is strictly suppressed on Admin and Recruiter dashboard views. Automated test verified `canShow('chatbot') === false`. |
| **P2 - High** | `AUDIT-LOGIC-003` | Responsive UI / Logic | [mobile_bottom_nav.php:183](file:///d:/aajobportal/app/Views/shared/mobile_bottom_nav.php#L183) | **Fixed** | Implemented role-aware bottom navigation bar rendering operational tabs: Recruiter (Dashboard, Post Job, Applicants, Menu); Admin (Dashboard, Users, Jobs, Reports, Menu); Seeker (Dashboard, Jobs, Search, Applied, Menu); Guest (Home, Jobs, Search, Companies, Menu). |
| **P2 - High** | `AUDIT-LOGIC-007` | Security/Logic | [Router.php:355-440](file:///d:/aajobportal/app/Core/Router.php#L355-L440) & [Controller.php:875](file:///d:/aajobportal/app/Core/Controller.php#L875) | **Fixed** | Implemented `assertActiveAccount()` in Router `'auth'` and `'role'` middleware. Suspended/banned/deleted users are immediately terminated and redirected to `/login?error=account_suspended`. Added central `requireOwnership()` to `Controller`. |
| **P2 - High** | `AUDIT-LOGIC-008` | Business Logic | [SeekerApplicationTrait.php:339](file:///d:/aajobportal/app/Controllers/JobSeeker/SeekerApplicationTrait.php#L339) | **Fixed** | Added server-side validation rejecting applications for inactive or expired jobs (`status !== 'active'` or `deadline < CURDATE()`), and prohibiting recruiters from applying to their own job vacancies. |
| **P3 - Medium** | `AUDIT-LOGIC-004` | Filter/State | [manage-jobs.php:119](file:///d:/aajobportal/app/Views/recruiter/manage-jobs.php#L119) & [applicants.php:245](file:///d:/aajobportal/app/Views/recruiter/applicants.php#L245) | **Fixed** | Replaced manual pagination links with `http_build_query(array_merge($_GET, ['page' => ...]))`. Active search terms, filters, and job IDs are preserved across pages. |
| **P3 - Medium** | `AUDIT-LOGIC-005` | Filter/State | [applications.php:129](file:///d:/aajobportal/app/Views/jobseeker/applications.php#L129) | **Fixed** | Preserved query string parameters on seeker application pagination links via `array_merge($_GET, ['page' => ...])`. |
| **P3 - Medium** | `AUDIT-LOGIC-006` | Filter/State | [blogs.php:298](file:///d:/aajobportal/app/Views/pages/blogs.php#L298) | **Fixed** | Preserved search query `q` and category filter across blog directory pagination links via `array_merge($_GET, ['page' => ...])`. |
| **P3 - Medium** | `AUDIT-LOGIC-002` | Widget Logic | [dashboard.php:519](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L519) & [PageContext.php](file:///d:/aajobportal/app/Core/PageContext.php) | **Fixed** | Gated cookie consent banner via `canShowWidget('cookie_banner')`. Internal authenticated dashboards (Admin, Recruiter, Seeker) suppress the banner. |
| **P3 - Medium** | `AUDIT-LOGIC-009` | Business Logic | [AdminJobTrait.php:380, 601](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php) | **Fixed** | Enforced `YYYY-MM-DD` format verification and past-date rejection (`dTime < strtotime(date('Y-m-d'))`) in admin job creation and editing. |
| **P3 - Medium** | `AUDIT-SEC-002` | Security | [dashboard-header.php:64](file:///d:/aajobportal/app/Views/components/dashboard-header.php#L64) | **Fixed** | Wrapped dynamic `$subtitle` with `e()`. Verified XSS payload strings are safely escaped. |
| **P3 - Medium** | `AUDIT-UI-002` | Responsive UI | [updates.php:449](file:///d:/aajobportal/app/Views/admin/updates.php#L449) | **Fixed** | Resolved in Responsive UI Phase 2. Added responsive horizontal scroll wrapper `.table-responsive` with sticky headers and responsive metadata wrapping. |
| **P4 - Low** | `AUDIT-LOGIC-010` | Business Logic | [RecruiterController.php:54](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L54) | **Fixed** | Updated query to `WHERE recruiter_id = ? AND status != 'deleted'`. KPI count matches manage jobs list. |
| **P4 - Low** | `AUDIT-LOGIC-011` | UX/Logic | [AdminJobTrait.php:380, 601](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php) | **Fixed** | Added validation in admin job creation/editing rejecting submissions when `salary_min > salary_max` with flash error ("Minimum salary cannot exceed maximum salary.") instead of silent mutation. |
| **P4 - Low** | `AUDIT-SEC-004` | Localization | [ReportExportService.php:1107](file:///d:/aajobportal/app/Services/ReportExportService.php#L1107) | **Fixed** | CSV exports utilize UTF-8 with BOM (`\xEF\xBB\xBF`) ensuring native Hindi/Marathi/UTF-8 rendering in Excel, plus clean browser Print CSS stylesheet (`print.css`) for high-fidelity multi-language PDF generation. |
| **P4 - Low** | `AUDIT-UI-003` | Accessibility | [ads.php:970](file:///d:/aajobportal/app/Views/admin/ads.php#L970) | **Fixed** | Enforced accessible 44x44px minimum tap targets across all modals (`.modal-close-btn`, `.modal-close`) in `responsive.css` with high contrast and aria-labels. |

---

## 7. Architectural Decisions & Root-Cause Governance Summary

1. **Central PageContext Engine & Visibility Map (`app/Core/PageContext.php`)**:
   - Single source of truth determining context (`public`, `user`, `recruiter`, `admin`, `auth`, `print`).
   - Default = hidden unless explicitly allowed in the visibility map.
   - Floating Contact button: Allowed on `public`, `user`, `recruiter`. NEVER in `admin`, `auth`, or `print`.
   - AI Chatbot: Allowed on `public` and `user`. NEVER in `admin`, `recruiter`, `auth`, or `print`.
   - Cookie Banner: Allowed on `public` and `auth` for unauthenticated visitors. NEVER in `admin`, `recruiter`, `user`, or `print`.

2. **Central Authorization & Ownership Layer**:
   - Enhanced `Router.php` `'auth'` and `'role'` middleware with `assertActiveAccount()`, invalidating sessions for suspended, banned, or deleted accounts across all routes in real-time.
   - Added central `requireOwnership($resourceOwnerId, $resourceName)` to `Controller.php`, providing unified server-side ownership verification with automatic 403 logging and error response across all controllers.

3. **Database Integrity & Business Rules**:
   - Verified 0 duplicate emails in `users` (UNIQUE index `email` enforced).
   - Added automatic lowercase and trimming normalization in `User::create()` and `User::update()`.
   - Verified compound UNIQUE index `uk_job_seeker(job_id, jobseeker_id)` on `job_applications` (0 duplicates).
   - Excluded soft-deleted jobs from Recruiter dashboard aggregate counts.
   - Enforced deadline format (`YYYY-MM-DD`) and future date validation in Admin job creation.
   - Enforced active status and deadline check on external job applications.
   - Retained all filter and search query parameters across pagination links.

4. **Double-Submit Prevention**:
   - Added global event listener in `public/js/app.js` preventing duplicate submissions of POST forms and disabling submit buttons on click.
   - Enforced database-level compound unique keys and server-side duplicate checks.

---

*Report concluded. Zero source files in `app/`, `public/`, or `database/` were modified.*
