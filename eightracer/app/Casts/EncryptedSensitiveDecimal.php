<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class EncryptedSensitiveDecimal implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return round((float) $value, 2);
        }

        try {
            $decrypted = Crypt::decryptString((string) $value);
            return is_numeric($decrypted) ? round((float) $decrypted, 2) : null;
        } catch (\Throwable) {
            return is_numeric($value) ? round((float) $value, 2) : null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_string($value) && str_starts_with($value, 'eyJpdiI6')) {
            return $value;
        }

        $normalized = is_numeric($value)
            ? number_format((float) $value, 2, '.', '')
            : trim((string) $value);

        return Crypt::encryptString($normalized);
    }
}

