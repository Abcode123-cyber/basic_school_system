# Verification record

> Platform console results are in the section “Platform administration console” at the end of this file.

Environment: macOS, PHP 8.4.25, Laravel 13.37, SQLite (file for dev, in-memory for tests), Chrome (headless, via puppeteer-core), Composer 2.10.3.
**No MySQL/MariaDB server was available**, so every database check below ran on SQLite. Production-host behaviour is unverified.

## Automated tests — `php artisan test` → 48 passed, 355 assertions
| Area | Examples (test names in `tests/Feature`) | Result |
|---|---|---|
| Tenancy | non-member 404, unknown slug 404, URL/slug/ID swapping, cross-school IDs for students/guardians/staff/classes/sessions/roles, suspended school, deactivated membership affects only that school | PASS |
| Authorization | teacher denied create/export/staff/access/settings/audit; roles can't self-grant, assign above authority, edit administrators, or reach platform routes | PASS |
| Database integrity | composite FKs reject cross-school enrolment / guardian link / custom value; unique pair for guardian links | PASS |
| Students/academics | duplicate admission no. per school (same no. allowed in another school), auto-number, one current session/term, transfer & promotion keep history, **failed promotion rolls back** | PASS |
| Guardians | limit 4 default, inactive don't count, re-link reuses row, duplicate & cross-school refused, exception needs permission + reason + audit, unlimited/custom limit, actor attribution, duplicate-phone detection | PASS |
| Staff/custom fields | employment status independent of membership/account, history kept, cross-school dept/class/subject refused, documents private & authorised, field validation by type, deactivation keeps values, foreign field ids ignored | PASS |
| Imports/exports | error rows with reasons, existing never overwritten, within-file duplicates, cross-school class names don't resolve, import obeys guardian limit, permission/batch isolation, CSV formula neutralised | PASS |
| Auth | login/logout, reset response doesn't reveal accounts, login rate limit, inactive account refused | PASS |
| Pages | 25 pages render for a populated school | PASS |

## Concurrency (guardian limit)
- Mechanism: student row `lockForUpdate()` inside a transaction, count re-read under lock (unit-asserted).
- **Real parallel run**: 8 OS processes linking different guardians to one student, limit 2, file-backed SQLite with `IMMEDIATE` transactions → **2 OK, 6 refused, 2 active links**. Before the `IMMEDIATE`/`busy_timeout` change: limit still held (2) but 5 requests failed with lock errors.
- **NOT verified on MySQL.** Re-run the same race against a staging MySQL before go-live (InnoDB row locks are expected to behave equivalently).

## Browser (Chrome headless, 1366×900 and 390×844)
15 pages visited at both sizes: no JS errors, no horizontal page overflow (after fixing three defects found: stat-card alignment, mobile overflow from an absolutely-positioned screen-reader span, desktop hamburger visibility). Interactively exercised: login, settings save, guardian-limit error reopening the modal with the message, import upload → preview → confirm dialog → import, custom-field section creation, mobile navigation drawer. Screenshots were reviewed during development (kept outside the repo).

## Other checks
`composer audit`: no advisories. `pint`: applied. Clean `migrate:fresh` on SQLite: OK.

## Not tested / known limitations
- MySQL/MariaDB migrations and behaviour; any real shared host; SMTP delivery.
- No formal accessibility audit (labels, focus styles, ARIA tabs/dialogs implemented; contrast checked by eye only). No load/performance testing beyond paginated queries.
- Excel (.xlsx) import is not supported — CSV only.
- Platform admins have no UI to reset a school administrator's password (use "Forgot password" or the console).
- Staff import is not included (students only). Guardian import is via the student file (two guardians per student).
- Platform security logs are limited to school create/suspend entries.
- Browser interaction coverage was a targeted pass, not an exhaustive regression suite.


---

# Platform administration console

Environment: as above, plus XAMPP MariaDB 10.4.28 for migrations and the browser pass. Automated tests: **97 passed, 894 assertions** (48 from Phase 1 + 49 for the console), SQLite in memory.

## Automated (PASS) — `tests/Feature/Platform*.php`
| Area | What is asserted |
|---|---|
| Access | guests redirected; school users (incl. administrators) get 403 on every console route; flagged-but-roleless users refused; auditor can read but every write returns 403 **and is logged as `denied`**; operations/support least privilege; school-role changes cannot create platform power |
| Directory | search (name/code/city), filters (status, type, onboarding, created dates), sort, pagination (25 schools), onboarding filter matches real setup, export excludes contacts by default, is audited and formula-safe |
| Details/edit | page shows real counts/data; duplicate code & slug refused; reserved slugs; code immutable after setup; slug change keeps old URL working (301) and reserves it; primary administrator must be an active admin of that school and cannot be cleared; audit has before/after, actor, role, request id |
| Create/onboarding | provisions roles/settings/membership/steps; **no password** stored or mailed (setup link only); link works once; pending school blocks users until activated; double submit creates one school; mail failure leaves a working school with a *failed, retryable* step; mid-creation failure rolls everything back |
| Lifecycle | all valid transitions with history; invalid transitions, missing/short reason, missing/wrong password refused (and refusals audited as `failed`); suspension blocks users, data counts unchanged, platform staff not locked out, reactivation restores; archive/restore reversible; pending needs an administrator |
| Memberships | invite creates account+membership+setup link; existing user keeps password and other schools; removal keeps the account and other memberships and cannot be revived from the school screens; last administrator cannot be removed/deactivated/demoted; primary needs explicit valid replacement; recovery needs permission+reason+password, sends only a link, never changes a password; no-admin school appointment is an audited recovery; membership IDs from another school → 404 |
| Operations | dashboard figures equal database counts (and respect the period); attention list only lists real problems; audit rows cannot be updated/deleted and contain no secrets; school users never see platform entries; usage counts per school; storage measured from files; settings validate, apply (default guardian limit for new schools only, upload limit, maintenance notice, name, support contact) and audit before/after; retention command; announcements draft/scheduled/live/expired/archived and targeting; support desk (internal notes hidden, cross-school isolation, reporter-only visibility); support sessions (purpose, expiry, early end, read-only, blocked areas, other schools closed, role check, forged grant ignored); health page truthful; platform-user safeguards |

## Browser (Chrome headless, 1366×900 and 390×844, against XAMPP MariaDB data) — PASS
Signed in as platform owner; created a school through the form; activation modal with a **wrong password** (modal reopened with the error), then correct; suspend modal without reason (validation shown), then with reason; opened a read-only support session (create form and export → 403); visited dashboard, directory (+filters), school page tabs, usage, audit, settings, announcements, support list/ticket, users, health. No JS errors, no 5xx. One mobile overflow defect (long log text on Health) was found and fixed; re-run clean on all console pages at mobile width. Screenshots were reviewed during development and are not stored in the repository.

## Database
Migrations applied cleanly to (a) a fresh SQLite database and (b) an **existing** MariaDB database holding Phase 1 data: platform admin became `owner`, school received a code, composite primary-administrator FK created (MySQL only; SQLite cannot add it afterwards).

## Not built / not verified (deliberate or limits)
- **Permanent school deletion**: not offered. No retention/legal policy exists; suspension and archive cover the lifecycle without data loss.
- **Subscriptions/billing foundations**: not built (no approved commercial rules); nothing implies billing exists.
- **MFA**: not implemented; re-entering the operator's own password is the only extra verification.
- **Backups**: the app cannot take or verify backups; it keeps a manual record and warns when stale. No restore tooling.
- **Scheduler/cron and queue-worker health**: cannot be verified (shown as such). Failed-jobs count only when that table has rows.
- **Announcements** are in-app banners only (no email/SMS, no per-user dismissal, no delivery tracking).
- **Security events**: platform authorisation refusals and failed lifecycle attempts are logged; failed *sign-ins* are rate-limited but not recorded in the audit log.
- **Audit integrity**: append-only in the application only; direct database access can alter it. No database triggers (shared hosts often forbid them).
- **Support sessions**: use is logged once per 15 minutes per session, not per page view.
- **Sign-in metrics** use each person's latest sign-in only; there is no login history table.
- School administrators who add members from their own *Users & roles* screen still set a temporary password (the invitation-link flow is used by the platform console, not yet by that school screen).
- Console tests ran on SQLite; MariaDB was exercised by migration and the manual browser pass, not by the automated suite. Production hosting, real SMTP delivery and accessibility audit remain unverified.
