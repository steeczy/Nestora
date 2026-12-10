<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Services\PemesananService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pengujian unit/fitur untuk PemesananService (NST-004).
 */
class PemesananServiceTest extends TestCase
{
    use RefreshDatabase;

    private PemesananService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new PemesananService();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $atribut
     */
    private function buatKamar(array $atribut = [], StatusKamar $status = StatusKamar::Kosong): Kamar
    {
        $kamar = new Kamar(array_merge([
            'no_kamar' => '101',
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ], $atribut));

        $kamar->status_kamar = $status;
        $kamar->save();

        return $kamar;
    }

    private function buatDetailPemesanan(
        Kamar $kamar,
        StatusPemesanan $statusPemesanan,
        ?StatusSewa $statusSewa,
        string $checkin,
        string $checkout,
    ): Pemesanan {
        $pemesanan = new Pemesanan([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = $statusPemesanan;
        $pemesanan->total_harga = 1500000;
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan,
            'tgl_checkin' => $checkin,
            'tgl_checkout' => $checkout,
        ]);
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = 1500000;
        $detail->subtotal = 1500000;
        $detail->status_sewa = $statusSewa;
        $pemesanan->detail()->save($detail);

        return $pemesanan;
    }

    // --- Perhitungan durasi ---

    public function test_perhitungan_harian_tidak_menghitung_hari_checkout(): void
    {
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Harian, '2027-01-01', '2027-01-02'));
        $this->assertSame(5, $this->service->hitungJumlahPeriode(JenisSewa::Harian, '2027-01-10', '2027-01-15'));
    }

    public function test_perhitungan_mingguan_membulatkan_ke_atas(): void
    {
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Mingguan, '2027-01-01', '2027-01-02'));
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Mingguan, '2027-01-01', '2027-01-08'));
        $this->assertSame(2, $this->service->hitungJumlahPeriode(JenisSewa::Mingguan, '2027-01-01', '2027-01-09'));
        $this->assertSame(2, $this->service->hitungJumlahPeriode(JenisSewa::Mingguan, '2027-01-01', '2027-01-15'));
        $this->assertSame(3, $this->service->hitungJumlahPeriode(JenisSewa::Mingguan, '2027-01-01', '2027-01-16'));
    }

    public function test_perhitungan_bulanan_termasuk_kasus_akhir_bulan_dan_anchor_tetap(): void
    {
        // Kasus akhir bulan non-kabisat: 31 Jan -> 28 Feb = 1 bulan, -> 1 Mar = 2 bulan.
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-01-31', '2027-02-28'));
        $this->assertSame(2, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-01-31', '2027-03-01'));
        // Anchor tetap 31, sehingga 31 Jan -> 31 Mar masih terhitung 2 bulan (bukan 3).
        $this->assertSame(2, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-01-31', '2027-03-31'));
        $this->assertSame(3, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-01-31', '2027-04-01'));

        // Kasus tahun kabisat: 29 Feb 2024 -> 28 Feb 2025 = 12 bulan, -> 1 Mar 2025 = 13 bulan.
        $this->assertSame(12, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2024-02-29', '2025-02-28'));
        $this->assertSame(13, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2024-02-29', '2025-03-01'));

        // Tanggal normal & periode parsial dalam bulan yang sama.
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-05-10', '2027-05-20'));
        $this->assertSame(1, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-05-10', '2027-06-10'));
        $this->assertSame(2, $this->service->hitungJumlahPeriode(JenisSewa::Bulanan, '2027-05-10', '2027-06-11'));
    }

    // --- Harga & subtotal ---

    public function test_tarif_null_ditolak(): void
    {
        $kamar = $this->buatKamar([
            'harga_harian' => null,
            'harga_mingguan' => 500000,
            'harga_bulanan' => 1500000,
        ]);

        $this->expectException(DomainException::class);
        $this->service->ambilHargaSatuan($kamar, JenisSewa::Harian);
    }

    public function test_tarif_tidak_positif_dan_jenis_sewa_tidak_didukung_ditolak(): void
    {
        $kamar = $this->buatKamar(['harga_harian' => 0]);

        try {
            $this->service->ambilHargaSatuan($kamar, JenisSewa::Harian);
            $this->fail('Tarif nol seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('lebih dari nol', $e->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->service->hitungJumlahPeriode('tahunan', '2027-01-01', '2027-01-05');
    }

    public function test_tarif_positif_menghasilkan_snapshot_dan_subtotal_desimal_tepat(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');

        $kamar = $this->buatKamar([
            'harga_harian' => 125000.55,
            'harga_mingguan' => null,
            'harga_bulanan' => 1500000,
        ]);

        $rincian = $this->service->hitungRincianSewa($kamar, 'harian', '2026-12-10', '2026-12-13');

        $this->assertSame(JenisSewa::Harian, $rincian['jenis_sewa']);
        $this->assertSame(3, $rincian['jumlah_periode']);
        $this->assertSame('125000.55', $rincian['harga_satuan']);
        $this->assertSame('375001.65', $rincian['subtotal']);
        $this->assertSame('500001.65', $this->service->hitungTotal([$rincian['subtotal'], '125000.00']));
    }

    public function test_aritmetika_uang_tidak_menggunakan_float(): void
    {
        $this->assertTrue(extension_loaded('bcmath'), 'Extension bcmath wajib tersedia untuk perhitungan uang.');

        // 0.1 + 0.2 pada float menghasilkan 0.30000000000000004.
        $this->assertSame('0.30', $this->service->hitungTotal(['0.10', '0.20']));
        $this->assertSame('0.02', $this->service->hitungSubtotal('0.01', 2));
        $this->assertSame('9999999999.99', $this->service->hitungSubtotal('9999999999.99', 1));
    }

    public function test_tarif_dari_model_yang_belum_di_refresh_tetap_akurat(): void
    {
        // Model baru menyimpan nilai apa adanya (int/float) sebelum di-refresh,
        // sehingga konversi nominal tidak boleh bergantung pada cast decimal saja.
        $kamar = new Kamar([
            'no_kamar' => '777',
            'tipe' => 'Uji',
            'kapasitas' => 1,
            'harga_harian' => 125000.55,
            'harga_bulanan' => 1500000,
        ]);

        $this->assertSame('125000.55', $this->service->ambilHargaSatuan($kamar, JenisSewa::Harian));
        $this->assertSame('1500000.00', $this->service->ambilHargaSatuan($kamar, JenisSewa::Bulanan));
    }

    // --- Validasi tanggal ---

    public function test_tanggal_tidak_valid_ditolak(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar();

        // Check-in sebelum hari ini (Asia/Jakarta).
        try {
            $this->service->hitungRincianSewa($kamar, JenisSewa::Harian, '2026-12-07', '2026-12-09');
            $this->fail('Check-in lampau seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sebelum hari ini', $e->getMessage());
        }

        // Check-out sama dengan check-in.
        try {
            $this->service->hitungRincianSewa($kamar, JenisSewa::Harian, '2026-12-10', '2026-12-10');
            $this->fail('Check-out sama dengan check-in seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('lebih besar', $e->getMessage());
        }

        // Check-out sebelum check-in.
        try {
            $this->service->hitungRincianSewa($kamar, JenisSewa::Harian, '2026-12-12', '2026-12-10');
            $this->fail('Check-out sebelum check-in seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('lebih besar', $e->getMessage());
        }

        // Tanggal kalender tidak valid (rollover 30 Feb).
        try {
            $this->service->hitungJumlahPeriode(JenisSewa::Harian, '2027-02-30', '2027-03-02');
            $this->fail('Tanggal 30 Februari seharusnya ditolak.');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Format tanggal', $e->getMessage());
        }

        // Melebihi batas smallint unsigned.
        $this->expectException(DomainException::class);
        $this->service->hitungJumlahPeriode(JenisSewa::Harian, '2026-12-08', '2210-01-01');
    }

    // --- Ketersediaan & overlap ---

    public function test_kamar_berstatus_terisi_ditolak(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Terisi);

        $this->assertFalse($this->service->kamarTersediaUntukRentang($kamar, '2026-12-10', '2026-12-15'));

        $this->expectException(DomainException::class);
        $this->service->pastikanKamarTersedia($kamar, '2026-12-10', '2026-12-15');
    }

    public function test_kamar_terisi_tetap_ditolak_untuk_tanggal_jauh_di_masa_depan(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Terisi);

        // Tidak ada detail_pemesanan sama sekali: penolakan murni karena status kamar.
        $this->assertSame(0, $kamar->detailPemesanan()->count());

        // Status Terisi menang atas jadwal: tanggal jauh di masa depan pun ditolak
        // sampai proses check-out mengubah status kamar.
        $this->assertFalse($this->service->kamarTersediaUntukRentang($kamar, '2027-06-01', '2027-06-10'));

        $this->expectException(DomainException::class);
        $this->service->pastikanKamarTersedia($kamar, '2027-06-01', '2027-06-10');
    }

    public function test_overlap_dengan_pemesanan_menunggu_ditolak_meskipun_kamar_kosong(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Kosong);

        $this->buatDetailPemesanan($kamar, StatusPemesanan::Menunggu, null, '2026-12-10', '2026-12-20');

        $this->assertFalse($this->service->kamarTersediaUntukRentang($kamar, '2026-12-15', '2026-12-25'));
        $this->assertFalse($this->service->kamarTersediaUntukRentang($kamar, '2026-12-09', '2026-12-11'));
    }

    public function test_overlap_dengan_pemesanan_disetujui_ditolak(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Dipesan);

        $this->buatDetailPemesanan($kamar, StatusPemesanan::Disetujui, StatusSewa::Dipesan, '2026-12-10', '2026-12-20');

        $this->assertFalse($this->service->kamarTersediaUntukRentang($kamar, '2026-12-12', '2026-12-18'));
    }

    public function test_pemesanan_ditolak_tidak_menyebabkan_bentrok(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Kosong);

        $this->buatDetailPemesanan($kamar, StatusPemesanan::Ditolak, null, '2026-12-10', '2026-12-20');

        $this->assertTrue($this->service->kamarTersediaUntukRentang($kamar, '2026-12-10', '2026-12-20'));
    }

    public function test_status_sewa_selesai_tidak_menyebabkan_bentrok(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Kosong);

        $this->buatDetailPemesanan($kamar, StatusPemesanan::Disetujui, StatusSewa::Selesai, '2026-12-10', '2026-12-20');

        $this->assertTrue($this->service->kamarTersediaUntukRentang($kamar, '2026-12-10', '2026-12-20'));
    }

    public function test_tanggal_tidak_tumpang_tindih_pada_kamar_dipesan_dapat_digunakan(): void
    {
        CarbonImmutable::setTestNow('2026-12-08 10:00:00 Asia/Jakarta');
        $kamar = $this->buatKamar([], StatusKamar::Dipesan);

        $pemesanan = $this->buatDetailPemesanan($kamar, StatusPemesanan::Disetujui, StatusSewa::Dipesan, '2026-12-10', '2026-12-20');

        // Tepat pada hari check-out (20 Des) dan sebelumnya (8-10 Des) tidak bentrok.
        $this->assertTrue($this->service->kamarTersediaUntukRentang($kamar, '2026-12-20', '2026-12-25'));
        $this->assertTrue($this->service->kamarTersediaUntukRentang($kamar, '2026-12-08', '2026-12-10'));

        // Pengecualian id_pemesanan sendiri mengizinkan validasi ulang saat persetujuan.
        $this->assertTrue($this->service->kamarTersediaUntukRentang($kamar, '2026-12-10', '2026-12-20', $pemesanan->getKey()));
    }
}
