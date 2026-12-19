# NexHire — Complete Architecture Map & Technical Blueprint

**Document Version:** 1.0.0  
**Audit Date:** 2026-11-16  
**Framework:** Custom Lightweight PHP MVC Engine (PHP 8.2+)  
**Repository Working Directory:** `d:\aajobportal`

---

## 1. Top-Level Directory Structure Map

```text
d:\aajobportal/
├── .agents/                    # Workspace agent guidelines (AGENTS.md)
├── app/                        # Primary application source code
│   ├── Config/                 # Application configuration & routes
│   │   ├── lang/en/            # English locale language strings
│   │   ├── routes/             # Modular route definitions (admin, api, auth, public, recruiter, seeker)
│   │   ├── constants.php       # Global constants, paths, security defaults
│   │   ├── database.php        # PDO connection singleton & DB constants
│   │   └── routes.php          # Master route aggregator
│   ├── Controllers/            # HTTP Request Controllers
│   │   ├── Admin/              # Modular Admin Traits (Billing, CMS, Job, System, User)
│   │   ├── Auth/               # Auth Traits (Onboarding, Password Recovery)
│   │   ├── JobSeeker/          # Seeker Traits (Application, Settings)
│   │   ├── Recruiter/          # Recruiter Traits (Ads, Applicant, Billing, Job, Profile)
│   │   └── *.php               # 19 Top-level Domain Controllers
│   ├── Core/                   # Foundational framework engine
│   │   ├── Helpers/            # Domain helpers (AiHelpers, SecurityHelpers, ViewHelpers)
│   │   ├── App.php             # Front controller bootstrap & security headers
│   │   ├── BackupManager.php   # Database streaming backup and restore engine
│   │   ├── Cache.php           # In-memory & file-based caching driver
│   │   ├── CaptchaService.php  # Turnstile / reCAPTCHA / Cryptographic token verifier
│   │   ├── Container.php       # Simple dependency resolution container
│   │   ├── Controller.php      # Base Controller (auth, CSRF, XSS sanitization, PJAX)
│   │   ├── HostingerCronService.php # Hostinger unified background scheduler
│   │   ├── JobAlertService.php # Keyword/location alert matching engine
│   │   ├── JobScraper.php      # Lever / Greenhouse / RSS / HTML scraper engine
│   │   ├── Lang.php            # Localization manager
│   │   ├── LocationService.php # Indian geographic hierarchy resolver
│   │   ├── Mailer.php          # PHPMailer SMTP client & queue worker
│   │   ├── Model.php           # Base PDO Active Record / Query Builder
│   │   ├── RateLimiter.php     # IP / Redis / File-based rate limiter
│   │   ├── RedisClient.php     # Redis client wrapper
│   │   ├── Router.php          # HTTP router & middleware pipeline
│   │   ├── Session.php         # Session management, flash messages, CSRF
│   │   ├── TwoFactorService.php# RFC 6238 TOTP 2FA engine
│   │   ├── Validator.php       # Form input validator
│   │   └── helpers.php         # Core utility functions
│   ├── Models/                 # Database Active Record Models (User, Job, Profile, etc.)
│   ├── Services/               # 20 Domain Business Services (AdMarketplace, Kyc, AI, etc.)
│   └── Views/                  # PHP Presentation Views & Layouts
│       ├── admin/              # Admin dashboard, user, job, CMS, and setting views
│       ├── auth/               # Login, register, 2FA, OTP verify, password reset
│       ├── components/         # Reusable UI widgets (modals, cards)
│       ├── errors/             # 403, 404, 500 error templates
│       ├── interview/          # WebRTC video room interface
│       ├── jobs/               # Public job listing and detail cards
│       ├── jobseeker/          # Candidate profile, application, resume views
│       ├── layouts/            # main.php, auth.php, dashboard.php
│       ├── notifications/      # Real-time notifications inbox
│       ├── pages/              # Static pages (about, privacy, terms, faqs)
│       ├── recruiter/          # Employer pipeline, applicant, and ads views
│       └── shared/             # Chat inbox and shared components
├── database/                   # Database migrations, seeders, and SQL schemas
│   ├── archive/                # Deprecated SQL snippets
│   ├── migrations/             # 22 Date-stamped + 32 legacy migrations
│   ├── seeds/                  # India geographic locations seeds (states, districts, talukas)
│   ├── migrate.php             # Unified migration runner
│   ├── schema.sql              # Master authoritative database schema (94 tables)
│   └── verify_schema.php       # Schema verification diagnostic
├── hostinger_live/             # DUPLICATE SNAPSHOT: Redundant archive of the application
├── information/                # Project documentation (locally_run_project.md)
├── node_modules/               # Node dependencies for Playwright testing
├── playwright-report/          # Generated Playwright test reports
├── public/                     # Public web root (DocumentRoot)
│   ├── css/                    # Stylesheets
│   ├── images/                 # Static illustrations and placeholders
│   ├── js/                     # Client-side JavaScript libraries and PJAX engine
│   ├── location/               # Offline JSON geographic files
│   ├── uploads/                # Public uploads (avatars, company logos, blogs, ads)
│   │   └── resumes/            # Web-blocked legacy resume directory (.htaccess blocked)
│   ├── .htaccess               # Apache public rewrite rules, cache headers, MIME security
│   ├── hostinger_check.php     # Server health diagnostic
│   ├── index.php               # Application single entry point
│   └── robots.txt              # Search engine crawler policies
├── scratch/                    # Historical test/audit scripts & temporary tokens
├── test-results/               # Playwright visual regression screenshots
├── tests/                      # Automated Test Suite
│   ├── a11y/                   # Accessibility audit tests (Axe Core)
│   ├── backend/                # 68 PHP integration, security, and E2E test suites
│   ├── e2e/                    # Playwright browser end-to-end journey tests
│   └── visual/                 # Multi-viewport responsive visual regression tests
├── vendor/                     # Composer third-party dependencies (PHPMailer)
├── version/                    # Official release archive (`nexhire_version_2.2.4.zip`)
├── vertion/                    # DUPLICATE TYPO DIRECTORY: Duplicate zip archive
├── writable/                   # Private writable application storage
│   ├── backups/                # Database SQL backups (.sql, .sql.gz)
│   ├── cache/                  # Lock files, menu cache, cron schedule
│   ├── logs/                   # error.log and exception traces
│   ├── rate_limits/            # File-based rate limit tokens
│   └── uploads/                # SECURE PRIVATE STORAGE: Resumes, KYC documents, proofs
├── .cursorrules                # Editor agent configuration
├── .env                        # Active environment configuration
├── .env.example                # Configuration template
├── .gitignore                  # Git repository exclusion rules
├── .htaccess                   # Root web-server directory protection rules
├── build_hostinger_zip.php     # Hostinger deployment packager
├── composer.json               # PHP dependency specification & PSR-4 autoload rules
├── cron_hostinger.php          # Master CLI cron runner
├── cron_hostinger.zip          # 33MB Stray zip archive
├── package.json                # Node/Playwright configuration
├── playwright.config.ts        # Playwright test configuration
└── run_all_tests.php           # Subprocess test runner across 54 suites
```

---

## 2. Duplicate Application Directories Audit

During our codebase inspection, several non-canonical or duplicate directories were identified:

### 2.1 `hostinger_live/` (Confirmed Duplicate)
- **Status:** Complete snapshot duplicate of `d:\aajobportal`.
- **Contents:** Contains copies of `app/`, `database/`, `public/`, `tests/`, `vendor/`, `writable/`, `.env`, and deployment zips (`nexhire_deploy.zip`, `nexhire_hostinger_deployment.zip`).
- **Purpose:** Created as a staging or extraction directory prior to packaging for Hostinger.
- **Risk:** Modifying code in `app/` without updating `hostinger_live/` leads to version skew. Contains live `.env` files with API keys and secrets. Not ignored in root `.gitignore`.

### 2.2 `vertion/` (Confirmed Typographical Duplicate)
- **Status:** Accidental misspelling of `version/`.
- **Contents:** Contains `nexhire_version_2.2.4.zip` (1,981,798 bytes), exactly identical to `version/nexhire_version_2.2.4.zip`.
- **Purpose:** Duplicate resulting from a typographical error during release packaging.

### 2.3 `scratch/` (Development Artifact Directory)
- **Status:** Contains over 100 historical test, audit, and benchmark scripts from prior development cycles.
- **Risk:** Contains files with sensitive runtime data such as `scratch/dev_otps.json` (active OTPs in plaintext) and `scratch/admin_cookie.txt` (curl cookie storage).

---

## 3. High-Level Architectural Flow

```mermaid
flowchart TD
    Client["Browser / Mobile Client"]
    WebRoot["Public Webroot (public/index.php)"]
    Htaccess["Apache (.htaccess) Security & Rewrites"]
    
    subgraph CoreEngine ["Framework Core (app/Core)"]
        Bootstrap["App Bootstrap (app/Core/App.php)"]
        SecHeaders["Security Headers & CSP Nonce"]
        SessionMgr["Session & 2FA State (Session.php)"]
        Router["Router & Middleware Pipeline (Router.php)"]
    end
    
    subgraph Middlewares ["Middleware Pipeline"]
        AuthMW["auth: Active Session Check"]
        RoleMW["role: RBAC Enforcement"]
        CsrfMW["csrf: Token Verification"]
        ThrottleMW["throttle: Rate Limiter"]
    end
    
    subgraph ControllerLayer ["Domain Controllers (app/Controllers)"]
        PublicCtrl["Public / Guest (PageController, JobController)"]
        AuthCtrl["Auth (AuthController, 2FA, OTP)"]
        SeekerCtrl["Job Seeker (JobSeekerController, Profile)"]
        RecruiterCtrl["Recruiter (RecruiterController, Pipeline)"]
        AdminCtrl["Admin (AdminController, Scopes, Maintenance)"]
        ApiCtrl["Webhooks & APIs (PaymentWebhook, Location)"]
    end
    
    subgraph ServiceLayer ["Domain Services (app/Services)"]
        KycSvc["KycService"]
        AdSvc["AdMarketplaceService"]
        AISvc["ResumeParser / AIGenerationService"]
        SubSvc["RecruiterSubscriptionService"]
        MailSvc["Mailer & Queue Worker"]
    end
    
    subgraph StorageLayer ["Persistence & Storage"]
        DB[(MySQL Database - 94 Tables)]
        PrivateStorage["Private Storage (writable/uploads/)"]
        PublicStorage["Public Storage (public/uploads/)"]
        CacheStore["Cache & Locks (writable/cache/)"]
    end

    Client -->|HTTP Request| Htaccess
    Htaccess --> WebRoot
    WebRoot --> Bootstrap
    Bootstrap --> SecHeaders
    Bootstrap --> SessionMgr
    Bootstrap --> Router
    Router --> Middlewares
    Middlewares --> ControllerLayer
    ControllerLayer --> ServiceLayer
    ControllerLayer --> DB
    ServiceLayer --> DB
    ServiceLayer --> PrivateStorage
    ServiceLayer --> PublicStorage
    ServiceLayer --> CacheStore
```

---

## 4. Routing Architecture & Modular Aggregator

Routing is handled by `app/Core/Router.php`, which parses clean URLs and matches them against parameterized patterns (e.g., `/jobs/{slug}`, `/admin/users/{id}`).

The router is configured via `app/Config/routes.php`, which aggregates domain route modules:

1. **`app/Config/routes/public.php`:**
   - Landing pages: `/`, `/about`, `/contact`, `/terms`, `/privacy`, `/faqs`.
   - Public job browsing: `/jobs`, `/jobs/{slug}`, `/companies`, `/companies/{slug}`.
   - Public career tools: `/tools/resume-checker`, `/tools/salary-calculator`.
   - Protected document/resume proxy downloads: `/resume/download/{filename}`, `/document/download/{folder}/{file}`.
   - Web cron trigger: `/cron/run`.

2. **`app/Config/routes/auth.php`:**
   - Authentication: `/login`, `/admin-login`, `/register`, `/logout`.
   - Two-factor verification: `/auth/2fa`, `/auth/2fa/verify`.
   - Account verification & password recovery: `/verify-otp`, `/resend-otp`, `/forgot-password`, `/reset-password`.

3. **`app/Config/routes/seeker.php`:**
   - Candidate dashboard & profiles: `/seeker/dashboard`, `/seeker/profile`, `/seeker/settings`.
   - Applications & interviews: `/seeker/applications`, `/seeker/interviews`.
   - AI tools: `/seeker/resume-builder`, `/seeker/ai-tools/tailor-resume`.
   - Skill assessments: `/seeker/assessments`, `/seeker/assessments/{id}/take`.

4. **`app/Config/routes/recruiter.php`:**
   - Recruiter dashboard & company: `/recruiter/dashboard`, `/recruiter/company`, `/recruiter/approval`.
   - Vacancy & candidate pipeline: `/recruiter/jobs/create`, `/recruiter/jobs/{id}/applicants`.
   - Talent search & unlock: `/recruiter/candidates`, `/recruiter/talent-search`.
   - Subscriptions & ads: `/recruiter/pricing`, `/recruiter/checkout`, `/recruiter/ads`.

5. **`app/Config/routes/admin.php`:**
   - Control center: `/admin/dashboard`, `/admin/users`, `/admin/jobs`, `/admin/companies`.
   - Safety & moderation: `/admin/fraud-reports`, `/admin/verification/request-changes`.
   - System maintenance & backups: `/admin/settings`, `/admin/maintenance`, `/admin/updates`.
   - Content management: `/admin/cms/blogs`, `/admin/cms/faqs`, `/admin/menus`.

6. **`app/Config/routes/api.php`:**
   - Location cascading dropdowns: `/api/states`, `/api/districts`, `/api/talukas`, `/api/villages`, `/api/pincode/{code}`.
   - Real-time SSE notifications & sync: `/api/realtime/stream`, `/api/realtime/sync`.
   - Cryptographic payment webhooks: `/webhook/stripe`, `/webhook/razorpay`.
   - AI Chatbot endpoints: `/api/chatbot/message`, `/api/chatbot/feedback`, `/api/chatbot/ticket`.

---

## 5. Middleware Pipeline Execution Order

When a request matches a route, the router executes attached middleware in sequential order before invoking the controller method:

```mermaid
flowchart LR
    Request["Incoming Route Match"] --> MW_Throttle["throttle / rate_limit"]
    MW_Throttle --> MW_Csrf["csrf (POST only)"]
    MW_Csrf --> MW_Auth["auth: Session Verified"]
    MW_Auth --> MW_Role["role: Allowed Roles"]
    MW_Role --> Controller["Controller Action"]
```

1. **`throttle:limit,window`:** Resolves client IP (handling Cloudflare and proxies) and tracks requests in Redis, APCu, or file locks. Returns `429 Too Many Requests` on breach.
2. **`csrf`:** On POST requests, verifies `_csrf_token` against `$_SESSION['_csrf_token']` using `hash_equals()`. Returns `419 Page Expired` on mismatch.
3. **`auth`:** Ensures `Session::isLoggedIn() === true`. Redirects guests to `/login` (or `/admin-login` if an admin URI was requested) and preserves `intended_url`.
4. **`role:role1,role2`:** Validates that the active session's `user_role` exists in the allowed argument list. Returns `403 Access Denied` on mismatch.

---

## 6. Controller Composition & Trait Architecture

To avoid monolithic controllers while preserving route stability, complex controllers compose modular traits:

```text
AdminController (extends Controller)
  ├── AdminJobTrait       (Job approvals, rejections, scrapers, bulk imports)
  ├── AdminUserTrait      (User lifecycle, company KYC moderation, fraud reports)
  ├── AdminBillingTrait   (Plans, coupons, refunds, transaction records)
  ├── AdminSystemTrait    (System settings, backups, migrations, media library)
  └── AdminCmsTrait       (Blog publishing, FAQ management, menus, categories)

RecruiterController (extends Controller)
  ├── RecruiterJobTrait       (Job posting, edits, status toggles, screening questions)
  ├── RecruiterApplicantTrait (Recruitment pipeline, resume downloads, status changes)
  ├── RecruiterBillingTrait   (Pricing plans, checkout, Razorpay/Stripe verification)
  ├── RecruiterProfileTrait   (Company profile, KYC documents, 2FA settings)
  └── RecruiterAdsTrait       (Ad campaigns, placements, creative banner uploads)

JobSeekerController (extends Controller)
  ├── SeekerApplicationTrait  (Apply flow, screening answers, withdraw, interviews)
  └── SeekerSettingsTrait     (Account settings, job alerts, blocked companies, 2FA)

AuthController (extends Controller)
  ├── RecruiterOnboardingTrait (Multi-step employer onboarding, profile creation)
  └── PasswordRecoveryTrait    (Forgot password, OTP validation, password resets)
```

> [!NOTE]
> Standalone controller classes `AdminBillingController.php`, `AdminCmsController.php`, `AdminJobController.php`, `AdminSystemController.php`, and `AdminUserController.php` exist in `app/Controllers/` purely to satisfy architecture tests. In production runtime, `app/Config/routes/admin.php` dispatches all admin requests through `AdminController`.

---

## 7. Model Layer & Data Access Pattern

Database interactions follow an **Active Record / Data Mapper hybrid** via `app/Core/Model.php`:
- Every model defines `$table`, `$primaryKey`, and `$fillable` column arrays.
- `Model::create(array $data)` filters input against `$fillable`, preventing mass-assignment vulnerabilities.
- Native PDO with real prepared statements (`PDO::ATTR_EMULATE_PREPARES => false`) is enforced globally.
- Primary models:
  - `User.php`: Authentication, roles, password hashing, session versioning, email/mobile verification status.
  - `Job.php`: Vacancy listings, location relationships, search queries, view counters.
  - `Profile.php`: Seeker profile completeness, education, experience, skills, certifications.
  - `Company.php`: Employer profile, verification status, KYC documents, reviews.
  - `Application.php`: Application status state machine, applicant questions, resumes.
  - `OTP.php`: Encrypted OTP generation, attempts capping, and expiration.
  - `LoginAttempt.php`: IP and identifier brute-force lockout tracking.

---

## 8. Service Layer Architecture

Domain services in `app/Services/` encapsulate reusable, side-effect-heavy business logic:

1. **`KycService.php`:** Manages recruiter KYC verification status, document reviews, status cascade (auto-pausing jobs when KYC is rejected).
2. **`AdMarketplaceService.php`:** Manages advertising inventory, booking slots, date collision checking, impression analytics, and auto-approval rules.
3. **`AdTargetingService.php`:** Selects active, paid banner advertisements matching the candidate's current state, district, or category.
4. **`ResumeParserService.php`:** Multi-pass resume parser (Gemini API OCR & structured JSON parsing with fallback regular expression extraction).
5. **`AIGenerationService.php`:** Prompt generation for cover letters, job descriptions, and interview preparation questions.
6. **`RecruiterSubscriptionService.php`:** Evaluates active subscription quotas, remaining job posts, resume views, and free trial claims.
7. **`InterviewService.php`:** Manages WebRTC interview schedules, tokens, video room presence, and structured feedback records.
8. **`FraudReportService.php`:** Investigates flagged jobs and companies; enforces platform suspensions.
9. **`FileManager.php` / `FileUploadService.php`:** Validates upload MIME types via `finfo`, enforces size caps, converts images to WebP via GD, and routes sensitive documents outside the webroot.
10. **`AdminScopeService.php`:** Restricts admin access based on admin role tier (`super_admin`, `finance_admin`, `compliance_admin`, `support_admin`, `tenant_admin`).
11. **`TrustSafetyScanner.php`:** Scans incoming chat messages and job posts for prohibited off-platform contact attempts (scam defense).
12. **`JobIngestionService.php`:** Normalizes scraped external job listings into the internal database schema.

---

## 9. Inter-Module Dependency Graph

```mermaid
graph TD
    AuthModule["Authentication & RBAC"] --> SeekerModule["Job Seeker Profile"]
    AuthModule --> RecruiterModule["Recruiter Profile & KYC"]
    AuthModule --> AdminModule["Admin Control Center"]
    
    RecruiterModule -->|Requires KYC Approval| JobModule["Job Posting & Management"]
    RecruiterModule -->|Requires Active Quota| PaymentModule["Subscriptions & Payments"]
    
    JobModule --> ApplicationModule["Job Applications & Pipeline"]
    SeekerModule --> ApplicationModule
    
    ApplicationModule --> InterviewModule["Video Interviews & PeerJS"]
    ApplicationModule --> MessageModule["In-App Messaging"]
    
    JobModule --> AlertModule["Job Alerts & Matching Engine"]
    AlertModule --> MailModule["Mailer & Email Queue"]
    
    AdModule["Advertising Marketplace"] --> PaymentModule
    AdModule --> RecruiterModule
    
    ScraperModule["Job Scrapers & Ingestion"] --> JobModule
    
    AdminModule --> SafetyModule["Trust & Safety / Fraud Moderation"]
    SafetyModule -->|Suspension Cascade| RecruiterModule
    SafetyModule -->|Pause Jobs Cascade| JobModule
```
