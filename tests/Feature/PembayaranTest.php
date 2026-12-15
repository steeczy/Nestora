<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\MetodePembayaran;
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
use App\Services\PembayaranService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Pencatatan pembayaran tunai tagihan sewa (NST-009).
 */
class PembayaranTest extends TestCase
{
    use RefreshDatabase;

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

    private function buatTagihan(
        string $nominal = '1500000.00',
        string $jatuhTempo = '2026-12-21',
        string $noKamar = '101',
    ): Tagihan {
        $penghuni = $this->penghuni();

        $kamar = new Kamar([
            'no_kamar' => $noKamar,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = $nominal;
        $detail->subtotal = $nominal;
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        return Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-14',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    /** Kirim pembayaran lewat route Pengelola. */
    private function bayar(Tagihan $tagihan, string $jumlah, string $tgl = '2026-12-15'): TestResponse
    {
        return $this->actingAs($this->pengelola())
            ->post(route('pengelola.tagihan.bayar', $tagihan), [
                'tgl_bayar' => $tgl,
                'jumlah_bayar' => $jumlah,
            ]);
    }

    // ------------------------------------------------------- pencatatan tunai

    public function test_pengelola_dapat_mencatat_pembayaran_tunai(): void
    {
        $tagihan = $this->buatTagihan('1500000.00');

        $this->bayar($tagihan, '500000')
            ->assertRedirect(route('pengelola.tagihan.index'))
            ->assertSessionHas('status');

        $pembayaran = Pembayaran::firstOrFail();
        $this->assertSame($tagihan->getKey(), $pembayaran->id_tagihan);
        $this->assertSame('2026-12-15', $pembayaran->tgl_bayar->format('Y-m-d'));
        $this->assertSame('500000.00', $pembayaran->jumlah_bayar);
        $this->assertSame(MetodePembayaran::Tunai, $pembayaran->metode);
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->status_transaksi);
        $this->assertNull($pembayaran->order_id);
        $this->assertNull($pembayaran->bukti_bayar);
    }

    public function test_pembayaran_penuh_mengubah_status_tagihan_menjadi_lunas(): void
    {
        $tagihan = $this->buatTagihan('1500000.00');

        $this->bayar($tagihan, '1500000')
            ->assertSessionHas('status', 'Pembayaran tunai dicatat. Tagihan kini lunas.');

        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::Lunas, $segar->status_tagihan);
        $this->assertSame(StatusTagihan::Lunas, $segar->statusTampilan());
        $this->assertSame('0.00', $segar->sisaTagihan());
        $this->assertSame('1500000.00', $segar->totalDibayar());
        $this->assertSame(1, Pembayaran::query()->count());
    }

    public function test_pembayaran_parsial_menyisakan_saldo_dan_tidak_lunas(): void
    {
        $tagihan = $this->buatTagihan('1500000.00');

        $this->bayar($tagihan, '500000')->assertSessionHas('status');

        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::BelumDibayar, $segar->status_tagihan);
        $this->assertSame(StatusTagihan::BelumDibayar, $segar->statusTampilan());
        $this->assertSame('1000000.00', $segar->sisaTagihan());
        $this->assertSame('500000.00', $segar->totalDibayar());
        $this->assertFalse($segar->sudahLunas());
    }

    public function test_beberapa_pembayaran_parsial_dapat_melunasi_tagihan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $this->bayar($tagihan, '250000');
        $this->bayar($tagihan->fresh(), '250000');
        $this->bayar($tagihan->fresh(), '500000')->assertSessionHas('status', 'Pembayaran tunai dicatat. Tagihan kini lunas.');

        $segar = $tagihan->fresh();
        $this->assertSame(3, Pembayaran::query()->count());
        $this->assertSame('1000000.00', $segar->totalDibayar());
        $this->assertSame('0.00', $segar->sisaTagihan());
        $this->assertSame(StatusTagihan::Lunas, $segar->status_tagihan);
    }

    public function test_pembayaran_melebihi_sisa_tagihan_ditolak(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $this->bayar($tagihan, '1000000.01')
            ->assertRedirect(route('pengelola.tagihan.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_nominal_nol_dan_negatif_ditolak(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        foreach (['0', '-100', '-0.01'] as $jumlah) {
            $this->bayar($tagihan, $jumlah)->assertSessionHasErrors('jumlah_bayar');
        }

        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_nominal_bukan_angka_ditolak(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $this->bayar($tagihan, 'seratus ribu')->assertSessionHasErrors('jumlah_bayar');

        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_pembayaran_gagal_tidak_meninggalkan_transaksi_maupun_perubahan_status(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        try {
            app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '2000000');
            $this->fail('Pembayaran melebihi sisa seharusnya ditolak.');
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertDatabaseCount('pembayaran', 0);
        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::BelumDibayar, $segar->status_tagihan);
        $this->assertSame('1000000.00', $segar->sisaTagihan());
        $this->assertSame('0.00', $segar->totalDibayar());
    }

    public function test_tagihan_lunas_tidak_dapat_dibayar_lagi(): void
    {
        $tagihan = $this->buatTagihan('500000.00');

        $this->bayar($tagihan, '500000');
        $this->bayar($tagihan->fresh(), '1')
            ->assertSessionHas('error');

        $this->assertSame(1, Pembayaran::query()->count());
        $this->assertSame('0.00', $tagihan->fresh()->sisaTagihan());
        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
    }

    public function test_pembayaran_tepat_sama_dengan_sisa_diterima(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $this->bayar($tagihan, '750000');
        $this->bayar($tagihan->fresh(), '250000')->assertSessionHas('status', 'Pembayaran tunai dicatat. Tagihan kini lunas.');

        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
        $this->assertSame('0.00', $tagihan->fresh()->sisaTagihan());
    }

    // ------------------------------------------------- status & derivasi

    public function test_pembayaran_parsial_tidak_menghilangkan_status_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10');

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->statusTampilan());

        $this->bayar($tagihan, '400000');

        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::Terlambat, $segar->statusTampilan());
        $this->assertSame(StatusTagihan::BelumDibayar, $segar->status_tagihan);
        $this->assertSame('600000.00', $segar->sisaTagihan());
    }

    public function test_pembayaran_penuh_pada_tagihan_terlambat_menjadi_lunas(): void
    {
        $tagihan = $this->buatTagihan('100000.00', jatuhTempo: '2026-12-01');

        $this->bayar($tagihan, '100000');

        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::Lunas, $segar->statusTampilan());
        $this->assertSame(StatusTagihan::Lunas, $segar->status_tagihan);
    }

    public function test_pembayaran_gagal_tidak_mengurangi_sisa(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        // Baris gagal hanya mungkin muncul dari NST-010; disisipkan langsung
        // untuk membuktikan agregasi hanya menjumlahkan transaksi berhasil.
        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '999000.00',
            'metode' => 'tunai',
            'bukti_bayar' => null,
            'status_transaksi' => 'gagal',
            'order_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $segar = $tagihan->fresh();
        $this->assertSame('0.00', $segar->totalDibayar());
        $this->assertSame('1000000.00', $segar->sisaTagihan());
        $this->assertFalse($segar->sudahLunas());
    }

    public function test_tanggal_pembayaran_masa_depan_ditolak(): void
    {
        $tagihan = $this->buatTagihan('500000.00');

        $this->bayar($tagihan, '100000', tgl: '2026-12-16')
            ->assertSessionHasErrors('tgl_bayar');

        $this->assertDatabaseCount('pembayaran', 0);
    }

    // ---------------------------------------------------------- otorisasi

    public function test_tamu_tidak_dapat_mencatat_pembayaran(): void
    {
        $tagihan = $this->buatTagihan('500000.00');

        $this->post(route('pengelola.tagihan.bayar', $tagihan), [
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '100000',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_penghuni_tidak_dapat_mencatat_pembayaran(): void
    {
        $tagihan = $this->buatTagihan('500000.00');

        $this->actingAs($this->penghuni())
            ->post(route('pengelola.tagihan.bayar', $tagihan), [
                'tgl_bayar' => '2026-12-15',
                'jumlah_bayar' => '100000',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_pengelola_tidak_aktif_ditolak_form_request(): void
    {
        $tagihan = $this->buatTagihan('500000.00');
        $nonaktif = User::factory()->pengelola()->create(['status' => StatusUser::MenungguAktivasi]);

        $this->actingAs($nonaktif)
            ->post(route('pengelola.tagihan.bayar', $tagihan), [
                'tgl_bayar' => '2026-12-15',
                'jumlah_bayar' => '100000',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_route_pembayaran_memakai_middleware_tepat(): void
    {
        $route = app('router')->getRoutes()->getByName('pengelola.tagihan.bayar');

        $this->assertNotNull($route);
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('auth', $route->gatherMiddleware());
        $this->assertContains('role:pengelola', $route->gatherMiddleware());
        $this->assertContains('throttle:10,1', $route->gatherMiddleware());
    }

    // ---------------------------------------------------------------- view

    public function test_halaman_tagihan_menampilkan_sisa_dan_form_catat_tunai(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.tagihan.index'))
            ->assertOk()
            ->assertSee('Catat Tunai')
            ->assertSee('Simpan Pembayaran')
            ->assertSee('Metode: Tunai')
            ->assertSee('1.000.000');
    }

    public function test_halaman_tagihan_tidak_menampilkan_form_untuk_tagihan_lunas(): void
    {
        $tagihan = $this->buatTagihan('100000.00');
        $this->bayar($tagihan, '100000');

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.tagihan.index'))
            ->assertOk()
            ->assertSee('Lunas')
            ->assertDontSee('Catat Tunai');
    }
}
