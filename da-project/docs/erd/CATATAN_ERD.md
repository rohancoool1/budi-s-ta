# ERD HOMCUTS terpadu

Diagram memakai satu kanvas dengan 16 tabel domain dan penunjang, mengikuti referensi tampilan tabel PK/FK/UQ. Berkas PNG untuk dimasukkan ke naskah, SVG/PDF untuk diperbesar tanpa pecah, dan drawio untuk diedit melalui diagrams.net. Diagram yang sama disisipkan ke satu halaman A3 lanskap dalam revisi Word.

Relasi dicocokkan dengan hasil seluruh migration pada basis data sementara. Delapan tabel teknis Laravel tetap disertakan dalam schema_terverifikasi.json dan Skema_HOMCUTS_Lengkap.dbml. Diagram bisnis tidak menampilkan tabel cache, pekerjaan latar, sesi, reset sandi dan riwayat migrasi.

Antrean aktif menggunakan queue_sequences dan nomor global unik orders.queue_number. daily_queue_sequences masih ada sebagai tabel legacy. Tidak ada FK fisik dari tabel sequence ke orders. product_id pada order_items adalah referensi logis tanpa constraint FK. Notifikasi menggunakan relasi polimorfik.

Fonnte dan SMTP adalah layanan eksternal, bukan entitas database. Filter dan rekap capster tidak membutuhkan tabel baru. Kolom bertanda ? menerima null; created_at dan updated_at rutin tidak digambar. Data pada diagram mengikuti migration dalam paket ini, bukan hasil akses ke database produksi pengguna.
