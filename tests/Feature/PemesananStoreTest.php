<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian penyimpanan pemesanan publik (NST-004, FR-04b–d).
 */
class PemesananStoreTest extends TestCase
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
     * @param  array<int, array<string, mixed>>|null  $details
     * @return array<string, mixed>
     */
    private function payload(array $timpa = [], ?array $details = null): array
    {
        return array_merge([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ], $timpa, ['details' => $details ?? []]);
    }

    public function test_satu_kamar_tetap_dapat_diajukan(): void
    {
        $kamar = $this->buatKamar();

        $response = $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]));

        $response->assertRedirectContains('/konfirmasi');
        $response->assertSessionHas('pemesanan_terakhir');

        $this->assertGuest();
        $this->assertDatabaseCount('pemesanan', 1);
        $this->assertDatabaseCount('detail_pemesanan', 1);

        $pemesanan = Pemesanan::firstOrFail();
        $this->assertSame('Calon Penghuni', $pemesanan->nama_pemesan);
        $this->assertSame('2026-12-08', $pemesanan->tgl_pemesanan->toDateString());
    }

    public function test_dua_kamar_menghasilkan_satu_master_dan_beberapa_detail(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102', 'harga_harian' => 250000]);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA),
            $this->detail($kamarB, [
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-20',
                'tgl_checkout' => '2026-12-23',
            ]),
        ]))->assertRedirectContains('/konfirmasi');

        $this->assertDatabaseCount('pemesanan', 1);
        $this->assertDatabaseCount('detail_pemesanan', 2);

        $pemesanan = Pemesanan::firstOrFail();
        $this->assertCount(2, $pemesanan->detail);
        $this->assertEqualsCanonicalizing(
            [$kamarA->getKey(), $kamarB->getKey()],
            $pemesanan->detail->pluck('id_kamar')->all()
        );
    }

    public function test_tiap_detail_dapat_memakai_jenis_sewa_dan_tanggal_berbeda(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA, [
                'jenis_sewa' => JenisSewa::Bulanan->value,
                'tgl_checkin' => '2026-12-10',
                'tgl_checkout' => '2027-01-10',
            ]),
            $this->detail($kamarB, [
                'jenis_sewa' => JenisSewa::Mingguan->value,
                'tgl_checkin' => '2026-12-15',
                'tgl_checkout' => '2026-12-22',
            ]),
        ]))->assertRedirectContains('/konfirmasi');

        $detail = DetailPemesanan::orderBy('id_detail')->get();

        $this->assertSame(JenisSewa::Bulanan, $detail[0]->jenis_sewa);
        $this->assertSame(1, $detail[0]->jumlah_periode);
        $this->assertSame('2026-12-10', $detail[0]->tgl_checkin->toDateString());
        $this->assertSame('2027-01-10', $detail[0]->tgl_checkout->toDateString());

        $this->assertSame(JenisSewa::Mingguan, $detail[1]->jenis_sewa);
        $this->assertSame(1, $detail[1]->jumlah_periode);
        $this->assertSame('2026-12-15', $detail[1]->tgl_checkin->toDateString());
        $this->assertSame('2026-12-22', $detail[1]->tgl_checkout->toDateString());
    }

    public function test_total_master_sama_dengan_penjumlahan_subtotal_semua_detail(): void
    {
        // Subtotal sengaja dibuat berselisih sen agar penjumlahan decimal teruji.
        $kamarA = $this->buatKamar(['no_kamar' => '101', 'harga_harian' => 125000.55]);
        $kamarB = $this->buatKamar(['no_kamar' => '102', 'harga_bulanan' => 1750000.25]);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA, [
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-10',
                'tgl_checkout' => '2026-12-13',
            ]),
            $this->detail($kamarB, [
                'jenis_sewa' => JenisSewa::Bulanan->value,
                'tgl_checkin' => '2026-12-10',
                'tgl_checkout' => '2027-01-10',
            ]),
        ]))->assertRedirectContains('/konfirmasi');

        $detail = DetailPemesanan::orderBy('id_detail')->get();

        $this->assertSame('375001.65', $detail[0]->subtotal);
        $this->assertSame('1750000.25', $detail[1]->subtotal);
        $this->assertSame('2125001.90', Pemesanan::firstOrFail()->total_harga);
    }

    public function test_harga_dan_periode_dihitung_server_bukan_dari_request(): void
    {
        $kamar = $this->buatKamar(['harga_bulanan' => 1500000]);

        $this->post(route('pemesanan.store'), $this->payload([], [[
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-10',
            'tgl_checkout' => '2027-01-10',
            'jumlah_periode' => 99,
            'harga_satuan' => 1,
            'subtotal' => 1,
        ]]))->assertRedirectContains('/konfirmasi');

        $detail = DetailPemesanan::firstOrFail();

        $this->assertSame(1, $detail->jumlah_periode);
        $this->assertSame('1500000.00', $detail->harga_satuan);
        $this->assertSame('1500000.00', $detail->subtotal);
        $this->assertSame('1500000.00', Pemesanan::firstOrFail()->total_harga);
    }

    public function test_input_berbahaya_tidak_dapat_memanipulasi_hasil(): void
    {
        $kamar = $this->buatKamar(['harga_bulanan' => 1500000]);
        $lain = User::factory()->create();

        $this->post(route('pemesanan.store'), $this->payload([
            'id_user' => $lain->getKey(),
            'tgl_pemesanan' => '2000-01-01',
            'total_harga' => 1,
            'status_pemesanan' => StatusPemesanan::Disetujui->value,
            'alasan_penolakan' => 'disetujui diam-diam',
        ], [$this->detail($kamar, [
            'status_sewa' => 'aktif',
            'alasan_penolakan' => 'x',
        ])]))->assertRedirectContains('/konfirmasi');

        $pemesanan = Pemesanan::firstOrFail();
        $detail = DetailPemesanan::firstOrFail();

        $this->assertNull($pemesanan->id_user);
        $this->assertSame('2026-12-08', $pemesanan->tgl_pemesanan->toDateString());
        $this->assertSame(StatusPemesanan::Menunggu, $pemesanan->status_pemesanan);
        $this->assertNull($pemesanan->alasan_penolakan);
        $this->assertSame('1500000.00', $pemesanan->total_harga);

        $this->assertSame(1, $detail->jumlah_periode);
        $this->assertSame('1500000.00', $detail->subtotal);
        $this->assertNull($detail->status_sewa);
    }

    public function test_id_user_tetap_null_walau_pengaju_sedang_login(): void
    {
        $kamar = $this->buatKamar();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertRedirectContains('/konfirmasi');

        // Pengaitan akun dilakukan pada tahap persetujuan/pembuatan akun (AD11).
        $this->assertNull(Pemesanan::firstOrFail()->id_user);
        $this->assertAuthenticatedAs($user);
    }

    public function test_kamar_yang_sama_dua_kali_ditolak_tanpa_record(): void
    {
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamar),
            $this->detail($kamar),
        ]))->assertSessionHasErrors('details.0.id_kamar');

        $this->assertDatabaseCount('pemesanan', 0);
        $this->assertDatabaseCount('detail_pemesanan', 0);
    }

    public function test_data_tidak_valid_tidak_menghasilkan_record(): void
    {
        $kamar = $this->buatKamar();

        $this->from(route('beranda'))
            ->post(route('pemesanan.store'), $this->payload([
                'nama_pemesan' => '',
                'email_pemesan' => 'bukan-email',
                'no_hp_pemesan' => '12345',
            ], [$this->detail($kamar, [
                'jenis_sewa' => 'tahunan',
                'tgl_checkout' => '2026-12-10',
            ])]))
            ->assertSessionHasErrors([
                'nama_pemesan',
                'email_pemesan',
                'no_hp_pemesan',
                'details.0.jenis_sewa',
                'details.0.tgl_checkout',
            ]);

        $this->assertDatabaseCount('pemesanan', 0);
        $this->assertDatabaseCount('detail_pemesanan', 0);
    }

    public function test_kamar_tidak_ada_ditolak_tanpa_record(): void
    {
        $this->post(route('pemesanan.store'), $this->payload([], [[
            'id_kamar' => 999999,
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-10',
            'tgl_checkout' => '2027-01-10',
        ]]))->assertSessionHasErrors('details.0.id_kamar');

        $this->assertDatabaseCount('pemesanan', 0);
    }

    public function test_tarif_null_ditolak_tanpa_record(): void
    {
        $kamar = $this->buatKamar([
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => null,
        ]);

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 0);
        $this->assertDatabaseCount('detail_pemesanan', 0);
    }

    public function test_tarif_nol_dan_negatif_tidak_dapat_dipaksakan(): void
    {
        foreach ([0, -500] as $tarif) {
            $kamar = $this->buatKamar(['no_kamar' => '30'.($tarif < 0 ? '1' : '2'), 'harga_bulanan' => $tarif]);

            $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
                ->assertSessionHasErrors('pemesanan');
        }

        $this->assertDatabaseCount('pemesanan', 0);
    }

    public function test_checkin_lampau_ditolak_tanpa_record(): void
    {
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamar, ['tgl_checkin' => '2026-12-01', 'tgl_checkout' => '2026-12-20']),
        ]))->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 0);
    }

    public function test_kamar_terisi_ditolak_tanpa_record(): void
    {
        $kamar = $this->buatKamar([], StatusKamar::Terisi);

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 0);
    }

    public function test_jadwal_bentrok_dengan_pemesanan_menunggu_ditolak(): void
    {
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertRedirectContains('/konfirmasi');
        $this->assertDatabaseCount('pemesanan', 1);

        $this->post(route('pemesanan.store'), $this->payload(['email_pemesan' => 'kedua@nestora.test'], [
            $this->detail($kamar, ['tgl_checkin' => '2027-01-05', 'tgl_checkout' => '2027-02-05']),
        ]))->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 1);
        $this->assertDatabaseCount('detail_pemesanan', 1);
    }

    public function test_bentrok_pada_satu_detail_membatalkan_seluruh_pengajuan(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        // Kamar B sudah dipesan lebih dulu pada rentang yang akan diminta.
        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamarB)]))
            ->assertRedirectContains('/konfirmasi');

        $this->assertDatabaseCount('pemesanan', 1);

        // Pengajuan baru: kamar A bebas, kamar B bentrok → semuanya dibatalkan.
        $this->post(route('pemesanan.store'), $this->payload(['email_pemesan' => 'kedua@nestora.test'], [
            $this->detail($kamarA),
            $this->detail($kamarB),
        ]))->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 1);
        $this->assertDatabaseCount('detail_pemesanan', 1);
    }

    public function test_pemesanan_menunggu_tidak_mengubah_status_kamar(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA),
            $this->detail($kamarB, [
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-20',
                'tgl_checkout' => '2026-12-22',
            ]),
        ]))->assertRedirectContains('/konfirmasi');

        $this->assertSame(StatusKamar::Kosong, $kamarA->fresh()->status_kamar);
        $this->assertSame(StatusKamar::Kosong, $kamarB->fresh()->status_kamar);
    }

    public function test_status_master_menunggu_dan_status_sewa_tiap_detail_null(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $this->post(route('pemesanan.store'), $this->payload([], [
            $this->detail($kamarA),
            $this->detail($kamarB, ['tgl_checkin' => '2026-12-15', 'tgl_checkout' => '2027-01-15']),
        ]))->assertRedirectContains('/konfirmasi');

        $pemesanan = Pemesanan::firstOrFail();
        $this->assertSame(StatusPemesanan::Menunggu, $pemesanan->status_pemesanan);

        foreach ($pemesanan->detail as $detail) {
            $this->assertNull($detail->status_sewa);
            $this->assertSame($pemesanan->getKey(), $detail->id_pemesanan);
        }
    }

    public function test_kegagalan_tidak_meninggalkan_record_parsial(): void
    {
        $kamar = $this->buatKamar();

        // Gagalkan penyimpanan detail setelah Pemesanan induk sudah tersimpan.
        DetailPemesanan::saving(function (): void {
            throw new \DomainException('Simulasi kegagalan penyimpanan detail.');
        });

        $this->post(route('pemesanan.store'), $this->payload([], [$this->detail($kamar)]))
            ->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('pemesanan', 0);
        $this->assertDatabaseCount('detail_pemesanan', 0);
    }

    public function test_route_pemesanan_store_bernama_dan_publik(): void
    {
        $route = app('router')->getRoutes()->getByName('pemesanan.store');

        $this->assertNotNull($route);
        $this->assertSame('POST', implode(',', $route->methods()));
        $this->assertSame('pemesanan', $route->uri());
        $this->assertContains('throttle:10,1', $route->gatherMiddleware());
        $this->assertNotContains('auth', $route->gatherMiddleware());
    }

    public function test_throttle_membatasi_sepuluh_pengajuan_per_menit(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->post(route('pemesanan.store'), [])->assertStatus(302);
        }

        $this->post(route('pemesanan.store'), [])->assertStatus(429);
    }
}
