# FULL PROJECT AUDIT 2.0 — AGGRESSIVE CRITICAL TECHNICAL REPORT
**Target System:** AaJobPortal / NexHire Core Application  
**Audit Type:** Senior Architecture, Penetration Testing, Performance, Database, UI/UX & Code Quality Review  
**Status:** COMPLETE / EXHAUSTIVE  
**Tone:** Brutally Critical (Zero-Praise Mandate, Factual Evidence Only)  

---

## TABLE OF CONTENTS
1. [Executive Summary & Production Scorecard](#1-executive-summary--production-scorecard)
2. [Top 10 Critical Flaws Requiring Immediate Action](#2-top-10-critical-flaws-requiring-immediate-action)
3. [Complete Project Topology & Component Scan](#3-complete-project-topology--component-scan)
4. [Deep-Dive Security Audit](#4-deep-dive-security-audit)
   - 4.1 Payment Gateway Bypass & Unverified Webhooks
   - 4.2 Confidential Corporate KYC & Identity Document Exposure
   - 4.3 Remote Code Execution (RCE) via Admin ZIP Extraction
   - 4.4 Live Production Credentials Committed to Version Control
   - 4.5 Session Role Hijacking & Guest Panelist Privilege Escalation
   - 4.6 DOM & Stored Cross-Site Scripting (XSS) in AI Chatbot & Feedback Logs
   - 4.7 Web Cache Poisoning & Sensitive Session Response Caching
   - 4.8 Host Header Poisoning in Base URL Generation
   - 4.9 Ineffective Custom Regular-Expression XSS Sanitization
   - 4.10 Flawed Honeypot / Client-Side Delay Illusion
   - 4.11 CSRF Token Validation Gaps
5. [Database Architecture, Schema Drift & Query Audit](#5-database-architecture-schema-drift--query-audit)
   - 5.1 Dual Out-of-Sync Migration Systems
   - 5.2 Missing Core Geographical Columns in `schema.sql`
   - 5.3 Fulltext Index Column Mismatch Crash
   - 5.4 Missing Indexes on High-Traffic Foreign Keys & Search Fields
   - 5.5 Inefficient `ORDER BY RAND()` Queries
6. [Performance, Concurrency & Scalability Bottlenecks](#6-performance-concurrency--scalability-bottlenecks)
   - 6.1 Database Denial-of-Service via 15-Second Sync Polling
   - 6.2 Synchronous Blocking Third-Party AI API Calls
   - 6.3 Memory Exhaustion during Unbuffered SQL Dumps
   - 6.4 Redis Driver Silently Ignored
7. [UI/UX, Accessibility & Responsive Design Criticism](#7-ui-ux-accessibility--responsive-design-criticism)
   - 7.1 Global `overflow-x: hidden` Breaking Sticky Elements
   - 7.2 Broken Talent Search Resume Flow (403 Forbidden)
   - 7.3 Unresponsive Data Tables on Mobile Viewports
   - 7.4 Inconsistent Button Hierarchies & Missing Loading States
   - 7.5 Accessibility (WCAG 2.1 AA) Non-Compliance
8. [Code Quality, Architectural Flaws & Maintainability Debt](#8-code-quality-architectural-flaws--maintainability-debt)
   - 8.1 The 6,078-Line Monolithic `AdminController.php` God Class
   - 8.2 Broken Error Handling Boot Sequence (Silent Failure)
   - 8.3 Plaintext Password Leakage in Session Old Input
   - 8.4 Registration Company Hijacking & State Overwrite Bug
9. [Comprehensive Threat Model Matrix](#9-comprehensive-threat-model-matrix)
10. [Detailed Findings Catalog (Standard Severity Format)](#10-detailed-findings-catalog-standard-severity-format)
11. [Prioritized 4-Phase Remediation Roadmap](#11-prioritized-4-phase-remediation-roadmap)

---

# 1. EXECUTIVE SUMMARY & PRODUCTION SCORECARD

### Brutally Honest Assessment
**Overall Condition Score: 4.2 / 10 — NOT PRODUCTION READY**

AaJobPortal (internally branded as *NexHire*) presents a high density of features on the surface: multi-role authentication, recruiter subscription billing, video interview scheduling, AI-assisted resume building, automated scrapers, and an extensive administration panel.

However, beneath the surface, the project exhibits **severe architectural decay, alarming security vulnerabilities, fatal business logic flaws, and critical performance anti-patterns**. A system cannot be considered production-ready simply because it renders pages without an immediate PHP fatal error.

The application allows recruiters to activate paid subscriptions for free or arbitrary amounts due to missing server-side amount checks and hardcoded mock branches. Confidential government identity proofs, corporate GST registration certificates, and company incorporation documents are uploaded directly into the public web root where any unauthenticated crawler can index them. An administrator update endpoint allows unauthenticated or CSRF-driven upload and arbitrary extraction of ZIP archives directly into the project root directory, presenting an immediate Remote Code Execution (RCE) vector. Furthermore, active production credentials, live database passwords, and unencrypted secret keys are committed directly to repository files (`hostinger_env.env`).

At the architectural level, `AdminController.php` has mutated into an unmaintainable 6,078-line monolith handling more than 140 unrelated responsibilities. Two competing database migration engines exist in the codebase, neither aware of the other, while `schema.sql` lacks fundamental geographical columns required by fresh production deployments.

### Comprehensive Scorecard (0 – 10)

| Dimension | Score | Verdict | Key Reason |
| :--- | :---: | :--- | :--- |
| **Security** | **3.5 / 10** | FAILED | Payment bypass, web root document leaks, RCE via ZIP extraction, plain passwords in sessions. |
| **UI Design** | **5.0 / 10** | POOR | Conflicting design tokens, missing focus rings, non-standardized forms, broken sticky navigation. |
| **User Experience (UX)** | **4.5 / 10** | POOR | Core workflows broken (Talent Search resume 403 error), silent submit failures, no retry queues. |
| **Performance** | **4.0 / 10** | POOR | 15s client polling generates hundreds of DB queries/sec, blocking external AI calls hang PHP workers. |
| **Code Quality** | **4.5 / 10** | POOR | 6,000+ line God classes, procedural duplicate logic, unvalidated input arrays, magic constants. |
| **Architecture** | **4.0 / 10** | POOR | No dependency injection, no service layer, business logic tightly bound to presentation controllers. |
| **Database** | **5.0 / 10** | MEDIOCRE | Dual competing migration runners, schema drift, fulltext index mismatch, missing foreign key indexes. |
| **Scalability** | **3.5 / 10** | FAILED | System will collapse under 500–1,000 concurrent users due to unthrottled sync polling and missing queues. |
| **Accessibility (a11y)** | **4.0 / 10** | POOR | Non-semantic clickable elements, missing ARIA attributes, form inputs without `<label for="...">`. |
| **Error Handling** | **4.5 / 10** | POOR | Boot order bug suppresses errors globally, unhandled PDO exceptions leak traces in debug mode. |
| **Overall Production Readiness** | **4.2 / 10** | **REJECTED** | **Requires immediate Phase 1 and Phase 2 remediations prior to handling live traffic or payments.** |

---

# 2. TOP 10 CRITICAL FLAWS REQUIRING IMMEDIATE ACTION

The following 10 defects represent the highest direct risks to security, system stability, and core business operations.

### #1. Payment Gateway Bypass & Unverified Webhook Confirmations
* **Exact Location:** `app/Controllers/RecruiterController.php:1811-1830`
* **Defect:** A development fallback branch (`else if ($razorpayPaymentId && empty($keySecret))`) sets `$success = true` if gateway secret keys are empty in configuration. Additionally, Stripe and Razorpay verification endpoints check only `status === 'succeeded'` without asserting that the transaction `amount` and `currency` match the database plan price.
* **Impact:** Any recruiter can intercept the checkout process, pay ₹1 or supply dummy IDs, and activate enterprise subscription plans indefinitely for free.
* **Fix:** Remove all mock/fallback branches unconditionally. Query the payment provider server-to-server and assert `response.amount === plan.price * 100` and `response.currency === 'INR'` before database activation.

### #2. Public Web Root Exposure of Confidential Corporate KYC & Identity Documents
* **Exact Location:** `app/Core/helpers.php:278-283` & `app/Controllers/RecruiterController.php:1738`
* **Defect:** While candidate resumes are routed to `writable/uploads/`, recruiter verification documents (GST certificates, PAN cards, incorporation licenses, owner IDs) are uploaded to `public/uploads/documents/`.
* **Impact:** Confidential corporate tax filings and government identification papers are accessible over public HTTP without authentication, exposing the platform to severe regulatory penalties and corporate identity theft.
* **Fix:** Relocate document uploads to `writable/uploads/documents/`. Serve documents exclusively through an authenticated streaming controller endpoint with role and organization authorization.

### #3. Remote Code Execution (RCE) via Unverified Admin ZIP Extraction
* **Exact Location:** `app/Controllers/AdminController.php:5726-5736`
* **Defect:** The system update handler accepts an uploaded ZIP archive and extracts it directly into `ROOT_PATH` using `ZipArchive::extractTo()` without cryptographic hash, signature verification, or path traversal checks.
* **Impact:** An attacker who compromises admin credentials or exploits an admin session can upload a malicious ZIP containing arbitrary PHP files or overwrite `public/index.php`, gaining complete operating system command execution.
* **Fix:** Delete this file-extraction endpoint entirely. Apply platform updates exclusively via version control (`git pull`) or automated CI/CD deployment pipelines.

### #4. Live Production Database Credentials Committed to Repository
* **Exact Location:** `hostinger_env.env:8-17` & `hostinger_live/hostinger_env.env`
* **Defect:** Live production database hostnames, usernames, database names, and plaintext passwords are committed directly into version control. Default application keys (`nexhire_secret_key_32_chars_long`) are duplicated across `.env` and `.env.example`.
* **Impact:** Anyone with read access to the repository or git history can connect directly to the production database to exfiltrate or delete all user records.
* **Fix:** Immediately rotate all live database passwords on the production server. Delete `hostinger_env.env`, add `*.env` to `.gitignore`, and force `APP_KEY` regeneration.

### #5. Session Role Escalation via Guest Panelist URL Token
* **Exact Location:** `app/Controllers/InterviewController.php:7-28`
* **Defect:** When an interview link is accessed with `?panel_token=...`, the constructor sets `$_SESSION['user_role'] = 'recruiter'` and `$_SESSION['user_id'] = -1 * abs(...)`.
* **Impact:** A jobseeker or guest who clicks an interview link has their active session mutated into an employer role, bypassing authorization guards on recruiter endpoints and corrupting user state.
* **Fix:** Do not overwrite standard authentication session variables. Store panelist tokens in an isolated session key (`$_SESSION['guest_panel_token']`) verified exclusively within the interview room controller.

### #6. Broken Talent Search Resume Downloads (Fatal UX / Authorization Logic Bug)
* **Exact Location:** `app/Controllers/PageController.php:336-351` & `app/Views/recruiter/talent-search.php:113`
* **Defect:** The talent search interface presents candidate profiles with a "Download Resume" button (`/download-resume/{id}`). However, `downloadResume()` validates permissions by checking if the candidate has applied to a job posted by the recruiter:
  ```sql
  SELECT a.id FROM job_applications a JOIN jobs j ON a.job_id = j.id WHERE a.jobseeker_id = ? AND j.recruiter_id = ?
  ```
* **Impact:** For any candidate discovered through talent search who has not already applied to that recruiter's specific job, the recruiter receives a `403 Access Denied: You do not have permission to access this resume` error. Paying recruiters cannot download resumes from the candidate pool they paid to access.
* **Fix:** Modify `downloadResume()` to allow access if the user is a recruiter with an active candidate-viewing subscription.

### #7. Database Polling Denial-of-Service via 15-Second Notification Sync
* **Exact Location:** `app/Controllers/NotificationController.php:142-250` & `app/Views/components/notification-dropdown.php:153`
* **Defect:** Every authenticated user browser tab executes an AJAX GET request to `/notifications/sync` every 15 seconds. Each request runs 4 to 6 separate complex SQL queries joining `notifications`, `messages`, `interview_schedules`, and `job_applications`.
* **Impact:** At 1,000 active concurrent users, the database must execute 260 to 400 heavy aggregation queries per second, causing thread pool exhaustion, database connection timeouts, and cascading 504 Gateway errors.
* **Fix:** Increase polling intervals to 60+ seconds, replace multi-table joins with a single lightweight `SELECT last_notification_timestamp` check, or transition to Server-Sent Events (SSE) / WebSockets.

### #8. Fulltext Search Query Failure on Mismatched Column Index
* **Exact Location:** `app/Models/Job.php:20` & `database/schema.sql:188`
* **Defect:** The `Job` model executes:
  ```sql
  MATCH(j.title, j.description, j.location_text) AGAINST (:query IN BOOLEAN MODE)
  ```
  However, `database/schema.sql` defines the fulltext index exclusively on:
  ```sql
  FULLTEXT KEY ft_jobs (title, description, requirements)
  ```
* **Impact:** Under MySQL native prepared statement modes, MySQL throws `Can't find FULLTEXT index matching the column list`, causing all keyword job searches to fail with a 500 error.
* **Fix:** Align the index with the query by creating: `FULLTEXT INDEX ft_jobs_search (title, description, location_text)` in the migration files and `schema.sql`.

### #9. Dual Out-of-Sync Database Migration Engines & Schema Drift
* **Exact Location:** `database/migrate.php:17-48` & `app/Controllers/AdminController.php:5255-5290`
* **Defect:** Two independent migration runners exist: CLI `database/migrate.php` (which records executions in `migration_history`) and the web-based `AdminController::runMigrations()` (which records executions in `migrations`). Furthermore, `schema.sql` is missing geographical columns (`state_id`, `district_id`, `taluka_id`, `village_id` on `jobs`).
* **Impact:** Running migrations via the CLI does not update the admin panel's tracker, leading to duplicate column errors when run from the web. Fresh production setups using `schema.sql` fail when recruiters post jobs because the geographical columns do not exist.
* **Fix:** Deprecate one runner, unify on a single tracking table (`migrations`), and update `schema.sql` to match the real production schema.

### #10. Boot Sequence Bug Suppressing Error Display & Plaintext Password Storage
* **Exact Location:** `public/index.php:17-27` & `app/Core/Validator.php:288-291`
* **Defect:** `public/index.php` checks `if (defined('APP_DEBUG') && APP_DEBUG)` on line 17, but `constants.php` (which defines `APP_DEBUG`) is not required until line 27. Consequently, `error_reporting(0)` always executes. Separately, `Validator.php` stores raw `$_POST` (including unhashed passwords) into `$_SESSION['_old_input']`.
* **Impact:** Developers cannot view error traces during debugging even with `APP_DEBUG=true`. User passwords are saved in plaintext to disk in PHP session storage files.
* **Fix:** Reorder `public/index.php` so configuration files load before error handling is initialized. Blacklist `password` and other credential fields from being saved in session old input.

---

# 3. COMPLETE PROJECT TOPOLOGY & COMPONENT SCAN

```
d:\aajobportal\
├── app\
│   ├── Config\           # database.php, constants.php, routes.php (565 lines, ~200 routes)
│   ├── Controllers\      # 19 Controllers (AdminController: 6,078 lines; RecruiterController: 1,940 lines)
│   ├── Core\             # 17 Core engine classes (Session, Router, Model, Validator, Mailer, BackupManager)
│   ├── Middleware\       # AuthMiddleware, RoleMiddleware, RateLimiting
│   ├── Models\           # 6 Models (User, Job, Company, Profile, OTP, LoginAttempt)
│   └── Views\            # ~120 View templates across admin, recruiter, seeker, auth, pages, and components
├── database\             # schema.sql (1,890 lines, 63 tables), migrate.php, seeders/
├── public\               # Web root (index.php, css/, js/, uploads/ [KYC documents improperly placed here])
├── writable\             # uploads/resumes/, logs/, backups/, cache/
├── hostinger_env.env     # EXPOSED LIVE CREDENTIALS (SECURITY FAILURE)
└── hostinger_live\       # Redundant project clone with duplicate config and unencrypted secrets
```

### Component Analysis
* **Routing (`app/Config/routes.php`):** Over 200 routes registered procedurally. Lacks route-group middleware pipelines; controllers must manually call `$this->requireAuth()`, `$this->requireRole()`, and `$this->validateCsrf()` inside every method, creating authorization gaps.
* **Controllers (`app/Controllers/`):** Severe violation of Single Responsibility Principle. `AdminController.php` alone spans 6,078 lines and 293 KB, acting as backup manager, CMS engine, payment plan manager, SMS dispatcher, migration runner, and user moderator simultaneously.
* **Models (`app/Models/`):** Anemic domain model. Most database operations bypass models entirely and execute raw PDO queries directly inside controller actions.
* **Frontend Assets (`public/css/`, `public/js/`):** Multiple overlapping stylesheets (`responsive.css`, `mobile-fixes.css`, `unified-dashboard.css`) that contain conflicting rules and override one another with `!important`.

---

# 4. DEEP-DIVE SECURITY AUDIT

### 4.1 Payment Gateway Bypass & Unverified Webhooks
* **File:** `app/Controllers/RecruiterController.php` (Lines 1790–1840)
* **Code Evidence:**
  ```php
  // Razorpay verification
  if ($razorpayPaymentId && !empty($keySecret)) {
      $generatedSignature = hash_hmac('sha256', $razorpayOrderId . "|" . $razorpayPaymentId, $keySecret);
      if ($generatedSignature === $razorpaySignature) {
          $success = true;
      }
  } else if ($razorpayPaymentId && empty($keySecret)) {
      // Fallback for development/testing if keys not set
      $success = true;
  }
  ```
* **Vulnerability:** If the administrator has not configured or temporarily cleared the gateway secret key in site settings, any client sending an arbitrary string as `$razorpayPaymentId` has `$success = true` automatically granted.
* **Secondary Flaw:** Even when signatures match, the controller does not verify that the captured payment amount matches the plan price:
  ```php
  $plan = $planModel->getById($planId);
  // No check comparing $payment->amount with $plan['price'] * 100
  $subscriptionModel->create([...]);
  ```
  An attacker can initiate a payment for ₹1 against their own Razorpay order ID, supply that ID to the verification endpoint, and receive an annual enterprise subscription worth ₹50,000.

### 4.2 Confidential Corporate KYC & Identity Document Exposure
* **File:** `app/Core/helpers.php` (Lines 278–283) & `app/Controllers/RecruiterController.php` (Line 1738)
* **Code Evidence:**
  ```php
  // helpers.php uploadFile():
  $targetDir = ($type === 'resume') 
      ? ROOT_PATH . '/writable/uploads/resumes/' 
      : ROOT_PATH . '/public/uploads/' . $type . '/';
  ```
* **Vulnerability:** Resumes are isolated in `/writable/uploads/`, but recruiter verification documents (`$type = 'documents'`) are written directly to `public/uploads/documents/`.
* **Impact:** Anyone can browse or enumerate `/uploads/documents/doc_*.pdf` directly over HTTP. These files contain GST registration certificates, PAN cards, utility bills, and corporate incorporation records.

### 4.3 Remote Code Execution (RCE) via Admin ZIP Extraction
* **File:** `app/Controllers/AdminController.php` (Lines 5726–5736)
* **Code Evidence:**
  ```php
  $zip = new ZipArchive();
  if ($zip->open($tempFile) === true) {
      $zip->extractTo(ROOT_PATH);
      $zip->close();
  }
  ```
* **Vulnerability:** The update mechanism accepts any uploaded `.zip` file and extracts its contents directly over `ROOT_PATH`. There is no signature verification, SHA-256 hash comparison, or path sanitization.
* **Impact:** An attacker with administrator access or an attacker exploiting an admin via CSRF can upload a zip file containing `public/shell.php` and achieve arbitrary command execution on the host server.

### 4.4 Live Production Credentials Committed to Version Control
* **File:** `hostinger_env.env` (Lines 8–17)
* **Code Evidence:**
  ```ini
  DB_HOST=127.0.0.1
  DB_NAME=u646271960_nexhire
  DB_USER=u646271960_nexhire
  DB_PASS=A*********2@#
  APP_KEY=nexhire_secret_key_32_chars_long
  ```
* **Vulnerability:** The exact production database name, database username, and plaintext password used on the Hostinger live deployment are saved in the repository root.
* **Impact:** Full compromise of database confidentiality and integrity.

### 4.5 Session Role Hijacking & Guest Panelist Privilege Escalation
* **File:** `app/Controllers/InterviewController.php` (Lines 7–28)
* **Code Evidence:**
  ```php
  public function __construct() {
      $panelToken = $_GET['panel_token'] ?? null;
      if ($panelToken) {
          // Validate panel token...
          $_SESSION['user_role'] = 'recruiter';
          $_SESSION['user_id'] = -1 * abs(crc32($panelToken));
      }
  }
  ```
* **Vulnerability:** Opening an interview URL containing a guest panelist token mutates the visitor's current PHP session. If a jobseeker visits this link, their role is permanently overwritten as `recruiter`.
* **Impact:** Session privilege boundary bypass and database query corruption when negative integer user IDs are passed to downstream operations.

### 4.6 DOM & Stored Cross-Site Scripting (XSS) in AI Chatbot & Feedback Logs
* **Files:** `app/Views/shared/chatbot.php` (Lines 578, 649) & `app/Views/admin/chatbot-feedback.php` (Lines 103, 173)
* **Code Evidence:**
  ```javascript
  // chatbot.php
  function addMessageBubble(text, side) {
      const bubble = document.createElement("div");
      bubble.className = "chatbot-msg-bubble";
      bubble.innerHTML = text; // DOM XSS: user input injected unescaped
  }
  ```
  ```html
  <!-- admin/chatbot-feedback.php -->
  <button onclick="viewChatLog(<?= $f['id'] ?>, '<?= e(addslashes($f['user_message'])) ?>', '<?= e(addslashes($f['bot_reply'])) ?>', '<?= $f['rating'] ?>')">
  ...
  <script>
  function viewChatLog(id, userMsg, botReply, rating) {
      document.getElementById('modalBotReply').innerHTML = botReply; // Stored XSS in Admin View
  }
  </script>
  ```
* **Vulnerability:** In the user interface, user input is directly written to the DOM via `innerHTML`. In the admin panel, AI responses (which can be manipulated via prompt injection by any user) are rendered directly as unescaped HTML.
* **Impact:** An unauthenticated visitor can submit a crafted message to the chatbot. When the administrator reviews feedback logs and clicks "View", the payload executes in the administrator's session context, allowing session cookie theft or administrative action forgery.

### 4.7 Web Cache Poisoning & Sensitive Session Response Caching
* **File:** `app/Core/App.php` (Lines 66–74)
* **Code Evidence:**
  ```php
  $uri = $_SERVER['REQUEST_URI'] ?? '/';
  $isAuthRoute = str_starts_with($uri, '/recruiter') || str_starts_with($uri, '/seeker') || str_starts_with($uri, '/admin') || str_starts_with($uri, '/messages');
  if ($isAuthRoute) {
      header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  } else {
      header('Cache-Control: public, max-age=60, stale-while-revalidate=120');
  }
  ```
* **Vulnerability:** Any route not starting with `/recruiter`, `/seeker`, `/admin`, or `/messages` receives `Cache-Control: public, max-age=60`. This includes `/login`, `/register`, `/verify-otp`, `/forgot-password`, and `/reset-password`.
* **Impact:** Edge caches and intermediate CDNs cache user verification pages containing one-time passwords, CSRF tokens, and flash messages, serving them to other public users.

### 4.8 Host Header Poisoning in Base URL Generation
* **File:** `app/Config/constants.php` (Lines 28–40)
* **Code Evidence:**
  ```php
  $host = $_SERVER['HTTP_HOST'] ?? '';
  define('BASE_URL', $protocol . '://' . $host . $scriptDir);
  ```
* **Vulnerability:** `BASE_URL` is constructed directly from the untrusted client-supplied `HTTP_HOST` header without validating against an allowed host list.
* **Impact:** An attacker sending a spoofed `Host: evil.com` header during a password reset request causes reset links sent via email to point to `evil.com`, allowing password reset token harvesting.

### 4.9 Ineffective Custom Regular-Expression XSS Sanitization
* **File:** `app/Core/Controller.php` (Lines 146–156)
* **Code Evidence:**
  ```php
  $value = preg_replace('/<script\b[^>]*>(.*?)<\/script>/is', '', $value);
  $value = preg_replace('/javascript:/i', '', $value);
  ```
* **Vulnerability:** The sanitization logic attempts to filter XSS using basic regular expressions that only look for `<script>` tags and `javascript:` URIs.
* **Bypass Examples:**
  - `<img src=x onerror=alert(1)>`
  - `<svg onload=alert(1)>`
  - `<a href="data:text/html;base64,...">`
  - Nested tags: `<scr<script>ipt>alert(1)</script>`
* **Fix:** Do not strip tags using regex on input. Store clean data and escape on output using `htmlspecialchars($str, ENT_QUOTES, 'UTF-8')` or use an established HTML sanitizer like HTMLPurifier for rich text.

### 4.10 Flawed Honeypot / Client-Side Delay Illusion
* **File:** `app/Controllers/AuthController.php` (Lines 25–29, 925)
* **Defect:** The login endpoint checks `if (!Session::get('captcha_passed'))`. However, `/api/captcha/verify` simply checks if 2 seconds have elapsed since page load and sets `captcha_passed = true` in the session.
* **Impact:** Automated scripts can bypass this check simply by waiting 2.1 seconds before making the API call. No real CAPTCHA challenge is performed.

### 4.11 CSRF Token Validation Gaps
* **File:** `app/Config/routes.php`
* **Defect:** Multiple state-changing `POST` endpoints do not enforce CSRF validation. For example:
  - `/api/tools/linkedin-analyze` (`ToolsController::analyzeLinkedin()`)
  - `/mock-interview/start` (`ToolsController::startMockInterview()`)
  - Certain API endpoints assume AJAX requests are inherently immune to CSRF.
* **Impact:** State-changing actions can be triggered cross-site if the user is authenticated.

---

# 5. DATABASE ARCHITECTURE, SCHEMA DRIFT & QUERY AUDIT

### 5.1 Dual Out-of-Sync Migration Systems
The project maintains two distinct migration implementations:
1. **CLI Runner (`database/migrate.php`):** Tracks executed migrations in table `migration_history`.
2. **Web Admin Runner (`AdminController.php:5255`):** Tracks executed migrations in table `migrations`.

Neither runner synchronizes with the other. A migration applied via the CLI is unknown to the web panel, causing errors when an administrator runs migrations from the UI.

### 5.2 Missing Core Geographical Columns in `schema.sql`
* **File:** `database/schema.sql`
* **Defect:** The base `jobs` table definition in `schema.sql` lacks the following columns:
  - `state_id INT`
  - `district_id INT`
  - `taluka_id INT`
  - `village_id INT`
* **Impact:** When a developer or hosting engineer deploys the database using `schema.sql` following `HOSTINGER_GUIDE.md`, any attempt to post a job fails with `Unknown column 'state_id' in 'field list'`.

### 5.3 Fulltext Index Column Mismatch Crash
* **File:** `app/Models/Job.php:20` vs `database/schema.sql:188`
* **Query in `Job.php`:**
  ```sql
  MATCH(j.title, j.description, j.location_text) AGAINST (:query IN BOOLEAN MODE)
  ```
* **Index in `schema.sql`:**
  ```sql
  FULLTEXT KEY ft_jobs (title, description, requirements)
  ```
* **Failure:** In MySQL, a `MATCH()` clause against multiple columns requires an exact matching multi-column `FULLTEXT` index. Because the columns differ (`location_text` vs `requirements`), MySQL crashes with:
  `SQLSTATE[HY000]: General error: 1191 Can't find FULLTEXT index matching the column list`.

### 5.4 Missing Indexes on High-Traffic Foreign Keys & Search Fields
The following frequently queried foreign keys and status columns lack database indexes:
* `job_applications.candidate_id` (Filtered on candidate dashboard views)
* `messages.sender_id`, `messages.receiver_id`, `messages.is_read` (Queried on every 15s notification poll)
* `interview_schedules.candidate_id`, `interview_schedules.status`
* `jobs.status`, `jobs.created_at`, `jobs.deadline`

Without compound indexes on `(status, created_at)` and `(recruiter_id, status)`, job listing and filtering queries perform full table scans as the database grows.

### 5.5 Inefficient `ORDER BY RAND()` Queries
* **File:** `app/Controllers/ToolsController.php:275`
* **Code Evidence:**
  ```php
  $sql .= " ORDER BY RAND() LIMIT 5";
  ```
* **Defect:** In MySQL, `ORDER BY RAND()` assigns a random number to every row matching the condition and performs an in-memory or on-disk filesort. On large datasets, this causes severe query latency and CPU spikes.

---

# 6. PERFORMANCE, CONCURRENCY & SCALABILITY BOTTLENECKS

### 6.1 Database Denial-of-Service via 15-Second Sync Polling
* **File:** `app/Views/components/notification-dropdown.php:153`
* **Code Evidence:**
  ```javascript
  setInterval(syncNotifications, 15000);
  ```
* **Backend Processing (`NotificationController::sync()`):**
  Each sync execution triggers:
  1. `SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0`
  2. `SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0`
  3. `SELECT COUNT(*) FROM interview_schedules WHERE ...`
  4. Multi-table join fetching latest 5 unread alerts.
* **Impact Profile:**
  - 100 concurrent users = 26 queries/sec
  - 1,000 concurrent users = 266 queries/sec
  - 5,000 concurrent users = 1,333 queries/sec
* **Verdict:** MySQL connection pools will exhaust, resulting in 504 Gateway Timeouts for the entire application.

### 6.2 Synchronous Blocking Third-Party AI API Calls
* **Files:** `app/Core/helpers.php:1445, 1488` & `app/Controllers/ToolsController.php:183`
* **Code Evidence:**
  ```php
  $response = @file_get_contents($url, false, $context); // 15-second timeout
  ```
* **Defect:** External HTTP requests to Google Gemini and OpenAI are executed synchronously within the PHP web request thread using `file_get_contents()` with a 15-second timeout.
* **Impact:** If 10–20 users generate resumes or cover letters simultaneously, or if the external API experiences latency, all available PHP-FPM worker processes are blocked waiting for HTTP responses. The web server stops accepting new connections, taking down the entire website.

### 6.3 Memory Exhaustion during Unbuffered SQL Dumps
* **Files:** `app/Core/BackupManager.php:60-91` & `AdminController.php:5438`
* **Code Evidence:**
  ```php
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rows as $row) {
      $sqlDump .= "..."; // Concatenating millions of bytes into a single PHP string
  }
  ```
* **Defect:** Database backups fetch entire tables into memory using `fetchAll()` and concatenate the dump into a single variable in RAM.
* **Impact:** Once tables exceed 50–100 MB, the process crashes with `Fatal error: Allowed memory size of X bytes exhausted`.

### 6.4 Redis Driver Silently Ignored
* **File:** `app/Core/RedisClient.php`
* **Defect:** The codebase includes a `RedisClient` wrapper, but cache lookups across controllers and models bypass it completely, querying MySQL directly for static configurations and session lookups on every request.

---

# 7. UI/UX, ACCESSIBILITY & RESPONSIVE DESIGN CRITICISM

### 7.1 Global `overflow-x: hidden` Breaking Sticky Elements
* **File:** `public/css/responsive.css` (Lines 10–13)
* **Code Evidence:**
  ```css
  html, body {
      overflow-x: hidden;
      max-width: 100vw;
  }
  ```
* **Why this is bad:** Declaring `overflow-x: hidden` on both `html` and `body` breaks native CSS `position: sticky` behavior across all modern browser rendering engines (Blink, WebKit, Gecko).
* **Impact:** Dashboard sidebars, filter bars, sticky headers, and table navigation bars fail to stay fixed in place during scrolling.
* **Fix:** Remove `overflow-x: hidden` from `html, body` and apply it only to overflowing outer layout wrappers.

### 7.2 Broken Talent Search Resume Flow (403 Forbidden)
* **File:** `app/Views/recruiter/talent-search.php:113`
* **Issue:** Recruiters searching for candidate profiles see a "Download Resume" button. Clicking this button triggers an immediate `403 Access Denied` error because the candidate has not submitted an application to that recruiter's specific postings.
* **UX Impact:** Severe failure of user trust. Employers paying for access to a candidate resume database cannot download resumes from search results.

### 7.3 Unresponsive Data Tables on Mobile Viewports
* **Views Audited:** `admin/users.php`, `admin/jobs.php`, `recruiter/applications.php`
* **Defect:** Data tables containing 7 to 10 columns are rendered without responsive card layouts or dedicated scroll containers on mobile viewports.
* **Visual Result:** Content clips, action buttons are pushed off-screen, and horizontal layout breaks occur on screens narrower than 768px.

### 7.4 Inconsistent Button Hierarchies & Missing Loading States
* **Defect:** Buttons lack standard state management. Forms in `auth.login`, `auth.register`, and `recruiter.job-create` do not disable submit buttons on click.
* **Impact:** Users double-clicking submit buttons trigger duplicate requests, creating duplicate records or double charges.

### 7.5 Accessibility (WCAG 2.1 AA) Non-Compliance
* **Missing Labels:** Many form controls rely solely on `placeholder="..."` without associated `<label for="...">` elements.
* **Non-Semantic Elements:** Interactive buttons are implemented using `<div onclick="...">` or `<a href="#">` without `role="button"` or keyboard event listeners (`keydown` for Enter/Space).
* **Color Contrast Failures:** Muted text (`var(--text-muted)`) on light backgrounds has a contrast ratio below 3.1:1, failing the WCAG AA requirement of 4.5:1.

---

# 8. CODE QUALITY, ARCHITECTURAL FLAWS & MAINTAINABILITY DEBT

### 8.1 The 6,078-Line Monolithic `AdminController.php` God Class
* **Location:** `app/Controllers/AdminController.php` (Size: 293 KB, Lines: 6,078)
* **Defect:** Handles over 140 disparate responsibilities, including:
  - User and company moderation
  - Job approvals and scraping control
  - Database backups and migration runners
  - SMS gateway integration
  - Site settings and pricing configurations
  - CMS blog management and ad placements
* **Impact:** High cyclomatic complexity, tight coupling, impossible unit test coverage, and high regression risk for every modification.

### 8.2 Broken Error Handling Boot Sequence (Silent Failure)
* **Location:** `public/index.php:17-27`
* **Defect:**
  ```php
  // Lines 17-23:
  if (defined('APP_DEBUG') && APP_DEBUG) {
      error_reporting(E_ALL);
      ini_set('display_errors', '1');
  } else {
      error_reporting(0);
      ini_set('display_errors', '0');
  }
  // Lines 26-27:
  require_once __DIR__ . '/../app/Config/database.php';
  require_once __DIR__ . '/../app/Config/constants.php';
  ```
  `APP_DEBUG` is defined in `constants.php`. Because lines 17–23 execute before line 27, `defined('APP_DEBUG')` is always false during evaluation, forcing `error_reporting(0)` to run unconditionally.
* **Impact:** Errors are suppressed globally, making local debugging difficult and masking runtime exceptions.

### 8.3 Plaintext Password Leakage in Session Old Input
* **Location:** `app/Core/Validator.php:288-291` & `app/Controllers/AuthController.php:376`
* **Defect:**
  ```php
  // Validator.php:
  $_SESSION['_old_input'] = $this->data; // Dumps entire $_POST into session
  ```
  ```php
  // AuthController.php recruiterStep1Submit():
  Session::set('reg_step1', [
      'password' => $this->input('password'), // Plaintext password saved in session
  ]);
  ```
* **Impact:** Plaintext passwords are saved to disk in PHP session files (`/tmp` or `sess_*`), exposing credentials to anyone with read access to the hosting server's session directory.

### 8.4 Registration Company Hijacking & State Overwrite Bug
* **Location:** `app/Controllers/AuthController.php:521-550`
* **Code Evidence:**
  ```php
  $stmt = $db->prepare("SELECT id FROM companies WHERE LOWER(name) = LOWER(:n) LIMIT 1");
  $stmt->execute(['n' => $companyName]);
  $existing = $stmt->fetch();
  if ($existing) {
      $companyId = (int) $existing['id'];
      $db->prepare("UPDATE companies SET city = :city, address = :addr ... WHERE id = :cid")
         ->execute([...]);
  }
  ```
* **Vulnerability:** When a new recruiter registers and inputs a company name that matches an existing company (case-insensitively):
  1. The system associates the new unverified user with that existing company ID.
  2. The system overwrites the existing company's address, city, state, district, and pincode with the new registrant's input.
* **Impact:** Any malicious user can hijack an existing corporate profile and corrupt company directory information.

---

# 9. COMPREHENSIVE THREAT MODEL MATRIX

| Threat ID | Threat Description | Attack Surface | Attack Scenario | Impact | Likelihood | Severity | Mitigation |
| :---: | :--- | :--- | :--- | :--- | :---: | :---: | :--- |
| **TH-01** | Payment Verification Bypass | `/recruiter/payment/verify` | Attacker passes arbitrary transaction ID when gateway keys are empty or manipulates order amount to ₹1. | Free access to paid subscriptions; revenue loss. | HIGH | 🔴 CRITICAL | Remove fallback branches; verify amount & currency server-to-server. |
| **TH-02** | Confidential KYC Exfiltration | `/uploads/documents/` | Attacker scans public directory to download recruiter GST certificates, PAN cards, and incorporation proofs. | Data breach; GDPR / Indian IT Act violations; corporate identity theft. | HIGH | 🔴 CRITICAL | Relocate to `writable/uploads/documents/` with authenticated streaming. |
| **TH-03** | Arbitrary File Upload / RCE | `/admin/system/update` | Attacker with admin access or via CSRF uploads a ZIP file containing a PHP web shell. | Complete server takeover and host OS command execution. | MED | 🔴 CRITICAL | Remove ZIP extraction functionality completely. |
| **TH-04** | Plaintext Database Leak | `hostinger_env.env` | Attacker reads exposed environment files in the git repository. | Complete database compromise; exfiltration of all user data. | HIGH | 🔴 CRITICAL | Rotate credentials immediately; purge environment files from git history. |
| **TH-05** | Guest Privilege Escalation | `/interview/room?panel_token=X` | User clicks panelist link; session is mutated to `user_role = recruiter`. | User gains unauthorized access to recruiter endpoints. | HIGH | 🟠 HIGH | Store panelist tokens in an isolated session key without modifying role. |
| **TH-06** | Admin Account Hijacking via XSS | Chatbot Feedback Admin Modal | Attacker submits XSS payload in chatbot; admin views feedback log; payload executes in admin context. | Full administrative session takeover. | MED | 🟠 HIGH | Sanitize inputs; use `innerText` or DOM text nodes instead of `innerHTML`. |
| **TH-07** | Database Denial-of-Service | `/notifications/sync` | Hundreds of clients poll the sync endpoint every 15s, executing multi-table joins. | MySQL thread pool exhaustion; 504 Gateway Timeouts. | HIGH | 🟠 HIGH | Throttle polling to 60s; use timestamp-based lookups or WebSockets. |
| **TH-08** | Fulltext Search Crash | `/jobs?q=keyword` | Candidate searches for jobs using keywords; MySQL throws missing fulltext index error. | Complete breakdown of core search functionality. | HIGH | 🟠 HIGH | Recreate fulltext index matching `(title, description, location_text)`. |
| **TH-09** | Host Header Password Reset Attack | `/forgot-password` | Attacker supplies spoofed `Host` header; reset emails contain links pointing to attacker's server. | Candidate and recruiter account takeovers. | MED | 🟡 MEDIUM | Enforce `BASE_URL` from configuration rather than `$_SERVER['HTTP_HOST']`. |
| **TH-10** | Web Cache Poisoning | `/login`, `/verify-otp` | Edge cache caches pages with `Cache-Control: public, max-age=60`. | Sensitive OTPs and tokens served to third parties. | MED | 🟡 MEDIUM | Enforce `no-store, no-cache` headers on all dynamic and session-based routes. |

---

# 10. DETAILED FINDINGS CATALOG (STANDARD SEVERITY FORMAT)

## [CRITICAL] Payment Gateway Signature & Amount Verification Bypass
* **Category:** Security / Business Logic
* **Location:** `app/Controllers/RecruiterController.php:1811-1830`
* **Problem:** A mock fallback branch sets `$success = true` if gateway keys are missing. Furthermore, successful payments are verified without checking that `amount` matches `plan.price`.
* **Why this is bad:** Users can obtain enterprise subscriptions for free or for ₹1.
* **Risk:** Direct financial loss and unauthorized feature access.
* **Recommended Fix:** Remove all mock branches. Make a server-side API call to Stripe/Razorpay and verify that `amount == plan.price * 100` and `currency == 'INR'` before activating the subscription.
* **Priority:** Immediate

## [CRITICAL] Confidential Corporate KYC Documents Exposed in Web Root
* **Category:** Security / Data Privacy
* **Location:** `app/Core/helpers.php:278-283` & `app/Controllers/RecruiterController.php:1738`
* **Problem:** Corporate verification documents (GST, PAN, incorporation licenses) are uploaded to `public/uploads/documents/`.
* **Why this is bad:** Unauthenticated HTTP clients can download sensitive corporate and government tax documents directly.
* **Risk:** Compliance violations, legal liability, and identity fraud.
* **Recommended Fix:** Move the target upload folder to `writable/uploads/documents/`. Create an authenticated controller route that verifies ownership before streaming files.
* **Priority:** Immediate

## [CRITICAL] Remote Code Execution via Admin ZIP File Extraction
* **Category:** Security / Architecture
* **Location:** `app/Controllers/AdminController.php:5726-5736`
* **Problem:** `ZipArchive::extractTo(ROOT_PATH)` extracts uploaded archive contents directly into the project root without signature checks or path validation.
* **Why this is bad:** An attacker can upload a zip containing malicious PHP scripts or overwrite core framework files.
* **Risk:** Full remote operating system compromise.
* **Recommended Fix:** Remove the ZIP upload and extraction endpoint entirely. Use version control or automated pipelines for deployments.
* **Priority:** Immediate

## [CRITICAL] Plaintext Production Database Credentials Committed to Repository
* **Category:** Security
* **Location:** `hostinger_env.env:8-17`
* **Problem:** Real production database hostnames, usernames, and passwords are saved in repository files.
* **Why this is bad:** Anyone with repository access can connect directly to the live production database.
* **Risk:** Full database breach, data loss, or ransomware compromise.
* **Recommended Fix:** Rotate production database passwords immediately. Delete `hostinger_env.env` and ensure `*.env` is listed in `.gitignore`.
* **Priority:** Immediate

## [HIGH] Session Role Escalation via Guest Panelist URL Token
* **Category:** Security / Authorization
* **Location:** `app/Controllers/InterviewController.php:7-28`
* **Problem:** Accessing an interview room with `?panel_token=...` overwrites the active session with `user_role = 'recruiter'` and a negative `user_id`.
* **Why this is bad:** Visitors or jobseekers can escalate their session privileges to recruiter status.
* **Risk:** Privilege escalation and application state corruption.
* **Recommended Fix:** Store panelist authorization in a dedicated session variable (`$_SESSION['guest_panel_token']`) without touching standard user authentication keys.
* **Priority:** Immediate

## [HIGH] Broken Talent Search Resume Downloads
* **Category:** Bug / UX
* **Location:** `app/Controllers/PageController.php:336-351` & `app/Views/recruiter/talent-search.php:113`
* **Problem:** Resume download permission checks require that the candidate has previously applied to one of the recruiter's jobs.
* **Why this is bad:** Recruiters browsing the candidate pool in Talent Search receive a `403 Access Denied` error when trying to download resumes of candidates who have not yet applied to them.
* **Risk:** Broken core feature for paying employer customers.
* **Recommended Fix:** Update `downloadResume()` to allow downloads if the recruiter has an active subscription plan that includes resume views.
* **Priority:** High

## [HIGH] Database Polling Denial-of-Service
* **Category:** Performance / Scalability
* **Location:** `app/Controllers/NotificationController.php:142-250` & `app/Views/components/notification-dropdown.php:153`
* **Problem:** Client browsers poll `/notifications/sync` every 15 seconds, triggering 4 to 6 multi-table SQL joins per request.
* **Why this is bad:** Creates a continuous query load that will exhaust database connections as concurrent users increase.
* **Risk:** Database performance degradation and site-wide 504 Gateway Timeout errors.
* **Recommended Fix:** Increase the polling interval to 60+ seconds and replace multi-table joins with a lightweight timestamp-based change check.
* **Priority:** High

## [HIGH] Fulltext Search Query Failure on Mismatched Column Index
* **Category:** Database / Bug
* **Location:** `app/Models/Job.php:20` & `database/schema.sql:188`
* **Problem:** The query searches `(title, description, location_text)`, but the index is defined on `(title, description, requirements)`.
* **Why this is bad:** MySQL returns a fatal error when prepared statement modes require an exact index match.
* **Risk:** Keyword job searches fail with 500 server errors.
* **Recommended Fix:** Alter the database table to add a fulltext index matching `(title, description, location_text)`.
* **Priority:** High

## [HIGH] Dual Competing Migration Systems & Schema Drift
* **Category:** Architecture / Database
* **Location:** `database/migrate.php` vs `app/Controllers/AdminController.php:5255`
* **Problem:** Two separate migration trackers (`migration_history` and `migrations`) operate independently. Additionally, `schema.sql` is missing geographical columns on the `jobs` table.
* **Why this is bad:** CLI migrations do not update the web admin panel, leading to execution collisions. Fresh deployments fail when posting jobs due to missing columns.
* **Risk:** Deployment failures and corrupted database state.
* **Recommended Fix:** Unify migrations into a single runner referencing the `migrations` table. Update `schema.sql` to match the current database schema.
* **Priority:** High

## [MEDIUM] Boot Sequence Bug Suppressing Error Display
* **Category:** Bug / Code Quality
* **Location:** `public/index.php:17-27`
* **Problem:** `APP_DEBUG` is evaluated before configuration files are loaded, causing `error_reporting(0)` to run unconditionally.
* **Why this is bad:** PHP suppresses all runtime warnings and error traces, complicating development and debugging.
* **Risk:** Critical runtime errors go unnoticed in development environments.
* **Recommended Fix:** Move the configuration loading statements above the error reporting initialization in `public/index.php`.
* **Priority:** Medium

## [MEDIUM] Plaintext Passwords Saved to Session Storage
* **Category:** Security / Data Privacy
* **Location:** `app/Core/Validator.php:288-291` & `app/Controllers/AuthController.php:376`
* **Problem:** Raw `$_POST` data and multi-step registration forms store plaintext passwords in `$_SESSION`.
* **Why this is bad:** Unencrypted user credentials are saved to session files on the server's filesystem.
* **Risk:** Credential exposure if session storage is accessed or leaked.
* **Recommended Fix:** Exclude sensitive fields (`password`, `password_confirmation`, `credit_card`) before saving old input to the session.
* **Priority:** Medium

## [MEDIUM] Host Header Poisoning in Base URL Generation
* **Category:** Security
* **Location:** `app/Config/constants.php:28-40`
* **Problem:** `BASE_URL` is dynamically generated using the untrusted `$_SERVER['HTTP_HOST']` header.
* **Why this is bad:** Attackers can manipulate password reset and notification links sent in emails.
* **Risk:** Account hijacking via poisoned password reset URLs.
* **Recommended Fix:** Use the configured `APP_URL` from `.env` instead of relying on `HTTP_HOST`.
* **Priority:** Medium

## [MEDIUM] Public Web Cache Headers on Session-Dependent Routes
* **Category:** Security / Performance
* **Location:** `app/Core/App.php:66-74`
* **Problem:** Routes outside of recruiter, seeker, admin, and messages receive `Cache-Control: public, max-age=60`.
* **Why this is bad:** Authentication and verification pages (e.g., `/verify-otp`, `/login`) can be cached by shared proxies and CDNs.
* **Risk:** Sensitive user data, flash messages, or CSRF tokens served to unintended visitors.
* **Recommended Fix:** Set `no-store, no-cache` headers on all pages that handle user sessions, authentication, or dynamic forms.
* **Priority:** Medium

## [LOW] Global `overflow-x: hidden` Breaking Sticky Elements
* **Category:** UI / CSS
* **Location:** `public/css/responsive.css:10-13`
* **Problem:** Setting `overflow-x: hidden` on both `html` and `body` breaks CSS `position: sticky`.
* **Why this is bad:** Sidebars and sticky headers do not remain in place as users scroll through dashboard pages.
* **Risk:** Degraded user experience and navigation difficulty.
* **Recommended Fix:** Remove `overflow-x: hidden` from `html, body` and apply it only to overflowing layout wrapper containers.
* **Priority:** Low

---

# 11. PRIORITIZED 4-PHASE REMEDIATION ROADMAP

```mermaid
graph TD
    Phase1["Phase 1: Immediate Critical Fixes (Within 24 Hours)"] --> Phase2["Phase 2: High-Risk Bugs & Permissions (Before Production)"]
    Phase2 --> Phase3["Phase 3: Architecture & Performance Optimization"]
    Phase3 --> Phase4["Phase 4: UI/UX, Accessibility & Polish"]
```

### Phase 1 — Fix Immediately (Within 24 Hours)
1. **Patch Payment Gateways:** In `app/Controllers/RecruiterController.php`, remove the mock payment fallback branch and enforce server-side amount and currency checks for Stripe and Razorpay transactions.
2. **Secure Verification Documents:** Relocate `public/uploads/documents/` to `writable/uploads/documents/`. Stream files strictly through an authenticated controller verifying recruiter/admin authorization.
3. **Remove Update ZIP Extraction:** Delete the arbitrary ZIP extraction mechanism in `app/Controllers/AdminController.php`.
4. **Purge Committed Credentials:** Revoke and rotate production database credentials. Delete `hostinger_env.env` and add `*.env` to `.gitignore`.
5. **Fix Guest Panelist Session Role Mutation:** In `app/Controllers/InterviewController.php`, isolate panel token handling into `$_SESSION['guest_panel_token']` without modifying `user_role` or `user_id`.

### Phase 2 — Fix Before Production Deployment
1. **Fix Talent Search Resume Downloads:** In `app/Controllers/PageController.php:336-351`, update authorization logic to check recruiter subscription status rather than requiring prior job applications.
2. **Synchronize Database Schemas:** Add missing geographical columns (`state_id`, `district_id`, `taluka_id`, `village_id`) to `jobs` in `database/schema.sql` and recreate the fulltext search index to match `(title, description, location_text)`.
3. **Sanitize Session Storage:** In `app/Core/Validator.php` and `app/Controllers/AuthController.php`, strip sensitive fields (`password`, `password_confirmation`) before saving data to `$_SESSION['_old_input']`.
4. **Fix Error Reporting Boot Sequence:** Reorder `public/index.php` so configuration constants are loaded before error reporting is initialized.
5. **Throttle Notification Polling:** In `app/Views/components/notification-dropdown.php`, increase the polling interval from 15s to 60s and optimize the backend query to check a lightweight timestamp.

### Phase 3 — Architecture & Scalability Improvements
1. **Decompose Monolithic Controllers:** Refactor `AdminController.php` (6,078 lines) into distinct domain controllers: `AdminSystemController`, `AdminModerationController`, `AdminBillingController`, and `AdminCMSController`.
2. **Unify Migration Runners:** Consolidate `database/migrate.php` and `AdminController::runMigrations()` into a single migration engine referencing the `migrations` table.
3. **Stream Database Backups:** In `app/Core/BackupManager.php`, stream SQL export data directly to disk using unbuffered queries rather than accumulating entire tables into a PHP string in memory.
4. **Asynchronous External API Calls:** Move third-party AI requests (Gemini/OpenAI) and email dispatching to a database-backed background job queue to prevent blocking PHP web workers.

### Phase 4 — UI/UX, Accessibility & Polish
1. **Fix Sticky CSS Positioning:** Remove `overflow-x: hidden` from `html, body` in `public/css/responsive.css` to restore native sticky positioning for sidebars and headers.
2. **Standardize Form States:** Add `disabled` states and loading spinners to all form submit buttons to prevent double-click submissions.
3. **Improve Mobile Table Layouts:** Wrap all data tables in dedicated responsive scroll containers (`.table-responsive`) or convert them to card layouts on screens narrower than 768px.
4. **Achieve WCAG 2.1 AA Compliance:** Add descriptive `<label>` elements to all form fields, ensure interactive elements use native semantic tags (`<button>`, `<a>`), and adjust text contrast to meet minimum 4.5:1 ratios.
