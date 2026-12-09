<?php

namespace App\Services\Beasiswa;

use App\Models\BasisDataBeasiswa;

/** Catalog text only: never train on alumni identities, raw source notes or selection outcomes. */
class ScholarshipCatalogDocument
{
    public function document(BasisDataBeasiswa $program): string
    {
        return implode(' ', array_filter([
            $program->nama_beasiswa,
            $program->penyelenggara,
            $program->deskripsi,
        ], fn ($value) => is_string($value) && trim($value) !== ''));
    }
}
