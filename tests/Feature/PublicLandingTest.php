<?php

namespace Tests\Feature;

use App\Enums\StatusKamar;
use App\Models\Kamar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pengujian landing page publik Nestora, filter kamar, tombol placeholder, dan kompatibilitas login.
 */
class PublicLandingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatKamar(array $atribut = [], StatusKamar $status = StatusKamar::Kosong): Kamar
    {
        $kamar = new Kamar(array_merge([
            'no_kamar' => '101',
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ], $atribut));

        $kamar->status_kamar = $status;
        $kamar->save();

        return $kamar;
    }

    public function test_beranda_publik_dapat_diakses_tanpa_login_dan_berstruktur_html_valid(): void
    {
        $response = $this->get(route('beranda'));

        $response->assertOk();

        $html = $response->getContent();
        $this->assertSame(1, substr_count($html, '<body'));
        $this->assertStringContainsString('class="nestora-public"', $html);
        $this->assertStringContainsString('public-navbar', $html);
        $this->assertStringContainsString('public-hero', $html);
        $this->assertStringContainsString('public-about', $html);
        $this->assertStringContainsString('public-rooms', $html);
        $this->assertStringContainsString('public-steps', $html);
        $this->assertStringContainsString('public-faq', $html);
        $this->assertStringContainsString('public-footer', $html);
        $this->assertStringContainsString('M36.2 18.2V10.8', $html);
        $this->assertStringContainsString('M18.2 35.5V25', $html);
        $this->assertStringContainsString('public-closing-mark', $html);
        $this->assertSame(3, substr_count($html, 'pathLength="1"'));
        $this->assertStringContainsString('public-brand-stroke', $html);
        $this->assertStringContainsString('NESTORA', $html);
        $this->assertStringContainsString('Belum ada kamar tersedia.', $html);

        if (preg_match('/<nav\b[^>]*id="publicNavbar"[^>]*>(.*?)<\/nav>/s', $html, $navMatch) === 1) {
            $this->assertStringNotContainsString('NESTORA', $navMatch[1]);
        } else {
            $this->fail('Navbar publik tidak ditemukan.');
        }
    }

    public function test_beranda_hanya_menampilkan_kamar_kosong_dan_tombol_pesan_aktif_menuju_formulir(): void
    {
        $this->buatKamar(['no_kamar' => '101', 'harga_harian' => null, 'harga_mingguan' => null, 'harga_bulanan' => 1500000], StatusKamar::Kosong);
        $this->buatKamar(['no_kamar' => '102'], StatusKamar::Dipesan);
        $this->buatKamar(['no_kamar' => '103'], StatusKamar::Terisi);

        $response = $this->get(route('beranda'));

        $response->assertOk()
            ->assertSee('Kamar 101')
            ->assertDontSee('Kamar 102')
            ->assertDontSee('Kamar 103')
            ->assertDontSee('Rp0')
            ->assertDontSee("Rp\u{00A0}0");

        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<button[^>]+disabled[^>]*>\s*Lihat Semua Kamar/s', $html);

        // Tombol pesan per kamar kini aktif dan mengarah ke formulir kamar tersebut.
        $kamar101 = Kamar::where('no_kamar', '101')->firstOrFail();
        $this->assertStringContainsString('href="'.route('pemesanan.create', $kamar101).'"', $html);
        $this->assertStringContainsString('Ajukan pemesanan kamar 101', $html);
        $this->assertDoesNotMatchRegularExpression('/public-room-action[^>]*disabled/', $html);
    }

    public function test_filter_pencarian_periode_dan_tipe_bekerja_sesuai_tarif_database(): void
    {
        $this->buatKamar([
            'no_kamar' => '201',
            'tipe' => 'Ekonomi',
            'harga_harian' => 90000,
            'harga_mingguan' => null,
            'harga_bulanan' => 1200000,
        ]);

        $this->buatKamar([
            'no_kamar' => '202',
            'tipe' => 'Deluxe',
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => 2000000,
        ]);

        $this->get(route('beranda', ['periode' => 'harian']))
            ->assertOk()
            ->assertSee('Kamar 201')
            ->assertDontSee('Kamar 202');

        $this->get(route('beranda', ['periode' => 'bulanan', 'tipe' => 'Deluxe']))
            ->assertOk()
            ->assertSee('Kamar 202')
            ->assertDontSee('Kamar 201');
    }

    public function test_beranda_aman_saat_tabel_kamar_belum_tersedia(): void
    {
        Schema::dropIfExists('kamar');

        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee('Belum ada kamar tersedia.');
    }

    public function test_navbar_publik_menampilkan_login_untuk_tamu(): void
    {
        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee(route('login'), false)
            ->assertDontSee(route('penghuni.dashboard'), false)
            ->assertDontSee(route('pengelola.dashboard'), false)
            ->assertDontSee('Keluar');
    }

    public function test_navbar_dan_footer_publik_menampilkan_portal_penghuni(): void
    {
        $penghuni = User::factory()->create();

        $this->actingAs($penghuni)->get(route('beranda'))
            ->assertOk()
            ->assertSee('Portal Penghuni')
            ->assertSee(route('penghuni.dashboard'), false)
            ->assertSee('Keluar')
            ->assertDontSee('Dashboard Pengelola')
            ->assertDontSee(route('pengelola.dashboard'), false);
    }

    public function test_navbar_dan_footer_publik_menampilkan_dashboard_untuk_pengelola(): void
    {
        $pengelola = User::factory()->pengelola()->create();

        $this->actingAs($pengelola)->get(route('beranda'))
            ->assertOk()
            ->assertSee('Dashboard Pengelola')
            ->assertSee(route('pengelola.dashboard'), false)
            ->assertSee('Keluar')
            ->assertDontSee('Portal Penghuni')
            ->assertDontSee(route('penghuni.dashboard'), false);
    }

    public function test_halaman_login_punya_judul_dan_struktur_body_tunggal_serta_autentikasi_tetap_normal(): void
    {
        $loginResponse = $this->get(route('login'));

        $loginResponse->assertOk()
            ->assertSee('Masuk ke Nestora');

        $html = $loginResponse->getContent();
        $this->assertSame(1, substr_count($html, '<body'));
        $this->assertStringContainsString('<title>Masuk — Nestora</title>', $html);

        $user = User::factory()->pengelola()->create([
            'email' => 'qc-pengelola@nestora.test',
        ]);

        $this->post(route('login'), [
            'email' => 'qc-pengelola@nestora.test',
            'password' => 'password',
        ])->assertRedirect(route('pengelola.dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }
}
