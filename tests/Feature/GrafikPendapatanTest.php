<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\LaporanKeuanganService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengujian grafik pendapatan pada Dashboard Pengelola (NST-017, FR-17).
 */
class GrafikPendapatanTest extends TestCase
{
    use RefreshDatabase;

    private int $urutanKamar = 900;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-15 10:00:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
    }

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatTagihan(string $periode = '2026-12', string $nominal = '1000000.00'): Tagihan
    {
        $this->urutanKamar++;
        $kamar = new Kamar([
            'no_kamar' => (string) $this->urutanKamar,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        $penghuni = $this->penghuni();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => $penghuni->no_hp ?? '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = $periode.'-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => $periode.'-01',
            'tgl_checkout' => CarbonImmutable::parse($periode.'-01')->addMonth()->toDateString(),
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = $nominal;
        $detail->subtotal = $nominal;
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        return Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => $periode.'-08',
            'periode_tagihan' => $periode.'-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => CarbonImmutable::parse($periode.'-01')->addDays(19)->toDateString(),
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    private function tambahPembayaran(
        Tagihan $tagihan,
        string $jumlah,
        string $tgl,
        string $status = 'berhasil',
    ): Pembayaran|int {
        if ($status === StatusTransaksiPembayaran::Berhasil->value) {
            return Pembayaran::query()->create([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => $tgl,
                'jumlah_bayar' => $jumlah,
                'metode' => 'tunai',
                'bukti_bayar' => null,
                'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
                'order_id' => null,
            ]);
        }

        return DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => $tgl,
            'jumlah_bayar' => $jumlah,
            'metode' => 'tunai',
            'bukti_bayar' => null,
            'status_transaksi' => $status,
            'order_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------ authorization

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get(route('pengelola.dashboard'))->assertRedirect(route('login'));
    }

    public function test_penghuni_mendapat_403(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('pengelola.dashboard'))
            ->assertForbidden();
    }

    // ------------------------------------------------------------ service

    public function test_pendapatan_bulanan_mengelompokkan_berdasarkan_tgl_bayar_bukan_periode_tagihan(): void
    {
        $tagihanJanuari = $this->buatTagihan('2026-01', '2000000.00');
        $this->tambahPembayaran($tagihanJanuari, '500000.00', '2026-03-10');

        $service = app(LaporanKeuanganService::class);
        $grafik = $service->pendapatanBulanan(2026);

        $this->assertCount(12, $grafik['bulan']);
        $this->assertSame('500000.00', $grafik['bulan'][2]['total']);
        $this->assertSame('0.00', $grafik['bulan'][0]['total']);
        $this->assertSame('500000.00', $grafik['total']);
        $this->assertTrue($grafik['adaData']);
    }

    public function test_hanya_pembayaran_berhasil_yang_dihitung(): void
    {
        $tagihan = $this->buatTagihan('2026-12', '3000000.00');
        $this->tambahPembayaran($tagihan, '1000000.00', '2026-12-10', 'berhasil');
        $this->tambahPembayaran($tagihan, '500000.00', '2026-12-11', 'menunggu');
        $this->tambahPembayaran($tagihan, '400000.00', '2026-12-12', 'gagal');
        $this->tambahPembayaran($tagihan, '300000.00', '2026-12-13', 'kedaluwarsa');

        $grafik = app(LaporanKeuanganService::class)->pendapatanBulanan(2026);

        $this->assertSame('1000000.00', $grafik['total']);
        $this->assertSame('1000000.00', $grafik['bulan'][11]['total']);
    }

    public function test_pembayaran_bertahap_dan_beberapa_tagihan_dijumlahkan_dengan_benar(): void
    {
        $tagihanA = $this->buatTagihan('2026-12', '1500000.00');
        $tagihanB = $this->buatTagihan('2026-12', '1000000.00');
        $this->tambahPembayaran($tagihanA, '400000.00', '2026-12-01');
        $this->tambahPembayaran($tagihanA, '600000.00', '2026-12-02');
        $this->tambahPembayaran($tagihanB, '250000.00', '2026-12-03');

        $grafik = app(LaporanKeuanganService::class)->pendapatanBulanan(2026);

        $this->assertSame('1250000.00', $grafik['total']);
        $this->assertSame('1250000.00', $grafik['bulan'][11]['total']);
    }

    public function test_tahun_tanpa_transaksi_menghasilkan_duabelas_bulan_nol(): void
    {
        $grafik = app(LaporanKeuanganService::class)->pendapatanBulanan(2025);

        $this->assertFalse($grafik['adaData']);
        $this->assertSame('0.00', $grafik['total']);
        $this->assertCount(12, $grafik['bulan']);
        foreach ($grafik['bulan'] as $baris) {
            $this->assertSame('0.00', $baris['total']);
            $this->assertSame('0.00', $baris['tinggi']);
            $this->assertFalse($baris['tertinggi']);
            $this->assertFalse($baris['adaNilai']);
        }
    }

    public function test_pendapatan_hanya_berasal_dari_tahun_terpilih(): void
    {
        $tagihan = $this->buatTagihan('2025-12', '4000000.00');
        $this->tambahPembayaran($tagihan, '700000.00', '2025-12-31');
        $this->tambahPembayaran($tagihan, '300000.00', '2026-01-01');

        $grafik2025 = app(LaporanKeuanganService::class)->pendapatanBulanan(2025);
        $grafik2026 = app(LaporanKeuanganService::class)->pendapatanBulanan(2026);

        $this->assertSame('700000.00', $grafik2025['total']);
        $this->assertSame('700000.00', $grafik2025['bulan'][11]['total']);
        $this->assertSame('300000.00', $grafik2026['total']);
        $this->assertSame('300000.00', $grafik2026['bulan'][0]['total']);
    }

    public function test_tinggi_batang_proporsional_dan_bulan_tertinggi_ditandai(): void
    {
        $tagihan = $this->buatTagihan('2026-12', '5000000.00');
        $this->tambahPembayaran($tagihan, '1000000.00', '2026-02-10');
        $this->tambahPembayaran($tagihan, '4000000.00', '2026-06-10');

        $grafik = app(LaporanKeuanganService::class)->pendapatanBulanan(2026);

        $feb = $grafik['bulan'][1];
        $jun = $grafik['bulan'][5];

        $this->assertSame('25.00', $feb['tinggi']);
        $this->assertSame('100.00', $jun['tinggi']);
        $this->assertTrue($jun['tertinggi']);
        $this->assertFalse($feb['tertinggi']);
        $this->assertFalse($grafik['bulan'][0]['tertinggi']);
    }

    public function test_agregasi_grafik_konsisten_dengan_laporan_keuangan_nst015(): void
    {
        $tagihan = $this->buatTagihan('2026-11', '1000000.00');
        $this->tambahPembayaran($tagihan, '250000.00', '2026-11-20');
        $this->tambahPembayaran($tagihan, '750000.00', '2026-12-05');

        $service = app(LaporanKeuanganService::class);
        $grafik = $service->pendapatanBulanan(2026);

        $this->assertSame('250000.00', $grafik['bulan'][10]['total']);
        $this->assertSame('750000.00', $grafik['bulan'][11]['total']);
        $this->assertSame(
            $service->ringkasan('2026-11')['totalDiterima'],
            $grafik['bulan'][10]['total']
        );
        $this->assertSame(
            $service->ringkasan('2026-12')['totalDiterima'],
            $grafik['bulan'][11]['total']
        );
        $this->assertSame(
            bcadd($service->ringkasan('2026-11')['totalDiterima'], $service->ringkasan('2026-12')['totalDiterima'], 2),
            $grafik['total']
        );
    }

    // ------------------------------------------------------------ controller & view

    public function test_pengelola_melihat_grafik_dan_total_tahun_berjalan(): void
    {
        $tagihan = $this->buatTagihan('2026-12', '1500000.00');
        $this->tambahPembayaran($tagihan, '1250000.00', '2026-12-05');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'));

        $response->assertOk();
        $response->assertSee('Grafik Pendapatan');
        $response->assertSee('Pendapatan Bulanan');
        $response->assertSee('Total Pendapatan 2026');
        $response->assertSee('1.250.000');
        $response->assertSee('Bulan tertinggi: Desember');
        $response->assertSee('Lihat rincian bulanan');
        $response->assertSee('Januari');
        $response->assertSee('Desember');
        $response->assertDontSee('Belum ada transaksi pembayaran pada tahun yang dipilih.');

        $grafik = $response->viewData('grafik');
        $this->assertSame(2026, $grafik['tahun']);
        $this->assertCount(12, $grafik['bulan']);
        $this->assertSame('1250000.00', $grafik['total']);
    }

    public function test_filter_tahun_valid_mengubah_data_grafik(): void
    {
        $tagihan = $this->buatTagihan('2025-05', '1000000.00');
        $this->tambahPembayaran($tagihan, '800000.00', '2025-05-10');
        $tagihan2026 = $this->buatTagihan('2026-05', '1000000.00');
        $this->tambahPembayaran($tagihan2026, '200000.00', '2026-05-10');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard', ['tahun' => '2025']));

        $response->assertOk();
        $response->assertSee('Total Pendapatan 2025');
        $response->assertSee('800.000');
        $response->assertDontSee('Total Pendapatan 2026');
        $this->assertSame(2025, $response->viewData('grafik')['tahun']);
        $this->assertSame('800000.00', $response->viewData('grafik')['total']);
    }

    public function test_tahun_tanpa_transaksi_menampilkan_empty_state_dan_menyembunyikan_info_tertinggi(): void
    {
        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard', ['tahun' => '2024']));

        $response->assertOk();
        $response->assertSee('Belum ada transaksi pembayaran pada tahun yang dipilih.');
        $response->assertDontSee('Bulan tertinggi:');
        $response->assertDontSee('Lihat rincian bulanan');
        $this->assertSame('0.00', $response->viewData('grafik')['total']);
    }

    public function test_tahun_tidak_valid_ditolak_dengan_422_tanpa_fallback(): void
    {
        foreach (['abcd', '1999', '2101', '2026.5', ''] as $nilai) {
            $response = $this->actingAs($this->pengelola())
                ->get(route('pengelola.dashboard', ['tahun' => $nilai]));

            $response->assertStatus(422);
            $response->assertSee('Tahun harus');
            $response->assertSee('id="galat-tahun"', false);
            $this->assertNull($response->viewData('grafik'));
            $this->assertNotNull($response->viewData('pesanValidasi'));
            $this->assertSame($nilai, $response->viewData('tahun'));
        }
    }

    public function test_tahun_berupa_array_ditolak_dengan_422_tanpa_error(): void
    {
        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard', ['tahun' => ['2026']]));

        $response->assertStatus(422);
        $response->assertSee('Tahun harus berupa angka bulat');
        $response->assertSee('id="galat-tahun"', false);
        $this->assertNull($response->viewData('grafik'));
        $this->assertSame('', $response->viewData('tahun'));
    }

    public function test_tahun_default_menggunakan_asia_jakarta(): void
    {
        CarbonImmutable::setTestNow('2025-12-31 18:30:00 UTC');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'));

        $response->assertOk();
        $this->assertSame(2026, $response->viewData('tahun'));
        $this->assertSame(2026, $response->viewData('tahunDefault'));
        $response->assertSee('Total Pendapatan 2026');
    }

    public function test_monitoring_tagihan_nst012_dan_konten_lain_dashboard_tetap_ada(): void
    {
        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'));

        $response->assertOk();
        $response->assertSee('Tagihan Belum Lunas');
        $response->assertSee('Tagihan Terlambat');
        $response->assertSee('Mendekati Jatuh Tempo');
        $response->assertSee('Akses Cepat');
        $response->assertSee('Lihat Semua Tagihan');
        $response->assertSee('Tagihan Mendekati Jatuh Tempo');
    }

    public function test_grafik_hanya_menampilkan_duabelas_bulan_dan_aksesibilitas(): void
    {
        $tagihan = $this->buatTagihan('2026-12', '1000000.00');
        $this->tambahPembayaran($tagihan, '1000000.00', '2026-12-01');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'));

        $response->assertOk();
        $response->assertSee('Grafik batang pendapatan bulanan tahun 2026');
        $response->assertSee('Rincian pendapatan bulanan tahun 2026');
        $response->assertSee('--bar-height: 100.00%;', false);

        $html = $response->getContent();
        $this->assertSame(12, substr_count($html, 'class="dash-chart-bar '));
        $this->assertSame(12, substr_count($html, 'class="dash-chart-label"'));
        $this->assertStringContainsString('Desember 2026:', $html);
        $this->assertStringContainsString('bulan tertinggi', $html);
        $this->assertStringNotContainsString('Grafik Tunggakan', $html);
    }
}
