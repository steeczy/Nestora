<?php

namespace App\Services;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Support\Nominal;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Pencatatan pembayaran tunai tagihan sewa (NST-009).
 *
 * Satu tagihan dapat dibayar bertahap. Sisa dihitung ulang dari SUM
 * jumlah_bayar berstatus Berhasil di dalam transaksi yang sama dengan row lock
 * pada baris tagihan, sehingga dua pencatatan bersamaan tidak dapat melewati
 * nominal tagihan.
 */
class PembayaranService
{
    public function __construct(
        private readonly StatusTagihanService $statusTagihanService,
        private readonly NotifikasiService $notifikasiService,
        private readonly PembayaranOnlineService $pembayaranOnlineService,
    ) {}

    /**
     * Catat satu pembayaran tunai untuk tagihan.
     *
     * @return array{pembayaran: Pembayaran, tagihan: Tagihan, sisa: string}
     */
    public function catatTunai(Tagihan $tagihan, string $tglBayar, mixed $jumlah): array
    {
        $jumlahNominal = Nominal::parse($jumlah, 'pembayaran');
        $tanggal = $this->parseTanggal($tglBayar);

        return DB::transaction(function () use ($tagihan, $tanggal, $jumlahNominal): array {
            $terkunci = Tagihan::query()
                ->whereKey($tagihan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $sudahDibayar = $terkunci->totalDibayar();
            $nominal = (string) $terkunci->nominal_tagihan;

            if (bccomp($sudahDibayar, $nominal, 2) >= 0) {
                throw new DomainException('Tagihan ini sudah lunas dan tidak dapat dibayar lagi.');
            }

            $sisa = bcsub($nominal, $sudahDibayar, 2);

            $this->pembayaranOnlineService->pastikanTanpaTransaksiOnlineAktif($terkunci);

            if (bccomp($jumlahNominal, $sisa, 2) > 0) {
                throw new DomainException("Nominal pembayaran melebihi sisa tagihan ({$sisa}).");
            }

            $pembayaran = Pembayaran::query()->create([
                'id_tagihan' => $terkunci->getKey(),
                'tgl_bayar' => $tanggal->toDateString(),
                'jumlah_bayar' => $jumlahNominal,
                'metode' => MetodePembayaran::Tunai,
                'bukti_bayar' => null,
                'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
                'order_id' => null,
            ]);

            $totalBaru = bcadd($sudahDibayar, $jumlahNominal, 2);
            $sisaBaru = bcsub($sisa, $jumlahNominal, 2);
            $lunas = bccomp($sisaBaru, '0.00', 2) <= 0;

            // Hitung ulang via satu sumber aturan NST-011 agar tagihan terlambat
            // tetap berstatus Terlambat di database setelah pembayaran parsial.
            $terkunci->status_tagihan = $this->statusTagihanService->tentukanStatus($terkunci, $totalBaru);
            $terkunci->save();

            $this->notifikasiService->kirimPembayaranTunaiDiterima(
                $terkunci,
                $jumlahNominal,
                $lunas ? '0.00' : $sisaBaru,
            );

            return [
                'pembayaran' => $pembayaran,
                'tagihan' => $terkunci,
                'sisa' => $lunas ? '0.00' : $sisaBaru,
            ];
        });
    }

    private function parseTanggal(string $nilai): CarbonImmutable
    {
        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', trim($nilai), PemesananService::ZONA_WAKTU);

        if ($tanggal === false) {
            throw new DomainException('Tanggal pembayaran tidak valid.');
        }

        return $tanggal->startOfDay();
    }
}
