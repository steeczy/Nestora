<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi form pencatatan pembayaran tunai (NST-009).
 *
 * Batas nominal terhadap sisa tagihan diperiksa di PembayaranService setelah
 * baris tagihan terkunci, sehingga request hanya memeriksa bentuk input.
 */
class CatatPembayaranRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === Role::Pengelola
            && $user->status === StatusUser::Aktif;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'tgl_bayar' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'jumlah_bayar' => ['required', 'numeric', 'min:0.01', 'max:999999999999999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tgl_bayar.required' => 'Tanggal pembayaran wajib diisi.',
            'tgl_bayar.date_format' => 'Tanggal pembayaran harus berformat YYYY-MM-DD.',
            'tgl_bayar.before_or_equal' => 'Tanggal pembayaran tidak boleh melewati hari ini.',
            'jumlah_bayar.required' => 'Nominal pembayaran wajib diisi.',
            'jumlah_bayar.numeric' => 'Nominal pembayaran harus berupa angka.',
            'jumlah_bayar.min' => 'Nominal pembayaran harus lebih dari nol.',
            'jumlah_bayar.max' => 'Nominal pembayaran melebihi batas sistem.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tgl_bayar' => 'tanggal pembayaran',
            'jumlah_bayar' => 'nominal pembayaran',
        ];
    }
}
