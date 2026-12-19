# NexHire — Testing Architecture, Gap Analysis & Hardening Strategy

> **Audit Context**  
> **Workspace Root:** `d:\aajobportal`  
> **Test Suites Inspected:** 67 Backend Integration Scripts (`tests/backend/`), Playwright E2E Configurations (`tests/e2e/`, `playwright.config.ts`), Master Runner (`run_all_tests.php`)  
> **Audit Rule:** Never execute destructive tests against active/production environments; inspect test source code and evaluate isolation, dependencies, and coverage gaps.  
> **Status:** Inspection Complete  

---

## 1. Executive Summary & Existing Landscape

NexHire has accumulated an extensive repository of 67 custom backend test scripts inside `tests/backend/` and frontend browser specs inside `tests/e2e/`. These scripts test critical user journeys: candidate registration, TOTP 2FA, application lifecycles, payment webhooks, scraper ingestion, and administrative moderation.

However, the current testing architecture suffers from a fundamental architectural flaw: **complete lack of database and environment isolation**. The test runner and individual test files connect directly to the active database defined in `.env` (`nexhire_db`). Over 40 test suites insert synthetic records and execute raw `DELETE`, `UPDATE`, and `TRUNCATE` queries against this live database.

Furthermore, the suite is built as a collection of procedural PHP scripts using custom `assertTest()` functions rather than a standardized, isolated testing framework such as **PHPUnit** with transaction rollbacks and mock objects.

### Testing Findings Summary

| Finding ID | Title | Category | Severity | Confirmed / Risk |
|---|---|---|---|---|
| **TEST-01** | Zero Environment Isolation: Tests Mutate Active `.env` Database | Database Safety | **CRITICAL** | Confirmed |
| **TEST-02** | Absence of Standardized Unit Testing Harness & Mocking Framework | Architecture | **HIGH** | Confirmed |
| **TEST-03** | Unmocked External Service Dependencies (SMTP, Razorpay, OpenAI) | Reliability / Cost | **MEDIUM** | Confirmed |
| **TEST-04** | E2E Playwright Suite Vulnerable to Database Mutation Drift | Flakiness / E2E | **MEDIUM** | Confirmed |

---

## 2. In-Depth Testing Findings

### Finding TEST-01: Zero Environment Isolation — Tests Mutate Active `.env` Database
- **Finding ID:** `TEST-01`
- **File Path & Line:** [`tests/backend/test_application_lifecycle_e2e.php#L21-L22`](file:///d:/aajobportal/tests/backend/test_application_lifecycle_e2e.php#L21-L22) and [`tests/backend/test_application_lifecycle_e2e.php#L600-L623`](file:///d:/aajobportal/tests/backend/test_application_lifecycle_e2e.php#L600-L623)
- **Technical Explanation:**
  Every script inside `tests/backend/` directly imports `app/Config/database.php` and calls `getDB()`. This reads the production/staging database credentials from `.env` (`DB_NAME=nexhire_db`). The test files then perform destructive actions:
  ```php
  // Lines 600-617:
  $db->exec("DELETE FROM screening_answers WHERE application_id IN (...)");
  $db->exec("DELETE FROM job_applications WHERE job_id IN (...)");
  $db->exec("DELETE FROM jobs WHERE id IN (...)");
  $db->exec("DELETE FROM users WHERE id IN (...)");
  ```
  There is no check verifying that `getenv('APP_ENV') === 'testing'`. If a developer or automated deployment script triggers `php run_all_tests.php` while `.env` points to a live production database, real user records can be inadvertently deleted if IDs clash, and test garbage will corrupt production reporting tables.
- **Reproduction Steps:**
  1. Inspect `tests/backend/test_application_lifecycle_e2e.php` lines 21–25.
  2. Notice direct inclusion of production database credentials.
  3. Inspect `finally` block: hard database deletes are executed on the active connection.
- **Severity & Impact:** **CRITICAL**. High risk of irreversible production data loss and integrity corruption.
- **Recommended Solution:**
  1. Introduce an explicit safety gate in a global test bootstrap (`tests/bootstrap.php`):
     ```php
     if (getenv('APP_ENV') !== 'testing') {
         fwrite(STDERR, "\nFATAL: Tests may ONLY execute when APP_ENV=testing!\n");
         exit(1);
     }
     ```
  2. Direct all test connections strictly to an isolated test schema (e.g. `nexhire_testing`).
- **Verification Procedure:** Execute a test script with `APP_ENV=production`; verify execution aborts immediately before any database query is issued.

---

### Finding TEST-02: Absence of Standardized Unit Testing Harness & Mocking Framework
- **Finding ID:** `TEST-02`
- **File Path & Line:** [`d:\aajobportal\composer.json#L1-L25`](file:///d:/aajobportal/composer.json#L1-L25)
- **Technical Explanation:**
  The project's `composer.json` defines no `require-dev` dependencies. Standard testing packages such as `phpunit/phpunit`, `mockery/mockery`, or `fakerphp/faker` are absent:
  ```json
  {
      "require": {
          "php": ">=8.2",
          "phpmailer/phpmailer": "^6.9"
      }
  }
  ```
  Because PHPUnit is not configured, tests are structured as ad-hoc procedural scripts executed via subprocesses in `run_all_tests.php`. Tests lack standard test lifecycle methods (`setUp()`, `tearDown()`), database rollback traits (`use DatabaseTransactions;`), and isolated mock objects. This encourages procedural scripts to create and delete live database rows instead of running fast in-memory unit tests.
- **Reproduction Steps:**
  1. Check `composer.json` in workspace root.
  2. Notice absence of `phpunit/phpunit` in `require-dev`.
  3. Inspect `run_all_tests.php`: relies on custom subprocess execution loops.
- **Severity & Impact:** **HIGH**. Inhibits adoption of isolated unit testing, increases test execution time, and complicates CI/CD pipeline integration.
- **Recommended Solution:**
  Add PHPUnit to `composer.json`:
  ```json
  "require-dev": {
      "phpunit/phpunit": "^10.5",
      "mockery/mockery": "^1.6"
  }
  ```
  Create a standardized `phpunit.xml` configuration with test suites for Unit, Service, and Integration layers.
- **Verification Procedure:** Run `./vendor/bin/phpunit --version` and verify standard execution.

---

### Finding TEST-03: Unmocked External Service Dependencies
- **Finding ID:** `TEST-03`
- **File Path & Line:** [`tests/backend/test_queue_recovery.php#L40-L75`](file:///d:/aajobportal/tests/backend/test_queue_recovery.php#L40-L75) and [`tests/backend/test_payment_security_audit.php#L80-L120`](file:///d:/aajobportal/tests/backend/test_payment_security_audit.php#L80-L120)
- **Technical Explanation:**
  Several backend test files instantiate concrete services that interact with external third parties:
  - `Mailer.php` attempts network socket connections to remote SMTP servers (Hostinger / Gmail) during email queue processing tests.
  - Razorpay payment tests validate webhook signatures against live or hardcoded secret strings rather than using a mock gateway adapter.
  - Chatbot and resume parser tests attempt remote HTTP calls to OpenAI / Gemini endpoints if valid API keys are present in `.env`, incurring external API costs and causing test failures if external network access is offline.
- **Reproduction Steps:**
  1. Disconnect network connectivity (offline environment).
  2. Run `tests/backend/test_queue_recovery.php`.
  3. Test fails with socket timeout or connection refused from remote SMTP servers.
- **Severity & Impact:** **MEDIUM**. Flaky test execution, unexpected third-party API costs, and network-dependent test runs.
- **Recommended Solution:**
  Implement dependency injection or service container bindings with interface contracts:
  - `MailerInterface` -> `ArrayMailer` (in-memory mail collector for tests)
  - `PaymentGatewayInterface` -> `MockPaymentGateway`
  - `AIServiceInterface` -> `MockAIService` (returns static fixture JSON)
- **Verification Procedure:** Run test suite completely offline; verify 100% of tests execute without network socket timeouts.

---

### Finding TEST-04: E2E Playwright Suite Vulnerable to Database Mutation Drift
- **Finding ID:** `TEST-04`
- **File Path & Line:** [`playwright.config.ts#L1-L35`](file:///d:/aajobportal/playwright.config.ts#L1-L35) and [`tests/e2e/*.spec.ts`](file:///d:/aajobportal/tests/e2e/)
- **Technical Explanation:**
  The frontend Playwright test suites (`tests/e2e/`) depend on pre-existing database records: demo user credentials (`candidate@example.com`, `recruiter@example.com`), active job listings, and sample categories.
  Because the backend test scripts (`tests/backend/`) execute destructive cleanup routines (`DELETE FROM users`, `DELETE FROM jobs`), running backend tests alters or purges records that the Playwright tests expect to exist. Without automated database re-seeding between test runs, end-to-end tests fail unpredictably.
- **Reproduction Steps:**
  1. Run `tests/backend/test_auth_flow.php`.
  2. Notice test modifies user states or attempts table rows.
  3. Run `npx playwright test`.
  4. Playwright tests fail at login due to locked accounts or modified credentials.
- **Severity & Impact:** **MEDIUM**. Flaky browser test results and false-positive CI/CD build failures.
- **Recommended Solution:**
  Add a global `webServer` or `globalSetup` script in `playwright.config.ts` that executes an automated database reset and seed command (`php database/migrate.php fresh && php database/seeds/DatabaseSeeder.php`) before launching browser workers.
- **Verification Procedure:** Run backend tests followed immediately by Playwright tests; verify all browser tests pass consistently without manual intervention.

---

## 3. Existing Coverage vs Critical Gaps

### What Is Already Covered
The existing 67 test files in `tests/backend/` provide broad integration coverage of core user workflows:
1. **Authentication & Identity:**
   - Registration validation (seeker & recruiter)
   - Login credential checking, password hashing, and brute-force lockouts
   - RFC 6238 TOTP 2FA secret generation and validation
   - Password reset tokens and session revocation
2. **Application Lifecycle:**
   - Multi-step job application submission
   - Candidate screening question responses
   - Application status state transitions (`submitted` -> `reviewed` -> `shortlisted` -> `hired`)
   - Recruiter candidate note additions
3. **Billing & Subscriptions:**
   - Recruiter subscription package upgrades
   - Razorpay signature validation and webhook processing
   - Credit debits for candidate contact unlocking
4. **Scraper & Ingestion:**
   - HTML job parsing and AI extraction schema mapping
   - Bulk URL deduplication and error handling
5. **Security & Utilities:**
   - File upload MIME-type validation and executable denial
   - Image WebP compression via GD
   - SEO sitemap XML generation

---

### Critical Testing Gaps (What Is Missing)

```
┌────────────────────────────────────────────────────────┐
│                   NexHire Testing Gaps                  │
├─────────────────────────┬──────────────────────────────┤
│ Area                    │ Current Status & Gap         │
├─────────────────────────┼──────────────────────────────┤
│ Unit Testing            │ ❌ ZERO pure unit tests. All  │
│                         │    tests require live DB.    │
│ Database Isolation      │ ❌ ZERO isolation. Tests run  │
│                         │    against active .env DB.   │
│ Service Mocking         │ ❌ Mailer, Razorpay, and AI  │
│                         │    services are unmocked.    │
│ Concurrency & Race Tests│ ⚠️ Handled via basic sleeps. │
│                         │    No parallel stress testing│
│ API Contract Tests      │ ⚠️ Limited JSON validations. │
│                         │    Missing OpenAPI schema QA │
│ Performance / Benchmarks│ ⚠️ Ad-hoc scratch scripts.   │
│                         │    No automated regressions. │
└─────────────────────────┴──────────────────────────────┘
```

---

## 4. Destructive Tests Catalog

The following test files perform direct database modifications and must **NEVER** be executed against production environments:

| Test File Path | Target Tables | Destructive Operations |
|---|---|---|
| `tests/backend/test_application_lifecycle_e2e.php` | `users`, `jobs`, `job_applications`, `screening_answers` | `INSERT`, `DELETE` in `finally` |
| `tests/backend/test_jobseeker_registration_e2e.php` | `users`, `jobseeker_profiles`, `otp_codes` | `DELETE WHERE email LIKE '%@test.com'` |
| `tests/backend/test_recruiter_onboarding_lifecycle_e2e.php`| `users`, `companies`, `company_kyc` | Hard `DELETE` on test company IDs |
| `tests/backend/test_auth_flow.php` | `users`, `login_attempts`, `user_sessions` | Account locking, session invalidation |
| `tests/backend/test_totp_2fa_e2e.php` | `two_factor_secrets`, `users` | `UPDATE users SET is_2fa_enabled = 1` |
| `tests/backend/test_admin_pricing_crud.php` | `subscription_plans` | `INSERT`, `UPDATE`, `DELETE` plan rows |
| `tests/backend/test_refunds_and_analytics.php` | `payments`, `company_subscriptions` | Fake transaction insertions & status mutations |
| `tests/backend/test_critical_remediations.php` | `rate_limits`, `audit_logs` | Table flushing & counter manipulation |

---

## 5. Hardened Testing Roadmap & Architecture

### Step 1: Establish Isolated Test Database Environment
Create a dedicated `.env.testing` configuration file:
```ini
APP_ENV=testing
APP_DEBUG=true
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=nexhire_testing_db
DB_USER=root
DB_PASS=
MAIL_DRIVER=array
CACHE_DRIVER=array
```

### Step 2: Implement Test Base Class with Automatic Transaction Rollback
```php
abstract class TestCase {
    protected static PDO $db;

    public static function setUpBeforeClass(): void {
        if (getenv('APP_ENV') !== 'testing') {
            throw new RuntimeException("Tests must run in 'testing' environment.");
        }
        self::$db = getDB();
    }

    protected function setUp(): void {
        self::$db->beginTransaction();
    }

    protected function tearDown(): void {
        if (self::$db->inTransaction()) {
            self::$db->rollBack();
        }
    }
}
```
*Impact:* Tests run within a database transaction and roll back automatically upon completion, leaving the database completely clean without manual `DELETE` statements.

### Step 3: Configure Mock Service Layer
Provide mock service implementations for all external boundaries:
- `MockMailer`: Appends sent messages to `$_SESSION['_test_emails']` for assertion.
- `MockPaymentGateway`: Returns predictable order IDs and signature hashes without making remote network calls.
- `MockAIService`: Returns pre-defined JSON fixtures for resume parsing and chatbot conversations.
