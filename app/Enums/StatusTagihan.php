<?php

namespace App\Enums;

enum StatusTagihan: string
{
    case BelumDibayar = 'belum_dibayar';
    case Terlambat = 'terlambat';
    case Lunas = 'lunas';

    public function label(): string
    {
        return match ($this) {
            self::BelumDibayar => 'Belum Dibayar',
            self::Terlambat => 'Terlambat',
            self::Lunas => 'Lunas',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::BelumDibayar => 'badge-soft-beige',
            self::Terlambat => 'bg-danger-subtle text-danger-emphasis',
            self::Lunas => 'badge-soft-sage',
        };
    }
}
