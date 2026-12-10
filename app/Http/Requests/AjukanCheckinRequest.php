<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengajuan check-in oleh Penghuni (NST-006, FR-06a).
 *
 * Tidak ada field yang diterima: status pengajuan, tanggal pengajuan, dan
 * tanggal verifikasi seluruhnya ditentukan server di CheckinService.
 */
class AjukanCheckinRequest extends FormRequest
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
