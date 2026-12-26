<?php

namespace App\Services;

use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Kamar;
use App\Models\Notifikasi;
use App\Models\Tagihan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengingat tagihan H-3, H-1, dan terlambat (in-app).
 *
 * Tanggal operasional memakai Asia/Jakarta; notifikasi disimpan lewat
 * NotifikasiService dengan timestamp UTC. Setiap jenis pengingat hanya
 * dikirim satu kali per tagihan.
 */
class PengingatTagihanService
{
    public const JENIS_H3 = 'pengingat_tagihan_h3';

    public const JENIS_H1 = 'pengingat_tagihan_h1';

    public const JENIS_TERLAMBAT = 'tagihan_terlambat';

    public function __construct(
        private readonly NotifikasiService $notifikasiService,
        private readonly WhatsappPengingatService $whatsappPengingatService,
    ) {}

    /**
     * @return array{dikirim: int, dilewati: int, gagal: int}
     */
    public function kirimPengingat(?CarbonImmutable $tanggalAcuan = null): array
    {
        $hariIni = ($tanggalAcuan ?? CarbonImmutable::now(PemesananService::ZONA_WAKTU))
            ->setTimezone(PemesananService::ZONA_WAKTU)
            ->startOfDay();

        $hasil = ['dikirim' => 0, 'dilewati' => 0, 'gagal' => 0];

        Tagihan::query()
            ->where('status_tagihan', '!=', StatusTagihan::Lunas)
            ->select([
                'id_tagihan',
                'id_detail',
                'nominal_tagihan',
                'periode_tagihan',
                'jatuh_tempo',
                'status_tagihan',
            ])
            ->withSum(
                ['pembayaran as total_dibayar' => fn ($query) => $query->where(
                    'status_transaksi',
                    StatusTransaksiPembayaran::Berhasil->value
                )],
                'jumlah_bayar'
            )
            ->orderBy('id_tagihan')
            ->chunkById(100, function ($potongan) use ($hariIni, &$hasil): void {
                foreach ($potongan as $tagihan) {
                    try {
                        $status = $this->prosesSatu($tagihan, $hariIni);
                        $hasil[$status]++;
                    } catch (Throwable $e) {
                        $hasil['gagal']++;
                        Log::warning('Pengingat tagihan gagal dikirim.', [
                            'id_tagihan' => $tagihan->getKey(),
                            'exception' => $e::class,
                        ]);
                    }
                }
            }, 'id_tagihan');

        return $hasil;
    }

    /**
     * @return 'dikirim'|'dilewati'
     */
    private function prosesSatu(Tagihan $tagihan, CarbonImmutable $hariIni): string
    {
        $totalDibayar = bcadd((string) ($tagihan->total_dibayar ?? '0'), '0', 2);
        $sisa = bcsub((string) $tagihan->nominal_tagihan, $totalDibayar, 2);

        if (bccomp($sisa, '0.00', 2) <= 0) {
            return 'dilewati';
        }

        $jatuhTempo = CarbonImmutable::parse(
            $tagihan->jatuh_tempo->format('Y-m-d'),
            PemesananService::ZONA_WAKTU,
        )->startOfDay();

        $selisih = (int) $hariIni->diffInDays($jatuhTempo, false);

        $jenis = match (true) {
            $selisih === 3 => self::JENIS_H3,
            $selisih === 1 => self::JENIS_H1,
            $selisih < 0 => self::JENIS_TERLAMBAT,
            default => null,
        };

        if ($jenis === null) {
            return 'dilewati';
        }

        $tagihan->loadMissing('detailPemesanan.pemesanan');
        $pemesanan = $tagihan->detailPemesanan?->pemesanan;

        if ($pemesanan?->id_user === null) {
            return 'dilewati';
        }

        $sudahAda = Notifikasi::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', $jenis)
            ->exists();

        if (! $sudahAda) {
            $this->notifikasiService->kirimKeUser(
                (int) $pemesanan->id_user,
                $jenis,
                $this->susunPesan($tagihan, $jenis, $sisa),
                (int) $tagihan->getKey(),
            );
        }

        // WhatsApp diproses terpisah dari deduplikasi notifikasi internal.
        try {
            $this->whatsappPengingatService->kirimUntukTagihan($tagihan, $jenis, $sisa);
        } catch (Throwable $e) {
            Log::warning('Pengingat WhatsApp gagal diproses.', [
                'id_tagihan' => $tagihan->getKey(),
                'exception' => $e::class,
            ]);
        }

        return $sudahAda ? 'dilewati' : 'dikirim';
    }

    private function susunPesan(Tagihan $tagihan, string $jenis, string $sisa): string
    {
        $jatuhTempo = $tagihan->jatuh_tempo->format('d/m/Y');

        return match ($jenis) {
            self::JENIS_H3 => "Pengingat H-3: tagihan #{$tagihan->getKey()} untuk periode "
                .$tagihan->periode_tagihan->format('d/m/Y')
                .' akan jatuh tempo pada '.$jatuhTempo
                .'. Sisa tagihan '.Kamar::formatRupiah($sisa)
                .'. Segera lakukan pembayaran.',
            self::JENIS_H1 => "Pengingat H-1: tagihan #{$tagihan->getKey()} untuk periode "
                .$tagihan->periode_tagihan->format('d/m/Y')
                .' jatuh tempo besok, '.$jatuhTempo
                .'. Sisa tagihan '.Kamar::formatRupiah($sisa)
                .'. Segera lakukan pembayaran.',
            default => "Tagihan terlambat: tagihan #{$tagihan->getKey()} untuk periode "
                .$tagihan->periode_tagihan->format('d/m/Y')
                .' telah melewati jatuh tempo '.$jatuhTempo
                .'. Sisa tagihan '.Kamar::formatRupiah($sisa)
                .'. Segera lakukan pembayaran.',
        };
    }
}
