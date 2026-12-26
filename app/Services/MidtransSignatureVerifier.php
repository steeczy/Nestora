<?php

namespace App\Services;

/**
 * Verifikasi signature notifikasi webhook Midtrans (NST-010 Fase 2).
 *
 * Signature dihitung dari nilai mentah order_id + status_code + gross_amount
 * + Signature Secret Key. Nilai gross_amount tidak boleh dinormalisasi sebelum
 * verifikasi. Perbandingan memakai hash_equals agar tidak rentan timing attack.
 */
class MidtransSignatureVerifier
{
    public function secretTersedia(): bool
    {
        return trim((string) config('services.midtrans.signature_secret_key', '')) !== '';
    }

    public function verifikasi(
        string $orderId,
        string $statusCode,
        string $grossAmount,
        string $signatureKey,
    ): bool {
        $secret = trim((string) config('services.midtrans.signature_secret_key', ''));

        if ($secret === '' || $signatureKey === '') {
            return false;
        }

        if (preg_match('/^[a-f0-9]{128}$/i', $signatureKey) !== 1) {
            return false;
        }

        $dihitung = hash('sha512', $orderId.$statusCode.$grossAmount.$secret);

        return hash_equals($dihitung, $signatureKey);
    }
}
