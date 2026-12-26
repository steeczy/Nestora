<?php

namespace App\Support;

/**
 * Kontak publik Nestora: nomor telepon dan WhatsApp Click-to-Chat.
 *
 * Satu sumber nomor untuk seluruh komponen kontak publik, yaitu
 * config('services.kontak.public_phone') yang diisi NESTORA_PENGELOLA_NO_HP.
 * Bila nomor kosong atau tidak dapat dinormalisasi, tidak ada tautan maupun
 * nomor yang ditampilkan.
 */
class KontakWhatsapp
{
    public const PESAN_AWAL = 'Halo, saya tertarik dengan kost Nestora. Boleh minta informasi mengenai ketersediaan kamar?';

    public static function tautan(?string $pesan = null): ?string
    {
        $nomor = self::nomor();

        if ($nomor === null) {
            return null;
        }

        return 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan ?? self::PESAN_AWAL);
    }

    /**
     * Tautan telepon untuk perangkat yang mendukung aplikasi telepon.
     */
    public static function tautanTelepon(): ?string
    {
        $nomor = self::nomor();

        return $nomor === null ? null : 'tel:+'.$nomor;
    }

    /**
     * Nomor untuk dibaca pengunjung, misalnya +62 889-8014-3719.
     */
    public static function tampilan(): ?string
    {
        $nomor = self::nomor();

        if ($nomor === null) {
            return null;
        }

        // 62 + 3 digit + 4 digit + 4 digit.
        return sprintf(
            '+62 %s-%s-%s',
            substr($nomor, 2, 3),
            substr($nomor, 5, 4),
            substr($nomor, 9),
        );
    }

    /**
     * Nomor internasional 62... dari konfigurasi, atau null bila tidak valid.
     */
    public static function nomor(): ?string
    {
        $mentah = config('services.kontak.public_phone');

        return self::normalisasi(is_string($mentah) ? $mentah : null);
    }

    /**
     * Normalisasi nomor Indonesia (08..., 8..., +62...) menjadi 62...,
     * atau null jika kosong/tidak valid.
     */
    public static function normalisasi(?string $mentah): ?string
    {
        if (! is_string($mentah) || trim($mentah) === '') {
            return null;
        }

        $digit = preg_replace('/\D+/', '', $mentah) ?? '';

        if (str_starts_with($digit, '0')) {
            $digit = '62'.substr($digit, 1);
        } elseif (str_starts_with($digit, '8')) {
            $digit = '62'.$digit;
        }

        // Panjang wajar nomor Indonesia: 62 + 9..13 digit.
        return str_starts_with($digit, '62') && strlen($digit) >= 11 && strlen($digit) <= 15
            ? $digit
            : null;
    }
}
