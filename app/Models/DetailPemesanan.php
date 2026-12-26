<?php

namespace App\Models;

use App\Enums\JenisSewa;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSewa;
use App\Support\Waktu;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Rincian kamar dan periode sewa dalam satu pemesanan (NST-004).
 *
 * harga_satuan adalah snapshot tarif saat pemesanan dibuat; subtotal adalah
 * hasil hitung server, bukan input pengguna.
 */
class DetailPemesanan extends Model
{
    protected $table = 'detail_pemesanan';

    protected $primaryKey = 'id_detail';

    /**
     * Atribut yang diberikan service saat menyimpan. id_pemesanan diisi lewat
     * relasi, sedangkan jumlah_periode, harga_satuan, dan subtotal dihitung
     * server sehingga tidak boleh berasal dari input pengguna.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_kamar',
        'jenis_sewa',
        'tgl_checkin',
        'tgl_checkout',
    ];

    protected function casts(): array
    {
        return [
            'jenis_sewa' => JenisSewa::class,
            'status_sewa' => StatusSewa::class,
            'tgl_checkin' => 'date',
            'tgl_checkout' => 'date',
            'jumlah_periode' => 'integer',
            'harga_satuan' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'status_pengajuan_checkin' => StatusPengajuan::class,
            'status_pengajuan_checkout' => StatusPengajuan::class,
            'tgl_pengajuan_checkin' => 'date',
            'tgl_pengajuan_checkout' => 'date',
            'tgl_verifikasi_checkin' => 'datetime',
            'tgl_verifikasi_checkout' => 'datetime',
        ];
    }

    public function pemesanan(): BelongsTo
    {
        return $this->belongsTo(Pemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function kamar(): BelongsTo
    {
        return $this->belongsTo(Kamar::class, 'id_kamar', 'id_kamar');
    }

    public function tagihan(): HasMany
    {
        return $this->hasMany(
            Tagihan::class,
            'id_detail',
            'id_detail'
        );
    }

    public function tglVerifikasiCheckinWib(): ?CarbonImmutable
    {
        return Waktu::keWib($this->tgl_verifikasi_checkin);
    }

    public function tglVerifikasiCheckoutWib(): ?CarbonImmutable
    {
        return Waktu::keWib($this->tgl_verifikasi_checkout);
    }
}
