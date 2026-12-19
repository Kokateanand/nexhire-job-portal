# NexHire — Hostinger Shared Hosting Production Deployment Guide

Follow this checklist to deploy NexHire cleanly on **Hostinger Premium / Business Shared Hosting** (Apache / LiteSpeed, PHP 8.2+, MySQL / MariaDB).

---

## Architecture & Environment Rules

- **Runtime:** PHP 8.2+ (no Node.js, Python, Docker, or background socket daemons required).
- **Database:** MySQL / MariaDB via PDO prepared statements.
- **Web Server:** Apache / LiteSpeed (`public/index.php` front controller with hardened root & `public/.htaccess`).
- **Assets:** Pre-minified `.min.css` / `.min.js` bundles without `.map` source maps.

---

## Step 1: Create MySQL Database & Least-Privilege Users in Hostinger hPanel

1. Open **Hostinger hPanel -> Databases -> MySQL Databases**.
2. Create a database (e.g. `uXXXX_nexhire_db`) and provision **two distinct MySQL accounts** with strong unique passwords (`root` and empty passwords are strictly refused in `APP_ENV=production` by `app/Config/database.php`):
   - **Runtime Application User (`uXXXX_nexhire_app` -> `.env` `DB_USER` / `DB_PASS`):** Grant **DML privileges only** (`SELECT, INSERT, UPDATE, DELETE`) on `uXXXX_nexhire_db.*`. Do **not** grant `DROP`, `CREATE`, `ALTER`, `SUPER`, or `FILE`.
   - **Backup & Migration User (`uXXXX_nexhire_admin` -> `.env` `DB_MIGRATION_USER` / `DB_MIGRATION_PASS`, or run manually during maintenance):** Used only for `php database/migrate.php` and `BackupManager::restore()` (which executes `DROP TABLE IF EXISTS` and `CREATE TABLE`). Grant DDL + DML (`SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES`) on `uXXXX_nexhire_db.*`.
   ```sql
   -- Example least-privilege setup (on MySQL/MariaDB or via hPanel user privilege checkboxes)
   CREATE USER 'nexhire_app'@'localhost' IDENTIFIED BY '<STRONG_RANDOM_APP_PASSWORD>';
   GRANT SELECT, INSERT, UPDATE, DELETE ON `nexhire_db`.* TO 'nexhire_app'@'localhost';

   CREATE USER 'nexhire_migrator'@'localhost' IDENTIFIED BY '<STRONG_RANDOM_MIGRATION_PASSWORD>';
   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES
     ON `nexhire_db`.* TO 'nexhire_migrator'@'localhost';
   FLUSH PRIVILEGES;
   ```
   *(Note: If a shared hosting tier allows only one MySQL user on the database, limit `.env` runtime to the single app user and untick `DROP`/`ALTER`/`CREATE` outside scheduled upgrade/restore windows.)*
3. Keep the database empty if installing via the built-in `/install` wizard: **`nexhire_deploy.zip` intentionally excludes `.sql` dump files outside `database/migrations/`** and ships **`app/Config/install_schema.php`** (generated from `database/hostinger_ready_database.sql` + `scripts/build_install_sql.php`), so `/install` creates all canonical tables (`125` tables, `1,465` columns) and runs any pending migrations automatically without manual phpMyAdmin SQL upload. *(Optional manual phpMyAdmin path: import local `database/hostinger_ready_database.sql` from your computer, noting that zero user/admin accounts are pre-seeded.)*

---

## Step 2: Upload the Production Package (`nexhire_deploy.zip` from `build_hostinger_zip.php`)

1. Run `php build_hostinger_zip.php` locally to build **`nexhire_deploy.zip`** and keep `hostinger_live/` synced as its exact extracted mirror. Upload **only** `nexhire_deploy.zip` into your domain root directory (`domains/yourdomain.com/public_html/`) and extract it.
   *(Note: Never upload `.env`, `tests/`, `docs/`, `qa-report/`, AI tooling directories, `HOSTINGER_GUIDE.md`, SQL install dumps, or local `public/uploads/` files.)*
2. Confirm these protections exist on disk:
   - Root `.htaccess` blocks direct access to `app/`, `database/`, `vendor/`, `writable/`, and `.env*` files.
   - `public/.htaccess` forces HTTPS `301`, strips source maps, blocks `uploads/resumes|documents|kyc|reports|screenshots`, and routes requests into `public/index.php`.
   - `writable/` and `public/uploads/` remain writable (`0755`) for the PHP process.

> [!TIP]
> In Hostinger hPanel **Domains / Subdomains**, point Document Root directly to `.../public` if your plan allows it. If not, the included root `.htaccess` automatically routes all traffic safely into `/public/`.

---

## Step 3: Run the Self-Locking Web Installer (`/install`) or Configure `.env`

1. Visit `https://yourdomain.com/install` in your browser right after extracting `nexhire_deploy.zip`:
   - **Preflight Checks:** Verifies PHP `8.2+`, extensions (`pdo_mysql`, `zip`, `sodium` / `sodium_compat`, `openssl`, `mbstring`, `gd` or `imagick`, `curl`), directory permissions (`writable/`, `public/uploads/`), and `mod_rewrite` / `.htaccess` readiness.
   - **Site, Timezone & Database Test:** Configures your portal name, mandatory `https://` URL (in production), platform timezone, and tests the MySQL/MariaDB connection live before running schema creation (`app/Config/install_schema.php`) and pending migrations.
   - **Mail & Test Email:** Optionally configures SMTP settings (password stored AES-256-GCM encrypted in `site_settings` and `.env`) and sends an immediate test email verification before or on setup completion.
   - **Super Admin & Environment Keys:** Creates your first Super Administrator account (enforcing a strong 10+ character password with uppercase, lowercase, and digit, plus optional authenticator TOTP 2FA setup), generates unique 64-character hex `APP_KEY`, `JWT_SECRET`, and `SCRAPER_CRON_TOKEN`, and writes `.env` (`0600`) — or displays the exact `.env` values to copy manually if the server root folder is not writable.
   - **Permanent Lock:** Writes `writable/installed.lock`; after completion (or whenever any active administrator exists), every `/install` and `/install/*` URL returns **HTTP `404`**.
2. Or manually copy `.env.example` to `.env` inside your application root (`chmod 600 .env`) and generate three independent 64-character hex secrets via PHP CLI:
   ```bash
   php -r "echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL . 'JWT_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL . 'SCRAPER_CRON_TOKEN=' . bin2hex(random_bytes(32)) . PHP_EOL;"
   ```
3. Set mandatory production values in `.env`:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://yourdomain.com`
   - `API_CORS_ALLOWED_ORIGINS=https://yourdomain.com`
   - `COOKIE_SECURE=true`
   - `COOKIE_SAMESITE=Lax`
   - `PREFER_MINIFIED_ASSETS=true`
   - `REDIS_ENABLED=false` (use built-in pure-PHP file `Cache` + `PageCache`)
4. Configure production integrations (either in `.env` or encrypted inside **Admin -> Customization**):
   - **Hostinger SMTP:** `MAIL_ENABLED=true`, `MAIL_HOST=smtp.hostinger.com`, `MAIL_PORT=587`, `MAIL_ENCRYPTION=tls`, `MAIL_USERNAME=noreply@yourdomain.com`, `MAIL_PASSWORD=...`
   - **Payments:** Active `PAYMENT_GATEWAY` (`razorpay` | `stripe` | `phonepe` with `PHONEPE_ENV=PROD`) and corresponding live webhook secrets.
   - **CAPTCHA:** Turnstile (`CAPTCHA_PROVIDER=turnstile`) or Google reCAPTCHA v2 (`RECAPTCHA_ENABLED=true`).
   - **Web Push VAPID:** Click **Rotate Keys** once under **Admin -> Customization -> Calendar, Teams & Push** (pure PHP OpenSSL ES256 — zero external tools needed).

---

## Step 4: Configure WebRTC TURN Server (NAT / Mobile Relay)

Because Hostinger Shared Hosting runs standard HTTP/HTTPS only (no custom UDP coturn daemon on port `3478`), supply an external managed TURN relay (Cloudflare TURN, Metered.ca, Twilio Network Traversal Service, or a separate VPS running `coturn`):

- **Option A — Coturn Time-Limited HMAC Secret (Recommended):**
  Configure in `.env` or **Admin -> Customization -> Calendar, Teams & Push -> WebRTC Video Interviews & TURN Relay Servers**:
  - `WEBRTC_TURN_ENABLED=true`
  - `TURN_URLS=turn:turn.yourdomain.com:3478?transport=udp,turns:turn.yourdomain.com:5349?transport=tcp`
  - `TURN_STATIC_SECRET=<your_coturn_static_auth_secret>`
  - `TURN_TTL=3600`
- **Option B — Static TURN Credentials (Metered.ca / Managed TURN):**
  - `WEBRTC_TURN_ENABLED=true`
  - `TURN_URLS=turn:global.relay.metered.ca:80,turns:global.relay.metered.ca:443?transport=tcp`
  - `TURN_USERNAME=<provider_username>`
  - `TURN_CREDENTIAL=<provider_credential>`

All credentials are stored encrypted in `site_settings` (`enc2:` AES-256-GCM; legacy `enc:` supported) or server `.env` and are only issued to authenticated participants inside an authorized `/interview/room/{token}` session.

---

## Step 5: Database Migrations & Unified Hostinger Cron

1. If setting up via CLI/phpMyAdmin instead of `/install`, run `php database/migrate.php` (or **Admin -> Maintenance -> Run All Migrations** once signed in) to apply any pending migrations in `migration_history`.
2. Create your initial Super Admin account through `/install` (no hardcoded default demo/admin accounts are shipped in `database/hostinger_ready_database.sql` or `app/Config/install_schema.php`), and complete mandatory first-login TOTP 2FA setup at `/admin-login` (`/login/2fa/setup`).
3. Configure **ONE** Unified Hostinger Cron job (**hPanel -> Advanced -> Cron Jobs**, every `5` minutes `*/5 * * * *`):
   ```bash
   /usr/bin/php /home/uXXXX/domains/yourdomain.com/public_html/cron_hostinger.php
   ```
   Or trigger via secure Web Cron URL:
   ```text
   https://yourdomain.com/cron/run?token=<YOUR_64_CHAR_SCRAPER_CRON_TOKEN>
   ```
   `HostingerCronService` handles queued emails, job expiration, daily SQL backups, token pruning, and log rotation safely with non-blocking file locks.
4. Click **Admin -> SEO -> Sitemap -> Rebuild Sitemaps** once on your live domain, then verify `https://yourdomain.com/robots.txt`, `https://yourdomain.com/sitemap.xml`, and `https://yourdomain.com/llms.txt` all return HTTP `200` with your live HTTPS domain (no localhost URLs).

---

## Step 6: Ongoing Code Updates via Signed Ed25519 Packages (Admin > System Updates)

Instead of re-uploading the full codebase for minor releases, deploy **changed files only** from your local machine without overwriting `.env`, `public/uploads/`, or live database rows:

1. **One-Time Keypair Setup (Local Machine Only):**
   ```powershell
   php scripts/build_update_package.php --keygen
   php scripts/build_update_package.php --snapshot-baseline
   ```
   - `.keys/update_private.key` stays **strictly on your local computer** (never upload or commit it; it is excluded by `.gitignore` and `build_hostinger_zip.php`).
   - Only the 64-char hex Ed25519 **public key** goes into `app/Config/update.php` (or server `.env` `UPDATE_PUBLIC_KEY=`).
2. **Build & Sign Differential Update ZIP Locally:**
   ```powershell
   php scripts/build_update_package.php --version=2.2.8 --min-version=2.2.7 --changelog="[Fix] Summary of changes" --base-manifest=scripts/update_baselines/baseline_2.2.7.json
   ```
   *(Or specify exact changed files via `--files=app/Services/Example.php,public/css/site.min.css` or `--git-diff=v2.2.7..HEAD`.)*
3. **Apply Safely in Admin Panel:**
   - Open `https://yourdomain.com/admin/updates` as **Super Admin** (`admin_tier = 'super_admin'`).
   - Upload the signed `.zip` (`max 50 MB`), re-enter your password, and enter your current 6-digit 2FA authenticator code.
   - Before writing anything outside `writable/updates/`, NexHire verifies the Ed25519 signature, every file SHA-256 checksum, version upgrade order, free disk space, target allowlist (`app/`, `public/` excluding `public/uploads`, `database/migrations/`, `vendor/`, `cron/`, `cron_*.php`, `bin/cron_*.php`), and blocks traversal (`..`), drive letters, null bytes, trailing dots/spaces, symlinks, `.env`, `writable/`, `public/uploads/`, `bin/admin_recovery.php`, and `backups/`.
   - It then enables HTTP 503 Maintenance Mode, creates a full DB backup (`BackupManager`) and replaced-file snapshot (`writable/updates/rollbacks/`), copies files atomically, runs pending migrations, runs Home/Login/Admin/DB health checks, and updates `version_metadata.json` + `system_updates` + audit log only on success.
   - If any migration or health check fails (or if you click **Rollback Last Update**), files, new files, and DB state are automatically restored cleanly.
4. **Update Local Baseline After Release:**
   ```powershell
   php scripts/build_update_package.php --snapshot-baseline --version=2.2.8
   ```

---

## Step 7: Cloudflare (Free Plan) WAF, Rate-Limiting & Bot Flood Protection

Before flood or botnet requests consume your Hostinger PHP workers or MySQL limits, place **Cloudflare (Free Plan)** in front of your Hostinger domain:

1. **DNS & Real-IP Forwarding:**
   - Enable Cloudflare Proxy (orange cloud) on `@` and `www` A/CNAME records and set SSL/TLS mode to **Full (strict)**.
   - Set `CLOUDFLARE_ENABLED=true` in `.env` so `RateLimiter::getClientIp()` validates Cloudflare Anycast proxy CIDRs and extracts the true visitor IP from `CF-Connecting-IP` (preventing shared-proxy rate-limit collisions and spoofed headers).
2. **Cloudflare Free Plan Rate-Limiting Rule (Auth Endpoints):**
   - Under **Cloudflare Dashboard -> Security -> WAF -> Rate limiting rules**, create your free rule:
     - **Rule name:** `Protect Auth & Token Endpoints`
     - **Field / Expression:**
       ```text
       (http.request.uri.path in {"/login" "/admin-login" "/register" "/register/recruiter" "/forgot-password" "/verify-otp" "/api/v1/auth/token"} and http.request.method eq "POST")
       ```
     - **Requests / Period:** `10` requests per `10 seconds` (Free tier max window)
     - **Action:** `Managed Challenge` (or `Block` for `10 seconds`)
3. **Custom WAF Rules (Free Plan includes 5 rules):**
   - Add a Managed Challenge rule for aggressive `POST` requests to `/contact`, `/resend-otp`, or `/api/chatbot/message` lacking standard browser headers.
4. **"I'm Under Attack Mode" + NexHire Emergency Mode:**
   - During a live DDoS or credential-stuffing spike:
     1. Toggle **Cloudflare -> Security -> Overview -> I'm Under Attack Mode** (`ON`) to issue edge JS/Turnstile challenges before requests hit Hostinger.
     2. Enable **Admin -> Security Shield -> Security Emergency Mode** (`ON`) to tighten global & per-IP rate limits, halve PHP concurrency worker slots, pause public registrations, and force strict CAPTCHA verification.
5. **Caching Safety Note:**
   - Never apply a Cloudflare "Cache Everything" rule to `/admin*`, `/seeker*`, `/recruiter*`, `/login*`, `/api*`, or requests carrying `nexhire_session` / `PHPSESSID` cookies.

---

## Step 8: Admin Break-Glass CLI Recovery (`bin/admin_recovery.php`)

If an administrator is locked out due to a forgotten password, lost 2FA device, broken CAPTCHA configuration, brute-force IP lockout, or Emergency Mode, connect via Hostinger SSH / Terminal and run:

```bash
php bin/admin_recovery.php --status
php bin/admin_recovery.php --email=admin@yourdomain.com --all --password="NewStrongAdminPass!2026"
```

Targeted flags are also supported individually:
- `--reset-password --password="..."` (or `--generate` for a strong random password)
- `--disable-2fa`
- `--reset-captcha` (use `--clear-keys` as well to wipe broken DB override keys)
- `--disable-emergency`
- `--unlock`

---

## Step 9: Moving Local Data & Uploads to Live Hostinger (Local-to-Live Migration Guide)

Follow this exact sequence to migrate an existing local site (`localhost` / XAMPP) cleanly to live Hostinger without exposing secrets or leaving `localhost` URLs in your database or sitemaps:

### 9.1 Export Local Data, Settings & Media
1. **Option A — Full Backup Archive (Recommended):**
   - Sign in locally at **Admin -> System -> Maintenance** (`/admin/maintenance`).
   - Under **Backup Manager**, create a **Database** or **Uploads + Database** backup (`BackupManager` archives database rows plus both `public/uploads/` and private `writable/uploads/`). Note the backup filename in `writable/backups/` and its `.sha256` checksum.
2. **Option B — Structured Entity & Settings Sync:**
   - Open **Admin -> System -> Data Exchange** (`/admin/data-exchange`) to export any specific dataset (`jobs`, `companies`, `recruiters`, `users`, `categories`, `locations`, `blogs`, `faqs`, `pages`, `menus`, `plans`, `email_templates`, `seo_page_metadata`, `redirects`, etc.) as CSV, XLSX, or JSON (secret/hash fields are stripped automatically).
   - Export theme, colors, and general settings from **Admin -> Data Exchange -> Site Settings JSON** or **Admin -> Customization -> Settings Sync**.
3. **Verify Upload Folders Locally:**
   - Check `public/uploads/` (`avatars`, `company_logos`, `blogs`, `ads`, `images`) and private `writable/uploads/` (`resumes`, `documents`, `kyc_documents`, `reports`, `screenshots`).

### 9.2 Upload Clean Application Code Only
1. Locally run:
   ```powershell
   php build_hostinger_zip.php
   ```
   This builds **`nexhire_deploy.zip`** and refreshes **`hostinger_live/`** as an exact mirror with `0` forbidden files (excludes `.env`, `.sql` dumps, `HOSTINGER_GUIDE.md`, `tests/`, `docs/`, `qa-report/`, `.agents/`, and local `public/uploads/` files while keeping `.htaccess` guards).
2. Upload **`nexhire_deploy.zip`** to `/home/uXXXX/domains/yourdomain.com/public_html/` via Hostinger File Manager or FTPS and extract it (never zip or upload local `.env`, `HOSTINGER_GUIDE.md`, or raw dev `schema.sql`).

### 9.3 Upload Media Folders Preserving `.htaccess` Security Guards
1. Via FTPS / File Manager, upload local media files into:
   - `public/uploads/` (public logos, avatars, blog banners, ad images)
   - `writable/uploads/` (private candidate resumes, KYC docs, report proofs)
2. Ensure **every** subfolder keeps its `.htaccess` file intact (`Require all denied` / PHP script execution disabled) and permissions are directory `0755` / file `0644`. Never overwrite `.htaccess` guards during upload.

### 9.4 Create Production `.env` on Hostinger (`chmod 600`)
Create `.env` directly inside `/home/uXXXX/domains/yourdomain.com/public_html/.env` (never committed to Git or zipped inside deployment packages) with strong live values:

```ini
APP_NAME="YourPortalName"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://yourdomain.com
API_CORS_ALLOWED_ORIGINS=https://yourdomain.com

# Separate 64-char hex secrets (never reuse localhost dev keys!)
APP_KEY=<64-hex-chars>
JWT_SECRET=<64-hex-chars>
SCRAPER_CRON_TOKEN=<64-hex-chars>

# Least-privilege MySQL runtime user + optional migration user
DB_HOST=localhost
DB_PORT=3306
DB_NAME=uXXXX_nexhire_db
DB_USER=uXXXX_nexhire_app
DB_PASS=<STRONG_APP_PASSWORD>
DB_MIGRATION_USER=uXXXX_nexhire_migrator
DB_MIGRATION_PASS=<STRONG_MIGRATOR_PASSWORD>

# Strict HTTPS session cookies
COOKIE_SECURE=true
COOKIE_HTTPONLY=true
COOKIE_SAMESITE=Lax
PREFER_MINIFIED_ASSETS=true
REDIS_ENABLED=false

# Reverse proxy / Cloudflare real visitor IP
CLOUDFLARE_ENABLED=true
TRUSTED_PROXIES=

# SMTP Mail (Hostinger)
MAIL_ENABLED=true
MAIL_DRIVER=smtp
MAIL_HOST=smtp.hostinger.com
MAIL_PORT=587
MAIL_ENCRYPTION=tls
MAIL_USERNAME=noreply@yourdomain.com
MAIL_PASSWORD=<EMAIL_PASSWORD>
MAIL_FROM_ADDRESS=noreply@yourdomain.com
MAIL_FROM_NAME="YourPortalName"
```

### 9.5 Import Local Data on Hostinger, Rewrite `APP_URL`, and Run Migrations
1. If starting from `/install`, complete the fresh installer once (creates initial tables & `writable/installed.lock`), or upload your encrypted/zipped backup into `writable/backups/` on Hostinger (`Admin -> Maintenance -> Upload Backup`).
2. **Restore Backup (Replace Mode):** Use **Admin -> Maintenance -> Restore Backup** (or upload SQL via **Admin -> Maintenance -> Database Import** typing `IMPORT` — both take an automatic pre-operation safety snapshot first).
3. **Rewrite Old Local URLs:** Open **Admin -> Maintenance -> Site URL Migration** (`/admin/maintenance/backups/url-migrate`), preview matches (`http://localhost` / `http://127.0.0.1` -> `https://yourdomain.com`), and execute safe replacement (handles SQL strings, JSON blobs, and PHP serialized payloads safely).
4. **Apply Pending Schema Migrations:** In **Admin -> Maintenance**, type `MIGRATE` and click **Run All Pending** (`/admin/maintenance/run-all-migrations`, which creates a `premigration_safety` snapshot automatically before migrating).
5. **Security Check:** Reset or disable any demo/local test accounts, verify admin 2FA is active, and verify CAPTCHA provider keys (Turnstile or reCAPTCHA) are set in **Admin -> Customization** or `.env` (production CAPTCHA fails closed when enabled without keys).

### 9.6 Configure Hostinger Cron Jobs (**hPanel -> Advanced -> Cron Jobs**)
Configure the primary unified Hostinger runner every **5 minutes** (`*/5 * * * *`):
```bash
/usr/bin/php /home/uXXXX/domains/yourdomain.com/public_html/cron_hostinger.php > /dev/null 2>&1
```
`HostingerCronService` automatically runs (with file locks & heartbeat logging):
- Email queue dispatch (`cron_send_emails.php`) & job alert digests (`cron_match_alerts.php`)
- Expired job deactivation (`cron_expire_jobs.php`)
- Payment reconciliation (`cron_reconcile_payments.php`)
- Daily SQL backups (`bin/cron_backup.php`)
- Scheduled Data Exchange remote CSV / Google Sheet imports (`bin/cron_scheduled_imports.php`, or run standalone via `/usr/bin/php .../bin/cron_scheduled_imports.php` hourly `0 * * * *`)
- Scraper batch runs (`cron_run_scrapers.php`) & log/token cleanup

### 9.7 Clear Caches & Regenerate Sitemap
1. Clear file/page caches from **Admin -> Maintenance -> Clear Cache**.
2. Open **Admin -> SEO -> Sitemap** (`/admin/seo/sitemap`) and click **Rebuild Sitemaps** (`POST /admin/seo/sitemap/regenerate` -> `SeoService::regenerateSitemap()`).
3. Verify in a clean browser/curl session that these return **HTTP `200`** with `https://yourdomain.com` URLs and **zero** `localhost` references:
   - `https://yourdomain.com/`
   - `https://yourdomain.com/jobs`
   - `https://yourdomain.com/sitemap.xml`
   - `https://yourdomain.com/robots.txt`
   - `https://yourdomain.com/llms.txt`


