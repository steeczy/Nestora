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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AktivasiWhatsappConsentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-27 10:00:00 Asia/Jakarta');
        Mail::fake();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @return array{0: Pemesanan, 1: User, 2: string}
     */
    private function buatAkunDenganToken(): array
    {
        $kamar = new Kamar([
            'no_kamar' => '101',
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur',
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
        $pemesanan->tgl_pemesanan = '2026-12-27';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = '1500000.00';
        $pemesanan->forceFill(['id_user' => null]);
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2027-01-01',
            'tgl_checkout' => '2027-02-01',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = '1500000.00';
        $detail->subtotal = '1500000.00';
        $detail->status_sewa = null;
        $detail->save();

        $pengelola = User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);
        $this->actingAs($pengelola)
            ->post(route('pengelola.pemesanan.buat-akun', $pemesanan));

        $token = Mail::sent(AktivasiAkunMail::class)->last()->tokenMentah;
        $user = User::findOrFail($pemesanan->fresh()->id_user);

        return [$pemesanan, $user, $token];
    }

    public function test_halaman_aktivasi_menampilkan_checkbox_kosong_dan_teks_persetujuan(): void
    {
        [, , $token] = $this->buatAkunDenganToken();

        $this->get(route('aktivasi.show', ['token' => $token]))
            ->assertOk()
            ->assertSee('Pengingat Tagihan WhatsApp')
            ->assertSee('Terima pengingat pembayaran tagihan kost secara otomatis melalui WhatsApp dari Nestora.')
            ->assertSee('Saya bersedia menerima pengingat pembayaran tagihan dari Nestora melalui WhatsApp')
            ->assertSee('Persetujuan ini bersifat opsional.')
            ->assertDontSee('checked', false);
    }

    public function test_penghuni_mencentang_checkbox_menyimpan_persetujuan_dan_timestamp(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
            'persetujuan_whatsapp' => '1',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertSame(StatusUser::Aktif, $user->status);
        $this->assertTrue($user->persetujuan_whatsapp);
        $this->assertNotNull($user->persetujuan_whatsapp_at);
    }

    public function test_tanpa_mencentang_aktivasi_tetap_berhasil_dan_persetujuan_false(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertSame(StatusUser::Aktif, $user->status);
        $this->assertFalse($user->persetujuan_whatsapp);
        $this->assertNull($user->persetujuan_whatsapp_at);
    }

    public function test_token_tidak_valid_tidak_mengubah_persetujuan(): void
    {
        [, $user] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => str_repeat('a', 64)]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
            'persetujuan_whatsapp' => '1',
        ])->assertSessionHas('error');

        $user->refresh();
        $this->assertFalse($user->persetujuan_whatsapp);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
    }

    public function test_nilai_persetujuan_tidak_valid_ditolak_validasi(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
            'persetujuan_whatsapp' => 'bukan-boolean',
        ])->assertSessionHasErrors('persetujuan_whatsapp');

        $user->refresh();
        $this->assertFalse($user->persetujuan_whatsapp);
        $this->assertSame(StatusUser::MenungguAktivasi, $user->status);
    }

    public function test_tidak_mengubah_persetujuan_akun_lain(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();
        $lain = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
        $lain->forceFill(['persetujuan_whatsapp' => true])->save();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
            'id_user' => $lain->getKey(),
        ])->assertRedirect(route('login'));

        $this->assertFalse($user->fresh()->persetujuan_whatsapp);
        $this->assertTrue($lain->fresh()->persetujuan_whatsapp);
    }

    public function test_persetujuan_lama_tidak_terhapus_saat_aktivasi_dibuka_kembali(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();
        $user->forceFill([
            'persetujuan_whatsapp' => true,
            'persetujuan_whatsapp_at' => CarbonImmutable::now('UTC')->subDay(),
        ])->save();

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue($user->persetujuan_whatsapp);
        $this->assertNotNull($user->persetujuan_whatsapp_at);
    }

    public function test_aktivasi_menandai_token_terpakai_dan_email_aktivasi_terkirim(): void
    {
        [, $user, $token] = $this->buatAkunDenganToken();

        Mail::assertSent(AktivasiAkunMail::class);

        $this->post(route('aktivasi.simpan', ['token' => $token]), [
            'password' => 'rahasia-sekali',
            'password_confirmation' => 'rahasia-sekali',
        ])->assertRedirect(route('login'));

        $this->assertNotNull(AktivasiAkun::firstOrFail()->used_at);
        $this->assertSame(StatusUser::Aktif, $user->fresh()->status);
    }
}
