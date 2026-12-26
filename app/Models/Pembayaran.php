<?php

namespace App\Models;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pembayaran extends Model
{
    protected $table = 'pembayaran';

    protected $primaryKey = 'id_pembayaran';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_tagihan',
        'tgl_bayar',
        'jumlah_bayar',
        'metode',
        'bukti_bayar',
        'status_transaksi',
        'order_id',
        'status_midtrans',
        'midtrans_transaction_id',
        'payment_type',
        'fraud_status',
    ];

    protected function casts(): array
    {
        return [
            'tgl_bayar' => 'date',
            'jumlah_bayar' => 'decimal:2',
            'metode' => MetodePembayaran::class,
            'status_transaksi' => StatusTransaksiPembayaran::class,
            'snap_token_expires_at' => 'immutable_datetime',
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(
            Tagihan::class,
            'id_tagihan',
            'id_tagihan'
        );
    }
}