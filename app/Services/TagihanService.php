<?php

namespace App\Services;

use App\Enums\JenisSewa;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Enums\StatusTagihan;
use App\Models\DetailPemesanan;
use App\Models\Tagihan;
use App\Support\Nominal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pembuatan tagihan sewa untuk periode yang sedang berjalan (NST-008).
 *
 * Seluruh kalender memakai zona Asia/Jakarta dan seluruh perhitungan nominal
 * memakai bcmath tanpa aritmetika floating-point.
 */
class TagihanService
{
    public const HARI_JATUH_TEMPO = 7;

    public function __construct(private readonly NotifikasiService $notifikasiService) {}

    /**
     * Buat tagihan untuk seluruh masa sewa Aktif yang berada pada periode berjalan.
     *
     * @return array{dibuat: int, dilewati: int}
     */
    public function buatTagihanPeriodeIni(?CarbonImmutable $tanggalAcuan = null): array
    {
        $hariIni = $this->normalisasiTanggal($tanggalAcuan);

        $daftarId = DetailPemesanan::query()
            ->where('status_sewa', StatusSewa::Aktif)
            ->whereHas('pemesanan', fn (Builder $query) => $query->where('status_pemesanan', StatusPemesanan::Disetujui))
            ->orderBy('id_detail')
            ->pluck('id_detail');

        $dibuat = 0;
        $dilewati = 0;

        foreach ($daftarId as $idDetail) {
            $hasil = $this->prosesSatuDetail((int) $idDetail, $hariIni);

            if ($hasil === 'dibuat') {
                $dibuat++;
            } elseif ($hasil === 'dilewati') {
                $dilewati++;
            }
        }

        return [
            'dibuat' => $dibuat,
            'dilewati' => $dilewati,
        ];
    }

    /**
     * Buat tagihan periode berjalan untuk satu detail pemesanan.
     *
     * @return string|null 'dibuat', 'dilewati', atau null bila tidak memenuhi syarat
     */
    public function buatTagihanUntukDetail(DetailPemesanan $detail, ?CarbonImmutable $tanggalAcuan = null): ?string
    {
        return $this->prosesSatuDetail((int) $detail->getKey(), $this->normalisasiTanggal($tanggalAcuan));
    }

    private function normalisasiTanggal(?CarbonImmutable $tanggalAcuan): CarbonImmutable
    {
        return ($tanggalAcuan ?? CarbonImmutable::now(PemesananService::ZONA_WAKTU))
            ->setTimezone(PemesananService::ZONA_WAKTU)
            ->startOfDay();
    }

    /**
     * Hitung tanggal awal periode berjalan untuk satu detail pemesanan,
     * atau null jika tanggal acuan berada di luar masa sewa [tgl_checkin, tgl_checkout).
     */
    public function hitungPeriodeBerjalan(DetailPemesanan $detail, CarbonImmutable $hariIni): ?CarbonImmutable
    {
        $tglCheckin = $this->awalHari($detail->tgl_checkin);
        $tglCheckout = $this->awalHari($detail->tgl_checkout);

        // Hari check-out tidak dihitung sebagai hari sewa; di luar rentang tidak ditagihkan.
        if ($hariIni->lt($tglCheckin) || $hariIni->gte($tglCheckout)) {
            return null;
        }

        return match ($detail->jenis_sewa) {
            JenisSewa::Harian => $hariIni,
            JenisSewa::Mingguan => $tglCheckin->addDays(
                intdiv((int) $tglCheckin->diffInDays($hariIni), 7) * 7
            ),
            JenisSewa::Bulanan => $this->periodeBulanan($tglCheckin, $hariIni),
        };
    }

    private function prosesSatuDetail(int $idDetail, CarbonImmutable $hariIni): ?string
    {
        try {
            return DB::transaction(function () use ($idDetail, $hariIni): ?string {
                $terkunci = DetailPemesanan::query()
                    ->with('pemesanan')
                    ->whereKey($idDetail)
                    ->lockForUpdate()
                    ->first();

                if ($terkunci === null
                    || $terkunci->status_sewa !== StatusSewa::Aktif
                    || $terkunci->pemesanan?->status_pemesanan !== StatusPemesanan::Disetujui) {
                    return null;
                }

                $periode = $this->hitungPeriodeBerjalan($terkunci, $hariIni);

                if ($periode === null) {
                    return null;
                }

                $sudahAda = Tagihan::query()
                    ->where('id_detail', $terkunci->getKey())
                    ->whereDate('periode_tagihan', $periode->toDateString())
                    ->exists();

                if ($sudahAda) {
                    return 'dilewati';
                }

                $nominal = Nominal::parse($terkunci->harga_satuan, 'harga satuan');

                $tagihan = Tagihan::query()->create([
                    'id_detail' => $terkunci->getKey(),
                    'tgl_tagihan' => $hariIni->toDateString(),
                    'periode_tagihan' => $periode->toDateString(),
                    'nominal_tagihan' => $nominal,
                    'jatuh_tempo' => $hariIni->addDays(self::HARI_JATUH_TEMPO)->toDateString(),
                    'status_tagihan' => StatusTagihan::BelumDibayar,
                ]);

                $this->notifikasiService->kirimTagihanDibuat($tagihan);

                return 'dibuat';
            });
        } catch (UniqueConstraintViolationException) {
            // Perlindungan terakhir jika dua permintaan bersamaan membuat tagihan
            // untuk detail dan periode yang sama.
            return 'dilewati';
        }
    }

    private function periodeBulanan(CarbonImmutable $tglCheckin, CarbonImmutable $hariIni): CarbonImmutable
    {
        $selisihBulan = (($hariIni->year - $tglCheckin->year) * 12) + ($hariIni->month - $tglCheckin->month);
        $periodeKe = max(0, $selisihBulan);

        if ($this->tanggalUlangBulan($tglCheckin, $periodeKe)->gt($hariIni)) {
            $periodeKe--;
        }

        return $this->tanggalUlangBulan($tglCheckin, $periodeKe);
    }

    /**
     * Tanggal anniversary check-in dengan penyesuaian akhir bulan yang sama
     * seperti PemesananService.
     */
    private function tanggalUlangBulan(CarbonImmutable $anchorCheckin, int $tambahBulan): CarbonImmutable
    {
        $awalBulanTujuan = $anchorCheckin->startOfMonth()->addMonths($tambahBulan);
        $hariTujuan = min($anchorCheckin->day, $awalBulanTujuan->daysInMonth);

        return $awalBulanTujuan->setDay($hariTujuan);
    }

    private function awalHari(\DateTimeInterface $tanggal): CarbonImmutable
    {
        return CarbonImmutable::parse($tanggal->format('Y-m-d'), PemesananService::ZONA_WAKTU)->startOfDay();
    }
}
