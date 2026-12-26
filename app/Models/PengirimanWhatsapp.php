<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PengirimanWhatsapp extends Model
{
    protected $table = 'pengiriman_whatsapp';

    protected $primaryKey = 'id_pengiriman';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id_tagihan',
        'id_user',
        'jenis',
        'target',
        'status',
        'provider_message_id',
        'provider_request_id',
        'respons',
        'error',
        'terakhir_dicoba_at',
    ];

    protected function casts(): array
    {
        return [
            'target' => 'encrypted',
            'respons' => 'array',
            'terakhir_dicoba_at' => 'datetime',
        ];
    }

    public function tagihan(): BelongsTo
    {
        return $this->belongsTo(Tagihan::class, 'id_tagihan', 'id_tagihan');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }
}
