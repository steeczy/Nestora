<?php

namespace App\Services;

use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Tagihan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * Pengumpulan data monitoring tagihan untuk Dashboard Pengelola (NST-012).
 *
 * Seluruh batas tanggal memakai zona Asia/Jakarta, seluruh perhitungan nominal
 * memakai bcmath, dan daftar tampilan dimuat dengan eager loading penuh serta
 * withSum() agar bebas N+1 dan bebas duplikasi pada pemesanan multi-kamar.
 */
class MonitoringTagihanService
{
    public const HARI_MENDEKATI_JATUH_TEMPO = 3;

    public const BATAS_DAFTAR = 10;

    public function __construct(
        private readonly StatusTagihanService $statusTagihanService,
    ) {}

    /**
     * Ambil ringkasan keseluruhan tagihan belum lunas dan maksimal 10 item per kategori.
     *
     * @return array{
     *     ringkasan: array{belum_lunas: int, terlambat: int, mendekati_jatuh_tempo: int},
     *     terlambat: list<array<string, mixed>>,
     *     mendekatiJatuhTempo: list<array<string, mixed>>,
     *     ambangHari: int,
     * }
     */
    public function dataDashboard(?CarbonImmutable $tanggalAcuan = null): array
    {
        $hariIni = ($tanggalAcuan ?? CarbonImmutable::now(PemesananService::ZONA_WAKTU))
            ->setTimezone(PemesananService::ZONA_WAKTU)
            ->startOfDay();
        $batasDekat = $hariIni->addDays(self::HARI_MENDEKATI_JATUH_TEMPO);

        $kandidat = Tagihan::query()
            ->where('status_tagihan', '!=', StatusTagihan::Lunas)
            ->select([
                'id_tagihan',
                'id_detail',
                'periode_tagihan',
                'nominal_tagihan',
                'jatuh_tempo',
                'status_tagihan',
            ])
            ->withSum(
                [
                    'pembayaran as total_dibayar' => fn ($query) => $query->where(
                        'status_transaksi',
                        StatusTransaksiPembayaran::Berhasil->value
                    ),
                ],
                'jumlah_bayar'
            )
            ->orderBy('jatuh_tempo')
            ->orderBy('id_tagihan')
            ->get();

        $terlambatSemua = [];
        $mendekatiSemua = [];
        $jumlahBelumLunas = 0;

        foreach ($kandidat as $tagihan) {
            $totalDibayar = bcadd((string) ($tagihan->total_dibayar ?? '0'), '0', 2);
            $sisa = bcsub((string) $tagihan->nominal_tagihan, $totalDibayar, 2);

            if (bccomp($sisa, '0.00', 2) <= 0) {
                continue;
            }

            $jumlahBelumLunas++;

            $jatuhTempo = CarbonImmutable::parse(
                $tagihan->jatuh_tempo->format('Y-m-d'),
                PemesananService::ZONA_WAKTU,
            )->startOfDay();

            if ($jatuhTempo->lt($hariIni)) {
                $terlambatSemua[] = [$tagihan, $totalDibayar, $sisa];
            } elseif ($jatuhTempo->lte($batasDekat)) {
                $mendekatiSemua[] = [$tagihan, $totalDibayar, $sisa];
            }
        }

        $terlambatTampil = array_slice($terlambatSemua, 0, self::BATAS_DAFTAR);
        $mendekatiTampil = array_slice($mendekatiSemua, 0, self::BATAS_DAFTAR);

        $semuaTampil = new EloquentCollection;
        foreach (array_merge($terlambatTampil, $mendekatiTampil) as [$tagihan]) {
            if (! $semuaTampil->contains('id_tagihan', $tagihan->getKey())) {
                $semuaTampil->push($tagihan);
            }
        }

        if ($semuaTampil->isNotEmpty()) {
            $semuaTampil->load([
                'detailPemesanan.kamar',
                'detailPemesanan.pemesanan.user',
            ]);
        }

        return [
            'ringkasan' => [
                'belum_lunas' => $jumlahBelumLunas,
                'terlambat' => count($terlambatSemua),
                'mendekati_jatuh_tempo' => count($mendekatiSemua),
            ],
            'terlambat' => $this->petakanDaftar($terlambatTampil, $hariIni),
            'mendekatiJatuhTempo' => $this->petakanDaftar($mendekatiTampil, $hariIni),
            'ambangHari' => self::HARI_MENDEKATI_JATUH_TEMPO,
        ];
    }

    /**
     * @param  list<array{0: Tagihan, 1: string, 2: string}>  $entri
     * @return list<array<string, mixed>>
     */
    private function petakanDaftar(array $entri, CarbonImmutable $hariIni): array
    {
        return array_map(function (array $baris) use ($hariIni): array {
            [$tagihan, $totalDibayar, $sisa] = $baris;
            $detail = $tagihan->detailPemesanan;
            $pemesanan = $detail->pemesanan;

            return [
                'id_tagihan' => $tagihan->getKey(),
                'nama_penghuni' => $pemesanan->user?->name ?? $pemesanan->nama_pemesan,
                'no_hp' => $pemesanan->user?->no_hp ?? $pemesanan->no_hp_pemesan,
                'no_kamar' => $detail->kamar->no_kamar,
                'tipe_kamar' => $detail->kamar->tipe,
                'periode_tagihan' => $tagihan->periode_tagihan,
                'nominal_tagihan' => (string) $tagihan->nominal_tagihan,
                'total_dibayar' => $totalDibayar,
                'sisa_tagihan' => $sisa,
                'jatuh_tempo' => $tagihan->jatuh_tempo,
                'status' => $this->statusTagihanService->tentukanStatus($tagihan, $totalDibayar, $hariIni),
            ];
        }, $entri);
    }
}
