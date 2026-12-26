<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian manajemen pengajuan pemesanan oleh Pengelola (NST-005, FR-04e–i).
 */
class PemesananPengelolaTest extends TestCase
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

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create();
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatKamar(array $atribut = [], StatusKamar $status = StatusKamar::Kosong): Kamar
    {
        $kamar = new Kamar(array_merge([
            'no_kamar' => '101',
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ], $atribut));

        $kamar->status_kamar = $status;
        $kamar->save();

        return $kamar;
    }

    /**
     * Buat pengajuan Menunggu beserta detailnya. id_user sengaja dibiarkan NULL.
     *
     * @param  array<int, array<string, mixed>>  $detail
     * @param  array<string, mixed>  $atribut
     */
    private function buatPengajuan(
        array $detail,
        array $atribut = [],
        StatusPemesanan $status = StatusPemesanan::Menunggu,
    ): Pemesanan {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);

        $pemesanan->tgl_pemesanan = '2026-12-08';
        $pemesanan->status_pemesanan = $status;
        $pemesanan->total_harga = 0;
        $pemesanan->forceFill(array_merge([
            'id_user' => null,
            'alasan_penolakan' => null,
        ], $atribut));
        $pemesanan->save();

        foreach ($detail as $baris) {
            $rincian = new DetailPemesanan([
                'id_kamar' => $baris['id_kamar'],
                'jenis_sewa' => $baris['jenis_sewa'] ?? JenisSewa::Bulanan->value,
                'tgl_checkin' => $baris['tgl_checkin'] ?? '2026-12-10',
                'tgl_checkout' => $baris['tgl_checkout'] ?? '2027-01-10',
            ]);
            $rincian->id_pemesanan = $pemesanan->getKey();
            $rincian->jumlah_periode = $baris['jumlah_periode'] ?? 1;
            $rincian->harga_satuan = $baris['harga_satuan'] ?? '1500000.00';
            $rincian->subtotal = $baris['subtotal'] ?? '1500000.00';
            $rincian->status_sewa = $baris['status_sewa'] ?? null;
            $rincian->save();
        }

        return $pemesanan;
    }

    // ---------------------------------------------------------------------
    // Akses dan daftar
    // ---------------------------------------------------------------------

    public function test_pengelola_dapat_membuka_daftar_pengajuan(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.index'))
            ->assertOk()
            ->assertSee('Pengajuan Pemesanan');
    }

    public function test_daftar_default_menampilkan_menunggu(): void
    {
        $kamar = $this->buatKamar();
        $menunggu = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Menunggu',
        ]);
        $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Disetujui',
        ], StatusPemesanan::Disetujui);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.index'));

        $response->assertOk()
            ->assertSee('Pemesan Menunggu')
            ->assertDontSee('Pemesan Disetujui')
            ->assertViewHas('status', StatusPemesanan::Menunggu);
    }

    public function test_filter_status_menampilkan_status_yang_diminta(): void
    {
        $kamar = $this->buatKamar();
        $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Menunggu',
        ]);
        $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Ditolak',
        ], StatusPemesanan::Ditolak);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.index', ['status' => StatusPemesanan::Ditolak->value]))
            ->assertOk()
            ->assertSee('Pemesan Ditolak')
            ->assertDontSee('Pemesan Menunggu');
    }

    public function test_pengelola_dapat_membuka_detail(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee($pemesanan->nama_pemesan)
            ->assertSee($pemesanan->email_pemesan)
            ->assertSee($pemesanan->no_hp_pemesan);
    }

    public function test_detail_menampilkan_seluruh_kamar_pada_pengajuan_multi_kamar(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $pemesanan = $this->buatPengajuan([
            ['id_kamar' => $kamarA->getKey()],
            ['id_kamar' => $kamarB->getKey(), 'tgl_checkin' => '2026-12-15', 'tgl_checkout' => '2027-01-15'],
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('101')
            ->assertSee('102');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $this->get(route('pengelola.pemesanan.index'))->assertRedirect(route('login'));
        $this->get(route('pengelola.pemesanan.show', $pemesanan))->assertRedirect(route('login'));
        $this->post(route('pengelola.pemesanan.setujui', $pemesanan))->assertRedirect(route('login'));
        $this->post(route('pengelola.pemesanan.tolak', $pemesanan))->assertRedirect(route('login'));
    }

    public function test_penghuni_mendapat_403(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);
        $penghuni = User::factory()->create();

        $this->actingAs($penghuni)->get(route('pengelola.pemesanan.index'))->assertForbidden();
        $this->actingAs($penghuni)->get(route('pengelola.pemesanan.show', $pemesanan))->assertForbidden();
        $this->actingAs($penghuni)
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertForbidden();
        $this->actingAs($penghuni)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'ditolak'])
            ->assertForbidden();
    }

    public function test_route_keputusan_memakai_post(): void
    {
        foreach (['pengelola.pemesanan.setujui', 'pengelola.pemesanan.tolak'] as $nama) {
            $route = app('router')->getRoutes()->getByName($nama);

            $this->assertNotNull($route);
            $this->assertSame(['POST'], $route->methods());
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains('role:pengelola', $route->gatherMiddleware());
        }
    }

    // ---------------------------------------------------------------------
    // Persetujuan
    // ---------------------------------------------------------------------

    public function test_pengelola_dapat_menyetujui_pengajuan_satu_kamar(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status');

        $this->assertSame(StatusPemesanan::Disetujui, $pemesanan->fresh()->status_pemesanan);
        $this->assertSame(StatusKamar::Dipesan, $kamar->fresh()->status_kamar);
    }

    public function test_persetujuan_multi_kamar_mengubah_semua_kamar_dan_detail(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $pemesanan = $this->buatPengajuan([
            ['id_kamar' => $kamarA->getKey()],
            ['id_kamar' => $kamarB->getKey(), 'tgl_checkin' => '2026-12-20', 'tgl_checkout' => '2027-01-20'],
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('status');

        $this->assertSame(StatusKamar::Dipesan, $kamarA->fresh()->status_kamar);
        $this->assertSame(StatusKamar::Dipesan, $kamarB->fresh()->status_kamar);

        foreach ($pemesanan->fresh()->detail as $rincian) {
            $this->assertSame(StatusSewa::Dipesan, $rincian->status_sewa);
        }
    }

    public function test_status_pemesanan_disetujui_dan_alasan_penolakan_null(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'alasan_penolakan' => 'sisa alasan lama',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Disetujui, $segar->status_pemesanan);
        $this->assertNull($segar->alasan_penolakan);
    }

    public function test_persetujuan_membuat_akun_penghuni_otomatis(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $segar = $pemesanan->fresh();
        $this->assertNotNull($segar->id_user);
        $this->assertSame(Role::Penghuni, $segar->user->role);
        $this->assertSame(StatusUser::MenungguAktivasi, $segar->user->status);
        $this->assertDatabaseCount('aktivasi_akun', 1);
    }

    public function test_pengajuan_disetujui_tidak_dapat_diputuskan_ulang(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamarA->getKey()]]);

        $pengelola = $this->pengelola();
        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'ditolak'])
            ->assertSessionHas('error');

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Disetujui, $segar->status_pemesanan);
        $this->assertNull($segar->alasan_penolakan);
        $this->assertSame(StatusKamar::Kosong, $kamarB->fresh()->status_kamar);
    }

    public function test_satu_kamar_terisi_membatalkan_seluruh_persetujuan(): void
    {
        $kamarA = $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $pemesanan = $this->buatPengajuan([
            ['id_kamar' => $kamarA->getKey()],
            ['id_kamar' => $kamarB->getKey(), 'tgl_checkin' => '2026-12-20', 'tgl_checkout' => '2027-01-20'],
        ]);

        // Kamar B sudah terisi sebelum keputusan diambil.
        $kamarB->status_kamar = StatusKamar::Terisi;
        $kamarB->save();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('error');

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Menunggu, $segar->status_pemesanan);
        $this->assertSame(StatusKamar::Kosong, $kamarA->fresh()->status_kamar);
        $this->assertSame(StatusKamar::Terisi, $kamarB->fresh()->status_kamar);

        foreach ($segar->detail as $rincian) {
            $this->assertNull($rincian->status_sewa);
        }
    }

    public function test_pengajuan_lain_yang_bentrok_tetap_memblokir_persetujuan(): void
    {
        $kamar = $this->buatKamar();

        $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Lain',
        ]);

        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'nama_pemesan' => 'Pemesan Ini',
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('error');

        $this->assertSame(StatusPemesanan::Menunggu, $pemesanan->fresh()->status_pemesanan);
        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }

    public function test_pengajuan_sendiri_dikecualikan_dari_pemeriksaan_bentrok(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        // Tanpa pengecualian, detail milik pengajuan ini sendiri akan dianggap bentrok.
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('status');

        $this->assertSame(StatusPemesanan::Disetujui, $pemesanan->fresh()->status_pemesanan);
        $this->assertSame(StatusKamar::Dipesan, $kamar->fresh()->status_kamar);
    }

    // ---------------------------------------------------------------------
    // Penolakan
    // ---------------------------------------------------------------------

    public function test_pengelola_dapat_menolak_dengan_alasan_valid(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), [
                'alasan_penolakan' => 'Kamar sedang diperbaiki.',
            ])
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status');

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Ditolak, $segar->status_pemesanan);
        $this->assertSame('Kamar sedang diperbaiki.', $segar->alasan_penolakan);

        // FR-04h: penolakan tidak mengubah kamar maupun status sewa.
        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
        foreach ($segar->detail as $rincian) {
            $this->assertNull($rincian->status_sewa);
        }
    }

    public function test_alasan_penolakan_kurang_dari_tiga_karakter_ditolak(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => ''])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'ok'])
            ->assertSessionHasErrors('alasan_penolakan');

        $this->assertSame(StatusPemesanan::Menunggu, $pemesanan->fresh()->status_pemesanan);
        $this->assertNull($pemesanan->fresh()->alasan_penolakan);
    }

    public function test_pengajuan_ditolak_tidak_dapat_diputuskan_ulang(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'Alasan pertama.']);

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('error');

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Ditolak, $segar->status_pemesanan);
        $this->assertSame('Alasan pertama.', $segar->alasan_penolakan);
        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }

    // ---------------------------------------------------------------------
    // Komunikasi manual
    // ---------------------------------------------------------------------

    public function test_tautan_whatsapp_menormalisasi_nomor_dan_membawa_pesan_persetujuan(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $response = $this->actingAs($pengelola)
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk();

        $tautan = $response->viewData('tautanWhatsapp');

        $this->assertIsString($tautan);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $tautan);
        $this->assertStringNotContainsString('08', explode('?', $tautan)[0]);

        $pesan = urldecode(explode('?text=', $tautan)[1]);
        $this->assertStringContainsString('#'.$pemesanan->getKey(), $pesan);
        $this->assertStringContainsString('DISETUJUI', $pesan);

        // Hanya tautan untuk pengiriman manual, bukan klaim terkirim otomatis.
        $response->assertSee('Buka Pesan WhatsApp (kirim manual)');
        $response->assertSee('target="_blank"', false);
        $response->assertSee('rel="noopener noreferrer"', false);
        $response->assertDontSee('Nestora belum mengirim notifikasi otomatis');
    }

    public function test_detail_disetujui_tanpa_akun_tidak_menjanjikan_notifikasi_in_app(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [], StatusPemesanan::Disetujui);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk();

        $response->assertSee('belum terhubung dengan akun penghuni');
        $response->assertSee('notifikasi dalam aplikasi');
        $response->assertSee('WhatsApp manual');
        $response->assertDontSee('juga dikirim sebagai notifikasi dalam aplikasi');
        $response->assertDontSee('WhatsApp API otomatis');
    }

    public function test_detail_disetujui_dengan_akun_menjelaskan_notifikasi_in_app_dan_whatsapp_manual(): void
    {
        $kamar = $this->buatKamar();
        $pengguna = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'id_user' => $pengguna->getKey(),
        ], StatusPemesanan::Disetujui);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk();

        $response->assertSee('juga dikirim sebagai notifikasi dalam aplikasi');
        $response->assertSee('kirim sendiri secara manual');
        $response->assertDontSee('belum terhubung dengan akun penghuni');
        $response->assertDontSee('WhatsApp API otomatis');
    }

    public function test_tautan_whatsapp_membawa_alasan_penolakan(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.tolak', $pemesanan), [
            'alasan_penolakan' => 'Kamar sedang diperbaiki.',
        ]);

        $tautan = $this->actingAs($pengelola)
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->viewData('tautanWhatsapp');

        $pesan = urldecode(explode('?text=', $tautan)[1]);
        $this->assertStringContainsString('DITOLAK', $pesan);
        $this->assertStringContainsString('Kamar sedang diperbaiki.', $pesan);
    }

    public function test_nomor_tidak_valid_tidak_menghasilkan_tautan(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]], [
            'no_hp_pemesan' => '123',
        ], StatusPemesanan::Disetujui);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk();

        $this->assertNull($response->viewData('tautanWhatsapp'));
        $response->assertSee('123');
    }

    public function test_halaman_menunggu_tidak_menampilkan_tautan_whatsapp(): void
    {
        $kamar = $this->buatKamar();
        $pemesanan = $this->buatPengajuan([['id_kamar' => $kamar->getKey()]]);

        $response = $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Setujui Pengajuan');

        $this->assertNull($response->viewData('tautanWhatsapp'));
    }
}
