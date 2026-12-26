<?php

namespace App\Http\Controllers;

use App\Models\Tagihan;
use App\Services\MidtransSnapService;
use App\Services\PembayaranOnlineService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class PembayaranOnlineController extends Controller
{
    public function __construct(
        private readonly PembayaranOnlineService $pembayaranOnlineService,
        private readonly MidtransSnapService $midtransSnapService,
    ) {}

    public function store(
        Request $request,
        Tagihan $tagihan
    ): RedirectResponse {
        // Pastikan tagihan benar-benar milik penghuni yang login.
        $tagihanMilik = Tagihan::query()
            ->whereKey($tagihan->getKey())
            ->whereHas(
                'detailPemesanan.pemesanan',
                fn (Builder $query) => $query->where(
                    'id_user',
                    $request->user()->getKey()
                )
            )
            ->firstOrFail();

        try {
            if (blank(config('services.midtrans.client_key'))) {
                throw new DomainException(
                    'Konfigurasi pembayaran online belum lengkap.'
                );
            }

            // Gunakan transaksi Pending yang sudah ada atau buat transaksi baru.
            $pembayaran = $this->pembayaranOnlineService
                ->buatAtauGunakanPending($tagihanMilik);

            // Minta Snap Token dari Midtrans.
            $snapToken = $this->midtransSnapService
                ->buatToken($pembayaran);

        } catch (DomainException $e) {
            return redirect()
                ->route('penghuni.tagihan.show', $tagihanMilik)
                ->with('error', $e->getMessage());

        } catch (Throwable $e) {
            report($e);

            return redirect()
                ->route('penghuni.tagihan.show', $tagihanMilik)
                ->with(
                    'error',
                    'Pembayaran online belum dapat diproses. Silakan coba kembali.'
                );
        }

        // Token disimpan sementara di session, bukan di URL.
        return redirect()
            ->route('penghuni.tagihan.show', $tagihanMilik)
            ->with('snap_token', $snapToken);
    }
}