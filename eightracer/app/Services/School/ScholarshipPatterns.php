<?php

namespace App\Services\School;

use App\Models\AlumniProgress;
use App\Models\PublishedCohortSummary;
use App\Models\Siswa;

class ScholarshipPatterns
{
    public function createCohort(int $scholarshipId, int $graduationYear, int $userId): PublishedCohortSummary
    {
        $alumni = AlumniProgress::query()
            ->where('is_current', true)
            ->where('tahun_lulus', (string) $graduationYear)
            ->whereHas('siswa', fn ($query) => $query->where('izinkan_analitik', true))
            ->whereHas('alumniProgressBeasiswa', fn ($query) => $query
                ->where('beasiswa_id', $scholarshipId)
                ->where('status_beasiswa', 'diterima'))
            ->with(['siswa.nilaiRapor', 'alumniProgressBeasiswa'])
            ->orderBy('tanggal_update')
            ->orderBy('id')
            ->get()
            ->unique('siswa_id');

        $minimum = (int) config('prd.minimum_public_cohort');
        abort_unless($alumni->count() >= $minimum, 422, 'Jumlah alumni berizin belum mencukupi untuk ringkasan publik.');

        $reportAverages = $alumni->map(function ($progress) {
            $grades = $progress->siswa->nilaiRapor->whereBetween('semester', [1, 5]);

            return $grades->pluck('semester')->unique()->count() === 5 ? $grades->avg('nilai_akhir') : null;
        })->filter(fn ($value) => $value !== null);
        $startingSemesters = $alumni->pluck('semester')->filter(fn ($value) => $value !== null);
        $economicBands = $alumni->pluck('kategori_ekonomi')->map(fn ($value) => $value ?? 'tidak_diketahui')->countBy();
        $economicSummary = $economicBands->every(fn ($count) => $count >= $minimum)
            ? $economicBands->map(fn ($count, $band) => ['kategori' => $band, 'jumlah' => $count])->values()->all()
            : null;

        $summary = [
            'jumlah_penerima' => $alumni->count(),
            'as_of' => now()->toIso8601String(),
            'rentang_rapor_sma' => $reportAverages->count() >= $minimum ? [
                'minimum_bucket' => floor($reportAverages->min() / 5) * 5,
                'maximum_bucket' => min(100, ceil($reportAverages->max() / 5) * 5),
                'unit_bucket' => 5,
            ] : null,
            'basis_semester' => 'Semester penerimaan paling awal yang tercatat; belum tentu waktu mulai beasiswa sebenarnya.',
            'semester_mulai_umum' => $startingSemesters->count() >= $minimum
                ? (int) $startingSemesters->countBy()->sortDesc()->keys()->first()
                : null,
            'ringkasan_kondisi_ekonomi' => $economicSummary,
            'catatan' => 'Data hanya dari alumni yang memberi izin agregasi. Rentang dibulatkan; kelompok kecil dan data yang belum tersedia tidak ditampilkan.',
        ];

        return PublishedCohortSummary::create([
            'beasiswa_id' => $scholarshipId,
            'angkatan' => $graduationYear,
            'summary' => $summary,
            'member_siswa_ids' => $alumni->pluck('siswa_id')->values()->all(),
            'created_by' => $userId,
            'is_published' => false,
        ]);
    }

    public function published()
    {
        return PublishedCohortSummary::where('is_published', true)
            ->latest('id')
            ->get()
            ->filter(function (PublishedCohortSummary $summary): bool {
                $studentIds = $summary->member_siswa_ids;

                return count($studentIds) >= config('prd.minimum_public_cohort')
                    && Siswa::whereIn('id', $studentIds)->where('izinkan_analitik', true)->count() === count($studentIds);
            })
            ->map(fn (PublishedCohortSummary $summary) => [
                'id' => $summary->id,
                'beasiswa_id' => $summary->beasiswa_id,
                'angkatan' => $summary->angkatan,
                'ringkasan' => $summary->summary,
            ])
            ->values();
    }
}
