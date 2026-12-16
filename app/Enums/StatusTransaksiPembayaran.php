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
    case Pending = 'pending';
    case Berhasil = 'berhasil';
    case Gagal = 'gagal';
    case Kedaluwarsa = 'kedaluwarsa';
    case Dibatalkan = 'dibatalkan';
    case PerluDitinjau = 'perlu_ditinjau';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu Pembayaran',
            self::Berhasil => 'Berhasil',
            self::Gagal => 'Gagal',
            self::Kedaluwarsa => 'Kedaluwarsa',
            self::Dibatalkan => 'Dibatalkan',
            self::PerluDitinjau => 'Perlu Ditinjau',
        };
    }
}
