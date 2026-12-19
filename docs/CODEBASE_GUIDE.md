# 📘 NexHire Developer & Codebase Guide

This guide is the authoritative reference for engineers contributing to the NexHire platform. It covers architectural principles, coding standards, error handling patterns, security guidelines, and test automation.

---

## 🏛️ 1. Architecture Overview

NexHire follows a modern, decoupled **Model-View-Controller (MVC) + Service Layer** architecture:

```text
HTTP Request
     │
     ▼
public/index.php (Front Controller)
     │
     ├── App\Core\Env (Centralized .env loading)
     ├── app/Config/database.php (PDO Connection Singleton)
     ├── app/Config/constants.php (Application Constants)
     ├── app/Core/helpers.php (Universal Helpers)
     │
     ▼
App\Core\Router (URL Routing & Route Resolution)
     │
     ├── App\Middleware (AuthGuards, RoleGuards, CSRF, RateLimiter)
     │
     ▼
App\Controllers (HTTP Controllers)
     │
     ├── App\Services (Business Logic & Domain Operations)
     ├── App\Models (Database Entities & Query Abstraction)
     │
     ▼
App\Views (HTML Views, Layouts, & Modular Components)
     │
     ▼
HTTP Response (HTML or JSON)
```

---

## 📁 2. Directory Layout

```text
aajobportal/
├── app/                        # Application core source code
│   ├── Config/                 # Route tables, environment & DB configs
│   ├── Contracts/              # PHP Interfaces & contracts
│   ├── Controllers/            # Route controllers (Auth, Jobs, Recruiter, Admin, etc.)
│   ├── Core/                   # Framework core (App, Router, Controller, Session, StateManager, Env)
│   │   └── Helpers/            # Domain helpers (SecurityHelpers, ViewHelpers, AiHelpers)
│   ├── Middleware/             # Request filters & authentication guards
│   ├── Models/                 # Database entity models
│   ├── Services/               # Business services (AI, Payment, Email, Scrapers, Invoice, SEO)
│   └── Views/                  # Blade-like PHP view templates & components
│       ├── admin/              # Admin dashboard & management interfaces
│       ├── auth/               # Login, registration, 2FA, & password reset
│       ├── components/         # Modular reusable UI components
│       ├── jobseeker/          # Candidate profile, applications, saved jobs
│       ├── layouts/            # Base HTML layouts (main, dashboard, auth)
│       ├── pages/              # Public marketing & static pages
│       ├── recruiter/          # Recruiter pipeline, candidate search, job postings
│       └── shared/             # Reusable UI widgets, modals, navbar, & footer
├── database/                   # Database schemas, migrations, & seeders
├── docs/                       # Technical documentation, audits, & guides
├── public/                     # Web server document root (publicly accessible)
│   ├── css/                    # Modular stylesheets (style.css, dashboard.css)
│   ├── js/                     # Client scripts (app.js, app.min.js, modules)
│   └── uploads/                # User avatars, company logos, & media assets
├── scratch/                    # Developer test scripts & E2E verification suites
├── tests/                      # Automated test suites (Playwright, PHPUnit, a11y)
└── writable/                   # Runtime file storage (logs, cache, sessions)
```

---

## 🔒 3. Security Guidelines & Defense-in-Depth

### A. SQL Injection Prevention
- **Rule**: Never interpolate or concatenate user variables into SQL statements. Always use PDO prepared statements with parameterized binds.
```php
// ✅ Correct
$stmt = $db->prepare("SELECT * FROM jobs WHERE status = :status AND category_id = :cat");
$stmt->execute(['status' => 'active', 'cat' => $categoryId]);

// ❌ Vulnerable (NEVER DO THIS)
$stmt = $db->query("SELECT * FROM jobs WHERE status = '{$_GET['status']}'");
```

### B. Cross-Site Scripting (XSS) Prevention
- **Rule**: Always escape user input when outputting to HTML templates using the `e()` helper:
```php
<!-- ✅ Correct -->
<h2><?= e($job['title']) ?></h2>

<!-- ❌ Vulnerable -->
<h2><?= $job['title'] ?></h2>
```
- For rich-text HTML content (e.g. blog bodies or formatted job descriptions), use `renderRichContent($content)` which decodes entities and sanitizes dangerous tags (`<script>`, `<iframe>`, `javascript:`, and inline `on*` event handlers).

### C. CSRF Protection
- **Rule**: All state-changing requests (`POST`, `PUT`, `DELETE`) require a valid CSRF token.
- In forms, include `<?= csrf_field() ?>`.
- In JavaScript AJAX calls, include the `X-CSRF-TOKEN` header (handled automatically by `window.apiFetch(url, options)`).

### D. Cryptographic CSP Nonces
- NexHire implements strict Content Security Policy. Inline scripts and styles require `nonce="<?= cspNonce() ?>"`:
```html
<script nonce="<?= cspNonce() ?>">
    console.log('CSP protected script');
</script>
```

---

## 🧩 4. Component Library Usage

All reusable UI components are documented in [`docs/COMPONENTS.md`](COMPONENTS.md). Invoke components using the `component()` helper:

```php
// Stat Card
<?= component('stat-card', [
    'title'   => 'Total Applicants',
    'value'   => 450,
    'icon'    => 'fas fa-users',
    'variant' => 'primary'
]) ?>

// Page Header
<?= component('dashboard-header', [
    'title'       => 'Job Moderation Queue',
    'subtitle'    => 'Review and approve employer listings.',
    'breadcrumbs' => [
        ['label' => 'Dashboard', 'url' => url('/admin/dashboard')],
        ['label' => 'Jobs']
    ]
]) ?>

// Empty State
<?= component('empty-state', [
    'icon'        => 'fas fa-inbox',
    'title'       => 'No applications received',
    'actionUrl'   => url('/jobs'),
    'actionLabel' => 'Browse Jobs'
]) ?>
```

---

## 🌐 5. State Management

State is managed via two coordinated tiers, fully detailed in [`docs/STATE_MANAGEMENT.md`](STATE_MANAGEMENT.md):
1. **Backend (`App\Core\StateManager`)**:
   - Access state: `state('user.preferences.theme')`
   - Store state: `setState('user.preferences.theme', 'dark')`
   - Form drafts: `StateManager::saveDraft($key, $data)` and `StateManager::getDraft($key)`
2. **Frontend (`window.AppState` / `window.Store`)**:
   - Read: `AppState.get('theme')`, `AppState.get('user')`
   - Update: `AppState.setState({ theme: 'dark' })`
   - Subscribe: `AppState.subscribe('theme', (newTheme) => { ... })`
   - Auto-Save: Annotate forms with `data-autosave="draftKey"`

---

## ⚠️ 6. Error Handling Strategy

1. **AJAX / API Endpoints**:
   - Return clean JSON payloads with HTTP error codes (e.g. `{ "success": false, "error": "...", "code": 404 }`).
   - Uncaught exceptions return JSON with HTTP 500 when requested with `X-Requested-With: XMLHttpRequest` or `Accept: application/json`.
2. **Web Browser Requests**:
   - Uncaught 500 exceptions log trace to `writable/logs/error.log` and render the friendly [500.php](file:///d:/aajobportal/app/Views/errors/500.php) view.
   - Database connection failures log errors and render a styled 503 Service Unavailable page with `Retry-After: 300`.
   - 404 routes render the custom [404.php](file:///d:/aajobportal/app/Views/errors/404.php) view.

---

## 🧪 7. Automated Testing Commands

```bash
# Run all Playwright frontend E2E test suites (9 suites)
node scratch/run_all_frontend_tests.js

# Run the master PHP regression suite (122 live routes, 782 buttons)
php scratch/run_master_regression_suite.php

# Run PHPUnit unit tests
./vendor/bin/phpunit
```
