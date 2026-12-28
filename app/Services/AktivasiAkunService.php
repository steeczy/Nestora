<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusPemesanan;
use App\Enums\StatusUser;
use App\Models\AktivasiAkun;
use App\Models\Pemesanan;
use App\Models\User;
use App\Support\Email;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pembuatan akun penghuni, penerbitan token aktivasi, dan aktivasi akun (AD11, FR-05).
 *
 * Aturan utama:
 * - akun hanya dibuat dari Pemesanan berstatus Disetujui yang belum punya id_user;
 * - password awal acak dan tidak diketahui siapa pun, akun belum dapat dipakai
 *   sampai penghuni menetapkan password lewat tautan aktivasi;
 * - token aktivasi sekali pakai, berlaku 72 jam, dan hanya hash SHA-256 yang
 *   disimpan di database.
 */
class AktivasiAkunService
{
    public const MASA_BERLAKU_JAM = 72;

    public const PANJANG_TOKEN = 64;

    public function __construct(private readonly NotifikasiService $notifikasiService) {}

    /**
     * Buat akun penghuni untuk satu pemesanan, lalu terbitkan token aktivasi.
     *
     * @return array{user: User, token: string}
     */
    public function buatAkunUntukPemesanan(Pemesanan $pemesanan): array
    {
        try {
            return $this->buatAkunTransaksional($pemesanan);
        } catch (UniqueConstraintViolationException $e) {
            // Balapan dua request dengan email sama: unique users.email adalah
            // perlindungan terakhir. Hanya exception yang benar-benar berarti
            // email sudah dipakai yang diterjemahkan; selain itu diteruskan.
            if (! User::query()->whereRaw('LOWER(email) = ?', [Email::normalisasi($pemesanan->email_pemesan)])->exists()) {
                throw $e;
            }

            throw new DomainException(
                "Email {$pemesanan->email_pemesan} sudah dipakai akun lain. "
                .'Muat ulang halaman lalu periksa akun yang sudah ada.'
            );
        }
    }

    /**
     * @return array{user: User, token: string}
     */
    private function buatAkunTransaksional(Pemesanan $pemesanan): array
    {
        return DB::transaction(function () use ($pemesanan): array {
            $terkunci = Pemesanan::query()
                ->whereKey($pemesanan->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->status_pemesanan !== StatusPemesanan::Disetujui) {
                throw new DomainException(
                    'Akun hanya dapat dibuat untuk pengajuan yang sudah disetujui.'
                );
            }

            if ($terkunci->id_user !== null) {
                throw new DomainException(
                    'Akun untuk pengajuan ini sudah dibuat oleh permintaan lain. '
                    .'Muat ulang halaman untuk melihat status akunnya.'
                );
            }

            $emailAkun = Email::normalisasi($terkunci->email_pemesan);

            if ($emailAkun === null) {
                throw new DomainException('Email pemesan tidak valid.');
            }

            if (User::query()->whereRaw('LOWER(email) = ?', [$emailAkun])->exists()) {
                throw new DomainException(
                    "Email {$emailAkun} sudah dipakai akun lain. ".
                    'Gunakan email berbeda atau hubungkan akun yang sudah ada secara manual.'
                );
            }

            $user = new User([
                'name' => $terkunci->nama_pemesan,
                'email' => $emailAkun,
                'no_hp' => $terkunci->no_hp_pemesan,
            ]);
            $user->role = Role::Penghuni;
            $user->status = StatusUser::MenungguAktivasi;
            // Password acak yang tidak pernah diungkapkan; cast 'hashed' menyimpannya sebagai hash.
            $user->password = Str::random(40);
            $user->save();

            $terkunci->id_user = $user->getKey();
            $terkunci->save();

            // Beri tahu penghuni bahwa reservasi yang sudah disetujui kini tertaut ke
            // akunnya. Guard idempoten di NotifikasiService mencegah notifikasi ganda
            // bila persetujuan sudah mengirimkannya.
            $this->notifikasiService->kirimHasilReservasi($terkunci);

            return [
                'user' => $user,
                'token' => $this->terbitkanToken($user),
            ];
        });
    }

    /**
     * Buat akun penghuni secara manual oleh Pengelola (NST-002), lalu terbitkan token aktivasi.
     *
     * Akun selalu ber-role Penghuni dan berstatus MenungguAktivasi dengan password acak
     * yang tidak diketahui siapa pun; penghuni menetapkan password sendiri lewat email aktivasi.
     *
     * @return array{user: User, token: string}
     */
    public function buatAkunManual(string $name, string $email, ?string $noHp): array
    {
        try {
            return DB::transaction(function () use ($name, $email, $noHp): array {
                if (User::query()->where('email', $email)->exists()) {
                    throw new DomainException(
                        "Email {$email} sudah dipakai akun lain. Gunakan email berbeda."
                    );
                }

                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'no_hp' => $noHp,
                ]);
                $user->role = Role::Penghuni;
                $user->status = StatusUser::MenungguAktivasi;
                // Password acak yang tidak pernah diungkapkan; cast 'hashed' menyimpannya sebagai hash.
                $user->password = Str::random(40);
                $user->save();

                return [
                    'user' => $user,
                    'token' => $this->terbitkanToken($user),
                ];
            });
        } catch (UniqueConstraintViolationException $e) {
            if (! User::query()->where('email', $email)->exists()) {
                throw $e;
            }

            throw new DomainException(
                "Email {$email} sudah dipakai akun lain. Gunakan email berbeda."
            );
        }
    }

    /**
     * Terbitkan token baru untuk akun yang belum aktif, menggantikan token lama.
     *
     * Penerbitan ulang tidak membuat akun kedua dan tidak mengubah status akun.
     */
    public function terbitkanUlang(User $user): string
    {
        return DB::transaction(function () use ($user): string {
            $terkunci = User::query()
                ->whereKey($user->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->status !== StatusUser::MenungguAktivasi) {
                throw new DomainException('Akun ini sudah aktif dan tidak memerlukan tautan aktivasi.');
            }

            return $this->terbitkanToken($terkunci);
        });
    }

    /**
     * Aktifkan akun dengan token mentah dan password baru dari penghuni.
     *
     * Lookup token di luar transaksi hanya untuk memperoleh id_user; seluruh
     * validasi dan perubahan terjadi setelah kedua baris terkunci. Urutan lock
     * seragam dengan terbitkanUlang(): User dahulu, baru AktivasiAkun.
     */
    public function aktifkan(string $tokenMentah, string $password, bool $setujuWhatsapp = false): User
    {
        $tokenHash = $this->hashToken($tokenMentah);

        $idUser = AktivasiAkun::query()
            ->where('token_hash', $tokenHash)
            ->value('id_user');

        if ($idUser === null) {
            throw new DomainException('Tautan aktivasi tidak valid.');
        }

        return DB::transaction(function () use ($tokenHash, $idUser, $password, $setujuWhatsapp): User {
            $user = User::query()
                ->whereKey($idUser)
                ->lockForUpdate()
                ->first();

            $aktivasi = AktivasiAkun::query()
                ->where('id_user', $idUser)
                ->lockForUpdate()
                ->first();

            if ($aktivasi === null || ! hash_equals($aktivasi->token_hash, $tokenHash)) {
                // Termasuk token yang sudah digantikan penerbitan ulang ketika
                // request aktivasi ini sedang berjalan.
                throw new DomainException('Tautan aktivasi tidak valid.');
            }

            if ($aktivasi->sudahDipakai()) {
                throw new DomainException('Tautan aktivasi sudah pernah digunakan.');
            }

            if ($aktivasi->sudahKedaluwarsa()) {
                throw new DomainException('Tautan aktivasi sudah kedaluwarsa. Minta tautan baru kepada pengelola.');
            }

            if ($user === null) {
                throw new DomainException('Tautan aktivasi tidak valid.');
            }

            if ($user->status !== StatusUser::MenungguAktivasi) {
                throw new DomainException('Akun ini sudah aktif.');
            }

            $user->password = $password;
            $user->status = StatusUser::Aktif;

            // Persetujuan WhatsApp opsional, tidak menghalangi aktivasi.
            // Persetujuan lama yang sudah aktif dipertahankan.
            if ($setujuWhatsapp && ! $user->persetujuan_whatsapp) {
                $user->persetujuan_whatsapp = true;
                $user->persetujuan_whatsapp_at = now('UTC');
            }

            $user->save();

            $aktivasi->used_at = now();
            $aktivasi->save();

            return $user;
        });
    }

    /**
     * Cari record aktivasi dari token mentah tanpa mengonsumsinya (untuk GET).
     */
    public function cariDariToken(string $tokenMentah): ?AktivasiAkun
    {
        return AktivasiAkun::query()
            ->with('user')
            ->where('token_hash', $this->hashToken($tokenMentah))
            ->first();
    }

    public function hashToken(string $tokenMentah): string
    {
        return hash('sha256', $tokenMentah);
    }

    /**
     * Simpan hash token baru pada record milik user; token mentah dikembalikan sekali.
     */
    private function terbitkanToken(User $user): string
    {
        $tokenMentah = Str::random(self::PANJANG_TOKEN);

        AktivasiAkun::query()
            ->where('id_user', $user->getKey())
            ->lockForUpdate()
            ->first();

        AktivasiAkun::query()->updateOrCreate(
            ['id_user' => $user->getKey()],
            [
                'token_hash' => $this->hashToken($tokenMentah),
                'expires_at' => Carbon::now()->addHours(self::MASA_BERLAKU_JAM),
                'used_at' => null,
            ],
        );

        return $tokenMentah;
    }
}
