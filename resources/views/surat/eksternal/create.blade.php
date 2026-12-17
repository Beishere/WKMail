@extends('layouts.app', [
    'title' => ($isEdit ?? false) ? 'Perbaikan Surat Eksternal' : 'Registrasi Surat Eksternal',
    'subtitle' => null,
])

@section('content')
    <div class="mx-auto max-w-4xl"
         x-data="{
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
                    if (url.pathname.includes('/spreadsheets/')) return `https://docs.google.com/spreadsheets/d/${id}/preview`;
                    if (url.pathname.includes('/presentation/')) return `https://docs.google.com/presentation/d/${id}/preview`;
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
            }
         }">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $isEdit ? 'Perbaiki Surat Eksternal' : 'Registrasi Surat Eksternal' }}</h2>
                </div>
                <a href="{{ route('verifikasi.index', $isEdit ? ['tab' => 'revisi'] : []) }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST" action="{{ $isEdit ? route('surat.eksternal.update', $surat) : route('surat.eksternal.store') }}" class="card-body space-y-4">
                @csrf
                @if($isEdit)
                    @method('PUT')
                    @if($surat->catatan_admin)
                        <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
                            <span class="font-bold">Catatan perbaikan:</span> {{ $surat->catatan_admin }}
                        </div>
                    @endif
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="nomor_surat" class="form-label">Nomor Surat <span class="text-rose-600">*</span></label>
                        <input id="nomor_surat" name="nomor_surat" value="{{ old('nomor_surat', $surat->nomor_surat) }}" required maxlength="100" class="form-input">
                        @error('nomor_surat') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="tanggal_surat" class="form-label">Tanggal Surat <span class="text-rose-600">*</span></label>
                        <input id="tanggal_surat" type="date" name="tanggal_surat" value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}" required class="form-input">
                        @error('tanggal_surat') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="nama_pengirim_eksternal" class="form-label">Nama Pengirim <span class="text-rose-600">*</span></label>
                        <input id="nama_pengirim_eksternal" name="nama_pengirim_eksternal" value="{{ old('nama_pengirim_eksternal', $surat->nama_pengirim_eksternal) }}" required maxlength="150" class="form-input">
                        @error('nama_pengirim_eksternal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="instansi_pengirim_eksternal" class="form-label">Instansi / Asal Pengirim <span class="text-rose-600">*</span></label>
                        <input id="instansi_pengirim_eksternal" name="instansi_pengirim_eksternal" value="{{ old('instansi_pengirim_eksternal', $surat->instansi_pengirim_eksternal) }}" required maxlength="150" class="form-input">
                        @error('instansi_pengirim_eksternal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div class="sm:col-span-2">
                        <label for="perihal" class="form-label">Perihal <span class="text-rose-600">*</span></label>
                        <input id="perihal" name="perihal" value="{{ old('perihal', $surat->perihal) }}" required maxlength="255" class="form-input">
                        @error('perihal') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="sifat_surat" class="form-label">Sifat Surat <span class="text-rose-600">*</span></label>
                        <select id="sifat_surat" name="sifat_surat" required class="form-input">
                            <option value="Biasa" @selected(old('sifat_surat', $surat->sifat_surat) === 'Biasa')>Biasa</option>
                            <option value="Urgent" @selected(old('sifat_surat', $surat->sifat_surat) === 'Urgent')>Urgent</option>
                        </select>
                        @error('sifat_surat') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="kode_sumber" class="form-label">Sumber Berdasarkan Pengirim <span class="text-rose-600">*</span></label>
                    <select id="kode_sumber" name="kode_sumber" required class="form-input">
                        @foreach($kategori as $item)
                            <option value="{{ $item->kode_sumber }}" @selected(old('kode_sumber', $surat->kode_sumber) === $item->kode_sumber)>
                                Kode {{ $item->kode_sumber }} — {{ $item->nama_kategori }}
                            </option>
                        @endforeach
                    </select>
                    @error('kode_sumber') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="isi_surat" class="form-label">Ringkasan</label>
                    <textarea id="isi_surat" name="isi_surat" rows="3" class="form-input">{{ old('isi_surat', $surat->isi_surat) }}</textarea>
                    @error('isi_surat') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="tautan_dokumen" class="form-label">Tautan Surat di Google Drive <span class="text-rose-600">*</span></label>
                    <input id="tautan_dokumen" type="url" name="tautan_dokumen"
                           value="{{ old('tautan_dokumen', $surat->tautan_dokumen) }}"
                           x-ref="tautanDrive"
                           @input.debounce.500ms="bukaPratinjau($event.target.value)"
                           @change="bukaPratinjau($event.target.value)"
                           required maxlength="2048" placeholder="https://drive.google.com/..." class="form-input">
                    @error('tautan_dokumen') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    <p x-show="previewError" x-cloak class="mt-1 text-xs text-rose-700" x-text="previewError"></p>
                    <button type="button" @click="bukaPratinjau($refs.tautanDrive.value)" class="mt-2 btn-secondary btn-sm">Pratinjau Surat</button>
                    <p class="mt-1 text-[11px] text-slate-500">Pastikan dokumen dapat dibuka oleh pengguna WKMail yang memerlukan akses.</p>
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-3">
                    <button type="submit" class="btn-primary">
                        {{ $isEdit ? 'Simpan Perbaikan & Kirim Ulang ke Antrean' : 'Catat & Kirim ke Antrean Verifikasi' }}
                    </button>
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
