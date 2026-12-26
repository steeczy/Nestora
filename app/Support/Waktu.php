<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Konversi timestamp UTC database ke zona tampilan operasional (WIB).
 */
final class Waktu
{
    public const ZONA_TAMPILAN = 'Asia/Jakarta';

    public static function keWib(?DateTimeInterface $waktu): ?CarbonImmutable
    {
        if ($waktu === null) {
            return null;
        }

        return CarbonImmutable::instance($waktu)->setTimezone(self::ZONA_TAMPILAN);
    }
}
