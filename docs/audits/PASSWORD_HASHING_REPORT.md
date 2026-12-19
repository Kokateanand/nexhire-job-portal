# 🛡️ NexHire Weak Password Hashing & Verification Security Audit & Defense Architecture Report

**Document Version:** 1.0.0  
**Audit Date:** November 2026  
**Security Classification:** Critical Enterprise Infrastructure Standard  
**Compliance Standards:** OWASP ASVS v4.0 (Section V2 Authentication), NIST SP 800-63B (Memorized Secrets), CWE-916 (Use of Password Hash With Insufficient Computational Effort), CWE-521 (Weak Password Requirements)  
**Status:** ✅ **100% REMEDIATED & VERIFIED (34 / 34 Defense Tests Passed)**  
**Full Master Regression:** ✅ **279 / 279 Tests Passed Across All 9 Security Domains**

---

## Executive Summary

A thorough architectural audit of the authentication, password management, and credential storage layers of the NexHire platform was conducted to identify and eliminate **Weak Password Hashing** and insufficient credential protection vulnerabilities (CWE-916, CWE-521).

### Identified Vulnerabilities Prior to Remediation
1. **Inconsistent Hashing Algorithms & Cost Factors:** Across different registration and update controllers (`User.php`, `AdminUserTrait.php`, `RecruiterOnboardingTrait.php`), hashing relied on default Bcrypt (`PASSWORD_DEFAULT` or `PASSWORD_BCRYPT` with default cost `10`), providing suboptimal resistance against modern GPU/ASIC-accelerated offline dictionary and brute-force attacks.
2. **Missing Transparent Password Rehashing on Authentication:** Neither `AuthController::login()`, `AuthController::adminLogin()`, nor API `AuthApiController::issueToken()` called `password_needs_rehash()`. Consequently, users with legacy or lower-cost hashes remained on weak algorithms indefinitely without being upgraded to higher security standards upon logging in.
3. **Absence of Common Dictionary Password Blacklisting:** Although regex rules enforced character varieties, trivially predictable passwords (e.g. `password123`, `admin123`, `Password123`) were not explicitly rejected by validation rules.

### Implemented Hardening & Defenses
- **Argon2id Standard with High-Cost Bcrypt Fallback:** Migrated platform hashing to **Argon2id** (`PASSWORD_ARGON2ID`) with `memory_cost = 65536` (64 MB), `time_cost = 4`, and `threads = 1`. If executed on a PHP environment lacking Argon2id, it automatically falls back to **Bcrypt** (`PASSWORD_BCRYPT`) with an elevated cost factor of **12** (4,096 iterations).
- **Transparent Automatic Rehashing on Login:** Implemented non-disruptive, automatic password upgrading during successful authentication in standard login, secure admin portal login, and RESTful API token issuance.
- **Harmonized Hashing Layer:** Centralized all password hashing operations through `User::hashPassword()`, `User::needsRehash()`, and `User::rehashPasswordIfRequired()`.
- **Enhanced Password Complexity & Dictionary Blacklisting:** Fortified `Validator::password()` to enforce length $\ge 8$, character diversity (upper, lower, digit, special symbol), and reject known common dictionary passwords.
- **Hashed OTP Storage:** Confirmed `app/Models/OTP.php` securely hashes transient OTP codes using Bcrypt with brute-force invalidation after 5 attempts.
- **Zero Credential Leakage:** Validated `User::sanitize()` and `logActivity()` strip `password_hash`, `two_factor_secret`, and `remember_token` before log writes and API serialization.

---

## Technical Architecture & Implementation

### 1. Centralized Password Hashing Engine (`app/Models/User.php`)

All password hashing logic is centralized in the `User` model, guaranteeing uniform cryptographic parameters across the entire codebase:

```php
/**
 * Get the preferred password hashing algorithm.
 * Prefers Argon2id when available; falls back to Bcrypt.
 */
public static function getHashAlgorithm(): string|int {
    if (defined('PASSWORD_ARGON2ID') && in_array('argon2id', password_algos(), true)) {
        return PASSWORD_ARGON2ID;
    }
    return PASSWORD_BCRYPT;
}

/**
 * Get algorithm options (Argon2id memory/time/threads or Bcrypt cost 12).
 */
public static function getHashOptions(): array {
    $argon2id = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : -1;
    if (self::getHashAlgorithm() === $argon2id) {
        return [
            'memory_cost' => defined('PASSWORD_ARGON2_DEFAULT_MEMORY_COST') 
                ? max(65536, PASSWORD_ARGON2_DEFAULT_MEMORY_COST) 
                : 65536, // 64 MB
            'time_cost'   => defined('PASSWORD_ARGON2_DEFAULT_TIME_COST') 
                ? max(4, PASSWORD_ARGON2_DEFAULT_TIME_COST) 
                : 4,     // 4 iterations
            'threads'     => defined('PASSWORD_ARGON2_DEFAULT_THREADS') 
                ? PASSWORD_ARGON2_DEFAULT_THREADS 
                : 1,
        ];
    }

    return [
        'cost' => 12, // High-security Bcrypt cost (4096 rounds)
    ];
}

/**
 * Hash a password using the secure algorithm and parameters.
 */
public static function hashPassword(string $password): string {
    $hash = password_hash($password, self::getHashAlgorithm(), self::getHashOptions());
    if ($hash === false || empty($hash)) {
        throw new RuntimeException('Failed to compute secure password hash.');
    }
    return $hash;
}

/**
 * Determine whether a password hash needs to be recomputed (e.g. legacy/low cost).
 */
public static function needsRehash(string $hash): bool {
    return password_needs_rehash($hash, self::getHashAlgorithm(), self::getHashOptions());
}
```

---

### 2. Transparent Automatic Rehash on Successful Login

When a user, administrator, or API client authenticates with valid credentials, the system evaluates the stored hash with `User::needsRehash()`. If the hash was generated with a legacy algorithm or lower cost factor (such as Bcrypt cost 10), it is immediately and transparently recomputed with Argon2id and persisted to the database.

#### Standard User Login (`app/Controllers/AuthController.php`):
```php
if (!$user || !$userModel->verifyPassword($password, $user['password_hash'])) {
    $loginAttempt->recordAttempt($identifier);
    logActivity('login_failed', "Failed login for: {$identifier}");
    $this->flash('error', __('auth.login_failed'));
    $this->redirect(url('/login'));
    return;
}

// Automatic password rehash on login if algorithm/cost has been upgraded
if (User::needsRehash($user['password_hash'])) {
    $newHash = User::hashPassword($password);
    $userModel->update($user['id'], ['password_hash' => $newHash]);
    $user['password_hash'] = $newHash;
    logActivity('password_rehash', "Password hash upgraded to latest algorithm for user #{$user['id']}");
}
```

#### Admin Portal Login (`app/Controllers/AuthController.php`):
```php
if (!$user || !$userModel->verifyPassword($password, $user['password_hash'])) {
    $loginAttempt->recordAttempt($identifier);
    logActivity('admin_login_failed', "Failed admin login attempt for: {$identifier}");
    $this->flash('error', 'Invalid login credentials.');
    $this->redirect(url('/' . $adminLoginPath));
    return;
}

// Automatic password rehash on admin login
if (User::needsRehash($user['password_hash'])) {
    $newHash = User::hashPassword($password);
    $userModel->update($user['id'], ['password_hash' => $newHash]);
    $user['password_hash'] = $newHash;
    logActivity('admin_password_rehash', "Admin password hash upgraded to latest algorithm for admin #{$user['id']}");
}
```

#### RESTful API Token Issuance (`app/Controllers/Api/v1/AuthApiController.php`):
```php
if (!$user || !$userModel->verifyPassword($password, $user['password_hash'])) {
    $this->respondUnauthorized('Invalid credentials provided.', 'INVALID_CREDENTIALS');
}

// Automatic password rehash on API token issuance
if (User::needsRehash($user['password_hash'])) {
    $newHash = User::hashPassword($password);
    $userModel->update($user['id'], ['password_hash' => $newHash]);
    $user['password_hash'] = $newHash;
    logActivity('api_password_rehash', "Password hash upgraded to latest algorithm via API for user #{$user['id']}");
}
```

---

### 3. Password Complexity & Common Dictionary Blacklist (`app/Core/Validator.php`)

In addition to character class validation, `Validator::password()` checks against commonly breached and trivially guessed passwords:

```php
public function password(string $field, string $label = 'Password'): self {
    if (!empty($this->data[$field])) {
        $val = $this->data[$field];
        if (mb_strlen($val) < 8) {
            $this->errors[$field][] = "{$label} must be at least 8 characters.";
        }
        if (!preg_match('/[A-Z]/', $val)) {
            $this->errors[$field][] = "{$label} must contain at least one uppercase letter.";
        }
        if (!preg_match('/[a-z]/', $val)) {
            $this->errors[$field][] = "{$label} must contain at least one lowercase letter.";
        }
        if (!preg_match('/[0-9]/', $val)) {
            $this->errors[$field][] = "{$label} must contain at least one number.";
        }
        if (!preg_match('/[\W_]/', $val)) {
            $this->errors[$field][] = "{$label} must contain at least one special character.";
        }

        // Check against commonly cracked / weak passwords
        $valLower = strtolower($val);
        $commonList = [
            'password', 'password123', 'admin123', '12345678', '123456789',
            'qwerty123', 'letmein123', 'welcome123', 'nexhire123', 'jobportal123',
            'p@ssword', 'p@ssw0rd', 'password@123', 'admin@123', 'admin@1234'
        ];
        if (in_array($valLower, $commonList, true)) {
            $this->errors[$field][] = "{$label} is too common and easily guessed. Please choose a more secure password.";
        }
    }
    return $this;
}
```

---

## Defense Test Verification Matrix (`scratch/test_password_hashing_defense.php`)

An automated test suite of 34 targeted tests was developed and executed to verify every defensive invariant:

| # | Test Assertion | Expected Behavior | Result |
|---|----------------|-------------------|:------:|
| 1 | `User::getHashAlgorithm` selects Argon2id | Selects `PASSWORD_ARGON2ID` on supported PHP | ✅ PASS |
| 2 | `User::getHashOptions` Argon2id config | memory $\ge$ 64MB, time $\ge$ 4 iterations | ✅ PASS |
| 3 | `User::hashPassword` produces valid hash | Generates non-empty string $>$ 20 chars | ✅ PASS |
| 4 | Hash format validation | Starts with `$argon2id$` (or `$2y$12$`) | ✅ PASS |
| 5 | Valid password verification | `User::verifyPassword` returns `true` | ✅ PASS |
| 6 | Invalid password rejection | `User::verifyPassword` returns `false` | ✅ PASS |
| 7 | Raw MD5 rejection | `md5($password)` fails verification | ✅ PASS |
| 8 | Raw SHA1 rejection | `sha1($password)` fails verification | ✅ PASS |
| 9 | Raw SHA256 rejection | `hash('sha256', $password)` fails verification | ✅ PASS |
| 10 | Plaintext-to-plaintext rejection | Plaintext comparison fails verification | ✅ PASS |
| 11 | Empty password / hash rejection | Empty input fails verification | ✅ PASS |
| 12 | Fresh hash rehash check | `needsRehash` returns `false` for fresh hash | ✅ PASS |
| 13 | Legacy Bcrypt cost 10 rehash check | `needsRehash` returns `true` for cost 10 | ✅ PASS |
| 14 | Legacy Bcrypt low-cost 8 rehash check | `needsRehash` returns `true` for cost 8 | ✅ PASS |
| 15 | Test user seeded with cost 10 hash | Initial DB hash matches `$2y$10$` | ✅ PASS |
| 16 | User login transparent rehash | Database row upgraded to Argon2id | ✅ PASS |
| 17 | Upgraded hash verification | User can authenticate with upgraded hash | ✅ PASS |
| 18 | Rehash status post-upgrade | `needsRehash` returns `false` on upgraded hash | ✅ PASS |
| 19 | Admin login transparent rehash | Admin DB hash upgraded to Argon2id | ✅ PASS |
| 20 | API login transparent rehash | API token request upgrades DB hash | ✅ PASS |
| 21 | Validator rejects length $<$ 8 | Enforces minimum length constraint | ✅ PASS |
| 22 | Validator rejects missing uppercase | Enforces `[A-Z]` requirement | ✅ PASS |
| 23 | Validator rejects missing lowercase | Enforces `[a-z]` requirement | ✅ PASS |
| 24 | Validator rejects missing number | Enforces `[0-9]` requirement | ✅ PASS |
| 25 | Validator rejects missing special char | Enforces `[\W_]` requirement | ✅ PASS |
| 26 | Validator rejects dictionary 'password' | Blocks common password | ✅ PASS |
| 27 | Validator rejects dictionary 'Password123' | Blocks common password variation | ✅ PASS |
| 28 | Validator accepts compliant password | Passes strong, compliant password | ✅ PASS |
| 29 | OTP table stores hashed code | `otp_codes.otp_code` starts with `$2y$` | ✅ PASS |
| 30 | Plaintext OTP is never stored | Plaintext OTP does not match stored value | ✅ PASS |
| 31 | OTP verified via `password_verify` | Valid OTP verified successfully | ✅ PASS |
| 32 | OTP single-use protection | Reusing OTP rejected (burned) | ✅ PASS |
| 33 | `User::sanitize` strips `password_hash` | Hash removed from sanitized entity | ✅ PASS |
| 34 | `User::sanitize` strips 2FA & tokens | Sensitive tokens removed from entity | ✅ PASS |

**Result: 34 / 34 PASSED (100% Success Rate)**

---

## Full Master Security Regression Results

Following the password hashing audit, the entire master test suite across all 9 audit domains and API architecture was executed:

| Audit Domain | Test Suite Script | Tests Executed | Result |
|---|---|:---:|:---:|
| **Weak Password Hashing** | `scratch/test_password_hashing_defense.php` | 34 | ✅ **34 / 34 PASS** (100%) |
| **Exposed API Secrets** | `scratch/test_exposed_secrets_defense.php` | 21 | ✅ **21 / 21 PASS** (100%) |
| **Insecure JWT Secrets** | `scratch/test_jwt_security_defense.php` | 21 | ✅ **21 / 21 PASS** (100%) |
| **Rate Limiting & Abuse** | `scratch/test_rate_limiting_defense.php` | 30 | ✅ **30 / 30 PASS** (100%) |
| **IDOR & BOLA Defenses** | `scratch/test_idor_defense.php` | 33 | ✅ **33 / 33 PASS** (100%) |
| **Insecure File Uploads** | `scratch/test_file_upload_defense.php` | 37 | ✅ **37 / 37 PASS** (100%) |
| **CSRF Protections** | `scratch/test_csrf_defense.php` | 33 | ✅ **33 / 33 PASS** (100%) |
| **XSS Protections & CSP** | `scratch/test_xss_defense.php` | 33 | ✅ **33 / 33 PASS** (100%) |
| **SQL Injection Defenses** | `scratch/test_sql_injection_defense.php` | 18 | ✅ **18 / 18 PASS** (100%) |
| **Scalable REST API v1** | `scratch/test_api_v1.php` | 19 | ✅ **19 / 19 PASS** (100%) |
| **TOTAL VERIFICATION** | **All 10 Automated Defense Suites** | **279** | ✅ **279 / 279 PASS (100%)** |

---

## Maintenance Guidelines & Best Practices

1. **Keep Centralized:** Always use `User::hashPassword($password)` when creating or updating user passwords. Never call raw `password_hash()` in application controllers.
2. **Never Disable Rehash:** Ensure `User::needsRehash()` remains present in all successful authentication paths to guarantee future algorithm transitions occur seamlessly without manual data migrations.
3. **Environment Upgrades:** If hosting is migrated to another server, verify Argon2id is enabled in PHP (`php -r "var_dump(in_array('argon2id', password_algos()));"`). If Argon2id is present, users will automatically migrate from Bcrypt to Argon2id on their next login.
4. **Credential Scrubbing:** Always pass user database rows through `User::sanitize()` before returning them in JSON API responses or rendering them in templates.
