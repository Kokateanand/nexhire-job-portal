# Production Deployment Checklist & Hostinger Shared Hosting Guide

**Project**: NexHire Job Portal  
**Platform**: Hostinger Premium Shared Hosting (Apache / LiteSpeed, Pure-PHP 8.2 / 8.3, MySQL 8.0 / MariaDB)  
**Date**: December 7, 2026  
**Status**: Production Packaging & Signed-Update Verified Checklist  

---

## 1. Pre-Deployment Readiness Check

Before deploying to your live Hostinger account, verify that all prerequisites are satisfied:

- [ ] **Runtime & Extensions Verified**:
  - Confirm PHP 8.2 or 8.3 is active in hPanel &rarr; Advanced &rarr; PHP Configuration.
  - Confirm required PHP extensions are enabled: `pdo_mysql`, `mbstring`, `zip`, `gd`, `intl`, `curl`, `json`, `openssl`, `fileinfo` (and `sodium` if available; `paragonie/sodium_compat` pure-PHP Ed25519 verifier is bundled as fallback).
- [ ] **Environment Configuration (`.env`) Prepared**:
  - Create a production-ready `.env` file for your Hostinger server (do **NOT** commit to Git):
    ```ini
    APP_NAME="NexHire"
    APP_ENV="production"
    APP_DEBUG="false"
    APP_URL="https://yourdomain.com"

    DB_HOST="localhost"
    DB_PORT="3306"
    DB_NAME="uXXXXX_nexhire"
    DB_USER="uXXXXX_dbuser"
    DB_PASS="StrongGeneratedPassword123!"

    SESSION_DRIVER="file"
    SESSION_LIFETIME="86400"
    SESSION_SECURE="true"
    SESSION_HTTPONLY="true"
    SESSION_SAMESITE="Lax"

    MAIL_DRIVER="smtp"
    MAIL_HOST="smtp.hostinger.com"
    MAIL_PORT="465"
    MAIL_USERNAME="noreply@yourdomain.com"
    MAIL_PASSWORD="YourEmailPassword123!"
    MAIL_ENCRYPTION="ssl"
    MAIL_FROM_ADDRESS="noreply@yourdomain.com"
    MAIL_FROM_NAME="NexHire Job Portal"

    CAPTCHA_PROVIDER="turnstile" # or recaptcha_v2
    TURNSTILE_SITE_KEY="0x4AAAAAA..."
    TURNSTILE_SECRET_KEY="0x4AAAAAA..."
    ```

---

## 2. Hostinger Server & PHP Setup (hPanel)

Configure your hosting environment in **Hostinger hPanel**:

1. **Set PHP Engine Version**:
   - Go to **hPanel** &rarr; **Advanced** &rarr; **PHP Configuration**.
   - Select **PHP 8.2** or **PHP 8.3** (Recommended: 8.3).
   - Click **Save**.

2. **Verify / Enable Required PHP Extensions**:
   - In **PHP Extensions** tab, ensure the following are enabled (ticked):
     - `pdo_mysql`
     - `mbstring`
     - `zip`
     - `gd`
     - `intl`
     - `curl`
     - `json`
     - `openssl`
     - `fileinfo`

3. **Configure PHP Directives (`.user.ini`)**:
   - Confirm `public/.user.ini` contains the recommended memory and execution limits:
     ```ini
     upload_max_filesize = 50M
     post_max_size = 55M
     memory_limit = 256M
     max_execution_time = 120
     display_errors = Off
     log_errors = On
     error_log = /home/uXXXXX/public_html/writable/logs/php_errors.log
     ```

4. **SSL / HTTPS Configuration**:
   - Go to **hPanel** &rarr; **Security** &rarr; **SSL**.
   - Ensure a **Let's Encrypt SSL Certificate** is active for your domain and `Force HTTPS` is turned on.

---

## 3. Step-by-Step File Packaging & Upload

### A. Prepare the Clean Deployment Archive (Local Machine)
Always generate the initial production code archive using the sanitized packager **`build_hostinger_zip.php`** so local secrets (`.env`), private signing keys (`.keys/`), local runtime data (`writable/`), user uploads, tests, and AI/dev tooling are NEVER shipped in the zip:

**Included cleanly in `nexhire_deploy.zip`:**
- `app/` (Controllers, Models, Core, Views, Config including `app/Config/update.php` public verifying key, Services)
- `cron/`, `cron_*.php`, & `bin/cron_*.php` (Scheduled CLI scripts)
- `database/migrations/` (Schema migrations for `php database/migrate.php`)
- `public/` (Web root: `index.php`, `.htaccess`, `.user.ini`, `css/`, `js/`, images — dynamic `robots.txt`, `sitemap*.xml`, and `llms.txt` are routed via `public/.htaccess`)
- Empty protected directory skeletons created automatically inside the zip (`writable/*` and `public/uploads/*` with `.htaccess` deny rules & `index.html` guards)
- `vendor/` (Production Composer dependencies from `--no-dev`, `composer.json`, `composer.lock`, `version_metadata.json`)

**Strictly EXCLUDED (NEVER zip or upload from local dev machine):**
- `.env`, `.env.testing`, `.env.local`, `hostinger_env.env` (create production `.env` directly on Hostinger after extraction!)
- `.keys/` & `*.key` (Ed25519 private signing key stays strictly offline on your computer)
- `writable/*` local backups, sessions, logs, cache, staged zips
- `public/uploads/*` local test uploads, `public/screenshots/`
- `.git/`, `.github/`, `.agents/`, `scratch/`, `tests/`, `docs/`, `qa-report/`, `scripts/`, `node_modules/`

Build the clean deployment zip:
```powershell
composer install --no-dev --optimize-autoloader
php build_hostinger_zip.php
```
*(After deploying initial code, upload or create `.env` directly inside `/home/uXXXXX/public_html/.env` with `chmod 600`—never include `.env` or live `writable/` data in deployment zips.)*

### B. Upload to Hostinger
1. Open **hPanel** &rarr; **Files** &rarr; **File Manager** (or connect via SFTP/FTPS).
2. Navigate to your domain's root folder (typically `/home/uXXXXX/public_html`).
3. Upload `nexhire_deploy.zip`.
4. Right-click &rarr; **Extract** directly into `/home/uXXXXX/public_html`.
5. Delete `nexhire_deploy.zip` after extraction.

### C. Web Root & Apache Rewrite Setup
Hostinger domains point by default to `public_html`. Choose one of the following two standard configurations:

**Method 1: Point Domain Document Root to `/public` (Recommended)**
- In **hPanel** &rarr; **Websites** &rarr; **Dashboard** &rarr; **Domain Settings**, change the Document Root from `public_html` to `public_html/public`.
- No further root `.htaccess` changes needed.

**Method 2: Root `.htaccess` Forwarding (If Document Root cannot be altered)**
- Ensure the root `.htaccess` in `public_html/` redirects all traffic to the `public/` directory:
  ```apache
  <IfModule mod_rewrite.c>
      RewriteEngine On
      RewriteRule ^$ public/ [L]
      RewriteRule (.*) public/$1 [L]
  </IfModule>
  ```

---

## 4. File & Directory Permissions Configuration

Set correct permissions via File Manager or SSH terminal to ensure strict security:

| Directory / File | Permission | Purpose |
| :--- | :---: | :--- |
| All PHP source files in `app/`, `cron/` | `0644` | Readable by web server; non-writable |
| Configuration file `.env` | `0600` / `0640` | Strictly protected secret credentials |
| `public/` and subfolders (`css/`, `js/`) | `0755` | Static assets readable by web visitors |
| `public/uploads/` | `0755` | Writable for candidate avatars, company logos |
| `public/uploads/resumes/` | `0755` | Protected resume storage (enforced by `.htaccess`) |
| `public/uploads/kyc/` | `0755` | Protected KYC documents (enforced by `.htaccess`) |
| `writable/backups/` | `0755` | Backups storage (enforced by `.htaccess Deny from all`) |
| `writable/logs/` | `0755` | Application error logs (enforced by `.htaccess Deny from all`) |
| `writable/cache/` | `0755` | File cache storage (enforced by `.htaccess Deny from all`) |

Verify that access to sensitive directories is blocked by requesting `https://yourdomain.com/writable/backups/` or `https://yourdomain.com/.env` in a browser. It **must return HTTP 403 Forbidden**.

---

## 5. Database Setup & Migration Execution Order

1. **Create MySQL Database & Least-Privilege Users in hPanel**:
   - Go to **hPanel** &rarr; **Databases** &rarr; **MySQL Databases**.
   - Create a database: e.g. `uXXXXX_nexhire`.
   - Create a **runtime application user** (`DB_USER=uXXXXX_dbuser`) granted **DML only** (`SELECT, INSERT, UPDATE, DELETE`) and a **separate backup/migration user** (`DB_MIGRATION_USER=uXXXXX_migrator`, used for `DROP TABLE`/DDL during `/install`, `BackupManager::restore()`, and migrations) with full schema privileges (as detailed in `docs/deployment/HOSTINGER_GUIDE.md`). If your plan permits only one MySQL user, restrict `DROP`/`ALTER`/`CREATE` outside maintenance windows.
   - Collation: `utf8mb4_unicode_ci`.

2. **Initialize Database & Admin Account via `/install` (Recommended) or CLI Migrations**:
   - Ensure the database is empty, visit `https://yourdomain.com/install`, and let the self-locking installer initialize all canonical schema tables from `app/Config/install_schema.php`, apply pending migrations, configure `APP_KEY`/`JWT_SECRET`/`SCRAPER_CRON_TOKEN`, create your first Super Administrator (no default/demo users exist in fresh installs), and write `writable/installed.lock`.
   - If moving data from local XAMPP instead of a fresh install, follow **Step 9: Moving Local Data & Uploads to Live Hostinger** in `docs/deployment/HOSTINGER_GUIDE.md` (BackupManager restore + URL replacement `localhost -> https://yourdomain.com` + `Admin -> Maintenance -> Run All Pending` migrations).

---

## 6. Scheduled Cron Jobs Setup (Hostinger hPanel)

Automated maintenance tasks must be scheduled in **Hostinger hPanel** &rarr; **Advanced** &rarr; **Cron Jobs**.

Select **Custom** schedule and enter the real unified cron command:

| Task Name | Schedule | Cron Expression | Exact Command Line |
| :--- | :--- | :---: | :--- |
| **Unified Hostinger Maintenance Runner** (emails, job expiry, backups, payment reconciliation, scheduled Data Exchange feeds, heartbeats) | Every 5 minutes | `*/5 * * * *` | `/usr/bin/php /home/uXXXXX/domains/yourdomain.com/public_html/cron_hostinger.php > /dev/null 2>&1` |
| **Standalone Scheduled Data Exchange Imports** (optional direct frequency) | Hourly | `0 * * * *` | `/usr/bin/php /home/uXXXXX/domains/yourdomain.com/public_html/bin/cron_scheduled_imports.php > /dev/null 2>&1` |
| **Standalone Payment Reconciliation** (optional fast retry) | Every 15 minutes | `*/15 * * * *` | `/usr/bin/php /home/uXXXXX/domains/yourdomain.com/public_html/cron_reconcile_payments.php > /dev/null 2>&1` |

*For XML Sitemap regeneration, open **Admin -> SEO -> Sitemap -> Rebuild Sitemaps** (`/admin/seo/sitemap/regenerate`) after domain migration or content updates; `/sitemap.xml`, `/robots.txt`, and `/llms.txt` are served dynamically via `public/index.php`.*

> *Replace `/home/uXXXXX/domains/yourdomain.com/public_html` with the exact absolute path displayed in your Hostinger hPanel.*

---

## 7. Initial System Backup Generation

Immediately after completing file uploads and database migration, generate an initial full backup:

1. Log in to your live site as Admin: `https://yourdomain.com/login`.
2. Navigate to **Admin Dashboard** &rarr; **System Maintenance** (`/admin/maintenance`).
3. Under **Create Backup**, select:
   - **Type**: `Full Backup (Database + Uploads)`
   - **Notes**: `Initial Post-Deployment Golden Master`
4. Click **Create Backup Now**.
5. Once complete, click **Download** to store a secure off-site copy of the initial backup ZIP and `manifest.json`.

---

## 8. Post-Launch Manual SEO & Search Engine Verification

To ensure fast indexing by Google, Bing, and AI search engines, perform these steps immediately after launch:

1. **Google Search Console**:
   - Go to [Google Search Console](https://search.google.com/search-console).
   - Add property: `https://yourdomain.com`.
   - Verify via HTML tag, DNS TXT record, or upload the verification file to `public/`.
   - Submit Sitemap: `https://yourdomain.com/sitemap.xml`.
   - Confirm status: **Success**.

2. **Bing Webmaster Tools & IndexNow**:
   - Go to [Bing Webmaster Tools](https://www.bing.com/webmasters).
   - Import from Google Search Console or add domain directly.
   - Verify ownership.
   - Navigate to **IndexNow** section; enter your IndexNow API key (stored in `/admin/seo/integrations`).
   - Submit URL: `https://yourdomain.com`.

3. **Verify `robots.txt` & AI Bots**:
   - Visit `https://yourdomain.com/robots.txt` and confirm:
     - `Googlebot`, `Bingbot`, `Slurp`, `DuckDuckBot` are allowed.
     - AI engines (`GPTBot`, `ClaudeBot`, `PerplexityBot`, `Google-Extended`, `Amazonbot`, `Bytespider`) are permitted as configured in `/admin/seo/robots`.
     - Administrative routes (`/admin/`, `/seeker/`, `/recruiter/`, `/login`, `/register`) are disallowed.
     - Sitemap index directive points to `https://yourdomain.com/sitemap.xml`.

4. **Verify `llms.txt`**:
   - Visit `https://yourdomain.com/llms.txt` and confirm valid Markdown structured summary for AI assistants.

5. **Live SEO Bot Tracker**:
   - Check `/admin/seo/dashboard` after 24–48 hours to view real-time crawler logs in the **Live Search Engine & AI Bot Activity** card.

---

## 9. Incremental Signed Updates & Emergency Rollback Plan

1. **Sign & Apply Incremental Updates (`Admin > System Updates`):**
   - For subsequent releases, build a signed differential update zip locally (`php scripts/build_update_package.php --version=X.Y.Z --base-manifest=...`) using your local `.keys/update_private.key`.
   - Upload in **Admin &rarr; System Updates** (`/admin/updates`) with super-admin password + 2FA confirmation. Automatic DB + file snapshots, health checks, and one-click **Rollback Last Update** remain available without touching `.env` or `public/uploads/`.

2. **Rollback Plan (Emergency Manual / UI Rollback):**
   - **In-App Rollback:** Use **Rollback Last Update** in **Admin &rarr; System Updates** (restores pre-update files, removes newly added files, and restores database snapshot).
   - **Manual DB Rollback:** Restore pre-deployment dump via `BackupManager` or phpMyAdmin.
   - **Manual Code Rollback:** Re-extract the previous clean `nexhire_deploy.zip` (never overwriting `.env` or `public/uploads/`).
   - **Clear Cache & Check Readiness:** Purge `writable/cache/` and verify `https://yourdomain.com/`, `https://yourdomain.com/login`, and `https://yourdomain.com/robots.txt` return HTTP `200`.

---

## 10. Final Verification Sign-Off Checklist

- [ ] All public pages load with HTTP 200 and HTTPS padlock.
- [ ] Job search, filters, and pagination work with query strings preserved.
- [ ] User and Recruiter registration, login, and OTP workflows function properly.
- [ ] Job application submission works with zero duplicate entries.
- [ ] File uploads (resumes, logos) work; direct script execution in `/uploads/` is blocked.
- [ ] Admin SEO Command Center (`/admin/seo/dashboard`) displays real metrics.
- [ ] Scheduled cron jobs (`cron_hostinger.php` / `/cron/run`) are firing according to hPanel task logs.
- [ ] `GET https://yourdomain.com/robots.txt`, `/sitemap.xml`, and `/llms.txt` serve live domain URLs cleanly (zero `localhost`).
