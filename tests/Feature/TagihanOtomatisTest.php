<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Enums\StatusTagihan;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\TagihanService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pembuatan tagihan otomatis: saat persetujuan check-in dan via scheduler.
 */
class TagihanOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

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

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatKamar(string $no = '101', StatusKamar $status = StatusKamar::Dipesan): Kamar
    {
        $kamar = new Kamar([
            'no_kamar' => $no,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur',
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
        ?User $pemilik = null,
        ?Kamar $kamar = null,
        JenisSewa $jenisSewa = JenisSewa::Bulanan,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        StatusSewa $statusSewa = StatusSewa::Dipesan,
        string $checkin = '2026-12-08',
        string $checkout = '2027-01-08',
        string $hargaSatuan = '1500000.00',
        ?StatusPengajuan $statusPengajuan = null,
    ): DetailPemesanan {
        $this->urutan++;
        $kamar ??= $this->buatKamar((string) (100 + $this->urutan));

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $pemilik?->name ?? 'Calon Penghuni',
            'email_pemesan' => $pemilik?->email ?? "calon{$this->urutan}@nestora.test",
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = $statusPemesanan;
        $pemesanan->total_harga = $hargaSatuan;
        $pemesanan->forceFill(['id_user' => $pemilik?->getKey()]);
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
        $detail->forceFill(['status_pengajuan_checkin' => $statusPengajuan]);
        $detail->save();

        return $detail;
    }

    public function test_persetujuan_checkin_membuat_tagihan_pertama_dan_notifikasi(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, checkin: '2026-12-08', checkout: '2027-01-08', hargaSatuan: '1500000.00');
        $service = app(CheckinService::class);

        $service->ajukan($penghuni, $detail);
        $service->setujui($detail);

        $tagihan = Tagihan::query()->firstOrFail();
        $this->assertSame($detail->getKey(), $tagihan->id_detail);
        $this->assertSame('2026-12-08', $tagihan->periode_tagihan->format('Y-m-d'));
        $this->assertSame('2026-12-08', $tagihan->tgl_tagihan->format('Y-m-d'));
        $this->assertSame('2026-12-15', $tagihan->jatuh_tempo->format('Y-m-d'));
        $this->assertSame('1500000.00', $tagihan->nominal_tagihan);
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->status_tagihan);
        $this->assertSame(1, Tagihan::query()->where('id_detail', $detail->getKey())->count());

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'tagihan_dibuat')
            ->where('id_user', $penghuni->getKey())
            ->where('id_tagihan', $tagihan->getKey())
            ->first();

        $this->assertNotNull($notifikasi);
        $this->assertStringContainsString('Tagihan baru', $notifikasi->pesan);
    }

    public function test_persetujuan_checkin_tidak_membuat_tagihan_penghuni_lain(): void
    {
        $penghuniA = $this->penghuni();
        $detailA = $this->buatDetail($penghuniA, checkin: '2026-12-08', checkout: '2027-01-08');
        $detailB = $this->buatDetail($this->penghuni(), checkin: '2026-12-08', checkout: '2027-01-08', statusSewa: StatusSewa::Aktif);

        $service = app(CheckinService::class);
        $service->ajukan($penghuniA, $detailA);
        $service->setujui($detailA);

        $this->assertSame(1, Tagihan::query()->where('id_detail', $detailA->getKey())->count());
        $this->assertSame(0, Tagihan::query()->where('id_detail', $detailB->getKey())->count());
    }

    public function test_pemesanan_tanpa_akun_tetap_mendapat_tagihan_tanpa_notifikasi(): void
    {
        $detail = $this->buatDetail(
            pemilik: null,
            statusSewa: StatusSewa::Dipesan,
            checkin: '2026-12-08',
            checkout: '2027-01-08',
            statusPengajuan: StatusPengajuan::Menunggu,
        );

        app(CheckinService::class)->setujui($detail);

        $this->assertSame(1, Tagihan::query()->where('id_detail', $detail->getKey())->count());
        $this->assertSame(0, Notifikasi::query()->where('jenis', 'tagihan_dibuat')->count());
    }

    public function test_checkin_ditolak_tidak_menghasilkan_tagihan(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $service = app(CheckinService::class);

        $service->ajukan($penghuni, $detail);
        $service->tolak($detail, 'Kamar belum siap.');

        $this->assertDatabaseCount('tagihan', 0);
    }

    public function test_pemesanan_belum_disetujui_dan_masa_sewa_selesai_tidak_menghasilkan_tagihan(): void
    {
        $belum = $this->buatDetail(statusPemesanan: StatusPemesanan::Menunggu, statusSewa: StatusSewa::Aktif);
        $selesai = $this->buatDetail(statusSewa: StatusSewa::Selesai);

        $hasil = app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(['dibuat' => 0, 'dilewati' => 0], $hasil);
        $this->assertSame(0, $belum->tagihan()->count());
        $this->assertSame(0, $selesai->tagihan()->count());
    }

    public function test_pemanggilan_berulang_tidak_membuat_tagihan_duplikat(): void
    {
        $detail = $this->buatDetail(pemilik: $this->penghuni(), statusSewa: StatusSewa::Aktif);

        $pertama = app(TagihanService::class)->buatTagihanUntukDetail($detail);
        $kedua = app(TagihanService::class)->buatTagihanUntukDetail($detail->fresh());

        $this->assertSame('dibuat', $pertama);
        $this->assertSame('dilewati', $kedua);
        $this->assertSame(1, $detail->tagihan()->count());
    }

    public function test_tagihan_bulanan_mengikuti_anniversary_tanggal_checkin(): void
    {
        $detail = $this->buatDetail(
            pemilik: $this->penghuni(),
            statusSewa: StatusSewa::Aktif,
            checkin: '2026-12-15',
            checkout: '2027-03-15',
        );

        foreach (['2026-12-15', '2027-01-15', '2027-02-15'] as $tanggal) {
            CarbonImmutable::setTestNow($tanggal.' 00:10:00 Asia/Jakarta');
            app(TagihanService::class)->buatTagihanPeriodeIni();
        }

        $periode = $detail->tagihan()->orderBy('periode_tagihan')->pluck('periode_tagihan')
            ->map(fn ($tgl) => $tgl->format('Y-m-d'))
            ->all();

        $this->assertSame(['2026-12-15', '2027-01-15', '2027-02-15'], $periode);
    }

    public function test_sewa_harian_dan_mingguan_tetap_berfungsi(): void
    {
        $harian = $this->buatDetail(
            pemilik: $this->penghuni(),
            jenisSewa: JenisSewa::Harian,
            statusSewa: StatusSewa::Aktif,
            checkin: '2026-12-08',
            checkout: '2026-12-20',
            hargaSatuan: '100000.00',
        );
        $mingguan = $this->buatDetail(
            pemilik: $this->penghuni(),
            jenisSewa: JenisSewa::Mingguan,
            statusSewa: StatusSewa::Aktif,
            checkin: '2026-12-08',
            checkout: '2026-12-22',
            hargaSatuan: '600000.00',
        );

        CarbonImmutable::setTestNow('2026-12-08 00:10:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        CarbonImmutable::setTestNow('2026-12-15 00:10:00 Asia/Jakarta');
        app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertSame(
            ['2026-12-08', '2026-12-15'],
            $harian->tagihan()->orderBy('periode_tagihan')->get()
                ->map(fn (Tagihan $t) => $t->periode_tagihan->format('Y-m-d'))->all()
        );
        $this->assertSame(
            ['2026-12-08', '2026-12-15'],
            $mingguan->tagihan()->orderBy('periode_tagihan')->get()
                ->map(fn (Tagihan $t) => $t->periode_tagihan->format('Y-m-d'))->all()
        );
    }

    public function test_kegagalan_notifikasi_tagihan_rollback_persetujuan_checkin(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $service = app(CheckinService::class);
        $service->ajukan($penghuni, $detail);

        $gagalkan = true;
        Notifikasi::creating(function () use (&$gagalkan): void {
            if ($gagalkan) {
                throw new DomainException('Simulasi kegagalan notifikasi tagihan.');
            }
        });

        try {
            $service->setujui($detail);
            $this->fail('Persetujuan check-in seharusnya gagal.');
        } catch (DomainException) {
            // diharapkan
        }

        $gagalkan = false;

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkin);
        $this->assertSame(StatusSewa::Dipesan, $segar->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $segar->kamar->fresh()->status_kamar);
        $this->assertDatabaseCount('tagihan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_command_dan_scheduler_tagihan_otomatis_terdaftar(): void
    {
        $this->buatDetail(pemilik: $this->penghuni(), statusSewa: StatusSewa::Aktif);

        $this->artisan('tagihan:buat-otomatis')
            ->expectsOutputToContain('1 tagihan dibuat, 0 tagihan dilewati')
            ->assertSuccessful();

        $acara = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:buat-otomatis'));

        $this->assertNotNull($acara);
        $this->assertSame('10 0 * * *', $acara->expression);
        $this->assertSame('Asia/Jakarta', $acara->timezone);
        $this->assertTrue($acara->withoutOverlapping);

        $lama = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:perbarui-status'));
        $this->assertNotNull($lama);
    }
}
