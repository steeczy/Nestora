<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengajuan check-out oleh Penghuni (NST-007, FR-07a).
 *
 * Tidak ada field yang diterima: status pengajuan, tanggal pengajuan, dan
 * tanggal verifikasi seluruhnya ditentukan server di CheckoutService.
 */
class AjukanCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === Role::Penghuni
            && $user->status === StatusUser::Aktif;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }
}
