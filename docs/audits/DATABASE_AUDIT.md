# NexHire — Database Architecture & Integrity Audit

> **Audit Metadata**  
> **Database Engine:** MySQL 8.0+ / MariaDB 10.6+ (InnoDB Engine)  
> **Authoritative DDL:** `database/schema.sql` (104 KB, 94 Tables)  
> **Migration Engine:** `database/migrate.php` & `database/migrations/` (54 Migration Scripts)  
> **Hostinger Seed File:** `database/hostinger_ready_database.sql` (89 KB, Outdated)  
> **Audit Status:** Inspection Complete — Zero DB Mutations Executed  

---

## 1. Database Overview & Catalog

The NexHire database architecture encompasses 94 tables organized into 14 distinct functional domains. The storage engine across all tables is strictly `InnoDB` with character set `utf8mb4` and collation `utf8mb4_unicode_ci`.

### Domain Catalog (94 Tables)

```
├── 1. Core Identity & RBAC (8 tables)
│   ├── users, roles, permissions, role_permissions, user_roles
│   └── user_sessions, two_factor_secrets, login_attempts
├── 2. Job Seeker & Candidate Profiles (11 tables)
│   ├── jobseeker_profiles, seeker_resumes, seeker_experiences, seeker_educations
│   ├── seeker_skills, seeker_certifications, seeker_projects, seeker_languages
│   └── saved_jobs, job_alerts, blocked_companies
├── 3. Recruiter, Companies & KYC (10 tables)
│   ├── companies, company_locations, company_benefits, company_reviews
│   ├── company_kyc, company_kyc_documents, company_team_members, company_notes
│   └── company_followers, recruiter_profiles
├── 4. Jobs & Taxonomies (9 tables)
│   ├── jobs, categories, skills, job_skills, locations
│   └── states, cities, villages, job_reports
├── 5. Applications & ATS (8 tables)
│   ├── applications, application_notes, application_status_history, application_interviews
│   ├── application_activities, application_documents, screening_questions, screening_answers
├── 6. Billing, Credits & Monetization (8 tables)
│   ├── subscription_plans, company_subscriptions, payments, invoices
│   └── credit_transactions, company_credits, idempotency_keys, webhook_events
├── 7. Self-Service Ad Marketplace (6 tables)
│   ├── ad_placements, ad_packages, ad_bookings
│   └── ad_blocked_dates, ad_analytics_daily, ad_status_history
├── 8. Skill Assessments & Proctoring (6 tables)
│   ├── assessments, assessment_questions, assessment_answers
│   └── assessment_attempts, assessment_attempt_answers, assessment_skills
├── 9. Video Interviews (3 tables)
│   └── video_interview_invitations, video_interview_questions, video_interview_recordings
├── 10. Messaging & Communication (5 tables)
│   └── conversations, messages, message_attachments, chat_templates, chatbot_feedback
├── 11. Notifications & System Events (4 tables)
│   └── notifications, notification_preferences, email_queue, email_templates
├── 12. CMS, Pages & Navigation (8 tables)
│   ├── blog_posts, blog_categories, blog_comments, cms_pages
│   └── dynamic_menus, menu_items, faqs, faq_categories
├── 13. Scrapers & Job Ingestion (3 tables)
│   └── scrapers, scraper_logs, bulk_import_urls
└── 14. Configuration & System Audit (5 tables)
    └── system_settings, audit_logs, migration_history, rate_limits, optimized_images
```

---

## 2. In-Depth Database Findings

### Finding DB-01: Destructive Backend Tests Target Live Production Database Without Isolation
- **Finding ID:** `DB-01`
- **File Path & Line:** [`tests/backend/test_*.php`](file:///d:/aajobportal/tests/backend/) (e.g. `test_job_lifecycle.php`, `test_recruiter_flow.php`)
- **Technical Explanation:**
  Over 40 test scripts inside `tests/backend/` and `scratch/` require `app/Config/database.php` and invoke `getDB()`. These scripts directly execute destructive queries:
  ```sql
  DELETE FROM jobs WHERE title LIKE 'Test%';
  DELETE FROM users WHERE email LIKE '%@test.com';
  DELETE FROM payments WHERE transaction_id LIKE 'TEST_%';
  ```
  Crucially, there is no isolation layer, no separate `nexhire_testing` database, and no safety check verifying that `APP_ENV === 'testing'`. If a developer or automated CI/CD pipeline triggers `php tests/backend/run_all_tests.php` against an environment pointing to the live production database in `.env`, production records matching test patterns are permanently purged, and test jobs/users are inserted into production tables.
- **Reproduction Steps:**
  1. Inspect `tests/backend/test_job_lifecycle.php` lines 20–45.
  2. Notice direct connection to `getDB()` which reads `.env` `DB_NAME`.
  3. Tests execute `DELETE` and `TRUNCATE` commands against the configured database.
- **Severity & Impact:** **CRITICAL**. High probability of accidental production data loss, table corruption, or foreign key constraint violation.
- **Recommended Solution:**
  1. Implement an environmental guard in `app/Config/database.php` or a dedicated test bootstrap `tests/bootstrap.php`:
     ```php
     if (getenv('APP_ENV') !== 'testing') {
         die("FATAL: Tests can only run in 'testing' environment. Current: " . getenv('APP_ENV'));
     }
     ```
  2. Configure a dedicated test database name (e.g., `DB_TEST_NAME=nexhire_tests_db`).
- **Verification Procedure:** Attempt to run a test script with `APP_ENV=production` in `.env`; verify execution is aborted immediately before any database connection is opened.

---

### Finding DB-02: Schema Divergence Between `schema.sql` and `hostinger_ready_database.sql`
- **Finding ID:** `DB-02`
- **File Path & Line:** [`database/hostinger_ready_database.sql`](file:///d:/aajobportal/database/hostinger_ready_database.sql) (89 KB) vs [`database/schema.sql`](file:///d:/aajobportal/database/schema.sql) (104 KB)
- **Technical Explanation:**
  `database/schema.sql` (last modified 14-Sep-26) contains the complete 94-table schema, including the entire Self-Service Ad Marketplace subsystem. In contrast, `database/hostinger_ready_database.sql` (last modified 12-Sep-26) is outdated and completely lacks the following 6 tables:
  - `ad_placements`
  - `ad_packages`
  - `ad_bookings`
  - `ad_blocked_dates`
  - `ad_analytics_daily`
  - `ad_status_history`
  If a system administrator deploys a new instance onto Hostinger using `hostinger_ready_database.sql`, any access to `/recruiter/ads`, `/admin/ads`, or sidebar ad delivery will fail with fatal PDO Exceptions (`Table doesn't exist`).
- **Reproduction Steps:**
  1. Search for `CREATE TABLE ad_placements` in `database/hostinger_ready_database.sql`.
  2. The string is not found.
  3. Search for `CREATE TABLE ad_placements` in `database/schema.sql`.
  4. The table definition is present on line 872.
- **Severity & Impact:** **CRITICAL**. Production deployment breakdown and broken user journeys on freshly provisioned servers.
- **Recommended Solution:**
  Generate a fresh SQL dump from the authoritative `schema.sql` and replace `hostinger_ready_database.sql`. Add an automated CI script to verify that `hostinger_ready_database.sql` matches `schema.sql` table counts.
- **Verification Procedure:** Run `grep -c "CREATE TABLE" database/hostinger_ready_database.sql` and `grep -c "CREATE TABLE" database/schema.sql`; verify both count exactly 94 tables.

---

### Finding DB-03: Chronological Sorting Failure in Migration Runner
- **Finding ID:** `DB-03`
- **File Path & Line:** [`database/migrate.php#L116-L123`](file:///d:/aajobportal/database/migrate.php#L116-L123)
- **Technical Explanation:**
  In `database/migrate.php`:
  ```php
  function getMigrationFiles(string $dir): array {
      $files = [];
      foreach (glob($dir . '/*.php') as $file) {
          $files[basename($file, '.php')] = $file;
      }
      ksort($files); // alphabetical = chronological if prefixed with date
      return $files;
  }
  ```
  The migration directory `database/migrations/` contains a hybrid naming scheme:
  - 17 files prefixed with timestamps: `2026_08_...`, `2026_09_...`
  - 37 files prefixed with letters: `add_notification_preferences.php`, `migrate_phase1.php`, `migrate_ats.php`
  Because `ksort()` performs standard ASCII alphabetical sorting, numeric characters (`0-9`) sort **before** alphabetic characters (`a-z`). Consequently, all `2026_...` migrations execute before `migrate_phase1.php`. If migrations are executed sequentially from an empty database, migrations attempting to alter tables will fail because the base table creation migrations (`migrate_phase1.php`) have not yet run.
- **Reproduction Steps:**
  1. Print the sorted keys of `getMigrationFiles('database/migrations')`.
  2. Observe `2026_08_13_001_hiring_lifecycle` appears at index 0, while `migrate_phase1` appears near index 30.
- **Severity & Impact:** **HIGH**. Running `php database/migrate.php up` on a clean database throws SQL errors regarding non-existent tables.
- **Recommended Solution:**
  Enforce a strict, uniform date-timestamp prefix for all 54 migration files (e.g. `2026_01_01_001_migrate_phase1.php`), or maintain an explicit migration manifest file defining dependency execution order.
- **Verification Procedure:** Run `database/migrate.php status` and confirm migrations are listed in true dependency order.

---

### Finding DB-04: Redundant Duplicate Database Query in Subscription Activation
- **Finding ID:** `DB-04`
- **File Path & Line:** [`app/Services/SubscriptionService.php#L130-L148`](file:///d:/aajobportal/app/Services/SubscriptionService.php#L130-L148)
- **Technical Explanation:**
  In `SubscriptionService::activatePlan()`, the method issues identical queries to `subscription_plans`:
  ```php
  // Line 132:
  $stmt = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id LIMIT 1");
  $stmt->execute(['id' => $planId]);
  $plan = $stmt->fetch();

  // Line 146 (inside subsequent duration check):
  $stmt2 = $db->prepare("SELECT * FROM subscription_plans WHERE id = :id LIMIT 1");
  $stmt2->execute(['id' => $planId]);
  $planAgain = $stmt2->fetch();
  ```
  Both queries fetch the exact same row from the same table without intermediate updates.
- **Reproduction Steps:** Profile SQL queries during recruiter subscription upgrade; observe two identical consecutive SELECT statements on `subscription_plans`.
- **Severity & Impact:** **LOW**. Query inefficiency and unnecessary database round-trip latency.
- **Recommended Solution:** Reuse `$plan` throughout the method scope and remove `$stmt2`.
- **Verification Procedure:** Inspect query profiler; assert single SELECT on `subscription_plans` per activation event.

---

### Finding DB-05: Deprecated Ad-Hoc Migration Scripts in `database/` Directory
- **Finding ID:** `DB-05`
- **File Path & Line:** [`database/*.php`](file:///d:/aajobportal/database/) (e.g. `database/add_author_profile_fields.php`, `database/migrate_blogs_fields.php`)
- **Technical Explanation:**
  The `database/` root directory contains 9 standalone PHP scripts:
  - `add_author_profile_fields.php`
  - `add_blog_layout_settings.php`
  - `add_idempotency_keys_table.php`
  - `alter_reviews_status.php`
  - `migrate_blogs_fields.php`
  - `migrate_location_unify.php`
  - `migrate_verification_and_location_fields.php`
  - `run_migration.php`
  - `run_villages_migration.php`
  These scripts were written as one-off manual patches. They do not record their execution into `migration_history`. If executed multiple times, some throw duplicate column errors, while others fail silently.
- **Reproduction Steps:** Inspect `database/add_author_profile_fields.php`; observe direct `ALTER TABLE` execution without checking `migration_history`.
- **Severity & Impact:** **MEDIUM**. Fragmented schema management, untracked changes, and risk of schema divergence across environments.
- **Recommended Solution:**
  Incorporate the DDL operations of these 9 scripts into standardized migration files inside `database/migrations/`, record them in `migration_history`, and move or archive the ad-hoc scripts.
- **Verification Procedure:** Confirm that all database modifications pass exclusively through `database/migrate.php`.

---

### Finding DB-06: Missing Composite Indexes on High-Frequency Query Paths
- **Finding ID:** `DB-06`
- **File Path & Line:** [`database/schema.sql#L330-L365`](file:///d:/aajobportal/database/schema.sql#L330-L365) and [`database/schema.sql#L520-L545`](file:///d:/aajobportal/database/schema.sql#L520-L545)
- **Technical Explanation:**
  1. The `applications` table frequently queries:
     `SELECT * FROM applications WHERE job_id = ? AND status = ? ORDER BY created_at DESC;`
     Currently, individual indexes exist on `job_id` and `status`, but no compound index on `(job_id, status, created_at)`.
  2. The `messages` table frequently queries:
     `SELECT * FROM messages WHERE conversation_id = ? ORDER BY created_at ASC;`
     There is an index on `conversation_id`, but MySQL must perform a filesort to order messages chronologically when retrieving chat history.
- **Reproduction Steps:**
  1. Populate `messages` with 100,000 chat records.
  2. Run `EXPLAIN SELECT * FROM messages WHERE conversation_id = 45 ORDER BY created_at ASC LIMIT 50;`.
  3. Observe `Extra: Using filesort`.
- **Severity & Impact:** **MEDIUM**. Increases query latency on high-frequency candidate messaging and recruiter pipeline views.
- **Recommended Solution:**
  Add the composite indexes in a new migration:
  ```sql
  ALTER TABLE applications ADD INDEX idx_app_job_status_created (job_id, status, created_at DESC);
  ALTER TABLE messages ADD INDEX idx_msg_conv_created (conversation_id, created_at ASC);
  ```
- **Verification Procedure:** Run `EXPLAIN` on both queries; verify `Using filesort` is eliminated.

---

## 3. Database Schema Evaluation Matrix

| Domain | Table Count | Foreign Key Constraints | Indexing Coverage | Concurrency Control |
|---|---|---|---|---|
| **Identity & RBAC** | 8 | Strict ON DELETE CASCADE | High (Unique + B-Tree) | Session-level locks |
| **Seeker Profiles** | 11 | Strict ON DELETE CASCADE | High | Optimistic |
| **Recruiter & KYC** | 10 | Strict ON DELETE CASCADE | High | Row locks on review |
| **Jobs & Locations** | 9 | Strict Foreign Keys | High + Full-Text | Search index cached |
| **ATS & Applications** | 8 | Strict Foreign Keys | Medium (Needs Compound) | Application-level check (Needs Unique) |
| **Billing & Credits** | 8 | Strict Foreign Keys | High (Unique Transactions) | DB Transactions with rollback |
| **Ad Marketplace** | 6 | Strict Foreign Keys | Complete (Authoritative) | Date-block lock checks |
| **Assessments** | 6 | Strict Foreign Keys | High | Atomic attempt creation |
| **Video Interviews** | 3 | Strict Foreign Keys | High | Unique invite tokens |
| **Chat & Messaging** | 5 | Strict Foreign Keys | Medium (Needs Compound) | DB Transactions on message post |
| **Notifications** | 4 | Strict Foreign Keys | High (Indexed Fingerprints) | Polling / SSE stream |
| **CMS & Menus** | 8 | Strict Foreign Keys | Complete | Soft-delete / Status flags |
| **Scrapers** | 3 | Strict Foreign Keys | High (Unique URLs) | Batch cursor |
| **System Settings** | 5 | Self-contained | High (Key Index) | Read-heavy / Memcached ready |
