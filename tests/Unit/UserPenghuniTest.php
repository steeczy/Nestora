<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Models\Pemesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian unit enum StatusUser dan aturan penghapusan pada model User (NST-002).
 */
class UserPenghuniTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_user_mengembalikan_label_dan_kelas_badge(): void
    {
        $this->assertSame('Menunggu Aktivasi', StatusUser::MenungguAktivasi->label());
        $this->assertSame('badge-soft-beige', StatusUser::MenungguAktivasi->badgeClass());

        $this->assertSame('Aktif', StatusUser::Aktif->label());
        $this->assertSame('badge-soft-sage', StatusUser::Aktif->badgeClass());
    }

    public function test_penghuni_tanpa_pemesanan_boleh_dihapus(): void
    {
        $penghuni = User::factory()->create(['role' => Role::Penghuni]);

        $this->assertNull($penghuni->alasanTidakDapatDihapus());
        $this->assertTrue($penghuni->bolehDihapus());
    }

    public function test_penghuni_dengan_pemesanan_tidak_boleh_dihapus(): void
    {
        $penghuni = User::factory()->create(['role' => Role::Penghuni]);

        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Budi',
            'email_pemesan' => 'budi@example.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-01-01';
        $pemesanan->status_pemesanan = 'ditolak';
        $pemesanan->total_harga = 0;
        $pemesanan->forceFill(['id_user' => $penghuni->getKey()]);
        $pemesanan->save();

        $this->assertSame(
            'Memiliki riwayat pemesanan dan tidak dapat dihapus.',
            $penghuni->alasanTidakDapatDihapus()
        );
        $this->assertFalse($penghuni->bolehDihapus());

        $denganExists = User::query()->withExists('pemesanan')->findOrFail($penghuni->getKey());
        $this->assertSame(
            'Memiliki riwayat pemesanan dan tidak dapat dihapus.',
            $denganExists->alasanTidakDapatDihapus()
        );
        $this->assertFalse($denganExists->bolehDihapus());
    }

    public function test_pengelola_tidak_boleh_dihapus_lewat_aturan_penghuni(): void
    {
        $pengelola = User::factory()->pengelola()->create(['role' => Role::Pengelola]);

        $this->assertSame(
            'Hanya akun penghuni yang dapat dikelola melalui halaman ini.',
            $pengelola->alasanTidakDapatDihapus()
        );
        $this->assertFalse($pengelola->bolehDihapus());
    }
}
