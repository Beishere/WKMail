# Panduan VM dan Hosting WKMail

## VM

- Sistem operasi: Ubuntu Server 22.04 LTS atau 24.04 LTS.
- Sumber daya awal:
  - 2 vCPU
  - 4 GB RAM
  - 40 GB SSD
- Tambahkan swap 2 GB bila RAM terbatas.

## Persyaratan

- PHP 8.2 atau lebih baru beserta `sqlite3`, `curl`, `mbstring`, `dom`, dan `zip`.
- Composer.
- Node.js 18 atau lebih baru dan npm.
- Nginx atau Apache.
- SSL/HTTPS.

## Persiapan

```bash
sudo apt update
sudo apt install -y nginx php8.2-fpm php8.2-sqlite3 php8.2-mbstring php8.2-xml php8.2-curl php8.2-zip composer
```

## Deployment

1. Taruh aplikasi di `/var/www/wkmail`.
2. Salin `.env.example` menjadi `.env`.
3. Atur `APP_URL`, `APP_ENV=production`, `APP_DEBUG=false`, dan sesi.
4. Jalankan `composer install --no-dev --optimize-autoloader`.
5. Jalankan `php artisan key:generate`.
6. Jalankan `php artisan migrate --force`.
7. Jalankan `npm install && npm run build`.
8. Jalankan `php artisan storage:link`.
9. Konfigurasi PHP-FPM dan Nginx.
10. Aktifkan SSL.
11. Berikan izin hanya untuk `storage` dan `bootstrap/cache`.

## Penyimpanan Drive

- Aplikasi tidak perlu menyimpan surat utama atau bukti penyelesaian.
- Dokumen internal dan eksternal menggunakan tautan Google Drive/Docs.
- Pemilik dokumen harus membagikan akses sesuai pengguna/role yang memerlukan.
- Cadangkan database SQLite secara terjadwal.

## Setelah hosting

- Jalankan smoke test login.
- Jalankan checklist admin.
- Jalankan kuisioner pengguna.
- Monitor disk dan log Laravel.
