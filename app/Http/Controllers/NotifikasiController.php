<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Notifikasi;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman notifikasi terpusat untuk Pengelola dan Penghuni (NST-016 Fase 1).
 *
 * Semua query dibatasi pada id_user pengguna yang sedang login; route hanya
 * mengatur role, kepemilikan tetap diperiksa di setiap aksi.
 */
class NotifikasiController extends Controller
{
    public function index(Request $request): View
    {
        $user = $this->pengguna($request);
        $filter = $request->query('filter') === 'belum' ? 'belum' : 'semua';

        $daftar = Notifikasi::query()
            ->where('id_user', $user->getKey())
            ->when($filter === 'belum', fn (Builder $q) => $q->where('sudah_dibaca', false))
            ->with('tagihan.detailPemesanan.pemesanan')
            ->orderByDesc('tgl_kirim')
            ->orderByDesc('id_notifikasi')
            ->paginate(15)
            ->withQueryString();

        $tujuan = [];
        foreach ($daftar as $item) {
            $tujuan[$item->id_notifikasi] = $this->tujuanUntuk($item, $user);
        }

        $jumlahBelumDibaca = $this->jumlahBelumDibaca($user);

        return view('notifikasi.index', [
            'daftar' => $daftar,
            'filter' => $filter,
            'jumlahBelumDibaca' => $jumlahBelumDibaca,
            'jumlahNotifikasiBelumDibaca' => $jumlahBelumDibaca,
            'prefixRoute' => $this->prefixRoute($user),
            'tujuan' => $tujuan,
        ]);
    }

    public function baca(Request $request, Notifikasi $notifikasi): RedirectResponse
    {
        $user = $this->pengguna($request);

        $milik = Notifikasi::query()
            ->where('id_user', $user->getKey())
            ->whereKey($notifikasi->getKey())
            ->firstOrFail();

        if (! $milik->sudah_dibaca) {
            $milik->sudah_dibaca = true;
            $milik->save();
        }

        return redirect()->to($this->tujuanUntuk($milik, $user));
    }

    public function bacaSemua(Request $request): RedirectResponse
    {
        $user = $this->pengguna($request);

        Notifikasi::query()
            ->where('id_user', $user->getKey())
            ->where('sudah_dibaca', false)
            ->update(['sudah_dibaca' => true]);

        return redirect()
            ->route($this->prefixRoute($user).'.index')
            ->with('status', 'Semua notifikasi telah ditandai dibaca.');
    }

    private function pengguna(Request $request): User
    {
        $user = $request->user();

        abort_unless($user !== null && ($user->role === Role::Pengelola || $user->role === Role::Penghuni), 403);

        return $user;
    }

    private function prefixRoute(User $user): string
    {
        return $user->role === Role::Pengelola ? 'pengelola.notifikasi' : 'penghuni.notifikasi';
    }

    private function jumlahBelumDibaca(User $user): int
    {
        return Notifikasi::query()
            ->where('id_user', $user->getKey())
            ->where('sudah_dibaca', false)
            ->count();
    }

    /**
     * Tujuan internal berdasarkan jenis notifikasi; tidak menerima URL dari request.
     */
    private function tujuanUntuk(Notifikasi $notifikasi, User $user): string
    {
        $pengelola = $user->role === Role::Pengelola;

        if (! $pengelola) {
            if (in_array($notifikasi->jenis, ['tagihan_dibuat', 'pembayaran_diterima'], true)) {
                if ($this->tagihanMilik($notifikasi, $user) !== null) {
                    return route('penghuni.tagihan.show', $notifikasi->id_tagihan);
                }

                return $notifikasi->jenis === 'pembayaran_diterima'
                    ? route('penghuni.riwayat-pembayaran.index')
                    : route('penghuni.tagihan.index');
            }

            if (in_array($notifikasi->jenis, ['hasil_checkin_disetujui', 'hasil_checkin_ditolak'], true)) {
                return route('penghuni.checkin.index');
            }

            if (in_array($notifikasi->jenis, ['hasil_checkout_disetujui', 'hasil_checkout_ditolak'], true)) {
                return route('penghuni.checkout.index');
            }

            return route('penghuni.notifikasi.index');
        }

        return match ($notifikasi->jenis) {
            'pengajuan_reservasi' => route('pengelola.pemesanan.index'),
            'pengajuan_checkin' => route('pengelola.checkin.index'),
            'pengajuan_checkout' => route('pengelola.checkout.index'),
            'tagihan_dibuat', 'pembayaran_diterima' => route('pengelola.tagihan.index'),
            default => route('pengelola.notifikasi.index'),
        };
    }

    /**
     * Pastikan tagihan yang tertaut действительно milik pengguna, bukan milik orang lain.
     */
    private function tagihanMilik(Notifikasi $notifikasi, User $user): ?Tagihan
    {
        if ($notifikasi->id_tagihan === null) {
            return null;
        }

        $tagihan = $notifikasi->tagihan;

        if ($tagihan === null) {
            return null;
        }

        $idPemilik = $tagihan->detailPemesanan?->pemesanan?->id_user;

        return $idPemilik === $user->getKey() ? $tagihan : null;
    }
}
