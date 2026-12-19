# NexHire — Unused, Dead Code & Duplicate Files Audit

> **Audit Scope:** File Tree, Autoloading, Routing, Runtime Dependencies, Archive Artifacts  
> **Workspace Root:** `d:\aajobportal`  
> **Audit Rule:** No file classified as unused without verifying references, PSR-4 autoloading, route registrations, and runtime dynamic dispatches.  
> **Status:** Static Code & Reference Analysis Complete  

---

## 1. Executive Summary

A comprehensive scan across the NexHire workspace revealed significant code duplication, abandoned architectural shims, unrouted controllers, duplicate staging trees, and development artifacts sitting directly in the production-facing directory structure.

Approximately **120MB+** of redundant disk space is consumed by duplicate code trees and archive zip files (`hostinger_live/`, `vertion/`, `cron_hostinger.zip`). Furthermore, architectural refactorings left several controller and service classes orphaned from the application router and dependency tree.

### Summary of Identified Inefficiencies & Duplicates

| Finding ID | Artifact / File Path | Category | Classification | Size / Impact |
|---|---|---|---|---|
| **CODE-01** | `d:\aajobportal\hostinger_live\` | Directory | Duplicate Codebase | ~50 MB |
| **CODE-02** | `d:\aajobportal\vertion\` | Directory | Typographical Duplicate of `version/` | ~33 MB |
| **CODE-03** | `d:\aajobportal\cron_hostinger.zip` | Archive | Stray Root Archive | ~33.1 MB |
| **CODE-04** | `d:\aajobportal\query` | File | Stray Terminal Artifact (7 bytes) | Minor Clutter |
| **CODE-05** | `app/Controllers/Admin*Controller.php` (5 files) | Source Code | Orphaned Shim Controllers | ~1.8 KB |
| **CODE-06** | `app/Services/PaymentService.php` & `SubscriptionService.php` | Source Code | Orphaned Duplicate Services | ~18 KB |
| **CODE-07** | Root Ad-hoc Cron Wrappers (`cron_*.php`) | Scripts | Deprecated Root Wrappers | ~25 KB |
| **CODE-08** | `database/*.php` (9 legacy migration scripts) | Database | Unregistered Migration Scripts | ~15 KB |
| **CODE-09** | `d:\aajobportal\scratch\` (150+ scripts & logs) | Directory | Development Scratch & Debug Artifacts | ~3.5 MB |

---

## 2. In-Depth Findings

### Finding CODE-01: Redundant Full Codebase Clone in `hostinger_live/`
- **Finding ID:** `CODE-01`
- **File Path & Line:** [`d:\aajobportal\hostinger_live\`](file:///d:/aajobportal/hostinger_live/)
- **Technical Explanation:**
  The directory `hostinger_live/` contains a complete snapshot clone of the entire application (`app/`, `public/`, `database/`, `vendor/`, `writable/`). It was evidently created during manual staging tests for Hostinger deployment. Because root `.htaccess` does not block `hostinger_live/`, any client can request `http://localhost/hostinger_live/public/` or inspect uncompiled source files. Furthermore, this directory duplicates over 50MB of code and creates significant confusion regarding which directory holds the authoritative codebase.
- **Reproduction Steps:**
  1. Inspect directory structure: `Get-ChildItem -Path d:\aajobportal\hostinger_live`.
  2. Notice full presence of duplicate `app`, `database`, and `public` folders.
  3. Compare `hostinger_live/app/Config/constants.php` with `app/Config/constants.php`.
- **Severity & Impact:** **HIGH**. Disk bloat, deployment confusion, and security risk if accessed over HTTP.
- **Recommended Solution:**
  Archive `hostinger_live/` to external cold storage or add it to `.gitignore` and delete it from the live workspace. Add an explicit `Require all denied` rewrite rule in root `.htaccess`.
- **Verification Procedure:** Check that `hostinger_live/` is deleted from the root directory and excluded by version control.

---

### Finding CODE-02: Typographical Duplicate Directory `vertion/`
- **Finding ID:** `CODE-02`
- **File Path & Line:** [`d:\aajobportal\vertion\`](file:///d:/aajobportal/vertion/) vs [`d:\aajobportal\version\`](file:///d:/aajobportal/version/)
- **Technical Explanation:**
  The project root contains both a `version/` directory and a `vertion/` directory (a spelling mistake for "version"). Inside `vertion/`, an identical 33MB zip archive `nexhire_version_2.2.4.zip` is stored. This duplicate archive doubles repository size unnecessarily and pollutes disk storage.
- **Reproduction Steps:**
  1. Run `Get-ChildItem d:\aajobportal\vertion`.
  2. Observe `nexhire_version_2.2.4.zip` (33,145,650 bytes).
  3. Run `Get-ChildItem d:\aajobportal\version`.
  4. Observe `nexhire_version_2.2.4.zip` with identical size and timestamp.
- **Severity & Impact:** **LOW**. 33MB redundant disk space consumption.
- **Recommended Solution:**
  Safely delete `d:\aajobportal\vertion/` and preserve only `d:\aajobportal\version/`.
- **Verification Procedure:** Confirm `d:\aajobportal\vertion` does not exist on disk.

---

### Finding CODE-03: Stray 33MB Deployment Zip in Root Directory
- **Finding ID:** `CODE-03`
- **File Path & Line:** [`d:\aajobportal\cron_hostinger.zip`](file:///d:/aajobportal/cron_hostinger.zip)
- **Technical Explanation:**
  A 33,145,650 byte zip file named `cron_hostinger.zip` resides directly in the project root. While `.htaccess` has a `<FilesMatch "\.zip$">` rule, if the web server runs on Nginx, Caddy, or Apache without `AllowOverride All`, this zip file can be downloaded directly by visiting `http://<domain>/cron_hostinger.zip`, exposing the entire application source code, configuration templates, and database scripts.
- **Reproduction Steps:**
  1. Inspect root folder: `Get-Item d:\aajobportal\cron_hostinger.zip`.
  2. Notice file size is ~33.1 MB.
- **Severity & Impact:** **HIGH**. Potential full source code disclosure if served by a non-Apache server or misconfigured virtual host.
- **Recommended Solution:**
  Move release and deployment zip archives to an isolated build artifact directory outside the web workspace (or into `version/`), and ensure `.gitignore` excludes all `*.zip` files.
- **Verification Procedure:** Assert `d:\aajobportal\cron_hostinger.zip` is removed from the root directory.

---

### Finding CODE-04: Stray File `query` in Root Directory
- **Finding ID:** `CODE-04`
- **File Path & Line:** [`d:\aajobportal\query`](file:///d:/aajobportal/query)
- **Technical Explanation:**
  A 7-byte file named `query` exists in the root folder containing the text `mysql\n`. This was created inadvertently via terminal redirection (e.g. `echo mysql > query`). It has no purpose, no file extension, and is unreferenced by any code.
- **Reproduction Steps:**
  1. Read `d:\aajobportal\query`.
  2. Content is `mysql`.
- **Severity & Impact:** **LOW**. Workspace clutter.
- **Recommended Solution:** Delete `d:\aajobportal\query`.
- **Verification Procedure:** Confirm `d:\aajobportal\query` does not exist.

---

### Finding CODE-05: Orphaned Standalone Admin Shim Controllers
- **Finding ID:** `CODE-05`
- **File Path & Line:**
  - [`app/Controllers/AdminBillingController.php`](file:///d:/aajobportal/app/Controllers/AdminBillingController.php)
  - [`app/Controllers/AdminCmsController.php`](file:///d:/aajobportal/app/Controllers/AdminCmsController.php)
  - [`app/Controllers/AdminJobController.php`](file:///d:/aajobportal/app/Controllers/AdminJobController.php)
  - [`app/Controllers/AdminSystemController.php`](file:///d:/aajobportal/app/Controllers/AdminSystemController.php)
  - [`app/Controllers/AdminUserController.php`](file:///d:/aajobportal/app/Controllers/AdminUserController.php)
- **Technical Explanation:**
  These 5 classes were created during an architectural attempt to split `AdminController` into separate controllers. Each class consists of ~14 lines that load a trait (e.g. `use AdminJobTrait;`) and set `requireRole(ROLE_ADMIN)`.
  However, in `app/Config/routes/admin.php`, **every single route** dispatches exclusively to `AdminController` (which directly imports all 5 traits). Not a single route in the application dispatches to `AdminBillingController`, `AdminCmsController`, `AdminJobController`, `AdminSystemController`, or `AdminUserController`.
- **Reproduction Steps:**
  1. Search for `AdminJobController` across `app/Config/routes/`.
  2. Zero route definitions exist.
  3. Search for `AdminController` across `app/Config/routes/admin.php`.
  4. Over 80 routes dispatch to `AdminController`.
- **Severity & Impact:** **LOW**. Dead code causing developer confusion regarding where controller routing logic resides.
- **Recommended Solution:**
  Either complete the architectural refactoring by updating `routes/admin.php` to dispatch directly to these discrete controllers (improving modularity and reducing `AdminController` complexity), or safely remove the unused shim classes.
- **Verification Procedure:** Search routes for class references; verify either full route registration or clean removal.

---

### Finding CODE-06: Orphaned Duplicate Service Implementations (`PaymentService` & `SubscriptionService`)
- **Finding ID:** `CODE-06`
- **File Path & Line:**
  - [`app/Services/PaymentService.php`](file:///d:/aajobportal/app/Services/PaymentService.php) (240 lines)
  - [`app/Services/SubscriptionService.php`](file:///d:/aajobportal/app/Services/SubscriptionService.php) (340 lines)
- **Technical Explanation:**
  `PaymentService.php` and `SubscriptionService.php` provide standalone classes for Razorpay payments and subscription lifecycles. However, inspection of the production application reveals that billing and checkout flows are handled directly by `app/Controllers/Traits/RecruiterBillingTrait.php` and `app/Services/RecruiterSubscriptionService.php`. The standalone `PaymentService` and `SubscriptionService` classes are only referenced by legacy scripts in `scratch/` and `tests/backend/`.
- **Reproduction Steps:**
  1. Search for `new PaymentService()` or `PaymentService::` across `app/Controllers/` and `app/Core/`.
  2. Zero production occurrences are found.
- **Severity & Impact:** **LOW**. Duplicated business logic and maintenance overhead when updating payment gateway logic.
- **Recommended Solution:**
  Deprecate the redundant service files, or consolidate all billing and payment logic from `RecruiterBillingTrait` and `RecruiterSubscriptionService` into these centralized services to eliminate duplication.
- **Verification Procedure:** Verify that payment processing routes rely on a single canonical payment service class.

---

### Finding CODE-07: Deprecated Root Cron Wrappers Duplicating `HostingerCronService`
- **Finding ID:** `CODE-07`
- **File Path & Line:**
  - [`d:\aajobportal\cron_backup_db.php`](file:///d:/aajobportal/cron_backup_db.php)
  - [`d:\aajobportal\cron_expire_jobs.php`](file:///d:/aajobportal/cron_expire_jobs.php)
  - [`d:\aajobportal\cron_hostinger.php`](file:///d:/aajobportal/cron_hostinger.php)
  - [`d:\aajobportal\cron_match_alerts.php`](file:///d:/aajobportal/cron_match_alerts.php)
  - [`d:\aajobportal\cron_run_scrapers.php`](file:///d:/aajobportal/cron_run_scrapers.php)
  - [`d:\aajobportal\cron_send_emails.php`](file:///d:/aajobportal/cron_send_emails.php)
- **Technical Explanation:**
  NexHire v2.2 introduced `app/Services/HostingerCronService.php` and CLI console commands (`bin/console cron:run`), which centrally orchestrate all recurring background jobs with health logging, execution locks, and error tracking. The 6 standalone `cron_*.php` files in the root folder are legacy standalone scripts that bypass `HostingerCronService` and execute jobs without unified locking.
- **Reproduction Steps:**
  1. Compare `cron_expire_jobs.php` with `HostingerCronService::expireJobs()`.
  2. Notice identical SQL queries (`UPDATE jobs SET status = 'expired' ...`).
- **Severity & Impact:** **LOW**. Redundant code paths risking double-execution if both the unified cron and standalone cron scripts are scheduled in crontab.
- **Recommended Solution:**
  Consolidate all cron schedules into a single crontab entry calling `php bin/console cron:run` or `GET /cron/run?token=...`, and archive the root standalone cron files into `bin/legacy/`.
- **Verification Procedure:** Confirm that crontab calls only the unified console entry point.

---

### Finding CODE-08: Unregistered Legacy Migration Wrappers in `database/`
- **Finding ID:** `CODE-08`
- **File Path & Line:** [`database/*.php`](file:///d:/aajobportal/database/) (9 scripts, e.g. `database/migrate_blogs_fields.php`)
- **Technical Explanation:**
  The `database/` directory contains 9 standalone migration scripts that are not located inside `database/migrations/`. These scripts do not implement the `up()` / `down()` migration interface required by `database/migrate.php` and do not record their status in `migration_history`. They exist as orphaned ad-hoc patches.
- **Reproduction Steps:**
  1. Run `php database/migrate.php status`.
  2. Notice none of the 9 root `database/*.php` scripts appear in the migration history report.
- **Severity & Impact:** **LOW**. Fragmented schema management and untracked database modifications.
- **Recommended Solution:** Convert any pending schema changes into formal timestamped migrations in `database/migrations/` and archive the legacy scripts.
- **Verification Procedure:** Confirm all migrations are recognized and tracked by `database/migrate.php status`.

---

### Finding CODE-09: Unisolated Development Scratch Directory with Active Credentials & Logs
- **Finding ID:** `CODE-09`
- **File Path & Line:** [`d:\aajobportal\scratch\`](file:///d:/aajobportal/scratch/)
- **Technical Explanation:**
  The `scratch/` directory contains over 150 exploratory scripts, benchmarks, audit dumps, screenshots, and sensitive credential caches:
  - `admin_cookie.txt`: Contains raw HTTP headers with admin session cookies.
  - `dev_otps.json`: Stores cleartext OTPs when debug mode is enabled.
  - Over 100 benchmark and ad-hoc query scripts.
  This directory is not excluded from production deployments and lacks access restriction in the root `.htaccess` file.
- **Reproduction Steps:**
  1. Inspect `d:\aajobportal\scratch`.
  2. Observe 150+ miscellaneous files including active test cookies.
- **Severity & Impact:** **HIGH**. Potential credential leakage, attack surface expansion, and deployment bloat.
- **Recommended Solution:**
  Exclude `scratch/` completely from deployment bundles, add `scratch/` to `.gitignore`, and add an explicit `Require all denied` rewrite rule in root `.htaccess`.
- **Verification Procedure:** Verify `scratch/` is not included in production zip archives generated by `build_hostinger_zip.php`.

---

## 3. Code Duplication & Cleanup Action Matrix

| Path / Target | Action Required | Disk Reclaim | Risk of Removal |
|---|---|---|---|
| `hostinger_live/` | Move to cold archive / delete from workspace | ~50 MB | **Zero** (Independent clone) |
| `vertion/` | Delete typographical directory | ~33 MB | **Zero** (`version/` is authoritative) |
| `cron_hostinger.zip` | Move to build releases folder / delete | ~33.1 MB | **Zero** (Generated archive) |
| `query` | Delete stray 7-byte file | 7 Bytes | **Zero** (Stray echo artifact) |
| `app/Controllers/Admin*Controller.php` | Consolidate or delete unused shims | 2 KB | **Zero** (Unrouted) |
| `app/Services/PaymentService.php` | Consolidate into canonical billing service | 18 KB | **Low** (Update test references) |
| Root `cron_*.php` | Migrate to `HostingerCronService` & archive | 25 KB | **Low** (Verify server crontab) |
| `database/*.php` legacy | Integrate into `migrations/` & archive | 15 KB | **Zero** (Already applied) |
| `scratch/` sensitive files | Purge session cookies & OTP dumps; isolate | ~3.5 MB | **Zero** (Non-production) |
