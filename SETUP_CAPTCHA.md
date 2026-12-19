# NexHire Anti-Bot CAPTCHA & Login Security Architecture

**Status:** Implemented, Server-Verified, Fail-Closed  
**Hostinger Compatibility:** Pure PHP 8.x + MySQL/MariaDB + cURL (`file_get_contents` SSL fallback only if `curl_init` is unavailable). No Node.js, Python, Docker, or external services required.

---

## 1. Fake / Client-Only CAPTCHA & Insecure Fallbacks Removed

Every client-only or custom fallback mechanism has been audited and removed:

1. **`app/Core/CaptchaService.php` (`builtin` math challenge removed):** Removed `generateBuiltinChallenge()`, `renderBuiltinChallengeWidget()`, `verifyBuiltinChallenge()`, and all `captcha_payload` math-puzzle generation/verification logic. Only official server-verified **Google reCAPTCHA v2 Checkbox ("I'm not a robot")** and **Cloudflare Turnstile** are supported.
2. **`app/Views/auth/login.php` & `app/Views/auth/admin-login.php`:** Removed duplicate hardcoded `website_hp` fields (now injected once consistently via `CaptchaService::renderWidget()`) and removed legacy `mathInput` JS validation checks. Updated form submit JS to inspect only rendered `.g-recaptcha` / `.cf-turnstile` widgets inside the active form so login is never blocked in JS when keys are unset.
3. **`app/Views/auth/forgot-password.php`:** Removed duplicate manual `website_hp` input; traps are rendered once via `CaptchaService::renderWidget('forgot_password')`.
4. **`app/Views/shared/support_modal.php`:** Removed `captcha_payload` submission fields; added Cloudflare Turnstile (`turnstile.getResponse()`), bot trap forwarding (`website_hp`, `_form_ts`, `_form_sig`, `_form_key`), and post-failure widget reset (`window.nexhireResetCaptchas()`).
5. **`app/Views/admin/security.php` & `app/Controllers/Admin/AdminSystemTrait.php`:** Removed the `"Built-in Cryptographic Server Challenge"` `<option>`, `#builtin_fields` panel, and JS branch; `AdminSystemTrait::updateSecurity()` coerces any unrecognized/tampered `captcha_provider` value to `'recaptcha'`.

---

## 2. Reusable Server-Side Verification Architecture (`app/Core/CaptchaService.php`)

### Core Security Guarantees
- **Single Reusable Service:** `CaptchaService::verify(?string $token, ?string $ip = null)` verifies tokens server-side against:
  - Google reCAPTCHA v2: `https://www.google.com/recaptcha/api/siteverify`
  - Cloudflare Turnstile: `https://challenges.cloudflare.com/turnstile/v0/siteverify`
- **Transport:** Uses PHP `curl_init()` with strict TLS peer/host verification (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`, `CURLOPT_TIMEOUT => 8`, `CURLOPT_CONNECTTIMEOUT => 5`, CA bundle resolution via `writable/cacert.pem`), falling back to `file_get_contents()` SSL stream context only if `curl_init` is absent.
- **Strictly Fail-Closed:** Missing token, empty token, malformed/oversized token (`> 4096` chars or control bytes), invalid secret key, provider timeout/network error, non-200 HTTP response, or `success !== true` always rejects the request.
- **Hostname Verification:** `CaptchaService::isAllowedHostname()` verifies the provider-returned `hostname` against normalized `$_SERVER['HTTP_HOST']`, `$_SERVER['SERVER_NAME']`, and `APP_URL` host (allowing loopback dev equivalence only when `localhost`/`127.0.0.1` is active). Empty or mismatched hostnames are rejected fail-closed.
- **Single-Use Token Replay Defense:** Verified token hashes (`sha256`) are persisted atomically via `Cache` + locked file store (`writable/rate_limits/consumed_captcha_tokens.json`, `LOCK_EX`, 600s TTL) and rejected if submitted more than once.
- **Verified Before Auth/DB Lookups:** Login, admin login, registration, and password reset endpoints validate CSRF, bot traps, and CAPTCHA *before* querying `users` or checking password hashes.
- **Keys Unset / Admin Recovery Behavior:** If provider site/secret keys are not configured (`!CaptchaService::isConfigured()`), CAPTCHA challenges are disabled automatically so admins are never locked out (and no fake checkbox is shown). Both `/admin/dashboard` and `/admin/security` display a clear warning banner, and login endpoints retain strict rate-limiting + 5-attempt DB lockout.
- **Secrets Protection:** Secret keys (`RECAPTCHA_SECRET_KEY`, `TURNSTILE_SECRET_KEY`) are read only server-side via `getSetting()` (explicit Admin DB keys override `.env` fallback; DB secrets are encrypted at rest with `enc:` AES-256-CBC via `encryptSettingSecret()`) and are never sent to HTML, JS, JSON responses, or git.

### Widget Reset on Failed AJAX Submissions
`window.nexhireResetCaptchas()` is defined globally in `app/Views/layouts/auth.php`, `app/Views/layouts/main.php`, and `app/Views/layouts/dashboard.php` and invoked automatically when AJAX forms fail (`public/js/modules/forms.js` & `public/js/modules/forms.min.js`, `support_modal.php`, and `jobs/details.php` apply & report modals).

---

## 3. Protected Forms & Bot Traps Coverage

Every guarded form renders `CaptchaService::renderWidget($formKey)` (which embeds the provider widget + `website_hp` honeypot + HMAC-signed `_form_ts` / `_form_sig` / `_form_key` timing trap) and enforces `CaptchaService::checkBotTraps($formKey, 2)` (>= 2 seconds minimum submit age, <= 4 hours max age) + `CaptchaService::verify()`:

| Endpoint / Flow | View / Widget Key | Controller Guard |
| :--- | :--- | :--- |
| User / Seeker / Recruiter Login (`POST /login`, `/seeker/login`, `/recruiter/login`) | `app/Views/auth/login.php` (`login`) | `AuthController::login()` |
| Admin Login (`POST /admin-login`, `/{admin_login_path}`) | `app/Views/auth/admin-login.php` (`admin_login`) | `AuthController::adminLogin()` |
| Candidate Registration (`POST /register`) | `app/Views/auth/register.php` (`candidate_register`) | `AuthController::register()` |
| Recruiter Onboarding (`POST /register/recruiter/step1`) | `app/Views/auth/register-recruiter.php` (`recruiter_register`) | `RecruiterOnboardingTrait::recruiterStep1Submit()` |
| Forgot Password (`POST /forgot-password`) | `app/Views/auth/forgot-password.php` (`forgot_password`) | `PasswordRecoveryTrait::forgotPassword()` |
| Contact Inquiry (`POST /contact`) | `app/Views/pages/contact.php` (`contact`) | `PageController::contactSubmit()` |
| Job Application (`POST /seeker/apply/{id}`) | `app/Views/jobs/details.php` (`job_apply`) | `SeekerApplicationTrait::applyJob()` |
| Job Abuse Report (`POST /jobs/report`) | `app/Views/jobs/details.php` (`job_report`) | `JobController::reportJob()` |
| Support / Chatbot Ticket (`POST /api/chatbot/ticket`) | `app/Views/shared/support_modal.php` (`support_modal`) | `ChatbotController::ticket()` |
| Blog Comments (`POST /blogs/{slug}/comment`) | `app/Views/pages/blog-detail.php` (`blog_comment`) | `CMSController::addComment()` |
| Company Reviews (`POST /companies/{id}/review`) | `app/Views/pages/company-detail.php` (`company_review`) | `PageController::submitReview()` |
| Community Posts & Replies (`POST /communities/post`, `/communities/reply`) | `app/Views/pages/community-detail.php`, `community-post.php` (`community_post`, `community_reply`) | `CommunityController::createPost()`, `reply()` |

*Note: There is no public newsletter subscription form in the current UI.*

---

## 4. Login Hardening & Audit Visibility

- **DB-Backed Lockout (`app/Models/LoginAttempt.php`):** Reads admin-configurable `max_login_attempts` (default `5`) and `lockout_duration_minutes` (default `15`) via `getSetting()`. Locks identifier at 5 failures and sprays per IP at 2x threshold (`10`).
- **Generic Errors:** Login & lockout failures return non-enumerating generic messages (`"Invalid email or password, or account temporarily locked..."`).
- **Session Hardening (`app/Core/Session.php`):** Enforces `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, plus `session_regenerate_id(true)` and CSRF token regeneration upon login.
- **Admin Visibility:** Failed login attempts (credentials, CAPTCHA failures, bot traps, lockouts) are recorded via `AuditService::logFailedLogin()` into `activity_log` (`action = 'auth.login_failed'`) with timestamp, IP, and identifier, and surfaced in:
  - `/admin/activity-log?filter=security`
  - `/admin/reports?tab=activity`
  - `/admin/security` (recent security events table)

---

## 5. Admin Setup Instructions

### Option A: Google reCAPTCHA v2 Checkbox ("I'm not a robot")
1. Go to Google reCAPTCHA Admin (`https://www.google.com/recaptcha/admin/create`).
2. Select **Challenge (v2)** -> **"I'm not a robot" Checkbox**.
3. Add authorized domains (`localhost`, `127.0.0.1` for local testing, and your production domain such as `yourdomain.com`).
4. Copy the **Site Key** and **Secret Key**:
   - **Recommended (`.env`):** Set `RECAPTCHA_SITE_KEY=...` and `RECAPTCHA_SECRET_KEY=...` in `.env` (leave out of git).
   - **Or via Admin UI:** Open `/admin/security`, ensure **Enable CAPTCHA Bot Challenge = Enabled**, select **Google reCAPTCHA v2 Checkbox**, paste the keys, and click **Save Security Settings**.

### Option B: Cloudflare Turnstile
1. Open Cloudflare Dashboard -> **Turnstile** -> **Add Widget**.
2. Add your domain(s) and choose **Managed** or **Non-interactive / Checkbox** mode.
3. Copy the **Site Key** and **Secret Key** into `.env` (`TURNSTILE_SITE_KEY`, `TURNSTILE_SECRET_KEY`) or `/admin/security` and set **Active CAPTCHA Provider = Cloudflare Turnstile**.

---

## 6. Verification Summary (`scratch/qa_attacker_matrix.php`)

Executed against `http://localhost:8000` and `nexhire_db`: **46 / 46 PASS, FAIL = 0**.

- **Unit & Provider Integration (`recaptcha` & `turnstile`):** Verified `(a)` empty token rejected, `(b)` fake token rejected by real Google & Cloudflare endpoints, `(c)` single-use token replay rejected, `(d)` provider unreachable/timeout mock fail-closed, `(e)` `invalid-input-secret` rejected without secret leakage, `(f)` wrong/empty hostname rejected fail-closed, `(g)` valid verification + hostname accepted once, `(i)` honeypot, <2s speed, missing timestamp, tampered HMAC, cross-form key mismatch, and >4h expired timestamps all rejected.
- **Live HTTP Attacker Checks:** Confirmed fail-closed rejections on `/login`, `/admin-login`, `/register`, `/register/recruiter/step1`, `/forgot-password`, `/contact`, `/api/chatbot/ticket`, `/seeker/apply/{id}`, and `/jobs/report`. Confirmed `RECAPTCHA_SECRET_KEY` and `TURNSTILE_SECRET_KEY` never appear in HTML responses.
- **Keys Unset Mode:** Verified with keys temporarily removed that no fake widget renders, admin can still log in cleanly, session cookies set `HttpOnly` + `SameSite=Lax` with ID regeneration, warning banners appear on `/admin/dashboard` & `/admin/security`, and 5 wrong passwords lock out the 6th attempt in `login_attempts`.
- **Browser Check Limitation:** Headless Chrome verification via `browser` subagent could not connect because Chrome remote debugging (`DevToolsActivePort`) was unavailable on the host OS; HTML/DOM output, script tags, and HTTP behavior were verified via live HTTP cURL responses.

---

## 7. Admin Panel API Key Precedence & Encrypted Storage (Addendum)

- **Admin Panel Overrides `.env`:** `getSetting()` in `app/Core/helpers.php` now resolves explicit non-empty DB values saved via `/admin/security` **first**, and falls back to `.env` (`RECAPTCHA_*`, `TURNSTILE_*`) only when Admin DB overrides are empty/cleared.
- **At-Rest Secret Encryption:** Secret keys (`recaptcha_secret_key`, `turnstile_secret_key`, etc.) entered in Admin Panel are encrypted with `encryptSettingSecret()` (`enc:` + AES-256-CBC via `APP_KEY`) before storing in `site_settings` and transparently decrypted server-side by `decryptSettingSecret()`.
- **Source Indicators & One-Click Reset:** `/admin/security` renders one-click provider cards (`card_provider_recaptcha` / `card_provider_turnstile`) displaying whether keys are active from **Admin DB Keys**, **.env Keys Active**, or **Keys Not Set**, along with checkboxes (`clear_recaptcha_keys` / `clear_turnstile_keys`) to clear stored DB keys.
- **Live Verification (`qa_dynamic_and_admin_captcha.php`):** Confirmed **15 / 15 PASS, FAIL = 0** (covering live DB overrides, `enc:` encryption, zero secret leakage, masked admin placeholders, and 1-click Turnstile/reCAPTCHA switching across `/login`, `/admin-login`, `/register`, `/register/recruiter`, `/forgot-password`, and `/contact`).
