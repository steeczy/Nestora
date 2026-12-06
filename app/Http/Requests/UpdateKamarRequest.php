<?php

namespace App\Http\Requests;

use App\Models\Kamar;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Validasi perubahan data kamar dengan pengecualian nomor kamar milik sendiri.
 */
class UpdateKamarRequest extends StoreKamarRequest
{
    protected function uniqueNoKamarRule(): Unique
    {
        /** @var Kamar $kamar */
        $kamar = $this->route('kamar');

        return Rule::unique('kamar', 'no_kamar')->ignore($kamar->getKey(), $kamar->getKeyName());
    }
}
