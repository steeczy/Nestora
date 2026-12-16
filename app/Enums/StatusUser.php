<?php

namespace App\Enums;

/**
 * Status akun pengguna.
 *
 * "Menunggu Aktivasi" berasal dari Activity Diagram Pembuatan Akun Penghuni
 * (SRS hal. 48): akun dibuat dengan status Menunggu Aktivasi, lalu menjadi aktif
 * setelah penghuni mengatur kata sandi melalui tautan aktivasi (FR-05f).
 */
enum StatusUser: string
{
    case MenungguAktivasi = 'menunggu_aktivasi';
    case Aktif = 'aktif';

    public function label(): string
    {
        return match ($this) {
            self::MenungguAktivasi => 'Menunggu Aktivasi',
            self::Aktif => 'Aktif',
        };
    }

    public function badgeClass(): string
    {
        return match ($this) {
            self::MenungguAktivasi => 'badge-soft-beige',
            self::Aktif => 'badge-soft-sage',
        };
    }
}
