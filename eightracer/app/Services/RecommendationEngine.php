<?php

namespace App\Services;

use App\Models\Siswa;
use Illuminate\Support\Collection;

class RecommendationEngine extends RekomendasiMapelService
{
    /**
     * Alias eksplisit untuk memproses data siswa dan merekomendasikan tepat 4 Mata Pelajaran Pilihan optimal.
     */
    public function recommendOptimalPackage(Siswa $siswa, ?string $tahunAjaran = null, bool $force = false): array
    {
        return $this->hitungPaketOptimal4Mapel($siswa, $tahunAjaran, $force);
    }

    /**
     * Merangking seluruh daftar Mata Pelajaran Pilihan resmi (0%–100%) untuk siswa.
     *
     * @return Collection<int, \App\Models\RekomendasiMapel>
     */
    public function rankAllSubjects(Siswa $siswa, ?string $tahunAjaran = null, bool $force = false): Collection
    {
        return $this->generate($siswa, $tahunAjaran, $force);
    }
}

