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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengujian laporan keuangan bulanan untuk Pengelola Kost (NST-015, FR-15).
 */
class LaporanKeuanganTest extends TestCase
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

    private function penghuni(string $nama = 'Penghuni Kost', string $noHp = '081234567890'): User
    {
        return User::factory()->create([
            'name' => $nama,
            'no_hp' => $noHp,
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatKamar(?string $nomor = null, string $tipe = 'Standard', string $hargaBulanan = '1500000'): Kamar
    {
        $this->urutanKamar++;
        $kamar = new Kamar([
            'no_kamar' => $nomor ?? (string) $this->urutanKamar,
            'tipe' => $tipe,
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => $hargaBulanan,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        return $kamar;
    }

    private function buatTagihan(
        ?User $penghuni = null,
        string $nominal = '1000000.00',
        string $periode = '2026-12',
        string $jatuhTempo = '2026-12-20',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
        ?string $namaPemesan = null,
        bool $tanpaUser = false,
        ?string $noKamar = null,
        string $hargaKamar = '1500000',
    ): Tagihan {
        $user = $tanpaUser ? null : ($penghuni ?? $this->penghuni());
        $kamar = $this->buatKamar($noKamar, hargaBulanan: $hargaKamar);

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $namaPemesan ?? $user?->name ?? 'Calon Tanpa Akun',
            'email_pemesan' => $user?->email ?? "pemesan{$this->urutanKamar}@nestora.test",
            'no_hp_pemesan' => $user?->no_hp ?? '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = $periode.'-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $user?->getKey();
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
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => $status,
        ]);
    }

    private function tambahPembayaran(
        Tagihan $tagihan,
        string $jumlah,
        string $tgl = '2026-12-10',
        string $status = 'berhasil',
        string $metode = 'tunai',
        ?string $orderId = null,
    ): Pembayaran|int {
        if ($status === StatusTransaksiPembayaran::Berhasil->value) {
            return Pembayaran::query()->create([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => $tgl,
                'jumlah_bayar' => $jumlah,
                'metode' => $metode,
                'bukti_bayar' => null,
                'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
                'order_id' => $orderId,
            ]);
        }

        return DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => $tgl,
            'jumlah_bayar' => $jumlah,
            'metode' => $metode,
            'bukti_bayar' => null,
            'status_transaksi' => $status,
            'order_id' => $orderId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function buatDetailPemesananMultiKamar(User $penghuni, string $periode = '2026-12'): array
    {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => $penghuni->no_hp ?? '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = $periode.'-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '2000000.00';
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $daftar = [];
        foreach (['MKA', 'MKB'] as $i => $noKamar) {
            $kamar = $this->buatKamar($noKamar);
            $detail = new DetailPemesanan([
                'id_kamar' => $kamar->getKey(),
                'jenis_sewa' => JenisSewa::Bulanan->value,
                'tgl_checkin' => $periode.'-01',
                'tgl_checkout' => CarbonImmutable::parse($periode.'-01')->addMonth()->toDateString(),
            ]);
            $detail->id_pemesanan = $pemesanan->getKey();
            $detail->jumlah_periode = 1;
            $detail->harga_satuan = '1000000.00';
            $detail->subtotal = '1000000.00';
            $detail->status_sewa = StatusSewa::Aktif;
            $detail->save();

            $daftar[] = Tagihan::query()->create([
                'id_detail' => $detail->getKey(),
                'tgl_tagihan' => $periode.'-08',
                'periode_tagihan' => $periode.'-01',
                'nominal_tagihan' => '1000000.00',
                'jatuh_tempo' => '2026-12-20',
                'status_tagihan' => StatusTagihan::BelumDibayar,
            ]);
        }

        return $daftar;
    }

    // ------------------------------------------------------------ authorization

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get(route('pengelola.laporan-keuangan.index'))->assertRedirect(route('login'));
    }

    public function test_penghuni_mendapat_403(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('pengelola.laporan-keuangan.index'))
            ->assertForbidden();
    }

    public function test_pengelola_dapat_membuka_laporan(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index'))
            ->assertOk()
            ->assertSee('Laporan Keuangan');
    }

    // ------------------------------------------------------------- total tagihan

    public function test_total_tagihan_hanya_periode_terpilih_dan_snapshot_nominal_bukan_tarif_kamar(): void
    {
        $tagihan = $this->buatTagihan(nominal: '1000000.00', hargaKamar: '1500000', noKamar: 'T01');
        $this->buatTagihan(nominal: '750000.00', periode: '2027-01', noKamar: 'T02');

        // Ubah tarif kamar terbaru; laporan harus tetap memakai nominal_tagihan tersimpan.
        $tagihan->detailPemesanan->kamar->update(['harga_bulanan' => '9999999']);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $ringkasan = $response->viewData('ringkasan');
        $this->assertSame('1000000.00', $ringkasan['totalTagihan']);
        $this->assertSame(1, $ringkasan['jumlahTagihan']);
    }

    public function test_tagihan_periode_lain_tidak_ikut_terhitung(): void
    {
        $this->buatTagihan(nominal: '800000.00', periode: '2026-11', noKamar: 'T03');
        $this->buatTagihan(nominal: '900000.00', periode: '2027-01', noKamar: 'T04');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $this->assertSame('0.00', $response->viewData('ringkasan')['totalTagihan']);
        $this->assertSame(0, $response->viewData('ringkasan')['jumlahTagihan']);
    }

    // ---------------------------------------------------------- total pembayaran

    public function test_pembayaran_hanya_menghitung_transaksi_berhasil_dan_berdasarkan_tgl_bayar(): void
    {
        $tagihanNov = $this->buatTagihan(nominal: '1000000.00', periode: '2026-11', noKamar: 'P01');
        $tagihanDes = $this->buatTagihan(nominal: '1000000.00', periode: '2026-12', noKamar: 'P02');

        // Pembayaran tagihan November yang diterima bulan Desember masuk laporan Desember.
        $this->tambahPembayaran($tagihanNov, '400000.00', '2026-12-05');
        // Pembayaran tagihan Desember diterima Desember.
        $this->tambahPembayaran($tagihanDes, '300000.00', '2026-12-10');
        // Transaksi non-berhasil tidak dihitung.
        $this->tambahPembayaran($tagihanDes, '200000.00', '2026-12-11', 'pending', orderId: 'ORD-PENDING');
        $this->tambahPembayaran($tagihanDes, '150000.00', '2026-12-12', 'gagal', orderId: 'ORD-GAGAL');
        $this->tambahPembayaran($tagihanDes, '100000.00', '2026-12-13', 'kedaluwarsa', orderId: 'ORD-KEDALUWARSA');
        // Pembayaran berhasil di luar periode tidak dihitung.
        $this->tambahPembayaran($tagihanDes, '500000.00', '2026-11-30');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $this->assertSame('700000.00', $response->viewData('ringkasan')['totalDiterima']);
    }

    public function test_pembayaran_parsial_400_dan_300_dari_1_juta_menyisakan_300_ribu(): void
    {
        $tagihan = $this->buatTagihan(nominal: '1000000.00', noKamar: 'T05');
        $this->tambahPembayaran($tagihan, '400000.00', '2026-12-05');
        $this->tambahPembayaran($tagihan, '300000.00', '2026-12-10');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $ringkasan = $response->viewData('ringkasan');
        $this->assertSame('1000000.00', $ringkasan['totalTagihan']);
        $this->assertSame('700000.00', $ringkasan['totalDiterima']);
        $this->assertSame('300000.00', $ringkasan['totalTunggakan']);

        $daftar = $response->viewData('tunggakan');
        $this->assertSame(1, $daftar->total());
        $item = $daftar->items()[0];
        $this->assertSame('300000.00', $item['sisa_tagihan']);
        $this->assertSame('700000.00', $item['total_dibayar']);
        $this->assertSame(StatusTagihan::BelumDibayar, $item['tagihan']->statusTampilan());
    }

    public function test_pembayaran_penuh_menghasilkan_sisa_nol_dan_tagihan_tidak_masuk_tunggakan(): void
    {
        $tagihan = $this->buatTagihan(nominal: '750000.00', status: StatusTagihan::Lunas, noKamar: 'T06');
        $this->tambahPembayaran($tagihan, '750000.00', '2026-12-06');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $this->assertSame('0.00', $response->viewData('ringkasan')['totalTunggakan']);
        $this->assertSame('750000.00', $response->viewData('ringkasan')['totalDiterima']);
        $this->assertSame(0, $response->viewData('tunggakan')->total());
    }

    public function test_banyak_pembayaran_tidak_menggandakan_nominal_tagihan_maupun_tunggakan(): void
    {
        $tagihan = $this->buatTagihan(nominal: '1200000.00', noKamar: 'T07');
        $this->tambahPembayaran($tagihan, '300000.00', '2026-12-01');
        $this->tambahPembayaran($tagihan, '300000.00', '2026-12-02');
        $this->tambahPembayaran($tagihan, '200000.00', '2026-12-03');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $ringkasan = $response->viewData('ringkasan');
        $this->assertSame('1200000.00', $ringkasan['totalTagihan']);
        $this->assertSame('800000.00', $ringkasan['totalDiterima']);
        $this->assertSame('400000.00', $ringkasan['totalTunggakan']);
        $this->assertSame(1, $response->viewData('tunggakan')->total());
    }

    // ----------------------------------------------------------------- tunggakan

    public function test_tagihan_belum_jatuh_tempo_tampil_belum_dibayar_dan_terlambat_sesuai_status_tampilan(): void
    {
        $this->buatTagihan(nominal: '500000.00', jatuhTempo: '2026-12-25', noKamar: 'T08');
        $this->buatTagihan(nominal: '600000.00', jatuhTempo: '2026-12-10', noKamar: 'T09');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $daftar = collect($response->viewData('tunggakan')->items());
        $statusPerKamar = $daftar->mapWithKeys(fn (array $baris): array => [$baris['no_kamar'] => $baris['status']]);

        $this->assertSame(StatusTagihan::BelumDibayar, $statusPerKamar['T08']);
        $this->assertSame(StatusTagihan::Terlambat, $statusPerKamar['T09']);
        $this->assertSame('1100000.00', $response->viewData('ringkasan')['totalTunggakan']);
    }

    public function test_tunggakan_memakai_seluruh_pembayaran_berhasil_tagihan_bukan_hanya_pembayaran_bulan_laporan(): void
    {
        $tagihan = $this->buatTagihan(nominal: '1000000.00', periode: '2026-12', noKamar: 'T10');
        // Dibayar bulan sebelumnya; tetap mengurangi sisa tagihan periode Desember.
        $this->tambahPembayaran($tagihan, '400000.00', '2026-11-20');
        $this->tambahPembayaran($tagihan, '200000.00', '2026-12-05', 'pending', orderId: 'ORD-T10-PENDING');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $this->assertSame('600000.00', $response->viewData('ringkasan')['totalTunggakan']);
        $this->assertSame('0.00', $response->viewData('ringkasan')['totalDiterima']);
        $this->assertSame('400000.00', $response->viewData('tunggakan')->items()[0]['total_dibayar']);
        $this->assertSame('600000.00', $response->viewData('tunggakan')->items()[0]['sisa_tagihan']);
    }

    // ----------------------------------------------------------- daftar penghuni

    public function test_penghuni_dengan_akun_tampil_nama_akun_dan_tanpa_akun_tetap_tampil_dengan_nama_pemesan(): void
    {
        $penghuni = $this->penghuni('Siti Akun', noHp: '081111111111');
        $this->buatTagihan($penghuni, nominal: '500000.00', noKamar: 'T11');
        $this->buatTagihan(null, nominal: '600000.00', namaPemesan: 'Tamu Tanpa Akun', tanpaUser: true, noKamar: 'T12');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Siti Akun')
            ->assertSee('081111111111')
            ->assertSee('Tamu Tanpa Akun')
            ->assertSee('T11')
            ->assertSee('T12');

        $daftar = collect($response->viewData('tunggakan')->items());
        $this->assertSame(2, $daftar->count());
        $this->assertSame('Tamu Tanpa Akun', $daftar->firstWhere('no_kamar', 'T12')['nama_penghuni']);
    }

    public function test_pemesanan_multi_kamar_tidak_duplikasi_tagihan(): void
    {
        $penghuni = $this->penghuni('Andi Multi');
        [$tagihanA, $tagihanB] = $this->buatDetailPemesananMultiKamar($penghuni);
        $this->tambahPembayaran($tagihanA, '400000.00');
        $this->tambahPembayaran($tagihanB, '300000.00');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $ringkasan = $response->viewData('ringkasan');
        $this->assertSame('2000000.00', $ringkasan['totalTagihan']);
        $this->assertSame('700000.00', $ringkasan['totalDiterima']);
        $this->assertSame('1300000.00', $ringkasan['totalTunggakan']);
        $this->assertSame(2, $response->viewData('tunggakan')->total());
    }

    // ------------------------------------------------------------------- periode

    public function test_default_periode_adalah_bulan_berjalan_asia_jakarta(): void
    {
        $this->buatTagihan(nominal: '500000.00', periode: '2026-12', noKamar: 'T13');
        $this->buatTagihan(nominal: '700000.00', periode: '2026-11', noKamar: 'T14');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index'))
            ->assertOk();

        $this->assertSame('2026-12', $response->viewData('periode'));
        $this->assertSame('500000.00', $response->viewData('ringkasan')['totalTagihan']);
    }

    public function test_periode_berupa_array_ditolak_dengan_pesan_validasi(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => ['2026-12']]))
            ->assertStatus(422)
            ->assertSee('Format periode harus YYYY-MM, misalnya 2026-12.');
    }

    public function test_filter_periode_invalid_ditolak_dengan_pesan_validasi(): void
    {
        $pengelola = $this->pengelola();

        $kasus = [
            '2026-13' => 'Bulan harus antara 01 dan 12.',
            '2026-00' => 'Bulan harus antara 01 dan 12.',
            'abc' => 'Format periode harus YYYY-MM, misalnya 2026-12.',
            '2026-1' => 'Format periode harus YYYY-MM, misalnya 2026-12.',
            '1999-12' => 'Tahun harus di antara 2000 dan 2100.',
            '2101-01' => 'Tahun harus di antara 2000 dan 2100.',
        ];

        foreach ($kasus as $invalid => $pesan) {
            $this->actingAs($pengelola)
                ->get(route('pengelola.laporan-keuangan.index', ['periode' => $invalid]))
                ->assertStatus(422)
                ->assertSee($pesan);
        }
    }

    public function test_query_string_periode_dipertahankan_pada_pagination(): void
    {
        for ($i = 1; $i <= 16; $i++) {
            $this->buatTagihan(nominal: '100000.00', noKamar: sprintf('PG%02d', $i));
        }

        $pengelola = $this->pengelola();
        $halamanSatu = $this->actingAs($pengelola)
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk();

        $this->assertSame(15, $halamanSatu->viewData('tunggakan')->count());
        $this->assertSame(16, $halamanSatu->viewData('tunggakan')->total());
        $this->assertStringContainsString('periode=2026-12', $halamanSatu->viewData('tunggakan')->nextPageUrl() ?? '');

        $halamanDua = $this->actingAs($pengelola)
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12', 'page' => 2]))
            ->assertOk();

        $this->assertSame(1, $halamanDua->viewData('tunggakan')->count());
    }

    // -------------------------------------------------------------------- metode

    public function test_rekap_metode_hanya_menghitung_tunai_berhasil_dan_online_tidak_ditampilkan_sebagai_transaksi_nyata(): void
    {
        $tagihan = $this->buatTagihan(nominal: '1000000.00', noKamar: 'T15');
        $this->tambahPembayaran($tagihan, '250000.00', '2026-12-05', 'berhasil', 'tunai');
        $this->tambahPembayaran($tagihan, '350000.00', '2026-12-06', 'pending', 'online', 'ORD-ONLINE-PENDING');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Tunai')
            ->assertSee('Belum tersedia — menunggu integrasi NST-010')
            ->assertDontSee('350.000');

        $metode = $response->viewData('ringkasan')['metode'];
        $this->assertCount(1, $metode);
        $this->assertSame('tunai', $metode[0]['metode']);
        $this->assertSame('250000.00', $metode[0]['total']);
        $this->assertSame('250000.00', $response->viewData('ringkasan')['totalDiterima']);
    }

    // ----------------------------------------------------------------------- UI

    public function test_empty_state_belum_ada_tagihan_dan_tidak_ada_tunggakan_dibedakan(): void
    {
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Belum ada data tagihan pada periode ini.');

        $tagihan = $this->buatTagihan(nominal: '500000.00', status: StatusTagihan::Lunas, noKamar: 'L01');
        $this->tambahPembayaran($tagihan, '500000.00');

        $this->actingAs($pengelola)
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Tidak ada tagihan yang belum lunas pada periode ini.')
            ->assertDontSee('Belum ada data tagihan pada periode ini.');
    }

    public function test_ringkasan_format_rupiah_dan_struktur_responsif_serta_menu_pengelola_aktif(): void
    {
        $penghuni = $this->penghuni('Budi UI');
        $tagihan = $this->buatTagihan($penghuni, nominal: '1000000.00', noKamar: 'UI1');
        $this->tambahPembayaran($tagihan, '250000.00');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index', ['periode' => '2026-12']))
            ->assertOk()
            ->assertSee('Rp')
            ->assertSee('1.000.000')
            ->assertSee('250.000')
            ->assertSee('750.000')
            ->assertSee('Laporan Keuangan')
            ->assertSee('app-mobile-list', false)
            ->assertSee('app-mobile-card', false)
            ->assertSee('table-responsive', false);

        // Menu Pengelola ada di desktop dan mobile dengan active state yang benar.
        $response->assertSee('nav-link px-3 py-2 active', false);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.laporan-keuangan.index'))
            ->assertOk()
            ->assertSee('href="'.route('pengelola.laporan-keuangan.index').'"', false);
    }

    public function test_penghuni_tidak_menlihat_menu_laporan_keuangan(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertDontSee('Laporan Keuangan');
    }
}
