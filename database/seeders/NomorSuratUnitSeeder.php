<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use App\Models\Role;
use App\Models\Unit;
use Illuminate\Database\Seeder;

class NomorSuratUnitSeeder extends Seeder
{
    public function run(): void
    {
        $fakultas = [
            'FT' => 'Fakultas Teknik (FT)',
            'FEB' => 'Fakultas Ekonomi dan Bisnis (FEB)',
            'FH' => 'Fakultas Hukum (FH)',
            'FP' => 'Fakultas Pertanian (FP)',
        ];
        $unitFakultas = [];
        foreach ($fakultas as $kode => $nama) {
            $unitFakultas[$kode] = Unit::where('nama_unit', $nama)->firstOrFail();
            $unitFakultas[$kode]->update(['kode_pengirim_surat' => $kode]);
        }

        foreach ([
            ['Sistem Informasi', 'SI', 'FT'],
            ['Teknik Mesin', 'TM', 'FT'],
            ['Teknik Sipil', 'TS', 'FT'],
            ['Manajemen', 'MNJ', 'FEB'],
            ['Akuntansi', 'AKN', 'FEB'],
            ['Agribisnis', 'AGR', 'FP'],
            ['Teknologi Pangan', 'FTP', 'FP'],
        ] as [$nama, $kode, $kodeFakultas]) {
            Unit::updateOrCreate(
                ['nama_unit' => "Program Studi {$nama} ({$kode})"],
                [
                    'jenis_unit' => 'program_studi',
                    'kode_pengirim_surat' => $kode,
                    'id_induk' => $unitFakultas[$kodeFakultas]->id_unit,
                ]
            );
        }

        $roleId = Role::where('kode_role', Role::PENGIRIM)->value('id_role');
        foreach ([
            ['admin.ft@widyakarya.ac.id', 'Admin Fakultas Teknik (FT)', 'FT'],
            ['admin.feb@widyakarya.ac.id', 'Admin Fakultas Ekonomi dan Bisnis (FEB)', 'FEB'],
            ['admin.fh@widyakarya.ac.id', 'Admin Fakultas Hukum (FH)', 'FH'],
            ['admin.fp@widyakarya.ac.id', 'Admin Fakultas Pertanian (FP)', 'FP'],
        ] as [$email, $nama, $kode]) {
            Pengguna::firstOrCreate(
                ['email' => $email],
                [
                    'nama' => $nama,
                    'password_hash' => 'password',
                    'id_role' => $roleId,
                    'id_unit' => $unitFakultas[$kode]->id_unit,
                    'status_aktif' => true,
                ]
            );
        }
    }
}
