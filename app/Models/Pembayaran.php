<?php

namespace App\Models;

use App\Enums\MetodePembayaran;
use App\Enums\StatusTransaksiPembayaran;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Transaksi pembayaran satu tagihan (NST-009).
 *
 * Tanggal, nominal, metode, dan status transaksi ditentukan server melalui
 * PembayaranService, bukan dari input pengguna.
 */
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
