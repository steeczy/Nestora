<?php

namespace App\Support;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use App\Models\Pembayaran;

/**
 * Label aman untuk nilai mentah metode dan status transaksi pembayaran (NST-014).
 *
 * Nilai database dibaca lewat getRawOriginal() agar nilai yang belum memiliki
 * case enum (mis. data online sebelum NST-010) tidak memicu ValueError.
 */
class LabelPembayaran
{
    public static function metode(Pembayaran $pembayaran): string
    {
        $raw = (string) $pembayaran->getRawOriginal('metode');

        return match ($raw) {
            MetodePembayaran::Tunai->value => MetodePembayaran::Tunai->label(),
            default => self::format($raw),
        };
    }

    public static function statusTransaksi(Pembayaran $pembayaran): string
    {
        $raw = (string) $pembayaran->getRawOriginal('status_transaksi');

        return match ($raw) {
            StatusTransaksiPembayaran::Berhasil->value => StatusTransaksiPembayaran::Berhasil->label(),
            default => self::format($raw),
        };
    }

    private static function format(string $raw): string
    {
        $bersih = trim($raw);

        if ($bersih === '') {
            return '-';
        }

        return ucwords(str_replace('_', ' ', $bersih));
    }
}
