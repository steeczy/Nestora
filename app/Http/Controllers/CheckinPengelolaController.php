<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Http\Requests\VerifikasiCheckinRequest;
use App\Models\DetailPemesanan;
use App\Models\Notifikasi;
use App\Services\CheckinService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verifikasi pengajuan check-in oleh Pengelola (NST-006, FR-06e–h).
 *
 * Controller hanya mengatur request, otorisasi, dan redirect; seluruh aturan
 * status dan locking berada di CheckinService.
 */
class CheckinPengelolaController extends Controller
{
    public function __construct(private readonly CheckinService $checkinService) {}

    public function index(Request $request): View
    {
        // Hanya pengajuan yang masih mungkin diverifikasi: reservasi Disetujui,
        // masa sewa Dipesan, dan kamar Dipesan.
        $daftar = DetailPemesanan::query()
            ->where('status_pengajuan_checkin', StatusPengajuan::Menunggu)
            ->where('status_sewa', StatusSewa::Dipesan)
            ->whereHas('pemesanan', fn (Builder $query) => $query->where('status_pemesanan', StatusPemesanan::Disetujui))
            ->whereHas('kamar', fn (Builder $query) => $query->where('status_kamar', StatusKamar::Dipesan))
            ->with(['kamar', 'pemesanan'])
            ->orderBy('tgl_pengajuan_checkin')
            ->orderBy('id_detail')
            ->get();

        return view('pengelola.checkin.index', [
            'daftar' => $daftar,
            'notifikasi' => $this->notifikasiPengajuan($request),
        ]);
    }

    public function show(Request $request, DetailPemesanan $detail): View
    {
        // Detail tanpa riwayat pengajuan bukan halaman verifikasi.
        abort_if($detail->status_pengajuan_checkin === null, 404);

        $detail->load(['kamar', 'pemesanan']);

        return view('pengelola.checkin.show', [
            'detail' => $detail,
            'notifikasi' => $this->notifikasiPengajuan($request),
        ]);
    }

    public function setujui(DetailPemesanan $detail): RedirectResponse
    {
        try {
            $this->checkinService->setujui($detail);
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.checkin.show', $detail)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('pengelola.checkin.show', $detail)
            ->with('status', 'Pengajuan check-in disetujui. Kamar kini berstatus Terisi.');
    }

    public function tolak(VerifikasiCheckinRequest $request, DetailPemesanan $detail): RedirectResponse
    {
        try {
            $this->checkinService->tolak($detail, $request->validated('alasan_penolakan'));
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.checkin.show', $detail)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('pengelola.checkin.show', $detail)
            ->with('status', 'Pengajuan check-in ditolak dan alasan sudah disimpan.');
    }

    /**
     * Notifikasi pengajuan check-in milik pengelola ini saja.
     */
    private function notifikasiPengajuan(Request $request): Collection
    {
        return Notifikasi::query()
            ->where('id_user', $request->user()->getKey())
            ->where('jenis', 'pengajuan_checkin')
            ->orderByDesc('tgl_kirim')
            ->orderByDesc('id_notifikasi')
            ->limit(10)
            ->get();
    }
}
