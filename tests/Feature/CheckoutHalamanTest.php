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
 * Route, controller, dan tampilan check-out (NST-007, FR-07).
 */
class CheckoutHalamanTest extends TestCase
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

    private function buatKamar(string $no = '101', StatusKamar $status = StatusKamar::Terisi): Kamar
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
     * @param  array<string, mixed>  $atributPemesanan
     */
    private function buatDetail(
        ?User $pemilik = null,
        ?Kamar $kamar = null,
        StatusPemesanan $statusPemesanan = StatusPemesanan::Disetujui,
        StatusSewa $statusSewa = StatusSewa::Aktif,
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

    // ------------------------------------------------------------ akses dasar

    public function test_penghuni_dapat_membuka_index_checkout(): void
    {
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkout.index'))
            ->assertOk()
            ->assertSee('Pengajuan Check-out');
    }

    public function test_penghuni_hanya_melihat_masa_sewa_miliknya(): void
    {
        $penghuni = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');

        $milik = $this->buatDetail($penghuni, $this->buatKamar('101'));
        $this->buatDetail($lain, $this->buatKamar('999'));

        $response = $this->actingAs($penghuni)->get(route('penghuni.checkout.index'));

        $response->assertOk()->assertSee('101')->assertDontSee('999');
        $response->assertViewHas('daftar', fn ($daftar): bool => $daftar->count() === 1
            && $daftar->first()->getKey() === $milik->getKey());
    }

    public function test_penghuni_mendapat_404_saat_membuka_detail_milik_orang_lain(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');
        $detail = $this->buatDetail($pemilik);

        $this->actingAs($lain)
            ->get(route('penghuni.checkout.show', $detail))
            ->assertNotFound();
    }

    public function test_penghuni_lain_tidak_dapat_mengajukan_lewat_post(): void
    {
        $pemilik = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');
        $detail = $this->buatDetail($pemilik);

        $this->actingAs($lain)
            ->post(route('penghuni.checkout.ajukan', $detail))
            ->assertNotFound();

        $this->assertNull($detail->fresh()->status_pengajuan_checkout);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('penghuni.checkout.index'))->assertRedirect(route('login'));
        $this->get(route('pengelola.checkout.index'))->assertRedirect(route('login'));
    }

    public function test_lintas_role_mendapat_403(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('penghuni.checkout.index'))
            ->assertForbidden();

        $this->actingAs($this->penghuni())
            ->get(route('pengelola.checkout.index'))
            ->assertForbidden();
    }

    // --------------------------------------------------------------- pengajuan

    public function test_penghuni_dapat_mengajukan_checkout_lewat_post(): void
    {
        $penghuni = $this->penghuni();
        $this->pengelola();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->post(route('penghuni.checkout.ajukan', $detail))
            ->assertRedirect(route('penghuni.checkout.show', $detail))
            ->assertSessionHas('status');

        $this->assertSame(StatusPengajuan::Menunggu, $detail->fresh()->status_pengajuan_checkout);
        $this->assertDatabaseCount('notifikasi', 1);
    }

    public function test_tombol_ajukan_tampil_saat_masa_sewa_aktif(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkout.show', $detail))
            ->assertOk()
            ->assertSee('Ajukan Check-out');
    }

    public function test_tombol_ajukan_tidak_tampil_saat_masa_sewa_selesai(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, statusSewa: StatusSewa::Selesai);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkout.show', $detail))
            ->assertOk()
            ->assertDontSee('Ajukan Check-out');
    }

    // ------------------------------------------------------------ verifikasi

    public function test_pengelola_daftar_hanya_menampilkan_pengajuan_yang_layak(): void
    {
        $penghuni = $this->penghuni();
        $menunggu = $this->buatDetail($penghuni, $this->buatKamar('101'), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);
        $this->buatDetail($penghuni, $this->buatKamar('999'), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Disetujui,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $response = $this->actingAs($this->pengelola())->get(route('pengelola.checkout.index'));

        $response->assertOk()->assertSee('101')->assertDontSee('999');
        $response->assertViewHas('daftar', fn ($daftar): bool => $daftar->count() === 1
            && $daftar->first()->getKey() === $menunggu->getKey());
    }

    public function test_pengelola_daftar_menyaring_status_tidak_konsisten(): void
    {
        $penghuni = $this->penghuni();
        $this->buatDetail($penghuni, $this->buatKamar('201'), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ], atributPemesanan: ['status_pemesanan' => StatusPemesanan::Menunggu]);
        $this->buatDetail($penghuni, $this->buatKamar('202', StatusKamar::Dipesan), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);
        $this->buatDetail($penghuni, $this->buatKamar('203'), statusSewa: StatusSewa::Selesai, atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkout.index'))
            ->assertOk()
            ->assertViewHas('daftar', fn ($daftar): bool => $daftar->isEmpty());
    }

    public function test_pengelola_mendapat_404_untuk_detail_tanpa_pengajuan(): void
    {
        $detail = $this->buatDetail($this->penghuni());

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkout.show', $detail))
            ->assertNotFound();
    }

    public function test_pengelola_dapat_membuka_detail(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkout.show', $detail))
            ->assertOk()
            ->assertSee('Identitas Penghuni')
            ->assertSee('Setujui Check-out');
    }

    public function test_pengelola_dapat_menyetujui(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkout.setujui', $detail))
            ->assertRedirect(route('pengelola.checkout.show', $detail))
            ->assertSessionHas('status');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Disetujui, $segar->status_pengajuan_checkout);
        $this->assertSame(StatusSewa::Selesai, $segar->status_sewa);
        $this->assertSame(StatusKamar::Kosong, $segar->kamar->fresh()->status_kamar);
    }

    public function test_pengelola_dapat_menolak_dengan_alasan(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkout.tolak', $detail), [
                'alasan_penolakan' => 'Inventaris kamar belum lengkap.',
            ])
            ->assertRedirect(route('pengelola.checkout.show', $detail))
            ->assertSessionHas('status');

        $segar = $detail->fresh();
        $this->assertSame(StatusPengajuan::Ditolak, $segar->status_pengajuan_checkout);
        $this->assertSame(StatusSewa::Aktif, $segar->status_sewa);
        $this->assertSame(StatusKamar::Terisi, $segar->kamar->fresh()->status_kamar);
    }

    public function test_penolakan_tanpa_alasan_ditolak_validasi(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Menunggu,
            'tgl_pengajuan_checkout' => '2026-12-08',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkout.tolak', $detail), ['alasan_penolakan' => ''])
            ->assertSessionHasErrors('alasan_penolakan');
    }

    public function test_pengelola_tidak_dapat_memproses_ulang_pengajuan_selesai(): void
    {
        $detail = $this->buatDetail($this->penghuni(), atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Disetujui,
            'tgl_pengajuan_checkout' => '2026-12-08',
            'tgl_verifikasi_checkout' => '2026-12-08 11:00:00',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.checkout.setujui', $detail))
            ->assertSessionHas('error');
    }

    // ------------------------------------------------------------ notifikasi

    public function test_pengelola_hanya_melihat_notifikasi_miliknya(): void
    {
        $pengelola = $this->pengelola();
        $lain = $this->pengelola('lain@nestora.test');

        Notifikasi::query()->create([
            'id_user' => $pengelola->getKey(),
            'jenis' => 'pengajuan_checkout',
            'pesan' => 'Pesan untuk pengelola pertama.',
            'tgl_kirim' => '2026-12-08 10:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);
        Notifikasi::query()->create([
            'id_user' => $lain->getKey(),
            'jenis' => 'pengajuan_checkout',
            'pesan' => 'Pesan untuk pengelola kedua.',
            'tgl_kirim' => '2026-12-08 10:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        $this->actingAs($pengelola)
            ->get(route('pengelola.checkout.index'))
            ->assertOk()
            ->assertSee('Pesan untuk pengelola pertama.')
            ->assertDontSee('Pesan untuk pengelola kedua.');
    }

    public function test_notifikasi_hasil_tampil_untuk_penghuni(): void
    {
        $penghuni = $this->penghuni();
        $detail = $this->buatDetail($penghuni, atribut: [
            'status_pengajuan_checkout' => StatusPengajuan::Ditolak,
            'tgl_pengajuan_checkout' => '2026-12-08',
            'alasan_penolakan_checkout' => 'Inventaris kurang.',
        ]);

        Notifikasi::query()->create([
            'id_user' => $penghuni->getKey(),
            'jenis' => 'hasil_checkout_ditolak',
            'pesan' => 'Pengajuan check-out ditolak.',
            'tgl_kirim' => '2026-12-08 10:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkout.show', $detail))
            ->assertOk()
            ->assertSee('Pengajuan check-out ditolak.')
            ->assertSee('Inventaris kurang.');
    }

    // ------------------------------------------------------------ navigasi

    public function test_menu_navigasi_checkout_sesuai_role(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.checkout.index'))
            ->assertOk()
            ->assertSee('Check-out')
            ->assertDontSee('Pengajuan Check-out');

        $this->actingAs($this->penghuni())
            ->get(route('penghuni.checkout.index'))
            ->assertOk()
            ->assertSee('Pengajuan Check-out')
            ->assertDontSee('Data Kamar');
    }

    public function test_definisi_route_checkout(): void
    {
        $harapan = [
            'penghuni.checkout.index' => ['GET', 'HEAD'],
            'penghuni.checkout.show' => ['GET', 'HEAD'],
            'penghuni.checkout.ajukan' => ['POST'],
            'pengelola.checkout.index' => ['GET', 'HEAD'],
            'pengelola.checkout.show' => ['GET', 'HEAD'],
            'pengelola.checkout.setujui' => ['POST'],
            'pengelola.checkout.tolak' => ['POST'],
        ];

        foreach ($harapan as $nama => $methods) {
            $route = app('router')->getRoutes()->getByName($nama);

            $this->assertNotNull($route, "Route {$nama} tidak terdaftar.");
            $this->assertSame($methods, array_values(array_intersect($route->methods(), $methods)));
        }
    }
}
