@php
    $isEdit = $surat->exists;
    $isRevision = $isEdit && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI;
@endphp

@extends('layouts.app', [
    'title' => $isEdit ? ($isRevision ? 'Revisi Pengajuan Surat' : 'Edit Pengajuan Surat') : 'Ajukan Surat dengan Tautan Drive',
    'subtitle' => 'Catat nomor surat dan bagikan dokumen yang dibuat di perangkat Anda melalui Google Drive.',
])

@section('content')
    <div class="mx-auto max-w-3xl">
        @if($isEdit && $surat->catatan_admin && $surat->status_terkini === \App\Models\Surat::PERLU_REVISI)
            <div class="mb-3 rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs text-rose-900">
                <span class="font-bold">Catatan Revisi dari Admin Surat Rektorat:</span> {{ $surat->catatan_admin }}
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <div>
                    <h2 class="card-title">{{ $isEdit ? ($isRevision ? 'Perbarui dan Kirim Ulang Pengajuan' : 'Perbarui Pengajuan') : 'Formulir Pengajuan Surat' }}</h2>
                    <p class="mt-1 text-xs text-slate-500">Buat surat di perangkat Anda, unggah ke Drive, lalu masukkan tautannya di sini.</p>
                </div>
                <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST" action="{{ $isEdit ? route('surat.update', $surat) : route('surat.store') }}" class="card-body space-y-4">
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <div>
                    <label for="nomor_surat" class="form-label">Nomor Surat <span class="text-rose-600">*</span></label>
                    <input id="nomor_surat" name="nomor_surat" value="{{ old('nomor_surat', $surat->nomor_surat) }}"
                           required maxlength="100" class="form-input" placeholder="Masukkan nomor yang tercantum pada surat">
                    @error('nomor_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="tanggal_surat" class="form-label">Tanggal Surat <span class="text-rose-600">*</span></label>
                        <input id="tanggal_surat" type="date" name="tanggal_surat"
                               value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}"
                               required class="form-input">
                        @error('tanggal_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="sifat_surat" class="form-label">Sifat Surat <span class="text-rose-600">*</span></label>
                        <select id="sifat_surat" name="sifat_surat" required class="form-input">
                            <option value="Biasa" @selected(old('sifat_surat', $surat->sifat_surat) === 'Biasa')>Biasa</option>
                            <option value="Urgent" @selected(old('sifat_surat', $surat->sifat_surat) === 'Urgent')>Urgent</option>
                        </select>
                        @error('sifat_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="perihal" class="form-label">Perihal <span class="text-rose-600">*</span></label>
                    <input id="perihal" name="perihal" value="{{ old('perihal', $surat->perihal) }}"
                           required maxlength="255" class="form-input" placeholder="Ringkasan maksud surat">
                    @error('perihal') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="tautan_dokumen" class="form-label">Tautan Google Drive / Docs <span class="text-rose-600">*</span></label>
                    <input id="tautan_dokumen" type="url" name="tautan_dokumen"
                           value="{{ old('tautan_dokumen', $surat->tautan_dokumen) }}"
                           required maxlength="2048" placeholder="https://drive.google.com/..." class="form-input">
                    @error('tautan_dokumen') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    <p class="mt-1.5 rounded-lg bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
                        Pastikan izin berbagi Drive diberikan kepada akun kampus yang memerlukan akses. Masuk ke WKMail tidak otomatis memberikan izin membuka dokumen.
                    </p>
                </div>

                @if($errors->has('nomor_surat') || $errors->has('perihal') || $errors->has('tanggal_surat') || $errors->has('sifat_surat') || $errors->has('tautan_dokumen'))
                    <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
                        Periksa kembali isian yang ditandai sebelum mengirim.
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                    @unless($isEdit)
                        <a href="{{ route('surat.editor.create') }}" class="text-xs font-semibold text-brand-700 hover:underline">
                            Ingin menulis surat di WKMail? Gunakan editor (opsional)
                        </a>
                    @endunless
                    <div class="flex items-center gap-2">
                        <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary">Batal</a>
                        <button type="submit" class="btn-primary">
                            {{ $isEdit ? ($isRevision ? 'Simpan & Kirim Ulang' : 'Simpan Perubahan') : 'Kirim ke Admin Rektorat' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection
