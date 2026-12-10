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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Route, controller, dan tampilan check-in (AD12 Tahap 2, FR-06).
 */
class CheckinHalamanTest extends TestCase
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

    private function penghuni(string $email = 'huni@nestora.test'): User
    {
        return User::factory()->create([
            'name' => 'Penghuni Uji',
            'email' => $email,
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function pengelola(string $email = 'pengelola@nestora.test'): User
    {
        return User::factory()->pengelola()->create([
            'email' => $email,
            'status' => StatusUser::Aktif,
        ]);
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

    // --------------------------------------------------------- akses penghuni

    public function test_penghuni_aktif_dapat_membuka_index(): void
    {
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.index'))
            ->assertOk()
            ->assertSee('Pengajuan Check-in')
            ->assertSee('Status Masa Sewa')
            ->assertSee('Dipesan');
    }

    public function test_penghuni_hanya_melihat_reservasi_miliknya(): void
    {
        $penghuni = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');

        $milik = $this->buatDetail($penghuni, $this->buatKamar('101'));
        $this->buatDetail($lain, $this->buatKamar('999'));

        $response = $this->actingAs($penghuni)->get(route('penghuni.checkin.index'));

        $response->assertOk()->assertSee('101')->assertDontSee('999');
        $response->assertViewHas('daftar', fn ($daftar): bool => $daftar->count() === 1
            && $daftar->first()->getKey() === $milik->getKey());
    }

    public function test_penghuni_dapat_membuka_detail_miliknya(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertOk()
            ->assertSee('Informasi Masa Sewa')
            ->assertSee('101');
    }

    public function test_penghuni_mendapat_404_saat_membuka_detail_penghuni_lain(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');
        $detail = $this->buatDetail($pemilik);

        $this->actingAs($lain)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertNotFound();
    }

    public function test_penghuni_lain_tidak_dapat_mengajukan_checkin_lewat_post(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');
        $detail = $this->buatDetail($pemilik);

        $this->actingAs($lain)
            ->post(route('penghuni.checkin.ajukan', $detail))
            ->assertNotFound();

        $this->assertNull($detail->fresh()->status_pengajuan_checkin);
    }

    public function test_penghuni_dapat_mengajukan_checkin_lewat_post(): void
    {
        $penghuni = $this->penghuni();
        $this->pengelola();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->post(route('penghuni.checkin.ajukan', $detail))
            ->assertRedirect(route('penghuni.checkin.show', $detail))
            ->assertSessionHas('status');

        $this->assertSame(StatusPengajuan::Menunggu, $detail->fresh()->status_pengajuan_checkin);
        $this->assertDatabaseCount('notifikasi', 1);
    }

    public function test_status_dan_tanggal_dari_request_tidak_dapat_dimanipulasi(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->post(route('penghuni.checkin.ajukan', $detail), [
                'status_pengajuan_checkin' => StatusPengajuan::Disetujui->value,
                'tgl_pengajuan_checkin' => '2000-01-01',
                'tgl_verifikasi_checkin' => '2000-01-02',
                'status_sewa' => StatusSewa::Aktif->value,
                'status_kamar' => StatusKamar::Terisi->value,
            ])
            ->assertRedirect(route('penghuni.checkin.show', $detail));

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkin);
        $this->assertSame('2026-12-08', $segar->tgl_pengajuan_checkin->toDateString());
        $this->assertNull($segar->tgl_verifikasi_checkin);
        $this->assertSame(StatusSewa::Dipesan, $segar->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $segar->kamar->fresh()->status_kamar);
    }

    public function test_penghuni_melihat_status_menunggu_setelah_mengajukan(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)->post(route('penghuni.checkin.ajukan', $detail));

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertOk()
            ->assertSee('Menunggu Verifikasi')
            ->assertDontSee('Ajukan Check-in</button>', false);
    }

    public function test_penghuni_melihat_alasan_penolakan_dan_dapat_mengajukan_ulang(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Ditolak,
            'tgl_pengajuan_checkin' => '2026-12-07',
            'tgl_verifikasi_checkin' => '2026-12-07 11:00:00',
            'alasan_penolakan_checkin' => 'Kamar masih dibersihkan.',
        ]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertOk()
            ->assertSee('Kamar masih dibersihkan.')
            ->assertSee('Ajukan Check-in');

        $this->actingAs($penghuni)
            ->post(route('penghuni.checkin.ajukan', $detail))
            ->assertSessionHas('status');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Menunggu, $segar->status_pengajuan_checkin);
        $this->assertNull($segar->alasan_penolakan_checkin);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $detail = $this->buatDetail($this->penghuni());

        $this->get(route('penghuni.checkin.index'))->assertRedirect(route('login'));
        $this->get(route('penghuni.checkin.show', $detail))->assertRedirect(route('login'));
        $this->post(route('penghuni.checkin.ajukan', $detail))->assertRedirect(route('login'));
    }

    public function test_pengelola_tidak_dapat_mengakses_route_penghuni(): void
    {
        $pengelola = $this->pengelola();
        $detail = $this->buatDetail($this->penghuni());

        $this->actingAs($pengelola)->get(route('penghuni.checkin.index'))->assertForbidden();
        $this->actingAs($pengelola)->get(route('penghuni.checkin.show', $detail))->assertForbidden();
        $this->actingAs($pengelola)->post(route('penghuni.checkin.ajukan', $detail))->assertForbidden();
    }

    // --------------------------------------------------------- akses pengelola

    public function test_pengelola_dapat_melihat_daftar_pengajuan(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkin.index'))
            ->assertOk()
            ->assertSee('Verifikasi Check-in')
            ->assertSee($detail->pemesanan->nama_pemesan);
    }

    public function test_daftar_pengelola_hanya_menampilkan_menunggu(): void
    {
        $penghuni = $this->penghuni();
        $menunggu = $this->buatDetail($penghuni, $this->buatKamar('101'), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);
        $this->buatDetail($penghuni, $this->buatKamar('999'), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Disetujui,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $response = $this->actingAs($this->pengelola())->get(route('pengelola.checkin.index'));

        $response->assertOk()->assertSee('101')->assertDontSee('999');
        $response->assertViewHas('daftar', fn ($daftar): bool => $daftar->count() === 1
            && $daftar->first()->getKey() === $menunggu->getKey());
    }

    public function test_daftar_pengelola_menyaring_status_tidak_konsisten(): void
    {
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni, $this->buatKamar('201'), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ], atributPemesanan: ['status_pemesanan' => StatusPemesanan::Menunggu]);
        $this->buatDetail($penghuni, $this->buatKamar('202', StatusKamar::Kosong), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);
        $this->buatDetail($penghuni, $this->buatKamar('203'), statusSewa: StatusSewa::Aktif, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkin.index'))
            ->assertOk()
            ->assertViewHas('daftar', fn ($daftar): bool => $daftar->isEmpty());
    }

    public function test_pengelola_dapat_membuka_detail_pengajuan(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkin.show', $detail))
            ->assertOk()
            ->assertSee('Identitas Penghuni')
            ->assertSee('Setujui Check-in');
    }

    public function test_pengelola_mendapat_404_untuk_detail_tanpa_pengajuan(): void
    {
        $detail = $this->buatDetail($this->penghuni());

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkin.show', $detail))
            ->assertNotFound();
    }

    public function test_pengelola_dapat_menyetujui(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkin.setujui', $detail))
            ->assertRedirect(route('pengelola.checkin.show', $detail))
            ->assertSessionHas('status');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Disetujui, $segar->status_pengajuan_checkin);
        $this->assertSame(StatusSewa::Aktif, $segar->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $segar->kamar->fresh()->status_kamar);
        $this->assertSame(1, Notifikasi::query()->where('jenis', 'hasil_checkin_disetujui')->count());
    }

    public function test_pengelola_dapat_menolak_dengan_alasan_valid(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkin.tolak', $detail), [
                'alasan_penolakan' => '  Kamar belum siap.  ',
            ])
            ->assertRedirect(route('pengelola.checkin.show', $detail))
            ->assertSessionHas('status');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Ditolak, $segar->status_pengajuan_checkin);
        $this->assertSame('Kamar belum siap.', $segar->alasan_penolakan_checkin);
        $this->assertSame(StatusSewa::Dipesan, $segar->status_sewa);
        $this->assertSame(StatusKamar::Dipesan, $segar->kamar->fresh()->status_kamar);
    }

    public function test_penolakan_tanpa_alasan_ditolak_validasi(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.checkin.tolak', $detail), [])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->actingAs($pengelola)
            ->post(route('pengelola.checkin.tolak', $detail), ['alasan_penolakan' => '   '])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->actingAs($pengelola)
            ->post(route('pengelola.checkin.tolak', $detail), ['alasan_penolakan' => 'ok'])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->assertSame(StatusPengajuan::Menunggu, $detail->fresh()->status_pengajuan_checkin);
    }

    public function test_pengelola_tidak_dapat_memproses_ulang_pengajuan_selesai(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Disetujui,
            'tgl_pengajuan_checkin' => '2026-12-08',
            'tgl_verifikasi_checkin' => '2026-12-08 11:00:00',
        ]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.checkin.tolak', $detail), ['alasan_penolakan' => 'Terlambat.'])
            ->assertSessionHas('error');

        $this->actingAs($pengelola)
            ->post(route('pengelola.checkin.setujui', $detail))
            ->assertSessionHas('error');

        $this->assertSame(StatusPengajuan::Disetujui, $detail->fresh()->status_pengajuan_checkin);
    }

    public function test_penghuni_tidak_dapat_mengakses_route_pengelola(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($penghuni)->get(route('pengelola.checkin.index'))->assertForbidden();
        $this->actingAs($penghuni)->get(route('pengelola.checkin.show', $detail))->assertForbidden();
        $this->actingAs($penghuni)->post(route('pengelola.checkin.setujui', $detail))->assertForbidden();
        $this->actingAs($penghuni)
            ->post(route('pengelola.checkin.tolak', $detail), ['alasan_penolakan' => 'x y z'])
            ->assertForbidden();
    }

    // ------------------------------------------------------------ notifikasi

    public function test_pengelola_hanya_melihat_notifikasi_miliknya(): void
    {
        $pengelola = $this->pengelola();
        $lain = $this->pengelola('lain@nestora.test');

        Notifikasi::query()->create([
            'id_user' => $pengelola->getKey(),
            'jenis' => 'pengajuan_checkin',
            'pesan' => 'Notifikasi milik saya.',
            'tgl_kirim' => now(),
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);
        Notifikasi::query()->create([
            'id_user' => $lain->getKey(),
            'jenis' => 'pengajuan_checkin',
            'pesan' => 'Notifikasi pengelola lain.',
            'tgl_kirim' => now(),
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        $this->actingAs($pengelola)
            ->get(route('pengelola.checkin.index'))
            ->assertOk()
            ->assertSee('Notifikasi milik saya.')
            ->assertDontSee('Notifikasi pengelola lain.');
    }

    public function test_penghuni_hanya_melihat_notifikasi_miliknya(): void
    {
        $penghuni = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');

        foreach ([[$penghuni, 'Hasil untuk saya.'], [$lain, 'Hasil untuk orang lain.']] as [$user, $pesan]) {
            Notifikasi::query()->create([
                'id_user' => $user->getKey(),
                'jenis' => 'hasil_checkin_disetujui',
                'pesan' => $pesan,
                'tgl_kirim' => now(),
                'sudah_dibaca' => false,
                'kanal' => 'dalam_sistem',
                'status_pengiriman' => 'terkirim',
            ]);
        }

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.index'))
            ->assertOk()
            ->assertSee('Hasil untuk saya.')
            ->assertDontSee('Hasil untuk orang lain.');
    }

    public function test_notifikasi_hasil_tampil_setelah_keputusan(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkin' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkin' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkin.setujui', $detail));

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.show', $detail))
            ->assertOk()
            ->assertSee('Notifikasi Hasil Check-in')
            ->assertSee('disetujui');
    }

    // ---------------------------------------------------------------- layout

    public function test_menu_navigasi_sesuai_role(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkin.index'))
            ->assertOk()
            ->assertSee('Check-in')
            ->assertDontSee('Pengajuan Check-in');

        $this->actingAs($this->penghuni())
            ->get(route('penghuni.checkin.index'))
            ->assertOk()
            ->assertSee('Pengajuan Check-in')
            ->assertDontSee('Data Kamar');
    }

    // ---------------------------------------------------------------- route

    public function test_definisi_route_checkin(): void
    {
        $harapan = [
            'penghuni.checkin.index' => ['GET', 'HEAD'],
            'penghuni.checkin.show' => ['GET', 'HEAD'],
            'penghuni.checkin.ajukan' => ['POST'],
            'pengelola.checkin.index' => ['GET', 'HEAD'],
            'pengelola.checkin.show' => ['GET', 'HEAD'],
            'pengelola.checkin.setujui' => ['POST'],
            'pengelola.checkin.tolak' => ['POST'],
        ];

        foreach ($harapan as $nama => $methods) {
            $route = app('router')->getRoutes()->getByName($nama);

            $this->assertNotNull($route, "Route {$nama} tidak ditemukan.");
            $this->assertSame($methods, $route->methods(), "Method route {$nama} tidak sesuai.");
        }

        $this->assertContains('auth', app('router')->getRoutes()->getByName('penghuni.checkin.index')->gatherMiddleware());
        $this->assertContains('role:penghuni', app('router')->getRoutes()->getByName('penghuni.checkin.index')->gatherMiddleware());
        $this->assertContains('role:pengelola', app('router')->getRoutes()->getByName('pengelola.checkin.index')->gatherMiddleware());
    }
}
