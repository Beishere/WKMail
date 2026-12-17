<?php

namespace Database\Seeders;

use App\Models\Pengguna;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class UpdateDemoAccountCredentialsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo credentials can only be updated in local or testing environments.');
        }

        $accounts = [
            ['admin@widyakarya.ac.id', ['admin@wkmail.ac.id'], 'password'],
            ['rektor@widyakarya.ac.id', ['rektor@wkmail.ac.id'], 'password'],
            ['wr1ukwk@widyakarya.ac.id', ['wr1@wkmail.ac.id'], 'password'],
            ['wr2ukwk@widyakarya.ac.id', ['wr2@wkmail.ac.id'], 'password'],
            ['wr3ukwk@widyakarya.ac.id', ['wr3@wkmail.ac.id'], 'password'],
            ['baa@widyakarya.ac.id', ['baa@wkmail.ac.id'], 'password'],
            ['bau@widyakarya.ac.id', ['bau@wkmail.ac.id'], 'password'],
            ['bka@widyakarya.ac.id', ['bka@wkmail.ac.id'], 'password'],
            ['lppm@widyakarya.ac.id', ['lppm@wkmail.ac.id'], 'password'],
            ['lpm@widyakarya.ac.id', ['lpm@wkmail.ac.id'], 'password'],
            ['pustik@widyakarya.ac.id', ['pustik@wkmail.ac.id'], 'password'],
            ['yayasan@widyakarya.ac.id', ['yayasan@wkmail.ac.id'], 'password'],
            ['feb@widyakarya.ac.id', ['feb@wkmail.ac.id'], 'password'],
            ['teknik@widyakarya.ac.id', ['teknik@wkmail.ac.id'], 'password'],
            ['fh@widyakarya.ac.id', ['fh@wkmail.ac.id'], 'password'],
            ['pertanian@widyakarya.ac.id', ['pertanian@wkmail.ac.id'], 'password'],
            ['hmjsi@widyakarya.ac.id', ['hmjsi@wkmail.ac.id'], 'password'],
        ];

        DB::transaction(function () use ($accounts) {
            foreach ($accounts as [$email, $legacyEmails, $password]) {
                $legacyUsers = Pengguna::whereIn('email', $legacyEmails)->get();
                if ($legacyUsers->count() > 1) {
                    throw new RuntimeException("Multiple legacy demo accounts found for: {$email}");
                }

                $user = $legacyUsers->first() ?? Pengguna::where('email', $email)->first();

                if (! $user) {
                    throw new RuntimeException("Demo account not found: {$email}");
                }

                if (Pengguna::where('email', $email)->where('id_pengguna', '!=', $user->id_pengguna)->exists()) {
                    throw new RuntimeException("The new demo email is already assigned: {$email}");
                }

                $user->email = $email;
                $user->password_hash = $password;
                $user->save();
            }

            Pengguna::whereIn('email', [
                'mitra@widyakarya.ac.id',
                'mitra@wkmail.ac.id',
                'mitra@institusi.co.id',
                'alumni@widyakarya.ac.id',
                'alumni@wkmail.ac.id',
            ])->update(['status_aktif' => false]);
        });
    }
}
