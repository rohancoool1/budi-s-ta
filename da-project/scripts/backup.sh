#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
umask 077
stamp=$(date -u +%Y%m%dT%H%M%SZ)
destination="backups/$stamp"
mkdir -p "$destination"
# No password is placed in the command line or printed to the terminal.
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump -u "$MYSQL_USER" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE"' | gzip > "$destination/database.sql.gz"
docker compose run --rm -T --no-deps --entrypoint tar web -C /var/www/html/storage -czf - app > "$destination/uploads.tar.gz"
cp .env "$destination/production.env"
chmod 600 "$destination"/*
printf 'Backup selesai: %s\n' "$destination"
echo 'Salin backup ke tempat lain; production.env mengandung key dan kredensial.'
