# Modul publish HOMCUTS ke VPS

Panduan ini memublikasikan HOMCUTS dengan Docker Compose, Caddy, dan HTTPS otomatis. Contoh perintah server memakai Ubuntu 24.04 LTS; sesuaikan perintah instalasi Docker jika VPS memakai sistem operasi lain. Jalankan perintah server melalui SSH.

## Gambaran layanan

- Caddy menerima trafik publik pada port 80/443, mengurus sertifikat HTTPS, dan meneruskan permintaan ke Nginx.
- Nginx dan PHP-FPM hanya dapat dijangkau di jaringan Docker. Port 8000 tetap terikat ke localhost untuk pemeriksaan lokal.
- MySQL dan PHP-FPM tidak membuka port ke internet.
- Data database, file unggahan, dan sertifikat Caddy disimpan dalam Docker volumes.

## 1. Siapkan domain dan VPS

1. Gunakan VPS Linux 64-bit yang didukung Docker, dengan RAM sekurangnya 2 GB disarankan untuk proses build.
2. Arahkan DNS `A` domain, misalnya `homcuts.example.id`, ke IPv4 VPS. Jika VPS tidak melayani IPv6, jangan pasang record `AAAA` yang mengarah ke alamat lain.
3. Pada firewall panel VPS, izinkan TCP `22` (SSH), TCP `80`, TCP `443`, dan UDP `443`. Port 80/443 diperlukan agar Caddy dapat menerbitkan/menyajikan HTTPS. Jangan buka port MySQL `3306`, PHP-FPM `9000`, atau HTTP aplikasi `8000` ke publik.
4. Masuk ke VPS dengan SSH. Pastikan akses SSH tetap diizinkan sebelum mengaktifkan firewall sistem.

## 2. Instal Docker Engine

Ikuti langkah repository APT resmi Docker untuk Ubuntu, lalu pasang Docker Engine dan plugin Compose. Panduan resmi: [Install Docker Engine on Ubuntu](https://docs.docker.com/engine/install/ubuntu/).

Sesudah instalasi, verifikasi:

```bash
sudo docker version
sudo docker compose version
```

Gunakan `sudo` di depan perintah Docker bila akun SSH belum diberi akses Docker. Keanggotaan grup `docker` setara akses root; berikan hanya kepada akun tepercaya.

## 3. Unggah kode aplikasi

Buat direktori aplikasi dan unggah isi proyek ke sana melalui Git atau SFTP. Contoh lokasi:

```bash
sudo mkdir -p /opt/homcuts
sudo chown "$USER":"$USER" /opt/homcuts
cd /opt/homcuts
```

Pastikan direktori ini berisi `compose.yaml`, `compose.vps.yaml`, `Dockerfile`, `docker/`, dan `barbershop-laravel/`. Jangan mengunggah file `.env` laptop atau memasukkan rahasia ke Git.

## 4. Siapkan konfigurasi rahasia VPS

Salin template, lalu edit `.env` di direktori yang sama dengan kedua file Compose:

```bash
cp .env.vps.example .env
chmod 600 .env
nano .env
```

Ubah nilai berikut:

- `DOMAIN`: hostname DNS yang diarahkan ke VPS, tanpa `https://`, path, atau port.
- `APP_URL`: harus persis `https://` diikuti nilai `DOMAIN`.
- `ACME_EMAIL`: email yang dapat menerima pemberitahuan sertifikat.
- `ADMIN_EMAIL` dan `ADMIN_PASSWORD`: akun admin; password minimal 12 karakter.
- `DB_PASSWORD` dan `DB_ROOT_PASSWORD`: dua nilai berbeda, acak, dan minimal 20 karakter. Buat nilai aman dengan `openssl rand -hex 32`, lalu masukkan hasilnya. Jangan memakai contoh.
- `MAIL_USERNAME`, `MAIL_PASSWORD`, dan `MAIL_FROM_ADDRESS`: akun SMTP yang aktif. Untuk Gmail, `MAIL_PASSWORD` adalah App Password; samakan alamat username dan from.
- `FONNTE_TOKEN`: token device Fonnte yang aktif.

Biarkan `APP_KEY` kosong untuk langkah berikutnya. Pastikan `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE_COOKIE=true`, dan `TRUST_PROXIES=true`.

## 5. Periksa konfigurasi dan bangun image

Jalankan dari `/opt/homcuts`:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml config --quiet
sudo docker compose -f compose.yaml -f compose.vps.yaml build web nginx
```

Jika pemeriksaan atau build gagal, berhenti dan perbaiki error sebelum meneruskan.

## 6. Buat APP_KEY dan periksa prasyarat

Tampilkan key baru:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan key:generate --show
```

Salin hasil `base64:...` ke `APP_KEY` dalam `.env`, simpan, lalu jalankan preflight:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php /opt/homcuts/preflight.php
```

Jika preflight menyebut konfigurasi belum lengkap, betulkan `.env` dan ulangi. Preflight hanya memeriksa kelengkapan nilai; ia tidak mencoba login ke SMTP/Fonnte.

## 7. Jalankan layanan dan siapkan database

Mulai database dan tunggu sehat:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --wait --wait-timeout 300 db
```

Untuk **instalasi baru dengan database kosong**, buat tabel dan admin:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan migrate --force
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan db:seed --class=AdminUserSeeder --force
```

Jika memindahkan database dari laptop/hosting lama, jangan jalankan migration di atas sebelum dump database lama dipulihkan. Data lama dan foto unggahan tidak ikut otomatis hanya dengan mengunggah source code; siapkan backup/pemindahan database serta volume unggahan secara terpisah.

Jalankan seluruh layanan:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --wait
sudo docker compose -f compose.yaml -f compose.vps.yaml ps
```

Pastikan `db`, `web`, `nginx`, `scheduler`, dan `caddy` berjalan; `db`, `web`, `nginx`, serta `caddy` harus sehat.

## 8. Aktifkan firewall dan cek HTTPS

Jika menggunakan UFW, pastikan profil SSH benar dahulu. Untuk SSH port standar:

```bash
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw allow 443/udp
sudo ufw enable
sudo ufw status
```

Aturan firewall panel penyedia VPS tetap perlu membuka port web. Docker mengelola aturan jaringan container sendiri; jangan publikasikan port database atau aplikasi. Lihat juga [dokumentasi firewall Ubuntu](https://ubuntu.com/server/docs/firewalls/).

Buka `https://DOMAIN` dan `https://DOMAIN/admin/login`. Caddy memperoleh dan memperbarui sertifikat otomatis ketika DNS dan port publik dapat dijangkau. Lihat [dokumentasi HTTPS otomatis Caddy](https://caddyserver.com/docs/automatic-https).

Uji login admin, halaman pelanggan, unggah gambar, booking, pembayaran yang digunakan, serta pengiriman OTP email dan WhatsApp. Gunakan endpoint/credential produksi provider hanya setelah data akun dan pengaturan provider siap.

## Pembaruan aplikasi

Unggah source code versi baru ke direktori yang sama, kemudian jalankan:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml build web nginx
sudo docker compose -f compose.yaml -f compose.vps.yaml stop scheduler
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan migrate --force
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --force-recreate --wait
```

Jalankan backup terlebih dahulu jika sudah ada data. Jika build atau migration gagal, jangan lanjutkan ke langkah berikutnya; periksa log dan pulihkan backup bila diperlukan.

Untuk perubahan SMTP, Fonnte, domain, atau nilai `.env` lain, recreate container aplikasi dan Caddy:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --force-recreate --wait web scheduler caddy
```

## Backup dan log

Database dan unggahan berada dalam volume bernama. Buat backup konsisten sebelum deploy versi baru dan simpan salinan di luar VPS. Minimal, ekspor MySQL dengan `mysqldump` dari container database dan arsipkan volume `laravel_storage`; backup juga `.env` secara terenkripsi karena memuat rahasia dan `APP_KEY`. Uji pemulihan pada lingkungan terpisah secara berkala.

Jangan jalankan `docker compose down -v` pada instalasi aktif; opsi tersebut menghapus volume database, unggahan, dan data sertifikat.

Untuk memeriksa masalah:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml ps
sudo docker compose -f compose.yaml -f compose.vps.yaml logs --tail=100 caddy nginx web scheduler
sudo docker compose -f compose.yaml -f compose.vps.yaml logs --tail=100 db
```

Jangan membagikan `.env`, password, App Password, token Fonnte, `APP_KEY`, atau log yang memuat data pribadi.
