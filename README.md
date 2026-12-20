# NexHire — Job Portal & Talent Acquisition Platform

NexHire is a job marketplace, recruitment lifecycle platform, and career hub built with PHP 8.2+ MVC, MySQL / MariaDB (PDO prepared statements), and vanilla HTML5, CSS3, and ES6+ JavaScript, packaged for Hostinger Shared Hosting.

- **Private Repository:** `https://github.com/Kokateanand/nexhire-job-portal`
- **Composer Package:** `nexhire/job-portal` (`composer.json`)

---

## 📁 Project Directory Structure

```text
nexhire-job-portal/
├── .github/workflows/          # CI, Gitleaks secret scan & Hostinger FTPS deploy workflows
├── app/                        # Application source code
│   ├── Config/                 # Route tables, canonical install_schema.php, env & DB configs
│   ├── Contracts/              # PHP interfaces & contracts
│   ├── Controllers/            # Route controllers (Auth, Jobs, Recruiter, Admin, etc.)
│   ├── Core/                   # Framework core (Router, Model, Controller, Session, CSRF, Cache, Env)
│   ├── Middleware/             # Request filters & authentication guards
│   ├── Models/                 # Database entity models
│   ├── Services/               # Business services (AI, Payment, Email, Scrapers, UTM)
│   └── Views/                  # PHP view templates & shared partials
│       ├── admin/              # Admin dashboard & management interfaces
│       ├── auth/               # Login, registration, 2FA, & password reset
│       ├── components/         # Modular reusable UI components (stat-card, alert, modal, etc.)
│       ├── jobseeker/          # Candidate profile, applications, saved jobs
│       ├── layouts/            # Base HTML layouts (main, dashboard, auth)
│       ├── pages/              # Public marketing & static pages
│       ├── recruiter/          # Recruiter pipeline, candidate search, job postings
│       └── shared/             # Reusable UI widgets, modals, navbar, & footer
├── bin/                        # CLI admin recovery, backup & scheduled import utilities
│   ├── admin_recovery.php      # Break-glass admin password/2FA/captcha recovery CLI
│   ├── cron_backup.php         # Locked CLI backup worker
│   └── cron_scheduled_imports.php # Scheduled Data Exchange import runner
├── cron/                       # Local/manual cron utilities (seo_audit.php; excluded from deploy ZIP)
├── database/                   # Database schemas & incremental migrations
│   ├── migrations/             # Incremental migration scripts (91 PHP + 3 SQL)
│   ├── hostinger_ready_database.sql # Canonical install schema (125 tables, baseline seeds, migrations)
│   └── schema.sql              # Development DDL reference (125 tables)
├── docs/                       # Technical documentation & runbooks
│   ├── architecture/           # Complete architecture maps & system specifications
│   ├── audits/                 # Security, performance, database, & code audits
│   ├── deployment/             # Hostinger production runbooks & rollback guides
│   ├── internal/               # Developer & agent reference notes
│   ├── seo/                    # Sitemaps & search engine architecture specs
│   ├── testing/                # Quality assurance plans & test scorecard archives
│   └── README.md               # Master documentation index & table of contents
├── public/                     # Web server document root (publicly accessible)
│   ├── css/                    # Modular & minified stylesheets (critical.min.css, style.min.css, etc.)
│   ├── js/                     # Client scripts (app.min.js, csp-delegated.min.js, modules/)
│   ├── uploads/                # Uploaded avatars/logos/resumes (.htaccess guards only in Git & deploy ZIP)
│   ├── .htaccess               # Apache rewrite, compression, cache & security headers
│   └── index.php               # Front controller entrypoint (/sitemap.xml, /robots.txt, /llms.txt dynamic)
├── scripts/                    # Schema builder, update packager, key rotation & gitleaks hook scripts
├── storage/                    # Sample/import storage fixtures
├── tests/                      # Automated test suites
│   ├── a11y/                   # WCAG 2.1 AA accessibility tests (local Playwright)
│   ├── backend/                # Integration & security E2E suites
│   ├── Feature/                # PHPUnit smoke & dangerous-paths integration tests
│   ├── Support/                # Self-contained test bootstrap & throwaway DB helpers
│   ├── Unit/                   # PHPUnit framework & service unit tests
│   ├── visual/                 # Visual regression tests (local Playwright)
│   └── run_ci_all.php          # Self-contained CI runner (lint, phpstan, unit, backend)
├── writable/                   # Runtime file storage (.htaccess & index.html guards tracked; runtime contents ignored)
│   ├── backups/                # Encrypted database & archive backups
│   ├── cache/                  # File-based cache & cron schedules
│   └── logs/                   # Application error & audit logs
├── .env.example                # Sample environment configuration
├── .gitignore                  # Git ignore rules (excludes .env*, .keys/, vendor/, hostinger_live/, *.zip, etc.)
├── .gitleaks.toml              # Gitleaks secret detection config
├── .htaccess                   # Root security & directory access restriction
├── build_hostinger_zip.php     # Production packaging script (generates nexhire_deploy.zip + hostinger_live/)
├── composer.json               # PHP Composer package definitions & test scripts
├── cron_hostinger.php          # Unified cron entrypoint for Hostinger scheduled jobs
├── package.json                # Local frontend testing dependencies (Playwright / axe-core; not deployed)
├── phpstan.neon                # PHPStan static analysis config (Level 5)
├── phpunit.xml                 # PHPUnit test runner configuration
├── playwright.config.ts        # Playwright E2E configuration
├── README.md                   # This file
└── run_all_tests.php           # Legacy backend test suite runner
```

> Local build and report folders (`hostinger_live/`, `nexhire_deploy.zip`, `qa-report/`, `scratch/`, `vendor/`, `node_modules/`, `.env*`, `.keys/`) are excluded from Git by `.gitignore`.

---

## 🚀 Quick Start Guide

### 1. Clone & Prerequisites
```bash
git clone https://github.com/Kokateanand/nexhire-job-portal.git
cd nexhire-job-portal
```
- **PHP:** 8.2 or 8.3+ with `pdo_mysql`, `curl`, `mbstring`, `openssl`, `fileinfo`, `zip`, `gd`, `sodium`
- **Database:** MariaDB 10.4+ or MySQL 8.0+
- **Composer:** Required for PHP dependencies (`vendor/`)
- *(Optional local QA only — not required on Hostinger production runtime):* Node.js v18+ / Playwright (`playwright.config.ts`) for local browser E2E checks

### 2. Environment Configuration (`.env`)
```bash
cp .env.example .env

# Generate three independent 64-char cryptographic keys:
php -r "echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL . 'JWT_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL . 'SCRAPER_CRON_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;"
```
Configure your `.env` values:
```ini
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8020
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=nexhire_db
DB_USER=root
DB_PASS=
```
> **Production Note (`APP_ENV=production`):** Production refuses startup if `DB_USER` is `'root'`, missing, or has an empty password, or if `APP_KEY` / `JWT_SECRET` are weak/missing (`app/Config/constants.php`, `app/Config/database.php`).

### 3. Install Composer Dependencies
```bash
composer install
```

### 4. Database Setup & Migrations
```bash
# Option A: Web Installer (/install) on a fresh empty DB + writable/ not locked yet
# Option B: CLI / phpMyAdmin import of the canonical single install SQL (125 tables, baseline seeds, migrations)
mysql -u root -p nexhire_db < database/hostinger_ready_database.sql

# Optional: rebuild database/hostinger_ready_database.sql & app/Config/install_schema.php from schema.sql + migrations
php scripts/build_install_sql.php

# Apply any incremental migrations added later
php database/migrate.php
```
*No default admin password is shipped cleanly in `database/hostinger_ready_database.sql`: create the initial super-admin via `/install` (or seed an active `role='admin'`, `admin_tier='super_admin'` account and use `php bin/admin_recovery.php` if locked out) and complete mandatory TOTP 2FA setup on first `/admin-login` (`/login/2fa/setup`).*

### 5. Start Local Development Server
```bash
# Serve from public/ using the front-controller router
php -S 127.0.0.1:8020 -t public public/index.php
```
The application will be live at `http://127.0.0.1:8020`.

---

## Hostinger Shared Hosting Deployment Steps

1. **Provision Database & Least-Privilege MySQL Users in hPanel:**
   - **Runtime App User (`DB_USER` / `DB_PASS`):** `SELECT, INSERT, UPDATE, DELETE` only.
   - **Migration & Backup User (`DB_MIGRATION_USER` / `DB_MIGRATION_PASS`):** DDL + DML (`SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES`) used by `database/migrate.php` and `BackupManager::restore()`.
   - Import `database/hostinger_ready_database.sql` via **phpMyAdmin -> Import**.
2. **Package & Upload:**
   - Run `php build_hostinger_zip.php` to generate `nexhire_deploy.zip` and synchronize `hostinger_live/` identically (automatically excluding `.env*`, `.git`, `tests/`, `docs/`, `qa-report/`, `scratch/`, `scripts/`, `*.md`, `vendor/composer/tmp-*`, static `sitemap*.xml`/`robots.txt`/`llms.txt`, and all files under `public/uploads/**` except `.htaccess` security guards).
   - Upload **only** `nexhire_deploy.zip` to `domains/yourdomain.com/public_html/` and extract it there.
   - Point domain Document Root to `.../public` if your plan allows (otherwise root `.htaccess` routes safely into `public/`). Keep `writable/` and `public/uploads/` writable (`0755`).
3. **Production `.env` & First-Time Setup:**
   - Copy `.env.example` to `.env` (`chmod 600 .env` — or complete `/install`), set `APP_ENV=production`, `APP_DEBUG=false`, `COOKIE_SECURE=true`, `COOKIE_SAMESITE=Lax`, `APP_URL=https://yourdomain.com`, non-root MySQL credentials, and unique `APP_KEY` / `JWT_SECRET` / `SCRAPER_CRON_TOKEN`.
   - `/robots.txt`, `/sitemap.xml`, `/sitemap-*.xml`, and `/llms.txt` are generated dynamically by [`PageController`](app/Controllers/PageController.php) for the active HTTPS host (never static `localhost` files); trigger an initial cache warm or SEO audit from **Admin -> SEO -> Sitemap**.
   - Full Hostinger checklist: [`docs/deployment/HOSTINGER_GUIDE.md`](docs/deployment/HOSTINGER_GUIDE.md).

---

## ⚙️ Cron & Background Workers

NexHire runs background workers for email delivery, job expiry, job alerts, database backups, and scrapers without any long-running daemons.

### Canonical Unified Cron Command (Hostinger hPanel -> Cron Jobs, every 5 minutes):
```bash
*/5 * * * * /usr/bin/php /home/uXXXX/domains/yourdomain.com/public_html/cron_hostinger.php >/dev/null 2>&1
```
Or via authenticated Web Cron URL:
```text
https://yourdomain.com/cron/run?token=<YOUR_64_CHAR_SCRAPER_CRON_TOKEN>
```

Individual CLI workers can also be run manually:
- `php cron_hostinger.php` — Unified Hostinger cron runner (email queue, expiry, alerts, backups, payment reconciliation, scheduled imports)
- `php cron_send_emails.php` — Processes outgoing queued notification emails
- `php cron_expire_jobs.php` — Flags expired job listings and notifies recruiters
- `php cron_match_alerts.php` — Dispatches job alert digests to matching job seekers
- `php cron_reconcile_payments.php` — Reconciles stale pending gateway payments & refunds
- `php cron_backup_db.php` / `php bin/cron_backup.php` — Generates compressed/encrypted backups in `writable/backups/`
- `php bin/cron_scheduled_imports.php` — Executes scheduled Data Exchange imports
- `php cron_run_scrapers.php` — Executes automated job scraper feeds

---

## 🔄 GitHub Actions CI & Deployment

Three workflows live under `.github/workflows/`:
- [`.github/workflows/ci.yml`](.github/workflows/ci.yml) — `"NexHire CI & Security Checks"`: PHP 8.2 syntax lint, Gitleaks secret scan, PHPStan Level 5, PHPUnit (`Unit,Feature`), and self-contained backend HTTP/DB tests.
- [`.github/workflows/gitleaks.yml`](.github/workflows/gitleaks.yml) — `"Gitleaks Secret Scanner"`: full-history secret detection against `.gitleaks.toml`.
- [`.github/workflows/deploy.yml`](.github/workflows/deploy.yml) — `"Deploy to Hostinger Production"`: runs after `"NexHire CI & Security Checks"` succeeds on `main`, packages `nexhire_deploy.zip` via `php build_hostinger_zip.php`, audits exclusions, and syncs via FTPS.

Required **GitHub Repository Secrets** (**Settings -> Secrets and variables -> Actions**) for FTPS deployment:
- `HOSTINGER_FTP_HOST`
- `HOSTINGER_FTP_USER`
- `HOSTINGER_FTP_PASS`

---

## 🧪 Testing & Static Analysis

Run the self-contained CI stages, PHPUnit suites, PHPStan static analysis, and backend integration tests locally:

```bash
# 1. Composer scripts (defined in composer.json)
composer lint
composer phpstan
composer test:unit
composer test          # runs php tests/run_ci_all.php --throwaway

# 2. Direct PHPStan & PHPUnit commands
php vendor/bin/phpstan analyse -c phpstan.neon --memory-limit=1G --no-progress
php vendor/bin/phpunit --configuration phpunit.xml --testsuite Unit,Feature

# 3. Targeted backend security & functional suites
php tests/backend/test_csrf_protection.php
php tests/backend/test_production_debug_mode_disabled.php
php tests/backend/test_production_error_handling.php

# 4. Build & audit clean Hostinger package
php build_hostinger_zip.php
```

See [`docs/audits/FINAL_SECURITY_AUDIT.md`](docs/audits/FINAL_SECURITY_AUDIT.md) and [`docs/testing/TESTING_STRATEGY.md`](docs/testing/TESTING_STRATEGY.md) for security and test documentation.

---

## 📖 Technical Documentation

All detailed architectural documentation, security reports, component guides, and deployment runbooks are indexed in [`docs/README.md`](docs/README.md):
- [Developer & Architecture Guide](docs/CODEBASE_GUIDE.md) — Architectural patterns, MVC + Service layer, security, and error handling
- [Scalable RESTful API Architecture](docs/API_ARCHITECTURE.md) — RESTful v1 specification, stateless Bearer token auth, envelopes, and endpoints
- [Modular UI Component Library](docs/COMPONENTS.md) — 9 reusable view components with parameters and code examples
- [State Management & Hydration](docs/STATE_MANAGEMENT.md) — Backend session state, hydration, pub/sub reactive store, and auto-save
- [Architecture & System Map](docs/architecture/COMPLETE_ARCHITECTURE_MAP.md)
- [Security Audit & Defense Hardening](docs/audits/FINAL_SECURITY_AUDIT.md)
- [Hostinger Deployment Guide](docs/deployment/HOSTINGER_GUIDE.md)
- [Database Schema Audit](docs/audits/DATABASE_AUDIT.md)
- [Testing Strategy](docs/testing/TESTING_STRATEGY.md)
