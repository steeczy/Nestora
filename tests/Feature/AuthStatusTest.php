<?php

namespace Tests\Feature;

use App\Enums\StatusUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pengujian audit penutupan Tahap 1.
 *
 * Fokus: perilaku akun berstatus menunggu_aktivasi, keseragaman pesan
 * kegagalan, regenerasi sesi, rate limit, dan logout.
 */
class AuthStatusTest extends TestCase
{
    use RefreshDatabase;

    private function aktif(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['status' => StatusUser::Aktif]);
    }

    private function belumAktif(array $attributes = []): User
    {
        return User::factory()->create($attributes + ['status' => StatusUser::MenungguAktivasi]);
    }

    /**
     * Ambil pesan error untuk satu field dari response yang baru dibuat.
     */
    private function pesanError(TestResponse $response, string $field = 'email'): ?string
    {
        $errors = $response->baseResponse->getSession()->get('errors');

        if ($errors instanceof ViewErrorBag) {
            return $errors->getBag('default')->first($field);
        }

        if ($errors instanceof MessageBag) {
            return $errors->first($field);
        }

        if (is_array($errors)) {
            $pesan = $errors[$field] ?? null;

            return is_array($pesan) ? ($pesan[0] ?? null) : $pesan;
        }

        return null;
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->from('/login')->post('/login', [
            'email' => $email,
            'password' => $password,
        ]);
    }

    // --- Akun aktif dapat login -------------------------------------------

    public function test_pengelola_aktif_dapat_login(): void
    {
        $user = User::factory()->pengelola()->create([
            'email' => 'pengelola@nestora.test',
            'status' => StatusUser::Aktif,
        ]);

        $this->login('pengelola@nestora.test', 'password')
            ->assertRedirect(route('pengelola.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_penghuni_aktif_dapat_login(): void
    {
        $user = $this->aktif(['email' => 'penghuni@nestora.test']);

        $this->login('penghuni@nestora.test', 'password')
            ->assertRedirect(route('penghuni.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    // --- Akun belum aktif ditolak -----------------------------------------

    public function test_penghuni_menunggu_aktivasi_tidak_dapat_login(): void
    {
        $this->belumAktif(['email' => 'calon@nestora.test']);

        $this->login('calon@nestora.test', 'password')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_pengelola_menunggu_aktivasi_tidak_dapat_login(): void
    {
        User::factory()->pengelola()->create([
            'email' => 'pengelola-baru@nestora.test',
            'status' => StatusUser::MenungguAktivasi,
        ]);

        $this->login('pengelola-baru@nestora.test', 'password')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_pesan_akun_nonaktif_identik_dengan_pesan_password_salah(): void
    {
        $this->belumAktif(['email' => 'nonaktif@nestora.test']);
        $this->aktif(['email' => 'aktif@nestora.test']);

        $responseNonaktif = $this->login('nonaktif@nestora.test', 'password');
        $responseNonaktif->assertSessionHasErrors([
            'email' => 'Email atau kata sandi tidak sesuai.',
        ]);

        $responseSalah = $this->login('aktif@nestora.test', 'kata-sandi-salah');
        $responseSalah->assertSessionHasErrors([
            'email' => 'Email atau kata sandi tidak sesuai.',
        ]);

        $this->assertSame(
            $this->pesanError($responseSalah),
            $this->pesanError($responseNonaktif)
        );
    }

    public function test_login_gagal_tidak_menyisakan_sesi(): void
    {
        $this->belumAktif(['email' => 'nonaktif@nestora.test']);
        $this->aktif(['email' => 'aktif@nestora.test']);

        $this->login('nonaktif@nestora.test', 'password');
        $this->assertGuest();

        $this->login('aktif@nestora.test', 'salah');
        $this->assertGuest();

        $this->login('tidak-ada@nestora.test', 'password');
        $this->assertGuest();
    }

    // --- Sesi ------------------------------------------------------------

    public function test_sesi_diregenerasi_setelah_login_berhasil(): void
    {
        $this->aktif(['email' => 'regenerasi@nestora.test']);

        $this->get('/login');
        $sebelum = session()->getId();

        $this->login('regenerasi@nestora.test', 'password');

        $this->assertNotSame($sebelum, session()->getId());
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $user = $this->aktif();

        $this->actingAs($user)->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get('/pengelola/dashboard')->assertRedirect(route('login'));
    }

    // --- Rate limit ------------------------------------------------------

    public function test_percobaan_login_keenam_diblokir_rate_limit(): void
    {
        $this->aktif(['email' => 'limit@nestora.test']);

        for ($i = 1; $i <= 5; $i++) {
            $this->login('limit@nestora.test', 'salah')->assertSessionHasErrors('email');
        }

        $response = $this->login('limit@nestora.test', 'password');
        $response->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertStringContainsString(
            'Terlalu banyak percobaan masuk',
            (string) $this->pesanError($response)
        );
    }

    public function test_akun_nonaktif_ikut_menghitung_rate_limit(): void
    {
        $this->belumAktif(['email' => 'nonaktif-limit@nestora.test']);

        for ($i = 1; $i <= 5; $i++) {
            $this->login('nonaktif-limit@nestora.test', 'password')->assertSessionHasErrors('email');
        }

        $response = $this->login('nonaktif-limit@nestora.test', 'password');
        $response->assertSessionHasErrors('email');

        $this->assertStringContainsString(
            'Terlalu banyak percobaan masuk',
            (string) $this->pesanError($response)
        );
    }
}
