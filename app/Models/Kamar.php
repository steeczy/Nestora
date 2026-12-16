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
     * Alasan kamar tidak dapat dihapus, atau null jika boleh dihapus.
     * Kamar hanya dapat dihapus apabila berstatus Kosong dan belum memiliki
     * riwayat pemesanan (foreign key detail_pemesanan memakai restrictOnDelete).
     */
    public function alasanTidakDapatDihapus(): ?string
    {
        if ($this->status_kamar !== StatusKamar::Kosong) {
            return "Kamar berstatus {$this->status_kamar?->label()} tidak dapat dihapus.";
        }

        if ($this->memilikiRiwayatPemesanan()) {
            return 'Memiliki riwayat pemesanan dan tidak dapat dihapus.';
        }

        return null;
    }

    /**
     * Kamar hanya dapat dihapus apabila lolos seluruh penjaga penghapusan.
     */
    public function bolehDihapus(): bool
    {
        return $this->alasanTidakDapatDihapus() === null;
    }

    /**
     * Memeriksa keberadaan rincian pemesanan pada kamar ini.
     * Memanfaatkan atribut hasil withExists('detailPemesanan') bila tersedia.
     */
    private function memilikiRiwayatPemesanan(): bool
    {
        if (! $this->exists) {
            return false;
        }

        if (array_key_exists('detail_pemesanan_exists', $this->attributes)) {
            return (bool) $this->attributes['detail_pemesanan_exists'];
        }

        return $this->detailPemesanan()->exists();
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
