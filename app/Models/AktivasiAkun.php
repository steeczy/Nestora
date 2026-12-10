<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Token aktivasi akun penghuni (AD11, FR-05f).
 *
 * Yang disimpan hanya hash SHA-256 token mentah; token asli dibentuk di
 * AktivasiAkunService dan hanya ditampilkan sekali kepada Pengelola.
 */
class AktivasiAkun extends Model
{
    protected $table = 'aktivasi_akun';

    /**
     * id_user diisi service lewat relasi, bukan dari input pengguna.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id_user',
        'token_hash',
        'expires_at',
        'used_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id');
    }

    public function sudahKedaluwarsa(): bool
    {
        return $this->expires_at->isPast();
    }

    public function sudahDipakai(): bool
    {
        return $this->used_at !== null;
    }

    /**
     * Token hanya boleh dipakai sekali dan belum melewati masa berlakunya.
     */
    public function masihBerlaku(): bool
    {
        return ! $this->sudahDipakai() && ! $this->sudahKedaluwarsa();
    }
}
