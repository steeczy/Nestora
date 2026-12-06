<?php

namespace App\Http\Requests;

use App\Models\Kamar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

/**
 * Validasi penambahan data kamar baru (FR-03e, §6.2.c).
 */
class StoreKamarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Aturan keunikan nomor kamar yang dapat disesuaikan pada update.
     */
    protected function uniqueNoKamarRule(): Unique
    {
        return Rule::unique('kamar', 'no_kamar');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'no_kamar' => ['required', 'string', 'max:20', $this->uniqueNoKamarRule()],
            'tipe' => ['required', 'string', 'max:50'],
            'fasilitas' => ['nullable', 'string', 'max:1000'],
            'kapasitas' => ['required', 'integer', 'min:1'],
            'harga_harian' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'harga_mingguan' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99'],
            'harga_bulanan' => ['nullable', 'numeric', 'min:0.01', 'max:9999999999.99'],
        ];
    }

    /**
     * Pastikan minimal satu dari tiga tarif sewa terisi.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $adaTarif = collect(array_keys(Kamar::periodeTarif()))
                    ->contains(fn (string $kolom): bool => $this->filled($kolom));

                if (! $adaTarif) {
                    $validator->errors()->add('harga_bulanan', 'Isi minimal satu tarif sewa.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'no_kamar.required' => 'Nomor kamar wajib diisi.',
            'no_kamar.unique' => 'Nomor kamar sudah digunakan.',
            'tipe.required' => 'Tipe kamar wajib diisi.',
            'kapasitas.min' => 'Kapasitas minimal 1 orang.',
            'harga_harian.min' => 'Tarif harian harus berupa angka lebih dari 0.',
            'harga_mingguan.min' => 'Tarif mingguan harus berupa angka lebih dari 0.',
            'harga_bulanan.min' => 'Tarif bulanan harus berupa angka lebih dari 0.',
        ];
    }
}
