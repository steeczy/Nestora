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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengujian riwayat pembayaran milik Penghuni (NST-014).
 */
class RiwayatPembayaranPenghuniTest extends TestCase
{
    use RefreshDatabase;

    private int $urutanKamar = 700;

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

    private function buatTagihan(
        User $user,
        string $nominal = '1000000.00',
        string $jatuhTempo = '2026-12-20',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
        ?string $noKamar = null,
    ): Tagihan {
        $kamar = $this->buatKamar($noKamar);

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

        return Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-08',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => $status,
        ]);
    }

    private function tambahPembayaranBerhasil(Tagihan $tagihan, string $jumlah, string $tgl = '2026-12-10'): Pembayaran
    {
        return Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => $tgl,
            'jumlah_bayar' => $jumlah,
            'metode' => MetodePembayaran::Tunai,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);
    }

    public function test_penghuni_dapat_melihat_riwayat_pembayaran_sendiri(): void
    {
        $penghuni = $this->penghuni('Andi');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'K01');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');

        $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Riwayat Pembayaran')
            ->assertSee('K01')
            ->assertSee('01/12/2026')
            ->assertSee('1.000.000')
            ->assertSee('10/12/2026')
            ->assertSee('400.000')
            ->assertSee('Tunai')
            ->assertSee('Berhasil')
            ->assertSee(route('penghuni.tagihan.show', $tagihan), false)
            ->assertSee('Detail');
    }

    public function test_penghuni_tidak_melihat_transaksi_penghuni_lain(): void
    {
        $saya = $this->penghuni('Saya');
        $lain = $this->penghuni('Orang Lain');

        $tagihanSaya = $this->buatTagihan($saya, noKamar: 'S01');
        $this->tambahPembayaranBerhasil($tagihanSaya, '300000.00', '2026-12-10');

        $tagihanLain = $this->buatTagihan($lain, noKamar: 'S02');
        $this->tambahPembayaranBerhasil($tagihanLain, '700000.00', '2026-12-11');

        $this->actingAs($saya)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('S01')
            ->assertSee('300.000')
            ->assertDontSee('S02')
            ->assertDontSee('700.000');
    }

    public function test_manipulasi_query_string_tidak_membuka_transaksi_penghuni_lain(): void
    {
        $saya = $this->penghuni('Saya');
        $lain = $this->penghuni('Orang Lain');

        $tagihanSaya = $this->buatTagihan($saya, noKamar: 'M01');
        $this->tambahPembayaranBerhasil($tagihanSaya, '100000.00');
        $tagihanLain = $this->buatTagihan($lain, noKamar: 'M02');
        $pembayaranLain = $this->tambahPembayaranBerhasil($tagihanLain, '900000.00', '2026-12-12');

        $this->actingAs($saya)
            ->get(route('penghuni.riwayat-pembayaran.index', [
                'penghuni_id' => $lain->getKey(),
                'id_pembayaran' => $pembayaranLain->getKey(),
                'id' => $pembayaranLain->getKey(),
            ]))
            ->assertOk()
            ->assertSee('M01')
            ->assertDontSee('M02')
            ->assertDontSee('900.000');
    }

    public function test_pemesanan_tanpa_akun_tidak_muncul_di_penghuni(): void
    {
        $penghuni = $this->penghuni('Terdaftar');
        $tagihanSendiri = $this->buatTagihan($penghuni, noKamar: 'T01');
        $this->tambahPembayaranBerhasil($tagihanSendiri, '150000.00');

        $kamar = $this->buatKamar('T02');
        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Tamu Tanpa Akun',
            'email_pemesan' => 'tamu@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '500000.00';
        $pemesanan->id_user = null;
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = '500000.00';
        $detail->subtotal = '500000.00';
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        $tagihanTamu = Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-08',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => '500000.00',
            'jatuh_tempo' => '2026-12-20',
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
        $this->tambahPembayaranBerhasil($tagihanTamu, '500000.00', '2026-12-13');

        $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('T01')
            ->assertDontSee('T02')
            ->assertDontSee('500.000');
    }

    public function test_pengelola_tidak_dapat_membuka_halaman_penghuni_dan_guest_diarahkan_ke_login(): void
    {
        $this->get(route('penghuni.riwayat-pembayaran.index'))->assertRedirect(route('login'));

        $this->actingAs($this->pengelola())
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertForbidden();
    }

    public function test_beberapa_pembayaran_satu_tagihan_muncul_sebagai_transaksi_terpisah(): void
    {
        $penghuni = $this->penghuni('Budi');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'B01');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');
        $this->tambahPembayaranBerhasil($tagihan, '600000.00', '2026-12-15');

        $response = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('10/12/2026')
            ->assertSee('400.000')
            ->assertSee('15/12/2026')
            ->assertSee('600.000');

        $daftar = $response->viewData('daftar');
        $this->assertSame(2, $daftar->total());
        $this->assertSame($tagihan->getKey(), $daftar->items()[0]->tagihan->getKey());
        $this->assertSame($tagihan->getKey(), $daftar->items()[1]->tagihan->getKey());
    }

    public function test_transaksi_gagal_tidak_dihitung_sebagai_pembayaran_diterima_dan_status_tampil_aman(): void
    {
        $penghuni = $this->penghuni('Citra');
        $tagihan = $this->buatTagihan($penghuni, nominal: '800000.00', noKamar: 'C01');

        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-12',
            'jumlah_bayar' => '800000.00',
            'metode' => 'transfer_bank',
            'bukti_bayar' => null,
            'status_transaksi' => 'gagal',
            'order_id' => 'ORD-GAGAL-PGH-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Transfer Bank')
            ->assertSee('Gagal')
            ->assertSee('800.000')
            ->assertSee('Belum Dibayar');

        $tagihanLoaded = $response->viewData('daftar')->items()[0]->tagihan;
        $this->assertSame('0.00', $tagihanLoaded->totalDibayar());
        $this->assertSame('800000.00', $tagihanLoaded->sisaTagihan());
    }

    public function test_empty_state_tampil_saat_belum_ada_pembayaran(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Belum ada riwayat pembayaran.');
    }

    public function test_pagination_lima_belas_transaksi_per_halaman(): void
    {
        $penghuni = $this->penghuni('Banyak Transaksi');
        $tagihan = $this->buatTagihan($penghuni, nominal: '5000000.00', noKamar: 'P01');

        for ($i = 1; $i <= 16; $i++) {
            $this->tambahPembayaranBerhasil(
                $tagihan,
                '100000.00',
                sprintf('2026-12-%02d', $i)
            );
        }

        $halamanSatu = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk();

        $this->assertSame(15, $halamanSatu->viewData('daftar')->count());
        $this->assertSame(16, $halamanSatu->viewData('daftar')->total());

        $halamanDua = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index', ['page' => 2]))
            ->assertOk();

        $this->assertSame(1, $halamanDua->viewData('daftar')->count());
    }

    public function test_transaksi_pending_tanpa_tanggal_bayar_tampil_aman_di_desktop_dan_mobile(): void
    {
        $penghuni = $this->penghuni('Fajar');
        $tagihan = $this->buatTagihan($penghuni, nominal: '900000.00', noKamar: 'P11');

        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => null,
            'jumlah_bayar' => '900000.00',
            'metode' => MetodePembayaran::Online,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Pending,
            'order_id' => 'ORD-PENDING-NULL-PGH-01',
        ]);

        $response = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('<td class="app-text-meta">Menunggu Pembayaran</td>', $content);
        $this->assertMatchesRegularExpression('/<dt>Tanggal Bayar<\/dt>\s*<dd>Menunggu Pembayaran<\/dd>/', $content);
        $this->assertSame(4, substr_count($content, 'Menunggu Pembayaran'));
        $this->assertStringContainsString('900.000', $content);
        $this->assertStringContainsString('Online', $content);

        $transaksi = $response->viewData('daftar')->items()[0];
        $this->assertNull($transaksi->tgl_bayar);
        $this->assertSame('0.00', $transaksi->tagihan->totalDibayar());
        $this->assertSame('900000.00', $transaksi->tagihan->sisaTagihan());
    }

    public function test_transaksi_status_lain_tanpa_tanggal_bayar_tampil_placeholder_di_desktop_dan_mobile(): void
    {
        $penghuni = $this->penghuni('Hana');
        $tagihan = $this->buatTagihan($penghuni, nominal: '900000.00', noKamar: 'P12');
        $statuses = [
            'gagal' => 'Gagal',
            'kedaluwarsa' => 'Kedaluwarsa',
            'dibatalkan' => 'Dibatalkan',
            'perlu_ditinjau' => 'Perlu Ditinjau',
        ];

        foreach ($statuses as $status => $label) {
            DB::table('pembayaran')->insert([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => null,
                'jumlah_bayar' => '100000.00',
                'metode' => 'online',
                'bukti_bayar' => null,
                'status_transaksi' => $status,
                'order_id' => 'ORD-NULL-PGH-'.$status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $content = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->getContent();

        foreach ($statuses as $label) {
            $this->assertStringContainsString($label, $content);
        }

        $this->assertSame(4, substr_count($content, '<td class="app-text-meta">—</td>'));
        $this->assertSame(4, preg_match_all('/<dt>Tanggal Bayar<\/dt>\s*<dd>—<\/dd>/', $content));
    }

    public function test_pembayaran_berhasil_dengan_tanggal_tetap_menampilkan_format_tanggal(): void
    {
        $penghuni = $this->penghuni('Indra');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'P13');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');

        $content = $this->actingAs($penghuni)
            ->get(route('penghuni.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Tunai')
            ->assertSee('Berhasil')
            ->getContent();

        $this->assertStringContainsString('<td class="app-text-meta">10/12/2026</td>', $content);
        $this->assertMatchesRegularExpression('/<dt>Tanggal Bayar<\/dt>\s*<dd>10\/12\/2026<\/dd>/', $content);
    }
}
