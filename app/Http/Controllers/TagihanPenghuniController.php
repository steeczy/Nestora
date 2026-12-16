<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Tagihan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Daftar dan detail tagihan sewa milik Penghuni (NST-013, FR-13).
 *
 * Seluruh query dibatasi ke pemesanan milik pengguna yang sedang login;
 * kepemilikan diperiksa ulang di controller di luar route model binding.
 */
class TagihanPenghuniController extends Controller
{
    public function index(Request $request): View
    {
        $daftar = $this->queryMilik($request)
            ->with([
                'detailPemesanan.kamar',
            ])
            ->withSum(
                ['pembayaran as total_dibayar' => fn ($query) => $query->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)],
                'jumlah_bayar'
            )
            ->orderByDesc('periode_tagihan')
            ->orderByDesc('id_tagihan')
            ->paginate(15);

        return view('penghuni.tagihan.index', [
            'daftar' => $daftar,
        ]);
    }

    public function show(Request $request, Tagihan $tagihan): View
    {
        $milik = $this->queryMilik($request)
            ->with(['detailPemesanan.kamar'])
            ->withSum(
                ['pembayaran as total_dibayar' => fn ($query) => $query->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)],
                'jumlah_bayar'
            )
            ->whereKey($tagihan->getKey())
            ->firstOrFail();

        return view('penghuni.tagihan.show', [
            'tagihan' => $milik,
        ]);
    }

    /**
     * Tagihan yang detail pemesanannya milik pengguna aktif ber-role Penghuni.
     *
     * @return Builder<Tagihan>
     */
    private function queryMilik(Request $request): Builder
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role === Role::Penghuni, 403);

        return Tagihan::query()
            ->whereHas('detailPemesanan.pemesanan', fn (Builder $query) => $query->where('id_user', $user->getKey()));
    }
}
