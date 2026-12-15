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
use App\Services\PembayaranService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pengujian pembaruan status tagihan otomatis (NST-011).
 */
class StatusTagihanOtomatisTest extends TestCase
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

    private function buatTagihan(
        string $nominal = '1500000.00',
        string $jatuhTempo = '2026-12-20',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
    ): Tagihan {
        $this->urutanKamar++;

        $penghuni = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);

        $kamar = new Kamar([
            'no_kamar' => (string) $this->urutanKamar,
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
            'tgl_tagihan' => '2026-12-08',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => $status,
        ]);
    }

    private function tambahPembayaranBerhasil(Tagihan $tagihan, string $jumlah, string $tgl = '2026-12-10'): void
    {
        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => $tgl,
            'jumlah_bayar' => $jumlah,
            'metode' => MetodePembayaran::Tunai,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);
    }

    public function test_belum_jatuh_tempo_tanpa_pembayaran_tetap_belum_dibayar(): void
    {
        $tagihan = $this->buatTagihan('1500000.00', jatuhTempo: '2026-12-20');

        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
    }

    public function test_belum_jatuh_tempo_dengan_pembayaran_sebagian_tetap_belum_dibayar(): void
    {
        $tagihan = $this->buatTagihan('1500000.00', jatuhTempo: '2026-12-20');
        $this->tambahPembayaranBerhasil($tagihan, '500000.00');

        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
    }

    public function test_lewat_jatuh_tempo_tanpa_pembayaran_menjadi_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1500000.00', jatuhTempo: '2026-12-14');

        $this->artisan('tagihan:perbarui-status')
            ->expectsOutputToContain('1 tagihan diperiksa, 1 tagihan diperbarui')
            ->assertSuccessful();

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->fresh()->status_tagihan);
    }

    public function test_lewat_jatuh_tempo_dengan_pembayaran_sebagian_tetap_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1500000.00', jatuhTempo: '2026-12-10');
        $this->tambahPembayaranBerhasil($tagihan, '700000.00');

        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->fresh()->status_tagihan);
    }

    public function test_pembayaran_penuh_menjadi_lunas(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10');
        $this->tambahPembayaranBerhasil($tagihan, '400000.00');
        $this->tambahPembayaranBerhasil($tagihan, '600000.00');

        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
    }

    public function test_tagihan_lunas_tidak_berubah_menjadi_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-01', status: StatusTagihan::Lunas);
        $this->tambahPembayaranBerhasil($tagihan, '1000000.00', '2026-12-01');

        CarbonImmutable::setTestNow('2026-12-25 10:00:00 Asia/Jakarta');

        $this->artisan('tagihan:perbarui-status')
            ->expectsOutputToContain('1 tagihan diperiksa, 0 tagihan diperbarui')
            ->assertSuccessful();

        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
    }

    public function test_pembayaran_berstatus_gagal_atau_pending_tidak_dihitung(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10');

        foreach (['gagal', 'pending'] as $idx => $statusTransaksi) {
            DB::table('pembayaran')->insert([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => '2026-12-09',
                'jumlah_bayar' => '1000000.00',
                'metode' => 'transfer',
                'bukti_bayar' => null,
                'status_transaksi' => $statusTransaksi,
                'order_id' => 'ORD-TEST-'.$idx,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->fresh()->status_tagihan);
    }

    public function test_tanggal_jatuh_tempo_hari_ini_belum_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-15');

        CarbonImmutable::setTestNow('2026-12-15 23:59:00 Asia/Jakarta');
        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::BelumDibayar, $tagihan->fresh()->status_tagihan);
    }

    public function test_hari_berikutnya_setelah_jatuh_tempo_menjadi_terlambat(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-15');

        CarbonImmutable::setTestNow('2026-12-16 00:05:00 Asia/Jakarta');
        $this->artisan('tagihan:perbarui-status')->assertSuccessful();

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->fresh()->status_tagihan);
    }

    public function test_command_idempotent_saat_dijalankan_berulang_kali(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10');

        $this->artisan('tagihan:perbarui-status')
            ->expectsOutputToContain('1 tagihan diperiksa, 1 tagihan diperbarui')
            ->assertSuccessful();

        $this->artisan('tagihan:perbarui-status')
            ->expectsOutputToContain('1 tagihan diperiksa, 0 tagihan diperbarui')
            ->assertSuccessful();

        $this->assertSame(StatusTagihan::Terlambat, $tagihan->fresh()->status_tagihan);
    }

    public function test_pembayaran_parsial_pada_tagihan_terlambat_tetap_terlambat_di_database(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10', status: StatusTagihan::Terlambat);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.tagihan.bayar', $tagihan), [
                'tgl_bayar' => '2026-12-15',
                'jumlah_bayar' => '300000',
            ])
            ->assertSessionHas('status');

        $segar = $tagihan->fresh();
        $this->assertSame(StatusTagihan::Terlambat, $segar->status_tagihan);
        $this->assertSame(StatusTagihan::Terlambat, $segar->statusTampilan());
        $this->assertSame('700000.00', $segar->sisaTagihan());
    }

    public function test_pembayaran_penuh_pada_tagihan_terlambat_langsung_menjadi_lunas(): void
    {
        $tagihan = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10', status: StatusTagihan::Terlambat);

        $hasil = app(PembayaranService::class)->catatTunai($tagihan, '2026-12-15', '1000000');

        $this->assertSame(StatusTagihan::Lunas, $hasil['tagihan']->status_tagihan);
        $this->assertSame('0.00', $hasil['sisa']);
        $this->assertSame(StatusTagihan::Lunas, $tagihan->fresh()->status_tagihan);
    }

    public function test_scheduler_terdaftar_pukul_nol_nol_lima_asia_jakarta(): void
    {
        $acara = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:perbarui-status'));

        $this->assertNotNull($acara);
        $this->assertSame('5 0 * * *', $acara->expression);
        $this->assertSame('Asia/Jakarta', $acara->timezone);
        $this->assertTrue($acara->withoutOverlapping);
    }

    public function test_tagihan_yang_statusnya_tidak_berubah_tidak_ditulis_ulang(): void
    {
        $berubah = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-10');
        $tetap = $this->buatTagihan('1000000.00', jatuhTempo: '2026-12-20');

        DB::table('tagihan')
            ->where('id_tagihan', $tetap->getKey())
            ->update(['updated_at' => '2026-12-01 08:00:00']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->artisan('tagihan:perbarui-status')
            ->expectsOutputToContain('2 tagihan diperiksa, 1 tagihan diperbarui')
            ->assertSuccessful();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $updateTagihan = collect($queries)->filter(
            fn (array $entry): bool => str_starts_with(strtolower(trim($entry['query'])), 'update "tagihan"')
                || str_starts_with(strtolower(trim($entry['query'])), 'update `tagihan`')
        );

        $this->assertCount(1, $updateTagihan);
        $this->assertSame(
            $berubah->getKey(),
            collect($updateTagihan->first()['bindings'])->last()
        );
        $this->assertSame('2026-12-01 08:00:00', $tetap->fresh()->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame(StatusTagihan::Terlambat, $berubah->fresh()->status_tagihan);
    }
}
