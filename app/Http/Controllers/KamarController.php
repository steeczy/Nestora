<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Http\Requests\StoreKamarRequest;
use App\Http\Requests\UpdateKamarRequest;
use App\Models\Kamar;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Pengelolaan data kamar kost oleh Pengelola (NST-003, FR-03).
 */
class KamarController extends Controller
{
    public function index(): View
    {
        $kamarList = Kamar::query()
            ->withExists('detailPemesanan')
            ->orderBy('no_kamar')
            ->get();

        $ringkasan = [
            'kosong' => $kamarList->where('status_kamar', StatusKamar::Kosong)->count(),
            'dipesan' => $kamarList->where('status_kamar', StatusKamar::Dipesan)->count(),
            'terisi' => $kamarList->where('status_kamar', StatusKamar::Terisi)->count(),
        ];

        return view('pengelola.kamar.index', compact('kamarList', 'ringkasan'));
    }

    public function create(): View
    {
        return view('pengelola.kamar.create');
    }

    public function store(StoreKamarRequest $request): RedirectResponse
    {
        $kamar = new Kamar($request->validated());
        $kamar->status_kamar = StatusKamar::Kosong;
        $kamar->save();

        return redirect()
            ->route('pengelola.kamar.index')
            ->with('status', "Kamar {$kamar->no_kamar} berhasil ditambahkan.");
    }

    public function show(Kamar $kamar): View
    {
        return view('pengelola.kamar.show', compact('kamar'));
    }

    public function edit(Kamar $kamar): View
    {
        return view('pengelola.kamar.edit', compact('kamar'));
    }

    public function update(UpdateKamarRequest $request, Kamar $kamar): RedirectResponse
    {
        $kamar->update($request->validated());

        return redirect()
            ->route('pengelola.kamar.index')
            ->with('status', "Data kamar {$kamar->no_kamar} berhasil diperbarui.");
    }

    public function destroy(Kamar $kamar): RedirectResponse
    {
        $alasan = $kamar->alasanTidakDapatDihapus();

        if ($alasan !== null) {
            return redirect()
                ->route('pengelola.kamar.index')
                ->with('error', $this->pesanTidakDapatDihapus($kamar, $alasan));
        }

        $noKamar = $kamar->no_kamar;

        try {
            $kamar->delete();
        } catch (QueryException $e) {
            if (! $this->adalahPelanggaranForeignKey($e)) {
                throw $e;
            }

            return redirect()
                ->route('pengelola.kamar.index')
                ->with('error', "Kamar {$noKamar} memiliki riwayat pemesanan dan tidak dapat dihapus.");
        }

        return redirect()
            ->route('pengelola.kamar.index')
            ->with('status', "Kamar {$noKamar} berhasil dihapus.");
    }

    private function pesanTidakDapatDihapus(Kamar $kamar, string $alasan): string
    {
        if ($kamar->status_kamar !== StatusKamar::Kosong) {
            return $alasan;
        }

        return "Kamar {$kamar->no_kamar} ".lcfirst($alasan);
    }

    /**
     * Klasifikasi sempit pelanggaran foreign key (mis. balapan dengan insert detail_pemesanan).
     * Exception QueryException lain harus tetap diteruskan.
     */
    private function adalahPelanggaranForeignKey(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        if ($sqlState !== '23000') {
            return false;
        }

        if (in_array($driverCode, [1451, 19], true)) {
            return true;
        }

        return str_contains($e->getMessage(), 'FOREIGN KEY constraint failed');
    }
}
