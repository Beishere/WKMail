<?php

namespace App\Services;

use App\Models\Disposisi;
use App\Models\Lampiran;
use App\Models\Notifikasi;
use App\Models\Pengguna;
use App\Models\RiwayatStatus;
use App\Models\Role;
use App\Models\Surat;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Mesin alur kerja disposisi surat.
 *
 * Terkirim -> (Perlu Revisi) -> Divalidasi -> Dibaca -> Didisposisi -> Diproses/Pending -> Selesai
 *                                                  \-> Diarsipkan (tidak perlu disposisi)
 *
 * Setiap perubahan status dicatat pada RIWAYAT_STATUS dan memicu NOTIFIKASI ke pihak terkait.
 */
class DisposisiService
{
    public function __construct(protected NomorSuratService $nomorSuratService) {}

    // ================================================================ PENGIRIM

    /** @param UploadedFile[] $files */
    public function kirimSurat(Pengguna $pengirim, array $data, array $files = []): Surat
    {
        return DB::transaction(function () use ($pengirim, $data, $files) {
            $nomorSurat = isset($data['kode_pengirim_surat'], $data['kode_bidang'])
                ? $this->nomorSuratService->terbitkan($data['kode_pengirim_surat'], $data['kode_bidang'])
                : ($data['nomor_surat'] ?? null);
            $surat = Surat::create([
                'nomor_surat' => $nomorSurat,
                'kode_pengirim_surat' => $data['kode_pengirim_surat'] ?? null,
                'kode_bidang' => $data['kode_bidang'] ?? null,
                'perihal' => $data['perihal'],
                'nama_kegiatan' => $data['nama_kegiatan'] ?? $data['perihal'],
                'isi_surat' => $this->sinkronkanNomorDalamIsi(
                    $data['isi_surat'] ?? null,
                    $nomorSurat
                ),
                'tautan_dokumen' => $data['tautan_dokumen'] ?? null,
                'tanggal_surat' => $data['tanggal_surat'] ?? now()->toDateString(),
                'sifat_surat' => 'Biasa',
                'id_template' => $data['id_template'] ?? null,
                'id_pengirim' => $pengirim->id_pengguna,
                'tanggal_diterima' => now(),
                'status_terkini' => Surat::TERKIRIM,
            ]);

            $this->simpanLampiran($surat, $files);
            $pengirimRingkas = $pengirim->unit ? $this->namaUnitRingkas($pengirim->unit->nama_unit) : 'Pengirim';
            $this->catat($surat, $pengirim, Surat::TERKIRIM, "{$pengirimRingkas} - mengirim surat");

            if (($data['jalur_disposisi'] ?? 'rektorat') === 'langsung') {
                $units = Unit::whereKey((int) $data['unit_tujuan'])->get();
                foreach ($units as $unit) {
                    $this->buatDisposisi($surat, $pengirim, $unit, [
                        'instruksi' => $data['instruksi'],
                        'catatan' => 'Disposisi langsung oleh pengirim.',
                        'batas_waktu' => null,
                    ]);
                }
                $surat->update(['status_terkini' => Surat::DIDISPOSISI]);
                $tujuan = $units->map(fn (Unit $unit) => $this->namaUnitRingkas($unit->nama_unit))->join(', ');
                $this->catat(
                    $surat,
                    $pengirim,
                    Surat::DIDISPOSISI,
                    "Pengirim - disposisi langsung ke {$tujuan}"
                );
            }

            if (($data['jalur_disposisi'] ?? 'rektorat') !== 'langsung') {
                $this->notify(
                    $this->penggunaRole(Role::ADMIN),
                    $surat,
                    ($surat->is_urgent ? '[URGENT] ' : '')."Surat baru \"{$surat->perihal}\" dari {$pengirim->nama} menunggu validasi.",
                    'surat_baru'
                );
            }

            if (! $surat->tautan_dokumen) {
                $this->simpanSnapshotTandaTangan($surat, $pengirim);
            }

            return $surat;
        });
    }

    /** @param UploadedFile[] $files */
    public function registrasiSuratEksternal(Pengguna $admin, array $data, array $files): Surat
    {
        return DB::transaction(function () use ($admin, $data, $files) {
            $surat = Surat::create([
                'nomor_surat' => $data['nomor_surat'],
                'perihal' => $data['perihal'],
                'tautan_dokumen' => $data['tautan_dokumen'] ?? null,
                'isi_surat' => $this->sinkronkanNomorDalamIsi(
                    $data['isi_surat'] ?? null,
                    $data['nomor_surat'] ?? null
                ),
                'isi_surat_eksternal' => $data['isi_surat_eksternal'] ?? null,
                'tanggal_surat' => $data['tanggal_surat'],
                'tanggal_diterima' => now(),
                'sifat_surat' => $data['sifat_surat'],
                'kode_sumber' => $data['kode_sumber'],
                'id_pengirim' => null,
                'nama_pengirim_eksternal' => $data['nama_pengirim_eksternal'],
                'instansi_pengirim_eksternal' => $data['instansi_pengirim_eksternal'],
                'status_terkini' => Surat::TERKIRIM,
            ]);

            $this->simpanLampiran($surat, $files);
            $this->catat(
                $surat,
                $admin,
                Surat::TERKIRIM,
                "Admin - meregistrasi surat eksternal"
            );

            return $surat;
        });
    }

    /** @param UploadedFile[] $files */
    public function perbaruiSuratEksternal(Surat $surat, Pengguna $admin, array $data, array $files = []): Surat
    {
        return DB::transaction(function () use ($surat, $admin, $data, $files) {
            if ($files !== []) {
                $surat->lampiran()->update(['diganti_pada' => now()]);
            }

            $surat->update([
                'nomor_surat' => $data['nomor_surat'],
                'perihal' => $data['perihal'],
                'tautan_dokumen' => $data['tautan_dokumen'] ?? null,
                'isi_surat' => $data['isi_surat'] ?? null,
                'isi_surat_eksternal' => $data['isi_surat_eksternal'] ?? $surat->isi_surat_eksternal,
                'tanggal_surat' => $data['tanggal_surat'],
                'sifat_surat' => $data['sifat_surat'],
                'kode_sumber' => $data['kode_sumber'],
                'nama_pengirim_eksternal' => $data['nama_pengirim_eksternal'],
                'instansi_pengirim_eksternal' => $data['instansi_pengirim_eksternal'],
                'catatan_admin' => null,
                'status_terkini' => Surat::TERKIRIM,
            ]);

            $this->simpanLampiran($surat, $files);
            $this->catat(
                $surat,
                $admin,
                Surat::TERKIRIM,
                'Admin - menyimpan revisi surat eksternal'
            );

            $admins = $this->penggunaRole(Role::ADMIN)
                ->reject(fn (Pengguna $user) => $user->id_pengguna === $admin->id_pengguna);
            $this->notify(
                $admins,
                $surat,
                "Surat eksternal \"{$surat->perihal}\" telah diperbaiki dan menunggu verifikasi ulang.",
                'surat_revisi'
            );

            return $surat;
        });
    }

    /** @param UploadedFile[] $files */
    public function kirimUlang(Surat $surat, Pengguna $pengirim, array $data, array $files = []): Surat
    {
        return DB::transaction(function () use ($surat, $pengirim, $data, $files) {
            $suratTerkunci = Surat::query()->lockForUpdate()->findOrFail($surat->getKey());
            abort_unless(
                $pengirim->isPengirimInternal() && $suratTerkunci->id_pengirim === $pengirim->id_pengguna,
                403,
                'Hanya pengirim internal yang dapat memperbarui surat miliknya.'
            );
            if (! in_array($suratTerkunci->status_terkini, [Surat::TERKIRIM, Surat::PERLU_REVISI], true)) {
                throw ValidationException::withMessages([
                    'surat' => 'Surat hanya dapat diubah sebelum Admin Rektorat memvalidasi.',
                ]);
            }

            $statusSebelumEdit = $suratTerkunci->status_terkini;
            $surat->setRawAttributes($suratTerkunci->getAttributes(), true);
            $kodePengirim = $data['kode_pengirim_surat'] ?? $surat->kode_pengirim_surat;
            $kodeBidang = $data['kode_bidang'] ?? $surat->kode_bidang;
            $nomorSurat = $surat->nomor_surat;
            if ($kodePengirim && $kodeBidang) {
                if (! $surat->kode_pengirim_surat || $kodePengirim !== $surat->kode_pengirim_surat) {
                    $nomorSurat = $this->nomorSuratService->terbitkan($kodePengirim, $kodeBidang);
                } elseif ($kodeBidang !== $surat->kode_bidang) {
                    $nomorSurat = $this->nomorSuratService->ubahKodeBidang(
                        (string) $surat->nomor_surat,
                        $kodeBidang,
                        $surat->id_surat
                    );
                }
            }
            $surat->update([
                'nomor_surat' => $nomorSurat,
                'kode_pengirim_surat' => $kodePengirim,
                'kode_bidang' => $kodeBidang,
                'perihal' => $data['perihal'],
                'nama_kegiatan' => $data['nama_kegiatan'] ?? $data['perihal'],
                'isi_surat' => $this->sinkronkanNomorDalamIsi(
                    $data['isi_surat'] ?? null,
                    $nomorSurat
                ),
                'tautan_dokumen' => $data['tautan_dokumen'] ?? null,
                'tanggal_surat' => $data['tanggal_surat'] ?? $surat->tanggal_surat,
                'sifat_surat' => $data['sifat_surat'] ?? $surat->sifat_surat,
                'status_terkini' => Surat::TERKIRIM,
                'catatan_admin' => null,
            ]);

            $this->simpanLampiran($surat, $files);
            $keterangan = $statusSebelumEdit === Surat::PERLU_REVISI
                ? 'Surat direvisi dan dikirim ulang oleh pengirim.'
                : 'Pengajuan diperbarui oleh pengirim sebelum validasi Admin Rektorat.';
            $pengirimRingkas = $pengirim->unit ? $this->namaUnitRingkas($pengirim->unit->nama_unit) : 'Pengirim';
            $keteranganRingkas = $statusSebelumEdit === Surat::PERLU_REVISI
                ? "{$pengirimRingkas} - mengirim ulang revisi"
                : "{$pengirimRingkas} - memperbarui surat";
            $this->catat($surat, $pengirim, Surat::TERKIRIM, $keteranganRingkas);

            if (($data['jalur_disposisi'] ?? 'rektorat') === 'langsung') {
                $units = Unit::whereKey((int) $data['unit_tujuan'])->get();
                foreach ($units as $unit) {
                    $this->buatDisposisi($surat, $pengirim, $unit, [
                        'instruksi' => $data['instruksi'],
                        'catatan' => 'Disposisi langsung oleh pengirim.',
                        'batas_waktu' => null,
                    ]);
                }
                $surat->update(['status_terkini' => Surat::DIDISPOSISI]);
                $tujuan = $units->map(fn (Unit $unit) => $this->namaUnitRingkas($unit->nama_unit))->join(', ');
                $this->catat(
                    $surat,
                    $pengirim,
                    Surat::DIDISPOSISI,
                    "Pengirim - disposisi langsung ke {$tujuan}"
                );
            } else {
                $this->notify(
                    $this->penggunaRole(Role::ADMIN),
                    $surat,
                    $statusSebelumEdit === Surat::PERLU_REVISI
                        ? "Surat \"{$surat->perihal}\" telah direvisi oleh {$pengirim->nama} dan menunggu validasi ulang."
                        : "Pengajuan surat \"{$surat->perihal}\" diperbarui oleh {$pengirim->nama} sebelum validasi.",
                    'surat_revisi'
                );
            }

            if (! $surat->tautan_dokumen) {
                $this->simpanSnapshotTandaTangan($surat, $pengirim);
            }

            return $surat;
        });
    }

    public function hapusPengajuan(Surat $surat, Pengguna $pengirim): void
    {
        $paths = DB::transaction(function () use ($surat, $pengirim): array {
            $surat = Surat::query()->lockForUpdate()->findOrFail($surat->getKey());
            abort_unless(
                $pengirim->isPengirimInternal() && $surat->id_pengirim === $pengirim->id_pengguna,
                403,
                'Hanya pengirim internal yang dapat menghapus surat miliknya.'
            );

            if ($surat->status_terkini !== Surat::TERKIRIM
                || $surat->riwayat()->where('status', Surat::PERLU_REVISI)->exists()) {
                throw ValidationException::withMessages([
                    'surat' => 'Surat hanya dapat dihapus selama pengajuan awal dan sebelum diperiksa Admin Rektorat.',
                ]);
            }

            $paths = $surat->semuaLampiran()->pluck('path_file')->all();
            if ($surat->path_tanda_tangan) {
                $paths[] = $surat->path_tanda_tangan;
            }
            $surat->delete();

            return array_values(array_unique($paths));
        });

        if ($paths !== [] && ! Storage::disk('local')->delete($paths)) {
            throw new RuntimeException('Pengajuan telah dihapus, tetapi berkas terkait gagal dibersihkan dari penyimpanan.');
        }
    }

    // ================================================================ ADMIN REKTORAT

    public function validasi(Surat $surat, Pengguna $admin, array $data): void
    {
        DB::transaction(function () use ($surat, $admin, $data) {
            $suratTerkunci = Surat::query()->lockForUpdate()->findOrFail($surat->getKey());
            if ($suratTerkunci->status_terkini !== Surat::TERKIRIM) {
                throw ValidationException::withMessages([
                    'surat' => 'Surat ini tidak lagi menunggu validasi Admin Rektorat.',
                ]);
            }
            $surat->setRawAttributes($suratTerkunci->getAttributes(), true);
            $nomorSebelumValidasi = $surat->nomor_surat;

            $nomorAgenda = $surat->nomor_agenda;
            $tahunAgenda = $surat->tahun_agenda;
            if ($nomorAgenda === null) {
                [$nomorAgenda, $tahunAgenda] = $this->terbitkanNomorAgenda($data['kode_sumber']);
            }
            $perubahan = [
                'kode_sumber' => $data['kode_sumber'],
                'kode_bidang' => $data['kode_bidang'],
                'sifat_surat' => $data['sifat_surat'] ?? $surat->sifat_surat,
                'nomor_agenda' => $nomorAgenda,
                'tahun_agenda' => $tahunAgenda,
                'id_unit_saran' => null,
                'catatan_admin' => $data['catatan_admin'] ?? null,
                'tanggal_diterima' => $surat->tanggal_diterima ?? now(),
                'status_terkini' => Surat::DIVALIDASI,
            ];
            if ($surat->kode_pengirim_surat && $surat->kode_bidang !== $data['kode_bidang']) {
                $perubahan['nomor_surat'] = $this->nomorSuratService->ubahKodeBidang(
                    (string) $surat->nomor_surat,
                    $data['kode_bidang'],
                    $surat->id_surat
                );
            }
            if (! $surat->nomor_surat && ! empty($data['nomor_surat'])) {
                $perubahan['nomor_surat'] = $data['nomor_surat'];
            }
            $surat->update($perubahan);

            $surat->load('kategoriSumber', 'bidang');
            $perubahanNomor = $surat->nomor_surat !== $nomorSebelumValidasi
                ? "Nomor surat diperbarui menjadi {$surat->nomor_surat}; "
                : '';
            $ket = "Divalidasi & diklasifikasi: kode {$surat->kode_klasifikasi} "
                ."({$surat->kategoriSumber?->nama_kategori} / {$surat->bidang?->nama_bidang}); "
                .$perubahanNomor
                ."nomor agenda {$surat->nomor_agenda}/{$surat->tahun_agenda} diterbitkan.";
            $this->catat($surat, $admin, Surat::DIVALIDASI, "Admin - memvalidasi surat"
                ." (Agenda {$surat->nomor_agenda}/{$surat->tahun_agenda}, Kode {$surat->kode_klasifikasi})");

            $this->notify(
                $this->penggunaRole(Role::REKTOR),
                $surat,
                ($surat->is_urgent ? '[URGENT] ' : '')."Surat \"{$surat->perihal}\" (Agenda {$surat->nomor_agenda}) telah divalidasi dan menunggu disposisi Anda.",
                'surat_divalidasi'
            );
            $this->notify($surat->pengirim, $surat, "Surat \"{$surat->perihal}\" telah divalidasi oleh Rektorat. Nomor agenda: {$surat->nomor_agenda}.", 'status');
        });
    }

    /** @return array{string, int} */
    protected function terbitkanNomorAgenda(string $kodeSumber): array
    {
        $tahun = (int) now()->year;
        $now = now();

        DB::table('nomor_agenda_sequences')->insertOrIgnore([
            'kode_sumber' => $kodeSumber,
            'tahun' => $tahun,
            'next_number' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sequence = DB::table('nomor_agenda_sequences')
            ->where('kode_sumber', $kodeSumber)
            ->where('tahun', $tahun)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            throw new RuntimeException("Urutan nomor agenda untuk kode {$kodeSumber} tahun {$tahun} tidak tersedia.");
        }

        $urut = (int) $sequence->next_number;
        DB::table('nomor_agenda_sequences')
            ->where('id', $sequence->id)
            ->update([
                'next_number' => $urut + 1,
                'updated_at' => $now,
            ]);

        return [
            $kodeSumber.'-'.str_pad((string) $urut, 3, '0', STR_PAD_LEFT),
            $tahun,
        ];
    }

    public function tolak(Surat $surat, Pengguna $admin, string $catatan): void
    {
        DB::transaction(function () use ($surat, $admin, $catatan) {
            $surat = Surat::query()->lockForUpdate()->findOrFail($surat->getKey());
            if ($surat->status_terkini !== Surat::TERKIRIM) {
                throw ValidationException::withMessages([
                    'surat' => 'Surat ini tidak lagi menunggu pemeriksaan Admin Rektorat.',
                ]);
            }

            $surat->update(['status_terkini' => Surat::PERLU_REVISI, 'catatan_admin' => $catatan]);
            $eksternal = (bool) $surat->nama_pengirim_eksternal;
            $keterangan = $eksternal
                ? 'Perlu diperbaiki oleh Admin Rektorat: '.$catatan
                : 'Dikembalikan untuk revisi: '.$catatan;

            $this->catat($surat, $admin, Surat::PERLU_REVISI, "Admin - meminta revisi".($catatan ? ': '.$catatan : ''));

            if (! $eksternal) {
                $this->notify(
                    $surat->pengirim,
                    $surat,
                    "Surat \"{$surat->perihal}\" perlu direvisi. Catatan: {$catatan}",
                    'perlu_revisi'
                );
            }
        });
    }

    // ================================================================ REKTOR

    public function tandaiDibaca(Surat $surat, Pengguna $rektor): void
    {
        if ($surat->status_terkini !== Surat::DIVALIDASI) {
            return;
        }

        $surat->update(['status_terkini' => Surat::DIBACA]);
        $this->catat($surat, $rektor, Surat::DIBACA, 'Rektor - membaca surat');
        $this->notify($surat->pengirim, $surat, "Surat \"{$surat->perihal}\" telah dibaca oleh Rektor.", 'status');
    }

    public function arsipkan(Surat $surat, Pengguna $rektor, ?string $catatan): void
    {
        DB::transaction(function () use ($surat, $rektor, $catatan) {
            $surat->update([
                'status_sebelum_arsip' => $surat->status_terkini,
                'status_terkini' => Surat::DIARSIPKAN,
            ]);
            $this->catat($surat, $rektor, Surat::DIARSIPKAN, 'Rektor - mengarsipkan surat sebagai informasi'
                .($catatan ? ". Catatan: {$catatan}" : ''));
            $this->notify($surat->pengirim, $surat, "Surat \"{$surat->perihal}\" telah diterima Rektor dan diarsipkan sebagai informasi.", 'selesai');
        });
    }

    public function batalArsip(Surat $surat, Pengguna $rektor, string $catatan): void
    {
        DB::transaction(function () use ($surat, $rektor, $catatan) {
            $statusSebelumArsip = $surat->status_sebelum_arsip
                ?? RiwayatStatus::where('id_surat', $surat->id_surat)
                    ->where('status', '!=', Surat::DIARSIPKAN)
                    ->orderByDesc('waktu')
                    ->orderByDesc('id_riwayat')
                    ->value('status');

            if (! in_array($statusSebelumArsip, [Surat::DIVALIDASI, Surat::DIBACA], true)) {
                throw ValidationException::withMessages([
                    'catatan' => 'Status surat sebelum diarsipkan tidak ditemukan, jadi surat tidak dapat dipulihkan otomatis.',
                ]);
            }

            $surat->update([
                'status_terkini' => $statusSebelumArsip,
                'status_sebelum_arsip' => null,
            ]);
            $this->catat(
                $surat,
                $rektor,
                $statusSebelumArsip,
                "Rektor - membatalkan pengarsipan. Kembali ke {$statusSebelumArsip}. Alasan: {$catatan}"
            );
            $this->notify(
                $surat->pengirim,
                $surat,
                "Pengarsipan surat \"{$surat->perihal}\" dibatalkan dan statusnya dipulihkan ke {$statusSebelumArsip}.",
                'status'
            );
            $this->notify(
                $this->penggunaRole(Role::ADMIN),
                $surat,
                "Surat \"{$surat->perihal}\" dipulihkan dari arsip oleh Rektor.",
                'status'
            );
        });
    }

    /** Rektor -> Wakil Rektor (bisa lebih dari satu). */
    public function disposisiRektor(Surat $surat, Pengguna $rektor, array $data): void
    {
        DB::transaction(function () use ($surat, $rektor, $data) {
            $units = Unit::whereIn('id_unit', $data['unit_tujuan'])->get();

            foreach ($units as $unit) {
                $this->buatDisposisi($surat, $rektor, $unit, $data);
            }

            $surat->update(['status_terkini' => Surat::DIDISPOSISI]);
            $tujuan = $units->map(fn (Unit $unit) => $this->namaUnitRingkas($unit->nama_unit))->join(', ');
            $this->catat($surat, $rektor, Surat::DIDISPOSISI,
                "Rektor - disposisi ke {$tujuan}");
            $this->notify($surat->pengirim, $surat,
                "Surat \"{$surat->perihal}\" telah disetujui dan didisposisikan oleh Rektor.", 'status');
        });
    }

    // ================================================================ WAKIL REKTOR / UNIT TEKNIS

    public function bacaDisposisi(Disposisi $disposisi, Pengguna $user): void
    {
        if ($disposisi->status !== Surat::TERKIRIM) {
            return;
        }

        $disposisi->update(['status' => Surat::DIBACA]);
        $unitRingkas = $this->namaUnitRingkas($disposisi->unitTujuan->nama_unit);
        $this->catat($disposisi->surat, $user, Surat::DIBACA,
            "{$unitRingkas} - membaca disposisi");
    }

    /** Admin Rektorat atau Wakil Rektor -> Unit Teknis. */
    public function teruskan(Disposisi $induk, Pengguna $pemberi, array $data): void
    {
        DB::transaction(function () use ($induk, $pemberi, $data) {
            $surat = $induk->surat;
            $units = Unit::whereIn('id_unit', $data['unit_tujuan'])->get();

            foreach ($units as $unit) {
                $this->buatDisposisi($surat, $pemberi, $unit, $data, $induk);
            }

            $induk->update(['status' => Surat::DIDISPOSISI]);
            $tujuan = $units->map(fn (Unit $unit) => $this->namaUnitRingkas($unit->nama_unit))->join(', ');
            $penerus = $pemberi->isAdmin()
                ? "Admin Rektorat ({$pemberi->nama}) - disposisi ke {$tujuan}"
                : "{$this->namaUnitRingkas($induk->unitTujuan->nama_unit)} - disposisi ke {$tujuan}";
            $this->catat($surat, $pemberi, Surat::DIDISPOSISI,
                $penerus);
            $this->sinkronStatusSurat($surat);
        });
    }

    private function namaUnitRingkas(string $namaUnit): string
    {
        $namaUnit = trim($namaUnit);
        if (preg_match('/^(.+?)\s+\(([A-Z]{2,10})\)$/', $namaUnit, $match)) {
            return $match[2];
        }
        if (str_contains($namaUnit, ' - ')) {
            return trim((string) explode(' - ', $namaUnit, 2)[0]);
        }
        return $namaUnit;
    }

    public function updateProgres(Disposisi $disposisi, Pengguna $user, string $status, ?string $keterangan): void
    {
        DB::transaction(function () use ($disposisi, $user, $status, $keterangan) {
            $disposisi->update(['status' => $status]);
            $surat = $disposisi->surat;
            $unitRingkas = $this->namaUnitRingkas($disposisi->unitTujuan->nama_unit);

            $this->catat($surat, $user, $status,
                "{$unitRingkas} - status menjadi {$status}");

            $this->sinkronStatusSurat($surat);

            $this->notify(
                collect([$surat->pengirim, $disposisi->pemberi])->filter()->unique('id_pengguna'),
                $surat,
                "{$unitRingkas} - status penanganan menjadi {$status}.",
                'status'
            );
        });
    }

    public function selesaikan(Disposisi $disposisi, Pengguna $user, ?string $keterangan, ?string $tautanBukti = null): void
    {
        DB::transaction(function () use ($disposisi, $user, $keterangan, $tautanBukti) {
            $surat = $disposisi->surat;
            $unitRingkas = $this->namaUnitRingkas($disposisi->unitTujuan->nama_unit);
            $disposisi->update([
                'status' => Surat::SELESAI,
                'tautan_bukti' => $tautanBukti,
            ]);

            $this->catat($surat, $user, Surat::SELESAI,
                "{$unitRingkas} - menyelesaikan tindak lanjut");

            // Naikkan status ke disposisi induk bila seluruh turunannya selesai
            $induk = $disposisi->induk;
            while ($induk) {
                if ($induk->turunan()->where('status', '!=', Surat::SELESAI)->exists()) {
                    break;
                }
                $induk->update(['status' => Surat::SELESAI]);
                $induk = $induk->induk;
            }

            if ($disposisi->pemberi) {
                $this->notify($disposisi->pemberi, $surat,
                    "{$disposisi->unitTujuan->nama_unit} telah menyelesaikan disposisi surat \"{$surat->perihal}\".", 'status');
            }
            $this->sinkronStatusSurat($surat, $user);
            $this->notify(
                $surat->pengirim,
                $surat,
                "{$unitRingkas} - telah menyelesaikan tindak lanjut.",
                'selesai'
            );
        });
    }

    // ================================================================ HELPER

    /**
     * Hitung status surat berdasarkan status seluruh disposisi.
     */
    public function sinkronStatusSurat(Surat $surat, ?Pengguna $user = null): void
    {
        $semua = $surat->disposisi()->get();
        if ($semua->isEmpty()) {
            return;
        }

        $akar = $semua->whereNull('id_induk_disposisi');
        $statusBaru = match (true) {
            $akar->every(fn ($d) => $d->status === Surat::SELESAI) => Surat::SELESAI,
            $semua->contains('status', Surat::DIPROSES) => Surat::DIPROSES,
            $semua->contains('status', Surat::PENDING) => Surat::PENDING,
            $semua->contains('status', Surat::SELESAI) => Surat::DIPROSES,
            default => Surat::DIDISPOSISI,
        };

        if ($statusBaru === $surat->status_terkini) {
            return;
        }

        $surat->update(['status_terkini' => $statusBaru]);

        if ($statusBaru === Surat::SELESAI) {
            $this->catat($surat, $user, Surat::SELESAI, 'Surat - dinyatakan selesai');
            $this->notify($surat->pengirim, $surat, "Surat \"{$surat->perihal}\" telah SELESAI ditindaklanjuti.", 'selesai');
            $this->notify($this->penggunaRole(Role::ADMIN)->merge($this->penggunaRole(Role::REKTOR)), $surat,
                "Surat \"{$surat->perihal}\" telah selesai ditindaklanjuti.", 'selesai');
        }
    }

    protected function buatDisposisi(Surat $surat, Pengguna $pemberi, Unit $unit, array $data, ?Disposisi $induk = null): Disposisi
    {
        $penerima = $unit->pengguna()->where('status_aktif', true)->orderBy('id_pengguna')->first();

        $disposisi = Disposisi::create([
            'id_surat' => $surat->id_surat,
            'id_induk_disposisi' => $induk?->id_disposisi,
            'id_pemberi' => $pemberi->id_pengguna,
            'id_penerima' => $penerima?->id_pengguna,
            'id_unit_tujuan' => $unit->id_unit,
            'instruksi' => $data['instruksi'],
            'catatan' => $data['catatan'] ?? null,
            'tanggal_disposisi' => now(),
            'batas_waktu' => $data['batas_waktu'] ?? null,
            'status' => Surat::TERKIRIM,
        ]);

        $this->notify(
            $unit->pengguna()->where('status_aktif', true)->get(),
            $surat,
            ($surat->is_urgent ? '[URGENT] ' : '')."Disposisi baru dari {$pemberi->nama}: \"{$surat->perihal}\".",
            'disposisi_baru'
        );

        return $disposisi;
    }

    protected function simpanSnapshotTandaTangan(Surat $surat, Pengguna $pengirim): void
    {
        $disk = Storage::disk('local');
        $pathProfil = $pengirim->path_tanda_tangan;
        $pathLama = $surat->path_tanda_tangan;
        $pathBaru = null;

        if ($pathProfil) {
            if (! $disk->exists($pathProfil)) {
                throw ValidationException::withMessages([
                    'tanda_tangan' => 'File tanda tangan profil tidak ditemukan. Unggah kembali tanda tangan Anda.',
                ]);
            }

            $extension = strtolower(pathinfo($pathProfil, PATHINFO_EXTENSION));
            if (! in_array($extension, ['png', 'jpg', 'jpeg'], true)) {
                throw ValidationException::withMessages([
                    'tanda_tangan' => 'File tanda tangan profil harus berupa PNG atau JPG.',
                ]);
            }

            $extension = $extension === 'jpeg' ? 'jpg' : $extension;
            $pathBaru = "surat/{$surat->id_surat}/tanda-tangan/".Str::uuid().".{$extension}";
            if (! $disk->copy($pathProfil, $pathBaru)) {
                throw new RuntimeException('Gagal menyimpan salinan tanda tangan untuk surat.');
            }
        }

        $surat->update(['path_tanda_tangan' => $pathBaru]);

        if ($pathLama && $pathLama !== $pathBaru) {
            $disk->delete($pathLama);
        }
    }

    /** @param UploadedFile[] $files */
    public function simpanLampiran(Surat $surat, array $files, string $jenis = 'lampiran', ?Disposisi $disposisi = null): void
    {
        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }
            $path = $file->store("surat/{$surat->id_surat}/{$jenis}", 'local');
            Lampiran::create([
                'id_surat' => $surat->id_surat,
                'id_disposisi' => $disposisi?->id_disposisi,
                'jenis' => $jenis,
                'nama_file' => $file->getClientOriginalName(),
                'path_file' => $path,
                'ukuran_kb' => (int) ceil($file->getSize() / 1024),
            ]);
        }
    }

    public function catat(Surat $surat, ?Pengguna $user, string $status, ?string $keterangan = null): RiwayatStatus
    {
        return RiwayatStatus::create([
            'id_surat' => $surat->id_surat,
            'id_pengguna' => $user?->id_pengguna,
            'status' => $status,
            'waktu' => now(),
            'keterangan' => $keterangan,
        ]);
    }

    /** @param Pengguna|Collection<int, Pengguna>|null $users */
    public function notify(Pengguna|Collection|null $users, ?Surat $surat, string $pesan, string $tipe): void
    {
        if (! $users) {
            return;
        }

        $users = $users instanceof Pengguna ? collect([$users]) : $users;

        foreach ($users->unique('id_pengguna') as $user) {
            Notifikasi::create([
                'id_pengguna' => $user->id_pengguna,
                'id_surat' => $surat?->id_surat,
                'pesan' => $pesan,
                'tipe_notifikasi' => $tipe,
                'sudah_dibaca' => false,
                'waktu' => now(),
            ]);
        }
    }

    protected function penggunaRole(string $kodeRole): Collection
    {
        return Pengguna::where('status_aktif', true)
            ->whereHas('role', fn ($q) => $q->where('kode_role', $kodeRole))
            ->get();
    }

    protected function sinkronkanNomorDalamIsi(?string $isi, ?string $nomor): ?string
    {
        if ($isi === null || trim((string) $nomor) === '') {
            return $isi;
        }

        return preg_replace_callback(
            '/^(\h*Nomor\h*:\h*).*$/imu',
            fn (array $matches): string => $matches[1].$nomor,
            $isi,
            1
        ) ?? $isi;
    }
}
