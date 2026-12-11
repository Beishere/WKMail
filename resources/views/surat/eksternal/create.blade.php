@extends('layouts.app', [
    'title' => ($isEdit ?? false) ? 'Perbaikan Surat Eksternal' : 'Registrasi Surat Eksternal',
    'subtitle' => ($isEdit ?? false) ? 'Perbaiki data dan kirim ulang surat ke antrean verifikasi' : 'Catat surat dari Yayasan atau pihak luar yang diterima secara fisik maupun melalui email',
])

@section('content')
    <div class="mx-auto max-w-4xl">
        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $isEdit ? 'Perbaiki Surat Eksternal' : 'Registrasi Surat Eksternal' }}</h2>
                    <p class="mt-1 text-xs text-slate-500">
                        @if($isEdit)
                            Admin Rektorat memperbaiki surat yang dikembalikan. PDF baru akan menjadi versi aktif; PDF sebelumnya tetap tersimpan sebagai arsip.
                        @else
                            Admin Rektorat mencatat surat dan mengunggah salinan digitalnya. Kode sumber ditentukan berdasarkan pengirim, bukan cara surat diterima.
                        @endif
                    </p>
                </div>
                <a href="{{ route('verifikasi.index', $isEdit ? ['tab' => 'revisi'] : []) }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST" action="{{ $isEdit ? route('surat.eksternal.update', $surat) : route('surat.eksternal.store') }}" enctype="multipart/form-data" class="card-body space-y-4">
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
                    <label for="isi_surat" class="form-label">Ringkasan Surat</label>
                    <textarea id="isi_surat" name="isi_surat" rows="4" class="form-input">{{ old('isi_surat', $surat->isi_surat) }}</textarea>
                    <p class="mt-1 text-[11px] text-slate-500">Ringkasan Admin dan teks isi surat hasil ekstraksi PDF akan dicatat terpisah di dokumen Word; PDF asli tetap disimpan sebagai lampiran.</p>
                    @error('isi_surat') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="lampiran" class="form-label">
                        Surat Asli Eksternal (PDF)
                        @if(! $isEdit || $surat->lampiran->isEmpty()) <span class="text-rose-600">*</span> @endif
                    </label>
                    @if($isEdit && $surat->lampiran->isNotEmpty())
                        <div class="mb-2 space-y-1">
                            <p class="text-[11px] font-semibold text-slate-600">PDF aktif saat ini:</p>
                            @foreach($surat->lampiran as $file)
                                <p class="text-xs text-slate-600">{{ $file->nama_file }}</p>
                            @endforeach
                        </div>
                    @endif
                    <input id="lampiran" type="file" name="lampiran[]" multiple
                           {{ ! $isEdit || $surat->lampiran->isEmpty() ? 'required' : '' }}
                           accept=".pdf,application/pdf"
                           class="block w-full rounded-lg border border-slate-300 bg-slate-50 p-2 text-xs text-slate-700">
                    <p class="mt-1 text-[11px] text-slate-500">
                        @if($isEdit && $surat->lampiran->isNotEmpty())
                            Unggah PDF baru hanya jika mengganti salinan. PDF aktif lama akan dipertahankan sebagai arsip; Word memakai PDF baru. Maksimal 5 file baru, masing-masing 10 MB.
                        @else
                            Teks PDF diekstrak otomatis. PDF hasil scan diproses dengan OCR; maksimal 5 PDF, masing-masing 10 MB.
                        @endif
                    </p>
                    @error('lampiran') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    @error('lampiran.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex justify-end border-t border-slate-100 pt-3">
                    <button type="submit" class="btn-primary">
                        {{ $isEdit ? 'Simpan Perbaikan & Kirim Ulang ke Antrean' : 'Catat & Kirim ke Antrean Verifikasi' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
