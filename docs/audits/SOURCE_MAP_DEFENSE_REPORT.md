# 🛡️ Source Map Defense Audit & Remediation Report (Domain 17)

**CWE-540: Inclusion of Sensitive Information in Source Code**  
**OWASP A05:2021: Security Misconfiguration**  
**Test Suite:** `scratch/test_source_map_defense.php`  
**Test Status:** 🟢 **61 / 61 TESTS PASSED (100% SUCCESS RATE)**  
**Audit Date:** November 24, 2026  
**Auditor:** Antigravity Autonomous Security Engine  

---

## 1. Executive Summary

Exposed source maps (`.map`, `.js.map`, `.css.map`) represent a severe information disclosure vulnerability. While source maps are invaluable during local development to map minified, obfuscated, or transpiled code back to the original source code (TypeScript, Sass, ES6+ modules), leaving them exposed in production environments allows attackers and reverse engineers to:
1. Reconstruct full unminified source code, comments, and internal logic.
2. Uncover private backend API endpoints, internal parameters, and payload schemas.
3. Identify client-side cryptographic routines, signing algorithms, and authorization checks.
4. Discover hardcoded development notes, deprecated flags, or vulnerable third-party dependencies.

NexHire has implemented an **enterprise-grade, defense-in-depth source map protection architecture** combining web server rejection rules, application router intercepts, response header stripping, and automated build asset sanitization.

---

## 2. Multi-Layer Defense Architecture

```mermaid
flowchart TD
    REQ["Incoming Client Request\n(e.g., /assets/js/app.js.map)"]
    
    subgraph WebServer ["Layer 1: Web Server (.htaccess / Apache / Nginx)"]
        RW["RewriteRule \.(map|map\..*)$ - [F,L]"]
        FM["<FilesMatch '(?i)(\.map|\.env.*)'>\nRequire all denied"]
        HU["Header unset SourceMap\nHeader unset X-SourceMap"]
    end
    
    subgraph Application ["Layer 2: Application Front Controller (public/index.php)"]
        IDX["Immediate regex check on REQUEST_URI\npreg_match('/\.map(\.js|\.css)?$/i')\n=> HTTP 404 text/plain (no stack trace)"]
    end
    
    subgraph Router ["Layer 3: Router Intercept (app/Core/Router.php)"]
        RTR["SourceMapGuard::isSourceMapPath($path)\n=> HTTP 404 & exit"]
    end
    
    subgraph BuildEngine ["Layer 4: Asset Sanitization Engine (app/Core/SourceMapGuard.php)"]
        STRIP["Strip //# sourceMappingURL= directives"]
        DATAURI["Strip inline Base64 data URI source maps"]
        SCAN["Recursive directory scanner & auto-purger"]
    end

    REQ --> WebServer
    WebServer -->|If bypassed or dev server| Application
    Application --> Router
    BuildEngine -->|Pre-deployment & Build Pipeline| ProductionAssets["Sanitized Production Assets"]
```

---

## 3. Implementation Details

### 3.1 Web Server Hardening (`public/.htaccess`, `.htaccess`)
The Apache `.htaccess` configurations across root, `public/`, `hostinger_live/`, and `production_release/` have been updated with explicit rules:
- **RewriteRule Blocking:** Returns an immediate HTTP 403 Forbidden for any request ending in `.map` or containing `.map.` query trails:
  ```apache
  # Security: Block all source map requests with HTTP 403 Forbidden
  RewriteRule \.(map|map\..*)$ - [F,L]
  ```
- **FilesMatch Deny Rule:**
  ```apache
  <FilesMatch "(?i)(\.map|\.env.*|\.git.*|\.key|\.pem|\.cert|\.secret|\.ini|\.sql|\.log|\.sh|\.yml|\.yaml|\.bak|\.conf|composer\.(json|lock))$">
      Require all denied
  </FilesMatch>
  ```
- **Header Unsetting:** Strips any potential source map header disclosures:
  ```apache
  Header unset SourceMap
  Header unset X-SourceMap
  ```

### 3.2 Application Entry Point Defense (`public/index.php`)
Before any routing or database initialization occurs, `public/index.php` checks the incoming `REQUEST_URI`:
```php
// Security Defense: CWE-540 Source Map Leakage Prevention
$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '';
if (preg_match('/\.map(\.js|\.css)?$/i', $requestPath)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    echo 'Not Found';
    exit;
}
```

### 3.3 Core Router Guard (`app/Core/Router.php`)
The router validates incoming paths against `SourceMapGuard::isSourceMapPath()` to immediately reject source map requests before attempting any controller dispatch.

### 3.4 Automated Asset Sanitizer (`app/Core/SourceMapGuard.php`)
The `SourceMapGuard` service provides:
1. **`isSourceMapPath(string $path): bool`**: Path and query analyzer flagging `.map`, `.js.map`, `.css.map`, `.map.js`, and `.map.css`.
2. **`stripSourceMapDirectives(string $content): string`**: Strips single-line (`//# sourceMappingURL=`), multiline (`/*# sourceMappingURL=*/`), legacy (`//@ sourceMappingURL=`), and inlined Base64 data URIs (`data:application/json;base64,...`).
3. **`sanitizeAssetFile(string $filePath): bool`**: Safely sanitizes individual JavaScript or CSS assets in-place.
4. **`scanDirectory(string $dir): array`**: Recursively scans directories to detect stray `.map` files or embedded directives.
5. **`purgeSourceMaps(string $dir): array`**: Deletes `.map` files and sanitizes all CSS/JS bundles.
6. **`assertNoExposedMaps(string $dir): bool`**: Assertion method for CI/CD test suites to verify zero source map leakage.

---

## 4. Test Verification & Results

The automated test suite `scratch/test_source_map_defense.php` executes **61 comprehensive tests**:

| Section | Focus | Tests Run | Pass | Fail |
|---|---|---|---|---|
| **Section 1** | HTTP Direct Request Blocking (.js.map, .css.map, uppercase, query strings) | 10 | 10 | 0 |
| **Section 2** | Header Stripping (`SourceMap`, `X-SourceMap`, security headers) | 7 | 7 | 0 |
| **Section 3** | `SourceMapGuard::isSourceMapPath()` positive & negative matching | 16 | 16 | 0 |
| **Section 4** | Directive Stripping (Single-line, multiline, legacy, inline Base64) | 11 | 11 | 0 |
| **Section 5** | Directory Auditing, Asset Sanitization & Live `public/` Verification | 10 | 10 | 0 |
| **Section 6** | Web Server Configuration (`.htaccess` rewrite & filesmatch rules) | 7 | 7 | 0 |
| **TOTAL** | **Domain 17 Comprehensive Verification** | **61** | **61** | **0** |

**Master Regression Result:**
- **17 / 17 Security Domains Passed**
- **592 / 592 Individual Tests Passed (100%)**
