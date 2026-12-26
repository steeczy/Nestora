<?php

namespace App\Services;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pembuatan transaksi pembayaran online berstatus Pending (NST-010 Fase 1).
 *
 * Service ini hanya menyiapkan record transaksi lokal. Tidak ada HTTP request
 * ke Midtrans, pembuatan snap token, maupun webhook di sini. Nominal selalu
 * berasal dari sisa tagihan di server dan seluruh pemeriksaan dilakukan setelah
 * baris tagihan dikunci agar konsisten dengan pencatatan pembayaran tunai.
 */
class PembayaranOnlineService
{
    public const PESAN_TRANSAKSI_AKTIF = 'Tagihan ini masih memiliki transaksi online aktif. Selesaikan atau tunggu transaksi tersebut terlebih dahulu.';

    private const BATAS_PERCOBAAN_ORDER_ID = 3;

    /**
     * Buat satu transaksi online Pending sebesar seluruh sisa tagihan.
     */
    public function buatPending(Tagihan $tagihan): Pembayaran
    {
        return DB::transaction(function () use ($tagihan): Pembayaran {
            $terkunci = Tagihan::query()
                ->whereKey($tagihan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $sisa = $terkunci->sisaTagihan();

            if (bccomp($sisa, '0.00', 2) <= 0) {
                throw new DomainException('Tagihan ini sudah lunas dan tidak dapat dibuatkan transaksi online.');
            }

            // Midtrans Snap membutuhkan gross_amount berupa integer IDR.
            // Truncate scale 0 lewat bcmath (tanpa float/rounding) lalu
            // pastikan nilai 2 desimal sama persis dengan nilai bulatnya.
            if (bccomp($sisa, bcadd($sisa, '0', 0), 2) !== 0) {
                throw new DomainException('Sisa tagihan memiliki pecahan rupiah sehingga tidak dapat dibayar melalui pembayaran online.');
            }

            if ($this->punyaTransaksiOnlineAktif((int) $terkunci->getKey())) {
                throw new DomainException(self::PESAN_TRANSAKSI_AKTIF);
            }

            foreach (range(1, self::BATAS_PERCOBAAN_ORDER_ID) as $percobaan) {
                try {
                    return Pembayaran::query()->create([
                        'id_tagihan' => $terkunci->getKey(),
                        'tgl_bayar' => null,
                        'jumlah_bayar' => $sisa,
                        'metode' => MetodePembayaran::Online,
                        'bukti_bayar' => null,
                        'status_transaksi' => StatusTransaksiPembayaran::Pending,
                        'order_id' => 'NST-'.Str::ulid(),
                        'status_midtrans' => null,
                        'midtrans_transaction_id' => null,
                        'payment_type' => null,
                        'fraud_status' => null,
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    if ($percobaan === self::BATAS_PERCOBAAN_ORDER_ID) {
                        throw new DomainException('Gagal membuat order_id unik untuk transaksi online. Silakan coba lagi.', 0, $e);
                    }
                }
            }

            throw new DomainException('Gagal membuat transaksi online.');
        });
    }

    /**
 * Gunakan transaksi Pending yang sudah ada,
 * atau buat transaksi baru jika belum ada.
 */
public function buatAtauGunakanPending(Tagihan $tagihan): Pembayaran
{
    try {
        return $this->buatPending($tagihan);
    } catch (DomainException $e) {
        if ($e->getMessage() !== self::PESAN_TRANSAKSI_AKTIF) {
            throw $e;
        }

        $pending = Pembayaran::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('metode', MetodePembayaran::Online->value)
            ->where('status_transaksi', StatusTransaksiPembayaran::Pending->value)
            ->first();

        if ($pending !== null) {
            return $pending;
        }

        // Misalnya transaksi sudah masuk Perlu Ditinjau.
        throw $e;
    }
}

    /**
     * Apakah tagihan masih memiliki transaksi online berstatus aktif.
     */
    public function punyaTransaksiOnlineAktif(int $idTagihan): bool
    {
        return Pembayaran::query()
            ->where('id_tagihan', $idTagihan)
            ->where('metode', MetodePembayaran::Online->value)
            ->whereIn('status_transaksi', [
                StatusTransaksiPembayaran::Pending->value,
                StatusTransaksiPembayaran::PerluDitinjau->value,
            ])
            ->exists();
    }

    /**
     * Guard bersama agar pembayaran tunai tidak dibuat saat ada transaksi
     * online aktif. Dipanggil di dalam transaksi setelah baris tagihan dikunci.
     */
    public function pastikanTanpaTransaksiOnlineAktif(Tagihan $tagihan): void
    {
        if ($this->punyaTransaksiOnlineAktif((int) $tagihan->getKey())) {
            throw new DomainException(self::PESAN_TRANSAKSI_AKTIF);
        }
    }
}
