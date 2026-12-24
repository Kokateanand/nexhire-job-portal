<?php
/**
 * NexHire - Consolidated Test Runner
 * Discovers and executes all 15 unit and integration test suites in isolated subprocesses.
 * Compiles a consolidated report showing pass/fail status and run durations.
 */

$args = $argv ?? [];
if (in_array('--throwaway', $args, true)) {
    putenv('NEXHIRE_THROWAWAY_DB=1');
    $_ENV['NEXHIRE_THROWAWAY_DB'] = '1';
}

putenv('APP_ENV=testing');
putenv('NEXHIRE_TEST_MODE=1');
$_ENV['APP_ENV'] = 'testing';
$_ENV['NEXHIRE_TEST_MODE'] = '1';

require_once __DIR__ . '/tests/Support/SelfContainedTestBootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::prepareEnvironment();
require_once __DIR__ . '/tests/bootstrap.php';
\Tests\Support\SelfContainedTestBootstrap::ensureReady();
\Tests\Support\SelfContainedTestBootstrap::snapshotBaseline();

// Define color codes for CLI styling
define('CLR_RESET', "\033[0m");
define('CLR_GREEN', "\033[32m");
define('CLR_RED', "\033[31m");
define('CLR_YELLOW', "\033[33m");
define('CLR_CYAN', "\033[36m");
define('CLR_BOLD', "\033[1m");

echo CLR_BOLD . CLR_CYAN . "========================================================\n";
echo "           NexHire Consolidated Test Runner\n";
echo "========================================================\n" . CLR_RESET;

// Define test suites to execute
$testSuites = [
    'tests/backend/test_resume_parser_accuracy.php'      => 'AI Parser Schema Normalization & Confidence',
    'tests/backend/test_resume_tailoring.php'            => 'ATS Keywords Resume Tailoring Compatibility',
    'tests/backend/test_online_tools.php'                => 'LinkedIn Profile Optimizer & AI Mock Interview',
    'tests/backend/test_admin_media.php'                 => 'Admin Media Library Recursive Directory Scanner',
    'tests/backend/test_admin_pricing_crud.php'          => 'Admin Employer Subscription Packages CRUD',
    'tests/backend/test_auth_flow.php'                   => 'Authentication, OTP Activation & Admin Portals Locks',
    'tests/backend/test_chatbot_flow.php'                => 'AI Career/Employer Chatbot & Ticket Feedback Logger',
    'tests/backend/test_assessment_flow.php'             => 'Skill Assessment Evaluations & Auto Profile Verification',
    'tests/backend/test_blogs_page.php'                  => 'Blogs Layout Dynamic Styling Grid columns',
    'tests/backend/test_blog_post.php'                   => 'CMS Blogs Publisher Validations',
    'tests/backend/test_reviews_status.php'              => 'Company Reviews Changes Moderation Flow',
    'tests/backend/test_sitemap_generator.php'           => 'SEO Sitemap Generator Dynamic Routes Exporter',
    'tests/backend/test_queue_recovery.php'              => 'SMTP Pending Email Queue Rescheduling Queue Recovery',
    'tests/backend/test_refunds_and_analytics.php'       => 'RecruiterSubscription Plans Payments Refunds',
    'tests/backend/test_mime_upload.php'                 => 'Secure File Signature MIME Upload Validation',
    'tests/backend/test_media_deletion_flow.php'         => 'Admin Media Deletion and Moderation Notification',
    'tests/backend/test_ajax_features.php'               => 'Asynchronous AJAX Profile Photos and System Updates',
    'tests/backend/test_image_optimization.php'          => 'Visually Lossless Image Compression & Bulk WebP Optimizer',
    'tests/backend/test_security_checklists.php'         => 'Security Hardening Checklist Verifications',
    'tests/backend/test_location_hierarchy_json.php'     => 'India Administrative JSON Hierarchy and Offline PIN Mappings',
    'tests/backend/test_critical_remediations.php'       => 'Critical Remediations (SSRF, CAPTCHA, Lockout, Anti-Spam)',
    'tests/backend/test_payment_security_audit.php'      => 'Payment & Subscription Security Audit (Replay, Quotas, Webhooks)',
    'tests/backend/test_database_integrity_and_consistency.php' => 'Database Schema, FK Constraints, Dynamic Identifiers & Transactions',
    'tests/backend/test_critical_security_fixes.php'     => '20 Priority Critical Security Fixes Verification',
    'tests/backend/test_database_integrity_deep_audit.php' => 'Deep Database, Schema & Data Integrity Verification (15 Areas)',
    'tests/backend/test_performance_and_scalability.php' => 'Performance, Indexing, Decoupled AI & Scalability Verification',
    'tests/backend/test_architecture_and_refactoring.php' => 'Architecture, Service Layer, Admin Split & Middleware Pipeline',
    'tests/backend/test_registration_verification_hardening.php' => 'Registration vs Verification Separation & Privileged Action Hardening',
    'tests/backend/test_jobseeker_registration_e2e.php'  => 'Job Seeker Registration Flow E2E Hardening & Validation',
    'tests/backend/test_recruiter_onboarding_lifecycle_e2e.php' => 'Recruiter Onboarding Lifecycle & Verification E2E Suite',
    'tests/backend/test_login_security_and_matrix_e2e.php' => 'Login Security, User States Matrix & Session Hardening E2E Suite',
    'tests/backend/test_totp_2fa_e2e.php'                => 'RFC 6238 TOTP Two-Factor Authentication (2FA) E2E Suite',
    'tests/backend/test_password_recovery_e2e.php'      => 'Password Recovery Lifecycle & Session Invalidation E2E Suite',
    'tests/backend/test_logout_flow_e2e.php'             => 'Complete Logout Lifecycle & Session Invalidation E2E Suite',
    'tests/backend/test_captcha_bot_protection_e2e.php' => 'CAPTCHA & Bot Protection 10 Vectors & Form Enforcement E2E',
    'tests/backend/test_job_search_e2e.php'             => 'Public & Authenticated Job Search & Filter E2E Suite',
    'tests/backend/test_application_lifecycle_e2e.php'  => 'Job Application Lifecycle, DB Transaction Rollback & Security E2E',
    'tests/backend/test_quick_apply_and_status_transitions_e2e.php' => 'Quick Apply Resilience & Application Status State Machine E2E',
    'tests/backend/test_recruiter_pipeline_interviews_billing_e2e.php' => 'Recruiter Pipeline, Interview Scheduling & Billing Lifecycle E2E',
    'tests/backend/test_candidate_profile_and_privacy_e2e.php' => 'Candidate Profile Subsystem & Privacy Security E2E',
    'tests/backend/test_ai_assessments_jobalerts_e2e.php' => 'AI Resiliency, Assessment Anti-Cheat & Job Alerts Subsystem E2E',
    'tests/backend/test_registration_alerts_matching_e2e.php' => 'Registration Preferences, Tailored Job Suggestions & Smart Alerts E2E',
    'tests/backend/test_candidate_blocking_and_analytics_e2e.php' => 'Candidate Company Blocking Privacy & Analytics Anti-Manipulation E2E',
    'tests/backend/test_recruiter_lifecycle_and_security_e2e.php' => 'Recruiter Lifecycle, Security, State Machine, Quota & Privacy E2E',
    'tests/backend/test_messaging_inbox_notifications_e2e.php' => 'Messaging, Inbox, Relationships & Real-Time Notifications E2E',
    'tests/backend/test_billing_plans_coupons_checkout_e2e.php' => 'Plans, Quotas, Coupons, Checkout & Fail-Closed Gateway E2E',
    'tests/backend/test_webhook_trials_cancellations_refunds_e2e.php' => 'Webhooks, Free Trials, Cancellations, Refunds & Admin Controls E2E',
    'tests/backend/test_interview_lifecycle_presence_isolation_e2e.php' => 'Interview Lifecycle, Video Room Presence, Panelist Isolation & Feedback E2E',
    'tests/backend/test_admin_dashboards_reports_e2e.php' => 'Admin Dashboards, Reports, Financial KPIs, Hiring Stats & Multi-Level Admin Scoping E2E',
    'tests/backend/test_admin_user_kyc_job_lifecycle_e2e.php' => 'Admin User Lifecycle, KYC Document Verification & Job Moderation Visibility E2E',
    'tests/backend/test_plans_locations_moderation_maintenance_e2e.php' => 'Plans, Locations, Moderation & Maintenance Hardening E2E',
    'tests/backend/test_menus_ads_blogs_faqs_moderation_e2e.php' => 'Menus, Ads, Blogs, FAQs & Company Moderation E2E',
    'tests/backend/test_ai_services_tools_resume_chatbot_e2e.php' => 'AI Services, Public Tools, Resume & Chatbot Lifecycle E2E',
    'tests/backend/test_ads_marketplace_e2e.php' => 'Self-Service Ads & Featured Placement Marketplace E2E',
    'tests/backend/test_ads_advanced_lifecycle.php' => 'Ads Advanced Lifecycle, State Machine, Caps & Status Audit Trail E2E',
    'tests/backend/test_deep_audit_integrity_fixes.php' => 'Deep Audit & Dependency Integrity Fixes',
    'tests/backend/test_production_readiness_audit_deep.php' => 'Production Readiness, Dependency Chains & State Integrity Audit',
    'tests/backend/test_recruiter_employer_profile_system.php' => 'Recruiter & Employer Profile, Legal/KYC Lifecycle & Anti-IDOR E2E',
    'tests/backend/test_source_map_defense.php' => 'Exposed Source Maps Defense, Directive Stripping & Web Server Blocking (Domain 17)',
    'tests/backend/test_row_level_security_all_tables.php' => 'Row-Level Security (RLS) All 110 Tables Enabled & Policy Verification (Domain 14)',
    'tests/backend/test_api_routes_authentication_audit.php' => 'API Routes Authentication & Private Data Protection Audit (All Routes Fail-Closed)',
    'tests/backend/test_server_side_enforcement_never_trust_frontend.php' => 'Never Trust Frontend: Server-Side Price, Role & Permission Enforcement (Domain 18)',
    'tests/backend/test_rate_limiting_login_signup_otp_ai.php' => 'Rate Limiting: Login, Signup, OTP & AI Endpoints Per User & IP (Domain 19)',
    'tests/backend/test_input_validation_and_sanitization.php' => 'Input Sanitization, Type, Length & Allowed Characters Validation (Domain 20)',
    'tests/backend/test_parameterized_queries_defense.php' => 'Parameterized Queries & Zero SQL-Concat Anti-Injection Defense (Domain 10)',
    'tests/backend/test_cors_domain_lockdown.php' => 'CORS Domain Lockdown & Private Data Protection Defense (Domain 16)',
    'tests/backend/test_force_https_and_secure_cookies.php' => 'Force HTTPS Redirection & Secure Cookie Defense (Domain 15)',
    'tests/backend/test_production_debug_mode_disabled.php' => 'Production Debug Mode Disabled, Zero Stack Traces & Error Containment (Domain 21)',
    'tests/backend/test_admin_billing_audit_logging.php' => 'Admin & Billing Action Audit Logging, Who/What/When & Diff Tracking (Domain 22)',
    'tests/backend/test_private_storage_and_signed_urls.php' => 'Private Storage Buckets & HMAC-SHA256 Signed Expiring URLs (Domain 23)',
    'tests/backend/test_admin_server_side_role_enforcement.php' => 'Admin Pages Server-Side Role Enforcement & Access Control (Domain 24)',
    'tests/backend/test_file_upload_type_and_storage_security.php' => 'Real File Type, Size Limit & Storage Isolation Security (Domain 25)',
    'tests/backend/test_security_headers_enforcement.php' => 'Security Headers (CSP, X-Frame-Options, HSTS) Enforcement (Domain 26)',
    'tests/backend/test_webhook_signatures_verification.php' => 'Webhook Signatures (Payment, ATS, GitHub, Email) Verification (Domain 27)',
    'tests/backend/test_pre_launch_27_checks.php' => 'Pre-Launch 27 Security Checks Comprehensive Verification (Domain 28)',
    'tests/backend/test_routes_auth_verification.php' => 'Route-Level Authentication & Server Verification Audit (Domain 29)',
    'tests/backend/test_password_hashing_and_migration.php' => 'Password Hashing, Legacy Migration & Auto-Rehash Security (Domain 30)',
    'tests/backend/test_admin_api_and_pages_403.php' => 'Admin Pages & API Routes 403 Role Enforcement Audit (Domain 31)',
    'tests/backend/test_master_clean_e2e_lifecycle.php' => 'Master Clean-Environment End-to-End Audit (122 Lifecycle Steps)',
    'tests/backend/test_exposed_sensitive_files.php' => 'Exposed Sensitive Files & Source Map Protection (Domain 32)',
    'tests/backend/test_auth_registration_login_jobposting_e2e.php' => 'Auth, Registration, Login & Job Posting Multi-Persona E2E Flow',
    'tests/backend/test_client_secrets_lockdown.php' => 'Client Secrets Lockdown, API Key Masking & Zero Exposure',
    'tests/backend/test_cors_configuration_review.php' => 'CORS Configuration Review, Wildcard Rejection & Origin Validation',
    'tests/backend/test_critical_46_remediations.php' => 'Critical 46 Remediations Verification Across Application',
    'tests/backend/test_csrf_protection.php' => 'CSRF Token Generation, Header Interception & Double Submit Defense',
    'tests/backend/test_database_rls_and_row_isolation.php' => 'Database Application-Level RLS & Tenant Row Isolation',
    'tests/backend/test_dependency_audit.php' => 'Composer Package Vulnerabilities & Dependency Security Audit',
    'tests/backend/test_domain_queries.php' => 'Domain Queries Optimization, Index Usage & PDO Type Safety',
    'tests/backend/test_env_security_and_exposure.php' => 'Environment Variables Security, .env Lockdown & Exposure Defense',
    'tests/backend/test_every_security_fix_verification.php' => 'Every Security Fix Verification Across 27 Production Checks',
    'tests/backend/test_final_hardening.php' => 'Final Hardening Verification, Error Containment & Zero Leakage',
    'tests/backend/test_frontend_ui_quality_assurance.php' => 'Frontend UI/UX Quality Assurance, Responsiveness & Contrast',
    'tests/backend/test_functional_bugs_e2e.php' => 'Functional Bugs E2E Regressions & Edge Cases Verification',
    'tests/backend/test_jobseeker_profile_system.php' => 'Jobseeker Profile System, Resume & Portfolio Management',
    'tests/backend/test_password_reset_security.php' => 'Password Reset Security, Expiry Tokens & Single-Use Enforcement',
    'tests/backend/test_production_error_handling.php' => 'Production Error Handling, Logging Redaction & 500 Page Containment',
    'tests/backend/test_rate_limiting_429.php' => 'Rate Limiting 429 Too Many Requests & Sliding Window Enforcement',
    'tests/backend/test_recommended_security_headers.php' => 'Recommended Security Headers (CSP, HSTS, XFO, XXSS, Permissions)',
    'tests/backend/test_security_logging_and_alerting.php' => 'Security Logging & Spike Alerting Anomaly Thresholds',
    'tests/backend/test_sensitive_data_logging_audit.php' => 'Sensitive Data Logging Audit & PII/Secret Redaction Engine',
    'tests/backend/test_server_side_schema_validation.php' => 'Server-Side Schema Validation & Type Strictness Enforcement',
    'tests/backend/test_session_cookies_security.php' => 'Session Cookies Security, HttpOnly, SameSite & Secure Flags',
    'tests/backend/test_sql_injection_defense.php' => 'SQL Injection Defense Across All Input Vectors & Raw Queries',
    'tests/backend/test_ui_ux_accessibility.php' => 'UI/UX Accessibility, ARIA Roles, Focus States & Keyboard Nav',
    'tests/backend/test_xss_and_dom_sanitization.php' => 'XSS & DOM Sanitization, Context-Aware Escaping & HTMLPurifier',
    'tests/backend/test_open_graph_tags.php' => 'Open Graph (ogp.me) Protocol & Twitter Card Rich Social Preview Metadata',
    'tests/backend/test_relevant_seo_keywords.php' => 'Relevant SEO Keywords Optimization & Dynamic Entity-Level Metadata Synthesis',
    'tests/backend/test_microsoft_clarity.php' => 'Microsoft Clarity Behavioral Analytics, CSP & Session Recording Suite',
    'tests/backend/test_admin_llm_management.php' => 'Admin Multi-LLM Management Dashboard, Automated Failover & Telemetry Engine',
    'tests/backend/test_admin_user_management_e2e.php' => 'Admin End-to-End User Management, Roles, KYC Cascade & Audit Suite',
    'tests/backend/audit_all_routes_auth.php' => 'Route-Level Authentication & Server Middleware Audit',
    'tests/backend/test_ipad_tablet_optimization.php' => 'iPad & Tablet Enterprise Responsive & Touch-First Optimization Suite',
    'tests/backend/test_enterprise_growth_features_e2e.php' => 'Stripe/PhonePe, .ics Invites, Teams, Referrals, Web Push & TURN E2E',
    'tests/backend/test_dynamic_admin_controls_e2e.php' => 'Dynamic Multi-Currency, PWA Manifest, White-Label, CMS Pages & Module Toggles E2E'
];

// Automatically append any newer backend / navigation suites not explicitly listed above
$discoveredSuites = glob(__DIR__ . '/tests/backend/*.php') ?: [];
sort($discoveredSuites);
if (is_file(__DIR__ . '/tests/audit_navigation_routes.php')) {
    $discoveredSuites[] = __DIR__ . '/tests/audit_navigation_routes.php';
}
foreach ($discoveredSuites as $ds) {
    $rel = ltrim(str_replace(['\\', str_replace('\\', '/', __DIR__)], ['/', ''], str_replace('\\', '/', $ds)), '/');
    if (!isset($testSuites[$rel])) {
        $testSuites[$rel] = 'Auto-discovered Suite (' . basename($rel) . ')';
    }
}

// Ensure shared ephemeral test server is running for all HTTP/E2E test suites backed by the active test DB
\Tests\Support\SelfContainedTestBootstrap::resetToBaseline();
$srv = \Tests\Support\SelfContainedTestBootstrap::ensureHttpServer('127.0.0.1', 8000);
$results = [];
$totalStart = microtime(true);
$failedCount = 0;

foreach ($testSuites as $scriptPath => $description) {
    \Tests\Support\SelfContainedTestBootstrap::resetToBaseline();
    $fullPath = __DIR__ . '/' . $scriptPath;
    echo "Running [" . CLR_BOLD . basename($scriptPath) . CLR_RESET . "] - $description...\n";
    
    if (!file_exists($fullPath)) {
        $results[$scriptPath] = [
            'status' => 'MISSING',
            'duration' => 0.0,
            'exit_code' => -1,
            'output' => 'File not found.'
        ];
        $failedCount++;
        echo CLR_RED . "  ❌ Missing test file!\n\n" . CLR_RESET;
        continue;
    }
    
    $start = microtime(true);
    
    // Command depends on environment pathing (using dynamically detected PHP binary)
    $phpBin = PHP_BINARY ?: (defined('PHP_BINDIR') ? PHP_BINDIR . DIRECTORY_SEPARATOR . 'php' : 'php');
    if (!file_exists($phpBin)) {
        $phpBin = file_exists('C:\\xampp\\php\\php.exe') ? 'C:\\xampp\\php\\php.exe' : 'php';
    }
    $cmd = '"' . $phpBin . '" "' . addslashes($fullPath) . '" 2>&1';
    putenv('APP_ENV=testing');
    putenv('NEXHIRE_TEST_MODE=1');
    $_ENV['APP_ENV'] = 'testing';
    $_ENV['NEXHIRE_TEST_MODE'] = '1';

    $outLines = [];
    $exitCode = 0;
    exec($cmd, $outLines, $exitCode);
    $stdout = implode("\n", $outLines);
    $stderr = '';
    
    $duration = microtime(true) - $start;
    
    // Evaluate status. In addition to non-zero exit codes, scan stdout/stderr for explicit failures.
    $status = 'PASS';
    
    if ($exitCode !== 0) {
        $status = 'FAIL';
    } else {
        // Double check for script output indicators of failures
        $lowercaseOutput = strtolower($stdout . "\n" . $stderr);
        $failPatterns = ['[fail]', '❌ failure:', 'test run failed', 'test failed', 'fatal error:', 'parse error:'];
        foreach ($failPatterns as $pattern) {
            if (str_contains($lowercaseOutput, $pattern)) {
                $status = 'FAIL';
                break;
            }
        }
    }
    
    if ($status === 'FAIL') {
        $failedCount++;
        echo CLR_RED . "  ❌ Failed (Exit: $exitCode, Duration: " . number_format($duration, 2) . "s)\n" . CLR_RESET;
        if (!empty($stdout)) {
            // Print last 5 lines of output to give context to terminal viewer
            $lines = explode("\n", trim($stdout));
            $lastLines = array_slice($lines, -5);
            echo "     " . implode("\n     ", $lastLines) . "\n";
        }
        if (!empty($stderr)) {
            echo CLR_YELLOW . "     Stderr: " . trim($stderr) . "\n" . CLR_RESET;
        }
        echo "\n";
    } else {
        echo CLR_GREEN . "  ✅ Pass (" . number_format($duration, 2) . "s)\n\n" . CLR_RESET;
    }
    
    $results[$scriptPath] = [
        'status' => $status,
        'duration' => $duration,
        'exit_code' => $exitCode,
        'output' => $stdout . "\n" . $stderr
    ];
}

$totalDuration = microtime(true) - $totalStart;

// Print consolidate report table
echo CLR_BOLD . CLR_CYAN . "\n========================================================================\n";
echo "                         Consolidated Test Report\n";
echo "========================================================================\n" . CLR_RESET;
printf("%-40s | %-10s | %-12s\n", "Test Suite", "Status", "Duration (s)");
echo "------------------------------------------------------------------------\n";

foreach ($results as $path => $res) {
    $name = basename($path);
    $statusColor = ($res['status'] === 'PASS') ? CLR_GREEN : CLR_RED;
    printf(
        "%-40s | %s%-10s%s | %-12.3f\n",
        $name,
        $statusColor,
        $res['status'],
        CLR_RESET,
        $res['duration']
    );
}

echo "------------------------------------------------------------------------\n";
$summaryColor = ($failedCount === 0) ? CLR_GREEN : CLR_RED;
$summaryText = ($failedCount === 0) ? "ALL TESTS PASSED" : "$failedCount TEST SUITE(S) FAILED";

echo CLR_BOLD . "Summary: " . $summaryColor . $summaryText . CLR_RESET . CLR_BOLD . "\n";
echo "Total Execution Time: " . number_format($totalDuration, 2) . " seconds\n";
echo CLR_CYAN . "========================================================================\n" . CLR_RESET;

exit($failedCount > 0 ? 1 : 0);
