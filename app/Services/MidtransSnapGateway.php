<?php

namespace App\Services;

use DomainException;
use Midtrans\Config;
use Midtrans\Snap;

class MidtransSnapGateway
{
    /**
     * Meminta Snap Token melalui API Midtrans.
     */
    public function mintaToken(array $params): string
    {
        $serverKey = config('services.midtrans.server_key');

        if (blank($serverKey)) {
            throw new DomainException(
                'Server Key Midtrans belum dikonfigurasi.'
            );
        }

        Config::$serverKey = $serverKey;
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;

        // Mengatur batas waktu koneksi dan request.
        $curlOptions = Config::$curlOptions;

        $curlOptions[CURLOPT_CONNECTTIMEOUT] = 10;
        $curlOptions[CURLOPT_TIMEOUT] = 30;

        // Midtrans SDK mengharapkan key HTTPHEADER tersedia.
        $curlOptions[CURLOPT_HTTPHEADER] =
            $curlOptions[CURLOPT_HTTPHEADER] ?? [];

        Config::$curlOptions = $curlOptions;

        $token = Snap::getSnapToken($params);

        if (! is_string($token) || trim($token) === '') {
            throw new DomainException(
                'Midtrans tidak menghasilkan Snap Token.'
            );
        }

        return $token;
    }
}
