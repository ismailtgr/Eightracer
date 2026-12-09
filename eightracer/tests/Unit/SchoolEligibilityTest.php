<?php

namespace Tests\Unit;

use App\Models\ProgramEligibilitas;
use App\Models\Siswa;
use App\Services\Beasiswa\EligibilityEvaluator;
use App\Services\School\SchoolEligibility;
use App\Services\School\StudentProfile;
use Tests\TestCase;

class SchoolEligibilityTest extends TestCase
{
    public function test_it_evaluates_known_profile_data_and_leaves_missing_data_unknown(): void
    {
        $profile = new class extends StudentProfile {
            public function build(Siswa $student): array
            {
                return ['nilai_tka' => 90];
            }
        };
        $service = new SchoolEligibility(new EligibilityEvaluator, $profile);
        $student = new Siswa;
        $student->id = 12;
        $program = new ProgramEligibilitas([
            'id' => 7,
            'version' => 3,
            'kriteria' => [['nama_kriteria' => 'TKA minimum', 'tipe_kriteria' => 'nilai_tka', 'operator' => '>=', 'nilai_kriteria' => '80']],
        ]);
        $program->id = 7;
        $program->version = 3;

        $result = $service->evaluate($student, $program);
        self::assertSame('Eligible', $result['status']);
        self::assertSame(100.0, $result['skor']);

        $unknownProfile = new class extends StudentProfile {
            public function build(Siswa $student): array
            {
                return ['nilai_tka' => null];
            }
        };
        $unknownService = new SchoolEligibility(new EligibilityEvaluator, $unknownProfile);
        $unknown = $unknownService->evaluate($student, $program);
        self::assertSame('Belum dinilai', $unknown['status']);
        self::assertSame('belum_diketahui', $unknown['checklist'][0]['status']);
    }
}
