# HOMCUTS — Laravel

Revisi OTP email dan WhatsApp Fonnte, filter dua input, pengujian otomatis dan ERD terpadu: lihat [panduan update](../PANDUAN_UPDATE_OTP_DAN_FILTER.md). Panduan tersebut menjelaskan aktivasi akun lama, konfigurasi pengirim, dan hasil pengujian.

Proyek ini menggunakan Laravel Blade, Tailwind CSS, Vite, dan JavaScript biasa. Tidak menggunakan React, TypeScript, Vinext, Inertia, Alpine, atau Livewire.

## Menjalankan dengan Docker

Dari folder `da-project`, jalankan:

```bash
docker compose up --build -d
```

Buka situs di `http://localhost:8000` dan panel admin di `http://localhost:8000/admin`.

Docker menjalankan aplikasi Laravel dan MySQL 8.4. Saat container web dimulai, Laravel membuat tautan storage foto dan menjalankan migrasi database secara otomatis.

Perintah yang berguna:

```bash
docker compose logs -f web
docker compose exec web php artisan migrate:status
docker compose down
```

Data MySQL disimpan di volume `mysql_data`, sedangkan foto hasil upload disimpan di volume `laravel_storage`. `docker compose down` tidak menghapus data. Jangan menambahkan opsi `--volumes` jika data masih ingin dipertahankan.

## Akun admin awal

Email dan kata sandi awal dibaca dari nilai `ADMIN_EMAIL` dan `ADMIN_PASSWORD` pada file `.env`. Contoh email pada konfigurasi bawaan adalah:

```text
Email: admin@brassandblade.test
Kata sandi: lihat ADMIN_PASSWORD di .env
```

Setelah login, buka **Akun saya** dan ganti kata sandi sementara sebelum situs dipublikasikan.

## Alur ERP, admin, dan POS

Panel admin mengelola produk, capster, layanan, galeri, booking, pesan pelanggan, pengaturan situs, serta riwayat transaksi.

Riwayat transaksi menjadi sumber utama catatan keuangan. Setiap booking langsung memiliki transaksi terkait sejak dibuat, bukan baru saat layanan selesai. Penjualan tanpa booking masuk sebagai **Walk-in / Kasir**, sedangkan pesanan produk dari situs masuk sebagai **Pesanan aplikasi**. Status pekerjaan dan status pembayaran tetap dipisahkan agar, misalnya, pesanan yang sudah lunas tetapi belum diambil tetap terlihat sebagai pekerjaan tertunda.

Jam buka, jam tutup, durasi layanan, dan batas waktu pembayaran dapat diubah melalui **Admin → Pengaturan**. Waktu mulai terakhir dihitung otomatis agar layanan selesai sebelum toko tutup, kemudian dibatasi lagi oleh jam kerja masing-masing capster. Booking yang belum membayar belum mengunci jadwal. Slot baru terkunci setelah DP 50% atau pelunasan diterima; jadwal yang bertabrakan dengan booking ber-DP/lunas atau transaksi walk-in akan ditolak.

Menu **Kasir POS** dapat digunakan untuk:

- mencatat pelanggan walk-in tanpa booking;
- menjual layanan, produk, atau keduanya dalam satu transaksi;
- memberi diskon dan mencatat pembayaran tunai;
- mengonfirmasi uang tunai setelah benar-benar diterima;
- membuka transaksi booking terkait untuk pembayaran atau penyelesaian layanan.

Pesanan produk dari halaman publik tidak memakai alamat atau pengiriman. Stok langsung diamankan saat checkout. Pembayaran tetap **Belum bayar** sampai kasir menerima uang tunai dan menekan tombol konfirmasi. Setelah lunas, status menjadi **Sudah dibayar/menunggu**, kemudian kasir dapat menandainya **Sudah diambil**. Jika batas pembayaran habis, transaksi dibatalkan dan stok dikembalikan satu kali.

Panel admin mempunyai notifikasi database untuk booking baru, pesanan baru, dan pembayaran yang diterima. Ringkasan pendapatan harian/bulanan hanya tampil di dashboard; layar POS fokus pada transaksi kasir.

## Pembayaran tunai

Semua booking, pesanan produk, dan transaksi walk-in memakai pembayaran tunai. Pelanggan menerima kode transaksi, kemudian kasir membuka transaksi tersebut dan memilih **Konfirmasi uang diterima** dari menu Booking atau Kasir POS. Halaman pelanggan, status admin, dan notifikasi admin memperbarui data otomatis tanpa refresh manual. Tidak ada QRIS atau koneksi payment gateway yang aktif.

Booking dan pesanan online memiliki batas waktu agar slot capster atau stok produk tidak tertahan selamanya. Batas ini dapat diatur melalui **Admin → Pengaturan** (`payment_expiry_minutes`).

Foto produk, capster, dan galeri diunggah langsung melalui formulir admin. Format yang diterima adalah JPG, PNG, dan WebP hingga 5 MB.

## Keamanan dan data

Login admin memakai autentikasi sesi Laravel, kata sandi hash, perlindungan CSRF, pembatasan percobaan login, dan middleware hak akses admin. Harga checkout selalu dihitung ulang dari MySQL, bukan dipercaya dari data browser. Perubahan stok dan pembuatan transaksi dilakukan dalam satu transaksi database.

## Menjalankan pengujian

Lihat [panduan update](../PANDUAN_UPDATE_OTP_DAN_FILTER.md#mengulang-pengujian) untuk persiapan database pengujian dan perintah lengkap.

Service Docker `test` memakai image khusus dengan dependency development. Setelah database `barbershop_testing` tersedia, dari folder `da-project` jalankan:

```bash
docker compose --profile test build test
docker compose --profile test run --rm test
```

Jangan menjalankan `RefreshDatabase` terhadap database operasional. Service `test` memakai database `barbershop_testing` dan tidak memasang storage operasional.
