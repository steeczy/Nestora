<?php

namespace App\Services;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Perhitungan durasi, tarif, subtotal, dan ketersediaan kamar (NST-004).
 *
 * Seluruh aritmetika tanggal berpatokan pada kalender Asia/Jakarta tanpa
 * mengubah timezone global aplikasi, dan perhitungan uang memakai bcmath
 * agar terhindar dari kesalahan pembulatan floating-point.
 */
class PemesananService
{
    public const ZONA_WAKTU = 'Asia/Jakarta';

    /**
     * Batas maksimum kolom smallint unsigned pada detail_pemesanan.jumlah_periode.
     */
    public const MAKS_PERIODE = 65535;

    /**
     * Hitung rincian sewa lengkap (durasi, snapshot tarif, subtotal) untuk satu kamar.
     *
     * @return array{
     *     jenis_sewa: JenisSewa,
     *     tgl_checkin: CarbonImmutable,
     *     tgl_checkout: CarbonImmutable,
     *     jumlah_periode: int,
     *     harga_satuan: string,
     *     subtotal: string,
     * }
     */
    public function hitungRincianSewa(
        Kamar $kamar,
        JenisSewa|string $jenisSewa,
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
    ): array {
        $jenis = $this->normalisasiJenisSewa($jenisSewa);
        [$tglCheckin, $tglCheckout] = $this->normalisasiDanValidasiRentangTanggal($checkin, $checkout);

        $jumlahPeriode = $this->hitungJumlahPeriode($jenis, $tglCheckin, $tglCheckout);
        $hargaSatuan = $this->ambilHargaSatuan($kamar, $jenis);
        $subtotal = $this->hitungSubtotal($hargaSatuan, $jumlahPeriode);

        return [
            'jenis_sewa' => $jenis,
            'tgl_checkin' => $tglCheckin,
            'tgl_checkout' => $tglCheckout,
            'jumlah_periode' => $jumlahPeriode,
            'harga_satuan' => $hargaSatuan,
            'subtotal' => $subtotal,
        ];
    }

    /**
     * Hitung jumlah periode sewa sesuai aturan bisnis (check-out tidak dihitung).
     */
    public function hitungJumlahPeriode(
        JenisSewa|string $jenisSewa,
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
    ): int {
        $jenis = $this->normalisasiJenisSewa($jenisSewa);
        [$tglCheckin, $tglCheckout] = $this->normalisasiRentangTanggal($checkin, $checkout);

        $jumlahPeriode = match ($jenis) {
            JenisSewa::Harian => (int) $tglCheckin->diffInDays($tglCheckout),
            JenisSewa::Mingguan => intdiv((int) $tglCheckin->diffInDays($tglCheckout) + 6, 7),
            JenisSewa::Bulanan => $this->hitungPeriodeBulanan($tglCheckin, $tglCheckout),
        };

        if ($jumlahPeriode < 1) {
            throw new DomainException('Jumlah periode sewa minimal 1.');
        }

        if ($jumlahPeriode > self::MAKS_PERIODE) {
            throw new DomainException('Jumlah periode sewa melebihi batas maksimum sistem ('.self::MAKS_PERIODE.').');
        }

        return $jumlahPeriode;
    }

    /**
     * Ambil tarif kamar untuk jenis sewa terpilih sebagai string desimal 2 angka.
     */
    public function ambilHargaSatuan(Kamar $kamar, JenisSewa|string $jenisSewa): string
    {
        $jenis = $this->normalisasiJenisSewa($jenisSewa);
        $kolom = $jenis->kolomTarif();
        $nilai = $kamar->{$kolom};

        if ($nilai === null) {
            throw new DomainException("Tarif {$jenis->label()} tidak tersedia untuk kamar {$kamar->no_kamar}.");
        }

        $tarif = $this->nominalDuaDesimal($nilai);

        if (bccomp($tarif, '0.00', 2) <= 0) {
            throw new DomainException("Tarif {$jenis->label()} untuk kamar {$kamar->no_kamar} harus lebih dari nol.");
        }

        return $tarif;
    }

    /**
     * Ubah nilai nominal menjadi string desimal 2 angka tanpa aritmetika float.
     *
     * Cast decimal:2 pada model sudah mengembalikan string; float hanya
     * diterima untuk model yang belum di-refresh (nilainya berasal dari kolom
     * decimal(12,2), maksimum 12 angka penting sehingga aman di-cast ke string).
     */
    private function nominalDuaDesimal(mixed $nilai): string
    {
        if (! is_string($nilai) && ! is_int($nilai) && ! is_float($nilai)) {
            throw new DomainException('Nilai tarif tidak dapat dibaca sebagai nominal.');
        }

        $teks = trim((string) $nilai);

        if (preg_match('/^-?\d+(\.\d+)?$/', $teks) !== 1) {
            throw new DomainException('Nilai tarif bukan nominal yang valid.');
        }

        return bcadd($teks, '0', 2);
    }

    /**
     * Hitung subtotal satu detail pemesanan menggunakan aritmetika desimal aman.
     */
    public function hitungSubtotal(string $hargaSatuan, int $jumlahPeriode): string
    {
        if ($jumlahPeriode < 1 || $jumlahPeriode > self::MAKS_PERIODE) {
            throw new DomainException('Jumlah periode sewa tidak valid.');
        }

        if (bccomp($hargaSatuan, '0.00', 2) <= 0) {
            throw new DomainException('Harga satuan harus lebih dari nol.');
        }

        return bcmul($hargaSatuan, (string) $jumlahPeriode, 2);
    }

    /**
     * Jumlahkan seluruh subtotal detail pemesanan tanpa risiko floating-point.
     *
     * @param  iterable<int, string>  $subtotals
     */
    public function hitungTotal(iterable $subtotals): string
    {
        $total = '0.00';

        foreach ($subtotals as $subtotal) {
            $total = bcadd($total, $subtotal, 2);
        }

        return $total;
    }

    /**
     * Pastikan kamar memenuhi syarat status dan tidak bertabrakan jadwalnya.
     *
     * Status Kosong maupun Dipesan tetap diperiksa terhadap jadwal
     * detail_pemesanan (karena pemesanan Menunggu belum mengubah status_kamar,
     * dan kamar Dipesan boleh dipesan pada rentang tanggal yang tidak bentrok).
     * Status Terisi ditolak karena kamar sedang ditempati.
     */
    public function pastikanKamarTersedia(
        Kamar $kamar,
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
        ?int $excludePemesananId = null,
    ): void {
        [$tglCheckin, $tglCheckout] = $this->normalisasiDanValidasiRentangTanggal($checkin, $checkout);

        if ($kamar->status_kamar === StatusKamar::Terisi) {
            throw new DomainException("Kamar {$kamar->no_kamar} sedang terisi dan tidak tersedia untuk dipesan.");
        }

        if (! in_array($kamar->status_kamar, [StatusKamar::Kosong, StatusKamar::Dipesan], true)) {
            throw new DomainException("Status kamar {$kamar->no_kamar} tidak valid untuk pemesanan.");
        }

        $bentrok = $this->cariDetailBentrok($kamar, $tglCheckin, $tglCheckout, $excludePemesananId);

        if ($bentrok !== null) {
            throw new DomainException(
                "Kamar {$kamar->no_kamar} sudah dipesan pada rentang tanggal {$tglCheckin->toDateString()} s/d {$tglCheckout->toDateString()}."
            );
        }
    }

    /**
     * Versi boolean dari pastikanKamarTersedia().
     */
    public function kamarTersediaUntukRentang(
        Kamar $kamar,
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
        ?int $excludePemesananId = null,
    ): bool {
        try {
            $this->pastikanKamarTersedia($kamar, $checkin, $checkout, $excludePemesananId);

            return true;
        } catch (DomainException) {
            return false;
        }
    }

    /**
     * Cari satu detail pemesanan yang tumpang tindih dengan rentang tanggal baru.
     *
     * Kondisi overlap:
     * tgl_checkin_baru < tgl_checkout_lama DAN tgl_checkout_baru > tgl_checkin_lama.
     *
     * Pemesanan Menunggu dan pemesanan Disetujui (selama status_sewa != Selesai)
     * memblokir tanggal; Ditolak maupun status_sewa Selesai tidak memblokir.
     */
    public function cariDetailBentrok(
        Kamar $kamar,
        CarbonImmutable $checkin,
        CarbonImmutable $checkout,
        ?int $excludePemesananId = null,
    ): ?DetailPemesanan {
        $query = DetailPemesanan::query()
            ->where('id_kamar', $kamar->getKey())
            ->whereDate('tgl_checkin', '<', $checkout->toDateString())
            ->whereDate('tgl_checkout', '>', $checkin->toDateString())
            ->whereHas('pemesanan', function (Builder $pemesananQuery): void {
                $pemesananQuery->whereIn('status_pemesanan', [
                    StatusPemesanan::Menunggu->value,
                    StatusPemesanan::Disetujui->value,
                ]);
            })
            ->where(function (Builder $detailQuery): void {
                // Jika pemesanan Disetujui sudah memiliki status_sewa = Selesai,
                // rentang tanggal tidak lagi diblokir. Untuk Menunggu (status_sewa NULL)
                // atau Disetujui yang masih Dipesan/Aktif, tetap memblokir.
                $detailQuery->whereNull('status_sewa')
                    ->orWhere('status_sewa', '!=', StatusSewa::Selesai->value);
            });

        if ($excludePemesananId !== null) {
            $query->where('id_pemesanan', '!=', $excludePemesananId);
        }

        return $query->first();
    }

    /**
     * Hitung periode bulanan berdasarkan tanggal ulang bulan check-in awal.
     *
     * Jika tanggal check-in awal tidak tersedia pada bulan tujuan (mis. 31 pada
     * Februari), gunakan hari terakhir bulan tersebut. Periode parsial yang
     * melewati ulang bulan terakhir dibulatkan ke atas.
     */
    private function hitungPeriodeBulanan(CarbonImmutable $checkin, CarbonImmutable $checkout): int
    {
        $selisihBulan = (($checkout->year - $checkin->year) * 12) + ($checkout->month - $checkin->month);

        if ($selisihBulan <= 0) {
            return 1;
        }

        $ulangBulan = $this->tanggalUlangBulan($checkin, $selisihBulan);

        return $checkout->lte($ulangBulan) ? $selisihBulan : $selisihBulan + 1;
    }

    private function tanggalUlangBulan(CarbonImmutable $anchorCheckin, int $tambahBulan): CarbonImmutable
    {
        $awalBulanTujuan = $anchorCheckin->startOfMonth()->addMonths($tambahBulan);
        $hariTujuan = min($anchorCheckin->day, $awalBulanTujuan->daysInMonth);

        return $awalBulanTujuan->setDay($hariTujuan);
    }

    private function normalisasiJenisSewa(JenisSewa|string $jenisSewa): JenisSewa
    {
        if ($jenisSewa instanceof JenisSewa) {
            return $jenisSewa;
        }

        $enum = JenisSewa::tryFrom($jenisSewa);

        if ($enum === null) {
            throw new DomainException("Jenis sewa '{$jenisSewa}' tidak didukung.");
        }

        return $enum;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function normalisasiRentangTanggal(
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
    ): array {
        $tglCheckin = $this->parseTanggal($checkin, 'check-in');
        $tglCheckout = $this->parseTanggal($checkout, 'check-out');

        if ($tglCheckout->lte($tglCheckin)) {
            throw new DomainException('Tanggal check-out harus lebih besar daripada tanggal check-in.');
        }

        return [$tglCheckin, $tglCheckout];
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function normalisasiDanValidasiRentangTanggal(
        CarbonInterface|string $checkin,
        CarbonInterface|string $checkout,
    ): array {
        [$tglCheckin, $tglCheckout] = $this->normalisasiRentangTanggal($checkin, $checkout);

        $hariIni = CarbonImmutable::now(self::ZONA_WAKTU)->startOfDay();

        if ($tglCheckin->lt($hariIni)) {
            throw new DomainException('Tanggal check-in tidak boleh sebelum hari ini.');
        }

        return [$tglCheckin, $tglCheckout];
    }

    private function parseTanggal(CarbonInterface|string $nilai, string $label): CarbonImmutable
    {
        if ($nilai instanceof CarbonInterface) {
            return CarbonImmutable::createFromFormat(
                '!Y-m-d',
                $nilai->toDateString(),
                self::ZONA_WAKTU
            );
        }

        $teks = trim($nilai);
        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', $teks, self::ZONA_WAKTU);

        if ($tanggal === false || $tanggal->format('Y-m-d') !== $teks) {
            throw new DomainException("Format tanggal {$label} tidak valid.");
        }

        return $tanggal;
    }
}
