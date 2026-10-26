# Hasil pengujian otomatis paket pembaruan

Pelaksanaan: 25 Oktober 2026. PHP 8.4.23, Laravel 13.26.1, PHPUnit 12.5.33, SQLite sementara `:memory:`. Tidak memakai database produksi, token Fonnte nyata, atau SMTP nyata.

| Lingkup | Tes/data set | Assertion | Lulus | Gagal |
|---|---:|---:|---:|---:|
| Suite blackbox | 90 | 746 | 90 | 0 |
| Seluruh suite regresi termasuk blackbox | 154 | 1565 | 154 | 0 |

90 tes blackbox termasuk dalam 154 tes total; keduanya tidak dijumlahkan. XML JUnit dan keluaran JSON runner disertakan sebagai bukti eksekusi. Tidak menyamakan 90 data set dengan 40 skenario penelitian Bab 3.

Batas hasil: pengiriman email dan Fonnte memakai fake. Respons diterima provider bukan bukti pesan sampai; penerimaan pesan pada WhatsApp/email asli dan keputusan UAT/SUS belum diuji di sini. Docker Compose/MySQL 8.4 pada komputer pengguna juga belum dijalankan di lingkungan ini. Gunakan panduan Docker untuk memeriksanya.

Penjaga database diuji terpisah: koneksi bernama database operasional dan DB_URL yang mengalihkan ke database operasional sama-sama ditolak sebelum RefreshDatabase. Pengujian hanya diizinkan pada SQLite :memory: atau MySQL barbershop_testing, dengan APP_ENV=testing.

Paket kode dipulihkan dari da-project-capster-sort.zip, lalu integrasi Fonnte dan filter Tanggal/Periode yang disepakati diterapkan kembali sebelum tes. Jika ada modifikasi lokal lain, cocokkan dengan daftar perubahan terlebih dahulu. Schema ERD dibentuk dari migration paket ini; tidak mengambil skema langsung dari server pengguna.
