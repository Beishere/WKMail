@php
    /** @var \App\Models\Pengguna $user */
    $user = auth()->user();
    $defaultSumber = old('kode_sumber', $surat->kode_sumber ?? $surat->pengirim?->unit?->kode_sumber_default ?? 'B');
    $milikPengirim = $user->isPengirimInternal()
        && $surat->id_pengirim === $user->id_pengguna
        && in_array($surat->status_terkini, [\App\Models\Surat::TERKIRIM, \App\Models\Surat::PERLU_REVISI], true);
    $bisaEdit = $milikPengirim;
    $bisaHapus = $milikPengirim
        && $surat->status_terkini === \App\Models\Surat::TERKIRIM
        && ! $surat->riwayat->contains('status', \App\Models\Surat::PERLU_REVISI);
@endphp

@extends('layouts.app', [
    'title' => 'Detail & Disposisi Surat',
    'subtitle' => ($surat->nomor_surat ?: 'Nomor surat belum dicatat') . ' — ' . $surat->perihal,
])

@section('content')
    <div class="mb-2.5">
        <x-progress-tracker :surat="$surat" />
    </div>

    <!-- Banner Catatan Revisi (jika status Perlu Revisi) -->
    @if($surat->status_terkini === \App\Models\Surat::PERLU_REVISI)
        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs text-rose-900">
            <div>
                <span class="font-bold">
                    {{ $surat->nama_pengirim_eksternal ? 'Surat Eksternal Perlu Perbaikan Admin:' : 'Surat Dikembalikan untuk Revisi:' }}
                </span> {{ $surat->catatan_admin }}
            </div>
            @if($user->isPengirimInternal() && $user->id_pengguna === $surat->id_pengirim)
                <a href="{{ route('surat.edit', $surat) }}" class="btn-danger btn-sm">Revisi & Kirim Ulang</a>
            @elseif($user->isAdmin() && $surat->nama_pengirim_eksternal)
                <a href="{{ route('surat.eksternal.edit', $surat) }}" class="btn-danger btn-sm">Perbaiki & Kirim Ulang</a>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3.5 xl:grid-cols-12">
        <!-- Left 7 cols: Informasi Surat, Isi, Lampiran, Pohon Disposisi (Tabbed) -->
        <div class="xl:col-span-7" x-data="{ tabLeft: 'isi' }">
            <div class="card">
                <div class="card-header flex-col items-stretch">
                    <div class="w-full min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-mono text-xs text-slate-500">{{ $surat->nomor_surat ?: 'Nomor surat belum dicatat' }}</span>
                            @if($surat->nomor_agenda)
                                <span class="font-mono text-xs font-semibold text-brand-700">Agenda {{ $surat->nomor_agenda }}/{{ $surat->tahun_agenda }}</span>
                            @endif
                            <x-status-badge :status="$surat->status_terkini" />
                        </div>
                        <h2 class="mt-0.5 text-sm sm:text-base font-bold text-slate-900 leading-snug break-words">{{ $surat->perihal }}</h2>
                    </div>
                    <div class="no-print flex w-full flex-wrap items-center gap-1.5">
                        <div class="flex rounded-lg bg-slate-100 p-0.5 text-xs font-semibold mr-1">
                            <button type="button" @click="tabLeft = 'isi'"
                                    :class="tabLeft === 'isi' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'"
                                    class="rounded-md px-2.5 py-1">Isi & Lampiran</button>
                            <button type="button" @click="tabLeft = 'disposisi'"
                                    :class="tabLeft === 'disposisi' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-500'"
                                    class="rounded-md px-2.5 py-1">Rantai Disposisi ({{ $pohonDisposisi->count() }})</button>
                        </div>
                        @if($bisaEdit && $surat->status_terkini === \App\Models\Surat::TERKIRIM)
                            <a href="{{ route('surat.edit', $surat) }}" class="btn-secondary btn-sm">Edit Pengajuan</a>
                        @endif
                        @if($bisaHapus)
                            <form method="POST" action="{{ route('surat.destroy', $surat) }}"
                                  onsubmit="return confirm('Hapus permanen pengajuan awal ini beserta riwayat dan notifikasi WKMail? Dokumen di Google Drive tidak akan dihapus.')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-danger btn-sm">Hapus Pengajuan</button>
                            </form>
                        @endif
                        @if($surat->tautan_dokumen)
                            <a href="{{ $surat->tautan_dokumen }}" target="_blank" rel="noopener noreferrer"
                               class="btn-primary btn-sm">Buka surat di Drive untuk dicetak ↗</a>
                        @else
                            <a href="{{ route('surat.word', $surat) }}" class="btn-secondary btn-sm text-brand-700 border-brand-200 bg-brand-50/50 hover:bg-brand-100/70" title="Unduh & edit surat ini di Microsoft Word (.docx) lengkap dengan Kop Surat UKWK">
                                ↓ Word (.docx)
                            </a>
                            <button type="button" onclick="window.print()" class="btn-secondary btn-sm">
                                Cetak
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Tab 1: Info, Isi & Lampiran -->
                <div x-show="tabLeft === 'isi'" class="card-body space-y-3">
                    <div class="rounded-lg border border-brand-100 bg-brand-50/40 px-3 py-2">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-brand-700">Ringkasan</p>
                        <p class="mt-0.5 text-xs text-slate-700">{{ $surat->ringkasan_otomatis }}</p>
                    </div>
                    @if($surat->url_pratinjau)
                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-2">
                                <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pratinjau Surat</h3>
                                <a href="{{ $surat->tautan_dokumen }}" target="_blank" rel="noopener noreferrer"
                                   class="text-xs font-semibold text-brand-700 hover:underline">Buka penuh ↗</a>
                            </div>
                            <iframe src="{{ $surat->url_pratinjau }}"
                                    title="Pratinjau surat Google Drive"
                                    class="h-[420px] w-full rounded-lg border border-slate-200 bg-slate-50"
                                    allow="autoplay"></iframe>
                        </div>
                    @endif
                    <dl class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 text-xs">
                        <div class="rounded-lg bg-slate-50 p-2.5">
                            <dt class="text-[11px] font-medium text-slate-400">Pengirim Surat</dt>
                            <dd class="mt-0.5 font-semibold text-slate-800 leading-snug break-words">{{ $surat->nama_pengirim_tampilan }}</dd>
                            <dd class="text-slate-500 leading-snug break-words">{{ $surat->unit_pengirim_tampilan ?? '-' }}</dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-2.5">
                            <dt class="text-[11px] font-medium text-slate-400">Tgl Surat / Validasi Rektorat</dt>
                            <dd class="mt-0.5 font-semibold text-slate-800">{{ $surat->tanggal_surat?->format('d/m/Y') }}</dd>
                            <dd class="text-slate-500 leading-snug">
                                Diterima: {{ $surat->tanggal_diterima ? $surat->tanggal_diterima->format('d/m/Y H:i') : 'Menunggu validasi' }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-2.5">
                            <dt class="text-[11px] font-medium text-slate-400">Nomor Agenda</dt>
                            <dd class="mt-0.5 font-mono font-semibold text-slate-800">
                                {{ $surat->nomor_agenda ? $surat->nomor_agenda.'/'.$surat->tahun_agenda : 'Belum diterbitkan' }}
                            </dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-2.5">
                            <dt class="text-[11px] font-medium text-slate-400">Klasifikasi Kode Sumber</dt>
                            <dd class="mt-0.5 font-semibold text-slate-800 leading-snug">
                                @if($surat->kode_sumber)
                                    Kode {{ $surat->kode_sumber }} — {{ $surat->kategoriSumber?->nama_kategori }}
                                @else
                                    <span class="text-slate-400">Belum diklasifikasi</span>
                                @endif
                            </dd>
                        </div>
                        <div class="rounded-lg bg-slate-50 p-2.5">
                            <dt class="text-[11px] font-medium text-slate-400">Klasifikasi Kode Bidang</dt>
                            <dd class="mt-0.5 font-semibold text-slate-800 leading-snug">
                                @if($surat->kode_bidang)
                                    Kode {{ $surat->kode_bidang }} — {{ $surat->bidang?->nama_bidang }}
                                @else
                                    <span class="text-slate-400">Belum diklasifikasi</span>
                                @endif
                            </dd>
                        </div>
                    </dl>

                    @if($surat->catatan_admin && $surat->status_terkini !== \App\Models\Surat::PERLU_REVISI)
                        <div class="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs text-amber-900">
                            <span class="font-bold">Catatan Admin Rektorat:</span> {{ $surat->catatan_admin }}
                        </div>
                    @endif

                    @if($surat->tautan_dokumen)
                        <div class="rounded-xl border border-brand-200 bg-brand-50/50 p-4">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-brand-800">Dokumen Surat di Google Drive</h3>
                            <p class="mt-1 text-xs leading-relaxed text-slate-600">
                                Surat asli dibuat di perangkat pengirim dan disimpan melalui tautan berikut. Buka dokumen dengan akun kampus yang berizin, lalu gunakan perintah Cetak di Drive. Login WKMail tidak mengatur izin Drive.
                            </p>
                            <a href="{{ $surat->tautan_dokumen }}" target="_blank" rel="noopener noreferrer"
                               class="btn-primary btn-sm mt-3 inline-flex">Buka Dokumen ↗</a>
                        </div>
                    @else
                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                {{ $surat->nama_pengirim_eksternal ? 'Pratinjau Isi Word' : 'Pratinjau Dokumen Surat' }}
                            </span>
                            <a href="{{ route('surat.word', $surat) }}" class="text-[11px] font-semibold text-brand-600 hover:underline">
                                ↓ Buka & Edit di Microsoft Word (.docx)
                            </a>
                        </div>
                        <div class="max-h-56 overflow-y-auto rounded-xl border border-slate-200 bg-white p-3.5 shadow-sm">
                            <div class="mb-2.5 border-b border-slate-300 pb-2 text-center">
                                <img src="{{ $surat->template?->path_kop ? route('template.kop', $surat->template) : asset('kop-ukwk.jpeg') }}"
                                     alt="Kop Surat UKWK" class="mx-auto max-h-20 w-full object-contain">
                            </div>
                            <div class="mb-3 font-serif text-xs leading-relaxed text-slate-800"
                                 style="display:grid;grid-template-columns:4.5rem minmax(0,1fr);column-gap:.5rem;row-gap:.125rem">
                                <span>Nomor</span>
                                <span style="min-width:0;overflow-wrap:anywhere">: {{ $surat->nomor_surat ?: 'Belum dicatat' }}</span>
                                <span>Tanggal</span>
                                <span>: {{ $surat->tanggal_surat?->translatedFormat('d F Y') ?? '-' }}</span>
                                <span>Perihal</span>
                                <span style="min-width:0;overflow-wrap:anywhere">: {{ $surat->perihal }}</span>
                            </div>
                            @if($surat->nama_pengirim_eksternal)
                                <div class="space-y-3 font-mono text-xs whitespace-pre-wrap leading-relaxed text-slate-800">
                                    <div>
                                        <p class="mb-1 font-sans font-bold text-slate-500">Ringkasan Admin</p>
                                        {{ $surat->isi_surat ?: 'Tidak ada ringkasan.' }}
                                    </div>
                                    <div class="border-t border-slate-200 pt-2">
                                        <p class="mb-1 font-sans font-bold text-slate-500">Isi Surat Asli (hasil ekstraksi PDF/OCR)</p>
                                        {{ $surat->isi_surat_eksternal ?: 'Teks PDF belum tersedia.' }}
                                    </div>
                                </div>
                            @else
                                <div class="font-serif text-xs leading-relaxed text-slate-800">
                                    <div class="whitespace-pre-wrap text-justify break-words">{{ $isiCetak ?: 'Tidak ada isi teks surat (lihat berkas lampiran).' }}</div>
                                    @if($penutupCetak['closing'] || $penutupCetak['signer'] || $surat->path_tanda_tangan)
                                        <div class="mt-4 ml-auto max-w-[16rem] whitespace-pre-line text-right">
                                            @foreach($penutupCetak['closing'] as $line)
                                                <p>{{ $line }}</p>
                                            @endforeach
                                            @if($surat->path_tanda_tangan)
                                                <img src="{{ route('surat.signature', $surat) }}" alt="Tanda tangan pengirim"
                                                     class="ml-auto my-1 block max-h-14 max-w-36 object-contain">
                                            @elseif($penutupCetak['signer'])
                                                <div class="h-8"></div>
                                            @endif
                                            @foreach($penutupCetak['signer'] as $line)
                                                <p>{{ $line }}</p>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Lampiran Pengirim & Bukti Penyelesaian -->
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <div>
                            <h3 class="mb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                {{ $surat->nama_pengirim_eksternal ? 'Surat Asli Eksternal (PDF)' : 'Lampiran Surat' }} ({{ $surat->lampiran->count() }})
                            </h3>
                            @if($surat->lampiran->isNotEmpty())
                                <div class="space-y-1">
                                    @foreach($surat->lampiran as $lamp)
                                        <a href="{{ route('lampiran.unduh', $lamp) }}"
                                           class="flex items-center justify-between rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs hover:border-brand-400 hover:bg-brand-50/40">
                                            <span class="font-semibold text-slate-700 truncate pr-2">{{ $lamp->nama_file }}</span>
                                            <span class="shrink-0 text-[11px] font-medium text-brand-600">{{ $lamp->ukuran_label }} ↓</span>
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-[11px] text-slate-400">Tidak ada berkas lampiran.</p>
                            @endif
                            @if($surat->lampiranDiganti->isNotEmpty())
                                <div class="mt-2 border-t border-slate-200 pt-2">
                                    <h4 class="mb-1 text-[10px] font-bold uppercase tracking-wider text-slate-400">Riwayat PDF yang Diganti</h4>
                                    <div class="space-y-1">
                                        @foreach($surat->lampiranDiganti as $file)
                                            <a href="{{ route('lampiran.unduh', $file) }}" class="block text-[11px] text-slate-500 hover:text-brand-600">
                                                {{ $file->nama_file }} <span class="text-slate-400">({{ $file->diganti_pada?->format('d/m/Y H:i') }})</span>
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div>
                            <h3 class="mb-1 text-[11px] font-bold uppercase tracking-wider text-emerald-700">Bukti Penyelesaian</h3>
                            @php
                                $buktiDisposisi = $surat->disposisi()->whereNotNull('tautan_bukti')->get();
                            @endphp
                            @if($buktiDisposisi->isNotEmpty())
                                <div class="space-y-1">
                                    @foreach($buktiDisposisi as $bkt)
                                        <a href="{{ $bkt->tautan_bukti }}" target="_blank" rel="noopener noreferrer"
                                           class="flex items-center justify-between rounded-lg border border-emerald-200 bg-emerald-50/60 px-2.5 py-1.5 text-xs hover:border-emerald-400">
                                            <span class="font-semibold text-emerald-900 truncate pr-2">{{ $bkt->unitTujuan?->nama_unit ?? 'Unit' }}</span>
                                            <span class="shrink-0 text-[11px] font-semibold text-emerald-700">Buka Drive ↗</span>
                                        </a>
                                    @endforeach
                                </div>
                            @else
                                <p class="text-[11px] text-slate-400">Belum ada bukti penyelesaian.</p>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- Tab 2: Pohon Alur Disposisi (Rektor -> Wakil Rektor -> Unit Teknis) -->
                <div x-show="tabLeft === 'disposisi'" x-cloak class="card-body max-h-96 overflow-y-auto space-y-3">
                    @forelse($pohonDisposisi as $disp)
                        <div class="rounded-xl border border-slate-200 p-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-brand-600">Disposisi Pimpinan</span>
                                    <p class="text-xs font-bold text-slate-900">
                                        {{ $disp->pemberi?->nama }} → {{ $disp->unitTujuan?->nama_unit }}
                                    </p>
                                </div>
                                <x-status-badge :status="$disp->status" />
                            </div>
                            <p class="mt-1.5 rounded-lg bg-slate-50 p-2 text-xs text-slate-700">
                                <span class="font-semibold">Instruksi:</span> {{ $disp->instruksi }}
                                @if($disp->catatan)
                                    <span class="text-slate-500"> ({{ $disp->catatan }})</span>
                                @endif
                            </p>
                            <div class="mt-1.5 flex flex-wrap gap-3 text-[11px] text-slate-400">
                                <span>Tanggal: {{ $disp->tanggal_disposisi?->format('d/m/Y H:i') }}</span>
                                @if($disp->batas_waktu)
                                    <span class="{{ $disp->terlambat ? 'font-bold text-rose-600' : '' }}">
                                        Batas Waktu: {{ $disp->batas_waktu->format('d/m/Y') }}
                                    </span>
                                @endif
                            </div>

                            <!-- Turunan ke Unit Teknis -->
                            @if($disp->turunan->isNotEmpty())
                                <div class="mt-2 space-y-1.5 border-l-2 border-brand-200 pl-3">
                                    @foreach($disp->turunan as $sub)
                                        <div class="rounded-lg bg-slate-50 p-2">
                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                <p class="text-xs font-bold text-slate-800">
                                                    ↳ Diteruskan ke {{ $sub->unitTujuan?->nama_unit }}
                                                </p>
                                                <x-status-badge :status="$sub->status" />
                                            </div>
                                            <p class="mt-0.5 text-xs text-slate-700">
                                                <span class="font-semibold">Instruksi {{ $sub->pemberi?->isAdmin() ? 'Admin Rektorat' : 'WR' }}:</span> {{ $sub->instruksi }}
                                                @if($sub->catatan)
                                                    <span class="text-slate-500"> ({{ $sub->catatan }})</span>
                                                @endif
                                            </p>
                                            <div class="mt-0.5 flex flex-wrap gap-3 text-[11px] text-slate-400">
                                                <span>Tanggal: {{ $sub->tanggal_disposisi?->format('d/m/Y H:i') }}</span>
                                                @if($sub->batas_waktu)
                                                    <span class="{{ $sub->terlambat ? 'font-bold text-rose-600' : '' }}">
                                                        Batas Waktu: {{ $sub->batas_waktu->format('d/m/Y') }}
                                                    </span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @empty
                        <p class="text-xs text-slate-400">Belum ada disposisi untuk surat ini.</p>
                    @endforelse
                </div>
            </div>
        </div>

        <!-- Right 5 cols: Panel Tindakan Sesuai Peran + Riwayat Status -->
        <div class="xl:col-span-5 space-y-3.5">

            {{-- ============================================================ 1. PANEL ADMIN REKTORAT --}}
            @if($user->isAdmin() && $surat->status_terkini === \App\Models\Surat::TERKIRIM)
                <div class="card border-2 border-brand-500/30"
                     x-data="{ mode: 'validasi' }">
                    <div class="card-header bg-brand-50/60">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-brand-700">Filter Utama Rektorat</span>
                            <h3 class="card-title">Validasi & Klasifikasi Surat</h3>
                        </div>
                        <div class="flex rounded-lg bg-white p-0.5 ring-1 ring-slate-200 text-xs">
                            <button type="button" @click="mode = 'validasi'"
                                    :class="mode === 'validasi' ? 'bg-brand-600 text-white' : 'text-slate-600'"
                                    class="rounded-md px-2.5 py-1 font-semibold">Validasi</button>
                            <button type="button" @click="mode = 'tolak'"
                                    :class="mode === 'tolak' ? 'bg-rose-600 text-white' : 'text-slate-600'"
                                    class="rounded-md px-2.5 py-1 font-semibold">
                                {{ $surat->nama_pengirim_eksternal ? 'Minta Perbaikan' : 'Minta Revisi' }}
                            </button>
                        </div>
                    </div>

                    <!-- Form Validasi & Klasifikasi -->
                    <form x-show="mode === 'validasi'" method="POST" action="{{ route('verifikasi.validasi', $surat) }}" class="card-body space-y-4">
                        @csrf
                        @if(! $surat->nomor_surat)
                            <div>
                                <label for="nomor_surat" class="form-label">Nomor Surat <span class="text-rose-600">*</span></label>
                                <input id="nomor_surat" name="nomor_surat" required maxlength="100"
                                       value="{{ old('nomor_surat') }}" class="form-input">
                                @error('nomor_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                                <p class="mt-1 text-[11px] text-slate-500">Isi hanya untuk surat lama yang belum memiliki nomor tercatat.</p>
                            </div>
                        @endif
                        <div>
                            <label class="form-label">
                                Kode Sumber Surat ({{ $surat->nama_pengirim_eksternal ? 'A / C' : 'A / B / C' }})
                                <span class="text-rose-600">*</span>
                            </label>
                            <select name="kode_sumber" required class="form-input">
                                @foreach($kategori as $kat)
                                    @if(! $surat->nama_pengirim_eksternal || in_array($kat->kode_sumber, ['A', 'C'], true))
                                    <option value="{{ $kat->kode_sumber }}" @selected($defaultSumber === $kat->kode_sumber)>
                                        Kode {{ $kat->kode_sumber }} — {{ $kat->nama_kategori }} ({{ $kat->keterangan }})
                                    </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="form-label">Kode Bidang / Departemen <span class="text-rose-600">*</span></label>
                            <select name="kode_bidang" required class="form-input">
                                <option value="">— Pilih Kode Bidang —</option>
                                @foreach($bidang as $b)
                                    <option value="{{ $b->kode_bidang }}" @selected(old('kode_bidang', $surat->kode_bidang) === $b->kode_bidang)>
                                        Kode {{ $b->kode_bidang }} — {{ $b->nama_bidang }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="form-label">Sifat Surat <span class="text-rose-600">*</span></label>
                            <select name="sifat_surat" required class="form-input">
                                <option value="Biasa" @selected(old('sifat_surat', $surat->sifat_surat) === 'Biasa')>Biasa</option>
                                <option value="Urgent" @selected(old('sifat_surat', $surat->sifat_surat) === 'Urgent')>Urgent</option>
                            </select>
                            @error('sifat_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="form-label">Catatan Pengantar untuk Rektor (Opsional)</label>
                            <textarea name="catatan_admin" rows="2" placeholder="Catatan kelengkapan berkas atau urgensi..." class="form-input">{{ old('catatan_admin') }}</textarea>
                        </div>

                        <button type="submit" class="btn-primary w-full">
                            Validasi & Teruskan ke Rektor
                        </button>
                    </form>

                    <!-- Form Kembalikan untuk Revisi -->
                    <form x-show="mode === 'tolak'" x-cloak method="POST" action="{{ route('verifikasi.tolak', $surat) }}" class="card-body space-y-4">
                        @csrf
                        <div>
                            <label class="form-label">
                                {{ $surat->nama_pengirim_eksternal ? 'Catatan Perbaikan untuk Admin Rektorat' : 'Catatan Revisi untuk Pengirim' }}
                                <span class="text-rose-600">*</span>
                            </label>
                            <textarea name="catatan_revisi" rows="3" required
                                      placeholder="{{ $surat->nama_pengirim_eksternal ? 'Jelaskan bagian data atau PDF yang perlu diperbaiki Admin...' : 'Jelaskan kekurangan surat atau lampiran yang perlu dilengkapi...' }}"
                                      class="form-input">{{ old('catatan_revisi') }}</textarea>
                        </div>
                        <button type="submit" class="btn-danger w-full">
                            {{ $surat->nama_pengirim_eksternal ? 'Kembalikan ke Admin untuk Perbaikan' : 'Kembalikan Surat (Perlu Revisi)' }}
                        </button>
                    </form>
                </div>
            @endif

            {{-- ============================================================ 2. PANEL REKTOR --}}
            @if($user->isRektor() && in_array($surat->status_terkini, [\App\Models\Surat::DIVALIDASI, \App\Models\Surat::DIBACA], true))
                <div class="card border-2 border-brand-500/30" x-data="{ mode: 'disposisi', instruksi: '{{ old('instruksi') }}' }">
                    <div class="card-header bg-brand-50/60">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-brand-700">Persetujuan Final Rektor</span>
                            <h3 class="card-title">Setujui & Beri Disposisi</h3>
                        </div>
                        <div class="flex rounded-lg bg-white p-0.5 ring-1 ring-slate-200 text-xs">
                            <button type="button" @click="mode = 'disposisi'"
                                    :class="mode === 'disposisi' ? 'bg-brand-600 text-white' : 'text-slate-600'"
                                    class="rounded-md px-2.5 py-1 font-semibold">Disposisi</button>
                            <button type="button" @click="mode = 'arsip'"
                                    :class="mode === 'arsip' ? 'bg-slate-700 text-white' : 'text-slate-600'"
                                    class="rounded-md px-2.5 py-1 font-semibold">Arsipkan</button>
                        </div>
                    </div>

                    <form x-show="mode === 'disposisi'" method="POST" action="{{ route('rektor.disposisi', $surat) }}" class="card-body space-y-4">
                        @csrf
                        <div>
                            <label class="form-label">Pilih Wakil Rektor Tujuan <span class="text-rose-600">*</span></label>
                            <div class="space-y-2">
                                @foreach($unitWr as $uwr)
                                    <label class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer">
                                        <span class="flex items-center gap-2 font-medium text-slate-800">
                                            <input type="checkbox" name="unit_tujuan[]" value="{{ $uwr->id_unit }}"
                                                   class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                            {{ $uwr->nama_unit }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>

                        <div>
                            <label class="form-label">Instruksi Disposisi <span class="text-rose-600">*</span></label>
                            <div class="mb-2 flex flex-wrap gap-1.5">
                                @foreach(['Mohon ditindaklanjuti sesuai ketentuan.', 'Koordinasikan dengan Unit Teknis terkait.', 'Pelajari dan laporkan hasilnya.', 'Jadwalkan dan fasilitasi kegiatan.'] as $cepat)
                                    <button type="button" @click="instruksi = '{{ $cepat }}'"
                                            class="rounded-md bg-slate-100 px-2 py-1 text-[11px] text-slate-600 hover:bg-brand-50 hover:text-brand-700">
                                        + {{ $cepat }}
                                    </button>
                                @endforeach
                            </div>
                            <textarea name="instruksi" x-model="instruksi" rows="3" required
                                      placeholder="Tulis instruksi disposisi untuk Wakil Rektor..." class="form-input"></textarea>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="form-label">Batas Waktu Tindak Lanjut</label>
                                <input type="date" name="batas_waktu" value="{{ old('batas_waktu', now()->addDays(5)->toDateString()) }}" class="form-input">
                            </div>
                            <div>
                                <label class="form-label">Catatan Tambahan</label>
                                <input type="text" name="catatan" value="{{ old('catatan') }}" placeholder="Opsional" class="form-input">
                            </div>
                        </div>

                        <button type="submit" class="btn-primary w-full">
                            Setujui & Kirim Disposisi ke Wakil Rektor
                        </button>
                    </form>

                    <form x-show="mode === 'arsip'" x-cloak method="POST" action="{{ route('rektor.arsip', $surat) }}" class="card-body space-y-4">
                        @csrf
                        <p class="text-xs text-slate-600">Pilih opsi ini apabila surat hanya bersifat pemberitahuan/informasi dan tidak memerlukan tindak lanjut disposisi.</p>
                        <div>
                            <label class="form-label">Catatan Arsip (Opsional)</label>
                            <textarea name="catatan" rows="2" placeholder="Contoh: Sebagai informasi pimpinan." class="form-input"></textarea>
                        </div>
                        <button type="submit" class="btn-secondary w-full">
                            Arsipkan Surat Sebagai Informasi
                        </button>
                    </form>
                </div>
            @endif

            @if($user->isRektor() && $surat->status_terkini === \App\Models\Surat::DIARSIPKAN)
                <div class="card border-2 border-amber-500/30">
                    <div class="card-header bg-amber-50/70">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700">Surat Diarsipkan</span>
                            <h3 class="card-title">Batalkan Pengarsipan</h3>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('rektor.batal-arsip', $surat) }}" class="card-body space-y-3">
                        @csrf
                        <p class="text-xs text-slate-600">Status surat akan dikembalikan ke status sebelum diarsipkan. Alasan pembatalan akan dicatat di riwayat.</p>
                        <div>
                            <label class="form-label">Alasan Pembatalan <span class="text-rose-600">*</span></label>
                            <textarea name="catatan" rows="2" maxlength="1000" required
                                      placeholder="Jelaskan mengapa surat perlu dikembalikan dari arsip..."
                                      class="form-input">{{ old('catatan') }}</textarea>
                        </div>
                        <button type="submit" class="btn-warning w-full">Batalkan Pengarsipan</button>
                    </form>
                </div>
            @endif

            @foreach($disposisiUntukAdmin as $dispItem)
                <div class="card border-2 border-orange-500/30">
                    <div class="card-header bg-orange-50/70">
                        <div>
                            <span class="text-[11px] font-bold uppercase tracking-wider text-orange-700">Penerusan oleh Admin Rektorat</span>
                            <h3 class="card-title">Teruskan Disposisi ke Unit Teknis</h3>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('disposisi.teruskan', $dispItem) }}" class="card-body space-y-4">
                        @csrf
                        <div class="rounded-lg bg-slate-50 p-3 text-xs">
                            <p class="font-semibold text-slate-800">Disposisi Rektor ke {{ $dispItem->unitTujuan?->nama_unit }}:</p>
                            <p class="mt-0.5 text-slate-700">{{ $dispItem->instruksi }}</p>
                        </div>
                        <div>
                            <label class="form-label">Unit Teknis Tujuan <span class="text-rose-600">*</span></label>
                            <div class="space-y-1.5">
                                @foreach($unitTeknis as $ut)
                                    <label class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer">
                                        <input type="checkbox" name="unit_tujuan[]" value="{{ $ut->id_unit }}"
                                               @checked(in_array($ut->id_unit, (array) old('unit_tujuan', [])))
                                               class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                        <span class="font-medium text-slate-800">{{ $ut->nama_unit }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div>
                            <label class="form-label">Instruksi untuk Unit Teknis <span class="text-rose-600">*</span></label>
                            <textarea name="instruksi" rows="2" required placeholder="Instruksi pelaksanaan teknis..." class="form-input">{{ old('instruksi') }}</textarea>
                        </div>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="form-label">Batas Waktu</label>
                                <input type="date" name="batas_waktu" value="{{ old('batas_waktu', now()->addDays(3)->toDateString()) }}" class="form-input">
                            </div>
                            <div>
                                <label class="form-label">Catatan</label>
                                <input type="text" name="catatan" value="{{ old('catatan') }}" class="form-input" placeholder="Opsional">
                            </div>
                        </div>
                        <button type="submit" class="btn-primary w-full">Teruskan Disposisi ke Unit Teknis</button>
                    </form>
                </div>
            @endforeach

            {{-- ============================================================ 3. PANEL WAKIL REKTOR & UNIT TEKNIS --}}
            @foreach($disposisiSaya as $dispItem)
                @if(! in_array($dispItem->status, [\App\Models\Surat::SELESAI, \App\Models\Surat::DIDISPOSISI], true))
                    <div class="card border-2 border-brand-500/30" x-data="{ tab: '{{ $user->isWakilRektor() ? 'teruskan' : 'progres' }}' }">
                        <div class="card-header bg-brand-50/60">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-brand-700">Disposisi untuk {{ $dispItem->unitTujuan?->nama_unit }}</span>
                                <h3 class="card-title">Tindak Lanjut Disposisi</h3>
                            </div>
                        </div>

                        <div class="card-body space-y-4">
                            <div class="rounded-lg bg-slate-50 p-3 text-xs">
                                <p class="font-semibold text-slate-800">Instruksi dari {{ $dispItem->pemberi?->nama }}:</p>
                                <p class="mt-0.5 text-slate-700">{{ $dispItem->instruksi }}</p>
                            </div>

                            <div class="flex rounded-lg bg-slate-100 p-1 text-xs font-semibold">
                                @if($user->isWakilRektor())
                                    <button type="button" @click="tab = 'teruskan'"
                                            :class="tab === 'teruskan' ? 'bg-white text-brand-700 shadow-xs' : 'text-slate-600'"
                                            class="flex-1 rounded-md py-1.5">Teruskan ke Unit Teknis</button>
                                @endif
                                <button type="button" @click="tab = 'progres'"
                                        :class="tab === 'progres' ? 'bg-white text-brand-700 shadow-xs' : 'text-slate-600'"
                                        class="flex-1 rounded-md py-1.5">Update Status</button>
                                <button type="button" @click="tab = 'selesai'"
                                        :class="tab === 'selesai' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600'"
                                        class="flex-1 rounded-md py-1.5">Selesai & Bukti</button>
                            </div>

                            @if($user->isWakilRektor())
                                <form x-show="tab === 'teruskan'" method="POST" action="{{ route('disposisi.teruskan', $dispItem) }}" class="space-y-4">
                                    @csrf
                                    <div>
                                        <label class="form-label">Unit Teknis Tujuan (BAA / BAU / HMJ) <span class="text-rose-600">*</span></label>
                                        <div class="space-y-1.5">
                                            @foreach($unitTeknis as $ut)
                                                @php $defaultUt = $ut->id_induk === $user->id_unit; @endphp
                                                <label class="flex items-center justify-between rounded-lg border border-slate-200 px-3 py-2 text-xs hover:bg-slate-50 cursor-pointer">
                                                    <span class="flex items-center gap-2 font-medium text-slate-800">
                                                        <input type="checkbox" name="unit_tujuan[]" value="{{ $ut->id_unit }}"
                                                               @checked($defaultUt)
                                                               class="rounded border-slate-300 text-brand-600 focus:ring-brand-500">
                                                        {{ $ut->nama_unit }}
                                                    </span>
                                                    @if($defaultUt)
                                                        <span class="badge bg-emerald-50 text-emerald-700 ring-emerald-500/20">Unit Bidang Anda</span>
                                                    @endif
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                    <div>
                                        <label class="form-label">Instruksi untuk Unit Teknis <span class="text-rose-600">*</span></label>
                                        <textarea name="instruksi" rows="2" required placeholder="Instruksi pelaksanaan teknis..." class="form-input"></textarea>
                                    </div>
                                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                        <div>
                                            <label class="form-label">Batas Waktu</label>
                                            <input type="date" name="batas_waktu" value="{{ $dispItem->batas_waktu?->format('Y-m-d') ?? now()->addDays(3)->toDateString() }}" class="form-input">
                                        </div>
                                        <div>
                                            <label class="form-label">Catatan</label>
                                            <input type="text" name="catatan" class="form-input" placeholder="Opsional">
                                        </div>
                                    </div>
                                    <button type="submit" class="btn-primary w-full">Teruskan Disposisi ke Unit Teknis</button>
                                </form>
                            @endif

                            <!-- Form Update Status Diproses / Pending -->
                            <form x-show="tab === 'progres'" x-cloak method="POST" action="{{ route('disposisi.progres', $dispItem) }}" class="space-y-4">
                                @csrf
                                <div>
                                    <label class="form-label">Status Penanganan <span class="text-rose-600">*</span></label>
                                    <select name="status" class="form-input">
                                        <option value="Diproses" @selected($dispItem->status === 'Diproses')>Diproses (Sedang Dikerjakan)</option>
                                        <option value="Pending" @selected($dispItem->status === 'Pending')>Pending (Menunggu Kelengkapan / Konfirmasi)</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label">Keterangan Progres</label>
                                    <textarea name="keterangan" rows="2" placeholder="Contoh: Sedang menyiapkan surat balasan / menunggu konfirmasi jadwal..." class="form-input"></textarea>
                                </div>
                                <button type="submit" class="btn-warning w-full">Simpan Pembaruan Status</button>
                            </form>

                            <!-- Form Selesaikan + Tautan Bukti -->
                            <form x-show="tab === 'selesai'" x-cloak method="POST" action="{{ route('disposisi.selesai', $dispItem) }}" class="space-y-4">
                                @csrf
                                <div>
                                    <label class="form-label">Laporan Penyelesaian Tindak Lanjut <span class="text-rose-600">*</span></label>
                                    <textarea name="keterangan" rows="3" required placeholder="Ringkasan hasil tindak lanjut yang telah diselesaikan..." class="form-input"></textarea>
                                </div>
                                <div>
                                    <label for="tautan_bukti" class="form-label">Tautan Bukti di Google Drive <span class="text-rose-600">*</span></label>
                                    <input id="tautan_bukti" type="url" name="tautan_bukti" required maxlength="2048"
                                           placeholder="https://drive.google.com/..." class="form-input">
                                </div>
                                <button type="submit" class="btn-success w-full">Tandai Selesai & Kirim Notifikasi</button>
                            </form>
                        </div>
                    </div>
                @endif
            @endforeach

            <!-- Tracking Surat -->
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">Tracking Surat</h3>
                        <p class="mt-1 text-[11px] text-slate-500">
                            Status pada riwayat berlaku untuk aktivitas atau unit terkait. Status keseluruhan surat ada pada pelacak di atas, sehingga surat dapat tetap Diproses jika unit lain belum selesai.
                        </p>
                    </div>
                </div>
                <div class="card-body">
                    <ol class="relative border-l-2 border-slate-200 ml-2 space-y-3">
                        @foreach($surat->riwayat as $rw)
                            <li class="ml-4">
                                <span class="absolute -left-2 mt-1 h-3 w-3 rounded-full border-2 border-white bg-brand-600"></span>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <x-status-badge :status="$rw->status" />
                                    <span class="text-[10px] font-mono text-slate-400">{{ $rw->waktu?->format('d/m/Y H:i') }}</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-700">{{ $rw->ringkasan_pelacakan }}</p>
                                @if($rw->pengguna)
                                    <p class="text-[11px] text-slate-400">
                                        Oleh: <span class="font-medium text-slate-600">{{ $rw->pengguna->nama }}</span>
                                        ({{ $rw->pengguna->role?->nama_role }})
                                    </p>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('print-content')
    <div class="print-only">
        <article class="print-letter">
            <div class="print-letterhead">
                <img src="{{ $surat->template?->path_kop ? route('template.kop', $surat->template) : asset('kop-ukwk.jpeg') }}"
                     alt="Kop Surat UKWK">
            </div>

            <div class="print-metadata">
                <p><span>Nomor</span><span>:</span><span>{{ $surat->nomor_surat ?: 'Belum dicatat' }}</span></p>
                <p><span>Tanggal</span><span>:</span><span>{{ $surat->tanggal_surat?->translatedFormat('d F Y') ?? '-' }}</span></p>
                <p><span>Perihal</span><span>:</span><span>{{ $surat->perihal }}</span></p>
                @if($surat->nomor_agenda)
                    <p><span>Nomor Agenda</span><span>:</span><span>{{ $surat->nomor_agenda }}/{{ $surat->tahun_agenda }}</span></p>
                @endif
            </div>

            @if($surat->tautan_dokumen)
                <div class="print-letter-body">
                    Dokumen surat asli tersedia di Google Drive:
                    <a href="{{ $surat->tautan_dokumen }}">{{ $surat->tautan_dokumen }}</a>
                </div>
            @else
                <div class="print-letter-body">{{ $isiCetak ?: 'Tidak ada isi surat.' }}</div>
            @endif
            @if($penutupCetak['closing'] || $surat->path_tanda_tangan)
                <div class="print-signature">
                    @foreach($penutupCetak['closing'] as $line)
                        <p>{{ $line }}</p>
                    @endforeach
                    @if($penutupCetak['signer'])
                        @if($surat->path_tanda_tangan)
                            <img src="{{ route('surat.signature', $surat) }}" alt="Tanda tangan pengirim"
                                 class="print-signature-image">
                        @else
                            <div class="print-signature-space"></div>
                        @endif
                        @foreach($penutupCetak['signer'] as $line)
                            <p>{{ $line }}</p>
                        @endforeach
                    @endif
                    @if(! $penutupCetak['signer'] && $surat->path_tanda_tangan)
                        <img src="{{ route('surat.signature', $surat) }}" alt="Tanda tangan pengirim"
                             class="print-signature-image">
                    @endif
                </div>
            @endif
        </article>
    </div>
@endsection
