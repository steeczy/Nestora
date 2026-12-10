<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Models\User;
use Database\Seeders\PengelolaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian Tahap 1: autentikasi dan pembatasan hak akses (FR-01, §5.1.2.3).
 */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function pengelola(array $attributes = []): User
    {
        return User::factory()->pengelola()->create($attributes);
    }

    private function penghuni(array $attributes = []): User
    {
        return User::factory()->create($attributes);
    }

    public function test_halaman_login_dapat_dibuka(): void
    {
        $this->get('/login')->assertOk()->assertSee('Masuk ke Nestora');
    }

    public function test_pengelola_dapat_login_dan_diarahkan_ke_dashboard(): void
    {
        $user = $this->pengelola(['email' => 'pengelola@nestora.test']);

        $response = $this->post('/login', [
            'email' => 'pengelola@nestora.test',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('pengelola.dashboard'));
        $this->assertAuthenticatedAs($user);
    }

    public function test_penghuni_diarahkan_ke_portal_setelah_login(): void
    {
        $this->penghuni(['email' => 'penghuni@nestora.test']);

        $this->post('/login', [
            'email' => 'penghuni@nestora.test',
            'password' => 'password',
        ])->assertRedirect(route('penghuni.dashboard'));
    }

    public function test_pengguna_login_yang_membuka_login_diarahkan_sesuai_role(): void
    {
        $penghuni = $this->penghuni();
        $pengelola = $this->pengelola(['email' => 'p2@nestora.test']);

        $this->actingAs($penghuni)->get('/login')->assertRedirect(route('penghuni.dashboard'));
        $this->actingAs($pengelola)->get('/login')->assertRedirect(route('pengelola.dashboard'));
    }

    public function test_guest_tetap_dapat_membuka_login(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_penghuni_dapat_membuka_portal_dan_tidak_melihat_data_penghuni_lain(): void
    {
        $penghuni = $this->penghuni(['name' => 'Huni Satu']);
        $this->penghuni(['name' => 'Huni Lain', 'email' => 'lain@nestora.test']);

        $this->actingAs($penghuni)->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertSee('Huni Satu')
            ->assertDontSee('Huni Lain');
    }

    public function test_pengelola_tidak_dapat_membuka_portal_penghuni(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('penghuni.dashboard'))
            ->assertForbidden();
    }

    public function test_guest_diarahkan_ke_login_saat_membuka_portal_penghuni(): void
    {
        $this->get(route('penghuni.dashboard'))->assertRedirect(route('login'));
    }

    public function test_login_gagal_dengan_pesan_umum_tanpa_membocorkan_detail(): void
    {
        $this->pengelola(['email' => 'pengelola@nestora.test']);

        $response = $this->from('/login')->post('/login', [
            'email' => 'pengelola@nestora.test',
            'password' => 'kata-sandi-salah',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'email' => 'Email atau kata sandi tidak sesuai.',
        ]);
        $this->assertGuest();
    }

    public function test_login_menolak_email_yang_tidak_terdaftar(): void
    {
        $this->from('/login')->post('/login', [
            'email' => 'tidak-ada@nestora.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_email_dan_kata_sandi_wajib_diisi(): void
    {
        $this->from('/login')->post('/login', [])
            ->assertSessionHasErrors(['email', 'password']);
    }

    public function test_email_harus_berformat_valid(): void
    {
        $this->from('/login')->post('/login', [
            'email' => 'bukan-email',
            'password' => 'password',
        ])->assertSessionHasErrors('email');
    }

    public function test_tamu_diarahkan_ke_login_saat_membuka_halaman_pengelola(): void
    {
        $this->get('/pengelola/dashboard')->assertRedirect(route('login'));
    }

    public function test_penghuni_mendapat_403_saat_membuka_halaman_pengelola(): void
    {
        $user = $this->penghuni();

        $this->actingAs($user)->get('/pengelola/dashboard')->assertForbidden();
    }

    public function test_pengelola_dapat_membuka_dashboard(): void
    {
        $user = $this->pengelola();

        $this->actingAs($user)->get('/pengelola/dashboard')
            ->assertOk()
            ->assertSee('Dashboard');
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = $this->pengelola();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get('/pengelola/dashboard')->assertRedirect(route('login'));
    }

    public function test_password_tersimpan_sebagai_hash(): void
    {
        $user = $this->pengelola(['email' => 'hash@nestora.test']);

        $raw = $user->getRawOriginal('password');

        $this->assertNotSame('password', $raw);
        $this->assertTrue(Hash::check('password', $raw));
    }

    public function test_beranda_publik_dapat_diakses_tanpa_login(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_user_default_adalah_penghuni_aktif(): void
    {
        $user = $this->penghuni();

        $this->assertSame(Role::Penghuni, $user->role);
        $this->assertSame(StatusUser::Aktif, $user->status);
        $this->assertTrue($user->isPenghuni());
        $this->assertFalse($user->isPengelola());
    }

    public function test_pengelola_seeder_idempoten(): void
    {
        $this->seed(PengelolaSeeder::class);
        $this->seed(PengelolaSeeder::class);

        $this->assertSame(1, User::where('role', Role::Pengelola)->count());
    }
}
