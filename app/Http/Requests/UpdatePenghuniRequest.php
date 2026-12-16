<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Validation\Rules\Unique;

/**
 * Validasi perubahan data penghuni dengan pengecualian email milik sendiri.
 */
class UpdatePenghuniRequest extends StorePenghuniRequest
{
    protected function uniqueEmailRule(): Unique
    {
        $penghuni = $this->route('penghuni');

        if ($penghuni instanceof User) {
            return parent::uniqueEmailRule()->ignore($penghuni->getKey(), $penghuni->getKeyName());
        }

        return parent::uniqueEmailRule();
    }
}
