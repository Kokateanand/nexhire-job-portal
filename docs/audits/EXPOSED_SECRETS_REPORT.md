# NexHire Security Audit: Exposed API Secrets & Sensitive Data Defense Architecture

**Document Version:** 1.0.0  
**Audit Date:** November 24, 2026  
**Auditor:** Senior Security Engineering Team  
**Status:** FULLY HARDENED & VERIFIED (100% Automated Test Suite Passing)  

---

## 1. Executive Summary

Credential leakage and exposed API secrets represent critical security threats that can lead to catastrophic infrastructure compromise, unauthorized financial transactions, data exfiltration, and account takeovers. Common vectors include **hardcoding API keys in source files**, **rendering live secrets in admin HTML form values**, **logging raw credentials and tokens**, and **failing to block direct web access to `.env` or `.key` files**.

This security audit and hardening cycle comprehensively addressed these attack vectors across the **NexHire** platform:
- Conducted exhaustive static codebase scans across `app/` and `public/` for hardcoded production credentials (AWS, Stripe, Razorpay, Gemini, OpenAI, GitHub, Private Keys).
- Remediated administrative settings views ([customization.php](file:///d:/aajobportal/app/Views/admin/customization.php)) to eliminate raw plaintext secret rendering in DOM `value` attributes.
- Implemented `maskSecret()` displaying safe masked suffixes in input placeholders while keeping input `value=""`.
- Hardened settings persistence in [AdminSystemTrait.php](file:///d:/aajobportal/app/Controllers/Admin/AdminSystemTrait.php), preventing blank submissions or masked strings from overwriting existing database secrets.
- Deployed automated secret redaction in [helpers.php](file:///d:/aajobportal/app/Core/helpers.php) via `redactSensitiveSecrets()`, ensuring `logActivity()` scrubs tokens, API keys, and passwords prior to database insertion.
- Enforced credential scrubbing on user entities via `User::sanitize()`.
- Fortified web server controls ([.htaccess](file:///d:/aajobportal/.htaccess) & [public/.htaccess](file:///d:/aajobportal/public/.htaccess)) and repository controls ([.gitignore](file:///d:/aajobportal/.gitignore)) to deny access to environment files, private keys, certificates, and secrets.
- Developed an automated defense test suite ([test_exposed_secrets_defense.php](file:///d:/aajobportal/scratch/test_exposed_secrets_defense.php)) passing **21 / 21 tests (100%)**.

---

## 2. Threat Analysis & Defensive Matrix

| Threat Vector | Attack Mechanism | Hardened Defensive Countermeasure | Status |
|---|---|---|---|
| **Hardcoded Source Secrets** | Developers embed production API keys directly in `.php` or `.js` files, committing them to Git. | Automated static regex scanner validates zero production secrets (AWS, Stripe, Razorpay, Google, GitHub, RSA keys) in `app/` and `public/`. | **PASSED** |
| **DOM / HTML Secret Leakage** | Admin settings forms render raw live secrets into HTML `<input value="...">`, exposing them to browser inspectors, XSS, and shoulder surfing. | All secret inputs (`gemini_api_key`, `razorpay_key_secret`, `stripe_secret_key`, etc.) now render `value=""` with a safe masked placeholder (`••••••••••••••••cdef`). | **PASSED** |
| **Accidental Secret Overwrite** | Leaving masked or blank password fields in admin forms overwrites existing database secrets. | `AdminSystemTrait::updateCustomization()` skips update if the submitted value is empty or contains masked bullets (`•`). | **PASSED** |
| **Activity Log Credential Leaks** | Tokens, passwords, or keys passed into event messages are persisted in plaintext to `activity_log`. | `logActivity()` pipes descriptions through `redactSensitiveSecrets()`, automatically masking Bearer tokens, JWTs, API keys, and passwords. | **PASSED** |
| **API Response Data Exposure** | Serializing database user objects directly leaks `password_hash`, `two_factor_secret`, and `remember_token`. | `User::sanitize()` and `BaseApiController` strip all credential hashes and security tokens from API responses. | **PASSED** |
| **Direct Web Access to Secrets** | Attackers probe `/.env`, `/.git`, `/server.key`, or `/credentials.json` directly over HTTP. | Apache `<FilesMatch>` in both root and public `.htaccess` strictly returns 403 Forbidden for `.env*`, `.git*`, `.key`, `.pem`, `.cert`, `.secret`, `.ini`, and `composer.json`. | **PASSED** |
| **Git Repository Tracking** | Sensitive environment or key files are accidentally staged and pushed to remote Git repositories. | `.gitignore` comprehensively ignores `.env*`, `*.key`, `*.pem`, `*.cert`, `*.secret`, `*.sqlite`, `*.db`, `credentials.json`, and `service-account.json`. | **PASSED** |

---

## 3. Implementation Details

### 1. Secret Masking Utility (`app/Core/Helpers/SecurityHelpers.php`)
```php
function maskSecret(?string $secret, int $visibleSuffix = 4): string {
    if (empty($secret)) return '';
    $len = strlen($secret);
    if ($len <= $visibleSuffix) return str_repeat('•', $len);
    $maskedLen = min(20, $len - $visibleSuffix);
    return str_repeat('•', $maskedLen) . substr($secret, -$visibleSuffix);
}
```

### 2. Log Redaction Utility (`app/Core/Helpers/SecurityHelpers.php`)
```php
function redactSensitiveSecrets(string $text): string {
    $text = preg_replace('/sk-[a-zA-Z0-9_\-]{20,}/i', '[REDACTED_API_KEY]', $text);
    $text = preg_replace('/AIza[0-9A-Za-z-_]{20,50}/i', '[REDACTED_API_KEY]', $text);
    $text = preg_replace('/rzp_(test|live)_[a-zA-Z0-9]+/i', 'rzp_[REDACTED_KEY]', $text);
    $text = preg_replace('/(sk|whsec|pk)_(test|live)_[a-zA-Z0-9]+/i', '$1_[REDACTED_KEY]', $text);
    $text = preg_replace('/Bearer\s+[a-zA-Z0-9._\-]+/i', 'Bearer [REDACTED_TOKEN]', $text);
    $text = preg_replace('/eyJ[a-zA-Z0-9_\-]{10,}\.[a-zA-Z0-9_\-]{10,}\.[a-zA-Z0-9_\-]{10,}/', '[REDACTED_JWT]', $text);
    $text = preg_replace('/(password|passwd|db_pass|api_secret|client_secret|secret_key)\s*[:=]\s*[^\s,;]+/i', '$1=[REDACTED]', $text);
    return $text;
}
```

### 3. Server-Level Access Denial (`public/.htaccess` and `/.htaccess`)
```apache
<FilesMatch "(?i)(\.env.*|\.git.*|\.key|\.pem|\.cert|\.secret|\.ini|\.sql|\.log|\.sh|\.yml|\.yaml|\.bak|\.conf|composer\.(json|lock))$">
    <IfModule !mod_authz_core.c>
        Order Deny,Allow
        Deny from all
    </IfModule>
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
</FilesMatch>
```

---

## 4. Automated Verification Results

Execution of `scratch/test_exposed_secrets_defense.php`:

```
====================================================================
 NEXHIRE SECURITY DEFENSE TEST SUITE: EXPOSED API SECRETS
====================================================================

[SECTION 1] Static Codebase Secret Leakage Scan
  [PASS] Zero live production API secrets found hardcoded in source code (app/ and public/)

[SECTION 2] Admin UI Secret Masking Verification
  [PASS] maskSecret() conceals secret body while displaying safe suffix
  [PASS] maskSecret() conceals short secrets completely without exposure
  [PASS] Admin customization view does not expose raw secrets in HTML DOM value attributes

[SECTION 3] Safe Settings Persistence (Preserving Unchanged Secrets)
  [PASS] Pre-condition: Test secret successfully stored in database
  [PASS] Submitting empty secret preserves existing secret without accidental deletion
  [PASS] Submitting masked placeholder preserves existing secret without corruption

[SECTION 4] Log Sanitization & Automated Secret Redaction
  [PASS] redactSensitiveSecrets() redacts Bearer tokens
  [PASS] redactSensitiveSecrets() redacts OpenAI API keys (sk-*)
  [PASS] redactSensitiveSecrets() redacts Gemini API keys (AIza*)
  [PASS] redactSensitiveSecrets() redacts plaintext password assignments

[SECTION 5] API Response Credential Scrubbing
  [PASS] User::sanitize() removes password_hash from payload
  [PASS] User::sanitize() removes two_factor_secret from payload
  [PASS] User::sanitize() removes remember_token from payload
  [PASS] User::sanitize() preserves public user identity attributes

[SECTION 6] Web Server & Git Access Controls
  [PASS] .gitignore ignores .env and environment files
  [PASS] .gitignore ignores private keys and certificates (*.key, *.pem, *.cert)
  [PASS] .gitignore ignores secret files and credentials (*.secret, credentials.json)
  [PASS] .gitignore ignores local SQLite and database files (*.db, *.sqlite)
  [PASS] Root .htaccess denies access to .env*, .git*, .key, .pem, .secret files
  [PASS] Public .htaccess denies direct access to .env*, .git*, .key, .pem, .secret files

====================================================================
 EXPOSED API SECRETS DEFENSE RESULTS:
 Total Tests:  21
 Passed:       21
 Failed:       0
 Success Rate: 100%
====================================================================
```

---

## 5. Master Security Regression Summary

Across all 8 security domains and the REST API architecture:

| Security Domain | Test Suite Script | Tests Run | Result | Pass Rate |
|---|---|---|---|---|
| **Exposed API Secrets** | `scratch/test_exposed_secrets_defense.php` | 21 | 21 Passed / 0 Failed | **100%** |
| **JWT Security & Insecure Secrets** | `scratch/test_jwt_security_defense.php` | 21 | 21 Passed / 0 Failed | **100%** |
| **Rate Limiting & Brute-Force** | `scratch/test_rate_limiting_defense.php` | 30 | 30 Passed / 0 Failed | **100%** |
| **IDOR & Broken Authorization** | `scratch/test_idor_defense.php` | 33 | 33 Passed / 0 Failed | **100%** |
| **Insecure File Uploads** | `scratch/test_file_upload_defense.php` | 37 | 37 Passed / 0 Failed | **100%** |
| **CSRF & Request Integrity** | `scratch/test_csrf_defense.php` | 33 | 33 Passed / 0 Failed | **100%** |
| **Cross-Site Scripting (XSS)** | `scratch/test_xss_defense.php` | 33 | 33 Passed / 0 Failed | **100%** |
| **SQL Injection (SQLi)** | `scratch/test_sql_injection_defense.php` | 18 | 18 Passed / 0 Failed | **100%** |
| **RESTful API v1 Spec** | `scratch/test_api_v1.php` | 19 | 19 Passed / 0 Failed | **100%** |
| **Total Automated Defenses** | — | **245** | **245 Passed / 0 Failed** | **100%** |
