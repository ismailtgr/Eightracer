<?php

namespace App\Services\Beasiswa;

use App\Models\Siswa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ScholarshipInterestProfile
{
    public function document(Siswa $siswa): string
    {
        $siswa->loadMissing(['hobi', 'citaCita']);
        // Only explicitly recorded interests and verified fields; never raw source notes or identities.
        $awardColumns = array_values(array_filter(['jenis_prestasi', 'kategori', 'bidang'],
            fn ($column) => Schema::hasColumn('prestasi_murid', $column)));
        $verifiedAwards = $awardColumns
            ? DB::table('prestasi_murid')->where('siswa_id', $siswa->id)->where('status_verifikasi', 'terverifikasi')
                ->orderBy('id')->get($awardColumns)->flatMap(fn ($row) => array_values((array) $row))->all()
            : [];
        $terms = [...$siswa->hobi->sortBy('id')->pluck('nama_hobi')->all(),
            ...$siswa->citaCita->sortBy('id')->pluck('nama_cita_cita')->all(),
            ...$verifiedAwards];
        $terms = array_filter(array_map(fn ($v) => trim((string) $v), $terms));
        sort($terms, SORT_STRING);

        return mb_substr(implode(' ', array_unique($terms)), 0, 12000);
    }
}
