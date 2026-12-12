---
title: WKMail Disposisi Surat Universitas Katolik Widya Karya Malang
emoji: 📨
colorFrom: blue
colorTo: indigo
sdk: docker
app_port: 8080
pinned: false
---

# WKMail — Sistem Disposisi & Pelacakan Surat Online
### Universitas Katolik Widya Karya Malang (UKWK)

Aplikasi web manajemen dan disposisi surat masuk universitas berbasis **Laravel 11 + Blade + Tailwind CSS + Alpine.js + SQLite**, dirancang untuk tata kelola persuratan digital di lingkungan Universitas Katolik Widya Karya Malang (UKWK).

---

## 🚀 Fitur Utama
- **Alur Kerja Disposisi 5 Tingkat**: Pengirim (Fakultas/Unit/Yayasan) → Admin Surat Rektorat (Filter Utama & Klasifikasi) → Rektor → Wakil Rektor (I/II/III) → Unit Teknis (BAA/BAU/BKA/LPPM/LPM).
- **Hak Akses per Peran**: Pengajuan melalui form hanya untuk pengirim internal (Fakultas/HMJ); Admin memverifikasi, Rektor memberi disposisi, Wakil Rektor meneruskan, dan Unit Teknis menindaklanjuti. Sebelum diperiksa Admin Rektorat, pengirim dapat mengedit pengajuan awal atau menghapusnya secara permanen; penghapusan juga membersihkan riwayat dan notifikasi WKMail terkait, tetapi tidak menghapus dokumen asli di Google Drive. Pengajuan yang sudah diminta revisi dapat diedit dan dikirim ulang, tetapi tidak dihapus.
- **Registrasi Surat Eksternal**: Admin Rektorat mencatat surat fisik atau email atas nama pengirim eksternal, mengisi ringkasan, nomor dan tanggal surat, memilih sumber berdasarkan pengirim, serta mengunggah PDF asli. Teks PDF (termasuk hasil OCR untuk scan) dicatat terpisah dari ringkasan di dokumen Word; PDF asli tetap terarsip sebagai lampiran. Jika perlu perbaikan, surat kembali ke Admin; PDF pengganti menjadi aktif sementara PDF lama tetap tersedia dalam riwayat.
- **Klasifikasi Surat**: Admin menetapkan Kode Sumber (A/B/C) dan Kode Bidang Departemen; Rektor menentukan tujuan disposisi tanpa saran tujuan dari Admin.
- **Form Pengajuan Utama via Google Drive**: Pengirim memilih kode pengirim dan kode bidang; WKMail menerbitkan nomor otomatis dengan format `urut/pengirim/bidang/bulan-romawi/tahun`. Urutan terpisah per kode pengirim dan tahun, sehingga fakultas/prodi memiliki urutan masing-masing dan kembali ke awal setiap tahun. Admin Rektorat dapat mengoreksi kode bidang saat validasi; nomor surat ikut diperbarui dan perubahan dicatat. Tombol cetak membuka dokumen aslinya di Drive. Pengguna tetap perlu membagikan dokumen Drive kepada akun kampus yang berhak; login WKMail tidak mengubah izin Drive.
- **Nomor Agenda oleh Admin**: Saat memvalidasi dan menentukan kode sumber, Admin Rektorat menerbitkan nomor agenda `A-001`, `B-001`, atau `C-001`. Urutan terpisah per kode sumber dan tahun; nomor agenda dan tautan ditampilkan pada detail, antrean, pencarian, serta laporan.
- **Editor Surat Opsional**: Pengirim dapat memilih jalur terpisah untuk menulis di WKMail atau mengunduh dan mengimpor dokumen Word. Nomor yang dihasilkan otomatis disinkronkan ke isi surat.
- **Akun Admin Fakultas Tingkat V**: Admin FT, FEB, FH, dan FP bertindak sebagai pengirim tingkat V, dengan pilihan kode pengirim sesuai fakultasnya. Dekan dan admin fakultas dapat memilih kode fakultas atau prodi; akun HMJ Sistem Informasi dibatasi pada kode SI.
- **Integrasi Penuh Microsoft Word (.docx)**:
  - Ekspor/unduh draf surat ber-Kop Surat Resmi UKWK dalam format `.docx`.
  - Impor kembali berkas `.docx` hasil edit dengan ekstraksi otomatis ke form web.
  - Pengirim internal dapat menyimpan tanda tangan gambar pada profil; salinan tanda tangan dimasukkan ke pratinjau, Word, dan hasil cetak surat saat dikirim. Gambar ini bersifat visual dan bukan tanda tangan elektronik tervalidasi.
- **Pelacakan Status Real-Time (*Audit Trail*)**: `Terkirim` → `Perlu Revisi` → `Divalidasi` → `Dibaca` → `Didisposisi` → `Diproses` / `Pending` → `Selesai` / `Diarsipkan`.
- **Arsip & Pemulihan Terkontrol**: Rektor dapat membatalkan pengarsipan dengan alasan; status sebelumnya dipulihkan dan tindakan dicatat di audit trail.
- **Desain Responsif & Tema Berdasarkan Tingkat Jabatan**: UI adaptif untuk layar PC, laptop, tablet, dan smartphone dengan palet resmi UKWK (*Navy Blue* `#2d338c` dan *Orange* `#ed6623`).

---

## 📋 Alur Proses Disposisi

```text
Pengirim (Kode A/B/C) ──► Admin Surat Rektorat (Filter Utama) ──► Rektor ──► Wakil Rektor (I/II/III) ──► Unit Teknis (BAA/BAU/BKA)
```

### Klasifikasi Kode
- **Kode Sumber Surat (`KATEGORI_SUMBER`)**:
  - **Kode A**: Lingkungan Yayasan PTK Adisucipto
  - **Kode B**: Internal Universitas (Fakultas, Unit, HMJ)
  - **Kode C**: Pihak / Entitas Eksternal & Mitra
- **Kode Bidang Departemen (`KODE_BIDANG`)**:
  - **A**: Perencanaan
  - **B**: Keuangan
  - **C**: Kepegawaian
  - **D**: Perlengkapan
  - **E**: Organisasi
  - **F**: Ketatausahaan
  - **G**: Kerja Sama
  - **H**: Hukum dan Humas
  - **I**: Pendidikan
  - **K**: Kebudayaan
  - **L**: Pendidikan Masyarakat
  - **M**: Kurikulum
  - **N**: Penelitian/Pengembangan
  - **O**: Kemahasiswaan
  - **P**: Pengabdian pada Masyarakat
  - **Q**: Akademik
  - **R**: Prasarana dan Sarana
  - **S**: Pengawasan
  - **T**: Lain-lain
  - **U**: Senat Universitas
  - **V**: Pemasaran dan Promosi

---

## 👥 Akun Uji Lokal

Akun berikut hanya untuk pengujian lokal/demo. Gunakan email `@widyakarya.ac.id` dan password `password` untuk semua akun; jangan gunakan akun ini di produksi.

Jika database lokal Anda masih menggunakan akun demo lama, perbarui email dan password akun seed yang tersisa. Akun mitra demo lama akan dinonaktifkan agar riwayat suratnya tetap terjaga:

```bash
php artisan db:seed --class="Database\Seeders\UpdateDemoAccountCredentialsSeeder"
```

| Tingkat / Peran | Nama Pejabat / Unit | Email Uji | Password Uji |
|---|---|---|---|
| **Rektor UKWK (Tingkat I)** | Prof. Dr. Ir. Kukuk Yudiono, M.S. | `rektor@widyakarya.ac.id` | `password` |
| **Admin Surat Rektorat (Tingkat II)** | Sekretariat Rektorat | `admin@widyakarya.ac.id` | `password` |
| **Wakil Rektor I (Tingkat III)** | Harsa Dhani, Ph.D. (Akademik & Kerja Sama) | `wr1ukwk@widyakarya.ac.id` | `password` |
| **Wakil Rektor II (Tingkat III)** | Galuh Budi Astuti, M.M. (Keuangan & Sarpras) | `wr2ukwk@widyakarya.ac.id` | `password` |
| **Wakil Rektor III (Tingkat III)** | Dr. Celina Tri Siwi, M.Hum. (Kemahasiswaan) | `wr3ukwk@widyakarya.ac.id` | `password` |
| **Unit Teknis BAA (Tingkat IV)** | Biro Administrasi Akademik | `baa@widyakarya.ac.id` | `password` |
| **Unit Teknis BAU (Tingkat IV)** | Biro Administrasi Umum & Keuangan | `bau@widyakarya.ac.id` | `password` |
| **Unit Teknis BKA (Tingkat IV)** | Biro Kemahasiswaan & Alumni | `bka@widyakarya.ac.id` | `password` |
| **Unit Teknis LPPM (Tingkat IV)** | Lembaga Penelitian dan Pengabdian Masyarakat | `lppm@widyakarya.ac.id` | `password` |
| **Unit Teknis LPM (Tingkat IV)** | Lembaga Penjaminan Mutu | `lpm@widyakarya.ac.id` | `password` |
| **Unit Teknis PUSTIK (Tingkat IV)** | Pusat Teknologi Informasi dan Komunikasi | `pustik@widyakarya.ac.id` | `password` |
| **Yayasan (Tingkat Kehormatan)** | Yayasan PTK Adisucipto | `yayasan@widyakarya.ac.id` | `password` |
| **Fakultas Teknik (Tingkat V)** | Fakultas Teknik (Pengirim) | `teknik@widyakarya.ac.id` | `password` |
| **Fakultas Ekonomi (Tingkat V)** | Fakultas Ekonomi & Bisnis | `feb@widyakarya.ac.id` | `password` |
| **Fakultas Hukum (Tingkat V)** | Dr. Diah Imaningrum Susanti, S.H., M.Hum. | `fh@widyakarya.ac.id` | `password` |
| **Fakultas Pertanian (Tingkat V)** | Fakultas Pertanian | `pertanian@widyakarya.ac.id` | `password` |
| **HMJ Sistem Informasi (Tingkat V)** | HMJ Sistem Informasi eCommerce | `hmjsi@widyakarya.ac.id` | `password` |

---

## 🛠️ Panduan Instalasi untuk Anggota Tim

### 1. Prasyarat Sistem
- **PHP** >= 8.2 (ekstensi `zip`, `sqlite3`, `curl`, `mbstring`, `dom`)
- **Composer** (https://getcomposer.org/)
- **Node.js** >= 18 & **NPM** (https://nodejs.org/)
- **Git** (https://git-scm.com/)
- Untuk OCR PDF hasil scan: **Poppler** (`pdftoppm`) dan **Tesseract OCR** dengan data bahasa Indonesia (`ind`) dan Inggris (`eng`)

### 2. Langkah Clone & Setup

```bash
# 1. Clone repositori ke komputer Anda
git clone https://github.com/Beishere/WKMail.git
cd WKMail

# 2. Pasang dependensi PHP (Composer)
composer install

# 3. Pasang dependensi Frontend (Node/NPM)
npm install

# 4. Salin berkas lingkungan (.env)
cp .env.example .env

# 5. Generate Application Key
php artisan key:generate

# 6. Jalankan migrasi database SQLite beserta data seed demo
php artisan migrate:fresh --seed

# 7. Kompilasi aset CSS dan Javascript
npm run build

# 8. Jalankan server lokal
php artisan serve
```

Untuk database yang sudah berisi data dan tidak ingin di-reset, jalankan `php artisan migrate`, lalu `php artisan db:seed --class="Database\Seeders\NomorSuratUnitSeeder"` untuk menambahkan kode unit program studi dan akun demo Admin Fakultas.

Akses aplikasi di browser melalui: **http://localhost:8000** (atau port yang ditampilkan terminal).

Untuk server yang menjalankan OCR PDF, pastikan `pdftoppm` dan `tesseract` tersedia pada `PATH`, atau atur `PDFTOPPM_BINARY` dan `TESSERACT_BINARY` di `.env`. Bahasa OCR diatur melalui `TESSERACT_LANG` (default `ind+eng`). PDF yang sudah memiliki lapisan teks diekstrak tanpa OCR.
