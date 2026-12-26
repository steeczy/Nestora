<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Models\Kamar;
use App\Support\KontakWhatsapp;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Halaman publik yang dapat diakses tanpa autentikasi.
 *
 * SRS §6.1.a.6: Calon Penghuni dapat mengajukan reservasi tanpa memiliki akun.
 */
class PublicController extends Controller
{
    public function beranda(Request $request): View
    {
        $kamarList = $this->kamarTersedia($request);
        $tipeList = $this->tipeTersedia();

        return view('publik.beranda', [
            'kamarList' => $kamarList,
            'tipeList' => $tipeList,
            'filterPeriode' => $request->input('periode'),
            'filterTipe' => $request->input('tipe'),
            'facilities' => $this->ringkasanFasilitas($kamarList),
            'tautanWhatsapp' => KontakWhatsapp::tautan(),
        ]);
    }

    /**
     * Ambil daftar kamar kosong dengan filter periode dan tipe.
     *
     * @return Collection<int, Kamar>
     */
    private function kamarTersedia(Request $request)
    {
        if (! $this->kamarTableExists()) {
            return collect();
        }

        $query = Kamar::query()
            ->where('status_kamar', StatusKamar::Kosong)
            ->orderBy('no_kamar');

        $periode = $request->input('periode');
        if (in_array($periode, ['harian', 'mingguan', 'bulanan'], true)) {
            $kolom = "harga_{$periode}";
            $query->whereNotNull($kolom);
        }

        $tipe = $request->input('tipe');
        if (is_string($tipe) && $tipe !== '') {
            $query->where('tipe', $tipe);
        }

        return $query->get();
    }

    /**
     * Daftar tipe kamar yang tersedia dari kamar kosong.
     *
     * @return array<int, string>
     */
    private function tipeTersedia(): array
    {
        if (! $this->kamarTableExists()) {
            return [];
        }

        return Kamar::query()
            ->where('status_kamar', StatusKamar::Kosong)
            ->distinct()
            ->orderBy('tipe')
            ->pluck('tipe')
            ->filter(fn (?string $tipe): bool => filled($tipe))
            ->values()
            ->all();
    }

    /**
     * Ringkasan fasilitas yang muncul pada minimal satu kamar kosong.
     *
     * @return array<int, string>
     */
    private function ringkasanFasilitas($kamarList): array
    {
        $fasilitas = [];

        foreach ($kamarList as $kamar) {
            if (! filled($kamar->fasilitas)) {
                continue;
            }

            foreach (explode(',', $kamar->fasilitas) as $item) {
                $item = trim($item);
                if ($item !== '' && ! in_array($item, $fasilitas, true)) {
                    $fasilitas[] = $item;
                }
            }
        }

        sort($fasilitas);

        return $fasilitas;
    }

    private function kamarTableExists(): bool
    {
        return Schema::hasTable('kamar');
    }
}
