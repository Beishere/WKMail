<?php

namespace Tests\Feature;

use App\Models\Disposisi;
use App\Models\Lampiran;
use App\Models\Pengguna;
use App\Models\RiwayatStatus;
use App\Models\Role;
use App\Models\Surat;
use App\Models\TemplateSurat;
use App\Models\Unit;
use App\Services\DisposisiService;
use App\Services\NomorSuratService;
use App\Services\PdfTextExtractionService;
use App\Services\WordSuratService;
use Database\Seeders\DemoSuratSeeder;
use Database\Seeders\MasterSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DisposisiAlurTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    public function test_letter_stores_document_and_agenda_numbers_separately_by_source_and_year(): void
    {
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $buatSurat = function (
            string $nomorSurat,
            string $tanggalSurat,
            string $kodeSumber,
            string $nomorAgenda,
            int $tahunAgenda
        ) use ($pengirim): Surat {
            return Surat::create([
                'nomor_surat' => $nomorSurat,
                'nomor_agenda' => $nomorAgenda,
                'tahun_agenda' => $tahunAgenda,
                'tautan_dokumen' => 'https://drive.google.com/file/d/example/view',
                'perihal' => 'Surat uji nomor agenda',
                'tanggal_surat' => $tanggalSurat,
                'sifat_surat' => 'Biasa',
                'kode_sumber' => $kodeSumber,
                'id_pengirim' => $pengirim->id_pengguna,
                'status_terkini' => Surat::TERKIRIM,
            ]);
        };

        $agendaA2026 = $buatSurat('001/TEST', '2026-03-01', 'A', 'A-001', 2026);
        $agendaB2026 = $buatSurat('002/TEST', '2026-03-02', 'B', 'B-001', 2026);
        $agendaA2027 = $buatSurat('001/TEST', '2027-01-01', 'A', 'A-001', 2027);

        $this->assertSame('001/TEST', $agendaA2026->nomor_surat);
        $this->assertSame(2026, $agendaA2026->tahun_nomor_surat);
        $this->assertSame('A-001', $agendaA2026->nomor_agenda);
        $this->assertSame(2026, $agendaA2026->tahun_agenda);
        $this->assertSame('B-001', $agendaB2026->nomor_agenda);
        $this->assertSame(2027, $agendaA2027->tahun_nomor_surat);
        $this->assertSame('A-001', $agendaA2027->nomor_agenda);
        $this->assertSame('https://drive.google.com/file/d/example/view', $agendaA2026->tautan_dokumen);

        $this->expectException(QueryException::class);
        $buatSurat('001/TEST', '2026-04-01', 'B', 'B-002', 2026);
    }

    public function test_agenda_sequences_are_partitioned_by_source_and_year(): void
    {
        DB::table('nomor_agenda_sequences')->insert([
            'kode_sumber' => 'A',
            'tahun' => 2026,
            'next_number' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('nomor_agenda_sequences')->insert([
            'kode_sumber' => 'B',
            'tahun' => 2026,
            'next_number' => 2,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('nomor_agenda_sequences')->insert([
            'kode_sumber' => 'A',
            'tahun' => 2027,
            'next_number' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->assertDatabaseCount('nomor_agenda_sequences', 3);

        $this->expectException(QueryException::class);
        DB::table('nomor_agenda_sequences')->insert([
            'kode_sumber' => 'A',
            'tahun' => 2026,
            'next_number' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_link_form_generates_a_letter_number_and_requires_valid_sender_and_department_codes(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $payload = [
            'kode_pengirim_surat' => 'FT',
            'kode_bidang' => 'Q',
            'perihal' => 'Undangan koordinasi fakultas',
            'tanggal_surat' => '2026-12-11',
            'sifat_surat' => 'Urgent',
            'tautan_dokumen' => 'https://drive.google.com/file/d/example/view',
        ];

        try {
            $this->actingAs($pengirim)->get(route('surat.create'))
                ->assertOk()
                ->assertSee('Nomor Surat Otomatis')
                ->assertSee('Tautan Google Drive / Docs')
                ->assertDontSee('name="sifat_surat"', false);

            $this->actingAs($pengirim)->post(route('surat.store'), array_merge($payload, [
                'kode_pengirim_surat' => 'FEB',
            ]))->assertSessionHasErrors('kode_pengirim_surat');
            $this->actingAs($pengirim)->post(route('surat.store'), array_merge($payload, [
                'tautan_dokumen' => 'https://example.com/surat',
            ]))->assertSessionHasErrors('tautan_dokumen');

            $this->actingAs($pengirim)->post(route('surat.store'), $payload)->assertRedirect();
            $surat = Surat::where('perihal', 'Undangan koordinasi fakultas')->firstOrFail();
            $this->assertSame('001/FT/Q/XII/2026', $surat->nomor_surat);
            $this->assertSame('FT', $surat->kode_pengirim_surat);
            $this->assertSame('Q', $surat->kode_bidang);
            $this->assertSame('Biasa', $surat->sifat_surat);
            $this->assertSame(Surat::TERKIRIM, $surat->status_terkini);
            $this->assertNull($surat->nomor_agenda);
            $this->assertSame('https://drive.google.com/file/d/example/view', $surat->tautan_dokumen);
            $this->actingAs($pengirim)->get(route('surat.show', $surat))
                ->assertOk()
                ->assertSee('Buka Dokumen')
                ->assertSee('Buka surat di Drive untuk dicetak')
                ->assertDontSee('onclick="window.print()"', false)
                ->assertSee($surat->tautan_dokumen);
            $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
            $this->actingAs($admin)->get(route('verifikasi.index'))
                ->assertOk()
                ->assertSee('Pratinjau Drive')
                ->assertSee($surat->tautan_dokumen);

            $this->actingAs($pengirim)->post(route('surat.store'), array_merge($payload, [
                'perihal' => 'Undangan koordinasi kedua',
            ]))->assertRedirect();
            $this->assertDatabaseHas('surat', [
                'nomor_surat' => '002/FT/Q/XII/2026',
                'kode_pengirim_surat' => 'FT',
                'tahun_nomor_surat' => 2026,
            ]);

            Carbon::setTestNow('2027-01-02 09:00:00');
            $this->actingAs($pengirim)->post(route('surat.store'), array_merge($payload, [
                'perihal' => 'Undangan koordinasi tahun baru',
                'tanggal_surat' => '2027-01-02',
            ]))->assertRedirect();
            $this->assertDatabaseHas('surat', [
                'nomor_surat' => '001/FT/Q/I/2027',
                'tahun_nomor_surat' => 2027,
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_admin_validation_issues_agenda_numbers_without_changing_automated_letter_number(): void
    {
        Carbon::setTestNow('2026-12-31 10:00:00');
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $kodeBidang = (string) DB::table('kode_bidang')->value('kode_bidang');

        $buatDanValidasi = function (string $nomor, string $kodeSumber) use ($pengirim, $admin, $kodeBidang): Surat {
            $this->actingAs($pengirim)->post(route('surat.store'), [
                'kode_pengirim_surat' => 'FT',
                'kode_bidang' => $kodeBidang,
                'perihal' => 'Surat agenda '.$nomor,
                'tanggal_surat' => '2026-12-31',
                'sifat_surat' => 'Biasa',
                'tautan_dokumen' => 'https://docs.google.com/document/d/example/edit',
            ])->assertRedirect();
            $surat = Surat::where('perihal', 'Surat agenda '.$nomor)->firstOrFail();

            $this->actingAs($admin)->post(route('verifikasi.validasi', $surat), [
                'kode_sumber' => $kodeSumber,
                'kode_bidang' => $kodeBidang,
            ])->assertRedirect(route('verifikasi.index'));

            return $surat->fresh();
        };

        try {
            $agendaA1 = $buatDanValidasi('101/TEST/2026', 'A');
            $agendaA2 = $buatDanValidasi('102/TEST/2026', 'A');
            $agendaB1 = $buatDanValidasi('103/TEST/2026', 'B');

            $this->assertSame('001/FT/'.$kodeBidang.'/XII/2026', $agendaA1->nomor_surat);
            $this->assertSame('A-001', $agendaA1->nomor_agenda);
            $this->assertSame('A-002', $agendaA2->nomor_agenda);
            $this->assertSame('B-001', $agendaB1->nomor_agenda);
            $this->assertSame(2026, $agendaA1->tahun_agenda);
            $this->actingAs($pengirim)->get(route('surat.show', $agendaA1))
                ->assertOk()
                ->assertSee('Agenda A-001/2026')
                ->assertSee('Buka Dokumen');

            Carbon::setTestNow('2027-01-01 09:00:00');
            $agendaA2027 = $buatDanValidasi('104/TEST/2026', 'A');
            $this->assertSame('A-001', $agendaA2027->nomor_agenda);
            $this->assertSame(2027, $agendaA2027->tahun_agenda);
            $this->assertSame('001/FT/'.$kodeBidang.'/I/2027', $agendaA2027->nomor_surat);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_demo_letters_use_the_current_number_format_and_admin_sets_urgency(): void
    {
        $this->seed(DemoSuratSeeder::class);

        $surat = Surat::query()->get();
        $this->assertNotEmpty($surat);

        foreach ($surat as $item) {
            $this->assertMatchesRegularExpression(
                '/^\d{3}\/[A-Z]+\/[A-Z]\/[IVXLCDM]+\/\d{4}$/',
                $item->nomor_surat
            );
        }
        $this->assertCount($surat->count(), $surat->pluck('nomor_surat')->unique());
        $this->assertSame(
            'Urgent',
            $surat->firstWhere('perihal', 'Permohonan Peminjaman Aula St. Thomas Aquinas untuk Yudisium Fakultas Teknik')->sifat_surat
        );
        $this->assertSame(
            'Biasa',
            $surat->firstWhere('perihal', 'Permohonan Narasumber Kuliah Tamu Fakultas Hukum UKWK')->sifat_surat
        );
    }

    public function test_surat_archive_table_sorts_by_clicked_number_header(): void
    {
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        foreach ([
            ['nomor' => '009/FT/Q/XII/2026', 'perihal' => 'Surat nomor sembilan', 'tanggal' => '2026-12-09'],
            ['nomor' => '001/FT/Q/XII/2026', 'perihal' => 'Surat nomor satu', 'tanggal' => '2026-12-01'],
        ] as $item) {
            Surat::create([
                'nomor_surat' => $item['nomor'],
                'perihal' => $item['perihal'],
                'tanggal_surat' => $item['tanggal'],
                'sifat_surat' => 'Biasa',
                'id_pengirim' => $pengirim->id_pengguna,
                'status_terkini' => Surat::TERKIRIM,
            ]);
        }

        $this->actingAs($pengirim)
            ->get(route('surat.index', ['q' => 'Surat nomor', 'sort' => 'nomor', 'direction' => 'asc']))
            ->assertOk()
            ->assertSeeInOrder(['001/FT/Q/XII/2026', '009/FT/Q/XII/2026'])
            ->assertSee('direction=desc', false);

        $this->actingAs($pengirim)
            ->get(route('surat.index', ['q' => 'Surat nomor', 'sort' => 'nomor', 'direction' => 'desc']))
            ->assertOk()
            ->assertSeeInOrder(['009/FT/Q/XII/2026', '001/FT/Q/XII/2026']);
    }

    public function test_sender_code_sequences_are_independent_and_admin_correction_updates_the_number(): void
    {
        Carbon::setTestNow('2026-12-12 11:00:00');
        $adminFt = Pengguna::where('email', 'admin.ft@widyakarya.ac.id')->firstOrFail();
        $adminFeb = Pengguna::where('email', 'admin.feb@widyakarya.ac.id')->firstOrFail();
        $dekanFt = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $hmj = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $adminRektorat = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $unitSi = Unit::where('kode_pengirim_surat', 'SI')->firstOrFail();
        $pengirimSi = Pengguna::create([
            'nama' => 'Admin Program Studi Sistem Informasi',
            'email' => 'admin.si@widyakarya.ac.id',
            'password_hash' => 'password',
            'id_role' => Role::where('kode_role', Role::PENGIRIM)->value('id_role'),
            'id_unit' => $unitSi->id_unit,
            'status_aktif' => true,
        ]);
        $submit = function (Pengguna $user, string $senderCode, string $perihal) {
            $this->actingAs($user)->post(route('surat.store'), [
                'kode_pengirim_surat' => $senderCode,
                'kode_bidang' => 'Q',
                'perihal' => $perihal,
                'tanggal_surat' => now()->toDateString(),
                'sifat_surat' => 'Biasa',
                'tautan_dokumen' => 'https://drive.google.com/file/d/example/view',
            ])->assertRedirect();

            return Surat::where('perihal', $perihal)->firstOrFail();
        };

        try {
            $this->assertSame(['FT', 'SI', 'TM', 'TS'], array_keys(app(NomorSuratService::class)->pilihanKodePengirim($adminFt)));
            $this->assertTrue(str_contains($adminFt->theme()['level'], 'Tingkat V'));
            $this->assertSame(['SI'], array_keys(app(NomorSuratService::class)->pilihanKodePengirim($pengirimSi)));
            $this->assertSame(['SI'], array_keys(app(NomorSuratService::class)->pilihanKodePengirim($hmj)));

            $siAdmin = $submit($adminFt, 'SI', 'Surat pertama SI');
            $siDekan = $submit($dekanFt, 'SI', 'Surat kedua SI');
            $tmAdmin = $submit($adminFt, 'TM', 'Surat pertama TM');
            $mnjAdmin = $submit($adminFeb, 'MNJ', 'Surat pertama MNJ');
            $siProdi = $submit($pengirimSi, 'SI', 'Surat ketiga SI');

            $this->assertSame('001/SI/Q/XII/2026', $siAdmin->nomor_surat);
            $this->assertSame('002/SI/Q/XII/2026', $siDekan->nomor_surat);
            $this->assertSame('003/SI/Q/XII/2026', $siProdi->nomor_surat);
            $this->assertSame('001/TM/Q/XII/2026', $tmAdmin->nomor_surat);
            $this->assertSame('001/MNJ/Q/XII/2026', $mnjAdmin->nomor_surat);

            $this->actingAs($hmj)->post(route('surat.store'), [
                'kode_pengirim_surat' => 'TM',
                'kode_bidang' => 'Q',
                'perihal' => 'Kode tidak berhak untuk HMJ',
                'tanggal_surat' => now()->toDateString(),
                'sifat_surat' => 'Biasa',
                'tautan_dokumen' => 'https://drive.google.com/file/d/example/view',
            ])->assertSessionHasErrors('kode_pengirim_surat');

            $this->actingAs($adminRektorat)->post(route('verifikasi.validasi', $siAdmin), [
                'kode_sumber' => 'B',
                'kode_bidang' => 'A',
            ])->assertRedirect(route('verifikasi.index'));

            $siAdmin->refresh();
            $this->assertSame('001/SI/A/XII/2026', $siAdmin->nomor_surat);
            $this->assertDatabaseHas('riwayat_status', [
                'id_surat' => $siAdmin->id_surat,
                'status' => Surat::DIVALIDASI,
                'keterangan' => 'Admin - memvalidasi surat (Agenda B-001/2026, Kode B-A)',
            ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_sender_can_edit_pending_letters_and_delete_only_the_initial_submission(): void
    {
        Storage::fake('local');
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $pengirimLain = Pengguna::where('email', 'feb@widyakarya.ac.id')->firstOrFail();
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $this->actingAs($pengirim)->post(route('surat.store'), [
            'kode_pengirim_surat' => 'FT',
            'kode_bidang' => 'A',
            'perihal' => 'Pengajuan awal untuk diperbaiki',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'tautan_dokumen' => 'https://drive.google.com/file/d/edit-me/view',
        ])->assertRedirect();
        $surat = Surat::where('perihal', 'Pengajuan awal untuk diperbaiki')->firstOrFail();
        $nomorAwal = $surat->nomor_surat;
        $this->assertMatchesRegularExpression('/^001\/FT\/A\/[IVXLCDM]+\/'.now()->year.'$/', $nomorAwal);

        $this->actingAs($pengirim)->get(route('surat.edit', $surat))
            ->assertOk()
            ->assertSee('Edit Pengajuan Surat');
        $this->actingAs($pengirim)->put(route('surat.update', $surat), [
            'kode_pengirim_surat' => 'FT',
            'kode_bidang' => 'A',
            'perihal' => 'Pengajuan awal sudah diperbaiki',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'tautan_dokumen' => 'https://drive.google.com/file/d/corrected/view',
        ])->assertRedirect(route('surat.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::TERKIRIM, $surat->status_terkini);
        $this->assertSame($nomorAwal, $surat->nomor_surat);
        $this->assertSame('https://drive.google.com/file/d/corrected/view', $surat->tautan_dokumen);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'status' => Surat::TERKIRIM,
            'keterangan' => 'FT - memperbarui surat',
        ]);
        $this->assertDatabaseHas('notifikasi', [
            'id_surat' => $surat->id_surat,
            'id_pengguna' => $admin->id_pengguna,
            'tipe_notifikasi' => 'surat_revisi',
        ]);

        $this->actingAs($pengirim)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('Edit Pengajuan')
            ->assertSee('Hapus Pengajuan');
        $this->actingAs($pengirim)->get(route('surat.index'))
            ->assertOk()
            ->assertSee($nomorAwal)
            ->assertSee('Hapus');

        $attachmentPath = "surat/{$surat->id_surat}/lampiran/salah-kirim.pdf";
        $signaturePath = "surat/{$surat->id_surat}/tanda-tangan/snapshot.png";
        Storage::disk('local')->put($attachmentPath, 'attachment');
        Storage::disk('local')->put($signaturePath, 'signature');
        Lampiran::create([
            'id_surat' => $surat->id_surat,
            'jenis' => 'lampiran',
            'nama_file' => 'salah-kirim.pdf',
            'path_file' => $attachmentPath,
            'ukuran_kb' => 1,
        ]);
        $surat->update(['path_tanda_tangan' => $signaturePath]);

        $this->actingAs($pengirim)->delete(route('surat.destroy', $surat))
            ->assertRedirect(route('surat.index'));
        $this->assertDatabaseMissing('surat', ['id_surat' => $surat->id_surat]);
        $this->assertDatabaseMissing('riwayat_status', ['id_surat' => $surat->id_surat]);
        $this->assertDatabaseMissing('notifikasi', ['id_surat' => $surat->id_surat]);
        $this->assertDatabaseMissing('lampiran', ['id_surat' => $surat->id_surat]);
        Storage::disk('local')->assertMissing($attachmentPath);
        Storage::disk('local')->assertMissing($signaturePath);

        $suratRevisi = Surat::create([
            'nomor_surat' => 'EDIT-003/'.now()->year,
            'perihal' => 'Surat yang dikembalikan',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::PERLU_REVISI,
        ]);
        RiwayatStatus::create([
            'id_surat' => $suratRevisi->id_surat,
            'id_pengguna' => $admin->id_pengguna,
            'status' => Surat::PERLU_REVISI,
            'waktu' => now(),
            'keterangan' => 'Perlu diperbaiki',
        ]);
        $this->actingAs($pengirim)->get(route('surat.edit', $suratRevisi))->assertOk();
        $this->actingAs($pengirim)->delete(route('surat.destroy', $suratRevisi))
            ->assertSessionHasErrors('surat');
        $this->assertDatabaseHas('surat', ['id_surat' => $suratRevisi->id_surat]);

        $suratKirimUlang = Surat::create([
            'nomor_surat' => 'EDIT-004/'.now()->year,
            'perihal' => 'Surat pernah direvisi lalu dikirim ulang',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::TERKIRIM,
        ]);
        RiwayatStatus::create([
            'id_surat' => $suratKirimUlang->id_surat,
            'id_pengguna' => $admin->id_pengguna,
            'status' => Surat::PERLU_REVISI,
            'waktu' => now(),
            'keterangan' => 'Pernah diminta revisi',
        ]);
        $this->actingAs($pengirim)->delete(route('surat.destroy', $suratKirimUlang))
            ->assertSessionHasErrors('surat');
        $this->assertDatabaseHas('surat', ['id_surat' => $suratKirimUlang->id_surat]);

        $suratTervalidasi = Surat::create([
            'nomor_surat' => 'EDIT-005/'.now()->year,
            'perihal' => 'Surat yang sudah divalidasi',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIVALIDASI,
        ]);
        $this->actingAs($pengirim)->get(route('surat.edit', $suratTervalidasi))
            ->assertForbidden();
        $this->actingAs($pengirim)->delete(route('surat.destroy', $suratTervalidasi))
            ->assertSessionHasErrors('surat');
        $this->assertSame(Surat::DIVALIDASI, $suratTervalidasi->fresh()->status_terkini);

        $suratMilikPengirimLain = Surat::create([
            'nomor_surat' => 'EDIT-006/'.now()->year,
            'perihal' => 'Surat milik pengguna lain',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirimLain->id_pengguna,
            'status_terkini' => Surat::TERKIRIM,
        ]);
        $this->actingAs($pengirim)->get(route('surat.edit', $suratMilikPengirimLain))
            ->assertForbidden();
        $this->actingAs($pengirim)->delete(route('surat.destroy', $suratMilikPengirimLain))
            ->assertForbidden();
    }

    public function test_alur_lengkap_disposisi_surat_dari_pengirim_hingga_selesai(): void
    {
        Storage::fake('local');

        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $wr1 = Pengguna::where('email', 'wr1ukwk@widyakarya.ac.id')->firstOrFail();
        $baa = Pengguna::where('email', 'baa@widyakarya.ac.id')->firstOrFail();

        $unitWr1 = Unit::where('nama_unit', 'like', 'Wakil Rektor I%')->firstOrFail();
        $unitBaa = Unit::where('nama_unit', 'like', 'BAA%')->firstOrFail();
        $tpl = TemplateSurat::firstOrFail();
        $isiSurat = $tpl->render($pengirim, 'Permohonan Jadwal Ujian Akhir Semester');
        $this->assertStringContainsString('Nomor   : [Isi nomor surat]', $isiSurat);
        $nomorSurat = null;

        // 1. Pengirim menggunakan tautan Drive dengan nomor otomatis.
        $this->actingAs($pengirim)->get(route('surat.create'))
            ->assertOk()
            ->assertSee('Nomor Surat Otomatis')
            ->assertSee('Tautan Google Drive');
        $res = $this->actingAs($pengirim)->post(route('surat.store'), [
            'kode_pengirim_surat' => 'FT',
            'kode_bidang' => 'Q',
            'perihal' => 'Permohonan Jadwal Ujian Akhir Semester',
            'tanggal_surat' => now()->toDateString(),
            'tautan_dokumen' => 'https://drive.google.com/file/d/surat-uas/view',
        ]);
        $res->assertRedirect();

        $surat = Surat::latest('id_surat')->firstOrFail();
        $nomorSurat = $surat->nomor_surat;
        $this->assertSame(Surat::TERKIRIM, $surat->status_terkini);
        $this->assertSame('Biasa', $surat->sifat_surat);
        $this->assertMatchesRegularExpression('/^001\/FT\/Q\/[IVXLCDM]+\/'.now()->year.'$/', $nomorSurat);
        $this->assertSame('https://drive.google.com/file/d/surat-uas/view', $surat->tautan_dokumen);
        $this->assertCount(0, $surat->lampiran);

        // 2. Admin menolak untuk revisi
        $this->actingAs($admin)->post(route('verifikasi.tolak', $surat), [
            'catatan_revisi' => 'Mohon lampirkan daftar mata kuliah.',
        ])->assertRedirect(route('verifikasi.index'));

        $this->assertSame(Surat::PERLU_REVISI, $surat->fresh()->status_terkini);

        // 3. Pengirim merevisi dan mengirim ulang
        $this->actingAs($pengirim)->put(route('surat.update', $surat), [
            'kode_pengirim_surat' => 'FT',
            'kode_bidang' => 'Q',
            'perihal' => 'Permohonan Jadwal Ujian Akhir Semester (Revisi)',
            'isi_surat' => $tpl->render($pengirim, 'Permohonan Jadwal Ujian Akhir Semester (Revisi)'),
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Urgent',
            'tautan_dokumen' => 'https://drive.google.com/file/d/surat-uas-revisi/view',
        ])->assertRedirect(route('surat.show', $surat));

        $this->assertSame(Surat::TERKIRIM, $surat->fresh()->status_terkini);
        $this->assertSame('Biasa', $surat->fresh()->sifat_surat);

        // 4. Admin memvalidasi & mengklasifikasi kode sumber B & bidang Q
        $this->actingAs($admin)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertDontSee('Saran Tujuan Disposisi')
            ->assertSee('name="sifat_surat"', false);

        $this->actingAs($admin)->post(route('verifikasi.validasi', $surat), [
            'kode_sumber' => 'B',
            'kode_bidang' => 'Q',
            'sifat_surat' => 'Urgent',
            'catatan_admin' => 'Berkas lengkap.',
        ])->assertRedirect(route('verifikasi.index'));

        $surat->refresh();
        $this->assertSame(Surat::DIVALIDASI, $surat->status_terkini);
        $this->assertSame('Urgent', $surat->sifat_surat);
        $this->assertSame('B-Q', $surat->kode_klasifikasi);
        $this->assertNull($surat->id_unit_saran);
        $this->assertSame($nomorSurat, $surat->nomor_surat);
        $this->assertSame('B-001', $surat->nomor_agenda);
        $this->assertSame(now()->year, $surat->tahun_agenda);
        $this->assertSame('https://drive.google.com/file/d/surat-uas-revisi/view', $surat->tautan_dokumen);

        $docxPath = app(WordSuratService::class)->generateFromSurat($surat);
        try {
            $word = new \ZipArchive;
            $this->assertTrue($word->open($docxPath));
            $documentXml = $word->getFromName('word/document.xml');
            $word->close();
            $this->assertIsString($documentXml);
            $this->assertStringContainsString($surat->nomor_surat, $documentXml);
            $this->assertStringContainsString('Nomor', $documentXml);
            $this->assertStringContainsString('Tanggal', $documentXml);
            $this->assertStringContainsString('Perihal', $documentXml);
            $this->assertStringNotContainsString('Sifat', $documentXml);
        } finally {
            @unlink($docxPath);
        }

        // 5. Rektor membaca surat (otomatis berubah ke Dibaca) lalu memberi disposisi ke WR I
        $this->actingAs($rektor)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee($surat->nomor_surat)
            ->assertSee('Nomor')
            ->assertSee('Tanggal')
            ->assertSee('Perihal')
            ->assertSee('Pratinjau Surat')
            ->assertDontSee('Disarankan');
        $this->assertSame(Surat::DIBACA, $surat->fresh()->status_terkini);

        $this->actingAs($rektor)->post(route('rektor.disposisi', $surat), [
            'unit_tujuan' => [$unitWr1->id_unit],
            'instruksi' => 'Koordinasikan dengan BAA segera.',
            'batas_waktu' => now()->addDays(5)->toDateString(),
        ])->assertRedirect(route('rektor.index'));

        $this->assertSame(Surat::DIDISPOSISI, $surat->fresh()->status_terkini);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'id_pengguna' => $rektor->id_pengguna,
            'status' => Surat::DIDISPOSISI,
            'keterangan' => 'Rektor - disposisi ke Wakil Rektor I',
        ]);
        $dispWr = Disposisi::where('id_surat', $surat->id_surat)->firstOrFail();

        // 6. Wakil Rektor I meneruskan disposisi ke Unit Teknis BAA
        $this->actingAs($wr1)->post(route('disposisi.teruskan', $dispWr), [
            'unit_tujuan' => [$unitBaa->id_unit],
            'instruksi' => 'Susun jadwal UAS dan terbitkan pengumuman.',
            'batas_waktu' => now()->addDays(3)->toDateString(),
        ])->assertRedirect(route('disposisi.index'));

        $dispBaa = Disposisi::where('id_induk_disposisi', $dispWr->id_disposisi)->firstOrFail();
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'status' => Surat::DIDISPOSISI,
            'keterangan' => 'Wakil Rektor I - disposisi ke BAA',
        ]);

        // 7. Staf BAA memperbarui status menjadi Diproses, lalu Selesai + Bukti
        $this->actingAs($baa)->post(route('disposisi.progres', $dispBaa), [
            'status' => Surat::DIPROSES,
            'keterangan' => 'Sedang menyusun jadwal.',
        ])->assertRedirect();

        $this->assertSame(Surat::DIPROSES, $surat->fresh()->status_terkini);

        $this->actingAs($baa)->post(route('disposisi.selesai', $dispBaa), [
            'keterangan' => 'Jadwal UAS telah diterbitkan.',
            'tautan_bukti' => 'https://drive.google.com/file/d/bukti-baa/view',
        ])->assertRedirect(route('disposisi.index'));

        $surat->refresh();
        $this->assertSame(Surat::SELESAI, $surat->status_terkini);
        $this->assertSame(Surat::SELESAI, $dispWr->fresh()->status);
        $this->assertSame('https://drive.google.com/file/d/bukti-baa/view', $dispBaa->fresh()->tautan_bukti);

        // 8. Uji halaman dashboard, lacak, laporan, dan master data
        foreach ([$pengirim, $admin, $rektor, $wr1, $baa] as $u) {
            $this->actingAs($u)->get(route('dashboard'))->assertOk();
            $this->actingAs($u)->get(route('lacak', ['q' => 'Ujian Akhir']))->assertOk();
        }
        $this->actingAs($admin)->get(route('laporan.index'))->assertOk();
        $this->actingAs($admin)->get(route('master.pengguna.index'))->assertOk();
        $this->actingAs($admin)->get(route('master.unit.index'))->assertOk();
        $this->actingAs($admin)->get(route('master.template.index'))->assertOk();
        $this->actingAs($admin)->get(route('master.kategori-sumber.index'))->assertOk();
        $this->actingAs($admin)->get(route('master.kode-bidang.index'))->assertOk();
    }

    public function test_verification_queue_defaults_to_newest_received_date_and_can_sort_oldest_first(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $nomorPerTanggal = [
            '2026-12-01' => 'SRT/2026/12/DATE-OLD',
            '2026-12-02' => 'SRT/2026/12/DATE-MID',
            '2026-12-03' => 'SRT/2026/12/DATE-NEW',
        ];

        foreach ($nomorPerTanggal as $tanggal => $nomor) {
            Surat::create([
                'nomor_surat' => $nomor,
                'perihal' => "Surat diterima {$tanggal}",
                'tanggal_surat' => $tanggal,
                'tanggal_diterima' => "{$tanggal} 09:00:00",
                'sifat_surat' => 'Biasa',
                'id_pengirim' => $pengirim->id_pengguna,
                'status_terkini' => Surat::TERKIRIM,
            ]);
        }

        $this->actingAs($admin)->get(route('verifikasi.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'SRT/2026/12/DATE-NEW',
                'SRT/2026/12/DATE-MID',
                'SRT/2026/12/DATE-OLD',
            ]);

        $this->actingAs($admin)->get(route('verifikasi.index', ['sort' => 'terlama']))
            ->assertOk()
            ->assertSeeInOrder([
                'SRT/2026/12/DATE-OLD',
                'SRT/2026/12/DATE-MID',
                'SRT/2026/12/DATE-NEW',
            ]);
    }

    public function test_dashboard_validation_and_disposition_queues_prioritize_urgent_then_newest_received_date(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $letters = [
            ['suffix' => 'URGENT-OLD', 'sifat' => 'Urgent', 'date' => '2026-12-01'],
            ['suffix' => 'URGENT-NEW', 'sifat' => 'Urgent', 'date' => '2026-12-02'],
            ['suffix' => 'REGULAR-OLD', 'sifat' => 'Biasa', 'date' => '2026-12-03'],
            ['suffix' => 'REGULAR-NEW', 'sifat' => 'Biasa', 'date' => '2026-12-04'],
        ];

        foreach ([
            'ADMIN' => Surat::TERKIRIM,
            'REKTOR' => Surat::DIVALIDASI,
        ] as $role => $status) {
            foreach ($letters as $letter) {
                Surat::create([
                    'nomor_surat' => "DASH-{$role}-{$letter['suffix']}",
                    'perihal' => "Urutan dashboard {$role} {$letter['suffix']}",
                    'tanggal_surat' => $letter['date'],
                    'tanggal_diterima' => "{$letter['date']} 09:00:00",
                    'sifat_surat' => $letter['sifat'],
                    'id_pengirim' => $pengirim->id_pengguna,
                    'status_terkini' => $status,
                ]);
            }
        }

        $this->actingAs($admin)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'DASH-ADMIN-URGENT-NEW',
                'DASH-ADMIN-URGENT-OLD',
                'DASH-ADMIN-REGULAR-NEW',
                'DASH-ADMIN-REGULAR-OLD',
            ]);

        $this->actingAs($rektor)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder([
                'DASH-REKTOR-URGENT-NEW',
                'DASH-REKTOR-URGENT-OLD',
                'DASH-REKTOR-REGULAR-NEW',
                'DASH-REKTOR-REGULAR-OLD',
            ]);
    }

    public function test_unit_dispositions_and_sender_letter_lists_prioritize_urgent_then_newest(): void
    {
        $unitTeknis = Pengguna::where('email', 'pustik@widyakarya.ac.id')->firstOrFail();
        $wakilRektor = Pengguna::where('email', 'wr2ukwk@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $pengirimLain = Pengguna::where('email', 'feb@widyakarya.ac.id')->firstOrFail();
        $unitCases = [
            ['suffix' => 'URGENT-OLD', 'sifat' => 'Urgent', 'date' => '2026-12-01', 'status' => Surat::PENDING],
            ['suffix' => 'URGENT-NEW', 'sifat' => 'Urgent', 'date' => '2026-12-02', 'status' => Surat::TERKIRIM],
            ['suffix' => 'REGULAR-OLD', 'sifat' => 'Biasa', 'date' => '2026-12-03', 'status' => Surat::TERKIRIM],
            ['suffix' => 'REGULAR-NEW', 'sifat' => 'Biasa', 'date' => '2026-12-04', 'status' => Surat::PENDING],
        ];

        foreach ($unitCases as $case) {
            $surat = Surat::create([
                'nomor_surat' => "UNIT-IV-{$case['suffix']}",
                'perihal' => "Disposisi {$case['suffix']}",
                'tanggal_surat' => $case['date'],
                'tanggal_diterima' => "{$case['date']} 09:00:00",
                'sifat_surat' => $case['sifat'],
                'id_pengirim' => $pengirimLain->id_pengguna,
                'status_terkini' => Surat::DIDISPOSISI,
            ]);
            Disposisi::create([
                'id_surat' => $surat->id_surat,
                'id_pemberi' => $wakilRektor->id_pengguna,
                'id_unit_tujuan' => $unitTeknis->id_unit,
                'instruksi' => 'Tindak lanjuti surat.',
                'tanggal_disposisi' => "{$case['date']} 09:00:00",
                'status' => $case['status'],
            ]);
        }

        $unitExpectedOrder = [
            'UNIT-IV-URGENT-NEW',
            'UNIT-IV-URGENT-OLD',
            'UNIT-IV-REGULAR-NEW',
            'UNIT-IV-REGULAR-OLD',
        ];
        $this->actingAs($unitTeknis)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder($unitExpectedOrder);
        $this->actingAs($unitTeknis)->get(route('disposisi.index'))
            ->assertOk()
            ->assertSeeInOrder($unitExpectedOrder);

        $senderCases = [
            ['suffix' => 'URGENT-OLD', 'sifat' => 'Urgent', 'date' => '2026-12-01'],
            ['suffix' => 'URGENT-NEW', 'sifat' => 'Urgent', 'date' => '2026-12-02'],
            ['suffix' => 'REGULAR-OLD', 'sifat' => 'Biasa', 'date' => '2026-12-03'],
            ['suffix' => 'REGULAR-NEW', 'sifat' => 'Biasa', 'date' => '2026-12-04'],
        ];
        foreach ($senderCases as $case) {
            Surat::create([
                'nomor_surat' => "SURAT-V-{$case['suffix']}",
                'perihal' => "Surat saya {$case['suffix']}",
                'tanggal_surat' => $case['date'],
                'tanggal_diterima' => "{$case['date']} 09:00:00",
                'sifat_surat' => $case['sifat'],
                'id_pengirim' => $pengirim->id_pengguna,
                'status_terkini' => Surat::TERKIRIM,
            ]);
        }

        $senderExpectedOrder = [
            'SURAT-V-URGENT-NEW',
            'SURAT-V-URGENT-OLD',
            'SURAT-V-REGULAR-NEW',
            'SURAT-V-REGULAR-OLD',
        ];
        $this->actingAs($pengirim)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder($senderExpectedOrder);
        $this->actingAs($pengirim)->get(route('surat.index'))
            ->assertOk()
            ->assertSeeInOrder($senderExpectedOrder);

        $yayasan = Pengguna::where('email', 'yayasan@widyakarya.ac.id')->firstOrFail();
        foreach ($senderCases as $case) {
            Surat::create([
                'nomor_surat' => "SURAT-YAYASAN-{$case['suffix']}",
                'perihal' => "Surat Yayasan {$case['suffix']}",
                'tanggal_surat' => $case['date'],
                'tanggal_diterima' => "{$case['date']} 09:00:00",
                'sifat_surat' => $case['sifat'],
                'id_pengirim' => $yayasan->id_pengguna,
                'status_terkini' => Surat::TERKIRIM,
            ]);
        }

        $yayasanExpectedOrder = [
            'SURAT-YAYASAN-URGENT-NEW',
            'SURAT-YAYASAN-URGENT-OLD',
            'SURAT-YAYASAN-REGULAR-NEW',
            'SURAT-YAYASAN-REGULAR-OLD',
        ];
        $this->actingAs($yayasan)->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder($yayasanExpectedOrder);
        $this->actingAs($yayasan)->get(route('surat.index'))
            ->assertOk()
            ->assertSeeInOrder($yayasanExpectedOrder);
    }

    public function test_profile_signature_is_snapshotted_into_new_letters_and_embedded_in_word(): void
    {
        Storage::fake('local');
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();

        $this->actingAs($pengirim)->put(route('profil.signature.update'), [
            'tanda_tangan' => UploadedFile::fake()->createWithContent(
                'ttd.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/AAAAAElFTkSuQmCC')
            ),
        ])->assertRedirect();

        $pengirim->refresh();
        $this->assertNotNull($pengirim->path_tanda_tangan);
        Storage::disk('local')->assertExists($pengirim->path_tanda_tangan);

        $surat = app(DisposisiService::class)->kirimSurat($pengirim, [
            'perihal' => 'Surat dengan tanda tangan profil',
            'isi_surat' => "Isi surat.\n\nScientia ad Laborem,\nHormat kami,\nDekan Fakultas Teknik\nFakultas Teknik",
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
        ]);

        $surat->refresh();
        $this->assertNotNull($surat->path_tanda_tangan);
        $this->assertNotSame($pengirim->path_tanda_tangan, $surat->path_tanda_tangan);
        Storage::disk('local')->assertExists($surat->path_tanda_tangan);
        $snapshotPath = $surat->path_tanda_tangan;
        $this->actingAs($pengirim)->get(route('surat.signature', $surat))->assertOk();

        $this->actingAs($pengirim)->put(route('profil.signature.update'), [
            'tanda_tangan' => UploadedFile::fake()->createWithContent(
                'ttd-baru.png',
                base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/AAAAAElFTkSuQmCC')
            ),
        ])->assertRedirect();
        $surat->refresh();
        $this->assertSame($snapshotPath, $surat->path_tanda_tangan);
        Storage::disk('local')->assertExists($snapshotPath);
        $this->actingAs($pengirim)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('Tanda tangan pengirim');
        $pengirimLain = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $this->actingAs($pengirimLain)->get(route('surat.signature', $surat))->assertForbidden();

        $docxPath = app(WordSuratService::class)->generateFromSurat($surat);
        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($docxPath));
        $documentXml = $archive->getFromName('word/document.xml');
        $relationshipsXml = $archive->getFromName('word/_rels/document.xml.rels');
        $mediaFiles = [];
        for ($index = 0; $index < $archive->numFiles; $index++) {
            $name = $archive->getNameIndex($index);
            if (preg_match('#^word/media/wkmail-signature-[^/]+\\.(png|jpg)$#', $name)) {
                $mediaFiles[] = $name;
            }
        }
        $archive->close();
        @unlink($docxPath);

        $this->assertNotEmpty($mediaFiles);
        $this->assertStringContainsString('<w:drawing>', $documentXml);
        $this->assertStringContainsString('r:embed="rIdWkmailSignature"', $documentXml);
        $this->assertStringContainsString(basename($mediaFiles[0]), $relationshipsXml);
        $this->assertTrue((new \DOMDocument)->loadXML($documentXml));
        $this->assertTrue((new \DOMDocument)->loadXML($relationshipsXml));
    }

    public function test_admin_can_forward_rektor_disposition_to_technical_units(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $unitWr = Unit::where('nama_unit', 'like', 'Wakil Rektor I%')->firstOrFail();
        $unitBaa = Unit::where('nama_unit', 'like', 'BAA%')->firstOrFail();
        $unitBau = Unit::where('nama_unit', 'like', 'BAU%')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => 'SRT/2026/12/ADMIN-FORWARD',
            'perihal' => 'Koordinasi layanan administrasi',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIBACA,
        ]);

        $this->actingAs($rektor)->post(route('rektor.disposisi', $surat), [
            'unit_tujuan' => [$unitWr->id_unit],
            'instruksi' => 'Koordinasikan tindak lanjut.',
        ])->assertRedirect(route('rektor.index'));

        $disposisiWr = Disposisi::where('id_surat', $surat->id_surat)->firstOrFail();

        $this->actingAs($admin)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('Penerusan oleh Admin Rektorat');

        $this->actingAs($admin)->post(route('disposisi.teruskan', $disposisiWr), [
            'unit_tujuan' => [$unitBaa->id_unit, $unitBau->id_unit],
            'instruksi' => 'Tindak lanjuti sesuai kebutuhan.',
        ])->assertRedirect(route('surat.show', $surat));

        $this->assertSame(Surat::DIDISPOSISI, $disposisiWr->fresh()->status);
        $this->assertDatabaseHas('disposisi', [
            'id_induk_disposisi' => $disposisiWr->id_disposisi,
            'id_pemberi' => $admin->id_pengguna,
            'id_unit_tujuan' => $unitBaa->id_unit,
        ]);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'id_pengguna' => $admin->id_pengguna,
            'status' => Surat::DIDISPOSISI,
            'keterangan' => 'Admin Rektorat ('.$admin->nama.') - disposisi ke BAA, BAU',
        ]);
    }

    public function test_admin_cannot_forward_a_technical_unit_disposition(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $wr = Pengguna::where('email', 'wr1ukwk@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $unitWr = Unit::where('nama_unit', 'like', 'Wakil Rektor I%')->firstOrFail();
        $unitTeknis = Unit::where('nama_unit', 'like', 'BAA%')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => 'SRT/2026/12/ADMIN-CHILD',
            'perihal' => 'Tindak lanjut unit teknis',
            'tanggal_surat' => now()->toDateString(),
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIBACA,
        ]);

        $this->actingAs($rektor)->post(route('rektor.disposisi', $surat), [
            'unit_tujuan' => [$unitWr->id_unit],
            'instruksi' => 'Mohon ditindaklanjuti.',
        ])->assertRedirect(route('rektor.index'));

        $disposisiWr = Disposisi::where('id_surat', $surat->id_surat)->firstOrFail();
        $this->actingAs($wr)->post(route('disposisi.teruskan', $disposisiWr), [
            'unit_tujuan' => [$unitTeknis->id_unit],
            'instruksi' => 'Tindak lanjuti secara teknis.',
        ])->assertRedirect(route('disposisi.index'));

        $disposisiTeknis = Disposisi::where('id_induk_disposisi', $disposisiWr->id_disposisi)->firstOrFail();
        $this->actingAs($admin)->post(route('disposisi.teruskan', $disposisiTeknis), [
            'unit_tujuan' => [$unitTeknis->id_unit],
            'instruksi' => 'Penerusan tidak diizinkan.',
        ])->assertForbidden();
    }

    public function test_rektor_can_view_own_letter_but_not_unvalidated_letters_from_others(): void
    {
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();

        $suratRektor = Surat::create([
            'nomor_surat' => 'SRT/2026/12/0100',
            'perihal' => 'Surat milik Rektor',
            'isi_surat' => 'Surat ini sudah tercatat atas nama Rektor.',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $rektor->id_pengguna,
            'status_terkini' => Surat::TERKIRIM,
        ]);

        $this->actingAs($rektor)->get(route('surat.show', $suratRektor))
            ->assertOk()
            ->assertSee('Surat milik Rektor');
        $this->actingAs($rektor)->get(route('surat.index'))
            ->assertOk()
            ->assertSee('Surat milik Rektor');

        $suratPengirimLain = Surat::create([
            'nomor_surat' => 'SRT/2026/12/0101',
            'perihal' => 'Surat Pengirim Lain',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::TERKIRIM,
        ]);

        $this->actingAs($rektor)->get(route('surat.show', $suratPengirimLain))
            ->assertForbidden();
    }

    public function test_only_internal_sender_roles_can_open_the_submission_form(): void
    {
        $accounts = Pengguna::whereIn('email', [
            'admin@widyakarya.ac.id',
            'rektor@widyakarya.ac.id',
            'wr1ukwk@widyakarya.ac.id',
            'pustik@widyakarya.ac.id',
            'yayasan@widyakarya.ac.id',
        ])->get();

        foreach ($accounts as $account) {
            $this->actingAs($account)->get(route('surat.create'))->assertForbidden();
            $this->actingAs($account)->post(route('surat.store'), [
                'perihal' => 'Surat uji akses '.$account->email,
                'isi_surat' => 'Surat uji akses '.$account->email,
                'tanggal_surat' => now()->toDateString(),
                'sifat_surat' => 'Biasa',
            ])->assertForbidden();
        }

        $this->assertDatabaseCount('surat', 0);

        $hmj = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $this->actingAs($hmj)->get(route('surat.create'))->assertOk();
    }

    public function test_sender_cannot_edit_processed_or_other_senders_letters(): void
    {
        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $pengirimLain = Pengguna::where('email', 'feb@widyakarya.ac.id')->firstOrFail();

        $suratAktif = Surat::create([
            'nomor_surat' => 'SRT/2026/12/0102',
            'perihal' => 'Surat yang sedang diproses',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIVALIDASI,
        ]);
        $suratMilikPengirimLain = Surat::create([
            'nomor_surat' => 'SRT/2026/12/0103',
            'perihal' => 'Surat milik pengirim lain',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirimLain->id_pengguna,
            'status_terkini' => Surat::PERLU_REVISI,
        ]);

        $this->actingAs($pengirim)->get(route('surat.edit', $suratAktif))->assertForbidden();
        $this->actingAs($pengirim)->put(route('surat.update', $suratAktif), [])->assertForbidden();
        $this->actingAs($pengirim)->get(route('surat.edit', $suratMilikPengirimLain))->assertForbidden();
    }

    public function test_admin_can_register_an_external_letter_without_becoming_its_sender(): void
    {
        Storage::fake('local');
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $this->actingAs($admin)->get(route('surat.eksternal.create'))->assertOk();

        $this->actingAs($admin)->post(route('surat.eksternal.store'), [
            'nomor_surat' => '045/YPTK/XII/2026',
            'perihal' => 'Undangan Rapat Koordinasi',
            'tanggal_surat' => '2026-12-01',
            'sifat_surat' => 'Biasa',
            'kode_sumber' => 'A',
            'nama_pengirim_eksternal' => 'Budi Santoso',
            'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
            'isi_surat' => 'Undangan rapat koordinasi universitas.',
            'tautan_dokumen' => 'https://drive.google.com/file/d/undangan-eksternal/view',
        ])->assertRedirect();

        $surat = Surat::where('nomor_surat', '045/YPTK/XII/2026')->firstOrFail();
        $this->actingAs($admin)->get(route('verifikasi.index'))
            ->assertOk()
            ->assertSee($surat->perihal)
            ->assertSee('Budi Santoso');

        $this->assertNull($surat->id_pengirim);
        $this->assertSame('Budi Santoso', $surat->nama_pengirim_eksternal);
        $this->assertSame('Yayasan PTK Adisucipto', $surat->instansi_pengirim_eksternal);
        $this->assertSame('A', $surat->kode_sumber);
        $this->assertSame(Surat::TERKIRIM, $surat->status_terkini);
        $this->assertNotNull($surat->tanggal_diterima);
        $this->assertSame('Budi Santoso', $surat->nama_pengirim_tampilan);
        $this->assertSame('Yayasan PTK Adisucipto', $surat->unit_pengirim_tampilan);
        $this->assertSame('https://drive.google.com/file/d/undangan-eksternal/view', $surat->tautan_dokumen);
        $this->assertCount(0, $surat->lampiran);

        $wordPath = app(WordSuratService::class)->generateFromSurat($surat);
        try {
            $word = new \ZipArchive;
            $this->assertTrue($word->open($wordPath));
            $documentXml = $word->getFromName('word/document.xml');
            $word->close();

            $this->assertIsString($documentXml);
            $this->assertStringContainsString('Undangan rapat koordinasi universitas.', $documentXml);
        } finally {
            @unlink($wordPath);
        }

        $waktuDiterima = $surat->tanggal_diterima->toDateTimeString();
        $this->actingAs($admin)->post(route('verifikasi.validasi', $surat), [
            'kode_sumber' => 'A',
            'kode_bidang' => 'Q',
            'catatan_admin' => 'Surat eksternal telah diperiksa.',
        ])->assertRedirect(route('verifikasi.index'));

        $this->assertSame($waktuDiterima, $surat->fresh()->tanggal_diterima->toDateTimeString());
        $this->assertSame('045/YPTK/XII/2026', $surat->fresh()->nomor_surat);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'id_pengguna' => $admin->id_pengguna,
            'status' => Surat::TERKIRIM,
        ]);

        $this->actingAs($admin)->get(route('verifikasi.index', ['tab' => 'tervalidasi']))
            ->assertOk()
            ->assertSee($surat->perihal);
    }

    public function test_external_letter_cannot_be_validated_with_internal_source_code(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => '048/YPTK/XII/2026',
            'perihal' => 'Surat Eksternal Uji Kode',
            'tanggal_surat' => '2026-12-01',
            'sifat_surat' => 'Biasa',
            'kode_sumber' => 'A',
            'id_pengirim' => null,
            'nama_pengirim_eksternal' => 'Budi Santoso',
            'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
            'status_terkini' => Surat::TERKIRIM,
        ]);

        $this->actingAs($admin)->post(route('verifikasi.validasi', $surat), [
            'kode_sumber' => 'B',
            'kode_bidang' => 'Q',
        ])->assertSessionHasErrors('kode_sumber');

        $this->assertSame(Surat::TERKIRIM, $surat->fresh()->status_terkini);
    }

    public function test_admin_can_correct_and_resubmit_an_external_letter_while_archiving_its_old_pdf(): void
    {
        Storage::fake('local');

        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => '049/YPTK/XII/2026',
            'perihal' => 'Permohonan Sarana Kampus',
            'isi_surat' => 'Ringkasan awal.',
            'isi_surat_eksternal' => 'Isi dari PDF awal.',
            'tanggal_surat' => '2026-12-01',
            'tanggal_diterima' => now(),
            'sifat_surat' => 'Biasa',
            'kode_sumber' => 'A',
            'id_pengirim' => null,
            'nama_pengirim_eksternal' => 'Budi Santoso',
            'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
            'status_terkini' => Surat::TERKIRIM,
        ]);
        $oldFile = UploadedFile::fake()->create('surat-awal.pdf', 100, 'application/pdf');
        $oldPath = $oldFile->store("surat/{$surat->id_surat}/lampiran", 'local');
        $oldAttachment = Lampiran::create([
            'id_surat' => $surat->id_surat,
            'jenis' => 'lampiran',
            'nama_file' => 'surat-awal.pdf',
            'path_file' => $oldPath,
            'ukuran_kb' => 100,
        ]);

        $this->actingAs($admin)->post(route('verifikasi.tolak', $surat), [
            'catatan_revisi' => 'Mohon unggah surat yang telah ditandatangani.',
        ])->assertRedirect(route('verifikasi.index'));

        $this->assertSame(Surat::PERLU_REVISI, $surat->fresh()->status_terkini);
        $this->actingAs($admin)->get(route('verifikasi.index', ['tab' => 'revisi']))
            ->assertOk()
            ->assertSee(route('surat.eksternal.edit', $surat));
        $this->actingAs($admin)->get(route('surat.eksternal.edit', $surat))
            ->assertOk()
            ->assertSee('Mohon unggah surat yang telah ditandatangani.');

        $this->actingAs($admin)->put(route('surat.eksternal.update', $surat), [
            'nomor_surat' => $surat->nomor_surat,
            'perihal' => 'Permohonan Sarana Kampus',
            'isi_surat' => 'Ringkasan yang diperbaiki.',
            'tanggal_surat' => '2026-12-01',
            'sifat_surat' => 'Biasa',
            'kode_sumber' => 'A',
            'nama_pengirim_eksternal' => 'Budi Santoso',
            'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
            'tautan_dokumen' => 'https://drive.google.com/file/d/surat-baru/view',
        ])->assertRedirect(route('surat.show', $surat));

        $surat->refresh();
        $this->assertSame(Surat::TERKIRIM, $surat->status_terkini);
        $this->assertSame('https://drive.google.com/file/d/surat-baru/view', $surat->tautan_dokumen);
        $this->assertNull($surat->catatan_admin);

        $wordPath = app(WordSuratService::class)->generateFromSurat($surat);
        try {
            $word = new \ZipArchive;
            $this->assertTrue($word->open($wordPath));
            $documentXml = $word->getFromName('word/document.xml');
            $word->close();

            $this->assertIsString($documentXml);
            $this->assertStringContainsString('Ringkasan yang diperbaiki.', $documentXml);
        } finally {
            @unlink($wordPath);
        }
    }

    public function test_external_registration_rejects_non_drive_link(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();

        $this->actingAs($admin)->from(route('surat.eksternal.create'))
            ->post(route('surat.eksternal.store'), [
                'nomor_surat' => '046/YPTK/XII/2026',
                'perihal' => 'Undangan Rapat',
                'tanggal_surat' => '2026-12-01',
                'sifat_surat' => 'Biasa',
                'kode_sumber' => 'A',
                'nama_pengirim_eksternal' => 'Budi Santoso',
                'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
                'tautan_dokumen' => 'https://example.com/undangan.docx',
            ])
            ->assertRedirect(route('surat.eksternal.create'))
            ->assertSessionHasErrors('tautan_dokumen');

        $this->assertDatabaseCount('surat', 0);
    }

    public function test_existing_external_letter_is_extracted_when_word_is_downloaded(): void
    {
        Storage::fake('local');

        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => '047/YPTK/XII/2026',
            'perihal' => 'Surat Eksternal Lama',
            'isi_surat' => 'Ringkasan Admin.',
            'tanggal_surat' => '2026-12-01',
            'tanggal_diterima' => now(),
            'sifat_surat' => 'Biasa',
            'kode_sumber' => 'A',
            'id_pengirim' => null,
            'nama_pengirim_eksternal' => 'Budi Santoso',
            'instansi_pengirim_eksternal' => 'Yayasan PTK Adisucipto',
            'status_terkini' => Surat::TERKIRIM,
        ]);
        $file = UploadedFile::fake()->create('surat-asli.pdf', 100, 'application/pdf');
        $path = $file->store("surat/{$surat->id_surat}/lampiran", 'local');
        Lampiran::create([
            'id_surat' => $surat->id_surat,
            'jenis' => 'lampiran',
            'nama_file' => 'surat-asli.pdf',
            'path_file' => $path,
            'ukuran_kb' => 100,
        ]);

        $this->mock(PdfTextExtractionService::class)
            ->shouldReceive('extractStoredFiles')
            ->once()
            ->andReturn('Isi surat lama hasil ekstraksi.');

        $this->actingAs($admin)->get(route('surat.word', $surat))->assertOk();

        $this->assertSame('Isi surat lama hasil ekstraksi.', $surat->fresh()->isi_surat_eksternal);
    }

    public function test_rektor_can_unarchive_a_legacy_archived_letter_and_restore_its_previous_status(): void
    {
        $pengirim = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => 'SRT/2026/11/0098',
            'perihal' => 'Permohonan Kegiatan HMJ',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIARSIPKAN,
        ]);

        foreach ([
            [Surat::DIVALIDASI, now()->subMinutes(2)],
            [Surat::DIBACA, now()->subMinute()],
            [Surat::DIARSIPKAN, now()],
        ] as [$status, $waktu]) {
            RiwayatStatus::create([
                'id_surat' => $surat->id_surat,
                'id_pengguna' => $rektor->id_pengguna,
                'status' => $status,
                'waktu' => $waktu,
                'keterangan' => $status,
            ]);
        }

        $this->actingAs($rektor)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('Batalkan Pengarsipan');

        $this->actingAs($rektor)->post(route('rektor.batal-arsip', $surat), [
            'catatan' => 'Surat perlu ditindaklanjuti.',
        ])->assertRedirect(route('rektor.index'));

        $this->assertSame(Surat::DIBACA, $surat->fresh()->status_terkini);
        $this->assertNull($surat->fresh()->status_sebelum_arsip);
        $this->assertStringContainsString(
            'Alasan: Surat perlu ditindaklanjuti.',
            RiwayatStatus::where('id_surat', $surat->id_surat)->latest('id_riwayat')->value('keterangan')
        );
    }

    public function test_multi_unit_forwarding_keeps_pustik_inbox_open_until_both_units_finish(): void
    {
        $pengirim = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $rektor = Pengguna::where('email', 'rektor@widyakarya.ac.id')->firstOrFail();
        $wr2 = Pengguna::where('email', 'wr2ukwk@widyakarya.ac.id')->firstOrFail();
        $bau = Pengguna::where('email', 'bau@widyakarya.ac.id')->firstOrFail();
        $pustik = Pengguna::where('email', 'pustik@widyakarya.ac.id')->firstOrFail();
        $unitWr2 = Unit::where('nama_unit', 'like', 'Wakil Rektor II%')->firstOrFail();
        $unitBau = Unit::where('nama_unit', 'like', 'BAU%')->firstOrFail();
        $unitPustik = Unit::where('nama_unit', 'like', 'PUSTIK%')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => 'SRT/2026/11/0099',
            'perihal' => 'Permohonan Koordinasi BAU dan PUSTIK',
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIBACA,
        ]);

        $this->actingAs($rektor)->post(route('rektor.disposisi', $surat), [
            'unit_tujuan' => [$unitWr2->id_unit],
            'instruksi' => 'Koordinasikan pekerjaan lintas unit.',
        ])->assertRedirect(route('rektor.index'));

        $disposisiWr = Disposisi::where('id_surat', $surat->id_surat)->firstOrFail();
        $this->actingAs($wr2)->post(route('disposisi.teruskan', $disposisiWr), [
            'unit_tujuan' => [$unitBau->id_unit, $unitPustik->id_unit],
            'instruksi' => 'Tindak lanjuti sesuai tugas unit masing-masing.',
        ])->assertRedirect(route('disposisi.index'));

        $disposisiBau = Disposisi::where('id_induk_disposisi', $disposisiWr->id_disposisi)
            ->where('id_unit_tujuan', $unitBau->id_unit)->firstOrFail();
        $disposisiPustik = Disposisi::where('id_induk_disposisi', $disposisiWr->id_disposisi)
            ->where('id_unit_tujuan', $unitPustik->id_unit)->firstOrFail();

        $this->actingAs($pustik)->get(route('disposisi.index'))
            ->assertOk()
            ->assertSee($surat->perihal)
            ->assertSee('1 baru');

        $this->actingAs($bau)->post(route('disposisi.selesai', $disposisiBau), [
            'keterangan' => 'Pekerjaan BAU selesai.',
            'tautan_bukti' => 'https://drive.google.com/file/d/bukti-bau/view',
        ])->assertRedirect(route('disposisi.index'));

        $this->assertSame(Surat::DIPROSES, $surat->fresh()->status_terkini);
        $this->assertSame(Surat::TERKIRIM, $disposisiPustik->fresh()->status);
        $riwayatBau = RiwayatStatus::where('id_surat', $surat->id_surat)
            ->where('status', Surat::SELESAI)->firstOrFail();
        $this->assertStringContainsString('BAU', $riwayatBau->keterangan);
        $this->actingAs($pengirim)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('Status pada riwayat berlaku untuk aktivitas');
        $this->actingAs($pustik)->get(route('disposisi.index'))
            ->assertOk()
            ->assertSee($surat->perihal)
            ->assertSee('1 baru');

        $this->actingAs($pustik)->post(route('disposisi.selesai', $disposisiPustik), [
            'keterangan' => 'Pekerjaan PUSTIK selesai.',
            'tautan_bukti' => 'https://drive.google.com/file/d/bukti-pustik/view',
        ])->assertRedirect(route('disposisi.index'));

        $this->assertSame(Surat::SELESAI, $surat->fresh()->status_terkini);
    }

    public function test_edit_dan_sinkron_surat_via_microsoft_word_docx(): void
    {
        Storage::fake('local');

        $pengirim = Pengguna::where('email', 'teknik@widyakarya.ac.id')->firstOrFail();
        $surat = Surat::create([
            'nomor_surat' => '098/FT-UKWK/X/2026',
            'perihal' => 'Permohonan Awal Laboratorium',
            'isi_surat' => "Isi awal sebelum diedit di Word.\n\nScientia ad Laborem,\nHormat kami,\nDekan Fakultas Teknik",
            'tanggal_surat' => now()->toDateString(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::TERKIRIM,
        ]);

        // 1. Unduh surat sebagai berkas .docx
        $resDownload = $this->actingAs($pengirim)->get(route('surat.word', $surat));
        $resDownload->assertOk();

        // 2. Uji WordSuratService generateDocx & extractFromDocx secara langsung
        $wordService = app(WordSuratService::class);
        $docxPath = $wordService->generateDocx([
            'nomor_surat' => '099/FT-UKWK/X/2026',
            'tanggal_surat' => '27 Oktober 2026',
            'sifat_surat' => 'Urgent',
            'perihal' => 'Permohonan Penggunaan Laboratorium Terpadu (diedit di Word)',
            'isi_surat' => "Nomor : 099/FT-UKWK/X/2026\nTanggal : 27 Oktober 2026\nPerihal : Permohonan Penggunaan Laboratorium Terpadu (diedit di Word)\n\nDengan hormat,\nParagraf pertama yang telah diedit di Microsoft Word.\nTerima kasih.\n\nScientia ad Laborem,\nHormat kami,\nKetua HMJ Sistem Informasi eCommerce\nFakultas Teknik",
        ]);

        $archive = new \ZipArchive;
        $this->assertTrue($archive->open($docxPath));
        $documentXml = $archive->getFromName('word/document.xml');
        $archive->close();
        $this->assertIsString($documentXml);
        $this->assertStringContainsString('<w:pgSz w:w="11906" w:h="16838"/>', $documentXml);
        $this->assertStringContainsString('w:sz w:val="24"', $documentXml);
        $this->assertStringContainsString('w:line="276"', $documentXml);
        $this->assertStringContainsString('<w:jc w:val="both"/>', $documentXml);
        $this->assertStringContainsString('<w:jc w:val="right"/>', $documentXml);
        $this->assertStringContainsString('w:before="1000"', $documentXml);
        $this->assertStringNotContainsString('Sifat', $documentXml);
        $this->assertTrue((new \DOMDocument)->loadXML($documentXml));

        $extracted = $wordService->extractFromDocx($docxPath);
        $this->assertSame('099/FT-UKWK/X/2026', $extracted['nomor_surat']);
        $this->assertNull($extracted['sifat_surat']);
        $this->assertSame('Permohonan Penggunaan Laboratorium Terpadu (diedit di Word)', $extracted['perihal']);
        $this->assertSame(
            "Dengan hormat,\nParagraf pertama yang telah diedit di Microsoft Word.\nTerima kasih.\nScientia ad Laborem,\nHormat kami,\nKetua HMJ Sistem Informasi eCommerce\nFakultas Teknik",
            $extracted['isi_surat']
        );

        $this->actingAs($pengirim)->get(route('surat.show', $surat))
            ->assertOk()
            ->assertSee('class="whitespace-pre-wrap text-justify break-words"', false)
            ->assertSee('class="mt-4 ml-auto max-w-[16rem] whitespace-pre-line text-right"', false)
            ->assertSee('class="print-only"', false)
            ->assertSee('class="print-letter"', false)
            ->assertSee('class="print-signature"', false);

        // 3. Uji endpoint AJAX import-word
        $uploadedDocx = new UploadedFile(
            $docxPath,
            'Surat-Revisi-Word.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );

        $resImport = $this->actingAs($pengirim)->postJson(route('surat.import-word'), [
            'file_word' => $uploadedDocx,
        ]);
        $resImport->assertOk()
            ->assertJson([
                'ok' => true,
                'perihal' => 'Permohonan Penggunaan Laboratorium Terpadu (diedit di Word)',
            ]);

        @unlink($docxPath);
    }

    public function test_pengirim_dapat_mengajukan_disposisi_langsung_ke_unit_teknis(): void
    {
        $pengirim = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $bka = Unit::where('nama_unit', 'like', 'BKA%')->firstOrFail();

        $this->actingAs($pengirim)->post(route('surat.store'), [
            'kode_pengirim_surat' => 'SI',
            'kode_bidang' => 'O',
            'perihal' => 'Izin Magang Mahasiswa',
            'tanggal_surat' => now()->toDateString(),
            'tautan_dokumen' => 'https://drive.google.com/file/d/izin-magang/view',
            'jalur_disposisi' => 'langsung',
            'unit_tujuan' => $bka->id_unit,
            'instruksi' => 'Mohon tindak lanjuti permohonan magang.',
        ])->assertRedirect();

        $surat = Surat::where('perihal', 'Izin Magang Mahasiswa')->firstOrFail();
        $this->assertSame(Surat::DIDISPOSISI, $surat->status_terkini);
        $this->assertDatabaseHas('disposisi', [
            'id_surat' => $surat->id_surat,
            'id_pemberi' => $pengirim->id_pengguna,
            'id_unit_tujuan' => $bka->id_unit,
        ]);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'status' => Surat::DIDISPOSISI,
            'keterangan' => 'Pengirim - disposisi langsung ke BKA',
        ]);
    }

    public function test_pengirim_dapat_mengajukan_disposisi_langsung_ke_wakil_rektor(): void
    {
        $pengirim = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $wr1 = Unit::where('nama_unit', 'like', 'Wakil Rektor I%')->firstOrFail();

        $this->actingAs($pengirim)->post(route('surat.store'), [
            'kode_pengirim_surat' => 'SI',
            'kode_bidang' => 'O',
            'perihal' => 'Permohonan Peninjauan Wakil Rektor',
            'tanggal_surat' => now()->toDateString(),
            'tautan_dokumen' => 'https://drive.google.com/file/d/permohoanan-wr/view',
            'jalur_disposisi' => 'langsung',
            'unit_tujuan' => $wr1->id_unit,
            'instruksi' => 'Mohon ditinjau oleh Wakil Rektor I.',
        ])->assertRedirect();

        $surat = Surat::where('perihal', 'Permohonan Peninjauan Wakil Rektor')->firstOrFail();
        $this->assertDatabaseHas('disposisi', [
            'id_surat' => $surat->id_surat,
            'id_pemberi' => $pengirim->id_pengguna,
            'id_unit_tujuan' => $wr1->id_unit,
        ]);
        $this->assertDatabaseHas('riwayat_status', [
            'id_surat' => $surat->id_surat,
            'status' => Surat::DIDISPOSISI,
            'keterangan' => 'Pengirim - disposisi langsung ke Wakil Rektor I',
        ]);
    }

    public function test_pengirim_menerima_notifikasi_popup_setelah_unit_menyelesaikan_surat(): void
    {
        $pengirim = Pengguna::where('email', 'hmjsi@widyakarya.ac.id')->firstOrFail();
        $bka = Unit::where('nama_unit', 'like', 'BKA%')->firstOrFail();
        $pelaksana = Pengguna::where('email', 'bka@widyakarya.ac.id')->firstOrFail();

        $surat = Surat::create([
            'nomor_surat' => '001/SI/O/XII/2026',
            'perihal' => 'Izin Kegiatan Mahasiswa',
            'tanggal_surat' => now()->toDateString(),
            'tanggal_diterima' => now(),
            'sifat_surat' => 'Biasa',
            'id_pengirim' => $pengirim->id_pengguna,
            'status_terkini' => Surat::DIDISPOSISI,
        ]);

        $disposisi = Disposisi::create([
            'id_surat' => $surat->id_surat,
            'id_pemberi' => $pengirim->id_pengguna,
            'id_penerima' => $pelaksana->id_pengguna,
            'id_unit_tujuan' => $bka->id_unit,
            'instruksi' => 'Mohon tindak lanjuti surat yang dilampirkan',
            'tanggal_disposisi' => now(),
            'status' => Surat::TERKIRIM,
        ]);

        $this->actingAs($pelaksana)->post(route('disposisi.selesai', $disposisi), [
            'keterangan' => 'Penyelesaian sudah diterbitkan.',
            'tautan_bukti' => 'https://drive.google.com/file/d/bukti-bka/view',
        ])->assertRedirect();

        $this->actingAs($pengirim)->getJson(route('notifikasi.popup'))
            ->assertOk()
            ->assertJsonPath('notifikasi.pesan', 'BKA - telah menyelesaikan tindak lanjut.')
            ->assertJsonPath('notifikasi.surat_id', $surat->id_surat);

        $this->assertDatabaseHas('notifikasi', [
            'id_pengguna' => $pengirim->id_pengguna,
            'id_surat' => $surat->id_surat,
            'tipe_notifikasi' => 'selesai',
            'sudah_dibaca' => false,
        ]);
    }
}
