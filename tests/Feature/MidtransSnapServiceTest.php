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
use App\Services\MidtransSnapGateway;
use App\Services\MidtransSnapService;
use App\Services\PembayaranOnlineService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class MidtransSnapServiceTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(
            '2026-12-15 10:00:00 Asia/Jakarta'
        );
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private function buatTagihan(
        string $nominal = '1000000.00',
    ): Tagihan {
        $this->urutan++;

        $penghuni = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);

        $kamar = new Kamar([
            'no_kamar' => (string) (200 + $this->urutan),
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
            'jatuh_tempo' => '2026-12-20',
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    private function buatPending(Tagihan $tagihan): Pembayaran
    {
        return app(PembayaranOnlineService::class)
            ->buatPending($tagihan);
    }

    private function pasangGatewayMock(): Mockery\MockInterface
    {
        $gateway = Mockery::mock(MidtransSnapGateway::class);

        $this->app->instance(
            MidtransSnapGateway::class,
            $gateway
        );

        return $gateway;
    }

    // ----------------------------------------------------------
    // A. Pembuatan Snap Token
    // ----------------------------------------------------------

    public function test_snap_token_berhasil_dibuat_dan_disimpan(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldReceive('mintaToken')
            ->once()
            ->with([
                'transaction_details' => [
                    'order_id' => $pembayaran->order_id,
                    'gross_amount' => 1000000,
                ],
                'page_expiry' => [
                    'duration' => 24,
                    'unit' => 'hours',
                ],
            ])
            ->andReturn('snap-token-test');

        $token = app(MidtransSnapService::class)
            ->buatToken($pembayaran);

        $segar = $pembayaran->fresh();

        $this->assertSame('snap-token-test', $token);
        $this->assertSame('snap-token-test', $segar->snap_token);

        $this->assertSame(
            '2026-12-16 03:00:00',
            
            $segar->snap_token_expires_at->format('Y-m-d H:i:s')
);
    }

    // ----------------------------------------------------------
    // B. Penggunaan kembali token
    // ----------------------------------------------------------

    public function test_snap_token_yang_masih_berlaku_digunakan_kembali(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $pembayaran->snap_token = 'snap-token-lama';
        $pembayaran->snap_token_expires_at = CarbonImmutable::now('UTC')->addHours(2);
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $token = app(MidtransSnapService::class)
            ->buatToken($pembayaran);

        $this->assertSame('snap-token-lama', $token);
        $this->assertSame(
            'snap-token-lama',
            $pembayaran->fresh()->snap_token
        );
    }

    // ----------------------------------------------------------
    // C. Validasi transaksi
    // ----------------------------------------------------------

    public function test_pembayaran_tunai_ditolak(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $pembayaran->metode = MetodePembayaran::Tunai;
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('bukan pembayaran online');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }

    public function test_transaksi_selain_pending_ditolak(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $pembayaran->status_transaksi = StatusTransaksiPembayaran::Berhasil;
        $pembayaran->tgl_bayar = '2026-12-15';
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('tidak dalam status Pending');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }

    public function test_order_id_kosong_ditolak(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $pembayaran->order_id = null;
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Order ID');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }

    public function test_nominal_pecahan_rupiah_ditolak(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        // Simulasi data tidak valid yang tersimpan di database.
        $pembayaran->jumlah_bayar = '1000000.50';
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('rupiah bulat');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }

    // ----------------------------------------------------------
    // D. Penanganan token kedaluwarsa
    // ----------------------------------------------------------

    public function test_snap_token_kedaluwarsa_tidak_dibuat_ulang_otomatis(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $pembayaran->snap_token = 'snap-token-kedaluwarsa';
        $pembayaran->snap_token_expires_at = CarbonImmutable::now('UTC')->subHour();
        $pembayaran->save();

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldNotReceive('mintaToken');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('telah kedaluwarsa');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }

    // ----------------------------------------------------------
    // E. Kegagalan API Midtrans
    // ----------------------------------------------------------

    public function test_kegagalan_gateway_tidak_menyimpan_token(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldReceive('mintaToken')
            ->once()
            ->andThrow(new RuntimeException('Gangguan API test.'));

        try {
            app(MidtransSnapService::class)->buatToken($pembayaran);

            $this->fail('Gangguan API seharusnya diteruskan.');
        } catch (RuntimeException $e) {
            $this->assertSame('Gangguan API test.', $e->getMessage());
        }

        $segar = $pembayaran->fresh();

        $this->assertNull($segar->snap_token);
        $this->assertNull($segar->snap_token_expires_at);
    }

    public function test_status_berubah_saat_gateway_dipanggil_token_tidak_disimpan(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $gateway = $this->pasangGatewayMock();

        $gateway->shouldReceive('mintaToken')
            ->once()
            ->andReturnUsing(function () use ($pembayaran): string {
                Pembayaran::query()
                    ->whereKey($pembayaran->getKey())
                    ->update([
                        'status_transaksi' => StatusTransaksiPembayaran::Berhasil->value,
                        'tgl_bayar' => '2026-12-15',
                    ]);

                return 'token-tidak-boleh-disimpan';
            });

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Status transaksi berubah');

        app(MidtransSnapService::class)->buatToken($pembayaran);
    }
}