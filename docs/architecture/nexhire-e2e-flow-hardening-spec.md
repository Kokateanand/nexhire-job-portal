# NexHire — End-to-End Flow Hardening & Verification Spec
### A prompt library to audit / rebuild every flow until it is glitch-free

---

## 0. How to use this document

Each section below (A1, A2, B1, C1, …) is self-contained. It can be pasted on its own
into a dev ticket or into Claude Code as a standalone prompt: "implement / audit this
flow until every scenario listed passes." Each section has the same shape:

- **Goal** — what "done" means for this flow
- **Correct Path** — the happy path, step by step
- **Hard Validation Rules** — server-side rules that must never be skippable from the client
- **State Machine** — the status values and legal transitions
- **Scenario Checklist** — every plausible thing a real user (honest, confused, or malicious)
  will do — the spec is not "done" until each bullet has a defined, tested behavior
- **Definition of Done**

A rule that applies everywhere: **nothing important is ever auto-approved.** Every
entity that matters (account, mobile, email, company KYC, job listing, payment,
refund) has an explicit `pending` / `unverified` state and only advances through its
own dedicated verification step, never implicitly on creation.

---

## 0.1 Architecture gaps this spec closes

Auditing the current flow doc against your own stated requirement:

1. **Flow 1.1 / 1.2 insert `status = 'active'` at row creation.** That is exactly the
   bug you flagged — a freshly submitted email/password becomes a fully active,
   loggable-in, job-applying account with zero proof the email or phone is real. Fix:
   insert as `status = 'unverified'`, flip to `active` only after the verification
   sub-flow (A4) completes.
2. **Flow 3.1 (job creation) never states the job's initial status**, and Module 7.4
   documents `approve/{id}` / `reject/{id}` admin endpoints with nothing upstream
   feeding them. Fix: every new job is inserted `status = 'pending_review'`; it is
   invisible in public search until an admin (or an auto-approve rule for
   KYC-verified companies, if you choose to add one — see C2) flips it to `active`.
3. **There is no seeker-facing "report this job / this recruiter" endpoint.** Module
   7.7 only has the admin-side `GET /admin/fraud-reports` and
   `POST /admin/fraud-reports/status/{id}` — i.e., a queue with nothing documented
   that writes into it. This is precisely your "company asks for money" scenario.
   Fix: G1 below specifies the missing creation flow.
4. **Company records are inserted with `is_verified = 0`** (Flow 1.2) but no flow
   ties that flag to what a recruiter is *allowed to do* before verification (post
   jobs? message candidates? appear in talent search?). Fix: specified in A2/C1.
5. **No distinct path exists for a staffing/consultancy account**, which legally and
   operationally differs from a direct employer (posts on behalf of multiple named
   clients, needs per-job client attribution, has different fraud risk). Fix: A3.

---

# PART A — Identity, Registration & Verification

## A1 — Job Seeker Registration + Verification Gate

**Goal:** a seeker account is unusable for anything that touches another human
(applying, messaging, appearing in talent search) until email *and* mobile are
proven, not merely collected.

**Correct Path**
1. `GET /register` renders the form.
2. Candidate submits name, email, mobile, password, confirm-password.
3. Server validates (see rules below).
4. Single transaction: insert `users` row with `status = 'unverified'`,
   `email_verified_at = NULL`, `mobile_verified_at = NULL`; insert stub
   `jobseeker_profiles` row. Both inserts succeed or neither does.
5. Generate two independent, hashed, expiring OTPs — one `purpose='verify_email'`,
   one `purpose='verify_mobile'` — 10–15 min TTL.
6. A session is created (so the user isn't asked to log in again mid-flow) but is
   flagged *limited*: every authenticated route except `/verify-account` and
   `/logout` checks `status === 'active'` server-side and 403s otherwise.
7. Redirect to `/verify-account`, **never** straight to the dashboard.
8. Seeker enters email OTP → `email_verified_at` set. Enters mobile OTP →
   `mobile_verified_at` set. Order-independent — either can come first.
9. The moment **both** are set, flip `status = 'active'` and redirect to
   `/seeker/preferences`.
10. Cron sweeps `unverified` rows older than N days: sends a reminder first, then
    anonymizes/deletes after a further grace period — never a silent hard delete on
    day 1.

**Hard Validation Rules**
- Email: format + case-insensitive uniqueness, trimmed.
- Mobile: `/^[6-9]\d{9}\ /`, normalized (strip `+91`/leading `0`) before uniqueness
  check and storage.
- Password: ≥8 chars, upper/lower/digit/special, not equal to email/name/mobile,
  rejected against a common-password list.
- CSRF token valid; registration throttled `15/hour/IP` **and** `3 accounts/mobile/day`
  as an independent signal (IP-based limits alone punish shared-NAT users like
  campus wifi unfairly).

**State Machine:** `unverified → active` (only via A4), or `unverified → purged`
(via retention cron).

**Scenario Checklist**
- Double-click on submit → idempotent; unique constraint + client debounce + a
  server-side dedupe-by-request-hash prevents two rows.
- Verifies email, abandons before mobile OTP, returns three days later → resumes
  exactly at the mobile-OTP screen on the *same* account; does not restart
  registration or spawn a duplicate.
- Wrong mobile OTP 5x → OTP burned, forced resend, 60s cooldown between resends,
  max 5 resends/hour.
- OTP expired → explicit "expired" message (not a generic "invalid code") with a
  one-tap resend that invalidates the stale code.
- Registers with an email that already exists but is still `unverified` (abandoned
  signup) → offer to resume verification on that account rather than silently
  failing or creating a second row.
- Registers with an email that is already `active` → "already registered — log in
  or reset password," rate-limited so this can't be used to bulk-scrape which
  emails exist on the platform.
- Same mobile number used across two different email signups → decide the business
  rule once (allow with a warning, or block) and enforce it identically on both the
  API and any bulk-import path — never "blocked on the form, allowed via API."
- SMS delayed by carrier, user requests resend → the new OTP invalidates the old
  one so two arriving out of order never both "work."
- Welcome-email queue insert succeeds but SMTP later fails → the verification path
  does not depend on that email; a standalone "resend verification code" control
  works even if the queue is stuck, and the queue itself retries with backoff and
  pages ops after N consecutive failures.
- Disposable-mail domains (mailinator-style) → optional deny-list; otherwise this
  is a standing on-ramp for the exact fraud pattern in Part G.
- Two verification attempts race (email OTP clicked on a laptop while mobile OTP is
  entered on a phone, same second) → both column updates must not clobber each
  other; use targeted `UPDATE … SET email_verified_at = …` not a blanket row
  overwrite.
- User tries to log in before finishing verification → password check succeeds,
  but landing page is `/verify-account`; every protected action is blocked at the
  server, not just hidden in the UI (a direct POST to `/seeker/apply/123` from an
  unverified session must 403, not 200).
- Unicode/regional-script names → stored and rendered safely (no XSS via
  bidi/script tricks), never silently stripped without telling the user why.

**Definition of Done:** an `unverified` account cannot apply, message, or appear in
talent search under any client, direct API call, or race condition; every negative
branch above has its own tested, user-visible message.

---

## A2 — Recruiter (Employer) Registration, Company Onboarding & KYC

**Goal:** a recruiter can create a login quickly (low-friction step 1) but cannot
post a *live* job or contact a candidate until (a) their own email/mobile is
verified the same way as A1, and (b) the company they represent has passed KYC.
These are two independent gates — don't conflate "I can log in" with "my jobs go
live."

**Correct Path**
1. Step 1: personal info + password → temp-stored, not yet a `users` row (or
   inserted as `unverified`, your call — but pick one and be consistent).
2. Step 2: company name, website, industry, size, full location hierarchy,
   GSTIN/PAN.
3. Company lookup by GSTIN/PAN/name+domain:
   - Match found → link recruiter to existing `company_id` **without** letting them
     silently overwrite the corporate address, logo, or verification status other
     recruiters at that company rely on.
   - No match → insert new `companies` row with `is_verified = 0`.
4. Insert `users` (`role='recruiter'`, `status='unverified'`), `recruiter_profiles`,
   assign the free tier.
5. Trigger A4 (email + mobile OTP) exactly as A1.
6. Trigger KYC upload prompt (GST/incorporation certificate) → stored in the
   private KYC bucket, `companies.is_verified` stays `0`, a row enters the admin
   KYC moderation queue (Module 7.3).
7. Recruiter can log in and see `/recruiter/dashboard` once *their own* email+mobile
   are verified — but the dashboard clearly gates job-posting and messaging behind
   "company verification pending" until an admin approves the KYC doc.

**Hard Validation Rules**
- Same password/email/mobile rules as A1, plus: business-domain heuristic can
  reject known disposable/personal webmail domains if configured, but this must be
  a soft warning, not a hard block, since many legitimate small employers use
  Gmail.
- GSTIN/PAN format-validated (checksum, not just regex length) before KYC queue
  entry — catches typos before a human reviewer wastes time on them.
- Session storage of step-1 data must be server-side/encrypted, never a client
  cookie holding a hashed password.

**State Machine (two independent tracks):**
- Recruiter account: `unverified → active` (own email/mobile, via A4).
- Company: `unverified (is_verified=0) → pending_review (doc uploaded) → verified`
  or `→ rejected → resubmit`.
- **A job can only go `active` (C2) if both tracks are green.**

**Scenario Checklist**
- Recruiter finishes step 1, closes tab before step 2 → returning later resumes at
  step 2 on the same temp record, never re-asked for password, never silently
  dropped.
- Two recruiters from the same real company independently register with slightly
  different company-name spellings ("Acme Pvt Ltd" vs "ACME Private Limited") →
  fuzzy match on GSTIN/PAN (not just name string) should catch this and route to
  linking rather than creating a duplicate company shell that fragments reviews/
  job listings.
- A recruiter registers, verifies their own email+mobile, but never uploads KYC →
  they can log in and browse the dashboard, but "Post a Job" is disabled with a
  clear "complete company verification" call-to-action, not a confusing silent
  failure on submit.
- KYC doc uploaded, admin rejects it (wrong doc, blurry, mismatched name) → company
  stays `is_verified=0`, `rejected` reason is shown to the recruiter, a resubmit
  path exists, and jobs already drafted are **not** deleted, just held.
- Recruiter uploads a KYC document that is actually a stolen/reused certificate
  from another company (fraud vector) → out of scope for auto-detection, but the
  admin review UI must show if the same document hash/GSTIN was already used on a
  different account, flagging duplicates for human review (see G3).
- Company already exists and is `verified`; a new recruiter registers claiming to
  work there → do not auto-grant full posting rights on the strength of a claim
  alone; either require an invite from an existing verified recruiter at that
  company, or require independent KYC proof of employment (e.g., company email
  domain match) before granting posting rights — decide and document which.
- Recruiter's personal email/mobile OTP fails 5x while their KYC doc is separately
  under review → the two failure states must be reported distinctly in the UI, not
  merged into one generic "pending" screen that gives no actionable next step.
- Recruiter tries to skip straight to `/recruiter/jobs/create` via direct URL/API
  before either gate clears → 403 server-side, matching the UI state exactly.

**Definition of Done:** a recruiter with unverified email/mobile cannot log a
session that reaches the dashboard; a recruiter at an unverified company can log in
but cannot post a live job, message a candidate, or appear in talent search
results, enforced server-side on every relevant route.

---

## A3 — Consultancy / Staffing Agency Registration (multi-client variant)

**Goal:** cover the case your source doc doesn't: an agency that posts jobs *on
behalf of* multiple named client companies, not for itself.

**Correct Path**
1. Same personal-info step as A2.
2. "Account type" choice at step 2: **Direct Employer** vs **Consultancy/Staffing
   Agency** — this is a first-class field, not inferred later.
3. Consultancy step 2 additionally captures: agency's own GSTIN/PAN (for the
   agency's *own* KYC, same as A2) **and**, per job later posted, a required
   "Hiring for" client field — either an existing verified company on the platform
   (linked) or a client name entered as free text pending the client's own
   confirmation.
4. Agency KYC verifies the *agency itself*; it does **not** automatically verify
   any client company it claims to hire for.

**Hard Validation Rules**
- A consultancy-posted job must always display "Posted by Agency X, hiring for
  Client Y" — never presented identically to a direct-employer post, since
  candidates make different trust decisions based on this.
- If "Client Y" is not itself a verified company on the platform, the job listing
  carries a visible "client identity unconfirmed" flag until the client either
  claims and verifies their own profile or an admin manually confirms the
  engagement (e.g., via an uploaded mandate letter).

**Scenario Checklist**
- Agency claims to be hiring for a well-known brand without any proof → this is
  the single highest-fraud-risk pattern in the whole system (fake "Google is
  hiring" postings run through unverified agencies) — the unconfirmed-client flag
  above must be impossible to dismiss from the agency side; only an admin or the
  named client can clear it.
- Same agency posts near-identical jobs for 15 different "clients" in one day →
  rate/pattern anomaly, should surface in the admin fraud queue (G3), not silently
  sail through because each individual job passed field-level validation.
- Candidate applies to an agency-posted job, then later the named client disputes
  ever engaging that agency → the application record must retain the original
  "hiring for" snapshot as it was at apply time, even if the agency later edits the
  client name, so any dispute/investigation has an immutable trail.
- Agency's own KYC lapses/gets revoked after already having live jobs posted →
  all of that agency's active listings auto-transition to `paused` (not deleted —
  candidates who already applied still need their application history), with
  candidates who applied notified that the posting agency's status changed.

**Definition of Done:** every consultancy-posted job is unambiguously labeled,
carries a client-confirmation state independent of the agency's own KYC state, and
an agency losing verification cannot leave orphaned "active-looking" jobs live.

---

## A4 — Shared Verification Engine (used by A1/A2/A3)

**Goal:** one hardened OTP/verification subsystem, not three copy-pasted ones.

**Scenario Checklist (in addition to what's listed under A1)**
- OTP delivery provider (SMS gateway/SES) itself goes down → verification screen
  detects repeated send failures and offers a fallback channel (e.g., voice OTP,
  or email-only verification with mobile deferred but flagged) rather than
  trapping the user with an OTP that will never arrive.
- User changes their mind about the mobile number mid-verification (typo) →
  explicit "edit mobile number" control that re-triggers a fresh mobile OTP and
  invalidates the old one, rather than forcing account deletion and restart.
- Verification codes must never be guessable in sequence, must never appear in
  server logs in plaintext, and must be stored hashed exactly like passwords.
- Time-zone/clock skew between app server and SMS gateway must not cause a
  freshly-sent OTP to appear "already expired" to the user.

---

# PART B — Authentication & Session

## B1 — Login (all roles)

**Goal:** every account-status branch produces a distinct, correct destination —
never a generic dashboard redirect that papers over a bad state.

**Correct Path:** exactly Flow 1.3 as documented (lookup, password verify, status
check, 2FA branch, session regenerate, remember-me), **plus** the new
`status='unverified'` branch from A1/A2 routing to `/verify-account` instead of
falling through to "active" handling.

**Scenario Checklist**
- `status='unverified'` (new) → `/verify-account`, not an error, not the dashboard.
- `status='pending_verification'` recruiter (company KYC pending) → dashboard with
  gated features, not blocked entirely (they should be able to explore, just not
  post/message yet — matches A2).
- `status='suspended'`/`'banned'` (from Part G enforcement) → explicit, honest
  message ("your account has been suspended for policy violations — appeal at …"),
  not a generic "invalid credentials," since that would be actively unhelpful to a
  banned user and confusing to a legitimate one.
- Correct password, wrong 2FA code 5x → locked out of the 2FA step specifically
  (not the whole login), with its own cool-down, distinct from the general
  login-attempt lockout.
- "Remember me" token exists but the account's `session_version` was bumped since
  (password reset, admin-forced logout, 2FA toggle) → the remember-me cookie must
  be rejected and force a fresh login, never silently authenticate against a stale
  session version.
- User logs in from a new device/location on an account with 2FA off → consider
  (business decision) a "new device" notification email as a low-cost anti-
  takeover signal, separate from full 2FA.
- Five failed logins from one IP across *different* accounts in a short window →
  IP-level lockout independent of the per-account lockout, to blunt credential-
  stuffing sweeps.
- Login attempted with email vs mobile interchangeably, exact same account → both
  paths hit identical lockout counters (an attacker shouldn't get 2x the attempts
  by alternating identifiers).
- CAPTCHA dwell-time check (`≥2.0s`) rejects legitimate power-users on fast
  connections who autofill instantly via password manager → the 2-second floor
  must be tuned against real autofill timing data, not just bot-script timing, or
  you'll lock out your best users.

**Definition of Done:** every one of `active / unverified / pending_verification /
suspended / banned` produces its own tested destination and message; lockout
counters are shared correctly across email/mobile login aliases.

---

## B2 — Two-Factor Authentication

**Scenario Checklist**
- Code entered exactly at the 30-second window boundary → the ±1 slice tolerance
  must be applied consistently in both directions, and the anti-replay guard
  (`last_2fa_slice`) must not accidentally reject the *next* legitimate code if a
  user needs to log in twice in quick succession from two devices.
- User's phone clock is out of sync (common on some Android builds) → codes appear
  "always wrong"; consider a generous window or a documented recovery path (backup
  codes) rather than a dead end.
- User loses their authenticator device entirely → a backup-code or
  identity-verified support recovery path must exist; otherwise 2FA becomes a
  permanent account-lock mechanism, which is its own support/trust disaster.
- Enabling 2FA mid-session vs. from a fresh login → both must correctly set
  `two_factor_enabled` and not leave a stale "not required" flag cached in the
  current session.

---

## B3 — Forgot Password / OTP Recovery

**Scenario Checklist**
- Exactly Flow 1.5, plus: after `session_version` is bumped on reset, every other
  logged-in device/tab for that user must be forced out on its *next* request, not
  just at its next full login — verify the session middleware actually checks
  `session_version` per-request, not only at login time.
- Attacker requests reset OTP for a victim's email repeatedly → rate-limited per
  email/IP; OTP requests must not be usable to enumerate which emails exist
  (same generic "if this email exists, a code was sent" response either way).
- User resets password but forgets they had "remember me" tokens on 3 other
  devices → all remember_tokens for that user must be invalidated alongside the
  session_version bump, not just the current session.
- Reset link/OTP used, but the *new* password fails validation on submission → the
  OTP must remain valid for the retry (within its TTL), not get burned on a
  client-side validation failure that never reached the server meaningfully.

---

## B4 — Logout & B5 — CAPTCHA

**Scenario Checklist**
- Logout from one tab while another tab has an in-flight request → the in-flight
  request should fail cleanly with a re-auth prompt, not silently succeed against a
  half-destroyed session.
- "Logout of all devices" (should exist given remember_tokens table) → bumps
  `session_version` and clears all remember_tokens rows for the user, not just the
  current one.
- CAPTCHA HMAC challenge token reused across multiple submit attempts → must be
  single-use and short-lived; replaying an old solved challenge must fail.

---

# PART C — Job Lifecycle

## C1 — Job Creation (Recruiter/Consultancy)

**Correct Path:** Flow 3.1, **with the corrected initial status**: every new job is
inserted `status = 'pending_review'`, invisible to `GET /jobs` search, and only
becomes `active` via C2.

**Hard Validation Rules**
- `remaining_jobs > 0` (or unlimited) checked *and* re-checked inside the same
  transaction as the insert (see race condition below).
- HTML sanitized on the job description (stored XSS is a classic vector here).
- Salary range, if provided, min ≤ max; location fields validated against the
  actual location hierarchy (no free-text state names that don't match `states`).
- Screening questions capped in count and length to prevent abuse as a spam vector.

**Scenario Checklist**
- Recruiter has exactly 1 job remaining on their quota and opens two browser tabs,
  submitting "Create Job" in both within the same second → the quota check and the
  decrement must happen inside one atomic transaction (`SELECT … FOR UPDATE` or an
  atomic conditional `UPDATE`), or both requests can pass the check and the
  recruiter ends up 1 job over quota.
- Recruiter's company KYC is `verified` at the moment they start filling the form
  but gets suspended (Part G) before they hit submit → the submit-time check must
  re-verify company status, not trust a value loaded at page-render time.
- Draft/incomplete job left open for days → auto-saved as `draft` distinctly from
  `pending_review`, and drafts never count against posting quota until actually
  submitted.
- Duplicate job accidentally posted twice (recruiter double-clicks "Post") →
  server-side idempotency key or a same-recruiter/same-title/same-minute dedupe
  warning ("you already have a very similar job posted — continue anyway?").
- Job description pasted from Word/rich text editor with embedded tracking
  pixels/scripts → sanitizer strips executable content, not just visible `<script>`
  tags.
- Recruiter tries to post a job for a location combination that doesn't exist in
  the location hierarchy (stale cached dropdown) → server-side validation against
  the live hierarchy, not just client dropdown trust.

**Definition of Done:** a job can never reach public search without passing C2; a
recruiter can never post more jobs than their quota under concurrent submission.

---

## C2 — Admin Moderation & Approval Queue

**Correct Path**
1. New job lands in `pending_review`, visible only in `/admin/jobs`.
2. Admin reviews: title/description quality, salary sanity, screening-question
   content, flags for anything resembling a fee-for-job-offer pattern (Part G).
3. Approve → `status='active'`, now returned by public search; reject → `status=
   'rejected'` with a reason visible to the recruiter and a resubmit path.
4. (Optional business rule) companies with long clean track records can be
   fast-tracked to auto-approve — but this must be an explicit, auditable rule
   ("auto-approved: company verified 90+ days, zero prior fraud reports"), never a
   silent default.

**Scenario Checklist**
- Recruiter edits an already-`active` job (Flow 3.2) → decide explicitly: does an
  edit re-enter `pending_review` (safer, catches bait-and-switch edits after
  approval) or stay live (faster, but lets a clean job get edited into a scam post
  post-approval)? Whichever you choose, it must be consistent and documented —
  right now the source doc doesn't say, which is a real gap given the fraud
  scenario you're worried about.
- Admin queue backlog grows (many pending jobs, one admin) → jobs must not silently
  auto-approve after some timeout as a "convenience," since that reintroduces the
  exact auto-verification problem you're trying to eliminate.
- Rejected job's recruiter resubmits an *identical* copy under a new draft to dodge
  the rejection reason → the admin queue should surface "previously rejected,
  reason: X" alongside the resubmission, not present it as fresh.
- A job is approved, later a fraud report comes in against it (Part G) → the
  enforcement action (G2) must be able to flip an `active` job straight to
  `suspended`/`removed`, independent of and bypassing the normal edit-review cycle.
- Bulk-imported/scraped jobs (Flow 10.3, Flow 7.4 bulk-import) → must enter the
  **same** `pending_review` gate as manually created jobs; a scraper feed is not a
  trust shortcut, arguably it deserves *more* scrutiny since it's un-vetted
  third-party content.

**Definition of Done:** no path exists — manual post, edit, bulk import, or
scraper — that lands a job in `active` status without passing through this gate or
an explicitly documented, auditable fast-track rule.

---

## C3 — Job Lifecycle: Edit / Pause / Close / Expire / Repost

**Scenario Checklist**
- Expiry cron (Flow 10.2) flips `active → expired` at midnight while a candidate
  has the apply page open → submitting the application at 12:00:03am must be
  rejected with a clear "this job has closed" message, not a 500 error or a
  silently-accepted-but-orphaned application.
- Recruiter re-opens an expired job → does this create a new job row (fresh
  `pending_review`, fresh applicant pool) or revive the old one with its existing
  applicants? Pick one; reviving with stale applicants who applied weeks ago
  without re-notifying them is usually the wrong default.
- Recruiter deletes a job that already has active applicants/scheduled interviews
  → soft-delete only; applicants and interview records must survive and remain
  visible in the candidate's application history even though the listing is gone.
- Company gets suspended (Part G) mid-lifecycle for one of its jobs → **all** of
  that company's active jobs pause simultaneously, not just the one under
  investigation.

---

## C4 — Public Job Search & Discovery

**Scenario Checklist**
- A job that is `pending_review`, `paused`, `expired`, or belongs to a suspended
  company must be unreachable via *every* path — search results, direct
  `/jobs/{id}` URL, sitemap.xml, cached search-engine snapshots — not just filtered
  out of the main listing UI while still directly loadable by ID.
- Pagination/sort abuse (`ORDER BY` injection attempts, absurd `LIMIT` values) is
  already flagged in the source doc as sanitized — verify it's parameterized, not
  string-concatenated, for every sortable column, not just the default one.

---

# PART D — Job Application Lifecycle

## D1 — Standard Apply

**Correct Path:** Flow 2.2, plus: verify at submit time that (a) the seeker account
is `active` (A1 gate), (b) the job is currently `active` (C1–C3), (c) the recruiter/
company is not currently suspended (Part G) — all three re-checked server-side at
the moment of submission, not just when the apply page first loaded.

**Scenario Checklist**
- Seeker applies to the same job twice from two tabs simultaneously → the
  `uk_job_seeker` unique index must reject the second with a friendly "you've
  already applied" rather than a raw DB constraint error surfacing to the user.
- Resume file is actually a renamed `.exe`/`.php` with a `.pdf` extension → magic-
  byte check (already specified) must reject it *before* it touches storage, and
  the rejection message must not leak server internals.
- Resume upload exceeds 5MB on a slow connection, partial upload → must fail
  cleanly with a resumable/retry option, not leave a corrupt partial file
  referenced by the application row.
- Screening question answers include an attempted script injection → sanitized on
  both save and display (recruiter's Kanban view renders these — Part D4).
- Job's `applications_count` increment races with dozens of simultaneous
  applicants (viral posting) → atomic increment, not read-modify-write.
- Seeker has previously blocked this specific company (Flow 2.9) but the job is
  reposted by the same company under a slightly different listing → block should
  be keyed to `company_id`, not per-job, so it survives reposts.

---

## D2 — Quick Apply

**Scenario Checklist**
- Seeker has no resume on file yet and hits Quick Apply → must be blocked with a
  direct link to upload one, not silently submit a resume-less application that
  the recruiter can't act on.
- Auto-generated cover letter template produces something nonsensical for an
  unusual job title/edge-case profile combination → should degrade to a generic,
  still-coherent template rather than visibly broken text reaching the recruiter.
- Rapid repeated Quick Apply across many jobs in a short window (bot-like
  behavior, or a legitimately eager candidate) → rate-limit generously but
  presently, and if abuse-level volume is detected, flag for review rather than
  hard-block a genuine active job-seeker.

---

## D3 — Application Tracking & Withdrawal

**Scenario Checklist**
- Withdrawal attempted on an application already `hired` or `rejected` → blocked
  with a clear reason; withdrawal is only legal from `submitted` through
  `interview_scheduled` (decide and enforce the exact legal-transition set).
- Ownership check bypass attempt (seeker A tries to withdraw seeker B's
  application by guessing/incrementing the ID) → 403, logged as a potential IDOR
  probe if repeated.
- Withdrawal decrements `jobs.applications_count` — must be atomic and must not
  go negative under any race.
- Recruiter has already scheduled an interview when the seeker withdraws → the
  interview must be auto-cancelled and the recruiter notified, not left as an
  orphaned calendar invite for a withdrawn candidate.

---

## D4 — Recruiter Applicant Pipeline / Kanban

**Scenario Checklist**
- Two recruiters on the same job drag the same card to different columns at
  nearly the same time → last-write-wins must at minimum be visible/refreshed to
  both, not silently diverge into two different UIs showing different truths.
- Moving a card to `hired` (Flow 3.3) auto-creates a `hiring_records` row and
  emails the candidate — this must **not** fire twice if the recruiter
  double-clicks or if two recruiters both move the same card to `hired` in a race.
- Recruiter exports applicants to CSV (Flow 3.5) mid-pipeline-update → export
  should reflect a consistent snapshot, not a half-updated row from a
  concurrently-saving status change.

---

# PART E — Interview Lifecycle

## E1 — Scheduling

**Scenario Checklist**
- Recruiter schedules an interview for a time slot, candidate's calendar timezone
  differs from the recruiter's stored timezone → the `.ics` invite and any in-app
  display must be unambiguous about timezone, not just "3:00 PM" with no offset.
- Interview scheduled for an application that has since been withdrawn (race with
  D3) → scheduling attempt should fail with a clear "candidate withdrew" message,
  not silently create a room token for a dead application.
- Room token collision (32-char hex) → astronomically unlikely but the insert
  should still be uniqueness-checked, not assumed collision-free by entropy alone.
- Recruiter reschedules → old room token invalidated, candidate notified of the
  new time, not left with two conflicting calendar invites.

## E2 — Video Conference Conduct

**Scenario Checklist**
- Candidate's camera/mic permission denied by browser → clear in-UI guidance to
  fix permissions, with a fallback (audio-only, or "switch to phone") rather than
  a dead black screen.
- Heartbeat (30s presence ping) stops due to network drop mid-interview → the
  system should distinguish "candidate left/closed tab" from "brief network
  hiccup, reconnecting" (e.g., a 60–90s grace window) before marking a no-show.
- Guest panelist token (Flow 6.3) is shared/leaked beyond the intended panelist →
  token should be single-session or at least logged with enough detail (IP,
  timestamp) that misuse is auditable; it must never grant access to the
  recruiter's full dashboard, only that one room.
- Recruiter ends meeting while candidate is still mid-sentence/typing feedback →
  candidate-side should get a clear "interview ended by host" state, not an
  unexplained disconnect that reads as a technical failure or a snub.
- Both parties join, but neither is ever connected peer-to-peer due to a NAT/
  firewall edge case → needs a visible fallback (TURN relay) rather than an
  infinite "connecting…" spinner with no escape hatch.
- No-show handling: candidate never joins at all → status should transition to
  something like `interview_missed`, distinct from `cancelled`, since a recruiter's
  next action (reschedule vs reject) differs.

## E3 — Feedback & Scoring

**Scenario Checklist**
- Guest panelist submits notes but has no dashboard login — confirm their notes
  attach correctly to the *application*, visible to the recruiter, without
  exposing the panelist's notes back to the candidate unless explicitly intended.
- Feedback submitted after the pipeline already moved the candidate to `hired` or
  `rejected` (recruiter acted before feedback arrived) → feedback should still
  save and display for the record, not be silently dropped because the "current"
  status moved on.

---

# PART F — Hiring Finalization (End-to-End)

**Correct Path:** application `submitted → under_review → shortlisted →
interview_scheduled → interview_completed → hired`, with `rejected`/`withdrawn`
reachable from most intermediate states, and `hired` being the one true terminal
success state that writes a `hiring_records` row.

**Scenario Checklist**
- Marking `hired` should trigger: candidate email, `hiring_records` insert, job's
  remaining-openings count decremented (if the job specifies a headcount), and —
  business decision — should the job auto-close once headcount is filled, or stay
  open for the remaining slots? Must be explicit, not accidental.
- Two candidates for the same single-opening job are both accidentally marked
  `hired` by two different recruiters on the same team → should be flagged/blocked
  ("this job's headcount is already met — confirm you intend to exceed it") rather
  than silently allowed.
- Candidate marked `hired`, then the offer falls through in real life (candidate
  backs out, or the recruiter made an error) → a `hired → offer_rescinded` or
  reopen path must exist; `hired` should not be a status with literally no way
  back, or recruiters will just abuse other statuses to work around it.
- `hiring_records` becomes a durable record even if the job listing itself is
  later deleted — the candidate's proof of hire and the company's hiring
  analytics (Flow 3.6) must not evaporate when the job row does.

---

# PART G — Fraud, Scam & Trust-Safety
### (This is the flow your architecture doc is missing end-to-end — the "company asks for money" scenario)

## G1 — Seeker-Facing Fraud Report (new flow to add)

**Goal:** a candidate who is asked for money, or who otherwise suspects a
recruiter/company/job is fraudulent, can report it in one clear action from
wherever they encounter it — the job listing, the chat thread, or the application
itself — and get a real response, not a black hole.

**Correct Path (proposed, to fill the gap)**
1. `POST /jobs/{id}/report` and `POST /companies/{id}/report` and
   `POST /messages/{convId}/report` — report entry points wherever a candidate
   interacts with a recruiter/company, not just one central form nobody finds.
2. Structured reason codes (`payment_demanded`, `fake_job`, `identity_fraud`,
   `harassment`, `other`) plus free-text detail and optional evidence upload
   (screenshot of a message asking for a "registration fee," etc.).
3. Insert into `fraud_reports` (`reporter_id`, `target_type`, `target_id`, reason,
   evidence, `status='new'`), notify the moderation queue.
4. Reporter gets an immediate acknowledgment with a reference number — not a
   silent submit into the void — and a status they can check later
   (`GET /seeker/fraud-reports`, mirroring the seeker's own application tracking
   pattern).
5. **The reported job/recruiter is not touched automatically** by a single report
   — that itself would be an abuse vector (a competitor mass-reporting a real
   employer to shut them down). It enters human review (G2).

**Scenario Checklist**
- A single malicious actor spam-reports a legitimate company to sabotage it →
  reports from a single reporter/IP are weighted lower than reports from multiple
  distinct, previously-unrelated candidates against the same target; the queue
  should surface *report volume and diversity*, not just raw count.
- Candidate reports being asked for money mid-chat → the evidence-capture flow
  should be able to reference the specific message(s) in that conversation
  directly (by message ID), not just a vague free-text paraphrase that's hard to
  verify.
- Reporter fears retaliation (recruiter can see who applied) → the report itself,
  and the fact that it was filed, must never be visible to the reported
  recruiter/company — full separation between the fraud queue and anything the
  recruiter's dashboard can query.
- Same candidate reports the same target repeatedly with no new information → the
  system should dedupe/merge into the existing case rather than opening N
  identical tickets.
- A report is filed against a job that's already been deleted/expired by the time
  admin reviews it → the case must still be investigatable against the company/
  recruiter's other activity, not dismissed just because the specific listing is
  gone.

**Definition of Done:** every surface where a candidate encounters a recruiter has
a reachable "report" action; every report is acknowledged with a trackable
reference; no single report auto-punishes a target.

## G2 — Admin Fraud Investigation & Enforcement

**Correct Path**
1. Admin opens a case from `/admin/fraud-reports`, sees all reports against the
   target, the target's full job-posting and messaging history, and KYC status.
2. Admin can take graduated action: `warn` (notify recruiter/company, no visible
   change), `restrict` (pause new job postings/messaging, existing jobs stay up
   pending further review), `suspend` (all jobs paused, no new activity, account
   login still allowed for appeal), `ban` (login blocked, all jobs removed from
   search).
3. On `suspend`/`ban`: every `active` job from that company/recruiter flips to
   `paused`/`removed`; every candidate with a live application against those jobs
   gets a neutral notification ("this listing has been removed by NexHire — your
   application history is preserved") — **without** necessarily disclosing "this
   company was banned for fraud," which is a legal/defamation-risk statement to
   make definitively before/without due process; word it as a platform action, not
   an accusation, unless the case is conclusively substantiated.
4. If the recruiter already collected payment claims from candidates (the money-
   demand scenario), the case should surface a "reported financial harm" flag that
   routes to a human support/trust-and-safety track for those specific candidates,
   separate from the automated flows above — this is not something the system
   auto-refunds, since NexHire itself likely never touched that money; the
   candidate needs guidance (bank dispute, local cybercrime reporting), which is a
   support-content problem, not a code problem, but the *case record* must capture
   it so patterns across many candidates against the same target are visible.
5. Blacklist signals recorded against reused identifiers (GSTIN/PAN, KYC document
   hash, email domain, device fingerprint) so a banned entity re-registering under
   a new email is flagged for a manual look, even if not auto-blocked outright
   (auto-blocking on fuzzy signals alone risks false positives against unrelated
   legitimate re-registrants).

**Scenario Checklist**
- Company has 40 recruiters, only 1 is running the scam → decide whether
  enforcement scopes to the individual recruiter account or the whole company;
  defaulting to "whole company suspended" over one bad actor is often too broad,
  but company-level KYC fraud (fake GSTIN) *should* take the whole company down.
  The admin action set should let a reviewer choose the right scope, not force an
  all-or-nothing button.
- Suspended recruiter appeals → needs an appeal channel and a documented review
  SLA; a suspension with literally no appeal path invites both legitimate
  grievances and legal exposure.
- Admin mistakenly suspends the wrong target (typo'd ID, wrong company in a
  crowded queue) → every enforcement action needs a reverse/undo path that
  restores prior job statuses exactly, not just flips the top-level status back
  and leaves jobs orphaned in `removed`.
- A banned company's jobs had candidates already `hired` before the ban → those
  historical `hiring_records` are not retroactively deleted; the ban affects
  future activity, not falsified history.
- Volume spike: 200 reports hit the queue in one day (viral scam exposed on social
  media) → the queue needs a way to bulk-triage by target rather than forcing an
  admin through 200 individual tickets one at a time.

**Definition of Done:** an admin can go from "20 candidates reported this
recruiter for demanding a registration fee" to "all of this recruiter's jobs are
off the platform and no new candidate can be scammed by them" in one reviewed
action, with every affected candidate's own history intact and an audit trail of
exactly what was done and by whom.

## G3 — Proactive Fraud Prevention (before it's reported)

**Scenario Checklist**
- Platform-wide, persistent messaging: "NexHire and legitimate employers never ask
  candidates for money" surfaced on the job detail page, the apply confirmation,
  and the first message in any new conversation thread — cheap, high-value, and
  currently absent from the documented flows.
- Lightweight heuristic scan on job descriptions and chat messages for
  payment-solicitation patterns (currency amounts + words like "registration
  fee," "processing fee," "deposit," "training fee" in proximity) → auto-flags for
  priority human review, does **not** auto-remove, since false positives on
  legitimate paid-training-disclosure postings are likely.
- New companies with zero track record posting unusually high salaries for
  unusually low-skill roles (classic scam bait) → same "flag for review, don't
  auto-block" treatment.
- Duplicate/reused KYC document hash across multiple "different" companies →
  auto-flag for review at KYC-submission time (A2), ideally *before* the company
  ever reaches `verified`, cheaper than catching it after candidates are harmed.

## G4 — Reverse-Direction: Candidate-Side Fraud

**Scenario Checklist**
- Fake/duplicate candidate accounts mass-applying to inflate application counts
  (or scraping recruiter contact info via application flow) → rate limits per
  D1/D2 plus a report path *recruiters* can use against a candidate, mirroring
  G1's structure but in reverse — currently entirely undocumented in the source
  flows and worth adding symmetrically.
- Resume/credential fraud (fabricated experience) → out of scope for automated
  detection beyond format sanity checks (D1's magic-byte check), but recruiter-
  facing reporting of a specific candidate should feed the same case-review
  pipeline as G2, scoped to candidate accounts.

---

# PART H — Payments & Billing Integrity

## H1 — Checkout / Subscribe / Webhook

**Scenario Checklist**
- Price shown on the checkout page vs. the price actually charged must both trace
  to the same authoritative server-side calculation at confirm-time (already
  specified) — verify there's no window where a stale client-cached price can be
  submitted and accepted.
- Webhook arrives *before* the user's browser redirect back from the gateway
  (common with async webhooks) → the subscription should already be active by the
  time the user lands on the confirmation page, not show "processing" and then
  require a manual refresh.
- Webhook arrives twice (gateway retry) → idempotent on transaction ID, second
  delivery is a no-op, never double-activates or double-charges internally.
- Payment succeeds at the gateway but the confirm-call's signature verification
  fails due to a transient bug → must not silently swallow this; a paid-but-
  unactivated subscription is a support nightmare and a trust issue — needs
  alerting, not just a logged error.
- User closes the tab mid-redirect after paying → the webhook-driven activation
  (H1, independent of the browser round-trip) is the source of truth, so the
  subscription still activates even though the user never saw a "success" screen;
  the next time they log in, their dashboard reflects the paid plan correctly.

## H2 — Trial & Coupon Abuse

**Scenario Checklist**
- Same person creates multiple recruiter accounts (different emails) purely to
  re-claim the 14-day trial repeatedly → the row-lock prevents double-claim *per
  account*, but doesn't stop multi-accounting; consider tying trial eligibility to
  a secondary signal (company GSTIN/PAN, verified mobile) rather than email alone,
  since email is free to generate infinitely.
- Coupon with `max_uses` reaches its limit exactly as two checkouts race to use
  the last slot → atomic conditional decrement, not read-then-write, or you'll
  honor one more redemption than intended.
- Coupon expires mid-checkout (validated at cart-load, expires before confirm) →
  re-validated at confirm-time, not trusted from the cart-load response.

## H3 — Refund / Chargeback / Cancellation

**Scenario Checklist**
- Recruiter cancels a subscription but has already consumed most of the resume-
  view/job-post quota for the period → refund-eligibility logic (14-day window,
  per source doc) should account for usage, not blindly refund 100% of a
  fully-consumed plan.
- Gateway-side chargeback initiated by the recruiter's bank, bypassing NexHire's
  own cancel/refund flow entirely → needs its own webhook handler that
  deactivates the subscription and flags the account (repeated chargebacks are
  themselves a fraud signal worth feeding into G3's monitoring).
- Admin-approved refund succeeds at the gateway but the local subscription-cancel
  step fails (partial failure) → must not leave the recruiter both refunded *and*
  still on an active paid plan; needs a reconciliation job that catches this drift.

---

# PART I — Messaging & Communication Abuse

## I1 — Inbox & Conversation Listing
**Scenario Checklist**
- Unread counters must be transactionally consistent with the messages actually
  marked read in I2 — a counter that drifts from reality (stuck unread badge, or
  a badge that clears before the message is actually opened) is a constant,
  visible trust-eroding bug.
- New message arrives while the inbox list is open → should update live (via the
  realtime stream, Part L) or at minimum not require a manual refresh to reflect
  order-by-recency correctly.

## I2 — Open Conversation, Mark-Read & Cursor Pagination
**Scenario Checklist**
- `?before_id={id}` pagination must reject a candidate/recruiter requesting a
  conversation ID they're not part of (IDOR check, as specified) even when the
  guessed ID belongs to a real conversation between two *other* users.
  Message-batch fetch must be exact opposite ordering consistency: page 2 must
  never re-show or skip a message due to inserts happening between page loads.
- Marking messages read is scoped to *incoming* messages only — opening the
  thread must never flip the sender's own outgoing messages into some incorrect
  "read by me" state.

## I3 — Send Message & Anti-Spam
**Scenario Checklist**
- 30 msgs/min limit hit by a recruiter genuinely bulk-messaging shortlisted
  candidates after a hiring event → distinguish burst-legitimate-use from spam
  with a slightly softer curve (e.g., burst allowance + sustained rate) rather
  than a hard wall that frustrates real recruiters at exactly their busiest,
  most-legitimate moment.

## I4 — Start Conversation Guard
**Scenario Checklist**
- `startConversation`'s "active application" guard — candidate withdraws their
  application immediately after a conversation starts → does the conversation
  stay open (probably yes, for continuity) even though the guard's original
  condition no longer holds? Must be an explicit decision, not an accidental
  side-effect of how the guard was coded.
- A conversation becomes a vector for the exact fraud in Part G ("send payment to
  this account") → the in-thread report action from G1 must be one tap away from
  every message bubble, not buried in a separate menu.
- Blocked company (Flow 2.9) tries to message the seeker who blocked them via a
  *different* recruiter at the same company → block should be enforced at
  `company_id` scope for messaging too, matching the search-exclusion behavior.

---

# PART J — Recruiter Talent Search & Quota Integrity

**Scenario Checklist**
- Resume-view quota decrement (`resumes_viewed < resume_view_limit`) races under
  concurrent downloads right at the limit boundary → the atomic conditional
  update already specified in the source doc is correct; verify it's actually
  enforced at the DB level (a `WHERE` clause on the `UPDATE`) and not just
  checked-then-written in application code, which reintroduces the race.
- Recruiter downloads the same candidate's resume twice → confirm whether a
  second download by the same recruiter against the same candidate consumes a
  second quota unit or is free (typical expectation: first view consumes quota,
  re-views within some window are free) — must be explicit either way.
- A seeker who blocked a company still surfaces in that company's talent search
  via a stale search-index cache even though the live DB query excludes them →
  any caching/index layer must respect the same exclusion the source query does.

---

# PART K — Admin Governance & Content Moderation

**Scenario Checklist**
- "At least one other active admin must remain" lockout guard (Flow 7.2) — verify
  it also blocks an admin from demoting/suspending *themselves* into being the
  last-admin-standing scenario in reverse, and that the check is transaction-safe
  against two admins demoting each other simultaneously.
- KYC document review (Flow 7.3) streams private files — verify the streaming
  endpoint checks the requesting admin's role on *every* request, not just once
  per session, and that direct URL guessing of document IDs is blocked (private
  storage + signed, short-lived URLs, not sequential IDs).
- Job scraper feeds (Flow 7.4) with SSRF validation — verify the validation covers
  redirects (a feed URL that initially passes validation but redirects to an
  internal address) not just the initial URL.
- Migration runner / DB export-import (Flow 7.8) exposed via admin UI — this is
  an unusually high-blast-radius feature; verify it requires a second factor of
  confirmation (not just the standard admin session) given a compromised admin
  session here could mean full data exfiltration or corruption.

---

# PART L — Notifications, Realtime & Background Daemons

**Scenario Checklist**
- SSE stream (Flow 4.5) disconnects on mobile devices backgrounding the app →
  reconnect logic must catch up on missed events (via `/api/realtime/sync`) rather
  than silently losing notifications that occurred while disconnected.
- Mail queue dispatcher (Flow 10.1) crashes mid-batch after marking rows
  `status='sending'` but before actually sending → those rows must have a
  stuck-row recovery (e.g., a max "sending" duration after which they're reset to
  `pending` for retry), or they're lost forever in limbo.
- Job expiration cron (Flow 10.2) and admin manually closing the same job at the
  same moment → idempotent; running the cron twice in a row (retry after a
  transient failure) must not double-notify recruiters.
- Hostinger web-cron endpoint (Flow 10.5), token-authenticated over plain HTTP
  GET → the token must be treated as a secret (not loggable in access logs in
  plaintext, rotated periodically), since anyone who obtains it can trigger your
  cron jobs on demand from outside.
- Two cron triggers overlap (the real crontab *and* someone hitting the Hostinger
  web-cron URL manually at the same time) → the `flock` lock file approach
  (Flow 10.1) needs to be the *shared* mechanism across both trigger paths, not
  just the CLI path, or the web-cron path can run concurrently with the real one.

---

# PART M — Cross-Cutting Non-Functional Checklist
### Applies to every flow above — the "no glitch, no matter what the user does" layer

- **Every state-changing endpoint is idempotent under retry/double-submit** —
  double-click, browser back-then-resubmit, and network-retry must never produce
  duplicate side effects (duplicate rows, duplicate emails, duplicate charges).
- **Every quota/limit check is enforced as a single atomic DB operation**, never a
  read-then-write in application code, anywhere a race is even theoretically
  possible (job quota, resume-view quota, coupon uses, trial claims).
- **Every status transition is a documented, finite state machine** — if a
  transition isn't explicitly listed as legal, the server rejects it, even if the
  request is otherwise well-formed.
- **Every "verified/approved" state requires a distinct, auditable action** — no
  entity (account, mobile, email, company, job, KYC doc) is ever implicitly
  verified by the act of being created.
- **Every action affecting another user triggers a notification to that user**,
  and every notification-dependent flow still works correctly if the notification
  itself fails to send (the underlying state change must not be gated on
  notification delivery succeeding).
- **Every soft-deletable/suspendable entity preserves history for the other party**
  — a deleted job doesn't erase a candidate's application record; a banned
  recruiter doesn't erase a candidate's prior hire record.
- **Every ownership check is server-side and tested against ID-guessing/IDOR**,
  not inferred from what the UI happens to show.
- **Every rate limit has two independent axes where relevant** (per-account and
  per-IP), since either alone is bypassable.
- **Every user-facing error message is honest and specific enough to act on**,
  without leaking internals (stack traces, SQL, file paths) or enabling account
  enumeration.
- **Every background job/cron is crash-safe and re-runnable** — a process killed
  mid-batch must leave the system in a recoverable state, not a stuck one.

---

# PART N — CMS & Dynamic Admin Content (Module 8 — the "admin dynamic" flows)

The failure mode here isn't fraud, it's an admin change instantly affecting every
visitor at once — a broken link, a stale price, a dead sitemap — with no single
victim to complain loudly, so it can go unnoticed far longer than a transactional
bug would.

## N1 — Dynamic Navigation Menu Builder
**Correct Path:** admin creates/edits/reorders header/footer items pointing at
internal routes or custom URLs.
**Scenario Checklist**
- Admin deletes an item mid-edit by a second admin in another tab → the second
  admin's save fails with "this item was deleted," never resurrects a ghost row.
- Custom URL saved without a scheme (`example.com` instead of `https://…`) →
  renders as a broken relative link sitewide; validate/normalize before save.
- Drag-and-drop reorder interrupted mid-drag on a flaky connection → the whole new
  ordering is one atomic transaction, not per-item incremental writes that can
  interleave into a corrupted order.
- Item deleted that external ads/emails already link to → soft-delete or a
  redirect mapping, not a silent hard 404 for traffic already in flight.
- Two admins reorder simultaneously → conflict detected and surfaced, not
  silently overwritten with no notice to the admin who lost their change.

## N2 — Banner Ads & Click Tracking
**Correct Path:** admin creates creative + target URL + placement + active
window, toggles active/inactive.
**Scenario Checklist**
- Click-count increment races under a traffic spike → atomic increment, same
  pattern as job-application counters, not read-modify-write.
- Admin typos an end date into the past → toggle logic must treat "expired" the
  same as "inactive" everywhere it renders, not just on the admin list view.
- `POST /api/ads/click/{id}` is necessarily unauthenticated (any visitor clicks
  it) → hardened against becoming an open-redirect/click-fraud vector: rate-
  limited per IP, and the redirect target is read from the ad's own stored URL,
  never from an attacker-supplied query parameter.
- Ad's external target domain later expires and gets re-registered by a bad actor
  → no full automated fix, but active ad URLs need an easy admin bulk-review view
  so stale links get caught before they become a supply-chain risk to visitors.

## N3 — SEO Blog & Sitemap
**Correct Path:** admin authors/publishes posts with cover images; sitemap.xml
regenerates automatically.
**Scenario Checklist**
- Draft saved while the sitemap generator happens to run → draft must never
  appear in sitemap.xml or be reachable at its slug pre-publish, regardless of
  generator timing.
- Two posts saved with colliding slugs → uniqueness enforced at save time with a
  clear message, never a silent overwrite of an existing published post's URL.
- Oversized/unoptimized cover image → resized/converted server-side (the doc
  specifies WebP) so one admin upload can't tank public page-load performance.
- Post deleted/unpublished after search engines indexed it → sitemap drops it and
  the old URL returns a clean 404/410, not a broken partial render.
- Sitemap generation itself fails on a large archive → fails loudly to ops (a
  silently-stale sitemap can bleed SEO for weeks before anyone notices), never
  fails silently while an old file keeps serving.

## N4 — FAQs & Help Center
**Scenario Checklist**
- Reordering/recategorizing has the same atomicity requirement as N1.
- Admin corrects a factually wrong FAQ answer that the chatbot (Part O4) matches
  against → verify the chatbot doesn't keep serving the stale pre-correction
  answer from a cache indefinitely.

## N5 — Public Company Profiles & Candidate Reviews
**Scenario Checklist**
- Should review submission require a verified prior application/interview on
  record? Recommended: yes — otherwise reviews are directly weaponizable in the
  exact fraud pattern from Part G (fake glowing reviews propping up a scam
  company, or fake pile-on negative reviews sabotaging a real one).
- Company disputes a review's accuracy → the same graduated moderation as G2, and
  the review stays non-public while disputed rather than live-then-retracted.
- A company suspended/banned under Part G still shows its old, already-approved
  positive reviews → decide whether those should hide alongside its jobs, since a
  banned scam company displaying 4.5 stars is actively misleading.
- Same candidate submits multiple reviews of the same company → capped at one
  live review per candidate–company pair, or merged/replaced.

---

# PART O — AI Career Suite & Public Tools (Module 9)

These flows are the most exposed to an external AI-provider outage, and the most
likely to produce confident-looking wrong output if that's not designed for.

## O1 — AI Cover Letter / Interview Prep / Job-URL Import / ATS Tailoring
**Scenario Checklist**
- The heuristics fallback the source doc mentions for the resume builder must
  exist for **all four** AI sub-features, not just one — confirm none of them
  hard-fail during a provider outage while the others degrade gracefully.
- `import-url` fetches an arbitrary user-supplied URL — this is an SSRF vector
  exactly like the scraper-feed concern in Part K and needs the same hardening.
- Generated content can confidently state a fake achievement or statistic that
  becomes the candidate's actual submitted material to a real recruiter → surface
  a visible "AI-generated — review before sending" notice at minimum.
- A single seeker spamming "regenerate" needs its own throttle independent of
  general API limits, since AI-provider cost scales very differently from a
  normal DB write.
- The ATS match-score % must be labeled as an estimate, not shown as authoritative
  — an overconfident wrong score actively misleads a real job decision.

## O2 — Free Public Utilities (PDF/image compress, typing test, age calculator, mock interview)
**Scenario Checklist**
- These are unauthenticated and resource-heavy (compression is CPU/memory-bound)
  → their own generous-but-real per-IP rate limit, since they're the obvious
  target for resource-exhaustion abuse by traffic none of the auth-gated
  throttles elsewhere in this doc even see.
- Uploaded files here need the identical magic-byte validation as the resume
  upload in D1 — arguably higher priority, since this path requires no login.
- The mock interview tool (AI-backed) inherits O1's fallback/hallucination
  concerns.

## O3 — AI Resume Checker & LinkedIn Optimizer
**Scenario Checklist**
- Same fallback and rate-limit concerns as O1.
- Clarify whether a resume uploaded here (possibly while logged out) shares
  storage/retention with resumes uploaded for actual applications (D1) — if this
  tool works without login, its retention policy needs to be explicit (delete
  after session, not silently kept indefinitely).

## O4 — Chatbot & Ticket Escalation
**Scenario Checklist**
- Failed intent matches must escalate to a human ticket after a defined threshold
  (e.g., 2 misses), not loop the user through unhelpful canned replies forever.
- A user describing the Part G money-demand scam *to the chatbot* instead of
  using the dedicated report flow — very plausible, often the first thing people
  try — should be recognized by keyword/intent and routed straight into a G1-
  equivalent urgent ticket, not treated as a generic support query.
- Thumbs-down feedback on a bad chatbot answer should feed back into correcting
  the underlying FAQ content (N4); otherwise the same bad answer just keeps
  recurring with no correction loop.

---

# PART P — Remaining Flows (closing the last gaps)

## P1 — Job Seeker Profile Management
- Multi-section profile form (personal/education/experience/skills/resume/photo)
  — each section is its own atomic save; if education fails while personal info
  succeeds, the UI must reflect exactly that, not one blanket "saved" toast.
- Deleting an education/experience row mid-edit in another tab → same stale-edit
  conflict handling as N1.
- Replacing a resume must not break past applications that reference the old
  file's path — either keep prior versions retrievable per past application, or
  be explicit that new applications use the new resume while old ones keep what
  was submitted at the time.

## P2 — Skill Assessments & Certification Badging
- Timer must be server-tracked (elapsed since start), not client-side — a page
  refresh must not reset it.
- Opening the same timed assessment in two tabs → resumes one shared session,
  never grants two independent full attempts.
- 70% badge threshold is a boundary condition — test `>=70` vs `>70` explicitly.
- Retake policy after passing needs an explicit cooldown/limit, or the badge
  stops being a meaningful signal to recruiters.

## P3 — Job Alerts & Digest Notifications
- After N consecutive email bounces for one seeker, pause their alerts and flag
  for re-verification rather than retrying against a dead address forever.
- Deleting an alert at the exact moment the digest cron reads it → the cron reads
  a consistent snapshot; never a half-sent digest for a just-deleted alert.
- Overlapping alerts from the same seeker matching the same job → dedupe within
  one digest email, don't list the same job twice.

## P4 — "Who Viewed My Profile"
- Decide explicitly which view types log here (anonymous talent-search browsing
  vs. viewing via an application) and be consistent — candidates notice missing
  entries.
- Same recruiter viewing the same candidate repeatedly in one day collapses to a
  single "viewed today" entry, not a spammy repeated list.

## P5 — Recruiter Hiring Analytics Dashboard
- 30-day funnel computed live on a large dataset must not time out page load for
  a high-volume recruiter — precompute/cache with a visible "as of" timestamp
  rather than implying real-time accuracy it doesn't have.
- Decide explicitly whether analytics scope per-recruiter or per-company, and
  whether a suspended sibling recruiter's data is included.

## P6 — Recruiter Security Settings
- Password change → `session_version` bump → all-devices logout, implemented
  identically to B3, not as a separate and possibly-forgotten code path.
- Disabling 2FA must itself require re-authentication (password or a fresh 2FA
  code) — an unguarded toggle lets a hijacked-but-logged-in session trivially
  remove the one protection meant to stop takeover.

## P7 — Admin KPI Analytics Dashboard
- Same precompute/cache-with-timestamp treatment as P5, at larger scale.
- Revenue figures reconciled periodically against the actual payment-gateway
  ledger — a display bug here silently misinforming business decisions is
  higher-stakes than a cosmetic bug anywhere else in the system.

## P8 — Admin User Management (beyond the last-admin lockout guard)
- Suspending a user with an in-flight action (mid-checkout, mid-interview) must
  not corrupt it — let genuinely in-flight authorized actions complete or cleanly
  roll back, never leave a half-done state.
- Any bulk status-change action is logged per affected user individually in the
  audit trail, not as one opaque "bulk action by admin X" line.

## P9 — Admin Dynamic Subscription Pricing, Plans & Coupons
*(This is core "admin dynamic" territory alongside Part N.)*
- Admin edits a plan's price/limits while recruiters are mid-checkout on the old
  price → the server-side authoritative price (H1) either honors what was shown
  at cart-load within a grace window, or clearly re-prompts on change — never
  silently charges something other than what the user saw.
- Admin deletes a plan with existing subscribers → they're grandfathered on
  current terms until their own renewal/cancellation, never silently migrated.
- Coupon's discount % changed after some recruiters already redeemed the old rate
  → already-completed transactions are untouched; only future redemptions change.
- New coupon with `max_uses = 0` or a negative discount from an input error is
  rejected server-side with sane bounds, never trusted from the form alone.

## P10 — Admin Location Hierarchy CRUD & Cascading Lookup
- Deleting a state/district that active jobs reference is blocked ("N active jobs
  use this location — reassign first") or cascade-soft-deletes; never a hard
  delete leaving job rows pointing at a nonexistent location.
- The compiled offline JSON for cascading dropdowns goes stale unless every
  location edit re-triggers recompilation (or very visibly warns the admin) — a
  stale dropdown silently offering deleted locations is a real user-facing bug.
- Malformed/nonexistent pincode lookup returns a clean empty result, not a 500.

---

## Appendix — Master Status Enum Reference (proposed, consolidating gaps above)

| Entity | States |
|---|---|
| User (any role) | `unverified → active → suspended → banned` (+ `pending_verification` for recruiters awaiting company KYC) |
| Company | `unverified → pending_review → verified` / `rejected` ; `verified → suspended/banned` (Part G) |
| Job | `draft → pending_review → active ⇄ paused → expired / removed` |
| Application | `submitted → under_review → shortlisted → interview_scheduled → interview_completed → hired` (with `rejected` / `withdrawn` / `interview_missed` reachable from most non-terminal states) |
| Fraud Report | `new → under_review → substantiated → action_taken` / `dismissed` |
| Subscription | `trial → active → cancelled → expired` (+ `refunded`) |
| Blog Post | `draft → published → unpublished` |
| Review | `pending → approved / rejected` (hidden if target company later suspended) |
| Ad | `active ⇄ inactive → expired` |
| Menu Item | `active ⇄ inactive` (ordered) |
| Plan / Coupon | `active ⇄ inactive`; existing subscribers grandfathered independent of plan's current state |
