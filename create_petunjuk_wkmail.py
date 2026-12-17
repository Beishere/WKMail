from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.section import WD_SECTION
from docx.shared import Cm

output = r"D:\WKMail-main\Petunjuk-Gambar-Coding-WKMAIL.docx"

doc = Document()
section = doc.sections[0]
section.top_margin = Cm(2)
section.bottom_margin = Cm(2)
section.left_margin = Cm(2.5)
section.right_margin = Cm(2.5)

title = doc.add_heading("PETUNJUK GAMBAR DAN CODING", 0)
title.alignment = WD_ALIGN_PARAGRAPH.CENTER
subtitle = doc.add_paragraph("Laporan CAPSTONE Project WKMAIL")
subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER

p = doc.add_paragraph("Dokumen ini memetakan screenshot tampilan web dan lokasi implementasi source code untuk dimasukkan pada BAB IV laporan.")
p.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

doc.add_heading("A. Lokasi Gambar pada BAB IV", level=1)
doc.add_paragraph("Semua gambar implementasi ditempatkan pada sub-bab IV.7 Antarmuka Sistem, setelah penjelasan responsivitas dan tema peran.")

doc.add_heading("B. Daftar Gambar yang Dibutuhkan", level=1)
rows = [
    ("Gambar 4.1", "Halaman login dan pemilihan akun uji", "/login", "resources/views/auth/login.blade.php", "routes/web.php baris 22-23"),
    ("Gambar 4.2", "Dashboard Admin Rektorat", "/dashboard", "resources/views/dashboard.blade.php", "DashboardController dan routes/web.php baris 30"),
    ("Gambar 4.3", "Form pengajuan surat internal", "/surat/buat", "resources/views/surat/form.blade.php", "routes/web.php baris 45-54"),
    ("Gambar 4.4", "Antrean verifikasi dan klasifikasi surat", "/verifikasi", "resources/views/verifikasi/index.blade.php", "VerifikasiController dan routes/web.php baris 67-69"),
    ("Gambar 4.5", "Halaman disposisi Rektor", "/surat-masuk", "resources/views/rektor/index.blade.php", "RektorController dan routes/web.php baris 86-89"),
    ("Gambar 4.6", "Tugas Wakil Rektor atau Unit Teknis", "/disposisi", "resources/views/disposisi/index.blade.php", "DisposisiController dan routes/web.php baris 94-99"),
    ("Gambar 4.7", "Progress tracker dan audit trail", "/surat/{id}", "resources/views/surat/show.blade.php dan resources/views/components/progress-tracker.blade.php", "SuratController dan routes/web.php baris 60"),
    ("Gambar 4.8", "Laporan surat dan ekspor", "/laporan", "resources/views/laporan/index.blade.php dan resources/views/laporan/cetak.blade.php", "LaporanController dan routes/web.php baris 103-105"),
]

table = doc.add_table(rows=1, cols=5)
table.style = "Table Grid"
headers = ["Nomor", "Isi Gambar", "URL", "File View", "Route/Controller"]
for i, header in enumerate(headers):
    table.rows[0].cells[i].text = header
for row in rows:
    cells = table.add_row().cells
    for i, value in enumerate(row):
        cells[i].text = value

doc.add_heading("C. Urutan Screenshot", level=1)
steps = [
    'Gambar 4.1: buka /login, tampilkan form login dan akun uji.',
    'Gambar 4.2: login sebagai Admin Rektorat, lalu tangkap dashboard beserta ringkasan surat.',
    'Gambar 4.3: login sebagai Pengirim, buka /surat/buat, lalu tangkap form beserta informasi penomoran.',
    'Gambar 4.4: login sebagai Admin Rektorat, buka /verifikasi, lalu tangkap antrean dan pilihan klasifikasi.',
    'Gambar 4.5: login sebagai Rektor, buka /surat-masuk, lalu tangkap instruksi disposisi dan unit tujuan.',
    'Gambar 4.6: login sebagai Wakil Rektor atau Unit Teknis, buka /disposisi, lalu tangkap daftar tugas dan tindak lanjut.',
    "Gambar 4.7: buka detail sebuah surat dan tangkap progress tracker, lampiran, serta riwayat status.",
    'Gambar 4.8: buka /laporan, tangkap filter laporan, tabel hasil, dan tombol cetak atau ekspor.',
]
for step in steps:
    doc.add_paragraph(step, style="List Number")

doc.add_heading("D. Lokasi Coding pada Laporan", level=1)
coding = [
    ("Routing dan middleware", "routes/web.php", "Tunjukkan pemisahan route autentikasi, surat, verifikasi, disposisi, laporan, dan penggunaan middleware role."),
    ("Controller", "app/Http/Controllers", "Tunjukkan penerimaan permintaan, validasi, pemanggilan service/model, dan pengembalian view."),
    ("Model Surat", "app/Models/Surat.php", "Tunjukkan daftar status, tahapan progress, dan relasi surat dengan pengirim, lampiran, disposisi, serta riwayat."),
    ("Logika disposisi", "app/Services/DisposisiService.php", "Tunjukkan proses disposisi Rektor, penerusan, perubahan status, dan pencatatan riwayat."),
    ("Penomoran surat", "app/Services/NomorSuratService.php", "Tunjukkan format nomor surat dan nomor agenda beserta urutan per tahun."),
    ("Integrasi Word/PDF", "app/Services/WordSuratService.php dan app/Services/PdfTextExtractionService.php", "Tunjukkan pembuatan dokumen Word dan ekstraksi teks atau OCR PDF."),
    ("Database", "database/migrations dan database/seeders", "Tunjukkan pembentukan tabel dan data awal untuk role, unit, akun uji, master kode, dan surat contoh."),
    ("Tampilan", "resources/views", "Tunjukkan file Blade untuk dashboard, formulir, verifikasi, disposisi, pelacakan, laporan, dan profil."),
]
code_table = doc.add_table(rows=1, cols=3)
code_table.style = "Table Grid"
for i, header in enumerate(["Topik", "Lokasi", "Yang Ditunjukkan"]):
    code_table.rows[0].cells[i].text = header
for row in coding:
    cells = code_table.add_row().cells
    for i, value in enumerate(row):
        cells[i].text = value

doc.add_heading("E. Contoh Cuplikan Kode untuk BAB IV", level=1)

doc.add_heading("1. Pembatasan Route berdasarkan Peran", level=2)
doc.add_paragraph("Route::middleware('role:admin')->group(function () {\n    Route::post('/surat/{surat}/validasi', [VerifikasiController::class, 'validasi']);\n});")

doc.add_heading("2. Tahapan Status Surat", level=2)
doc.add_paragraph("public const TAHAPAN = [\n    'Terkirim', 'Divalidasi', 'Dibaca',\n    'Didisposisi', 'Diproses', 'Selesai'\n];")

doc.add_heading("3. Pencatatan Riwayat", level=2)
doc.add_paragraph("RiwayatStatus::create([\n    'id_surat' => $surat->id_surat,\n    'id_pengguna' => auth()->id(),\n    'status' => $status,\n    'keterangan' => $keterangan,\n    'waktu' => now(),\n]);")

doc.add_heading("F. Penempatan pada Struktur Laporan", level=1)
placements = [
    "IV.6 Cuplikan Kode dan Penjelasan: letakkan route, model, validasi, pencatatan riwayat, dan penomoran.",
    "IV.7 Antarmuka Sistem: letakkan Gambar 4.1 sampai Gambar 4.8 beserta keterangan singkat.",
    "IV.8 Integrasi Dokumen dan Penyimpanan: letakkan gambar hasil unduh Word, lampiran PDF, atau Drive jika diperlukan.",
    "IV.9 Hasil Implementasi Fitur Utama: rangkum fitur yang telah terimplementasi.",
]
for placement in placements:
    doc.add_paragraph(placement, style="List Bullet")

doc.save(output)
print(output)
