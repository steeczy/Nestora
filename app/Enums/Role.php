<?php

namespace App\Enums;

/**
 * Peran pengguna sesuai SRS §4.1 FR-01 dan ERD entitas User (§4.5.1 hal. 62).
 *
 * SRS menyebut tiga kategori pengguna (Calon Penghuni, Pengelola Kost, Penghuni),
 * tetapi hanya dua yang memiliki akun. Calon Penghuni mengajukan reservasi tanpa
 * akun (§6.1.a.6), sehingga tidak menjadi nilai role di tabel users.
 */
enum Role: string
{
    case Pengelola = 'pengelola';
    case Penghuni = 'penghuni';

    public function label(): string
    {
        return match ($this) {
            self::Pengelola => 'Pengelola Kost',
            self::Penghuni => 'Penghuni',
        };
    }
}
