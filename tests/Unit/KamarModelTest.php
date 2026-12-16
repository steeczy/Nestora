<?php

namespace Tests\Unit;

use App\Enums\StatusKamar;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian unit enum StatusKamar dan aturan Model Kamar (T-34, T-35).
 */
class KamarModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_t34_status_kamar_mengembalikan_label_dan_kelas_badge_yang_benar(): void
    {
        $this->assertSame('Kosong', StatusKamar::Kosong->label());
        $this->assertSame('badge-soft-sage', StatusKamar::Kosong->badgeClass());

        $this->assertSame('Dipesan', StatusKamar::Dipesan->label());
        $this->assertSame('badge-soft-beige', StatusKamar::Dipesan->badgeClass());

        $this->assertSame('Terisi', StatusKamar::Terisi->label());
        $this->assertSame('bg-secondary-subtle text-secondary-emphasis', StatusKamar::Terisi->badgeClass());
    }

    public function test_t35_boleh_dihapus_hanya_bernilai_true_untuk_status_kosong(): void
    {
        $kosong = new Kamar;
        $kosong->status_kamar = StatusKamar::Kosong;
        $this->assertTrue($kosong->bolehDihapus());

        $dipesan = new Kamar;
        $dipesan->status_kamar = StatusKamar::Dipesan;
        $this->assertFalse($dipesan->bolehDihapus());

        $terisi = new Kamar;
        $terisi->status_kamar = StatusKamar::Terisi;
        $this->assertFalse($terisi->bolehDihapus());
    }

    public function test_model_kamar_menggunakan_id_kamar_dan_mengecualikan_status_dari_fillable(): void
    {
        $kamar = new Kamar;

        $this->assertSame('id_kamar', $kamar->getKeyName());
        $this->assertNotContains('status_kamar', $kamar->getFillable());
    }

    public function test_model_tersimpan_kosong_tanpa_riwayat_boleh_dihapus_dan_tanpa_alasan(): void
    {
        $kamar = new Kamar(['no_kamar' => '101', 'tipe' => 'Standard', 'kapasitas' => 1]);
        $kamar->status_kamar = StatusKamar::Kosong;
        $kamar->save();

        $this->assertNull($kamar->alasanTidakDapatDihapus());
        $this->assertTrue($kamar->bolehDihapus());
    }

    public function test_model_tersimpan_kosong_dengan_riwayat_pemesanan_tidak_boleh_dihapus(): void
    {
        $kamar = new Kamar(['no_kamar' => '102', 'tipe' => 'Standard', 'kapasitas' => 1]);
        $kamar->status_kamar = StatusKamar::Kosong;
        $kamar->save();

        $pemesanan = new Pemesanan;
        $pemesanan->nama_pemesan = 'Budi';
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

        $this->assertSame('Memiliki riwayat pemesanan dan tidak dapat dihapus.', $kamar->alasanTidakDapatDihapus());
        $this->assertFalse($kamar->bolehDihapus());

        $denganExists = Kamar::query()->withExists('detailPemesanan')->findOrFail($kamar->id_kamar);
        $this->assertFalse($denganExists->bolehDihapus());
    }

    public function test_model_tersimpan_dipesan_dan_terisi_tidak_boleh_dihapus(): void
    {
        foreach ([[StatusKamar::Dipesan, 'Dipesan'], [StatusKamar::Terisi, 'Terisi']] as [$status, $label]) {
            $kamar = new Kamar(['no_kamar' => "10{$status->value}", 'tipe' => 'Standard', 'kapasitas' => 1]);
            $kamar->status_kamar = $status;
            $kamar->save();

            $this->assertSame("Kamar berstatus {$label} tidak dapat dihapus.", $kamar->alasanTidakDapatDihapus());
            $this->assertFalse($kamar->bolehDihapus());
        }
    }
}
