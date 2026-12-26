<?php

namespace App\Support;

/**
 * Normalisasi alamat email agar pemeriksaan duplikat dan penerima email
 * konsisten: trim spasi dan lowercase.
 *
 * Unique index users.email bersifat case-sensitive di MySQL, sehingga dua
 * variasi huruf besar/kecil dapat membuat akun ganda bila alamat tidak
 * dinormalisasi lebih dulu.
 */
class Email
{
    public static function normalisasi(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $rapi = strtolower(trim($email));

        return filter_var($rapi, FILTER_VALIDATE_EMAIL) === false ? null : $rapi;
    }
}
