<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiwayatStatus extends Model
{
    public $timestamps = false;

    protected $table = 'riwayat_status';
    protected $primaryKey = 'id_riwayat';
    protected $fillable = ['id_surat', 'id_pengguna', 'status', 'waktu', 'keterangan'];

    protected function casts(): array
    {
        return ['waktu' => 'datetime'];
    }

    public function surat(): BelongsTo
    {
        return $this->belongsTo(Surat::class, 'id_surat', 'id_surat');
    }

    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(Pengguna::class, 'id_pengguna', 'id_pengguna');
    }

    public function getRingkasanPelacakanAttribute(): string
    {
        $keterangan = trim((string) $this->keterangan);
        $entitas = $this->entitas_pelacakan;

        if ($this->status === \App\Models\Surat::SELESAI) {
            if (preg_match('/^(.+?)\\s*-\\s*menyelesaikan\\s*tindak lanjut/i', $keterangan, $match)) {
                return $match[1].' - menyelesaikan tindak lanjut';
            }
            return $entitas !== 'Surat'
                ? $entitas.' - menyelesaikan tindak lanjut'
                : 'Surat selesai ditindaklanjuti';
        }

        if ($this->status === \App\Models\Surat::DIBACA) {
            if (preg_match('/^(.+?)\\s*-\\s*membaca disposisi/i', $keterangan, $match)) {
                return trim($match[1]).' - membaca disposisi';
            }
            return $entitas.' - membaca surat';
        }

        if ($this->status === \App\Models\Surat::DIDISPOSISI) {
            if (preg_match('/^(.+?)\\s*-\\s*disposisi(?:\\s*langsung)?\\s*ke\\s+(.+?)(?:\\.\\s*Instruksi|$)/i', $keterangan, $match)) {
                return trim($match[1]).' - disposisi ke '.trim($match[2]);
            }
            if (preg_match('/disposisi ke\\s+(.+?)(?:\\.\\s*Instruksi|$)/i', $keterangan, $match)) {
                return $entitas.' - disposisi ke '.trim($match[1]);
            }
            return $entitas.' - mendisposisi surat';
        }

        if ($this->status === \App\Models\Surat::PERLU_REVISI) {
            return $entitas.' - meminta revisi';
        }

        if ($this->status === \App\Models\Surat::DIVALIDASI) {
            return $entitas.' - memvalidasi surat';
        }

        if ($this->status === \App\Models\Surat::DIPROSES) {
            return $entitas.' - memproses surat';
        }

        if ($this->status === \App\Models\Surat::PENDING) {
            return $entitas.' - menunda penanganan';
        }

        if ($this->status === \App\Models\Surat::TERKIRIM) {
            if (preg_match('/^(.+?)\\s*-\\s*(mengirim|memperbarui|mengirim ulang)/i', $keterangan, $match)) {
                return trim($match[1]).' - mengirim surat';
            }
            return $entitas.' - mengirim surat';
        }

        return $entitas.' - mengarsipkan surat';
    }

    public function getEntitasPelacakanAttribute(): string
    {
        $pengguna = $this->pengguna;
        if (! $pengguna) {
            return 'Sistem';
        }

        $unit = $pengguna->unit;
        if ($unit?->identitas_disposisi) {
            $identitas = $unit->identitas_disposisi;
            if (! empty($identitas['singkatan'])) {
                return $identitas['singkatan'];
            }
        }

        if ($pengguna->isRektor()) {
            return 'Rektor';
        }
        if ($pengguna->isAdmin()) {
            return 'Admin';
        }
        if ($pengguna->isWakilRektor()) {
            return 'Wakil Rektor';
        }

        return $unit?->nama_unit
            ? \Illuminate\Support\Str::before($unit->nama_unit, ' - ')
            : 'Pengirim';
    }
}
