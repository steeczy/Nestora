<?php

namespace App\Services;

use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pemrosesan notifikasi webhook Midtrans (NST-010 Fase 2).
 *
 * Hanya memperbarui record pembayaran online Pending yang sudah dibuat oleh
 * PembayaranOnlineService. Tidak membuat pembayaran baru, tidak memanggil
 * API Midtrans, dan tidak mengirim notifikasi di luar transisi ke Berhasil.
 */
class MidtransNotificationService
{
    private const STATUS_REVERSAL = [
        'refund',
        'partial_refund',
        'chargeback',
        'partial_chargeback',
        'deny',
    ];

    public function __construct(
        private readonly StatusTagihanService $statusTagihanService,
        private readonly NotifikasiService $notifikasiService,
    ) {}

    /**
     * Proses payload yang sudah lolos validasi bentuk dan signature.
     *
     * @return string diproses|duplikat|diabaikan|tidak_ditemukan
     */
    public function proses(array $payload): string
    {
        $orderId = (string) $payload['order_id'];
        $statusCode = (string) $payload['status_code'];
        $grossAmount = (string) $payload['gross_amount'];
        $transactionStatus = (string) $payload['transaction_status'];
        $transactionId = $this->nilaiOpsional($payload, 'transaction_id');
        $paymentType = $this->nilaiOpsional($payload, 'payment_type');
        $fraudStatus = $this->nilaiOpsional($payload, 'fraud_status');

        $awal = Pembayaran::query()
            ->where('order_id', $orderId)
            ->first(['id_pembayaran', 'id_tagihan']);

        if ($awal === null) {
            $this->logWarning('Notifikasi Midtrans valid tetapi order_id tidak ditemukan.', [
                'order_id' => $orderId,
                'transaction_id' => $transactionId,
                'transaction_status' => $transactionStatus,
            ]);

            return 'tidak_ditemukan';
        }

        $idTagihan = (int) $awal->id_tagihan;

        return DB::transaction(function () use (
            $idTagihan,
            $orderId,
            $statusCode,
            $grossAmount,
            $transactionStatus,
            $transactionId,
            $paymentType,
            $fraudStatus,
            $payload,
        ): string {
            $tagihan = Tagihan::query()
                ->whereKey($idTagihan)
                ->lockForUpdate()
                ->first();

            if ($tagihan === null) {
                return $this->abaikan($orderId, $transactionStatus, 'tagihan tidak ditemukan');
            }

            $pembayaran = Pembayaran::query()
                ->where('order_id', $orderId)
                ->lockForUpdate()
                ->first();

            if ($pembayaran === null) {
                return $this->abaikan($orderId, $transactionStatus, 'transaksi tidak ditemukan setelah lock');
            }

            if ($pembayaran->getRawOriginal('metode') !== 'online'
                || (int) $pembayaran->id_tagihan !== (int) $tagihan->getKey()) {
                return $this->abaikan($orderId, $transactionStatus, 'transaksi bukan pembayaran online pada tagihan terkait');
            }

            if (preg_match('/^\d+(\.\d{1,2})?$/', $grossAmount) !== 1
                || bccomp(bcadd($grossAmount, '0', 2), (string) $pembayaran->jumlah_bayar, 2) !== 0) {
                return $this->abaikan($orderId, $transactionStatus, 'gross_amount tidak sesuai jumlah_bayar lokal');
            }

            $sebelum = StatusTransaksiPembayaran::tryFrom((string) $pembayaran->getRawOriginal('status_transaksi'))
                ?? StatusTransaksiPembayaran::PerluDitinjau;
            $dipetakan = $this->petakanStatus($transactionStatus, $statusCode, $fraudStatus);

            $baru = $this->tentukanStatusBaru($sebelum, $dipetakan, $transactionStatus);

            $konflikTransaksiId = $transactionId !== null && Pembayaran::query()
                ->where('midtrans_transaction_id', $transactionId)
                ->whereKeyNot($pembayaran->getKey())
                ->exists();

            if ($konflikTransaksiId && $baru === StatusTransaksiPembayaran::Berhasil) {
                $baru = StatusTransaksiPembayaran::PerluDitinjau;
                $this->logWarning('Notifikasi Midtrans memiliki transaction_id yang bertentangan.', [
                    'order_id' => $orderId,
                    'transaction_id' => $transactionId,
                    'transaction_status' => $transactionStatus,
                ]);
            }

            $totalSetelah = $this->totalBerhasilSetelah($tagihan, $pembayaran, $baru);

            if ($baru === StatusTransaksiPembayaran::Berhasil
                && bccomp($totalSetelah, (string) $tagihan->nominal_tagihan, 2) > 0) {
                $baru = StatusTransaksiPembayaran::PerluDitinjau;
                $this->logWarning('Notifikasi Midtrans melebihi sisa tagihan; masuk perlu ditinjau.', [
                    'order_id' => $orderId,
                    'transaction_id' => $transactionId,
                    'transaction_status' => $transactionStatus,
                ]);
            }

            if ($baru === $sebelum) {
                $statusMidtrans = $this->batasiStatusMidtrans($transactionStatus);
                $ubahMetadata = $sebelum !== StatusTransaksiPembayaran::Berhasil
                    || in_array($transactionStatus, ['settlement', 'capture', ...self::STATUS_REVERSAL], true);

                if ($ubahMetadata && $pembayaran->status_midtrans !== $statusMidtrans) {
                    $pembayaran->status_midtrans = $statusMidtrans;
                }

                if (! $konflikTransaksiId && $transactionId !== null
                    && $pembayaran->midtrans_transaction_id !== $transactionId) {
                    $pembayaran->midtrans_transaction_id = $transactionId;
                }

                if ($paymentType !== null && $pembayaran->payment_type !== $paymentType) {
                    $pembayaran->payment_type = $paymentType;
                }

                if ($fraudStatus !== null && $pembayaran->fraud_status !== $fraudStatus) {
                    $pembayaran->fraud_status = $fraudStatus;
                }

                if ($sebelum === StatusTransaksiPembayaran::Berhasil && $pembayaran->tgl_bayar === null) {
                    $pembayaran->tgl_bayar = $this->tentukanTanggalBerhasil($payload);
                }

                if ($pembayaran->isDirty()) {
                    $pembayaran->save();
                }

                Log::info('Notifikasi Midtrans duplikat diterima.', [
                    'order_id' => $orderId,
                    'transaction_id' => $transactionId,
                    'transaction_status' => $transactionStatus,
                ]);

                return 'duplikat';
            }

            $pembayaran->status_transaksi = $baru;
            $pembayaran->status_midtrans = $this->batasiStatusMidtrans($transactionStatus);

            if (! $konflikTransaksiId && $transactionId !== null) {
                $pembayaran->midtrans_transaction_id = $transactionId;
            }

            if ($paymentType !== null) {
                $pembayaran->payment_type = $paymentType;
            }

            if ($fraudStatus !== null) {
                $pembayaran->fraud_status = $fraudStatus;
            }

            $menjadiBerhasil = $sebelum !== StatusTransaksiPembayaran::Berhasil
                && $baru === StatusTransaksiPembayaran::Berhasil;

            if ($menjadiBerhasil) {
                $pembayaran->tgl_bayar = $this->tentukanTanggalBerhasil($payload);
            }

            $pembayaran->save();

            if ($menjadiBerhasil || $sebelum === StatusTransaksiPembayaran::Berhasil) {
                $statusTagihan = $this->statusTagihanService->tentukanStatus($tagihan, $totalSetelah);
                $tagihan->status_tagihan = $statusTagihan;
                $tagihan->save();
            }

            if ($menjadiBerhasil) {
                $sisa = bcsub((string) $tagihan->nominal_tagihan, $totalSetelah, 2);
                if (bccomp($sisa, '0.00', 2) < 0) {
                    $sisa = '0.00';
                }

                $this->notifikasiService->kirimPembayaranOnlineDiterima(
                    $tagihan,
                    (string) $pembayaran->jumlah_bayar,
                    $sisa,
                );
            }

            return 'diproses';
        });
    }

    private function tentukanStatusBaru(
        StatusTransaksiPembayaran $sebelum,
        StatusTransaksiPembayaran $dipetakan,
        string $transactionStatus,
    ): StatusTransaksiPembayaran {
        if ($sebelum === StatusTransaksiPembayaran::Berhasil) {
            if ($dipetakan === StatusTransaksiPembayaran::Berhasil) {
                return $sebelum;
            }

            if (in_array($transactionStatus, self::STATUS_REVERSAL, true)
                || in_array($transactionStatus, ['capture', 'settlement'], true)) {
                return StatusTransaksiPembayaran::PerluDitinjau;
            }

            // Notifikasi lama (pending/gagal/kedaluwarsa/dibatalkan) tidak
            // boleh menurunkan transaksi yang sudah Berhasil.
            return StatusTransaksiPembayaran::Berhasil;
        }

        if ($sebelum === StatusTransaksiPembayaran::PerluDitinjau) {
            return StatusTransaksiPembayaran::PerluDitinjau;
        }

        if (in_array($sebelum, [
            StatusTransaksiPembayaran::Gagal,
            StatusTransaksiPembayaran::Kedaluwarsa,
            StatusTransaksiPembayaran::Dibatalkan,
        ], true)) {
            if ($dipetakan === StatusTransaksiPembayaran::Berhasil) {
                return StatusTransaksiPembayaran::PerluDitinjau;
            }

            if ($dipetakan === StatusTransaksiPembayaran::Pending) {
                return $sebelum;
            }

            return $dipetakan;
        }

        // Status awal Pending mengikuti pemetaan notifikasi.
        return $dipetakan;
    }

    private function petakanStatus(
        string $transactionStatus,
        string $statusCode,
        ?string $fraudStatus,
    ): StatusTransaksiPembayaran {
        return match ($transactionStatus) {
            'pending' => StatusTransaksiPembayaran::Pending,
            'capture', 'settlement' => $this->petakanStatusSukses($statusCode, $fraudStatus),
            'deny', 'failure' => StatusTransaksiPembayaran::Gagal,
            'expire' => StatusTransaksiPembayaran::Kedaluwarsa,
            'cancel' => StatusTransaksiPembayaran::Dibatalkan,
            'refund', 'partial_refund', 'chargeback', 'partial_chargeback', 'authorize' => StatusTransaksiPembayaran::PerluDitinjau,
            default => StatusTransaksiPembayaran::PerluDitinjau,
        };
    }

    private function petakanStatusSukses(string $statusCode, ?string $fraudStatus): StatusTransaksiPembayaran
    {
        if ($fraudStatus === 'deny') {
            return StatusTransaksiPembayaran::Gagal;
        }

        if ($fraudStatus !== null && $fraudStatus !== 'accept') {
            return StatusTransaksiPembayaran::PerluDitinjau;
        }

        if ($statusCode !== '200') {
            return StatusTransaksiPembayaran::PerluDitinjau;
        }

        return StatusTransaksiPembayaran::Berhasil;
    }

    private function totalBerhasilSetelah(
        Tagihan $tagihan,
        Pembayaran $pembayaran,
        StatusTransaksiPembayaran $statusBaru,
    ): string {
        $totalLain = $tagihan->pembayaran()
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->whereKeyNot($pembayaran->getKey())
            ->sum('jumlah_bayar');

        $total = bcadd((string) $totalLain, '0', 2);

        if ($statusBaru === StatusTransaksiPembayaran::Berhasil) {
            $total = bcadd($total, (string) $pembayaran->jumlah_bayar, 2);
        }

        return $total;
    }

    private function tentukanTanggalBerhasil(array $payload): string
    {
        $settlementTime = $this->nilaiOpsional($payload, 'settlement_time');

        if ($settlementTime !== null
            && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $settlementTime) === 1) {
            $tanggal = CarbonImmutable::createFromFormat(
                '!Y-m-d H:i:s',
                $settlementTime,
                PemesananService::ZONA_WAKTU,
            );

            if ($tanggal !== false && $tanggal->format('Y-m-d H:i:s') === $settlementTime) {
                return $tanggal->toDateString();
            }
        }

        return CarbonImmutable::now(PemesananService::ZONA_WAKTU)->toDateString();
    }

    private function nilaiOpsional(array $payload, string $key): ?string
    {
        if (! array_key_exists($key, $payload) || ! is_string($payload[$key])) {
            return null;
        }

        $nilai = trim($payload[$key]);

        return $nilai === '' ? null : $nilai;
    }

    private function batasiStatusMidtrans(string $transactionStatus): ?string
    {
        if ($transactionStatus === '') {
            return null;
        }

        return mb_substr($transactionStatus, 0, 30);
    }

    private function abaikan(string $orderId, string $transactionStatus, string $alasan): string
    {
        $this->logWarning('Notifikasi Midtrans diabaikan.', [
            'order_id' => $orderId,
            'transaction_status' => $transactionStatus,
            'alasan' => $alasan,
        ]);

        return 'diabaikan';
    }

    /**
     * @param  array<string, mixed>  $konteks
     */
    private function logWarning(string $pesan, array $konteks): void
    {
        Log::warning($pesan, $konteks);
    }
}
