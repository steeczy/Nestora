<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengaturanWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private function penghuni(): User
    {
        return User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);
    }

    public function test_default_penghuni_tidak_menyetujui(): void
    {
        $user = $this->penghuni();

        $this->assertFalse($user->fresh()->persetujuan_whatsapp);
        $this->assertNull($user->fresh()->persetujuan_whatsapp_at);
    }

    public function test_penghuni_dapat_mengaktifkan_dan_mencabut_persetujuan(): void
    {
        $user = $this->penghuni();

        $this->actingAs($user)
            ->get(route('penghuni.pengaturan.index'))
            ->assertOk()
            ->assertSee('Pengingat Tagihan WhatsApp')
            ->assertSee('Pengingat WhatsApp belum aktif.');

        $this->actingAs($user)
            ->post(route('penghuni.pengaturan.whatsapp'), ['aksi' => 'setuju'])
            ->assertRedirect(route('penghuni.pengaturan.index'));

        $user->refresh();
        $this->assertTrue($user->persetujuan_whatsapp);
        $this->assertNotNull($user->persetujuan_whatsapp_at);

        $this->actingAs($user)
            ->get(route('penghuni.pengaturan.index'))
            ->assertSee('Pengingat WhatsApp aktif.');

        $this->actingAs($user)
            ->post(route('penghuni.pengaturan.whatsapp'), ['aksi' => 'cabut'])
            ->assertRedirect(route('penghuni.pengaturan.index'));

        $user->refresh();
        $this->assertFalse($user->persetujuan_whatsapp);
        $this->assertNotNull($user->persetujuan_whatsapp_dicabut_at);
    }

    public function test_penghuni_tidak_dapat_mengubah_persetujuan_penghuni_lain(): void
    {
        $saya = $this->penghuni();
        $lain = $this->penghuni();

        $this->actingAs($saya)
            ->post(route('penghuni.pengaturan.whatsapp'), [
                'aksi' => 'setuju',
                'id_user' => $lain->getKey(),
            ])
            ->assertRedirect(route('penghuni.pengaturan.index'));

        $this->assertTrue($saya->fresh()->persetujuan_whatsapp);
        $this->assertFalse($lain->fresh()->persetujuan_whatsapp);
    }

    public function test_pengelola_dan_guest_tidak_dapat_mengakses_pengaturan_penghuni(): void
    {
        $this->get(route('penghuni.pengaturan.index'))->assertRedirect(route('login'));

        $pengelola = User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);

        $this->actingAs($pengelola)
            ->get(route('penghuni.pengaturan.index'))
            ->assertForbidden();

        $this->actingAs($pengelola)
            ->post(route('penghuni.pengaturan.whatsapp'), ['aksi' => 'setuju'])
            ->assertForbidden();
    }

    public function test_menu_pengaturan_tampil_di_sidebar_penghuni_dan_tidak_di_pengelola(): void
    {
        $penghuni = $this->penghuni();
        $pengelola = User::factory()->pengelola()->create(['status' => StatusUser::Aktif]);

        $this->actingAs($penghuni)
            ->get(route('penghuni.dashboard'))
            ->assertOk()
            ->assertSee(route('penghuni.pengaturan.index'), false)
            ->assertSee('Pengaturan');

        $this->actingAs($penghuni)
            ->get(route('penghuni.pengaturan.index'))
            ->assertOk()
            ->assertSee('nav-link px-3 py-2 active"', false);

        $this->actingAs($pengelola)
            ->get(route('pengelola.dashboard'))
            ->assertOk()
            ->assertDontSee(route('penghuni.pengaturan.index'), false);
    }
}
