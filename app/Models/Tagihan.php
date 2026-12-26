<?php

namespace App\Models;

use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tagihan extends Model
{
    protected $table = 'tagihan';

    protected $primaryKey = 'id_tagihan';

    protected $fillable = [
        'id_detail',
        'tgl_tagihan',
        'periode_tagihan',
        'nominal_tagihan',
        'jatuh_tempo',
        'status_tagihan',
    ];

    protected function casts(): array
    {
        return [
            'tgl_tagihan' => 'date',
            'periode_tagihan' => 'date',
            'nominal_tagihan' => 'decimal:2',
            'jatuh_tempo' => 'date',
            'status_tagihan' => StatusTagihan::class,
        ];
    }

    public function detailPemesanan(): BelongsTo
    {
        return $this->belongsTo(
            DetailPemesanan::class,
            'id_detail',
            'id_detail'
        );
    }

    public function pembayaran(): HasMany
    {
        return $this->hasMany(
            Pembayaran::class,
            'id_tagihan',
            'id_tagihan'
        );
    }

    public function notifikasi(): HasMany
    {
        return $this->hasMany(
            Notifikasi::class,
            'id_tagihan',
            'id_tagihan'
        );
    }

    public function pengirimanWhatsapp(): HasMany
    {
        return $this->hasMany(
            PengirimanWhatsapp::class,
            'id_tagihan',
            'id_tagihan'
        );
    }

    /**
     * Total pembayaran berhasil. Memakai atribut hasil withSum() bila sudah
     * dimuat agar daftar tagihan tidak memicu query N+1.
     */
    public function totalDibayar(): string
    {
        if (array_key_exists('total_dibayar', $this->attributes)) {
            return bcadd((string) ($this->attributes['total_dibayar'] ?? '0'), '0', 2);
        }

        $total = $this->pembayaran()
            ->where('status_transaksi', StatusTransaksiPembayaran::Berhasil->value)
            ->sum('jumlah_bayar');

        return bcadd((string) $total, '0', 2);
    }

    public function sisaTagihan(): string
    {
        $sisa = bcsub((string) $this->nominal_tagihan, $this->totalDibayar(), 2);

        return bccomp($sisa, '0.00', 2) < 0 ? '0.00' : $sisa;
    }

    public function sudahLunas(): bool
    {
        return bccomp($this->sisaTagihan(), '0.00', 2) <= 0;
    }

    /**
     * Status Terlambat hanya diturunkan untuk tampilan.
     * Nilai tersebut tidak disimpan ke database.
     */
    public function statusTampilan(): StatusTagihan
    {
        if ($this->status_tagihan === StatusTagihan::Lunas) {
            return StatusTagihan::Lunas;
        }

        if ($this->jatuh_tempo->lt(today('Asia/Jakarta'))) {
            return StatusTagihan::Terlambat;
        }

        return StatusTagihan::BelumDibayar;
    }
}
