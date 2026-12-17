<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfilController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profil', ['user' => $request->user()->load('role', 'unit')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'nip' => ['nullable', 'string', 'max:50'],
            'email' => ['required', 'email', 'max:150', Rule::unique('pengguna', 'email')->ignore($user->id_pengguna, 'id_pengguna')],
        ]);

        $user->update($data);

        return back()->with('success', 'Profil berhasil diperbarui.');
    }

    public function password(Request $request): RedirectResponse
    {
        $request->validate([
            'password_lama' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['password_lama' => 'password lama', 'password' => 'password baru']);

        $request->user()->update(['password_hash' => $request->password]);

        return back()->with('success', 'Password berhasil diubah.');
    }

    public function updateSignature(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->isPengirimInternal(), 403, 'Tanda tangan hanya tersedia untuk pengirim internal.');

        $data = $request->validate([
            'tanda_tangan' => ['required', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
        ]);

        $previousPath = $user->path_tanda_tangan;
        $newPath = $data['tanda_tangan']->store("tanda-tangan/pengguna/{$user->id_pengguna}", 'local');
        $user->update(['path_tanda_tangan' => $newPath]);

        if ($previousPath && $previousPath !== $newPath) {
            Storage::disk('local')->delete($previousPath);
        }

        return back()->with('success', 'Tanda tangan profil berhasil diperbarui.');
    }

    public function signature(Request $request): StreamedResponse
    {
        $path = $request->user()->path_tanda_tangan;
        abort_unless($path && Storage::disk('local')->exists($path), 404, 'Tanda tangan belum diunggah.');

        return Storage::disk('local')->response($path, headers: [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
