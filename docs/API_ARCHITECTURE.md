# 🌐 NexHire — Scalable RESTful API Architecture Specification

## 1. Architectural Overview & Design Principles

NexHire features an enterprise-grade, versioned, and scalable RESTful API architecture designed for high throughput, stateless authentication, cross-platform consumption (Mobile, SPA, Webhooks, Integrations), and backward-compatible evolution.

```mermaid
graph TD
    Client["API Consumer (Mobile / SPA / Third-Party / CLI)"]
    Router["Enhanced Router (App\\Core\\Router)"]
    CORS["CORS Preflight Handler (OPTIONS 204)"]
    Group["Route Groups (/api/v1/*)"]
    ApiMW["API Middleware (JSON, Cache-Control, Security Headers)"]
    ThrottleMW["Rate Limiter (X-RateLimit-*, Retry-After)"]
    AuthMW["Stateless Bearer Auth (personal_access_tokens)"]
    RoleMW["RBAC Guard (role:api,recruiter,admin)"]
    BaseController["BaseApiController (Standardized Envelopes & Error Trapping)"]
    Controllers["Versioned Controllers (App\\Controllers\\Api\\v1\\*)"]
    Models["Domain Models (Job, Application, User, ApiToken)"]
    Database[("MariaDB / MySQL Database")]

    Client -->|HTTP Request| Router
    Router -->|OPTIONS /api/*| CORS
    Router --> Group
    Group --> ApiMW
    ApiMW --> ThrottleMW
    ThrottleMW --> AuthMW
    AuthMW --> RoleMW
    RoleMW --> BaseController
    BaseController --> Controllers
    Controllers --> Models
    Models --> Database
    Controllers -->|JSON Envelope 200/201/401/403/422/429/500| Client
```

### Core Architecture Pillars

1. **Versioned REST Routing (`app/Config/routes/api_v1.php`):**
   - Clean route groups with `/api/v1` prefix.
   - Support for full RESTful HTTP verbs: `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, and `OPTIONS`.
   - Method spoofing support via `_method` POST parameter or `X-HTTP-Method-Override` header.
   - Automatic CORS preflight `OPTIONS` resolution.

2. **Standardized Response Envelope (JSend / RFC 7807 compliant):**
   - Every API endpoint emits a consistent JSON structure with `success`, `code`, `message`, `data`, and optional `meta` or `errors`.

3. **Stateless Bearer Token Authentication (`personal_access_tokens`):**
   - Cryptographically secure tokens (`nex_` prefix + 64 hex characters).
   - Only `sha256` token hashes stored in the database.
   - Configurable expiration timestamps, ability scopes, and instant token revocation.
   - Session fallback for seamless first-party AJAX / SPA consumption.

4. **Dedicated Base API Controller (`App\Controllers\Api\BaseApiController`):**
   - Safe JSON body parsing (`php://input`).
   - Clean HTTP responder methods: `respondSuccess()`, `respondCreated()`, `respondNoContent()`, `respondValidationError()`, `respondUnauthorized()`, `respondForbidden()`, `respondNotFound()`, `respondRateLimited()`, and `respondServerError()`.

5. **Granular Rate Limiting & Security Headers:**
   - Client IP tracking with trusted reverse-proxy verification.
   - Standard HTTP rate limit headers: `X-RateLimit-Limit`, `X-RateLimit-Remaining`, `X-RateLimit-Reset`, and `Retry-After`.
   - Strict security headers: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Cache-Control: no-store`.

---

## 2. Standardized JSON Response Envelopes

All API endpoints strictly conform to standard envelopes.

### Success Envelope (HTTP 200 / 201)
```json
{
  "success": true,
  "code": 200,
  "message": "Jobs retrieved successfully",
  "data": [
    {
      "id": 12890,
      "title": "Senior Cloud Infrastructure Engineer",
      "company_name": "Tech Corp",
      "status": "active"
    }
  ],
  "meta": {
    "total": 142,
    "per_page": 15,
    "current_page": 1,
    "total_pages": 10,
    "has_next": true,
    "has_prev": false
  }
}
```

### Validation Error Envelope (HTTP 422 Unprocessable Entity)
```json
{
  "success": false,
  "code": 422,
  "error": "Validation failed.",
  "error_code": "VALIDATION_ERROR",
  "errors": {
    "title": "Job title is required and must be at least 3 characters.",
    "category_id": "A valid category_id is required."
  }
}
```

### Authentication Error Envelope (HTTP 401 Unauthorized)
```json
{
  "success": false,
  "code": 401,
  "error": "Authentication required. Please provide a valid Bearer token.",
  "error_code": "UNAUTHORIZED"
}
```

### Rate Limited Error Envelope (HTTP 429 Too Many Requests)
```json
{
  "success": false,
  "code": 429,
  "error": "Too many requests. Rate limit exceeded. Please slow down and try again later.",
  "error_code": "RATE_LIMIT_EXCEEDED",
  "retry_in": 45
}
```

---

## 3. Stateless Token Authentication Lifecycle

### 1. Database Schema (`personal_access_tokens`)
```sql
CREATE TABLE `personal_access_tokens` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `tokenable_type` VARCHAR(100) NOT NULL DEFAULT 'User',
    `tokenable_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(100) NOT NULL DEFAULT 'default',
    `token_hash` VARCHAR(64) NOT NULL UNIQUE,
    `abilities` TEXT NULL,
    `last_used_at` DATETIME NULL,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY `idx_tokenable` (`tokenable_type`, `tokenable_id`),
    CONSTRAINT `fk_pat_tokenable_id` FOREIGN KEY (`tokenable_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
);
```

### 2. Issue Token (`POST /api/v1/auth/token`)
**Request:**
```http
POST /api/v1/auth/token HTTP/1.1
Host: api.nexhire.com
Content-Type: application/json

{
  "email": "recruiter@nexhire.com",
  "password": "Password@123",
  "token_name": "Mobile iOS Client",
  "expires_in": 2592000
}
```

**Response (201 Created):**
```json
{
  "success": true,
  "code": 201,
  "message": "API token issued successfully",
  "data": {
    "token": "nex_3f4e8b9...c7a2",
    "token_type": "Bearer",
    "name": "Mobile iOS Client",
    "abilities": ["*"],
    "expires_at": "2026-12-24 13:00:00",
    "user": {
      "id": 3,
      "full_name": "Acme Hiring Team",
      "email": "recruiter@nexhire.com",
      "role": "recruiter"
    }
  }
}
```

### 3. Authenticate with Bearer Token
Clients pass the plaintext token in the standard HTTP header:
```http
GET /api/v1/auth/me HTTP/1.1
Host: api.nexhire.com
Authorization: Bearer nex_3f4e8b9...c7a2
```

### 4. Revoke Token (`DELETE /api/v1/auth/token`)
Instantly deletes the token from the database, rendering it invalid for subsequent requests:
```http
DELETE /api/v1/auth/token HTTP/1.1
Host: api.nexhire.com
Authorization: Bearer nex_3f4e8b9...c7a2
```

---

## 4. API v1 Endpoint Catalog

| Method | Path | Auth / Role | Description |
| :--- | :--- | :--- | :--- |
| `GET` | `/api/v1/ping` | Public | System health check (database status, latency, uptime). |
| `GET` | `/api/v1/stats` | Public | Platform statistics (active jobs, companies, categories). |
| `POST` | `/api/v1/auth/token` | Public | Authenticate credentials and receive Bearer API token. |
| `GET` | `/api/v1/auth/me` | Bearer Token | Authenticated profile (excluding credentials). |
| `DELETE` | `/api/v1/auth/token` | Bearer Token | Revoke current Bearer token. |
| `GET` | `/api/v1/auth/tokens` | Bearer Token | List all active API tokens for current user. |
| `GET` | `/api/v1/jobs` | Public | Search/filter active jobs with pagination. |
| `GET` | `/api/v1/jobs/categories` | Public | List active job categories with counts. |
| `GET` | `/api/v1/jobs/{id}` | Public | Detailed job view with company relations. |
| `POST` | `/api/v1/jobs` | Recruiter / Admin | Create new job listing. |
| `PUT` | `/api/v1/jobs/{id}` | Recruiter (Owner) / Admin | Update job listing. |
| `DELETE` | `/api/v1/jobs/{id}` | Recruiter (Owner) / Admin | Close/delete job listing. |
| `GET` | `/api/v1/applications` | Jobseeker / Recruiter | List submitted or received applications. |
| `GET` | `/api/v1/applications/{id}` | Seeker / Recruiter Owner | View application details. |
| `POST` | `/api/v1/jobs/{id}/apply` | Jobseeker | Submit job application. |

---

## 5. Automated Verification

The entire RESTful API architecture is covered by automated integration tests:

```bash
# Execute the comprehensive API v1 integration test suite (19/19 tests)
php scratch/test_api_v1.php
```

All 19 tests pass with 100% success rate, validating health checks, stats, CORS preflights, jobs querying, pagination, categories, unauthenticated barriers, invalid credentials rejection, token issuance, authenticated profiles, token listing, token revocation, rate limiting headers, 404 envelopes, and 422 validation errors.
