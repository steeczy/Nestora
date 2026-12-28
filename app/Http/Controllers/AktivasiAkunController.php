<?php

namespace App\Http\Controllers;

use App\Http\Requests\AktivasiAkunRequest;
use App\Services\AktivasiAkunService;
use App\Support\KontakWhatsapp;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Halaman aktivasi akun penghuni lewat tautan bertoken (AD11, FR-05f).
 *
 * GET hanya memeriksa token dan menampilkan form; token baru dikonsumsi pada
 * POST yang berhasil.
 */
class AktivasiAkunController extends Controller
{
    public function __construct(private readonly AktivasiAkunService $aktivasiAkunService) {}

    public function show(string $token): View
    {
        $aktivasi = $this->aktivasiAkunService->cariDariToken($token);

        // Pesan diseragamkan agar tidak membocorkan apakah token ada, sudah
        // dipakai, atau kedaluwarsa.
        if ($aktivasi === null || ! $aktivasi->masihBerlaku()) {
            return view('auth.aktivasi', ['token' => null, 'nama' => null]);
        }

        return view('auth.aktivasi', [
            'token' => $token,
            'nama' => $aktivasi->user?->name,
            'nomorWhatsappValid' => KontakWhatsapp::normalisasi($aktivasi->user?->no_hp) !== null,
        ]);
    }

    public function simpan(AktivasiAkunRequest $request, string $token): RedirectResponse
    {
        try {
            $this->aktivasiAkunService->aktifkan(
                $token,
                $request->validated('password'),
                $request->boolean('persetujuan_whatsapp'),
            );
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('login')
            ->with('status', 'Akun Anda sudah aktif. Silakan masuk dengan kata sandi baru.');
    }
}
