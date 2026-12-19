# Panduan deploy HOMCUTS ke VPS

Panduan ini menyiapkan HOMCUTS pada Ubuntu 24.04 menggunakan Docker Compose, Nginx, PHP-FPM, MySQL, dan Caddy untuk HTTPS otomatis. Perintah dijalankan melalui SSH sebagai akun `ubuntu` yang memiliki akses `sudo`, kecuali disebutkan lain.

Mode laptop dan VPS sengaja dipisahkan: `docker compose` saja memakai `APP_ENV=local` untuk akses HTTP lokal. Semua perintah deploy di panduan ini memakai `-f compose.yaml -f compose.vps.yaml`; overlay tersebut menetapkan `APP_ENV=production` untuk `web` dan `scheduler`. Gunakan `.env` VPS tersendiri dari `.env.vps.example`, bukan `.env` laptop.

## Arsitektur dan port

- Caddy melayani HTTP/HTTPS publik pada TCP 80 dan 443, lalu meneruskan trafik ke Nginx. Caddy mengurus sertifikat dan pengalihan HTTP ke HTTPS.
- Nginx hanya membuka port 8000 pada loopback VPS untuk pemeriksaan lokal. Akses publik masuk melalui Caddy.
- MySQL dan PHP-FPM hanya berada pada jaringan internal Docker; jangan buka port 3306 atau 9000 ke internet.
- Database, unggahan, dan sertifikat disimpan dalam Docker volumes.

## 1. Siapkan domain, IP, dan firewall Helipod

1. Pastikan VPS berstatus berjalan dan catat **IP publik IPv4** dari panel Helipod.
2. Di **Domains → My Domains → DNS Records**, buat record `A` dengan `Name` `@` dan `Content` berupa IP publik VPS. Jika VPS tidak memakai IPv6, jangan buat record `AAAA`.
3. Periksa bahwa record DNS sudah mengarah ke IP VPS:

   Dari PowerShell Windows:

   ```powershell
   Resolve-DnsName domain-anda.id -Type A -Server 1.1.1.1
   ```

   Dari Ubuntu VPS:

   ```bash
   getent ahostsv4 domain-anda.id
   ```

   Ganti `domain-anda.id` dengan domain sebenarnya. IP hasilnya harus sama dengan IP VPS.

4. Di **VPS → Firewall**, pastikan trafik masuk diizinkan untuk TCP 22 (SSH), TCP 80 (HTTP), dan **TCP 443 (HTTPS)**. Tambahkan aturan TCP 443 secara manual jika belum ada; panel Helipod dapat hanya membuka 22 dan 80 secara default. UDP 443 opsional untuk HTTP/3.
5. Jika memakai UFW, tambahkan izin SSH dan web sebelum mengaktifkan firewall. Jangan mengaktifkannya sebelum memastikan aturan SSH cocok dengan port SSH VPS.

   ```bash
   sudo ufw allow OpenSSH
   sudo ufw allow 80/tcp
   sudo ufw allow 443/tcp
   sudo ufw allow 443/udp
   sudo ufw enable
   sudo ufw status verbose
   ```

   Firewall panel Helipod dan UFW adalah dua lapis berbeda. Aturan panel harus membuka 80/443. Docker mengelola aturan port container sendiri; hanya port yang memang digunakan publik yang dipublikasikan.

### Jika DNS melaporkan SERVFAIL

Jika Caddy atau Let’s Encrypt melaporkan `SERVFAIL` untuk A/AAAA, sementara satu resolver masih menampilkan IP, periksa status nameserver dan DNSSEC di pengelolaan domain. Pastikan nameserver yang aktif melayani zona domain dan DS record DNSSEC cocok dengan penyedia DNS. Tanyakan ke dukungan Helipod jika nameserver otoritatif tetap mengembalikan SERVFAIL. Jangan mengulang permintaan sertifikat berkali-kali sebelum DNS konsisten.

## 2. Hubungkan ke VPS dan instal Docker

Dari PowerShell Windows:

```powershell
ssh ubuntu@IP_PUBLIK_VPS
```

Ganti `IP_PUBLIK_VPS` dengan IP dari panel. Setelah masuk ke Ubuntu 24.04, instal Docker Engine dari repository APT resmi Docker:

```bash
sudo apt update
sudo apt install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
sudo tee /etc/apt/sources.list.d/docker.sources <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}")
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF
sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo docker version
sudo docker compose version
```

Jika kedua perintah versi menampilkan hasil, Docker siap digunakan. Perintah deploy di bawah memakai `sudo`; akses grup `docker` setara akses root.

## 3. Unggah source proyek terbaru

Buat folder proyek:

```bash
sudo mkdir -p /opt/homcuts
sudo chown "$USER":"$USER" /opt/homcuts
cd /opt/homcuts
```

Unggah atau clone **source proyek terbaru** ke `/opt/homcuts`. Pastikan folder ini berisi `compose.yaml`, `compose.vps.yaml`, `Dockerfile`, `docker/`, `barbershop-laravel/`, dan `.env.vps.example`. Jangan unggah `.env` laptop dan jangan commit `.env` berisi rahasia ke Git.

Sebelum build, pastikan dua bagian source berikut sudah benar. Ini penting agar Laravel membaca HTTPS dari reverse proxy dan agar bootstrap tidak memanggil konfigurasi sebelum Laravel siap.

Di `barbershop-laravel/bootstrap/app.php`, pemeriksaan proxy harus memakai `env()` pada tahap bootstrap:

```php
if (filter_var(env('TRUST_PROXIES', false), FILTER_VALIDATE_BOOLEAN)) {
    $middleware->trustProxies(at: '*');
}
```

Di `docker/nginx/default.conf`, Nginx harus meneruskan header proxy ke PHP-FPM, termasuk:

```nginx
fastcgi_param HTTP_X_FORWARDED_PROTO $http_x_forwarded_proto;
```

Periksa source yang ada di VPS:

```bash
grep -n 'trustProxies' barbershop-laravel/bootstrap/app.php
grep -n 'HTTP_X_FORWARDED_PROTO' docker/nginx/default.conf
```

Jika source belum memuat perubahan tersebut, unggah versi terbaru sebelum lanjut.

## 4. Buat `.env` khusus VPS

Template `.env.vps.example` di folder proyek adalah konfigurasi VPS. Salin ke `.env`, lalu edit:

```bash
cd /opt/homcuts
cp .env.vps.example .env
chmod 600 .env
nano .env
```

Jangan menyalin `.env` dari laptop: konfigurasi laptop memakai HTTP dan dapat mengatur `SESSION_SECURE_COOKIE=false`.

Isi nilai berikut:

- `DOMAIN`: domain persis, tanpa `https://`, path, atau port.
- `APP_URL`: persis `https://` diikuti domain, misalnya `https://homcuts-barbershop.my.id`.
- `ACME_EMAIL`: email aktif untuk registrasi sertifikat.
- `ADMIN_EMAIL` dan `ADMIN_PASSWORD`: alamat admin dan password unik minimal 12 karakter.
- `DB_PASSWORD` dan `DB_ROOT_PASSWORD`: dua password berbeda. Buat nilai acak dengan `openssl rand -hex 32`.
- `MAIL_USERNAME`, `MAIL_PASSWORD`, dan `MAIL_FROM_ADDRESS`: SMTP aktif. Untuk Gmail, gunakan App Password dan samakan alamat username/from.
- `FONNTE_TOKEN`: token device Fonnte aktif.

Biarkan `APP_KEY` kosong sementara. Pertahankan nilai produksi berikut:

```dotenv
APP_ENV=production
APP_DEBUG=false
SESSION_SECURE_COOKIE=true
TRUST_PROXIES=true
```

Simpan Nano dengan `Ctrl+O`, Enter, lalu keluar dengan `Ctrl+X`. Jangan tampilkan atau kirim isi `.env` dalam screenshot/log.

## 5. Periksa konfigurasi dan build image

Jalankan dari `/opt/homcuts`:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml config --quiet && \
sudo docker compose -f compose.yaml -f compose.vps.yaml build web nginx
```

**Jika perintah build gagal, berhenti di sini. Jangan jalankan `up`, migration, atau seeder.** Perbaiki error, unggah source yang benar bila perlu, lalu build ulang. Jika `build` gagal tetapi `up` tetap dijalankan terpisah, Compose dapat memakai image lama yang masih tersimpan.

Build yang benar harus selesai dengan `FINISHED` tanpa `target web: failed to solve` atau stack trace PHP.

## 6. Buat APP_KEY dan jalankan preflight

Tampilkan key baru:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan key:generate --show
```

Salin hasil berawalan `base64:` ke nilai `APP_KEY` dalam `.env`. Jangan ganti `APP_KEY` setelah aplikasi menyimpan data terenkripsi tanpa memahami dampaknya.

Jalankan pemeriksaan konfigurasi:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php /opt/homcuts/preflight.php
```

Pesan sukses hanya berarti nilai wajib terisi; SMTP/Fonnte belum diuji oleh preflight. Jika ada error, betulkan `.env` sebelum lanjut.

## 7. Siapkan database dan jalankan aplikasi

Mulai database:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --wait --wait-timeout 300 db
```

### Instalasi baru dengan database kosong

Jalankan migration dan seeder admin hanya untuk instalasi baru:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan migrate --force && \
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan db:seed --class=AdminUserSeeder --force
```

### Memindahkan aplikasi/data lama

Source code tidak membawa database atau foto unggahan. Jika ingin mempertahankan transaksi, akun, booking, produk, atau gambar dari laptop/server lama, pulihkan dump database dan unggahan ke volume VPS sebelum migration/seeder awal. Jangan jalankan langkah instalasi database kosong di atas pada database yang ingin dipulihkan.

Setelah database siap, jalankan stack:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --wait
sudo docker compose -f compose.yaml -f compose.vps.yaml ps
```

`db`, `web`, dan `nginx` harus sehat; `scheduler` dan `caddy` harus berstatus berjalan. Caddy tidak memiliki healthcheck di Compose ini.

## 8. Tes domain, HTTPS, dan CSS

Buka `https://DOMAIN` dan `https://DOMAIN/admin/login`. Caddy menerbitkan sertifikat otomatis jika DNS konsisten serta TCP 80/443 dapat dijangkau dari internet. [Panduan HTTPS Caddy](https://caddyserver.com/docs/automatic-https).

Pastikan HTML menghasilkan link CSS HTTPS:

```bash
curl -sS https://DOMAIN/ | grep -oE 'href="https?://[^"]+\.css[^"]*"'
```

Ganti `DOMAIN` dengan domain sebenarnya. Link harus diawali `https://`. Jika masih `http://`, cek `APP_URL`, `TRUST_PROXIES=true`, header `HTTP_X_FORWARDED_PROTO` pada Nginx, dan pastikan image terbaru berhasil dibangun serta container `web`, `nginx`, dan `scheduler` sudah dibuat ulang:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml build web nginx && \
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --force-recreate --wait web nginx scheduler
```

Jika halaman HTTPS timeout, cek aturan TCP 443 di firewall panel Helipod. Jika sertifikat belum terbit, periksa DNS dan log Caddy:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml logs --tail=100 caddy
```

Setelah halaman terbuka, uji login admin, halaman pelanggan, gambar, booking, pembayaran, dan OTP email/WhatsApp.

## Pembaruan source

Buat backup terlebih dahulu jika database atau unggahan sudah berisi data penting. Unggah source terbaru, lalu build, migration, dan deploy berurutan. `&&` memastikan langkah berikutnya tidak jalan jika langkah sebelumnya gagal:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml build web nginx && \
sudo docker compose -f compose.yaml -f compose.vps.yaml stop scheduler && \
sudo docker compose -f compose.yaml -f compose.vps.yaml run --rm --no-deps web php artisan migrate --force && \
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --force-recreate --wait
```

Jika build atau migration gagal, jangan lanjutkan ke langkah berikutnya. Periksa error dan pulihkan backup bila diperlukan.

Untuk perubahan `.env` seperti SMTP, Fonnte, atau domain, recreate service terkait:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml up -d --force-recreate --wait web scheduler caddy
```

Jika mengubah `APP_URL`, proxy, atau konfigurasi Nginx, rebuild `web` dan `nginx`, lalu recreate service seperti langkah tes CSS di atas.

## Backup, log, dan keamanan rahasia

Simpan backup database, volume `laravel_storage`, volume Caddy, dan `.env` terenkripsi di luar VPS. Jangan jalankan `docker compose down -v` pada instalasi aktif karena opsi itu menghapus volume database, unggahan, dan data sertifikat.

Periksa status dan log:

```bash
sudo docker compose -f compose.yaml -f compose.vps.yaml ps
sudo docker compose -f compose.yaml -f compose.vps.yaml logs --tail=100 caddy nginx web scheduler
sudo docker compose -f compose.yaml -f compose.vps.yaml logs --tail=100 db
```

Jangan kirim `.env`, password, App Password Gmail, token Fonnte, `APP_KEY`, atau log/screenshot yang menampilkan nilai tersebut. Jika rahasia pernah terunggah, cabut atau ganti di provider terkait; untuk password database, ubah password MySQL-nya juga, bukan hanya nilai di `.env`.
