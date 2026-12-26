<?php

namespace App\Services;

use App\Enums\StatusPemesanan;
use App\Mail\AktivasiAkunMail;
use App\Models\Pemesanan;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pendaftaran akun penghuni otomatis setelah reservasi disetujui (NST-005).
 *
 * Akun dan token dibuat lewat AktivasiAkunService di transaksinya sendiri,
 * lalu email aktivasi dikirim setelah commit. Kegagalan email hanya dicatat
 * dan tidak membatalkan persetujuan reservasi.
 */
class PendaftaranPenghuniService
{
    public const STATUS_DIBUAT = 'dibuat';

    public const STATUS_TERHUBUNG = 'sudah_terhubung';

    public const STATUS_EMAIL_TERPAKAI = 'email_terpakai';

    public const STATUS_GAGAL = 'gagal';

    public function __construct(private readonly AktivasiAkunService $aktivasiAkunService) {}

    /**
     * @return array{status: string, email_terkirim: bool, pesan: ?string}
     */
    public function daftarkanSetelahDisetujui(Pemesanan $pemesanan): array
    {
        $pemesanan->loadMissing('user');

        if ($pemesanan->id_user !== null) {
            return ['status' => self::STATUS_TERHUBUNG, 'email_terkirim' => false, 'pesan' => null];
        }

        if ($pemesanan->status_pemesanan !== StatusPemesanan::Disetujui) {
            return [
                'status' => self::STATUS_GAGAL,
                'email_terkirim' => false,
                'pesan' => 'Akun hanya dibuat untuk pengajuan yang sudah disetujui.',
            ];
        }

        try {
            ['user' => $user, 'token' => $token] = $this->aktivasiAkunService->buatAkunUntukPemesanan($pemesanan);
        } catch (DomainException $e) {
            // Email sudah dipakai akun lain: akun tidak dihubungkan otomatis.
            return [
                'status' => str_contains($e->getMessage(), 'sudah dipakai akun lain')
                    ? self::STATUS_EMAIL_TERPAKAI
                    : self::STATUS_GAGAL,
                'email_terkirim' => false,
                'pesan' => $e->getMessage(),
            ];
        } catch (Throwable $e) {
            Log::warning('Pendaftaran akun penghuni otomatis gagal.', [
                'id_pemesanan' => $pemesanan->getKey(),
                'exception' => $e::class,
            ]);

            return [
                'status' => self::STATUS_GAGAL,
                'email_terkirim' => false,
                'pesan' => 'Akun penghuni gagal dibuat otomatis.',
            ];
        }

        return [
            'status' => self::STATUS_DIBUAT,
            'email_terkirim' => $this->kirimEmailAktivasi($pemesanan, $user, $token),
            'pesan' => null,
        ];
    }

    /**
     * Kirim email aktivasi secara sinkron setelah data akun tersimpan.
     *
     * Exception ditangkap agar kegagalan SMTP tidak membatalkan akun. Yang
     * dicatat hanya id, kelas exception, dan konteks transport yang aman —
     * tanpa token, tautan aktivasi, maupun kredensial SMTP.
     */
    public function kirimEmailAktivasi(Pemesanan $pemesanan, User $user, string $token): bool
    {
        try {
            Mail::to($user->email)
                ->send(new AktivasiAkunMail(
                    $user,
                    $token,
                    AktivasiAkunService::MASA_BERLAKU_JAM,
                ));

            return true;
        } catch (Throwable $e) {
            Log::warning('Email aktivasi gagal dikirim.', [
                'id_pemesanan' => $pemesanan->getKey(),
                'id_user' => $user->getKey(),
                'exception' => $e::class,
                'mail_mailer' => config('mail.default'),
                'mail_host' => config('mail.mailers.smtp.host'),
                'mail_port' => config('mail.mailers.smtp.port'),
                'mail_scheme' => config('mail.mailers.smtp.scheme'),
                'smtp_code' => $this->kodeSmtp($e),
            ]);

            return false;
        }
    }

    /**
     * Kode balasan SMTP bila ada, misalnya 535 untuk autentikasi gagal.
     * Hanya kode numerik yang diambil; pesan mentah server tidak dicatat
     * karena dapat memuat detail kredensial.
     */
    private function kodeSmtp(Throwable $e): ?int
    {
        $pesan = $e->getMessage();

        return preg_match('/\b([45]\d{2})\b[ -]/', $pesan, $cocok) === 1 ? (int) $cocok[1] : null;
    }
}
