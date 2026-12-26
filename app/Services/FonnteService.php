<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien HTTP untuk Fonnte Send Message API.
 *
 * Token dikirim langsung pada header Authorization (tanpa awalan Bearer).
 * Hasil diklasifikasikan menjadi:
 * - queued: Fonnte menerima permintaan (status true), bukan berarti terkirim.
 * - failed: penolakan eksplisit dari Fonnte (HTTP 4xx / status false).
 * - unknown: timeout, koneksi terputus, HTTP 5xx, atau respons tak terbaca;
 *   pengiriman tidak boleh diulang otomatis karena hasilnya ambigu.
 */
class FonnteService
{
    /**
     * @return array{status: string, provider_message_id: ?string, provider_request_id: ?string, respons: array<string, mixed>|null, error: ?string}
     */
    public function kirim(string $target, string $pesan): array
    {
        $token = trim((string) config('services.fonnte.token', ''));

        if ($token === '') {
            return $this->hasil('failed', error: 'Token Fonnte belum dikonfigurasi.');
        }

        $baseUrl = rtrim((string) config('services.fonnte.base_url', 'https://api.fonnte.com'), '/');
        $timeout = max(1, (int) config('services.fonnte.timeout', 10));

        try {
            $response = Http::withHeaders(['Authorization' => $token])
                ->connectTimeout(min(5, $timeout))
                ->timeout($timeout)
                ->post($baseUrl.'/send', [
                    'target' => $target,
                    'message' => $pesan,
                    'preview' => false,
                ]);
        } catch (ConnectionException $e) {
            return $this->hasil('unknown', error: 'Koneksi ke Fonnte bermasalah: '.class_basename($e));
        } catch (Throwable $e) {
            return $this->hasil('unknown', error: 'Permintaan Fonnte gagal: '.class_basename($e));
        }

        $json = null;

        try {
            $json = $response->json();
        } catch (Throwable) {
            $json = null;
        }

        $respons = is_array($json) ? $this->sanitasi($json) : null;

        if ($response->serverError()) {
            return $this->hasil('unknown', respons: $respons, error: 'Fonnte mengembalikan HTTP '.$response->status().'.');
        }

        if ($response->clientError()) {
            return $this->hasil('failed', respons: $respons, error: 'Fonnte menolak permintaan (HTTP '.$response->status().').');
        }

        if (! is_array($json) || ! array_key_exists('status', $json)) {
            return $this->hasil('unknown', respons: $respons, error: 'Respons Fonnte tidak dapat dibaca.');
        }

        if ($json['status'] !== true) {
            $reason = is_string($json['reason'] ?? null) ? $json['reason'] : 'Permintaan ditolak Fonnte.';

            return $this->hasil('failed', respons: $respons, error: mb_substr($reason, 0, 255));
        }

        $id = $json['id'] ?? null;
        $providerMessageId = is_array($id)
            ? (count($id) === 1 && is_scalar($id[0]) ? (string) $id[0] : null)
            : (is_scalar($id) ? (string) $id : null);

        $requestId = $json['requestid'] ?? null;

        return $this->hasil(
            'queued',
            providerMessageId: $providerMessageId,
            providerRequestId: is_scalar($requestId) ? (string) $requestId : null,
            respons: $respons,
        );
    }

    /**
     * @param  array<string, mixed>|null  $respons
     * @return array{status: string, provider_message_id: ?string, provider_request_id: ?string, respons: array<string, mixed>|null, error: ?string}
     */
    private function hasil(
        string $status,
        ?string $providerMessageId = null,
        ?string $providerRequestId = null,
        ?array $respons = null,
        ?string $error = null,
    ): array {
        return [
            'status' => $status,
            'provider_message_id' => $providerMessageId,
            'provider_request_id' => $providerRequestId,
            'respons' => $respons,
            'error' => $error,
        ];
    }

    /**
     * Ambil hanya field ringkas yang aman untuk disimpan (bukan dump/token).
     *
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    private function sanitasi(array $json): array
    {
        $hasil = [];

        foreach (['status', 'process', 'detail', 'reason', 'requestid', 'id', 'target'] as $kunci) {
            if (array_key_exists($kunci, $json)) {
                $nilai = $json[$kunci];

                $hasil[$kunci] = match (true) {
                    is_bool($nilai), is_int($nilai), is_float($nilai), $nilai === null => $nilai,
                    is_string($nilai) => mb_substr($nilai, 0, 255),
                    is_array($nilai) => array_slice(array_map(
                        fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 100) : null,
                        $nilai,
                    ), 0, 10),
                    default => null,
                };
            }
        }

        return $hasil;
    }
}
