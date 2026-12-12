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

        <div class="card"
             x-data="{
                kodePengirim: @js(old('kode_pengirim_surat', $surat->kode_pengirim_surat ?? $kodePengirimDefault)),
                kodeBidang: @js(old('kode_bidang', $surat->kode_bidang ?? '')),
                nomorBerikutnya: @js($nomorBerikutnya),
                nomorSaatIni: @js($komponenNomorSaatIni),
                bulan: @js($bulanNomor),
                tahun: @js($tahunNomor),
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
                    <p class="mt-1 text-xs text-slate-500">Buat surat di perangkat Anda, unggah ke Drive, lalu masukkan tautannya di sini.</p>
                </div>
                <a href="{{ $isEdit ? route('surat.show', $surat) : route('surat.index') }}" class="btn-secondary btn-sm">Kembali</a>
            </div>

            <form method="POST" action="{{ $isEdit ? route('surat.update', $surat) : route('surat.store') }}" class="card-body space-y-4">
                @csrf
                @if($isEdit)
                    @method('PUT')
                @endif

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="kode_pengirim_surat" class="form-label">Pengirim <span class="text-rose-600">*</span></label>
                        <select id="kode_pengirim_surat" name="kode_pengirim_surat" x-model="kodePengirim" required class="form-input">
                            @foreach($kodePengirimOptions as $kode => $nama)
                                <option value="{{ $kode }}">{{ $nama }} ({{ $kode }})</option>
                            @endforeach
                        </select>
                        @error('kode_pengirim_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="kode_bidang" class="form-label">Kode Bidang <span class="text-rose-600">*</span></label>
                        <select id="kode_bidang" name="kode_bidang" x-model="kodeBidang" required class="form-input">
                            <option value="">Pilih kode bidang</option>
                            @foreach($kodeBidangPilihan as $bidang)
                                <option value="{{ $bidang->kode_bidang }}">{{ $bidang->kode_bidang }} — {{ $bidang->nama_bidang }}</option>
                            @endforeach
                        </select>
                        @error('kode_bidang') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
                    </div>
                    <div class="sm:col-span-2">
                        <label for="nomor_surat" class="form-label">Nomor Surat Otomatis</label>
                        <input id="nomor_surat" x-ref="nomor" :value="nomorPreview" disabled class="form-input bg-slate-100 font-mono disabled:cursor-not-allowed disabled:opacity-100">
                        <p class="mt-1 text-[11px] text-slate-500">Urutan per kode pengirim dan tahun; Admin Rektorat dapat memperbarui Kode Bidang saat validasi.</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="tanggal_surat" class="form-label">Tanggal Surat <span class="text-rose-600">*</span></label>
                        <input id="tanggal_surat" type="date" name="tanggal_surat"
                               value="{{ old('tanggal_surat', $surat->tanggal_surat?->format('Y-m-d') ?? now()->toDateString()) }}"
                               required class="form-input">
                        @error('tanggal_surat') <p class="mt-1 text-xs text-rose-700">{{ $message }}</p> @enderror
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

                @if($errors->has('kode_pengirim_surat') || $errors->has('kode_bidang') || $errors->has('perihal') || $errors->has('tanggal_surat') || $errors->has('tautan_dokumen'))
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
