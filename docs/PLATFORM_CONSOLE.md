# Platform administration console

## Roles and permissions
Defined in `config/platform.php`. A user is platform staff only if `is_platform_admin` is set **and** `platform_role` names a valid role; school roles can never carry platform permissions.

| Permission | Owner | Operations | Support | Auditor |
|---|:-:|:-:|:-:|:-:|
| View dashboard / school directory & details | ✔ | ✔ | ✔ | ✔ |
| Create / edit schools | ✔ | ✔ | | |
| Activate / suspend / restore | ✔ | ✔ | | |
| Archive | ✔ | ✔ | | |
| Manage memberships & administrators | ✔ | ✔ | | |
| Perform access recovery | ✔ | ✔ | | |
| Open read-only support sessions | ✔ | ✔ | ✔ | |
| Work support requests | ✔ | ✔ | ✔ | |
| Announcements | ✔ | ✔ | | |
| Usage reports | ✔ | ✔ | ✔ | ✔ |
| Export reports (directory, usage, audit) | ✔ | ✔ | | ✔ |
| View audit log | ✔ | ✔ | | ✔ |
| Health page / record backups | ✔ | ✔ (both) | view | view |
| Platform settings, platform users | ✔ | | | |

Safeguards: you cannot change your own role or revoke yourself; the platform must keep one active owner; every platform action that fails authorisation is written to the audit log as `denied`.
High-risk actions (lifecycle changes, removing/deactivating members, recovery, support sessions, platform-user changes) require re-entering **your own password**. Multi-factor authentication is not implemented.

## School lifecycle
`pending_setup → active`, `active ⇄ suspended`, `active|suspended|pending_setup → archived`, `archived → active` (restore). Anything else is refused and logged.
Only `active` schools are usable by their members. Suspension/archival never delete data; reactivation restores everything unchanged. A pending school needs an active administrator before it can be activated.
Platform staff keep access to the platform console (never automatically to school data).

## Onboarding
*Add school* creates the school, default roles/settings, the administrator membership and onboarding steps in one transaction, then emails the administrator a **single-use setup link** (never a password). If email fails the school still exists; the failed step is shown and can be retried from the school's *Onboarding checks* tab. Re-submitting the same form does not create a second school.

## Access administration rules
- Removing a membership marks it removed and strips its roles; the user account and other schools are untouched.
- A school can never be left without an active administrator; removing/deactivating/demoting the primary administrator requires naming another active administrator who takes over.
- Appointing an administrator to a school that has none is an *access recovery* (needs the recovery permission and a reason).
- Staff never see or set passwords; recovery sends a link to the person's own email and ends their remembered browser sessions.

## Support sessions
A support session is a row in `support_access_grants`: platform user, school, purpose (≥10 chars), optional ticket, expiry (30 min–4 h), revocable. While valid, that user can **read** the school's students, guardians, staff, academics and reports through the normal school screens (banner shown). `POST/PUT/PATCH/DELETE` are refused; files, exports, imports, settings, access, audit and custom-field screens are blocked. Start, first use per 15 minutes, and end are audited and invisible to school users.

## Platform settings (all used by the app)
Platform name, support email/phone (Help page), default guardian limit for new schools (existing schools unchanged), upload limit, invitation link lifetime, idle session lifetime, audit retention, maintenance notice (banner). Changes are audited with before/after values.
`php artisan audit:prune [--dry-run]` removes records older than the retention setting (0 = never). Schedule it only if you want automatic pruning; otherwise run it by hand.

## Audit log
Each entry: id, time, actor, actor platform role, action, outcome (success/failed/denied), school, target, summary, reason, request id, before/after metadata, IP. Platform-scope entries are shown only in the console; school users see only school-scope entries. Entries cannot be edited or deleted through the application (Eloquent refuses) — this is **not** tamper-proof against someone with direct database access. Passwords and tokens are never recorded.

## Health & backups
Shows only what can be checked from inside the app. The scheduler cannot be verified (no heartbeat); mail delivery cannot be verified (only that the mailer is not `log`/`array`). Backups are **not** performed by the application: operators record backups they took, and the page warns when none is recorded for 7 days. See `docs/DEPLOYMENT.md` for backup/restore.
