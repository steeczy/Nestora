<?php

namespace App\Enums;

/**
 * Status pengajuan check-in/check-out pada satu detail pemesanan (NST-006).
 *
 * Dipakai untuk kolom status_pengajuan_checkin dan status_pengajuan_checkout.
 * Terpisah dari StatusSewa: enum ini menjawab "apakah pengajuan diterima",
 * bukan "apakah kamar sedang dihuni". Disimpan sebagai varchar(20), bukan
 * native ENUM database, mengikuti konvensi enum lain di project.
 */
enum StatusPengajuan: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return match ($this) {
            self::Menunggu => 'Menunggu Verifikasi',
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
}
