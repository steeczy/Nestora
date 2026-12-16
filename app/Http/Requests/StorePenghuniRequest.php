<?php

namespace App\Http\Requests;

use App\Enums\Role;
use App\Enums\StatusUser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validasi penambahan data penghuni (NST-002, FR-02e, SRS §6.2.b).
 *
 * Hanya name, email, dan no_hp yang masuk validated(); role, status, dan
 * password ditetapkan server di AktivasiAkunService.
 */
class StorePenghuniRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->role === Role::Pengelola
            && $user->status === StatusUser::Aktif;
    }

    /**
     * Aturan keunikan email yang dapat disesuaikan pada update.
     */
    protected function uniqueEmailRule(): Unique
    {
        return Rule::unique('users', 'email');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', $this->uniqueEmailRule()],
            'no_hp' => ['required', 'string', 'regex:/^08\d{8,11}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama penghuni wajib diisi.',
            'name.string' => 'Nama penghuni harus berupa teks.',
            'name.max' => 'Nama penghuni maksimal 255 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.max' => 'Email maksimal 255 karakter.',
            'email.unique' => 'Email sudah digunakan oleh akun lain.',
            'no_hp.required' => 'Nomor HP wajib diisi.',
            'no_hp.string' => 'Nomor HP harus berupa teks.',
            'no_hp.regex' => 'Nomor HP harus diawali 08 dan berisi 10–13 digit angka.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama penghuni',
            'email' => 'email',
            'no_hp' => 'nomor HP',
        ];
    }
}
