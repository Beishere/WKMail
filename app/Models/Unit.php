<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Unit extends Model
{
    public const JENIS = [
        'rektorat' => 'Rektorat',
        'wakil_rektor' => 'Wakil Rektor',
        'unit_teknis' => 'Unit Teknis',
        'fakultas' => 'Fakultas',
        'program_studi' => 'Program Studi',
        'hmj' => 'HMJ',
        'alumni' => 'Alumni',
        'yayasan' => 'Yayasan',
        'eksternal' => 'Eksternal',
    ];

    protected $table = 'unit';
    protected $primaryKey = 'id_unit';
    protected $fillable = ['nama_unit', 'jenis_unit', 'id_induk', 'kode_pengirim_surat'];

    public function induk(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'id_induk', 'id_unit');
    }

    public function anak(): HasMany
    {
        return $this->hasMany(Unit::class, 'id_induk', 'id_unit');
    }

    public function pengguna(): HasMany
    {
        return $this->hasMany(Pengguna::class, 'id_unit', 'id_unit');
    }

    public function getJenisLabelAttribute(): string
    {
        return self::JENIS[$this->jenis_unit] ?? $this->jenis_unit;
    }

    /** Kode sumber surat default berdasarkan jenis unit pengirim (A/B/C). */
    public function getKodeSumberDefaultAttribute(): string
    {
        return match ($this->jenis_unit) {
            'yayasan' => 'A',
            'eksternal' => 'C',
            default => 'B',
        };
    }

    public function getIdentitasDisposisiAttribute(): array
    {
        $nama = strtoupper(trim($this->nama_unit));

        return match (true) {
            str_starts_with($nama, 'WAKIL REKTOR I') => [
                'singkatan' => 'WR I',
                'warna' => '#0693e3',
                'kelas' => 'border-sky-300 bg-sky-50 text-sky-800',
            ],
            str_starts_with($nama, 'WAKIL REKTOR II') => [
                'singkatan' => 'WR II',
                'warna' => '#ed6623',
                'kelas' => 'border-orange-300 bg-orange-50 text-orange-800',
            ],
            str_starts_with($nama, 'WAKIL REKTOR III') => [
                'singkatan' => 'WR III',
                'warna' => '#5e63c5',
                'kelas' => 'border-indigo-300 bg-indigo-50 text-indigo-800',
            ],
            str_starts_with($nama, 'BAA') => [
                'singkatan' => 'BAA',
                'warna' => '#2d338c',
                'kelas' => 'border-brand-300 bg-brand-50 text-brand-800',
            ],
            str_starts_with($nama, 'BAU') => [
                'singkatan' => 'BAU',
                'warna' => '#ed6623',
                'kelas' => 'border-orange-300 bg-orange-50 text-orange-800',
            ],
            str_starts_with($nama, 'BKA') => [
                'singkatan' => 'BKA',
                'warna' => '#0693e3',
                'kelas' => 'border-sky-300 bg-sky-50 text-sky-800',
            ],
            str_starts_with($nama, 'LPPM') => [
                'singkatan' => 'LPPM',
                'warna' => '#7c3aed',
                'kelas' => 'border-violet-300 bg-violet-50 text-violet-800',
            ],
            str_starts_with($nama, 'LPM') => [
                'singkatan' => 'LPM',
                'warna' => '#059669',
                'kelas' => 'border-emerald-300 bg-emerald-50 text-emerald-800',
            ],
            str_starts_with($nama, 'PUSTIK') => [
                'singkatan' => 'PUSTIK',
                'warna' => '#334155',
                'kelas' => 'border-slate-300 bg-slate-50 text-slate-800',
            ],
            str_contains($nama, 'FEB') || str_contains($nama, 'EKONOMI') => [
                'singkatan' => 'FEB',
                'warna' => '#eab308',
                'kelas' => 'border-yellow-300 bg-yellow-50 text-yellow-950',
            ],
            str_contains($nama, 'FAKULTAS TEKNIK') || str_contains($nama, '(FT)') => [
                'singkatan' => 'FT',
                'warna' => '#326bff',
                'kelas' => 'border-blue-300 bg-blue-50 text-blue-950',
            ],
            str_contains($nama, 'PERTANIAN') || str_contains($nama, '(FP)') => [
                'singkatan' => 'FP',
                'warna' => '#15803d',
                'kelas' => 'border-green-300 bg-green-50 text-green-950',
            ],
            str_contains($nama, 'HUKUM') || str_contains($nama, '(FH)') => [
                'singkatan' => 'FH',
                'warna' => '#991b1b',
                'kelas' => 'border-red-300 bg-red-50 text-red-950',
            ],
            $this->jenis_unit === 'rektorat' => [
                'singkatan' => 'REKTORAT',
                'warna' => '#171a4a',
                'kelas' => 'border-brand-300 bg-brand-50 text-brand-900',
            ],
            default => [
                'singkatan' => $this->namaUnitRingkasTanpaIdentitas(),
                'warna' => '#ed6623',
                'kelas' => 'border-orange-300 bg-orange-50 text-orange-800',
            ],
        };
    }

    private function namaUnitRingkasTanpaIdentitas(): string
    {
        $parts = preg_split('/\s+-\s+/', trim($this->nama_unit));
        return strtoupper(substr(trim($parts[0] ?? $this->nama_unit), 0, 12));
    }
}
