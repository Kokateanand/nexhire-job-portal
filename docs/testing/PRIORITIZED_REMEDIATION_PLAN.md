# NexHire — Prioritized Remediation & Hardening Plan

> **Document Type:** Actionable Technical Remediation Roadmap  
> **Target Project:** NexHire Job Portal Engine (v2.2.4)  
> **Workspace Root:** `d:\aajobportal`  
> **Planning Horizon:** Immediate (Phase 1) → Short-Term (Phase 2) → Medium-Term (Phase 3)  
> **Governing Constraint:** Zero code modifications were performed during the audit phase; this document serves as the implementation specification.

---

## 1. Master Remediation Matrix

All findings identified across the Security, Database, Architecture, Performance, and Testing audits have been aggregated, triaged by severity and blast radius, and sequenced into three implementation phases:

| Phase | Finding ID | Issue Title | Severity | Estimated Effort | Blast Radius |
|---|---|---|---|---|---|
| **Phase 1** | `SEC-04` | Direct SQL String Interpolation in `MessageController` | **CRITICAL** | 15 mins | Low (Single Controller) |
| **Phase 1** | `DB-01` / `TEST-01` | Destructive Tests Target Live `.env` Database | **CRITICAL** | 1 hour | High (Testing Infrastructure) |
| **Phase 1** | `DB-02` | Schema Divergence in `hostinger_ready_database.sql` | **CRITICAL** | 30 mins | Medium (Deployments) |
| **Phase 1** | `SEC-01` | Deprecated Apache 2.2 Directives & Missing Access Blocks | **HIGH** | 30 mins | Medium (Web Server Config) |
| **Phase 1** | `SEC-02` | Plaintext OTP & Session Persistence to File System | **HIGH** | 30 mins | Low (OTP Model) |
| **Phase 1** | `SEC-03` | Asymmetric Path Deletion Failure for Resumes | **HIGH** | 45 mins | Low (FileManager Service) |
| **Phase 1** | `SEC-05` | Migration Deletion Endpoints Over HTTP | **HIGH** | 30 mins | Low (Admin System Trait) |
| **Phase 1** | `SEC-06` | Unauthenticated Diagnostic Script (`hostinger_check.php`) | **HIGH** | 10 mins | Zero (Diagnostic File) |
| **Phase 1** | `SEC-07` | SSRF Vulnerability in `safeHttpRequest()` | **HIGH** | 30 mins | Low (Security Helpers) |
| **Phase 1** | `SEC-08` | Rate Limiter Client IP Header Spoofing | **HIGH** | 45 mins | Medium (Core RateLimiter) |
| **Phase 2** | `PERF-01` | N+1 Query Cascade in Conversation List | **HIGH** | 45 mins | Low (Message Controller) |
| **Phase 2** | `PERF-02` | Repeated PDO Statement Preparation in SSE Loop | **MEDIUM** | 30 mins | Low (Notification Stream) |
| **Phase 2** | `PERF-03` | Statement Re-Preparation in Scraper Batch Loop | **MEDIUM** | 30 mins | Low (Scraper Trait) |
| **Phase 2** | `PERF-04` | Uncached Full-Table Aggregations on Admin Dashboard | **MEDIUM** | 45 mins | Low (Admin Controller) |
| **Phase 2** | `PERF-05` / `DB-06`| Missing Compound Indexes on `jobs` & `applications` | **MEDIUM** | 30 mins | Low (DB Migration) |
| **Phase 2** | `PERF-06` | Unbounded Memory in Email Digest Cron | **MEDIUM** | 1 hour | Low (Hostinger Cron) |
| **Phase 2** | `CODE-01` - `04` | Duplicate Codebase & Stray Zips Cleanup | **MEDIUM** | 30 mins | Zero (Cold Storage Move) |
| **Phase 2** | `SEC-09` | JavaScript Context Syntax Error in Chatbot Feedback | **MEDIUM** | 30 mins | Low (Admin View) |
| **Phase 2** | `SEC-10` | `HTTP_X_FORWARDED_PROTO` Check in Session Cookie | **MEDIUM** | 20 mins | Low (Session Core) |
| **Phase 3** | `CODE-05` | Orphaned Standalone Admin Controllers Refactoring | **LOW** | 2 hours | Medium (Admin Architecture) |
| **Phase 3** | `CODE-06` | Centralize Redundant Payment & Subscription Services | **LOW** | 3 hours | Medium (Billing Architecture) |
| **Phase 3** | `DB-03` | Enforce Uniform Migration Naming & Sorting | **MEDIUM** | 1 hour | Medium (Migrations) |
| **Phase 3** | `TEST-02` | Standardize PHPUnit & Database Transaction Rollbacks | **HIGH** | 4 hours | High (Testing Harness) |
| **Phase 3** | `TEST-03` - `04` | Service Mocking & E2E Automated DB Seeding | **MEDIUM** | 3 hours | High (CI/CD Pipeline) |

---

## 2. Phase 1: Critical Security & Database Safety (Immediate Execution)

### 1.1 Remediate Direct SQL String Interpolation (`SEC-04`)
- **Finding ID:** `SEC-04`
- **File Path & Line:** [`app/Controllers/MessageController.php#L482`](file:///d:/aajobportal/app/Controllers/MessageController.php#L482)
- **Technical Explanation:** In `MessageController::sendMessage()`, the sender name query uses raw PHP variable interpolation: `$db->query("SELECT full_name FROM users WHERE id = {$userId}")`. This violates parameterized query standards.
- **Reproduction Steps:** Review line 482 of `MessageController.php` where raw string interpolation is used with `$db->query()`.
- **Severity & Impact:** **CRITICAL**. Non-compliant SQL construction; potential injection vulnerability.
- **Implementation:**
  Replace line 482 with a parameterized prepared statement:
  ```php
  $stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
  $stmt->execute([$userId]);
  $senderName = $stmt->fetchColumn() ?: 'Someone';
  ```
- **Verification Procedure:** Execute unit tests or static analysis; verify no raw variables are interpolated into `$db->query()`.

---

### 1.2 Isolate Testing Database Environment (`DB-01` / `TEST-01`)
- **Finding ID:** `DB-01` / `TEST-01`
- **File Path & Line:** [`tests/backend/test_*.php`](file:///d:/aajobportal/tests/backend/) and [`app/Config/database.php#L1-L40`](file:///d:/aajobportal/app/Config/database.php#L1-L40)
- **Technical Explanation:** Test scripts connect to the database in `.env` (`nexhire_db`) and execute hard `DELETE` queries without verifying `APP_ENV === 'testing'`.
- **Reproduction Steps:** Execute any backend test script while `.env` points to a live database; notice test fixtures and cleanup queries run against the active database.
- **Severity & Impact:** **CRITICAL**. Accidental destruction of production records.
- **Implementation:**
  1. Add a mandatory environment gate in `app/Config/database.php`:
     ```php
     if (defined('TEST_RUNNER_ACTIVE') && getenv('APP_ENV') !== 'testing') {
         throw new RuntimeException("CRITICAL ERROR: Tests can only run against an isolated testing database with APP_ENV=testing.");
     }
     ```
  2. Define `nexhire_testing` in `.env.testing`.
- **Verification Procedure:** Attempt running `tests/backend/test_auth_flow.php` with `APP_ENV=production`; verify execution terminates immediately.

---

### 1.3 Sync `hostinger_ready_database.sql` with Authoritative Schema (`DB-02`)
- **Finding ID:** `DB-02`
- **File Path & Line:** [`database/hostinger_ready_database.sql`](file:///d:/aajobportal/database/hostinger_ready_database.sql) vs [`database/schema.sql`](file:///d:/aajobportal/database/schema.sql)
- **Technical Explanation:** `hostinger_ready_database.sql` is missing 6 Ad Marketplace tables present in `database/schema.sql`.
- **Reproduction Steps:** Import `hostinger_ready_database.sql` into a clean database; navigate to `/recruiter/ads`; observe missing table error.
- **Severity & Impact:** **CRITICAL**. Broken production deployments on Hostinger.
- **Implementation:**
  Regenerate `hostinger_ready_database.sql` directly from `database/schema.sql`.
- **Verification Procedure:** Run table count comparison between both files; confirm exactly 94 `CREATE TABLE` definitions in each.

---

### 1.4 Harden Root `.htaccess` for Apache 2.4 & Block Internal Folders (`SEC-01`)
- **Finding ID:** `SEC-01`
- **File Path & Line:** [`d:\aajobportal\.htaccess#L4-L19`](file:///d:/aajobportal/.htaccess#L4-L19)
- **Technical Explanation:** Root `.htaccess` uses deprecated Apache 2.2 syntax (`Order Allow,Deny`) and does not block direct access to `scratch/`, `hostinger_live/`, `version/`, and `vertion/`.
- **Reproduction Steps:** Request `http://localhost/scratch/admin_cookie.txt` on a server with document root at project root; observe file is served.
- **Severity & Impact:** **HIGH**. Information and credential exposure.
- **Implementation:**
  Replace legacy syntax with modern Apache 2.4 directives:
  ```apache
  RewriteRule ^(app|vendor|database|tests|writable|resources|node_modules|scratch|hostinger_live|version|vertion)\b - [F,L]

  <FilesMatch "(\.env|\.git|composer\.(json|lock)|DEPLOY_README\.txt|hostinger_env\.env|version_metadata\.json|\.bat|\.sh|\.zip|\.sql|\.csv)$">
      Require all denied
  </FilesMatch>
  ```
- **Verification Procedure:** Request `http://localhost/scratch/` and `http://localhost/version/nexhire_version_2.2.4.zip`; verify HTTP 403 Forbidden.

---

### 1.5 Eliminate Debug Plaintext OTP Persistence (`SEC-02`)
- **Finding ID:** `SEC-02`
- **File Path & Line:** [`app/Models/OTP.php#L64-L70`](file:///d:/aajobportal/app/Models/OTP.php#L64-L70)
- **Technical Explanation:** When `APP_DEBUG === true`, plaintext OTPs are saved to `scratch/dev_otps.json`.
- **Reproduction Steps:** Set `APP_DEBUG=true`; generate OTP; view `scratch/dev_otps.json`.
- **Severity & Impact:** **HIGH**. Complete OTP verification bypass.
- **Implementation:**
  Remove lines 64–70 from `app/Models/OTP.php`.
- **Verification Procedure:** Generate an OTP with `APP_DEBUG=true`; assert `scratch/dev_otps.json` is not updated.

---

### 1.6 Fix Asymmetric File Path Deletion for Resumes (`SEC-03`)
- **Finding ID:** `SEC-03`
- **File Path & Line:** [`app/Services/FileManager.php#L37-L41`](file:///d:/aajobportal/app/Services/FileManager.php#L37-L41) and [`app/Services/FileManager.php#L176-L182`](file:///d:/aajobportal/app/Services/FileManager.php#L176-L182)
- **Technical Explanation:** `FileManager::upload()` saves resumes to `ROOT_PATH . '/writable/uploads'`, but `FileManager::delete()` only checks `UPLOAD_PATH` (`PUBLIC_PATH . '/uploads'`), causing resume deletion to fail silently.
- **Reproduction Steps:** Upload a resume; invoke deletion; file remains in `writable/uploads/resumes/`.
- **Severity & Impact:** **HIGH**. Silent failure to purge personal data.
- **Implementation:**
  Update `FileManager::delete()` to inspect both base upload directories and validate against path traversal:
  ```php
  public static function delete(string $path): bool {
      $clean = ltrim(str_replace(['../', '..\\'], '', $path), '/');
      $targets = [
          ROOT_PATH . '/writable/uploads/' . $clean,
          UPLOAD_PATH . '/' . $clean,
      ];
      foreach ($targets as $file) {
          if (file_exists($file) && is_file($file)) {
              return @unlink($file);
          }
      }
      return false;
  }
  ```
- **Verification Procedure:** Upload a resume, trigger delete, and confirm physical removal from disk.

---

### 1.7 Remove Administrative Migration Deletion Endpoints (`SEC-05`)
- **Finding ID:** `SEC-05`
- **File Path & Line:** [`app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868`](file:///d:/aajobportal/app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868)
- **Technical Explanation:** `deleteMigration()` and `deleteAllMigrations()` call `@unlink($path)` to delete `.php` migration files via web requests.
- **Reproduction Steps:** Send POST request to `/admin/maintenance/delete-migration`; observe file deletion.
- **Severity & Impact:** **HIGH**. Irreversible loss of schema version history.
- **Implementation:**
  Delete `deleteMigration` and `deleteAllMigrations` methods from `AdminSystemTrait.php` and remove their route declarations from `app/Config/routes/admin.php`.
- **Verification Procedure:** Verify that requesting `/admin/maintenance/delete-migration` returns HTTP 404.

---

### 1.8 Remove or Authenticate Diagnostic Script (`SEC-06`)
- **Finding ID:** `SEC-06`
- **File Path & Line:** [`public/hostinger_check.php#L1-L100`](file:///d:/aajobportal/public/hostinger_check.php#L1-L100)
- **Technical Explanation:** Unauthenticated script exposes PHP version, environment paths, and server configuration.
- **Reproduction Steps:** Request `/hostinger_check.php` in incognito window; observe full diagnostics.
- **Severity & Impact:** **HIGH**. Information disclosure aiding targeted attacks.
- **Implementation:**
  Remove `public/hostinger_check.php` or restrict it:
  ```php
  require_once dirname(__DIR__) . '/app/Core/App.php';
  if (!Session::get('admin_id')) {
      http_response_code(404);
      exit;
  }
  ```
- **Verification Procedure:** Request `/hostinger_check.php` without an admin session; verify HTTP 404.

---

### 1.9 Enforce SSRF Validation in `safeHttpRequest()` (`SEC-07`)
- **Finding ID:** `SEC-07`
- **File Path & Line:** [`app/Core/Helpers/SecurityHelpers.php#L118-L175`](file:///d:/aajobportal/app/Core/Helpers/SecurityHelpers.php#L118-L175)
- **Technical Explanation:** `safeHttpRequest()` does not invoke `isSafeRemoteUrl()`, allowing SSRF calls to private/cloud IPs.
- **Reproduction Steps:** Call `safeHttpRequest('http://169.254.169.254/latest/meta-data/')`; observe request proceeds.
- **Severity & Impact:** **HIGH**. Potential SSRF against internal cloud infrastructure.
- **Implementation:**
  Add URL validation at the top of `safeHttpRequest()`:
  ```php
  if (!isSafeRemoteUrl($url, false, $error)) {
      error_log("safeHttpRequest blocked SSRF attempt on {$url}: {$error}");
      return null;
  }
  ```
- **Verification Procedure:** Pass `http://127.0.0.1:3306` to `safeHttpRequest()`; assert it returns `null`.

---

### 1.10 Validate Client IP Against Trusted Proxies (`SEC-08`)
- **Finding ID:** `SEC-08`
- **File Path & Line:** [`app/Core/RateLimiter.php#L25-L51`](file:///d:/aajobportal/app/Core/RateLimiter.php#L25-L51)
- **Technical Explanation:** `getClientIp()` trusts `HTTP_X_FORWARDED_FOR` and `HTTP_CF_CONNECTING_IP` unconditionally, allowing rate limit bypass via header spoofing.
- **Reproduction Steps:** Send consecutive requests with rotating `X-Forwarded-For` headers; observe rate limiting is evaded.
- **Severity & Impact:** **HIGH**. Rate limit and brute-force protection bypass.
- **Implementation:**
  Only trust forwarded IP headers if `$_SERVER['REMOTE_ADDR']` matches a configured list of trusted reverse proxy IPs. Otherwise, fallback to `$_SERVER['REMOTE_ADDR']`.
- **Verification Procedure:** Send spoofed headers from an untrusted client; verify rate limiter throttles against the actual socket IP.

---

## 3. Phase 2: Performance Bottlenecks & Code Cleanup

### 2.1 Eliminate N+1 Query Cascade in Messaging (`PERF-01`)
- **Finding ID:** `PERF-01`
- **File Path & Line:** [`app/Controllers/MessageController.php#L89-L98`](file:///d:/aajobportal/app/Controllers/MessageController.php#L89-L98)
- **Technical Explanation:** Loops over conversations executing `SELECT 1 FROM blocked_companies` individually for each row.
- **Implementation:**
  Fetch all blocked company IDs for the seeker in a single upfront query:
  ```php
  $blockedMap = [];
  if (!empty($conversations) && $userId > 0) {
      $bStmt = $db->prepare("SELECT company_id FROM blocked_companies WHERE user_id = ?");
      $bStmt->execute([$userId]);
      $blockedMap = array_fill_keys($bStmt->fetchAll(PDO::FETCH_COLUMN), true);
  }
  foreach ($conversations as &$conv) {
      $conv['is_blocked'] = isset($blockedMap[(int)($conv['company_id'] ?? 0)]);
  }
  unset($conv);
  ```
- **Verification Procedure:** Verify only 1 query to `blocked_companies` is executed for an inbox with 25 conversations.

---

### 2.2 Hoist Prepared Statements Outside Loops (`PERF-02` & `PERF-03`)
- **Finding ID:** `PERF-02` & `PERF-03`
- **File Paths:**
  - [`app/Controllers/NotificationController.php#L614-L635`](file:///d:/aajobportal/app/Controllers/NotificationController.php#L614-L635) (SSE loop)
  - [`app/Controllers/Admin/AdminJobTrait.php#L1681-L1725`](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php#L1681-L1725) (Bulk scraper batch)
- **Technical Explanation:** Statements are prepared repeatedly on every iteration of loops, wasting database CPU and prepared statement handles.
- **Implementation:**
  Instantiate `PDO::prepare()` once before entering the `while` or `foreach` loops, and call `$stmt->execute()` inside the loop with parameters.
- **Verification Procedure:** Monitor MySQL `Com_prepare` metrics; verify preparation count is static and independent of iteration count.

---

### 2.3 Cache Admin Dashboard Aggregations (`PERF-04`)
- **Finding ID:** `PERF-04`
- **File Path & Line:** [`app/Controllers/AdminController.php#L69-L100`](file:///d:/aajobportal/app/Controllers/AdminController.php#L69-L100)
- **Technical Explanation:** Full table scans and aggregations run uncached on every dashboard view.
- **Implementation:**
  Cache the dashboard summary array in Redis/file cache with a 120-second TTL:
  ```php
  $summary = Cache::remember('admin_dashboard_summary', 120, function() use ($db) {
      return [
          'userAgg' => $db->query("SELECT COUNT(*) ...")->fetch(),
          'grossRevenue' => (float)$db->query("SELECT SUM(amount) ...")->fetchColumn(),
          'totalHires' => (int)$db->query("SELECT COUNT(*) FROM hiring_records ...")->fetchColumn(),
          ...
      ];
  });
  ```
- **Verification Procedure:** Reload the admin dashboard 5 times; confirm the underlying SQL queries execute only once every 2 minutes.

---

### 2.4 Add Compound Indexes for Job Search and ATS Pipelines (`PERF-05` / `DB-06`)
- **Finding ID:** `PERF-05` / `DB-06`
- **File Path & Line:** [`database/schema.sql#L330-L365`](file:///d:/aajobportal/database/schema.sql#L330-L365)
- **Implementation:** Create and run migration `2026_09_15_001_add_composite_performance_indexes.php`:
  ```sql
  ALTER TABLE jobs ADD INDEX idx_jobs_status_featured_created (status, is_featured, created_at DESC);
  ALTER TABLE applications ADD INDEX idx_app_job_status_created (job_id, status, created_at DESC);
  ALTER TABLE messages ADD INDEX idx_msg_conv_created (conversation_id, created_at ASC);
  ```
- **Verification Procedure:** Run `EXPLAIN` on filtered queries; verify `Using filesort` is eliminated.

---

### 2.5 Archive Duplicate Directories & Stray Artifacts (`CODE-01` - `04`)
- **Finding ID:** `CODE-01`, `CODE-02`, `CODE-03`, `CODE-04`
- **File Paths:**
  - `hostinger_live/` (~50 MB)
  - `vertion/` (~33 MB)
  - `cron_hostinger.zip` (~33.1 MB)
  - `query` (7 bytes)
- **Implementation:**
  1. Delete `query` and typographical duplicate directory `vertion/`.
  2. Move `hostinger_live/` and `cron_hostinger.zip` into external cold storage outside the repository root.
- **Verification Procedure:** Confirm ~116 MB of disk space is reclaimed from the workspace root.

---

### 2.6 Sanitize Chatbot Feedback JavaScript Rendering (`SEC-09`)
- **Finding ID:** `SEC-09`
- **File Path & Line:** [`app/Views/admin/chatbot-feedback.php#L103`](file:///d:/aajobportal/app/Views/admin/chatbot-feedback.php#L103)
- **Technical Explanation:** Using `addslashes()` in an inline `onclick` attribute breaks on multiline messages containing newlines and quotes.
- **Implementation:**
  Replace inline handler with HTML5 data attributes:
  ```html
  <button class="btn btn-ghost btn-sm js-view-chat"
          data-id="<?= (int)$f['id'] ?>"
          data-user="<?= e($f['user_message']) ?>"
          data-bot="<?= e($f['bot_reply']) ?>"
          data-rating="<?= e($f['rating']) ?>">
      <i class="fas fa-eye"></i> View
  </button>
  ```
- **Verification Procedure:** Open feedback modal for multiline chat logs; verify zero JavaScript console syntax errors.

---

## 4. Phase 3: Architectural Streamlining & Testing Infrastructure

### 3.1 Adopt PHPUnit and Transactional Rollbacks (`TEST-02`)
- **Finding ID:** `TEST-02`
- **Implementation:**
  1. Add `phpunit/phpunit: ^10.5` and `mockery/mockery: ^1.6` to `composer.json` under `require-dev`.
  2. Implement `tests/TestCase.php` with `setUp()` and `tearDown()` wrapping each test in a database transaction (`beginTransaction()` / `rollBack()`).
- **Verification Procedure:** Execute test suite; verify database row counts before and after test runs are strictly identical.

---

### 3.2 Implement Service Mock Adapters (`TEST-03`)
- **Finding ID:** `TEST-03`
- **Implementation:**
  Create interface contracts and mock implementations for external services:
  - `MailerInterface` -> `ArrayMailer` (stores emails in memory array)
  - `PaymentGatewayInterface` -> `MockPaymentGateway`
  - `AIServiceInterface` -> `MockAIService` (returns static test fixtures)
- **Verification Procedure:** Disconnect internet access and run test suite; verify all tests pass offline.

---

### 3.3 Consolidate Billing & Subscription Services (`CODE-06`)
- **Finding ID:** `CODE-06`
- **File Paths:** [`app/Services/PaymentService.php`](file:///d:/aajobportal/app/Services/PaymentService.php) and [`app/Services/SubscriptionService.php`](file:///d:/aajobportal/app/Services/SubscriptionService.php)
- **Implementation:**
  Refactor `RecruiterBillingTrait` and `AdMarketplaceService` to utilize the canonical `PaymentService` class rather than maintaining duplicate inline Razorpay validation routines.
- **Verification Procedure:** Verify all payments and webhook signature checks pass through a single, tested service class.

---

## 5. Verification Protocol & Sign-Off Checklist

Before deploying changes to production or Hostinger staging:

- [ ] **Static Code Analysis:** Run PHP linter (`php -l`) on all modified controller, service, and view files.
- [ ] **Security Regression:** Verify `safeHttpRequest()` rejects `127.0.0.1` and `169.254.169.254`.
- [ ] **Database Integrity:** Execute `php database/migrate.php status` to ensure all 54 migrations are recorded and current.
- [ ] **Hostinger Deployment Parity:** Confirm `database/hostinger_ready_database.sql` has exactly 94 tables matching `database/schema.sql`.
- [ ] **Rate Limiting Hardening:** Verify that sending rotating `X-Forwarded-For` headers from an untrusted IP is properly blocked after exceeding limits.
- [ ] **File Lifecycle:** Verify that uploading and deleting a candidate resume cleanly removes the file from `writable/uploads/resumes/`.
- [ ] **Test Safety Check:** Confirm backend tests reject execution when `APP_ENV !== 'testing'`.
