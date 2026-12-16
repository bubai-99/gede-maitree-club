# Deploying to cPanel (shared hosting)

How the club's sites run on its cPanel hosting, and how a merge reaches them by itself.
Steps 1 to 9 set up the **dev site** once; after that every deploy is automatic. Step 11 adds the
live site the same way when the club is ready.

## Branches and sites

| Branch | Site | Release branch | App folder | GitHub environment |
|---|---|---|---|---|
| `develop` | https://dev.gedemaitreeclub.com | `deploy-dev` | `~/club` | `dev` |
| `main` | https://gedemaitreeclub.com (later) | `deploy` | `~/club-live` | `production` |

Work goes: feature branch → pull request into **`develop`** → the dev site updates → check it →
pull request from `develop` into **`main`** → the live site updates. `main` deploys only once
the repository variable `PRODUCTION_ENABLED` is `true` (step 11), so nothing reaches the live
domain before it is set up.

## How it works

```
merge into develop ─► CI (tests, Pint, Larastan) ─► Deploy workflow (GitHub Actions)
                                                      │ composer install --no-dev, npm run build
                                                      │ commit the release to `deploy-dev`
                                                      ▼
                   cPanel API: pull `deploy-dev` ─► .cpanel.yml ─► deploy/cpanel-deploy.sh
                                                                     copy to ~/club, migrate,
                                                                     roles, caches, site up
```

- The server needs **no SSH, Composer or Node**: the release branch already holds `vendor/` and
  `public/build/`.
- If CI fails, nothing is deployed. The deploy is the last job of the CI run itself
  (`.github/workflows/ci.yml` → `deploy`, which calls `deploy.yml`), so it always uses the
  workflow files of the branch being deployed.
- `.env` and `storage/` (settings, uploads, logs) in each app folder belong to the server and are
  never overwritten.

| On the server (dev site) | What it is |
|---|---|
| `~/repositories/gede-maitree-club-dev` | cPanel's copy of the `deploy-dev` branch. Never edit files here. |
| `~/club` | The running dev app |
| `~/club/public` | Document root of `dev.gedemaitreeclub.com` (already set) |
| `~/club/.env` | The dev site's settings (step 4) |
| `~/club/storage/logs/` | The app's error logs |

The account (checked 15 Dec 2026): user `gedemaitreeclub`, server `s13429.bom1.stableserver.net`,
PHP 8.4 available as `ea-php84`, PostgreSQL 13.23 (the full test suite passes on 13), domains behind
Cloudflare. `dev.gedemaitreeclub.com` exists with document root `club/public` and PHP 8.4.

## 1. PHP 8.4 for the domain

Already done for `dev.gedemaitreeclub.com`. For another domain: cPanel → **MultiPHP Manager** →
tick the domain → **PHP 8.4 (ea-php84)** → Apply.

The deploy checks that PHP 8.4 has `pdo_pgsql`, `intl`, `mbstring`, `gd`, `exif`, `zip`,
`fileinfo`, `openssl` and `curl`, and stops with the names of any that are missing. Missing
extensions are added by the host (support ticket: "please enable … for ea-php84").

## 2. The database

cPanel → **PostgreSQL Database Wizard**:

1. Database: `dev` → becomes `gedemaitreeclub_dev`.
2. User: `devuser` → becomes `gedemaitreeclub_devuser`, with a long generated password (save it for
   step 4). cPanel does not allow a PostgreSQL user with the same name as a database.
3. Give the user **all privileges** on the database.

The dev site has its own database, so testing there never touches the live site's data. The empty
`gedemaitreeclub_test` database made while checking the PostgreSQL version can be deleted.

## 3. The first release and the Git repository

1. A push to `develop` builds the first release: CI runs, then **Deploy** creates the `deploy-dev`
   branch. It ends with a notice that cPanel was not told yet, which is expected until step 6.
   (Or: GitHub → Actions → Deploy → Run workflow → branch `develop`.)
2. cPanel → **Git Version Control** → **Create**:
   - Clone a repository: on
   - Clone URL: `https://github.com/bubai-99/gede-maitree-club.git` (public, no key needed)
   - Repository path: `repositories/gede-maitree-club-dev`
   - Repository name: `gede-maitree-club-dev`
3. Open the repository (**Manage**) → **Checked-out branch**: `deploy-dev` → **Update**.

## 4. The settings file `~/club/.env`

cPanel → **File Manager** → home folder → open the folder `club` (cPanel made it with the domain)
→ new file `.env` (turn on *Settings → Show hidden files*). Paste this and fill in the `<…>` parts.

Leave `APP_KEY` and the two `VAPID_…_KEY` lines **empty**: the first deploy makes them on the
server and writes them into this file, so no secret key is ever copied from one place to another.
The deploy also sets the file's permissions to `600` (only your account can read it).

```dotenv
APP_NAME="Gede Maitree Club"
APP_ENV=production
APP_KEY=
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
DB_DATABASE=gedemaitreeclub_dev
DB_USERNAME=gedemaitreeclub_devuser
DB_PASSWORD='<from step 2>'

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

# Email through the server's own mail system: no mailbox or password needed
MAIL_MAILER=sendmail
MAIL_FROM_ADDRESS="no-reply@gedemaitreeclub.com"
MAIL_FROM_NAME="Gede Maitree Club"

VAPID_PUBLIC_KEY=
VAPID_PRIVATE_KEY=
VAPID_SUBJECT="mailto:no-reply@gedemaitreeclub.com"

OTP_DRIVER=log
CLUB_UPI_ID=<club>@<bank>
CLUB_UPI_NAME="Gede Maitree Club"
# Razorpay: leave blank until the club's account is approved (README → Setting up Razorpay)
RAZORPAY_KEY_ID=
RAZORPAY_KEY_SECRET=
RAZORPAY_WEBHOOK_SECRET=
```

- `MAIL_MAILER=sendmail` sends through cPanel's own mail server. While the domain's DNS (at
  Cloudflare) has no SPF/DKIM records for this server, Gmail may put these emails in **spam**: look
  there for the password link in step 9. cPanel → **Email Deliverability** shows the records to add
  at Cloudflare. For the live site, a real mailbox over SMTP (`MAIL_MAILER=smtp`, `MAIL_HOST`,
  `MAIL_PORT=465`, `MAIL_USERNAME`, `MAIL_PASSWORD`) is the more reliable choice.
- Keep the password in **single quotes**: cPanel's generated passwords contain symbols such as `#`
  or `$`, which `.env` would otherwise read as a comment or a variable.
- Once the first deploy has run, do not save `.env` from an editor tab that was opened **before**
  it: that tab still shows the empty `APP_KEY` and VAPID lines and would wipe the server's keys.
- `DB_HOST=localhost` uses the server's own PostgreSQL. If the first deploy says it cannot connect,
  try `DB_HOST=/var/run/postgresql`.
- `QUEUE_IN_SCHEDULER=true`: shared hosting cannot keep a queue worker running, so the cron job
  (step 8) sends queued notifications every minute.
- `TRUSTED_PROXIES=cloudflare`: the domain is behind Cloudflare, so without it every visitor
  would look like one Cloudflare address to the login lockouts and rate limits.
- Never put real member data, keys or passwords anywhere else (not in Git, not in chat).

## 5. Point the domain at `~/club/public`

Already done: `dev.gedemaitreeclub.com` was created with document root `club/public`. For another
domain: cPanel → **Domains** → the domain → **Manage** → Document root → Update.

Only `public/` is served, so `.env`, `storage/` and the code cannot be downloaded.

## 6. Let GitHub tell cPanel to deploy

1. cPanel → **Manage API Tokens** → **Create**: name `github-deploy`, no expiry date (or one year,
   then renew). Copy the token: cPanel shows it only once.
2. GitHub → repository → **Settings → Environments** → `dev` (the first deploy made it; otherwise
   **New environment** `dev`):

   | Where | Name | Value |
   |---|---|---|
   | Environment variables | `CPANEL_HOST` | `s13429.bom1.stableserver.net` |
   | Environment variables | `CPANEL_USER` | `gedemaitreeclub` |
   | Environment variables | `CPANEL_REPO_ROOT` | `/home/gedemaitreeclub/repositories/gede-maitree-club-dev` |
   | **Environment secrets** | `CPANEL_TOKEN` | the token |

   Only the token is secret. Everything belongs to the `dev` environment, so a deploy of `develop`
   can only ever reach the dev site's repository. The live site gets its own `production`
   environment (step 11).

`CPANEL_HOST` is the server's own name, not the IP and not the domain: its certificate matches,
and the domain goes through Cloudflare, which does not pass port 2083.

The token can do anything in the cPanel account, so keep it only in GitHub's secrets. If it ever
leaks, delete it in Manage API Tokens and make a new one.

## 7. The first deploy

GitHub → **Actions** → **Deploy** → **Run workflow** → branch `develop`. The last step waits for
cPanel and reports "Deployed". On the first run the script creates the tables, the roles, the three
books and the fee plans. It loads **no sample data**: the site starts empty.

If it fails, the error is in the deploy log: cPanel → Git Version Control → Manage → **Pull or
Deploy** (latest deployment), or `~/.cpanel/logs/` in File Manager.

## 8. Cron: the scheduler

cPanel → **Cron Jobs** → Common settings: *Once Per Minute* → Command:

```
test -f $HOME/club/artisan -a -f $HOME/club/.env && cd $HOME/club && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

The `test -f …` part keeps it quiet until the first deploy has put the app and `.env` in place.
(This cron job is already set up for the dev site.)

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

- cPanel → **Backuply** (or Backup): include the home folder (`club*/.env`, `club*/storage/`) and the
  PostgreSQL databases, daily, kept for at least 14 days. Once the live site runs, its database
  (`gedemaitreeclub_live`) is the one that matters most.
- Once a month, download one full backup to a computer the treasurer keeps, so the club does not
  depend on the host alone.

## 11. Going live on gedemaitreeclub.com

The main domain shows the coming-soon page now (`landing/`). When the dev site is checked, the live
site is set up beside it, the same way, with its own folder, database and secrets:

| | Dev site | Live site |
|---|---|---|
| Branch → release branch | `develop` → `deploy-dev` | `main` → `deploy` |
| App folder / document root | `~/club` / `club/public` | `~/club-live` / `club-live/public` |
| Database / user | `gedemaitreeclub_dev` / `gedemaitreeclub_devuser` | `gedemaitreeclub_live` / `gedemaitreeclub_liveuser` |
| cPanel Git repository | `repositories/gede-maitree-club-dev` | `repositories/gede-maitree-club-live` |
| GitHub environment | `dev` | `production` |

1. Database `live` and user `liveuser` (step 2).
2. Create the folder `club-live` and its `.env` (step 4) with `APP_URL=https://gedemaitreeclub.com`,
   the live database, and `APP_KEY` and the VAPID keys left empty: the first deploy makes new ones
   for the live site.
3. GitHub → Settings → Secrets and variables → Actions → **Variables** → `PRODUCTION_ENABLED` =
   `true`, then merge `develop` into `main` (or Actions → Deploy → Run workflow → `main`). This
   creates the `deploy` branch.
4. cPanel Git repository `gede-maitree-club-live` on branch `deploy` (step 3), and the
   `production` environment's four secrets with `CPANEL_REPO_ROOT` =
   `/home/gedemaitreeclub/repositories/gede-maitree-club-live` (step 6). Deploy `main` again.
5. A second scheduler cron job for `$HOME/club-live` (step 8), and the first Admin there (step 9).
6. Only now: cPanel → Domains → `gedemaitreeclub.com` → Document root `club-live/public`. The
   coming-soon page in `public_html` is then no longer shown (keep it in case you need to switch
   back).
7. Razorpay webhook (when payments go live): `https://gedemaitreeclub.com/webhooks/razorpay`.
8. Cloudflare: SSL/TLS mode **Full (strict)** (the server has its own certificate from AutoSSL).

## Every day after that

- Merge a pull request into `develop` → CI → the dev site updates itself in a few minutes.
- When the dev site looks right: pull request from `develop` into `main` → the live site updates.
- A change that only needs a fresh deploy (for example after editing `.env`): GitHub → Actions →
  Deploy → Run workflow → the branch.
- During a deploy the site shows "Back soon" for a few seconds. If a deploy fails after that point,
  the site **stays** in maintenance mode, so nobody uses a half-updated site: fix the cause and
  deploy again.
- Errors: `~/club/storage/logs/` (dev) or `~/club-live/storage/logs/` (live), in File Manager.

## Troubleshooting (all met on the first dev deploy, 16 Dec 2026)

| What you see | Why | Fix |
|---|---|---|
| Deploy log: `password authentication failed for user …` | `.env` read the password wrongly (a `#` or `$` in it) | Put it in single quotes: `DB_PASSWORD='…'` |
| GitHub: "cPanel will not deploy …" or "started no deployment" | cPanel deploys only a clean repository folder: an `error_log` (or any file not in Git) in `~/repositories/…` blocks it | Delete that file in File Manager, run Deploy again. The deploy script now runs PHP so that no `error_log` is written there. |
| Every page is a plain `404 Not Found` from the server | The app folder is `0700`, so the web server cannot reach `public/` | The deploy sets it to `0711`; by hand: File Manager → `club` → Permissions → `711` |
| A merge into `develop` passes CI but the server never updates ("secrets … not set" from a run listed under `main`) | An old Deploy workflow started by `workflow_run`: GitHub runs those from `main`'s copy of the file | Fixed: the deploy is now a job of CI. Until `main` has this version too, its old copy may still start a harmless extra run |
| The site signs everybody out after a deploy | `APP_KEY` changed (an old `.env` editor tab was saved over the server's keys) | Never save `.env` from a tab opened before the first deploy; reopen it first |
