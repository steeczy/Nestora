<?php

namespace App\Enums;

/**
 * Metode pembayaran tagihan (NST-009). Metode online ditambahkan pada NST-010.
 */
enum MetodePembayaran: string
{
    case Tunai = 'tunai';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::Online => 'Online',
        };
    }
}
