<?php

namespace App\Http\Controllers;

use App\Models\Disposisi;
use App\Models\KategoriSumber;
use App\Models\KodeBidang;
use App\Models\Lampiran;
use App\Models\Notifikasi;
use App\Models\Pengguna;
use App\Models\Surat;
use App\Models\TemplateSurat;
use App\Models\Unit;
use App\Services\DisposisiService;
use App\Services\NomorSuratService;
use App\Services\PdfTextExtractionService;
use App\Services\WordSuratService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class SuratController extends Controller
{
    public const LAMPIRAN_RULES = ['file', 'max:10240', 'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,jpg,jpeg,png,zip'];

    public function __construct(
        protected DisposisiService $service,
        protected NomorSuratService $nomorSuratService,
        protected PdfTextExtractionService $pdfTextExtraction,
        protected WordSuratService $wordService,
    ) {}

    /** Daftar surat sesuai hak akses (arsip / surat saya). */
    public function index(Request $request): View
    {
        $user = $request->user();
        $sort = in_array($request->query('sort'), ['nomor', 'tanggal', 'perihal', 'pengirim', 'kode', 'status'], true)
            ? $request->query('sort')
            : null;
        $direction = in_array($request->query('direction'), ['asc', 'desc'], true)
            ? $request->query('direction')
            : 'asc';

        $query = Surat::query()->visibleTo($user)
            ->with('pengirim.unit', 'bidang')
            ->withCount(['riwayat as jumlah_permintaan_revisi' => fn ($query) => $query->where('status', Surat::PERLU_REVISI)])
            ->cari($request->q)
            ->when($request->status, fn ($q, $v) => $q->where('status_terkini', $v))
            ->when($request->sifat, fn ($q, $v) => $q->where('sifat_surat', $v))
            ->when($request->kode_sumber, fn ($q, $v) => $q->where('kode_sumber', $v))
            ->when($request->kode_bidang, fn ($q, $v) => $q->where('kode_bidang', $v))
            ->when($request->dari, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->sampai, fn ($q, $v) => $q->whereDate('created_at', '<=', $v));

        if ($sort !== null) {
            switch ($sort) {
                case 'nomor':
                    $query->orderByRaw("CASE WHEN surat.nomor_surat IS NULL OR surat.nomor_surat = '' THEN 1 ELSE 0 END")
                        ->orderBy('surat.nomor_surat', $direction);
                    break;
                case 'tanggal':
                    $query->orderByRaw('CASE WHEN surat.tanggal_surat IS NULL THEN 1 ELSE 0 END')
                        ->orderBy('surat.tanggal_surat', $direction);
                    break;
                case 'perihal':
                    $query->orderBy('surat.perihal', $direction);
                    break;
                case 'pengirim':
                    $query->orderByRaw(
                        "COALESCE((SELECT nama FROM pengguna WHERE pengguna.id_pengguna = surat.id_pengirim), surat.nama_pengirim_eksternal, '') {$direction}"
                    );
                    break;
                case 'kode':
                    $query->orderBy('surat.kode_sumber', $direction)
                        ->orderBy('surat.kode_bidang', $direction);
                    break;
                case 'status':
                    $query->orderBy('surat.status_terkini', $direction);
                    break;
            }
            $query->orderBy('surat.id_surat', $direction);
        } elseif ($user->isPengirim()) {
            $query->orderByRaw("CASE WHEN sifat_surat = 'Urgent' THEN 0 ELSE 1 END")
                ->orderByRaw('COALESCE(tanggal_diterima, created_at) DESC')
                ->orderByDesc('id_surat');
        } else {
            $query->latest();
        }

        $surat = $query->paginate(7)->withQueryString();

        return view('surat.index', [
            'surat' => $surat,
            'kategori' => KategoriSumber::orderBy('kode_sumber')->get(),
            'bidang' => KodeBidang::orderBy('kode_bidang')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Hanya pengirim internal yang dapat mengajukan surat.');

        return view('surat.link-form', array_merge([
            'surat' => new Surat(['tanggal_surat' => now(), 'sifat_surat' => 'Biasa']),
        ], $this->dataFormNomor($request->user())));
    }

    public function createEditor(Request $request): View
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Hanya pengirim internal yang dapat mengajukan surat.');

        return view('surat.form', array_merge([
            'surat' => new Surat(['tanggal_surat' => now(), 'sifat_surat' => 'Biasa']),
            'templates' => TemplateSurat::orderBy('nama_template')->get(),
        ], $this->dataFormNomor($request->user())));
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Hanya pengirim internal yang dapat mengajukan surat.');

        $data = $request->validate([
            'kode_pengirim_surat' => ['required', Rule::in(array_keys($this->nomorSuratService->pilihanKodePengirim($request->user())))],
            'kode_bidang' => ['required', 'exists:kode_bidang,kode_bidang'],
            'perihal' => ['required', 'string', 'max:255'],
            'tanggal_surat' => ['required', 'date'],
            'jalur_disposisi' => ['sometimes', Rule::in(['rektorat', 'langsung'])],
            'unit_tujuan' => ['exclude_unless:jalur_disposisi,langsung', 'required', 'integer', Rule::exists('unit', 'id_unit')->whereIn('jenis_unit', ['unit_teknis', 'wakil_rektor'])],
            'instruksi' => ['exclude_unless:jalur_disposisi,langsung', 'required', 'string', 'max:2000'],
            'tautan_dokumen' => [
                'required', 'url:https', 'max:2048',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));
                    if (! in_array($host, ['drive.google.com', 'docs.google.com'], true)) {
                        $fail('Tautan harus berasal dari Google Drive atau Google Docs.');
                    }
                },
            ],
        ]);
        $surat = $this->service->kirimSurat($request->user(), $data);

        $pesan = ($data['jalur_disposisi'] ?? 'rektorat') === 'langsung'
            ? 'Pengajuan surat berhasil dikirim langsung ke unit tujuan.'
            : 'Pengajuan surat berhasil dikirim dan menunggu validasi Admin Rektorat.';

        return redirect()->route('surat.show', $surat)
            ->with('success', $pesan);
    }

    public function storeEditor(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Hanya pengirim internal yang dapat mengajukan surat.');

        $data = $request->validate([
            'id_template' => ['nullable', 'exists:template_surat,id_template'],
            'kode_pengirim_surat' => ['required', Rule::in(array_keys($this->nomorSuratService->pilihanKodePengirim($request->user())))],
            'kode_bidang' => ['required', 'exists:kode_bidang,kode_bidang'],
            'perihal' => ['required', 'string', 'max:255'],
            'isi_surat' => ['nullable', 'string'],
            'tanggal_surat' => ['required', 'date'],
            'file_word_edit' => ['nullable', 'file', 'max:10240', 'mimes:docx'],
            'lampiran' => ['nullable', 'array', 'max:5'],
            'lampiran.*' => self::LAMPIRAN_RULES,
        ]);
        $files = $request->file('lampiran', []);
        if ($request->hasFile('file_word_edit')) {
            $wordFile = $request->file('file_word_edit');
            try {
                $extracted = $this->wordService->extractFromDocx($wordFile);
                if (! empty($extracted['isi_surat'])) {
                    $data['isi_surat'] = $extracted['isi_surat'];
                }
                if (! empty($extracted['perihal']) && empty($data['perihal'])) {
                    $data['perihal'] = $extracted['perihal'];
                }
            } catch (Throwable) {
                // Abaikan jika gagal ekstraksi, berkas tetap disimpan sebagai lampiran
            }
            array_unshift($files, $wordFile);
        }

        $surat = $this->service->kirimSurat($request->user(), $data, $files);

        return redirect()->route('surat.show', $surat)
            ->with('success', 'Surat berhasil dikirim dan menunggu verifikasi Admin Rektorat.');
    }

    public function show(Request $request, Surat $surat): View
    {
        $user = $request->user();
        abort_unless($surat->isVisibleTo($user), 403, 'Anda tidak memiliki akses ke surat ini.');

        // Efek samping "membuka surat"
        if ($user->isRektor()) {
            $this->service->tandaiDibaca($surat, $user);
        }
        $disposisiSaya = collect();
        if ($user->isWakilRektor() || $user->isUnitTeknis()) {
            $disposisiSaya = $surat->disposisi()->untuk($user)->with('pemberi', 'unitTujuan', 'turunan.unitTujuan', 'bukti')->get();
            $disposisiSaya->each(fn (Disposisi $d) => $this->service->bacaDisposisi($d->setRelation('surat', $surat), $user));
            $disposisiSaya = $disposisiSaya->map->fresh(['pemberi', 'unitTujuan', 'turunan.unitTujuan', 'bukti']);
        }
        $disposisiUntukAdmin = collect();
        if ($user->isAdmin()) {
            $disposisiUntukAdmin = $surat->disposisi()
                ->whereNull('id_induk_disposisi')
                ->whereNotIn('status', [Surat::SELESAI, Surat::DIDISPOSISI])
                ->whereHas('unitTujuan', fn ($query) => $query->where('jenis_unit', 'wakil_rektor'))
                ->with('pemberi', 'unitTujuan')
                ->get();
        }
        Notifikasi::where('id_pengguna', $user->id_pengguna)->where('id_surat', $surat->id_surat)
            ->update(['sudah_dibaca' => true]);

        $surat->refresh()->load([
            'pengirim.unit', 'kategoriSumber', 'bidang', 'template', 'lampiran', 'lampiranDiganti', 'bukti.disposisi.unitTujuan',
            'riwayat.pengguna.role', 'riwayat.pengguna.unit',
        ]);

        $pohonDisposisi = $surat->disposisi()
            ->whereNull('id_induk_disposisi')
            ->with('pemberi', 'penerima', 'unitTujuan', 'bukti', 'turunan.pemberi', 'turunan.unitTujuan', 'turunan.bukti')
            ->orderBy('tanggal_disposisi')->get();

        $unitWr = Unit::where('jenis_unit', 'wakil_rektor')->orderBy('nama_unit')->get();
        $isiSuratCetak = $this->wordService->splitSignatureBlock(
            $this->wordService->bodyWithoutMetadata((string) $surat->isi_surat)
        );

        return view('surat.show', [
            'surat' => $surat,
            'isiCetak' => $isiSuratCetak['body'],
            'penutupCetak' => [
                'closing' => $isiSuratCetak['closing'],
                'signer' => $isiSuratCetak['signer'],
            ],
            'pohonDisposisi' => $pohonDisposisi,
            'disposisiSaya' => $disposisiSaya,
            'disposisiUntukAdmin' => $disposisiUntukAdmin,
            'kategori' => KategoriSumber::orderBy('kode_sumber')->get(),
            'bidang' => KodeBidang::with('unitWr')->orderBy('kode_bidang')->get(),
            'unitWr' => $unitWr,
            'unitTeknis' => Unit::where('jenis_unit', 'unit_teknis')->orderBy('nama_unit')->get(),
        ]);
    }

    public function edit(Request $request, Surat $surat): View
    {
        $this->pastikanBisaRevisi($request, $surat);

        if ($surat->tautan_dokumen) {
            return view('surat.link-form', array_merge(
                ['surat' => $surat],
                $this->dataFormNomor($request->user(), $surat)
            ));
        }

        return view('surat.form', [
            'surat' => $surat->load('lampiran'),
            'templates' => TemplateSurat::orderBy('nama_template')->get(),
        ] + $this->dataFormNomor($request->user(), $surat));
    }

    public function update(Request $request, Surat $surat): RedirectResponse
    {
        $this->pastikanBisaRevisi($request, $surat);

        if ($surat->tautan_dokumen) {
            $data = $request->validate([
                'kode_pengirim_surat' => ['required', Rule::in(array_keys($this->nomorSuratService->pilihanKodePengirim($request->user())))],
                'kode_bidang' => ['required', 'exists:kode_bidang,kode_bidang'],
                'perihal' => ['required', 'string', 'max:255'],
                'tanggal_surat' => ['required', 'date'],
                'jalur_disposisi' => ['sometimes', Rule::in(['rektorat', 'langsung'])],
                'unit_tujuan' => ['exclude_unless:jalur_disposisi,langsung', 'required', 'integer', Rule::exists('unit', 'id_unit')->whereIn('jenis_unit', ['unit_teknis', 'wakil_rektor'])],
                'instruksi' => ['exclude_unless:jalur_disposisi,langsung', 'required', 'string', 'max:2000'],
                'tautan_dokumen' => [
                    'required', 'url:https', 'max:2048',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        $host = strtolower((string) parse_url((string) $value, PHP_URL_HOST));
                        if (! in_array($host, ['drive.google.com', 'docs.google.com'], true)) {
                            $fail('Tautan harus berasal dari Google Drive atau Google Docs.');
                        }
                    },
                ],
            ]);
            $sedangDirevisi = $surat->status_terkini === Surat::PERLU_REVISI;
            $this->service->kirimUlang($surat, $request->user(), $data);

            return redirect()->route('surat.show', $surat)
                ->with('success', $sedangDirevisi
                    ? 'Revisi pengajuan dan tautan Drive berhasil dikirim ulang.'
                    : 'Perubahan pengajuan surat dan tautan Drive berhasil disimpan.');
        }

        $data = $request->validate([
            'kode_pengirim_surat' => ['required', Rule::in(array_keys($this->nomorSuratService->pilihanKodePengirim($request->user())))],
            'kode_bidang' => ['required', 'exists:kode_bidang,kode_bidang'],
            'perihal' => ['required', 'string', 'max:255'],
            'isi_surat' => ['nullable', 'string'],
            'tanggal_surat' => ['required', 'date'],
            'file_word_edit' => ['nullable', 'file', 'max:10240', 'mimes:docx'],
            'lampiran' => ['nullable', 'array', 'max:5'],
            'lampiran.*' => self::LAMPIRAN_RULES,
        ]);

        $files = $request->file('lampiran', []);
        if ($request->hasFile('file_word_edit')) {
            $wordFile = $request->file('file_word_edit');
            try {
                $extracted = $this->wordService->extractFromDocx($wordFile);
                if (! empty($extracted['isi_surat'])) {
                    $data['isi_surat'] = $extracted['isi_surat'];
                }
                if (! empty($extracted['perihal']) && empty($data['perihal'])) {
                    $data['perihal'] = $extracted['perihal'];
                }
            } catch (Throwable) {
                // Abaikan jika gagal ekstraksi, berkas tetap disimpan sebagai lampiran
            }
            array_unshift($files, $wordFile);
        }

        $sedangDirevisi = $surat->status_terkini === Surat::PERLU_REVISI;
        $this->service->kirimUlang($surat, $request->user(), $data, $files);

        return redirect()->route('surat.show', $surat)
            ->with('success', $sedangDirevisi
                ? 'Revisi surat berhasil dikirim ulang ke Rektorat.'
                : 'Perubahan pengajuan surat berhasil disimpan.');
    }

    public function destroy(Request $request, Surat $surat): RedirectResponse
    {
        $this->service->hapusPengajuan($surat, $request->user());

        return redirect()->route('surat.index')
            ->with('success', 'Pengajuan dan seluruh riwayat WKMail terkait berhasil dihapus. Dokumen di Google Drive tidak ikut dihapus.');
    }

    /** @return array<string, mixed> */
    private function dataFormNomor(Pengguna $pengguna, ?Surat $surat = null): array
    {
        $kodePengirim = $this->nomorSuratService->pilihanKodePengirim($pengguna);
        abort_if($kodePengirim === [], 403, 'Unit akun ini belum memiliki kode pengirim surat.');

        return [
            'kodePengirimOptions' => $kodePengirim,
            'kodePengirimDefault' => $this->nomorSuratService->kodePengirimDefault($pengguna),
            'nomorBerikutnya' => $this->nomorSuratService->nomorBerikutnya(array_keys($kodePengirim)),
            'komponenNomorSaatIni' => $this->nomorSuratService->komponen($surat?->nomor_surat),
            'bulanNomor' => [
                1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI',
                7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
            ][(int) now()->format('n')],
            'tahunNomor' => (int) now()->format('Y'),
            'kodeBidangPilihan' => KodeBidang::orderBy('kode_bidang')->get(),
            'unitLangsungPilihan' => Unit::whereIn('jenis_unit', ['unit_teknis', 'wakil_rektor'])
                ->orderBy('nama_unit')
                ->get(),
        ];
    }

    public function hapusLampiran(Request $request, Lampiran $lampiran): RedirectResponse
    {
        $this->pastikanBisaRevisi($request, $lampiran->surat);
        abort_unless($lampiran->jenis === 'lampiran', 403);

        Storage::disk('local')->delete($lampiran->path_file);
        $lampiran->delete();

        return back()->with('success', 'Lampiran dihapus.');
    }

    public function unduh(Request $request, Lampiran $lampiran): StreamedResponse
    {
        abort_unless($lampiran->surat->isVisibleTo($request->user()), 403);
        abort_unless(Storage::disk('local')->exists($lampiran->path_file), 404, 'Berkas tidak ditemukan.');

        return Storage::disk('local')->download($lampiran->path_file, $lampiran->nama_file);
    }

    public function tandaTangan(Request $request, Surat $surat): StreamedResponse
    {
        abort_unless($surat->isVisibleTo($request->user()), 403, 'Anda tidak memiliki akses ke surat ini.');
        abort_unless($surat->path_tanda_tangan && Storage::disk('local')->exists($surat->path_tanda_tangan), 404);

        return Storage::disk('local')->response($surat->path_tanda_tangan, headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Pengisian perihal & isi surat otomatis dari template. */
    public function renderTemplate(Request $request, TemplateSurat $template): JsonResponse
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Fitur template surat hanya tersedia bagi pengirim internal.');

        $user = $request->user()->load('unit');

        return response()->json([
            'perihal' => $template->perihal_default,
            'isi' => $template->render($user),
            'kop_url' => $template->path_kop ? route('template.kop', $template) : null,
            'file_template_url' => $template->path_file_template ? route('template.unduh', $template) : null,
            'nama_file_template' => $template->nama_file_template,
        ]);
    }

    public function kop(TemplateSurat $template)
    {
        if ($template->path_kop && str_starts_with($template->path_kop, 'public/')) {
            $full = public_path(substr($template->path_kop, 7));
            abort_unless(is_file($full), 404);

            return response()->file($full);
        }

        abort_unless($template->path_kop && Storage::disk('local')->exists($template->path_kop), 404);

        return Storage::disk('local')->response($template->path_kop);
    }

    public function unduhTemplate(TemplateSurat $template)
    {
        if ($template->path_file_template && str_starts_with($template->path_file_template, 'public/')) {
            $full = public_path(substr($template->path_file_template, 7));
            abort_unless(is_file($full), 404);

            return response()->download($full, $template->nama_file_template ?? 'Kop-Surat-UKWK.docx');
        }

        abort_unless($template->path_file_template && Storage::disk('local')->exists($template->path_file_template), 404);

        return Storage::disk('local')->download($template->path_file_template, $template->nama_file_template ?? 'template-surat.docx');
    }

    /**
     * Unduh surat dalam format Microsoft Word (.docx) siap-edit dengan Kop Surat UKWK.
     */
    public function unduhWord(Request $request, Surat $surat): BinaryFileResponse
    {
        abort_unless($surat->isVisibleTo($request->user()), 403, 'Anda tidak memiliki akses ke surat ini.');

        if ($surat->nama_pengirim_eksternal && ! trim((string) $surat->isi_surat_eksternal)) {
            $lampiran = $surat->lampiran()->get();
            if ($lampiran->isEmpty()) {
                throw ValidationException::withMessages([
                    'lampiran' => 'Surat eksternal ini belum memiliki PDF asli untuk diekstrak.',
                ]);
            }

            $sources = $lampiran->map(function (Lampiran $file): array {
                if (strtolower(pathinfo($file->nama_file, PATHINFO_EXTENSION)) !== 'pdf') {
                    throw ValidationException::withMessages([
                        'lampiran' => "Lampiran {$file->nama_file} bukan PDF dan tidak dapat diekstrak.",
                    ]);
                }

                return [
                    'path' => Storage::disk('local')->path($file->path_file),
                    'name' => $file->nama_file,
                ];
            })->all();

            $surat->update([
                'isi_surat_eksternal' => $this->pdfTextExtraction->extractStoredFiles($sources),
            ]);
        }

        $tempPath = $this->wordService->generateFromSurat($surat);
        $safeNomor = Str::slug($surat->nomor_surat ?: 'surat-'.$surat->id_surat, '-');
        $fileName = 'Surat-UKWK-'.strtoupper($safeNomor).'.docx';

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Unduh draf surat yang sedang dibuat/diedit di formulir sebagai berkas Microsoft Word (.docx).
     */
    public function unduhDraftWord(Request $request): BinaryFileResponse
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Fitur draf surat hanya tersedia bagi pengirim internal.');

        $data = $request->validate([
            'nomor_surat' => ['nullable', 'string', 'max:100'],
            'tanggal_surat' => ['nullable', 'string', 'max:50'],
            'perihal' => ['nullable', 'string', 'max:255'],
            'isi_surat' => ['nullable', 'string'],
        ]);

        $data['signature_path'] = $request->user()->path_tanda_tangan
            ? Storage::disk('local')->path($request->user()->path_tanda_tangan)
            : null;
        $tempPath = $this->wordService->generateDocx($data);
        $safePerihal = Str::slug($data['perihal'] ?? 'draf-surat', '-') ?: 'draf-surat';
        $fileName = 'Draf-Surat-UKWK-'.Str::limit($safePerihal, 40, '').'.docx';

        return response()->download($tempPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }

    /**
     * Ekstrak teks & atribut dari berkas Microsoft Word (.docx) hasil edit pengguna.
     */
    public function importWord(Request $request): JsonResponse
    {
        abort_unless($request->user()->isPengirimInternal(), 403, 'Impor surat hanya tersedia bagi pengirim internal.');

        $request->validate([
            'file_word' => ['required', 'file', 'max:10240', 'mimes:docx'],
        ]);

        $file = $request->file('file_word');
        try {
            $extracted = $this->wordService->extractFromDocx($file);

            return response()->json([
                'ok' => true,
                'nama_file' => $file->getClientOriginalName(),
                'nomor_surat' => $extracted['nomor_surat'],
                'sifat_surat' => $extracted['sifat_surat'],
                'perihal' => $extracted['perihal'],
                'isi_surat' => $extracted['isi_surat'],
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    protected function pastikanBisaRevisi(Request $request, Surat $surat): void
    {
        $user = $request->user();
        abort_unless(
            $user->isPengirimInternal()
                && $surat->id_pengirim === $user->id_pengguna
                && in_array($surat->status_terkini, [Surat::TERKIRIM, Surat::PERLU_REVISI], true),
            403,
            'Surat hanya dapat diedit oleh pengirimnya sebelum divalidasi Admin Rektorat.'
        );
    }
}
