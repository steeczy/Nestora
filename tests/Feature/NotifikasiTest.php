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
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\AktivasiAkunService;
use App\Services\NotifikasiService;
use App\Services\PembayaranService;
use App\Services\TagihanService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Notifikasi in-app NST-016 Fase 1 (FR-16a–d, FR-16f).
 */
class NotifikasiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-16 10:00:00 Asia/Jakarta');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function pengelola(string $email = 'pengelola@nestora.test', StatusUser $status = StatusUser::Aktif): User
    {
        return User::factory()->pengelola()->create([
            'email' => $email,
            'status' => $status,
        ]);
    }

    private function penghuni(string $email = 'huni@nestora.test', StatusUser $status = StatusUser::Aktif): User
    {
        return User::factory()->create([
            'email' => $email,
            'role' => Role::Penghuni,
            'status' => $status,
        ]);
    }

    private function buatKamar(string $no = '101', StatusKamar $status = StatusKamar::Kosong): Kamar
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
        ?User $pemilik = null,
        ?Kamar $kamar = null,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        StatusSewa $statusSewa = StatusSewa::Aktif,
        string $checkin = '2026-12-01',
        string $checkout = '2027-01-01',
    ): DetailPemesanan {
        $kamar ??= $this->buatKamar('101', StatusKamar::Terisi);

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $pemilik?->name ?? 'Calon Penghuni',
            'email_pemesan' => $pemilik?->email ?? 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = $statusPemesanan;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->id_user = $pemilik?->getKey();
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
        $detail->save();

        return $detail;
    }

    private function payloadPemesanan(Kamar $kamar, array $timpa = []): array
    {
        return array_merge([
            'nama_pemesan' => 'Budi Pengaju',
            'email_pemesan' => 'budi@nestora.test',
            'no_hp_pemesan' => '081234567890',
            'details' => [[
                'id_kamar' => $kamar->getKey(),
                'jenis_sewa' => JenisSewa::Bulanan->value,
                'tgl_checkin' => '2026-12-20',
                'tgl_checkout' => '2027-01-20',
            ]],
        ], $timpa);
    }

    // ------------------------------------------------------ pengajuan reservasi

    public function test_pengajuan_reservasi_mengirim_notifikasi_ke_semua_pengelola_aktif(): void
    {
        $aktif = $this->pengelola('aktif@nestora.test');
        $nonAktif = $this->pengelola('nonaktif@nestora.test', StatusUser::MenungguAktivasi);
        $kamar = $this->buatKamar();

        $this->post(route('pemesanan.store'), $this->payloadPemesanan($kamar))
            ->assertRedirectContains('/konfirmasi');

        $notifikasi = Notifikasi::query()->where('jenis', 'pengajuan_reservasi')->get();

        $this->assertCount(1, $notifikasi);
        $this->assertSame($aktif->getKey(), $notifikasi->first()->id_user);
        $this->assertNotSame($nonAktif->getKey(), $notifikasi->first()->id_user);
        $this->assertStringContainsString('Budi Pengaju', $notifikasi->first()->pesan);
        $this->assertSame('dalam_sistem', $notifikasi->first()->kanal);
        $this->assertSame('terkirim', $notifikasi->first()->status_pengiriman);
        $this->assertFalse($notifikasi->first()->sudah_dibaca);
        $this->assertNull($notifikasi->first()->id_tagihan);
    }

    public function test_pengajuan_reservasi_gagal_tidak_membuat_notifikasi(): void
    {
        $this->pengelola();
        $kamar = $this->buatKamar('101', StatusKamar::Terisi);

        $this->post(route('pemesanan.store'), $this->payloadPemesanan($kamar))
            ->assertSessionHasErrors('pemesanan');

        $this->assertDatabaseCount('notifikasi', 0);
    }

    // --------------------------------------------------------- hasil reservasi

    public function test_persetujuan_reservasi_mengirim_notifikasi_jika_akun_sudah_ada(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $kamar = $this->buatKamar('103', StatusKamar::Kosong);
        $detail = $this->buatDetail($penghuni, $kamar, StatusPemesanan::Menunggu, StatusSewa::Dipesan, '2026-12-17', '2027-01-17');
        $pemesanan = $detail->pemesanan;
        $this->buatKamar('103b', StatusKamar::Kosong);

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('status');

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->where('id_user', $penghuni->getKey())
            ->first();

        $this->assertNotNull($notifikasi);
        $this->assertStringContainsString('disetujui', $notifikasi->pesan);
        $this->assertStringNotContainsString('aktivasi', $notifikasi->pesan);
        $this->assertFalse($notifikasi->sudah_dibaca);
    }

    public function test_penolakan_reservasi_tanpa_akun_tidak_membuat_id_user_null(): void
    {
        $pengelola = $this->pengelola();
        $kamar = $this->buatKamar('105', StatusKamar::Kosong);
        $detail = $this->buatDetail(null, $kamar, StatusPemesanan::Menunggu, StatusSewa::Dipesan);
        $pemesanan = $detail->pemesanan;

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), [
                'alasan_penolakan' => 'Kamar sedang diperbaiki.',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertNull($pemesanan->fresh()->id_user);
    }

    public function test_akun_yang_dibuat_setelah_persetujuan_memperoleh_notifikasi_hasil(): void
    {
        $pengelola = $this->pengelola();
        $kamar = $this->buatKamar('106', StatusKamar::Kosong);
        $detail = $this->buatDetail(null, $kamar, StatusPemesanan::Menunggu, StatusSewa::Dipesan, '2026-12-18', '2027-01-18');
        $pemesanan = $detail->pemesanan;

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan))->assertSessionHas('status');

        // Persetujuan kini membuat akun otomatis sehingga notifikasi hasil
        // reservasi langsung terkirim; tidak ada tombol buat akun terpisah.
        $this->assertDatabaseCount('notifikasi', 1);

        $userBaru = User::query()->where('email', 'calon@nestora.test')->firstOrFail();
        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->where('id_user', $userBaru->getKey())
            ->first();

        $this->assertNotNull($notifikasi);
        $this->assertStringContainsString('disetujui', $notifikasi->pesan);
        $this->assertStringContainsString('aktivasi akun', $notifikasi->pesan);
    }

    public function test_buat_akun_pemesanan_menghasilkan_notifikasi_hasil_disetujui(): void
    {
        $pengelola = $this->pengelola();
        $kamar = $this->buatKamar('102', StatusKamar::Dipesan);
        $detail = $this->buatDetail(null, $kamar, StatusPemesanan::Disetujui, StatusSewa::Dipesan);
        $pemesanan = $detail->pemesanan;

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('status');

        $baru = User::query()->where('email', 'calon@nestora.test')->firstOrFail();
        $notifikasi = Notifikasi::query()
            ->where('id_user', $baru->getKey())
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->get();

        $this->assertCount(1, $notifikasi);
    }

    public function test_penolakan_reservasi_dengan_akun_mengirim_tepat_satu_notifikasi_ditolak(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, $this->buatKamar('107', StatusKamar::Kosong), StatusPemesanan::Menunggu, StatusSewa::Dipesan);
        $pemesanan = $detail->pemesanan;

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), [
                'alasan_penolakan' => 'Kamar sedang diperbaiki.',
            ])
            ->assertSessionHas('status');

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_ditolak')
            ->where('id_user', $penghuni->getKey())
            ->get();

        $this->assertCount(1, $notifikasi);
        $this->assertStringContainsString('ditolak', $notifikasi->first()->pesan);
        $this->assertStringContainsString('Kamar sedang diperbaiki.', $notifikasi->first()->pesan);
        $this->assertDatabaseCount('notifikasi', 1);
    }

    public function test_terbitkan_ulang_tidak_menambah_notifikasi_hasil_reservasi(): void
    {
        $detail = $this->buatDetail(null, $this->buatKamar('108', StatusKamar::Kosong), StatusPemesanan::Disetujui, StatusSewa::Dipesan);
        $pemesanan = $detail->pemesanan;

        $hasil = app(AktivasiAkunService::class)->buatAkunUntukPemesanan($pemesanan);
        $this->assertDatabaseCount('notifikasi', 1);

        app(AktivasiAkunService::class)->terbitkanUlang($hasil['user']);

        $this->assertDatabaseCount('notifikasi', 1);
    }

    public function test_buat_akun_manual_tidak_membuat_notifikasi_hasil_reservasi(): void
    {
        app(AktivasiAkunService::class)->buatAkunManual('Manual User', 'manual@nestora.test', '081234567890');

        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertDatabaseHas('users', ['email' => 'manual@nestora.test']);
    }

    public function test_retry_keputusan_reservasi_dan_pembuatan_akun_tidak_menghasilkan_notifikasi_duplikat(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, $this->buatKamar('109', StatusKamar::Kosong), StatusPemesanan::Menunggu, StatusSewa::Dipesan, '2026-12-17', '2027-01-17');
        $pemesanan = $detail->pemesanan;

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan))->assertSessionHas('status');
        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan))->assertSessionHas('error');
        $this->assertSame(1, Notifikasi::query()->where('jenis', 'hasil_reservasi_disetujui')->count());

        $detailKedua = $this->buatDetail(null, $this->buatKamar('110', StatusKamar::Kosong), StatusPemesanan::Disetujui, StatusSewa::Dipesan, '2026-12-17', '2027-01-17');
        $pemesananKedua = $detailKedua->pemesanan;

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesananKedua))->assertSessionHas('status');
        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesananKedua))->assertSessionHas('status');

        $userBaru = User::query()->where('email', 'calon@nestora.test')->firstOrFail();
        $this->assertSame(1, Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->where('id_user', $userBaru->getKey())
            ->count());
    }

    // -------------------------------------------------------- pembuatan tagihan

    public function test_pembuatan_tagihan_menghasilkan_satu_notifikasi_terkait(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, $this->buatKamar('201', StatusKamar::Terisi));

        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();

        $notifikasi = Notifikasi::query()->where('jenis', 'tagihan_dibuat')->get();

        $this->assertCount(1, $notifikasi);
        $this->assertSame($penghuni->getKey(), $notifikasi->first()->id_user);
        $this->assertSame($tagihan->getKey(), $notifikasi->first()->id_tagihan);
        $this->assertStringContainsString('Tagihan baru', $notifikasi->first()->pesan);
        $this->assertStringContainsString('01/12/2026', $notifikasi->first()->pesan);
        $this->assertStringContainsString('1.500.000', $notifikasi->first()->pesan);
        $this->assertStringContainsString('23/12/2026', $notifikasi->first()->pesan);
        $this->assertNotNull($notifikasi->first()->tagihan);
        $this->assertSame($tagihan->getKey(), $notifikasi->first()->tagihan->getKey());
        $this->assertSame($tagihan->getKey(), $detail->fresh()->tagihan()->first()->getKey());
        $this->assertTrue($tagihan->notifikasi()->exists());

        // Duplikat: tidak menambah tagihan maupun notifikasi.
        $hasilKedua = app(TagihanService::class)->buatTagihanPeriodeIni();
        $this->assertSame(['dibuat' => 0, 'dilewati' => 1], $hasilKedua);
        $this->assertDatabaseCount('tagihan', 1);
        $this->assertDatabaseCount('notifikasi', 1);

        // Pastikan tidak ada notifikasi untuk pengelola.
        $this->assertSame(0, Notifikasi::query()->where('id_user', $pengelola->getKey())->count());
    }

    public function test_pembuatan_tagihan_tanpa_user_tidak_membuat_notifikasi(): void
    {
        $this->buatDetail(null, $this->buatKamar('202', StatusKamar::Terisi));

        app(TagihanService::class)->buatTagihanPeriodeIni();

        $this->assertDatabaseCount('tagihan', 1);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_pembuatan_tagihan_gagal_notifikasi_rollback_tagihan(): void
    {
        $this->buatDetail($this->penghuni(), $this->buatKamar('203', StatusKamar::Terisi));
        $this->pengelola();

        $gagalkan = true;
        Notifikasi::creating(function () use (&$gagalkan): void {
            if ($gagalkan) {
                throw new DomainException('Simulasi kegagalan notifikasi.');
            }
        });

        try {
            app(TagihanService::class)->buatTagihanPeriodeIni();
            $this->fail('Pembuatan tagihan seharusnya gagal.');
        } catch (DomainException) {
            // diharapkan
        }

        $gagalkan = false;

        $this->assertDatabaseCount('tagihan', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    // ------------------------------------------------------- pembayaran tunai

    public function test_pembayaran_tunai_parsial_dan_penuh_membuat_notifikasi_sesuai_kondisi(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni, $this->buatKamar('204', StatusKamar::Terisi));

        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();
        Notifikasi::query()->delete();

        $lunasSekali = app(PembayaranService::class)->catatTunai($tagihan, '2026-12-16', '500000');
        $this->assertSame('1000000.00', $lunasSekali['sisa']);

        $parsial = Notifikasi::query()->where('jenis', 'pembayaran_diterima')->firstOrFail();
        $this->assertSame($penghuni->getKey(), $parsial->id_user);
        $this->assertSame($tagihan->getKey(), $parsial->id_tagihan);
        $this->assertStringContainsString('parsial', $parsial->pesan);
        $this->assertStringContainsString('1.000.000', $parsial->pesan);
        $this->assertStringNotContainsString('telah lunas', $parsial->pesan);

        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-16', '1000000');
        $semua = Notifikasi::query()->where('jenis', 'pembayaran_diterima')->orderBy('id_notifikasi')->get();
        $this->assertCount(2, $semua);
        $penuh = $semua->last();
        $this->assertStringContainsString('lunas', $penuh->pesan);
        $this->assertStringNotContainsString('parsial', $penuh->pesan);
        $this->assertSame($tagihan->getKey(), $penuh->id_tagihan);
    }

    public function test_pembayaran_tunai_gagal_validasi_tidak_membuat_notifikasi(): void
    {
        $this->pengelola();
        $this->buatDetail($this->penghuni(), $this->buatKamar('205', StatusKamar::Terisi));
        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();
        Notifikasi::query()->delete();

        try {
            app(PembayaranService::class)->catatTunai($tagihan, '2026-12-16', '9999999');
            $this->fail('Pembayaran seharusnya dilempar DomainException.');
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_pembayaran_tunai_gagal_notifikasi_rollback_transaksi(): void
    {
        $this->pengelola();
        $this->buatDetail($this->penghuni(), $this->buatKamar('206', StatusKamar::Terisi));
        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();
        Notifikasi::query()->delete();

        $gagalkan = true;
        Notifikasi::creating(function () use (&$gagalkan): void {
            if ($gagalkan) {
                throw new DomainException('Simulasi kegagalan notifikasi.');
            }
        });

        try {
            app(PembayaranService::class)->catatTunai($tagihan, '2026-12-16', '500000');
            $this->fail('Pembayaran seharusnya gagal.');
        } catch (DomainException) {
            // diharapkan
        }

        $gagalkan = false;

        $this->assertDatabaseCount('pembayaran', 0);
        $this->assertDatabaseCount('notifikasi', 0);
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
        $this->assertSame('1500000.00', $tagihan->fresh()->sisaTagihan());
    }

    // --------------------------------------------------- service & validasi

    public function test_service_menolak_jenis_pesan_kosong_dan_user_tidak_valid(): void
    {
        $service = app(NotifikasiService::class);
        $user = $this->penghuni();

        foreach ([
            fn () => $service->kirimKeUser($user->getKey(), '   ', 'Pesan.'),
            fn () => $service->kirimKeUser($user->getKey(), 'jenis', '   '),
            fn () => $service->kirimKeUser(999999, 'jenis', 'Pesan.'),
            fn () => $service->kirimKeUser($user->getKey(), 'jenis', 'Pesan.', 999999),
        ] as $langkah) {
            try {
                $langkah();
                $this->fail('Seharusnya DomainException.');
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_service_menolak_tagihan_yang_bukan_milik_penerima_tetapi_menerima_status_menunggu_aktivasi(): void
    {
        $pemilik = $this->penghuni('pemilik@nestora.test', StatusUser::MenungguAktivasi);
        $lain = $this->penghuni('lain@nestora.test');
        $this->buatDetail($pemilik, $this->buatKamar('211', StatusKamar::Terisi));
        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();
        Notifikasi::query()->delete();

        $service = app(NotifikasiService::class);

        try {
            $service->kirimKeUser($lain->getKey(), 'tagihan_dibuat', 'Pesan.', $tagihan->getKey());
            $this->fail('Seharusnya DomainException.');
        } catch (DomainException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseCount('notifikasi', 0);

        $notif = $service->kirimKeUser($pemilik->getKey(), 'tagihan_dibuat', 'Pesan.', $tagihan->getKey());
        $this->assertSame($tagihan->getKey(), $notif->id_tagihan);
    }

    public function test_penghapusan_tagihan_mempertahankan_notifikasi_dengan_id_tagihan_null(): void
    {
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni, $this->buatKamar('212', StatusKamar::Terisi));
        app(TagihanService::class)->buatTagihanPeriodeIni();
        $tagihan = Tagihan::query()->firstOrFail();
        $notifikasi = Notifikasi::query()->where('id_tagihan', $tagihan->getKey())->firstOrFail();
        $idNotifikasi = $notifikasi->getKey();

        $tagihan->delete();

        $segar = Notifikasi::query()->findOrFail($idNotifikasi);
        $this->assertNull($segar->id_tagihan);
        $this->assertNull($segar->tagihan);
        $this->assertDatabaseHas('notifikasi', ['id_notifikasi' => $idNotifikasi, 'id_tagihan' => null]);
    }

    public function test_service_tidak_mengirim_ke_pengelola_nonaktif(): void
    {
        $aktif = $this->pengelola('a@nestora.test');
        $this->pengelola('b@nestora.test', StatusUser::MenungguAktivasi);
        $this->penghuni('c@nestora.test');

        app(NotifikasiService::class)->kirimKePengelolaAktif('uji', 'Halo.');

        $this->assertDatabaseCount('notifikasi', 1);
        $this->assertSame($aktif->getKey(), Notifikasi::query()->firstOrFail()->id_user);
    }
}
