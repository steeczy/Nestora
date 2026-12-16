<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat transaksi pembayaran milik Penghuni yang sedang login (NST-014).
 *
 * Root query berangkat dari Pembayaran dan kepemilikan dibatasi pada query
 * database melalui Pembayaran -> Tagihan -> DetailPemesanan -> Pemesanan -> id_user.
 */
class RiwayatPembayaranPenghuniController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role === Role::Penghuni, 403);

        $daftar = Pembayaran::query()
            ->whereHas(
                'tagihan.detailPemesanan.pemesanan',
                fn (Builder $query) => $query->where('id_user', $user->getKey())
            )
            ->with([
                'tagihan' => fn ($query) => $query
                    ->withSum(
                        ['pembayaran as total_dibayar' => fn ($q) => $q->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)],
                        'jumlah_bayar'
                    )
                    ->with(['detailPemesanan.kamar']),
            ])
            ->orderByDesc('tgl_bayar')
            ->orderByDesc('id_pembayaran')
            ->paginate(15);

        return view('penghuni.riwayat-pembayaran.index', [
            'daftar' => $daftar,
        ]);
    }
}
