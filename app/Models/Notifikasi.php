<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Notifikasi dalam sistem untuk satu pengguna (NST-006, SRS §4.5.1).
 *
 * Disimpan sebagai catatan in-app; pengiriman WhatsApp belum diimplementasikan
 * pada tahap ini (NST-016). id_tagihan belum berelasi karena tabel tagihan
 * baru ada pada NST-008.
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
}
