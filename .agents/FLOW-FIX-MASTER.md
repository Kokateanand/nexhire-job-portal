# FLOW-FIX MASTER PROMPT - NexHire
(Save as `.agents/FLOW-FIX-MASTER.md`. It is never uploaded to Hostinger.)

**PROJECT:** NexHire, a custom PHP 8.2 MVC job portal for Hostinger shared hosting (no Docker, no Node on the server). 754 routes, about 195 views, 125 tables. Roles: public visitor, seeker (`jobseeker`), recruiter, admin. Read `.agents/AGENTS.md` first.

## 0. WHY THIS TASK EXISTS
The owner has asked several times: "for every flow, every step must have a working screen, and every screen must have a working backend." Earlier fixes were done by stage and by file, so some flows still have a missing screen, a dead button, a setting that does nothing, or a business rule that is wrong. This task works **by flow**, from the user's side, and proves each flow in a real browser.

A **flow** is something a person does from start to end (for example "recruiter buys a plan"). The 18 flows are listed in section 4.

## 1. WORKING PROTOCOL (strict)
1. First write ONE master plan (sections 2 and 3 done, the flow order, risks, the files you expect to touch) and STOP. When I reply "approved", do **all flows one after another without asking again**, except in the stop conditions below.
2. If there is no Git repository, STOP and tell me (Git must exist first). Work on branch `flows`; one branch per flow `flow-F05-...`; one commit per fix; merge a flow only when its tests pass.
3. For each flow run the loop: **A) read the code and the screens, B) write the flow sheet, C) write the browser test (it fails where bugs exist), D) fix, E) rerun, F) write the flow report, G) next flow.**
4. Never write "done", "working", "complete" or "no bugs" without proof: command output, test name with result, screenshot path, or file + line. Statuses only: PASS / FAIL / FIXED / NOT TESTED / UNSURE.
5. NEVER change a test to make it pass. A wrong test needs a written reason and my OK.
6. Safety: never edit `.env`, never touch real data, never use real money or real keys (sandbox, mocks, fake data only), never delete a file without listing it first. Never print secrets.
7. **Stop and ask me** only when: (a) a business rule is unclear and two reasonable answers exist (write the question in `/qa-report/OWNER-QUESTIONS.md`, apply the safest behaviour, mark it OPEN, and continue), (b) a fix needs a destructive database change, (c) the same test fails twice after fixes, (d) you want to delete a feature. **Checkpoint:** after flows F05, F10 and F15, write a summary and STOP for my review.
8. At the end write `/qa-report/FLOW-REPORT.md` and update `/qa-report/PROGRESS.md`.

## 2. DEFINITION: A FLOW IS COMPLETE ONLY WHEN ALL 14 POINTS ARE TRUE
1. **Entry:** the right role sees a menu item, button or link that starts it. Other roles do not.
2. **Every step has a screen** (page, modal, drawer or tab). No step is reachable only by typing a URL.
3. **Every control does something:** each button, link, form and toggle calls a working backend route and the result is visible.
4. **Every backend action has a UI:** each route (except webhooks, cron, API and aliases) is reached from a real control.
5. **Success:** a clear message, the new state is visible, and the person is told what to do next.
6. **Failure:** every error (validation, permission, payment, network, expired session, not found, server error) shows a clear message and a way to recover. Typed data is not lost.
7. **Screen states:** loading, empty, error, disabled while submitting (double-click safe), expired, forbidden, not found.
8. **Confirmation** before anything destructive. **Cancel/back** paths work.
9. **Data visibility:** everyone who should see the result sees it (for example an application is seen by the seeker, the recruiter and the admin). Nobody else can.
10. **Side effects happen once:** emails, in-app notifications, audit log entries, counters, plan quotas. No duplicates, none missing.
11. **Business rules** (section 5) are correct in code, in the screen text and in the emails.
12. **Responsive:** works at 360, 390, 768, 1024, 1366 and 1920 px; modals close with the X icon and ESC; touch targets 44 px or more; no sideways scroll.
13. **Accessible:** labels, focus, keyboard use, contrast.
14. **Proven:** a Playwright test covers the happy path, at least 3 failure paths, the permission check and one mobile run.

## 3. STEP A - BUILD THE FLOW ATLAS FROM A REAL BROWSER (do this before fixing anything)
Static reading cannot see URLs that JavaScript builds. So:
1. Write a Playwright recorder (`tests/e2e/atlas/`, dev only). For each role (anonymous, seeker, recruiter approved, recruiter pending, admin) log in with fake data and **click every control by hand-written interactions or an automatic crawler**, recording every HTTP request (method + path) caused by a click.
2. Compare with the route table. Produce `/qa-report/flow-atlas.md` and `.json`:
   - (i) routes never triggered by any UI control = **backend without UI**
   - (ii) controls that trigger nothing, a 404, 405 or 500 = **UI without backend**
   - (iii) screens that no menu or link reaches = **orphan screens**
   - (iv) for every flow the ordered steps: screen, control, route, controller method, database write, notification, next screen
3. Each item in (i), (ii), (iii) must be resolved: **build the missing UI**, **build or fix the missing backend**, or **remove the dead part completely** (route, view, setting, JS, menu item, translation). "Leave it" is not allowed. Webhooks, cron, API v1 and legacy aliases are listed with a reason.

**Starting hints from a static scan of this exact code (verify each one yourself):**
- UI references with no route: only `/admin-login` in `install/wizard.php` (check the configurable admin login path).
- GET pages with no visible UI reference: `/admin/reports/download`, `/admin/customization/settings-export`, `/admin/maintenance/backups/active-jobs`, `/admin/api/districts|talukas|villages`, `/admin/billing`, `/admin/blog`, `/admin/data-transfer`, `/recruiter/applicants/details/{id}`, `/recruiter/applicants/export`, `/seeker/resumes/list`, `/seeker/resumes/get/{id}`, `/seeker/resumes/fetch-profile`, `/seeker/resumes/parse-status/{id}`, `/interview/feedback/{id}/data`, legacy `/jobseeker/*` aliases (6 routes).
- POST/PUT/DELETE with no visible UI reference (many may be built in JS; the browser recorder must settle them): `/admin/locations/{states|districts|talukas|villages}/{add|edit|delete}` (12 routes), `/admin/customization/settings-preview` and `settings-import`, `/admin/maintenance/system-update` and `rollback`, `/admin/seo/indexing/clear`, `/admin/jobs/close/{id}`, `/admin/companies/verify/{id}`, `/admin/fraud-reports/enforce/{id}`, `/admin/coupons/edit/{id}`, `/admin/cms/blogs/toggle/{id}`, `/admin/data-exchange/execute`, `/messages/archive/{id}` and `/messages/delete/{id}`, `/companies/review/{id}`, `/tools/resume-checker/analyze`, `/tools/linkedin-optimizer/analyze`, `/tools/mock-interview/start`, interview feedback POSTs, `/recruiter/applicants/save-notes`, `/recruiter/applicants/batch-action`, `/recruiter/interview/reschedule/{id}`, `/recruiter/checkout/cancel`, seeker and recruiter settings (2FA enable and disable, password, send-otp), `/seeker/applications/screenshot`, `/seeker/ai-tools/*`, `/seeker/resumes/save|delete|upload-parse`, `/seeker/visibility/toggle`, `/seeker/block-company/{id}`.
- **Features switched off but still visible (UI without backend).** The wallet and referral system was switched off by hardcoding `$walletCredits = 0.0` (RecruiterBillingTrait ~792, RecruiterAdsTrait ~433, JobSeekerController ~223 and ~311) and by deleting ReferralService, Admin referrals, and the referral views. But: the shared checkout panel (`shared/checkout_gateway_panel.php`) still sends `apply_wallet`; the code path `payment_method === 'wallet'` still exists; the admin settings registry (`SettingsRegistry.php` lines ~175, 400-450) and the customization tab "CALENDAR INVITES, TEAMS, REFERRALS & PWA WEB PUSH" still offer "Enable Referral & Wallet Credits", referrer and referee rewards and a wallet discount percentage; `MenuNavigationHelpers.php` ~518 still maps `/admin/referrals`; the `credit_wallets` and `referrals` tables remain. **Decision rule: ask me in OWNER-QUESTIONS.md whether the referral/wallet program is wanted. Default until I answer: REMOVE every trace (UI, settings, JS, menu mapping, dead code paths), keep the tables, and write the removal in AFTER-LAUNCH.md for a later migration.**
- Refund flow is one-sided: admin has `reject-refund` and a `refund_status` column on subscriptions, but no recruiter or seeker route to request a refund. Build the request screen (reason, status tracking, notification) or remove the admin half.
- Invoices: `recruiter/ads/invoice/{id}` and `seeker/boost-profile/invoice/{id}` exist; check that a recruiter plan (subscription) invoice can be downloaded from the billing page.
- Duplicate HTML ids reported earlier: `checkout_gateway_panel` (payButton), `mobile_bottom_nav`, `admin/profile`, `pages/faqs`, `jobseeker/dashboard`. Verify and fix.
- **The owner reported two UI bugs "while checking this flow" but the text was not available when this file was written. Add them here, then fix them first:** `[OWNER: we see the verification flow just like se all flow]`

## 4. THE 18 FLOWS (work in this order; route counts are approximate)
For each flow write `/qa-report/flows/Fxx.md` (steps table: step | screen | control | route | backend result | states present | status) and `tests/e2e/flows/Fxx.spec.ts`.

**F01 Visitor: browse, search, job details, companies, blogs, tools, community (80 routes).** Search and filters keep their state; pagination out of range; empty-search state; job page for closed, expired, paused or deleted jobs (clear message plus similar jobs, correct HTTP status); the two job URL forms `/job/{slug}` and `/jobs/id/{id}` give one canonical page; "Apply" when logged out goes to login and returns to the job; public tools work with limits and captcha; community post, reply and moderation states.
**F02 Register, verify, login, logout, reset, 2FA, all roles (37).** Seeker and recruiter (2 steps) registration; OTP login; verify account and resend limits; forgot and reset (link used twice or expired); 2FA setup, recovery codes, disable; role-based redirect after login; return-URL after login; screens for pending recruiter, suspended, banned and deleted users; admin login path and captcha.
**F03 Seeker profile, resumes, AI tools (60).** Profile sections and completeness; resume upload and parse with status polling (`parse-status`); resume builder list, get, save, delete, fetch-profile; AI tools (cover letter, interview prep, tailor, import-url) with failure and limit states; visibility toggle effect on recruiter search.
**F04 Seeker apply, track, saved jobs, alerts (19).** Apply with screening questions, resume choice and cover letter; apply twice blocked; closed job during apply; external apply and screenshot upload; withdraw; timeline with status history; saved jobs; alert create, edit, delete and its emails; block company; fraud report.
**F05 Seeker assessments, interviews, messages, notifications, boost, settings (25).** Assessment take, submit, result and cooldown; interview join by token, calendar file, feedback; messages archive and delete; notification center and preferences; boost purchase (hold, checkout, confirm, invoice); settings (password with OTP, 2FA, delete account with confirmation). **Checkpoint.**
**F06 Recruiter jobs (9+).** Post (draft, pending_review, active), edit, pause, close, delete, repost; plan quota; rejection reason shown to the recruiter with a resubmit path; pending or unverified recruiter limits are explained on screen; job expiry (cron).
**F07 Recruiter applicants, kanban, candidate, interviews, talent search (18).** Filters; details drawer; notes; batch actions; allowed status changes and blocked invalid ones; kanban drag and drop persists; resume access and plan limits; export; schedule, reschedule and cancel interview; the seeker is notified at every status change; talent search gating.
**F08 Recruiter plans, checkout, billing, invoices, refunds (15).** Plan list; free and trial; subscribe; coupon apply and remove; gateway choice; success, failure, cancel and "payment processing" screens; billing history; invoices; auto-renew; cancel; upgrade and downgrade (days carry over); refund request (see hints); a pending payment must never leave the user without an explanation.
**F09 Recruiter ads and promotion (12).** Packages and slot calendar; 15-minute hold; checkout; admin review; live; analytics; invoice; cancel and refund; two recruiters on the same slot; paid after hold expired.
**F10 Recruiter company, team, settings, analytics, reports (28).** Company profile; KYC documents (upload, admin verify or reject with reason, re-upload, status shown); team invite and acceptance by token; team roles; settings (2FA, password, notifications); reports and exports. **Checkpoint.**
**F11 Admin users, companies, KYC, fraud (25).** List, search, filters; create, edit, governance (suspend, ban), verify, reset password, disable 2FA, delete (soft) and restore; recruiter approve and reject with emails; document verify and reject; fraud report status and enforcement effects.
**F12 Admin jobs, categories, locations, scrapers (52).** Approve, reject (reason), feature, close, toggle, edit, delete; admin posts a job; categories CRUD; locations CRUD at 4 levels and pincode import; scrapers CRUD, run, bulk import; dashboard counters link to the correct filtered lists.
**F13 Admin payments, plans, coupons, subscriptions, refunds, ads (47).** Plans CRUD and toggle; coupons CRUD (edit), toggle, limits and expiry; subscriptions (cancel, auto-renew, refund approve and reject); payments-needing-attention (reconcile, refund, resolve); ads packages, placements, bookings; revenue reports equal the payments table.
**F14 Admin CMS (48).** Blogs and categories and comments; FAQs and categories; pages; menus (header and footer dynamic); media library; communities and reviews moderation; contact messages (status and reply); chatbot feedback; every change appears on the public site (cache clears).
**F15 Admin SEO suite (60).** Page metadata, redirects (applied at runtime), robots, sitemap, schema, llms.txt, audit run, keywords, indexing queue (and clear), integrations, analytics; every setting really changes the output. **Checkpoint.**
**F16 Admin settings, customization, email ops, LLM, security, logs (44).** **Every setting must change behaviour: toggle it, prove it, reset it. A setting that does nothing is removed.** Email queue, templates, campaigns, automations; LLM providers and test connection; security center; activity log; health panel.
**F17 Admin data exchange, backup, restore, migrations, maintenance, updates (48).** Import and export of every entity with preview, errors, revert, schedules; settings export and import (3 routes); backups (create, chunked jobs, inspect, download, restore, delete); migrations (dry run, run, rollback); maintenance mode; system update and rollback (check the signing flow; `.keys/update_private.key` must never be in any package).
**F18 Installer, cron, webhooks, REST API (79).** The /install wizard end to end (and its link to the admin login); `/cron/run` token; every cron script; payment webhooks; REST v1 endpoints with token auth. Listed in the atlas with reasons, tested by API tests, not by clicks.

## 5. BUSINESS RULES TO FIND, WRITE DOWN AND VERIFY (`/qa-report/business-rules.md`)
For each rule: where it is implemented (file + line), what it does in plain English, whether the screen text and emails say the same, and a test. If a rule is missing or unclear, write the question in OWNER-QUESTIONS.md.
1. Which jobs are public (status active, not expired, company allowed) and what the recruiter sees at each status. 2. Job expiry and what happens to open applications. 3. Plan limits (job posts, resume views, features) and when they reset. 4. Free plan and trial rules; one trial per user. 5. Buying a plan while one is active: days carry over (implemented in `PaymentService::activateSubscriptionPeriodInTx`); is carry-over right when the new plan is cheaper? Does the quota reset? 6. Coupons: minimum amount, usage limit, per-user limit, expiry, stacking. 7. Tax and rounding (rupees, paise). 8. Refund window, who approves, what happens to the subscription and quota after a refund. 9. Auto-renew failure: retries, grace period, what the user sees. 10. Application statuses: who may set which status, allowed transitions, what each triggers (email, notification), and re-apply after reject or withdraw. 11. Messaging: who may message whom. 12. Profile visibility and blocked companies. 13. Boost: duration and its exact effect on ranking. 14. Ads: hold time, billing basis, approval, refund on rejection. 15. KYC states and what each state unlocks. 16. Effects of suspend, ban and delete on jobs, applications, payments and sessions. 17. Deleted-account data (soft delete, retention). 18. Notification and email matrix: event | who | channel | template | sent once.

## 6. FIX POLICY
- Missing UI for a working backend: build it, in the existing design, with all states.
- UI for a missing or disabled backend: implement the backend, or remove the UI AND the settings AND the dead code. Do not leave switches that do nothing.
- Logic and business errors: fix with a regression test that fails before and passes after.
- Keep fixes minimal. Do not refactor unrelated code. Do not change database data. New columns or tables only through a migration with `down()`.
- Every UI change is checked at 6 screen widths with screenshots (before and after in `test-results/flows/`).

## 7. FINISHING
1. Run every flow test 3 times; table per pass: new bugs, fixed, came back. Finish only when 3 passes in a row have no new failures in any flow.
2. `/qa-report/FLOW-REPORT.md`: table with one row per flow (steps, steps with UI, steps with working backend, states covered, tests, status), the atlas numbers (routes hit by UI / total, with reasons for the rest), all removed dead features, all OPEN owner questions, and a list of NOT TESTED items with reasons.
3. Do not use the words "100%" or "perfect". If any flow is not PASS, say so and list exactly what is missing.
