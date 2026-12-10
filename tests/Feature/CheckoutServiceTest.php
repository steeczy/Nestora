<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\User;
use App\Services\CheckoutService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengajuan dan verifikasi check-out (NST-007, FR-07).
 */
class CheckoutServiceTest extends TestCase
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

    private function service(): CheckoutService
    {
        return app(CheckoutService::class);
    }

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
    }

    private function buatKamar(string $no = '101', StatusKamar $status = StatusKamar::Terisi): Kamar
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

    /**
     * @param  array<string, mixed>  $atribut
     * @param  array<string, mixed>  $atributPemesanan
     */
    private function buatDetail(
        ?User $pemilik = null,
        ?Kamar $kamar = null,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        StatusSewa $statusSewa = StatusSewa::Aktif,
        string $checkin = '2026-12-08',
        string $checkout = '2027-01-08',
        array $atribut = [],
        array $atributPemesanan = [],
    ): DetailPemesanan {
        $kamar ??= $this->buatKamar();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $pemilik?->name ?? 'Calon Penghuni',
            'email_pemesan' => $pemilik?->email ?? 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = $statusPemesanan;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->forceFill(array_merge(['id_user' => $pemilik?->getKey()], $atributPemesanan));
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => $checkin,
            'tgl_checkout' => $checkout,
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = '1500000.00';
        $detail->subtotal = '1500000.00';
        $detail->status_sewa = $statusSewa;
        $detail->forceFill($atribut);
        $detail->save();

        return $detail;
    }

    // ------------------------------------------------------------- pengajuan

    public function test_penghuni_dapat_mengajukan_checkout_masa_sewa_aktif(): void
    {
        $penghuni = $this->penghuni();
        $this->pengelola();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkout);
        $this->assertSame('2026-12-08', $segar->tgl_pengajuan_checkout->format('Y-m-d'));
        $this->assertNull($segar->tgl_verifikasi_checkout);
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkout);
        $this->assertSame(1, Notifikasi::query()->where('jenis', 'pengajuan_checkout')->count());
    }

    public function test_pengajuan_ditolak_untuk_masa_sewa_milik_penghuni_lain(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni();
        $detail = $this->buatDetail($pemilik);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($lain, $detail);
    }

    public function test_pengajuan_ditolak_saat_reservasi_belum_disetujui(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, statusPemesanan: StatusPemesanan::Menunggu);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_ditolak_saat_status_sewa_bukan_aktif(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, statusSewa: StatusSewa::Dipesan);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_ditolak_saat_kamar_bukan_terisi(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, $this->buatKamar('101', StatusKamar::Dipesan));

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_ganda_saat_menunggu_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_tidak_dapat_mengajukan_ulang_setelah_disetujui(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail->fresh());
    }

    public function test_bukan_penghuni_tidak_dapat_mengajukan(): void
    {
        $detail = $this->buatDetail($this->penghuni());

        $this->expectException(DomainException::class);

        $this->service()->ajukan($this->pengelola(), $detail);
    }

    public function test_penghuni_belum_aktif_tidak_dapat_mengajukan(): void
    {
        $penghuni = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::MenungguAktivasi,
        ]);
        $detail = $this->buatDetail($penghuni);

        $this->expectException(DomainException::class);

        $this->service()->ajukan($penghuni, $detail);
    }

    /**
     * FR-07 tidak membatasi tanggal: pengajuan boleh sebelum maupun sesudah
     * tanggal check-out terencana selama masa sewa masih Aktif.
     */
    public function test_pengajuan_boleh_sebelum_dan_sesudah_tanggal_checkout_terencana(): void
    {
        $penghuni = $this->penghuni();

        $sebelum = $this->buatDetail($penghuni, $this->buatKamar('101'), checkout: '2027-06-01');
        $this->service()->ajukan($penghuni, $sebelum);
        $this->assertSame(StatusPengajuan::Menunggu, $sebelum->fresh()->status_pengajuan_checkout);

        CarbonImmutable::setTestNow('2027-07-15 10:00:00 Asia/Jakarta');

        $sesudah = $this->buatDetail($penghuni, $this->buatKamar('102'), checkout: '2027-01-08');
        $this->service()->ajukan($penghuni, $sesudah);
        $this->assertSame(StatusPengajuan::Menunggu, $sesudah->fresh()->status_pengajuan_checkout);
    }

    // ------------------------------------------------------------ persetujuan

    public function test_persetujuan_menyelesaikan_masa_sewa_dan_mengosongkan_kamar(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Disetujui, $segar->status_pengajuan_checkout);
        $this->assertNotNull($segar->tgl_verifikasi_checkout);
        $this->assertSame(StatusSewa::Selesai, $segar->status_sewa);
        $this->assertSame(StatusKamar::Kosong, $segar->kamar->fresh()->status_kamar);
        $this->assertSame(1, Notifikasi::query()
            ->where('jenis', 'hasil_checkout_disetujui')
            ->where('id_user', $penghuni->getKey())
            ->count());
    }

    public function test_kamar_tetap_terisi_bila_ada_masa_sewa_lain_aktif(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar();

        $selesai = $this->buatDetail($penghuni, $kamar, checkout: '2027-01-08');
        $this->buatDetail($penghuni, $kamar, checkin: '2027-01-08', checkout: '2027-02-08');

        $this->service()->ajukan($penghuni, $selesai);
        $this->service()->setujui($selesai);

        $this->assertSame(StatusSewa::Selesai, $selesai->fresh()->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $kamar->fresh()->status_kamar);
    }

    public function test_kamar_menjadi_dipesan_bila_hanya_ada_masa_sewa_lain_dipesan(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar();

        $selesai = $this->buatDetail($penghuni, $kamar, checkout: '2027-01-08');
        $this->buatDetail($penghuni, $kamar, statusSewa: StatusSewa::Dipesan, checkin: '2027-03-01', checkout: '2027-04-01');

        $this->service()->ajukan($penghuni, $selesai);
        $this->service()->setujui($selesai);

        $this->assertSame(StatusKamar::Dipesan, $kamar->fresh()->status_kamar);
    }

    public function test_kamar_menjadi_kosong_bila_tidak_ada_masa_sewa_lain(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar();
        $detail = $this->buatDetail($penghuni, $kamar);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }

    public function test_masa_sewa_lain_pada_reservasi_belum_disetujui_tidak_menahan_status_kamar(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar();

        $selesai = $this->buatDetail($penghuni, $kamar);
        $this->buatDetail(
            $penghuni,
            $kamar,
            statusPemesanan: StatusPemesanan::Ditolak,
            statusSewa: StatusSewa::Dipesan,
            checkin: '2027-03-01',
            checkout: '2027-04-01',
        );

        $this->service()->ajukan($penghuni, $selesai);
        $this->service()->setujui($selesai);

        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }

    public function test_persetujuan_tidak_mengubah_status_pengajuan_checkin(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Disetujui,
        ]);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $this->assertSame(StatusPengajuan::Disetujui, $detail->fresh()->status_pengajuan_checkin);
    }

    public function test_pengajuan_yang_sudah_diproses_tidak_dapat_diverifikasi_ulang(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $this->expectException(DomainException::class);

        $this->service()->setujui($detail->fresh());
    }

    public function test_verifikasi_tanpa_pengajuan_ditolak(): void
    {
        $detail = $this->buatDetail($this->penghuni());

        $this->expectException(DomainException::class);

        $this->service()->setujui($detail);
    }

    // --------------------------------------------------------------- penolakan

    public function test_penolakan_menyimpan_alasan_dan_mempertahankan_status(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->tolak($detail, 'Ada kerusakan inventaris.');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Ditolak, $segar->status_pengajuan_checkout);
        $this->assertSame('Ada kerusakan inventaris.', $segar->alasan_penolakan_checkout);
        $this->assertNotNull($segar->tgl_verifikasi_checkout);
        $this->assertSame(StatusSewa::Aktif, $segar->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $segar->kamar->fresh()->status_kamar);
        $this->assertStringContainsString('Ada kerusakan inventaris.', Notifikasi::query()
            ->where('jenis', 'hasil_checkout_ditolak')
            ->value('pesan'));
    }

    public function test_alasan_penolakan_kurang_dari_tiga_karakter_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);

        $this->service()->tolak($detail, 'ok');
    }

    public function test_alasan_penolakan_lebih_dari_lima_ratus_karakter_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);

        $this->service()->tolak($detail, str_repeat('a', 501));
    }

    public function test_pengajuan_ulang_setelah_ditolak_membersihkan_jejak_lama(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->tolak($detail, 'Kamar belum diperiksa.');

        CarbonImmutable::setTestNow('2026-12-09 10:00:00 Asia/Jakarta');

        $this->service()->ajukan($penghuni, $detail->fresh());

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkout);
        $this->assertNull($segar->alasan_penolakan_checkout);
        $this->assertNull($segar->tgl_verifikasi_checkout);
        $this->assertSame('2026-12-09', $segar->tgl_pengajuan_checkout->format('Y-m-d'));
    }

    // ------------------------------------------------------------- notifikasi

    public function test_pengajuan_membuat_notifikasi_untuk_seluruh_pengelola_aktif(): void
    {
        $penghuni = $this->penghuni();
        $a = $this->pengelola();
        $b = User::factory()->pengelola()->create([
            'status' => StatusUser::Aktif,
            'email' => 'p2@nestora.test',
        ]);
        User::factory()->pengelola()->create([
            'status' => StatusUser::MenungguAktivasi,
            'email' => 'p3@nestora.test',
        ]);

        $this->service()->ajukan($penghuni, $this->buatDetail($penghuni));

        $penerima = Notifikasi::query()->where('jenis', 'pengajuan_checkout')->pluck('id_user')->all();
        sort($penerima);

        $harapan = [$a->getKey(), $b->getKey()];
        sort($harapan);

        $this->assertSame($harapan, $penerima);
    }

    public function test_kegagalan_notifikasi_pada_pengajuan_tidak_menyisakan_data_parsial(): void
    {
        $penghuni = $this->penghuni();
        $this->pengelola();
        $detail = $this->buatDetail($penghuni);

        $gagalkan = true;
        Notifikasi::creating(function () use (&$gagalkan): void {
            if ($gagalkan) {
                throw new DomainException('Simulasi kegagalan notifikasi.');
            }
        });

        try {
            $this->service()->ajukan($penghuni, $detail);
            $this->fail('Pengajuan seharusnya gagal.');
        } catch (DomainException) {
            // diharapkan
        }

        $gagalkan = false;

        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertNull($detail->fresh()->status_pengajuan_checkout);
    }

    public function test_kegagalan_notifikasi_pada_persetujuan_rollback_status(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $gagalkan = true;
        Notifikasi::creating(function () use (&$gagalkan): void {
            if ($gagalkan) {
                throw new DomainException('Simulasi kegagalan notifikasi.');
            }
        });

        try {
            $this->service()->setujui($detail);
            $this->fail('Persetujuan seharusnya gagal.');
        } catch (DomainException) {
            // diharapkan
        }

        $gagalkan = false;

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkout);
        $this->assertSame(StatusSewa::Aktif, $segar->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $segar->kamar->fresh()->status_kamar);
    }
}
