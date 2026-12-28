<?php

namespace App\Support;

/**
 * URL Google Maps untuk section lokasi landing page.
 *
 * Semua URL dibentuk dari konfigurasi `nestora.lokasi`; Blade tidak menyusun
 * query string sendiri. Embed tidak memakai API key karena hanya butuh
 * parameter q dengan alamat yang sudah dikonfirmasi.
 */
class LokasiKost
{
    public static function nama(): ?string
    {
        return self::teks(config('nestora.lokasi.nama'));
    }

    public static function alamat(): ?string
    {
        return self::teks(config('nestora.lokasi.alamat'));
    }

    /**
     * Query yang dipakai embed dan tautan rute: alamat lengkap, karena alamat
     * selalu dapat di-resolve sedangkan identifier internal Google belum tentu.
     */
    public static function kueri(): ?string
    {
        return self::alamat();
    }

    public static function embed(): ?string
    {
        $kueri = self::kueri();

        if ($kueri === null) {
            return null;
        }

        return 'https://maps.google.com/maps?'.http_build_query([
            'q' => $kueri,
            'z' => 16,
            'hl' => 'id',
            'output' => 'embed',
        ]);
    }

    /**
     * Tautan rute. Memakai koordinat hasil resolve query bila tersedia agar
     * tujuan penunjuk arah tidak bergantung pada mesin pencari alamat.
     */
    public static function rute(): ?string
    {
        $latitude = self::teks(config('nestora.lokasi.latitude'));
        $longitude = self::teks(config('nestora.lokasi.longitude'));

        $tujuan = $latitude !== null && $longitude !== null
            ? $latitude.','.$longitude
            : self::kueri();

        if ($tujuan === null) {
            return null;
        }

        return 'https://www.google.com/maps/dir/?'.http_build_query([
            'api' => 1,
            'destination' => $tujuan,
        ]);
    }

    /**
     * Tautan "buka di Google Maps" untuk pengunjung yang ingin melihat pin asli.
     */
    public static function peta(): ?string
    {
        $tautan = self::teks(config('nestora.lokasi.tautan_maps'));

        if ($tautan !== null) {
            return $tautan;
        }

        $latitude = self::teks(config('nestora.lokasi.latitude'));
        $longitude = self::teks(config('nestora.lokasi.longitude'));

        if ($latitude === null || $longitude === null) {
            $kueri = self::kueri();

            return $kueri === null ? null : 'https://www.google.com/maps/search/?'.http_build_query([
                'api' => 1,
                'query' => $kueri,
            ]);
        }

        return 'https://www.google.com/maps/search/?'.http_build_query([
            'api' => 1,
            'query' => $latitude.','.$longitude,
        ]);
    }

    private static function teks(mixed $nilai): ?string
    {
        return is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
    }
}
