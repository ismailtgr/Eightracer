<?php

namespace App\Services\School;

use App\Models\HasilProgramEligibilitas;
use App\Models\ProgramEligibilitas;
use App\Models\Siswa;
use App\Services\Beasiswa\EligibilityEvaluator;

/** Evaluates school-owned eligibility criteria using only recorded student evidence. */
class SchoolEligibility
{
    public function __construct(private EligibilityEvaluator $evaluator, private StudentProfile $studentProfile) {}

    public function evaluate(Siswa $student, ProgramEligibilitas $program): array
    {
        $profile = $this->programProfile($student, $program);
        $criteria = Criteria::validate((array) $program->kriteria, true);
        $result = $this->evaluator->evaluate($profile, $criteria);
        $result['status'] = ! $result['lengkap'] ? 'Belum dinilai' : ($result['memenuhi'] ? 'Eligible' : 'Tidak eligible');
        $result['siswa_id'] = $student->id;
        $result['program_id'] = $program->id;
        $result['program_version'] = $program->version;

        return $result;
    }

    public function calculate(Siswa $student, ProgramEligibilitas $program): array
    {
        $result = $this->evaluate($student, $program);
        HasilProgramEligibilitas::updateOrCreate(
            ['siswa_id' => $student->id, 'program_id' => $program->id],
            [
                'program_version' => $program->version,
                'status' => $result['status'],
                'skor' => $result['skor'],
                'evaluasi' => $result,
                'source_fingerprint' => $this->fingerprint($student, $program),
            ],
        );

        return $result;
    }

    public function studentResult(Siswa $student, ProgramEligibilitas $program): array
    {
        $currentFingerprint = $this->fingerprint($student, $program);
        $saved = HasilProgramEligibilitas::where('siswa_id', $student->id)
            ->where('program_id', $program->id)->first();
        if ($saved && (int) $saved->program_version === (int) $program->version
            && hash_equals((string) $saved->source_fingerprint, $currentFingerprint)) {
            return ['program' => $program->only(['id', 'nama', 'deskripsi']), ...$saved->evaluasi];
        }

        $result = $this->evaluate($student, $program);

        return ['program' => $program->only(['id', 'nama', 'deskripsi']), ...$result];
    }

    /** Add program-specific facts without replacing unknown profile values with guesses. */
    public function programProfile(Siswa $student, ProgramEligibilitas $program, array $profile = []): array
    {
        $profile = $profile ?: $this->studentProfile->build($student);
        $criteriaFields = array_column((array) $program->kriteria, 'tipe_kriteria');

        if (in_array('skor_prestasi', $criteriaFields, true)) {
            $student->loadMissing('prestasiMurid');
            $verified = $student->prestasiMurid->where('status_verifikasi', 'terverifikasi');
            if ($student->prestasi_dikonfirmasi || $verified->isNotEmpty()) {
                $weights = (array) $program->bobot_prestasi;
                $scores = $verified->map(fn ($achievement) => (float) ($weights[$this->normalizeLevel((string) $achievement->tingkat)] ?? 0));
                $profile['skor_prestasi'] = $program->metode_prestasi === 'jumlah_dibatasi_100'
                    ? min(100, $scores->sum())
                    : ($scores->isEmpty() ? 0 : $scores->max());
            }
        }

        if (in_array('bantuan_sosial_sesuai', $criteriaFields, true)) {
            $student->loadMissing('bantuanSiswa');
            $confirmed = (bool) $student->bantuan_dikonfirmasi || $student->bantuanSiswa->isNotEmpty();
            if ($confirmed) {
                $today = today()->toDateString();
                $activeIds = $student->bantuanSiswa->filter(fn ($aid) => $aid->aktif
                    && (! $aid->tanggal_mulai || $aid->tanggal_mulai->toDateString() <= $today)
                    && (! $aid->tanggal_selesai || $aid->tanggal_selesai->toDateString() >= $today))
                    ->pluck('jenis_bantuan_id')->map(fn ($id) => (int) $id)->all();
                $required = array_map('intval', (array) $program->bantuan_ids);
                $matches = $required !== [] && ($program->mode_bantuan === 'semua'
                    ? count(array_diff($required, $activeIds)) === 0
                    : count(array_intersect($required, $activeIds)) > 0);
                $profile['bantuan_sosial_sesuai'] = $matches ? 1 : 0;
            }
        }

        return $profile;
    }

    private function fingerprint(Siswa $student, ProgramEligibilitas $program): string
    {
        $profile = $this->programProfile($student, $program);
        return hash('sha256', json_encode([
            'program_id' => $program->id, 'version' => $program->version,
            'criteria' => $program->kriteria, 'profile' => $profile,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    private function normalizeLevel(string $level): string
    {
        $level = mb_strtolower(trim($level));
        return match ($level) {
            'kabupaten/kota', 'kota' => 'Kota',
            'kabupaten' => 'Kabupaten',
            'provinsi' => 'Provinsi',
            'nasional' => 'Nasional',
            'internasional' => 'Internasional',
            default => 'Sekolah',
        };
    }
}
