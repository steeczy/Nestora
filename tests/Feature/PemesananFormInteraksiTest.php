<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Http\Requests\StorePemesananRequest;
use App\Models\Kamar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian interaksi formulir pemesanan publik (NST-004).
 *
 * Perilaku tombol Tambah/Hapus baris berjalan di browser. Yang diuji di sini
 * adalah kontrak yang dapat diverifikasi dari HTML dan skrip yang dikirim ke
 * browser: indeks baris, batas maksimal, dan keterkaitan tombol dengan batas.
 * Interaksi DOM sesungguhnya belum tercakup PHPUnit.
 */
class PemesananFormInteraksiTest extends TestCase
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
     * @param  array<int, array<string, mixed>>  $details
     * @return array<string, mixed>
     */
    private function payload(array $details): array
    {
        return [
            'nama_pemesan' => 'Calon',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
            'details' => $details,
        ];
    }

    public function test_baris_hasil_old_input_mempertahankan_indeks_aslinya(): void
    {
        $kamar = $this->buatKamar();
        $lain = $this->buatKamar(['no_kamar' => '102']);

        $details = [
            ['id_kamar' => $kamar->getKey(), 'jenis_sewa' => JenisSewa::Bulanan->value, 'tgl_checkin' => '2026-12-10', 'tgl_checkout' => '2027-01-10'],
            ['id_kamar' => $lain->getKey(), 'jenis_sewa' => JenisSewa::Bulanan->value, 'tgl_checkin' => '2026-12-11', 'tgl_checkout' => '2027-01-11'],
        ];

        $response = $this->from(route('pemesanan.create', $kamar))
            ->followingRedirects()
            ->post(route('pemesanan.store'), $this->payload([
                $details[0],
                $details[1],
                ['id_kamar' => '', 'jenis_sewa' => '', 'tgl_checkin' => '', 'tgl_checkout' => ''],
            ]));

        $html = $response->assertOk()->getContent();

        // Indeks 0, 1, 2 dipertahankan apa adanya; tidak ada reindex.
        foreach ([0, 1, 2] as $indeks) {
            $this->assertStringContainsString('data-indeks="'.$indeks.'"', $html);
            $this->assertStringContainsString('name="details['.$indeks.'][id_kamar]"', $html);
        }

        // Nilai baris 1 & 2 tetap terisi seperti semula.
        $this->assertStringContainsString('value="'.$lain->getKey().'" selected', $html);
        $this->assertStringContainsString('value="2026-12-11"', $html);
        $this->assertStringContainsString('value="2027-01-11"', $html);
    }

    public function test_indeks_baris_baru_dihitung_dari_data_indeks_terbesar_bukan_jumlah_baris(): void
    {
        $kamar = $this->buatKamar();

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();

        // Skrip harus memakai nilai terbesar data-indeks + 1, bukan jumlah baris.
        $this->assertStringContainsString("wadah.querySelectorAll('.baris-kamar').forEach", $html);
        $this->assertStringContainsString('parseInt(baris.dataset.indeks, 10)', $html);
        $this->assertStringContainsString('nextIndex = indeks + 1;', $html);
        $this->assertStringContainsString('String(nextIndex)', $html);

        // Pola lama (jumlah baris sebagai indeks) tidak boleh tersisa.
        $this->assertStringNotContainsString("const jumlah = wadah.querySelectorAll('.baris-kamar').length;", $html);
    }

    public function test_batas_sepuluh_baris_diterapkan_di_ui_dan_server(): void
    {
        $kamar = $this->buatKamar();

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();

        $this->assertStringContainsString('const MAKS_BARIS = 10;', $html);
        $this->assertStringContainsString(
            "tombolTambah.disabled = wadah.querySelectorAll('.baris-kamar').length >= MAKS_BARIS;",
            $html
        );
        // Tombol dinonaktifkan lagi setelah pengguna menghapus satu baris.
        $this->assertStringContainsString('segarkanTombolTambah();', $html);

        $this->assertSame(10, StorePemesananRequest::MAKS_BARIS);
    }

    public function test_batas_sepuluh_baris_ditegakkan_server_meski_ui_dilewati(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101']);
        $details = [];

        for ($i = 0; $i < 11; $i++) {
            $kamarBaru = $this->buatKamar(['no_kamar' => '2'.str_pad((string) $i, 2, '0', STR_PAD_LEFT)]);
            $details[] = [
                'id_kamar' => $kamarBaru->getKey(),
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-10',
                'tgl_checkout' => '2026-12-11',
            ];
        }

        $this->post(route('pemesanan.store'), $this->payload($details))
            ->assertSessionHasErrors('details');

        $this->assertDatabaseCount('pemesanan', 0);
    }

    public function test_deteksi_tarif_kosong_memakai_jumlah_key_object(): void
    {
        $kamar = $this->buatKamar(['harga_harian' => null, 'harga_mingguan' => null, 'harga_bulanan' => 1500000]);

        $html = $this->get(route('pemesanan.create', $kamar))->assertOk()->getContent();

        $this->assertStringContainsString('Object.keys(daftar).length === 0', $html);
        $this->assertStringNotContainsString('daftar.length === 0', $html);
    }

    public function test_badge_menampilkan_status_kamar_aktual(): void
    {
        $kosong = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);

        $this->get(route('pemesanan.create', $kosong))
            ->assertOk()
            ->assertSee('public-room-badge')
            ->assertSee('>Kosong</span>', false);

        $dipesan = $this->buatKamar(['no_kamar' => '102'], StatusKamar::Dipesan);

        $this->get(route('pemesanan.create', $dipesan))
            ->assertOk()
            ->assertSee('>Dipesan</span>', false)
            ->assertDontSee('>Kosong</span>', false);
    }

    public function test_keterangan_pemeriksaan_ketersediaan_tetap_ada(): void
    {
        $kamar = $this->buatKamar();

        $this->get(route('pemesanan.create', $kamar))
            ->assertOk()
            ->assertSee('Ketersediaan kamar akan diperiksa berdasarkan tanggal sewa yang dipilih.');
    }

    public function test_pesan_kamar_terisi_benar_benar_tampil_setelah_redirect(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Terisi);

        $response = $this->followingRedirects()->get(route('pemesanan.create', $kamar));

        $response->assertOk()
            ->assertSee('alert-danger', false)
            ->assertSee('Kamar 101 sedang terisi dan tidak dapat dipesan.');

        // Pengguna benar-benar berada di beranda, bukan halaman formulir.
        $response->assertSee('public-rooms', false);
        $response->assertDontSee('Rincian Kamar');
    }
}
