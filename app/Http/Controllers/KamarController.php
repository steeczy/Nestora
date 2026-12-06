<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Http\Requests\StoreKamarRequest;
use App\Http\Requests\UpdateKamarRequest;
use App\Models\Kamar;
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
        if (! $kamar->bolehDihapus()) {
            return redirect()
                ->route('pengelola.kamar.index')
                ->with('error', "Kamar berstatus {$kamar->status_kamar->label()} tidak dapat dihapus.");
        }

        $noKamar = $kamar->no_kamar;
        $kamar->delete();

        return redirect()
            ->route('pengelola.kamar.index')
            ->with('status', "Kamar {$noKamar} berhasil dihapus.");
    }
}
