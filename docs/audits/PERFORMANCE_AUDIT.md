# NexHire — Performance & Scalability Technical Audit

> **Target Application:** NexHire Platform (v2.2.4)  
> **Infrastructure Target:** Hostinger Cloud / Shared Web Hosting & Dedicated Linux VPS  
> **PHP Runtime:** PHP 8.2+ OPcache Enabled  
> **Database:** MariaDB 10.6+ / MySQL 8.0+  
> **Status:** Static & Query Profiling Audit Complete  

---

## 1. Executive Summary

A comprehensive performance evaluation was performed on NexHire's core request-response cycle, database query patterns, real-time messaging subsystems, and batch cron processors.

The application demonstrates strong architectural strengths, including OPcache optimization headers, standard prepared statements, and Redis session clustering compatibility. However, several critical performance bottlenecks were identified that will degrade responsiveness under concurrent traffic, particularly on shared hosting environments with resource limits (CPU quotas, MySQL thread caps, and memory limits).

### Performance Findings Summary

| Finding ID | Bottleneck Title | Category | Subsystem / File | Severity |
|---|---|---|---|---|
| **PERF-01** | N+1 Query Cascade in Conversation Listing | Database / Query Plan | `MessageController.php` | **HIGH** |
| **PERF-02** | Repeated PDO Statement Preparation in SSE Loop | CPU / DB Handle Churn | `NotificationController.php` | **MEDIUM** |
| **PERF-03** | Statement Re-Preparation Inside Scraper Batch Loop | CPU / DB Handle Churn | `AdminJobTrait.php` | **MEDIUM** |
| **PERF-04** | Uncached Full-Table Aggregations on Admin Dashboard | Database Scan | `AdminController.php` | **MEDIUM** |
| **PERF-05** | Missing Compound Index on `jobs` Filter Queries | Filesort / Slow Query | `database/schema.sql` | **MEDIUM** |
| **PERF-06** | Unbounded Memory Allocation in Email Digest Cron | Memory Consumption | `HostingerCronService.php` | **MEDIUM** |
| **PERF-07** | Sub-Optimal Browser Caching & Compression in `.htaccess` | Asset Delivery | Root `.htaccess` | **LOW** |

---

## 2. In-Depth Performance Findings

### Finding PERF-01: N+1 Query Cascade in Conversation Listing
- **Finding ID:** `PERF-01`
- **File Path & Line:** [`app/Controllers/MessageController.php#L89-L98`](file:///d:/aajobportal/app/Controllers/MessageController.php#L89-L98)
- **Technical Explanation:**
  When loading the candidate message inbox (`/messages`), the controller retrieves the active conversations array, and then iterates through every conversation row to check if the recruiter's company is blocked:
  ```php
  foreach ($conversations as &$conv) {
      $conv['is_blocked'] = false;
      $companyId = (int)($conv['company_id'] ?? 0);
      $seekerId = (int)($conv['seeker_id'] ?? 0);
      if ($companyId > 0 && $seekerId > 0) {
          $blk = $db->prepare("SELECT 1 FROM blocked_companies WHERE user_id = ? AND company_id = ? LIMIT 1");
          $blk->execute([$seekerId, $companyId]);
          $conv['is_blocked'] = (bool)$blk->fetch();
      }
  }
  ```
  For an inbox with 30 conversations, this triggers 30 separate, sequential round-trip queries to `blocked_companies`. On shared hosting where database connections traverse local sockets or network bridges with 1–2ms of latency, this adds 30–60ms of unnecessary delay to every inbox view.
- **Reproduction Steps:**
  1. Populate a candidate account with 25 active recruiter conversations.
  2. Load `/messages`.
  3. Inspect MySQL slow query log or enable query logging; observe 25 distinct `SELECT 1 FROM blocked_companies...` queries executed within the same HTTP request.
- **Severity & Impact:** **HIGH**. Severe query amplification causing database queue backlog and increased TTFB under concurrent active chat usage.
- **Recommended Solution:**
  Eager-load all blocked company IDs for the seeker in a single upfront query before the loop:
  ```php
  $blockedCompanyIds = [];
  if (!empty($conversations) && $userId > 0) {
      $stmt = $db->prepare("SELECT company_id FROM blocked_companies WHERE user_id = ?");
      $stmt->execute([$userId]);
      $blockedCompanyIds = array_fill_keys($stmt->fetchAll(PDO::FETCH_COLUMN), true);
  }

  foreach ($conversations as &$conv) {
      $companyId = (int)($conv['company_id'] ?? 0);
      $conv['is_blocked'] = isset($blockedCompanyIds[$companyId]);
  }
  unset($conv);
  ```
- **Verification Procedure:** Load an inbox with 25 conversations; verify total queries to `blocked_companies` drops from 25 to 1.

---

### Finding PERF-02: Repeated PDO Statement Preparation Inside SSE Polling Loop
- **Finding ID:** `PERF-02`
- **File Path & Line:** [`app/Controllers/NotificationController.php#L614-L635`](file:///d:/aajobportal/app/Controllers/NotificationController.php#L614-L635)
- **Technical Explanation:**
  In `NotificationController::stream()`, an SSE connection stays open for 25 seconds with a 3-second sleep interval (`sleep(3)`), running approximately 8 loop cycles per connection. On every single cycle, it calls `$db->prepare()`:
  ```php
  while (!connection_aborted() && (time() - $startTime) < $maxDuration) {
      $statusCheckStmt = $db->prepare("SELECT status FROM users WHERE id = ?");
      $statusCheckStmt->execute([$userId]);
      ...
      $stmt = $db->prepare("
          SELECT COALESCE(MAX(id), 0) as max_id,
                 COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_count
          FROM notifications WHERE user_id = ?
      ");
      $stmt->execute([$userId]);
      ...
      sleep(3);
  }
  ```
  Calling `PDO::prepare()` repeatedly inside the loop allocates new statement handles, triggers redundant SQL parsing on the database server, and causes memory allocation churn. If 200 users have the portal open simultaneously, the database executes approximately **8,000 statement preparations per minute** solely for idle status checking.
- **Reproduction Steps:**
  1. Open 10 browser tabs to simulate concurrent users.
  2. Run `SHOW GLOBAL STATUS LIKE 'Com_prepare';` in MySQL.
  3. Observe `Com_prepare` rapidly incrementing every 3 seconds.
- **Severity & Impact:** **MEDIUM**. High CPU utilization on the MySQL server and rapid exhaustion of prepared statement memory pools (`max_prepared_stmt_count`).
- **Recommended Solution:**
  Prepare the statements **once** before entering the `while` loop:
  ```php
  $statusCheckStmt = $db->prepare("SELECT status FROM users WHERE id = ?");
  $fingerprintStmt = $db->prepare("
      SELECT COALESCE(MAX(id), 0) as max_id,
             COUNT(CASE WHEN is_read = 0 THEN 1 END) as unread_count
      FROM notifications WHERE user_id = ?
  ");

  while (!connection_aborted() && (time() - $startTime) < $maxDuration) {
      $statusCheckStmt->execute([$userId]);
      $userStatus = $statusCheckStmt->fetchColumn();
      ...
      $fingerprintStmt->execute([$userId]);
      $summary = $fingerprintStmt->fetch(PDO::FETCH_ASSOC) ?: ['max_id' => 0, 'unread_count' => 0];
      ...
      sleep(3);
  }
  ```
- **Verification Procedure:** Monitor `Com_prepare` during 10 concurrent SSE connections; verify statement preparation occurs only once per connection lifetime.

---

### Finding PERF-03: Statement Re-Preparation Inside Scraper Batch Loop
- **Finding ID:** `PERF-03`
- **File Path & Line:** [`app/Controllers/Admin/AdminJobTrait.php#L1681-L1725`](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php#L1681-L1725)
- **Technical Explanation:**
  In `AdminJobTrait::processBulkBatch()`, the method iterates through up to 500 pending URLs. Inside the `foreach ($pendingUrls as $urlRow)` loop, the method repeatedly invokes `$db->prepare()` for identical SQL queries:
  - `$db->prepare("UPDATE bulk_import_urls SET status = 'processing' WHERE id = ?")`
  - `$db->prepare("SELECT id FROM jobs WHERE source_url = ? LIMIT 1")`
  - `$db->prepare("UPDATE bulk_import_urls SET status = 'failed'...")`
  - `$db->prepare("UPDATE bulk_import_urls SET extracted_title = ?...")`
  - `$db->prepare("UPDATE bulk_import_urls SET status = 'success'...")`
  For a batch of 500 URLs, this creates up to **3,500 redundant statement preparation calls** in a single execution thread.
- **Reproduction Steps:**
  1. Queue 100 job URLs for bulk import.
  2. Execute batch processing and profile database queries.
  3. Observe 600+ `prepare` events for identical SQL strings.
- **Severity & Impact:** **MEDIUM**. Increases job ingestion run times, CPU throttling on shared hosting, and potential script timeouts.
- **Recommended Solution:**
  Instantiate prepared statements once prior to iterating through `$pendingUrls` and execute them with variable parameters inside the loop.
- **Verification Procedure:** Run bulk processing on 50 URLs; verify statement preparation count equals 5, regardless of batch size.

---

### Finding PERF-04: Uncached Full-Table Aggregations on Admin Dashboard
- **Finding ID:** `PERF-04`
- **File Path & Line:** [`app/Controllers/AdminController.php#L69-L100`](file:///d:/aajobportal/app/Controllers/AdminController.php#L69-L100)
- **Technical Explanation:**
  While monthly user growth statistics are cached in Redis/memory (`Cache::remember('admin_growth_stats', 60)`), four heavy statistical aggregations run live on every admin dashboard load:
  ```php
  $userAgg = $db->query("
      SELECT COUNT(*) as total_users,
             COALESCE(SUM(CASE WHEN role = 'jobseeker' THEN 1 ELSE 0 END), 0) as total_seekers,
             COALESCE(SUM(CASE WHEN role = 'recruiter' THEN 1 ELSE 0 END), 0) as total_recruiters
      FROM users WHERE status != 'deleted'
  ")->fetch(PDO::FETCH_ASSOC);

  $grossRevenue = (float) $db->query("SELECT COALESCE(SUM(amount), 0.00) FROM payments WHERE status IN ('success', 'refunded')")->fetchColumn();
  $totalHires = (int) $db->query("SELECT COUNT(*) FROM hiring_records WHERE status IN ('hired', 'joined')")->fetchColumn();
  $openFraudCount = (int) $db->query("SELECT COUNT(*) FROM fraud_reports WHERE status = 'open'")->fetchColumn();
  $pendingKycCount = (int) $db->query("SELECT COUNT(*) FROM companies WHERE is_verified = 0")->fetchColumn();
  ```
  On a production portal with 200,000+ users and 50,000+ payments, scanning these tables on every refresh creates unnecessary disk I/O and query contention.
- **Reproduction Steps:**
  1. Load `/admin/dashboard` under simulated concurrent admin sessions.
  2. Inspect database query execution times.
  3. Total dashboard TTFB increases proportionally to table row counts.
- **Severity & Impact:** **MEDIUM**. Sluggish administrative responsiveness and unnecessary database load.
- **Recommended Solution:**
  Wrap these aggregations in `Cache::remember('admin_dashboard_summary', 120, function() { ... })` with a 2-minute TTL, invalidating the cache when a payment or new hire occurs.
- **Verification Procedure:** Refresh the admin dashboard 5 times within 60 seconds; verify that the 5 queries are executed only once.

---

### Finding PERF-05: Missing Compound Index on `jobs` Filter Queries
- **Finding ID:** `PERF-05`
- **File Path & Line:** [`database/schema.sql#L330-L365`](file:///d:/aajobportal/database/schema.sql#L330-L365)
- **Technical Explanation:**
  The public homepage and job search controllers execute composite filter queries:
  ```sql
  SELECT id, title, company_id, location, salary_min, salary_max, created_at
  FROM jobs
  WHERE status = 'published' AND is_featured = 1
  ORDER BY created_at DESC LIMIT 12;
  ```
  The `jobs` table has single-column indexes on `status`, `is_featured`, and `created_at`. In MySQL, the query optimizer selects one index (usually `idx_status`) and must perform a temporary filesort on disk to satisfy `ORDER BY created_at DESC`.
- **Reproduction Steps:**
  1. Populate `jobs` with 40,000 published jobs.
  2. Execute `EXPLAIN SELECT id FROM jobs WHERE status = 'published' AND is_featured = 1 ORDER BY created_at DESC LIMIT 10;`.
  3. Observe `Extra: Using where; Using filesort`.
- **Severity & Impact:** **MEDIUM**. High disk I/O and latency on public search and landing pages under high visitor volumes.
- **Recommended Solution:**
  Create a composite index matching the query filter and ordering pattern:
  ```sql
  ALTER TABLE jobs ADD INDEX idx_jobs_status_featured_created (status, is_featured, created_at DESC);
  ```
- **Verification Procedure:** Run `EXPLAIN` on the search query after applying the index; confirm `Using filesort` is completely removed.

---

### Finding PERF-06: Unbounded Memory Allocation in Email Digest Cron
- **Finding ID:** `PERF-06`
- **File Path & Line:** [`app/Services/HostingerCronService.php#L210-L245`](file:///d:/aajobportal/app/Services/HostingerCronService.php#L210-L245)
- **Technical Explanation:**
  `HostingerCronService::matchAlerts()` queries all active job alert records using `fetchAll(PDO::FETCH_ASSOC)`.
  When subscriber counts scale beyond 10,000 alerts, loading all rows, parsing user criteria JSON, and matching against published jobs in a single PHP execution process consumes more than the default 128MB `memory_limit` on Hostinger shared hosting, triggering a fatal `Allowed memory size exhausted` error midway through dispatch.
- **Reproduction Steps:**
  1. Seed 10,000 rows into `job_alerts`.
  2. Run the cron worker with `php -d memory_limit=64M bin/console cron:run --task=job_alerts`.
  3. Observe script termination with fatal memory exhaustion.
- **Severity & Impact:** **MEDIUM**. Job alert failure; remaining candidates in the batch never receive their alert digests.
- **Recommended Solution:**
  Process alerts using cursor pagination with limits and offsets (e.g. chunks of 250 records), or use an unbuffered query cursor (`PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false`).
- **Verification Procedure:** Run the job alert cron on 10,000 test records with a 64MB memory limit; verify execution completes without memory errors.

---

### Finding PERF-07: Sub-Optimal Browser Caching & Compression in Root `.htaccess`
- **Finding ID:** `PERF-07`
- **File Path & Line:** [`d:\aajobportal\.htaccess#L1-L19`](file:///d:/aajobportal/.htaccess#L1-L19)
- **Technical Explanation:**
  The root `.htaccess` lacks `mod_deflate` / `mod_brotli` gzip compression rules and `mod_expires` / `Cache-Control` headers for static assets (`.css`, `.js`, `.webp`, `.png`, `.svg`, `.woff2`). While `public/.htaccess` has basic rules, if a request resolves directly or through proxy configurations without cache directives, browsers re-download uncompressed CSS and JS files on every page transition.
- **Reproduction Steps:**
  1. Request `http://localhost/assets/css/style.css`.
  2. Inspect response headers in browser DevTools.
  3. Notice missing `Content-Encoding: gzip` and `Cache-Control: max-age=31536000` headers.
- **Severity & Impact:** **LOW**. Increased bandwidth consumption and slower perceived mobile loading speeds.
- **Recommended Solution:**
  Add standard caching and compression directives to `.htaccess`:
  ```apache
  <IfModule mod_deflate.c>
      AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css application/javascript application/json image/svg+xml
  </IfModule>

  <IfModule mod_expires.c>
      ExpiresActive On
      ExpiresByType image/webp "access plus 1 year"
      ExpiresByType image/png "access plus 1 year"
      ExpiresByType text/css "access plus 1 month"
      ExpiresByType application/javascript "access plus 1 month"
  </IfModule>
  ```
- **Verification Procedure:** Inspect asset headers in Network tab; confirm `Content-Encoding: gzip` and `Expires` headers are present.

---

## 3. Hostinger Shared-Hosting Compatibility Assessment

### Resource Constraints vs NexHire Architecture

| Hostinger Resource | Typical Limit | NexHire Status | Compatibility Notes |
|---|---|---|---|
| **Max Execution Time** | 30–60 seconds | **Compliant** | SSE streams self-terminate and reconnect every 25 seconds (`maxDuration = 25`). |
| **Memory Limit** | 128 MB – 256 MB | **At Risk (PERF-06)** | Scraper batches and job alerts must enforce cursor chunking to stay under 128MB. |
| **Max MySQL Connections** | 30–50 concurrent | **Compliant** | PDO connections are closed on script termination. SSE loops must re-use prepared statements (PERF-02). |
| **File Permissions** | `chmod 755 / 644` | **Compliant** | `writable/` directory is properly permissions-checked in `App.php`. |
| **Crontab Frequency** | 1 per minute | **Compliant** | Single unified cron entry (`php bin/console cron:run`) orchestrates all tasks cleanly. |
| **Output Buffering** | Default 4096 bytes | **Compliant** | SSE stream flushes buffers explicitly with `ob_end_clean()` and `flush()`. |
