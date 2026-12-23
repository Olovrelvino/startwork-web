#!/usr/bin/env bash
# Deploy script for the production VPS. Run from the project root:
#   bash scripts/deploy.sh
set -euo pipefail

cd "$(dirname "$0")/.."

# Read DB credentials straight from .env so this never drifts out of sync with it.
DB_CONNECTION=$(grep -m1 '^DB_CONNECTION=' .env | cut -d= -f2-)
BACKUP_DIR="storage/backups"
mkdir -p "$BACKUP_DIR"

if [ "$DB_CONNECTION" = "mysql" ]; then
    DB_DATABASE=$(grep -m1 '^DB_DATABASE=' .env | cut -d= -f2-)
    DB_USERNAME=$(grep -m1 '^DB_USERNAME=' .env | cut -d= -f2-)
    DB_PASSWORD=$(grep -m1 '^DB_PASSWORD=' .env | cut -d= -f2-)
    DB_HOST=$(grep -m1 '^DB_HOST=' .env | cut -d= -f2-)
    BACKUP_FILE="$BACKUP_DIR/backup_$(date +%Y%m%d_%H%M%S).sql"
    echo "Backing up database to $BACKUP_FILE ..."
    MYSQL_PWD="$DB_PASSWORD" mysqldump --no-defaults --no-tablespaces -h "${DB_HOST:-127.0.0.1}" -u "$DB_USERNAME" "$DB_DATABASE" > "$BACKUP_FILE"
    gzip "$BACKUP_FILE"
    echo "Backup saved: $BACKUP_FILE.gz"
else
    echo "DB_CONNECTION is '$DB_CONNECTION', not mysql — skipping automatic backup. Back it up manually before continuing."
fi

echo "Pulling latest code..."
git pull origin main

echo "Installing dependencies..."
composer install --no-dev --optimize-autoloader
npm ci
npm run build

echo "Running migrations..."
php artisan migrate --force

echo "Refreshing caches..."
php artisan optimize:clear
php artisan optimize
php artisan queue:restart

echo "Deploy done. Last backup: ${BACKUP_FILE:-none}"
