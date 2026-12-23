# Deployment, Backup & Restore

The target is one production domain on ordinary shared hosting (cPanel-style) or a small VPS. No paid third-party services are required.

## 1. Server requirements
- PHP **8.2+** with extensions: bcmath, ctype, fileinfo, mbstring, openssl, pdo_mysql, tokenizer, xml, zip.
- MySQL 8 or MariaDB 10.4+ (InnoDB, needed for row locks).
- Composer (or upload the `vendor/` folder built locally with `composer install --no-dev`).
- Cron access (one entry), HTTPS certificate (free AutoSSL / Let's Encrypt).
- **No Node.js build step is needed.** CSS is a static file in `public/css/app.css`.

## 2. First install
```bash
# 1. Upload the code (git clone or zip) OUTSIDE public_html, e.g. ~/cms
# 2. Point the domain document root to ~/cms/public (or symlink public_html -> ~/cms/public)
cd ~/cms
composer install --no-dev --optimize-autoloader
cp .env.example .env
php artisan key:generate
```
Edit `.env`:
```
APP_NAME="Company CMS"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://cms.example.co.ug
# Times are stored in UTC and shown in this zone; leave config/app.php 'timezone' at UTC.
APP_DISPLAY_TIMEZONE=Africa/Kampala
DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...
MAIL_MAILER=smtp           # hosting mailbox: password resets and approval alerts
MAIL_HOST=... MAIL_PORT=465 MAIL_USERNAME=... MAIL_PASSWORD=... MAIL_FROM_ADDRESS=no-reply@...
ADMIN_EMAIL=owner@company.co.ug
ADMIN_PASSWORD=             # leave empty to have a random temporary password printed once
COMPANY_NAME="..."
SESSION_SECURE_COOKIE=true
CMS_MAIL_ALERTS=true        # false = in-app notifications only
CMS_REMINDER_DAYS=2         # remind whoever must act after this many days
CMS_ESCALATION_DAYS=5       # also alert the Owner/Admin after this many days
```
Then:
```bash
php artisan migrate --force
php artisan db:seed --class=BaseSeeder --force   # reference data + first admin. Never run DemoSeeder in production.
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
chmod -R 775 storage bootstrap/cache
```
Browser push notifications (once; needs HTTPS):
```bash
php artisan cms:push-keys      # writes VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY / VAPID_SUBJECT to .env
php artisan config:cache
```
Keep the keys with the `.env` backup: new keys make every device turn push on again. If the command reports "Unable to create the key", PHP cannot find `openssl.cnf`; run `php artisan cms:push-keys --show` on another machine and paste the two lines into `.env`. Each user then opens **Notifications → Notification settings → Devices** and turns push on for every phone or computer they use (on iPhone/iPad, add the site to the Home Screen first). E-mail and in-app alerts work without this step.

Cron (cPanel → Cron Jobs):
```
* * * * * cd ~/cms && php artisan schedule:run >> /dev/null 2>&1
```
The scheduler then runs:
| Command | When | Purpose |
|---|---|---|
| `cms:backup --keep=14` | daily 01:30 | database dump (§5) |
| `cms:verify-audit` | daily 02:30 | tamper check of the activity log; a failure is logged with the row id |
| `cms:reminders` | weekdays 07:00 | reminders for pending approvals/receipts; escalation to the Owner/Admin |
| `cms:budget-alerts` | 07:00 and 13:00 | warn (≥ 90 %) / over-budget alerts per project and cost code, once per level |

| `cms:reconcile --alert` | daily 02:45 | ledger = balances and every document counter agrees (read-only); differences are e-mailed with the records involved |

Run any of them by hand to check, e.g. `php artisan cms:verify-audit`. Before go-live and after every upgrade run `php artisan cms:go-live-check`; it must show no FAIL lines. The full go-live sequence is in `docs/HANDOVER.md`.

## 3. Go-live data
1. The admin signs in, changes the temporary password, and fills in **Settings**: company name, address, logo, favicon, sidebar subtitle, voucher footer and the **company currency** (Settings → Currency & approvals). Set the currency before entering any amounts: changing it later relabels figures but does not convert them.
2. Create users (temporary passwords; each user changes theirs at first sign-in). Name the **Overall Manager** and **Storekeeper** chosen by the owner.
3. Create projects, assign a PM and staff.
4. Create items (Stock & items → New item), then **Opening balances** from the physical count.

Bulk legacy migration is out of Phase 1 scope. Opening balances are entered once per item.

## 4. Updates
```bash
php artisan down
git pull   # or upload new files
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan up
```
Always take a backup (`php artisan cms:backup`) before migrating.

## 5. Backup
- `php artisan cms:backup` creates `storage/app/backups/backup-YYYYMMDD-HHMMSS.zip`. It holds a `mysqldump --single-transaction` of the database plus uploaded expense proofs. The newest 14 are kept (`--keep=N` changes this).
- If `mysqldump` is not on PATH, set `MYSQLDUMP_PATH` in `.env`. If the host forbids running programs, use cPanel's daily backup or phpMyAdmin export instead, and record which method is used.
- **Off-site copy (required):** once a week, download the newest zip to the company's Google Drive or an external disk. A backup kept only on the same server is not a backup.

## 6. Restore (also the UAT A12 proof)
```bash
php artisan down
unzip storage/app/backups/backup-YYYYMMDD-HHMMSS.zip -d /tmp/restore
mysql -h localhost -u USER -p DB_NAME < /tmp/restore/db-YYYYMMDD-HHMMSS.sql
cp -r /tmp/restore/uploads/private/. storage/app/private/
cp -r /tmp/restore/uploads/public/. storage/app/public/
# Backups taken before December 2026 kept only expense-proofs/: copy it to storage/app/private/expense-proofs/
php artisan up
```
**Restore drill for acceptance:** restore the latest backup into a separate empty database (e.g. `cms_restore_test`). Then compare row counts for `material_requests`, `material_issues`, `stock_movements` and `expenses` with production. Finally, open any voucher. Record the date and the counts in `UAT_TEST_CASES.md` A12.

## 7. Concurrency proof (UAT A8)
On the staging server (never production), create an empty database whose name contains `test`, then run:
```bash
DB_DATABASE=cms_concurrency_test php artisan cms:concurrency-test --workers=8
```
It launches 8 parallel processes that try to (1) take the last 5 units for 8 competing approved requests, and (2) over-issue a single approval of 10. All checks must print **PASS**. Save the output as UAT evidence.

## 8. Security checklist
- `APP_DEBUG=false`, HTTPS only, `SESSION_SECURE_COOKIE=true`.
- Document root is `public/` only. `.env`, `storage/` and `vendor/` are not web-accessible.
- Expense proofs live on the private disk and are served only after an authorization check.
- Login is rate-limited and there is no public registration. Signed-in users are limited to 300 requests per minute.
- Security headers (CSP, frame, nosniff, HSTS on HTTPS) are set by the application. See `docs/SECURITY.md` for the full control list.
- Keep a copy of `APP_KEY` with the backups (sealed): it is needed to verify the audit chain after a restore.
- Deactivate (don't delete) staff who leave.

## 9. Installable web app (PWA)
- Phones and desktops can install the site as an app (see USER_MANUAL "Install the app on your phone"). This **requires HTTPS** with a valid certificate; on plain HTTP browsers offer no install and `sw.js` is not registered.
- Served by Laravel: `/manifest.webmanifest`, `/pwa/icon-{192|512}.png`, `/pwa/maskable-{192|512}.png`, `/apple-touch-icon.png`. If the web server serves `*.png` directly, make sure missing files fall through to `index.php` (the default Laravel nginx `try_files $uri $uri/ /index.php?$query_string;` does this).
- Icons are built (PHP GD) from the PNG favicon in Settings → Branding, the same way the Flutter app builds its launcher icon; with no PNG favicon `public/icons/app-icon.png` is used. They are cached; `php artisan cache:clear` regenerates them.
- `public/sw.js` never caches pages (business data); it only shows `public/offline.html` when the device is offline and keeps CSS/JS/icons as a fallback. Serve `sw.js` with `Cache-Control: no-cache` so updates reach devices.

## 10. Monitoring
- Point an uptime monitor (UptimeRobot, Better Stack, the host's own) at `https://<site>/health`. It answers `200` when
  the database, storage and cache work and `503` when not. *System health* (Owner/Admin menu) shows the details,
  including whether the cron entry runs, the age of the newest backup and free disk space.
- Unexpected errors are e-mailed to every active Owner/Admin, at most once an hour per error. Set
  `CMS_ERROR_ALERT_EMAIL=it@company.com,owner@company.com` to send them elsewhere. Mail must be configured (§2).

## 11. Integrations (optional, *Integrations* page)
- **SMS (Africa's Talking)**: username and API key from the Africa's Talking dashboard; a sender ID if one is approved.
  Use the username `sandbox` to try it without sending real messages.
- **WhatsApp (Cloud API)**: phone number ID and a permanent access token from Meta Business, and an approved message
  template with two body variables (subject, link). People opt in under *Notification settings* and need a phone number.
- **QuickBooks Online**: create an app at developer.intuit.com, add the redirect URI
  `https://<site>/integrations/accounting/callback`, and paste the client ID and secret. Choose *Sandbox* until tested.
- **Sage Accounting**: create an app at developerselfservice.sageone.com with the same redirect URI.
- **TallyPrime**: in Tally enable *F1 > Settings > Connectivity > Client/Server: Both*, port 9000, on a PC this server
  can reach (same office network or VPN). Enter its address and the company name exactly as in Tally.
- Then *Load accounts*, map purchases, bank/cash and expenses, set the start date (nothing older is sent) and turn on
  automatic sync. `cms:accounting-sync` runs every 15 minutes from the scheduler; *Sync now* runs it by hand.

## 12. Load test (UAT B-64)
Run from any PC with PHP and this code (not necessarily the server), outside working hours. It only reads: it signs in
through the app API and opens the busiest screens (dashboard, approvals, requests, stock, vouchers, notifications,
reports) like real people, pausing a few seconds on each.
```bash
# accounts.csv: one "email,password" per line, real accounts without two-step sign-in (e.g. UAT users)
php artisan cms:load-test https://store.example.com --accounts=accounts.csv --users=30 --seconds=300 --think=3
```
- Size `--users` at about twice the people expected online at the busiest hour.
- The API allows 120 requests a minute per account, so use one account per ~5 simulated people; the command warns
  when an account would go over and counts 429 answers apart from real failures.
- **Pass mark**: 95% of answers under 1.5 s (`--p95=1500`) and under 1% failures. Record the two result tables in
  `docs/UAT_EVIDENCE.md`. If it fails, look at the per-screen table: the slowest screen is where to tune first.
- Watch *System health* during the run; any error it lists is a finding even if the run passes.
- `--think=0` turns it into a stress test (as fast as the server answers) to find the breaking point; do that on
  staging only.
