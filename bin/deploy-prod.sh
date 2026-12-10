#!/usr/bin/env bash
set -Eeuo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REMOTE_HOST="${REMOTE_HOST:-ovh-vps-rdg-new}"
REMOTE_IDENTITY_FILE="${REMOTE_IDENTITY_FILE:-}"
REMOTE_APP_DIR="${REMOTE_APP_DIR:-/var/www/rdg.oling.fr}"
HTTP_BASIC_AUTH="${HTTP_BASIC_AUTH:-}"
REMOTE_URLS=(
  "https://sigr.routesdeguadeloupe.fr/"
  "https://sigr.routesdeguadeloupe.fr/connexion"
  "https://sigr.routesdeguadeloupe.fr/donnees-cartes"
)

BRANCH="main"
COMMIT_MESSAGE=""
DRY_RUN=0
SKIP_COMMIT=0
SKIP_PUSH=0
SKIP_REMOTE=0

log() {
  printf '\n[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"
}

fail() {
  printf '\n[ERROR] %s\n' "$*" >&2
  exit 1
}

run() {
  printf '+ %s\n' "$*"
  if [[ "$DRY_RUN" -eq 0 ]]; then
    "$@"
  fi
}

check_http() {
  local url="$1"
  local curl_args=(-kfsSIL)
  if [[ -n "$HTTP_BASIC_AUTH" ]]; then
    curl_args+=(--user "$HTTP_BASIC_AUTH")
  fi
  curl "${curl_args[@]}" "$url" >/dev/null
}

usage() {
  cat <<'EOF'
Usage:
  bash bin/deploy-prod.sh -m "commit message"

Options:
  -m, --message       Commit message local git
  -b, --branch        Branch to push and deploy (default: main)
      --dry-run       Show commands without executing them
      --skip-commit   Skip git add/commit
      --skip-push     Skip git push
      --skip-remote   Skip remote deploy
  -h, --help          Show help
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    -m|--message)
      COMMIT_MESSAGE="${2:-}"
      shift 2
      ;;
    -b|--branch)
      BRANCH="${2:-}"
      shift 2
      ;;
    --dry-run)
      DRY_RUN=1
      shift
      ;;
    --skip-commit)
      SKIP_COMMIT=1
      shift
      ;;
    --skip-push)
      SKIP_PUSH=1
      shift
      ;;
    --skip-remote)
      SKIP_REMOTE=1
      shift
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      fail "Unknown option: $1"
      ;;
  esac
done

command -v git >/dev/null 2>&1 || fail "git missing"
command -v php >/dev/null 2>&1 || fail "php missing"
command -v curl >/dev/null 2>&1 || fail "curl missing"
command -v ssh >/dev/null 2>&1 || fail "ssh missing"
command -v tar >/dev/null 2>&1 || fail "tar missing"

SSH_ARGS=()
if [[ -n "$REMOTE_IDENTITY_FILE" ]]; then
  SSH_ARGS+=(-i "$REMOTE_IDENTITY_FILE")
fi

cd "$APP_DIR"

[[ -f composer.json ]] || fail "Run this script from the project repo"
[[ -x bin/console ]] || fail "bin/console missing"

CURRENT_BRANCH="$(git branch --show-current)"
[[ -n "$CURRENT_BRANCH" ]] || fail "Cannot detect current git branch"

if [[ "$CURRENT_BRANCH" != "$BRANCH" ]]; then
  fail "Current branch is '$CURRENT_BRANCH', expected '$BRANCH'"
fi

if [[ "$SKIP_COMMIT" -eq 0 && -z "$COMMIT_MESSAGE" ]]; then
  fail "Commit message required unless --skip-commit is used"
fi

log "Preflight"
run git status --short
run git fetch origin "$BRANCH"

if [[ "$DRY_RUN" -eq 0 ]]; then
  git merge-base --is-ancestor "origin/$BRANCH" HEAD || fail "origin/$BRANCH is not an ancestor of local HEAD. Rebase/merge first."
  if [[ "$SKIP_REMOTE" -eq 0 ]]; then
    for url in "${REMOTE_URLS[@]}"; do
      check_http "$url" || fail "Remote preflight failed for $url (configure HTTP_BASIC_AUTH when required)"
    done
  fi
fi

log "Local verification"
while IFS= read -r php_file; do
  [[ -n "$php_file" ]] || continue
  [[ -f "$php_file" ]] || continue
  run php -l "$php_file"
done < <(git status --porcelain | awk '{print $2}' | grep -E '\.php$' || true)
run php bin/console importmap:install --no-interaction
run php bin/console asset-map:compile --no-interaction

if [[ "$SKIP_COMMIT" -eq 0 ]]; then
  log "Git add / commit"
  run git add -A

  if [[ "$DRY_RUN" -eq 0 ]]; then
    git diff --cached --quiet && fail "Nothing staged to commit"
  fi

  run git commit -m "$COMMIT_MESSAGE"
fi

if [[ "$SKIP_PUSH" -eq 0 ]]; then
  log "Git push"
  run git push origin "$BRANCH"
fi

if [[ "$SKIP_REMOTE" -eq 0 ]]; then
  log "Remote deploy on $REMOTE_HOST"
  REMOTE_SCRIPT=$(cat <<EOF
set -Eeuo pipefail
APP_DIR="$REMOTE_APP_DIR"
BRANCH="$BRANCH"
cd "\$APP_DIR/current"

echo "[remote] pwd: \$(pwd)"
git status --short
git rev-parse --short HEAD

TS=\$(date -u +%Y%m%d%H%M%S)
PREVIOUS_COMMIT=\$(git rev-parse HEAD)
BACKUP_DIR=/root/pf_rde_backups
DB_BACKUP="\$BACKUP_DIR/pf_rde_pre_update_\$TS.dump"
FILES_BACKUP="\$BACKUP_DIR/pf_rde_files_pre_update_\$TS.tar.gz"

echo "[remote] Free space before backups:"
df -h "\$APP_DIR"
sudo install -d -m 700 "\$BACKUP_DIR"
sudo -u postgres pg_dump -Fc -f /tmp/pf_rde_pre_update_\$TS.dump pf_rde
sudo mv /tmp/pf_rde_pre_update_\$TS.dump "\$DB_BACKUP"
sudo chmod 600 "\$DB_BACKUP"
sudo pg_restore --list "\$DB_BACKUP" >/dev/null

PERSISTENT_PATHS=()
for path in .env.local .env.local.bak-* public/uploads var/uploads; do
  [[ -e "\$path" ]] && PERSISTENT_PATHS+=("\$path")
done
[[ "\${#PERSISTENT_PATHS[@]}" -gt 0 ]] || { echo "No persistent files found" >&2; exit 1; }
sudo tar -C "\$APP_DIR/current" -czf "\$FILES_BACKUP" "\${PERSISTENT_PATHS[@]}"
sudo chmod 600 "\$FILES_BACKUP"
sudo tar -tzf "\$FILES_BACKUP" >/dev/null

echo "[remote] Previous commit: \$PREVIOUS_COMMIT"
echo "[remote] Database backup: \$DB_BACKUP"
echo "[remote] Persistent files backup: \$FILES_BACKUP"

git fetch origin "\$BRANCH"
git reset --hard "origin/\$BRANCH"

composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
composer dump-autoload --optimize --no-interaction

sudo chown -R ubuntu:www-data .
sudo chmod -R g+rwX .
sudo chown -R www-data:www-data var

sudo -u www-data env APP_ENV=prod php bin/console doctrine:migrations:migrate --no-interaction
sudo -u www-data env APP_ENV=prod php bin/console importmap:install --no-interaction
sudo -u www-data env APP_ENV=prod php bin/console asset-map:compile --no-interaction
sudo -u www-data env APP_ENV=prod php bin/console cache:clear --no-warmup
sudo -u www-data env APP_ENV=prod php bin/console cache:warmup

PHP_BIN=\$(command -v php)
FLOCK_BIN=\$(command -v flock)
CRON_FILE=/etc/cron.d/pf-rde-mail-outbox
printf '%s\n' "* * * * * www-data cd \$APP_DIR/current && \$FLOCK_BIN -n \$APP_DIR/current/var/mail-outbox.lock \$PHP_BIN bin/console app:mail:process --env=prod --no-debug --limit=50 >> \$APP_DIR/current/var/log/mail-outbox-cron.log 2>&1" | sudo tee "\$CRON_FILE" >/dev/null
sudo chown root:root "\$CRON_FILE"
sudo chmod 644 "\$CRON_FILE"
sudo systemctl is-active --quiet cron
sudo -u www-data env APP_ENV=prod php bin/console help app:mail:process >/dev/null

sudo systemctl reload apache2
EOF
)

  printf '+ ssh %s %q\n' "$REMOTE_HOST" "$REMOTE_SCRIPT"
  if [[ "$DRY_RUN" -eq 0 ]]; then
    ssh "${SSH_ARGS[@]}" "$REMOTE_HOST" "$REMOTE_SCRIPT"
  fi

  log "HTTP checks"
  for url in "${REMOTE_URLS[@]}"; do
    printf '+ HTTP check %s\n' "$url"
    if [[ "$DRY_RUN" -eq 0 ]]; then
      check_http "$url"
    fi
  done
fi

log "Done"
