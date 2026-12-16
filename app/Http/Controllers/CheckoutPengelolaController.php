<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Http\Requests\VerifikasiCheckoutRequest;
use App\Models\DetailPemesanan;
use App\Models\Notifikasi;
use App\Services\CheckoutService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verifikasi pengajuan check-out oleh Pengelola (NST-007, FR-07e–h).
 *
 * Controller hanya mengatur request, otorisasi, dan redirect; seluruh aturan
 * status dan locking berada di CheckoutService.
 */
class CheckoutPengelolaController extends Controller
{
    public function __construct(private readonly CheckoutService $checkoutService) {}

    public function index(Request $request): View
    {
        // Hanya pengajuan yang masih mungkin diverifikasi: reservasi Disetujui,
        // masa sewa Aktif, dan kamar Terisi.
        $daftar = DetailPemesanan::query()
            ->where('status_pengajuan_checkout', StatusPengajuan::Menunggu)
            ->where('status_sewa', StatusSewa::Aktif)
            ->whereHas('pemesanan', fn (Builder $query) => $query->where('status_pemesanan', StatusPemesanan::Disetujui))
            ->whereHas('kamar', fn (Builder $query) => $query->where('status_kamar', StatusKamar::Terisi))
            ->with(['kamar', 'pemesanan'])
            ->orderBy('tgl_pengajuan_checkout')
            ->orderBy('id_detail')
            ->get();

        return view('pengelola.checkout.index', [
            'daftar' => $daftar,
            'notifikasi' => $this->notifikasiPengajuan($request),
        ]);
    }

    public function show(Request $request, DetailPemesanan $detail): View
    {
        // Detail tanpa riwayat pengajuan check-out bukan halaman verifikasi.
        abort_if($detail->status_pengajuan_checkout === null, 404);

        $detail->load(['kamar', 'pemesanan']);

        return view('pengelola.checkout.show', [
            'detail' => $detail,
            'notifikasi' => $this->notifikasiPengajuan($request),
        ]);
    }

    public function setujui(DetailPemesanan $detail): RedirectResponse
    {
        try {
            $this->checkoutService->setujui($detail);
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.checkout.show', $detail)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('pengelola.checkout.show', $detail)
            ->with('status', 'Pengajuan check-out disetujui. Masa sewa dinyatakan selesai.');
    }

    public function tolak(VerifikasiCheckoutRequest $request, DetailPemesanan $detail): RedirectResponse
    {
        try {
            $this->checkoutService->tolak($detail, $request->validated('alasan_penolakan'));
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.checkout.show', $detail)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('pengelola.checkout.show', $detail)
            ->with('status', 'Pengajuan check-out ditolak dan alasan sudah disimpan.');
    }

    /**
     * Notifikasi pengajuan check-out milik pengelola ini saja.
     *
     * @return Collection<int, Notifikasi>
     */
    private function notifikasiPengajuan(Request $request): Collection
    {
        return Notifikasi::query()
            ->where('id_user', $request->user()->getKey())
            ->where('jenis', 'pengajuan_checkout')
            ->orderByDesc('tgl_kirim')
            ->orderByDesc('id_notifikasi')
            ->limit(10)
            ->get();
    }
}
