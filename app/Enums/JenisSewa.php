<?php

namespace App\Enums;

/**
 * Jenis sewa yang ditawarkan beserta kolom tarif kamar yang dipakai.
 *
 * Pemetaan ini satu-satunya sumber kebenaran untuk menerjemahkan input
 * pengguna menjadi kolom harga di tabel kamar, sehingga tidak ada string
 * kolom yang dikarang di controller atau view.
 */
enum JenisSewa: string
{
    case Harian = 'harian';
    case Mingguan = 'mingguan';
    case Bulanan = 'bulanan';

    public function label(): string
    {
        return match ($this) {
            self::Harian => 'Harian',
            self::Mingguan => 'Mingguan',
            self::Bulanan => 'Bulanan',
        };
    }

    /**
     * Kolom tarif pada tabel kamar untuk jenis sewa ini.
     */
    public function kolomTarif(): string
    {
        return match ($this) {
            self::Harian => 'harga_harian',
            self::Mingguan => 'harga_mingguan',
            self::Bulanan => 'harga_bulanan',
        };
    }

    /**
     * Satuan periode untuk ditampilkan, mis. "3 minggu".
     */
    public function satuan(): string
    {
        return match ($this) {
            self::Harian => 'hari',
            self::Mingguan => 'minggu',
            self::Bulanan => 'bulan',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function pilihan(): array
    {
        $daftar = [];

        foreach (self::cases() as $case) {
            $daftar[$case->value] = $case->label();
        }

        return $daftar;
    }
}
