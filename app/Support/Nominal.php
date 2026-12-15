<?php

namespace App\Support;

use DomainException;

/**
 * Pembacaan nominal uang menjadi string desimal 2 angka.
 *
 * Dipakai bersama TagihanService dan PembayaranService agar aturan pembacaan
 * nominal tidak berbeda antar fitur. Seluruh aritmetika memakai bcmath; tidak
 * ada konversi floating-point pada jalur perhitungan.
 */
final class Nominal
{
    public static function parse(mixed $nilai, string $label): string
    {
        if (! is_string($nilai) && ! is_int($nilai) && ! is_float($nilai)) {
            throw new DomainException("Nominal {$label} tidak dapat dibaca.");
        }

        $teks = trim((string) $nilai);

        if (preg_match('/^-?\d+(\.\d+)?$/', $teks) !== 1) {
            throw new DomainException("Nominal {$label} tidak valid.");
        }

        $nominal = bcadd($teks, '0', 2);

        if (bccomp($nominal, '0.00', 2) <= 0) {
            throw new DomainException("Nominal {$label} harus lebih dari nol.");
        }

        return $nominal;
    }
}
