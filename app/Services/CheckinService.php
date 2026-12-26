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
 * Pengajuan dan verifikasi check-in (NST-006, FR-06).
 *
 * Tiga proses: ajukan() oleh Penghuni, setujui() dan tolak() oleh Pengelola.
 * Seluruh perubahan berjalan dalam DB::transaction dengan urutan lock tetap
 * Pemesanan → DetailPemesanan → Kamar, dan notifikasi dibuat di transaksi yang
 * sama agar status tidak pernah berubah tanpa catatan notifikasinya.
 *
 * Tanggal "hari ini" memakai zona Asia/Jakarta, sama seperti PemesananService,
 * tanpa mengubah timezone global aplikasi.
 */
class CheckinService
{
    public const ALASAN_MIN = 3;

    public const ALASAN_MAKS = 500;

    public function __construct(private readonly TagihanService $tagihanService) {}

    /**
     * Ajukan check-in untuk satu detail pemesanan milik penghuni.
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
                // Kepemilikan diperiksa setelah baris induk terkunci, bukan dari
                // argumen route, agar tidak dapat dipalsukan lewat id detail.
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
                throw new DomainException('Check-in memerlukan reservasi yang sudah disetujui.');
            }

            if ($terkunci->status_sewa !== StatusSewa::Dipesan) {
                throw new DomainException('Masa sewa ini tidak dalam status Dipesan.');
            }

            if ($terkunci->status_pengajuan_checkin === StatusPengajuan::Menunggu) {
                throw new DomainException('Anda sudah memiliki pengajuan check-in yang menunggu verifikasi.');
            }

            if ($terkunci->status_pengajuan_checkin === StatusPengajuan::Disetujui) {
                throw new DomainException('Check-in untuk masa sewa ini sudah disetujui.');
            }

            $kamar = Kamar::query()
                ->whereKey($terkunci->id_kamar)
                ->lockForUpdate()
                ->firstOrFail();

            if ($kamar->status_kamar !== StatusKamar::Dipesan) {
                throw new DomainException("Kamar {$kamar->no_kamar} tidak dalam status Dipesan.");
            }

            $hariIni = $this->hariIni();

            if ($hariIni->lt($this->awalHari($terkunci->tgl_checkin))) {
                throw new DomainException('Belum memasuki jadwal check-in untuk masa sewa ini.');
            }

            if ($hariIni->gte($this->awalHari($terkunci->tgl_checkout))) {
                throw new DomainException('Jadwal check-in untuk masa sewa ini sudah berakhir.');
            }

            // Pengajuan ulang setelah ditolak membersihkan jejak keputusan lama.
            $terkunci->status_pengajuan_checkin = StatusPengajuan::Menunggu;
            $terkunci->tgl_pengajuan_checkin = $hariIni->toDateString();
            $terkunci->tgl_verifikasi_checkin = null;
            $terkunci->alasan_penolakan_checkin = null;
            $terkunci->save();

            $this->notifikasiPengelola($terkunci, $pemesanan, $kamar);

            return $terkunci;
        });
    }

    /**
     * Setujui pengajuan check-in: masa sewa menjadi Aktif dan kamar Terisi.
     */
    public function setujui(DetailPemesanan $detail): DetailPemesanan
    {
        return DB::transaction(function () use ($detail): DetailPemesanan {
            [$pemesanan, $terkunci, $kamar] = $this->kunciUntukVerifikasi($detail);

            $terkunci->status_pengajuan_checkin = StatusPengajuan::Disetujui;
            $terkunci->tgl_verifikasi_checkin = $this->timestampUtc();
            $terkunci->alasan_penolakan_checkin = null;
            $terkunci->status_sewa = StatusSewa::Aktif;
            $terkunci->save();

            $kamar->status_kamar = StatusKamar::Terisi;
            $kamar->save();

            $this->tagihanService->buatTagihanUntukDetail($terkunci);

            $this->catat(
                $pemesanan->id_user,
                'hasil_checkin_disetujui',
                "Pengajuan check-in untuk kamar {$kamar->no_kamar} disetujui. "
                    ."Masa sewa aktif sejak {$terkunci->tgl_checkin->format('d/m/Y')}."
            );

            return $terkunci;
        });
    }

    /**
     * Tolak pengajuan check-in: alasan disimpan, masa sewa dan kamar tidak berubah.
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

            $terkunci->status_pengajuan_checkin = StatusPengajuan::Ditolak;
            $terkunci->tgl_verifikasi_checkin = $this->timestampUtc();
            $terkunci->alasan_penolakan_checkin = $alasan;
            $terkunci->save();

            $this->catat(
                $pemesanan->id_user,
                'hasil_checkin_ditolak',
                "Pengajuan check-in untuk kamar {$kamar->no_kamar} ditolak. Alasan: {$alasan}."
            );

            return $terkunci;
        });
    }

    private function pastikanBolehMengajukan(User $penghuni): void
    {
        if ($penghuni->role !== Role::Penghuni) {
            throw new DomainException('Hanya penghuni yang dapat mengajukan check-in.');
        }

        if ($penghuni->status !== StatusUser::Aktif) {
            throw new DomainException('Akun Anda belum aktif.');
        }
    }

    /**
     * Kunci Pemesanan → DetailPemesanan → Kamar lalu validasi ulang status di
     * dalam transaksi.
     *
     * @return array{0: Pemesanan, 1: DetailPemesanan, 2: Kamar}
     */
    private function kunciUntukVerifikasi(DetailPemesanan $detail): array
    {
        // Pembacaan tanpa lock hanya untuk mengetahui id_pemesanan induk.
        $idPemesanan = DetailPemesanan::query()
            ->whereKey($detail->getKey())
            ->value('id_pemesanan');

        if ($idPemesanan === null) {
            throw new DomainException('Rincian pemesanan tidak ditemukan.');
        }

        $pemesanan = Pemesanan::query()
            ->whereKey($idPemesanan)
            ->lockForUpdate()
            ->firstOrFail();

        $terkunci = DetailPemesanan::query()
            ->whereKey($detail->getKey())
            ->lockForUpdate()
            ->firstOrFail();

        if ($pemesanan->status_pemesanan !== StatusPemesanan::Disetujui) {
            throw new DomainException('Reservasi ini belum disetujui.');
        }

        if ($terkunci->status_pengajuan_checkin !== StatusPengajuan::Menunggu) {
            throw new DomainException('Pengajuan check-in ini sudah diproses sebelumnya.');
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
        $pesan = "Pengajuan check-in baru dari {$pemesanan->nama_pemesan} "
            ."untuk kamar {$kamar->no_kamar} (rencana masuk "
            .$detail->tgl_checkin->format('d/m/Y').').';

        $pengelola = User::query()
            ->where('role', Role::Pengelola)
            ->where('status', StatusUser::Aktif)
            ->pluck('id');

        foreach ($pengelola as $idUser) {
            $this->catat($idUser, 'pengajuan_checkin', $pesan);
        }
    }

    private function catat(?int $idUser, string $jenis, string $pesan): void
    {
        if ($idUser === null) {
            return;
        }

        $waktu = $this->timestampUtc();

        Notifikasi::query()->create([
            'id_user' => $idUser,
            'id_tagihan' => null,
            'jenis' => $jenis,
            'pesan' => $pesan,
            'tgl_kirim' => $waktu,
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
     * Tanggal operasional hari ini di zona Jakarta, sebagai awal hari.
     */
    private function hariIni(): CarbonImmutable
    {
        return CarbonImmutable::now(PemesananService::ZONA_WAKTU)->startOfDay();
    }

    /**
     * Awal hari di zona Jakarta untuk sebuah tanggal dari database.
     *
     * Kolom date di-cast memakai zona aplikasi (UTC), jadi tanggalnya diambil
     * sebagai string Y-m-d lebih dulu agar tidak bergeser satu hari.
     */
    private function awalHari(\DateTimeInterface $tanggal): CarbonImmutable
    {
        return CarbonImmutable::parse($tanggal->format('Y-m-d'), PemesananService::ZONA_WAKTU)->startOfDay();
    }
}
