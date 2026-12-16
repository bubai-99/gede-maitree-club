#!/bin/bash
#
# Puts a release on the cPanel server. Run by cPanel (.cpanel.yml) after it pulls the `deploy`
# branch, which GitHub Actions builds (.github/workflows/deploy.yml): that branch already holds
# vendor/ and public/build/, so the server needs neither Composer nor Node.
#
#   ~/repositories/gede-maitree-club-dev   cPanel's copy of the deploy-dev branch (do not edit there)
#   ~/club                                 the dev app; dev.gedemaitreeclub.com serves ~/club/public
#   ~/club-live                            the live app (later), from the deploy branch
#   .env and storage/ in each              kept between releases (settings, uploads, logs)
#
# See docs/deploy-cpanel.md.
set -euo pipefail

SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
# The workflow writes the app folder into the release: "club" (dev site) or "club-live" (live site).
FOLDER=""
if [ -f "$SRC/.deploy-folder" ]; then FOLDER="$(tr -cd 'a-z0-9-' < "$SRC/.deploy-folder")"; fi
APP="${DEPLOYPATH:-$HOME/${FOLDER:-club}}"
PHP="${PHP:-/opt/cpanel/ea-php84/root/usr/bin/php}"
WAS_UP=0

log() { echo "[deploy $(date '+%F %T')] $*"; }
fail() { log "FAILED: $*"; exit 1; }
# The host's PHP 8.4 has session.gc_divisor=0, which prints a startup warning on every run; PHP
# then writes an `error_log` file into the current folder. In cPanel's repository folder that
# untracked file makes the working tree "dirty", and cPanel refuses every later deploy.
runphp() { "$PHP" -d session.gc_divisor=100 "$@"; }
artisan() { (cd "$APP" && runphp artisan "$@"); }
cleanup() { rm -f "$SRC/error_log"; }
trap cleanup EXIT
cleanup

on_error() {
    # The new code is in place but a step failed: stay in maintenance mode rather than serve a
    # half-migrated site. Fix the cause and deploy again (or run `artisan up` by hand).
    if [ "$WAS_UP" = 1 ]; then
        log "The site stays in maintenance mode until the next successful deploy."
    fi
}
trap on_error ERR

log "Release $(cat "$SRC/RELEASE" 2>/dev/null || echo unknown) -> $APP"

# 1. The server's PHP must be 8.4 with every extension the app uses.
[ -x "$PHP" ] || fail "no PHP at $PHP (cPanel → MultiPHP Manager: is PHP 8.4 (ea-php84) installed?)"
runphp -r 'exit(version_compare(PHP_VERSION, "8.4.0", "<") ? 1 : 0);' || fail "$PHP is not PHP 8.4"
missing=$(runphp -r 'echo implode(" ", array_filter(["pdo_pgsql", "intl", "mbstring", "gd", "exif", "zip", "fileinfo", "openssl", "curl"], fn ($e) => ! extension_loaded($e)));')
[ -z "$missing" ] || fail "PHP 8.4 is missing these extensions: $missing (ask the host to enable them for ea-php84)"

# 2. Maintenance mode while files change (not on the very first deploy: nothing runs yet).
mkdir -p "$APP"
if [ -f "$APP/artisan" ] && [ -f "$APP/.env" ]; then
    artisan down --retry=15 >/dev/null && WAS_UP=1 && log "Maintenance mode on"
fi

# 3. Copy the release. .env, storage/ and the public/storage link belong to the server and are kept.
rsync -a --delete \
    --exclude=/.git --exclude=/.cpanel.yml --exclude=/.deploy-folder --exclude=/.env --exclude=/storage/ --exclude=/public/storage \
    --exclude=/error_log \
    "$SRC"/ "$APP"/
# rsync gives the app folder the repository folder's 0700, which locks the web server out (404 on
# every page). 0711: the web server may pass through to public/ but cannot list the folder.
chmod 711 "$APP"
mkdir -p "$APP"/storage/app/public "$APP"/storage/app/private \
         "$APP"/storage/framework/cache/data "$APP"/storage/framework/sessions "$APP"/storage/framework/views \
         "$APP"/storage/logs "$APP"/bootstrap/cache
ln -sfn "$APP/storage/app/public" "$APP/public/storage"
chmod -R u+rwX "$APP/storage" "$APP/bootstrap/cache"
log "Files copied"

if [ ! -f "$APP/.env" ]; then
    fail "$APP/.env does not exist yet. Create it from $APP/.env.example (docs/deploy-cpanel.md, step 4), then deploy again."
fi

# Keys the server makes for itself on the first deploy, so nobody has to copy secrets around.
# Existing keys are never replaced (a new APP_KEY would sign everybody out and lose encrypted data).
chmod 600 "$APP/.env"
if ! grep -qE '^APP_KEY=base64:.+' "$APP/.env"; then
    grep -q '^APP_KEY=' "$APP/.env" || echo 'APP_KEY=' >> "$APP/.env"
    artisan key:generate --force --no-interaction >/dev/null
    log "APP_KEY made on the server"
fi
artisan push:keys --write --no-interaction

# 4. Database: tables, then roles and permissions from the code (safe every time).
artisan migrate --force --no-interaction
artisan db:seed --class=RoleSeeder --force --no-interaction
# The three books and the fee plans only once: later the committee may change the fees.
if [ ! -f "$APP/storage/app/.books-seeded" ]; then
    artisan db:seed --class=BookSeeder --force --no-interaction
    touch "$APP/storage/app/.books-seeded"
    log "Books and fee plans created"
fi

# 5. Caches for speed (config, routes, views, events).
artisan optimize:clear >/dev/null
artisan optimize >/dev/null
log "Caches rebuilt"

# 6. Open again.
artisan up >/dev/null
log "Done: the site is up"
