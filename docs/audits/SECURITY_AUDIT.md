# NexHire — Comprehensive Security Audit Report

> **Audit Context**  
> **Target Application:** NexHire Platform (v2.2.4)  
> **Workspace Root:** `d:\aajobportal`  
> **Audit Type:** Full White-Box Source Code & Security Architecture Inspection  
> **Compliance Benchmarks:** OWASP Top 10 (2021), ASVS v4.0.3, CWE/SANS Top 25  
> **Audit Constraint:** Read-only inspection; zero modification of live source code or database records.

---

## 1. Executive Summary & Threat Profile

An in-depth security analysis of the NexHire codebase was conducted across all controllers, core engines, database schemas, helper functions, and configuration files.

The application incorporates several modern security best practices, such as Bcrypt password hashing (`PASSWORD_BCRYPT`), parameterized SQL queries across most controllers, global CSRF token verification middleware, rate limiting throttles, and MIME-type verification for file uploads.

However, several critical and high-severity security vulnerabilities and architectural gaps were identified. These vulnerabilities span unparameterized SQL queries, Server-Side Request Forgery (SSRF) bypasses, administrative file-deletion capabilities over HTTP, insecure handling of client IP headers for rate limiting, plaintext OTP persistence in debug mode, and asymmetric file-storage routing causing deletion failures for confidential resumes.

### Risk Summary Table

| Finding ID | Vulnerability / Issue Title | Severity | Impact Area | Confirmed / Risk |
|---|---|---|---|---|
| **SEC-01** | Deprecated Apache 2.2 Directives & Missing Access Blocks in Root `.htaccess` | **HIGH** | Web Server / Secrets Exposure | Confirmed |
| **SEC-02** | Plaintext OTP & Session Persistence to File System in Debug Mode | **HIGH** | Credential Exposure | Confirmed |
| **SEC-03** | Asymmetric Storage Paths Causing Silent Deletion Failure of Confidential Resumes | **HIGH** | Data Privacy & Leakage | Confirmed |
| **SEC-04** | Direct SQL String Interpolation in Message Notification Query | **HIGH** | Injection Vulnerability | Confirmed |
| **SEC-05** | Arbitrary Migration File Deletion via Authenticated Web Endpoint | **HIGH** | Operational / Integrity | Confirmed |
| **SEC-06** | Information Disclosure via Unprotected Diagnostic Script (`hostinger_check.php`) | **HIGH** | Reconnaissance / Info Leak | Confirmed |
| **SEC-07** | Inconsistent SSRF Protection in `safeHttpRequest()` vs `safeHttpFetch()` | **HIGH** | Server-Side Request Forgery | Confirmed |
| **SEC-08** | Client IP Header Spoofing Leading to Complete Rate Limit & Throttling Bypass | **HIGH** | Brute-Force & Denial of Service | Confirmed |
| **SEC-09** | JavaScript Context Invalidation & Potential XSS in Chatbot Feedback Modal | **MEDIUM** | Cross-Site Scripting (XSS) | Confirmed |
| **SEC-10** | Absence of `HTTP_X_FORWARDED_PROTO` Check for `Secure` Session Cookie Flag | **MEDIUM** | Session Hijacking over SSL Proxies | Confirmed |
| **SEC-11** | Razorpay Webhook Replay & Idempotency Vulnerability | **MEDIUM** | Financial / Billing Integrity | Potential Risk |
| **SEC-12** | Over-Permissive Sub-Admin Access to Sensitive Candidate KYC Documents | **MEDIUM** | Broken Access Control (BAC) | Confirmed |

---

## 2. In-Depth Security Findings

### SEC-01: Deprecated Apache 2.2 Directives & Missing Access Blocks in Root `.htaccess`
- **Finding ID:** `SEC-01`
- **File Path & Line:** [`d:\aajobportal\.htaccess#L4-L19`](file:///d:/aajobportal/.htaccess#L4-L19)
- **Technical Explanation:**
  1. The root `.htaccess` uses Apache 2.2 legacy directives:
     ```apache
     <FilesMatch "...">
         Order Allow,Deny
         Deny from all
     </FilesMatch>
     ```
     On standard Apache 2.4 servers without `mod_access_compat`, `Order Allow,Deny` is deprecated and can fail to deny access or cause 500 configuration errors. Modern Apache 2.4 requires `Require all denied`.
  2. Line 5 explicitly blocks direct access to specific folders:
     ```apache
     RewriteRule ^(app|vendor|database|tests|writable|resources|node_modules)\b - [F,L]
     ```
     Crucially, folders such as `scratch/`, `hostinger_live/`, `version/`, and `vertion/` are **not** blocked. If Apache is configured with its document root at the repository root rather than `public/`, files in `scratch/` (such as `scratch/admin_cookie.txt`, `scratch/dev_otps.json`, and database test scripts) can be accessed directly over HTTP.
- **Reproduction Steps:**
  1. Set up an Apache 2.4 virtual host pointing to `d:\aajobportal`.
  2. Request `http://localhost/scratch/admin_cookie.txt` or `http://localhost/version/nexhire_version_2.2.4.zip`.
  3. Observe that Apache serves the sensitive files without returning HTTP 403 Forbidden.
- **Severity & Impact:** **HIGH**. Potential exposure of internal test scripts, admin session cookies, and backup archives.
- **Recommended Solution:**
  Update `.htaccess` to Apache 2.4 syntax and explicitly deny access to all internal folders:
  ```apache
  RewriteRule ^(app|vendor|database|tests|writable|resources|node_modules|scratch|hostinger_live|version|vertion)\b - [F,L]

  <FilesMatch "(\.env|\.git|composer\.(json|lock)|DEPLOY_README\.txt|hostinger_env\.env|version_metadata\.json|\.bat|\.sh|\.zip|\.sql|\.csv)$">
      Require all denied
  </FilesMatch>
  ```
- **Verification Procedure:** Request `http://localhost/scratch/dev_otps.json` and verify an HTTP 403 Forbidden response is returned.

---

### SEC-02: Plaintext OTP & Session Persistence to File System in Debug Mode
- **Finding ID:** `SEC-02`
- **File Path & Line:** [`app/Models/OTP.php#L64-L70`](file:///d:/aajobportal/app/Models/OTP.php#L64-L70)
- **Technical Explanation:**
  When `APP_DEBUG === true`, `OTP::generateOTP()` records cleartext OTPs directly into `d:\aajobportal\scratch\dev_otps.json`:
  ```php
  if (defined('APP_DEBUG') && APP_DEBUG === true) {
      $cacheFile = dirname(__DIR__, 2) . '/scratch/dev_otps.json';
      $data = file_exists($cacheFile) ? json_decode((string)file_get_contents($cacheFile), true) : [];
      if (!is_array($data)) $data = [];
      $data[$identifier] = $otp;
      @file_put_contents($cacheFile, json_encode($data));
  }
  ```
  Additionally, `scratch/admin_cookie.txt` was found in the workspace holding active session cookie headers. In shared-hosting environments or setups where `scratch/` is not strictly isolated, any local file inclusion (LFI) or web exposure allows unauthorized actors to read valid OTPs and hijack accounts.
- **Reproduction Steps:**
  1. Ensure `APP_DEBUG=true` in `.env`.
  2. Initiate an OTP verification flow (e.g., password reset or email verification) for `user@example.com`.
  3. Read `d:\aajobportal\scratch\dev_otps.json`.
  4. The valid OTP appears in plaintext mapped to the email identifier.
- **Severity & Impact:** **HIGH**. Complete bypass of one-time password verification and Multi-Factor Authentication.
- **Recommended Solution:**
  Completely remove file-based OTP dumping from `app/Models/OTP.php`. If local automated tests require OTP inspection, implement an in-memory test driver or mock service active only when `getenv('APP_ENV') === 'testing'`.
- **Verification Procedure:** Trigger OTP generation with `APP_DEBUG=true`; assert that `scratch/dev_otps.json` is neither created nor updated.

---

### SEC-03: Asymmetric Storage Paths Causing Silent Deletion Failure of Confidential Resumes
- **Finding ID:** `SEC-03`
- **File Path & Line:** [`app/Services/FileManager.php#L37-L41`](file:///d:/aajobportal/app/Services/FileManager.php#L37-L41) and [`app/Services/FileManager.php#L176-L182`](file:///d:/aajobportal/app/Services/FileManager.php#L176-L182)
- **Technical Explanation:**
  In `FileManager::upload()`, uploaded files categorized as `resumes`, `documents`, or `reports` are routed outside the public web root for security:
  ```php
  if (str_starts_with($destTrimmed, 'resumes') || str_starts_with($destTrimmed, 'documents') || ...) {
      $baseUploadDir = ROOT_PATH . '/writable/uploads';
  } else {
      $baseUploadDir = UPLOAD_PATH; // PUBLIC_PATH . '/uploads'
  }
  ```
  However, `FileManager::delete()` only checks `UPLOAD_PATH`:
  ```php
  public static function delete(string $path): bool {
      $fullPath = UPLOAD_PATH . '/' . ltrim($path, '/');
      if (file_exists($fullPath)) {
          return unlink($fullPath);
      }
      return false;
  }
  ```
  When a candidate clicks "Delete Resume" or replaces an existing resume, `FileManager::delete()` looks in `public/uploads/resumes/`, finds nothing, and returns `false`. The candidate's resume remains permanently stored on disk in `writable/uploads/resumes/`. Furthermore, `FileManager::delete()` does not validate path traversal (`../`), introducing potential file-deletion risks if untrusted inputs are passed.
- **Reproduction Steps:**
  1. Upload a resume via candidate profile. File lands in `writable/uploads/resumes/<filename>.pdf`.
  2. Call the controller action to delete the resume.
  3. The database record is cleared, but the physical file remains untouched in `writable/uploads/resumes/`.
- **Severity & Impact:** **HIGH**. Confidential candidate personally identifiable information (PII) is never purged from the server filesystem, violating GDPR/DPDP "Right to Erasure" requirements.
- **Recommended Solution:**
  Refactor `FileManager::delete()` to inspect both base paths and sanitize the target path against traversal:
  ```php
  public static function delete(string $path): bool {
      $cleanPath = ltrim(str_replace(['../', '..\\'], '', $path), '/');
      $candidates = [
          ROOT_PATH . '/writable/uploads/' . $cleanPath,
          UPLOAD_PATH . '/' . $cleanPath
      ];
      foreach ($candidates as $target) {
          if (file_exists($target) && is_file($target)) {
              return @unlink($target);
          }
      }
      return false;
  }
  ```
- **Verification Procedure:** Upload a test PDF, invoke delete, and verify the file is erased from `writable/uploads/resumes/`.

---

### SEC-04: Direct SQL String Interpolation in Message Notification Query
- **Finding ID:** `SEC-04`
- **File Path & Line:** [`app/Controllers/MessageController.php#L482`](file:///d:/aajobportal/app/Controllers/MessageController.php#L482)
- **Technical Explanation:**
  In `MessageController::sendMessage()`, the application executes:
  ```php
  $senderName = Session::get('user_name');
  if (!$senderName) {
      $senderName = $db->query("SELECT full_name FROM users WHERE id = {$userId}")->fetchColumn() ?: 'Someone';
  }
  ```
  Using `$db->query()` with direct string interpolation (`{$userId}`) bypasses PDO prepared statements. While `$userId` is obtained from the session, any session state corruption, deserialization vulnerability, or misconfiguration could allow arbitrary SQL injection.
- **Reproduction Steps:** Inspect line 482 of `app/Controllers/MessageController.php` to observe direct raw string interpolation.
- **Severity & Impact:** **HIGH**. Non-compliant SQL construction violating strict parameterized query standards.
- **Recommended Solution:**
  Use parameterized prepared statements:
  ```php
  $stmt = $db->prepare("SELECT full_name FROM users WHERE id = ?");
  $stmt->execute([$userId]);
  $senderName = $stmt->fetchColumn() ?: 'Someone';
  ```
- **Verification Procedure:** Code review and static analysis confirmation that no variables are interpolated directly into `$db->query()`.

---

### SEC-05: Arbitrary Migration File Deletion via Authenticated Web Endpoint
- **Finding ID:** `SEC-05`
- **File Path & Line:** [`app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868`](file:///d:/aajobportal/app/Controllers/Admin/AdminSystemTrait.php#L1811-L1868)
- **Technical Explanation:**
  The `deleteMigration()` and `deleteAllMigrations()` methods expose web endpoints that invoke `@unlink($path)` to delete `.php` migration files from `database/migrations/` and the project root:
  ```php
  public function deleteMigration(): void {
      ...
      $path = file_exists(ROOT_PATH . '/database/migrations/' . $script)
          ? ROOT_PATH . '/database/migrations/' . $script
          : ROOT_PATH . '/' . $script;
      ...
      if (@unlink($path)) { ... }
  }
  ```
  Permitting source code and migration scripts to be deleted via HTTP endpoints violates separation of concerns. If an administrative session is hijacked (e.g. through XSS or CSRF), an attacker can permanently delete database migrations and destroy database schema version tracking.
- **Reproduction Steps:**
  1. Authenticate with an admin account.
  2. Send a POST request to `/admin/maintenance/delete-migration` with parameter `script=2026_09_14_add_indexes.php`.
  3. The migration file is deleted from the filesystem.
- **Severity & Impact:** **HIGH**. Irreversible loss of version-controlled application assets; violation of immutable infrastructure principles.
- **Recommended Solution:**
  Remove `deleteMigration` and `deleteAllMigrations` methods and their associated routes from `routes/admin.php`. Database migrations must be managed through version control (Git) and CLI tooling.
- **Verification Procedure:** Verify routes `/admin/maintenance/delete-migration` and `/admin/maintenance/delete-all-migrations` return HTTP 404.

---

### SEC-06: Information Disclosure via Unprotected Diagnostic Script (`hostinger_check.php`)
- **Finding ID:** `SEC-06`
- **File Path & Line:** [`public/hostinger_check.php#L1-L100`](file:///d:/aajobportal/public/hostinger_check.php#L1-L100)
- **Technical Explanation:**
  `public/hostinger_check.php` is located directly in the web document root and executes without session verification, authentication, or IP restrictions. It outputs:
  - Exact PHP version and Zend engine details
  - Enabled extensions (cURL, GD, Redis, OpenSSL)
  - Memory limit, `max_execution_time`, `upload_max_filesize`
  - Exact directory paths (`DOCUMENT_ROOT`, writable directory permissions)
  - Web server environment variables
- **Reproduction Steps:**
  1. Send a GET request to `http://<domain>/hostinger_check.php`.
  2. Notice full server diagnostic data is displayed without prompting for authentication.
- **Severity & Impact:** **HIGH**. Provides attackers with precise reconnaissance data regarding installed software, limits, and server layout.
- **Recommended Solution:** Delete `public/hostinger_check.php` or protect it with an explicit administrator session verification check:
  ```php
  require_once dirname(__DIR__) . '/app/Core/App.php';
  if (!Session::get('admin_id')) {
      http_response_code(404);
      exit;
  }
  ```
- **Verification Procedure:** Navigate to `/hostinger_check.php` in an unauthenticated browser session; confirm HTTP 404 or 403.

---

### SEC-07: Inconsistent SSRF Protection in `safeHttpRequest()` vs `safeHttpFetch()`
- **Finding ID:** `SEC-07`
- **File Path & Line:** [`app/Core/Helpers/SecurityHelpers.php#L118-L175`](file:///d:/aajobportal/app/Core/Helpers/SecurityHelpers.php#L118-L175)
- **Technical Explanation:**
  `SecurityHelpers.php` implements `isSafeRemoteUrl()` to protect against Server-Side Request Forgery by resolving target hostnames and blocking loopback (`127.0.0.1`), private RFC1918 subnets (`10.0.0.0/8`, `192.168.0.0/16`, `172.16.0.0/12`), and cloud metadata IP addresses (`169.254.169.254`).
  While `safeHttpFetch()` calls `isSafeRemoteUrl()`, `safeHttpRequest()` completely omits this check. Any controller or background job using `safeHttpRequest()` with user-controlled or third-party supplied URLs allows attackers to probe internal services, access AWS/GCP instance metadata, or query local network infrastructure.
- **Reproduction Steps:**
  1. Call `safeHttpRequest('http://169.254.169.254/latest/meta-data/')` within application context.
  2. The function attempts the request rather than rejecting the forbidden IP.
- **Severity & Impact:** **HIGH**. Potential SSRF leading to cloud credential exfiltration or internal service interaction.
- **Recommended Solution:**
  Add the validation check at the beginning of `safeHttpRequest()`:
  ```php
  if (!isSafeRemoteUrl($url, false, $error)) {
      error_log("safeHttpRequest blocked SSRF attempt on {$url}: {$error}");
      return null;
  }
  ```
- **Verification Procedure:** Pass a loopback address (`http://127.0.0.1:8000`) into `safeHttpRequest()`; assert that it returns `null` and logs the SSRF block.

---

### SEC-08: Client IP Header Spoofing Leading to Complete Rate Limit Bypass
- **Finding ID:** `SEC-08`
- **File Path & Line:** [`app/Core/RateLimiter.php#L25-L51`](file:///d:/aajobportal/app/Core/RateLimiter.php#L25-L51)
- **Technical Explanation:**
  `RateLimiter::getClientIp()` attempts to detect client IP addresses behind proxies by evaluating headers:
  ```php
  if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
      ...
      return $cfIp;
  }
  if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
      ...
      return $candidate;
  }
  return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
  ```
  The method never validates whether `$_SERVER['REMOTE_ADDR']` is a trusted proxy. An attacker can supply arbitrary values in `X-Forwarded-For` or `CF-Connecting-IP` on every request. Because the rate limiter key is derived from this IP (`md5($key . "_" . $ip)`), rotating the header value generates a new rate limiting bucket on every request, completely bypassing rate limits on login endpoints, OTP requests, and chatbot APIs.
- **Reproduction Steps:**
  1. Send 50 rapid requests to `/api/auth/send-otp` from a single machine, rotating `X-Forwarded-For: 203.0.113.X` with each request.
  2. The rate limiter fails to trigger HTTP 429 Too Many Requests.
- **Severity & Impact:** **HIGH**. Facilitates credential stuffing, SMS/email flooding, and brute force attacks.
- **Recommended Solution:**
  Only trust proxy headers if `$_SERVER['REMOTE_ADDR']` matches an explicit CIDR list of trusted reverse proxies. Otherwise, strictly bind to `$_SERVER['REMOTE_ADDR']`.
- **Verification Procedure:** Send consecutive requests with spoofed `X-Forwarded-For` headers from an untrusted origin; verify rate limiting enforces throttling on the actual socket IP.

---

### SEC-09: JavaScript Context Invalidation & Potential XSS in Chatbot Feedback Modal
- **Finding ID:** `SEC-09`
- **File Path & Line:** [`app/Views/admin/chatbot-feedback.php#L103`](file:///d:/aajobportal/app/Views/admin/chatbot-feedback.php#L103)
- **Technical Explanation:**
  The admin view renders chatbot user messages into an inline HTML `onclick` handler:
  ```php
  <button onclick="viewChatLog(<?= $f['id'] ?>, '<?= e(addslashes($f['user_message'])) ?>', '<?= e(addslashes($f['bot_reply'])) ?>', '<?= $f['rating'] ?>')">
  ```
  1. If `$f['user_message']` contains newline characters, `addslashes()` does not escape newlines as `\n`. In JavaScript, raw newlines inside single quotes trigger an `Uncaught SyntaxError: Invalid or unexpected token`, breaking page scripts.
  2. Combining `e()` (which converts characters like `"` to `&quot;`) with `addslashes()` in an inline event attribute can produce unintended character interactions, opening up potential XSS vectors if quotes or entities are misparsed.
- **Reproduction Steps:**
  1. As a regular user on the public site, ask the chatbot a multiline question containing newlines and quotes:
     `Hello\n"World" 'test'`.
  2. Log into Admin Panel and navigate to `/admin/chatbot-feedback`.
  3. Open the browser console; observe syntax error when clicking the "View" button.
- **Severity & Impact:** **MEDIUM**. DOM script corruption and potential stored XSS in administrative interfaces.
- **Recommended Solution:**
  Store data in HTML `data-*` attributes using standard HTML encoding, and retrieve values cleanly via JavaScript:
  ```html
  <button class="btn btn-ghost btn-sm js-view-chat"
          data-id="<?= (int)$f['id'] ?>"
          data-user="<?= e($f['user_message']) ?>"
          data-bot="<?= e($f['bot_reply']) ?>"
          data-rating="<?= e($f['rating']) ?>">
      <i class="fas fa-eye"></i> View
  </button>
  ```
- **Verification Procedure:** Submit multiline chat queries with quotes; verify the feedback log modal opens without console errors or script execution.

---

### SEC-10: Absence of `HTTP_X_FORWARDED_PROTO` Check for `Secure` Session Cookie Flag
- **Finding ID:** `SEC-10`
- **File Path & Line:** [`app/Core/Session.php#L26`](file:///d:/aajobportal/app/Core/Session.php#L26) and [`app/Core/Session.php#L31`](file:///d:/aajobportal/app/Core/Session.php#L31)
- **Technical Explanation:**
  `Session::start()` configures the `Secure` cookie flag by inspecting:
  ```php
  'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
  ```
  In standard cloud deployments (e.g., Cloudflare Flexible SSL, AWS ALB, or Hostinger reverse proxy), the external user communicates over HTTPS, but the proxy forwards the request to the upstream PHP server over HTTP. In this setup, `$_SERVER['HTTPS']` is empty, causing PHP to issue session cookies **without** the `Secure` flag. Browsers may transmit the cookie unencrypted over non-HTTPS connections.
- **Reproduction Steps:**
  1. Simulate reverse proxy SSL termination (`$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https'`, `$_SERVER['HTTPS'] = null`).
  2. Inspect the `Set-Cookie` header generated by `Session::start()`.
  3. Notice the `Secure` flag is omitted.
- **Severity & Impact:** **MEDIUM**. Risk of session token interception over unencrypted network legs.
- **Recommended Solution:**
  Update the SSL detection logic to inspect forwarded protocol headers:
  ```php
  $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
      || (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
      || (!empty($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
  ```
- **Verification Procedure:** Send an HTTP request with `X-Forwarded-Proto: https`; verify `Set-Cookie` contains the `Secure` attribute.

---

### SEC-11: Razorpay Webhook Replay & Idempotency Vulnerability
- **Finding ID:** `SEC-11`
- **File Path & Line:** [`app/Controllers/Traits/RecruiterBillingTrait.php#L280-L330`](file:///d:/aajobportal/app/Controllers/Traits/RecruiterBillingTrait.php#L280-L330)
- **Technical Explanation:**
  When handling payment webhook events from Razorpay (`payment.captured` or `order.paid`), the webhook signature is validated using HMAC-SHA256. However, if multiple duplicate webhook notifications arrive in rapid succession (a documented behavior during network retries), the lack of atomic database locking or transaction-level idempotency checks on `payment_id` can cause the handler to process credits or plan activation twice.
- **Reproduction Steps:**
  1. Send two identical valid webhook payloads concurrently for the same `razorpay_payment_id`.
  2. Inspect database credit balance for the company.
- **Severity & Impact:** **MEDIUM**. Potential financial discrepancy and double-crediting of recruiter accounts.
- **Recommended Solution:**
  Insert the unique `payment_id` into a dedicated `webhook_events` table within a database transaction with a `UNIQUE` index constraint prior to executing credit or plan updates:
  ```php
  $stmt = $db->prepare("INSERT INTO webhook_events (event_id, processed_at) VALUES (?, NOW())");
  ```
  If duplicate key error occurs, acknowledge HTTP 200 immediately without re-crediting.
- **Verification Procedure:** Dispatch two identical webhook events; verify the account credit balance increases exactly once.

---

### SEC-12: Over-Permissive Sub-Admin Access to Sensitive Candidate KYC Documents
- **Finding ID:** `SEC-12`
- **File Path & Line:** [`app/Controllers/Admin/AdminUserTrait.php#L620-L640`](file:///d:/aajobportal/app/Controllers/Admin/AdminUserTrait.php#L620-L640)
- **Technical Explanation:**
  The endpoint for viewing and streaming uploaded KYC verification documents (PAN cards, GST certificates, Incorporation documents) checks that the session belongs to an administrator (`assertAdmin()`), but fails to verify specific sub-admin role permissions (`manage_kyc` or `view_kyc`). A staff member assigned a low-privilege admin role (e.g., content writer or blog moderator) can access confidential organizational identification documents by guessing document IDs.
- **Reproduction Steps:**
  1. Create an admin account assigned solely the `editor` role (restricted to blog and CMS).
  2. Directly request `/admin/kyc/document/1`.
  3. The document is served rather than denied.
- **Severity & Impact:** **MEDIUM**. Broken Object Level Authorization (BOLA) and unauthorized access to confidential identification records.
- **Recommended Solution:**
  Add permission assertion before streaming file contents:
  ```php
  if (!AdminScopeService::hasPermission(Session::get('admin_id'), 'manage_kyc')) {
      $this->forbidden('You do not have permission to view verification documents.');
      return;
  }
  ```
- **Verification Procedure:** Attempt to view a KYC document using an admin account without `manage_kyc` permissions; confirm an HTTP 403 response.

---

## 3. Security Architecture Assessment

### Authentication & Session Lifecycle
- **Password Storage:** Verified using `password_hash($password, PASSWORD_BCRYPT)` with standard work factors.
- **Session Security:** `session.use_strict_mode = 1`, `session.cookie_httponly = 1`, and `session.cookie_samesite = 'Lax'` are configured by default in `Session.php`. Periodic session regeneration (`session_regenerate_id(true)`) occurs every 30 minutes.
- **CSRF Defense:** CSRF verification is implemented as router-level middleware and integrated into base controller forms via `csrf_token()` and `csrf_field()`.

### Cryptography & Secret Key Management
- **Sensitive Configurations:** Database credentials, SMTP secrets, and payment API keys are loaded via `.env`.
- **Integrity Check:** The repository does not check `.env` into Git (present in `.gitignore`), but root `.htaccess` must be hardened (per `SEC-01`) to prevent direct HTTP exposure on misconfigured web servers.

### File Upload Controls
- **MIME Validation:** Validated via PHP `finfo_file(FILEINFO_MIME_TYPE)` rather than client-reported headers.
- **Executable Deny-list:** Blocks `.php`, `.phar`, `.exe`, `.sh`, `.phtml`, and other executable extensions.
- **Image Optimization:** Strips metadata and re-encodes images to WebP via GD where available.
- **Privacy Separation:** Private resumes are segregated from public web root (`writable/uploads`), though deletion path handling requires correction (per `SEC-03`).
