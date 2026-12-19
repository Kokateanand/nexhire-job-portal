# 📚 NexHire Documentation Index

This directory contains technical documentation, system audits, deployment runbooks, testing strategies, component specifications, and architecture guides for the NexHire platform.

---

## 🌟 Core Developer Guides

Essential references for developing, extending, and maintaining the NexHire platform:

- [**CODEBASE_GUIDE.md**](CODEBASE_GUIDE.md) — Comprehensive developer guide detailing architectural patterns (MVC + Service Layer), application boot lifecycle, security & authentication model, input validation, and global error handling standards.
- [**API_ARCHITECTURE.md**](API_ARCHITECTURE.md) — Scalable RESTful API architecture specification: versioned route grouping, stateless Bearer token authentication, JSend/RFC-7807 response envelopes, rate limiting, and v1 endpoints catalog.
- [**COMPONENTS.md**](COMPONENTS.md) — Reusable UI Component Library guide covering all 9 modular view components (`stat-card`, `dashboard-header`, `empty-state`, `status-badge`, `pagination`, `alert`, `modal`, `invoice-summary`, `faq-accordion`) with syntax, parameter definitions, and usage examples.
- [**STATE_MANAGEMENT.md**](STATE_MANAGEMENT.md) — State Management Architecture guide detailing the dual-layer system: backend PHP hierarchical session state (`App\Core\StateManager`), server-to-client zero-flicker hydration, client-side reactive pub/sub store (`window.AppState`), and declarative form auto-save.

---

## 📁 Directory Structure & Index

### 1. 🏛️ Architecture (`docs/architecture/`)
Comprehensive architectural maps, domain specifications, and system designs.
- [COMPLETE_ARCHITECTURE_MAP.md](architecture/COMPLETE_ARCHITECTURE_MAP.md) — Comprehensive technical architecture map covering models, controllers, services, database relationships, and background workers.
- [PROJECT_OVERVIEW.md](architecture/PROJECT_OVERVIEW.md) — Platform overview, key user roles (Job Seeker, Recruiter, Admin), business capabilities, and core workflows.
- [nexhire-e2e-flow-hardening-spec.md](architecture/nexhire-e2e-flow-hardening-spec.md) — End-to-end user lifecycle flow hardening, failure modes, and recovery patterns.

### 2. 🛡️ System Audits & Security (`docs/audits/`)
Security assessments, database integrity verifications, performance benchmarks, and code audits.
- [SSRF_DEFENSE_REPORT.md](audits/SSRF_DEFENSE_REPORT.md) — Comprehensive Server-Side Request Forgery (SSRF) Defense Architecture report (65/65 defense tests passed, IP canonicalization for decimal/hex/octal/short-dotted/IPv4-mapped IPv6, cloud metadata service blocking for AWS IMDSv1/v2, GCP, Azure, Alibaba, DNS rebinding TOCTOU defense via CURLOPT_RESOLVE IP pinning, redirect hop re-validation, strict TLS certificate verification).
- [WEBHOOK_SIGNATURES_REPORT.md](audits/WEBHOOK_SIGNATURES_REPORT.md) — Comprehensive Webhook Signatures & Anti-Replay Defense Audit report (40/40 defense tests passed, HMAC SHA-256 verification, constant-time hash_equals comparison, 300-second anti-replay timestamp tolerance, raw payload binding, weak/placeholder secret rejection, PhonePe S2S webhook handler, mock adapter safety).
- [ROW_LEVEL_SECURITY_REPORT.md](audits/ROW_LEVEL_SECURITY_REPORT.md) — Comprehensive Row-Level Security (RLS) & Multi-Tenant Data Isolation Audit report (39/39 defense tests passed, AdminScopeService assertEntityAccess engine, Admin mutation fail-closed defense, recruiter tenant boundaries, seeker profile sub-entity IDOR elimination, Base Model RLS engine, REST API v1 RLS).
- [CLIENT_SIDE_PERMISSIONS_REPORT.md](audits/CLIENT_SIDE_PERMISSIONS_REPORT.md) — Comprehensive Client-Side-Only Permission Enforcement Security Audit report (33/33 defense tests passed, route-level admin group middleware, sub-admin RBAC module assertion, controller constructors, parameter tampering & self-demotion prevention).
- [AUTH_TOKEN_STORAGE_REPORT.md](audits/AUTH_TOKEN_STORAGE_REPORT.md) — Comprehensive Auth Token Storage Security Audit report (30/30 defense tests passed, zero tokens in localStorage/sessionStorage, dual-mode HttpOnly cookie issuance & revocation, dual-mode API resolution, form auto-save draft hardening).
- [CORS_DEFENSE_REPORT.md](audits/CORS_DEFENSE_REPORT.md) — Comprehensive Cross-Origin Resource Sharing (CORS) Security Audit report (30/30 defense tests passed, strict origin whitelist, null-origin rejection, credentials isolation, preflight 403 blocks, Vary: Origin protection).
- [MFA_SECURITY_REPORT.md](audits/MFA_SECURITY_REPORT.md) — Comprehensive Multi-Factor Authentication (MFA / 2FA) Security Audit report (34/34 defense tests passed, RFC 6238 TOTP, single-use recovery codes, REST API v1 MFA enforcement, universal multi-role management).
- [PASSWORD_HASHING_REPORT.md](audits/PASSWORD_HASHING_REPORT.md) — Comprehensive Weak Password Hashing & Verification Security Audit report (34/34 defense tests passed, Argon2id standard, automatic login rehash, dictionary blacklisting, OTP Bcrypt hashing).
- [EXPOSED_SECRETS_REPORT.md](audits/EXPOSED_SECRETS_REPORT.md) — Comprehensive Exposed API Secrets & Sensitive Data Defense Architecture report (21/21 defense tests passed, secret masking, log redaction, server barriers, user entity scrubbing).
- [JWT_SECURITY_REPORT.md](audits/JWT_SECURITY_REPORT.md) — Comprehensive JWT Security & Insecure Secrets Defense Architecture report (21/21 defense tests passed, 256-bit entropy enforcement, 'none' algorithm defenses, constant-time verification, JTI revocation).
- [RATE_LIMITING_REPORT.md](audits/RATE_LIMITING_REPORT.md) — Comprehensive Rate Limiting & Brute-Force Defense Architecture report (30/30 defense tests passed, multi-tier throttling, OTP/login brute-force defense, coupon/job abuse barriers).
- [IDOR_DEFENSE_REPORT.md](audits/IDOR_DEFENSE_REPORT.md) — Comprehensive IDOR & Broken Object-Level Authorization (BOLA) audit report (33/33 defense tests passed, multi-tenant isolation, cross-user authorization barriers, API v1 BOLA protections).
- [FILE_UPLOAD_DEFENSE_REPORT.md](audits/FILE_UPLOAD_DEFENSE_REPORT.md) — Comprehensive Insecure File Upload & Anti-RCE audit report (37/37 defense tests passed, magic bytes verification, double-extension defense, GD sanitization, .htaccess barriers).
- [CSRF_DEFENSE_REPORT.md](audits/CSRF_DEFENSE_REPORT.md) — Comprehensive Cross-Site Request Forgery (CSRF) audit & defense report (33/33 defense tests passed, 351/351 routes protected, 85/85 forms protected, SameSite cookies, login token regeneration, method spoofing defense).
- [XSS_DEFENSE_REPORT.md](audits/XSS_DEFENSE_REPORT.md) — Comprehensive Cross-Site Scripting (XSS) audit & defense report (33/33 tests passed, DOM/JS context protection, HTML sanitization, nonce-backed CSP).
- [SQL_INJECTION_DEFENSE_REPORT.md](audits/SQL_INJECTION_DEFENSE_REPORT.md) — Comprehensive SQL injection defense report (18/18 tests passed, prepared statements, identifier regex guards).
- [FINAL_SECURITY_AUDIT.md](audits/FINAL_SECURITY_AUDIT.md) — Complete security evaluation covering SQL injection, XSS, CSRF, auth barriers, and crypto strength.
- [SECURITY_AUDIT.md](audits/SECURITY_AUDIT.md) — In-depth vulnerability audit and hardening verification.
- [DATABASE_AUDIT.md](audits/DATABASE_AUDIT.md) — Relational schema audit across all 107 database tables, foreign keys, indexes, and constraints.
- [DATABASE_COMPATIBILITY_REPORT.md](audits/DATABASE_COMPATIBILITY_REPORT.md) — MariaDB / MySQL version compatibility analysis.
- [PERFORMANCE_AUDIT.md](audits/PERFORMANCE_AUDIT.md) — Request latency, query performance, asset caching, and LCP benchmarks.
- [FINAL_PROJECT_AUDIT.md](audits/FINAL_PROJECT_AUDIT.md) — Overall project audit across functional, non-functional, and operational criteria.
- [FULL_PROJECT_AUDIT_2.0.md](audits/FULL_PROJECT_AUDIT_2.0.md) — Comprehensive deep audit update.
- [FULL_PROJECT_CRITICAL_AUDIT.md](audits/FULL_PROJECT_CRITICAL_AUDIT.md) — Critical blocker remediation audit.
- [MODULE_BY_MODULE_AUDIT.md](audits/MODULE_BY_MODULE_AUDIT.md) — Granular audit for each functional module.
- [DEEP_TESTING_AND_AUDIT_REPORT.md](audits/DEEP_TESTING_AND_AUDIT_REPORT.md) — Deep testing coverage and test matrix analysis.
- [END_TO_END_COMPREHENSIVE_AUDIT.md](audits/END_TO_END_COMPREHENSIVE_AUDIT.md) — End-to-end integration audit report.
- [PRODUCTION_AUDIT_REPORT.md](audits/PRODUCTION_AUDIT_REPORT.md) — Production readiness review.
- [PRODUCTION_FILE_MANIFEST.md](audits/PRODUCTION_FILE_MANIFEST.md) — File-by-file manifest for production builds.
- [PRODUCTION_UI_RESPONSIVE_AUDIT.md](audits/PRODUCTION_UI_RESPONSIVE_AUDIT.md) — Responsive layout audit across mobile, tablet, and desktop viewports.
- [EXCLUDED_FILES_REPORT.md](audits/EXCLUDED_FILES_REPORT.md) — Report on excluded development and test files in production release archives.
- [UNUSED_AND_DUPLICATE_FILES.md](audits/UNUSED_AND_DUPLICATE_FILES.md) — Redundancy analysis and cleanup record.

### 3. 🚀 Deployment & Operations (`docs/deployment/`)
Production runbooks, Hostinger shared hosting guides, rollback plans, and deployment verifications.
- [HOSTINGER_GUIDE.md](deployment/HOSTINGER_GUIDE.md) — Complete Hostinger cPanel / hPanel deployment and configuration runbook.
- [HOSTINGER_COMPATIBILITY_REPORT.md](deployment/HOSTINGER_COMPATIBILITY_REPORT.md) — Compatibility report for Hostinger PHP 8.3 + MariaDB environment.
- [DEPLOYMENT_REPORT.md](deployment/DEPLOYMENT_REPORT.md) — Production deployment execution log and status.
- [DEPLOY_README.txt](deployment/DEPLOY_README.txt) — Quick deployment guide for system administrators.
- [ROLLBACK_INSTRUCTIONS.md](deployment/ROLLBACK_INSTRUCTIONS.md) — Zero-downtime rollback procedures and database recovery steps.
- [locally_run_project.md](deployment/locally_run_project.md) — Local development environment setup instructions.

### 4. 🧪 Testing Strategy & Results (`docs/testing/`)
Automated test suites, unit testing methodology, and test scorecard records.
- [TESTING_STRATEGY.md](testing/TESTING_STRATEGY.md) — Overall automated testing architecture, standards, and execution guidelines.
- [FINAL_TEST_RESULTS.md](testing/FINAL_TEST_RESULTS.md) — Test execution results log across backend unit, integration, and E2E suites.
- [PRIORITIZED_REMEDIATION_PLAN.md](testing/PRIORITIZED_REMEDIATION_PLAN.md) — Prioritized testing remediation plan.

### 5. 🔍 SEO & Discovery Architecture (`docs/seo/`)
Search engine optimization, sitemaps, structured data, and metadata guidelines.
- [SEO_MASTER_PLAN.md](seo/SEO_MASTER_PLAN.md) — Organic traffic growth strategy, keyword taxonomy, and on-page optimization.
- [SEO_SYSTEM_ARCHITECTURE_PLAN.md](seo/SEO_SYSTEM_ARCHITECTURE_PLAN.md) — Dynamic XML sitemaps, canonical tags, and Schema.org structured data specs.

### 6. 📝 Internal Notes (`docs/internal/`)
- [AGENT_NOTES.md](internal/AGENT_NOTES.md) — AI agent development notes and context guidelines.
