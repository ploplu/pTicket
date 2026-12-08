#!/usr/bin/env bash
# Prepares the ticket system on Linux: checks PHP, installs dependencies,
# fixes permissions and registers the every-minute scheduler cron job.
#
# Usage: sudo ./setup/install-linux.sh [--web-user www-data] [--php /usr/bin/php] [--skip-cron]
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WEB_USER="www-data"
PHP_BIN="$(command -v php || true)"
SKIP_CRON=0

while [[ $# -gt 0 ]]; do
    case "$1" in
        --web-user) WEB_USER="$2"; shift 2 ;;
        --php) PHP_BIN="$2"; shift 2 ;;
        --skip-cron) SKIP_CRON=1; shift ;;
        -h|--help) sed -n '2,6p' "$0"; exit 0 ;;
        *) echo "Unknown option: $1" >&2; exit 1 ;;
    esac
done

info() { printf '\033[1;34m==>\033[0m %s\n' "$*"; }
fail() { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

[[ -x "$PHP_BIN" ]] || fail "PHP not found. Install PHP 8.2+ or pass --php /path/to/php."

info "Checking PHP"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || fail "PHP 8.2 or newer is required."

missing=()
for ext in pdo openssl mbstring intl gd zip fileinfo curl tokenizer xml ctype; do
    "$PHP_BIN" -r "exit(extension_loaded('$ext') ? 0 : 1);" || missing+=("$ext")
done
"$PHP_BIN" -r 'exit(extension_loaded("pdo_sqlite") || extension_loaded("pdo_mysql") ? 0 : 1);' || missing+=("pdo_sqlite or pdo_mysql")
[[ ${#missing[@]} -eq 0 ]] || fail "Missing PHP extensions: ${missing[*]} (e.g. apt install php8.2-intl php8.2-zip ...)"

id "$WEB_USER" >/dev/null 2>&1 || fail "Web server user '$WEB_USER' does not exist. Use --web-user."

COMPOSER="$(command -v composer || true)"
[[ -n "$COMPOSER" ]] || fail "Composer not found. See https://getcomposer.org/download/"

cd "$APP_DIR"

info "Installing PHP dependencies"
"$PHP_BIN" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction

if [[ ! -f .env ]]; then
    info "Creating .env"
    cp .env.example .env
fi

if ! grep -qE '^APP_KEY=.+' .env; then
    info "Generating application key"
    "$PHP_BIN" artisan key:generate --force
fi

info "Setting permissions for $WEB_USER"
chown -R "$WEB_USER":"$WEB_USER" storage bootstrap/cache database
chown "$WEB_USER":"$WEB_USER" .env
chmod -R ug+rwX storage bootstrap/cache database
chmod 640 .env

if [[ $SKIP_CRON -eq 0 ]]; then
    info "Registering scheduler in /etc/cron.d/ticket-system"
    cat > /etc/cron.d/ticket-system <<CRON
# Ticket system scheduler (mail fetching, queued jobs, backups)
* * * * * $WEB_USER cd $APP_DIR && $PHP_BIN artisan schedule:run >> /dev/null 2>&1
CRON
    chmod 644 /etc/cron.d/ticket-system
fi

cat <<DONE

Setup complete. Next steps:
  1. Point your web server document root at: $APP_DIR/public
     Examples: setup/nginx.conf.example, setup/apache.conf.example
  2. Install a TLS certificate (e.g. certbot) - HTTPS is enforced after installation.
  3. Open https://your-host/install in a browser, or run:
       sudo -u $WEB_USER $PHP_BIN artisan ticket:install
DONE
