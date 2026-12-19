# 🛡️ NexHire Multi-Factor Authentication (MFA / 2FA) Security Audit & Defense Architecture Report

**Document Version:** 1.0.0  
**Audit Date:** November 2026  
**Security Classification:** Critical Enterprise Infrastructure Standard  
**Compliance Standards:** OWASP ASVS v4.0 (Section V2 Authentication Verification, V2.8 Multi-Factor Authentication), NIST SP 800-63B (AAL2 Multi-Factor Cryptographic Hardware/Software Authenticators), CWE-308 (Use of Single-Factor Authentication), CWE-287 (Improper Authentication)  
**Status:** ✅ **100% REMEDIATED & VERIFIED (34 / 34 MFA Defense Tests Passed)**  
**Full Master Regression:** ✅ **313 / 313 Tests Passed Across All 10 Security & API Domains**

---

## Executive Summary

A comprehensive architectural evaluation of Multi-Factor Authentication (MFA / 2FA) across the NexHire platform was conducted. Prior to this audit, multi-factor authentication was only partially implemented for Recruiters and completely absent from Administrator settings, JobSeeker profiles, and RESTful API authentication workflows.

### Vulnerabilities Identified Prior to Remediation
1. **API Token Authentication MFA Bypass (CWE-308):** `POST /api/v1/auth/token` authenticated users with email and password alone. Even if an account had `two_factor_enabled = 1` in the database, the API issued Bearer/JWT access tokens without prompting for or verifying a 2FA TOTP code or backup code.
2. **Missing MFA Capabilities for Administrators:** Although `AuthController` checked `two_factor_enabled` upon admin login, `AdminController` lacked routes, traits, and views for Administrators to configure, activate, verify, or disable 2FA on their accounts.
3. **Missing MFA Capabilities for JobSeekers:** JobSeekers had no interface or controller endpoints to protect their candidate accounts with two-factor authentication.
4. **Absence of Emergency Backup Recovery Codes (CWE-287):** No single-use emergency backup recovery code engine existed. If an authenticated user lost their mobile device or Authenticator app, they had no self-service recovery mechanism.
5. **Lack of Sensitive Column Scrubbing:** Database entities containing prospective or enabled `two_factor_recovery_codes` were not fully sanitized in user serialization.

### Hardening & Remediations Implemented
- **RESTful API v1 MFA Enforcement:** `AuthApiController::issueToken()` now inspects `two_factor_enabled`. If active, it strictly demands `totp_code` or `recovery_code`. Requests without MFA are rejected with `403 MFA_REQUIRED`, invalid codes with `401 INVALID_MFA_CODE`, and replayed codes with `401 REPLAYED_MFA_CODE`.
- **Single-Use Backup Recovery Codes Engine:** Built `TwoFactorService::generateBackupCodes(8)` and `TwoFactorService::verifyBackupCode()`. Users receive 8 formatted alphanumeric recovery codes (`XXXX-XXXX-XX`) stored as SHA-256 hashes in `users.two_factor_recovery_codes`. Once used, a code is permanently burned.
- **Universal Multi-Role MFA Support:** Added `enable2FA()` and `disable2FA()` across:
  - Administrators (`AdminUserTrait.php`, `admin.profile.2fa.enable`, `admin.profile.2fa.disable`)
  - Recruiters (`RecruiterProfileTrait.php`, `recruiter.settings.2fa.enable`, `recruiter.settings.2fa.disable`)
  - JobSeekers (`SeekerSettingsTrait.php`, `seeker.settings.2fa.enable`, `seeker.settings.2fa.disable`)
- **Web Login 2FA Dual-Verification:** `AuthController::verify2FA()` now seamlessly supports both 6-digit TOTP codes and single-use emergency backup recovery codes, burning used backup codes from the database upon authentication.
- **Strict Rate Limiting & Replay Prevention:** `verify2FA()` maintains account and IP lockout barriers (5 failed attempts per 15 minutes) and enforces `last_2fa_slice` checks to block token replay attacks within the same 30-second window.
- **Sanitization & Secret Redaction:** Updated `User::sanitize()` and `logActivity()` to strip `two_factor_secret` and `two_factor_recovery_codes`.

---

## Technical Architecture & Implementation

### 1. Cryptographic TOTP & Recovery Code Engine (`app/Core/TwoFactorService.php`)

The platform's 2FA engine operates with zero external dependencies, implementing RFC 6238 TOTP (SHA-1, 30s period, 6 digits) and constant-time HMAC/SHA-256 validation:

```php
/**
 * Generate a set of cryptographically secure one-time backup recovery codes.
 *
 * @param int $count Number of backup codes to generate (default: 8)
 * @return array ['plain' => string[], 'hashed' => string[]]
 */
public static function generateBackupCodes(int $count = 8): array {
    $plain = [];
    $hashed = [];

    for ($i = 0; $i < $count; $i++) {
        $raw = strtoupper(bin2hex(random_bytes(5))); // 10 hex characters
        $formatted = substr($raw, 0, 4) . '-' . substr($raw, 4, 4) . '-' . substr($raw, 8, 2);
        $plain[] = $formatted;
        $hashed[] = hash('sha256', $raw);
    }

    return [
        'plain'  => $plain,
        'hashed' => $hashed,
    ];
}

/**
 * Verify a backup recovery code against a stored list of SHA256 hashed codes.
 * If valid, returns the updated array of remaining hashed codes with the used code removed (burned).
 */
public static function verifyBackupCode(string $code, array|string|null $storedHashedCodes): ?array {
    if (empty($code) || empty($storedHashedCodes)) {
        return null;
    }

    if (is_string($storedHashedCodes)) {
        $decoded = json_decode($storedHashedCodes, true);
        if (!is_array($decoded)) {
            return null;
        }
        $storedHashedCodes = $decoded;
    }

    $normalizedCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (strlen($normalizedCode) < 8) {
        return null;
    }

    $inputHash = hash('sha256', $normalizedCode);

    foreach ($storedHashedCodes as $index => $storedHash) {
        if (hash_equals($storedHash, $inputHash)) {
            // Single-use guarantee: burn the used recovery code
            unset($storedHashedCodes[$index]);
            return array_values($storedHashedCodes);
        }
    }

    return null;
}
```

---

### 2. RESTful API v1 MFA Enforcement (`app/Controllers/Api/v1/AuthApiController.php`)

When an account has `two_factor_enabled = 1`, token issuance requires either a 6-digit TOTP code or a recovery backup code:

```php
// Multi-Factor Authentication (MFA/TOTP) enforcement for API clients
if (!empty($user['two_factor_enabled']) && !empty($user['two_factor_secret'])) {
    $mfaCode = trim((string)($body['totp_code'] ?? $body['code'] ?? $body['otp'] ?? ''));
    if (empty($mfaCode)) {
        $this->respondForbidden('Multi-factor authentication (MFA/TOTP) code is required.', 'MFA_REQUIRED', [
            'mfa_required' => true,
            'mfa_type'     => 'totp',
        ]);
        return;
    }

    $matchedSlice = \TwoFactorService::verifyCodeWithSlice($user['two_factor_secret'], $mfaCode);
    $usedBackup = false;
    $newBackupCodes = null;

    if ($matchedSlice === null && !empty($user['two_factor_recovery_codes'])) {
        $newBackupCodes = \TwoFactorService::verifyBackupCode($mfaCode, $user['two_factor_recovery_codes']);
        if ($newBackupCodes !== null) {
            $usedBackup = true;
        }
    }

    if ($matchedSlice === null && !$usedBackup) {
        $this->respondUnauthorized('Invalid MFA security code or recovery code provided.', 'INVALID_MFA_CODE');
        return;
    }

    if (!$usedBackup && !empty($user['last_2fa_slice']) && $matchedSlice <= (int)$user['last_2fa_slice']) {
        $this->respondUnauthorized('MFA security code has already been used. Please provide a new code.', 'REPLAYED_MFA_CODE');
        return;
    }

    // Update last_2fa_slice or burn backup recovery code
    $apiUpdate = [];
    if (!$usedBackup) {
        $apiUpdate['last_2fa_slice'] = $matchedSlice;
    } else {
        $apiUpdate['two_factor_recovery_codes'] = json_encode($newBackupCodes);
        logActivity('api_2fa_backup_code_used', "API authentication used backup recovery code for user #{$user['id']}");
    }
    $userModel->update($user['id'], $apiUpdate);
}
```

---

### 3. Dual-Mode Web Login 2FA Verification (`app/Controllers/AuthController.php`)

`AuthController::verify2FA()` validates both standard TOTP codes and emergency backup recovery codes with single-use burning:

```php
$code = trim($_POST['totp_code'] ?? '');
$matchedSlice = TwoFactorService::verifyCodeWithSlice($user['two_factor_secret'], $code);
$usedBackupCode = false;
$remainingBackupCodes = null;

if ($matchedSlice === null && !empty($user['two_factor_recovery_codes'])) {
    $remainingBackupCodes = TwoFactorService::verifyBackupCode($code, $user['two_factor_recovery_codes']);
    if ($remainingBackupCodes !== null) {
        $usedBackupCode = true;
    }
}

if ($matchedSlice === null && !$usedBackupCode) {
    // Record failure count and lockout after 5 attempts
    ...
}

if (!$usedBackupCode) {
    // Replay prevention: ensure matched time slice is strictly newer than last used slice
    if (!empty($user['last_2fa_slice']) && $matchedSlice <= (int)$user['last_2fa_slice']) {
        logActivity('2fa_replay_blocked', "Replayed 2FA token blocked for user ID {$pendingUserId}", 'user', (int) $pendingUserId);
        $this->flash('error', 'Security code has already been used. Please wait for a new code.');
        $this->redirect(url('/login/2fa'));
        return;
    }
}
```

---

## Defense Test Verification Matrix (`scratch/test_mfa_defense.php`)

An automated test suite of 34 targeted tests was developed and executed to verify every defensive invariant:

| # | Test Assertion | Expected Behavior | Result |
|---|----------------|-------------------|:------:|
| 1 | Base32 Secret Generation | 16-character valid Base32 string | ✅ PASS |
| 2 | RFC 6238 OTP Auth URI | Generates valid `otpauth://totp/...` URI | ✅ PASS |
| 3 | 6-Digit TOTP Code Generation | Generates 6-digit zero-padded numeric string | ✅ PASS |
| 4 | Valid Code Verification | `TwoFactorService::verifyCode` returns `true` | ✅ PASS |
| 5 | Invalid Code Rejection | `TwoFactorService::verifyCode` returns `false` | ✅ PASS |
| 6 | Slice Resolution | `verifyCodeWithSlice` returns matching time slice | ✅ PASS |
| 7 | Replay Attack Detection | Identical time slice within same window is blocked | ✅ PASS |
| 8 | Clock Skew Window Windowing | Next 30s window permitted after expiration | ✅ PASS |
| 9 | Backup Codes Count | Exactly 8 codes generated | ✅ PASS |
| 10 | Backup Code Format | Adheres to `XXXX-XXXX-XX` format | ✅ PASS |
| 11 | SHA-256 Hashed Storage | Stored array contains SHA-256 hashes | ✅ PASS |
| 12 | Valid Backup Code Verification | Successfully verifies valid recovery code | ✅ PASS |
| 13 | Backup Code Burning | Used code removed from list (7 remaining) | ✅ PASS |
| 14 | Burned Code Reuse Block | Reusing burned backup code returns null | ✅ PASS |
| 15 | Invalid Backup Code Block | Invalid recovery code returns null | ✅ PASS |
| 16 | JSON String Handling | Seamlessly decodes JSON recovery codes array | ✅ PASS |
| 17 | Test User DB Seeding | Created with `two_factor_enabled = 1` | ✅ PASS |
| 18 | Web Login Interception | `login()` detects 2FA and sets pending state | ✅ PASS |
| 19 | Web Login TOTP Verification | `verify2FA()` validates TOTP and obtains slice | ✅ PASS |
| 20 | Web Login Backup Code Support | `verify2FA()` accepts backup code and burns it | ✅ PASS |
| 21 | Database Recovery Code Count | DB row reflects reduced recovery codes | ✅ PASS |
| 22 | API Missing MFA Code Block | Responds `403 Forbidden` (`MFA_REQUIRED`) | ✅ PASS |
| 23 | API Invalid MFA Code Block | Responds `401 Unauthorized` (`INVALID_MFA_CODE`) | ✅ PASS |
| 24 | API Valid TOTP Acceptance | Issues Bearer token on valid TOTP code | ✅ PASS |
| 25 | API Valid Backup Code Acceptance | Issues Bearer token and burns backup code | ✅ PASS |
| 26 | Admin Route: 2FA Enable | `/admin/profile/2fa/enable` registered | ✅ PASS |
| 27 | Admin Route: 2FA Disable | `/admin/profile/2fa/disable` registered | ✅ PASS |
| 28 | Recruiter Route: 2FA Enable | `/recruiter/settings/2fa/enable` registered | ✅ PASS |
| 29 | Recruiter Route: 2FA Disable | `/recruiter/settings/2fa/disable` registered | ✅ PASS |
| 30 | JobSeeker Route: 2FA Enable | `/seeker/settings/2fa/enable` registered | ✅ PASS |
| 31 | JobSeeker Route: 2FA Disable | `/seeker/settings/2fa/disable` registered | ✅ PASS |
| 32 | Entity Sanitization: Secret | `User::sanitize()` strips `two_factor_secret` | ✅ PASS |
| 33 | Entity Sanitization: Backup Codes | `User::sanitize()` strips `two_factor_recovery_codes` | ✅ PASS |
| 34 | Public Identity Preservation | Preserves safe profile fields (`id`, `email`, `full_name`) | ✅ PASS |

**Result: 34 / 34 PASSED (100% Success Rate)**

---

## Full Master Security Regression Results

Following the MFA security hardening, the full master regression suite across all 10 security and API domains was executed:

| Audit Domain | Test Suite Script | Tests Executed | Result |
|---|---|:---:|:---:|
| **Multi-Factor Authentication (MFA)** | `scratch/test_mfa_defense.php` | 34 | ✅ **34 / 34 PASS** (100%) |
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
| **TOTAL VERIFICATION** | **All 11 Automated Defense Suites** | **313** | ✅ **313 / 313 PASS (100%)** |

---

## Maintenance Guidelines & Operational Best Practices

1. **Always Require Password to Disable MFA:** Disabling 2FA must always re-authenticate the user's current password via `User::verifyPassword()`. Never allow disabling MFA via a simple toggle button without password confirmation.
2. **API Clients Must Support MFA Challenge:** Mobile apps and API integrations must handle HTTP 403 `MFA_REQUIRED` envelopes gracefully by prompting the user for their 6-digit authenticator code or recovery backup code and resubmitting with `totp_code`.
3. **Backup Codes Are Single-Use:** Never permit reusing an emergency backup recovery code. When a code is matched, immediately update `two_factor_recovery_codes` in the database to remove that hash.
4. **Mandatory Admin MFA:** In production deployments, administrators should keep `admin_mfa_required` enabled in site settings to prevent administrative access without cryptographic MFA.
