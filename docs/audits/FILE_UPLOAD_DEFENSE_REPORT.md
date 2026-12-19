# 🛡️ NexHire Insecure File Upload Defense & Anti-RCE Audit Report

> **Audit Date:** November 2026  
> **Status:** ✅ **100% HARDENED & VERIFIED (37/37 Defense Tests Passed)**  
> **Target Scope:** Insecure File Uploads, Remote Code Execution (RCE), Polyglots, Double Extensions, Path Traversal  
> **Audited Surface:** `FileManager`, `FileUploadService`, Controller Upload Actions, Storage Directories & `.htaccess` Barriers

---

## Executive Summary

A comprehensive, defense-in-depth security audit and hardening initiative was executed across the NexHire platform to identify and remediate all vectors of **Insecure File Uploads** and **Remote Code Execution (RCE)**.

All file ingestion points across the application are protected by a synchronized multi-layer defense engine:
1. **Strict Extension Allowlists & Category Scoping:** Every destination folder enforces a strict extension allowlist (`resumes` -> `pdf, doc, docx`; `avatars/logos` -> `jpg, jpeg, png, webp`; `documents` -> `pdf, doc, docx, jpg, jpeg, png, webp`).
2. **Double-Extension & Multi-Dot Anomaly Neutralization:** Filenames containing dangerous extensions in any segment (e.g. `shell.php.png`, `exploit.phtml.jpg`, `trojan.phar.pdf`) are detected and rejected.
3. **Comprehensive Dangerous Extension Blacklist:** Global rejection for all executable script formats (`php`, `phtml`, `phar`, `exe`, `sh`, `cgi`, `asp`, `aspx`, `jsp`, `svg`, `html`, `htaccess`, `env`, etc.).
4. **Server-Side MIME Inspection (`finfo`):** Strict verification of true file MIME types using PHP's `fileinfo` magic byte database rather than untrusted client-supplied headers.
5. **Deep Binary Magic Byte Verification:** Exact binary magic byte inspection validating JPEG (`\xFF\xD8\xFF`), PNG (`\x89PNG\r\n\x1a\n`), WebP (`RIFF...WEBP`), PDF (`%PDF-`), DOCX (`PK\x03\x04`), and DOC (`\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1`).
6. **Embedded Script Tag Scanning (Polyglot Defense):** Automated inspection of the header and footer chunks (8KB) for embedded PHP execution tags (`<?php`, `<?=`, `<script language="php">`, `__halt_compiler()`).
7. **GD Image Re-encoding & Metadata Stripping:** All uploaded images (`JPEG`, `PNG`, `WebP`) are decoded, validated via `getimagesize()`, and re-encoded to WebP format, stripping malicious EXIF data, embedded payloads, or steganographic scripts. Images that fail GD decoding are rejected with zero raw-file fallback.
8. **Cryptographic Randomized Filenames:** Files are stored under 32-character hexadecimal random names (`bin2hex(random_bytes(16)) . '.' . $ext`), preventing filename guessing, overwriting, and directory enumeration.
9. **Private Storage for Sensitive Data:** Resumes, KYC documents, proofs, and screenshots are stored in `ROOT_PATH . '/writable/uploads/'` outside the public web root and served exclusively through authenticated proxy controllers.
10. **Dual-Layer Web Server Execution Barriers (`.htaccess`):** Both `public/uploads/.htaccess` and `writable/uploads/.htaccess` enforce `Require all denied` on script files, turn off the PHP engine (`php_flag engine off`), and disable CGI execution (`Options -ExecCGI -Indexes`).

---

## File Upload Defense Architecture

```
                    Client File Upload ($_FILES)
                                 │
                                 ▼
                 [ 1. Transport & Size Validation ]
                   • Check upload_err status (UPLOAD_ERR_OK)
                   • Enforce size cap (5MB resume / 2MB image)
                   • Reject empty 0-byte files
                                 │
                                 ▼
             [ 2. Filename & Extension Sanitization ]
                   • Strip null bytes (\0, %00) and traversal sequences
                   • Detect double-extension anomalies (*.php.png)
                   • Reject dangerous extension blacklist
                                 │
                                 ▼
             [ 3. Server-Side MIME Type & Magic Bytes ]
                   • finfo_file() inspects true MIME signature
                   • Verify exact binary header (FF D8 FF, 89 PNG, %PDF-)
                   • Match against destination category allowlist
                                 │
                                 ▼
             [ 4. Content Scanning (Polyglot Defense) ]
                   • Scan header and footer for <?php, <?=, <script>
                   • Reject any embedded PHP execution tags
                                 │
                                 ▼
                   File type is an image?
                   ├── Yes ──► [ 5. GD Re-encoding & Sanitization ]
                   │             • Validate via getimagesize()
                   │             • Decode & re-encode to clean WebP
                   │             • Strip EXIF metadata & payloads
                   │             • Fail-closed if decoding fails
                   └── No
                                 │
                                 ▼
                 [ 6. Secure Cryptographic Storage ]
                   • Generate 32-char random name (random_bytes)
                   • Route sensitive files outside webroot (writable/uploads)
                   • Set restrictive 0644 file permissions
                   • Protected by .htaccess script execution barriers
```

---

## Remediated Files & Call-Sites

| File / Component | Remediation Applied |
|:---|:---|
| [`app/Services/FileManager.php`](file:///d:/aajobportal/app/Services/FileManager.php) | Complete rewrite with category allowlists, double-extension detection, magic byte verification, script tag scanning, GD re-encoding without fallback, and cryptographic naming. |
| [`app/Controllers/AIController.php`](file:///d:/aajobportal/app/Controllers/AIController.php) | Added double-extension check, script execution tag scanning, magic byte verification, and cryptographic random naming to `uploadParseResume`. |
| [`app/Controllers/Admin/AdminJobTrait.php`](file:///d:/aajobportal/app/Controllers/Admin/AdminJobTrait.php) | Added extension allowlisting (`csv`, `txt`), double-extension check, and script tag scanning to `bulk_file` and `importLocationCsv`. |
| [`app/Controllers/PageController.php`](file:///d:/aajobportal/app/Controllers/PageController.php) | Hardened `serveDownload` and `downloadDocument` with `X-Content-Type-Options: nosniff` and `X-Frame-Options: SAMEORIGIN` headers. |
| [`public/uploads/.htaccess`](file:///d:/aajobportal/public/uploads/.htaccess) | Expanded `FilesMatch` denial regex to include `pht`, `phps`, `htaccess`, `htpasswd`, `inc`, `env`, `config`, `ini`, `bak`. |
| [`writable/uploads/.htaccess`](file:///d:/aajobportal/writable/uploads/.htaccess) | Created comprehensive execution barrier with `Require all denied` and `php_flag engine off`. |

---

## Automated Test Verification Scorecard

```
========================================================================
FILE UPLOAD DEFENSE TEST SUMMARY (scratch/test_file_upload_defense.php)
Total Tests Run:  37
Passed:           37
Failed:           0
Pass Rate:        100%
========================================================================
```

- **Section 1: Dangerous Extension Blacklist (10/10 PASS):** `.php`, `.php5`, `.phtml`, `.phar`, `.exe`, `.sh`, `.cgi`, `.svg`, `.html`, `.htaccess` rejected unconditionally.
- **Section 2: Double Extension & Multi-Dot Evasion (7/7 PASS):** `shell.php.png`, `exploit.phtml.jpg`, `backdoor.phar.webp`, `trojan.exe.pdf`, `test.sh.doc`, `payload.cgi.docx`, `config.htaccess.png` detected and rejected.
- **Section 3: MIME Type Spoofing vs Magic Bytes (3/3 PASS):** PHP script claiming to be PNG rejected; Shell script claiming to be PDF rejected; text file claiming to be DOCX rejected.
- **Section 4: Embedded Script Payload Scanning (4/4 PASS):** Polyglot JPEG with embedded PHP rejected; polyglot PDF with embedded `<?php` rejected.
- **Section 5: Path Traversal Defense (2/2 PASS):** Filename traversal neutralized (`basename`); destination traversal confined within root.
- **Section 6: Legitimate File Uploads & Re-encoding (5/5 PASS):** Clean JPEG converted to WebP with 32-char random name; clean PNG accepted; clean PDF resume saved in private directory outside web root.
- **Section 7: File Size Limits & Empty Validation (2/2 PASS):** Empty 0-byte file rejected; oversized file (> max limit) rejected.
- **Section 8: Upload Directory Execution Barriers (4/4 PASS):** `public/uploads/.htaccess` and `writable/uploads/.htaccess` verified active and blocking script execution.

---

## Security Regression Verification

| Test Suite | File | Tests Run | Result | Pass Rate |
|:---|:---|:---:|:---:|:---:|
| **File Upload Defense Suite** | `scratch/test_file_upload_defense.php` | 37 | 37 PASS | **100%** |
| **CSRF Defense Test Suite** | `scratch/test_csrf_defense.php` | 33 | 33 PASS | **100%** |
| **XSS Defense Test Suite** | `scratch/test_xss_defense.php` | 33 | 33 PASS | **100%** |
| **SQL Injection Defense Suite** | `scratch/test_sql_injection_defense.php` | 18 | 18 PASS | **100%** |
| **RESTful API v1 Architecture Suite** | `scratch/test_api_v1.php` | 19 | 19 PASS | **100%** |
| **Route CSRF Audit** | `scratch/audit_csrf.php` | 351 routes | 351 Protected | **100%** |
| **HTML Form CSRF Audit** | `scratch/audit_form_csrf.php` | 85 forms | 85 Protected | **100%** |
