#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -f .env ]] || { echo 'Jalankan bash scripts/setup.sh lalu edit .env.' >&2; exit 1; }
command -v flock >/dev/null || { echo 'Pasang util-linux (flock).' >&2; exit 1; }
exec 9>.deploy.lock
flock -n 9 || { echo 'Deployment lain sedang berjalan.' >&2; exit 1; }
docker compose version >/dev/null
docker compose config --quiet
# Building is done while the old application can still serve requests.
docker compose build --pull web nginx
docker compose run --rm --no-deps --entrypoint php web /opt/homcuts/preflight.php
docker compose run --rm --no-deps nginx nginx -t
docker compose run --rm --no-deps edge caddy validate --config /etc/caddy/Caddyfile --adapter caddyfile

trap 'echo "Deploy gagal. Periksa docker compose logs. Jika maintenance aktif, jangan jalankan artisan up sebelum penyebab kegagalan diperbaiki." >&2' ERR
docker compose run --rm --no-deps --user root --entrypoint homcuts-init-storage web
docker compose up -d --wait --wait-timeout 300 db
if [[ -n "$(docker compose ps --status running -q web)" ]]; then
    docker compose exec -T web php artisan down --retry=60
    docker compose stop scheduler
    echo 'Membuat backup sebelum migrasi...'
    bash scripts/backup.sh
fi
# Migrations run once per deployment, never on every FPM/scheduler restart.
docker compose run --rm --no-deps web php artisan migrate --force
docker compose run --rm --no-deps web php artisan homcuts:admin
# Do not invoke DatabaseSeeder: it overwrites catalogue/settings with sample data.
docker compose up -d --no-deps --force-recreate --wait --wait-timeout 180 web
# /up stays available even in maintenance mode.
docker compose up -d --no-deps --force-recreate --wait --wait-timeout 180 nginx
# Only clear maintenance after new application and Nginx are healthy.
docker compose exec -T web php artisan up
docker compose up -d --no-deps --force-recreate scheduler edge
trap - ERR
docker compose ps
echo 'Container aplikasi siap. Periksa HTTPS domain dan OTP nyata sesuai PANDUAN_PRODUCTION.md.'
