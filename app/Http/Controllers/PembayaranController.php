<?php

namespace App\Http\Controllers;

use App\Http\Requests\CatatPembayaranRequest;
use App\Models\Tagihan;
use App\Services\PembayaranService;
use DomainException;
use Illuminate\Http\RedirectResponse;

/**
 * Pencatatan pembayaran tunai tagihan oleh Pengelola Kost (NST-009).
 *
 * Seluruh aturan sisa, akumulasi, dan status tagihan berada di
 * PembayaranService; controller hanya mengatur request dan respons redirect.
 */
class PembayaranController extends Controller
{
    public function __construct(private readonly PembayaranService $pembayaranService) {}

    public function store(CatatPembayaranRequest $request, Tagihan $tagihan): RedirectResponse
    {
        try {
            $hasil = $this->pembayaranService->catatTunai(
                $tagihan,
                $request->validated('tgl_bayar'),
                $request->validated('jumlah_bayar'),
            );
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.tagihan.index')
                ->with('error', $e->getMessage());
        }

        $pesan = bccomp($hasil['sisa'], '0.00', 2) === 0
            ? 'Pembayaran tunai dicatat. Tagihan kini lunas.'
            : "Pembayaran tunai dicatat. Sisa tagihan: {$hasil['sisa']}.";

        return redirect()
            ->route('pengelola.tagihan.index')
            ->with('status', $pesan);
    }
}
