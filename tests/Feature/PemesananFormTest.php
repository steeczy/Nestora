<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian halaman formulir pemesanan publik dan halaman konfirmasi (NST-004).
 */
class PemesananFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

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

    /**
     * @param  array<string, mixed>  $baris
     * @return array<string, mixed>
     */
    private function detail(Kamar $kamar, array $baris = []): array
    {
        return array_merge([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-10',
            'tgl_checkout' => '2027-01-10',
        ], $baris);
    }

    /**
     * @param  array<string, mixed>  $timpa
     * @param  array<int, array<string, mixed>>  $details
     * @return array<string, mixed>
     */
    private function payload(array $timpa = [], array $details = []): array
    {
        return array_merge([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ], $timpa, ['details' => $details]);
    }

    public function test_halaman_formulir_dapat_dibuka_tanpa_login(): void
    {
        $kamar = $this->buatKamar();

        $this->get(route('pemesanan.create', $kamar))
            ->assertOk()
            ->assertSee('Rincian Kamar')
            ->assertSee('Nama pemesan')
            ->assertSee('Jenis sewa')
            ->assertSee('Tanggal check-in')
            ->assertSee('Tanggal check-out')
            ->assertSee('name="_token"', false)
            ->assertSee('details[0][id_kamar]', false);

        $this->assertGuest();
    }

    public function test_kamar_yang_dipilih_tampil_dengan_benar(): void
    {
        $kamar = $this->buatKamar([
            'no_kamar' => '205',
            'tipe' => 'VIP Balkon',
            'fasilitas' => 'AC, kamar mandi dalam',
            'kapasitas' => 2,
        ]);

        $this->get(route('pemesanan.create', $kamar))
            ->assertOk()
            ->assertSee('Kamar 205')
            ->assertSee('VIP Balkon')
            ->assertSee('AC, kamar mandi dalam')
            ->assertSee('2 orang')
            ->assertSee('value="'.$kamar->getKey().'" selected', false);
    }

    public function test_detail_kamar_lain_tersedia_sebagai_pilihan_tambahan(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102', 'tipe' => 'Deluxe']);
        $kamarTerisi = $this->buatKamar(['no_kamar' => '103'], StatusKamar::Terisi);
        $kamarDipesan = $this->buatKamar(['no_kamar' => '104'], StatusKamar::Dipesan);

        $this->get(route('pemesanan.create', $kamarA))
            ->assertOk()
            ->assertSee('Kamar 101')
            ->assertSee('Kamar 102')
            ->assertSee('Kamar 104')
            ->assertDontSee('Kamar 103')
            ->assertSee('+ Tambah Kamar');
    }

    public function test_kamar_terisi_pada_url_ditolak_dengan_flash_error(): void
    {
        $kamar = $this->buatKamar([], StatusKamar::Terisi);

        $this->get(route('pemesanan.create', $kamar))
            ->assertRedirect(route('beranda'))
            ->assertSessionHas('error', 'Kamar 101 sedang terisi dan tidak dapat dipesan.');
    }

    /**
     * Ambil peta tarif dari atribut data-tarif pada halaman formulir.
     *
     * @return array<string, array<string, array{label: string, harga: string}>>
     */
    private function tarifDariHalaman(string $html): array
    {
        $this->assertSame(1, preg_match('/data-tarif="([^"]*)"/', $html, $m), 'data-tarif tidak ditemukan.');

        return json_decode(html_entity_decode($m[1], ENT_QUOTES), true) ?? [];
    }

    public function test_tarif_null_tidak_ditawarkan_sebagai_pilihan(): void
    {
        $kamar = $this->buatKamar([
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => 1500000,
        ]);

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();
        $tarif = $this->tarifDariHalaman($html)[$kamar->getKey()] ?? [];

        $this->assertSame(['bulanan'], array_keys($tarif));
        $this->assertSame('Bulanan', $tarif['bulanan']['label']);
    }

    public function test_tarif_nol_dan_negatif_tidak_ditawarkan(): void
    {
        $kamar = $this->buatKamar([
            'harga_harian' => 0,
            'harga_mingguan' => -600000,
            'harga_bulanan' => 1500000,
        ]);

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();
        $tarif = $this->tarifDariHalaman($html)[$kamar->getKey()] ?? [];

        $this->assertSame(['bulanan'], array_keys($tarif));
    }

    public function test_formulir_tidak_memuat_input_harga_dari_pengguna(): void
    {
        $kamar = $this->buatKamar();

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();

        foreach (['harga_satuan', 'subtotal', 'total_harga', 'jumlah_periode', 'status_pemesanan', 'status_sewa', 'id_user', 'tgl_pemesanan'] as $terlarang) {
            $this->assertStringNotContainsString('name="'.$terlarang.'"', $html, "Form tidak boleh punya input {$terlarang}.");
            $this->assertStringNotContainsString("[{$terlarang}]", $html, "Baris detail tidak boleh punya input {$terlarang}.");
        }
    }

    public function test_badge_tersedia_diganti_keterangan_netral(): void
    {
        $kamar = $this->buatKamar();

        $this->get(route('pemesanan.create', $kamar))
            ->assertOk()
            ->assertSee('Ketersediaan kamar akan diperiksa berdasarkan tanggal sewa yang dipilih.')
            ->assertDontSee('>Tersedia<', false);
    }

    public function test_validasi_gagal_mempertahankan_seluruh_baris_detail(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $this->from(route('pemesanan.create', $kamarA))
            ->followingRedirects()
            ->post(route('pemesanan.store'), $this->payload([
                'nama_pemesan' => 'Nama Lama',
                'email_pemesan' => 'bukan-email',
            ], [
                $this->detail($kamarA, ['jenis_sewa' => JenisSewa::Bulanan->value]),
                $this->detail($kamarB, [
                    'jenis_sewa' => JenisSewa::Harian->value,
                    'tgl_checkin' => '2026-12-20',
                    'tgl_checkout' => '2026-12-23',
                ]),
            ]))
            ->assertOk()
            ->assertSee('Format email pemesan tidak valid.')
            ->assertSee('value="Nama Lama"', false)
            ->assertSee('value="081234567890"', false)
            ->assertSee('details[1][id_kamar]', false)
            ->assertSee('details[1][tgl_checkin]', false)
            ->assertSee('value="2026-12-20"', false)
            ->assertSee('value="2026-12-23"', false)
            ->assertSee('selected', false);
    }

    public function test_kegagalan_bisnis_menampilkan_pesan_di_formulir(): void
    {
        $kamar = $this->buatKamar(['harga_harian' => null, 'harga_mingguan' => null, 'harga_bulanan' => null]);

        $this->from(route('pemesanan.create', $kamar))
            ->followingRedirects()
            ->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertOk()
            ->assertSee('Tarif Bulanan tidak tersedia untuk kamar 101.');
    }

    public function test_pengajuan_berhasil_menampilkan_halaman_konfirmasi(): void
    {
        $kamar = $this->buatKamar();

        $response = $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]));

        $pemesanan = Pemesanan::firstOrFail();

        $response->assertRedirect(route('pemesanan.konfirmasi', $pemesanan));

        $this->get(route('pemesanan.konfirmasi', $pemesanan))
            ->assertOk()
            ->assertSee('#'.$pemesanan->getKey())
            ->assertSee('Nama pemesan')
            ->assertSee('Calon Penghuni')
            ->assertSee('calon@nestora.test')
            ->assertSee('081234567890')
            ->assertSee('Kamar 101')
            ->assertSee('Bulanan')
            ->assertSee('Menunggu')
            ->assertSee('1.500.000');
    }

    public function test_konfirmasi_menampilkan_semua_detail_kamar(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101', 'harga_bulanan' => 1500000]);
        $kamarB = $this->buatKamar(['no_kamar' => '102', 'harga_harian' => 200000]);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA),
            $this->detail($kamarB, [
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-20',
                'tgl_checkout' => '2026-12-23',
            ]),
        ]));

        $pemesanan = Pemesanan::firstOrFail();

        $this->get(route('pemesanan.konfirmasi', $pemesanan))
            ->assertOk()
            ->assertSee('Kamar 101')
            ->assertSee('Kamar 102')
            ->assertSee('Bulanan')
            ->assertSee('Harian')
            ->assertSee('1.500.000')
            ->assertSee('600.000')
            ->assertSee('2.100.000');
    }

    public function test_halaman_konfirmasi_tidak_dapat_dibuka_tanpa_sesi(): void
    {
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]));
        $pemesanan = Pemesanan::firstOrFail();

        // Sesi baru (mis. orang lain menebak nomor urut).
        $this->flushSession();

        $this->get(route('pemesanan.konfirmasi', $pemesanan))->assertNotFound();
    }

    public function test_halaman_konfirmasi_menampilkan_data_tersimpan_bukan_input(): void
    {
        $kamar = $this->buatKamar(['harga_bulanan' => 1500000]);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamar, ['harga_satuan' => 1, 'subtotal' => 1, 'jumlah_periode' => 99]),
        ]));

        $detail = DetailPemesanan::firstOrFail();

        $this->assertSame('1500000.00', $detail->subtotal);

        $this->get(route('pemesanan.konfirmasi', Pemesanan::firstOrFail()))
            ->assertOk()
            ->assertSee('1.500.000')
            ->assertDontSee('1,00');
    }

    public function test_landing_page_tombol_pesan_mengarah_ke_kamar_yang_benar(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $html = $this->get(route('beranda'))->assertOk()->getContent();

        $this->assertStringContainsString('href="'.route('pemesanan.create', $kamarA).'"', $html);
        $this->assertStringContainsString('href="'.route('pemesanan.create', $kamarB).'"', $html);
        $this->assertStringContainsString('Ajukan pemesanan kamar 101', $html);
        $this->assertStringContainsString('Ajukan pemesanan kamar 102', $html);
    }

    public function test_route_formulir_dan_konfirmasi_publik_tanpa_middleware_auth(): void
    {
        foreach (['pemesanan.create', 'pemesanan.konfirmasi'] as $nama) {
            $route = app('router')->getRoutes()->getByName($nama);
            $this->assertNotNull($route, "Route {$nama} tidak terdaftar.");
            $this->assertContains('GET', $route->methods());
            $this->assertNotContains('auth', $route->gatherMiddleware());
        }
    }

    public function test_status_pemesanan_tetap_menunggu_dan_kamar_tidak_berubah_setelah_form_dikirim(): void
    {
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]));
        $this->get(route('pemesanan.konfirmasi', Pemesanan::firstOrFail()))->assertOk();

        $this->assertSame(StatusPemesanan::Menunggu, Pemesanan::firstOrFail()->status_pemesanan);
        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }
}
