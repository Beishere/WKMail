@php
    $isEdit = $surat->exists;
    $isRevision = $isEdit && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI;
@endphp

@extends('layouts.app', [
    'title' => $isEdit ? ($isRevision ? 'Revisi Pengajuan Surat' : 'Edit Pengajuan Surat') : 'Ajukan Surat dengan Tautan Drive',
    'subtitle' => null,
])

@section('content')
    <div class="mx-auto max-w-3xl">
        @if($isEdit && $surat->catatan_admin && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI)
            <div class="mb-3 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs text-rose-900">
                <span class="font-bold">Catatan Revisi dari Admin Surat Rektorat:</span> {{ $surat->catatan_admin }}
            </div>
        @endif

        <div class="card"
             x-data="{
                kodePengirim: @js(old('kode_pengirim_surat', $surat->kode_pengirim_surat ?? $kodePengirimDefault)),
                kodeBidang: @js(old('kode_bidang', $surat->kode_bidang ?? '')),
                nomorBerikutnya: @js($nomorBerikutnya),
                nomorSaatIni: @js($komponenNomorSaatIni),
                bulan: @js($bulanNomor),
                tahun: @js($tahunNomor),
                jalurDisposisi: @js(old('jalur_disposisi', 'rektorat')),
                unitTujuan: @js((string) old('unit_tujuan', '')),
                unitMeta: @js($unitLangsungPilihan->mapWithKeys(fn (\App\Models\Unit $unit) => [
                    (string) $unit->id_unit => $unit->identitas_disposisi,
                ])->all()),
                previewOpen: false,
                previewUrl: '',
                previewError: '',
                previewUrlFromLink(value) {
                    try {
                        const url = new URL(value);
                        const host = url.hostname.toLowerCase();
                        if (!['drive.google.com', 'docs.google.com'].includes(host)) return null;

                        let id = null;
                        const match = url.pathname.match(/\/(?:file|document|spreadsheets|presentation)\/d\/([^/?]+)/);
                        if (match) id = match[1];
                        if (!id) id = url.searchParams.get('id');
                        if (!id) return null;

                        if (url.pathname.includes('/spreadsheets/')) {
                            return `https://docs.google.com/spreadsheets/d/${id}/preview`;
                        }
                        if (url.pathname.includes('/presentation/')) {
                            return `https://docs.google.com/presentation/d/${id}/preview`;
                        }
                        return `https://drive.google.com/file/d/${id}/preview`;
                    } catch (_) {
                        return null;
                    }
                },
                bukaPratinjau(value) {
                    const preview = this.previewUrlFromLink(value);
                    if (!preview) {
                        this.previewError = 'Gunakan tautan Google Drive atau Google Docs.';
                        this.previewOpen = false;
                        return;
                    }
                    this.previewError = '';
                    this.previewUrl = preview;
                    this.previewOpen = true;
                },
                get nomorPreview() {
                    if (!this.kodePengirim || !this.kodeBidang) return 'Pilih kode pengirim dan kode bidang';
                    const existing = this.nomorSaatIni && this.nomorSaatIni.kode_pengirim === this.kodePengirim
                        ? this.nomorSaatIni
                        : null;
                    const sequence = existing ? existing.urut : (this.nomorBerikutnya[this.kodePengirim] || 1);
                    const month = existing ? existing.bulan : this.bulan;
                    const year = existing ? existing.tahun : this.tahun;
                    return `${String(sequence).padStart(3, '0')}/${this.kodePengirim}/${this.kodeBidang}/${month}/${year}`;
                }
             }">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $isEdit ? ($isRevision ? 'Perbarui dan Kirim Ulang Pengajuan' : 'Perbarui Pengajuan') : 'Formulir Pengajuan Surat' }}</h2>
                </div>
                <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST" action="{{ $isEdit ? route('surat.update', $surat) : route('surat.store') }}" class="card-body space-y-5">
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <section class="space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">1. Identitas & Nomor Surat</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="kode_pengirim_surat" class="form-label text-sm">Pengirim <span class="text-rose-600">*</span></label>
                        <select id="kode_pengirim_surat" name="kode_pengirim_surat" x-model="kodePengirim" required class="form-input">
                            @foreach($kodePengirimOptions as $kode => $nama)
                                <option value="{{ $kode }}">{{ $nama }} ({{ $kode }})</option>
                            @endforeach
                        </select>
                        @error('kode_pengirim_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="kode_bidang" class="form-label text-sm">Kode Bidang <span class="text-rose-600">*</span></label>
                        <select id="kode_bidang" name="kode_bidang" x-model="kodeBidang" required class="form-input">
                            <option value="">Pilih kode bidang</option>
                            @foreach($kodeBidangPilihan as $bidang)
                                <option value="{{ $bidang->kode_bidang }}">{{ $bidang->kode_bidang }} — {{ $bidang->nama_bidang }}</option>
                            @endforeach
                        </select>
                        @error('kode_bidang') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="nomor_surat" class="form-label text-sm">Nomor Surat Otomatis</label>
                        <input id="nomor_surat" x-ref="nomor" :value="nomorPreview" disabled class="form-input bg-slate-100 font-mono disabled:cursor-not-allowed disabled:opacity-100">
                    </div>
                </div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">2. Data Surat</h3>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="tanggal_surat" class="form-label text-sm">Tanggal Surat <span class="text-rose-600">*</span></label>
                        <input id="tanggal_surat" type="date" name="tanggal_surat"
                               value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}"
                               required class="form-input">
                        @error('tanggal_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                    <label for="perihal" class="form-label text-sm">Perihal <span class="text-rose-600">*</span></label>
                    <input id="perihal" name="perihal" value="{{ old('perihal', $surat->perihal) }}"
                           required maxlength="255" class="form-input" placeholder="Ringkasan maksud surat">
                    @error('perihal') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                </div>
                </div>
                </section>

                <section class="space-y-3">
                    <h3 class="text-sm font-bold text-slate-900">3. Pilih Tujuan Surat</h3>
                    <div>
                        <label for="jalur_disposisi" class="form-label text-sm">Tujuan Surat <span class="text-rose-600">*</span></label>
                        <select id="jalur_disposisi" name="jalur_disposisi" x-model="jalurDisposisi" required class="form-input">
                            <option value="rektorat">Melalui Rektorat - perlu validasi Admin</option>
                            <option value="langsung">Langsung ke Unit - tanpa validasi Rektorat</option>
                        </select>
                    </div>

                    <div x-show="jalurDisposisi === 'langsung'" x-cloak class="grid gap-3 rounded-xl border border-slate-200 bg-slate-50 p-3 sm:grid-cols-2">
                        <div>
                            <label for="unit_tujuan" class="form-label text-sm">Unit Tujuan <span class="text-rose-600">*</span></label>
                            <select id="unit_tujuan" name="unit_tujuan" x-model="unitTujuan" class="form-input">
                                <option value="">Pilih unit tujuan</option>
                                <optgroup label="Wakil Rektor">
                                    @foreach($unitLangsungPilihan->where('jenis_unit', 'wakil_rektor') as $unit)
                                        <option value="{{ $unit->id_unit }}" @selected(old('unit_tujuan') == $unit->id_unit)>
                                            {{ $unit->nama_unit }}
                                        </option>
                                    @endforeach
                                </optgroup>
                                <optgroup label="Unit Teknis">
                                    @foreach($unitLangsungPilihan->where('jenis_unit', 'unit_teknis') as $unit)
                                        <option value="{{ $unit->id_unit }}" @selected(old('unit_tujuan') == $unit->id_unit)>
                                            {{ $unit->nama_unit }}
                                        </option>
                                    @endforeach
                                </optgroup>
                            </select>
                            @error('unit_tujuan') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                            <div x-show="unitTujuan && unitMeta[unitTujuan]" x-cloak
                                 class="mt-2 flex items-center gap-2 rounded-lg border px-3 py-2"
                                 :class="unitMeta[unitTujuan]?.kelas">
                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-white"
                                      :style="`background-color:${unitMeta[unitTujuan]?.warna}`"
                                      aria-label="Avatar unit">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6.75a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.5 20.25a7.5 7.5 0 0115 0" />
                                    </svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="text-[10px] font-bold uppercase tracking-wide opacity-70">Unit tujuan</p>
                                    <p class="text-xs font-bold" x-text="unitTujuan ? document.querySelector('#unit_tujuan option:checked')?.textContent.trim() : ''"></p>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label for="instruksi" class="form-label text-sm">Instruksi <span class="text-rose-600">*</span></label>
                            <textarea id="instruksi" name="instruksi" rows="4" maxlength="2000"
                                      class="form-input" placeholder="Mohon tindak lanjuti surat yang dilampirkan">{{ old('instruksi') }}</textarea>
                            @error('instruksi') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </section>

                <div>
                    <label for="tautan_dokumen" class="form-label">Tautan Google Drive / Docs <span class="text-rose-600">*</span></label>
                    <input id="tautan_dokumen" type="url" name="tautan_dokumen"
                           value="{{ old('tautan_dokumen', $surat->tautan_dokumen) }}"
                           x-ref="tautanDrive"
                           @input.debounce.500ms="bukaPratinjau($event.target.value)"
                           @change="bukaPratinjau($event.target.value)"
                           required maxlength="2048" placeholder="https://drive.google.com/..." class="form-input">
                    @error('tautan_dokumen') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    <p x-show="previewError" x-cloak class="mt-1 text-xs text-rose-700" x-text="previewError"></p>
                    <button type="button" @click="bukaPratinjau($refs.tautanDrive.value)"
                            class="mt-2 btn-secondary btn-sm">Pratinjau Surat</button>
                    <p class="mt-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
                        Pastikan izin berbagi Drive diberikan kepada akun kampus yang memerlukan akses. Masuk ke WKMail tidak otomatis memberikan izin membuka dokumen.
                    </p>
                </div>

                @if($errors->has('kode_pengirim_surat') || $errors->has('kode_bidang') || $errors->has('perihal') || $errors->has('tanggal_surat') || $errors->has('tautan_dokumen'))
                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
                        Periksa kembali isian yang ditandai sebelum mengirim.
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                    <div class="flex items-center gap-2">
                        <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary">Batal</a>
                        <button type="submit" class="btn-primary">
                            {{ $isEdit ? ($isRevision ? 'Simpan & Kirim Ulang' : 'Simpan Perubahan') : 'Kirim ke Admin Rektorat' }}
                        </button>
                    </div>
                </div>
            </form>
            <div x-show="previewOpen" x-cloak
                 @keydown.escape.window="previewOpen = false"
                 class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-950/70 p-3 sm:p-6"
                 role="dialog" aria-modal="true" aria-label="Pratinjau surat">
                <div class="flex h-[85vh] w-full max-w-5xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl">
                    <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
                        <h3 class="text-sm font-bold text-slate-900">Pratinjau Surat</h3>
                        <button type="button" @click="previewOpen = false" class="rounded-lg px-2 py-1 text-xl text-slate-500 hover:bg-slate-100" aria-label="Tutup">×</button>
                    </div>
                    <iframe :src="previewUrl" title="Pratinjau surat Google Drive"
                            class="min-h-0 flex-1 border-0 bg-slate-100"
                            allow="autoplay"></iframe>
                </div>
            </div>
        </div>
    </div>
@endsection
