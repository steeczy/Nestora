<?php

namespace App\Models;

use App\Enums\StatusTagihan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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
