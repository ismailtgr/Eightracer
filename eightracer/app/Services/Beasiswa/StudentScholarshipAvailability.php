<?php
namespace App\Services\Beasiswa;

use Illuminate\Database\Eloquent\Builder;

/** Student-facing catalog suppressions requested by the school. */
final class StudentScholarshipAvailability
{
    public static function scope(Builder $query): Builder
    {
        // Exclude FIF Group variants from all student catalog and recommendation feeds.
        // Keep the school's source row intact so staff can review it in the admin catalog.
        return $query->whereRaw(
            "LOWER(REPLACE(REPLACE(REPLACE(TRIM(nama_beasiswa), ' ', ''), '/', ''), '-', '')) NOT LIKE ?",
            ['%fifgroup%']
        );
    }
}
