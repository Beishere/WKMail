<?php

namespace App\Services;

use App\Models\Pengguna;
use App\Models\Surat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class NomorSuratService
{
    private const KODE_PENGIRIM = [
        'FT' => [
            'FT' => 'Fakultas Teknik',
            'SI' => 'Sistem Informasi',
            'TM' => 'Teknik Mesin',
            'TS' => 'Teknik Sipil',
        ],
        'FEB' => [
            'FEB' => 'Fakultas Ekonomi dan Bisnis',
            'MNJ' => 'Manajemen',
            'AKN' => 'Akuntansi',
        ],
        'FH' => [
            'FH' => 'Fakultas Hukum',
        ],
        'FP' => [
            'FP' => 'Fakultas Pertanian',
            'AGR' => 'Agribisnis',
            'FTP' => 'Teknologi Pangan',
        ],
    ];

    private const BULAN_ROMAWI = [
        1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
        7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
    ];

    /** @return array<string, string> */
    public function pilihanKodePengirim(Pengguna $pengguna): array
    {
        $unit = $pengguna->unit;
        if (! $pengguna->isPengirimInternal() || ! $unit) {
            return [];
        }

        if ($unit->jenis_unit === 'program_studi') {
            $kode = $unit->kode_pengirim_surat;

            return $kode ? [$kode => $this->namaKodePengirim($kode)] : [];
        }

        if ($unit->jenis_unit === 'hmj') {
            $kode = $unit->induk?->jenis_unit === 'program_studi'
                ? $unit->induk->kode_pengirim_surat
                : null;
            if (! $kode && str_contains(mb_strtolower($unit->nama_unit), 'sistem informasi')) {
                $kode = 'SI';
            }

            return $kode ? [$kode => $this->namaKodePengirim($kode)] : [];
        }

        $kodeFakultas = $unit->jenis_unit === 'fakultas'
            ? ($unit->kode_pengirim_surat ?: $this->kodeFakultasDariNama($unit->nama_unit))
            : null;

        return $kodeFakultas ? (self::KODE_PENGIRIM[$kodeFakultas] ?? []) : [];
    }

    public function kodePengirimDefault(Pengguna $pengguna): ?string
    {
        $unit = $pengguna->unit;

        return match ($unit?->jenis_unit) {
            'fakultas' => $unit->kode_pengirim_surat ?: $this->kodeFakultasDariNama($unit->nama_unit),
            'program_studi' => $unit->kode_pengirim_surat,
            'hmj' => array_key_first($this->pilihanKodePengirim($pengguna)),
            default => null,
        };
    }

    private function kodeFakultasDariNama(string $namaUnit): ?string
    {
        $nama = mb_strtolower($namaUnit);

        return match (true) {
            str_contains($nama, '(ft)') => 'FT',
            str_contains($nama, '(feb)') => 'FEB',
            str_contains($nama, '(fh)') => 'FH',
            str_contains($nama, '(fp)') => 'FP',
            default => null,
        };
    }

    private function namaKodePengirim(string $kode): string
    {
        foreach (self::KODE_PENGIRIM as $pilihan) {
            if (isset($pilihan[$kode])) {
                return $pilihan[$kode];
            }
        }

        return $kode;
    }

    /** @param string[] $kodePengirim */
    public function nomorBerikutnya(array $kodePengirim): array
    {
        $tahun = (int) now()->format('Y');
        $nomor = [];

        foreach ($kodePengirim as $kode) {
            $sequence = DB::table('nomor_surat_pengirim_sequences')
                ->where('kode_pengirim', $kode)
                ->where('tahun', $tahun)
                ->value('next_number');
            $nomor[$kode] = $sequence === null
                ? $this->maksimumNomor($kode, $tahun) + 1
                : (int) $sequence;
        }

        return $nomor;
    }

    /** @return array{urut: int, kode_pengirim: string, kode_bidang: string, bulan: string, tahun: int}|null */
    public function komponen(?string $nomorSurat): ?array
    {
        if (! $nomorSurat || ! preg_match('/^(\d+)\/([^\/]+)\/([^\/]+)\/([IVXLCDM]+)\/(\d{4})$/', $nomorSurat, $match)) {
            return null;
        }

        return [
            'urut' => (int) $match[1],
            'kode_pengirim' => $match[2],
            'kode_bidang' => $match[3],
            'bulan' => $match[4],
            'tahun' => (int) $match[5],
        ];
    }

    public function terbitkan(string $kodePengirim, string $kodeBidang): string
    {
        $now = now();
        $tahun = (int) $now->format('Y');
        $bulan = self::BULAN_ROMAWI[(int) $now->format('n')];
        $max = $this->maksimumNomor($kodePengirim, $tahun);

        DB::table('nomor_surat_pengirim_sequences')->insertOrIgnore([
            'kode_pengirim' => $kodePengirim,
            'tahun' => $tahun,
            'next_number' => $max + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $sequence = DB::table('nomor_surat_pengirim_sequences')
            ->where('kode_pengirim', $kodePengirim)
            ->where('tahun', $tahun)
            ->lockForUpdate()
            ->first();

        if (! $sequence) {
            throw new RuntimeException("Urutan nomor surat untuk kode {$kodePengirim} tahun {$tahun} tidak tersedia.");
        }

        $urut = (int) $sequence->next_number;
        DB::table('nomor_surat_pengirim_sequences')
            ->where('id', $sequence->id)
            ->update([
                'next_number' => $urut + 1,
                'updated_at' => $now,
            ]);

        return $this->format($urut, $kodePengirim, $kodeBidang, $bulan, $tahun);
    }

    public function ubahKodeBidang(string $nomorSurat, string $kodeBidang, int $idSurat): string
    {
        if (! preg_match('/^(\d+)\/([^\/]+)\/([^\/]+)\/([IVXLCDM]+)\/(\d{4})$/', $nomorSurat, $match)) {
            return $nomorSurat;
        }

        $nomorBaru = $this->format((int) $match[1], $match[2], $kodeBidang, $match[4], (int) $match[5]);
        $tahun = (int) $match[5];
        if (Surat::query()
            ->where('nomor_surat', $nomorBaru)
            ->where('tahun_nomor_surat', $tahun)
            ->where('id_surat', '!=', $idSurat)
            ->exists()) {
            throw ValidationException::withMessages([
                'kode_bidang' => 'Perubahan kode bidang menghasilkan nomor surat yang sudah digunakan.',
            ]);
        }

        return $nomorBaru;
    }

    private function format(int $urut, string $kodePengirim, string $kodeBidang, string $bulan, int $tahun): string
    {
        return str_pad((string) $urut, 3, '0', STR_PAD_LEFT)
            ."/{$kodePengirim}/{$kodeBidang}/{$bulan}/{$tahun}";
    }

    private function maksimumNomor(string $kodePengirim, int $tahun): int
    {
        $numbers = Surat::query()
            ->where('nomor_surat', 'like', '%/'.$kodePengirim.'/%/'.$tahun)
            ->pluck('nomor_surat');
        $pattern = '/^(\d+)\/'.preg_quote($kodePengirim, '/').'\/[^\/]+\/[IVXLCDM]+\/'.preg_quote((string) $tahun, '/').'$/';
        $maximum = 0;

        foreach ($numbers as $number) {
            if (preg_match($pattern, $number, $match)) {
                $maximum = max($maximum, (int) $match[1]);
            }
        }

        return $maximum;
    }
}
