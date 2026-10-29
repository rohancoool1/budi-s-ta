# HOMCUTS — pemasangan production

Paket ini berasal dari `budi-s-ta.rar` yang kamu kirim. Folder aplikasi asli `da-project` dijadikan akar paket `HOMCUTS-Production`. Jalankan semua perintah di folder yang berisi `compose.yaml` ini. Jangan memakai Compose/Dockerfile lama di folder luar arsip: keduanya adalah lingkungan pengembangan PHP 8.3, bukan server aplikasi production.

## Yang sudah diubah

| File | Perubahan |
|---|---|
| `compose.yaml` | Stack production: MySQL 8.4, PHP-FPM 8.4 (`web`), scheduler, Nginx, dan Caddy untuk HTTPS. Hanya Caddy membuka port host 80/443. Database, unggahan, dan sertifikat memakai volume persisten. Log container dibatasi. |
| `Dockerfile` | Build Composer dari lockfile tanpa dependency development, build Vite, PHP-FPM dan OPcache, image Nginx berisi file public. PHP berjalan sebagai www-data. Tidak memakai artisan serve. |
| `docker/nginx/default.conf` | Web root hanya public; request Laravel diteruskan ke PHP-FPM; file tersembunyi dan eksekusi PHP selain index.php ditolak. |
| `docker/caddy/Caddyfile` | HTTPS dan perpanjangan sertifikat otomatis, pengalihan HTTP ke HTTPS. Nginx tetap melayani aplikasi; Caddy hanya pintu masuk HTTPS. |
| `docker/php/*` | Pengaturan FPM, OPcache, pemeriksaan konfigurasi, inisialisasi izin volume, serta cache Laravel saat proses aplikasi mulai. |
| `.env.example` | Template production; tidak menyertakan token/password milikmu. |
| `scripts/setup.sh` | Membuat satu .env dengan APP_KEY dan password acak; tidak menimpa .env yang sudah ada. |
| `scripts/deploy.sh` | Build, validasi, migrasi satu kali per deployment, admin awal, pemeriksaan health, dan startup. Backup otomatis sebelum pembaruan jika web sedang berjalan. |
| `scripts/backup.sh` | Backup database, storage/app, dan .env. |
| `bootstrap/app.php`, `TrustDeploymentProxies.php`, `config/deployment.php` | Laravel mengenali HTTPS dan IP pelanggan di belakang proxy internal. |
| `ProvisionAdmin.php`, `AdminUserSeeder.php` | Admin bisa disiapkan dengan konfigurasi yang dapat di-cache. Perintah deploy tidak mengganti password admin yang sudah ada dan tidak menaikkan akun non-admin. |
| `compose.test.yaml` | Pengujian MySQL memakai database/container tersendiri, tanpa token OTP atau volume production. |
| `ProductionDeploymentTest.php` | Lima pengujian tambahan untuk admin dan proxy. |

Alur akses: browser HTTPS → Caddy → Nginx → PHP-FPM/Laravel → MySQL. Scheduler menjalankan tugas terjadwal Laravel, termasuk kedaluwarsa pembayaran. Pengiriman OTP tetap melalui SMTP untuk email dan Fonnte untuk WhatsApp. Queue tetap `sync`, sesuai perilaku aplikasi asal.

## 1. Siapkan VPS dan domain

Gunakan VPS Linux dengan SSH/root. Panduan ini untuk Ubuntu 24.04 LTS dan satu server. RAM 2 GB merupakan titik awal; 4 GB lebih lega untuk build dan database. Kebutuhan aktual bergantung beban dan jumlah gambar. Buka port TCP 22 untuk SSH, TCP 80/443 untuk web; UDP 443 opsional untuk HTTP/3. Jangan membuka 3306, 9000, atau 8000.

Arahkan record DNS A domain ke IP publik VPS. Tambahkan AAAA hanya jika IPv6 VPS benar-benar dapat diakses. Domain harus sudah mengarah ke VPS agar sertifikat HTTPS dapat diterbitkan. Pastikan tidak ada Apache/Nginx/Caddy lain yang sudah memakai port 80/443.

Di VPS, masuk sebagai root atau gunakan `sudo -i`, lalu pasang paket:

```bash
apt update
apt install -y docker.io docker-compose-v2 docker-buildx unzip openssl curl util-linux nano
systemctl enable --now docker
docker compose version
```

Paket menggunakan Docker Compose v2 dengan dukungan `--wait` (disarankan v2.24 atau lebih baru). Alternatif instalasi dari repositori Docker resmi: https://docs.docker.com/engine/install/ubuntu/ . Tidak perlu memasang PHP, Composer, Node, Nginx, atau MySQL langsung pada host; semua ada dalam container.

## 2. Upload dan ekstrak paket

Upload `HOMCUTS_Production.zip` ke `/opt` menggunakan SCP/SFTP/WinSCP. Kemudian:

```bash
cd /opt
unzip HOMCUTS_Production.zip
cd HOMCUTS-Production
bash scripts/setup.sh
nano .env
```

Paket tidak membawa database, sesi, log, token/password lama, atau file unggahan privat dari lingkungan pengembangan. File gambar bawaan di public tetap disertakan. Untuk mempertahankan data pelanggan/transaksi/unggahan, ikuti bagian pemindahan data sebelum membuka situs.

## 3. Isi satu .env

Gunakan **`.env` di sebelah compose.yaml**, bukan `barbershop-laravel/.env`. Compose memberikan nilai environment ini ke Laravel. Setidaknya ubah:

```dotenv
DOMAIN=domain-asli-kamu.com
ACME_EMAIL=email-aktif-kamu@domain.com
ADMIN_EMAIL=email-admin-kamu@domain.com
MAIL_USERNAME=akun-smtp-kamu
MAIL_PASSWORD='password-aplikasi-smtp-kamu'
MAIL_FROM_ADDRESS=email-pengirim-kamu@domain.com
FONNTE_TOKEN='token-device-fonnte-kamu'
```

Untuk Gmail, template memakai `smtp.gmail.com`, port 465, `MAIL_SCHEME=smtps`. Isi App Password yang sesuai. Device Fonnte harus terhubung dan akun/provider harus memungkinkan pengiriman. Untuk SMTP lain, sesuaikan host, port, username, password, scheme, dan alamat pengirim.

`APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, dan `ADMIN_PASSWORD` sudah diisi acak oleh setup.sh. Kamu boleh mengubah ADMIN_PASSWORD ke password kuat minimal 12 karakter sebelum instalasi pertama. Catat password tersebut untuk login admin. Nilai dengan `$`, `#`, spasi, atau karakter khusus sebaiknya diberi petik tunggal pada .env agar tidak diinterpolasi Compose.

`APP_URL` otomatis menjadi `https://DOMAIN`. APP_ENV=production dan APP_DEBUG=false ditegakkan oleh Compose. Cookie sesi hanya dikirim melalui HTTPS. Jangan mengganti APP_KEY setelah database digunakan. Untuk migrasi data lama, gunakan APP_KEY lama. Jangan mengganti password DB hanya di .env setelah volume MySQL terbentuk: perubahan .env tidak otomatis mengubah password di database.

## 4. Deploy

```bash
bash scripts/deploy.sh
```

Skrip akan:

1. Memeriksa Compose, membangun image aplikasi/Nginx, memeriksa .env, Nginx, dan Caddy.
2. Menyiapkan izin storage dan menunggu database sehat.
3. Jika web sebelumnya berjalan, mengaktifkan maintenance, menghentikan scheduler, dan membuat backup.
4. Menjalankan `migrate --force`, kemudian membuat admin jika belum ada.
5. Menjalankan PHP-FPM dan Nginx, memeriksa health, menonaktifkan maintenance, lalu menjalankan scheduler dan Caddy.

Migrasi tidak dijalankan otomatis pada setiap restart container. Skrip tidak memanggil `db:seed`. Namun migrasi awal proyek asli memang membuat katalog dan pengaturan bawaan pada database baru. Setelah instalasi baru, sesuaikan layanan, produk, capster, harga, dan pengaturan toko melalui admin sebelum digunakan pelanggan. Pembaruan hanya menjalankan migrasi yang belum tercatat; migrasi lama tidak diulang.

Jika deploy gagal setelah maintenance aktif, aplikasi dibiarkan dalam maintenance untuk pemeriksaan. Periksa log dan perbaiki penyebabnya, lalu jalankan skrip lagi. Skrip ini bukan deployment tanpa downtime dan tidak melakukan rollback database otomatis.

## 5. Periksa situs

```bash
docker compose ps
docker compose logs --tail=100 web nginx scheduler edge
curl -I https://DOMAIN-ASLI-KAMU/up
```

Ganti DOMAIN-ASLI-KAMU dengan domain sebenarnya. Buka `https://domain-asli-kamu.com`, lalu halaman login admin `/admin/login` menggunakan ADMIN_EMAIL dan ADMIN_PASSWORD. Sertifikat bisa memerlukan waktu sesaat setelah Caddy mulai. Jika HTTPS gagal, periksa DNS, port 80/443, dan `docker compose logs edge`.

Uji manual registrasi, OTP email, OTP WhatsApp, login, booking, pembayaran, admin, unggah gambar, serta tugas kedaluwarsa pembayaran. Pemeriksaan .env hanya memeriksa kelengkapan/format; tidak membuktikan SMTP atau Fonnte bisa mengirim. Pengujian otomatis menggunakan provider palsu dan tidak mengirim OTP nyata.

Setelah situs aktif, akses `.env` atau `/storage/contoh.php` harus ditolak. URL gambar dan redirect harus memakai HTTPS. Jangan memublikasikan port Nginx/PHP-FPM langsung, karena pengenalan forwarded headers dikonfigurasi untuk jalur proxy internal paket ini.

## Memindahkan data dari proyek lokal

Nama proyek Compose baru adalah `homcuts-production`, sehingga volume lama `da-project` tidak otomatis digunakan. Sebelum memindahkan: simpan backup database lokal, storage/app, dan APP_KEY lama. Jangan menjalankan `docker compose down -v` pada instalasi yang datanya ingin dipertahankan.

Ekspor dari folder Compose lama, dengan database dan container lamamu masih berjalan:

```bash
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump -u "$MYSQL_USER" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE"' > database.sql
docker compose exec -T web tar -C /var/www/html/storage -czf - app > uploads.tar.gz
```

Perintah ekspor tar di atas ditujukan untuk Bash/WSL/Linux. Di Windows gunakan WSL atau ekspor dengan alat backup yang menjaga data biner; jangan memakai redirect biner PowerShell versi lama. Salin database.sql dan uploads.tar.gz ke VPS di luar folder public. Pada VPS baru, **sebelum deploy pertama dan sebelum menerima data baru**, isi APP_KEY lama di .env, lalu:

```bash
docker compose build web nginx
docker compose run --rm --no-deps --user root --entrypoint homcuts-init-storage web
docker compose up -d --wait --wait-timeout 300 db
docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysql -u "$MYSQL_USER" "$MYSQL_DATABASE"' < database.sql
docker compose run --rm -T --no-deps --user root --entrypoint tar web -C /var/www/html/storage -xzf - < uploads.tar.gz
docker compose run --rm --no-deps --user root --entrypoint homcuts-init-storage web
bash scripts/deploy.sh
```

Import di atas khusus database tujuan baru/kosong, bukan cara menggabungkan dua database aktif. Dump harus berasal dari proyek sendiri dan mencakup tabel `migrations`. Jika ADMIN_EMAIL sudah ada sebagai admin, password database lama dipertahankan; ADMIN_PASSWORD di .env tidak meresetnya. Bila ada migrasi lama yang belum diterapkan, periksa migrasi tersebut sebelum memperbarui data nyata.

## Pembaruan dan backup

Sebelum memperbarui kode, pertahankan `.env`, folder backups, dan volume Docker. Upload kode baru lalu jalankan `bash scripts/deploy.sh`. Karena kode/assets ditanam dalam image, perubahan kode harus melalui build ulang. Sertifikat disimpan pada volume Caddy dan tetap ada setelah recreate.

Backup manual:

```bash
bash scripts/backup.sh
```

Hasil: `backups/TANGGAL/database.sql.gz`, `uploads.tar.gz`, dan `production.env`. Copy ke penyimpanan lain; backup yang hanya ada di VPS tidak melindungi dari kehilangan VPS. File production.env mengandung rahasia. Untuk snapshot manual yang konsisten antara database dan unggahan, lakukan saat maintenance dan scheduler berhenti; backup otomatis pada deploy sudah dilakukan setelah kedua langkah tersebut. Backup berkala belum dijadwalkan otomatis.

Pemulihan hanya dilakukan pada target yang telah disiapkan, setelah menyimpan data target saat ini. Gunakan panduan import di atas; database.sql.gz dapat dibaca melalui `gzip -dc`. Pulihkan APP_KEY dari production.env backup. Mengembalikan backup akan mengembalikan keadaan data pada waktu backup, bukan menggabungkan transaksi baru.

## Pengujian terpisah

Jalankan di mesin pengembangan/CI, bukan saat VPS kecil sedang melayani pelanggan:

```bash
docker compose -f compose.test.yaml build test
docker compose -f compose.test.yaml run --rm test
docker compose -f compose.test.yaml down
```

Hanya 19 skenario blackbox:

```bash
docker compose -f compose.test.yaml run --rm test php vendor/bin/phpunit tests/Feature/BlackBoxTest.php --testdox --do-not-cache-result
```

Compose test mempunyai nama proyek/jaringan sendiri dan MySQL `barbershop_testing` sementara (tmpfs). Ia tidak mengambil `.env` production, token Fonnte, volume unggahan, atau volume database production. Kredensial berlabel testing hanya berlaku di stack pengujian terisolasi.

## Batas verifikasi paket

Lihat `HASIL_VALIDASI.md`. Pemeriksaan kode dan konfigurasi sudah dijalankan di lingkungan pembuatan paket. VPS/domain kamu belum dihubungkan, jadi penerbitan sertifikat, build/start seluruh container Docker, MySQL dalam Docker, dan pengiriman OTP nyata harus diverifikasi pada VPS melalui langkah di atas.
