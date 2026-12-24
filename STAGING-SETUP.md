# NexHire Staging Setup Guide (Hostinger Shared Hosting)

Use this step-by-step checklist to create a safe **staging site** (`staging.yourdomain.com`) on Hostinger so we can test real Hostinger behavior, email delivery, and gateway sandbox webhooks without touching live users, live data, or real money.

> **Current Status:** **All staging tests are `NOT TESTED`** until you set up this staging environment and share the staging URL (and Basic Auth credentials if password-protected).

---

## 1. Create a Staging Subdomain in Hostinger hPanel

1. Log in to **Hostinger hPanel -> Domains -> Subdomains**.
2. Create a subdomain, for example: `staging.yourdomain.com`.
3. Note the folder Hostinger creates for it (for example `domains/yourdomain.com/public_html/staging/` or `domains/staging.yourdomain.com/public_html/`).
4. Enable **SSL / HTTPS** for `staging.yourdomain.com` under **Security -> SSL**.
5. Under **Advanced -> PHP Configuration**, confirm **PHP 8.2** (or **8.3**) is active, matching [`LAUNCH-GUIDE.md`](LAUNCH-GUIDE.md).

---

## 2. Create Its OWN Dedicated Staging MySQL Database

**Never share the production database with staging.**

1. Go to **hPanel -> Databases -> MySQL Databases**.
2. Create a brand-new empty database whose name **contains `staging`** (required by `bin/seed_test_data.php` safety checks), for example:
   - Database name: `u123456_nexhire_staging`
   - Database user: `u123456_stg_user` (with a strong unique password, never `root`)
3. Leave the database empty if you will run `/install`, or import [`hostinger_database/hostinger_ready_database.sql`](hostinger_database/hostinger_ready_database.sql) via **phpMyAdmin**.

---

## 3. Create a Separate Test Mail Account

Never send staging test emails from your real support/marketing inbox or to real users.

- **Option A (Hostinger test mailbox):** In **hPanel -> Emails**, create a dedicated mailbox such as `staging-noreply@yourdomain.com` with its own password.
- **Option B (Recommended sandbox inbox):** Create a free **Mailtrap Email Testing** (or Ethereal) SMTP sandbox inbox so every OTP, job alert, and application email is captured safely in a sandbox inbox instead of going to external addresses.

---

## 4. Deploy `nexhire_deploy.zip` to the Staging Subdomain

1. Build the clean Hostinger package locally on your machine:
   ```powershell
   php build_hostinger_zip.php
   ```
   This produces `nexhire_deploy.zip` (`tests/`, `test-results/`, `STAGING-SETUP.md`, `.env`, and `bin/seed_test_data.php` are all automatically excluded).
2. In **hPanel -> Files -> File Manager**, open the staging subdomain's `public_html/` directory.
3. Upload `nexhire_deploy.zip`, extract it directly into that staging `public_html/` folder, and delete `nexhire_deploy.zip` right after extraction.
4. Create `.env` inside the staging folder (permissions `0600`) copied from `.env.example`, using **staging-only** values:
   - `APP_ENV=staging`
   - `APP_DEBUG=false`
   - `APP_URL=https://staging.yourdomain.com`
   - `DB_NAME=u123456_nexhire_staging` (your separate staging DB)
   - `DB_USER=u123456_stg_user` / `DB_PASS=<staging_db_password>`
   - Generate fresh 64-char hex keys for `APP_KEY`, `JWT_SECRET`, and `SCRAPER_CRON_TOKEN`:
     ```bash
     php -r "echo 'APP_KEY=' . bin2hex(random_bytes(32)) . PHP_EOL . 'JWT_SECRET=' . bin2hex(random_bytes(32)) . PHP_EOL;"
     ```
   - `MAIL_ENABLED=true` with your **test/sandbox SMTP** host, port, username, and password
   - `CAPTCHA_LOCALHOST_BYPASS=false` (use test CAPTCHA site/secret keys if testing CAPTCHA, e.g., Cloudflare Turnstile test keys `1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`)
5. Run `https://staging.yourdomain.com/install` once (or import `hostinger_database/hostinger_ready_database.sql` via phpMyAdmin).

---

## 5. Use Gateway TEST-MODE Keys Only

Never put live/production payment keys in staging `.env` or Admin Settings:

- **Razorpay (Test Mode):** Use `rzp_test_...` Key ID, Test Key Secret, and a staging webhook secret pointing to `https://staging.yourdomain.com/webhook/razorpay`.
- **Stripe (Test Mode):** Use `pk_test_...`, `sk_test_...`, and a test `whsec_...` pointing to `https://staging.yourdomain.com/webhook/stripe`.
- **PhonePe (UAT Sandbox):** Set `PHONEPE_ENV=UAT` with UAT sandbox Merchant ID, Salt Key, and Salt Index.

---

## 6. Block Search Engines (`noindex`) and Lock Access with a Password

Search engines and random visitors must **never** see or index the staging site:

1. **Password Protection (HTTP Basic Auth):**
   - In **hPanel -> Advanced / Security -> Directory Privacy** (Password Protect Directories), select the staging subdomain's `public_html` folder, enable password protection, and create a staging username + password.
   - *(Note: When running Playwright against staging later, pass `STAGING_BASIC_USER` and `STAGING_BASIC_PASS` environment variables; the test kit supports HTTP Basic Auth automatically.)*
   - *(Important for gateway webhook tests: If Directory Privacy blocks `/webhook/*`, whitelist `/webhook/` in Apache or test webhook callbacks while temporarily allowing the gateway IP / path.)*

2. **Force `noindex` Everywhere on Staging:**
   - Add this single header rule at the top of the staging root `.htaccess` (on staging only):
     ```apache
     <IfModule mod_headers.c>
         Header always set X-Robots-Tag "noindex, nofollow, noarchive"
     </IfModule>
     ```
   - Also in **Admin -> SEO**, set `robots.txt` on staging to:
     ```text
     User-agent: *
     Disallow: /
     ```

---

## 7. Optional: Seed Fake Test Data on Staging

`bin/seed_test_data.php` is excluded from `nexhire_deploy.zip` so it can never reach production accidentally. To populate staging with fake users/jobs/sandbox payments:

1. Temporarily upload `bin/seed_test_data.php` via SSH/SFTP or File Manager into `staging/bin/seed_test_data.php`.
2. Run via SSH inside the staging root:
   ```bash
   APP_ENV=staging php bin/seed_test_data.php
   ```
   *(The script refuses to run unless `APP_ENV` is `testing` or `staging` AND `DB_NAME` contains `test` or `staging`.)*
3. Delete `staging/bin/seed_test_data.php` afterward if you want the staging tree identical to the clean package.

---

## 8. Staging Verification Status

| Check | Status | Notes |
|---|---|---|
| Staging Subdomain & HTTPS | `NOT TESTED` | Waiting for staging URL from owner |
| Staging Dedicated Database & `.env` | `NOT TESTED` | Waiting for staging environment |
| Staging `noindex` + HTTP Password Protection | `NOT TESTED` | Waiting for staging URL |
| Staging Test Email & Gateway Test-Mode Webhooks | `NOT TESTED` | Waiting for staging URL |
| Staging Playwright Kit Run (`BASE_URL=https://staging...`) | `NOT TESTED` | Waiting for staging URL |
| Staging Light Load (`<= 20` virtual users, 3 min max) | `NOT TESTED` | Waiting for staging URL |
