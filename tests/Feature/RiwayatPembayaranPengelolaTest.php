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
 * Pengujian riwayat tagihan dan pembayaran seluruh penghuni untuk Pengelola (NST-014).
 */
class RiwayatPembayaranPengelolaTest extends TestCase
{
    use RefreshDatabase;

    private int $urutanKamar = 500;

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
        ?User $penghuni = null,
        string $nominal = '1000000.00',
        string $jatuhTempo = '2026-12-20',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
        ?string $namaPemesan = null,
        bool $tanpaUser = false,
        ?string $noKamar = null,
    ): Tagihan {
        $user = $tanpaUser ? null : ($penghuni ?? $this->penghuni());
        $kamar = $this->buatKamar($noKamar);

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $namaPemesan ?? $user?->name ?? 'Calon Tanpa Akun',
            'email_pemesan' => $user?->email ?? "pemesan{$this->urutanKamar}@nestora.test",
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $user?->getKey();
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

    public function test_pengelola_dapat_membuka_halaman_riwayat_pembayaran(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Riwayat Pembayaran')
            ->assertSee('Filter Penghuni')
            ->assertSee('Semua Penghuni');
    }

    public function test_guest_diarahkan_ke_login_dan_penghuni_mendapat_403(): void
    {
        $this->get(route('pengelola.riwayat-pembayaran.index'))->assertRedirect(route('login'));

        $this->actingAs($this->penghuni())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertForbidden();
    }

    public function test_menampilkan_tagihan_seluruh_penghuni_dan_tagihan_tanpa_pembayaran_tetap_tampil(): void
    {
        $andi = $this->penghuni('Andi');
        $siti = $this->penghuni('Siti');
        $this->buatTagihan($andi, nominal: '1000000.00', noKamar: 'K01');
        $this->buatTagihan($siti, nominal: '1200000.00', noKamar: 'K02');

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Andi')
            ->assertSee('Siti')
            ->assertSee('K01')
            ->assertSee('K02')
            ->assertSee('Belum ada transaksi pembayaran untuk tagihan ini.');
    }

    public function test_satu_tagihan_dengan_beberapa_transaksi_ditampilkan_terpisah(): void
    {
        $penghuni = $this->penghuni('Budi');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'K10');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');
        $this->tambahPembayaranBerhasil($tagihan, '600000.00', '2026-12-15');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('10/12/2026')
            ->assertSee('400.000')
            ->assertSee('15/12/2026')
            ->assertSee('600.000')
            ->assertSee('Tunai')
            ->assertSee('Berhasil');

        $daftar = $response->viewData('daftar');
        $this->assertSame(1, $daftar->total());
        $this->assertCount(2, $daftar->items()[0]->pembayaran);
        $this->assertSame('1000000.00', $daftar->items()[0]->totalDibayar());
        $this->assertSame('0.00', $daftar->items()[0]->sisaTagihan());
    }

    public function test_filter_penghuni_hanya_menampilkan_tagihan_penghuni_terpilih(): void
    {
        $andi = $this->penghuni('Andi Filter');
        $siti = $this->penghuni('Siti Lain');
        $this->buatTagihan($andi, noKamar: 'F01');
        $this->buatTagihan($siti, noKamar: 'F02');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index', ['penghuni_id' => $andi->getKey()]))
            ->assertOk()
            ->assertSee('Andi Filter')
            ->assertSee('F01')
            ->assertDontSee('F02');

        $this->assertSame(1, $response->viewData('daftar')->total());
        $this->assertSame('F01', $response->viewData('daftar')->items()[0]->detailPemesanan->kamar->no_kamar);
    }

    public function test_pemesanan_tanpa_akun_tetap_tampil_dengan_nama_pemesan_dan_keterangan(): void
    {
        $this->buatTagihan(
            tanpaUser: true,
            namaPemesan: 'Tamu Tanpa Akun',
            noKamar: 'N01',
        );

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Tamu Tanpa Akun')
            ->assertSee('N01')
            ->assertSee('Akun belum terhubung');
    }

    public function test_total_pembayaran_hanya_menghitung_transaksi_berhasil(): void
    {
        $penghuni = $this->penghuni('Rina');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'T01');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');

        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-11',
            'jumlah_bayar' => '600000.00',
            'metode' => 'tunai',
            'bukti_bayar' => null,
            'status_transaksi' => 'pending',
            'order_id' => 'ORD-PENDING-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('400.000')
            ->assertSee('600.000')
            ->assertSee('Menunggu Pembayaran')
            ->assertSee('Berhasil');

        $item = $response->viewData('daftar')->items()[0];
        $this->assertSame('400000.00', $item->totalDibayar());
        $this->assertSame('600000.00', $item->sisaTagihan());
    }

    public function test_nilai_status_transaksi_dan_metode_tidak_dikenal_tidak_menimbulkan_error(): void
    {
        $penghuni = $this->penghuni('Rani');
        $tagihan = $this->buatTagihan($penghuni, nominal: '750000.00', noKamar: 'U01');

        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-12',
            'jumlah_bayar' => '250000.00',
            'metode' => 'transfer_bank',
            'bukti_bayar' => null,
            'status_transaksi' => 'kedaluwarsa',
            'order_id' => 'ORD-UNKNOWN-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Transfer Bank')
            ->assertSee('Kedaluwarsa')
            ->assertSee('250.000');
    }

    public function test_pagination_lima_belas_tagihan_per_halaman(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->buatTagihan(
                $this->penghuni('Penghuni '.$i),
                noKamar: sprintf('PG%02d', $i),
            );
        }

        $pengelola = $this->pengelola();

        $halamanSatu = $this->actingAs($pengelola)
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk();

        $this->assertSame(15, $halamanSatu->viewData('daftar')->count());
        $this->assertSame(16, $halamanSatu->viewData('daftar')->total());

        $halamanDua = $this->actingAs($pengelola)
            ->get(route('pengelola.riwayat-pembayaran.index', ['page' => 2]))
            ->assertOk();

        $this->assertSame(1, $halamanDua->viewData('daftar')->count());
    }

    public function test_transaksi_pending_tanpa_tanggal_bayar_tampil_aman_di_desktop_dan_mobile(): void
    {
        $penghuni = $this->penghuni('Dedi');
        $tagihan = $this->buatTagihan($penghuni, nominal: '900000.00', noKamar: 'P01');

        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => null,
            'jumlah_bayar' => '900000.00',
            'metode' => MetodePembayaran::Online,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Pending,
            'order_id' => 'ORD-PENDING-NULL-PGL-01',
        ]);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString('<td class="px-3 app-text-meta">Menunggu Pembayaran</td>', $content);
        $this->assertStringContainsString('<div class="riwayat-tx-card-month">Menunggu Pembayaran</div>', $content);
        $this->assertSame(4, substr_count($content, 'Menunggu Pembayaran'));
        $this->assertStringContainsString('900.000', $content);
        $this->assertStringContainsString('Online', $content);

        $item = $response->viewData('daftar')->items()[0];
        $this->assertSame('0.00', $item->totalDibayar());
        $this->assertSame('900000.00', $item->sisaTagihan());
        $this->assertNull($item->pembayaran->first()->tgl_bayar);
    }

    public function test_transaksi_status_lain_tanpa_tanggal_bayar_tampil_placeholder_di_desktop_dan_mobile(): void
    {
        $penghuni = $this->penghuni('Eka');
        $tagihan = $this->buatTagihan($penghuni, nominal: '900000.00', noKamar: 'P02');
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
                'order_id' => 'ORD-NULL-PGL-'.$status,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $content = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->getContent();

        foreach ($statuses as $label) {
            $this->assertStringContainsString($label, $content);
        }

        $this->assertSame(4, substr_count($content, '<td class="px-3 app-text-meta">—</td>'));
        $this->assertSame(4, substr_count($content, '<div class="riwayat-tx-card-month">—</div>'));
    }

    public function test_pembayaran_berhasil_dengan_tanggal_tetap_menampilkan_format_tanggal(): void
    {
        $penghuni = $this->penghuni('Gina');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'P03');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00', '2026-12-10');

        $content = $this->actingAs($this->pengelola())
            ->get(route('pengelola.riwayat-pembayaran.index'))
            ->assertOk()
            ->assertSee('Tunai')
            ->assertSee('Berhasil')
            ->getContent();

        $this->assertStringContainsString('<td class="px-3 app-text-meta">10/12/2026</td>', $content);
        $this->assertStringContainsString('<div class="riwayat-tx-card-month">10/12/2026</div>', $content);
    }
}
