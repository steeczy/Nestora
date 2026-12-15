<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Enums\StatusTagihan;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\TagihanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian pembuatan dan daftar tagihan sewa (NST-008).
 */
class TagihanTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-14 10:00:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create([
            'status' => StatusUser::Aktif,
        ]);
    }

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatKamar(string $no = '101', StatusKamar $status = StatusKamar::Terisi): Kamar
    {
        $kamar = new Kamar([
            'no_kamar' => $no,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = $status;
        $kamar->save();

        return $kamar;
    }

    private function buatDetail(
        ?User $penghuni = null,
        ?Kamar $kamar = null,
        JenisSewa $jenisSewa = JenisSewa::Bulanan,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        ?StatusSewa $statusSewa = StatusSewa::Aktif,
        string $checkin = '2026-12-01',
        string $checkout = '2027-01-01',
        string $hargaSatuan = '1500000.00',
    ): DetailPemesanan {
        $penghuni ??= $this->penghuni();
        $kamar ??= $this->buatKamar();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-11-28';
        $pemesanan->status_pemesanan = $statusPemesanan;
        $pemesanan->total_harga = $hargaSatuan;
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => $jenisSewa->value,
            'tgl_checkin' => $checkin,
            'tgl_checkout' => $checkout,
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = $hargaSatuan;
        $detail->subtotal = $hargaSatuan;
        $detail->status_sewa = $statusSewa;
        $detail->save();

        return $detail;
    }

    public function test_tagihan_berhasil_dibuat_untuk_masa_sewa_aktif(): void
    {
        $detail = $this->buatDetail(
            jenisSewa: JenisSewa::Bulanan,
            checkin: '2026-12-01',
            checkout: '2027-01-01',
            hargaSatuan: '1500000.00',
        );

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.tagihan.buat'))
            ->assertRedirect(route('pengelola.tagihan.index'))
            ->assertSessionHas('status')
            ->assertSessionHas('ringkasan_tagihan', ['dibuat' => 1, 'dilewati' => 0]);

        $tagihan = Tagihan::firstOrFail();
        $this->assertSame($detail->getKey(), $tagihan->id_detail);
        $this->assertSame('2026-12-14', $tagihan->tgl_tagihan->format('Y-m-d'));
        $this->assertSame('2026-12-01', $tagihan->periode_tagihan->format('Y-m-d'));
        $this->assertSame('1500000.00', $tagihan->nominal_tagihan);
        $this->assertSame('2026-12-21', $tagihan->jatuh_tempo->format('Y-m-d'));
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->status_tagihan);
    }

    public function test_masa_sewa_dipesan_tidak_menghasilkan_tagihan(): void
    {
        $this->buatDetail(statusSewa: StatusSewa::Dipesan);

        $hasil = app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 0, 'dilewati' => 0], $hasil);
        $this->assertDatabaseCount('tagihan', 0);
    }

    public function test_masa_sewa_selesai_tidak_menghasilkan_tagihan(): void
    {
        $this->buatDetail(statusSewa: StatusSewa::Selesai);

        $hasil = app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 0, 'dilewati' => 0], $hasil);
        $this->assertDatabaseCount('tagihan', 0);
    }

    public function test_pengajuan_yang_belum_disetujui_tidak_menghasilkan_tagihan(): void
    {
        $this->buatDetail(
            kamar: $this->buatKamar('101'),
            statusPemesanan: StatusPemesanan::Menunggu,
            statusSewa: StatusSewa::Aktif,
        );
        $this->buatDetail(
            kamar: $this->buatKamar('102'),
            statusPemesanan: StatusPemesanan::Ditolak,
            statusSewa: StatusSewa::Aktif,
        );

        $hasil = app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 0, 'dilewati' => 0], $hasil);
        $this->assertDatabaseCount('tagihan', 0);
    }

    public function test_nominal_menggunakan_harga_satuan_bukan_tarif_kamar_terbaru(): void
    {
        $kamar = $this->buatKamar('101');
        $detail = $this->buatDetail(
            kamar: $kamar,
            jenisSewa: JenisSewa::Bulanan,
            hargaSatuan: '1250000.50',
        );

        // Tarif kamar dinaikkan setelah pemesanan dibuat.
        $kamar->harga_bulanan = 2500000;
        $kamar->save();

        app(TagihanService::class)->buatTagihanPeriodeIni();

        $tagihan = $detail->tagihan()->firstOrFail();
        $this->assertSame('1250000.50', $tagihan->nominal_tagihan);
    }

    public function test_perhitungan_periode_harian_benar(): void
    {
        $detail = $this->buatDetail(
            jenisSewa: JenisSewa::Harian,
            checkin: '2026-12-10',
            checkout: '2026-12-16',
            hargaSatuan: '100000.00',
        );

        CarbonImmutable::setTestNow('2026-12-12 09:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        CarbonImmutable::setTestNow('2026-12-15 09:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        $periode = $detail->tagihan()->orderBy('periode_tagihan')->pluck('periode_tagihan')
            ->map(fn ($tgl) => $tgl->format('Y-m-d'))
            ->all();

        $this->assertSame(['2026-12-12', '2026-12-15'], $periode);
    }

    public function test_perhitungan_periode_mingguan_benar_termasuk_parsial_akhir(): void
    {
        // 10 hari = 2 periode mingguan (7 hari + 3 hari parsial terakhir).
        $detail = $this->buatDetail(
            jenisSewa: JenisSewa::Mingguan,
            checkin: '2026-12-01',
            checkout: '2026-12-11',
            hargaSatuan: '600000.00',
        );

        CarbonImmutable::setTestNow('2026-12-05 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        CarbonImmutable::setTestNow('2026-12-10 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        $periode = $detail->tagihan()->orderBy('periode_tagihan')->pluck('periode_tagihan')
            ->map(fn ($tgl) => $tgl->format('Y-m-d'))
            ->all();

        $this->assertSame(['2026-12-01', '2026-12-08'], $periode);
        $this->assertSame(2, $detail->tagihan()->count());
    }

    public function test_perhitungan_periode_bulanan_mengikuti_anniversary_dan_akhir_bulan(): void
    {
        $detail = $this->buatDetail(
            jenisSewa: JenisSewa::Bulanan,
            checkin: '2026-01-31',
            checkout: '2026-04-15',
            hargaSatuan: '1500000.00',
        );

        // Sebelum anniversary Feb (28 Feb) -> masih periode Januari (2026-01-31).
        CarbonImmutable::setTestNow('2026-02-27 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        // Di antara 28 Feb dan 30 Mar -> periode Februari menyesuaikan akhir bulan (2026-02-28).
        CarbonImmutable::setTestNow('2026-03-15 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        // Setelah 31 Mar (anchor tetap tanggal 31, periode parsial terakhir) -> 2026-03-31.
        CarbonImmutable::setTestNow('2026-04-10 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        $periode = $detail->tagihan()->orderBy('periode_tagihan')->pluck('periode_tagihan')
            ->map(fn ($tgl) => $tgl->format('Y-m-d'))
            ->all();

        $this->assertSame(['2026-01-31', '2026-02-28', '2026-03-31'], $periode);
    }

    public function test_jatuh_tempo_tepat_tujuh_hari_kalender_dan_status_awal_belum_dibayar(): void
    {
        $this->buatDetail(checkin: '2026-12-01', checkout: '2027-01-01');

        CarbonImmutable::setTestNow('2026-12-28 23:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        $tagihan = Tagihan::firstOrFail();
        $this->assertSame('2026-12-28', $tagihan->tgl_tagihan->format('Y-m-d'));
        $this->assertSame('2027-01-04', $tagihan->jatuh_tempo->format('Y-m-d'));
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->status_tagihan);
    }

    public function test_enum_status_tagihan_mencakup_tiga_status_srs(): void
    {
        $kasus = array_map(fn (StatusTagihan $status): string => $status->value, StatusTagihan::cases());

        $this->assertSame(['belum_dibayar', 'terlambat', 'lunas'], $kasus);
        $this->assertSame('Belum Dibayar', StatusTagihan::BelumDibayar->label());
        $this->assertSame('Terlambat', StatusTagihan::Terlambat->label());
        $this->assertSame('Lunas', StatusTagihan::Lunas->label());
        $this->assertNotEmpty(StatusTagihan::BelumDibayar->badgeClass());
        $this->assertNotEmpty(StatusTagihan::Terlambat->badgeClass());
        $this->assertNotEmpty(StatusTagihan::Lunas->badgeClass());
    }

    public function test_pembuatan_ulang_tidak_menghasilkan_duplikasi(): void
    {
        $this->buatDetail(checkin: '2026-12-01', checkout: '2027-01-01');

        $service = app(TagihanService::class);
        $pertama = $service->buatTagihanPeriodeIni();
        $kedua = $service->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 1, 'dilewati' => 0], $pertama);
        $this->assertSame(['dibuat' => 0, 'dilewati' => 1], $kedua);
        $this->assertDatabaseCount('tagihan', 1);
    }

    public function test_periode_di_luar_rentang_dan_hari_checkout_tidak_ditagihkan(): void
    {
        $this->buatDetail(
            kamar: $this->buatKamar('101'),
            checkin: '2026-12-20',
            checkout: '2027-01-20',
        );
        $this->buatDetail(
            kamar: $this->buatKamar('102'),
            checkin: '2026-12-01',
            checkout: '2026-12-14', // tepat hari check-out hari ini
        );

        $hasil = app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 0, 'dilewati' => 0], $hasil);
        $this->assertDatabaseCount('tagihan', 0);
    }

    public function test_hanya_pengelola_yang_boleh_mengakses_fitur_tagihan(): void
    {
        $this->get(route('pengelola.tagihan.index'))->assertRedirect(route('login'));
        $this->post(route('pengelola.tagihan.buat'))->assertRedirect(route('login'));

        $penghuni = $this->penghuni();
        $this->actingAs($penghuni)->get(route('pengelola.tagihan.index'))->assertForbidden();
        $this->actingAs($penghuni)->post(route('pengelola.tagihan.buat'))->assertForbidden();

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.tagihan.index'))
            ->assertOk()
            ->assertSee('Tagihan Sewa')
            ->assertSee('Belum ada tagihan.');
    }

    public function test_halaman_tagihan_menampilkan_daftar_dan_navigasi_pengelola(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar('205');
        $this->buatDetail($penghuni, $kamar, checkin: '2026-12-01', checkout: '2027-01-01');

        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.tagihan.buat'))
            ->assertRedirect(route('pengelola.tagihan.index'));

        $this->actingAs($pengelola)
            ->get(route('pengelola.tagihan.index'))
            ->assertOk()
            ->assertSee($penghuni->name)
            ->assertSee('205')
            ->assertSee('Belum Dibayar')
            ->assertSee('Buat Tagihan Periode Ini');
    }

    public function test_status_terlambat_diturunkan_untuk_tampilan_tanpa_mengubah_database(): void
    {
        $detail = $this->buatDetail(checkin: '2026-11-01', checkout: '2027-01-01');

        CarbonImmutable::setTestNow('2026-12-01 10:00:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        CarbonImmutable::setTestNow('2026-12-15 10:00:00 Asia/Jakarta');

        $tagihan = $detail->tagihan()->firstOrFail();
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->status_tagihan);
        $this->assertSame(StatusTagihan::Terlambat, $tagihan->statusTampilan());

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.tagihan.index'))
            ->assertOk()
            ->assertSee('Terlambat');
    }
}
