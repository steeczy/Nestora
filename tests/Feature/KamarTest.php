<?php

namespace Tests\Feature;

use App\Enums\StatusKamar;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pengujian fitur NST-003 Pengelolaan Data Kamar (T-01 s/d T-36, selain T-26).
 */
class KamarTest extends TestCase
{
    use RefreshDatabase;

    private function pengelola(): User
    {
        return User::factory()->pengelola()->create();
    }

    private function penghuni(): User
    {
        return User::factory()->create();
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatKamar(array $atribut = [], StatusKamar $status = StatusKamar::Kosong): Kamar
    {
        $kamar = new Kamar(array_merge([
            'no_kamar' => '101',
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, lemari',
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
     * Buat satu riwayat pemesanan + detail yang merujuk kamar.
     */
    private function buatRiwayatPemesanan(Kamar $kamar): DetailPemesanan
    {
        $pemesanan = new Pemesanan;
        $pemesanan->nama_pemesan = 'Budi Santoso';
        $pemesanan->email_pemesan = 'budi@example.test';
        $pemesanan->no_hp_pemesan = '081234567890';
        $pemesanan->tgl_pemesanan = '2026-01-01';
        $pemesanan->status_pemesanan = 'disetujui';
        $pemesanan->total_harga = 1500000;
        $pemesanan->save();

        $detail = new DetailPemesanan;
        $detail->id_pemesanan = $pemesanan->id_pemesanan;
        $detail->id_kamar = $kamar->id_kamar;
        $detail->jenis_sewa = 'bulanan';
        $detail->tgl_checkin = '2026-01-01';
        $detail->tgl_checkout = '2026-02-01';
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = 1500000;
        $detail->subtotal = 1500000;
        $detail->status_sewa = 'selesai';
        $detail->save();

        return $detail;
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadValid(array $timpa = []): array
    {
        return array_merge([
            'no_kamar' => '101',
            'tipe' => 'Ekonomi',
            'fasilitas' => 'Kasur, meja belajar',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ], $timpa);
    }

    public function test_skema_tabel_kamar_memiliki_11_kolom_dan_primary_key_id_kamar(): void
    {
        $this->assertTrue(Schema::hasTable('kamar'));
        $this->assertSame([
            'id_kamar',
            'no_kamar',
            'tipe',
            'fasilitas',
            'kapasitas',
            'harga_harian',
            'harga_mingguan',
            'harga_bulanan',
            'status_kamar',
            'created_at',
            'updated_at',
        ], Schema::getColumnListing('kamar'));
    }

    // --- A. Hak akses ---

    public function test_t01_pengelola_dapat_membuka_daftar_kamar(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('Data Kamar');
    }

    public function test_t02_tamu_diarahkan_ke_login_saat_membuka_daftar_kamar(): void
    {
        $this->get(route('pengelola.kamar.index'))
            ->assertRedirect(route('login'));
    }

    public function test_t03_penghuni_ditolak_403_saat_membuka_daftar_kamar(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('pengelola.kamar.index'))
            ->assertForbidden();
    }

    public function test_t04_tamu_diarahkan_ke_login_saat_membuka_form_tambah(): void
    {
        $this->get(route('pengelola.kamar.create'))
            ->assertRedirect(route('login'));
    }

    public function test_t05_penghuni_ditolak_403_saat_membuka_form_tambah(): void
    {
        $this->actingAs($this->penghuni())
            ->get(route('pengelola.kamar.create'))
            ->assertForbidden();
    }

    // --- B. Tambah ---

    public function test_t06_simpan_kamar_valid_dengan_tiga_tarif(): void
    {
        $response = $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid());

        $response->assertRedirect(route('pengelola.kamar.index'));

        $this->assertDatabaseCount('kamar', 1);
        $this->assertDatabaseHas('kamar', [
            'no_kamar' => '101',
            'tipe' => 'Ekonomi',
            'kapasitas' => 1,
            'status_kamar' => StatusKamar::Kosong->value,
        ]);
    }

    public function test_t07_simpan_kamar_hanya_tarif_bulanan_menyisakan_null_untuk_lainnya(): void
    {
        $payload = $this->payloadValid([
            'fasilitas' => null,
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => 1500000,
        ]);

        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $payload)
            ->assertRedirect(route('pengelola.kamar.index'));

        $kamar = Kamar::firstOrFail();
        $this->assertNull($kamar->harga_harian);
        $this->assertNull($kamar->harga_mingguan);
        $this->assertEquals('1500000.00', $kamar->harga_bulanan);
        $this->assertNull($kamar->fasilitas);
    }

    public function test_t08_semua_tarif_kosong_ditolak(): void
    {
        $payload = $this->payloadValid([
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => null,
        ]);

        $this->actingAs($this->pengelola())
            ->from(route('pengelola.kamar.create'))
            ->post(route('pengelola.kamar.store'), $payload)
            ->assertRedirect(route('pengelola.kamar.create'))
            ->assertSessionHasErrors('harga_bulanan');

        $this->assertDatabaseCount('kamar', 0);
    }

    public function test_t09_nomor_kamar_duplikat_ditolak(): void
    {
        $this->buatKamar(['no_kamar' => '101']);

        $this->actingAs($this->pengelola())
            ->from(route('pengelola.kamar.create'))
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['no_kamar' => '101']))
            ->assertSessionHasErrors('no_kamar');

        $this->assertDatabaseCount('kamar', 1);
    }

    public function test_t10_kapasitas_nol_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['kapasitas' => 0]))
            ->assertSessionHasErrors('kapasitas');
    }

    public function test_t11_kapasitas_negatif_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['kapasitas' => -1]))
            ->assertSessionHasErrors('kapasitas');
    }

    public function test_t12_tarif_nol_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['harga_bulanan' => 0]))
            ->assertSessionHasErrors('harga_bulanan');
    }

    public function test_t13_tarif_negatif_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['harga_bulanan' => -500]))
            ->assertSessionHasErrors('harga_bulanan');
    }

    public function test_t14_tarif_bukan_angka_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['harga_bulanan' => 'abc']))
            ->assertSessionHasErrors('harga_bulanan');
    }

    public function test_t15_nomor_kamar_kosong_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['no_kamar' => '']))
            ->assertSessionHasErrors('no_kamar');
    }

    public function test_t16_tipe_kosong_ditolak(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['tipe' => '']))
            ->assertSessionHasErrors('tipe');
    }

    public function test_t17_status_yang_dikirim_dari_request_diabaikan_saat_tambah(): void
    {
        $this->actingAs($this->pengelola())
            ->post(route('pengelola.kamar.store'), $this->payloadValid([
                'status_kamar' => StatusKamar::Terisi->value,
            ]))
            ->assertRedirect(route('pengelola.kamar.index'));

        $kamar = Kamar::firstOrFail();
        $this->assertSame(StatusKamar::Kosong, $kamar->status_kamar);
    }

    // --- C. Edit ---

    public function test_t18_pengelola_dapat_memperbarui_data_kamar(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101', 'tipe' => 'Ekonomi']);

        $this->actingAs($this->pengelola())
            ->put(route('pengelola.kamar.update', $kamar), $this->payloadValid([
                'no_kamar' => '102',
                'tipe' => 'Deluxe AC',
                'kapasitas' => 2,
            ]))
            ->assertRedirect(route('pengelola.kamar.index'));

        $kamar->refresh();
        $this->assertSame('102', $kamar->no_kamar);
        $this->assertSame('Deluxe AC', $kamar->tipe);
        $this->assertSame(2, $kamar->kapasitas);
    }

    public function test_t19_nomor_sama_pada_record_sendiri_diizinkan_saat_edit(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101', 'tipe' => 'Ekonomi']);

        $this->actingAs($this->pengelola())
            ->put(route('pengelola.kamar.update', $kamar), $this->payloadValid([
                'no_kamar' => '101',
                'tipe' => 'Standard Baru',
            ]))
            ->assertRedirect(route('pengelola.kamar.index'))
            ->assertSessionHasNoErrors();

        $this->assertSame('Standard Baru', $kamar->fresh()->tipe);
    }

    public function test_t20_nomor_yang_sudah_dipakai_kamar_lain_ditolak_saat_edit(): void
    {
        $this->buatKamar(['no_kamar' => '101']);
        $kamarB = $this->buatKamar(['no_kamar' => '102']);

        $this->actingAs($this->pengelola())
            ->put(route('pengelola.kamar.update', $kamarB), $this->payloadValid(['no_kamar' => '101']))
            ->assertSessionHasErrors('no_kamar');

        $this->assertSame('102', $kamarB->fresh()->no_kamar);
    }

    public function test_t21_status_yang_dikirim_dari_request_diabaikan_saat_edit(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);

        $this->actingAs($this->pengelola())
            ->put(route('pengelola.kamar.update', $kamar), $this->payloadValid([
                'no_kamar' => '101',
                'status_kamar' => StatusKamar::Terisi->value,
            ]))
            ->assertRedirect(route('pengelola.kamar.index'));

        $this->assertSame(StatusKamar::Kosong, $kamar->fresh()->status_kamar);
    }

    public function test_t22_edit_kamar_berstatus_terisi_mempertahankan_status_terisi(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101', 'tipe' => 'Ekonomi'], StatusKamar::Terisi);

        $this->actingAs($this->pengelola())
            ->put(route('pengelola.kamar.update', $kamar), $this->payloadValid([
                'no_kamar' => '101',
                'tipe' => 'Ekonomi Renovasi',
            ]))
            ->assertRedirect(route('pengelola.kamar.index'));

        $kamar->refresh();
        $this->assertSame('Ekonomi Renovasi', $kamar->tipe);
        $this->assertSame(StatusKamar::Terisi, $kamar->status_kamar);
    }

    // --- D. Hapus ---

    public function test_t23_kamar_berstatus_kosong_dapat_dihapus(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);

        $this->actingAs($this->pengelola())
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertRedirect(route('pengelola.kamar.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('kamar', ['id_kamar' => $kamar->getKey()]);
    }

    public function test_t24_kamar_berstatus_dipesan_ditolak_saat_dihapus(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Dipesan);

        $this->actingAs($this->pengelola())
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertRedirect(route('pengelola.kamar.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('kamar', ['id_kamar' => $kamar->getKey()]);
    }

    public function test_t25_kamar_berstatus_terisi_ditolak_saat_dihapus(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Terisi);

        $this->actingAs($this->pengelola())
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertRedirect(route('pengelola.kamar.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('kamar', ['id_kamar' => $kamar->getKey()]);
    }

    public function test_t37_kamar_kosong_dengan_riwayat_pemesanan_ditolak_saat_dihapus(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);
        $detail = $this->buatRiwayatPemesanan($kamar);

        $this->actingAs($this->pengelola())
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertRedirect(route('pengelola.kamar.index'))
            ->assertSessionHas('error', 'Kamar 101 memiliki riwayat pemesanan dan tidak dapat dihapus.');

        $this->assertDatabaseHas('kamar', ['id_kamar' => $kamar->id_kamar]);
        $this->assertDatabaseHas('detail_pemesanan', ['id_detail' => $detail->id_detail, 'id_kamar' => $kamar->id_kamar]);
        $this->assertDatabaseHas('pemesanan', ['id_pemesanan' => $detail->id_pemesanan]);
    }

    public function test_t38_daftar_dan_detail_menampilkan_alasan_kamar_dengan_riwayat_pemesanan(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);
        $this->buatRiwayatPemesanan($kamar);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('Memiliki riwayat pemesanan dan tidak dapat dihapus.')
            ->assertSee('disabled', false);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.show', $kamar))
            ->assertOk()
            ->assertSee('Memiliki riwayat pemesanan dan tidak dapat dihapus.')
            ->assertSee('disabled', false);
    }

    public function test_t39_tamu_diarahkan_ke_login_dan_penghuni_ditolak_403_saat_menghapus_kamar(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);

        $this->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertRedirect(route('login'));

        $this->actingAs($this->penghuni())
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertForbidden();

        $this->assertDatabaseHas('kamar', ['id_kamar' => $kamar->id_kamar]);
    }

    public function test_t40_menghapus_kamar_tidak_ada_mengembalikan_404(): void
    {
        $this->actingAs($this->pengelola())
            ->delete(route('pengelola.kamar.destroy', 999999))
            ->assertNotFound();
    }

    // --- E. Tampilan & Detail ---

    public function test_t27_daftar_menampilkan_semua_kamar(): void
    {
        $this->buatKamar(['no_kamar' => '101', 'tipe' => 'Standard']);
        $this->buatKamar(['no_kamar' => '202', 'tipe' => 'Deluxe']);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('101')
            ->assertSee('202');
    }

    public function test_t28_daftar_menampilkan_badge_untuk_ketiga_status(): void
    {
        $this->buatKamar(['no_kamar' => '101'], StatusKamar::Kosong);
        $this->buatKamar(['no_kamar' => '102'], StatusKamar::Dipesan);
        $this->buatKamar(['no_kamar' => '103'], StatusKamar::Terisi);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('badge-soft-sage')
            ->assertSee('badge-soft-beige')
            ->assertSee('bg-secondary-subtle text-secondary-emphasis')
            ->assertSee('Kosong')
            ->assertSee('Dipesan')
            ->assertSee('Terisi');
    }

    public function test_t29_tarif_null_tidak_ditampilkan_sebagai_rp0(): void
    {
        $kamar = $this->buatKamar([
            'no_kamar' => '101',
            'harga_harian' => null,
            'harga_mingguan' => null,
            'harga_bulanan' => 1500000,
        ]);

        $pengelola = $this->pengelola();

        $this->actingAs($pengelola)
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('1.500.000')
            ->assertDontSee('Rp0')
            ->assertDontSee('Rp 0')
            ->assertDontSee("Rp\u{00A0}0");

        $this->actingAs($pengelola)
            ->get(route('pengelola.kamar.show', $kamar))
            ->assertOk()
            ->assertSee('Tidak ditawarkan')
            ->assertDontSee('Rp0')
            ->assertDontSee("Rp\u{00A0}0");
    }

    public function test_t30_empty_state_ditampilkan_saat_belum_ada_kamar(): void
    {
        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.index'))
            ->assertOk()
            ->assertSee('Belum ada kamar.');
    }

    public function test_t31_pesan_validasi_bahasa_indonesia_tampil_di_halaman_form(): void
    {
        $this->actingAs($this->pengelola())
            ->from(route('pengelola.kamar.create'))
            ->followingRedirects()
            ->post(route('pengelola.kamar.store'), [])
            ->assertOk()
            ->assertSee('Nomor kamar wajib diisi.')
            ->assertSee('Tipe kamar wajib diisi.')
            ->assertSee('Isi minimal satu tarif sewa.');
    }

    public function test_t32_flash_sukses_tampil_setelah_menyimpan_kamar(): void
    {
        $this->actingAs($this->pengelola())
            ->followingRedirects()
            ->post(route('pengelola.kamar.store'), $this->payloadValid(['no_kamar' => '303']))
            ->assertOk()
            ->assertSee('alert-success')
            ->assertSee('Kamar 303 berhasil ditambahkan.');
    }

    public function test_t33_flash_error_tampil_setelah_gagal_menghapus_kamar_terisi(): void
    {
        $kamar = $this->buatKamar(['no_kamar' => '404'], StatusKamar::Terisi);

        $this->actingAs($this->pengelola())
            ->followingRedirects()
            ->delete(route('pengelola.kamar.destroy', $kamar))
            ->assertOk()
            ->assertSee('alert-danger')
            ->assertSee('Kamar berstatus Terisi tidak dapat dihapus.');
    }

    public function test_t36_pengelola_dapat_membuka_halaman_detail_kamar(): void
    {
        $kamar = $this->buatKamar([
            'no_kamar' => '205',
            'tipe' => 'VIP Balkon',
            'fasilitas' => 'AC, kamar mandi dalam, lemari',
            'kapasitas' => 2,
            'harga_harian' => 150000,
            'harga_mingguan' => null,
            'harga_bulanan' => 2200000,
        ]);

        $this->actingAs($this->pengelola())
            ->get(route('pengelola.kamar.show', $kamar))
            ->assertOk()
            ->assertSee('Kamar 205')
            ->assertSee('VIP Balkon')
            ->assertSee('AC, kamar mandi dalam, lemari')
            ->assertSee('2 orang')
            ->assertSee('150.000')
            ->assertSee('2.200.000')
            ->assertSee('Tidak ditawarkan');
    }
}
