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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Webhook dan pemrosesan status pembayaran online Midtrans (NST-010 Fase 2).
 */
class MidtransNotificationTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'secret-test-midtrans-fase-2';

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-15 10:00:00 Asia/Jakarta');
        config(['services.midtrans.signature_secret_key' => self::SECRET]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function buatTagihan(
        string $nominal = '1000000.00',
        string $jatuhTempo = '2026-12-20',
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
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    private function buatPending(Tagihan $tagihan): Pembayaran
    {
        return app(PembayaranOnlineService::class)->buatPending($tagihan);
    }

    private function sign(string $orderId, string $statusCode, string $grossAmount): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.self::SECRET);
    }

    private function payload(
        Pembayaran $pembayaran,
        string $status = 'settlement',
        string $statusCode = '200',
        ?string $grossAmount = null,
        array $tambahan = [],
    ): array {
        $grossAmount ??= (string) $pembayaran->jumlah_bayar;

        return array_merge([
            'order_id' => $pembayaran->order_id,
            'status_code' => $statusCode,
            'gross_amount' => $grossAmount,
            'signature_key' => $this->sign($pembayaran->order_id, $statusCode, $grossAmount),
            'transaction_status' => $status,
            'transaction_id' => 'trx-'.$pembayaran->order_id,
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
            'currency' => 'IDR',
        ], $tambahan);
    }

    private function kirim(array $payload)
    {
        return $this->postJson(route('midtrans.notification'), $payload);
    }

    // ---------------------------------------------------------- Signature

    public function test_signature_valid_diterima(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran))
            ->assertOk()
            ->assertJson(['hasil' => 'diproses']);

        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
    }

    public function test_signature_invalid_ditolak_dan_tidak_mengubah_data(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran);
        $payload['signature_key'] = hash('sha512', 'salah');

        $this->kirim($payload)->assertForbidden();

        $this->assertSame(StatusTransaksiPembayaran::Pending, $pembayaran->fresh()->status_transaksi);
    }

    public function test_signature_hilang_ditolak_400(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran);
        unset($payload['signature_key']);

        $this->kirim($payload)->assertStatus(400);
    }

    public function test_secret_kosong_fail_closed_503(): void
    {
        config(['services.midtrans.signature_secret_key' => '']);
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran))->assertStatus(503);

        $this->assertSame(StatusTransaksiPembayaran::Pending, $pembayaran->fresh()->status_transaksi);
    }

    public function test_perubahan_satu_karakter_gross_amount_menggagalkan_signature(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, grossAmount: '1000000.00');
        $payload['gross_amount'] = '1000000.01';

        $this->kirim($payload)->assertForbidden();
    }

    public function test_format_gross_amount_asli_dipakai_saat_menghitung_signature(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, grossAmount: '1000000.00');
        $this->assertSame('1000000.00', $payload['gross_amount']);

        $this->kirim($payload)->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
    }

    // --------------------------------------------------------------- Route

    public function test_endpoint_menerima_request_tanpa_login_csrf_dan_tanpa_redirect(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $response = $this->post('/midtrans/notification', $this->payload($pembayaran));

        $response->assertOk();
        $this->assertFalse($response->isRedirect());
        $this->assertSame(route('midtrans.notification'), url('/midtrans/notification'));
    }

    // ------------------------------------------------------ Validasi lokal

    public function test_order_id_tidak_ditemukan_dikembalikan_200_dengan_warning(): void
    {
        Log::spy();
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran);
        $payload['order_id'] = 'NST-TIDAK-ADA';
        $payload['signature_key'] = $this->sign('NST-TIDAK-ADA', '200', (string) $pembayaran->jumlah_bayar);

        $this->kirim($payload)
            ->assertOk()
            ->assertJson(['hasil' => 'tidak_ditemukan']);

        $this->assertSame(1, Pembayaran::query()->count());
        Log::shouldHaveReceived('warning')->atLeast()->once();
    }

    public function test_order_id_pembayaran_tunai_diabaikan_sebagai_online(): void
    {
        $tagihan = $this->buatTagihan();
        $tunai = Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '1000000.00',
            'metode' => MetodePembayaran::Tunai,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => 'NST-TUNAI-ORDER',
        ]);

        $gross = '1000000.00';
        $payload = [
            'order_id' => 'NST-TUNAI-ORDER',
            'status_code' => '200',
            'gross_amount' => $gross,
            'signature_key' => $this->sign('NST-TUNAI-ORDER', '200', $gross),
            'transaction_status' => 'settlement',
        ];

        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'diabaikan']);
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $tunai->fresh()->status_transaksi);
        $this->assertSame(MetodePembayaran::Tunai, $tunai->fresh()->metode);
    }

    public function test_nominal_mismatch_diabaikan_tanpa_perubahan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, grossAmount: '999999.00');

        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'diabaikan']);

        $this->assertSame(StatusTransaksiPembayaran::Pending, $pembayaran->fresh()->status_transaksi);
        $this->assertNull($pembayaran->fresh()->tgl_bayar);
    }

    public function test_currency_selain_idr_ditolak(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, tambahan: ['currency' => 'USD']);

        $this->kirim($payload)->assertStatus(400);
    }

    public function test_payload_dengan_field_tambahan_tidak_dikenal_tetap_diproses(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, tambahan: [
            'merchant_id' => 'G001',
            'field_baru_midtrans' => ['nested' => true],
        ]);

        $this->kirim($payload)->assertOk();
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
    }

    public function test_payload_tidak_lengkap_ditolak_400(): void
    {
        $this->kirim(['order_id' => 'NST-X'])->assertStatus(400);
    }

    // -------------------------------------------------------------- Status

    public function test_pending_tidak_mengurangi_sisa_dan_tgl_bayar_tetap_null(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, status: 'pending', statusCode: '201');
        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'duplikat']);

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::Pending, $segar->status_transaksi);
        $this->assertNull($segar->tgl_bayar);
        $this->assertSame('0.00', $tagihan->fresh()->totalDibayar());
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_settlement_sukses_memperbarui_pembayaran_dan_tagihan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, status: 'settlement', tambahan: [
            'settlement_time' => '2026-12-14 15:30:00',
        ]);

        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'diproses']);

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $segar->status_transaksi);
        $this->assertSame('2026-12-14', $segar->tgl_bayar->format('Y-m-d'));
        $this->assertSame('settlement', $segar->status_midtrans);
        $this->assertSame('trx-'.$pembayaran->order_id, $segar->midtrans_transaction_id);
        $this->assertSame('bank_transfer', $segar->payment_type);
        $this->assertSame('accept', $segar->fraud_status);
        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
        $this->assertSame('0.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_capture_fraud_accept_sukses_dengan_tgl_hari_webhook_diterima(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'capture', tambahan: ['fraud_status' => 'accept']))
            ->assertOk();
        $segar = $pembayaran->fresh();

        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $segar->status_transaksi);
        $this->assertSame('2026-12-15', $segar->tgl_bayar->format('Y-m-d'));
    }

    public function test_capture_fraud_deny_tidak_dianggap_berhasil(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'capture', tambahan: ['fraud_status' => 'deny']))
            ->assertOk();

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::Gagal, $segar->status_transaksi);
        $this->assertNull($segar->tgl_bayar);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
        $this->assertSame(0, Notifikasi::query()->count());
    }

    public function test_capture_fraud_tidak_dikenal_masuk_perlu_ditinjau(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'capture', tambahan: ['fraud_status' => 'challenge']))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $pembayaran->fresh()->status_transaksi);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_capture_tanpa_fraud_status_sukses_jika_status_code_200(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, status: 'capture');
        unset($payload['fraud_status']);

        $this->kirim($payload)->assertOk();
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
    }

    public function test_settlement_dengan_status_code_bukan_200_tidak_berhasil(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'settlement', statusCode: '201'))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $pembayaran->fresh()->status_transaksi);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_deny_pada_transaksi_belum_berhasil_menjadi_gagal(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'deny', statusCode: '202', tambahan: ['fraud_status' => 'deny']))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Gagal, $pembayaran->fresh()->status_transaksi);
    }

    public function test_expire_menjadi_kedaluwarsa(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'expire', statusCode: '407'))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Kedaluwarsa, $pembayaran->fresh()->status_transaksi);
        $this->assertNull($pembayaran->fresh()->tgl_bayar);
        $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_cancel_menjadi_dibatalkan(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'cancel', statusCode: '407'))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Dibatalkan, $pembayaran->fresh()->status_transaksi);
    }

    public function test_failure_menjadi_gagal(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'failure', statusCode: '202'))
            ->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Gagal, $pembayaran->fresh()->status_transaksi);
    }

    public function test_refund_dan_chargeback_menjadi_perlu_ditinjau(): void
    {
        foreach (['refund', 'partial_refund', 'chargeback', 'partial_chargeback', 'authorize'] as $status) {
            $tagihan = $this->buatTagihan();
            $pembayaran = $this->buatPending($tagihan);

            $this->kirim($this->payload($pembayaran, status: $status, statusCode: '200'))
                ->assertOk();

            $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $pembayaran->fresh()->status_transaksi, $status);
            $this->assertSame('1000000.00', $tagihan->fresh()->sisaTagihan(), $status);
        }
    }

    public function test_status_tidak_dikenal_masuk_perlu_ditinjau_dan_tidak_merusak_enum(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'status_aneh_baru', statusCode: '200'))
            ->assertOk();

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $segar->status_transaksi);
        $this->assertSame('status_aneh_baru', $segar->status_midtrans);
    }

    // ---------------------------------------------------------- Idempotency

    public function test_webhook_settlement_dua_kali_hanya_membuat_satu_notifikasi(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);
        $payload = $this->payload($pembayaran);

        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'diproses']);
        $this->kirim($payload)->assertOk()->assertJson(['hasil' => 'duplikat']);

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $segar->status_transaksi);
        $this->assertSame(1, Pembayaran::query()->count());
        $this->assertSame(1, Notifikasi::query()->where('jenis', 'pembayaran_diterima')->count());
        $this->assertSame('1000000.00', $tagihan->fresh()->totalDibayar());
    }

    public function test_settlement_diikuti_pending_tidak_menurunkan_status(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'settlement'))->assertOk();
        $this->kirim($this->payload($pembayaran, status: 'pending', statusCode: '201'))->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
        $this->assertSame(1, Notifikasi::query()->count());
    }

    public function test_reversal_setelah_settlement_masuk_perlu_ditinjau(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'settlement'))->assertOk();
        $this->kirim($this->payload($pembayaran, status: 'refund', statusCode: '200'))->assertOk();

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $segar->status_transaksi);
        $this->assertSame('refund', $segar->status_midtrans);
        $this->assertSame(1, Notifikasi::query()->count());
    }

    public function test_berhasil_diikuti_notifikasi_gagal_lama_tidak_menurunkan_status(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'settlement'))->assertOk();
        $this->kirim($this->payload($pembayaran, status: 'failure', statusCode: '202'))->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $pembayaran->fresh()->status_transaksi);
    }

    public function test_terminal_gagal_lalu_notifikasi_sukses_masuk_perlu_ditinjau(): void
    {
        $tagihan = $this->buatTagihan();
        $pembayaran = $this->buatPending($tagihan);

        $this->kirim($this->payload($pembayaran, status: 'expire', statusCode: '407'))->assertOk();
        $this->kirim($this->payload($pembayaran, status: 'settlement', statusCode: '200'))->assertOk();

        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $pembayaran->fresh()->status_transaksi);
        $this->assertSame(0, Notifikasi::query()->count());
    }

    // ------------------------------------------------------- Data integrity

    public function test_pembayaran_parsial_sebelumnya_diperhitungkan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '400000');
        $pembayaran = $this->buatPending($tagihan->fresh());

        $this->assertSame('600000.00', $pembayaran->jumlah_bayar);

        $this->kirim($this->payload($pembayaran))->assertOk();

        $segar = $tagihan->fresh();
        $this->assertSame('1000000.00', $segar->totalDibayar());
        $this->assertSame('0.00', $segar->sisaTagihan());
        $this->assertSame(StatusTagihan::Lunas, $segar->status_tagihan);
    }

    public function test_nominal_berlebih_masuk_perlu_ditinjau_tanpa_melunasi_tagihan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        // Sisipkan pembayaran berhasil lain agar total setelah settlement melebihi nominal.
        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '400000.00',
            'metode' => MetodePembayaran::Tunai,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);

        $this->kirim($this->payload($pembayaran))->assertOk();

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::PerluDitinjau, $segar->status_transaksi);
        $this->assertNull($segar->tgl_bayar);

        $tagihanSegar = $tagihan->fresh();
        $this->assertNotSame(StatusTagihan::Lunas, $tagihanSegar->status_tagihan);
        $this->assertSame(0, Notifikasi::query()->count());
    }

    public function test_status_berhasil_wajib_memiliki_tgl_bayar_tidak_null(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $payload = $this->payload($pembayaran, status: 'capture');
        unset($payload['fraud_status']);

        $this->kirim($payload)->assertOk();

        $segar = $pembayaran->fresh();
        $this->assertSame(StatusTransaksiPembayaran::Berhasil, $segar->status_transaksi);
        $this->assertNotNull($segar->tgl_bayar);
    }

    public function test_duplikat_tidak_menimpa_tgl_bayar_yang_sudah_tersimpan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);

        $pertama = $this->payload($pembayaran, status: 'settlement', tambahan: [
            'settlement_time' => '2026-12-14 15:30:00',
        ]);
        $this->kirim($pertama)->assertOk();

        $kedua = $this->payload($pembayaran, status: 'settlement', tambahan: [
            'settlement_time' => '2026-12-15 09:00:00',
        ]);
        $this->kirim($kedua)->assertOk();

        $this->assertSame('2026-12-14', $pembayaran->fresh()->tgl_bayar->format('Y-m-d'));
    }

    public function test_notifikasi_hanya_dikirim_ke_pemilik_tagihan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');
        $pembayaran = $this->buatPending($tagihan);
        $pemilik = $tagihan->detailPemesanan->pemesanan->id_user;

        $pengelola = User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
        app(PembayaranService::class)->catatTunai($this->buatTagihan('500000.00'), '2026-12-15', '100000');

        $this->kirim($this->payload($pembayaran))->assertOk();

        $notifikasi = Notifikasi::query()->where('jenis', 'pembayaran_diterima')->get();
        $this->assertCount(2, $notifikasi);
        $pemilikNotifikasi = Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', 'pembayaran_diterima')
            ->get();

        $this->assertCount(1, $pemilikNotifikasi);
        $this->assertSame($pemilik, $pemilikNotifikasi->first()->id_user);
        $this->assertStringContainsString('Pembayaran online', $pemilikNotifikasi->first()->pesan);
        $this->assertNotSame($pengelola->getKey(), $pemilikNotifikasi->first()->id_user);
    }

    public function test_transaksi_tunai_lama_tetap_normal(): void
    {
        $tagihan = $this->buatTagihan('500000.00');

        $hasil = app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '500000');

        $this->assertSame('0.00', $hasil['sisa']);
        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
    }
}
