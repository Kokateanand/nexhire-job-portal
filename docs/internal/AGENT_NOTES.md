# QA & Test Agent Notes — NexHire

## Initial Environment & Project Discovery

- **Application Stack**: Monolithic custom PHP MVC framework with MySQL database, running on Windows with XAMPP MySQL.
- **Local Dev Server**: PHP Built-in Web Server (`php -S localhost:8000 -t public`).
- **Database Status**: Online (Verified using XAMPP PHP health check script; active jobs: 361, companies: 21, categories: 15).
- **Node.js Environment**: Node.js v24.18.0 & npm v11.16.0 installed dynamically via `winget`.
- **Playwright Setup**: `@playwright/test` installed as dev dependency; all browser binaries (Chromium, Firefox, WebKit, FFmpeg, Winldd) successfully initialized.

---

## Static Analysis Pass

- **PHP Linting**: Completed loop through all PHP files (Controllers, Core, Models, Views) using `php -l`. **Zero syntax errors detected.**
- **Suspicious Files / TODOs / FIXMEs**: None found. Core routing maps dynamically, database tables exist, and CSRF protection/session variables are consistently integrated.
- **Base URL config**: Configured `playwright.config.ts` to hook into `http://localhost:8000` with `reuseExistingServer: true`.

---

## Plan for the Test Suite (Phase 3)

We will create the following test files inside `tests/`:

1. **`tests/e2e/smoke.spec.ts`**:
   - Check public routes: `/`, `/about`, `/contact`, `/companies`, `/salary-insights`, `/govt-jobs`, `/internships`, `/tools`, `/interview-questions`, `/communities`.
   - Verify HTTP 200 OK responses and that no console errors occur on load.
   
2. **`tests/e2e/auth-journey.spec.ts`**:
   - Test user login and registration flows.
   - Verify error messages for incorrect passwords or formats.

3. **`tests/visual/regression.spec.ts`**:
   - Capture full-page visual screenshots of core landing pages on three viewports:
     - Mobile: 375×667
     - Tablet: 768×1024
     - Desktop: 1440×900
   - Save screenshots to `test-results/screenshots/`.

4. **`tests/a11y/accessibility.spec.ts`**:
   - Integrate `@axe-core/playwright`.
   - Run accessibility audits on the homepage, contact form, and tools dashboard to fail on serious/critical violations.
