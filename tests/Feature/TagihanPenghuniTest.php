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
use App\Services\MidtransSnapService;
use App\Services\PembayaranOnlineService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengujian halaman melihat tagihan sewa milik Penghuni (NST-013, FR-13).
 */
class TagihanPenghuniTest extends TestCase
{
    use RefreshDatabase;

    private int $urutanKamar = 200;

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

    private function penghuni(string $nama = 'Penghuni Kost'): User
    {
        return User::factory()->create([
            'name' => $nama,
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatKamar(?string $nomor = null, string $tipe = 'Standard'): Kamar
    {
        $this->urutanKamar++;
        $kamar = new Kamar([
            'no_kamar' => $nomor ?? (string) $this->urutanKamar,
            'tipe' => $tipe,
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        return $kamar;
    }

    private function buatPemesanan(User $user, Kamar $kamar, string $nominal = '1500000.00'): DetailPemesanan
    {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => $user->name,
            'email_pemesan' => $user->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $user->getKey();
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

        return $detail;
    }

    private function buatTagihan(
        User $user,
        string $nominal = '1500000.00',
        string $jatuhTempo = '2026-12-20',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
        ?string $noKamar = null,
    ): Tagihan {
        $detail = $this->buatPemesanan($user, $this->buatKamar($noKamar), $nominal);

        return Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-08',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => $status,
        ]);
    }

    private function tambahPembayaranBerhasil(Tagihan $tagihan, string $jumlah): void
    {
        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-12',
            'jumlah_bayar' => $jumlah,
            'metode' => MetodePembayaran::Tunai,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);
    }

    public function test_penghuni_dapat_melihat_daftar_tagihan_sendiri(): void
    {
        $penghuni = $this->penghuni('Budi Santoso');
        $tagihan = $this->buatTagihan($penghuni, '1500000.00', jatuhTempo: '2026-12-20', noKamar: '205');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.index'))
            ->assertOk()
            ->assertSee('Tagihan Saya')
            ->assertSee('205')
            ->assertSee('1.500.000')
            ->assertSee('20/12/2026')
            ->assertSee('Belum Dibayar')
            ->assertSee(route('penghuni.tagihan.show', $tagihan), false)
            ->assertSee('Detail');
    }

    public function test_penghuni_dapat_melihat_detail_tagihan_sendiri(): void
    {
        $penghuni = $this->penghuni('Budi Santoso');
        $tagihan = $this->buatTagihan($penghuni, '1500000.00', jatuhTempo: '2026-12-20', noKamar: '205');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $tagihan))
            ->assertOk()
            ->assertSee('Tagihan #'.$tagihan->id_tagihan)
            ->assertSee('205 (Standard)')
            ->assertSee('Bulanan')
            ->assertSee('01/12/2026')
            ->assertSee('08/12/2026')
            ->assertSee('20/12/2026')
            ->assertSee('1.500.000')
            ->assertSee('Bayar Online')
            ->assertSee('bayar-online');
    }

    public function test_tagihan_milik_penghuni_lain_menghasilkan_404(): void
    {
        $pemilik = $this->penghuni('Pemilik Sah');
        $lain = $this->penghuni('Penghuni Lain');
        $tagihanOrangLain = $this->buatTagihan($pemilik, noKamar: '301');

        $this->actingAs($lain)
            ->get(route('penghuni.tagihan.show', $tagihanOrangLain))
            ->assertNotFound();

        $this->actingAs($this->pengelola())
            ->get(route('penghuni.tagihan.show', $tagihanOrangLain))
            ->assertForbidden();
    }

    public function test_tagihan_milik_penghuni_lain_tidak_muncul_pada_daftar(): void
    {
        $saya = $this->penghuni('Saya Sendiri');
        $lain = $this->penghuni('Orang Lain');
        $this->buatTagihan($saya, noKamar: '111');
        $this->buatTagihan($lain, noKamar: '999');

        $this->actingAs($saya)
            ->get(route('penghuni.tagihan.index'))
            ->assertOk()
            ->assertSee('111')
            ->assertDontSee('999');
    }

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get(route('penghuni.tagihan.index'))->assertRedirect(route('login'));

        $tagihan = $this->buatTagihan($this->penghuni());
        $this->get(route('penghuni.tagihan.show', $tagihan))->assertRedirect(route('login'));
    }

    public function test_pengelola_mendapat_403(): void
    {
        $tagihan = $this->buatTagihan($this->penghuni());
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->get(route('penghuni.tagihan.index'))->assertForbidden();
        $this->actingAs($pengelola)->get(route('penghuni.tagihan.show', $tagihan))->assertForbidden();
    }

    public function test_empty_state_tampil_saat_penghuni_belum_punya_tagihan(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('penghuni.tagihan.index'))
            ->assertOk()
            ->assertSee('Belum ada tagihan.')
            ->assertSee('Tagihan sewa akan muncul di sini setelah diterbitkan Pengelola Kost.');
    }

    public function test_status_belum_dibayar_lunas_dan_terlambat_ditampilkan_benar(): void
    {
        $penghuni = $this->penghuni('Status Beragam');

        $belum = $this->buatTagihan($penghuni, jatuhTempo: '2026-12-20', status: StatusTagihan::BelumDibayar, noKamar: 'A1');
        $lunas = $this->buatTagihan($penghuni, '1000000.00', jatuhTempo: '2026-12-10', status: StatusTagihan::Lunas, noKamar: 'A2');
        $this->tambahPembayaranBerhasil($lunas, '1000000.00');

        // Terlambat meski status DB belum disinkronkan scheduler (masih BelumDibayar).
        $terlambat = $this->buatTagihan($penghuni, jatuhTempo: '2026-12-14', status: StatusTagihan::BelumDibayar, noKamar: 'A3');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.index'))
            ->assertOk()
            ->assertSee('Belum Dibayar')
            ->assertSee('Lunas')
            ->assertSee('Terlambat');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $belum))
            ->assertOk()->assertSee('Belum Dibayar');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $lunas))
            ->assertOk()->assertSee('Lunas');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $terlambat))
            ->assertOk()->assertSee('Terlambat');
    }

    public function test_pembayaran_parsial_dan_lunas_menghitung_sisa_dengan_benar(): void
    {
        $penghuni = $this->penghuni('Parsial');
        $tagihan = $this->buatTagihan($penghuni, '1500000.00', jatuhTempo: '2026-12-20');
        $this->tambahPembayaranBerhasil($tagihan, '500000.00');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $tagihan))
            ->assertOk()
            ->assertSee('500.000')
            ->assertSee('1.000.000')
            ->assertSee('Belum Dibayar')
            ->assertSee('Bayar Online');

        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '1000000');

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $tagihan))
            ->assertOk()
            ->assertSee('1.500.000')
            ->assertSee('Lunas')
            ->assertDontSee('Bayar Online');
    }

    public function test_hanya_transaksi_berhasil_yang_dihitung(): void
    {
        $penghuni = $this->penghuni('Transaksi Berhasil');
        $tagihan = $this->buatTagihan($penghuni, '1000000.00', jatuhTempo: '2026-12-20');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00');

        foreach (['gagal', 'pending'] as $idx => $statusTransaksi) {
            DB::table('pembayaran')->insert([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => '2026-12-12',
                'jumlah_bayar' => '600000.00',
                'metode' => 'transfer',
                'bukti_bayar' => null,
                'status_transaksi' => $statusTransaksi,
                'order_id' => 'ORD-PGH-'.$idx,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.show', $tagihan))
            ->assertOk()
            ->assertSee('400.000')
            ->assertSee('600.000')
            ->assertSee('Belum Dibayar');

        $this->assertSame('400000.00', $tagihan->fresh()->totalDibayar());
        $this->assertSame('600000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_pemesanan_multi_kamar_tidak_menghasilkan_duplikasi_baris(): void
    {
        $penghuni = $this->penghuni('Multi Kamar');
        $kamarSatu = $this->buatKamar('401');
        $kamarDua = $this->buatKamar('402');

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '3000000.00';
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $detailSatu = new DetailPemesanan([
            'id_kamar' => $kamarSatu->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detailSatu->id_pemesanan = $pemesanan->getKey();
        $detailSatu->jumlah_periode = 1;
        $detailSatu->harga_satuan = '1500000.00';
        $detailSatu->subtotal = '1500000.00';
        $detailSatu->status_sewa = StatusSewa::Aktif;
        $detailSatu->save();

        $detailDua = new DetailPemesanan([
            'id_kamar' => $kamarDua->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detailDua->id_pemesanan = $pemesanan->getKey();
        $detailDua->jumlah_periode = 1;
        $detailDua->harga_satuan = '1500000.00';
        $detailDua->subtotal = '1500000.00';
        $detailDua->status_sewa = StatusSewa::Aktif;
        $detailDua->save();

        Tagihan::query()->create([
            'id_detail' => $detailSatu->getKey(),
            'tgl_tagihan' => '2026-12-08',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => '1500000.00',
            'jatuh_tempo' => '2026-12-20',
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);

        $response = $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.index'))
            ->assertOk();

        $this->assertSame(1, $response->viewData('daftar')->total());
        $this->assertCount(1, $response->viewData('daftar')->items());
    }

    public function test_daftar_dipaginasi_lima_belas_per_halaman(): void
    {
        $penghuni = $this->penghuni('Banyak Tagihan');

        for ($i = 1; $i <= 16; $i++) {
            $this->buatTagihan($penghuni, jatuhTempo: '2026-12-20', noKamar: sprintf('P%02d', $i));
        }

        $halamanSatu = $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.index'))
            ->assertOk();

        $this->assertSame(15, $halamanSatu->viewData('daftar')->count());
        $this->assertSame(16, $halamanSatu->viewData('daftar')->total());

        $halamanDua = $this->actingAs($penghuni)
            ->get(route('penghuni.tagihan.index', ['page' => 2]))
            ->assertOk();

        $this->assertSame(1, $halamanDua->viewData('daftar')->count());
    }

    public function test_penghuni_dapat_memulai_pembayaran_online(): void
{
    $penghuni = $this->penghuni('Penghuni Online');
    $tagihan = $this->buatTagihan($penghuni);

    $pembayaran = new Pembayaran();

    config()->set('services.midtrans.client_key', 'client-key-uji');

    $this->mock(PembayaranOnlineService::class)
        ->shouldReceive('buatAtauGunakanPending')
        ->once()
        ->withArgs(fn (Tagihan $actual): bool => $actual->is($tagihan))
        ->andReturn($pembayaran);

    $this->mock(MidtransSnapService::class)
        ->shouldReceive('buatToken')
        ->once()
        ->with($pembayaran)
        ->andReturn('snap-token-uji');

    $this->actingAs($penghuni)
        ->post(route('penghuni.tagihan.bayar-online', $tagihan))
        ->assertRedirect(route('penghuni.tagihan.show', $tagihan))
        ->assertSessionHas('snap_token', 'snap-token-uji');
    }

    public function test_penghuni_tidak_dapat_memulai_pembayaran_tagihan_orang_lain(): void
    {
    $pemilik = $this->penghuni('Pemilik Tagihan');
    $orangLain = $this->penghuni('Penghuni Lain');

    $tagihan = $this->buatTagihan($pemilik);

    $this->actingAs($orangLain)
        ->post(route('penghuni.tagihan.bayar-online', $tagihan))
        ->assertNotFound();
    }

    public function test_pembayaran_online_ditolak_jika_client_key_kosong(): void
    {
        $penghuni = $this->penghuni('Penghuni Tanpa Key');
        $tagihan = $this->buatTagihan($penghuni);

        config()->set('services.midtrans.client_key', null);

    $this->actingAs($penghuni)
        ->post(route('penghuni.tagihan.bayar-online', $tagihan))
        ->assertRedirect(route('penghuni.tagihan.show', $tagihan))
        ->assertSessionHas(
            'error',
            'Konfigurasi pembayaran online belum lengkap.'
        );
    }
    public function test_kegagalan_gateway_menampilkan_pesan_umum(): void
    {
        $penghuni = $this->penghuni('Penghuni Gateway');
        $tagihan = $this->buatTagihan($penghuni);
        $pembayaran = new Pembayaran();

        config()->set('services.midtrans.client_key', 'client-key-uji');

        $this->mock(PembayaranOnlineService::class)
            ->shouldReceive('buatAtauGunakanPending')
            ->once()
        ->andReturn($pembayaran);

    $this->mock(MidtransSnapService::class)
        ->shouldReceive('buatToken')
        ->once()
        ->with($pembayaran)
        ->andThrow(new \RuntimeException('Simulasi gangguan gateway'));

    $this->actingAs($penghuni)
        ->post(route('penghuni.tagihan.bayar-online', $tagihan))
        ->assertRedirect(route('penghuni.tagihan.show', $tagihan))
        ->assertSessionHas(
            'error',
            'Pembayaran online belum dapat diproses. Silakan coba kembali.'
        );
    }
}
