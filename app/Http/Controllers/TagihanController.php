<?php

namespace App\Http\Controllers;

use App\Enums\StatusTransaksiPembayaran;
use App\Models\Tagihan;
use App\Services\TagihanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Daftar dan pembuatan tagihan sewa oleh Pengelola Kost (NST-008).
 *
 * Seluruh aturan periode, nominal, dan pencegahan duplikasi berada di
 * TagihanService.
 */
class TagihanController extends Controller
{
    public function __construct(private readonly TagihanService $tagihanService) {}

    public function index(): View
    {
        $daftar = Tagihan::query()
            ->with([
                'detailPemesanan.kamar',
                'detailPemesanan.pemesanan.user',
            ])
            ->withSum(
                ['pembayaran as total_dibayar' => fn ($query) => $query->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)],
                'jumlah_bayar'
            )
            ->orderByDesc('tgl_tagihan')
            ->orderByDesc('id_tagihan')
            ->paginate(15);

        return view('pengelola.tagihan.index', [
            'daftar' => $daftar,
        ]);
    }

    public function buat(): RedirectResponse
    {
        $hasil = $this->tagihanService->buatTagihanPeriodeIni();

        $pesan = "Pembuatan tagihan selesai: {$hasil['dibuat']} tagihan dibuat, "
            ."{$hasil['dilewati']} tagihan dilewati karena sudah ada.";

        return redirect()
            ->route('pengelola.tagihan.index')
            ->with('status', $pesan)
            ->with('ringkasan_tagihan', $hasil);
    }
}
