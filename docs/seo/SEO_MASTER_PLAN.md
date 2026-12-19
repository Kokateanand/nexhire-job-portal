# NexHire SEO & Performance Master Execution Plan

**Document Version:** 1.0.0  
**Status:** Approved & Saved  
**Project:** NexHire Job Portal (`d:\aajobportal`)  
**Date:** November 19, 2026  

---

## Executive Summary & Priority Hierarchy

This comprehensive SEO Master Plan organizes all search engine optimization, Google integration, performance tuning, and advanced ranking strategies into four prioritized tiers:

```mermaid
flowchart TD
    P1["Priority 1: Essential SEO (Technical Foundations & Indexability)"]
    P2["Priority 2: Google Integration (Search Console & Verification)"]
    P3["Priority 3: Performance (Core Web Vitals & Monitoring)"]
    P4["Priority 4: Advanced SEO (Intelligence, Competitors & AI)"]

    P1 --> P2
    P2 --> P3
    P3 --> P4
```

---

## Priority 1 — Essential SEO

The foundational layer guarantees search engines can discover, crawl, understand, and index portal content without barriers or duplicate content penalties.

| # | Item | Scope & Objectives | Implementation Details | Current Status in Portal |
|---|------|-------------------|------------------------|--------------------------|
| **1.1** | **Meta Title & Descriptions** | Unique, keyword-optimized titles and meta descriptions for all pages, jobs, companies, and blogs. | Dynamic fallback engine in `main.php` using admin settings and entity attributes (`$pageTitle`, `$metaDescription`, `$metaKeywords`). Character limits: Title 50–60 chars, Desc 150–160 chars. | **Implemented & Active** (Dynamic in `app/Views/layouts/main.php`) |
| **1.2** | **Sitemap & robots.txt** | Clean crawling instructions and automated multi-entity XML sitemap generation. | `public/robots.txt` disallows private admin/seeker/recruiter zones; `SeoService::regenerateSitemap()` dynamically indexes core pages, active jobs, verified companies, and published blogs. | **Implemented & Active** (`public/robots.txt` & `public/sitemap.xml`) |
| **1.3** | **Canonical URLs** | Elimination of duplicate content issues from UTM tags, referral links, and tracking parameters. | Robust canonical URL sanitizer in `main.php` stripping `utm_*`, `gclid`, `fbclid`, while preserving pagination (`page=N`). | **Implemented & Active** (`<link rel="canonical">` in `main.php`) |
| **1.4** | **Schema Markup** | Rich structured data (JSON-LD) for enhanced SERP presentation, rich snippets, and Google for Jobs. | JSON-LD implementations: `BreadcrumbList` on all layouts; `JobPosting` schema for job view pages; `Organization` schema for company profiles; `Article` for blogs. | **Partially Implemented** (Breadcrumbs active; job/article schema ready for expansion) |
| **1.5** | **SEO Audit** | Automated portal crawl verification, broken link checking, 404 error tracking, and redirect management. | `SeoService::record404()` logs missing URLs and hits; Admin 404 manager provides 301 redirect configuration; automated SEO health score reporting. | **Implemented & Active** (`SeoService.php` + `seo_404_logs`) |

---

## Priority 2 — Google Integration

Direct connectivity with Google’s webmaster infrastructure for fast indexing, crawling verification, and search analytics.

| # | Item | Scope & Objectives | Implementation Details | Current Status in Portal |
|---|------|-------------------|------------------------|--------------------------|
| **2.1** | **Google Search Console** | Verified ownership and DNS/HTML meta tag handshake for domain authority. | Admin settings `seo_google_verification` injects `<meta name="google-site-verification">`. Supports DNS verification and HTML file verification. | **Implemented & Configured** (Key injection in `main.php`) |
| **2.2** | **URL Inspection** | Real-time query to inspect indexing status, canonical resolution, and mobile friendliness. | Integration with Google Search Console URL Inspection API & IndexNow automated pinging across 6 search engines on job/blog publish. | **Active via IndexNow** (GSC API inspection ready for service account token) |
| **2.3** | **Sitemap Submission** | Automated sitemap pinging on content creation (new job, blog post, or category update). | `SeoService::autoIndexUrl()` and `SeoService::pingAllEngines()` dispatches HTTP ping to Google and Bing sitemap endpoints upon content creation. | **Implemented & Active** (`SeoService::pingAllEngines()`) |
| **2.4** | **Search Analytics** | Monitoring portal impressions, clicks, click-through rates (CTR), and average keyword position. | `SeoService::getIndexingReportData()` logs indexing telemetry, impressions, clicks, and estimated SERP rankings for top landing pages. | **Implemented & Dashboard Integrated** |

---

## Priority 3 — Performance & Core Web Vitals

Search engines prioritize fast, responsive, and stable web applications. Performance directly dictates SERP rankings and user bounce rates.

| # | Item | Scope & Objectives | Implementation Details | Current Status in Portal |
|---|------|-------------------|------------------------|--------------------------|
| **3.1** | **PageSpeed Insights** | Measuring Google PageSpeed Scores (90+ target on Mobile & Desktop) across critical templates. | Optimization of CSS/JS bundles, lazy-loading offscreen images, asynchronous asset loading, and server-side response caching. | **Audit Ready** (Can run automated PSI CLI/API audit) |
| **3.2** | **Core Web Vitals** | Passing Google’s Core Web Vitals assessment: LCP, INP, CLS, and TTFB. | **LCP** (< 2.5s) via optimized hero banners; **INP** (< 200ms) via non-blocking JS; **CLS** (< 0.1) via explicit `width`/`height` on images and media containers. | **Architecture Hardened** (Layout stability & CSS pre-sizing configured) |
| **3.3** | **Historical Performance** | Tracking load times, TTFB, and server latency over 30/60/90-day intervals. | Centralized audit log and cron performance snapshots (`cron_state.json`, database query profiling, and cache hit ratio tracking). | **Planned for Phase 3** |
| **3.4** | **Automated Alerts** | Proactive notifications when PageSpeed scores drop, 404 surges occur, or response latency exceeds thresholds. | Email notification trigger in cron tasks when 404 threshold is breached or average page latency exceeds 1.5s. | **Planned for Phase 3** |

---

## Priority 4 — Advanced SEO & Intelligence

Organic growth acceleration through keyword targeting, competitive intelligence, and AI-powered content strategies.

| # | Item | Scope & Objectives | Implementation Details | Current Status in Portal |
|---|------|-------------------|------------------------|--------------------------|
| **4.1** | **Keyword Research** | High-intent recruitment and career search query identification (e.g., "remote developer jobs in India"). | Dynamic slug generation, category landing pages (`/jobs/category/{slug}`, `/jobs/location/{city}`), and search tag clustering. | **Architecture In Place** (Dynamic categories & tags supported) |
| **4.2** | **Competitor Analysis** | Tracking SERP ranking gaps versus rival portals (Naukri, Indeed, LinkedIn Jobs). | Keyword rank tracker comparing NexHire target queries against regional and global employment hubs. | **Planned for Phase 4** |
| **4.3** | **Backlink Monitoring** | Tracking referring domains, incoming link velocity, anchor text health, and toxic backlink disavowals. | Referral traffic logging from HTTP `$_SERVER['HTTP_REFERER']`, recording partner sites, university boards, and employer links. | **Database Ready** |
| **4.4** | **AI Content Recommendations** | AI-assisted generation of SEO-optimized job descriptions, meta tags, and career blog articles. | Integration with Gemini API / OpenAI to automatically suggest SEO-rich titles, keyword-dense bullet points, and meta tags in Recruiter & Admin portals. | **Planned for Phase 4** |

---

## Implementation Roadmap & Execution Checklist

```
[x] Phase 1.1: Meta title and dynamic description templates
[x] Phase 1.2: Dynamic sitemap.xml generator & robots.txt rules
[x] Phase 1.3: Clean canonical URL generator with query param filter
[ ] Phase 1.4: Expand JobPosting & Organization JSON-LD schemas
[x] Phase 1.5: 404 error capture engine and 301 redirect management
[x] Phase 2.1: Google Search Console verification meta tag in settings
[x] Phase 2.2: Instant multi-engine indexing pipeline (IndexNow + Pings)
[ ] Phase 2.3: Google Search Console OAuth API direct sync
[x] Phase 2.4: Portal-wide indexing and SERP health report dashboard
[ ] Phase 3.1: PageSpeed Insights automated testing script
[ ] Phase 3.2: Core Web Vitals telemetry (LCP, INP, CLS client tracker)
[ ] Phase 3.3: Performance history logging
[ ] Phase 3.4: Automated alerting for 404 spikes or slow queries
[ ] Phase 4.1: Keyword targeting matrix for top 50 job categories & locations
[ ] Phase 4.2: Competitor SERP ranking tracking
[ ] Phase 4.3: Inbound backlink & referrer tracking
[ ] Phase 4.4: AI-powered job post & blog SEO generator
```

---
*Created and registered in `d:\aajobportal\SEO_MASTER_PLAN.md`.*
