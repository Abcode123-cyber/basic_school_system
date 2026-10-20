# School Manager — multi-school management platform (Phase 1)

A Laravel 13 application for Nigerian schools. One installation serves many schools; each school has its own
branding, academic structure, users, students, guardians, staff and settings, isolated from every other school.
The first pilot school is *data*, not code — nothing school-specific is hard-coded.

**Phase 1 includes:** schools & branding, users/memberships/roles & permissions, academic sessions/terms/classes/arms,
students (profiles, enrolment history, transfer, promotion, status), guardians (many-to-many, configurable limit with audited
exceptions), staff (employment history, qualifications, private documents, class/subject assignments), custom profile fields,
CSV student import with preview and row-level error report, search/filter/pagination, CSV exports, basic reports, audit log.

**Not in Phase 1:** online admissions, attendance, exams/results, fees, payroll, leave, timetable, parent portal, mobile apps, billing.

## Requirements
- PHP **8.3+** (developed on 8.4) with extensions: `pdo_mysql` (or `pdo_sqlite` for dev), `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `fileinfo`, `bcmath`.
- Composer 2. MySQL 8 / MariaDB 10.6+ for production (SQLite is fine for development and tests).
- **No Node build step.** CSS/JS are plain files in `public/assets`. No queue worker or cron is required (`QUEUE_CONNECTION=sync`, file sessions/cache).

## Local setup
```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite        # default dev database
php artisan migrate
php artisan platform:create-admin you@example.com "Your Name"     # prompts for a password
php artisan serve                      # http://localhost:8000
```
Optional demo data (refuses to run in production, safe to re-run; also adds a pending and a suspended school, a support request, an announcement):
`php artisan migrate:fresh --seed --seeder=DemoSeeder` → school at `/schools/pilot-school`,
logins `admin@pilot.example.test` / `platform@example.test`, password `Password12345` (**demo only**).

Using MySQL locally: create an empty database, then set `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in `.env`.

## How it works
- URLs: `/schools/{slug}/…` for each school; `/platform/schools` for platform administrators (create/suspend schools only — they do **not** see school data).
- A user is one identity with a *membership* per school; roles/permissions belong to the membership. Deactivating a membership removes access to that school only.
- Employment status (staff) is separate from account status and membership status.
- Tenant isolation is layered: route middleware resolves the school and requires an active membership (404 for non-members); every query goes through the school relationship; permissions are checked per route with Laravel Gates; MySQL/SQLite **composite foreign keys** `(school_id, id)` make cross-school references impossible at the database level; a global scope adds defence in depth; tests attack each layer.
- Private files (staff documents, custom-field files, import uploads, logos) live in `storage/app/private` and are only served by authorised controllers. The framework's file-serving route is disabled.

## Tests and checks
```bash
php artisan test                 # 97 tests, in-memory SQLite
composer audit                   # dependency advisories
vendor/bin/pint --test           # code style
```
See `docs/VERIFICATION.md` for what was and was not verified.

## Production / shared hosting
See `docs/DEPLOYMENT.md` (hosting checklist, environment, email, backups) and `docs/USER_GUIDE.md` (staff handover guide).

## Layout
`app/Services` — domain logic (guardian linking, enrolment/promotion, registration, import, custom fields) ·
`app/Http/Controllers` — thin controllers · `app/Http/Middleware/ResolveSchool.php` — tenant resolution ·
`config/permissions.php` — permission catalogue and default role templates · `database/migrations` — schema with composite FKs ·
`resources/views` + `public/assets` — Blade UI and design system.
