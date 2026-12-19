# NexHire — Complete Project Overview & Technical Understanding

**Document Version:** 1.0.0  
**Audit Date:** 2026-11-16  
**Target Environment:** Local XAMPP (PHP 8.2+, MySQL 8.0+) & Hostinger Shared Hosting (cPanel/hPanel)  
**System Status:** Pre-production / Feature Complete (v2.2.4)

---

## 1. Executive Summary & Purpose

**NexHire** is a full-stack, enterprise-grade recruitment platform and job portal engineered specifically for the Indian labor market, with native support for hierarchical geographical filtering (States, Districts, Talukas, Villages, and PIN codes), AI-powered ATS resume optimization, automated candidate-employer matching, automated job scrapers, video interview rooms, and a self-service advertising marketplace.

The application is built on a high-performance **custom PHP (>=8.2) MVC architecture** with zero heavy framework overhead (e.g., Laravel or Symfony), utilizing Composer PSR-4 autoloading, native PDO with prepared statements, client-side PJAX/Turbo single-page navigation, and a multi-layered security and anti-bot defense engine.

### Key Use Cases
1. **Job Seekers:**
   - Discover verified jobs across Indian states, districts, and talukas.
   - Build, score, and tailor ATS-compatible resumes with Google Gemini AI.
   - Take proctored skill assessments to earn profile verification badges.
   - Track application lifecycles from submission to hire/joining.
   - Participate in 1-on-1 WebRTC peer video interviews with hiring teams.
   - Maintain candidate privacy by blocking rival or current employers.

2. **Employers & Recruiters:**
   - Undergo KYC verification (uploading business registration, PAN, GSTIN, and identity proofs) before posting vacancies.
   - Publish structured job posts with screening questions and salary benchmarks.
   - Purchase subscription tiers, unlock candidate contact details via quota management, and launch self-service banner advertising campaigns.
   - Manage applicants across an ATS recruitment pipeline (`applied` &rarr; `under_review` &rarr; `shortlisted` &rarr; `interview` &rarr; `offered` &rarr; `hired`).
   - Conduct structured interviews and record hiring records.

3. **Platform Administrators:**
   - Multi-tier role-based access control (Super Admin, Finance Admin, Compliance Admin, Support Admin, Tenant Admin).
   - Review and moderate jobs, company KYC verification documents, and user status.
   - Manage monetization (plans, coupons, order verification, refunds).
   - Ingest job postings via external crawlers (Lever, Greenhouse, RSS, HTML) and bulk CSV imports.
   - Maintain database hygiene, manage automated backups, and execute database migrations.

---

## 2. Vision and Mission Documentation

Based on the project's codebase, version history (`version_metadata.json`), and architecture specifications:
- **Vision:** To provide an ultra-fast, zero-friction, trusted career infrastructure connecting job seekers and employers across both metropolitan hubs and rural India, bridging the gap between talent and opportunity without bloated infrastructure costs.
- **Mission:** Deliver sub-50ms page load speeds on affordable shared hosting (Hostinger) while maintaining enterprise-level security, anti-bot protection, cryptographic payment idempotency, and automated AI assistance.

### Evolution & Version Milestones
- **v2.0.0:** Launch of AI Career Suite (ATS Resume Builder, automated Resume Tailor, background job scraping engine).
- **v2.1.0:** Database migration logs console, automated vulnerability scanner, and PHP 8.2 strict compatibility.
- **v2.2.0:** Dynamic navigation menu manager, PJAX single-page routing, full-text review indexing.
- **v2.2.2:** Real-time media library, WebP auto-compression (<150KB), audit moderation deletion logs, and auto-backups.
- **v2.2.4 (Current):** Administrative prefix-aware feature deactivation, anti-CSRF AJAX hardening, strict recruiter verification gates, and advertising marketplace integration.

---

## 3. User Roles and Permissions Matrix

The application implements a strict, multi-tiered Role-Based Access Control (RBAC) model. Privileged roles are checked at both the router middleware layer (`app/Core/Router.php`) and controller base layer (`app/Core/Controller.php`).

| Feature / Domain | Guest | Job Seeker | Recruiter (Unverified) | Recruiter (KYC Approved) | Admin (Support) | Admin (Compliance) | Admin (Finance) | Admin (Super) |
| :--- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Browse Jobs & Companies** | Read | Read | Read | Read | Read | Read | Read | Read |
| **Apply to Jobs & Screening** | No | Full | No | No | No | No | No | No |
| **AI Resume Builder & Tailor**| No | Full | No | No | No | No | No | View Only |
| **Save Jobs & Job Alerts** | No | Full | No | No | No | No | No | Read |
| **Skill Assessments** | No | Full | No | No | No | No | No | Manage |
| **Submit KYC Documents** | No | No | Full | View/Update | Read | Full | No | Full |
| **Post / Edit Job Openings** | No | No | Blocked | Quota-Gated | No | Moderate | No | Full |
| **Search Talent & Unlock CVs**| No | No | Blocked | Quota-Gated | No | No | No | Full |
| **Schedule Interviews** | No | Accept | Blocked | Full | No | View | No | Full |
| **WebRTC Video Interview** | No | Join | Blocked | Host | No | No | No | Full |
| **Purchase Plans & Ads** | No | Boost | Full | Full | No | No | Full | Full |
| **User Moderation (Ban/Suspend)**| No | No | No | No | Limited | Full | No | Full |
| **KYC Document Approvals** | No | No | No | No | No | Full | No | Full |
| **Financial KPIs & Refunds** | No | No | No | No | No | No | Full | Full |
| **System Maintenance & Migrations**| No | No | No | No | No | No | No | Full |

### Multi-Level Administrative Scoping (`AdminScopeService`)
Administrative capabilities are further segmented by the `AdminScopeService` (`app/Services/AdminScopeService.php`):
1. **`super_admin`:** Global unconstrained access across all 18 modules.
2. **`finance_admin`:** Gated to `dashboard`, `reports`, `billing`, `subscriptions`, `refunds`, and `ads`.
3. **`compliance_admin`:** Gated to `dashboard`, `jobs`, `companies`, `fraud`, `reviews`, `verification`, and `ads`.
4. **`support_admin`:** Gated to `dashboard`, `users`, `contacts`, and `chatbot`.
5. **`tenant_admin`:** Scoped strictly to records linked to their specific `company_id` or `state_id`.

---

## 4. Implemented Modules and Business Logic

The application comprises 15 distinct functional modules:

### 4.1 Authentication, Identity & Security Module
- **Entry Points:** `/login`, `/admin-login`, `/register`, `/verify-otp`, `/forgot-password`, `/reset-password`, `/logout`.
- **Controllers/Traits:** `AuthController.php`, `RecruiterOnboardingTrait.php`, `PasswordRecoveryTrait.php`.
- **Business Logic:**
  - Standard candidate registration creates a user with `status = 'pending'`, requiring dual-factor or OTP activation before access.
  - Recruiter onboarding captures company profile, tax identifiers, and industry classification.
  - Dedicated admin portal lock: Admin users are rejected from public `/login` and forced to authenticate via `/admin-login` with mandatory rate limiting and CAPTCHA.
  - Two-Factor Authentication (TOTP / RFC 6238) support with Base32 decoding, 30-second time slice replay tracking, and clock drift tolerance.
  - Session versioning: Changing password increments `session_version`, invalidating sessions on all other devices in real-time.

### 4.2 Job Seeker Profile & AI Career Suite
- **Entry Points:** `/seeker/dashboard`, `/seeker/profile`, `/seeker/resume-builder`, `/seeker/ai-tools/tailor-resume`.
- **Controllers/Services:** `JobSeekerController.php`, `ProfileController.php`, `AIController.php`, `ResumeParserService.php`, `AIGenerationService.php`.
- **Business Logic:**
  - Profile completion scoring (0–100%) dynamically calculated across personal details, headline, resume, skills, education, experience, and certifications.
  - Automated resume parsing via Google Gemini 1.5 Flash (PDF OCR / JSON schema extraction) with fallback heuristic regular expressions.
  - ATS Keyword Tailoring: Compares candidate resume text against job descriptions and provides match percentage, missing keywords, and recommended bullet points.

### 4.3 Job Discovery, Search & Full-Text Filtering
- **Entry Points:** `/jobs`, `/jobs/{slug}`, `/api/jobs/search`.
- **Controllers/Models:** `JobController.php`, `Job.php`, `LocationController.php`.
- **Business Logic:**
  - Multi-parameter search supporting keywords, job category, work mode (onsite, remote, hybrid), commitment (full-time, part-time, internship), and salary range.
  - Location filtering across 5 levels of Indian administrative hierarchy (Country &rarr; State &rarr; District &rarr; Taluka &rarr; Village).
  - MySQL FULLTEXT index searches with fallback LIKE queries.
  - Expired and closed jobs are filtered out from public searches unless viewed directly by job owners or administrators.

### 4.4 Job Application & Hiring Lifecycle
- **Entry Points:** `/jobs/{id}/apply`, `/seeker/applications`, `/recruiter/applications`.
- **Controllers/Services:** `SeekerApplicationTrait.php`, `RecruiterApplicantTrait.php`, `ApplicationService.php`.
- **Business Logic:**
  - Candidates can attach saved resumes or upload a custom resume for specific openings.
  - Support for screening questions (text, multiple choice, numerical experience requirements).
  - Anti-duplicate application constraint enforced at database level (`UNIQUE(job_id, jobseeker_id)`).
  - State machine transitions: `applied` &rarr; `under_review` &rarr; `shortlisted` &rarr; `interview` &rarr; `offered` &rarr; `rejected` / `hired`. Status changes log an audit trail and trigger notification dispatch.

### 4.5 Employer KYC Verification & Profile Management
- **Entry Points:** `/recruiter/company`, `/recruiter/approval`.
- **Controllers/Services:** `RecruiterProfileTrait.php`, `KycService.php`, `RecruiterProfileService.php`.
- **Business Logic:**
  - Requires proof of establishment: PAN card, Certificate of Incorporation (MCA), GSTIN registration, or MSME certificate.
  - Unverified recruiters cannot publish active jobs, search talent, or initiate candidate interviews.
  - KYC documents are saved outside public webroot (`writable/uploads/documents/`) and accessed exclusively through an authenticated access-controlled proxy route (`/document/download/{folder}/{file}`).

### 4.6 Subscriptions, Plans & Payment Verification
- **Entry Points:** `/recruiter/pricing`, `/recruiter/checkout`, `/webhook/stripe`, `/webhook/razorpay`.
- **Controllers/Services:** `RecruiterBillingTrait.php`, `PaymentWebhookController.php`, `RecruiterSubscriptionService.php`.
- **Business Logic:**
  - Tiered packages: Free Trial, Starter, Professional, Enterprise.
  - Quota management: Post limits (e.g., 5 jobs) and candidate resume view limits (e.g., 50 resumes) with concurrency locking (`SELECT ... FOR UPDATE`).
  - Cryptographic server-side webhook signature verification for Stripe (HMAC-SHA256 with timestamp tolerance) and Razorpay (`order_id|payment_id` HMAC validation).
  - Webhook deduplication using the `webhook_events` table to prevent replay attacks and duplicate crediting.

### 4.7 Self-Service Advertising Marketplace
- **Entry Points:** `/recruiter/ads`, `/admin/ads`.
- **Controllers/Services:** `RecruiterAdsTrait.php`, `AdMarketplaceService.php`, `AdTargetingService.php`.
- **Business Logic:**
  - Advertisers can purchase featured job cards, top banners, sidebar displays, and search sponsorship placements.
  - Daily impressions and click-through-rate (CTR) analytics tracked in `ad_analytics_daily`.
  - Date collision checks prevent overbooking specific placements on calendar dates (`ad_blocked_dates`).
  - Auto-approval workflows for verified KYC companies with clean moderation history.

### 4.8 Assessments & Anti-Cheat Skill Evaluation
- **Entry Points:** `/seeker/assessments`, `/seeker/assessments/{id}/take`.
- **Controllers/Models:** `AssessmentController.php`, `skill_assessments`, `assessment_questions`.
- **Business Logic:**
  - Timed quizzes with randomized question ordering.
  - Server-side timer validation prevents client-side timer manipulation.
  - Scoring threshold (typically 70%+) awards an authoritative verification badge displayed on candidate profiles.

### 4.9 Video Interviews & PeerJS Rooms
- **Entry Points:** `/interview/room/{id}`.
- **Controllers/Services:** `InterviewController.php`, `InterviewService.php`.
- **Business Logic:**
  - 1-on-1 WebRTC video calling using PeerJS signaling.
  - Access control: Room access is strictly restricted to the scheduled candidate, assigned recruiters, and designated interview panelists.
  - Room participants and connection presence tracked in `interview_room_participants`.
  - Structured post-interview evaluation form saving private feedback into `interview_feedback`.

### 4.10 In-App Messaging & Threaded Inbox
- **Entry Points:** `/messages`, `/messages/{convId}`.
- **Controllers/Models:** `MessageController.php`, `conversations`, `messages`.
- **Business Logic:**
  - Direct messaging initiated by recruiters upon reviewing candidate applications.
  - Mutual blocking checks: If a candidate has blocked an employer, message dispatch is rejected with HTTP 403.
  - Anti-spam deduplication prevents rapid double-sending.
  - Real-time message polling and cursor-based incremental loading.

### 4.11 Notification System & Server-Sent Events (SSE)
- **Entry Points:** `/notifications`, `/api/realtime/stream`.
- **Controllers/Services:** `NotificationController.php`, `NotificationService.php`.
- **Business Logic:**
  - In-app notification delivery for application status updates, interview schedules, KYC approvals, and direct messages.
  - Low-latency SSE streaming (`/api/realtime/stream`) with connection pooling (25-second auto-cycling to prevent PHP thread exhaustion on shared hosting).

### 4.12 Job Alerts & Automated Email Matching
- **Entry Points:** `/seeker/alerts`, `cron_match_alerts.php`.
- **Controllers/Core:** `JobAlertService.php`, `Mailer.php`, `email_queue`.
- **Business Logic:**
  - Candidates create alerts based on search keywords, category, state, and minimum salary.
  - Background matching engine scans newly posted active jobs and enqueues templated alert emails into `email_queue` with exponential backoff retry.

### 4.13 Scrapers & Bulk Job Ingestion Engine
- **Entry Points:** `cron_run_scrapers.php`, `process_bulk_imports.php`, `/api/scrapers/run`.
- **Controllers/Core:** `JobScraper.php`, `JobIngestionService.php`.
- **Business Logic:**
  - Automated crawling of Lever, Greenhouse, RSS career feeds, and HTML job boards.
  - De-duplication against existing jobs using source URLs and normalized job titles.
  - Automatic category and geographical mapping from free-form text.

### 4.14 Community Forums & CMS Blogs / FAQs
- **Entry Points:** `/communities`, `/blogs`, `/faqs`.
- **Controllers/Traits:** `CommunityController.php`, `CMSController.php`, `AdminCmsTrait.php`.
- **Business Logic:**
  - Industry communities for career advice, discussions, and upvotes.
  - SEO-friendly CMS blogs with category filters, dynamic layout columns, and rich-text sanitized content.
  - Centralized FAQ management with administrative drag-and-drop sorting.

### 4.15 Trust, Safety & Moderation Module
- **Entry Points:** `/admin/fraud-reports`, `/admin/moderation-logs`.
- **Controllers/Services:** `AdminUserTrait.php`, `FraudReportService.php`, `TrustSafetyScanner.php`.
- **Business Logic:**
  - User fraud reporting on suspicious job posts or fraudulent recruiter activity.
  - One-click admin enforcement: Pausing all active jobs of flagged companies, suspending recruiter accounts, and invalidating candidate sessions.
  - Complete immutable audit logging (`activity_log`, `moderation_logs`).

---

## 5. Technology Stack Summary

| Layer | Component | Version / Specification |
| :--- | :--- | :--- |
| **Runtime** | PHP (CLI & FPM) | >= 8.2.12 (Native strict types, match expressions, readonly properties) |
| **Database** | MySQL / MariaDB | 8.0+ / 10.4+ (InnoDB, UTF8mb4, Full-Text Search, Foreign Keys) |
| **Web Server** | Apache / Nginx | Apache 2.4+ with `mod_rewrite`, `mod_headers`, `mod_deflate`, `mod_expires` |
| **Frontend** | Vanilla JS & PJAX | Custom Single-Page Router, WebRTC / PeerJS 1.5, FontAwesome 6, Google Fonts |
| **Styling** | Custom CSS | Clean bespoke CSS variables, responsive design, dark-mode ready |
| **Caching / Sessions** | File & Optional Redis | Local locked files / Optional Redis 6.0+ Session Clustering |
| **Email** | PHPMailer | v7.1 with SMTP TLS encryption and transactional database queue |
| **External AI** | Google Gemini API | Gemini 1.5 Flash via REST (`x-goog-api-key`) |
| **Payments** | Razorpay / Stripe / PhonePe | Direct API integration, HMAC verification, server-to-server webhooks |
| **Bot Protection** | Cloudflare / Google / Crypto | Cloudflare Turnstile, reCAPTCHA v2/v3, Built-in HMAC Crypto Challenges |
