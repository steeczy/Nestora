<?php

namespace App\Models;

use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notifikasi dalam sistem untuk satu pengguna (NST-006, SRS §4.5.1).
 *
 * Disimpan sebagai catatan in-app; pengiriman WhatsApp belum diimplementasikan
 * pada tahap ini (NST-016). id_tagihan terhubung ke tabel tagihan melalui relasi
 * tagihan() (nullable, nullOnDelete saat tagihan dihapus).
 */
class Notifikasi extends Model
{
    protected $table = 'notifikasi';

    protected $primaryKey = 'id_notifikasi';

    /**
     * id_user diisi service, bukan dari input pengguna.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_user',
        'id_tagihan',
        'jenis',
        'pesan',
        'tgl_kirim',
        'sudah_dibaca',
        'kanal',
        'status_pengiriman',
    ];

    protected function casts(): array
    {
        return [
            'tgl_kirim' => 'datetime',
            'sudah_dibaca' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class, 'id_tagihan', 'id_tagihan');
    }

    public function tglKirimWib(): ?CarbonImmutable
    {
        return Waktu::keWib($this->tgl_kirim);
    }

    public function labelJenis(): string
    {
        return match ($this->jenis) {
            'pengajuan_reservasi' => 'Pengajuan Reservasi',
            'hasil_reservasi_disetujui' => 'Reservasi Disetujui',
            'hasil_reservasi_ditolak' => 'Reservasi Ditolak',
            'pengajuan_checkin' => 'Pengajuan Check-in',
            'hasil_checkin_disetujui' => 'Check-in Disetujui',
            'hasil_checkin_ditolak' => 'Check-in Ditolak',
            'pengajuan_checkout' => 'Pengajuan Check-out',
            'hasil_checkout_disetujui' => 'Check-out Disetujui',
            'hasil_checkout_ditolak' => 'Check-out Ditolak',
            'tagihan_dibuat' => 'Tagihan Baru',
            'pengingat_tagihan_h3' => 'Pengingat Tagihan H-3',
            'pengingat_tagihan_h1' => 'Pengingat Tagihan H-1',
            'tagihan_terlambat' => 'Tagihan Terlambat',
            'pembayaran_diterima' => 'Pembayaran Diterima',
            default => 'Notifikasi',
        };
    }

    public function badgeKanal(): string
    {
        return $this->kanal === 'dalam_sistem' ? 'badge-soft-sage' : 'badge-soft-beige';
    }
}
