# HOMCUTS Production

Mulai dari **PANDUAN_PRODUCTION.md**. Semua perintah production dijalankan di folder ini, menggunakan satu `.env` di sebelah `compose.yaml`.

Urutan setelah Docker terpasang dan DNS domain mengarah ke VPS:

```bash
bash scripts/setup.sh
nano .env
bash scripts/deploy.sh
```

Isi domain, email admin/sertifikat, SMTP, dan Fonnte terlebih dahulu. Untuk membawa data lama, baca bagian pemindahan data sebelum deploy. Jangan jalankan konfigurasi development lama dari folder luar arsip.

`HASIL_VALIDASI.md` mencatat pemeriksaan yang benar-benar dijalankan dan yang belum diuji pada server.
