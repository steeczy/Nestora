<?php

namespace App\Services;

use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Agregasi laporan keuangan bulanan untuk Pengelola Kost (NST-015, FR-15).
 *
 * Query tagihan (nominal & tunggakan berdasarkan periode_tagihan) dan query
 * pembayaran (diterima berdasarkan tgl_bayar, hanya transaksi berhasil)
 * dipisahkan agar satu tagihan dengan banyak pembayaran tidak menggandakan
 * nominal tagihan.
 */
class LaporanKeuanganService
{
    public const TAHUN_MIN = 2000;

    public const TAHUN_MAKS = 2100;

    public function __construct(
        private readonly StatusTagihanService $statusTagihanService,
    ) {}

    /**
     * @return array{
     *     periode: string,
     *     labelPeriode: string,
     *     awal: string,
     *     akhir: string,
     *     totalTagihan: string,
     *     totalDiterima: string,
     *     totalTunggakan: string,
     *     jumlahTagihan: int,
     *     metode: list<array{metode: string, label: string, total: string}>,
     * }
     */
    public function ringkasan(string $periode): array
    {
        [$awal, $akhir] = $this->rentangBulan($periode);

        $queryTagihan = Tagihan::query()
            ->whereBetween('periode_tagihan', [$awal, $akhir]);

        $totalTagihan = $this->jumlahNominal((clone $queryTagihan)->sum('nominal_tagihan'));
        $jumlahTagihan = (clone $queryTagihan)->count();

        // Sisa tunggakan dihitung dari seluruh tagihan periode agar pembayaran
        // berhasil di luar bulan laporan tetap mengurangi saldo, tanpa double counting.
        $totalTunggakan = '0.00';
        $semuaTagihan = (clone $queryTagihan)
            ->withSum(['pembayaran as total_dibayar' => $this->subQueryPembayaranBerhasil()], 'jumlah_bayar')
            ->get(['id_tagihan', 'nominal_tagihan']);

        foreach ($semuaTagihan as $tagihan) {
            $totalTunggakan = bcadd($totalTunggakan, $this->sisaTagihan($tagihan), 2);
        }

        $pembayaranBerhasil = Pembayaran::query()
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->whereBetween('tgl_bayar', [$awal, $akhir]);

        $totalDiterima = $this->jumlahNominal((clone $pembayaranBerhasil)->sum('jumlah_bayar'));

        $perMetode = DB::table('pembayaran')
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->whereBetween('tgl_bayar', [$awal, $akhir])
            ->selectRaw('metode, SUM(jumlah_bayar) as total')
            ->groupBy('metode')
            ->orderBy('metode')
            ->get();

        $metode = [];
        foreach ($perMetode as $baris) {
            $metode[] = [
                'metode' => (string) $baris->metode,
                'label' => $this->labelMetode((string) $baris->metode),
                'total' => $this->jumlahNominal($baris->total),
            ];
        }

        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', $awal, PemesananService::ZONA_WAKTU);

        return [
            'periode' => $periode,
            'labelPeriode' => $this->labelBulan($tanggal),
            'awal' => $awal,
            'akhir' => $akhir,
            'totalTagihan' => $totalTagihan,
            'totalDiterima' => $totalDiterima,
            'totalTunggakan' => $totalTunggakan,
            'jumlahTagihan' => $jumlahTagihan,
            'metode' => $metode,
        ];
    }

    /**
     * Daftar tagihan belum lunas pada periode terpilih, dengan pagination.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function daftarBelumLunas(string $periode): LengthAwarePaginator
    {
        [$awal, $akhir] = $this->rentangBulan($periode);
        $hariIni = CarbonImmutable::now(PemesananService::ZONA_WAKTU)->startOfDay();

        $daftar = Tagihan::query()
            ->whereBetween('periode_tagihan', [$awal, $akhir])
            ->withSum(['pembayaran as total_dibayar' => $this->subQueryPembayaranBerhasil()], 'jumlah_bayar')
            ->with(['detailPemesanan.kamar', 'detailPemesanan.pemesanan.user'])
            ->orderBy('jatuh_tempo')
            ->orderBy('id_tagihan')
            ->get()
            ->filter(fn (Tagihan $tagihan): bool => bccomp($this->sisaTagihan($tagihan), '0.00', 2) > 0)
            ->values();

        $perHalaman = 15;
        $halaman = LengthAwarePaginator::resolveCurrentPage();

        $items = $daftar->forPage($halaman, $perHalaman)->map(function (Tagihan $tagihan) use ($hariIni): array {
            $detail = $tagihan->detailPemesanan;
            $totalDibayar = $this->totalDibayar($tagihan);

            return [
                'tagihan' => $tagihan,
                'nama_penghuni' => $detail->pemesanan->user?->name ?? $detail->pemesanan->nama_pemesan,
                'no_hp' => $detail->pemesanan->user?->no_hp ?? $detail->pemesanan->no_hp_pemesan,
                'no_kamar' => $detail->kamar->no_kamar,
                'tipe_kamar' => $detail->kamar->tipe,
                'periode_tagihan' => $tagihan->periode_tagihan,
                'jatuh_tempo' => $tagihan->jatuh_tempo,
                'nominal_tagihan' => (string) $tagihan->nominal_tagihan,
                'total_dibayar' => $totalDibayar,
                'sisa_tagihan' => $this->sisaTagihan($tagihan),
                'status' => $this->statusTagihanService->tentukanStatus($tagihan, $totalDibayar, $hariIni),
            ];
        });

        return new LengthAwarePaginator(
            $items,
            $daftar->count(),
            $perHalaman,
            $halaman,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        );
    }

    /**
     * Pendapatan diterima per bulan untuk satu tahun kalender (NST-017, FR-17).
     * Hanya transaksi pembayaran berhasil, dikelompokkan berdasarkan tgl_bayar.
     *
     * @return array{
     *     tahun: int,
     *     total: string,
     *     adaData: bool,
     *     bulan: list<array{bulan: int, nama: string, singkat: string, total: string, adaNilai: bool, tinggi: string, tertinggi: bool}>,
     * }
     */
    public function pendapatanBulanan(int $tahun): array
    {
        $awal = CarbonImmutable::createFromFormat('!Y-m-d', sprintf('%04d-01-01', $tahun), PemesananService::ZONA_WAKTU)->startOfDay();
        $akhirEksklusif = $awal->addYear()->toDateString();
        $namaBulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $singkatBulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];

        $totalPerBulan = array_fill(1, 12, '0.00');

        $pembayaran = Pembayaran::query()
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->where('tgl_bayar', '>=', $awal->toDateString())
            ->where('tgl_bayar', '<', $akhirEksklusif)
            ->select(['tgl_bayar', 'jumlah_bayar'])
            ->orderBy('tgl_bayar')
            ->cursor();

        foreach ($pembayaran as $baris) {
            $tanggal = $baris->tgl_bayar instanceof \DateTimeInterface
                ? $baris->tgl_bayar->format('Y-m-d')
                : (string) $baris->tgl_bayar;
            $bulan = (int) CarbonImmutable::parse($tanggal, PemesananService::ZONA_WAKTU)->format('n');
            $totalPerBulan[$bulan] = bcadd($totalPerBulan[$bulan], $this->jumlahNominal($baris->jumlah_bayar), 2);
        }

        $total = '0.00';
        $maks = '0.00';
        foreach ($totalPerBulan as $nilai) {
            $total = bcadd($total, $nilai, 2);
            if (bccomp($nilai, $maks, 2) > 0) {
                $maks = $nilai;
            }
        }

        $adaData = bccomp($total, '0.00', 2) > 0;
        $bulan = [];
        for ($i = 1; $i <= 12; $i++) {
            $nilai = $totalPerBulan[$i];
            $adaNilai = bccomp($nilai, '0.00', 2) > 0;
            $tinggi = '0.00';
            if ($adaData && $adaNilai) {
                $rasio = bcdiv($nilai, $maks, 8);
                $tinggi = bcmul($rasio, '100', 2);
            }

            $bulan[] = [
                'bulan' => $i,
                'nama' => $namaBulan[$i],
                'singkat' => $singkatBulan[$i],
                'total' => $nilai,
                'adaNilai' => $adaNilai,
                'tinggi' => $tinggi,
                'tertinggi' => $adaData && bccomp($nilai, $maks, 2) === 0,
            ];
        }

        return [
            'tahun' => $tahun,
            'total' => $total,
            'adaData' => $adaData,
            'bulan' => $bulan,
        ];
    }

    /**
     * Validasi parameter periode YYYY-MM; mengembalikan pesan error bila tidak valid.
     */
    public function validasiPeriode(mixed $periode): ?string
    {
        if (! is_string($periode)) {
            return 'Format periode harus YYYY-MM, misalnya 2026-12.';
        }

        $bersih = trim($periode);

        if (preg_match('/^(\d{4})-(\d{2})$/', $bersih, $cocok) !== 1) {
            return 'Format periode harus YYYY-MM, misalnya 2026-12.';
        }

        $tahun = (int) $cocok[1];
        $bulan = (int) $cocok[2];

        if ($bulan < 1 || $bulan > 12) {
            return 'Bulan harus antara 01 dan 12.';
        }

        if ($tahun < self::TAHUN_MIN || $tahun > self::TAHUN_MAKS) {
            return 'Tahun harus di antara '.self::TAHUN_MIN.' dan '.self::TAHUN_MAKS.'.';
        }

        return null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    public function rentangBulan(string $periode): array
    {
        $awal = CarbonImmutable::createFromFormat('!Y-m-d', $periode.'-01', PemesananService::ZONA_WAKTU)->startOfDay();
        $akhir = $awal->endOfMonth()->startOfDay();

        return [$awal->toDateString(), $akhir->toDateString()];
    }

    public function periodeDefault(): string
    {
        return CarbonImmutable::now(PemesananService::ZONA_WAKTU)->format('Y-m');
    }

    private function subQueryPembayaranBerhasil(): \Closure
    {
        return fn (Builder $query) => $query->where(
            'status_transaksi',
            StatusTransaksiPembayaran::Berhasil->value
        );
    }

    private function jumlahNominal(mixed $nilai): string
    {
        return bcadd((string) ($nilai ?? '0'), '0', 2);
    }

    private function totalDibayar(Tagihan $tagihan): string
    {
        return bcadd((string) ($tagihan->total_dibayar ?? '0'), '0', 2);
    }

    private function sisaTagihan(Tagihan $tagihan): string
    {
        $sisa = bcsub((string) $tagihan->nominal_tagihan, $this->totalDibayar($tagihan), 2);

        return bccomp($sisa, '0.00', 2) < 0 ? '0.00' : $sisa;
    }

    private function labelMetode(string $raw): string
    {
        $bersih = trim($raw);

        if ($bersih === '') {
            return '-';
        }

        return match ($bersih) {
            'tunai' => 'Tunai',
            'online' => 'Online',
            default => ucwords(str_replace('_', ' ', $bersih)),
        };
    }

    private function labelBulan(CarbonImmutable $tanggal): string
    {
        $bulan = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];

        return $bulan[$tanggal->month].' '.$tanggal->year;
    }
}
