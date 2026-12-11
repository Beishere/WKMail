<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KategoriSumber;
use App\Models\Lampiran;
use App\Models\Surat;
use App\Services\DisposisiService;
use App\Services\PdfTextExtractionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Support\Carbon;

class RegistrasiSuratEksternalController extends Controller
{
    public function __construct(
        protected DisposisiService $service,
        protected PdfTextExtractionService $pdfTextExtraction,
    ) {
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->isAdmin(), 403);

        return view('surat.eksternal.create', [
            'kategori' => KategoriSumber::whereIn('kode_sumber', ['A', 'C'])->orderBy('kode_sumber')->get(),
            'surat' => new Surat(['tanggal_surat' => now(), 'sifat_surat' => 'Biasa']),
            'isEdit' => false,
        ]);
    }

    public function edit(Request $request, Surat $surat): View
    {
        abort_unless($request->user()->isAdmin(), 403);
        $this->pastikanSuratEksternalPerluRevisi($surat);

        return view('surat.eksternal.create', [
            'kategori' => KategoriSumber::whereIn('kode_sumber', ['A', 'C'])->orderBy('kode_sumber')->get(),
            'surat' => $surat->load('lampiran', 'lampiranDiganti'),
            'isEdit' => true,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'nomor_surat' => ['required', 'string', 'max:100'],
            'perihal' => ['required', 'string', 'max:255'],
            'tanggal_surat' => ['required', 'date'],
            'sifat_surat' => ['required', Rule::in(['Biasa', 'Urgent'])],
            'kode_sumber' => ['required', Rule::in(['A', 'C']), Rule::exists('kategori_sumber', 'kode_sumber')],
            'nama_pengirim_eksternal' => ['required', 'string', 'max:150'],
            'instansi_pengirim_eksternal' => ['required', 'string', 'max:150'],
            'isi_surat' => ['nullable', 'string'],
            'lampiran' => ['required', 'array', 'min:1', 'max:5'],
            'lampiran.*' => ['file', 'max:10240', 'mimes:pdf'],
        ]);
        $this->pastikanNomorSuratTersedia($data['nomor_surat'], $data['tanggal_surat']);

        $files = $request->file('lampiran', []);
        $data['isi_surat_eksternal'] = $this->pdfTextExtraction->extractFiles($files);

        $surat = $this->service->registrasiSuratEksternal(
            $request->user(),
            $data,
            $files
        );

        return redirect()->route('surat.show', $surat)
            ->with('success', "Surat eksternal {$surat->nomor_surat} berhasil dicatat dan masuk antrean verifikasi.");
    }

    public function update(Request $request, Surat $surat): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $this->pastikanSuratEksternalPerluRevisi($surat);

        $adaPdfAktif = $surat->lampiran()->exists();
        $data = $request->validate([
            'nomor_surat' => [
                'required',
                'string',
                'max:100',
            ],
            'perihal' => ['required', 'string', 'max:255'],
            'tanggal_surat' => ['required', 'date'],
            'sifat_surat' => ['required', Rule::in(['Biasa', 'Urgent'])],
            'kode_sumber' => ['required', Rule::in(['A', 'C']), Rule::exists('kategori_sumber', 'kode_sumber')],
            'nama_pengirim_eksternal' => ['required', 'string', 'max:150'],
            'instansi_pengirim_eksternal' => ['required', 'string', 'max:150'],
            'isi_surat' => ['nullable', 'string'],
            'lampiran' => $adaPdfAktif ? ['nullable', 'array', 'max:5'] : ['required', 'array', 'min:1', 'max:5'],
            'lampiran.*' => ['file', 'max:10240', 'mimes:pdf'],
        ]);
        $this->pastikanNomorSuratTersedia($data['nomor_surat'], $data['tanggal_surat'], $surat);

        $files = $request->file('lampiran', []);
        $data['isi_surat_eksternal'] = $files
            ? $this->pdfTextExtraction->extractFiles($files)
            : ($surat->isi_surat_eksternal ?: $this->pdfTextExtraction->extractStoredFiles($this->pdfSources($surat)));

        $this->service->perbaruiSuratEksternal($surat, $request->user(), $data, $files);

        return redirect()->route('surat.show', $surat)
            ->with('success', "Surat eksternal {$surat->nomor_surat} diperbaiki dan dikirim ulang ke antrean verifikasi.");
    }

    private function pastikanSuratEksternalPerluRevisi(Surat $surat): void
    {
        abort_unless(
            $surat->nama_pengirim_eksternal && $surat->status_terkini === Surat::PERLU_REVISI,
            422,
            'Hanya surat eksternal berstatus Perlu Revisi yang dapat diperbaiki.'
        );
    }

    private function pastikanNomorSuratTersedia(string $nomor, string $tanggal, ?Surat $suratDikecualikan = null): void
    {
        $query = Surat::where('nomor_surat', $nomor)
            ->where('tahun_nomor_surat', Carbon::parse($tanggal)->year);
        if ($suratDikecualikan) {
            $query->where('id_surat', '!=', $suratDikecualikan->id_surat);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages([
                'nomor_surat' => 'Nomor surat tersebut sudah digunakan pada tahun yang sama.',
            ]);
        }
    }

    /**
     * @return array<array{path: string, name: string}>
     */
    private function pdfSources(Surat $surat): array
    {
        return $surat->lampiran()->get()->map(function (Lampiran $lampiran): array {
            if (strtolower(pathinfo($lampiran->nama_file, PATHINFO_EXTENSION)) !== 'pdf') {
                throw ValidationException::withMessages([
                    'lampiran' => "Lampiran {$lampiran->nama_file} bukan PDF dan tidak dapat diekstrak.",
                ]);
            }

            return [
                'path' => Storage::disk('local')->path($lampiran->path_file),
                'name' => $lampiran->nama_file,
            ];
        })->all();
    }
}
