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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian pengiriman email aktivasi Model B pada NST-005.
 */
class AktivasiEmailTest extends TestCase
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

    private int $urutanKamar = 100;

    private function buatKamar(?string $nomor = null): Kamar
    {
        $this->urutanKamar++;
        $kamar = new Kamar([
            'no_kamar' => $nomor ?? (string) $this->urutanKamar,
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
        int $jumlahKamar = 1,
    ): Pemesanan {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-08';
        $pemesanan->status_pemesanan = $status;
        $pemesanan->total_harga = bcmul('1500000.00', (string) $jumlahKamar, 2);
        $pemesanan->forceFill(array_merge(['id_user' => null], $atribut));
        $pemesanan->save();

        for ($i = 1; $i <= $jumlahKamar; $i++) {
            $kamar = $this->buatKamar();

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
        }

        return $pemesanan;
    }

    public function test_buat_akun_mengirim_satu_email_aktivasi_ke_alamat_pemesan_dengan_tautan_valid(): void
    {
        Mail::fake();

        $pemesanan = $this->buatPengajuan([
            'nama_pemesan' => 'Budi Santoso',
            'email_pemesan' => 'budi@nestora.test',
        ]);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('status', fn (string $pesan): bool => str_contains($pesan, 'budi@nestora.test'));

        Mail::assertSent(AktivasiAkunMail::class, 1);
        Mail::assertSent(AktivasiAkunMail::class, function (AktivasiAkunMail $mail): bool {
            return $mail->hasTo('budi@nestora.test')
                && $mail->penerima->name === 'Budi Santoso'
                && $mail->masaBerlakuJam === AktivasiAkunService::MASA_BERLAKU_JAM;
        });

        $mail = Mail::sent(AktivasiAkunMail::class)->first();
        $html = $mail->render();
        $tautan = route('aktivasi.show', ['token' => $mail->tokenMentah]);

        $this->assertStringContainsString('Budi Santoso', $html);
        $this->assertStringContainsString('Nestora', $html);
        $this->assertStringContainsString('72 jam', $html);
        $this->assertStringContainsString($tautan, $html);

        // Token di database tetap berupa hash SHA-256 dan berbeda dari token mentah.
        $aktivasi = AktivasiAkun::firstOrFail();
        $this->assertSame(hash('sha256', $mail->tokenMentah), $aktivasi->token_hash);
        $this->assertNotSame($mail->tokenMentah, $aktivasi->token_hash);

        // Tautan valid membuka halaman aktivasi dan halaman pengelola tidak pernah merender token mentah.
        $this->get($tautan)->assertOk()->assertSee('Aktifkan Akun');

        $this->actingAs($pengelola)
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertDontSee($mail->tokenMentah)
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_persetujuan_reservasi_saja_tidak_membuat_akun_maupun_mengirim_email(): void
    {
        Mail::fake();

        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Menunggu);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.tolak', $pemesanan), ['alasan_penolakan' => 'Kamar penuh.'])
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan));

        $this->assertSame(StatusPemesanan::Ditolak, $pemesanan->fresh()->status_pemesanan);
        $this->assertNull($pemesanan->fresh()->id_user);
        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_pemesanan_multi_kamar_hanya_membuat_satu_akun_dan_satu_email(): void
    {
        Mail::fake();

        $pemesanan = $this->buatPengajuan([], StatusPemesanan::Disetujui, 3);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan));

        $this->assertSame(2, User::query()->count()); // 1 pengelola + 1 penghuni
        $this->assertDatabaseCount('aktivasi_akun', 1);
        Mail::assertSent(AktivasiAkunMail::class, 1);
    }

    public function test_email_duplikat_dan_email_pengelola_ditolak_tanpa_error_500(): void
    {
        Mail::fake();

        $pengelola = $this->pengelola();
        $penghuniAktif = User::factory()->create([
            'email' => 'sudah-aktif@nestora.test',
            'status' => StatusUser::Aktif,
            'role' => Role::Penghuni,
        ]);

        $pemesananPenghuni = $this->buatPengajuan(['email_pemesan' => $penghuniAktif->email]);
        $pemesananPengelola = $this->buatPengajuan(['email_pemesan' => $pengelola->email]);

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesananPenghuni))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesananPenghuni))
            ->assertSessionHas('error');

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesananPengelola))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesananPengelola))
            ->assertSessionHas('error');

        $this->assertNull($pemesananPenghuni->fresh()->id_user);
        $this->assertNull($pemesananPengelola->fresh()->id_user);
        $this->assertSame(Role::Pengelola, $pengelola->fresh()->role);
        $this->assertSame(2, User::query()->count());
        $this->assertDatabaseCount('aktivasi_akun', 0);
        Mail::assertNothingSent();
    }

    public function test_kegagalan_pengiriman_email_tidak_membatalkan_akun_dan_tidak_mencatat_token(): void
    {
        Log::spy();

        $pemesanan = $this->buatPengajuan(['email_pemesan' => 'gagal@nestora.test']);
        $pengelola = $this->pengelola();

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('SMTP error secret-password-jangan-dicatat'));

        Mail::shouldReceive('to')
            ->once()
            ->with('gagal@nestora.test')
            ->andReturn($pendingMail);

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan))
            ->assertSessionHas('error', fn (string $pesan): bool => str_contains($pesan, 'gagal dikirim'))
            ->assertSessionHas('email_aktivasi', [
                'terkirim' => false,
                'email' => 'gagal@nestora.test',
            ]);

        $segar = $pemesanan->fresh();
        $this->assertSame(StatusPemesanan::Disetujui, $segar->status_pemesanan);
        $this->assertNotNull($segar->id_user);
        $user = User::findOrFail($segar->id_user);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
        $this->assertDatabaseCount('aktivasi_akun', 1);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $pesan, array $konteks) use ($segar): bool {
                $serialized = json_encode($konteks);

                return $konteks['id_pemesanan'] === $segar->getKey()
                    && $konteks['id_user'] === $segar->id_user
                    && $konteks['exception'] === RuntimeException::class
                    && ! str_contains($serialized, 'secret-password-jangan-dicatat')
                    && ! str_contains($serialized, '/aktivasi/');
            });

        // Tampilan detail menampilkan alert gagal dan tombol Kirim Ulang Email Aktivasi.
        $this->actingAs($pengelola)
            ->get(route('pengelola.pemesanan.show', $pemesanan))
            ->assertOk()
            ->assertSee('Email aktivasi gagal dikirim')
            ->assertSee('Kirim Ulang Email Aktivasi');
    }

    public function test_kirim_ulang_menerbitkan_token_baru_membatalkan_token_lama_dan_penghuni_bisa_login(): void
    {
        Mail::fake();

        $pemesanan = $this->buatPengajuan(['email_pemesan' => 'ulang@nestora.test']);
        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesanan));
        $tokenLama = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;

        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.buat-akun', $pemesanan));
        $tokenBaru = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;

        $this->assertNotSame($tokenLama, $tokenBaru);
        Mail::assertSent(AktivasiAkunMail::class, 2);

        // Token lama ditolak; token baru berhasil mengaktifkan akun dan login.
        $this->post(route('aktivasi.simpan', ['token' => $tokenLama]), [
            'password' => 'sandi-baru-aman',
            'password_confirmation' => 'sandi-baru-aman',
        ])->assertSessionHas('error');

        $this->get(route('aktivasi.show', ['token' => $tokenBaru]))
            ->assertOk()
            ->assertSee('Aktifkan Akun');

        $this->post(route('aktivasi.simpan', ['token' => $tokenBaru]), [
            'password' => 'sandi-baru-aman',
            'password_confirmation' => 'sandi-baru-aman',
        ])->assertRedirect(route('login'));

        $user = User::findOrFail($pemesanan->fresh()->id_user);
        $this->assertSame(StatusUser::Aktif, $user->status);

        auth()->logout();

        $this->from('/login')
            ->post('/login', ['email' => $user->email, 'password' => 'sandi-baru-aman'])
            ->assertRedirect(route('penghuni.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_throttle_pengiriman_ulang_membatasi_permintaan_berlebihan(): void
    {
        Mail::fake();

        $pemesanan = $this->buatPengajuan();
        $pengelola = $this->pengelola();

        // Persetujuan membuat akun otomatis; buat-akun berikutnya menerbitkan ulang token.
        $this->actingAs($pengelola)->post(route('pengelola.pemesanan.setujui', $pemesanan));

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($pengelola)
                ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
                ->assertRedirect(route('pengelola.pemesanan.show', $pemesanan));
        }

        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan))
            ->assertStatus(429);
    }
}
