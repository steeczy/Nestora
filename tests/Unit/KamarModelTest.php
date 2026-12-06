<?php

namespace Tests\Unit;

use App\Enums\StatusKamar;
use App\Models\Kamar;
use PHPUnit\Framework\TestCase;

/**
 * Pengujian unit enum StatusKamar dan aturan Model Kamar (T-34, T-35).
 */
class KamarModelTest extends TestCase
{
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
        $kosong = new Kamar();
        $kosong->status_kamar = StatusKamar::Kosong;
        $this->assertTrue($kosong->bolehDihapus());

        $dipesan = new Kamar();
        $dipesan->status_kamar = StatusKamar::Dipesan;
        $this->assertFalse($dipesan->bolehDihapus());

        $terisi = new Kamar();
        $terisi->status_kamar = StatusKamar::Terisi;
        $this->assertFalse($terisi->bolehDihapus());
    }

    public function test_model_kamar_menggunakan_id_kamar_dan_mengecualikan_status_dari_fillable(): void
    {
        $kamar = new Kamar();

        $this->assertSame('id_kamar', $kamar->getKeyName());
        $this->assertNotContains('status_kamar', $kamar->getFillable());
    }
}
