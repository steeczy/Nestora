<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusUser;
use App\Models\AktivasiAkun;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\User;
use App\Services\AktivasiAkunService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian pembuatan dan aktivasi akun penghuni (AD11, FR-05).
 */
class AktivasiAkunTest extends TestCase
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
        return User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
    }

    private function buatKamar(): Kamar
    {
        $kamar = new Kamar([
            'no_kamar' => '101',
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

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatPengajuan(
        array $atribut = [],
        StatusPemesanan $status = StatusPemesanan::Disetujui,
    ): Pemesanan {
        $kamar = $this->buatKamar();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-08';
        $pemesanan->status_pemesanan = $status;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->forceFill(array_merge(['id_user' => null], $atribut));
        $pemesanan->save();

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
        $detail->status_sewa = null;
        $detail->save();

        return $pemesanan;
    }

    // ---------------------------------------------------------------- pembuatan akun

    public function test_pemesanan_menunggu_tidak_dapat_dibuatkan_akun(): void
    {
        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Menunggu);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('users', 1);
        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
    }

    public function test_pemesanan_ditolak_tidak_dapat_dibuatkan_akun(): void
    {
        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Ditolak);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('error');

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
    }

    public function test_pemesanan_disetujui_dapat_dibuatkan_akun(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status')
            ->assertSessionHas('tautan_aktivasi');

        $segar = $pemesanan->fresh();
        $this->assertNotNull($segar->id_user);
        $user = User::findOrFail($segar->id_user);
        $this->assertSame('Calon Penghuni', $user->name);
        $this->assertSame('calon@nestora.test', $user->email);
        $this->assertSame('081234567890', $user->no_hp);
        $this->assertSame(Role::Penghuni, $user->role);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertDatabaseCount('aktivasi_akun', 1);
    }

    public function test_pemesanan_yang_sudah_punya_akun_tidak_membuat_akun_kedua(): void
    {
        $pemesanan = $this->buatPengajuan();
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesanan));
        $idUser = $pemesanan->fresh()->id_user;

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('status');

        $this->assertSame($idUser, $pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('users', 2); // 1 pengelola + 1 penghuni
        $this->assertDatabaseCount('aktivasi_akun', 1);
    }

    public function test_email_duplikat_ditolak_tanpa_error_500(): void
    {
        User::factory()->create([
            'email' => 'calon@nestora.test',
            'status' => StatusUser::Aktif,
        ]);
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertStatus(302)
            ->assertSessionHas('error');

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
    }

    public function test_duplicate_key_saat_bersamaan_diterjemahkan_ke_pesan_bisnis(): void
    {
        $pemesanan = $this->buatPengajuan();

        // Simulasikan request lain yang membuat user dengan email sama tepat
        // setelah pengecekan exists() lolos, sehingga insert melanggar unique.
        $disisipkan = false;
        User::creating(function () use (&$disisipkan): void {
            if ($disisipkan) {
                return;
            }

            $disisipkan = true;
            $lain = User::factory()->create(['email' => 'calon@nestora.test']);
            unset($lain);
        });

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertStatus(302)
            ->assertSessionHas('error', fn (string $pesan): bool => str_contains($pesan, 'sudah dipakai akun lain'));

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
    }

    public function test_token_disimpan_sebagai_hash_dan_tidak_pernah_di_database_mentah(): void
    {
        $pemesanan = $this->buatPengajuan();

        $response = $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan));

        $tautan = $response->getSession()->get('tautan_aktivasi');
        $token = basename(parse_url($tautan, PHP_URL_PATH));

        $this->assertSame(64, strlen($token));

        $aktivasi = AktivasiAkun::firstOrFail();
        $this->assertSame(hash('sha256', $token), $aktivasi->token_hash);
        $this->assertNotSame($token, $aktivasi->token_hash);
        $this->assertNull($aktivasi->used_at);
    }

    public function test_token_berlaku_tujuh_puluh_dua_jam(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())->post(route('pengelola.pemesanan.buat-akun', $pemesanan));

        $aktivasi = AktivasiAkun::firstOrFail();
        $this->assertTrue($aktivasi->expires_at->equalTo(now()->addHours(72)));
    }

    public function test_penerbitan_ulang_mengganti_token_lama(): void
    {
        $pemesanan = $this->buatPengajuan();
        $pengelola = $this->pengelola();

        $tautanLama = $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->getSession()->get('tautan_aktivasi');
        $tokenLama = basename(parse_url($tautanLama, PHP_URL_PATH));

        $hashLama = AktivasiAkun::firstOrFail()->token_hash;

        $tautanBaru = $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->getSession()->get('tautan_aktivasi');
        $tokenBaru = basename(parse_url($tautanBaru, PHP_URL_PATH));

        $this->assertNotSame($tokenLama, $tokenBaru);
        $this->assertNotSame($hashLama, AktivasiAkun::firstOrFail()->token_hash);
        $this->assertDatabaseCount('aktivasi_akun', 1);
        $this->assertSame(2, User::query()->count());

        // Token lama tidak lagi berlaku.
        $this->get(route('aktivasi.show', ['token' => $tokenLama]))
            ->assertOk()
            ->assertSee('Tautan aktivasi tidak berlaku');
    }

    public function test_pembuatan_akun_khusus_pengelola(): void
    {
        $pemesanan = $this->buatPengajuan();
        $penghuni = User::factory()->create(['status' => StatusUser::Aktif]);

        $this->actingAs($penghuni)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertForbidden();

        auth()->logout();

        $this->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('login'));

        $this->assertNull($pemesanan->fresh()->id_user);
    }

    // ---------------------------------------------------------------- aktivasi

    /**
     * @return array{0: Pemesanan, 1: string}
     */
    private function buatAkunDenganToken(): array
    {
        $pemesanan = $this->buatPengajuan();

        $tautan = $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->getSession()->get('tautan_aktivasi');

        return [$pemesanan, basename(parse_url($tautan, PHP_URL_PATH))];
    }

    public function test_get_aktivasi_menampilkan_form_dan_tidak_mengonsumsi_token(): void
    {
        [, $token] = $this->buatAkunDenganToken();

        $this->get(route('aktivasi.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Aktivasi akun');

        $this->assertNull(AktivasiAkun::firstOrFail()->used_at);
        $this->assertSame(StatusUser::MenungguAktivasi, User::query()->where('role', Role::Penghuni)->firstOrFail()->status);
    }

    public function test_aktivasi_berhasil_mengubah_status_dan_menyimpan_hash_password(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $user = User::findOrFail($pemesanan->fresh()->id_user);
        $this->assertSame(StatusUser::Aktif, $user->status);
        $this->assertTrue(Hash::check('rahasia-sekali', $user->password));
        $this->assertNotSame('rahasia-sekali', $user->password);
        $this->assertNotNull(AktivasiAkun::firstOrFail()->used_at);
    }

    public function test_password_kurang_dari_delapan_karakter_ditolak(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->assertSame(StatusUser::MenungguAktivasi, User::findOrFail($pemesanan->fresh()->id_user)->status);
        $this->assertNull(AktivasiAkun::firstOrFail()->used_at);
    }

    public function test_konfirmasi_password_tidak_cocok_ditolak(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'beda-sekali',
        ])->assertSessionHasErrors('password');

        $this->assertSame(StatusUser::MenungguAktivasi, User::findOrFail($pemesanan->fresh()->id_user)->status);
    }

    public function test_token_kedaluwarsa_ditolak_tanpa_mengubah_akun(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        CarbonImmutable::setTestNow('2026-12-11 11:00:00 Asia/Jakarta'); // 73 jam

        $this->get(route('aktivasi.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Tautan aktivasi tidak berlaku');

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertSessionHas('error');

        $this->assertSame(StatusUser::MenungguAktivasi, User::findOrFail($pemesanan->fresh()->id_user)->status);
        $this->assertNull(AktivasiAkun::firstOrFail()->used_at);
    }

    public function test_token_sudah_digunakan_ditolak(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $payload = [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ];

        $this->post(route('aktivasi.simpan', ['token' => $token]), $payload)->assertRedirect(route('login'));

        $usedAt = AktivasiAkun::firstOrFail()->used_at;

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'password-lain',
            'password_confirmation' => 'password-lain',
        ])->assertSessionHas('error');

        $user = User::findOrFail($pemesanan->fresh()->id_user);
        $this->assertTrue(Hash::check('rahasia-sekali', $user->password));
        $this->assertSame($usedAt->toDateTimeString(), AktivasiAkun::firstOrFail()->used_at->toDateTimeString());
    }

    public function test_token_salah_ditolak(): void
    {
        $this->buatAkunDenganToken();

        $this->get(route('aktivasi.show', ['token' => str_repeat('a', 64)]))
            ->assertOk()
            ->assertSee('Tautan aktivasi tidak berlaku');

        $this->post(route('aktivasi.simpan', ['token' => str_repeat('a', 64)]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertSessionHas('error');

        $this->assertNull(AktivasiAkun::firstOrFail()->used_at);
    }

    /**
     * Pengujian ini BUKAN uji konkurensi paralel: kedua panggilan berjalan
     * berurutan pada satu koneksi database. Yang diuji adalah penolakan
     * pemakaian ulang token yang sudah dikonsumsi. Konkurensi nyata memerlukan
     * dua koneksi/transaksi MySQL yang berjalan bersamaan; perlindungannya
     * bersumber dari lockForUpdate() pada User lalu AktivasiAkun.
     */
    public function test_token_yang_sudah_dikonsumsi_ditolak_saat_dipakai_ulang(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $service = app(AktivasiAkunService::class);

        $service->aktifkan($token, 'rahasia-sekali');

        $this->expectException(\DomainException::class);
        $service->aktifkan($token, 'rahasia-lain');
    }

    // ---------------------------------------------------------------- tampilan

    public function test_tombol_buat_akun_hanya_tampil_saat_belum_ada_akun(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Buat Akun')
            ->assertDontSee('Terbitkan Ulang Tautan Aktivasi')
            ->assertDontSee('Akun sudah aktif');
    }

    public function test_tombol_buat_akun_tidak_tampil_untuk_pemesanan_belum_disetujui(): void
    {
        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Menunggu);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertDontSee('Buat Akun')
            ->assertDontSee('Terbitkan Ulang Tautan Aktivasi');
    }

    public function test_terbitkan_ulang_tampil_saat_akun_menunggu_aktivasi(): void
    {
        $pemesanan = $this->buatPengajuan();
        $this->actingAs($this->pengelola())->post(route('pengelola.pemesanan.buat-akun', $pemesanan));

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Terbitkan Ulang Tautan Aktivasi')
            ->assertDontSee('Akun sudah aktif')
            ->assertDontSee('Buat Akun</button>', false);
    }

    public function test_terbitkan_ulang_tidak_tampil_saat_akun_sudah_aktif(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ]);

        $this->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Akun sudah aktif')
            ->assertDontSee('Terbitkan Ulang Tautan Aktivasi')
            ->assertDontSee('Buat Akun</button>', false);
    }

    // ---------------------------------------------------------------- token basi

    public function test_token_lama_ditolak_setelah_penerbitan_ulang(): void
    {
        [$pemesanan, $tokenLama] = $this->buatAkunDenganToken();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('tautan_aktivasi');

        $this->post(route('aktivasi.simpan', ['token' => $tokenLama]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertSessionHas('error');

        $this->assertSame(
            StatusUser::MenungguAktivasi,
            User::findOrFail($pemesanan->fresh()->id_user)->status
        );
    }

    // ---------------------------------------------------------------- login

    public function test_akun_menunggu_aktivasi_tidak_dapat_login(): void
    {
        [$pemesanan] = $this->buatAkunDenganToken();
        $user = User::findOrFail($pemesanan->fresh()->id_user);

        auth()->logout();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'apa-saja'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_akun_aktif_dapat_login_setelah_aktivasi(): void
    {
        [$pemesanan, $token] = $this->buatAkunDenganToken();
        $user = User::findOrFail($pemesanan->fresh()->id_user);

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ]);

        auth()->logout();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'rahasia-sekali'])
            ->assertRedirect(route('penghuni.dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
    }

    // ---------------------------------------------------------------- route

    public function test_route_aktivasi_publik_memakai_method_yang_benar(): void
    {
        $show = app('router')->getRoutes()->getByName('aktivasi.show');
        $simpan = app('router')->getRoutes()->getByName('aktivasi.simpan');

        $this->assertSame(['GET', 'HEAD'], $show->methods());
        $this->assertSame(['POST'], $simpan->methods());
        $this->assertNotContains('auth', $show->gatherMiddleware());
        $this->assertNotContains('auth', $simpan->gatherMiddleware());
        $this->assertContains('throttle:30,1', $show->gatherMiddleware());
        $this->assertContains('throttle:10,1', $simpan->gatherMiddleware());

        $buatAkun = app('router')->getRoutes()->getByName('pengelola.pemesanan.buat-akun');
        $this->assertSame(['POST'], $buatAkun->methods());
        $this->assertContains('auth', $buatAkun->gatherMiddleware());
        $this->assertContains('role:pengelola', $buatAkun->gatherMiddleware());
    }
}
