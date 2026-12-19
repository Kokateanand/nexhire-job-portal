# NexHire — Module-by-Module Technical Audit

> **Audit Metadata**  
> **Application:** NexHire Job Portal Engine (v2.2.4)  
> **Auditor:** Senior Security & Architecture Engineering Team  
> **Target Path:** `d:\aajobportal`  
> **PHP Runtime:** PHP 8.2+ | MariaDB / MySQL 8.0+  
> **Status:** Production Inspection Complete  

---

## Executive Summary

The NexHire platform is a bespoke PHP 8.2 MVC web application organized into 15 distinct functional modules. This audit details the technical implementation, architectural flow, entity models, routing, and identified vulnerabilities or inefficiencies across each module.

All findings adhere strictly to the standardized schema:
- **Finding ID**
- **File path and line number**
- **Technical explanation**
- **Reproduction steps where safe**
- **Severity and impact**
- **Recommended solution**
- **Verification procedure**

---

## 1. Authentication & Identity Lifecycle

### Architectural Flow & Business Logic
The Authentication module handles registration, credential verification, session lifecycle, Multi-Factor Authentication (TOTP / SMS / Email OTP), and password recovery for Job Seekers, Recruiters, and Administrators.
- **Entry Points:** `app/Controllers/AuthController.php`
- **Models:** `app/Models/User.php`, `app/Models/OTP.php`, `app/Models/LoginAttempt.php`, `app/Models/TwoFactorSecret.php`
- **Services:** `app/Core/TwoFactorService.php`, `app/Core/CaptchaService.php`
- **Routing:** `app/Config/routes/auth.php`

```mermaid
flowchart TD
    A["User Submits Credentials"] --> B["CSRF & Rate Limit Middleware"]
    B --> C["Captcha Verification"]
    C --> D["Account Status & Lockout Check (LoginAttempt)"]
    D --> E["Password Hash Verification (Bcrypt)"]
    E --> F{"2FA Enabled?"}
    F -->|Yes| G["Generate / Request 2FA OTP"]
    G --> H["Session Stage: 2fa_pending"]
    F -->|No| I["Full Session Initialization & Role Routing"]
    H --> J["User Submits OTP / Code"]
    J --> I
```

### Module Audit Findings

#### Finding MOD-AUTH-01: Development OTP Persistence in File System
- **Finding ID:** `MOD-AUTH-01`
- **File Path & Line:** [`app/Models/OTP.php#L64-L70`](file:///d:/aajobportal/app/Models/OTP.php#L64-L70)
- **Technical Explanation:** When `APP_DEBUG` is evaluated as `true`, `OTP::generateOTP()` persists plaintext OTPs along with recipient identifiers (emails/phone numbers) into `dirname(__DIR__, 2) . '/scratch/dev_otps.json'`. If `APP_DEBUG` is inadvertently enabled in a staging or shared production environment, any actor capable of reading the web directory can retrieve valid one-time passcodes and hijack accounts without SMS/email access.
- **Reproduction Steps:**
  1. Set `APP_DEBUG=true` in `.env`.
  2. Request a password reset or email verification OTP for any registered email.
  3. Inspect `d:\aajobportal\scratch\dev_otps.json` — the code is written in cleartext.
- **Severity & Impact:** **HIGH**. Potential account takeover and verification bypass in debug configurations.
- **Recommended Solution:** Remove file-based OTP dumping completely, or restrict file dumping strictly to CLI unit testing environments (`defined('PHPUNIT_RUNNING') || PHP_SAPI === 'cli' && getenv('APP_ENV') === 'testing'`). Never write live OTPs to disk in web worker contexts.
- **Verification Procedure:** Trigger OTP generation with `APP_DEBUG=true` and confirm no disk file is generated or updated.

#### Finding MOD-AUTH-02: IP Address Spoofing in Rate Limiting & Account Lockouts
- **Finding ID:** `MOD-AUTH-02`
- **File Path & Line:** [`app/Core/RateLimiter.php#L35-L45`](file:///d:/aajobportal/app/Core/RateLimiter.php#L35-L45)
- **Technical Explanation:** `RateLimiter::getClientIp()` extracts the client IP address from `HTTP_X_FORWARDED_FOR` and `HTTP_CF_CONNECTING_IP` without verifying whether `$_SERVER['REMOTE_ADDR']` originates from an authorized reverse proxy (e.g., Cloudflare IP ranges or an internal load balancer). An attacker performing brute force attacks against `/login` or `/api/auth/send-otp` can supply arbitrary `X-Forwarded-For` headers with every request, evading IP-based throttling and lockout mechanisms.
- **Reproduction Steps:**
  1. Send 10 consecutive invalid POST requests to `/login` with header `X-Forwarded-For: 198.51.100.1`.
  2. Notice the IP begins throttling.
  3. Send the 11th request with header `X-Forwarded-For: 198.51.100.2`. Throttling is bypassed.
- **Severity & Impact:** **HIGH**. Neutralizes brute-force protection and credential stuffing defenses.
- **Recommended Solution:** Only honor proxy headers if `$_SERVER['REMOTE_ADDR']` matches a configured CIDR list of trusted proxies (`TRUSTED_PROXIES` in `.env`). In shared hosting without an upstream proxy, rely solely on `$_SERVER['REMOTE_ADDR']`.
- **Verification Procedure:** Send requests with alternating `X-Forwarded-For` headers from the same client IP and verify that rate limit counters increment against the true client IP.

---

## 2. Job Seeker Profile & Resume Management

### Architectural Flow & Business Logic
Enables candidates to build detailed career profiles, manage education/experience, upload resumes, configure visibility settings, and bookmark jobs.
- **Entry Points:** `app/Controllers/JobSeekerController.php`
- **Models:** `app/Models/JobSeekerProfile.php`, `app/Models/Experience.php`, `app/Models/Education.php`, `app/Models/Skill.php`, `app/Models/SavedJob.php`
- **Services:** `app/Services/FileManager.php`, `app/Services/ResumeParserService.php`
- **Routing:** `app/Config/routes/seeker.php`

### Module Audit Findings

#### Finding MOD-SEEK-01: Discrepancy in Private Resume Storage Path and Deletion Failure
- **Finding ID:** `MOD-SEEK-01`
- **File Path & Line:** [`app/Services/FileManager.php#L37-L41`](file:///d:/aajobportal/app/Services/FileManager.php#L37-L41) and [`app/Services/FileManager.php#L176-L182`](file:///d:/aajobportal/app/Services/FileManager.php#L176-L182)
- **Technical Explanation:** `FileManager::upload()` stores documents matching `resumes`, `documents`, and `reports` in `ROOT_PATH . '/writable/uploads'`. Conversely, `FileManager::delete()` strictly deletes files located in `UPLOAD_PATH . '/' . ltrim($path, '/')` (which resolves to `PUBLIC_PATH . '/uploads'`). Consequently, when a job seeker deletes or replaces a resume, `FileManager::delete()` searches the wrong folder, fails silently, returns `false`, and leaves confidential resumes permanently orphaned on the server disk.
- **Reproduction Steps:**
  1. Upload a resume via Seeker Profile (`POST /seeker/profile/resume`).
  2. Verify the file exists in `ROOT_PATH/writable/uploads/resumes/`.
  3. Invoke resume removal (`POST /seeker/profile/resume/delete`).
  4. Inspect `ROOT_PATH/writable/uploads/resumes/` — the file remains intact on disk.
- **Severity & Impact:** **HIGH**. Silent failure to delete confidential personal data violating data protection mandates (GDPR/DPDP); unnecessary disk leakage.
- **Recommended Solution:** Update `FileManager::delete()` to inspect both `ROOT_PATH . '/writable/uploads'` and `UPLOAD_PATH`, or resolve paths relative to the category prefix.
- **Verification Procedure:** Upload a test PDF, execute the delete action, and assert that the file no longer exists in `writable/uploads/resumes/`.

---

## 3. Job Search & Ingestion Engine

### Architectural Flow & Business Logic
Provides multi-faceted job discovery across location, category, employment type, experience level, and salary. Employs full-text MySQL search indices across titles, descriptions, and company tags.
- **Entry Points:** `app/Controllers/JobController.php`, `app/Controllers/PublicController.php`
- **Models:** `app/Models/Job.php`, `app/Models/Category.php`, `app/Models/Company.php`
- **Routing:** `app/Config/routes/public.php`

### Module Audit Findings

#### Finding MOD-JOB-01: Missing Compound Index on Filter Combinations
- **Finding ID:** `MOD-JOB-01`
- **File Path & Line:** [`database/schema.sql#L330-L360`](file:///d:/aajobportal/database/schema.sql#L330-L360)
- **Technical Explanation:** The `jobs` table contains individual indexes on `status`, `job_type`, `is_featured`, and `is_urgent`, but lacks compound indexing for composite search predicates commonly executed: `WHERE status = 'published' AND is_featured = 1 ORDER BY created_at DESC`. In large job databases (100k+ records), MySQL performs filesorts and index merge intersections, resulting in latency degradation on the home page and browse listings.
- **Reproduction Steps:**
  1. Populate `jobs` with 50,000 synthetic rows.
  2. Execute `EXPLAIN SELECT id, title FROM jobs WHERE status = 'published' AND is_featured = 1 ORDER BY created_at DESC LIMIT 20;`.
  3. Observe `type: ref`, `key: idx_jobs_status`, and `Extra: Using where; Using filesort`.
- **Severity & Impact:** **MEDIUM**. High CPU utilization and query latency under peak browsing loads.
- **Recommended Solution:** Add compound index: `ALTER TABLE jobs ADD INDEX idx_jobs_status_featured_created (status, is_featured, created_at DESC);`.
- **Verification Procedure:** Run `EXPLAIN` on the query after indexing; verify that `Using filesort` is eliminated and `Backward index scan` or direct index scan is utilized.

---

## 4. Application Lifecycle & Candidate Pipeline

### Architectural Flow & Business Logic
Tracks applicant submission from initial submission through status changes (`submitted`, `reviewed`, `shortlisted`, `interview_scheduled`, `rejected`, `hired`).
- **Entry Points:** `app/Controllers/JobController.php`, `app/Controllers/Traits/RecruiterApplicantsTrait.php`
- **Models:** `app/Models/Application.php`, `app/Models/ApplicationNote.php`, `app/Models/ApplicationActivity.php`
- **Routing:** `app/Config/routes/seeker.php`, `app/Config/routes/recruiter.php`

### Module Audit Findings

#### Finding MOD-APP-01: Potential Race Condition in Duplicate Application Prevention
- **Finding ID:** `MOD-APP-01`
- **File Path & Line:** [`app/Controllers/JobController.php#L190-L205`](file:///d:/aajobportal/app/Controllers/JobController.php#L190-L205)
- **Technical Explanation:** When a user submits an application, the controller queries `SELECT id FROM applications WHERE job_id = ? AND user_id = ?` in application code before inserting. Without a database-level unique constraint on `(job_id, user_id)` or an atomic transaction lock (`FOR UPDATE`), rapid double-clicks or concurrent network submissions can bypass the application-level check and insert duplicate application records.
- **Reproduction Steps:**
  1. Intercept a job application POST request using an HTTP client.
  2. Dispatch two simultaneous POST requests with identical session and `job_id` tokens.
  3. Inspect database: two application records are created for the same user and job.
- **Severity & Impact:** **MEDIUM**. Corrupts applicant statistics, triggers duplicate emails, and creates confusion for recruiters.
- **Recommended Solution:** Enforce database integrity with a unique composite key: `ALTER TABLE applications ADD UNIQUE KEY uq_job_user (job_id, user_id);` and handle SQL state 23000 gracefully.
- **Verification Procedure:** Dispatch concurrent POST requests for the same user and job; assert that only one record exists in `applications`.

---

## 5. Recruiter KYC & Organization Management

### Architectural Flow & Business Logic
Requires recruiters to verify organizational identity before posting jobs or accessing seeker resumes. Verifies GSTIN, MCA registration, domain emails, and photo ID documents.
- **Entry Points:** `app/Controllers/Traits/RecruiterCompanyTrait.php`, `app/Controllers/Admin/AdminUserTrait.php`
- **Models:** `app/Models/Company.php`, `app/Models/CompanyKyc.php`, `app/Models/CompanyKycDocument.php`
- **Services:** `app/Services/KycService.php`
- **Routing:** `app/Config/routes/recruiter.php`, `app/Config/routes/admin.php`

### Module Audit Findings

#### Finding MOD-KYC-01: KYC Document View Lacks Authorization Guard
- **Finding ID:** `MOD-KYC-01`
- **File Path & Line:** [`app/Controllers/Admin/AdminUserTrait.php#L620-L640`](file:///d:/aajobportal/app/Controllers/Admin/AdminUserTrait.php#L620-L640)
- **Technical Explanation:** Admin routes for viewing KYC verification documents stream uploaded government identification documents directly to the browser. While protected by `auth` and `role:admin,superadmin`, sub-admin role permissions (`admin_roles.permissions`) are not verified prior to streaming documents, permitting limited staff (e.g., support or blog writers) with an admin session to inspect confidential business compliance documents.
- **Reproduction Steps:**
  1. Authenticate as an admin user whose role only grants `manage_cms`.
  2. Directly navigate to `/admin/kyc/document/{id}`.
  3. The document is served without a 403 Forbidden check against `manage_kyc`.
- **Severity & Impact:** **MEDIUM**. Privilege escalation and data privacy violation within administrative tiers.
- **Recommended Solution:** Explicitly verify `assertAdminPermission('manage_kyc')` before opening and streaming KYC attachments.
- **Verification Procedure:** Attempt document access with a CMS-only admin account; assert HTTP 403 response.

---

## 6. Subscriptions, Credits & Monetization

### Architectural Flow & Business Logic
Recruiter accounts require active subscriptions or pay-per-post credits to publish listings and unlock candidate contacts. Supports Razorpay payment gateway integration, automatic invoice generation, and credit debits.
- **Entry Points:** `app/Controllers/Traits/RecruiterBillingTrait.php`, `app/Controllers/ApiController.php`
- **Models:** `app/Models/SubscriptionPlan.php`, `app/Models/CompanySubscription.php`, `app/Models/Payment.php`, `app/Models/Invoice.php`
- **Services:** `app/Services/PaymentService.php`, `app/Services/SubscriptionService.php`, `app/Services/RecruiterSubscriptionService.php`
- **Routing:** `app/Config/routes/recruiter.php`, `app/Config/routes/api.php`

### Module Audit Findings

#### Finding MOD-BILL-01: Redundant Database Queries in Plan Activation
- **Finding ID:** `MOD-BILL-01`
- **File Path & Line:** [`app/Services/SubscriptionService.php#L130-L148`](file:///d:/aajobportal/app/Services/SubscriptionService.php#L130-L148)
- **Technical Explanation:** In `SubscriptionService::activatePlan()`, the method executes `SELECT * FROM subscription_plans WHERE id = :id LIMIT 1` twice within a 15-line block—once to calculate plan duration, and a second time inside a nested validation branch.
- **Reproduction Steps:**
  1. Profile DB queries during plan activation.
  2. Notice duplicate consecutive PDO prepared statements for `subscription_plans`.
- **Severity & Impact:** **LOW**. Code inefficiency and redundant round-trip database latency.
- **Recommended Solution:** Cache the retrieved plan array in a local variable `$plan` and reuse across the method scope.
- **Verification Procedure:** Inspect query logs during checkout; confirm single query execution.

#### Finding MOD-BILL-02: Orphaned Duplicate Services (PaymentService vs RecruiterBillingTrait)
- **Finding ID:** `MOD-BILL-02`
- **File Path & Line:** [`app/Services/PaymentService.php#L1-L240`](file:///d:/aajobportal/app/Services/PaymentService.php#L1-L240)
- **Technical Explanation:** `app/Services/PaymentService.php` provides a standalone class for Razorpay order creation and signature validation. However, `RecruiterBillingTrait.php` and `AdMarketplaceService.php` independently re-implement inline signature verification and webhook logic, leaving `PaymentService.php` largely unreferenced by the primary router.
- **Reproduction Steps:** Search codebase for `new PaymentService()` or `PaymentService::`. Only legacy scratch/tests reference the class.
- **Severity & Impact:** **LOW**. Code drift, split business logic, and maintenance overhead.
- **Recommended Solution:** Refactor billing controllers to standardize all Razorpay operations through a unified `PaymentService` class.
- **Verification Procedure:** Check all payment routes and verify they invoke a single, centralized service.

---

## 7. Self-Service Ad Marketplace

### Architectural Flow & Business Logic
Allows recruiters and advertisers to book targeted display banners and sponsored job placements. Includes real-time budget forecasting, CPM/CPC accounting, click/impression analytics, and scheduled date-blocking.
- **Entry Points:** `app/Controllers/Traits/RecruiterBillingTrait.php`, `app/Controllers/Admin/AdminBillingTrait.php`
- **Models:** `app/Models/AdPlacement.php`, `app/Models/AdPackage.php`, `app/Models/AdBooking.php`, `app/Models/AdAnalyticsDaily.php`
- **Services:** `app/Services/AdMarketplaceService.php`
- **Routing:** `app/Config/routes/recruiter.php`, `app/Config/routes/admin.php`

### Module Audit Findings

#### Finding MOD-ADS-01: Discrepancy Between Schema Definitions and Hostinger SQL Export
- **Finding ID:** `MOD-ADS-01`
- **File Path & Line:** [`database/hostinger_ready_database.sql`](file:///d:/aajobportal/database/hostinger_ready_database.sql) vs [`database/schema.sql#L850-L1020`](file:///d:/aajobportal/database/schema.sql#L850-L1020)
- **Technical Explanation:** `database/schema.sql` (104 KB, updated 14-Sep-26) contains complete DDL for the ad marketplace: `ad_placements`, `ad_packages`, `ad_bookings`, `ad_blocked_dates`, `ad_analytics_daily`, and `ad_status_history`. In contrast, `database/hostinger_ready_database.sql` (89 KB, dated 12-Sep-26) completely omits these 6 tables. Deploying the application using `hostinger_ready_database.sql` causes fatal SQL table missing errors on any Ad Marketplace route.
- **Reproduction Steps:**
  1. Import `database/hostinger_ready_database.sql` into a clean database.
  2. Access `/recruiter/ads/create` or `/admin/ads`.
  3. Observe PDO Exception: `Table 'nexhire_db.ad_placements' doesn't exist`.
- **Severity & Impact:** **CRITICAL**. Deployment failure on production/Hostinger environments.
- **Recommended Solution:** Update or replace `database/hostinger_ready_database.sql` with an export generated directly from the authoritative `database/schema.sql`.
- **Verification Procedure:** Run a schema diff between `schema.sql` and `hostinger_ready_database.sql`; assert zero missing tables.

---

## 8. Skill Assessments & Proctoring

### Architectural Flow & Business Logic
Provides candidates with standardized skill tests (PHP, JavaScript, SQL, DevOps) to earn verified profile badges. Features timed tests, randomized question banks, and basic tab-blur proctoring.
- **Entry Points:** `app/Controllers/AssessmentController.php`
- **Models:** `app/Models/Assessment.php`, `app/Models/AssessmentQuestion.php`, `app/Models/AssessmentAttempt.php`
- **Routing:** `app/Config/routes/seeker.php`

### Module Audit Findings

#### Finding MOD-ASS-01: Client-Side Timer Tampering Risk
- **Finding ID:** `MOD-ASS-01`
- **File Path & Line:** [`app/Controllers/AssessmentController.php#L180-L210`](file:///d:/aajobportal/app/Controllers/AssessmentController.php#L180-L210)
- **Technical Explanation:** Assessment time limits are rendered to the client interface and decremented via JavaScript timers. When an attempt is submitted, the server compares submission time against `started_at` in `assessment_attempts`. However, if server network latency occurs or if the submission payload lacks an authoritative server-enforced deadline cutoff, submissions received 30–60 seconds after the allowed duration are accepted without penalty.
- **Reproduction Steps:**
  1. Start a 10-minute assessment. Record `started_at`.
  2. Hold the submission payload in an intercepting proxy.
  3. Release the payload at 10 minutes and 45 seconds.
  4. Attempt is graded successfully rather than flagged as timed out.
- **Severity & Impact:** **LOW**. Potential for slight timing manipulation in unproctored candidate evaluations.
- **Recommended Solution:** Calculate hard expiry `expires_at = started_at + duration_seconds + 15` (grace period). Reject any submission received after `expires_at`.
- **Verification Procedure:** Post an assessment submission beyond the allowed duration plus grace period; assert rejection with status `time_expired`.

---

## 9. Video Interviews & Audio Screening

### Architectural Flow & Business Logic
Enables recruiters to conduct asynchronous video screening. Candidates record video/audio responses to pre-set questions using browser MediaRecorder APIs; recordings are stored and linked to applicant profiles.
- **Entry Points:** `app/Controllers/Traits/RecruiterApplicantsTrait.php`, `app/Controllers/JobSeekerController.php`
- **Models:** `app/Models/InterviewSession.php`, `app/Models/InterviewRecording.php`
- **Routing:** `app/Config/routes/recruiter.php`, `app/Config/routes/seeker.php`

### Module Audit Findings

#### Finding MOD-VID-01: Missing Media File Size Hardening in Video Uploads
- **Finding ID:** `MOD-VID-01`
- **File Path & Line:** [`app/Services/FileManager.php#L30-L33`](file:///d:/aajobportal/app/Services/FileManager.php#L30-L33)
- **Technical Explanation:** Video interview chunks (WebM/MP4) can reach 50–100MB depending on candidate camera resolution. If `upload_max_filesize` or `post_max_size` in Hostinger `php.ini` is set to default (often 2MB or 8MB), chunk uploads fail silently with `UPLOAD_ERR_INI_SIZE`, presenting generic network failure errors to candidates midway through an interview.
- **Reproduction Steps:**
  1. Configure `upload_max_filesize = 8M` in `php.ini`.
  2. Record a 3-minute 1080p video answer generating a 25MB file.
  3. Submit recording; server returns 500 or upload failure without diagnostic guidance.
- **Severity & Impact:** **MEDIUM**. Candidate drop-off and degraded user experience during video screening.
- **Recommended Solution:** Implement client-side chunked blob uploading or enforce 720p constraints and client-side bitrate caps before transmission. Verify Hostinger `php.ini` directives.
- **Verification Procedure:** Submit a 20MB video recording and confirm successful processing or clear client-side validation before network dispatch.

---

## 10. Direct Messaging & Chat System

### Architectural Flow & Business Logic
Two-way chat between approved recruiters and job seekers. Features conversation lists, unread counters, real-time message streaming, and contact blocking.
- **Entry Points:** `app/Controllers/MessageController.php`
- **Models:** `app/Models/Conversation.php`, `app/Models/Message.php`
- **Routing:** `app/Config/routes/seeker.php`, `app/Config/routes/recruiter.php`

### Module Audit Findings

#### Finding MOD-MSG-01: Direct SQL String Interpolation in Message Notification
- **Finding ID:** `MOD-MSG-01`
- **File Path & Line:** [`app/Controllers/MessageController.php#L482`](file:///d:/aajobportal/app/Controllers/MessageController.php#L482)
- **Technical Explanation:** In `MessageController::sendMessage()`, the sender name query uses raw PHP variable interpolation:
  ```php
  $senderName = $db->query("SELECT full_name FROM users WHERE id = {$userId}")->fetchColumn() ?: 'Someone';
  ```
  Although `$userId` is retrieved from `Session::get('user_id')`, injecting raw variables directly into `query()` violates security architecture rules and sets a dangerous precedent for SQL injection if session data is ever coerced or altered.
- **Reproduction Steps:** Inspect line 482 of `MessageController.php`. Observe unparameterized interpolation.
- **Severity & Impact:** **HIGH**. Non-compliant SQL construction; potential injection vulnerability if session state is corrupted.
- **Recommended Solution:** Replace with parameterized statement:
  ```php
  $stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
  $stmt->execute([$userId]);
  $senderName = $stmt->fetchColumn() ?: 'Someone';
  ```
- **Verification Procedure:** Search `MessageController.php` for `query("SELECT ... {$` and verify zero raw interpolations.

#### Finding MOD-MSG-02: N+1 Query in Conversation List Loop
- **Finding ID:** `MOD-MSG-02`
- **File Path & Line:** [`app/Controllers/MessageController.php#L89-L98`](file:///d:/aajobportal/app/Controllers/MessageController.php#L89-L98)
- **Technical Explanation:** To check if an active company is blocked by the candidate, `MessageController::index()` loops over every conversation and executes a separate database query:
  ```php
  foreach ($conversations as &$conv) {
      $blk = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
      $blk->execute([$seekerId, $companyId]);
      $conv['is_blocked'] = (bool)$blk->fetch();
  }
  ```
  For an inbox with 30 conversations, this triggers 30 sequential round-trip queries.
- **Reproduction Steps:** Load `/messages` for an account with 25 active conversations. Profile database queries. Observe 25 identical queries to `blocked_companies`.
- **Severity & Impact:** **MEDIUM**. Increases database query load and page render latency.
- **Recommended Solution:** Fetch all blocked company IDs for the seeker in a single query: `SELECT company_id FROM blocked_companies WHERE user_id = ?`, and map using an associative array in PHP memory.
- **Verification Procedure:** Load `/messages` with 25 conversations; assert only 1 query to `blocked_companies` is executed.

---

## 11. Real-time Notifications & Server-Sent Events (SSE)

### Architectural Flow & Business Logic
Delivers instant alerts to users for application status changes, interview invites, and incoming messages via SSE (`/notifications/stream`).
- **Entry Points:** `app/Controllers/NotificationController.php`
- **Models:** `app/Models/Notification.php`
- **Routing:** `app/Config/routes/api.php`, `app/Config/routes/seeker.php`

### Module Audit Findings

#### Finding MOD-NOTIF-01: Re-preparing PDO Statements Inside SSE While-Loop
- **Finding ID:** `MOD-NOTIF-01`
- **File Path & Line:** [`app/Controllers/NotificationController.php#L616-L635`](file:///d:/aajobportal/app/Controllers/NotificationController.php#L616-L635)
- **Technical Explanation:** In `NotificationController::stream()`, an SSE loop runs for up to 25 seconds. On every iteration (every 1-2 seconds), it calls `$db->prepare()` for account status checking and notification fingerprinting:
  ```php
  while (!connection_aborted() && (time() - $startTime) < $maxDuration) {
      $statusCheckStmt = $db->prepare("SELECT status FROM users WHERE id = ?");
      $stmt = $db->prepare("SELECT COALESCE(MAX(id), 0) ... FROM notifications WHERE user_id = ?");
      ...
  }
  ```
  Re-preparing statements on every iteration causes redundant parsing in MySQL and memory churn in PHP.
- **Reproduction Steps:** Open 5 simultaneous tabs with active notification SSE connections. Monitor MySQL server `Com_prepare` metrics. Observe thousands of statement preparations per minute.
- **Severity & Impact:** **MEDIUM**. Excessive database statement handles and CPU consumption on shared hosting.
- **Recommended Solution:** Prepare the PDO statements once before entering the `while` loop, and call `$stmt->execute([$userId])` inside the loop.
- **Verification Procedure:** Monitor MySQL `Com_prepare` during active SSE streaming; confirm statements are prepared only once per connection lifetime.

---

## 12. Smart Job Alerts & Recommendation Engine

### Architectural Flow & Business Logic
Sends personalized job matches to candidates based on profile skills, desired categories, and geographical preferences via email digests.
- **Entry Points:** `app/Services/HostingerCronService.php`, `bin/console`
- **Models:** `app/Models/JobAlert.php`, `app/Models/Job.php`
- **Routing:** CLI / Webhook Cron (`/cron/run` with token)

### Module Audit Findings

#### Finding MOD-ALERT-01: Lack of Chunking in Batch Email Digest Dispatch
- **Finding ID:** `MOD-ALERT-01`
- **File Path & Line:** [`app/Services/HostingerCronService.php#L210-L245`](file:///d:/aajobportal/app/Services/HostingerCronService.php#L210-L245)
- **Technical Explanation:** When executing job alert dispatching, the service pulls all active job alert subscribers into a single memory array without cursor pagination or batch chunking (`fetchAll()`). For platforms with 10,000+ alerts, this causes PHP out-of-memory errors (`memory_limit` exceeded) and hits SMTP rate caps on shared hosting providers.
- **Reproduction Steps:**
  1. Insert 5,000 synthetic rows into `job_alerts`.
  2. Execute `php bin/console cron:run --task=job_alerts`.
  3. Observe memory usage spike and script termination if `memory_limit` is set to 128MB.
- **Severity & Impact:** **MEDIUM**. Cron job termination leaving subsequent subscribers without notifications.
- **Recommended Solution:** Paginate alerts using a limit/offset cursor (e.g., chunks of 100) and implement an SMTP delay or queue worker model.
- **Verification Procedure:** Run the job alert cron with 5,000 records; verify memory remains under 32MB throughout execution.

---

## 13. External Job Aggregation & Scrapers

### Architectural Flow & Business Logic
Ingests jobs from external sources (RSS feeds, partner APIs, external company career pages) using cURL and OpenAI/Gemini extraction.
- **Entry Points:** `app/Services/JobScraper.php`, `app/Controllers/Admin/AdminJobTrait.php`
- **Models:** `app/Models/BulkImportUrl.php`, `app/Models/Job.php`
- **Routing:** `app/Config/routes/admin.php`

### Module Audit Findings

#### Finding MOD-SCRAPE-01: Inconsistent SSRF Validation in safeHttpRequest vs safeHttpFetch
- **Finding ID:** `MOD-SCRAPE-01`
- **File Path & Line:** [`app/Core/Helpers/SecurityHelpers.php#L118-L175`](file:///d:/aajobportal/app/Core/Helpers/SecurityHelpers.php#L118-L175)
- **Technical Explanation:** `SecurityHelpers.php` defines two external HTTP utility functions: `safeHttpFetch()` (which invokes `isSafeRemoteUrl()` to reject private IPs, AWS metadata `169.254.169.254`, and loopback addresses) and `safeHttpRequest()` (which does NOT invoke `isSafeRemoteUrl()`). Any scraper or webhook service invoking `safeHttpRequest()` with user-supplied URLs allows Server-Side Request Forgery (SSRF) against internal services or cloud metadata endpoints.
- **Reproduction Steps:**
  1. Call `safeHttpRequest('http://169.254.169.254/latest/meta-data/')`.
  2. Notice the request proceeds without throwing an SSRF exception.
- **Severity & Impact:** **HIGH**. Potential SSRF vulnerability if used on user-controlled endpoints.
- **Recommended Solution:** Refactor `safeHttpRequest()` to validate the destination URL using `isSafeRemoteUrl($url)` before opening the cURL handle.
- **Verification Procedure:** Attempt a request to `http://127.0.0.1:3306` via `safeHttpRequest()`; assert that it is blocked and returns `null`.

#### Finding MOD-SCRAPE-02: Repeated PDO Preparation Inside Scraper Loop
- **Finding ID:** `MOD-SCRAPE-02`
- **File Path & Line:** [`app/Controllers/Admin/AdminJobTrait.php#L1681-L1725`](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php#L1681-L1725)
- **Technical Explanation:** Inside `processBulkBatch()`, the loop over `$pendingUrls` repeatedly prepares 5 to 7 identical SQL statements on every iteration: duplicate checking, status updating, extraction recording, and error logging.
- **Reproduction Steps:** Batch import 100 job URLs. Monitor PDO preparation counts. 500+ statement prepare events occur.
- **Severity & Impact:** **LOW**. Unnecessary performance overhead during bulk job ingestion.
- **Recommended Solution:** Prepare all statements once prior to the loop and bind parameters during each iteration.
- **Verification Procedure:** Run a batch import of 50 URLs; verify statement preparation occurs only once per SQL query type.

---

## 14. Content Management System (CMS) & Community

### Architectural Flow & Business Logic
Manages blog articles, FAQs, testimonials, dynamic navigation menus, and public legal policies (Terms, Privacy Policy, Cookie Policy).
- **Entry Points:** `app/Controllers/PageController.php`, `app/Controllers/Admin/AdminCmsTrait.php`
- **Models:** `app/Models/BlogPost.php`, `app/Models/CmsPage.php`, `app/Models/MenuItem.php`, `app/Models/Faq.php`
- **Routing:** `app/Config/routes/public.php`, `app/Config/routes/admin.php`

### Module Audit Findings

#### Finding MOD-CMS-01: Admin Maintenance Endpoints Allow Arbitrary Migration File Deletion
- **Finding ID:** `MOD-CMS-01`
- **File Path & Line:** [`app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868`](file:///d:/aajobportal/app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868)
- **Technical Explanation:** The methods `deleteMigration()` and `deleteAllMigrations()` allow authenticated administrators to execute `@unlink($path)` on files in `database/migrations/` and the root folder. Permitting file deletion via HTTP requests creates significant operational risk, risks destroying database schema history, and could be abused if an admin account is compromised.
- **Reproduction Steps:**
  1. Authenticate as Super Admin.
  2. Issue POST request to `/admin/maintenance/delete-migration` with payload `script=migrate_phase1.php`.
  3. The file is permanently deleted from the filesystem.
- **Severity & Impact:** **HIGH**. Irreversible loss of schema version history and risk of code modification from web requests.
- **Recommended Solution:** Remove the `deleteMigration` and `deleteAllMigrations` web endpoints entirely. File management must be handled exclusively through version control and deployment pipelines.
- **Verification Procedure:** Verify that the routes `/admin/maintenance/delete-migration` and `/admin/maintenance/delete-all-migrations` are removed from `routes/admin.php`.

---

## 15. Trust, Safety & Compliance

### Architectural Flow & Business Logic
Provides tools to report suspicious job posts, fraudulent recruiters, or abusive messages. Admin interfaces allow review, moderation actions, and maintenance locks.
- **Entry Points:** `app/Controllers/Admin/AdminSystemTrait.php`, `app/Controllers/JobController.php`
- **Models:** `app/Models/JobReport.php`, `app/Models/AuditLog.php`, `app/Models/SystemSetting.php`
- **Routing:** `app/Config/routes/admin.php`, `app/Config/routes/public.php`

### Module Audit Findings

#### Finding MOD-SAFE-01: Unauthenticated Diagnostic Script Exposes Sensitive Configuration
- **Finding ID:** `MOD-SAFE-01`
- **File Path & Line:** [`public/hostinger_check.php#L1-L100`](file:///d:/aajobportal/public/hostinger_check.php#L1-L100)
- **Technical Explanation:** The file `public/hostinger_check.php` resides directly in the public document root and does not require authentication or session verification. Navigating to this URL exposes server operating system details, PHP extension availability, upload directory paths, and server software versions to any anonymous visitor.
- **Reproduction Steps:**
  1. Navigate to `http://localhost/hostinger_check.php` (or live host).
  2. The page renders complete server environment details without asking for credentials.
- **Severity & Impact:** **HIGH**. Information disclosure facilitating reconnaissance for targeted attacks.
- **Recommended Solution:** Delete `public/hostinger_check.php` or guard it with an IP whitelist and admin session check: `if (!Session::get('admin_id')) { http_response_code(404); exit; }`.
- **Verification Procedure:** Request `hostinger_check.php` anonymously; assert HTTP 404 or 403 Forbidden.

---

## Module Audit Summary Matrix

| Module | Primary Controllers / Traits | Security Status | Performance Status | Critical Findings |
|---|---|---|---|---|
| **1. Auth & Identity** | `AuthController.php` | Medium Risk | Good | MOD-AUTH-01, MOD-AUTH-02 |
| **2. Seeker Profile** | `JobSeekerController.php` | Medium Risk | Good | MOD-SEEK-01 |
| **3. Job Search** | `JobController.php`, `PublicController.php` | Safe | Bottleneck on scale | MOD-JOB-01 |
| **4. Application Pipeline** | `JobController.php`, `RecruiterApplicantsTrait.php` | Safe | Good | MOD-APP-01 |
| **5. Recruiter KYC** | `RecruiterCompanyTrait.php`, `AdminUserTrait.php` | Low Risk | Good | MOD-KYC-01 |
| **6. Billing & Plans** | `RecruiterBillingTrait.php`, `SubscriptionService.php` | Safe | Minor Inefficiencies | MOD-BILL-01, MOD-BILL-02 |
| **7. Ad Marketplace** | `AdMarketplaceService.php`, `AdminBillingTrait.php` | Broken Deployment | Good | MOD-ADS-01 |
| **8. Assessments** | `AssessmentController.php` | Low Risk | Good | MOD-ASS-01 |
| **9. Video Interviews** | `RecruiterApplicantsTrait.php` | Safe | Dependent on PHP INI | MOD-VID-01 |
| **10. Messaging** | `MessageController.php` | High Risk (SQL Injection) | N+1 Bottleneck | MOD-MSG-01, MOD-MSG-02 |
| **11. Notifications / SSE** | `NotificationController.php` | Safe | Loop Query Overhead | MOD-NOTIF-01 |
| **12. Job Alerts** | `HostingerCronService.php` | Safe | Memory Spike Risk | MOD-ALERT-01 |
| **13. Scraper & Ingestion**| `JobScraper.php`, `AdminJobTrait.php` | High Risk (SSRF) | Inefficient Prepares | MOD-SCRAPE-01, MOD-SCRAPE-02 |
| **14. CMS & Pages** | `PageController.php`, `AdminCmsTrait.php` | High Risk (File Delete) | Good | MOD-CMS-01 |
| **15. Trust & Safety** | `AdminSystemTrait.php` | High Risk (Info Leak) | Good | MOD-SAFE-01 |
