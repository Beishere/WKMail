# Checklist Pengujian Admin

## Akun

- Gunakan akun Admin Rektorat.
- Catat waktu, browser, dan akun yang diuji.

## Kasus wajib

| No | Pengujian | Langkah ringkas | Hasil yang diharapkan | Status |
|---|---|---|---|---|
1|Login Admin|Login dengan akun admin|Masuk ke dashboard|Belum diuji|
2|Antrean surat|Buka Verifikasi > Antrian|Surat baru tampil dan dapat dicari|Belum diuji|
3|Buka surat|Klik Periksa & Klasifikasi|Detail dan pratinjau Drive terbuka|Belum diuji|
4|Validasi surat|Isi sumber, bidang, sifat, lalu validasi|Status Divalidasi dan nomor agenda terbentuk|Belum diuji|
5|Minta revisi|Kirim catatan revisi|Status Perlu Revisi dan pengirim menerima notifikasi|Belum diuji|
6|Registrasi eksternal|Masukkan data dan tautan Drive|Surat eksternal masuk antrean|Belum diuji|
7|Tolak tautan selain Drive|Masukkan tautan non-Drive|Sistem menolak input|Belum diuji|
8|Perbaikan eksternal|Perbaiki surat yang perlu revisi|Surat masuk antrean kembali|Belum diuji|
9|Hak akses|Coba akses menu Rektor dan master|Admin hanya dapat mengakses menu yang diizinkan|Belum diuji|
10|Riwayat audit|Lihat detail surat setelah setiap aksi|Aktor, status, waktu, dan catatan tercatat|Belum diuji|
