#!/usr/bin/env bash
# Pull deploy for cPanel (the host's firewall does not let GitHub connect in, but the server can reach GitHub).
# Cron runs this every 2 minutes on the server:
#   */2 * * * * bash /home/incsi/inc-si-deploy/repo/bin/deploy-pull.sh
# When origin/main has a new commit it: checks out the commit, installs Composer packages, lints PHP with the server's
# PHP, copies the project into public_html (never touching config/env.php, storage/, public/uploads/, public/cache/,
# .well-known, PHP settings files or anything that is not part of the project), keeps cPanel's PHP handler block in
# .htaccess, backs up the database when migrations are pending, runs them, makes missing image sizes for srcset
# (bin/image-variants.php) and checks https://inc.si/.
# Log: ~/inc-si-deploy/deploy.log. Deploy again by hand: bash ~/inc-si-deploy/repo/bin/deploy-pull.sh --force
#
# Everything runs inside main(): bash reads the whole function before running it, so updating this file during a
# deploy (it lives in the checkout) is safe.

main() {
    set -euo pipefail
    local base="$HOME/inc-si-deploy"
    local repo="$base/repo"
    local deploy_path="${DEPLOY_PATH:-$HOME/public_html}"
    local php="${PHP_BIN:-/opt/alt/php85/usr/bin/php}"
    local branch="main"
    local site="${SITE_URL:-https://inc.si}"

    exec 9>"$base/.lock"
    flock -n 9 || exit 0   # a deploy is still running

    cd "$repo"
    git fetch -q origin "$branch"
    local new cur
    new=$(git rev-parse "origin/$branch")
    cur=$(cat "$base/deployed" 2>/dev/null || echo none)
    if [ "${1:-}" != "--force" ]; then
        [ "$new" = "$cur" ] && exit 0
        # a commit that failed is not retried every 2 minutes: push a fix, or run with --force
        [ "$new" = "$(cat "$base/failed" 2>/dev/null)" ] && exit 0
    fi
    echo "$new" > "$base/failed"   # cleared at the end when everything worked

    log "Deploying $(git log -1 --format='%h %s' "$new") (was ${cur:0:7})"
    git reset -q --hard "$new"
    git clean -qfdx -e /vendor/

    "$php" "$base/composer.phar" install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress -q --working-dir="$repo"

    local bad
    bad=$(find bin config public src templates database -name '*.php' -print0 | xargs -0 -n 50 "$php" -l 2>&1 | grep -v '^No syntax errors' || true)
    if [ -n "$bad" ]; then
        log "ABORTED: PHP errors, nothing was changed on the site:"; log "$bad"
        exit 1
    fi

    local handler="$base/cpanel-handler"
    if [ -f "$deploy_path/.htaccess" ]; then
        sed -n '/^# php -- BEGIN cPanel-generated handler/,/^# php -- END cPanel-generated handler/p' "$deploy_path/.htaccess" > "$handler" || true
    fi

    rsync -a --delete \
        --filter='P /*' \
        --exclude='/.git/' --exclude='/.github/' --exclude='/.ddev/' --exclude='/docs/' \
        --exclude='/.gitignore' --exclude='/README*' \
        --exclude='/config/env.php' \
        --include='/storage/' --include='/storage/.htaccess' --exclude='/storage/*' \
        --include='/public/uploads/' --include='/public/uploads/.htaccess' \
        --include='/public/uploads/originals/' --include='/public/uploads/originals/.htaccess' \
        --exclude='/public/uploads/originals/*' --exclude='/public/uploads/*' \
        --include='/public/cache/' --include='/public/cache/.htaccess' --exclude='/public/cache/*' \
        --exclude='/public/assets/data/market/*.json' \
        --exclude='error_log' --exclude='.user.ini' --exclude='php.ini' \
        "$repo/" "$deploy_path/"

    if [ -s "$handler" ] && ! grep -q '^# php -- BEGIN cPanel-generated handler' "$deploy_path/.htaccess"; then
        { echo; cat "$handler"; } >> "$deploy_path/.htaccess"
    fi
    mkdir -p "$deploy_path/storage" "$deploy_path/public/uploads" "$deploy_path/public/cache/pages"

    if [ -f "$deploy_path/config/env.php" ]; then
        local pending
        pending=$(cd "$deploy_path" && "$php" bin/migrate.php --pending)
        if [ -n "$pending" ]; then
            log "Pending migrations: $(echo "$pending" | tr '\n' ' ')"
            (cd "$deploy_path" && "$php" bin/db-backup.php before-deploy) | while read -r l; do log "$l"; done
            (cd "$deploy_path" && "$php" bin/migrate.php) | while read -r l; do log "$l"; done
        fi
    else
        log "config/env.php missing: database not touched"
    fi

    if [ -f "$deploy_path/config/env.php" ]; then
        if ! (cd "$deploy_path" && "$php" bin/image-variants.php --quiet) > "$base/variants.out" 2>&1; then
            log "Image sizes failed (the site still works):"
        fi
        while read -r l; do log "$l"; done < "$base/variants.out"
        rm -f "$base/variants.out"
    fi

    echo "$new" > "$base/deployed"
    rm -f "$base/failed"
    local code
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$site/" || echo 000)
    if [ "$code" = 200 ]; then
        log "Done: $site/ -> 200"
    else
        log "WARNING: deployed, but $site/ answers $code. Check the site; roll back with git revert + push."
    fi
}

log() { printf '%s %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }

mkdir -p "$HOME/inc-si-deploy"
# main runs as a background job and we wait for it: called as `main || ...` bash would switch off `set -e` inside it,
# and a failed step (e.g. the database backup) would not stop the deploy.
main "$@" >> "$HOME/inc-si-deploy/deploy.log" 2>&1 &
if ! wait $!; then
    log "FAILED: stopped at the step above; the site keeps what was copied before it (migrations run only after a backup)" >> "$HOME/inc-si-deploy/deploy.log"
    exit 1
fi
