<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan dan verifikasi check-out (NST-007, FR-07).
 *
 * Tiga proses: ajukan() oleh Penghuni, setujui() dan tolak() oleh Pengelola.
 * Urutan lock tetap Pemesanan → DetailPemesanan → Kamar seperti AD12, dan
 * notifikasi dibuat dalam transaksi yang sama agar status tidak pernah berubah
 * tanpa catatan notifikasinya.
 *
 * Status kamar setelah persetujuan tidak selalu Kosong: bila kamar masih
 * memiliki masa sewa lain yang Aktif/Dipesan, status kamar mengikuti masa sewa
 * yang paling mendesak (lihat statusKamarSetelahCheckout()).
 */
class CheckoutService
{
    public const ALASAN_MIN = 3;

    public const ALASAN_MAKS = 500;

    /**
     * Ajukan check-out untuk satu detail pemesanan milik penghuni.
     */
    public function ajukan(User $penghuni, DetailPemesanan $detail): DetailPemesanan
    {
        $this->pastikanBolehMengajukan($penghuni);

        return DB::transaction(function () use ($penghuni, $detail): DetailPemesanan {
            $pemesanan = Pemesanan::query()
                ->whereKey($detail->id_pemesanan)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pemesanan->id_user !== $penghuni->getKey()) {
                // Kepemilikan diperiksa setelah baris induk terkunci agar tidak
                // dapat dipalsukan lewat id detail pada route.
                throw new DomainException('Pengajuan ini bukan milik akun Anda.');
            }

            $terkunci = DetailPemesanan::query()
                ->whereKey($detail->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($terkunci->id_pemesanan !== $pemesanan->getKey()) {
                throw new DomainException('Rincian pemesanan tidak sesuai.');
            }

            if ($pemesanan->status_pemesanan !== StatusPemesanan::Disetujui) {
                throw new DomainException('Check-out memerlukan reservasi yang sudah disetujui.');
            }

            if ($terkunci->status_sewa !== StatusSewa::Aktif) {
                throw new DomainException('Masa sewa ini tidak dalam status Aktif.');
            }

            if ($terkunci->status_pengajuan_checkout === StatusPengajuan::Menunggu) {
                throw new DomainException('Anda sudah memiliki pengajuan check-out yang menunggu verifikasi.');
            }

            if ($terkunci->status_pengajuan_checkout === StatusPengajuan::Disetujui) {
                throw new DomainException('Check-out untuk masa sewa ini sudah disetujui.');
            }

            $kamar = Kamar::query()
                ->whereKey($terkunci->id_kamar)
                ->lockForUpdate()
                ->firstOrFail();

            if ($kamar->status_kamar !== StatusKamar::Terisi) {
                throw new DomainException("Kamar {$kamar->no_kamar} tidak dalam status Terisi.");
            }

            // Pengajuan ulang setelah ditolak membersihkan jejak keputusan lama.
            $terkunci->status_pengajuan_checkout = StatusPengajuan::Menunggu;
            $terkunci->tgl_pengajuan_checkout = $this->hariIni()->toDateString();
            $terkunci->tgl_verifikasi_checkout = null;
            $terkunci->alasan_penolakan_checkout = null;
            $terkunci->save();

            $this->notifikasiPengelola($terkunci, $pemesanan, $kamar);

            return $terkunci;
        });
    }

    /**
     * Setujui pengajuan check-out: masa sewa menjadi Selesai dan status kamar
     * dihitung ulang dari masa sewa lain yang masih berjalan.
     */
    public function setujui(DetailPemesanan $detail): DetailPemesanan
    {
        return DB::transaction(function () use ($detail): DetailPemesanan {
            [$pemesanan, $terkunci, $kamar] = $this->kunciUntukVerifikasi($detail);

            $terkunci->status_pengajuan_checkout = StatusPengajuan::Disetujui;
            $terkunci->tgl_verifikasi_checkout = $this->timestampUtc();
            $terkunci->alasan_penolakan_checkout = null;
            $terkunci->status_sewa = StatusSewa::Selesai;
            $terkunci->save();

            $kamar->status_kamar = $this->statusKamarSetelahCheckout($kamar, $terkunci->getKey());
            $kamar->save();

            $this->catat(
                $pemesanan->id_user,
                'hasil_checkout_disetujui',
                "Pengajuan check-out untuk kamar {$kamar->no_kamar} disetujui. "
                    .'Masa sewa dinyatakan selesai.'
            );

            return $terkunci;
        });
    }

    /**
     * Tolak pengajuan check-out: alasan disimpan, masa sewa dan kamar tidak berubah.
     */
    public function tolak(DetailPemesanan $detail, string $alasan): DetailPemesanan
    {
        $alasan = trim($alasan);
        $panjang = mb_strlen($alasan);

        if ($panjang < self::ALASAN_MIN) {
            throw new DomainException('Alasan penolakan minimal '.self::ALASAN_MIN.' karakter.');
        }

        if ($panjang > self::ALASAN_MAKS) {
            throw new DomainException('Alasan penolakan maksimal '.self::ALASAN_MAKS.' karakter.');
        }

        return DB::transaction(function () use ($detail, $alasan): DetailPemesanan {
            [$pemesanan, $terkunci, $kamar] = $this->kunciUntukVerifikasi($detail);

            $terkunci->status_pengajuan_checkout = StatusPengajuan::Ditolak;
            $terkunci->tgl_verifikasi_checkout = $this->timestampUtc();
            $terkunci->alasan_penolakan_checkout = $alasan;
            $terkunci->save();

            $this->catat(
                $pemesanan->id_user,
                'hasil_checkout_ditolak',
                "Pengajuan check-out untuk kamar {$kamar->no_kamar} ditolak. Alasan: {$alasan}."
            );

            return $terkunci;
        });
    }

    /**
     * Status kamar setelah satu masa sewa selesai (FR-07g + keputusan AD13).
     *
     * Prioritas: masih ada masa sewa Aktif → Terisi; selain itu masih ada
     * masa sewa Dipesan → Dipesan; selain itu Kosong. Detail yang baru
     * diselesaikan tidak ikut dihitung.
     */
    private function statusKamarSetelahCheckout(Kamar $kamar, int $idDetailDikecualikan): StatusKamar
    {
        $adaMasaSewaLain = fn (StatusSewa $status): bool => DetailPemesanan::query()
            ->where('id_kamar', $kamar->getKey())
            ->whereKeyNot($idDetailDikecualikan)
            ->where('status_sewa', $status->value)
            ->whereHas('pemesanan', fn ($query) => $query->where('status_pemesanan', StatusPemesanan::Disetujui->value))
            ->exists();

        if ($adaMasaSewaLain(StatusSewa::Aktif)) {
            return StatusKamar::Terisi;
        }

        if ($adaMasaSewaLain(StatusSewa::Dipesan)) {
            return StatusKamar::Dipesan;
        }

        return StatusKamar::Kosong;
    }

    private function pastikanBolehMengajukan(User $penghuni): void
    {
        if ($penghuni->role !== Role::Penghuni) {
            throw new DomainException('Hanya penghuni yang dapat mengajukan check-out.');
        }

        if ($penghuni->status !== StatusUser::Aktif) {
            throw new DomainException('Akun Anda belum aktif.');
        }
    }

    /**
     * Kunci Pemesanan → DetailPemesanan → Kamar lalu validasi ulang status.
     *
     * @return array{0: Pemesanan, 1: DetailPemesanan, 2: Kamar}
     */
    private function kunciUntukVerifikasi(DetailPemesanan $detail): array
    {
        $pemesanan = Pemesanan::query()
            ->whereKey($detail->id_pemesanan)
            ->lockForUpdate()
            ->firstOrFail();

        $terkunci = DetailPemesanan::query()
            ->whereKey($detail->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($terkunci->id_pemesanan !== $pemesanan->getKey()) {
            throw new DomainException('Rincian pemesanan tidak sesuai.');
        }

        if ($pemesanan->status_pemesanan !== StatusPemesanan::Disetujui) {
            throw new DomainException('Reservasi ini belum disetujui.');
        }

        if ($terkunci->status_sewa !== StatusSewa::Aktif) {
            throw new DomainException('Masa sewa ini tidak dalam status Aktif.');
        }

        if ($terkunci->status_pengajuan_checkout !== StatusPengajuan::Menunggu) {
            throw new DomainException('Pengajuan check-out ini sudah diproses sebelumnya.');
        }

        $kamar = Kamar::query()
            ->whereKey($terkunci->id_kamar)
            ->lockForUpdate()
            ->firstOrFail();

        return [$pemesanan, $terkunci, $kamar];
    }

    /**
     * Notifikasi pengajuan baru untuk seluruh Pengelola aktif.
     */
    private function notifikasiPengelola(DetailPemesanan $detail, Pemesanan $pemesanan, Kamar $kamar): void
    {
        $pesan = "Pengajuan check-out baru dari {$pemesanan->nama_pemesan} "
            ."untuk kamar {$kamar->no_kamar} (rencana keluar "
            .$detail->tgl_checkout->format('d/m/Y').').';

        $pengelola = User::query()
            ->where('role', Role::Pengelola)
            ->where('status', StatusUser::Aktif)
            ->pluck('id');

        foreach ($pengelola as $idUser) {
            $this->catat($idUser, 'pengajuan_checkout', $pesan);
        }
    }

    private function catat(?int $idUser, string $jenis, string $pesan): void
    {
        if ($idUser === null) {
            return;
        }

        Notifikasi::query()->create([
            'id_user' => $idUser,
            'id_tagihan' => null,
            'jenis' => $jenis,
            'pesan' => $pesan,
            'tgl_kirim' => $this->timestampUtc(),
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);
    }

    private function timestampUtc(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /**
     * Tanggal hari ini di zona Jakarta, sebagai awal hari.
     */
    private function hariIni(): CarbonImmutable
    {
        return CarbonImmutable::now(PemesananService::ZONA_WAKTU)->startOfDay();
    }
}
