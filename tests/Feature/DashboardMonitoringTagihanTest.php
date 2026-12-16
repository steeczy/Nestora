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
 * Pengujian monitoring tagihan pada Dashboard Pengelola (NST-012).
 */
class DashboardMonitoringTagihanTest extends TestCase
{
    use RefreshDatabase;

    private int $urutanKamar = 100;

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
        string $jatuhTempo = '2026-12-16',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
        string $nominal = '1500000.00',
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

    public function test_pengelola_dapat_membuka_dashboard_monitoring_dan_tautan_tagihan(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Tagihan Belum Lunas')
            ->assertSee('Tagihan Terlambat')
            ->assertSee('Mendekati Jatuh Tempo')
            ->assertSee('Lihat Semua Tagihan')
            ->assertSee(route('pengelola.tagihan.index'), false);
    }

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

    public function test_ringkasan_jumlah_belum_lunas_dan_lunas_tidak_dihitung(): void
    {
        // 1 terlambat, 1 mendekati jatuh tempo, 1 belum lunas (>3 hari), 1 lunas (status), 1 lunas (nominal terpenuhi).
        $this->buatTagihan(jatuhTempo: '2026-12-10', status: StatusTagihan::Terlambat);
        $this->buatTagihan(jatuhTempo: '2026-12-17', status: StatusTagihan::BelumDibayar);
        $this->buatTagihan(jatuhTempo: '2026-12-25', status: StatusTagihan::BelumDibayar);
        $this->buatTagihan(jatuhTempo: '2026-12-10', status: StatusTagihan::Lunas);

        $lunasDariAkumulasi = $this->buatTagihan(
            jatuhTempo: '2026-12-10',
            status: StatusTagihan::BelumDibayar,
            nominal: '1000000.00',
        );
        $this->tambahPembayaranBerhasil($lunasDariAkumulasi, '1000000.00');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk();

        $response->assertViewHas('ringkasan', [
            'belum_lunas' => 3,
            'terlambat' => 1,
            'mendekati_jatuh_tempo' => 1,
        ]);
    }

    public function test_batas_tanggal_mendekati_jatuh_tempo_hari_ini_tiga_hari_dan_empat_hari(): void
    {
        $hariIni = $this->buatTagihan($this->penghuni('Due Hari Ini'), jatuhTempo: '2026-12-15');
        $hPlusTiga = $this->buatTagihan($this->penghuni('Due H Plus Tiga'), jatuhTempo: '2026-12-18');
        $hPlusEmpat = $this->buatTagihan($this->penghuni('Due H Plus Empat'), jatuhTempo: '2026-12-19');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Due Hari Ini')
            ->assertSee('Due H Plus Tiga')
            ->assertDontSee('Due H Plus Empat');

        $mendekati = $response->viewData('mendekatiJatuhTempo');
        $ids = array_column($mendekati, 'id_tagihan');

        $this->assertSame([$hariIni->getKey(), $hPlusTiga->getKey()], $ids);
        $this->assertNotContains($hPlusEmpat->getKey(), $ids);
    }

    public function test_jatuh_tempo_kemarin_masuk_terlambat_meski_status_db_masih_belum_dibayar_dan_lunas_tidak_masuk(): void
    {
        // Simulasi scheduler belum berjalan: status DB masih BelumDibayar tetapi jatuh_tempo kemarin.
        $terlambatKemarin = $this->buatTagihan(
            $this->penghuni('Budi Terlambat'),
            jatuhTempo: '2026-12-14',
            status: StatusTagihan::BelumDibayar,
        );
        $this->buatTagihan(
            $this->penghuni('Sari Lunas'),
            jatuhTempo: '2026-12-14',
            status: StatusTagihan::Lunas,
        );

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Budi Terlambat')
            ->assertSee('Terlambat')
            ->assertDontSee('Sari Lunas');

        $daftarTerlambat = $response->viewData('terlambat');
        $this->assertCount(1, $daftarTerlambat);
        $this->assertSame($terlambatKemarin->getKey(), $daftarTerlambat[0]['id_tagihan']);
        $this->assertSame(StatusTagihan::Terlambat, $daftarTerlambat[0]['status']);
    }

    public function test_pembayaran_parsial_dan_akumulasi_berhasil_dihitung_benar(): void
    {
        $tagihan = $this->buatTagihan(
            $this->penghuni('Rani Parsial'),
            jatuhTempo: '2026-12-17',
            nominal: '1500000.00',
        );
        $this->tambahPembayaranBerhasil($tagihan, '300000.00');
        $this->tambahPembayaranBerhasil($tagihan, '250000.00');

        // Pembayaran gagal/pending tidak boleh mengurangi sisa.
        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-14',
            'jumlah_bayar' => '950000.00',
            'metode' => 'transfer',
            'bukti_bayar' => null,
            'status_transaksi' => 'gagal',
            'order_id' => 'ORD-GAGAL-01',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Rani Parsial')
            ->assertSee('550.000')
            ->assertSee('950.000');

        $item = $response->viewData('mendekatiJatuhTempo')[0];
        $this->assertSame('550000.00', $item['total_dibayar']);
        $this->assertSame('950000.00', $item['sisa_tagihan']);
    }

    public function test_pemesanan_multi_kamar_tidak_menggandakan_tagihan(): void
    {
        $penghuni = $this->penghuni('Dewi Multi');
        $kamarSatu = $this->buatKamar('301');
        $kamarDua = $this->buatKamar('302');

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

        $tagihan = Tagihan::query()->create([
            'id_detail' => $detailSatu->getKey(),
            'tgl_tagihan' => '2026-12-09',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => '1500000.00',
            'jatuh_tempo' => '2026-12-16',
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
        $this->tambahPembayaranBerhasil($tagihan, '200000.00');
        $this->tambahPembayaranBerhasil($tagihan, '300000.00');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk();

        $response->assertViewHas('ringkasan', [
            'belum_lunas' => 1,
            'terlambat' => 0,
            'mendekati_jatuh_tempo' => 1,
        ]);

        $daftar = $response->viewData('mendekatiJatuhTempo');
        $this->assertCount(1, $daftar);
        $this->assertSame('301', $daftar[0]['no_kamar']);
        $this->assertSame('500000.00', $daftar[0]['total_dibayar']);
    }

    public function test_nama_penghuni_memakai_fallback_nama_pemesan_jika_user_null(): void
    {
        $this->buatTagihan(
            jatuhTempo: '2026-12-16',
            namaPemesan: 'Pemesan Fallback',
            tanpaUser: true,
            noKamar: '401',
        );

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Pemesan Fallback')
            ->assertSee('401');
    }

    public function test_empty_state_tampil_saat_tidak_ada_tagihan_kritis(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Tidak ada tagihan yang mendekati jatuh tempo dalam 3 hari ke depan.')
            ->assertSee('Tidak ada tagihan terlambat saat ini.');
    }

    public function test_masing_masing_daftar_dibatasi_maksimal_sepuluh_dan_ringkasan_menghitung_semua(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $hariTerlambat = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
            $this->buatTagihan(jatuhTempo: "2026-12-{$hariTerlambat}");

            $hariDekat = 15 + ($i % 4); // 2026-12-15 .. 2026-12-18
            $this->buatTagihan(jatuhTempo: "2026-12-{$hariDekat}");
        }

        $pengelola = $this->pengelola();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->actingAs($pengelola)
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('Menampilkan 10 dari 12 tagihan');

        $jumlahQuery = count(DB::getQueryLog());
        DB::disableQueryLog();

        // 20 baris di dua daftar tidak boleh memicu N+1 query.
        $this->assertLessThanOrEqual(8, $jumlahQuery);

        $response->assertViewHas('ringkasan', [
            'belum_lunas' => 24,
            'terlambat' => 12,
            'mendekati_jatuh_tempo' => 12,
        ]);

        $terlambat = $response->viewData('terlambat');
        $mendekati = $response->viewData('mendekatiJatuhTempo');

        $this->assertCount(10, $terlambat);
        $this->assertCount(10, $mendekati);
        $this->assertSame('2026-12-01', $terlambat[0]['jatuh_tempo']->format('Y-m-d'));
        $this->assertSame('2026-12-10', $terlambat[9]['jatuh_tempo']->format('Y-m-d'));
        $this->assertSame('2026-12-15', $mendekati[0]['jatuh_tempo']->format('Y-m-d'));
    }

    public function test_perhitungan_tanggal_menggunakan_asia_jakarta_meski_utc_masih_hari_sebelumnya(): void
    {
        // 2026-12-14 20:00 UTC = 2026-12-15 03:00 Asia/Jakarta (sudah melewati 2026-12-14).
        CarbonImmutable::setTestNow('2026-12-14 20:00:00 UTC');

        $this->buatTagihan($this->penghuni('Zona Jakarta'), jatuhTempo: '2026-12-14');

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.dashboard'))
            ->assertOk();

        $response->assertViewHas('ringkasan', [
            'belum_lunas' => 1,
            'terlambat' => 1,
            'mendekati_jatuh_tempo' => 0,
        ]);
    }
}
