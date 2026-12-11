<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('surat', function (Blueprint $table) {
            $table->string('nomor_surat', 100)->nullable()->change();
            $table->string('nama_kegiatan', 255)->nullable();
            $table->string('singkatan_kegiatan', 30)->nullable();
        });

        Schema::create('nomor_surat_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('next_number');
            $table->timestamps();
        });

        DB::table('nomor_surat_sequences')->insert([
            'id' => 1,
            'next_number' => $this->nextNumber(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->synchronizeDepartmentCodes();
    }

    public function down(): void
    {
        if (DB::table('surat')->whereNull('nomor_surat')->exists()) {
            throw new \RuntimeException('Migrasi penomoran tidak dapat dibatalkan selama masih ada surat tanpa nomor resmi.');
        }

        $unitKemahasiswaan = DB::table('kode_bidang')->where('kode_bidang', 'O')->value('id_unit_wr');
        DB::table('surat')->where('kode_bidang', 'O')->update(['kode_bidang' => 'K']);
        DB::table('kode_bidang')->where('kode_bidang', 'K')->update([
            'nama_bidang' => 'Kemahasiswaan',
            'keterangan' => 'Kode untuk urusan kemahasiswaan.',
            'id_unit_wr' => $unitKemahasiswaan,
            'updated_at' => now(),
        ]);
        DB::table('kode_bidang')->where('kode_bidang', 'O')->delete();

        Schema::table('surat', function (Blueprint $table) {
            $table->string('nomor_surat', 100)->nullable(false)->change();
        });
        Schema::dropIfExists('nomor_surat_sequences');
        Schema::table('surat', function (Blueprint $table) {
            $table->dropColumn(['nama_kegiatan', 'singkatan_kegiatan']);
        });
    }

    private function nextNumber(): int
    {
        $maximum = 0;
        $numbers = DB::table('surat')
            ->whereNotNull('id_pengirim')
            ->whereNotNull('nomor_surat')
            ->pluck('nomor_surat');

        foreach ($numbers as $number) {
            if (preg_match('/^\s*(\d+)\//', $number, $matches)
                || preg_match('/^SRT\/\d{4}\/\d{1,2}\/(\d+)$/i', trim($number), $matches)) {
                $maximum = max($maximum, (int) $matches[1]);
            }
        }

        return $maximum + 1;
    }

    private function synchronizeDepartmentCodes(): void
    {
        $oldStudentAffairsWr = DB::table('kode_bidang')->where('kode_bidang', 'K')->value('id_unit_wr');
        $wr1 = DB::table('unit')->where('nama_unit', 'like', 'Wakil Rektor I%')->value('id_unit');
        $wr2 = DB::table('unit')->where('nama_unit', 'like', 'Wakil Rektor II%')->value('id_unit');
        $wr3 = DB::table('unit')->where('nama_unit', 'like', 'Wakil Rektor III%')->value('id_unit');
        $now = now();
        $codes = [
            'A' => 'Perencanaan',
            'B' => 'Keuangan',
            'C' => 'Kepegawaian',
            'D' => 'Perlengkapan',
            'E' => 'Organisasi',
            'F' => 'Ketatausahaan',
            'G' => 'Kerjasama',
            'H' => 'Hukum dan Humas',
            'I' => 'Pendidikan',
            'K' => 'Kebudayaan',
            'L' => 'Pendidikan Masyarakat',
            'M' => 'Kurikulum',
            'N' => 'Penelitian/Pengembangan',
            'O' => 'Kemahasiswaan',
            'P' => 'Pengabdian Pada Masyarakat',
            'Q' => 'Akademik',
            'R' => 'Prasarana dan Sarana',
            'S' => 'Pengawasan',
            'T' => 'Lain-lain',
            'U' => 'Senat Universitas',
            'V' => 'Pemasaran dan Promosi',
        ];
        $mappedUnits = [
            'B' => $wr2,
            'C' => $wr2,
            'D' => $wr2,
            'G' => $wr1,
            'O' => $oldStudentAffairsWr ?? $wr3,
            'Q' => $wr1,
        ];

        foreach ($codes as $code => $name) {
            $existing = DB::table('kode_bidang')->where('kode_bidang', $code)->first();
            $values = [
                'nama_bidang' => $name,
                'keterangan' => $code === 'O'
                    ? 'Kode untuk urusan kemahasiswaan.'
                    : null,
                'updated_at' => $now,
            ];

            if ($code === 'K') {
                $values['id_unit_wr'] = null;
            } elseif (isset($mappedUnits[$code])) {
                $values['id_unit_wr'] = $mappedUnits[$code];
            } elseif (! $existing) {
                $values['id_unit_wr'] = null;
            }

            if ($existing) {
                DB::table('kode_bidang')->where('kode_bidang', $code)->update($values);
            } else {
                DB::table('kode_bidang')->insert(array_merge($values, [
                    'kode_bidang' => $code,
                    'id_unit_wr' => $values['id_unit_wr'] ?? null,
                    'created_at' => $now,
                ]));
            }
        }

        DB::table('surat')->where('kode_bidang', 'K')->update(['kode_bidang' => 'O']);
    }
};
