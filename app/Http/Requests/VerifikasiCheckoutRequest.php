<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Penolakan pengajuan check-out oleh Pengelola (NST-007, FR-07f).
 *
 * Hanya alasan penolakan yang diterima; status dan tanggal verifikasi
 * ditentukan server di CheckoutService.
 */
class VerifikasiCheckoutRequest extends FormRequest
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
            'alasan_penolakan' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $alasan = $this->input('alasan_penolakan');

        if (is_string($alasan)) {
            $this->merge(['alasan_penolakan' => trim($alasan)]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'alasan_penolakan.required' => 'Alasan penolakan wajib diisi.',
            'alasan_penolakan.min' => 'Alasan penolakan minimal 3 karakter.',
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 500 karakter.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'alasan_penolakan' => 'alasan penolakan',
        ];
    }
}
