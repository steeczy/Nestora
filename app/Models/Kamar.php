<?php

namespace App\Models;

use App\Enums\StatusKamar;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Number;

/**
 * Entitas data kamar kost Nestora (NST-003).
 */
class Kamar extends Model
{
    protected $table = 'kamar';

    protected $primaryKey = 'id_kamar';

    /**
     * Atribut yang diizinkan untuk mass assignment dari form.
     * status_kamar sengaja dikecualikan agar tidak dapat dimanipulasi pengguna.
     *
     * @var list<string>
     */
    protected $fillable = [
        'no_kamar',
        'tipe',
        'fasilitas',
        'kapasitas',
        'harga_harian',
        'harga_mingguan',
        'harga_bulanan',
    ];

    protected function casts(): array
    {
        return [
            'kapasitas' => 'integer',
            'harga_harian' => 'decimal:2',
            'harga_mingguan' => 'decimal:2',
            'harga_bulanan' => 'decimal:2',
            'status_kamar' => StatusKamar::class,
        ];
    }

    /**
     * Daftar kolom tarif periode sewa beserta label Bahasa Indonesia.
     *
     * @return array<string, string>
     */
    public static function periodeTarif(): array
    {
        return [
            'harga_harian' => 'Harian',
            'harga_mingguan' => 'Mingguan',
            'harga_bulanan' => 'Bulanan',
        ];
    }

    /**
     * Format nominal tarif ke Rupiah Indonesia.
     */
    public static function formatRupiah(int|float|string $nilai): string
    {
        $angka = (float) $nilai;
        $presisi = str_ends_with(number_format($angka, 2, '.', ''), '.00') ? 0 : 2;

        return Number::currency($angka, 'IDR', 'id', $presisi);
    }

    /**
     * Kembalikan tarif yang ditawarkan (non-null) dalam bentuk [label => terformat].
     *
     * @return array<string, string>
     */
    public function tarifTersedia(): array
    {
        $daftar = [];

        foreach (self::periodeTarif() as $kolom => $label) {
            if ($this->{$kolom} !== null) {
                $daftar[$label] = self::formatRupiah($this->{$kolom});
            }
        }

        return $daftar;
    }

    /**
     * Kamar hanya dapat dihapus pada NST-003 apabila berstatus Kosong.
     */
    public function bolehDihapus(): bool
    {
        return $this->status_kamar === StatusKamar::Kosong;
    }

    /**
     * Seluruh rincian pemesanan yang merujuk kamar ini.
     *
     * Dipakai sebagai penjaga penghapusan: kamar dengan riwayat pemesanan
     * tidak boleh dihapus karena foreign key memakai restrictOnDelete.
     */
    public function detailPemesanan(): HasMany
    {
        return $this->hasMany(DetailPemesanan::class, 'id_kamar', 'id_kamar');
    }
}
