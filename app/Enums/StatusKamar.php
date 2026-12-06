<?php

namespace App\Enums;

/**
 * Status ketersediaan kamar pada sistem Nestora.
 */
enum StatusKamar: string
{
    case Kosong = 'kosong';
    case Dipesan = 'dipesan';
    case Terisi = 'terisi';

    public function label(): string
    {
        return match ($this) {
            self::Kosong => 'Kosong',
            self::Dipesan => 'Dipesan',
            self::Terisi => 'Terisi',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::Kosong => 'badge-soft-sage',
            self::Dipesan => 'badge-soft-beige',
            self::Terisi => 'bg-secondary-subtle text-secondary-emphasis',
        };
    }
}
