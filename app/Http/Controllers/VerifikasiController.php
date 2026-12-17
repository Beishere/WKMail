<?php

namespace App\Http\Controllers;

use App\Models\Surat;
use App\Services\DisposisiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin Surat Rektorat — validasi kelengkapan dan klasifikasi surat sebelum diteruskan ke Rektor.
 */
class VerifikasiController extends Controller
{
    public function __construct(protected DisposisiService $service)
    {
    }

    public function index(Request $request): View
    {
        $tab = $request->get('tab', 'antrian');
        $sort = in_array($request->query('sort'), ['terbaru', 'terlama'], true)
            ? $request->query('sort')
            : 'terbaru';
        $arahTanggal = $sort === 'terlama' ? 'ASC' : 'DESC';

        $surat = Surat::with('pengirim.unit', 'lampiran')
            ->when($tab === 'antrian', fn ($q) => $q->where('status_terkini', Surat::TERKIRIM))
            ->when($tab === 'revisi', fn ($q) => $q->where('status_terkini', Surat::PERLU_REVISI))
            ->when($tab === 'tervalidasi', fn ($q) => $q->whereNotIn('status_terkini', [
                Surat::TERKIRIM, Surat::PERLU_REVISI,
            ]))
            ->cari($request->q)
            ->orderByRaw("COALESCE(tanggal_diterima, created_at) {$arahTanggal}")
            ->orderByRaw("CASE WHEN sifat_surat = 'Urgent' THEN 0 ELSE 1 END")
            ->orderByDesc('id_surat')
            ->paginate(10)->withQueryString();

        $jumlah = [
            'antrian' => Surat::where('status_terkini', Surat::TERKIRIM)->count(),
            'revisi' => Surat::where('status_terkini', Surat::PERLU_REVISI)->count(),
        ];

        return view('verifikasi.index', compact('surat', 'tab', 'jumlah', 'sort'));
    }

    public function validasi(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($surat->status_terkini === Surat::TERKIRIM, 422, 'Surat ini tidak dalam antrian validasi.');

        $kodeSumberDiizinkan = $surat->nama_pengirim_eksternal ? ['A', 'C'] : ['A', 'B', 'C'];
        $data = $request->validate([
            'nomor_surat' => $surat->nomor_surat
                ? ['nullable', 'string', 'max:100']
                : ['required', 'string', 'max:100'],
            'kode_sumber' => ['required', Rule::in($kodeSumberDiizinkan), 'exists:kategori_sumber,kode_sumber'],
            'kode_bidang' => ['required', 'exists:kode_bidang,kode_bidang'],
            'sifat_surat' => ['sometimes', 'required', Rule::in(['Biasa', 'Urgent'])],
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ]);
        if (! $surat->nomor_surat && Surat::where('nomor_surat', $data['nomor_surat'])
            ->where('tahun_nomor_surat', $surat->tanggal_surat?->year)
            ->exists()) {
            throw ValidationException::withMessages([
                'nomor_surat' => 'Nomor surat tersebut sudah digunakan pada tahun yang sama.',
            ]);
        }

        $this->service->validasi($surat, $request->user(), $data);

        return redirect()->route('verifikasi.index')
            ->with('success', "Surat {$surat->nomor_surat} divalidasi. Nomor agenda {$surat->nomor_agenda} diterbitkan dan surat diteruskan ke Rektor.");
    }

    public function tolak(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($surat->status_terkini === Surat::TERKIRIM, 422, 'Surat ini tidak dalam antrian validasi.');

        $data = $request->validate([
            'catatan_revisi' => ['required', 'string', 'max:1000'],
        ]);

        $this->service->tolak($surat, $request->user(), $data['catatan_revisi']);

        return redirect()->route('verifikasi.index')
            ->with(
                'success',
                $surat->nama_pengirim_eksternal
                    ? "Surat eksternal {$surat->nomor_surat} dikembalikan ke Admin Rektorat untuk perbaikan."
                    : "Surat {$surat->nomor_surat} dikembalikan ke pengirim untuk revisi."
            );
    }
}
