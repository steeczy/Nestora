<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Pengaturan persetujuan pengingat tagihan WhatsApp milik Penghuni.
 */
class PengaturanPenghuniController extends Controller
{
    public function index(Request $request): View
    {
        return view('penghuni.pengaturan.index', [
            'user' => $this->pengguna($request),
        ]);
    }

    public function whatsapp(Request $request): RedirectResponse
    {
        $user = $this->pengguna($request);
        $aksi = $request->input('aksi');

        if ($aksi === 'setuju') {
            $user->persetujuan_whatsapp = true;
            $user->persetujuan_whatsapp_at = now('UTC');
            $user->save();

            return redirect()
                ->route('penghuni.pengaturan.index')
                ->with('status', 'Persetujuan pengingat WhatsApp telah diaktifkan.');
        }

        if ($aksi === 'cabut') {
            $user->persetujuan_whatsapp = false;
            $user->persetujuan_whatsapp_dicabut_at = now('UTC');
            $user->save();

            return redirect()
                ->route('penghuni.pengaturan.index')
                ->with('status', 'Persetujuan pengingat WhatsApp telah dicabut.');
        }

        return redirect()
            ->route('penghuni.pengaturan.index')
            ->with('status', 'Aksi tidak dikenal.');
    }

    private function pengguna(Request $request): User
    {
        $user = $request->user();

        abort_unless($user !== null && $user->role === Role::Penghuni, 403);

        return $user;
    }
}
