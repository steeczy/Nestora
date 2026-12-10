<?php

namespace App\Enums;

/**
 * Status masa sewa pada satu detail pemesanan (NST-004, ERD SRS §4.5.1).
 *
 * Siklus hunian terpisah dari StatusPemesanan. Pada NST-004 hanya nilai
 * Dipesan yang dipakai; Aktif dan Selesai disiapkan untuk check-in/check-out
 * pada tahap berikutnya.
 */
enum StatusSewa: string
{
    case Dipesan = 'dipesan';
    case Aktif = 'aktif';
    case Selesai = 'selesai';

    public function label(): string
    {
        return match ($this) {
            self::Dipesan => 'Dipesan',
            self::Aktif => 'Aktif',
            self::Selesai => 'Selesai',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Dipesan => 'badge-soft-beige',
            self::Aktif => 'badge-soft-sage',
            self::Selesai => 'bg-secondary-subtle text-secondary-emphasis',
        };
    }
}
