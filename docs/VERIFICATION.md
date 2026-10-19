# Verification record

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
