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
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\User;
use App\Services\NotifikasiService;
use App\Services\PendaftaranPenghuniService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian pendaftaran akun penghuni otomatis saat reservasi disetujui.
 */
class PendaftaranPenghuniOtomatisTest extends TestCase
{
    use RefreshDatabase;

    private int $urutan = 0;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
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

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatPengajuan(array $atribut = [], StatusPemesanan $status = StatusPemesanan::Menunggu): Pemesanan
    {
        $this->urutan++;
        $kamar = new Kamar([
            'no_kamar' => (string) (100 + $this->urutan),
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Kosong;
        $kamar->save();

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

    public function test_persetujuan_membuat_akun_token_dan_mengirim_email_ke_pemesan(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status')
            ->assertSessionHas('status_akun', fn (string $pesan): bool => str_contains($pesan, 'email aktivasi dikirim'));

        $segar = $pemesanan->fresh();
        $this->assertNotNull($segar->id_user);

        $user = User::findOrFail($segar->id_user);
        $this->assertSame(Role::Penghuni, $user->role);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertSame('calon@nestora.test', $user->email);

        $this->assertDatabaseCount('aktivasi_akun', 1);
        $this->assertNotNull(AktivasiAkun::firstOrFail()->token_hash);

        Mail::assertSent(AktivasiAkunMail::class, 1);
        Mail::assertSent(AktivasiAkunMail::class, fn (AktivasiAkunMail $mail): bool => $mail->hasTo('calon@nestora.test'));
    }

    public function test_persetujuan_menghasilkan_tepat_satu_notifikasi_hasil_reservasi(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('status');

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Disetujui, $segar->status_pemesanan);
        $this->assertNotNull($segar->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 1);
        Mail::assertSent(AktivasiAkunMail::class, 1);

        $notifikasi = Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->where('id_user', $segar->id_user)
            ->get();

        $this->assertCount(1, $notifikasi);
        $this->assertStringContainsString('#'.$segar->getKey(), $notifikasi->first()->pesan);
        $this->assertDatabaseCount('notifikasi', 1);
    }

    public function test_pemesanan_lain_milik_user_sama_tetap_memperoleh_notifikasi_sendiri(): void
    {
        $pengelola = $this->pengelola();
        $pertama = $this->buatPengajuan();
        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pertama));

        $user = User::findOrFail($pertama->fresh()->id_user);
        $kedua = $this->buatPengajuan(['id_user' => $user->getKey()], StatusPemesanan::Disetujui);

        app(NotifikasiService::class)->kirimHasilReservasi($kedua->refresh());

        $this->assertSame(2, Notifikasi::query()
            ->where('jenis', 'hasil_reservasi_disetujui')
            ->where('id_user', $user->getKey())
            ->count());
    }

    public function test_kirim_ulang_memakai_email_akun_bukan_email_pemesan(): void
    {
        $akun = User::factory()->create([
            'email' => 'akun@nestora.test',
            'role' => Role::Penghuni,
            'status' => StatusUser::MenungguAktivasi,
        ]);
        $pemesanan = $this->buatPengajuan(['id_user' => $akun->getKey()], StatusPemesanan::Disetujui);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('status')
            ->assertSessionHas('email_aktivasi', ['terkirim' => true, 'email' => 'akun@nestora.test']);

        Mail::assertSent(AktivasiAkunMail::class, 1);
        Mail::assertSent(AktivasiAkunMail::class, fn (AktivasiAkunMail $mail): bool => $mail->hasTo('akun@nestora.test')
            && ! $mail->hasTo('calon@nestora.test')
            && $mail->penerima->is($akun));
    }

    public function test_endpoint_buat_akun_menolak_pemesanan_yang_belum_disetujui(): void
    {
        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Menunggu);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('error');

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_endpoint_buat_akun_menolak_pemesanan_ditolak_bahkan_dengan_akun_terhubung(): void
    {
        $akun = User::factory()->create([
            'email' => 'akun@nestora.test',
            'role' => Role::Penghuni,
            'status' => StatusUser::MenungguAktivasi,
        ]);
        $pemesanan = $this->buatPengajuan(['id_user' => $akun->getKey()], StatusPemesanan::Ditolak);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_email_aktivasi_membawa_tautan_dan_aktivasi_berfungsi(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $token = Mail::sent(AktivasiAkunMail::class)->first()->tokenMentah;

        $this->get(route('aktivasi.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Aktivasi akun');

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'));

        $this->assertSame(StatusUser::Aktif, User::findOrFail($pemesanan->fresh()->id_user)->status);
    }

    public function test_reservasi_ditolak_tidak_membuat_akun(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'Kamar penuh.']);

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_akun_yang_sudah_terhubung_tidak_dibuat_ulang(): void
    {
        $pemesanan = $this->buatPengajuan();
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan));
        $idUser = $pemesanan->fresh()->id_user;

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('error');

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesanan));

        $this->assertSame($idUser, $pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('users', 2); // 1 pengelola + 1 penghuni
        $this->assertDatabaseCount('aktivasi_akun', 1);
    }

    public function test_email_sudah_dipakai_akun_lain_tidak_dihubungkan_otomatis(): void
    {
        User::factory()->create([
            'email' => 'calon@nestora.test',
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status')
            ->assertSessionHas('peringatan_akun', fn (string $pesan): bool => str_contains($pesan, 'sudah dipakai akun lain'));

        $this->assertSame(StatusPemesanan::Disetujui, $pemesanan->fresh()->status_pemesanan);
        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('users', 2); // pengelola + akun lama
        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_kegagalan_email_tidak_membatalkan_persetujuan(): void
    {
        Log::spy();

        $pemesanan = $this->buatPengajuan();
        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP error token-jangan-dicatat'));

        Mail::shouldReceive('to')->once()->with('calon@nestora.test')->andReturn($pendingMail);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status')
            ->assertSessionHas('status_akun', fn (string $pesan): bool => str_contains($pesan, 'gagal dikirim'))
            ->assertSessionHas('email_aktivasi', [
                'terkirim' => false,
                'email' => 'calon@nestora.test',
            ]);

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Disetujui, $segar->status_pemesanan);
        $this->assertNotNull($segar->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 1);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $pesan, array $konteks): bool => ! str_contains(json_encode($konteks), 'token-jangan-dicatat'));

        // Tombol kirim ulang tersedia dan menerbitkan token baru.
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_tombol_buat_akun_manual_tidak_ada_lagi(): void
    {
        $pemesanan = $this->buatPengajuan();

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan));

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertDontSee('Buat Akun</button>', false)
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_service_melaporkan_status_sudah_terhubung_tanpa_email(): void
    {
        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Disetujui);
        $user = User::factory()->create(['role' => Role::Penghuni]);
        $pemesanan->forceFill(['id_user' => $user->getKey()])->save();

        $hasil = app(PendaftaranPenghuniService::class)->daftarkanSetelahDisetujui($pemesanan->refresh());

        $this->assertSame(PendaftaranPenghuniService::STATUS_TERHUBUNG, $hasil['status']);
        $this->assertFalse($hasil['email_terkirim']);
        Mail::assertNothingSent();
    }

    public function test_email_pemesan_dinormalisasi_dan_dikirim_ke_email_akun(): void
    {
        $pemesanan = $this->buatPengajuan(['email_pemesan' => '  Calon.Penghuni@Nestora.TEST  ']);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('status');

        $user = User::findOrFail($pemesanan->fresh()->id_user);

        // Akun memakai bentuk ternormalisasi, bukan string mentah pemesanan.
        $this->assertSame('calon.penghuni@nestora.test', $user->email);

        // Penerima adalah alamat akun, dan tepat satu email terkirim.
        Mail::assertSent(AktivasiAkunMail::class, 1);
        Mail::assertSent(AktivasiAkunMail::class, fn (AktivasiAkunMail $mail): bool => $mail->hasTo($user->email));
    }

    public function test_email_sama_dengan_huruf_berbeda_tidak_membuat_akun_ganda(): void
    {
        User::factory()->create([
            'email' => 'calon@nestora.test',
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);

        $pemesanan = $this->buatPengajuan(['email_pemesan' => 'CALON@Nestora.Test']);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.setujui', $pemesanan))
            ->assertSessionHas('peringatan_akun');

        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('users', 2); // pengelola + akun lama
        Mail::assertNothingSent();
    }
}
