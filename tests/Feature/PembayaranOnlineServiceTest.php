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
use App\Models\Notifikasi;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\PembayaranOnlineService;
use App\Services\PembayaranService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fondasi service transaksi pembayaran online Pending (NST-010 Fase 1).
 */
class PembayaranOnlineServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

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

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatTagihan(
        string $nominal = '1000000.00',
        string $jatuhTempo = '2026-12-20',
        ?string $noKamar = null,
    ): Tagihan {
        $this->urutan++;
        $penghuni = $this->penghuni();

        $kamar = new Kamar([
            'no_kamar' => $noKamar ?? (string) (100 + $this->urutan),
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $penghuni->getKey();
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
            'tgl_tagihan' => '2026-12-14',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    private function buatPembayaran(
        Tagihan $tagihan,
        StatusTransaksiPembayaran $status,
        string $jumlah = '1000000.00',
        ?string $metode = null,
    ): Pembayaran {
        return Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => $status === StatusTransaksiPembayaran::Berhasil ? '2026-12-15' : null,
            'jumlah_bayar' => $jumlah,
            'metode' => $metode ?? MetodePembayaran::Online,
            'bukti_bayar' => null,
            'status_transaksi' => $status,
            'order_id' => $metode === 'tunai' ? null : 'NST-SEED-'.$status->value.'-'.$tagihan->getKey().'-'.$this->urutan.'-'.uniqid(),
        ]);
    }

    // -------------------------------------------------- A. pembuatan transaksi

    public function test_tagihan_belum_lunas_menghasilkan_transaksi_pending(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        $pembayaran = app(PembayaranOnlineService::class)->buatPending($tagihan);
        $segar = $pembayaran->fresh();

        $this->assertSame($tagihan->getKey(), $segar->id_tagihan);
        $this->assertNull($segar->tgl_bayar);
        $this->assertNull($segar->bukti_bayar);
        $this->assertSame(MetodePembayaran::Online, $segar->metode);
        $this->assertSame(StatusTransaksiPembayaran::Pending, $segar->status_transaksi);
        $this->assertSame('1000000.00', $segar->jumlah_bayar);
        $this->assertNull($segar->status_midtrans);
        $this->assertNull($segar->midtrans_transaction_id);
        $this->assertNull($segar->payment_type);
        $this->assertNull($segar->fraud_status);
    }

    public function test_order_id_unik_dan_maksimal_lima_puluh_karakter(): void
    {
        $tagihanA = $this->buatTagihan('500000.00');
        $tagihanB = $this->buatTagihan('500000.00');

        $service = app(PembayaranOnlineService::class);
        $a = $service->buatPending($tagihanA);
        $b = $service->buatPending($tagihanB);

        $this->assertNotNull($a->order_id);
        $this->assertNotNull($b->order_id);
        $this->assertLessThanOrEqual(50, strlen($a->order_id));
        $this->assertLessThanOrEqual(50, strlen($b->order_id));
        $this->assertNotSame($a->order_id, $b->order_id);
        $this->assertMatchesRegularExpression('/^NST-[0-9A-Z]{26}$/', $a->order_id);
    }

    // ------------------------------------------------------ B. validasi tagihan

    public function test_tagihan_lunas_ditolak(): void
    {
        $tagihan = $this->buatTagihan('500000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Berhasil, '500000.00', MetodePembayaran::Tunai->value);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('sudah lunas');

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_sisa_tagihan_nol_ditolak(): void
    {
        $tagihan = $this->buatTagihan('0.00');

        $this->expectException(DomainException::class);

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_sisa_negatif_teoretis_ditolak(): void
    {
        $tagihan = $this->buatTagihan('-100000.00');

        $this->expectException(DomainException::class);

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_nominal_pecahan_rupiah_ditolak(): void
    {
        $tagihan = $this->buatTagihan('500000.50');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('pecahan rupiah');

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_pembayaran_parsial_sebelumnya_diperhitungkan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Berhasil, '400000.00', MetodePembayaran::Tunai->value);

        $pembayaran = app(PembayaranOnlineService::class)->buatPending($tagihan);

        $this->assertSame('600000.00', $pembayaran->jumlah_bayar);
    }

    public function test_pembayaran_parsial_menyisakan_pecahan_ditolak(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Berhasil, '499999.50', MetodePembayaran::Tunai->value);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('pecahan rupiah');

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    // --------------------------------------------- C. pencegahan transaksi aktif

    public function test_transaksi_pending_menghalangi_transaksi_online_kedua(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Pending);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(PembayaranOnlineService::PESAN_TRANSAKSI_AKTIF);

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_status_perlu_ditinjau_menghalangi_transaksi_online_baru(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::PerluDitinjau);

        $this->expectException(DomainException::class);

        app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    public function test_status_gagal_kedaluwarsa_dan_dibatalkan_tidak_menghalangi(): void
    {
        foreach ([
            StatusTransaksiPembayaran::Gagal,
            StatusTransaksiPembayaran::Kedaluwarsa,
            StatusTransaksiPembayaran::Dibatalkan,
        ] as $status) {
            $tagihan = $this->buatTagihan('1000000.00');
            $lama = $this->buatPembayaran($tagihan, $status);

            $baru = app(PembayaranOnlineService::class)->buatPending($tagihan);

            $this->assertSame(StatusTransaksiPembayaran::Pending, $baru->status_transaksi);
            $this->assertSame(2, Pembayaran::query()->where('id_tagihan', $tagihan->getKey())->count());
            $this->assertNotNull($lama->fresh());
        }
    }

    public function test_status_berhasil_mengurangi_sisa(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Berhasil, '300000.00');

        $pembayaran = app(PembayaranOnlineService::class)->buatPending($tagihan);

        $this->assertSame('700000.00', $pembayaran->jumlah_bayar);
        $this->assertSame('300000.00', $tagihan->fresh()->totalDibayar());
    }

    // ------------------------------------------ D. perlindungan pembayaran tunai

    public function test_pembayaran_tunai_ditolak_ketika_online_pending(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Pending);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(PembayaranOnlineService::PESAN_TRANSAKSI_AKTIF);

        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '500000');
    }

    public function test_pembayaran_tunai_ditolak_ketika_perlu_ditinjau(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::PerluDitinjau);

        $this->expectException(DomainException::class);

        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '500000');
    }

    public function test_pembayaran_tunai_tetap_bisa_ketika_online_gagal_kedaluwarsa_dibatalkan(): void
    {
        foreach ([
            StatusTransaksiPembayaran::Gagal,
            StatusTransaksiPembayaran::Kedaluwarsa,
            StatusTransaksiPembayaran::Dibatalkan,
        ] as $status) {
            $tagihan = $this->buatTagihan('1000000.00');
            $this->buatPembayaran($tagihan, $status);

            $hasil = app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '500000');

            $this->assertSame('500000.00', $hasil['sisa']);
            $this->assertSame(StatusTransaksiPembayaran::Berhasil, $hasil['pembayaran']->status_transaksi);
        }
    }

    public function test_pembayaran_parsial_tunai_tetap_berjalan_normal(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '250000');
        $hasil = app(PembayaranService::class)->catatTunai($tagihan->fresh(), '2026-12-15', '250000');

        $this->assertSame('500000.00', $hasil['sisa']);
        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
    }

    public function test_route_tunai_menampilkan_pesan_error_saat_online_aktif(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Pending);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.tagihan.bayar', $tagihan), [
                'tgl_bayar' => '2026-12-15',
                'jumlah_bayar' => '500000',
            ])
            ->assertRedirect(route('pengelola.tagihan.index'))
            ->assertSessionHas('error', PembayaranOnlineService::PESAN_TRANSAKSI_AKTIF);

        $this->assertSame(1, Pembayaran::query()->count());
    }

    // -------------------------------------------------------------- E. integritas

    public function test_transaksi_pending_tidak_mengurangi_sisa_dan_tidak_melunasi(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        app(PembayaranOnlineService::class)->buatPending($tagihan);

        $segar = $tagihan->fresh();
        $this->assertSame('0.00', $segar->totalDibayar());
        $this->assertSame('1000000.00', $segar->sisaTagihan());
        $this->assertFalse($segar->sudahLunas());
        $this->assertSame(StatusTagihan::BelumDibayar, $segar->status_tagihan);
    }

    public function test_satu_tagihan_tidak_memiliki_dua_transaksi_online_aktif(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        app(PembayaranOnlineService::class)->buatPending($tagihan);

        try {
            app(PembayaranOnlineService::class)->buatPending($tagihan);
            $this->fail('Transaksi online kedua seharusnya ditolak.');
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertSame(1, Pembayaran::query()->where('id_tagihan', $tagihan->getKey())->count());
        $this->assertSame(1, Pembayaran::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('status_transaksi', StatusTransaksiPembayaran::Pending->value)
            ->count());
    }

    public function test_kegagalan_validasi_tidak_meninggalkan_record(): void
    {
        $tagihan = $this->buatTagihan('500000.50');

        try {
            app(PembayaranOnlineService::class)->buatPending($tagihan);
        } catch (DomainException) {
            // diharapkan
        }

        $this->assertDatabaseCount('pembayaran', 0);
    }

    public function test_notifikasi_pembayaran_diterima_tidak_dikirim_saat_pending_dibuat(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        app(PembayaranOnlineService::class)->buatPending($tagihan);

        $this->assertSame(0, Notifikasi::query()->count());
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_tidak_ada_pengurangan_atau_perubahan_status_pembayaran_lain(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $gagal = $this->buatPembayaran($tagihan, StatusTransaksiPembayaran::Gagal);

        app(PembayaranOnlineService::class)->buatPending($tagihan);

        $this->assertSame(StatusTransaksiPembayaran::Gagal, $gagal->fresh()->status_transaksi);
        $this->assertNull($gagal->fresh()->tgl_bayar);
    }
    public function test_transaksi_pending_yang_sudah_ada_digunakan_kembali(): void
{
    $tagihan = $this->buatTagihan('1000000.00');

    $service = app(PembayaranOnlineService::class);

    $pertama = $service->buatPending($tagihan);
    $kedua = $service->buatAtauGunakanPending($tagihan);

    $this->assertSame(
        $pertama->getKey(),
        $kedua->getKey()
    );

    $this->assertSame(
        1,
        Pembayaran::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->count()
    );
}
}
