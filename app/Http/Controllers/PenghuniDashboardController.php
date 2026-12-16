<?php

namespace App\Http\Controllers;

use App\Enums\StatusUser;
use App\Models\Notifikasi;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Beranda Portal Penghuni.
 *
 * Hanya menampilkan ringkasan akun dan pintasan menuju fitur yang sudah ada
 * (Pengajuan Check-in). Seluruh aturan bisnis tetap berada di service terkait.
 */
class PenghuniDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $penghuni = $request->user();

        return view('penghuni.dashboard', [
            'penghuni' => $penghuni,
            'statusAktif' => $penghuni->status === StatusUser::Aktif,
            'notifikasi' => Notifikasi::query()
                ->where('id_user', $penghuni->getKey())
                ->orderByDesc('tgl_kirim')
                ->orderByDesc('id_notifikasi')
                ->limit(5)
                ->get(),
        ]);
    }
}
