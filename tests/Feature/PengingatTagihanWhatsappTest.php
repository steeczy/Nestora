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
use App\Models\PengirimanWhatsapp;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\PengingatTagihanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PengingatTagihanWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-12-10 10:00:00 Asia/Jakarta');
        config([
            'services.fonnte.enabled' => true,
            'services.fonnte.token' => 'token-uji-rahasia',
            'services.fonnte.base_url' => 'https://api.fonnte.test',
            'nestora.public_url' => 'https://nestora.example.id',
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function penghuni(bool $setuju = true, ?string $noHp = '081234567890'): User
    {
        $user = User::factory()->create([
            'name' => 'Budi Santoso',
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
            'no_hp' => $noHp,
        ]);

        $user->forceFill(['persetujuan_whatsapp' => $setuju])->save();

        return $user;
    }

    private function buatTagihan(
        ?User $pemilik,
        string $jatuhTempo = '2026-12-13',
        string $nominal = '1500000.00',
        string $noKamar = '555',
    ): Tagihan {
        $this->urutan++;

        $kamar = new Kamar([
            'no_kamar' => $noKamar,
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
        $tagihan->status_tagihan = StatusTagihan::BelumDibayar;
        $tagihan->save();

        return $tagihan;
    }

    public function test_fonnte_berhasil_menerima_permintaan_dan_pesan_memuat_data_benar(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response([
                'status' => true,
                'process' => 'pending',
                'id' => ['80367170'],
                'requestid' => 2937124,
                'target' => ['6281234567890'],
            ], 200),
        ]);

        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik);

        $hasil = app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, $hasil['dikirim']);

        $pengiriman = PengirimanWhatsapp::query()->sole();
        $this->assertSame('queued', $pengiriman->status);
        $this->assertSame('80367170', $pengiriman->provider_message_id);
        $this->assertSame('2937124', $pengiriman->provider_request_id);
        $this->assertSame('6281234567890', $pengiriman->target);

        Http::assertSent(function (Request $request) use ($tagihan): bool {
            $data = $request->data();

            return $request->url() === 'https://api.fonnte.test/send'
                && $request->header('Authorization') === ['token-uji-rahasia']
                && $data['target'] === '6281234567890'
                && $data['preview'] === false
                && str_contains($data['message'], 'Halo, Budi Santoso.')
                && str_contains($data['message'], '- Kamar: 555')
                && str_contains($data['message'], '1.500.000')
                && str_contains($data['message'], '13/12/2026')
                && str_contains($data['message'], 'https://nestora.example.id/penghuni/tagihan/'.$tagihan->getKey());
        });
    }

    public function test_fonnte_menolak_permintaan_menjadi_failed(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response([
                'status' => false,
                'reason' => 'invalid target',
            ], 200),
        ]);

        $tagihan = $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();

        $pengiriman = PengirimanWhatsapp::query()->sole();
        $this->assertSame('failed', $pengiriman->status);
        $this->assertStringContainsString('invalid target', (string) $pengiriman->error);
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_timeout_menghasilkan_status_unknown(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::failedConnection(),
        ]);

        $tagihan = $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();

        $pengiriman = PengirimanWhatsapp::query()->sole();
        $this->assertSame('unknown', $pengiriman->status);
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_http_5xx_menghasilkan_unknown(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response('bad gateway', 502),
        ]);

        $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame('unknown', PengirimanWhatsapp::query()->sole()->status);
    }

    public function test_fonnte_nonaktif_tidak_mengirim(): void
    {
        Http::fake();
        config(['services.fonnte.enabled' => false]);

        $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertNothingSent();
        $this->assertSame(0, PengirimanWhatsapp::query()->count());
    }

    public function test_token_kosong_tidak_mengirim(): void
    {
        Http::fake();
        config(['services.fonnte.token' => '']);

        $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertNothingSent();
        $this->assertSame(0, PengirimanWhatsapp::query()->count());
    }

    public function test_url_publik_kosong_atau_lokal_tidak_mengirim(): void
    {
        Http::fake();

        foreach ([null, '', 'http://localhost', 'http://127.0.0.1:8000', 'http://192.168.1.10'] as $url) {
            config(['nestora.public_url' => $url]);

            $pemilik = $this->penghuni();
            $tagihan = $this->buatTagihan($pemilik, noKamar: '55'.$this->urutan);

            app(PengingatTagihanService::class)->kirimPengingat();

            $this->assertSame(0, PengirimanWhatsapp::query()
                ->where('id_tagihan', $tagihan->getKey())
                ->count(), 'URL: '.var_export($url, true));
        }

        Http::assertNothingSent();
    }

    public function test_penghuni_tidak_setuju_tidak_menerima_pesan(): void
    {
        Http::fake();

        $tagihan = $this->buatTagihan($this->penghuni(false));

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertNothingSent();
        $this->assertSame(0, PengirimanWhatsapp::query()->count());
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_nomor_tidak_valid_tidak_dikirim(): void
    {
        Http::fake();

        $tagihan = $this->buatTagihan($this->penghuni(true, '12345'));

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertNothingSent();
        $this->assertSame(0, PengirimanWhatsapp::query()->count());
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_tagihan_lunas_tidak_menerima_pengingat_whatsapp(): void
    {
        Http::fake();

        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik);
        $tagihan->status_tagihan = StatusTagihan::Lunas;
        $tagihan->save();

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertNothingSent();
        $this->assertSame(0, PengirimanWhatsapp::query()->count());
    }

    public function test_deduplikasi_whatsapp_mencegah_pengiriman_berulang(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response([
                'status' => true,
                'process' => 'pending',
                'id' => ['80367170'],
            ], 200),
        ]);

        $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();
        app(PengingatTagihanService::class)->kirimPengingat();
        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertSentCount(1);
        $this->assertSame(1, PengirimanWhatsapp::query()->count());
    }

    public function test_status_unknown_tidak_dikirim_ulang_otomatis(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::failedConnection(),
        ]);

        $this->buatTagihan($this->penghuni());

        app(PengingatTagihanService::class)->kirimPengingat();
        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertSentCount(1);
        $this->assertSame('unknown', PengirimanWhatsapp::query()->sole()->status);
    }

    public function test_notifikasi_internal_tetap_berjalan_saat_fonnte_gagal(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::failedConnection(),
        ]);

        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik);

        $hasil = app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertSame(1, $hasil['dikirim']);
        $this->assertSame(0, $hasil['gagal']);
        $this->assertDatabaseHas('notifikasi', [
            'id_tagihan' => $tagihan->getKey(),
            'id_user' => $pemilik->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
        ]);
    }

    public function test_whatsapp_tetap_diproses_walau_notifikasi_internal_sudah_ada(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response([
                'status' => true,
                'process' => 'pending',
                'id' => ['999001'],
            ], 200),
        ]);

        $pemilik = $this->penghuni();
        $tagihan = $this->buatTagihan($pemilik);

        Notifikasi::query()->create([
            'id_user' => $pemilik->getKey(),
            'id_tagihan' => $tagihan->getKey(),
            'jenis' => 'pengingat_tagihan_h3',
            'pesan' => 'Sudah ada.',
            'tgl_kirim' => now('UTC'),
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        app(PengingatTagihanService::class)->kirimPengingat();

        Http::assertSentCount(1);
        $this->assertSame(1, PengirimanWhatsapp::query()->count());
        $this->assertSame('queued', PengirimanWhatsapp::query()->sole()->status);
        $this->assertSame(1, Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', 'pengingat_tagihan_h3')
            ->count());
    }

    public function test_pengingat_h1_dan_terlambat_mengirim_whatsapp(): void
    {
        Http::fake([
            'api.fonnte.test/send' => Http::response([
                'status' => true,
                'process' => 'pending',
                'id' => ['1'],
            ], 200),
        ]);

        $h1 = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-11', noKamar: '601');
        $terlambat = $this->buatTagihan($this->penghuni(), jatuhTempo: '2026-12-09', noKamar: '602');

        app(PengingatTagihanService::class)->kirimPengingat();

        $this->assertDatabaseHas('pengiriman_whatsapp', [
            'id_tagihan' => $h1->getKey(),
            'jenis' => 'pengingat_tagihan_h1',
        ]);
        $this->assertDatabaseHas('pengiriman_whatsapp', [
            'id_tagihan' => $terlambat->getKey(),
            'jenis' => 'tagihan_terlambat',
        ]);
    }
}
