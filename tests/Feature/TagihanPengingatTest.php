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
use App\Services\PengingatTagihanService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TagihanPengingatTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-10 10:00:00 Asia/Jakarta');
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

    private function buatTagihan(
        ?User $pemilik = null,
        string $jatuhTempo = '2026-12-13',
        string $nominal = '1000000.00',
        StatusTagihan $status = StatusTagihan::BelumDibayar,
    ): Tagihan {
        $this->urutan++;

        $kamar = new Kamar([
            'no_kamar' => (string) (500 + $this->urutan),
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
            'nama_pemesan' => $pemilik?->name ?? 'Tanpa Akun',
            'email_pemesan' => $pemilik?->email ?? "tamu{$this->urutan}@nestora.test",
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->forceFill(['id_user' => $pemilik?->getKey()]);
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

        $tagihan = new Tagihan([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-01',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
        ]);
        $tagihan->status_tagihan = $status;
        $tagihan->save();

        return $tagihan;
    }

    public function test_h3_mengirim_satu_pengingat(): void
    {
        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik, jatuhTempo: '2026-12-13');

        $this->artisan('tagihan:kirim-pengingat')
            ->expectsOutputToContain('1 dikirim')
            ->assertSuccessful();

        $notifikasi = Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', 'pengingat_tagihan_h3')
            ->get();

        $this->assertCount(1, $notifikasi);
        $this->assertSame($pemilik->getKey(), $notifikasi->first()->id_user);
        $this->assertStringContainsString('13/12/2026', $notifikasi->first()->pesan);
        $this->assertStringContainsString('1.000.000', $notifikasi->first()->pesan);
    }

    public function test_h1_mengirim_satu_pengingat(): void
    {
        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik, jatuhTempo: '2026-12-11');

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'id_user' => $pemilik->getKey(),
            'jenis' => 'pengingat_tagihan_h1',
        ]);
        $this->assertSame(1, Notifikasi::query()->where('jenis', 'pengingat_tagihan_h1')->count());
    }

    public function test_terlambat_mengirim_satu_notifikasi_dan_hanya_sekali(): void
    {
        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik, jatuhTempo: '2026-12-09');

        app(PengingatTagihanService::class)->kirimPengingat();

        $notifikasi = Notifikasi::query()->where('jenis', 'tagihan_terlambat')->get();
        $this->assertCount(1, $notifikasi);
        $this->assertSame($tagihan->getKey(), $notifikasi->first()->id_tagihan);
        $this->assertStringContainsString('terlambat', strtolower($notifikasi->first()->pesan));

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, Notifikasi::query()->where('jenis', 'tagihan_terlambat')->count());
    }

    public function test_tagihan_lunas_tidak_mendapat_pengingat(): void
    {
        $tagihan = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-13');
        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-10',
            'jumlah_bayar' => '1000000.00',
            'metode' => MetodePembayaran::Tunai,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);
        $tagihan->update(['status_tagihan' => StatusTagihan::Lunas]);

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(0, Notifikasi::query()->where('id_tagihan', $tagihan->getKey())->count());
    }

    public function test_pembayaran_parsial_menampilkan_sisa_yang_benar(): void
    {
        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik, jatuhTempo: '2026-12-13', nominal: '1000000.00');
        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-09',
            'jumlah_bayar' => '400000.00',
            'metode' => MetodePembayaran::Tunai,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);

        app(PengingatTagihanService::class)->kirimPengingat();

        $notifikasi = Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', 'pengingat_tagihan_h3')
            ->firstOrFail();

        $this->assertStringContainsString('600.000', $notifikasi->pesan);
        $this->assertStringNotContainsString('1.000.000', $notifikasi->pesan);
    }

    public function test_command_berulang_tidak_menggandakan_notifikasi(): void
    {
        $tagihan = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-13');

        app(PengingatTagihanService::class)->kirimPengingat();
        app(PengingatTagihanService::class)->kirimPengingat();
        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, Notifikasi::query()->where('id_tagihan', $tagihan->getKey())->count());
    }

    public function test_tagihan_tanpa_id_user_tidak_mengirim_notifikasi_tanpa_error(): void
    {
        $tagihan = $this->buatTagihan(null, jatuhTempo: '2026-12-13');

        $hasil = app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(0, $hasil['dikirim']);
        $this->assertSame(0, Notifikasi::query()->where('id_tagihan', $tagihan->getKey())->count());
    }

    public function test_notifikasi_hanya_untuk_pemilik_tagihan(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik, jatuhTempo: '2026-12-13');

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('id_user', $pemilik->getKey())
            ->count());
        $this->assertSame(0, Notifikasi::query()
            ->where('id_user', $lain->getKey())
            ->count());
    }

    public function test_perhitungan_tanggal_mengikuti_wib(): void
    {
        // 2026-12-13 00:05 WIB = 2026-12-12 17:05 UTC; jatuh tempo 2026-12-16 -> H-3.
        $tagihan = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-16');
        CarbonImmutable::setTestNow('2026-12-12 17:05:00 UTC');

        $hasil = app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, $hasil['dikirim']);
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_scheduler_pengingat_terdaftar_pukul_nol_nol_lima_belas_asia_jakarta(): void
    {
        $acara = collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:kirim-pengingat'));

        $this->assertNotNull($acara);
        $this->assertSame('15 0 * * *', $acara->expression);
        $this->assertSame('Asia/Jakarta', $acara->timezone);
        $this->assertTrue($acara->withoutOverlapping);

        $this->assertNotNull(collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:buat-otomatis')));
        $this->assertNotNull(collect(app(Schedule::class)->events())
            ->first(fn ($event): bool => str_contains((string) $event->command, 'tagihan:perbarui-status')));
    }

    public function test_command_mengembalikan_failure_saat_service_gagal(): void
    {
        $this->mock(PengingatTagihanService::class)
            ->shouldReceive('kirimPengingat')
            ->once()
            ->andReturn(['dikirim' => 0, 'dilewati' => 0, 'gagal' => 1]);

        $this->artisan('tagihan:kirim-pengingat')
            ->expectsOutputToContain('1 gagal')
            ->assertFailed();
    }

    public function test_kegagalan_satu_tagihan_tidak_menghentikan_lainnya(): void
    {
        $gagal = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-13', nominal: '1000000.00');
        $berhasil = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-13', nominal: '1000000.00');

        Notifikasi::creating(function (Notifikasi $model) use ($gagal): void {
            if ((int) $model->id_tagihan === (int) $gagal->getKey()) {
                throw new DomainException('Simulasi kegagalan notifikasi.');
            }
        });

        $hasil = app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, $hasil['dikirim']);
        $this->assertSame(1, $hasil['gagal']);
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $berhasil->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
        $this->assertDatabaseMissing('notifikasi', [
            'id_tagihan' => $gagal->getKey(),
        ]);
    }
}
