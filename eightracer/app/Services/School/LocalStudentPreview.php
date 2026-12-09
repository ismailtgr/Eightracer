<?php
namespace App\Services\School;

use Illuminate\Http\Request;
use App\Models\StudyTracer;
use App\Services\School\AlumniAdmissionPath;

class LocalStudentPreview
{
    public function enabled(Request $request): bool
    {
        return app()->environment('local') && config('b4.local_student_preview', false)
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && $request->user()?->role === 'siswa';
    }

    public function admission(StudyTracer $row): array
    {
        $latest = $row->relationLoaded('alumniProgress')
            ? $row->alumniProgress->first(fn ($p) => (int) $p->siswa_id === (int) $row->siswa_id)
            : null;
        $achievements = $row->relationLoaded('prestasi')
            ? $row->prestasi->filter(fn ($prestasi) => (int) $prestasi->siswa_id === (int) $row->siswa_id)
                ->map(fn ($prestasi) => $prestasi->only([
                    'id', 'jenis_prestasi', 'nama_kompetisi', 'bidang',
                    'tingkat', 'peringkat', 'penyelenggara', 'tahun',
                ]))->values()
            : [];

        return ['id' => $row->id, 'nama_lengkap' => $row->siswa?->nama_lengkap,
            'tahun_lulus' => $row->siswa?->tahun_lulus,
            'perguruan_tinggi' => ['nama_pt' => $row->perguruanTinggi?->nama_pt, 'jenis_pt' => $row->perguruanTinggi?->jenis_pt],
            'strata_pendidikan' => $row->strata_pendidikan, 'pilihan_ke' => $row->pilihan_ke,
            'program_studi' => $row->program_studi,
            'jalur_masuk' => app(AlumniAdmissionPath::class)->label($row),
            'sub_jalur_mandiri' => $row->sub_jalur_mandiri,
            'status_penerimaan' => $row->status_penerimaan,
            'status_terakhir' => $latest?->status_pendidikan,
            'latest_progress' => $latest ? ['status_pendidikan' => $latest->status_pendidikan] : null,
            'tahun_masuk_pt' => $row->tahun_masuk_pt,
            'prestasi' => $achievements];
    }
}
