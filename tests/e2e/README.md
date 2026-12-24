# NexHire Dev-Only Playwright & QA Test Kit (`tests/e2e/`)

This directory contains the reusable, **dev-only** automated verification kit for NexHire.
It is **strictly excluded** from the Hostinger production package (`nexhire_deploy.zip` / `hostinger_live/`) by `build_hostinger_zip.php`.

## Prerequisites

- PHP 8.2+ CLI (`php -v`)
- Node.js 20+ & npm dependencies installed locally (`npm install`)
- Google Chrome installed (used by Playwright `channel: 'chrome'`)
- Isolated testing/staging MySQL database (`nexhire_testing` locally, **never** `nexhire_db`)

## Environment Variables

- `BASE_URL` — Optional target URL (defaults to `http://127.0.0.1:8012` using `tests/e2e/server-boot.mjs` with `APP_ENV=testing` and `DB_NAME=nexhire_testing`)
- `STAGING_BASIC_USER` / `STAGING_BASIC_PASS` — Optional HTTP Basic credentials for password-protected staging
- `DB_TEST_NAME` — Override isolated test database name (must contain `test` or `staging`)

## Setup Commands

1. Export the current route inventory from `app/Config/routes.php`:
   ```bash
   php tests/e2e/export_routes.php
   ```
2. Seed deterministic fake/sandbox fixtures into the isolated testing/staging DB:
   ```bash
   APP_ENV=testing php bin/seed_test_data.php --manifest=test-results/seed-manifest.json
   ```
   *(Refuses unconditionally unless `APP_ENV` is `testing` or `staging` AND database name contains `test` or `staging`.)*

## Scripts

- `npm run test:crawl` — Authenticated crawler across `anonymous`, `jobseeker`, `recruiter_approved`, `recruiter_pending`, and `admin`
- `npm run test:authz` — Middleware-derived authorization matrix + cross-user IDOR checks across `tests/e2e/routes.json`
- `npm run test:flows` — End-to-end smoke & user journey checks across roles
- `npm run test:responsive` — Multi-viewport screenshot baseline and layout defect checks (`360`..`1920` px)
- `npm run test:a11y` — WCAG 2.1 AA (`@axe-core/playwright`) and keyboard navigation checks
- `npm run test:seo` — Titles, descriptions, H1, canonical, OG tags, JobPosting JSON-LD, `robots.txt`, `sitemap*.xml`, `llms.txt`, `noindex`, 404 checks
- `npm run test:perf` — Page load timing, LCP/CLS/long-task metrics, transfer weight, request counts, and biggest assets
- `npm run test:load` — Concurrent HTTP load benchmark wrapper (`tests/load/load_benchmark.php`, local test server only for heavy runs)
- `npm run test:coverage` — Aggregates raw results into per-role route & control coverage + `test-results/summary.html`
- `npm run test:all` — Runs route export, Playwright kit suites, load benchmark, and coverage/HTML summary generation

## Outputs

All raw artifacts, JSON logs, failure traces, screenshots, Playwright HTML report (`test-results/html/index.html`), and combined summary (`test-results/summary.html`) are written under `test-results/`.
