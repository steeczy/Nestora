<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Http\Requests\AjukanCheckoutRequest;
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
 * Halaman check-out untuk Penghuni (NST-007, FR-07a–d).
 *
 * Semua query dibatasi ke pemesanan milik pengguna yang sedang login; route
 * model binding bukan satu-satunya otorisasi, kepemilikan diperiksa ulang di
 * controller maupun di CheckoutService.
 */
class CheckoutPenghuniController extends Controller
{
    public function __construct(private readonly CheckoutService $checkoutService) {}

    public function index(Request $request): View
    {
        $daftar = $this->queryMilik($request)
            ->with(['kamar', 'pemesanan'])
            ->orderBy('tgl_checkout')
            ->orderBy('id_detail')
            ->get();

        return view('penghuni.checkout.index', [
            'daftar' => $daftar,
            'notifikasi' => $this->notifikasiHasil($request),
        ]);
    }

    public function show(Request $request, DetailPemesanan $detail): View
    {
        $milik = $this->queryMilik($request)
            ->with(['kamar', 'pemesanan'])
            ->whereKey($detail->getKey())
            ->firstOrFail();

        return view('penghuni.checkout.show', [
            'detail' => $milik,
            'bolehAjukan' => $this->bolehAjukan($milik),
            'notifikasi' => $this->notifikasiHasil($request),
        ]);
    }

    /**
     * Ajukan check-out. Tanggal dan status ditentukan service, bukan request.
     */
    public function ajukan(AjukanCheckoutRequest $request, DetailPemesanan $detail): RedirectResponse
    {
        $milik = $this->queryMilik($request)->whereKey($detail->getKey())->firstOrFail();

        try {
            $this->checkoutService->ajukan($request->user(), $milik);
        } catch (DomainException $e) {
            return redirect()
                ->route('penghuni.checkout.show', $milik)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('penghuni.checkout.show', $milik)
            ->with('status', 'Pengajuan check-out terkirim dan menunggu verifikasi Pengelola.');
    }

    /**
     * Apakah tombol pengajuan perlu ditampilkan.
     *
     * Ini hanya penentu tampilan; CheckoutService tetap memvalidasi ulang semua
     * syarat di dalam transaksi dan menjadi otoritas akhir.
     */
    private function bolehAjukan(DetailPemesanan $detail): bool
    {
        if ($detail->status_pengajuan_checkout === StatusPengajuan::Menunggu
            || $detail->status_pengajuan_checkout === StatusPengajuan::Disetujui) {
            return false;
        }

        return $detail->pemesanan->status_pemesanan === StatusPemesanan::Disetujui
            && $detail->status_sewa === StatusSewa::Aktif
            && $detail->kamar->status_kamar === StatusKamar::Terisi;
    }

    /**
     * Detail pemesanan yang induknya milik pengguna aktif ber-role Penghuni.
     *
     * @return Builder<DetailPemesanan>
     */
    private function queryMilik(Request $request): Builder
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role === Role::Penghuni, 403);

        return DetailPemesanan::query()
            ->whereHas('pemesanan', fn (Builder $query) => $query->where('id_user', $user->getKey()));
    }

    /**
     * Notifikasi hasil check-out milik penghuni ini saja.
     *
     * @return Collection<int, Notifikasi>
     */
    private function notifikasiHasil(Request $request): Collection
    {
        return Notifikasi::query()
            ->where('id_user', $request->user()->getKey())
            ->whereIn('jenis', ['hasil_checkout_disetujui', 'hasil_checkout_ditolak'])
            ->orderByDesc('tgl_kirim')
            ->limit(10)
            ->get();
    }
}
