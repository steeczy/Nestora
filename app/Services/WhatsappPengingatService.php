<?php

namespace App\Services;

use App\Models\Kamar;
use App\Models\PengirimanWhatsapp;
use App\Models\Tagihan;
use App\Models\User;
use App\Support\KontakWhatsapp;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Pengiriman pengingat tagihan via WhatsApp (Fonnte) untuk satu tagihan.
 *
 * Idempotensi memakai unique (id_tagihan, jenis) pada tabel
 * pengiriman_whatsapp, terpisah dari deduplikasi Notifikasi internal.
 * Satu record = satu percobaan kirim; status queued/failed/unknown tidak
 * dikirim ulang otomatis.
 */
class WhatsappPengingatService
{
    public function __construct(private readonly FonnteService $fonnte) {}

    /**
     * @return 'dilewati'|'queued'|'failed'|'unknown'
     */
    public function kirimUntukTagihan(Tagihan $tagihan, string $jenis, string $sisa): string
    {
        if (! config('services.fonnte.enabled', false)) {
            return 'dilewati';
        }

        if (trim((string) config('services.fonnte.token', '')) === '') {
            return 'dilewati';
        }

        $publicUrl = $this->publicUrl();

        if ($publicUrl === null) {
            return 'dilewati';
        }

        if (bccomp($sisa, '0.00', 2) <= 0) {
            return 'dilewati';
        }

        $tagihan->loadMissing(['detailPemesanan.kamar', 'detailPemesanan.pemesanan']);
        $pemesanan = $tagihan->detailPemesanan?->pemesanan;

        if ($pemesanan?->id_user === null) {
            return 'dilewati';
        }

        $user = User::query()->find($pemesanan->id_user);

        if ($user === null || ! $user->persetujuan_whatsapp) {
            return 'dilewati';
        }

        $target = KontakWhatsapp::normalisasi($user->no_hp);

        if ($target === null) {
            return 'dilewati';
        }

        $sekarang = now('UTC');

        $tersisip = DB::table('pengiriman_whatsapp')->insertOrIgnore([
            'id_tagihan' => $tagihan->getKey(),
            'id_user' => $user->getKey(),
            'jenis' => $jenis,
            'target' => Crypt::encryptString($target),
            'status' => 'pending',
            'terakhir_dicoba_at' => $sekarang,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        if ($tersisip === 0) {
            return 'dilewati';
        }

        $pengiriman = PengirimanWhatsapp::query()
            ->where('id_tagihan', $tagihan->getKey())
            ->where('jenis', $jenis)
            ->firstOrFail();

        $pesan = $this->susunPesan($tagihan, $user, $jenis, $sisa, $publicUrl);
        $hasil = $this->fonnte->kirim($target, $pesan);

        $pengiriman->status = $hasil['status'];
        $pengiriman->provider_message_id = $hasil['provider_message_id'];
        $pengiriman->provider_request_id = $hasil['provider_request_id'];
        $pengiriman->respons = $hasil['respons'];
        $pengiriman->error = $hasil['error'];
        $pengiriman->save();

        return $hasil['status'];
    }

    /**
     * URL publik valid (http/https, bukan localhost/IP privat), atau null.
     */
    private function publicUrl(): ?string
    {
        $mentah = config('nestora.public_url');

        if (! is_string($mentah) || trim($mentah) === '') {
            return null;
        }

        $url = trim($mentah);
        $bagian = parse_url($url);

        if (! is_array($bagian) || ! isset($bagian['scheme'], $bagian['host'])) {
            return null;
        }

        if (! in_array(strtolower($bagian['scheme']), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($bagian['host']);

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
            return null;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return null;
        }

        return rtrim($url, '/');
    }

    private function susunPesan(
        Tagihan $tagihan,
        User $user,
        string $jenis,
        string $sisa,
        string $publicUrl,
    ): string {
        $nama = $user->name;
        $kamar = $tagihan->detailPemesanan?->kamar?->no_kamar ?? '-';
        $nominal = Kamar::formatRupiah($sisa);
        $jatuhTempo = $tagihan->jatuh_tempo->format('d/m/Y');
        $tautan = $publicUrl.route('penghuni.tagihan.show', $tagihan->getKey(), false);

        $pembuka = match ($jenis) {
            PengingatTagihanService::JENIS_H3 => 'akan jatuh tempo dalam 3 hari',
            PengingatTagihanService::JENIS_H1 => 'akan jatuh tempo besok',
            default => 'telah melewati tanggal jatuh tempo',
        };

        return "Halo, {$nama}.\n\n"
            ."Kami ingin mengingatkan bahwa tagihan sewa kamar Anda {$pembuka}.\n\n"
            ."Rincian Tagihan:\n"
            ."- Kamar: {$kamar}\n"
            ."- Nominal: {$nominal}\n"
            ."- Jatuh tempo: {$jatuhTempo}\n\n"
            ."Untuk melihat detail tagihan dan melakukan pembayaran, silakan buka tautan berikut:\n"
            ."{$tautan}\n\n"
            ."Jika sudah melakukan pembayaran, abaikan pesan ini.\n\n"
            ."Terima kasih.\n"
            .'Nestora — Sistem Informasi Manajemen Kost.';
    }
}
