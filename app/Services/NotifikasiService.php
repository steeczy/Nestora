<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatusPemesanan;
use App\Enums\StatusUser;
use App\Models\Kamar;
use App\Models\Notifikasi;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;

/**
 * Pembuatan notifikasi dalam sistem (NST-016 Fase 1, FR-16).
 *
 * Seluruh pemicu bisnis memakai service ini agar penerima, kanal, dan status
 * pengiriman konsisten. Pemanggil wajib berada di dalam transaksi bisnis yang
 * sama agar kegagalan insert ikut me-rollback perubahan status utama.
 */
class NotifikasiService
{
    public function kirimKeUser(int $idUser, string $jenis, string $pesan, ?int $idTagihan = null): Notifikasi
    {
        $jenis = trim($jenis);
        $pesan = trim($pesan);

        if ($jenis === '') {
            throw new DomainException('Jenis notifikasi tidak boleh kosong.');
        }

        if ($pesan === '') {
            throw new DomainException('Pesan notifikasi tidak boleh kosong.');
        }

        if (! User::query()->whereKey($idUser)->exists()) {
            throw new DomainException('Penerima notifikasi tidak ditemukan.');
        }

        if ($idTagihan !== null && ! Tagihan::query()
            ->whereKey($idTagihan)
            ->whereHas('detailPemesanan.pemesanan', fn ($query) => $query->where('id_user', $idUser))
            ->exists()) {
            throw new DomainException('Tagihan terkait notifikasi tidak ditemukan atau bukan milik penerima.');
        }

        return Notifikasi::query()->create([
            'id_user' => $idUser,
            'id_tagihan' => $idTagihan,
            'jenis' => $jenis,
            'pesan' => $pesan,
            'tgl_kirim' => CarbonImmutable::now(PemesananService::ZONA_WAKTU),
            'sudah_dibaca' => false,
            'kanal' => 'dalam_sistem',
            'status_pengiriman' => 'terkirim',
        ]);
    }

    /**
     * Kirim ke seluruh Pengelola berstatus Aktif; tidak melempar bila kosong.
     */
    public function kirimKePengelolaAktif(string $jenis, string $pesan, ?int $idTagihan = null): void
    {
        $pengelola = User::query()
            ->where('role', Role::Pengelola)
            ->where('status', StatusUser::Aktif)
            ->pluck('id');

        foreach ($pengelola as $idUser) {
            $this->kirimKeUser((int) $idUser, $jenis, $pesan, $idTagihan);
        }
    }

    public function kirimPengajuanReservasi(Pemesanan $pemesanan): void
    {
        $rincian = $pemesanan->detail()
            ->with('kamar')
            ->get()
            ->map(fn ($detail): string => "kamar {$detail->kamar?->no_kamar} ({$detail->jenis_sewa?->label()}, "
                .$detail->tgl_checkin->format('d/m/Y').' - '.$detail->tgl_checkout->format('d/m/Y').')')
            ->implode('; ');

        $pesan = "Pengajuan reservasi baru #{$pemesanan->getKey()} dari {$pemesanan->nama_pemesan}."
            .($rincian !== '' ? " Rincian: {$rincian}." : '')
            .' Total: '.Kamar::formatRupiah($pemesanan->total_harga).'.';

        $this->kirimKePengelolaAktif('pengajuan_reservasi', $pesan);
    }

    public function kirimHasilReservasi(Pemesanan $pemesanan): void
    {
        if ($pemesanan->id_user === null) {
            return;
        }

        if ($pemesanan->status_pemesanan === StatusPemesanan::Disetujui) {
            $instruksi = $pemesanan->user?->status === StatusUser::MenungguAktivasi
                ? 'Silakan selesaikan aktivasi akun dan ikuti jadwal check-in.'
                : 'Silakan ikuti jadwal check-in.';

            $this->kirimKeUser(
                (int) $pemesanan->id_user,
                'hasil_reservasi_disetujui',
                "Pengajuan reservasi #{$pemesanan->getKey()} Anda telah disetujui Pengelola Kost. {$instruksi}",
            );

            return;
        }

        if ($pemesanan->status_pemesanan === StatusPemesanan::Ditolak) {
            $alasan = $pemesanan->alasan_penolakan ?: '-';

            $this->kirimKeUser(
                (int) $pemesanan->id_user,
                'hasil_reservasi_ditolak',
                "Pengajuan reservasi #{$pemesanan->getKey()} ditolak Pengelola Kost. Alasan: {$alasan}.",
            );
        }
    }

    public function kirimTagihanDibuat(Tagihan $tagihan): void
    {
        $tagihan->loadMissing('detailPemesanan.pemesanan');
        $pemesanan = $tagihan->detailPemesanan?->pemesanan;

        if ($pemesanan?->id_user === null) {
            return;
        }

        $pesan = "Tagihan baru #{$tagihan->getKey()} telah dibuat untuk periode "
            .$tagihan->periode_tagihan->format('d/m/Y')
            .' sebesar '.Kamar::formatRupiah($tagihan->nominal_tagihan)
            .'. Jatuh tempo '.$tagihan->jatuh_tempo->format('d/m/Y').'.';

        $this->kirimKeUser((int) $pemesanan->id_user, 'tagihan_dibuat', $pesan, (int) $tagihan->getKey());
    }

    /**
     * Pembayaran tunai berhasil; $sisa adalah sisa tagihan setelah pembayaran ini.
     */
    public function kirimPembayaranTunaiDiterima(Tagihan $tagihan, string $jumlahBayar, string $sisa): void
    {
        $tagihan->loadMissing('detailPemesanan.pemesanan');
        $pemesanan = $tagihan->detailPemesanan?->pemesanan;

        if ($pemesanan?->id_user === null) {
            return;
        }

        $lunas = bccomp($sisa, '0.00', 2) <= 0;

        $pesan = 'Pembayaran tunai sebesar '.Kamar::formatRupiah($jumlahBayar)
            ." untuk tagihan #{$tagihan->getKey()} periode "
            .$tagihan->periode_tagihan->format('d/m/Y').' telah diterima. '
            .($lunas
                ? 'Tagihan telah lunas.'
                : 'Pembayaran parsial diterima. Sisa tagihan: '.Kamar::formatRupiah($sisa).'.');

        $this->kirimKeUser((int) $pemesanan->id_user, 'pembayaran_diterima', $pesan, (int) $tagihan->getKey());
    }
}
