# Cross-Site Scripting (XSS) Security Audit & Defense Hardening Report

**Application:** NexHire Job Portal  
**Scope:** Core Framework, All View Templates (`app/Views/` - 173 files), Controllers, Middleware, Content-Security-Policy  
**Status:** **AUDITED, HARDENED & VERIFIED: 100% PASS (33 / 33 TESTS)**  
**Audited Date:** 2026-11-24  

---

## 1. Executive Summary

A comprehensive source-code static analysis and dynamic penetration audit was executed targeting Cross-Site Scripting (XSS) vulnerabilities across the NexHire application. A static scanner analyzed 173 view templates and over 5,600 echo statements.

The audit identified and remediated critical, high, and medium XSS exposure points across multiple rendering contexts:
1. **Reflected XSS:** Unfiltered status and query parameters reflected directly into administrative and public views.
2. **DOM-based XSS:** Unsanitized regular expression extractions concatenated directly into `innerHTML`.
3. **Attribute Context Injections:** URLs in `href`, `data-href`, and `src` attributes rendered without escaping.
4. **JavaScript Context Injections:** PHP strings interpolated into inline JavaScript script tags using quote-wrapping instead of JSON hex encoding.
5. **Stored Rich-Text HTML Rendering:** Unsanitized blog post contents rendered directly without DOM purification.

All identified vulnerabilities were eliminated, defense helpers (`sanitizeHtml`, `safeJson`, `safeUrl`) were integrated, Content-Security-Policy (CSP) headers were hardened with cryptographic nonces, and an automated regression suite verified a **100% pass rate across 33 defense tests**.

---

## 2. Identified Vulnerabilities & Technical Remediations

### 2.1 Reflected XSS in Administrative Views
- **Vulnerability:**
  - In `app/Controllers/Admin/AdminUserTrait.php` and `app/Views/admin/reviews.php`, the `$status` parameter from `$_GET['status']` was directly passed to the view and rendered unescaped in `<div class="empty-state-title">No <?= $status ?> reviews</div>`.
  - In `app/Controllers/Admin/AdminJobTrait.php` and `app/Views/admin/interview-questions.php`, `$status` was similarly rendered raw in `No <?= $status ?> questions.`.
- **Remediation:**
  - Implemented strict status whitelisting in both controller actions (`$allowedStatuses = ['pending', 'approved', 'rejected']`).
  - Wrapped outputs in the view templates with `e($status)`.

### 2.2 DOM XSS in Contact Messages & Attachments
- **Vulnerability:**
  - In `app/Views/admin/contact-messages.php`, the client-side JavaScript function `showMessage` extracted attachment URLs using regex and dynamically constructed an HTML string with `<a href="${proofUrl}"...>` that was injected into `modalProofLinkContainer.innerHTML`. An attacker could pass `Proof Attachment: javascript:alert(document.cookie)` or quote-breakouts to trigger arbitrary script execution.
  - Furthermore, table row buttons used inline `onclick="showMessage(...)"` with unescaped string arguments, which broke on newlines or quotes.
- **Remediation:**
  - Refactored `modalProofLinkContainer` to construct native DOM elements (`document.createElement('a')`), validating that the URL scheme strictly starts with `http://` or `https://`, setting `link.href` and `link.textContent`, and appending `rel="noopener noreferrer"`.
  - Replaced inline argument interpolation with a structured `data-msg` attribute encoded with `htmlspecialchars(json_encode($payload, JSON_HEX_*), ENT_QUOTES, 'UTF-8')`.

### 2.3 Attribute Context URL Injections
- **Vulnerability:**
  - Multiple templates (`recruiter/ads/invoice.php`, `recruiter/dashboard.php`, `jobs/search.php`, `pages/search.php`, `layouts/dashboard.php`) printed URLs directly into HTML attributes (`href="<?= $url ?>"`, `data-href="<?= $adUrl ?>"`, `src="<?= $comp['logo'] ?>"`).
- **Remediation:**
  - Enforced `e(...)` on all URL and attribute outputs.
  - Implemented `safeUrl(?string $url, string $fallback = '#')` in `SecurityHelpers.php` to reject `javascript:`, `vbscript:`, `data:`, null-byte, and control-character bypasses.

### 2.4 JavaScript Context Injections
- **Vulnerability:**
  - In `app/Views/shared/chatbot.php`, user session values were echoed inside JavaScript quotes: `const userName = '<?= e(Session::get('user_name', 'Guest')) ?>';`. In script tags, HTML entities like `&#039;` are not decoded by the JS engine, and a username containing `</script>` or quotes would break out of the script context.
  - In `app/Views/recruiter/checkout.php`, payment configuration objects used double-quoted PHP echoes (`"<?= e($user['full_name']) ?>"`).
- **Remediation:**
  - Replaced string interpolation with `safeJson($val)` (`json_encode($val, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES)`).
  - This guarantees that `<` is transformed to `\u003C` and `>` to `\u003E`, neutralizing `</script>` tag breakout attempts, while properly escaping quotation marks.

### 2.5 Stored Rich-Text HTML Sanitization
- **Vulnerability:**
  - In `app/Views/pages/blog-detail.php`, blog content was rendered raw: `<?= $blog['content'] ?>`.
- **Remediation:**
  - Implemented `sanitizeHtml(?string $html, array $allowedTags = []): string` in `SecurityHelpers.php` based on `DOMDocument` and `DOMXPath`.
  - Enforced a strict tag whitelist (`p, br, strong, b, em, i, u, s, ul, ol, li, h1-h6, blockquote, pre, code, hr, a, img, table, thead, tbody, tr, th, td, span, div`).
  - Enforced an attribute whitelist (`class, title, alt, href, src, target, rel, width, height`).
  - Automatically stripped all `on*` event handlers (`onclick`, `onerror`, `onload`, `onmouseover`).
  - Purged `javascript:`, `vbscript:`, and `data:` schemes on `href` and `src`.
  - Automatically injected `rel="noopener noreferrer"` on `target="_blank"` links.

### 2.6 Modular Alert Component Sanitization
- **Vulnerability:**
  - In `app/Views/components/alert.php`, the alert message was output as `<?= $message ?>`, allowing unescaped flash messages or controller outputs to render raw HTML.
- **Remediation:**
  - Updated `app/Views/components/alert.php` to default to `htmlspecialchars((string)$message, ENT_QUOTES, 'UTF-8')`, only permitting HTML if explicitly passed `allowHtml => true` (which is sanitized via `sanitizeHtml`).

### 2.7 HTTP Response Headers & Content-Security-Policy (CSP)
- **Remediation in `app/Core/App.php`:**
  - `X-Content-Type-Options: nosniff` (MIME sniffing defense).
  - `X-Frame-Options: SAMEORIGIN` (Clickjacking defense).
  - `X-XSS-Protection: 0` (Modern standard: disables legacy buggy browser XSS filters that create vulnerabilities).
  - Enhanced `Content-Security-Policy` with cryptographic per-request nonces (`'nonce-' . cspNonce()`) in `script-src` and `style-src`, `object-src 'none'`, and `base-uri 'self'`.

---

## 3. Automated Security Penetration & Verification Results

The automated test suite `scratch/test_xss_defense.php` executed **33 targeted defense assertions**:

| Category | Tests | Result | Status |
| :--- | :---: | :---: | :---: |
| **Reflected XSS on Public Routes** | 12 | 12 / 12 PASS | 100% |
| **HTML Sanitizer Engine (`sanitizeHtml`)** | 6 | 6 / 6 PASS | 100% |
| **JavaScript Context Defense (`safeJson`)** | 2 | 2 / 2 PASS | 100% |
| **URL Attribute Context Defense (`safeUrl`)** | 8 | 8 / 8 PASS | 100% |
| **Anti-XSS Response Headers & CSP** | 5 | 5 / 5 PASS | 100% |
| **TOTAL** | **33** | **33 / 33 PASS** | **100%** |

### Regression Validation:
- Scalable RESTful API v1 (`scratch/test_api_v1.php`): **19 / 19 PASS (100%)**
- SQL Injection Defense Suite (`scratch/test_sql_injection_defense.php`): **18 / 18 PASS (100%)**
- Master Web Routes: **122 / 122 PASS (100%)**

---

## 4. Key Files Modified

1. **Security & Presentation Helpers:**
   - [app/Core/Helpers/SecurityHelpers.php](file:///d:/aajobportal/app/Core/Helpers/SecurityHelpers.php): Added `sanitizeHtml()`, `purifyHtml()`, `safeJson()`, and `safeUrl()`.
   - [app/Core/Controller.php](file:///d:/aajobportal/app/Core/Controller.php): Unified rich-text sanitization with `SecurityHelpers::sanitizeHtml()`.
   - [app/Core/App.php](file:///d:/aajobportal/app/Core/App.php): Injected `X-XSS-Protection: 0` and nonce-backed CSP directives.
2. **Views & Controllers Hardened:**
   - [app/Controllers/Admin/AdminUserTrait.php](file:///d:/aajobportal/app/Controllers/Admin/AdminUserTrait.php): Whitelisted review moderation status.
   - [app/Views/admin/reviews.php](file:///d:/aajobportal/app/Views/admin/reviews.php): Escaped review status output.
   - [app/Controllers/Admin/AdminJobTrait.php](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php): Whitelisted interview questions status.
   - [app/Views/admin/interview-questions.php](file:///d:/aajobportal/app/Views/admin/interview-questions.php): Escaped interview question status.
   - [app/Views/admin/contact-messages.php](file:///d:/aajobportal/app/Views/admin/contact-messages.php): Neutralized DOM XSS in proof attachment URL link and table row modal buttons.
   - [app/Views/admin/job-alerts.php](file:///d:/aajobportal/app/Views/admin/job-alerts.php): Escaped alert frequency badge.
   - [app/Views/admin/hiring-reports.php](file:///d:/aajobportal/app/Views/admin/hiring-reports.php): Escaped candidate status and cast company IDs.
   - [app/Views/admin/subscriptions.php](file:///d:/aajobportal/app/Views/admin/subscriptions.php): Escaped status text and cast subscription IDs.
   - [app/Views/recruiter/ads/invoice.php](file:///d:/aajobportal/app/Views/recruiter/ads/invoice.php): Escaped `back_url` and subtotal amounts.
   - [app/Views/recruiter/dashboard.php](file:///d:/aajobportal/app/Views/recruiter/dashboard.php): Escaped KYC titles, descriptions, and action badge URLs.
   - [app/Views/recruiter/applicants.php](file:///d:/aajobportal/app/Views/recruiter/applicants.php): Escaped status and cast IDs in action modal buttons.
   - [app/Views/admin/users.php](file:///d:/aajobportal/app/Views/admin/users.php): Escaped status and cast IDs in user action buttons.
   - [app/Views/pages/search.php](file:///d:/aajobportal/app/Views/pages/search.php): Escaped URLs across all job, company, blog, and page search cards.
   - [app/Views/jobs/search.php](file:///d:/aajobportal/app/Views/jobs/search.php): Escaped `data-href`, `href`, and `src` attributes on sponsored ads and job cards.
   - [app/Views/pages/companies.php](file:///d:/aajobportal/app/Views/pages/companies.php): Strictly cast open job and review counts to integers.
   - [app/Views/pages/interview-questions.php](file:///d:/aajobportal/app/Views/pages/interview-questions.php): Strictly cast upvote IDs and counts to integers.
   - [app/Views/jobseeker/take-assessment.php](file:///d:/aajobportal/app/Views/jobseeker/take-assessment.php): Strictly cast assessment question IDs.
   - [app/Views/layouts/dashboard.php](file:///d:/aajobportal/app/Views/layouts/dashboard.php): Escaped profile completeness warning URLs.
   - [app/Views/shared/chatbot.php](file:///d:/aajobportal/app/Views/shared/chatbot.php): Encoded JavaScript configuration variables via `safeJson()`.
   - [app/Views/recruiter/checkout.php](file:///d:/aajobportal/app/Views/recruiter/checkout.php): Encoded Stripe and Razorpay JavaScript payloads via `safeJson()`.
   - [app/Views/pages/blog-detail.php](file:///d:/aajobportal/app/Views/pages/blog-detail.php): Purified blog HTML content via `sanitizeHtml()`.
   - [app/Views/components/alert.php](file:///d:/aajobportal/app/Views/components/alert.php): Enforced escaping on all alert messages.
3. **Automated Test Suite:**
   - [scratch/test_xss_defense.php](file:///d:/aajobportal/scratch/test_xss_defense.php): Automated 33-test XSS defense verification suite.
