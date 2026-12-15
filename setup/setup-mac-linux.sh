#!/usr/bin/env bash
# macOS / Linux: install PHP + Composer (php.new), then create hrms-laravel connected to your existing MySQL DB.
# Usage: bash setup/setup-mac-linux.sh [php_version] [db_name] [db_user] [db_pass]
#   e.g. bash setup/setup-mac-linux.sh 8.4 hrms_db root ""
set -euo pipefail

PHP_VERSION="${1:-8.4}"
DB_NAME="${2:-hrms_db}"
DB_USER="${3:-root}"
DB_PASS="${4:-}"

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
APP="$ROOT/hrms-laravel"
JAVA="$ROOT/hrms-java"

case "$(uname -s)" in
  Darwin) OS=mac ;;
  *)      OS=linux ;;
esac

if ! command -v php >/dev/null || ! command -v composer >/dev/null; then
  echo "Installing PHP $PHP_VERSION + Composer via php.new ..."
  /bin/bash -c "$(curl -fsSL https://php.new/install/$OS/$PHP_VERSION)"
  echo "Installed. Open a NEW terminal and run this script again to create the project."
  exit 0
fi

php -v | head -1
composer --version | head -1

if [ -d "$APP" ]; then
  echo "hrms-laravel already exists; remove it first for a fresh project."; exit 1
fi

composer create-project laravel/laravel "$APP" --prefer-dist

ENV="$APP/.env"
set_env () {
  local key="$1" val="$2"
  if grep -qE "^[[:space:]]*#?[[:space:]]*$key=" "$ENV"; then
    sed -i.bak -E "s|^[[:space:]]*#?[[:space:]]*$key=.*$|$key=$val|" "$ENV"
  else
    echo "$key=$val" >> "$ENV"
  fi
}
set_env APP_NAME '"HRMS"'
set_env APP_TIMEZONE "Asia/Kuala_Lumpur"
set_env DB_CONNECTION mysql
set_env DB_HOST 127.0.0.1
set_env DB_PORT 3306
set_env DB_DATABASE "$DB_NAME"
set_env DB_USERNAME "$DB_USER"
set_env DB_PASSWORD "$DB_PASS"
set_env SESSION_DRIVER file
set_env CACHE_STORE file
set_env QUEUE_CONNECTION sync
rm -f "$ENV.bak"

sed -i.bak -E "s|'timezone' => 'UTC'|'timezone' => env('APP_TIMEZONE', 'UTC')|" "$APP/config/app.php" && rm -f "$APP/config/app.php.bak"

for web in "$JAVA/src/main/webapp" "$JAVA/WebContent" "$JAVA/web" "$JAVA/WebRoot" "$JAVA/webapp"; do
  [ -d "$web" ] || continue
  for f in css js images img assets fonts vendor plugins uploads; do
    if [ -d "$web/$f" ]; then cp -R "$web/$f" "$APP/public/"; echo "Copied $web/$f -> public/$f"; fi
  done
done

(cd "$APP" && php artisan config:clear >/dev/null && php artisan db:show) || \
  echo "Could not connect to MySQL; check hrms-laravel/.env"

echo
echo "Done. Start with: cd hrms-laravel && php artisan serve  ->  http://localhost:8000"
