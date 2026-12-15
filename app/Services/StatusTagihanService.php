<?php

namespace App\Services;

use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Tagihan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Satu sumber logika penentuan dan pembaruan status tagihan (NST-011).
 *
 * Dipakai oleh PembayaranService dan command terjadwal agar aturan Lunas,
 * Terlambat, dan Belum Dibayar selalu konsisten. Seluruh pembandingan tanggal
 * memakai zona Asia/Jakarta dan nominal memakai bcmath.
 */
class StatusTagihanService
{
    /**
     * Periksa seluruh tagihan secara bertahap dan perbarui hanya yang berubah.
     *
     * @return array{diperiksa: int, diperbarui: int}
     */
    public function perbaruiSemua(?CarbonImmutable $tanggalAcuan = null): array
    {
        $hariIni = $this->hariIni($tanggalAcuan);
        $diperiksa = 0;
        $diperbarui = 0;

        Tagihan::query()
            ->select('id_tagihan')
            ->orderBy('id_tagihan')
            ->chunkById(100, function ($potongan) use (&$diperiksa, &$diperbarui, $hariIni): void {
                foreach ($potongan as $baris) {
                    $diperiksa++;

                    if ($this->sinkronkanSatu((int) $baris->id_tagihan, $hariIni)) {
                        $diperbarui++;
                    }
                }
            }, 'id_tagihan');

        return [
            'diperiksa' => $diperiksa,
            'diperbarui' => $diperbarui,
        ];
    }

    /**
     * Hitung status tagihan berdasarkan total pembayaran berhasil dan jatuh tempo.
     */
    public function tentukanStatus(
        Tagihan $tagihan,
        string $totalDibayarBerhasil,
        ?CarbonImmutable $tanggalAcuan = null,
    ): StatusTagihan {
        if (bccomp($totalDibayarBerhasil, (string) $tagihan->nominal_tagihan, 2) >= 0) {
            return StatusTagihan::Lunas;
        }

        $hariIni = $this->hariIni($tanggalAcuan);
        $jatuhTempo = CarbonImmutable::parse(
            $tagihan->jatuh_tempo->format('Y-m-d'),
            PemesananService::ZONA_WAKTU,
        )->startOfDay();

        // Tanggal jatuh tempo yang sama dengan hari berjalan belum terlambat;
        // status Terlambat berlaku mulai hari berikutnya.
        if ($jatuhTempo->lt($hariIni)) {
            return StatusTagihan::Terlambat;
        }

        return StatusTagihan::BelumDibayar;
    }

    /**
     * Kunci baris tagihan lebih dulu, lalu hitung ulang dari transaksi Berhasil
     * dan simpan hanya jika status benar-benar berubah.
     */
    private function sinkronkanSatu(int $idTagihan, CarbonImmutable $hariIni): bool
    {
        return DB::transaction(function () use ($idTagihan, $hariIni): bool {
            $terkunci = Tagihan::query()
                ->whereKey($idTagihan)
                ->lockForUpdate()
                ->first();

            if ($terkunci === null) {
                return false;
            }

            $totalDibayar = $this->totalDibayarBerhasil($terkunci);
            $statusBaru = $this->tentukanStatus($terkunci, $totalDibayar, $hariIni);

            if ($terkunci->status_tagihan === $statusBaru) {
                return false;
            }

            $terkunci->status_tagihan = $statusBaru;
            $terkunci->save();

            return true;
        });
    }

    private function totalDibayarBerhasil(Tagihan $tagihan): string
    {
        $total = $tagihan->pembayaran()
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->sum('jumlah_bayar');

        return bcadd((string) $total, '0', 2);
    }

    private function hariIni(?CarbonImmutable $tanggalAcuan): CarbonImmutable
    {
        return ($tanggalAcuan ?? CarbonImmutable::now(PemesananService::ZONA_WAKTU))
            ->setTimezone(PemesananService::ZONA_WAKTU)
            ->startOfDay();
    }
}
