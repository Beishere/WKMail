<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use App\Models\Role;
use App\Models\Unit;
use Database\Seeders\MasterSeeder;
use Database\Seeders\UpdateDemoAccountCredentialsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LoginAccountSelectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterSeeder::class);
    }

    public function test_login_page_has_separate_quick_access_accounts_for_lppm_lpm_and_pustik(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Ketua LPPM UKWK')
            ->assertSee('lppm@widyakarya.ac.id')
            ->assertSee('Ketua LPM UKWK')
            ->assertSee('lpm@widyakarya.ac.id')
            ->assertSee('Kepala PUSTIK UKWK')
            ->assertSee('pustik@widyakarya.ac.id')
            ->assertSee('password')
            ->assertSee('Admin Fakultas Teknik (FT)')
            ->assertSee('admin.ft@widyakarya.ac.id')
            ->assertSee('admin.feb@widyakarya.ac.id')
            ->assertSee('admin.fh@widyakarya.ac.id')
            ->assertSee('admin.fp@widyakarya.ac.id')
            ->assertDontSee('Alur:')
            ->assertDontSee('LPPM / LPM / PUSTIK UKWK');
    }

    public function test_pustik_quick_access_credentials_authenticate_the_pustik_account(): void
    {
        $pustik = Pengguna::where('email', 'pustik@widyakarya.ac.id')->firstOrFail();

        $this->post(route('login'), [
            'email' => 'pustik@widyakarya.ac.id',
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($pustik);
        $this->assertSame('PUSTIK - Pusat Teknologi Informasi dan Komunikasi', $pustik->unit->nama_unit);
    }

    public function test_external_partner_is_not_seeded_or_offered_as_a_login_account(): void
    {
        $this->assertDatabaseMissing('pengguna', ['email' => 'mitra@widyakarya.ac.id']);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('mitra@widyakarya.ac.id')
            ->assertDontSee('Mitra Kerjasama Nasional & Internasional');
    }

    public function test_alumni_account_is_not_seeded_or_offered_as_a_login_account(): void
    {
        $this->assertDatabaseMissing('pengguna', ['email' => 'alumni@widyakarya.ac.id']);

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('alumni@widyakarya.ac.id')
            ->assertDontSee('Pengurus Ikatan Alumni UKWK');
    }

    public function test_all_seeded_accounts_have_widyakarya_addresses_and_the_shared_password(): void
    {
        $credentials = [
            'admin@widyakarya.ac.id' => 'password',
            'rektor@widyakarya.ac.id' => 'password',
            'wr1ukwk@widyakarya.ac.id' => 'password',
            'wr2ukwk@widyakarya.ac.id' => 'password',
            'wr3ukwk@widyakarya.ac.id' => 'password',
            'baa@widyakarya.ac.id' => 'password',
            'bau@widyakarya.ac.id' => 'password',
            'bka@widyakarya.ac.id' => 'password',
            'lppm@widyakarya.ac.id' => 'password',
            'lpm@widyakarya.ac.id' => 'password',
            'pustik@widyakarya.ac.id' => 'password',
            'yayasan@widyakarya.ac.id' => 'password',
            'admin.ft@widyakarya.ac.id' => 'password',
            'admin.feb@widyakarya.ac.id' => 'password',
            'admin.fh@widyakarya.ac.id' => 'password',
            'admin.fp@widyakarya.ac.id' => 'password',
            'feb@widyakarya.ac.id' => 'password',
            'teknik@widyakarya.ac.id' => 'password',
            'fh@widyakarya.ac.id' => 'password',
            'pertanian@widyakarya.ac.id' => 'password',
            'hmjsi@widyakarya.ac.id' => 'password',
        ];

        foreach ($credentials as $email => $password) {
            $user = Pengguna::where('email', $email)->firstOrFail();
            $this->assertTrue(Hash::check($password, $user->password_hash), "Password uji gagal untuk {$email}.");
        }
    }

    public function test_legacy_demo_account_credentials_are_migrated(): void
    {
        $admin = Pengguna::where('email', 'admin@widyakarya.ac.id')->firstOrFail();
        $admin->email = 'admin@wkmail.ac.id';
        $admin->password_hash = 'admin123';
        $admin->save();
        $mitra = Pengguna::create([
            'nama' => 'Akun Mitra Demo Lama',
            'email' => 'mitra@wkmail.ac.id',
            'password_hash' => 'password',
            'id_role' => Role::where('kode_role', Role::PENGIRIM)->value('id_role'),
            'id_unit' => Unit::create([
                'nama_unit' => 'Unit Eksternal Lama',
                'jenis_unit' => 'eksternal',
            ])->id_unit,
            'status_aktif' => true,
        ]);
        $alumni = Pengguna::create([
            'nama' => 'Akun Alumni Demo Lama',
            'email' => 'alumni@wkmail.ac.id',
            'password_hash' => 'password',
            'id_role' => Role::where('kode_role', Role::PENGIRIM)->value('id_role'),
            'id_unit' => Unit::create([
                'nama_unit' => 'Ikatan Alumni UKWK Lama',
                'jenis_unit' => 'alumni',
            ])->id_unit,
            'status_aktif' => true,
        ]);

        $this->seed(UpdateDemoAccountCredentialsSeeder::class);

        $this->assertDatabaseHas('pengguna', [
            'id_pengguna' => $admin->id_pengguna,
            'email' => 'admin@widyakarya.ac.id',
        ]);
        $this->assertTrue(Hash::check('password', $admin->fresh()->password_hash));
        $this->assertDatabaseHas('pengguna', [
            'id_pengguna' => $mitra->id_pengguna,
            'status_aktif' => false,
        ]);
        $this->assertDatabaseHas('pengguna', [
            'id_pengguna' => $alumni->id_pengguna,
            'status_aktif' => false,
        ]);
        $this->post(route('login'), [
            'email' => 'mitra@wkmail.ac.id',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    }
}
