# Deploying to cPanel (shared hosting)

How the club's site runs on its cPanel hosting, and how a merge to `main` reaches the live
site by itself. Steps 1 to 9 are done **once**; after that every deploy is automatic.

## How it works

```
merge to main ─► CI (tests, Pint, Larastan) ─► Deploy workflow (GitHub Actions)
                                                 │ composer install --no-dev, npm run build
                                                 │ commit the release to the `deploy` branch
                                                 ▼
                     cPanel API: pull `deploy` ─► .cpanel.yml ─► deploy/cpanel-deploy.sh
                                                                   copy to ~/club, migrate,
                                                                   roles, caches, site up
```

- The server needs **no SSH, Composer or Node**: the `deploy` branch already holds `vendor/` and
  `public/build/`.
- If CI fails, nothing is deployed.
- `~/club/.env` and `~/club/storage/` (settings, uploads, logs) belong to the server and are never
  overwritten.

| On the server | What it is |
|---|---|
| `~/repositories/gede-maitree-club` | cPanel's copy of the `deploy` branch. Never edit files here. |
| `~/club` | The running app |
| `~/club/public` | The domain's document root |
| `~/club/.env` | The live settings (step 4) |
| `~/club/storage/logs/laravel.log` | The app's error log |

The account (checked 15 Dec 2026): user `gedemaitreeclub`, server `s13429.bom1.stableserver.net`,
PHP 8.4 available as `ea-php84`, PostgreSQL 13.23 (the full test suite passes on 13), domain behind
Cloudflare. Start on **`dev.gedemaitreeclub.com`**; move to the main domain when the club is ready
(step 11).

## 1. PHP 8.4 for the domain

cPanel → **MultiPHP Manager** → tick `dev.gedemaitreeclub.com` → **PHP 8.4 (ea-php84)** → Apply.

The deploy checks that PHP 8.4 has `pdo_pgsql`, `intl`, `mbstring`, `gd`, `exif`, `zip`,
`fileinfo`, `openssl` and `curl`, and stops with the names of any that are missing. Missing
extensions are added by the host (support ticket: "please enable … for ea-php84").

## 2. The database

cPanel → **PostgreSQL Database Wizard**:

1. Database: `app` → becomes `gedemaitreeclub_app`.
2. User: `app` → becomes `gedemaitreeclub_app`, with a long generated password (save it for step 4).
3. Give the user **all privileges** on the database.

The empty `gedemaitreeclub_test` database made while checking the PostgreSQL version can be deleted.

## 3. The first release and the Git repository

1. GitHub → **Actions** → **Deploy** → **Run workflow** (branch `main`). It builds the first release
   and creates the `deploy` branch. It ends with a notice that cPanel was not told yet, which is
   expected until step 6.
2. cPanel → **Git Version Control** → **Create**:
   - Clone a repository: on
   - Clone URL: `https://github.com/bubai-99/gede-maitree-club.git` (public, no key needed)
   - Repository path: `repositories/gede-maitree-club`
   - Repository name: `gede-maitree-club`
3. Open the repository (**Manage**) → **Checked-out branch**: `deploy` → **Update**.

## 4. The settings file `~/club/.env`

Make two secrets on your own computer (in the project folder):

```bash
ddev artisan key:generate --show     # → APP_KEY
ddev artisan push:keys               # → VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY
```

cPanel → **File Manager** → home folder → create the folder `club` → in it a new file `.env`
(turn on *Settings → Show hidden files*). Paste this and fill in the `<…>` parts:

```dotenv
APP_NAME="Gede Maitree Club"
APP_ENV=production
APP_KEY=<from key:generate>
APP_DEBUG=false
APP_URL=https://dev.gedemaitreeclub.com
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
APP_TIMEZONE=Asia/Kolkata
LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=pgsql
DB_HOST=localhost
DB_PORT=5432
DB_DATABASE=gedemaitreeclub_app
DB_USERNAME=gedemaitreeclub_app
DB_PASSWORD=<from step 2>

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
QUEUE_IN_SCHEDULER=true
TRUSTED_PROXIES=cloudflare
FILESYSTEM_DISK=local
MEDIA_DISK=public

# Email: a mailbox made in cPanel → Email Accounts (or the club's Gmail with an app password)
MAIL_MAILER=smtp
MAIL_SCHEME=smtps
MAIL_HOST=mail.gedemaitreeclub.com
MAIL_PORT=465
MAIL_USERNAME=<no-reply@gedemaitreeclub.com>
MAIL_PASSWORD=<that mailbox's password>
MAIL_FROM_ADDRESS="no-reply@gedemaitreeclub.com"
MAIL_FROM_NAME="Gede Maitree Club"

VAPID_PUBLIC_KEY=<from push:keys>
VAPID_PRIVATE_KEY=<from push:keys>
VAPID_SUBJECT="mailto:<the club's email>"

OTP_DRIVER=log
CLUB_UPI_ID=<club>@<bank>
CLUB_UPI_NAME="Gede Maitree Club"
# Razorpay: leave blank until the club's account is approved (README → Setting up Razorpay)
RAZORPAY_KEY_ID=
RAZORPAY_KEY_SECRET=
RAZORPAY_WEBHOOK_SECRET=
```

Then set the file's permissions to `600` (File Manager → right-click → Change Permissions), so
only your account can read it.

- `DB_HOST=localhost` uses the server's own PostgreSQL. If the first deploy says it cannot connect,
  try `DB_HOST=/var/run/postgresql`.
- `QUEUE_IN_SCHEDULER=true`: shared hosting cannot keep a queue worker running, so the cron job
  (step 8) sends queued notifications every minute.
- `TRUSTED_PROXIES=cloudflare`: the domain is behind Cloudflare, so without it every visitor
  would look like one Cloudflare address to the login lockouts and rate limits.
- Never put real member data, keys or passwords anywhere else (not in Git, not in chat).

## 5. Point the domain at `~/club/public`

cPanel → **Domains** → `dev.gedemaitreeclub.com` → **Manage** → Document root:
`club/public` → Update.

Only `public/` is served, so `.env`, `storage/` and the code cannot be downloaded.

## 6. Let GitHub tell cPanel to deploy

1. cPanel → **Manage API Tokens** → **Create**: name `github-deploy`, no expiry date (or one year,
   then renew). Copy the token: cPanel shows it only once.
2. GitHub → repository → **Settings → Secrets and variables → Actions → New repository secret**,
   four times:

   | Name | Value |
   |---|---|
   | `CPANEL_HOST` | `s13429.bom1.stableserver.net` |
   | `CPANEL_USER` | `gedemaitreeclub` |
   | `CPANEL_TOKEN` | the token |
   | `CPANEL_REPO_ROOT` | `/home/gedemaitreeclub/repositories/gede-maitree-club` |

`CPANEL_HOST` is the server's own name, not the IP and not the domain: its certificate matches,
and the domain goes through Cloudflare, which does not pass port 2083.

The token can do anything in the cPanel account, so keep it only in GitHub's secrets. If it ever
leaks, delete it in Manage API Tokens and make a new one.

## 7. The first deploy

GitHub → **Actions** → **Deploy** → **Run workflow**. The last step waits for cPanel and reports
"Deployed". On the first run the script creates the tables, the roles, the three books and the
fee plans. It loads **no sample data**: the live site starts empty.

If it fails, the error is in the deploy log: cPanel → Git Version Control → Manage → **Pull or
Deploy** (latest deployment), or `~/.cpanel/logs/` in File Manager.

## 8. Cron: the scheduler

cPanel → **Cron Jobs** → Common settings: *Once Per Minute* → Command:

```
cd $HOME/club && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

This adds the monthly dues on the 1st, expires unfinished checkouts, deletes old import files and
sends queued notifications. Set "Cron Email" to an address you read, at least for the first days.

## 9. The first Admin (the Secretary)

Check the email settings first. Add a one-time cron job (*Once Per Minute*):

```
cd $HOME/club && /opt/cpanel/ea-php84/root/usr/bin/php artisan mail:test <your@email>
```

When the test email arrives, delete that cron job and add this one:

```
cd $HOME/club && /opt/cpanel/ea-php84/root/usr/bin/php artisan admin:create <secretary@email> --name="<Full name>" --phone=<10 digits> --reset-link --no-interaction
```

After a minute an email with a "Reset password" link arrives. **Delete the cron job straight away**,
then follow the link (it is valid for 60 minutes) to choose the password, and sign in at
`https://dev.gedemaitreeclub.com/admin/login`. Running it a second time does no harm: an existing
account just stays an Admin.

With a terminal (if the host enables SSH), the same is one command that asks for the password:

```bash
cd ~/club && /opt/cpanel/ea-php84/root/usr/bin/php artisan admin:create <secretary@email> --name="<Full name>" --phone=<10 digits>
```

Then, in the console: **Settings** (contact, UPI ID, `sample_data` off), **Families** or **Data
import** for the real register, and one account per committee member with only the role they need.

## 10. Backups

- cPanel → **Backuply** (or Backup): include the home folder (`club/.env`, `club/storage/`) and the
  PostgreSQL database `gedemaitreeclub_app`, daily, kept for at least 14 days.
- Once a month, download one full backup to a computer the treasurer keeps, so the club does not
  depend on the host alone.

## 11. Going live on gedemaitreeclub.com

When the dev site is checked: the main domain shows the coming-soon page now (`landing/`).

1. Put `https://gedemaitreeclub.com` in `APP_URL` in `~/club/.env`.
2. cPanel → Domains → `gedemaitreeclub.com` → Document root `club/public`. The coming-soon page in
   `public_html` is then no longer shown (keep it there in case you need to switch back).
3. GitHub → Actions → Deploy → Run workflow (rebuilds the caches with the new address).
4. Razorpay webhook (when payments go live): `https://gedemaitreeclub.com/webhooks/razorpay`.
5. Cloudflare: SSL/TLS mode **Full (strict)** (the server has its own certificate from AutoSSL).

## Every day after that

- Merge a pull request into `main` → CI → the site updates itself in a few minutes.
- A change that only needs a fresh deploy (for example after editing `.env`): GitHub → Actions →
  Deploy → Run workflow.
- During a deploy the site shows "Back soon" for a few seconds. If a deploy fails after that point,
  the site **stays** in maintenance mode, so nobody uses a half-updated site: fix the cause and
  deploy again.
- Errors on the live site: `~/club/storage/logs/laravel-<date>.log` (File Manager).
