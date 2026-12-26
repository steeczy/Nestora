<?php

namespace App\Services;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class MidtransSnapService
{
    private const DURASI_TOKEN_JAM = 24;

    public function __construct(
        private readonly MidtransSnapGateway $gateway,
    ) {}

    /**
     * Membuat atau menggunakan kembali Snap Token.
     */
    public function buatToken(Pembayaran $pembayaran): string
    {
        $idPembayaran = (int) $pembayaran->getKey();

        try {
            return Cache::lock(
                "midtrans:snap-token:{$idPembayaran}",
                120
            )->block(10, function () use ($idPembayaran): string {
                return $this->buatTokenDenganLock($idPembayaran);
            });
        } catch (LockTimeoutException $e) {
            throw new DomainException(
                'Permintaan pembayaran sedang diproses. Silakan coba lagi beberapa saat.',
                0,
                $e,
            );
        }
    }

    /**
     * Membuat token ketika lock sudah diperoleh.
     */
    private function buatTokenDenganLock(int $idPembayaran): string
    {
        $pembayaran = Pembayaran::query()->findOrFail($idPembayaran);

        if ($pembayaran->getRawOriginal('metode') !== MetodePembayaran::Online->value) {
            throw new DomainException('Transaksi bukan pembayaran online.');
        }

        if (
            $pembayaran->getRawOriginal('status_transaksi')
            !== StatusTransaksiPembayaran::Pending->value
        ) {
            throw new DomainException('Transaksi tidak dalam status Pending.');
        }

        if (blank($pembayaran->order_id)) {
            throw new DomainException('Order ID transaksi tidak tersedia.');
        }

        // Gunakan kembali token jika masih berlaku.
        if (filled($pembayaran->snap_token)) {
            if (
                $pembayaran->snap_token_expires_at !== null
                && $pembayaran->snap_token_expires_at->isFuture()
            ) {
                return $pembayaran->snap_token;
            }

            throw new DomainException(
                'Sesi pembayaran telah kedaluwarsa. Status transaksi perlu diperiksa terlebih dahulu.'
            );
        }

        // Nominal selalu berasal dari database.
        $jumlah = (string) $pembayaran->jumlah_bayar;
        $grossAmountString = bcadd($jumlah, '0', 0);

        if (bccomp($jumlah, $grossAmountString, 2) !== 0) {
            throw new DomainException(
                'Nominal pembayaran harus berupa rupiah bulat.'
            );
        }

        $grossAmount = filter_var(
            $grossAmountString,
            FILTER_VALIDATE_INT
        );

        if ($grossAmount === false || $grossAmount <= 0) {
            throw new DomainException(
                'Nominal pembayaran tidak valid untuk Midtrans.'
            );
        }

        $waktuPembuatanToken = CarbonImmutable::now('UTC');

        $params = [
            'transaction_details' => [
                'order_id' => $pembayaran->order_id,
                'gross_amount' => $grossAmount,
            ],
            'page_expiry' => [
                'duration' => self::DURASI_TOKEN_JAM,
                'unit' => 'hours',
            ],
        ];

        // Meminta token melalui Gateway.
        $token = $this->gateway->mintaToken($params);

        // Periksa ulang status setelah pemanggilan API.
        $pembayaran->refresh();

        if (
            $pembayaran->getRawOriginal('status_transaksi')
            !== StatusTransaksiPembayaran::Pending->value
        ) {
            throw new DomainException(
                'Status transaksi berubah ketika Snap Token sedang dibuat.'
            );
        }

        // Hindari menimpa token yang sudah tersimpan.
        if (filled($pembayaran->snap_token)) {
            if (
                $pembayaran->snap_token_expires_at !== null
                && $pembayaran->snap_token_expires_at->isFuture()
            ) {
                return $pembayaran->snap_token;
            }

            throw new DomainException(
                'Token pembayaran sudah berubah. Silakan muat ulang halaman.'
            );
        }

        $pembayaran->snap_token = $token;
        $pembayaran->snap_token_expires_at = $waktuPembuatanToken
            ->addHours(self::DURASI_TOKEN_JAM);

        $pembayaran->save();

        return $token;
    }
}