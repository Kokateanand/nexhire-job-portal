========================================================================
             NEXHIRE - HOSTINGER DEPLOYMENT INSTRUCTIONS
========================================================================
Target Domain: https://job.ansoftio.com

Follow these 5 simple steps to get the app running on Hostinger:

------------------------------------------------------------------------
STEP 1: DATABASE SETUP
------------------------------------------------------------------------
1. Log into your Hostinger hPanel.
2. Navigate to "Databases" -> "MySQL Databases" and create a new database.
   Make a note of the:
   - Database Name (e.g. u123456789_nexhire)
   - Database Username (e.g. u123456789_user)
   - Database Password
3. Open phpMyAdmin (or use the `/install` wizard directly without manual SQL upload) and import local `database/hostinger_ready_database.sql` (zero pre-seeded users; `/install` initializes the canonical schema from `app/Config/install_schema.php` and creates your first super-admin).

------------------------------------------------------------------------
STEP 2: FILE UPLOAD
------------------------------------------------------------------------
1. Go to "Files" -> "File Manager" in Hostinger hPanel.
2. Locate the folder for your subdomain:
   It should be "public_html/job" or "domains/ansoftio.com/public_html/job".
3. Upload the "nexhire_deploy.zip" file into that folder.
4. Right-click the uploaded zip file and extract all contents directly 
   into that folder. (You can then delete the zip file to clean up).

------------------------------------------------------------------------
STEP 3: CONFIGURATION (.env)
------------------------------------------------------------------------
Create `.env` directly on the Hostinger server (or via `/install`; NEVER include `.env`, `.keys/`, or `writable/` in deployment zips):
1. Copy `.env.example` to `.env` (`chmod 600`) inside your root directory using File Manager or SSH.
2. Edit the database settings with the credentials from Step 1 (never use `root` or an empty password in production):
   
   DB_HOST=localhost
   DB_PORT=3306
   DB_DATABASE=u123456789_nexhire
   DB_USERNAME=u123456789_user
   DB_PASSWORD=your_database_password

3. Set the BASE_URL to your subdomain URL:
   
   BASE_URL=https://job.ansoftio.com

4. Save and close the file.

------------------------------------------------------------------------
STEP 4: SUBDOMAIN ROUTING (CRITICAL FOR MVC)
------------------------------------------------------------------------
Because this application routes traffic through "public/index.php", you 
must direct subdomain traffic to the "public" subfolder.

Choose ONE of the following options:

Option A (Recommended): Hostinger hPanel Configuration
1. Go to Hostinger hPanel -> Subdomains.
2. Find "job.ansoftio.com".
3. Edit the custom folder / directory path to point to:
   public_html/job/public
4. Save changes.

Option B: Apache .htaccess Configuration
If you do not change the subdomain folder root in Hostinger hPanel:
Verify that there is a ".htaccess" file in "public_html/job/" containing:

<IfModule mod_rewrite.c>
    RewriteEngine on
    RewriteRule ^$ public/ [L]
    RewriteRule (.*) public/$1 [L]
</IfModule>

------------------------------------------------------------------------
STEP 5: VERIFICATION
------------------------------------------------------------------------
Open your browser and visit: https://job.ansoftio.com
Verify that pages load styled, and database activities function cleanly.

Complete initial setup via `https://yourdomain.com/install` to create your first Super Administrator account and enable mandatory TOTP 2FA. No default demo passwords are shipped.
========================================================================

========================================================================
         STAGING ENVIRONMENT SETUP (Pre-Production Testing)
========================================================================

For safe updates, set up a STAGING environment that mirrors production:

------------------------------------------------------------------------
STAGING SETUP ON HOSTINGER
------------------------------------------------------------------------
1. Create a new subdomain: staging-job.ansoftio.com (or staging.yoursite.com)
2. Create a SEPARATE staging database:
   - Name: u123456789_nexhire_staging
   - Import the same schema.sql
3. Clone the project files to the staging subdomain folder.
4. Configure staging .env with the staging database credentials:
   
   APP_DEBUG=true
   BASE_URL=https://staging-job.ansoftio.com
   DB_DATABASE=u123456789_nexhire_staging
   
5. Point the staging subdomain to public/ (same as Step 4 above).

------------------------------------------------------------------------
UPDATE WORKFLOW: Local → Staging → Production
------------------------------------------------------------------------
1. LOCAL:   Develop and test changes on local machine
2. PACKAGE: Build a minimal signed differential update ZIP locally via:
            php scripts/build_update_package.php --version=X.Y.Z --base-manifest=...
3. TEST:    Verify the signed package on staging
4. DEPLOY:  Upload ONLY the signed update ZIP in Admin > System Updates (/admin/updates) with password + 2FA confirmation (automatic DB + file backup, health check, and rollback active)

------------------------------------------------------------------------
ROLLBACK PROCEDURES
------------------------------------------------------------------------
If an update breaks something on production:

Method 1: Admin Panel Rollback (Recommended)
1. Navigate to Admin > System Updates & Backups
2. Find the "pre_update" backup created automatically before the update
3. Click "Rollback" to restore the database to pre-update state
4. Revert code files by uploading the previous version ZIP

Method 2: Manual Database Rollback
1. Go to Hostinger hPanel > phpMyAdmin
2. Import the backup SQL file from writable/backups/
3. Revert code files via File Manager

Method 3: Full Restore
1. Download the latest backup from writable/backups/
2. Drop all tables in phpMyAdmin
3. Import the backup SQL file
4. Upload the known-working code version

------------------------------------------------------------------------
BACKUP RETENTION POLICY
------------------------------------------------------------------------
- System automatically creates protected `preupdate_safety_*` DB and file snapshots before every update
- Routine backup retention limit (default 10) never deletes safety snapshots
- Manual backups can be created anytime via Admin > System Updates (`/admin/updates`)
- Rollback Last Update restores files and DB cleanly while leaving `.env` and `public/uploads/` untouched
========================================================================
