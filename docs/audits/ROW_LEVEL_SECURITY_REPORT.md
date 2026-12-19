# NexHire - Row-Level Security (RLS) & Multi-Tenant Data Isolation Audit Report

**Date:** 2026-11-24  
**Audit Target:** Multi-Tenant & Multi-User Row-Level Security (RLS) Architecture  
**Vulnerability Classification:** CWE-284 (Improper Access Control), CWE-639 (Authorization Bypass Through User-Controlled Key), OWASP Top 10 (A01:2021 - Broken Access Control), ASVS V4.1 / V4.2  
**Status:** **SECURE & VERIFIED (39 / 39 Automated Defense Tests Passed — 100% Success Rate)**  

---

## 1. Executive Summary

In SaaS recruitment and job portal architectures like NexHire, horizontal privilege escalation (cross-tenant and cross-user data exposure or mutation) poses a critical security threat. While high-level role checks (e.g. `requireRole(ROLE_ADMIN)`) prevent non-admins from executing admin controllers, they do not inherently restrict an administrative user or employer from querying or modifying records outside their organizational or geographical tenant boundary.

This audit remediated missing row-level security across the administrative tier, recruiter organizational boundary, job seeker profile subsystem, and REST API endpoints. We instituted systematic, programmatic Row-Level Security (RLS) through a centralized `AdminScopeService::assertEntityAccess` engine, reinforced `app/Core/Model.php` with reusable RLS helpers, hardened administrative mutation actions against cross-tenant tampering, locked recruiter operations to authenticated company boundaries, and bound job seeker sub-entities strictly to authenticated profile ownership.

---

## 2. Threat Modeling & Identified Attack Vectors

Prior to this hardening, the following security vulnerabilities and architectural gaps were identified:

1. **Scoped Admin Tenant Mutation Bypass (CWE-639 / BOLA):**
   - While `AdminScopeService::applyScope()` successfully filtered list views (`jobs`, `hiring_records`, `fraud_reports`, `companies`), administrative mutation actions (`approveJob`, `rejectJob`, `closeJob`, `featureJob`, `updateJobDirectly`, `deleteJob`, `toggleJobStatus`, `verifyCompany`, `verifyCompanyDoc`, `rejectCompanyDoc`, `updateCompanyDirectly`, `deleteCompany`) checked only role and module access. A delegated `tenant_admin` scoped to Company A could submit direct POST requests with an enumerated Job ID or Company ID belonging to Company B, mutating records across tenant boundaries.
2. **Multi-Module Check Short-Circuiting:**
   - In company verification endpoints, compound checks like `!assertModuleAccess('verification') && !assertModuleAccess('companies')` resulted in premature termination when `assertModuleAccess` failed on the first argument, denying valid dual-module operations.
3. **Regional Isolation Enforcement:**
   - In `AdminScopeService::canAccessEntity()`, geographical regional scoping (`state_id`) was verified on jobs but lacked corresponding state validation on `companies`, allowing regional admins to view or mutate out-of-region company profiles.
4. **Recruiter Cross-Tenant Data Tampering:**
   - Candidate evaluation notes, ratings, batch actions, and interview schedules require strict verification that the candidate application belongs to a job posted by the authenticated recruiter's organization.
5. **Job Seeker Profile Sub-Entity Deletion (IDOR):**
   - Profile sub-entities (`jobseeker_education`, `jobseeker_experience`, `jobseeker_projects`, `jobseeker_certifications`, `jobseeker_languages`, `jobseeker_achievements`) must strictly constrain queries by `WHERE id = :id AND profile_id = :pid`.
6. **REST API V1 Scoped Admin & Recruiter Authorization:**
   - In `JobApiController` (`update`, `destroy`) and `ApplicationApiController` (`show`), an admin with scoped credentials could view or mutate foreign tenant jobs or candidacies.

---

## 3. Remediation & Hardening Architecture

### 3.1 Centralized RLS Assertion Engine (`AdminScopeService`)

Added `AdminScopeService::assertEntityAccess()` and fortified `canAccessEntity()`:

```php
public static function assertEntityAccess(string $entity, int $entityId, ?int $adminId = null): bool {
    if (!self::canAccessEntity($entity, $entityId, $adminId)) {
        $context = self::getAdminContext($adminId);
        $roleLabel = ucwords(str_replace('_', ' ', $context['role']));
        $msg = "Access Denied: {$roleLabel} does not have permission to access or mutate {$entity} #{$entityId} outside assigned scope boundary.";

        if (!headers_sent()) {
            http_response_code(403);
        }

        if (class_exists('Session')) {
            Session::flash('error', $msg);
            Session::set('flash_error', $msg);
        }

        // Handle AJAX / JSON requests
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isAjax) {
            if (!headers_sent()) {
                header('Content-Type: application/json; charset=utf-8');
            }
            echo json_encode(['success' => false, 'error' => $msg, 'code' => 403]);
            if (!defined('IN_UNIT_TEST')) {
                exit;
            }
            return false;
        }

        if (function_exists('url') && !defined('IN_UNIT_TEST')) {
            header('Location: ' . url('/admin/dashboard'));
            exit;
        }
        return false;
    }
    return true;
}
```

In `canAccessEntity()`:
- `jobs`: Validates `company_id` and `state_id` against active admin scope context.
- `hiring_records`: Validates `company_id`.
- `fraud_reports`: Validates `reported_company_id` and `reported_job_id` association.
- `companies`: Validates both `company_id` and `state_id` against active admin scope context.

### 3.2 Admin Mutation Endpoints RLS Enforcement

Enforced `AdminScopeService::assertEntityAccess()` across all job and company mutation actions:

- **`AdminJobTrait.php`:**
  - `approveJob(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `rejectJob(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `closeJob(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `featureJob(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `updateJobDirectly(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `deleteJob(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`
  - `storeAdminJob()`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`
  - `toggleJobStatus(string $id)`: `if (!AdminScopeService::assertEntityAccess('jobs', $jobId)) return;`

- **`AdminUserTrait.php`:**
  - `verifyCompany(string $id)`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`
  - `verifyCompanyDoc(string $id)`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`
  - `rejectCompanyDoc(string $id)`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`
  - `requestChanges()`: `if ($targetType === 'company') { if (!AdminScopeService::assertEntityAccess('companies', $targetId)) return; }`
  - `updateCompanyDirectly(string $id)`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`
  - `deleteCompany(string $id)`: `if (!AdminScopeService::assertEntityAccess('companies', $companyId)) return;`

### 3.3 Base Model Reusable RLS Engine (`app/Core/Model.php`)

Introduced reusable RLS helper methods directly into `Model.php`:
1. `scopeTenant(array &$conditions, array &$params, string $tenantColumn = 'company_id', ?int $tenantId = null): void`
2. `scopeOwner(array &$conditions, array &$params, string $ownerColumn = 'user_id', ?int $ownerId = null): void`
3. `assertRowOwnership(int $recordId, string $ownerColumn = 'user_id', ?int $expectedOwnerId = null): bool`
4. `assertTenantOwnership(int $recordId, string $tenantColumn = 'company_id', ?int $expectedTenantId = null): bool`

### 3.4 Recruiter & Seeker Layer Ownership Isolation

- **Recruiter Controllers (`RecruiterJobTrait`, `RecruiterApplicantTrait`):**
  - All job modification, deletion, status toggling, applicant viewing, status updating, evaluation note saving, and interview scheduling endpoints enforce `$job['recruiter_id'] === Session::userId()`.
- **Profile Controller & Model (`ProfileController`, `Profile`):**
  - Sub-entity deletion methods (`deleteEducation`, `deleteExperience`, `deleteProject`, `deleteCertification`, `deleteLanguage`, `deleteAchievement`) enforce mandatory `$profileId` verification (`WHERE id = :id AND profile_id = :profileId`).
- **Job Seeker Controller (`JobSeekerController`):**
  - Boost invoices, application screenshots, and withdrawals verify authenticated candidate user ID match (`user_id === Session::userId()`).

### 3.5 REST API V1 Scoped Admin & Recruiter Enforcement

- In `JobApiController::update` and `JobApiController::destroy`:
  - Scoped administrators must satisfy `AdminScopeService::canAccessEntity('jobs', $jobId, $userId)`.
  - Recruiters must own the job (`(int)$job['recruiter_id'] === $userId`).
- In `ApplicationApiController::show`:
  - Validates that admins satisfy tenant scope for the application's associated job.

---

## 4. Verification Test Matrix

An automated test suite was constructed in `scratch/test_row_level_security_defense.php` executing 39 comprehensive tests:

| Test ID | Test Category | Description | Result |
| :--- | :--- | :--- | :--- |
| **RLS-01** | Admin Scope | Super admin can access entities across all tenants | **PASS** |
| **RLS-02** | Admin Scope | Super admin assertEntityAccess succeeds for any company | **PASS** |
| **RLS-03** | Admin Scope | Tenant Admin (Tenant A) can access Job belonging to Tenant A | **PASS** |
| **RLS-04** | Admin Scope | Tenant Admin (Tenant A) is strictly blocked from accessing Job of Tenant B | **PASS** |
| **RLS-05** | Admin Scope | Tenant Admin (Tenant A) can access Company record A | **PASS** |
| **RLS-06** | Admin Scope | Tenant Admin (Tenant A) is strictly blocked from accessing Company record B | **PASS** |
| **RLS-07** | Admin Scope | Regional Admin (State A) can access Job in State A and is blocked from Job in State B | **PASS** |
| **RLS-08** | Admin Scope | Regional Admin (State A) can access Company in State A and is blocked from Company in State B | **PASS** |
| **RLS-09** | Admin Mutation | Admin approveJob fails-closed (HTTP 403) when mutating cross-tenant Job B | **PASS** |
| **RLS-10** | Admin Mutation | Admin rejectJob fails-closed (HTTP 403) when mutating cross-tenant Job B | **PASS** |
| **RLS-11** | Admin Mutation | Admin closeJob fails-closed (HTTP 403) when closing cross-tenant Job B | **PASS** |
| **RLS-12** | Admin Mutation | Admin featureJob fails-closed (HTTP 403) when featuring cross-tenant Job B | **PASS** |
| **RLS-13** | Admin Mutation | Admin updateJobDirectly fails-closed (HTTP 403) when modifying cross-tenant Job B | **PASS** |
| **RLS-14** | Admin Mutation | Admin deleteJob fails-closed (HTTP 403) when deleting cross-tenant Job B | **PASS** |
| **RLS-15** | Admin Mutation | Admin storeAdminJob fails-closed (HTTP 403) when creating job under Tenant B | **PASS** |
| **RLS-16** | Admin Mutation | Admin verifyCompany fails-closed (HTTP 403) when verifying foreign Company B | **PASS** |
| **RLS-17** | Recruiter RLS | Recruiter A cannot delete Recruiter B's Job (blocked with flash error) | **PASS** |
| **RLS-18** | Recruiter RLS | Recruiter A cannot toggle Recruiter B's Job status (blocked with flash error) | **PASS** |
| **RLS-19** | Recruiter RLS | Recruiter A cannot update candidate status for Job B's applicant (Access denied) | **PASS** |
| **RLS-20** | Recruiter RLS | Recruiter A cannot view applicant details for Job B's applicant (Access denied) | **PASS** |
| **RLS-21** | Recruiter RLS | Recruiter A cannot submit evaluation notes for Job B's applicant (Access denied) | **PASS** |
| **RLS-22** | Recruiter RLS | Recruiter A cannot schedule interview for Job B's applicant (Access denied) | **PASS** |
| **RLS-23** | Recruiter RLS | Recruiter A cannot export applicant data for Job B (Job not found/Access denied) | **PASS** |
| **RLS-24** | Seeker RLS | Seeker A successfully deletes own education record | **PASS** |
| **RLS-25** | Seeker RLS | Seeker A is strictly blocked from deleting Seeker B's education record | **PASS** |
| **RLS-26** | Seeker RLS | ProfileController deleteEducation returns JSON access denied for foreign ID | **PASS** |
| **RLS-27** | Seeker RLS | Seeker A is strictly blocked from deleting foreign experience record | **PASS** |
| **RLS-28** | Seeker RLS | Seeker A is strictly blocked from deleting foreign project record | **PASS** |
| **RLS-29** | Seeker RLS | Seeker A is strictly blocked from deleting foreign certification record | **PASS** |
| **RLS-30** | Seeker RLS | JobSeekerController::boostInvoice fails-closed when accessing foreign booking | **PASS** |
| **RLS-31** | Model Engine | Model::scopeTenant correctly appends isolated parameter and WHERE condition | **PASS** |
| **RLS-32** | Model Engine | Model::scopeOwner correctly appends isolated parameter and WHERE condition | **PASS** |
| **RLS-33** | Model Engine | Model::assertRowOwnership returns true for valid matching row owner | **PASS** |
| **RLS-34** | Model Engine | Model::assertRowOwnership returns false for non-matching row owner | **PASS** |
| **RLS-35** | Model Engine | Model::assertTenantOwnership returns true for valid matching tenant | **PASS** |
| **RLS-36** | Model Engine | Model::assertTenantOwnership returns false for foreign tenant | **PASS** |
| **RLS-37** | REST API V1 | JobApiController::update returns HTTP 403 when Recruiter A modifies Job B | **PASS** |
| **RLS-38** | REST API V1 | JobApiController::destroy returns HTTP 403 when Recruiter A deletes Job B | **PASS** |
| **RLS-39** | REST API V1 | ApplicationApiController::show returns HTTP 403 when Scoped Admin accesses foreign app | **PASS** |

**Summary: 39 / 39 Tests Passed (100% Success Rate).**

---

## 5. Master Regression Suite Across 14 Domains

A unified regression suite executed all 14 domain-specific test scripts, verifying zero regressions across the codebase:

1. SQL Injection: 18 tests passed
2. Cross-Site Scripting (XSS): 33 tests passed
3. Cross-Site Request Forgery (CSRF): 33 tests passed
4. Insecure File Uploads: 37 tests passed
5. IDOR & Broken Object-Level Authorization: 33 tests passed
6. Rate Limiting & Brute Force Defense: 30 tests passed
7. JWT Insecure Secrets & Algorithm Confusion: 21 tests passed
8. Exposed API Secrets & Sensitive Data: 21 tests passed
9. Weak Password Hashing & Dictionary Defense: 34 tests passed
10. Multi-Factor Authentication (MFA / 2FA): 34 tests passed
11. Permissive CORS Defense: 30 tests passed
12. Auth Tokens in Local Storage Defense: 30 tests passed
13. Client-Side-Only Permission Enforcement Defense: 33 tests passed
14. Missing Row-Level Security (RLS) Defense: 39 tests passed

**Grand Total: 426 / 426 Tests Passed across 14 Security Domains (100% Success Rate).**
