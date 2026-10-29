#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
if [[ -e .env ]]; then
    echo '.env sudah ada; tidak ditimpa dan key/password tidak diganti.'
    exit 0
fi
command -v openssl >/dev/null || { echo 'Pasang openssl terlebih dahulu.' >&2; exit 1; }
umask 077
key=$(openssl rand -base64 32)
db_password=$(openssl rand -hex 24)
root_password=$(openssl rand -hex 24)
admin_password=$(openssl rand -hex 16)
while IFS= read -r line || [[ -n "$line" ]]; do
    case "$line" in
        APP_KEY=*) printf 'APP_KEY=base64:%s\n' "$key" ;;
        DB_PASSWORD=*) printf 'DB_PASSWORD=%s\n' "$db_password" ;;
        DB_ROOT_PASSWORD=*) printf 'DB_ROOT_PASSWORD=%s\n' "$root_password" ;;
        ADMIN_PASSWORD=*) printf 'ADMIN_PASSWORD=%s\n' "$admin_password" ;;
        *) printf '%s\n' "$line" ;;
    esac
done < .env.example > .env
chmod 600 .env
echo '.env dibuat. Isi DOMAIN, ACME_EMAIL, ADMIN_EMAIL, SMTP, dan FONNTE_TOKEN.'
echo 'Password admin awal tersimpan pada ADMIN_PASSWORD di .env.'
echo 'Jika memindahkan database lama: gunakan APP_KEY dari instalasi lama sebelum deploy.'
