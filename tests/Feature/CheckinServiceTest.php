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
use App\Services\CheckinService;
use App\Services\PemesananService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengajuan dan verifikasi check-in (NST-006, FR-06).
 */
class CheckinServiceTest extends TestCase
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

    private function service(): CheckinService
    {
        return app(CheckinService::class);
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

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatDetail(
        ?User $pemilik = null,
        ?Kamar $kamar = null,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        StatusSewa $statusSewa = StatusSewa::Dipesan,
        string $checkin = '2026-12-08',
        string $checkout = '2027-01-08',
        array $atribut = [],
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
        $pemesanan->forceFill(['id_user' => $pemilik?->getKey()]);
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

    public function test_penghuni_dapat_mengajukan_checkin_sesuai_jadwal(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $hasil = $this->service()->ajukan($penghuni, $detail);

        $this->assertSame(StatusPengajuan::Menunggu, $hasil->status_pengajuan_checkin);
        $this->assertSame('2026-12-08', $hasil->tgl_pengajuan_checkin->toDateString());
        $this->assertNull($hasil->tgl_verifikasi_checkin);
        $this->assertNull($hasil->alasan_penolakan_checkin);

        // Pengajuan tidak mengubah masa sewa maupun kamar.
        $this->assertSame(StatusSewa::Dipesan, $hasil->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $hasil->kamar->status_kamar);
    }

    public function test_tidak_dapat_mengajukan_untuk_reservasi_milik_orang_lain(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni();
        $detail = $this->buatDetail($pemilik);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($lain, $detail);
    }

    public function test_reservasi_belum_disetujui_tidak_dapat_dipakai(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, statusPemesanan: StatusPemesanan::Menunggu);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_status_sewa_selain_dipesan_tidak_dapat_dipakai(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, statusSewa: StatusSewa::Aktif);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_kamar_selain_dipesan_tidak_dapat_dipakai(): void
    {
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar('101', StatusKamar::Kosong);
        $detail = $this->buatDetail($penghuni, $kamar);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_sebelum_tanggal_checkin_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, checkin: '2026-12-10', checkout: '2027-01-10');

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_pada_tanggal_checkout_ditolak(): void
    {
        $penghuni = $this->penghuni();
        // Checkout tepat hari ini: pengajuan sudah tidak boleh.
        $detail = $this->buatDetail($penghuni, checkin: '2026-11-08', checkout: '2026-12-08');

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_pada_hari_checkin_diterima(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, checkin: '2026-12-08', checkout: '2026-12-09');

        $hasil = $this->service()->ajukan($penghuni, $detail);

        $this->assertSame(StatusPengajuan::Menunggu, $hasil->status_pengajuan_checkin);
    }

    public function test_pengajuan_ganda_saat_menunggu_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($penghuni, $detail);
    }

    public function test_pengajuan_ulang_setelah_ditolak_membersihkan_jejak_lama(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->tolak($detail, 'Kamar belum siap.');

        CarbonImmutable::setTestNow('2026-12-09 09:00:00 Asia/Jakarta');

        $hasil = $this->service()->ajukan($penghuni, $detail->fresh());

        $this->assertSame(StatusPengajuan::Menunggu, $hasil->status_pengajuan_checkin);
        $this->assertSame('2026-12-09', $hasil->tgl_pengajuan_checkin->toDateString());
        $this->assertNull($hasil->tgl_verifikasi_checkin);
        $this->assertNull($hasil->alasan_penolakan_checkin);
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
        $pengelola = $this->pengelola();
        $detail = $this->buatDetail($pengelola);

        $this->expectException(DomainException::class);
        $this->service()->ajukan($pengelola, $detail);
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

    // ------------------------------------------------------------ verifikasi

    public function test_persetujuan_mengubah_status_sewa_dan_kamar(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $hasil = $this->service()->setujui($detail);

        $this->assertSame(StatusPengajuan::Disetujui, $hasil->status_pengajuan_checkin);
        $this->assertNotNull($hasil->tgl_verifikasi_checkin);
        $this->assertSame(StatusSewa::Aktif, $hasil->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $hasil->kamar->fresh()->status_kamar);
    }

    public function test_penolakan_menyimpan_alasan_dan_mempertahankan_status(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $hasil = $this->service()->tolak($detail, '  Kamar masih dibersihkan.  ');

        $this->assertSame(StatusPengajuan::Ditolak, $hasil->status_pengajuan_checkin);
        $this->assertSame('Kamar masih dibersihkan.', $hasil->alasan_penolakan_checkin);
        $this->assertNotNull($hasil->tgl_verifikasi_checkin);
        $this->assertSame(StatusSewa::Dipesan, $hasil->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $hasil->kamar->fresh()->status_kamar);
    }

    public function test_alasan_penolakan_kurang_dari_tiga_karakter_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);
        $this->service()->tolak($detail, '  ok  ');
    }

    public function test_alasan_penolakan_lebih_dari_lima_ratus_karakter_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $this->expectException(DomainException::class);
        $this->service()->tolak($detail, str_repeat('a', 501));
    }

    public function test_pengajuan_yang_sudah_diproses_tidak_dapat_diverifikasi_ulang(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $this->expectException(DomainException::class);
        $this->service()->tolak($detail->fresh(), 'Terlambat.');
    }

    public function test_verifikasi_tanpa_pengajuan_ditolak(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->expectException(DomainException::class);
        $this->service()->setujui($detail);
    }

    // ----------------------------------------------------------- notifikasi

    public function test_pengajuan_membuat_notifikasi_untuk_pengelola_aktif(): void
    {
        $penghuni = $this->penghuni();
        $pengelola = $this->pengelola();
        $this->pengelola();

        $detail = $this->buatDetail($penghuni);
        $this->service()->ajukan($penghuni, $detail);

        $notifikasi = Notifikasi::query()->where('jenis', 'pengajuan_checkin')->get();

        $this->assertCount(2, $notifikasi);
        $this->assertTrue($notifikasi->every(fn (Notifikasi $n): bool => $n->kanal === 'dalam_sistem'));
        $this->assertTrue($notifikasi->every(fn (Notifikasi $n): bool => $n->status_pengiriman === 'terkirim'));
        $this->assertTrue($notifikasi->every(fn (Notifikasi $n): bool => $n->sudah_dibaca === false));
        $this->assertTrue($notifikasi->every(fn (Notifikasi $n): bool => $n->id_tagihan === null));
        $this->assertContains($pengelola->getKey(), $notifikasi->pluck('id_user')->all());
    }

    public function test_persetujuan_membuat_notifikasi_untuk_penghuni(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_checkin_disetujui')
            ->where('id_user', $penghuni->getKey())
            ->first();

        $this->assertNotNull($notifikasi);
        $this->assertSame('dalam_sistem', $notifikasi->kanal);
        $this->assertNotNull($notifikasi->tgl_kirim);
    }

    public function test_penolakan_membuat_notifikasi_untuk_penghuni(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->tolak($detail, 'Kamar belum siap.');

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_checkin_ditolak')
            ->where('id_user', $penghuni->getKey())
            ->first();

        $this->assertNotNull($notifikasi);
        $this->assertStringContainsString('Kamar belum siap.', $notifikasi->pesan);
    }

    public function test_kegagalan_transaksi_tidak_meninggalkan_notifikasi_parsial(): void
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
        $this->assertNull($detail->fresh()->status_pengajuan_checkin);
    }

    public function test_persetujuan_gagal_notifikasi_rollback_status(): void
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
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkin);
        $this->assertSame(StatusSewa::Dipesan, $segar->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $segar->kamar->fresh()->status_kamar);
    }

    // ------------------------------------------------------------- regresi

    public function test_masa_sewa_aktif_tetap_memblokir_rentang_bentrok(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, checkin: '2026-12-08', checkout: '2027-01-08');

        $this->service()->ajukan($penghuni, $detail);
        $this->service()->setujui($detail);

        $service = app(PemesananService::class);

        $this->assertNotNull($service->cariDetailBentrok(
            $detail->kamar->fresh(),
            CarbonImmutable::parse('2026-12-20', 'Asia/Jakarta'),
            CarbonImmutable::parse('2026-12-25', 'Asia/Jakarta'),
        ));
    }
}
