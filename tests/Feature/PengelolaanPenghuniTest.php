<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusUser;
use App\Mail\AktivasiAkunMail;
use App\Models\AktivasiAkun;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\User;
use App\Services\AktivasiAkunService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian fitur NST-002 Pengelolaan Data Penghuni (FR-02).
 */
class PengelolaanPenghuniTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-16 10:00:00 Asia/Jakarta');
        Mail::fake();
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

    private function penghuni(array $atribut = []): User
    {
        return User::factory()->create(array_merge([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
            'no_hp' => '081234567890',
        ], $atribut));
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadValid(array $timpa = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'email' => 'budi@nestora.test',
            'no_hp' => '081234567890',
        ], $timpa);
    }

    private function buatKamar(string $nomor = '101'): Kamar
    {
        $kamar = new Kamar([
            'no_kamar' => $nomor,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Kosong;
        $kamar->save();

        return $kamar;
    }

    private function buatPemesananUntuk(
        User $user,
        StatusPemesanan $status = StatusPemesanan::Menunggu,
        bool $denganDetail = true,
    ): Pemesanan {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Nama Snapshot Lama',
            'email_pemesan' => 'snapshot@nestora.test',
            'no_hp_pemesan' => '089999999999',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-08';
        $pemesanan->status_pemesanan = $status;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->forceFill(['id_user' => $user->getKey()]);
        $pemesanan->save();

        if ($denganDetail) {
            $kamar = $this->buatKamar('K-'.$pemesanan->getKey());

            $detail = new DetailPemesanan([
                'id_kamar' => $kamar->getKey(),
                'jenis_sewa' => JenisSewa::Bulanan->value,
                'tgl_checkin' => '2026-12-10',
                'tgl_checkout' => '2027-01-10',
            ]);
            $detail->id_pemesanan = $pemesanan->getKey();
            $detail->jumlah_periode = 1;
            $detail->harga_satuan = '1500000.00';
            $detail->subtotal = '1500000.00';
            $detail->status_sewa = 'selesai';
            $detail->save();
        }

        return $pemesanan;
    }

    // ---------------------------------------------------------------- authorization

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('pengelola.penghuni.index'))->assertRedirect(route('login'));
        $this->get(route('pengelola.penghuni.create'))->assertRedirect(route('login'));
        $this->post(route('pengelola.penghuni.store'), $this->payloadValid())->assertRedirect(route('login'));
    }

    public function test_penghuni_ditolak_403(): void
    {
        $penghuni = $this->penghuni();
        $target = $this->penghuni();

        $this->actingAs($penghuni)->get(route('pengelola.penghuni.index'))->assertForbidden();
        $this->actingAs($penghuni)->get(route('pengelola.penghuni.show', $target))->assertForbidden();
        $this->actingAs($penghuni)->get(route('pengelola.penghuni.edit', $target))->assertForbidden();
        $this->actingAs($penghuni)->put(route('pengelola.penghuni.update', $target), $this->payloadValid())->assertForbidden();
        $this->actingAs($penghuni)->delete(route('pengelola.penghuni.destroy', $target))->assertForbidden();
    }

    public function test_pengelola_dapat_membuka_seluruh_halaman_nst_002(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni();

        $this->actingAs($pengelola)->get(route('pengelola.penghuni.index'))->assertOk()->assertSee('Data Penghuni');
        $this->actingAs($pengelola)->get(route('pengelola.penghuni.create'))->assertOk()->assertSee('Tambah Penghuni');
        $this->actingAs($pengelola)->get(route('pengelola.penghuni.show', $penghuni))->assertOk()->assertSee($penghuni->name);
        $this->actingAs($pengelola)->get(route('pengelola.penghuni.edit', $penghuni))->assertOk()->assertSee('Edit Penghuni');
    }

    public function test_pengelola_tidak_dapat_mengakses_akun_pengelola_lewat_route_penghuni(): void
    {
        $pengelola = $this->pengelola();
        $adminLain = User::factory()->pengelola()->create(['status' => StatusUser::Aktif, 'email' => 'admin2@nestora.test']);

        $this->actingAs($pengelola)->get(route('pengelola.penghuni.show', $adminLain))->assertNotFound();
        $this->actingAs($pengelola)->get(route('pengelola.penghuni.edit', $adminLain))->assertNotFound();
        $this->actingAs($pengelola)
            ->put(route('pengelola.penghuni.update', $adminLain), $this->payloadValid(['email' => 'admin2@nestora.test']))
            ->assertNotFound();
        $this->actingAs($pengelola)->delete(route('pengelola.penghuni.destroy', $adminLain))->assertNotFound();

        $this->assertDatabaseHas('users', ['id' => $adminLain->getKey(), 'role' => Role::Pengelola->value]);
    }

    public function test_id_tidak_ditemukan_404(): void
    {
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->get(route('pengelola.penghuni.show', 999999))->assertNotFound();
        $this->actingAs($pengelola)->get(route('pengelola.penghuni.edit', 999999))->assertNotFound();
        $this->actingAs($pengelola)->delete(route('pengelola.penghuni.destroy', 999999))->assertNotFound();
    }

    // ---------------------------------------------------------------- index & detail

    public function test_daftar_hanya_menampilkan_role_penghuni_dan_tidak_menampilkan_pengelola(): void
    {
        $pengelola = $this->pengelola();
        $this->penghuni(['name' => 'Penghuni Tampil', 'email' => 'tampil@nestora.test']);
        User::factory()->pengelola()->create(['name' => 'Admin Tersembunyi', 'email' => 'tersembunyi@nestora.test']);

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.index'))
            ->assertOk()
            ->assertSee('Penghuni Tampil')
            ->assertSee('tampil@nestora.test')
            ->assertDontSee('Admin Tersembunyi')
            ->assertDontSee('tersembunyi@nestora.test');
    }

    public function test_empty_state_dan_ringkasan_status_tampil(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.penghuni.index'))
            ->assertOk()
            ->assertSee('Belum ada data penghuni.')
            ->assertSee('Menunggu Aktivasi')
            ->assertSee('Aktif');
    }

    public function test_pagination_15_per_halaman_dan_mempertahankan_query_string(): void
    {
        $pengelola = $this->pengelola();

        for ($i = 1; $i <= 16; $i++) {
            $this->penghuni([
                'name' => sprintf('Penghuni %02d', $i),
                'email' => "p{$i}@nestora.test",
            ]);
        }

        $halaman1 = $this->actingAs($pengelola)->get(route('pengelola.penghuni.index'));
        $halaman1->assertOk()->assertSee('Penghuni 01')->assertDontSee('Penghuni 16');

        $halaman2 = $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.index', ['page' => 2, 'q' => 'Penghuni']));
        $halaman2->assertOk()->assertSee('Penghuni 16');
    }

    public function test_search_dan_filter_status_bekerja(): void
    {
        $pengelola = $this->pengelola();
        $this->penghuni(['name' => 'Ani Aktif', 'email' => 'ani@nestora.test', 'status' => StatusUser::Aktif]);
        $this->penghuni(['name' => 'Budi Menunggu', 'email' => 'budi@nestora.test', 'status' => StatusUser::MenungguAktivasi]);

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.index', ['q' => 'ani@']))
            ->assertOk()
            ->assertSee('Ani Aktif')
            ->assertDontSee('Budi Menunggu');

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.index', ['status' => StatusUser::MenungguAktivasi->value]))
            ->assertOk()
            ->assertSee('Budi Menunggu')
            ->assertDontSee('Ani Aktif');

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.index', ['q' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Tidak ada penghuni yang sesuai.');
    }

    public function test_detail_menampilkan_data_penghuni_tanpa_pemesanan(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni([
            'name' => 'Citra Tanpa Pemesanan',
            'email' => 'citra@nestora.test',
            'no_hp' => '081298765432',
            'status' => StatusUser::MenungguAktivasi,
        ]);

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.show', $penghuni))
            ->assertOk()
            ->assertSee('Citra Tanpa Pemesanan')
            ->assertSee('citra@nestora.test')
            ->assertSee('081298765432')
            ->assertSee('Menunggu Aktivasi')
            ->assertSee('Belum ada pemesanan.')
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_detail_menampilkan_riwayat_pemesanan_dan_relasi_dengan_aman(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni(['name' => 'Dedi Riwayat']);
        $pemesanan = $this->buatPemesananUntuk($penghuni, StatusPemesanan::Disetujui);

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.show', $penghuni))
            ->assertOk()
            ->assertSee('Dedi Riwayat')
            ->assertSee('Pemesanan #'.$pemesanan->getKey())
            ->assertSee('Disetujui')
            ->assertSee('Selesai');
    }

    // ---------------------------------------------------------------- tambah

    public function test_tambah_penghuni_valid_menyimpan_akun_dan_mengirim_email_aktivasi(): void
    {
        $pengelola = $this->pengelola();

        $response = $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.store'), $this->payloadValid());

        $user = User::query()->where('email', 'budi@nestora.test')->firstOrFail();

        $response->assertRedirect(route('pengelola.penghuni.show', $user))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, 'berhasil ditambahkan'));

        $this->assertSame(Role::Penghuni, $user->role);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertSame('Budi Santoso', $user->name);
        $this->assertSame('081234567890', $user->no_hp);
        $this->assertNotSame('', (string) $user->password);
        $this->assertStringStartsWith('$2y$', $user->getRawOriginal('password'));

        Mail::assertSent(AktivasiAkunMail::class, 1);
        Mail::assertSent(AktivasiAkunMail::class, fn (AktivasiAkunMail $mail): bool => $mail->hasTo('budi@nestora.test')
            && $mail->masaBerlakuJam === AktivasiAkunService::MASA_BERLAKU_JAM);

        $mail = Mail::sent(AktivasiAkunMail::class)->first();
        $aktivasi = AktivasiAkun::firstOrFail();
        $this->assertSame(hash('sha256', $mail->tokenMentah), $aktivasi->token_hash);
        $this->assertNotSame($mail->tokenMentah, $aktivasi->token_hash);
        $this->assertNull($aktivasi->used_at);
        $this->assertSame(0, Pemesanan::query()->count());
    }

    public function test_tambah_penghuni_menolak_email_invalid_email_duplikat_nama_kosong_dan_hp_invalid(): void
    {
        $pengelola = $this->pengelola();
        $this->penghuni(['email' => 'sudah@nestora.test']);

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.store'), $this->payloadValid(['email' => 'bukan-email']))
            ->assertSessionHasErrors('email');

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.store'), $this->payloadValid(['email' => 'sudah@nestora.test']))
            ->assertSessionHasErrors('email');

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.store'), $this->payloadValid(['name' => '']))
            ->assertSessionHasErrors('name');

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.store'), $this->payloadValid(['no_hp' => '12345']))
            ->assertSessionHasErrors('no_hp');

        $this->assertDatabaseMissing('users', ['email' => 'bukan-email']);
        $this->assertDatabaseCount('users', 2);
        Mail::assertNothingSent();
    }

    public function test_field_role_status_password_dari_request_diabaikan(): void
    {
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.penghuni.store'), $this->payloadValid([
            'role' => Role::Pengelola->value,
            'status' => StatusUser::Aktif->value,
            'password' => 'sandi-diketahui',
        ]))->assertRedirect();

        $user = User::query()->where('email', 'budi@nestora.test')->firstOrFail();
        $this->assertSame(Role::Penghuni, $user->role);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertFalse(Hash::check('sandi-diketahui', $user->password));
    }

    public function test_kegagalan_pengiriman_email_tidak_membatalkan_akun_dan_memberi_pesan_jujur(): void
    {
        Log::spy();

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP error rahasia'));

        Mail::shouldReceive('to')
            ->once()
            ->with('budi@nestora.test')
            ->andReturn($pendingMail);

        $response = $this->actingAs($this->pengelola())
            ->post(route('pengelola.penghuni.store'), $this->payloadValid());

        $user = User::query()->where('email', 'budi@nestora.test')->firstOrFail();

        $response->assertRedirect(route('pengelola.penghuni.show', $user))
            ->assertSessionHas('error', fn (string $pesan): bool => str_contains($pesan, 'gagal dikirim'))
            ->assertSessionHas('email_aktivasi', ['terkirim' => false, 'email' => 'budi@nestora.test'])
            ->assertSessionMissing('status');

        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertSame(1, AktivasiAkun::query()->where('id_user', $user->getKey())->count());

        Log::shouldHaveReceived('warning')->once();

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.penghuni.show', $user))
            ->assertOk()
            ->assertSee('Email aktivasi gagal dikirim')
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_penghuni_manual_dapat_aktivasi_lewat_email_dan_login(): void
    {
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.penghuni.store'), $this->payloadValid());
        $token = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;

        $this->get(route('aktivasi.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Aktivasi akun');

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'));

        $user = User::query()->where('email', 'budi@nestora.test')->firstOrFail();
        $this->assertSame(StatusUser::Aktif, $user->status);
        $this->assertTrue(Hash::check('rahasia-sekali', $user->password));

        auth()->logout();

        $this->from('/login')
            ->post('/login', ['email' => 'budi@nestora.test', 'password' => 'rahasia-sekali'])
            ->assertRedirect(route('penghuni.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_kirim_ulang_aktivasi_mengganti_token_dan_menolak_akun_aktif(): void
    {
        $pengelola = $this->pengelola();
        $this->actingAs($pengelola)->post(route('pengelola.penghuni.store'), $this->payloadValid());
        $user = User::query()->where('email', 'budi@nestora.test')->firstOrFail();
        $tokenLama = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;
        $hashLama = AktivasiAkun::firstOrFail()->token_hash;

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.kirim-ulang-aktivasi', $user))
            ->assertRedirect(route('pengelola.penghuni.show', $user))
            ->assertSessionHas('status');

        $tokenBaru = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;
        $this->assertNotSame($tokenLama, $tokenBaru);
        $this->assertNotSame($hashLama, AktivasiAkun::firstOrFail()->token_hash);
        $this->assertDatabaseCount('aktivasi_akun', 1);

        $this->get(route('aktivasi.show', ['token' => $tokenLama]))
            ->assertOk()
            ->assertSee('Tautan aktivasi tidak berlaku');

        $user->status = StatusUser::Aktif;
        $user->save();

        $this->actingAs($pengelola)
            ->post(route('pengelola.penghuni.kirim-ulang-aktivasi', $user))
            ->assertSessionHas('error');
    }

    // ---------------------------------------------------------------- edit

    public function test_edit_menyimpan_perubahan_profil_tanpa_mengubah_role_status_password_dan_snapshot_pemesanan(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni([
            'name' => 'Nama Lama',
            'email' => 'lama@nestora.test',
            'no_hp' => '081111111111',
            'status' => StatusUser::Aktif,
        ]);
        $pemesanan = $this->buatPemesananUntuk($penghuni);
        $hashPassword = $penghuni->password;

        $this->actingAs($pengelola)
            ->put(route('pengelola.penghuni.update', $penghuni), [
                'name' => 'Nama Baru',
                'email' => 'baru@nestora.test',
                'no_hp' => '082222222222',
                'role' => Role::Pengelola->value,
                'status' => StatusUser::MenungguAktivasi->value,
                'password' => 'diubah-dari-form',
            ])
            ->assertRedirect(route('pengelola.penghuni.show', $penghuni))
            ->assertSessionHas('status');

        $segar = $penghuni->fresh();
        $this->assertSame('Nama Baru', $segar->name);
        $this->assertSame('baru@nestora.test', $segar->email);
        $this->assertSame('082222222222', $segar->no_hp);
        $this->assertSame(Role::Penghuni, $segar->role);
        $this->assertSame(StatusUser::Aktif, $segar->status);
        $this->assertSame($hashPassword, $segar->password);

        $pemesananSegar = $pemesanan->fresh();
        $this->assertSame('Nama Snapshot Lama', $pemesananSegar->nama_pemesan);
        $this->assertSame('snapshot@nestora.test', $pemesananSegar->email_pemesan);
        $this->assertSame('089999999999', $pemesananSegar->no_hp_pemesan);
    }

    public function test_edit_mengizinkan_email_sendiri_tetapi_menolak_email_user_lain(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni(['email' => 'sendiri@nestora.test']);
        $lain = $this->penghuni(['email' => 'lain@nestora.test']);

        $this->actingAs($pengelola)
            ->put(route('pengelola.penghuni.update', $penghuni), $this->payloadValid([
                'name' => 'Tetap Sendiri',
                'email' => 'sendiri@nestora.test',
            ]))
            ->assertRedirect(route('pengelola.penghuni.show', $penghuni));

        $this->actingAs($pengelola)
            ->put(route('pengelola.penghuni.update', $penghuni), $this->payloadValid([
                'name' => 'Bentrok',
                'email' => $lain->email,
            ]))
            ->assertSessionHasErrors('email');

        $this->assertSame('sendiri@nestora.test', $penghuni->fresh()->email);
    }

    public function test_form_edit_menampilkan_keterangan_snapshot(): void
    {
        $penghuni = $this->penghuni();

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.penghuni.edit', $penghuni))
            ->assertOk()
            ->assertSee('tidak mengubah snapshot')
            ->assertSee('Simpan Perubahan');
    }

    // ---------------------------------------------------------------- hapus

    public function test_penghuni_tanpa_pemesanan_dapat_dihapus(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni(['name' => 'Hapus Saya']);

        $this->actingAs($pengelola)
            ->delete(route('pengelola.penghuni.destroy', $penghuni))
            ->assertRedirect(route('pengelola.penghuni.index'))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, 'berhasil dihapus'));

        $this->assertDatabaseMissing('users', ['id' => $penghuni->getKey()]);
    }

    public function test_penghuni_dengan_pemesanan_status_apa_pun_tidak_dapat_dihapus(): void
    {
        $pengelola = $this->pengelola();

        foreach ([StatusPemesanan::Menunggu, StatusPemesanan::Disetujui, StatusPemesanan::Ditolak] as $status) {
            $penghuni = $this->penghuni(['email' => "p-{$status->value}@nestora.test"]);
            $pemesanan = $this->buatPemesananUntuk($penghuni, $status, false);

            $this->actingAs($pengelola)
                ->delete(route('pengelola.penghuni.destroy', $penghuni))
                ->assertRedirect(route('pengelola.penghuni.index'))
                ->assertSessionHas('error', fn (string $pesan): bool => str_contains($pesan, 'tidak dapat dihapus'));

            $this->assertDatabaseHas('users', ['id' => $penghuni->getKey()]);
            $this->assertDatabaseHas('pemesanan', [
                'id_pemesanan' => $pemesanan->getKey(),
                'id_user' => $penghuni->getKey(),
            ]);
        }
    }

    public function test_penghuni_dengan_riwayat_selesai_tidak_dapat_dihapus_dan_data_utuh(): void
    {
        $pengelola = $this->pengelola();
        $penghuni = $this->penghuni(['email' => 'riwayat@nestora.test']);
        $pemesanan = $this->buatPemesananUntuk($penghuni, StatusPemesanan::Disetujui);

        $this->actingAs($pengelola)
            ->delete(route('pengelola.penghuni.destroy', $penghuni))
            ->assertRedirect(route('pengelola.penghuni.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $penghuni->getKey()]);
        $this->assertDatabaseHas('pemesanan', [
            'id_pemesanan' => $pemesanan->getKey(),
            'id_user' => $penghuni->getKey(),
        ]);
        $this->assertDatabaseCount('detail_pemesanan', 1);
    }

    public function test_tombol_hapus_disabled_dan_alasan_tampil_di_desktop_dan_mobile(): void
    {
        $pengelola = $this->pengelola();
        $terlindungi = $this->penghuni(['name' => 'Penghuni Dilindungi']);
        $this->buatPemesananUntuk($terlindungi, StatusPemesanan::Disetujui, false);
        $bebas = $this->penghuni(['name' => 'Penghuni Bebas', 'email' => 'bebas@nestora.test']);

        $response = $this->actingAs($pengelola)->get(route('pengelola.penghuni.index'));

        $response->assertOk()
            ->assertSee('Memiliki riwayat pemesanan dan tidak dapat dihapus.')
            ->assertSee('data-bs-target="#hapusPenghuniModal"', false)
            ->assertSee(route('pengelola.penghuni.destroy', $bebas), false)
            ->assertDontSee('data-action="'.route('pengelola.penghuni.destroy', $terlindungi).'"', false);

        $html = $response->getContent();
        $this->assertStringContainsString('d-none d-xl-block', $html);
        $this->assertStringContainsString('app-mobile-list d-xl-none', $html);
        $this->assertStringContainsString('id="hapusPenghuniModal"', $html);
    }

    // ---------------------------------------------------------------- navigasi & ui

    public function test_menu_data_penghuni_muncul_dan_active_untuk_pengelola(): void
    {
        $pengelola = $this->pengelola();

        $response = $this->actingAs($pengelola)->get(route('pengelola.penghuni.index'));
        $response->assertOk()
            ->assertSee('Data Penghuni')
            ->assertSee(route('pengelola.penghuni.index'), false);

        $html = $response->getContent();
        $this->assertMatchesRegularExpression(
            '/nav-link[^"]*active[^"]*"\s+href="'.preg_quote(route('pengelola.penghuni.index'), '/').'"/',
            $html
        );
    }

    public function test_menu_data_penghuni_tidak_muncul_untuk_penghuni(): void
    {
        $penghuni = $this->penghuni();

        $this->actingAs($penghuni)
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertDontSee(route('pengelola.penghuni.index'), false);
    }

    public function test_pesan_validasi_bahasa_indonesia_tampil_di_form(): void
    {
        $this->actingAs($this->pengelola())
            ->from(route('pengelola.penghuni.create'))
            ->followingRedirects()
            ->post(route('pengelola.penghuni.store'), [])
            ->assertOk()
            ->assertSee('Nama penghuni wajib diisi.')
            ->assertSee('Email wajib diisi.')
            ->assertSee('Nomor HP wajib diisi.');
    }

    public function test_detail_menampilkan_badge_dan_modal_hapus_untuk_yang_boleh_dihapus(): void
    {
        $pengelola = $this->pengelola();
        $bebas = $this->penghuni(['name' => 'Detail Bebas', 'email' => 'detail@nestora.test']);

        $this->actingAs($pengelola)
            ->get(route('pengelola.penghuni.show', $bebas))
            ->assertOk()
            ->assertSee('badge-soft-sage')
            ->assertSee('id="hapusPenghuniDetailModal"', false)
            ->assertSee('Tindakan ini permanen dan tidak dapat dibatalkan.');
    }
}
