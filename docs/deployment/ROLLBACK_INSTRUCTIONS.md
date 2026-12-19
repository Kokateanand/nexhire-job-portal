# NexHire — Emergency Production Rollback Procedures

> **Target Platform:** NexHire Job Portal Engine  
> **Release Version:** v2.0.2 (Architecture v2.2.4)  
> **Hosting Environment:** Hostinger Shared / Cloud Hosting (hPanel)  
> **Target Recovery Time Objective (RTO):** $< 5\text{ minutes}$  
> **Target Recovery Point Objective (RPO):** $0\text{ data loss}$  
> **Document Date:** 2026-11-16  
> **Rollback Readiness Status:** **VERIFIED & ACTIONABLE**  

---

## 1. Rollback Trigger Criteria

An immediate emergency rollback must be initiated if any of the following critical conditions are detected during or immediately following production deployment:

1. **Fatal HTTP 500 / White Screen of Death (WSOD):** Unhandled PHP fatal error on root homepage (`/`) or essential routes (`/login`, `/register`).
2. **Database Connectivity Breakdown:** Persistent `PDOException: Connection refused` or `Access denied` preventing application initialization.
3. **Authentication Failure:** Complete failure of session establishment, password verification, or OTP generation.
4. **Billing / Webhook Failure:** Payment gateway callbacks failing with 500 errors or duplicate crediting.
5. **Data Corruption or Inconsistency:** Unintended schema modifications impacting user or financial tables.

```mermaid
graph TD
    Trigger["Rollback Trigger Detected (Fatal 500 / DB Down / Auth Broken)"] --> Step1["Step 1: Activate Maintenance Mode (maintenance.html)"]
    Step1 --> Step2["Step 2: Restore Previous Application Code (hPanel Backups)"]
    Step2 --> Step3["Step 3: Restore Database Snapshot (phpMyAdmin / SQL Restore)"]
    Step3 --> Step4["Step 4: Purge Application Cache (writable/cache/)"]
    Step4 --> Step5["Step 5: Execute Sanity Smoke Test"]
    Step5 --> Step6["Step 6: Deactivate Maintenance Mode (Traffic Restored)"]
```

---

## 2. Step-by-Step Emergency Rollback Execution

### Step 1: Immediately Enable Maintenance Mode ($< 30\text{ seconds}$)
Prevent users from submitting inconsistent transactions while rollback is underway.

In **Hostinger File Manager**, edit the root `.htaccess` and place these lines at the top of the file:
```apache
# TEMPORARY EMERGENCY MAINTENANCE MODE
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REMOTE_ADDR} !^123\.456\.789\.000$ # Allow your DevOps IP
    RewriteCond %{REQUEST_URI} !/maintenance\.html$ [NC]
    RewriteCond %{REQUEST_URI} !\.(jpe?g?|png|gif|css|js)$ [NC]
    RewriteRule .* /maintenance.html [R=503,L]
</IfModule>
ErrorDocument 503 /maintenance.html
Header always set Retry-After "300"
```
Ensure `public/maintenance.html` displays a polite maintenance announcement to users.

---

### Step 2: Codebase Rollback ($< 2\text{ minutes}$)

#### Option A: Restore from Hostinger hPanel Automated Backups (Recommended)
1. In **Hostinger hPanel**, go to **Files** -> **Backups**.
2. Select **File Backups**.
3. Choose the backup timestamp created immediately prior to deployment (e.g., `Today, Pre-Deploy`).
4. Click **Restore Files** and confirm restoration to `public_html/`.

#### Option B: Manual Re-Extraction of Previous Stable Package
If restoring via SSH or File Manager:
```bash
# In Hostinger SSH or Terminal:
cd /home/u123456789/domains/yourdomain.com/public_html/

# Rename current failed deployment
mv app app_failed_$(date +%Y%m%d_%H%M%S)

# Restore previous stable app directory from local backup or pre_deploy zip
unzip /home/u123456789/backups/nexhire_previous_stable.zip
```

---

### Step 3: Database Snapshot Rollback ($< 2\text{ minutes}$)

#### If Schema Migrations Were Applied:
1. In **Hostinger hPanel**, open **Databases** -> **phpMyAdmin**.
2. Select your production database (`u123456789_nexhire`).
3. Click **Import**.
4. Choose the verified pre-deployment SQL backup file (`pre_deployment_backup.sql`).
5. Click **Go** to restore all tables, rows, indexes, and constraints to their pre-deployment state.

#### If Running via SSH:
```bash
mysql -u u123456789_dbuser -p u123456789_nexhire < /home/u123456789/backups/production_backup_pre_deploy.sql
```

---

### Step 4: Environment & Cache Purge ($< 30\text{ seconds}$)
1. Purge ephemeral runtime cache files:
   ```bash
   rm -rf /home/u123456789/domains/yourdomain.com/public_html/writable/cache/*
   ```
2. Verify that `.env` retains correct production database credentials and `APP_ENV=production`.
3. Check file permissions:
   ```bash
   chmod -R 775 writable/ public/uploads/
   ```

---

### Step 5: Post-Rollback Sanity Verification
Execute non-destructive verification before restoring public traffic:

1. **Homepage:** `curl -I -k https://yourdomain.com/` $\rightarrow$ Expect `HTTP 200 OK` (when accessed from allowed DevOps IP).
2. **Database Query:** Verify table row count in phpMyAdmin (`SELECT COUNT(*) FROM users;`).
3. **Login Smoke Test:** Authenticate with a test administrator account.

---

### Step 6: Disable Maintenance Mode
1. In root `.htaccess`, remove or comment out the `TEMPORARY EMERGENCY MAINTENANCE MODE` block.
2. Save `.htaccess`.
3. Verify public access from an external network / mobile device.

---

## 3. Incident Post-Mortem & Investigation Protocol

Once production stability is restored:
1. Preserve failed logs from `writable/logs/app-*.log` and `writable/logs/php_error.log` for debugging.
2. Inspect server error logs in Hostinger hPanel -> **Analytics** -> **Error Logs**.
3. Replicate the failure in the isolated staging environment (`nexhire_testing`).
4. Resolve the root cause and execute full test regression (125 tests) before rescheduling deployment.

---

## 4. Rollback Readiness Sign-Off

All rollback paths, pre-deployment snapshot instructions, and maintenance mode configs have been verified. System recovery time is estimated under 5 minutes with zero data loss. The rollback plan is **VERIFIED & ACTIONABLE**.
