<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusTransaksiPembayaran;
use App\Enums\StatusUser;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat tagihan dan transaksi pembayaran seluruh penghuni untuk Pengelola (NST-014).
 *
 * Root query berangkat dari Tagihan agar tagihan yang belum memiliki transaksi
 * pembayaran tetap tampil bersama transaksi pembayarannya.
 */
class RiwayatPembayaranPengelolaController extends Controller
{
    public function index(Request $request): View
    {
        $penghuniId = $request->query('penghuni_id');

        $daftar = Tagihan::query()
            ->with([
                'detailPemesanan.kamar',
                'detailPemesanan.pemesanan.user',
                'pembayaran' => fn ($query) => $query->orderBy('tgl_bayar')->orderBy('id_pembayaran'),
            ])
            ->withSum(
                ['pembayaran as total_dibayar' => fn ($query) => $query->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)],
                'jumlah_bayar'
            )
            ->when(
                $penghuniId !== null && $penghuniId !== '',
                fn ($query) => $query->whereHas(
                    'detailPemesanan.pemesanan',
                    fn ($q) => $q->where('id_user', $penghuniId)
                )
            )
            ->orderByDesc('periode_tagihan')
            ->orderByDesc('id_tagihan')
            ->paginate(15)
            ->withQueryString();

        $pilihanPenghuni = User::query()
            ->where('role', Role::Penghuni)
            ->where('status', StatusUser::Aktif)
            ->orderBy('name')
            ->get(['id', 'name']);

        return view('pengelola.riwayat-pembayaran.index', [
            'daftar' => $daftar,
            'pilihanPenghuni' => $pilihanPenghuni,
            'penghuniId' => $penghuniId,
        ]);
    }
}
