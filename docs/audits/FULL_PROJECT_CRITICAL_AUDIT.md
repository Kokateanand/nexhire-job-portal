# FULL PROJECT CRITICAL AUDIT REPORT — NEXHIRE JOB PORTAL
**Document Target:** Complete Software Architecture, Security, Database, Performance, UI/UX, QA & Code Quality Audit  
**Audit Conducted by:** Senior Software Architect, Lead Cybersecurity Auditor, Penetration-Testing Specialist & Principal QA Engineer  
**Date of Audit:** September 8, 2026  
**Audited Target Path:** `d:\aajobportal`  
**Overall System Condition Score:** **4.8 / 10 (CRITICAL RISKS PRESENT — NOT PRODUCTION READY)**

---

## TABLE OF CONTENTS
1. [Complete Project Scan & Codebase Inventory](#1-complete-project-scan--codebase-inventory)
2. [Security Audit](#2-security-audit)
3. [Database & Query Architecture Audit](#3-database--query-architecture-audit)
4. [Performance & Scalability Audit](#4-performance--scalability-audit)
5. [UI/UX & Design System Criticism](#5-uiux--design-system-criticism)
6. [Responsive Design & Mobile Viewport Audit](#6-responsive-design--mobile-viewport-audit)
7. [Accessibility (a11y) Audit](#7-accessibility-a11y-audit)
8. [Code Quality & Maintainability Audit](#8-code-quality--maintainability-audit)
9. [Architecture & Design Pattern Audit](#9-architecture--design-pattern-audit)
10. [Bug Hunting & QA Edge-Case Failures](#10-bug-hunting--qa-edge-case-failures)
11. [Input Validation & Sanitization Audit](#11-input-validation--sanitization-audit)
12. [Error Handling, Logging & Debug Exposure](#12-error-handling-logging--debug-exposure)
13. [SEO, Web Quality & Canonical Handling](#13-seo-web-quality--canonical-handling)
14. [Data Privacy & Regulatory Exposure](#14-data-privacy--regulatory-exposure)
15. [Business Logic Flaws](#15-business-logic-flaws)
16. [Speed & Optimization Recommendations](#16-speed--optimization-recommendations)
17. [Project Structure & Deployment Flaws](#17-project-structure--deployment-flaws)
18. [Security Threat Model](#18-security-threat-model)
19. [Consolidated Structured Findings](#19-consolidated-structured-findings)
20. [Executive Summary & Final Scorecard](#20-executive-summary--final-scorecard)
21. [Priority Fix Plan (Phases 1 to 4)](#21-priority-fix-plan-phases-1-to-4)
22. [Top 10 Things That Must Be Fixed First](#22-top-10-things-that-must-be-fixed-first)

---

# 1. COMPLETE PROJECT SCAN & CODEBASE INVENTORY

### Technical Stack Identified:
- **Backend Language:** PHP 8.2+ / 8.3 (Custom homegrown MVC framework, no modern framework foundation like Laravel or Symfony).
- **Package Management:** **None for PHP**. No `composer.json` exists. All classes are manually pulled in via hardcoded `require_once` statements and dynamic `glob()` inclusions in [index.php](file:///d:/aajobportal/public/index.php#L26-L49). Node.js (`package.json`) exists only for Playwright testing.
- **Web Server Configuration:** Apache `.htaccess` with URL rewriting into `/public/index.php`.
- **Database:** MySQL / MariaDB (PDO driver, `utf8mb4` charset).
- **Caching & Clustering:** Optional Redis client wrapper ([RedisClient.php](file:///d:/aajobportal/app/Core/RedisClient.php)) with fallback to file-based JSON caching.
- **Frontend:** Vanilla JavaScript, custom CSS tokens ([style.css](file:///d:/aajobportal/public/css/style.css), [responsive.css](file:///d:/aajobportal/public/css/responsive.css), [dashboard.css](file:///d:/aajobportal/public/css/dashboard.css)), FontAwesome 6.5, Google Fonts (Inter, Outfit), and PeerJS for WebRTC video calling.

### Metrics & Distribution:
- **Total Controllers:** 19 controllers located in `app/Controllers`.
  - [AdminController.php](file:///d:/aajobportal/app/Controllers/AdminController.php): **6,388 lines (293 KB)** — Extreme God Controller.
  - [RecruiterController.php](file:///d:/aajobportal/app/Controllers/RecruiterController.php): **2,352 lines (110 KB)**.
  - [AIController.php](file:///d:/aajobportal/app/Controllers/AIController.php): **2,214 lines (102 KB)**.
  - [JobSeekerController.php](file:///d:/aajobportal/app/Controllers/JobSeekerController.php): **970 lines (43 KB)**.
  - [AuthController.php](file:///d:/aajobportal/app/Controllers/AuthController.php): **929 lines (38 KB)**.
- **Total Core Framework Classes:** 17 classes located in `app/Core`.
  - [helpers.php](file:///d:/aajobportal/app/Core/helpers.php): **1,502 lines (66.5 KB)** of monolithic global helper functions.
- **Total Models:** Only 6 active model classes in `app/Models` ([Application.php](file:///d:/aajobportal/app/Models/Application.php), [Company.php](file:///d:/aajobportal/app/Models/Company.php), [Job.php](file:///d:/aajobportal/app/Models/Job.php), [OTP.php](file:///d:/aajobportal/app/Models/OTP.php), [Profile.php](file:///d:/aajobportal/app/Models/Profile.php), [User.php](file:///d:/aajobportal/app/Models/User.php)). The remaining 57 database tables are accessed via raw SQL strings directly inside Controller methods.
- **Total Database Tables:** 63 tables defined across `database/schema.sql` and ad-hoc migration scripts.
- **Routes:** 565 lines defining 227+ POST routes and 140+ GET routes inside a single monolithic [routes.php](file:///d:/aajobportal/app/Config/routes.php).
- **Root Directory Clutter:** 24 loose `migrate_*.php` files, 3 executable cron scripts, and test files sitting directly inside the project root alongside web server configuration.

---

# 2. SECURITY AUDIT

## 2.1 Authentication Vulnerabilities

### A. Fake CAPTCHA Bypass (Speed-Only Check)
- **File:** [AuthController.php:912-927](file:///d:/aajobportal/app/Controllers/AuthController.php#L912-L927)
- **Code:**
  ```php
  public function verifyCaptcha(): void {
      if (!$this->validateCsrf()) { ... }
      $loadedAt = Session::get('login_page_loaded_at');
      if ($loadedAt && (time() - $loadedAt) < 2) {
          $this->json(['error' => 'Bot activity detected (too fast)'], 400);
          return;
      }
      Session::set('captcha_passed', true);
      $this->json(['success' => true]);
  }
  ```
- **Flaw:** There is no actual CAPTCHA engine (no Google reCAPTCHA, Cloudflare Turnstile, hCaptcha, or mathematical challenge). Any script or attacker simply sends an initial request, pauses for 2.1 seconds, calls `POST /api/captcha/verify`, and receives an authorized `captcha_passed = true` session token. This gives an illusory sense of security while providing zero defense against credential stuffing.

### B. Dev OTP Leaked to Screen in View Template
- **Files:** [AuthController.php:83, 293, 715, 755](file:///d:/aajobportal/app/Controllers/AuthController.php#L293) and [otp-verify.php:13-16](file:///d:/aajobportal/app/Views/auth/otp-verify.php#L13-L16)
- **Code:**
  ```php
  <?php if (defined('APP_DEBUG') && APP_DEBUG === true && !empty($dev_otp)): ?>
      <span><strong>Dev Mode OTP:</strong> <?= e($dev_otp) ?></span>
  <?php endif; ?>
  ```
- **Flaw:** Because `.env` defaults to `APP_DEBUG=true` in the project repository, whenever a user triggers registration or password reset, the 6-digit OTP is directly displayed on the public HTML verification screen. Any unauthorized individual can register with an arbitrary email address or reset another user's password without having access to their inbox.

### C. Password Reset Does Not Invalidate Existing Sessions
- **File:** [AuthController.php:778-813](file:///d:/aajobportal/app/Controllers/AuthController.php#L778-L813)
- **Flaw:** When `resetPassword()` completes, it updates the password hash in the database and clears the temporary reset session keys. However, it does not rotate or invalidate active session records or tokens stored in Redis or the file-based session handler. An attacker who has hijacked a session or is actively logged in retains full access even after the legitimate user resets their password.

### D. Missing Rate Limiting and Attempt Lockout on Two-Factor Authentication (TOTP)
- **File:** [AuthController.php:152-175](file:///d:/aajobportal/app/Controllers/AuthController.php#L152-L175)
- **Flaw:** `verify2FA()` performs `TwoFactorService::verifyCode()` with zero brute-force throttling. Standard TOTP allows 1,000,000 combinations. With a 30-second window discrepancy (allowing codes within $\pm 30$ seconds), 3 codes are valid at any moment. Without rate limiting or session destruction after 5 failed attempts, an attacker with valid primary credentials can brute-force the 6-digit code via automated multithreaded requests.

---

## 2.2 Authorization & Access Control (IDOR & Privilege Escalation)

### A. Guest Panelist Session Role Escalation & Account Hijack
- **File:** [InterviewController.php:7-28](file:///d:/aajobportal/app/Controllers/InterviewController.php#L7-L28)
- **Code:**
  ```php
  public function __construct() {
      $panelToken = trim($_GET['panel_token'] ?? '');
      if (!Session::has('user_id') && !empty($panelToken)) {
          ...
          Session::set('user_id', 0 - (int)$panelist['id']);
          Session::set('user_name', $panelist['name']);
          Session::set('user_email', $panelist['email']);
          Session::set('user_role', 'recruiter');
          Session::set('role', 'recruiter');
          Session::set('is_panelist', true);
          return;
      }
  }
  ```
- **Flaw:** When an external user visits an interview link with a `panel_token` parameter, the constructor mutates the active browser session, assigning `user_role = 'recruiter'`. Because PHP sessions persist across requests, navigating away from the interview room leaves the user with a session claiming recruiter privileges. Furthermore, setting `user_id` to a negative integer (`0 - id`) causes subsequent SQL queries (e.g. `SELECT ... WHERE user_id = ?`) to execute with negative IDs or trigger fatal errors.

### B. Broken Authorization in Talent Search Resume Downloads
- **Files:** [PageController.php:336-351](file:///d:/aajobportal/app/Controllers/PageController.php#L336-L351) vs [talent-search.php:112-114](file:///d:/aajobportal/app/Views/recruiter/talent-search.php#L112-L114)
- **Code in PageController:**
  ```php
  $stmt = $db->prepare("
      SELECT a.id FROM job_applications a
      JOIN jobs j ON a.job_id = j.id
      JOIN jobseeker_profiles p ON a.jobseeker_id = p.user_id
      WHERE j.recruiter_id = :rec_id 
        AND (p.resume_path LIKE :file OR a.resume_path LIKE :file2)
      LIMIT 1
  ");
  ```
- **Flaw:** The download endpoint strictly requires that the requested resume belongs to a candidate who has *already applied* to a job posted by that recruiter. However, the Recruiter Talent Search feature displays candidates who have public profiles but have *not* applied to that recruiter's specific listings. When a recruiter clicks "Resume" from Talent Search, `PageController::downloadResume()` aborts with an "Access denied" error. The authorization logic does not account for candidate discoverability in employer search workflows.

### C. Arbitrary Messaging Without Role or Application Verification
- **File:** [MessageController.php:104-152](file:///d:/aajobportal/app/Controllers/MessageController.php#L104-L152)
- **Flaw:** `startConversation()` allows any user to pass arbitrary `seeker_id` and `recruiter_id` integers. The backend does not verify:
  1. That the target `recruiter_id` is actually an authorized employer.
  2. That the seeker has an active job application with that recruiter.
  3. That the sender is not a suspended user (uses `requireLogin()` instead of `requireAuth()`).
  Any user can open message threads with arbitrary user IDs across the system, enabling spam and harassment.

### D. Zero-Admin Lockout in User Role Management
- **File:** [AdminController.php:133-138](file:///d:/aajobportal/app/Controllers/AdminController.php#L133-L138)
- **Flaw:** In `updateUserStatus()`, an administrator can update the role of any user to `jobseeker` or `recruiter`. The code does not check if the user being demoted is the current administrator or the *last remaining administrator* in the database. An admin can accidentally demote themselves or all admin accounts, permanently locking all personnel out of the `/admin` portal.

---

## 2.3 Injection Vulnerabilities

### A. Ineffective Homegrown Regex XSS Filter
- **File:** [Controller.php:146-156](file:///d:/aajobportal/app/Core/Controller.php#L146-L156)
- **Code:**
  ```php
  if ($allowHtml) {
      $value = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', "", $value);
      $value = preg_replace('/href\s*=\s*"\s*javascript:[^"]*"/i', 'href="#"', $value);
      $value = preg_replace('/href\s*=\s*\'\s*javascript:[^\']*\'/i', 'href="#"', $value);
      $value = preg_replace('/on\w+\s*=\s*"[^"]*"/i', '', $value);
      $value = preg_replace('/on\w+\s*=\s*\'[^\']*\'/i', '', $value);
      return $value;
  }
  ```
- **Flaw:** This custom sanitizer is vulnerable to standard filter bypasses:
  1. Unquoted event handlers: `<img src=x onerror=alert(1)>`.
  2. Nested tags: `<scr<script>ipt>alert(1)</script>`.
  3. Non-script elements executing code: `<svg onload=alert(1)>`, `<iframe src="javascript:alert(1)">`, `<object data="data:text/html,...">`.
  4. HTML entity obfuscation: `<a href="jav&#x09;ascript:alert(1)">`.
  Any rich-text input (job descriptions, requirements, company descriptions, blog bodies) that passes `$allowHtml = true` is vulnerable to Stored Cross-Site Scripting (XSS).

### B. Fulltext Search Column List Mismatch SQL Error
- **File:** [Job.php:20](file:///d:/aajobportal/app/Models/Job.php#L20) vs [schema.sql:188](file:///d:/aajobportal/database/schema.sql#L188)
- **Code in Model:**
  ```php
  $conditions[] = "(MATCH(j.title, j.description, j.location_text) AGAINST(:search_ft IN BOOLEAN MODE) OR j.title LIKE :search OR c.name LIKE :search2)";
  ```
- **Code in Schema:**
  ```sql
  FULLTEXT KEY `ft_search` (`title`,`description`,`requirements`)
  ```
- **Flaw:** In MySQL, the column list inside `MATCH(...)` must match a composite `FULLTEXT` index definition. Because the index is defined on `(title, description, requirements)` while the query specifies `(title, description, location_text)`, MySQL returns error `1191: Can't find FULLTEXT index matching the column list`. If MySQL fulltext error handling fails, the query falls back to un-indexed `LIKE` searches across multiple tables.

---

## 2.4 CSRF (Cross-Site Request Forgery)

### A. State Changes on HTTP GET Requests
- **File:** [routes.php:58, 63](file:///d:/aajobportal/app/Config/routes.php#L58-L63)
- **Routes:**
  - `GET /logout` -> `AuthController::logout`
  - `GET /resend-otp` -> `AuthController::resendOtp`
- **Flaw:** Logout and OTP resending occur over unvalidated GET requests. An attacker can embed `<img src="https://job.ansoftio.com/logout">` or `<img src="https://job.ansoftio.com/resend-otp">` on an external page or community forum to forcibly log users out or flood target emails with OTP notifications.

### B. Critical POST Routes Missing CSRF Tokens
- **Routes Identified:**
  - `POST /notifications/dismiss/{id}` ([NotificationController.php:48](file:///d:/aajobportal/app/Controllers/NotificationController.php#L48))
  - `POST /interview/room/{token}/heartbeat` ([InterviewController.php:205](file:///d:/aajobportal/app/Controllers/InterviewController.php#L205))
  - `POST /interview/room/{token}/leave` ([InterviewController.php:258](file:///d:/aajobportal/app/Controllers/InterviewController.php#L258))
  - `POST /interview/room/{token}/notes` ([InterviewController.php:310](file:///d:/aajobportal/app/Controllers/InterviewController.php#L310))
  - `POST /interview/room/{token}/invite-panelist` ([InterviewController.php:365](file:///d:/aajobportal/app/Controllers/InterviewController.php#L365))
  - `POST /interview/room/{token}/end-meeting` ([InterviewController.php:412](file:///d:/aajobportal/app/Controllers/InterviewController.php#L412))
- **Flaw:** None of these endpoints invoke `$this->validateCsrf()`. An external site can forge requests to modify interview notes, terminate active interviews, or add arbitrary panelists.

---

## 2.5 File Upload & Storage Security

### A. Confidential KYC and Legal Verification Documents in Public Web Root
- **File:** [helpers.php:278-282](file:///d:/aajobportal/app/Core/helpers.php#L278-L282)
- **Code:**
  ```php
  if (trim($destination, '/') === 'resumes') {
      $baseUploadDir = ROOT_PATH . '/writable/uploads';
  } else {
      $baseUploadDir = UPLOAD_PATH; // Maps to /public/uploads
  }
  ```
- **Flaw:** While resumes are routed to `writable/uploads`, company registration documents, GST certificates, PAN cards, owner government IDs, and application screenshots are stored in `public/uploads/documents/owner/` and `public/uploads/documents/company/`. Because this is inside the public webroot (`public/`), anyone who knows or enumerates the filename can download sensitive identity and business documents directly without authentication.

### B. Remote Code Execution via Admin ZIP System Update
- **File:** [AdminController.php:5726-5736](file:///d:/aajobportal/app/Controllers/AdminController.php#L5726-L5736)
- **Code:**
  ```php
  $extracted = $zip->extractTo(ROOT_PATH);
  ```
- **Flaw:** The `systemUpdate` function accepts an uploaded `.zip` file from the admin panel and extracts it directly into `ROOT_PATH`. Although it checks for `..` in paths, it performs **no cryptographic signature verification, no hash validation, and no package integrity checking**. Any administrator account (or compromised admin session) can upload a zip file that replaces existing core files (`app/Core/App.php`, `public/index.php`) with arbitrary code, resulting in instant Remote Code Execution (RCE).

---

## 2.6 Secrets Management & Environmental Exposure

### A. Plaintext Production Credentials Committed to Version Control
- **File:** [hostinger_env.env](file:///d:/aajobportal/hostinger_env.env#L8-L17)
- **Findings:**
  - Live production database credentials (`DB_USER`, `DB_NAME`, `DB_PASS`) are stored in plaintext.
  - Live production domain (`job.ansoftio.com`) is exposed.
  - Default static application key (`APP_KEY = nexhire_secret_key_32_chars_long`) is identical across `.env`, `.env.example`, and `hostinger_env.env`.
  - Scraper secret token (`SCRAPER_CRON_TOKEN = nexhire_scraper_secret_token`) is hardcoded to a predictable default.

### B. Unencrypted SMTP Password in Database While `.env` Settings Are Ignored
- **File:** [Mailer.php:176-180](file:///d:/aajobportal/app/Core/Mailer.php#L176-L180)
- **Code:**
  ```php
  $host = getSetting('smtp_host', 'smtp.gmail.com');
  $port = (int) getSetting('smtp_port', '587');
  $username = getSetting('smtp_username', '');
  $password = getSetting('smtp_password', '');
  ```
- **Flaw:** `Mailer.php` does not read `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, or `MAIL_PASSWORD` from `.env`. Instead, it fetches them from the `site_settings` database table, where the SMTP password is stored in **plaintext**. If the database is compromised, the third-party email account credentials are immediately exposed.

---

## 2.7 Security Headers & Network Security

### A. Weak Content-Security-Policy (CSP) with `unsafe-inline`
- **File:** [App.php:57](file:///d:/aajobportal/app/Core/App.php#L57)
- **Header:**
  ```http
  Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net ...; style-src 'self' 'unsafe-inline' ...
  ```
- **Flaw:** Allowing `'unsafe-inline'` in `script-src` negates modern CSP defenses against Cross-Site Scripting (XSS). An attacker who injects a payload into a job posting or review can execute arbitrary JavaScript.

### B. TLS Peer Verification Disabled in Scrapers and HTTP Requests
- **Files:** [JobScraper.php:424, 443](file:///d:/aajobportal/app/Core/JobScraper.php#L424) and [process_bulk_imports.php:211](file:///d:/aajobportal/process_bulk_imports.php#L211)
- **Code:**
  ```php
  CURLOPT_SSL_VERIFYPEER => false,
  'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
  ```
- **Flaw:** SSL certificate verification is explicitly turned off on outgoing HTTP requests. Outgoing scraping requests and job imports are vulnerable to Man-In-The-Middle (MITM) attacks and DNS spoofing.

### C. Incomplete SSRF Protection in Bulk Importer
- **File:** [process_bulk_imports.php:197-202](file:///d:/aajobportal/process_bulk_imports.php#L197-L202)
- **Flaw:** The IP filter checks `127.*`, `10.*`, `172.16-31.*`, and `192.168.*`. It **fails to block `169.254.0.0/16`** (the link-local cloud metadata service IP, e.g. `http://169.254.169.254/latest/meta-data/` on AWS, GCP, and DigitalOcean). Furthermore, `CURLOPT_FOLLOWLOCATION` is set to `true` with no per-redirect IP validation hook, allowing an external URL to 302-redirect cURL back to internal localhost ports.

---

# 3. DATABASE & QUERY ARCHITECTURE AUDIT

## 3.1 Two Conflicting, Disconnected Migration Systems
The repository contains two separate migration tracking systems that operate independently:
1. **CLI System ([database/migrate.php](file:///d:/aajobportal/database/migrate.php)):**
   - Tracks migrations in table `migration_history` (`id`, `migration`, `batch`, `executed_at`).
   - Looks for structured PHP classes inside `database/migrations/*.php`.
2. **Admin Web System ([AdminController.php:5255-5275](file:///d:/aajobportal/app/Controllers/AdminController.php#L5255-L5275)):**
   - Tracks migrations in table `migrations` (`id`, `migration`, `executed_at`).
   - Scans the root directory for procedural scripts matching `ROOT_PATH/migrate_*.php`.

Neither system coordinates with the other. A migration executed via the CLI runner is not recognized by the Admin maintenance panel, and vice versa.

## 3.2 Out-of-Sync Database Schema Dumps
- **Problem:** [database/schema.sql](file:///d:/aajobportal/database/schema.sql) and [hostinger_ready_database.sql](file:///d:/aajobportal/database/hostinger_ready_database.sql) represent an earlier state of the database.
- **Evidence:** The `jobs` table in `schema.sql` lacks columns `state_id`, `district_id`, `taluka_id`, and `village_id`. However, [RecruiterController.php:635-638](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L635-L638) and [Job.php:33-38](file:///d:/aajobportal/app/Models/Job.php#L33-L38) reference these columns directly.
- **Impact:** Following the setup instructions in [HOSTINGER_GUIDE.md](file:///d:/aajobportal/HOSTINGER_GUIDE.md) (importing `schema.sql`) produces a broken database where job postings and searches fail with SQL exceptions (`Column not found: 1054 Unknown column 'state_id'`).

## 3.3 Missing Foreign Keys & Data Integrity
Across the 63 tables in the database:
- `career_portals`, `companies`, `conversations`, `messages`, `screening_questions`, `screening_answers`, `skill_assessments`, `assessment_attempts`, `job_alerts`, and `chatbot_feedback` contain **zero foreign key constraints**.
- Deleting a job from the database leaves screening questions and applicant answers orphaned.
- Deleting a user account leaves active rows in `job_alerts`, causing the email cron to continue sending alerts to deleted accounts.

## 3.4 Inefficient Subqueries in Core Application Lists
- **File:** [Application.php:30-33, 58-61](file:///d:/aajobportal/app/Models/Application.php#L30-L33)
- **Query:**
  ```sql
  LEFT JOIN (
      SELECT * FROM interview_schedules 
      WHERE id IN (SELECT MAX(id) FROM interview_schedules GROUP BY application_id)
  ) i ON a.id = i.application_id
  ```
- **Impact:** On every page load of the candidate's applied jobs and the recruiter's applicant management dashboard, MySQL executes an un-indexed grouped subquery across all rows in `interview_schedules` to materialize a temporary derived table. As applicant and interview volume grows, query execution time degrades significantly.

## 3.5 String Binding on SQL `LIMIT` under Native Prepared Statements
- **File:** [Company.php:98](file:///d:/aajobportal/app/Models/Company.php#L98)
- **Code:**
  ```php
  return $this->query("SELECT * FROM companies WHERE is_verified = 1 AND status = 'active' ORDER BY name ASC LIMIT :limit", ['limit' => $limit]);
  ```
- **Flaw:** In [database.php:52](file:///d:/aajobportal/app/Config/database.php#L52), `PDO::ATTR_EMULATE_PREPARES` is set to `false` (native prepared statements). Passing `['limit' => $limit]` binds the value as a string (`'20'`). MySQL syntax forbids quoted strings in `LIMIT` clauses under native prepare mode, resulting in a fatal SQL syntax error.

---

# 4. PERFORMANCE & SCALABILITY AUDIT

## 4.1 Real-Time Sync Polling Denial of Service (DDoS) on Database
- **Files:** [NotificationController.php:142-250](file:///d:/aajobportal/app/Controllers/NotificationController.php#L142-L250) and [notification-dropdown.php:153](file:///d:/aajobportal/app/Views/components/notification-dropdown.php#L153)
- **Mechanism:** Every active user browser sends an HTTP POST request to `/notifications/sync` every 15 seconds (configurable down to 5 seconds).
- **Workload Per Request:**
  - `SELECT id, role, status FROM users WHERE id = ?`
  - `SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0`
  - `SELECT * FROM notifications WHERE user_id = ? AND id > ? ORDER BY id DESC LIMIT 10`
  - For Recruiters: A 3-table aggregation (`COUNT(DISTINCT j.id)`, `SUM(...)`, `COUNT(DISTINCT a.id)`), a KYC status join, and a 4-table join on `job_applications`, `jobs`, `users`, and `jobseeker_profiles`.
  - For Admins: Aggregated counts across the `users`, `jobs`, and `job_applications` tables.
- **Scalability Calculation:**
  - With **1,000 active users**: $\frac{1000 \text{ requests}}{15 \text{ seconds}} \approx 66.7 \text{ requests/sec}$.
  - Each request runs 4–6 complex queries $\implies$ **260 to 400 heavy database queries per second** purely to update notification badges and dashboard KPI counters.
  - At **5,000 active users**: Over **1,500 queries/sec**, which will exhaust MySQL connections and cause database lockups.

## 4.2 In-Memory Database Backup & Export Crashing on Large Datasets
- **Files:** [AdminController.php:5438-5450](file:///d:/aajobportal/app/Controllers/AdminController.php#L5438-L5450) and [BackupManager.php:60-91](file:///d:/aajobportal/app/Core/BackupManager.php#L60-L91)
- **Code:**
  ```php
  $rows = $db->query("SELECT * FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
  ...
  $content = implode("\n", $output);
  file_put_contents($filepath, $content);
  ```
- **Flaw:** The database export and backup functions load all rows from every table into PHP memory at once using `fetchAll(PDO::FETCH_ASSOC)`, build the full SQL dump in memory, and then output or save it. On a live database with large tables (`activity_log`, `job_applications`, `users`), this approach exceeds the PHP `memory_limit` and throws `Fatal error: Allowed memory size exhausted`.

## 4.3 Synchronous 25-Second External AI Calls Blocking Web Workers
- **File:** [AIController.php:1093-1110](file:///d:/aajobportal/app/Controllers/AIController.php#L1093-L1110)
- **Flaw:** When parsing resumes, the system loads the entire PDF into memory, base64-encodes it, and performs a synchronous HTTP POST request to Google's Gemini API with a **25-second timeout** (`file_get_contents` over HTTP context) within the user's web request thread. While waiting, the web server (PHP-FPM) worker thread remains blocked. A small number of concurrent resume uploads will exhaust the web server worker pool, preventing other users from accessing the site.

## 4.4 Unindexed Search in Government Jobs & Salary Insights
- **File:** [PageController.php:250](file:///d:/aajobportal/app/Controllers/PageController.php#L250)
- **Code:**
  ```php
  WHERE j.status = 'active' AND (j.title LIKE '%government%' OR j.title LIKE '%govt%' OR j.title LIKE '%sarkari%' OR j.title LIKE '%municipal%' OR j.title LIKE '%MPSC%' OR j.title LIKE '%SSC%' OR j.title LIKE '%railway%' OR c.name LIKE '%government%' OR c.name LIKE '%corporation%')
  ```
- **Flaw:** Ten leading-wildcard `LIKE '%...'` conditions across two joined tables force a full table scan on every visit to `/govt-jobs`. B-tree indexes cannot index leading wildcards.

---

# 5. UI/UX & DESIGN SYSTEM CRITICISM

| Problem Area | What is Wrong | Why It Is Bad | Recommended Change |
| :--- | :--- | :--- | :--- |
| **Design Tokens ([style.css:14-23](file:///d:/aajobportal/public/css/style.css#L14-L23))** | `--primary-light` and `--primary-dark` are identical (`#5A52E0`). `--accent-light` and `--accent-dark` are identical (`#00B88A`). | Defeats the purpose of design tokens. Interactive hover states have no contrast delta, producing flat and non-responsive buttons. | Define distinct HSL/RGB steps: `--primary: #6C63FF;`, `--primary-light: #857EFF;`, `--primary-dark: #4F46E5;`. |
| **Direct DB Logic in Layout ([dashboard.php:48-90](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L48-L90))** | View layout file instantiates models and runs queries (`$profileModel->getByUserId`, `(new Company())->getByRecruiterId`) to compute profile completeness. | Violates MVC architecture. If a database timeout occurs, the layout fails before rendering headers. Logic is duplicated across views. | Move profile completeness calculations to the Base Controller or a ViewModel/Presenter, passing calculated data into the layout. |
| **Duplicate Location Scripts ([dashboard.php:421](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L421) vs [post-job.php:488](file:///d:/aajobportal/app/Views/recruiter/post-job.php#L488))** | Layout loads `location-selector.js`, while view templates load `location_hierarchy.js` and `location.js`. | Conflicting global event listeners on `#state_id` and `#district_id` trigger duplicate AJAX calls and populate dropdowns redundantly. | Consolidate all location dropdown behavior into a single, modular script and remove conflicting legacy files. |
| **Monkey-Patched DOM Events ([dashboard.php:424-438](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L424-L438))** | `document.addEventListener` is monkey-patched to catch `DOMContentLoaded` on dynamic tab changes. | Causes scripts registered on dynamic content to execute out of order. Event listeners on `window` and `document` accumulate with each tab switch, causing memory leaks and duplicate form submissions. | Remove the global monkey patch. Use standard custom lifecycle events (e.g. `document.dispatchEvent(new CustomEvent('page:updated'))`) with proper teardown handlers. |

---

# 6. RESPONSIVE DESIGN & MOBILE VIEWPORT AUDIT

## 6.1 `overflow-x: hidden` on `html, body` Breaking Sticky Elements
- **File:** [responsive.css:10-13](file:///d:/aajobportal/public/css/responsive.css#L10-L13)
- **Code:**
  ```css
  html, body {
      overflow-x: hidden;
      max-width: 100%;
  }
  ```
- **Problem:** Applying `overflow-x: hidden` to both `html` and `body` alters how the browser calculates scrolling contexts, which **disables `position: sticky`** on child elements across Chrome and Safari.
- **Impact:** Sticky sidebar navigation in the job search view and sticky applicant table headers fail to stick, degrading the user experience on long pages.
- **Fix:** Remove `overflow-x: hidden` from `html, body`. Apply overflow containment only to specific container wrappers (`.page-wrapper { overflow-x: clip; }`).

## 6.2 Mobile Tables and Modals Without Viewport Constraints
- **Files:** [admin/users.php](file:///d:/aajobportal/app/Views/admin/users.php) and [recruiter/applicants.php](file:///d:/aajobportal/app/Views/recruiter/applicants.php)
- **Problem:** Several table views lack responsive card transformations on viewports below 640px. The horizontal scroll container requires users to scroll back and forth to view actions.
- **Fix:** Implement CSS responsive table patterns that transform table rows into card elements on screens narrower than 640px.

---

# 7. ACCESSIBILITY (a11y) AUDIT

| Severity | Issue | Location | Problem & Risk |
| :--- | :--- | :--- | :--- |
| 🟠 **HIGH** | **Icon-Only Buttons Without Accessible Names** | [dashboard.php:413](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L413), [notification-dropdown.php:132](file:///d:/aajobportal/app/Views/components/notification-dropdown.php#L132) | Buttons like `.sidebar-toggle-btn` and `#notificationBellBtn` contain only `<i>` tags with no `aria-label` or screen-reader text. Screen-reader users hear only "Button" with no context. |
| 🟡 **MEDIUM** | **Dynamic Fragment Content Without Live Regions** | [dashboard.php:406](file:///d:/aajobportal/app/Views/layouts/dashboard.php#L406) | When tab content is replaced via PJAX (`#dashboard-tab-content`), no `aria-live="polite"` region exists. Screen readers receive no notification that page content has updated. |
| 🟡 **MEDIUM** | **Unassociated Form Labels** | [post-job.php:120-180](file:///d:/aajobportal/app/Views/recruiter/post-job.php) | Multiple input elements lack matching `id` and `for` attributes on their `<label>` tags, preventing assistive technologies from announcing field requirements. |
| 🔵 **LOW** | **Low Contrast on Subtitle Design Tokens** | [style.css:46](file:///d:/aajobportal/public/css/style.css#L46) | `--text-muted: #5B5B75` on `--bg-primary: #F4F6F9` yields a contrast ratio of 3.8:1, failing WCAG 2.1 AA requirements (minimum 4.5:1 for normal text). |

---

# 8. CODE QUALITY & MAINTAINABILITY AUDIT

## 8.1 Monolithic God Controllers
- **[AdminController.php](file:///d:/aajobportal/app/Controllers/AdminController.php):** 6,388 lines containing 84 distinct actions covering user management, category administration, pricing tables, location hierarchies, raw SQL execution, zip extractions, file cleanups, and sitemap generation.
- **[RecruiterController.php](file:///d:/aajobportal/app/Controllers/RecruiterController.php):** 2,352 lines combining job creation, interview scheduling, applicant tracking, KYC document verification, payment gateway integration, and coupon verification in a single class.
- **Impact:** High cyclomatic complexity, tight coupling, elevated risk of merge conflicts, and difficulty in writing isolated unit tests.

## 8.2 Monolithic Helper File
- **[helpers.php](file:///d:/aajobportal/app/Core/helpers.php):** 1,502 lines containing 85+ global functions handling slugification, CSRF formatting, string truncations, location lookups, file uploads, image optimizations, and external HTTP requests. Helper functions should be split into dedicated service classes (e.g., `UploadService`, `TextFormatter`, `CurrencyService`).

## 8.3 Plaintext Password Exposure in Session Flash Storage
- **File:** [Validator.php:288-291](file:///d:/aajobportal/app/Core/Validator.php#L288-L291)
- **Code:**
  ```php
  public function flashErrors(): void {
      Session::set('_validation_errors', $this->errors);
      Session::set('_old_input', $this->data);
  }
  ```
- **Flaw:** When form validation fails on registration or password change, `$this->data` (which includes `password` and `confirm_password`) is stored in `_old_input` in the session. These plaintext credentials persist in the session storage backend (file or Redis) until the next request. Passwords should be stripped from `_old_input`.

---

# 9. ARCHITECTURE & DESIGN PATTERN AUDIT

## 9.1 Absence of a Router Middleware Pipeline
- **File:** [Router.php:54-80](file:///d:/aajobportal/app/Core/Router.php#L54-L80)
- **Flaw:** The router directly invokes `$controller->$method($params)`. It lacks a middleware pipeline (e.g., `AuthMiddleware`, `RoleMiddleware`, `CsrfMiddleware`, `RateLimitMiddleware`).
- **Consequence:** Authentication, role authorization, and CSRF token checks must be manually called inside every controller action. If a developer creates a new method and forgets to add `$this->requireAuth()`, that endpoint becomes publicly accessible without warning.

## 9.2 Side Effects in Data Retrieval Operations
- **File:** [Company.php:48-70](file:///d:/aajobportal/app/Models/Company.php#L48-L70)
- **Flaw:** `Company::getByRecruiterId()` is ostensibly a read operation. However, if no company is associated with the recruiter, it automatically executes an `INSERT` to create a new company (`$user['full_name'] . ' Enterprises'`) and modifies `recruiter_profiles`. Read operations should not perform implicit state mutations.

---

# 10. BUG HUNTING & QA EDGE-CASE FAILURES

```
┌─────────────────────────────────────────────────────────────────────────────────────────────┐
│                                   CONFIRMED BUGS FOUND                                      │
├────┬─────────────────────────────┬──────────────────────────────────────────────────────────┤
│ #  │ Location                    │ Bug Description                                          │
├────┼─────────────────────────────┼──────────────────────────────────────────────────────────┤
│ 1  │ public/index.php:17-23      │ Debug check runs before constants.php is loaded.         │
│ 2  │ PageController.php:336-351  │ Talent search resume link fails application check.       │
│ 3  │ RecruiterController:1811    │ Empty gateway secret bypasses payment for free plan.     │
│ 4  │ Job.php:20                  │ Fulltext search column mismatch crashes MySQL queries.   │
│ 5  │ Company.php:98              │ PDO native prepare fails on quoted integer in LIMIT.     │
│ 6  │ schema.sql vs migrations    │ Missing hierarchy columns in base schema dump.           │
│ 7  │ AuthController.php:912      │ Fake CAPTCHA passed via simple 2-second sleep.           │
│ 8  │ routes.php:63               │ Logout occurs over unvalidated GET request.              │
│ 9  │ AdminController.php:133     │ Self-demotion can leave zero administrators.             │
│ 10 │ NotificationController:48   │ Notification dismiss endpoint lacks CSRF check.          │
└────┴─────────────────────────────┴──────────────────────────────────────────────────────────┘
```

### Bug #1 Detail: Debug Check Runs Before Constants Are Defined
- **File:** [public/index.php:17-23](file:///d:/aajobportal/public/index.php#L17-L23)
- **Code:**
  ```php
  if (defined('APP_DEBUG') && APP_DEBUG) {
      error_reporting(E_ALL);
      ini_set('display_errors', '1');
  } else {
      error_reporting(0);
      ini_set('display_errors', '0');
  }
  // Configuration is loaded AFTER this check:
  require_once __DIR__ . '/../app/Config/database.php';
  require_once __DIR__ . '/../app/Config/constants.php';
  ```
- **Why it breaks:** At lines 17–23, `constants.php` has not been loaded yet, so `defined('APP_DEBUG')` is always `false`. Error reporting is forced to `error_reporting(0)` and `display_errors = 0` regardless of the `.env` configuration.

---

# 11. INPUT VALIDATION & SANITIZATION AUDIT

- **Server-Side Validation Coverage:** While [Validator.php](file:///d:/aajobportal/app/Core/Validator.php) provides rules for required fields, email, and password format, several endpoints read directly from `$_POST` or `$_GET` without validating types or bounds:
  - `RecruiterController::updateApplicantStatus`: Reads status without length/format validation prior to matching against the allowed list.
  - `JobSeekerController::savePreferences`: Accepts arrays without validating individual element types.
  - `ChatbotController::ticket`: Does not limit maximum message length, allowing payloads up to PHP's `post_max_size`.

---

# 12. ERROR HANDLING, LOGGING & DEBUG EXPOSURE

- **Database Errors in Debug Mode:** In [database.php:58-63](file:///d:/aajobportal/app/Config/database.php#L58-L63), when `APP_DEBUG=true`, database connection failures output raw PDO exception strings containing hostnames and database names.
- **Production 500 View ([App.php:99-101](file:///d:/aajobportal/app/Core/App.php#L99-L101)):** When `APP_DEBUG=false`, unhandled exceptions fall back to `app/Views/errors/500.php`, which provides a user-friendly error page. However, error details logged via `error_log` are written to the default web server log rather than a structured, rotatable application log file.

---

# 13. SEO, WEB QUALITY & CANONICAL HANDLING

### A. Dynamic Canonical Tag Pollution
- **File:** [layouts/main.php:19, 24, 31](file:///d:/aajobportal/app/Views/layouts/main.php#L19)
- **Code:**
  ```php
  <link rel="canonical" href="<?= e(BASE_URL . ($_SERVER['REQUEST_URI'] ?? '')) ?>">
  ```
- **Flaw:** Canonical tags are intended to specify the definitive URL of a page, excluding tracking parameters (`?utm_source=...`, `?ref=...`, `?page=...`). Reflecting `$_SERVER['REQUEST_URI']` directly into the canonical tag causes each URL variation to declare itself canonical, defeating search engine deduplication.
- **Fix:** Strip query parameters from canonical URLs unless they are explicit pagination parameters:
  ```php
  $cleanPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
  <link rel="canonical" href="<?= e(BASE_URL . $cleanPath) ?>">
  ```

---

# 14. DATA PRIVACY & REGULATORY EXPOSURE

- **Publicly Accessible Document Storage:** Employer KYC documents, government IDs, and application screenshots are stored under `public/uploads/documents/` rather than outside the web root. An attacker who enumerates filenames can access confidential identity proofs.
- **Activity Log Data Retention:** The `activity_log` table stores user agent strings and IP addresses indefinitely with no automated data retention or pruning policy, creating potential non-compliance under GDPR Article 5(1)(e) (storage limitation).

---

# 15. BUSINESS LOGIC FLAWS

### A. Free Subscription Activation via Empty Gateway Secret Bypass
- **File:** [RecruiterController.php:1811-1814, 1827-1830](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L1811-L1814)
- **Code:**
  ```php
  } else if ($intentId && empty($stripeSecret)) {
      $success = true;
      $transactionId = 'MOCK-STRIPE-' . strtoupper(uniqid());
  }
  ...
  } else if ($razorpayPaymentId && empty($keySecret)) {
      $success = true;
      $transactionId = 'MOCK-RZP-' . strtoupper(uniqid());
  }
  ```
- **Flaw:** If payment gateway secrets have not been configured or are left blank in the database settings, submitting any non-empty `payment_intent_id` or `razorpay_payment_id` causes the backend to treat the transaction as successful. Users can activate paid subscription tiers for free.

### B. Missing Payment Amount Verification on Stripe Webhooks & Confirmations
- **File:** [RecruiterController.php:1787-1808](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L1787-L1808)
- **Flaw:** When verifying a Stripe `PaymentIntent`, the backend confirms only that `status === 'succeeded'`. It does not verify that `amount` matches the selected plan price or that `currency` matches `INR`. An attacker can create a PaymentIntent for ₹1.00 and submit that ID to activate an enterprise plan priced at ₹25,000.

---

# 16. SPEED & OPTIMIZATION RECOMMENDATIONS

1. **Replace Short-Interval Notification Polling with Server-Sent Events (SSE) or WebSockets:** Eliminate the 15-second multi-query `/notifications/sync` poll. Use lightweight SSE to push badge updates only when an event occurs.
2. **Offload AI Resume Parsing to a Background Queue:** Move Gemini API calls out of the synchronous web request. Return a `202 Accepted` status with a job ID and process parsing asynchronously via a queue worker.
3. **Stream Database Exports:** Replace `fetchAll()` and in-memory string concatenation with streaming queries (`PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false`) that flush chunks directly to the output buffer or file pointer.
4. **Clean Up Conflicting Location Scripts:** Remove legacy `location.js` and `location-selector.js`, standardizing on a single cached JSON hierarchy reader.

---

# 17. PROJECT STRUCTURE & DEPLOYMENT FLAWS

1. **Loose Scripts in Project Root:** The root folder contains 24 `migrate_*.php` files, 3 cron scripts (`cron_send_emails.php`, `cron_expire_jobs.php`, `cron_run_scrapers.php`), test runners (`run_all_tests.php`), and deployment zips (`nexhire_hostinger_deployment.zip`). When deployed to shared hosting document roots (e.g. `public_html/`), these scripts become directly executable via the browser.
2. **Missing Composer Setup:** The absence of a `composer.json` prevents dependency version pinning, vulnerability scanning (`composer audit`), and PSR-4 autoloading.

---

# 18. SECURITY THREAT MODEL

```
┌────────────────────────┬─────────────────────────────┬────────────┬─────────────┬──────────┐
│ Threat                 │ Attack Surface              │ Likelihood │ Impact      │ Severity │
├────────────────────────┼─────────────────────────────┼────────────┼─────────────┼──────────┤
│ Free Subscription      │ /recruiter/checkout/confirm │ High       │ High        │ CRITICAL │
│ Sensitive KYC Leak     │ /uploads/documents/*        │ High       │ High        │ CRITICAL │
│ Admin RCE via Zip      │ /admin/maintenance/update   │ Medium     │ Extreme     │ CRITICAL │
│ Credential Exposure    │ hostinger_env.env in repo   │ High       │ Extreme     │ CRITICAL │
│ 2FA Brute Force        │ /login/2fa                  │ Medium     │ High        │ HIGH     │
│ DB Denial of Service   │ /notifications/sync         │ High       │ High        │ HIGH     │
│ SSRF Metadata Theft    │ Bulk Import & Scrapers      │ Medium     │ High        │ HIGH     │
│ XSS Filter Bypass      │ Job & Profile Inputs        │ Medium     │ Medium      │ HIGH     │
└────────────────────────┴─────────────────────────────┴────────────┴─────────────┴──────────┘
```

---

# 19. CONSOLIDATED STRUCTURED FINDINGS

## [CRITICAL] Issue #1: Free Subscription Payment Bypass on Razorpay and Stripe
- **Category:** Security / Business Logic
- **Location:** [RecruiterController.php:1811-1814, 1827-1830](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L1811-L1814)
- **Problem:** If payment credentials are not configured or empty, any submitted payment ID automatically sets `$success = true`. Furthermore, when credentials are present, the payment amount and currency are not validated against the plan price.
- **Why this is bad:** Users can obtain paid recruiter plans and job posting quotas without paying.
- **Risk:** Revenue loss; unauthorized access to employer features.
- **Recommended Fix:** Remove simulated/mock branches from production code. If gateway credentials are missing, abort the checkout. Validate that the gateway's recorded amount and currency match the plan before activating subscriptions.
- **Priority:** Immediate

## [CRITICAL] Issue #2: Confidential Recruiter KYC Documents Exposed in Public Web Root
- **Category:** Security / Data Privacy
- **Location:** [helpers.php:278-283](file:///d:/aajobportal/app/Core/helpers.php#L278-L283), [RecruiterController.php:184, 200](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L184)
- **Problem:** While resumes are placed in `writable/uploads`, company registration and identity documents are stored in `public/uploads/documents/`.
- **Why this is bad:** Files within `public/` are directly served by the web server. Anyone who knows or guesses the file path can download government IDs and tax documents without authentication.
- **Risk:** Privacy violations, identity theft, regulatory non-compliance.
- **Recommended Fix:** Move all uploaded documents outside the web root (e.g. `writable/uploads/documents/`) and serve them through an authenticated controller method that verifies user permissions.
- **Priority:** Immediate

## [CRITICAL] Issue #3: Remote Code Execution via Admin ZIP System Update
- **Category:** Security / Architecture
- **Location:** [AdminController.php:5726-5736](file:///d:/aajobportal/app/Controllers/AdminController.php#L5726-L5736)
- **Problem:** The `systemUpdate` action extracts uploaded zip files directly into `ROOT_PATH` with no cryptographic signature or integrity verification.
- **Why this is bad:** Any user with administrative access (or an attacker who has hijacked an admin session) can overwrite PHP files and execute arbitrary code on the server.
- **Risk:** Complete server compromise.
- **Recommended Fix:** Remove in-browser zip extraction. Deploy code updates through version control (Git) or automated CI/CD pipelines.
- **Priority:** Immediate

## [CRITICAL] Issue #4: Hardcoded Production Database Credentials in Committed File
- **Category:** Security / Secrets
- **Location:** [hostinger_env.env:7-17](file:///d:/aajobportal/hostinger_env.env#L7-L17)
- **Problem:** Live database credentials, database user names, and domain configurations are saved in a tracked repository file.
- **Why this is bad:** Anyone with read access to the repository can obtain live database credentials.
- **Risk:** Direct unauthorized database access.
- **Recommended Fix:** Immediately rotate the database password in the hosting control panel. Remove `hostinger_env.env` from version control and ensure it is listed in `.gitignore`.
- **Priority:** Immediate

## [HIGH] Issue #5: Database Denial of Service from Real-Time Polling
- **Category:** Performance / Database
- **Location:** [NotificationController.php:142-250](file:///d:/aajobportal/app/Controllers/NotificationController.php#L142-L250), [notification-dropdown.php:153](file:///d:/aajobportal/app/Views/components/notification-dropdown.php#L153)
- **Problem:** Every active browser polls `/notifications/sync` every 15 seconds, triggering 4 to 6 database queries involving multi-table joins and aggregation counts.
- **Why this is bad:** At scale (1,000+ concurrent users), this generates hundreds of queries per second for non-critical notification updates.
- **Risk:** Database CPU exhaustion and connection pool depletion.
- **Recommended Fix:** Replace frequent polling with Server-Sent Events (SSE), or increase the poll interval to 60+ seconds and cache count queries in Redis.
- **Priority:** High

## [HIGH] Issue #6: Missing Rate Limiting on Two-Factor Authentication (TOTP)
- **Category:** Security / Authentication
- **Location:** [AuthController.php:152-175](file:///d:/aajobportal/app/Controllers/AuthController.php#L152-L175)
- **Problem:** `verify2FA()` does not enforce attempt limits or lockout periods on submitted 6-digit codes.
- **Why this is bad:** An attacker with primary account credentials can automate attempts to guess the 6-digit TOTP code within the validity window.
- **Risk:** Authentication bypass of 2FA-protected accounts.
- **Recommended Fix:** Enforce a maximum of 5 failed attempts per 15-minute window. Lock the verification session after 5 consecutive failures.
- **Priority:** High

## [HIGH] Issue #7: Plaintext Passwords Saved to Disk in Session Flash Errors
- **Category:** Security / Code Quality
- **Location:** [Validator.php:288-291](file:///d:/aajobportal/app/Core/Validator.php#L288-L291)
- **Problem:** `flashErrors()` stores `$this->data` in `$_SESSION['_old_input']` without stripping sensitive password fields.
- **Why this is bad:** Passwords submitted during registration or password change are written in plaintext to session storage files.
- **Risk:** Credential exposure if session storage is compromised.
- **Recommended Fix:** Exclude sensitive fields (`password`, `confirm_password`, `old_password`) from `_old_input` before writing to session storage.
- **Priority:** High

## [HIGH] Issue #8: State-Changing CSRF Vulnerabilities on GET Routes
- **Category:** Security / CSRF
- **Location:** [routes.php:58, 63](file:///d:/aajobportal/app/Config/routes.php#L58-L63)
- **Problem:** Logout and OTP resend actions are exposed as HTTP GET requests without CSRF protection.
- **Why this is bad:** Third-party websites can trigger logout or OTP spam by embedding the URL in `<img>` or `<iframe>` tags.
- **Risk:** Denial of service; user annoyance.
- **Recommended Fix:** Change `/logout` and `/resend-otp` to POST endpoints and validate CSRF tokens on submission.
- **Priority:** High

## [HIGH] Issue #9: Incomplete SSRF Protection in Job Scrapers and Importers
- **Category:** Security / Injection
- **Location:** [process_bulk_imports.php:197-213](file:///d:/aajobportal/process_bulk_imports.php#L197-L213), [JobScraper.php:415-450](file:///d:/aajobportal/app/Core/JobScraper.php#L415-L450)
- **Problem:** IP validation does not block the link-local metadata address `169.254.169.254`, and cURL options follow HTTP redirects without re-checking the destination IP.
- **Why this is bad:** On cloud infrastructure (AWS, GCP, DigitalOcean), an attacker can extract instance metadata and IAM service credentials.
- **Risk:** Cloud infrastructure credential theft.
- **Recommended Fix:** Explicitly block `169.254.0.0/16`. Disable `CURLOPT_FOLLOWLOCATION` or implement an explicit redirect resolution hook that validates each hop's IP address.
- **Priority:** High

## [HIGH] Issue #10: Blocking Synchronous 25-Second AI External Calls
- **Category:** Performance / Scalability
- **Location:** [AIController.php:1093-1110](file:///d:/aajobportal/app/Controllers/AIController.php#L1093-L1110)
- **Problem:** Resume parsing calls Google's Gemini API synchronously inside the user's web request with a 25-second timeout.
- **Why this is bad:** Web server worker threads remain tied up while waiting for the external API response.
- **Risk:** Worker pool exhaustion and site-wide unavailability under concurrent usage.
- **Recommended Fix:** Queue resume parsing tasks. Return an acknowledgment response immediately and notify the user via WebSockets or polling when parsing completes.
- **Priority:** High

---

# 20. EXECUTIVE SUMMARY & FINAL SCORECARD

### Assessment:
The project demonstrates significant feature breadth, including job scraping, candidate skill assessment, automated email dispatching, video call integration, and multiple payment gateway options.

However, the architecture relies on **unmanaged custom implementations** for areas that require established, audited libraries: a custom SMTP socket implementation, custom regex-based XSS filtering, an in-browser zip updater, and custom CSRF/session handling. Critical business logic flaws allow free subscription activation, sensitive identity documents are stored in the public web root, and aggressive database polling creates serious scalability bottlenecks.

### Final Scorecard:

| Evaluation Dimension | Score | Primary Deficiencies |
| :--- | :---: | :--- |
| **Security** | **3.5 / 10** | Free payment bypasses, exposed KYC documents, unverified zip extraction, 2FA brute force. |
| **UI** | **6.0 / 10** | Inconsistent color tokens, duplicate location controls, global overflow hacks. |
| **UX** | **5.5 / 10** | Monkey-patched DOM events, event listener accumulation across PJAX tab switches. |
| **Performance** | **4.0 / 10** | Aggressive 15-second polling DDoS on MySQL, synchronous 25-second AI calls. |
| **Code Quality** | **4.5 / 10** | 6,388-line God Controller, 1,502-line helper file, lack of PSR-4 autoloading. |
| **Architecture** | **4.0 / 10** | No router middleware pipeline, two conflicting migration systems, business logic in views. |
| **Database** | **5.0 / 10** | Schema dump out of sync with code, missing foreign keys on 50+ tables, derived subquery joins. |
| **Scalability** | **3.5 / 10** | In-memory database dumps fail on large datasets; real-time polling will saturate connection pools. |
| **Accessibility (a11y)** | **5.5 / 10** | Icon buttons without accessible names, dynamic content updates without ARIA live regions. |
| **Error Handling** | **5.0 / 10** | Debug error reporting check runs before constants are loaded; raw PDO errors in debug mode. |
| **Overall Production Readiness** | **4.8 / 10** | **CRITICAL SECURITY AND PERFORMANCE RISKS PRESENT. NOT PRODUCTION READY.** |

---

# 21. PRIORITY FIX PLAN

### PHASE 1 — FIX IMMEDIATELY (Critical Security & Data Protection)
1. **Remove Free Subscription Bypass:** Eliminate mock branches in [RecruiterController.php:1811-1830](file:///d:/aajobportal/app/Controllers/RecruiterController.php#L1811-L1830). Ensure transactions verify plan price and currency against the payment gateway.
2. **Protect Sensitive Documents:** Move `public/uploads/documents/` to `writable/uploads/documents/` outside the web root. Serve documents through an authenticated controller action.
3. **Remove Admin ZIP Extraction:** Delete the `systemUpdate` zip extraction logic in [AdminController.php](file:///d:/aajobportal/app/Controllers/AdminController.php#L5735).
4. **Purge Committed Credentials:** Rotate the database password in the hosting control panel and remove [hostinger_env.env](file:///d:/aajobportal/hostinger_env.env) from version control.
5. **Fix Guest Panelist Session Escalation:** Remove recruiter role assignment from [InterviewController.php:7-28](file:///d:/aajobportal/app/Controllers/InterviewController.php#L7-L28).

### PHASE 2 — FIX BEFORE PRODUCTION (High-Risk Bugs & Performance)
1. **Mitigate Real-Time Polling Load:** Cache notification counts or increase the polling interval in [notification-dropdown.php](file:///d:/aajobportal/app/Views/components/notification-dropdown.php).
2. **Add 2FA Brute-Force Protection:** Implement a 5-attempt rate limit and lockout on [AuthController::verify2FA](file:///d:/aajobportal/app/Controllers/AuthController.php#L152).
3. **Synchronize Schema with Migrations:** Update [database/schema.sql](file:///d:/aajobportal/database/schema.sql) to include missing columns (`state_id`, `district_id`, etc.) and consolidate into a single migration system.
4. **Fix CSRF on State-Changing Routes:** Convert `/logout` and `/resend-otp` to POST requests and add CSRF validation to missing endpoints.
5. **Strip Passwords from Flash Storage:** Ensure [Validator.php](file:///d:/aajobportal/app/Core/Validator.php) filters out password fields before setting `_old_input`.

### PHASE 3 — IMPROVE (Architecture, Database & Code Quality)
1. **Refactor God Controllers:** Decompose `AdminController` and `RecruiterController` into domain-specific controllers and service classes.
2. **Implement Router Middleware:** Add a middleware pipeline to [Router.php](file:///d:/aajobportal/app/Core/Router.php) to enforce authentication, roles, and CSRF checks declaratively.
3. **Add Missing Foreign Keys:** Apply foreign key constraints with `ON DELETE CASCADE` or `SET NULL` across tables to prevent orphaned records.
4. **Adopt Composer:** Introduce `composer.json` for PSR-4 autoloading and replace homegrown utilities with audited packages (e.g., PHPMailer, HTMLPurifier).

### PHASE 4 — POLISH (UI/UX, Accessibility & SEO)
1. **Harmonize Design Tokens:** Ensure color tokens in [style.css](file:///d:/aajobportal/public/css/style.css) provide distinct light and dark shades with proper contrast.
2. **Consolidate Location JavaScript:** Unify `location-selector.js`, `location_hierarchy.js`, and `location.js` into a single script.
3. **Fix Sticky Scrolling:** Remove `overflow-x: hidden` from `html, body` in [responsive.css](file:///d:/aajobportal/public/css/responsive.css).
4. **Sanitize Canonical Tags:** Strip tracking query parameters from canonical link tags in [layouts/main.php](file:///d:/aajobportal/app/Views/layouts/main.php).

---

# 22. TOP 10 THINGS THAT MUST BE FIXED FIRST

```
┌────┬──────────────────────────────────────────┬─────────────────────────────────────────────────────────────┐
│ Rank│ Finding                                  │ Reason for Priority                                         │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 1  │ Free Subscription Payment Bypass         │ Allows anyone to activate paid employer plans for ₹0.       │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 2  │ Public KYC & Legal Document Exposure     │ Exposes confidential government IDs and tax documents.     │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 3  │ Remote Code Execution via Admin ZIP      │ Arbitrary code execution risk from unverified zip uploads.  │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 4  │ Production DB Credentials in Git         │ Live database credentials exposed in tracked files.        │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 5  │ Real-Time Polling Database Saturation    │ Will exhaust MySQL connections under normal user load.      │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 6  │ 2FA TOTP Brute-Force Vulnerability       │ Allows automated guessing of 2FA verification codes.        │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 7  │ Schema Dumps Missing Application Columns │ Fresh installations fail with SQL column-not-found errors.  │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 8  │ CSRF on Logout & Missing POST Endpoints  │ Allows forced logouts and unauthorized state modifications. │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 9  │ Plaintext Passwords in Session Flash     │ Writes plaintext passwords to disk on validation errors.   │
├────┼──────────────────────────────────────────┼─────────────────────────────────────────────────────────────┤
│ 10 │ Synchronous 25s AI Calls Blocking FPM    │ Blocks web worker processes, causing site-wide latency.     │
└────┴──────────────────────────────────────────┴─────────────────────────────────────────────────────────────┘
```
