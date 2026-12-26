<?php

namespace App\Http\Controllers;

use App\Services\MidtransNotificationService;
use App\Services\MidtransSignatureVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Endpoint publik notifikasi webhook Midtrans (NST-010 Fase 2).
 *
 * Tidak memakai autentikasi aplikasi; keabsahan permintaan dibuktikan melalui
 * signature SHA-512. Respons selalu JSON tanpa redirect agar Midtrans dapat
 * membedakan notifikasi sukses, duplikat, payload salah, dan gangguan server.
 */
class MidtransNotificationController extends Controller
{
    public function __construct(
        private readonly MidtransSignatureVerifier $verifier,
        private readonly MidtransNotificationService $service,
    ) {}

    public function handle(Request $request): JsonResponse
    {
        if (! $this->verifier->secretTersedia()) {
            Log::error('Webhook Midtrans ditolak: Signature Secret Key belum dikonfigurasi.');

            return response()->json(['message' => 'Layanan pembayaran belum dikonfigurasi.'], 503);
        }

        $payload = $request->all();

        $wajib = ['order_id', 'status_code', 'gross_amount', 'signature_key', 'transaction_status'];

        foreach ($wajib as $key) {
            if (! array_key_exists($key, $payload) || ! is_string($payload[$key]) || trim($payload[$key]) === '') {
                return response()->json(['message' => 'Payload notifikasi tidak lengkap.'], 400);
            }
        }

        if (array_key_exists('currency', $payload)
            && $payload['currency'] !== 'IDR') {
            return response()->json(['message' => 'Currency tidak didukung.'], 400);
        }

        if (! $this->verifier->verifikasi(
            $payload['order_id'],
            $payload['status_code'],
            $payload['gross_amount'],
            $payload['signature_key'],
        )) {
            Log::warning('Webhook Midtrans ditolak: signature tidak valid.', [
                'order_id' => $payload['order_id'],
                'transaction_status' => $payload['transaction_status'],
            ]);

            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        try {
            $hasil = $this->service->proses($payload);
        } catch (Throwable $e) {
            Log::error('Webhook Midtrans gagal diproses karena gangguan server.', [
                'order_id' => $payload['order_id'],
                'transaction_status' => $payload['transaction_status'],
                'exception' => $e::class,
            ]);

            return response()->json(['message' => 'Terjadi gangguan server.'], 500);
        }

        return response()->json(['message' => 'Notifikasi diterima.', 'hasil' => $hasil], 200);
    }
}
