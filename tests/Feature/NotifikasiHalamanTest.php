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
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman notifikasi terpusat, status baca, badge, dan otorisasi (NST-016 Fase 1).
 */
class NotifikasiHalamanTest extends TestCase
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

    private function pengelola(string $email = 'pengelola@nestora.test'): User
    {
        return User::factory()->pengelola()->create([
            'email' => $email,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function penghuni(string $email = 'huni@nestora.test'): User
    {
        return User::factory()->create([
            'email' => $email,
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    private function buatNotifikasi(User $user, array $atribut = []): Notifikasi
    {
        return Notifikasi::query()->create(array_merge([
            'id_user' => $user->getKey(),
            'id_tagihan' => null,
            'jenis' => 'pengajuan_reservasi',
            'pesan' => 'Pesan uji notifikasi.',
            'tgl_kirim' => '2026-12-16 09:00:00',
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ], $atribut));
    }

    private function buatTagihanMilik(User $user, string $no = '101'): Tagihan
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
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $user->name,
            'email_pemesan' => $user->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->id_user = $user->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = '1500000.00';
        $detail->subtotal = '1500000.00';
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        $tagihan = new Tagihan([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-01',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => '1500000.00',
            'jatuh_tempo' => '2026-12-08',
        ]);
        $tagihan->status_tagihan = 'belum_dibayar';
        $tagihan->save();

        return $tagihan;
    }

    // -------------------------------------------------------------- otorisasi

    public function test_guest_diarahkan_ke_login(): void
    {
        $this->get(route('penghuni.notifikasi.index'))->assertRedirect(route('login'));
        $this->get(route('pengelola.notifikasi.index'))->assertRedirect(route('login'));
        $this->post(route('penghuni.notifikasi.baca-semua'))->assertRedirect(route('login'));
        $this->post(route('pengelola.notifikasi.baca-semua'))->assertRedirect(route('login'));
    }

    public function test_role_salah_mendapat_403(): void
    {
        $penghuni = $this->penghuni();
        $pengelola = $this->pengelola();

        $this->actingAs($penghuni)->get(route('pengelola.notifikasi.index'))->assertForbidden();
        $this->actingAs($penghuni)->post(route('pengelola.notifikasi.baca-semua'))->assertForbidden();
        $this->actingAs($pengelola)->get(route('penghuni.notifikasi.index'))->assertForbidden();
        $this->actingAs($pengelola)->post(route('penghuni.notifikasi.baca-semua'))->assertForbidden();
    }

    public function test_pengguna_tidak_dapat_membaca_notifikasi_milik_orang_lain(): void
    {
        $pemilik = $this->pengelola('pemilik@nestora.test');
        $lain = $this->pengelola('lain@nestora.test');
        $notif = $this->buatNotifikasi($pemilik, ['pesan' => 'Rahasia pemilik.']);

        $this->actingAs($lain)
            ->post(route('pengelola.notifikasi.baca', $notif))
            ->assertNotFound();

        $this->assertFalse($notif->fresh()->sudah_dibaca);
    }

    public function test_penghuni_tidak_dapat_menandai_notifikasi_pengelola(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $notif = $this->buatNotifikasi($pengelola, ['jenis' => 'pengajuan_checkin']);

        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notif))
            ->assertNotFound();

        $this->assertFalse($notif->fresh()->sudah_dibaca);
    }

    // ---------------------------------------------------------- halaman index

    public function test_halaman_index_menampilkan_notifikasi_miliknya_dan_menyembunyikan_milik_lain(): void
    {
        $pengelola = $this->pengelola();
        $lain = $this->pengelola('lain@nestora.test');

        $this->buatNotifikasi($pengelola, [
            'jenis' => 'pengajuan_reservasi',
            'pesan' => 'Notifikasi milik pengelola.',
            'tgl_kirim' => '2026-12-16 09:00:00',
        ]);
        $this->buatNotifikasi($lain, [
            'jenis' => 'pengajuan_reservasi',
            'pesan' => 'Notifikasi pengelola lain.',
            'tgl_kirim' => '2026-12-16 09:00:00',
        ]);

        $this->actingAs($pengelola)
            ->get(route('pengelola.notifikasi.index'))
            ->assertOk()
            ->assertSee('Notifikasi')
            ->assertSee('Notifikasi milik pengelola.')
            ->assertSee('Pengajuan Reservasi')
            ->assertSee('Dalam sistem')
            ->assertSee('Belum dibaca')
            ->assertSee('Tandai Semua Dibaca')
            ->assertDontSee('Notifikasi pengelola lain.')
            ->assertSee(route('pengelola.notifikasi.baca-semua'), false);
    }

    public function test_halaman_index_penghuni_tampil(): void
    {
        $penghuni = $this->penghuni();

        $this->buatNotifikasi($penghuni, [
            'jenis' => 'tagihan_dibuat',
            'pesan' => 'Tagihan baru terbit.',
        ]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk()
            ->assertSee('Tagihan Baru')
            ->assertSee('Tagihan baru terbit.')
            ->assertSee(route('penghuni.notifikasi.baca-semua'), false);
    }

    public function test_empty_state_tampil(): void
    {
        $penghuni = $this->penghuni();

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk()
            ->assertSee('Belum ada notifikasi.');
    }

    public function test_filter_belum_dibaca_bekerja(): void
    {
        $penghuni = $this->penghuni();
        $this->buatNotifikasi($penghuni, ['pesan' => 'Pesan belum dibaca.', 'sudah_dibaca' => false]);
        $this->buatNotifikasi($penghuni, ['pesan' => 'Pesan sudah dibaca.', 'sudah_dibaca' => true]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index', ['filter' => 'belum']))
            ->assertOk()
            ->assertSee('Pesan belum dibaca.')
            ->assertDontSee('Pesan sudah dibaca.');

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk()
            ->assertSee('Pesan belum dibaca.')
            ->assertSee('Pesan sudah dibaca.');
    }

    public function test_urutan_terbaru_dan_pagination_15_per_halaman(): void
    {
        $penghuni = $this->penghuni();

        for ($i = 1; $i <= 17; $i++) {
            $this->buatNotifikasi($penghuni, [
                'pesan' => sprintf('Pesan urutan %02d.', $i),
                'tgl_kirim' => CarbonImmutable::parse('2026-12-16 10:00:00', 'Asia/Jakarta')
                    ->subMinutes($i)
                    ->format('Y-m-d H:i:s'),
            ]);
        }

        $respons = $this->actingAs($penghuni)->get(route('penghuni.notifikasi.index'))->assertOk();
        $data = $respons->viewData('daftar');

        $this->assertSame(15, $data->perPage());
        $this->assertSame(17, $data->total());
        $this->assertCount(15, $data->items());
        $this->assertSame('Pesan urutan 01.', $data->items()[0]->pesan);

        $respons->assertSee('Pesan urutan 01.');
        $respons->assertDontSee('Pesan urutan 17.');

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Pesan urutan 17.');
    }

    public function test_membuka_halaman_index_tidak_otomatis_menandai_dibaca(): void
    {
        $penghuni = $this->penghuni();
        $notif = $this->buatNotifikasi($penghuni);

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk();

        $this->assertFalse($notif->fresh()->sudah_dibaca);
    }

    // ------------------------------------------------------------ tandai baca

    public function test_tandai_satu_notifikasi_dibaca_dan_redirect_ke_tujuan(): void
    {
        $penghuni = $this->penghuni();
        $tagihan = $this->buatTagihanMilik($penghuni);
        $notif = $this->buatNotifikasi($penghuni, [
            'jenis' => 'tagihan_dibuat',
            'id_tagihan' => $tagihan->getKey(),
        ]);

        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notif))
            ->assertRedirect(route('penghuni.tagihan.show', $tagihan));

        $this->assertTrue($notif->fresh()->sudah_dibaca);

        // Idempoten.
        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notif))
            ->assertRedirect(route('penghuni.tagihan.show', $tagihan));

        $this->assertTrue($notif->fresh()->sudah_dibaca);
    }

    public function test_tujuan_redirect_tidak_dapat_dimanipulasi_dari_request(): void
    {
        $penghuni = $this->penghuni();
        $notif = $this->buatNotifikasi($penghuni, ['jenis' => 'hasil_checkin_disetujui']);

        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notif), ['redirect' => 'https://evil.example', 'url' => 'https://evil.example'])
            ->assertRedirect(route('penghuni.checkin.index'));
    }

    public function test_tujuan_tiap_jenis_notifikasi_memakai_route_tersedia(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();
        $tagihan = $this->buatTagihanMilik($penghuni, '301');

        $petaPengelola = [
            'pengajuan_reservasi' => 'pengelola.pemesanan.index',
            'pengajuan_checkin' => 'pengelola.checkin.index',
            'pengajuan_checkout' => 'pengelola.checkout.index',
            'tagihan_dibuat' => 'pengelola.tagihan.index',
        ];

        foreach ($petaPengelola as $jenis => $routeName) {
            $notif = $this->buatNotifikasi($pengelola, ['jenis' => $jenis]);

            $this->actingAs($pengelola)
                ->post(route('pengelola.notifikasi.baca', $notif))
                ->assertRedirect(route($routeName));
        }

        $petaPenghuni = [
            'hasil_reservasi_disetujui' => 'penghuni.notifikasi.index',
            'hasil_reservasi_ditolak' => 'penghuni.notifikasi.index',
            'hasil_checkin_disetujui' => 'penghuni.checkin.index',
            'hasil_checkin_ditolak' => 'penghuni.checkin.index',
            'hasil_checkout_disetujui' => 'penghuni.checkout.index',
            'hasil_checkout_ditolak' => 'penghuni.checkout.index',
        ];

        foreach ($petaPenghuni as $jenis => $routeName) {
            $notif = $this->buatNotifikasi($penghuni, ['jenis' => $jenis]);

            $this->actingAs($penghuni)
                ->post(route('penghuni.notifikasi.baca', $notif))
                ->assertRedirect(route($routeName));
        }

        $notifTagihan = $this->buatNotifikasi($penghuni, ['jenis' => 'tagihan_dibuat', 'id_tagihan' => $tagihan->getKey()]);
        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notifTagihan))
            ->assertRedirect(route('penghuni.tagihan.show', $tagihan));

        $notifPembayaran = $this->buatNotifikasi($penghuni, ['jenis' => 'pembayaran_diterima', 'id_tagihan' => $tagihan->getKey()]);
        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca', $notifPembayaran))
            ->assertRedirect(route('penghuni.tagihan.show', $tagihan));
    }

    public function test_tandai_semua_dibaca_hanya_mengubah_milik_pengguna(): void
    {
        $penghuni = $this->penghuni();
        $lain = $this->penghuni('lain@nestora.test');

        $milikSatu = $this->buatNotifikasi($penghuni);
        $milikDua = $this->buatNotifikasi($penghuni);
        $milikLain = $this->buatNotifikasi($lain);

        $this->actingAs($penghuni)
            ->post(route('penghuni.notifikasi.baca-semua'))
            ->assertRedirect(route('penghuni.notifikasi.index'))
            ->assertSessionHas('status');

        $this->assertTrue($milikSatu->fresh()->sudah_dibaca);
        $this->assertTrue($milikDua->fresh()->sudah_dibaca);
        $this->assertFalse($milikLain->fresh()->sudah_dibaca);

        // Idempoten.
        $this->actingAs($penghuni)->post(route('penghuni.notifikasi.baca-semua'))->assertRedirect();
        $this->assertFalse($milikLain->fresh()->sudah_dibaca);
    }

    // ------------------------------------------------------------------ badge

    public function test_badge_belum_dibaca_tampil_dan_berkurang_setelah_dibaca(): void
    {
        $penghuni = $this->penghuni();
        $pertama = $this->buatNotifikasi($penghuni);
        $this->buatNotifikasi($penghuni, ['sudah_dibaca' => true]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertSee('1 notifikasi belum dibaca');

        $this->actingAs($penghuni)->post(route('penghuni.notifikasi.baca', $pertama));

        $this->actingAs($penghuni)
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertDontSee('1 notifikasi belum dibaca');
    }

    public function test_badge_lebih_dari_sembilan_menjadi_9_plus(): void
    {
        $pengelola = $this->pengelola();

        for ($i = 0; $i < 10; $i++) {
            $this->buatNotifikasi($pengelola, ['jenis' => 'pengajuan_checkin']);
        }

        $this->actingAs($pengelola)
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee('10 notifikasi belum dibaca')
            ->assertSee('9+');
    }

    public function test_navigasi_role_sesuai(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();

        $this->actingAs($pengelola)
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertSee(route('pengelola.notifikasi.index'), false)
            ->assertDontSee(route('penghuni.notifikasi.index'), false);

        $this->actingAs($penghuni)
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertSee(route('penghuni.notifikasi.index'), false)
            ->assertDontSee(route('pengelola.notifikasi.index'), false)
            ->assertDontSee('Data Kamar');
    }

    public function test_tampilan_notifikasi_lama_tetap_menampilkan_pesan_dan_tautan_notifikasi(): void
    {
        $penghuni = $this->penghuni();
        $this->buatNotifikasi($penghuni, [
            'jenis' => 'hasil_checkin_disetujui',
            'pesan' => 'Check-in Anda disetujui.',
        ]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.checkin.index'))
            ->assertOk()
            ->assertSee('Notifikasi Hasil Check-in')
            ->assertSee('Check-in Anda disetujui.')
            ->assertSee(route('penghuni.notifikasi.index'), false);
    }

    public function test_notifikasi_lama_dengan_id_tagihan_null_tetap_ditampilkan_di_halaman_notifikasi(): void
    {
        $penghuni = $this->penghuni();
        $this->buatNotifikasi($penghuni, [
            'jenis' => 'hasil_checkout_disetujui',
            'id_tagihan' => null,
            'pesan' => 'Arsip notifikasi lama.',
        ]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.notifikasi.index'))
            ->assertOk()
            ->assertSee('Check-out Disetujui')
            ->assertSee('Arsip notifikasi lama.');
    }
}
