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
use App\Models\Tagihan;
use App\Models\User;
use App\Services\CheckinService;
use App\Services\CheckoutService;
use App\Services\NotifikasiService;
use App\Services\TagihanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Konsistensi penyimpanan UTC dan tampilan WIB.
 */
class TimezoneConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-08 03:00:00 UTC');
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

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
    }

    private function buatDetail(?User $pemilik = null, ?StatusPengajuan $pengajuanCheckout = null): DetailPemesanan
    {
        $this->urutan++;
        $pemilik ??= $this->penghuni();

        $kamar = new Kamar([
            'no_kamar' => (string) (300 + $this->urutan),
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Dipesan;
        $kamar->save();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $pemilik->name,
            'email_pemesan' => $pemilik->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->id_user = $pemilik->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-08',
            'tgl_checkout' => '2027-01-08',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = '1500000.00';
        $detail->subtotal = '1500000.00';
        $detail->status_sewa = StatusSewa::Dipesan;
        if ($pengajuanCheckout !== null) {
            $detail->status_pengajuan_checkout = $pengajuanCheckout;
        }
        $detail->save();

        return $detail;
    }

    public function test_checkin_dan_checkout_menyimpan_timestamp_utc_dan_tanggal_operasional_wib(): void
    {
        $pemilik = $this->penghuni();
        $detail = $this->buatDetail($pemilik);

        $checkin = app(CheckinService::class);
        $checkin->ajukan($pemilik, $detail);
        $checkin->setujui($detail);

        $segar = $detail->fresh();
        $this->assertSame('2026-12-08 03:00:00', $segar->getRawOriginal('tgl_verifikasi_checkin'));
        $this->assertSame('2026-12-08', $segar->tgl_pengajuan_checkin->format('Y-m-d'));

        $notif = Notifikasi::query()->where('jenis', 'hasil_checkin_disetujui')->firstOrFail();
        $this->assertSame('2026-12-08 03:00:00', $notif->getRawOriginal('tgl_kirim'));

        // Check-in disetujui lalu ajukan dan setujui checkout.
        $checkout = app(CheckoutService::class);
        $checkout->ajukan($pemilik, $segar);
        $checkout->setujui($segar);

        $segar = $detail->fresh();
        $this->assertSame('2026-12-08 03:00:00', $segar->getRawOriginal('tgl_verifikasi_checkout'));

        $notifOut = Notifikasi::query()->where('jenis', 'hasil_checkout_disetujui')->firstOrFail();
        $this->assertSame('2026-12-08 03:00:00', $notifOut->getRawOriginal('tgl_kirim'));
        $this->assertSame('2026-12-08', $segar->tgl_pengajuan_checkout->format('Y-m-d'));
    }

    public function test_notifikasi_service_menyimpan_tgl_kirim_utc(): void
    {
        $user = $this->penghuni();

        $notif = app(NotifikasiService::class)->kirimKeUser($user->getKey(), 'tes', 'Pesan tes.');

        $this->assertSame('2026-12-08 03:00:00', $notif->fresh()->getRawOriginal('tgl_kirim'));
    }

    public function test_tampilan_notifikasi_dan_verifikasi_menampilkan_wib(): void
    {
        $pemilik = $this->penghuni();
        $detail = $this->buatDetail($pemilik);
        $detail->forceFill([
            'status_pengajuan_checkin' => StatusPengajuan::Disetujui,
            'tgl_verifikasi_checkin' => '2026-12-08 03:00:00',
        ])->save();

        $notif = Notifikasi::query()->create([
            'id_user' => $pemilik->getKey(),
            'id_tagihan' => null,
            'jenis' => 'hasil_checkin_disetujui',
            'pesan' => 'Pesan tampilan WIB.',
            'tgl_kirim' => '2026-12-08 03:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        $this->assertSame('08/12/2026 10:00', $detail->fresh()->tglVerifikasiCheckinWib()->format('d/m/Y H:i'));
        $this->assertSame('08/12/2026 10:00', $notif->tglKirimWib()->format('d/m/Y H:i'));

        $this->actingAs($pemilik)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk()
            ->assertSee('08/12/2026 10:00');

        $this->actingAs($pemilik)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertOk()
            ->assertSee('08/12/2026 10:00');
    }

    public function test_migration_menggeser_timestamp_lama_tujuh_jam_dan_down_ditolak(): void
    {
        $pemilik = $this->penghuni();
        $detail = $this->buatDetail($pemilik);
        $detail->forceFill([
            'tgl_verifikasi_checkin' => '2026-12-08 17:00:00',
            'tgl_verifikasi_checkout' => '2026-12-09 17:00:00',
        ])->save();
        Notifikasi::query()->create([
            'id_user' => $pemilik->getKey(),
            'id_tagihan' => null,
            'jenis' => 'tes',
            'pesan' => 'Lama.',
            'tgl_kirim' => '2026-12-08 17:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        $migration = require database_path('migrations/2026_12_19_000001_fix_timestamp_timezone_to_utc.php');
        $migration->up();

        $this->assertSame('2026-12-08 10:00:00', DB::table('notifikasi')->value('tgl_kirim'));
        $this->assertSame('2026-12-08 10:00:00', DB::table('detail_pemesanan')->where('id_detail', $detail->getKey())->value('tgl_verifikasi_checkin'));
        $this->assertSame('2026-12-09 10:00:00', DB::table('detail_pemesanan')->where('id_detail', $detail->getKey())->value('tgl_verifikasi_checkout'));

        $this->expectException(\LogicException::class);
        $migration->down();
    }

    public function test_automatic_billing_tetap_membuat_tagihan_di_tanggal_operasional_wib(): void
    {
        $pemilik = $this->penghuni();
        $detail = $this->buatDetail($pemilik);
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        // 2026-12-09 00:10 WIB = 2026-12-08 17:10 UTC.
        CarbonImmutable::setTestNow('2026-12-08 17:10:00 UTC');

        app(TagihanService::class)->buatTagihanPeriodeIni();

        $tagihan = Tagihan::query()->firstOrFail();
        $this->assertSame('2026-12-09', $tagihan->tgl_tagihan->format('Y-m-d'));
    }
}
