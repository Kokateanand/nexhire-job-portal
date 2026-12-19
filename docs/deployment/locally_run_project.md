# NexHire — Local Development Run Guide

This guide details how to run the project locally on your machine, start the database and web server, and login to the pre-configured default testing accounts.

---

## 1. Starting the Local Servers (XAMPP)

Before accessing the project, you must start the Apache (web server) and MySQL (database) services. You can do this in two ways:

### Method A: Using the Terminal (Recommended)
Open your terminal inside the project directory and run:

1. **Start MySQL Database**:
   ```bash
   C:\xampp\mysql_start.bat
   ```
2. **Start Apache Web Server**:
   ```bash
   C:\xampp\apache_start.bat
   ```

### Method B: Using XAMPP Control Panel
1. Open the **XAMPP Control Panel** (`C:\xampp\xampp-control.exe`).
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**.

Once started, point your browser to:
➔ **`http://localhost/aajobportal/public`**

---

## 2. Initial Super-Admin Account Setup

NexHire does **not** ship hardcoded default credentials or seeded demo user accounts.

- On a clean database without `.env` or admin accounts, visit **`http://localhost:8000/install`** to configure `.env`, initialize the schema (or restore a `.zip` backup), create your Super Administrator account, and lock `/install`.
- Once created, sign in via the administrator portal at **`http://localhost:8000/admin-login`** and complete TOTP 2FA setup.

---

## 3. Running Job Scrapers

To crawl external career boards (Lever, Greenhouse, RSS Feeds, HTML) and import active job openings, use the following commands:

*   **Single Scraper Run (CLI)**:
    ```bash
    C:\xampp\php\php.exe cron_run_scrapers.php
    ```
*   **Automatic Loop (Crawl every 5 minutes)**:
    Double-click or run the batch file in your terminal:
    ```bash
    run_scraper_loop.bat
    ```
*   **Secure API Endpoint (For External Cron)**:
    You can trigger scraping via a web URL (e.g., using Hostinger Cron / UptimeRobot):
    `http://localhost/aajobportal/public/api/scrapers/run?token=nexhire_scraper_secret_token`
