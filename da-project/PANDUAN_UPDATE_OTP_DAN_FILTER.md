> Untuk paket production ini, gunakan `.env` di akar paket dan langkah pada `PANDUAN_PRODUCTION.md`. Perintah development dalam catatan lama berikut tidak digunakan untuk deploy production.

# Pembaruan HOMCUTS dan pengujian fitur terbaru

Paket ini memuat aplikasi, kode pengujian, ERD terpadu, dan bukti eksekusi. Dasarnya adalah arsip da-project-capster-sort.zip yang tersedia. OTP WhatsApp Fonnte serta filter dua input diterapkan kembali sesuai pembaruan yang disepakati. Modifikasi lain pada instalasi lokal pengguna belum dibandingkan karena ZIP instalasi tersebut belum tersedia.

## Perilaku yang diperbarui

- Pelanggan memverifikasi email melalui SMTP dan nomor telepon melalui WhatsApp Fonnte. Kedua kontak wajib valid sebelum akun aktif.
- Akun lama dengan email valid tetap mempertahankan email tersebut dan diminta memverifikasi nomor WhatsApp.
- OTP enam angka disimpan sebagai hash, berlaku 10 menit, maksimal lima salah, cooldown 60 detik, maksimal lima kirim per jam menurut akun/kanal dan tujuan/kanal. Pengiriman ulang mengganti kode lama.
- Kegagalan provider tidak menghapus akun atau menandai nomor valid. API diterima/antre tidak disamakan dengan pesan sampai.
- Detail capster menggunakan tepat satu input Tanggal dan satu pilihan Periode: hari, bulan, tahun. Tanggal kosong menampilkan semua waktu. Pengurutan melalui judul kolom dipertahankan.

## Memperbarui instalasi Docker

Pertahankan konfigurasi .env dan APP_KEY instalasi yang sudah dipakai. Paket hanya menyediakan .env.example tanpa kredensial nyata. Cocokkan DAFTAR_PERUBAHAN.txt dengan perubahan lokal sebelum menyalin berkas. Tidak ada migration database baru untuk Fonnte, filter atau kode tes; migration pelanggan dan verifikasi sebelumnya tetap disertakan.

Tambahkan token device Fonnte pada barbershop-laravel/.env, dan pertahankan konfigurasi SMTP yang sudah bekerja:

```dotenv
CUSTOMER_OTP_MAILER=smtp
FONNTE_TOKEN=isi_token_device_anda
```

Jalankan dari folder da-project:

```sh
docker compose up -d --build web scheduler
docker compose exec web php artisan optimize:clear
docker compose exec web php artisan migrate --force
```

## Menjalankan tes Docker pada MySQL terpisah

Suite test memakai MySQL barbershop_testing, terpisah dari database operasional. RefreshDatabase akan memperbarui database tes. Penjaga dalam tests/TestCase.php menolak database lain, termasuk pengalihan DB_URL.

```sh
docker compose up -d db
docker compose --profile test build test
```

Jika volume db sudah pernah dipakai dan database tes belum dibuat, jalankan skrip inisialisasi berikut sekali:

```sh
docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" < /docker-entrypoint-initdb.d/01-testing-database.sql'
```

Jalankan suite blackbox dan ambil laporan JUnit sebelum menghapus container hasil tes:

```sh
docker compose --profile test run --name homcuts-blackbox test php vendor/bin/phpunit -c phpunit.blackbox.xml --testdox --do-not-cache-result --log-junit /tmp/blackbox-junit.xml
docker cp homcuts-blackbox:/tmp/blackbox-junit.xml ./blackbox-junit.xml
docker rm homcuts-blackbox
```

Untuk seluruh pengujian aplikasi:

```sh
docker compose --profile test run --rm test php vendor/bin/phpunit --testdox --do-not-cache-result
```

## Menjalankan tanpa Docker

Lock dependensi memerlukan PHP minimal 8.4.1; uji paket ini memakai PHP 8.4.23. Siapkan ekstensi yang diminta Composer, termasuk PDO SQLite untuk tes lokal. Dari barbershop-laravel:

```sh
composer install
php artisan config:clear
php vendor/bin/phpunit -c phpunit.blackbox.xml --testdox --do-not-cache-result
php vendor/bin/phpunit --testdox --do-not-cache-result
```

Default phpunit.xml dan phpunit.blackbox.xml memakai SQLite :memory:. Jika environment shell menimpa koneksi ke database operasional, penjaga tes menghentikan eksekusi. Jangan menonaktifkan penjaga atau memakai database operasional untuk pengujian.

## Hasil dan bukti

- docs/pengujian/HASIL_PENGUJIAN.md: 90 tes blackbox dengan 746 assertion dan 154 tes total dengan 1565 assertion, semuanya lulus. 90 sudah termasuk 154.
- docs/pengujian/*-junit.xml: hasil eksekusi PHPUnit.
- docs/pengujian/PEMETAAN_BLACKBOX.md: pemetaan 40 skenario Bab 3 ke kode dan langkah manual.
- docs/pengujian/lembar_blackbox_nyata.json: lembar kosong untuk pengujian nyata; tidak diisi sebagai lulus secara otomatis.
- docs/erd: PNG, SVG, PDF, drawio, DBML lengkap dan ekspor skema tanpa data pelanggan.

Hasil di atas diperoleh pada PHP 8.4.23 dan SQLite dengan email/HTTP fake. Docker/MySQL pada komputer pengguna belum dijalankan di sini. Uji pengiriman ke email/WhatsApp asli, UAT dan SUS memerlukan pelaksanaan nyata dan tidak diwakili oleh hasil PHPUnit. Panduan dan rancangan UAT/SUS ada dalam revisi Bab 3.

Referensi API pengiriman: https://docs.fonnte.com/api-send-message/
