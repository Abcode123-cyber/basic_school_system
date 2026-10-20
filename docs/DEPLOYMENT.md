# Deployment (PHP shared hosting or VPS)

## Verify the host first (not verified here)
This project was built and tested on PHP 8.4 / SQLite on macOS. The following **must be checked on the real host**:
1. PHP **8.3+** selectable for the domain (cPanel "MultiPHP Manager") with the extensions listed in the README.
2. MySQL/MariaDB database + user, and that the DB user may create tables/foreign keys (InnoDB). Run the migrations once and confirm no errors.
3. Ability to point the domain's document root at `public/` (preferred). If you cannot, see "No document-root control" below.
4. Outbound SMTP for password-reset emails (or use the host's mail relay).
5. `storage/` and `bootstrap/cache/` writable by the PHP user.

## Steps
1. Upload the project (without `vendor/`, `.env`, `database/database.sqlite`) or `git clone`. Run `composer install --no-dev --optimize-autoloader`
   (if the host has no SSH/Composer, run it locally for the same PHP version and upload `vendor/`).
2. `cp .env.example .env`, then set:
   ```
   APP_ENV=production
   APP_DEBUG=false            # never true in production
   APP_URL=https://your-domain
   APP_KEY=                   # php artisan key:generate --force
   DB_CONNECTION=mysql  DB_HOST=… DB_PORT=3306 DB_DATABASE=… DB_USERNAME=… DB_PASSWORD=…
   SESSION_SECURE_COOKIE=true # when serving over HTTPS
   MAIL_MAILER=smtp  MAIL_HOST=… MAIL_PORT=587 MAIL_USERNAME=… MAIL_PASSWORD=… MAIL_FROM_ADDRESS=no-reply@your-domain MAIL_FROM_NAME="School Manager"
   ```
   Keep `.env` out of the web root and out of Git. Never print or email it.
3. `php artisan migrate --force`
4. `php artisan platform:create-admin you@example.com "Your Name"` (prompts for a password).
5. `php artisan config:cache && php artisan route:cache && php artisan view:cache` (re-run after every deploy / `.env` change).
6. Sign in at `/login`, open **Platform → Add school** and create the first school and its administrator.

### No document-root control
Place the Laravel folder *above* `public_html`, copy the contents of `public/` into `public_html`, and edit the two paths in `public_html/index.php`
to point at the Laravel folder. Confirm `https://your-domain/.env` and `/storage/…` return 404.

## Platform console on a new install
1. `php artisan migrate --force` — the platform migrations are additive: existing platform admins become *Owner*, existing schools get a code and keep their status.
2. Create the first owner: `php artisan platform:create-admin you@example.com "Your Name"`.
3. Set real email before inviting anyone (school administrators and platform staff get **setup links by email**; with `MAIL_MAILER=log` the link only appears in `storage/logs/laravel.log` and the console warns you).
4. Optional retention job: `php artisan audit:prune` (see docs/PLATFORM_CONSOLE.md).

## Email / password reset
Password reset uses Laravel's broker with an expiring single-use token (60 min) and a neutral response. It needs working SMTP. Until mail is configured
(`MAIL_MAILER=log`), links are written to `storage/logs/laravel.log` — fine for testing, not for production.
School administrators create accounts with a temporary password; ask users to use "Forgot password" to set their own.

## Cron / queues
**Not required.** All work is synchronous. (If imports grow beyond 2,000 rows per file, a queue would be the next step.)

## Backups and recovery
Back up **both**: (1) the database, (2) `storage/app/private` (documents, logos). The database alone is not enough.
- cPanel: schedule **daily** database backups (Backup → or `mysqldump`) and download/copy off-server weekly; keep ≥ 30 days.
  `mysqldump --single-transaction -u USER -p DB > backup-$(date +%F).sql`
- Copy `storage/app/private` with the host's backup tool or `rsync`/zip.
- **Test a restore** on a spare database before you need it: create a new DB, `mysql DB < backup.sql`, point a staging copy's `.env` at it, sign in.
- To recover: restore database + `storage/app/private`, deploy the same code version, `php artisan migrate --force`.

## Security checklist before go-live
- `APP_DEBUG=false`, HTTPS enforced, `SESSION_SECURE_COOKIE=true`.
- Platform administrator password is strong and unique; platform admins are created only with the console command.
- Delete or never run `DemoSeeder` in production (it refuses when `APP_ENV=production`).
- Confirm `/storage/*` and `/.env` are not publicly reachable.
- Limit who holds *Manage access* and *Exceed guardian limit* permissions.
