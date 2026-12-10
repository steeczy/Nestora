<?php

namespace App\Models;

use App\Enums\StatusPemesanan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entitas pemesanan kamar (NST-004, ERD SRS §4.5.1).
 *
 * id_user boleh NULL untuk pemesanan oleh Calon Penghuni tanpa akun.
 * total_harga dan kolom turunan pada detail selalu dihitung di server.
 */
class Pemesanan extends Model
{
    protected $table = 'pemesanan';

    protected $primaryKey = 'id_pemesanan';

    /**
     * Atribut dari form. id_user, tgl_pemesanan, total_harga,
     * status_pemesanan, dan alasan_penolakan sengaja dikecualikan: id_user
     * diisi dari sesi, tanggal pemesanan dan sisanya ditentukan server.
     *
     * @var list<string>
     */
    protected $fillable = [
        'nama_pemesan',
        'email_pemesan',
        'no_hp_pemesan',
    ];

    protected function casts(): array
    {
        return [
            'tgl_pemesanan' => 'date',
            'status_pemesanan' => StatusPemesanan::class,
            'total_harga' => 'decimal:2',
        ];
    }

    public function detail(): HasMany
    {
        return $this->hasMany(DetailPemesanan::class, 'id_pemesanan', 'id_pemesanan');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user');
    }

    /**
     * Pemesanan hanya dapat diputuskan selama masih Menunggu.
     * Model yang belum punya status sama sekali dianggap belum bisa diputuskan.
     */
    public function bolehDiputuskan(): bool
    {
        return $this->status_pemesanan?->masihMenunggu() ?? false;
    }
}
