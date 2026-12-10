<?php

namespace App\Enums;

/**
 * Status keputusan atas sebuah pemesanan (NST-004).
 *
 * Terpisah dari StatusSewa: enum ini menjawab "apakah pengajuan diterima",
 * bukan "apakah kamar sedang dihuni".
 */
enum StatusPemesanan: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Menunggu => 'badge-soft-beige',
            self::Disetujui => 'badge-soft-sage',
            self::Ditolak => 'bg-secondary-subtle text-secondary-emphasis',
        };
    }

    /**
     * Pemesanan hanya boleh diputuskan sekali.
     */
    public function masihMenunggu(): bool
    {
        return $this === self::Menunggu;
    }
}
