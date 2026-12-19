# HOMCUTS — jalankan versi Nginx di laptop dahulu

Paket ini dibuat dari `da-project.rar` yang Anda kirim terakhir. Laravel dikemas dengan Nginx + PHP-FPM 8.4 + MySQL 8.4, tetapi **mode aplikasi untuk laptop adalah `local`** dan dapat dibuka di **http://localhost:8000**.

Kerjakan langkah 1–8 berurutan. Semua perintah di bawah dijalankan manual di **Command Prompt (CMD) Windows**. Tidak ada skrip pemasangan yang harus dijalankan. Panduan ini untuk laptop; untuk domain publik, VPS, dan HTTPS lanjutkan ke [Modul publish VPS](PANDUAN_DEPLOY_VPS.md).

## Bedakan mode lokal dan production VPS

- **Laptop:** jalankan `docker compose` dari folder proyek. `compose.yaml` menetapkan `APP_ENV=local`, `APP_URL=http://localhost:8000`, dan `SESSION_SECURE_COOKIE=false`. Karena laptop memakai HTTP, pemeriksaan konfigurasi production VPS tidak dijalankan. `DOMAIN`, `ACME_EMAIL`, dan `TRUST_PROXIES` production tidak diperlukan.
- **VPS:** jalankan Compose dengan kedua file: `compose.yaml` dan `compose.vps.yaml`. Overlay VPS menetapkan `APP_ENV=production` untuk `web` dan `scheduler`. Buat `.env` VPS terpisah dari `.env.vps.example`, gunakan `APP_URL=https://domain-anda.id`, `SESSION_SECURE_COOKIE=true`, `TRUST_PROXIES=true`, domain publik, email ACME yang valid, dan password database user/root yang berbeda.
- Jangan salin `.env` laptop ke VPS. Jangan menghapus pemeriksaan production untuk membuat VPS berjalan; lengkapi konfigurasi production sesuai [panduan deploy](PANDUAN_DEPLOY_VPS.md).

## 1. Ekstrak proyek dan buka Docker Desktop

Ekstrak ZIP ini ke `C:\HOMCUTS-Laptop`. Hasil yang benar adalah:

- `C:\HOMCUTS-Laptop\da-project\compose.yaml`
- `C:\HOMCUTS-Laptop\da-project\Dockerfile`
- `C:\HOMCUTS-Laptop\da-project\.env.example`
- `C:\HOMCUTS-Laptop\da-project\barbershop-laravel\artisan`

Kode sudah lengkap dan sudah diubah; tidak perlu menyalin file pengganti satu-satu. Gunakan folder baru ini dahulu, jangan menimpa proyek lama.

Buka Docker Desktop dan tunggu engine berjalan. Gunakan Linux containers. Jika HOMCUTS lama masih berjalan pada port 8000, klik **Stop** pada grup/container proyek lama di Docker Desktop. Tidak perlu menghapus container atau volume lamanya.

Buka CMD Windows:

```bat
cd /d C:\HOMCUTS-Laptop\da-project
docker version
docker compose version
```

`docker version` harus menampilkan bagian Client **dan Server**. Jika Server tidak tersambung, selesaikan Docker Desktop dahulu. **Semua perintah berikut tetap dari folder ini**, bukan dari folder `barbershop-laravel`.

## 2. Buat .env

```bat
copy .env.example .env
notepad .env
```

`.env` yang dipakai paket ini berada **di sebelah `compose.yaml`**. Jangan membuat .env kedua di dalam `barbershop-laravel`. File contoh di dalam folder Laravel berasal dari proyek development lama dan tidak dipakai oleh Compose baru.

Isi password admin pilihan Anda, sebaiknya minimal 12 karakter:

```dotenv
ADMIN_EMAIL=admin@homcuts.test
ADMIN_PASSWORD='ISI_PASSWORD_ADMIN_PILIHAN_ANDA'
```

Untuk mencoba OTP email dan WhatsApp, isi juga dengan kredensial milik Anda yang sudah berhasil digunakan sebelumnya:

```dotenv
MAIL_USERNAME=alamat-pengirim@gmail.com
MAIL_PASSWORD='APP_PASSWORD_GMAIL_ANDA'
MAIL_FROM_ADDRESS=alamat-pengirim@gmail.com
FONNTE_TOKEN='TOKEN_DEVICE_FONNTE_ANDA'
```

Pengaturan SMTP contoh memakai Gmail port 465 dan `smtps`. Jika SMTP sebelumnya berbeda, gunakan pengaturan SMTP Anda. Jangan memakai password login Gmail sebagai App Password. Device Fonnte harus tersambung. Tanpa kredensial ini, halaman utama dan login admin tetap dapat diuji, tetapi pengiriman OTP sungguhan belum dapat diuji.

Biarkan `APP_KEY` kosong dahulu; diisi pada langkah 4. Untuk percobaan pertama biarkan nilai database seperti contoh. Pertahankan:

```dotenv
APP_ENV=local
APP_DEBUG=false
APP_URL=http://localhost:8000
SESSION_SECURE_COOKIE=false
```

`compose.yaml` laptop juga menetapkan `APP_ENV=local`, sehingga tetap berada di mode lokal meskipun nilai `.env` tidak sengaja berbeda. `SESSION_SECURE_COOKIE=false` diperlukan karena laptop menggunakan HTTP. Simpan Notepad dengan Ctrl+S, lalu tutup. Jangan menyimpan sebagai `.env.txt`.

## 3. Build aplikasi

```bat
docker compose config --quiet
docker compose build web nginx
```

Perintah pertama berhasil jika tidak ada pesan error. Tunggu build selesai. Docker memasang dependency PHP dan membangun CSS/JavaScript di dalam image; tidak perlu memasang PHP, Composer, Node, Nginx, atau MySQL secara terpisah di Windows.

Jika build gagal, berhenti dan periksa errornya; jangan lanjut ke migrasi. Pada build pertama koneksi internet diperlukan untuk mengunduh image dan dependency.

## 4. Buat APP_KEY

```bat
docker compose run --rm --no-deps web php artisan key:generate --show
```

Perintah ini menampilkan key, **belum menulisnya ke file**. Salin seluruh hasil yang diawali `base64:`. Buka lagi:

```bat
notepad .env
```

Isi baris APP_KEY dengan hasil tersebut:

```dotenv
APP_KEY=base64:HASIL_YANG_BARU_DITAMPILKAN
```

Simpan lalu tutup. Jangan mengganti APP_KEY setelah data sistem digunakan. Panduan ini memulai database percobaan baru; jika nanti mengimpor data lama, gunakan APP_KEY asli data tersebut.

## 5. Hidupkan database

```bat
docker compose up -d --wait --wait-timeout 300 db
```

Tunggu sampai database healthy. Paket memakai proyek Docker bernama **`homcuts-laptop`** dan volume baru. Database/transaksi/akun dari proyek lama tidak otomatis ikut, dan volume proyek lama tidak ditimpa.

Jika database gagal sehat, periksa:

```bat
docker compose logs --tail=80 db
```

Jangan memakai `docker compose down -v` untuk mencoba memperbaikinya; opsi `-v` menghapus data volume. Mengubah password database di .env setelah volume dibuat juga tidak otomatis mengganti password akun MySQL.

## 6. Siapkan tabel dan admin

```bat
docker compose run --rm --no-deps web php artisan migrate --force
docker compose run --rm --no-deps web php artisan db:seed --class=AdminUserSeeder --force
```

Perintah pertama membuat tabel melalui migration proyek. Migration asli juga mengisi katalog/pengaturan awal dan dapat membuat admin dari konfigurasi. Perintah kedua memastikan admin dari ADMIN_EMAIL tersedia; password admin yang sudah ada tidak direset.

Gunakan email admin yang khusus untuk admin, bukan email akun non-admin yang ingin dipertahankan. Jangan menjalankan `db:seed` tanpa nama class untuk langkah ini; itu dapat mengisi data lain melalui seeder proyek.

Tidak perlu menjalankan `storage:link`; tautan dan struktur storage sudah dibuat di dalam image. Unggahan disimpan dalam named volume yang dibaca Nginx.

## 7. Jalankan website

```bat
docker compose up -d --wait
docker compose ps
```

Harus ada empat service: **db, web, nginx, scheduler**. db/web/nginx memiliki healthcheck; scheduler cukup berstatus berjalan. Migrasi tidak dijalankan saat container mulai. Scheduler hanya menjalankan tugas aplikasi, misalnya kedaluwarsa pembayaran.

## 8. Buka browser

Pelanggan: **http://localhost:8000**

Admin: **http://localhost:8000/admin/login**

Login admin menggunakan ADMIN_EMAIL dan ADMIN_PASSWORD yang Anda isi pada langkah 2. Gunakan alamat localhost secara konsisten, jangan berganti ke 127.0.0.1 saat menguji login.

Periksa berurutan:

1. Halaman utama terbuka dan CSS/gambar tampil.
2. Admin dapat login dan membuka dashboard.
3. Data capster/layanan/produk tampil; perubahan dan unggah gambar tersimpan.
4. Detail capster, sort kolom, serta filter tanggal/periode berjalan.
5. Jika kredensial sudah diisi, pelanggan dapat menerima OTP email dan WhatsApp, lalu menyelesaikan verifikasi.
6. Booking, pembayaran, dan riwayat berjalan seperti versi sebelumnya.

**Berhenti sampai tahap ini dahulu.** Setelah hasil di laptop benar, konfigurasi publik VPS dapat disiapkan sebagai tahap berikutnya. Port dalam paket ini sengaja terikat ke laptop (`127.0.0.1:8000`), belum untuk akses internet/LAN.

## Jika terjadi error

Jalankan dari folder `da-project`:

```bat
docker compose ps
docker compose logs --tail=100 web nginx scheduler
```

| Gejala | Periksa |
| --- | --- |
| Port 8000 already allocated | Stop HOMCUTS lama/container lain yang memakai port 8000, lalu ulangi langkah 7. |
| No application encryption key | APP_KEY pada `.env` root harus sudah terisi hasil langkah 4. |
| 500 / tabel tidak ada | Langkah migrasi harus berhasil pada database yang sedang dipakai. Periksa log web. |
| 502 Bad Gateway | Periksa status/health dan log service web/PHP-FPM. |
| Login gagal/419 | Gunakan localhost:8000, SESSION_SECURE_COOKIE=false; bila cookie lama mengganggu coba jendela incognito. |
| OTP gagal, halaman lain normal | Periksa SMTP/Fonnte dan koneksi internet; jangan mengubah mode production menjadi debug publik. |
| Permission denied pada storage | Untuk volume percobaan ini, jalankan perintah izin di bawah. |

Jika storage benar-benar bermasalah:

```bat
docker compose run --rm --no-deps --user root web chown -R www-data:www-data storage
docker compose run --rm --no-deps --user root web chmod 755 storage storage/app storage/app/public
docker compose restart web
```

Jika mengirim error untuk diperiksa, kirim teks perintah/error dan status container. Jangan menyertakan isi .env, password, atau token.

## Setelah berhasil: cache production (opsional untuk percobaan pertama)

```bat
docker compose exec web php artisan optimize
docker compose exec scheduler php artisan optimize
docker compose restart web scheduler
```

Cache config, route, dan view dibuat pada container masing-masing. Restart memastikan PHP-FPM membaca hasil baru karena OPcache aktif. Jika container dibuat ulang, jalankan lagi optimasi bila diperlukan.

## Mengubah .env atau kode setelah berhasil

Jika hanya mengubah SMTP/Fonnte atau pengaturan aplikasi di .env:

```bat
docker compose up -d --no-deps --force-recreate --wait web scheduler
```

Ini membaca environment baru. Jika sudah mengaktifkan cache, jalankan lagi tiga perintah optimasi di bagian sebelumnya. Mengedit ADMIN_PASSWORD tidak mereset akun yang sudah tercatat; gunakan password akun yang sudah dibuat. Prosedur ini bukan cara mengganti password MySQL atau APP_KEY pada data yang sudah dipakai.

Jika mengubah kode aplikasi atau konfigurasi Nginx:

```bat
docker compose build web nginx
docker compose stop scheduler
docker compose run --rm --no-deps web php artisan migrate --force
docker compose up -d --force-recreate --wait
```

Source tidak dipasang sebagai bind mount; perubahan kode memerlukan build ulang. Lakukan backup dahulu jika sudah ada data penting. Jangan menjalankan langkah lanjutan setelah build/migration gagal.

## Mematikan dan menyalakan kembali

```bat
docker compose stop
```

Untuk menjalankan kembali:

```bat
docker compose up -d --wait
```

Tidak perlu build, membuat APP_KEY, atau migrasi ulang hanya untuk membuka aplikasi kembali. Data tetap ada selama volume tidak dihapus.

## Pengujian kode

Stack berikut memakai MySQL sementara `barbershop_testing`, bukan volume database aplikasi:

```bat
docker compose -f compose.test.yaml build test
docker compose -f compose.test.yaml run --rm test
docker compose -f compose.test.yaml down
```

Untuk 19 skenario blackbox saja, setelah build test:

```bat
docker compose -f compose.test.yaml run --rm test php vendor/bin/phpunit tests/Feature/BlackBoxTest.php --testdox --do-not-cache-result
docker compose -f compose.test.yaml down
```

Test pengiriman gagal memakai respons tiruan dengan sengaja. Warning OTP dalam skenario tersebut berbeda dari kegagalan OTP sungguhan pada aplikasi. Lihat hasil akhir test.

## Perubahan kode dalam paket

- Dockerfile: PHP CLI/artisan serve diganti PHP-FPM; image Nginx ditambahkan; dependency sesuai lockfile dan aset dibangun di image.
- Compose: port 8000 dilayani Nginx, database/FPM tidak membuka port host, volume persisten, healthcheck, logging terbatas, dan startup tanpa migrasi.
- `.env.example` di root: production/debug=false dengan URL HTTP localhost dan cookie yang sesuai.
- `.dockerignore`: kredensial, cache, dependency lokal, dan data runtime tidak masuk image.
- `docker/php/` dan `docker/nginx/`: konfigurasi server.
- `config/admin.php` dan `AdminUserSeeder.php`: pengaturan admin dibaca melalui config agar kompatibel dengan config cache.
- `compose.test.yaml` dan test admin: pengujian terpisah dari database aplikasi.

Fitur bisnis diambil dari arsip terbaru Anda. Bukti dan batas pemeriksaan ada dalam `HASIL_PEMERIKSAAN.md`. Panduan pengembangan lama yang masih ada di proyek bukan langkah menjalankan paket ini; gunakan README ini.
