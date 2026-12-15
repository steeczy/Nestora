<?php

namespace App\Enums;

/**
 * Status satu transaksi pembayaran (NST-009).
 *
 * Hanya transaksi Berhasil yang mengurangi sisa tagihan. Nilai lain (pending,
 * gagal, kedaluwarsa) ditambahkan pada pembayaran online NST-010.
 */
enum StatusTransaksiPembayaran: string
{
    case Berhasil = 'berhasil';

    public function label(): string
    {
        return match ($this) {
            self::Berhasil => 'Berhasil',
        };
    }
}
