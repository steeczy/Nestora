<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Http\Requests\AjukanCheckinRequest;
use App\Models\DetailPemesanan;
use App\Models\Notifikasi;
use App\Services\CheckinService;
use App\Services\PemesananService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman check-in untuk Penghuni (NST-006, FR-06a–c).
 *
 * Semua query dibatasi ke pemesanan milik pengguna yang sedang login; route
 * model binding bukan satu-satunya otorisasi, kepemilikan diperiksa ulang di
 * controller maupun di CheckinService.
 */
class CheckinPenghuniController extends Controller
{
    public function __construct(private readonly CheckinService $checkinService) {}

    public function index(Request $request): View
    {
        $daftar = $this->queryMilik($request)
            ->with(['kamar', 'pemesanan'])
            ->orderBy('tgl_checkin')
            ->orderBy('id_detail')
            ->get();

        return view('penghuni.checkin.index', [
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

        return view('penghuni.checkin.show', [
            'detail' => $milik,
            'bolehAjukan' => $this->bolehAjukan($milik),
            'notifikasi' => $this->notifikasiHasil($request),
        ]);
    }

    /**
     * Ajukan check-in. Tanggal dan status ditentukan service, bukan request.
     */
    public function ajukan(AjukanCheckinRequest $request, DetailPemesanan $detail): RedirectResponse
    {
        $milik = $this->queryMilik($request)->whereKey($detail->getKey())->firstOrFail();

        try {
            $this->checkinService->ajukan($request->user(), $milik);
        } catch (DomainException $e) {
            return redirect()
                ->route('penghuni.checkin.show', $milik)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('penghuni.checkin.show', $milik)
            ->with('status', 'Pengajuan check-in terkirim dan menunggu verifikasi Pengelola.');
    }

    /**
     * Apakah tombol pengajuan perlu ditampilkan.
     *
     * Ini hanya penentu tampilan; CheckinService tetap memvalidasi ulang semua
     * syarat di dalam transaksi dan menjadi otoritas akhir.
     */
    private function bolehAjukan(DetailPemesanan $detail): bool
    {
        if ($detail->status_pengajuan_checkin === StatusPengajuan::Menunggu
            || $detail->status_pengajuan_checkin === StatusPengajuan::Disetujui) {
            return false;
        }

        if ($detail->pemesanan->status_pemesanan !== StatusPemesanan::Disetujui
            || $detail->status_sewa !== StatusSewa::Dipesan
            || $detail->kamar->status_kamar !== StatusKamar::Dipesan) {
            return false;
        }

        return $this->hariIni()->gte($this->awalHari($detail->tgl_checkin))
            && $this->hariIni()->lt($this->awalHari($detail->tgl_checkout));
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
     * Notifikasi hasil check-in milik penghuni ini saja.
     *
     * @return Collection<int, Notifikasi>
     */
    private function notifikasiHasil(Request $request): Collection
    {
        return Notifikasi::query()
            ->where('id_user', $request->user()->getKey())
            ->whereIn('jenis', ['hasil_checkin_disetujui', 'hasil_checkin_ditolak'])
            ->orderByDesc('tgl_kirim')
            ->limit(10)
            ->get();
    }

    private function hariIni(): CarbonImmutable
    {
        return CarbonImmutable::now(PemesananService::ZONA_WAKTU)->startOfDay();
    }

    /**
     * Awal hari di zona Jakarta untuk sebuah tanggal dari database, agar
     * tanggal tidak bergeser karena cast date memakai zona aplikasi.
     */
    private function awalHari(\DateTimeInterface $tanggal): CarbonImmutable
    {
        return CarbonImmutable::parse($tanggal->format('Y-m-d'), PemesananService::ZONA_WAKTU)->startOfDay();
    }
}
