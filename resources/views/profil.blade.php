@extends('layouts.app', [
    'title' => 'Profil & Keamanan Akun',
    'subtitle' => 'Perbarui informasi identitas dan kata sandi akun Anda',
])

@section('content')
    <div class="mx-auto max-w-4xl grid grid-cols-1 gap-6 md:grid-cols-2">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Informasi Profil</h2>
            </div>
            <form method="POST" action="{{ route('profil.update') }}" class="card-body space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="form-label">Nama Lengkap</label>
                    <input type="text" name="nama" value="{{ old('nama', $user->nama) }}" required class="form-input">
                </div>

                <div>
                    <label class="form-label">NIP / Nomor Induk</label>
                    <input type="text" name="nip" value="{{ old('nip', $user->nip) }}" class="form-input">
                </div>

                <div>
                    <label class="form-label">Email</label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" required class="form-input">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="form-label">Peran</label>
                        <input type="text" disabled value="{{ $user->role?->nama_role }}" class="form-input bg-slate-100 text-slate-600">
                    </div>
                    <div>
                        <label class="form-label">Unit</label>
                        <input type="text" disabled value="{{ $user->unit?->nama_unit ?? '-' }}" class="form-input bg-slate-100 text-slate-600">
                    </div>
                </div>

                <button type="submit" class="btn-primary">Simpan Perubahan</button>
            </form>
        </div>

        @if($user->isPengirimInternal())
            <div class="card">
                <div class="card-header">
                    <h2 class="card-title">Tanda Tangan Surat</h2>
                </div>
                <form method="POST" action="{{ route('profil.signature.update') }}" enctype="multipart/form-data" class="card-body space-y-4">
                    @csrf
                    @method('PUT')
                    <p class="text-xs text-slate-600">
                        Unggah PNG atau JPG (maks. 2 MB). Gambar ini akan disimpan sebagai salinan pada surat saat dikirim dan digunakan di pratinjau, Word, serta cetak.
                    </p>
                    @if($user->path_tanda_tangan)
                        <div class="rounded-lg border border-slate-200 bg-white p-3">
                            <img src="{{ route('profil.signature.show') }}" alt="Tanda tangan profil"
                                 class="max-h-20 max-w-48 object-contain">
                        </div>
                    @endif
                    <div>
                        <label class="form-label">Pilih File Tanda Tangan</label>
                        <input type="file" name="tanda_tangan" accept=".png,.jpg,.jpeg,image/png,image/jpeg" required
                               class="block w-full rounded-lg border border-slate-300 bg-slate-50 p-1.5 text-xs text-slate-700 file:mr-2.5 file:rounded-md file:border-0 file:bg-brand-600 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-white hover:file:bg-brand-700">
                    </div>
                    <button type="submit" class="btn-primary">Simpan Tanda Tangan</button>
                </form>
            </div>
        @endif

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Ubah Password</h2>
            </div>
            <form method="POST" action="{{ route('profil.password') }}" class="card-body space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="form-label">Password Saat Ini</label>
                    <input type="password" name="password_lama" required class="form-input">
                </div>

                <div>
                    <label class="form-label">Password Baru (min. 8 karakter)</label>
                    <input type="password" name="password" required class="form-input">
                </div>

                <div>
                    <label class="form-label">Konfirmasi Password Baru</label>
                    <input type="password" name="password_confirmation" required class="form-input">
                </div>

                <button type="submit" class="btn-primary">Perbarui Password</button>
            </form>
        </div>
    </div>
@endsection
