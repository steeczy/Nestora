<?php

namespace Tests\Feature;

use App\Support\KontakWhatsapp;
use App\Support\LokasiKost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian tombol WhatsApp Click-to-Chat pada landing page publik.
 */
class WhatsAppLandingTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        config(['services.kontak.public_phone' => null]);
        parent::tearDown();
    }

    public function test_tautan_terbentuk_dari_nomor_lokal_dengan_pesan_terenkode(): void
    {
        config(['services.kontak.public_phone' => '0812-3456-7890']);

        $tautan = KontakWhatsapp::tautan();

        $this->assertSame(
            'https://wa.me/6281234567890?text='.rawurlencode(KontakWhatsapp::PESAN_AWAL),
            $tautan
        );
        $this->assertStringContainsString('%3F', rawurlencode(KontakWhatsapp::PESAN_AWAL));
        $this->assertStringContainsString(
            'Halo%2C%20saya%20tertarik%20dengan%20kost%20Nestora',
            $tautan
        );
    }

    public function test_nomor_internasional_dan_format_8_dinormalisasi(): void
    {
        config(['services.kontak.public_phone' => '+62 812 3456 7890']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', KontakWhatsapp::tautan());

        config(['services.kontak.public_phone' => '81234567890']);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', KontakWhatsapp::tautan());
    }

    public function test_nomor_kosong_atau_tidak_valid_tidak_menghasilkan_tautan(): void
    {
        foreach ([null, '', '   ', '123', 'abc'] as $nilai) {
            config(['services.kontak.public_phone' => $nilai]);

            $this->assertNull(KontakWhatsapp::tautan(), 'Nilai: '.var_export($nilai, true));
            $this->assertNull(KontakWhatsapp::nomor());
        }
    }

    public function test_landing_menampilkan_tombol_whatsapp_bila_nomor_tersedia(): void
    {
        config(['services.kontak.public_phone' => '081234567890']);

        $response = $this->get(route('beranda'))->assertOk();

        $response->assertSee('Tanya Nestora');
        $response->assertSee('https://wa.me/6281234567890?text=', false);
        $response->assertSee('target="_blank"', false);
        $response->assertSee('rel="noopener noreferrer"', false);
        $response->assertSee('Jelajahi Kamar');
    }

    public function test_landing_tanpa_nomor_tidak_menghasilkan_tautan_rusak(): void
    {
        config(['services.kontak.public_phone' => null]);

        $response = $this->get(route('beranda'))->assertOk();

        $response->assertDontSee('Tanya Nestora');
        $response->assertDontSee('wa.me/', false);
        $response->assertDontSee('href="https://wa.me', false);
        $response->assertSee('Jelajahi Kamar');
    }

    public function test_floating_whatsapp_tampil_saat_nomor_tersedia(): void
    {
        config(['services.kontak.public_phone' => '081234567890']);

        $response = $this->get(route('beranda'))->assertOk();

        $response->assertSee('public-wa-float', false);
        $response->assertSee('Tanya Nestora');
        $response->assertSee('aria-label="Tanya Nestora melalui WhatsApp"', false);
    }

    public function test_floating_whatsapp_tidak_tampil_saat_nomor_kosong(): void
    {
        config(['services.kontak.public_phone' => null]);

        $response = $this->get(route('beranda'))->assertOk();

        $response->assertDontSee('public-wa-float', false);
        $response->assertDontSee('Tanya Nestora');
    }

    public function test_section_lokasi_memakai_alamat_terverifikasi_dan_embed_tanpa_api_key(): void
    {
        $response = $this->get(route('beranda'))->assertOk();

        $response->assertSee('id="lokasi"', false);
        $response->assertSee('Temukan Lokasi Nestora');
        $response->assertSee('Kost Putri Aditya');
        $response->assertSee('Prawiro Kuat', false);
        $response->assertSee('Condongcatur', false);
        $response->assertSee('Sleman', false);
        $response->assertDontSee('Madubronto', false);
        $response->assertDontSee('Surakarta', false);
        $response->assertSee('Lihat Rute di Google Maps');
        $response->assertSee('output=embed', false);
        $response->assertSee('rel="noopener noreferrer"', false);

        // KGMID tidak dipakai: embed harus berisi query alamat yang dapat di-resolve.
        $response->assertDontSee('/g/11rq4g3mpm', false);

        // Tidak ada kredensial Google di markup.
        $response->assertDontSee('AIza', false);
    }

    public function test_url_peta_dibentuk_dari_konfigurasi_lokasi(): void
    {
        $embed = LokasiKost::embed();
        $rute = LokasiKost::rute();

        $this->assertStringStartsWith('https://maps.google.com/maps?q=', $embed);
        $this->assertStringContainsString('output=embed', $embed);
        $this->assertStringContainsString('Prawiro+Kuat', $embed);
        $this->assertStringNotContainsString('Madubronto', $embed);

        $this->assertStringStartsWith('https://www.google.com/maps/dir/?api=1&destination=', $rute);
        $this->assertStringNotContainsString('-7.5645016', urldecode((string) $rute));

        $peta = (string) LokasiKost::peta();
        $this->assertStringStartsWith('https://maps.google.com/maps?', $peta);
        $this->assertStringContainsString('ftid=0x2e7a59ef052c69a7:0x11d97a3ef353ce67', $peta);

        config(['nestora.lokasi.alamat' => null]);
        $this->assertNull(LokasiKost::embed());
    }

    public function test_footer_menampilkan_telepon_dan_whatsapp_dari_satu_konfigurasi(): void
    {
        config(['services.kontak.public_phone' => '088980143719']);

        $response = $this->get(route('beranda'))->assertOk();

        // Format tampilan, bukan nomor mentah.
        $response->assertSee('+62 889-8014-3719');
        $response->assertDontSee('088980143719', false);

        // Tautan telepon memakai format internasional tanpa spasi.
        $response->assertSee('href="tel:+6288980143719"', false);

        // WhatsApp memakai nomor yang sama, tanpa + dan tanpa 0 awal.
        $response->assertSee('https://wa.me/6288980143719?text=', false);
        $response->assertDontSee('wa.me/0889', false);
        $response->assertDontSee('wa.me/+62', false);
    }

    public function test_footer_tetap_rapi_tanpa_nomor_telepon(): void
    {
        config(['services.kontak.public_phone' => null]);

        $response = $this->get(route('beranda'))->assertOk();

        $response->assertDontSee('href="tel:', false);
        $response->assertDontSee('wa.me/', false);
        $response->assertSee('Kontak');
        $response->assertSee('Prawiro Kuat', false);
        $response->assertSee('All rights reserved');
    }

    public function test_teaser_whatsapp_hanya_dirender_saat_nomor_tersedia(): void
    {
        config(['services.kontak.public_phone' => '081234567890']);
        $this->get(route('beranda'))
            ->assertOk()
            ->assertSee('data-wa-teaser', false)
            ->assertSee('Sedang mencari kamar?')
            ->assertSee('Ada yang ingin ditanyakan tentang ketersediaan kamar, harga, atau proses pemesanan?')
            ->assertSee('Mulai Percakapan')
            ->assertSee('Informasi kost &amp; pemesanan', false)
            ->assertSee('Terhubung melalui WhatsApp')
            ->assertSee('aria-label="Tutup bantuan WhatsApp"', false)
            ->assertSee('data-wa-close', false);

        config(['services.kontak.public_phone' => null]);
        $this->get(route('beranda'))
            ->assertOk()
            ->assertDontSee('data-wa-teaser', false)
            ->assertDontSee('Sedang mencari kamar?');
    }
}
