<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use App\Enums\StatusUser;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'no_hp', 'role', 'status', 'persetujuan_whatsapp', 'persetujuan_whatsapp_at', 'persetujuan_whatsapp_dicabut_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'status' => StatusUser::class,
            'persetujuan_whatsapp' => 'boolean',
            'persetujuan_whatsapp_at' => 'datetime',
            'persetujuan_whatsapp_dicabut_at' => 'datetime',
        ];
    }

    public function pengirimanWhatsapp(): HasMany
    {
        return $this->hasMany(PengirimanWhatsapp::class, 'id_user', 'id');
    }

    public function isPengelola(): bool
    {
        return $this->role === Role::Pengelola;
    }

    public function isPenghuni(): bool
    {
        return $this->role === Role::Penghuni;
    }

    /**
     * Pemesanan yang terhubung dengan akun ini (null untuk tamu).
     */
    public function pemesanan(): HasMany
    {
        return $this->hasMany(Pemesanan::class, 'id_user', 'id');
    }

    /**
     * Notifikasi dalam sistem milik pengguna ini (NST-006).
     */
    public function notifikasi(): HasMany
    {
        return $this->hasMany(Notifikasi::class, 'id_user', 'id');
    }

    /**
     * Alasan penghuni tidak dapat dihapus, atau null jika boleh dihapus.
     * Akun penghuni yang memiliki pemesanan (status apa pun) dilindungi karena
     * foreign key pemesanan.id_user memakai nullOnDelete.
     */
    public function alasanTidakDapatDihapus(): ?string
    {
        if ($this->role !== Role::Penghuni) {
            return 'Hanya akun penghuni yang dapat dikelola melalui halaman ini.';
        }

        if ($this->memilikiPemesanan()) {
            return 'Memiliki riwayat pemesanan dan tidak dapat dihapus.';
        }

        return null;
    }

    /**
     * Akun penghuni hanya dapat dihapus apabila lolos penjaga penghapusan.
     */
    public function bolehDihapus(): bool
    {
        return $this->alasanTidakDapatDihapus() === null;
    }

    /**
     * Memanfaatkan atribut hasil withExists('pemesanan') atau relasi yang sudah
     * dimuat agar daftar tidak memicu query N+1.
     */
    private function memilikiPemesanan(): bool
    {
        if (! $this->exists) {
            return false;
        }

        if (array_key_exists('pemesanan_exists', $this->attributes)) {
            return (bool) $this->attributes['pemesanan_exists'];
        }

        if ($this->relationLoaded('pemesanan')) {
            return $this->pemesanan->isNotEmpty();
        }

        return $this->pemesanan()->exists();
    }
}
