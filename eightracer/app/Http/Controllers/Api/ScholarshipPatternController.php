<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PublishedCohortSummary;
use App\Models\Siswa;
use App\Services\School\ScholarshipPatterns;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ScholarshipPatternController extends Controller
{
    public function consent(Request $request, Siswa $siswa)
    {
        $data = $request->validate([
            'izinkan' => 'required|boolean',
            'referensi' => 'required_if:izinkan,true|nullable|string|max:500',
            'persetujuan_dikonfirmasi' => 'exclude_unless:izinkan,true|required|accepted',
        ]);

        DB::transaction(function () use ($siswa, $data): void {
            $siswa->forceFill([
                'izinkan_analitik' => $data['izinkan'],
                'referensi_izin_analitik' => $data['referensi'] ?? null,
                'izin_analitik_at' => $data['izinkan'] ? now() : null,
            ])->save();

            if (! $data['izinkan']) {
                PublishedCohortSummary::whereJsonContains('member_siswa_ids', $siswa->id)
                    ->update(['is_published' => false]);
            }
        });

        return response()->json(['message' => 'Izin penggunaan data agregat diperbarui.']);
    }

    public function cohorts()
    {
        return response()->json(PublishedCohortSummary::latest('id')->paginate(20));
    }

    public function create(Request $request, ScholarshipPatterns $patterns)
    {
        $data = $request->validate([
            'beasiswa_id' => 'required|integer|exists:basis_data_beasiswa,id',
            'angkatan' => 'required|integer|between:1900,2100',
        ]);

        $summary = $patterns->createCohort(
            $data['beasiswa_id'],
            $data['angkatan'],
            (int) $request->user()->id,
        );

        return response()->json(['data' => $summary], 201);
    }

    public function publish(Request $request, int $id)
    {
        $data = $request->validate(['is_published' => 'required|boolean']);
        $summary = PublishedCohortSummary::findOrFail($id);

        if ($data['is_published']) {
            $studentIds = $summary->member_siswa_ids;
            abort_unless(
                count($studentIds) >= config('prd.minimum_public_cohort')
                && Siswa::whereIn('id', $studentIds)->where('izinkan_analitik', true)->count() === count($studentIds),
                422,
                'Jumlah alumni yang memberi izin belum memenuhi batas publikasi.',
            );
        }

        $summary->update($data);

        return response()->json(['data' => $summary]);
    }

    public function published(ScholarshipPatterns $patterns)
    {
        return response()->json(['data' => $patterns->published()]);
    }
}
