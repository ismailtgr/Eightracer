<?php

namespace App\Services\School;

use App\Models\AlumniProgress;
use App\Models\AlumniProgressBeasiswa;
use App\Models\BasisDataBeasiswa;
use App\Models\PerguruanTinggi;
use App\Models\Siswa;
use App\Models\StudyTracer;
use App\Models\User;
use App\Services\PerguruanTinggiClassifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AlumniBulkImporter
{
    public const VALID_DEGREES = ['D3', 'D4', 'S1', 'S2', 'S3'];

    public const VALID_PATHS = [
        'SNBP', 'SNBT', 'PMDP', 'SIMAMA', 'SIMAMI',
        'Mandiri', 'Tes Kedinasan', 'Reguler', 'Undangan', 'Lainnya',
        'Jalur Swasta', 'UM PTKIN', 'ADIK', 'Luar Negeri',
    ];

    public const VALID_SUBPATHS = ['Rapor', 'Skor UTBK', 'Tes Kampus', 'Konsorsium'];

    public const VALID_ADMISSION_STATUSES = ['diterima', 'menunggu', 'tidak_diterima'];

    public const VALID_EDU_STATUSES = ['aktif', 'cuti', 'lulus', 'nonaktif'];

    public const VALID_SCHOLARSHIP_STATUSES = ['proses', 'diterima', 'ditolak'];

    public function import(array $rows, bool $publishToStudent, User $actor): array
    {
        if (count($rows) === 0) {
            throw ValidationException::withMessages(['rows' => ['Minimal harus ada 1 baris data alumni untuk diimpor.']]);
        }
        if (count($rows) > 500) {
            throw ValidationException::withMessages(['rows' => ['Maksimal 500 baris alumni per unggahan.']]);
        }

        $today = now('Asia/Jakarta')->toDateString();
        $normalized = [];
        $errors = [];

        foreach (array_values($rows) as $index => $raw) {
            if (! is_array($raw)) {
                $errors["rows.{$index}.nama_lengkap"][] = 'Format baris tidak valid.';
                continue;
            }
            $row = $this->normalizeRow($raw, $index, $today, $errors);
            if ($row !== null) {
                $normalized[$index] = $row;
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($normalized, $publishToStudent, $actor, $today) {
            $createdStudents = 0;
            $updatedStudents = 0;
            $admissionsSaved = 0;
            $progressSaved = 0;
            $publishedCount = 0;

            foreach ($normalized as $index => $item) {
                [$student, $wasCreated] = $this->resolveStudent($item, $index);
                if ($wasCreated) {
                    $createdStudents++;
                } else {
                    $updatedStudents++;
                }

                $university = $this->resolveUniversity($item['nama_pt'], $item['jenis_pt']);
                $tracer = $this->upsertAdmission($student, $university, $item, $publishToStudent, $actor, $today);
                $admissionsSaved++;

                if ($publishToStudent && $tracer->status_penerimaan === 'diterima') {
                    $publishedCount++;
                }

                foreach ($item['progress_list'] as $progressData) {
                    $this->upsertProgress($student, $tracer, $progressData, $item['tahun_lulus'], $publishToStudent, $actor);
                    $progressSaved++;
                }
            }

            return [
                'imported_admissions' => $admissionsSaved,
                'created_students' => $createdStudents,
                'updated_students' => $updatedStudents,
                'progress_saved' => $progressSaved,
                'published_count' => $publishedCount,
            ];
        });
    }

    private function normalizeRow(array $raw, int $index, string $today, array &$errors): ?array
    {
        $rowErrors = [];
        $clean = static fn ($value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;

        $namaLengkap = $clean($raw['nama_lengkap'] ?? null);
        $nisn = $clean($raw['nisn'] ?? null);
        $jenisKelamin = $clean($raw['jenis_kelamin'] ?? null);
        $kelasTerakhir = $clean($raw['kelas_terakhir'] ?? null);
        $tahunLulus = $raw['tahun_lulus'] ?? null;

        $namaPt = $clean($raw['nama_pt'] ?? null);
        $jenisPt = $this->normalizeUniversityKind($clean($raw['jenis_pt'] ?? null));
        $programStudi = $clean($raw['program_studi'] ?? null);
        $strata = $this->normalizeDegree($clean($raw['strata_pendidikan'] ?? null));
        $jalurMasuk = $this->normalizeAdmissionPath($clean($raw['jalur_masuk'] ?? null));
        $subJalur = $this->normalizeSubpath($clean($raw['sub_jalur_mandiri'] ?? null));
        $pilihanKe = $raw['pilihan_ke'] ?? null;
        $statusPenerimaan = $this->normalizeAdmissionStatus($clean($raw['status_penerimaan'] ?? null) ?? 'diterima');
        $tanggalMasukPt = $clean($raw['tanggal_masuk_pt'] ?? null);
        $tahunMasukPt = $raw['tahun_masuk_pt'] ?? null;
        if (($tahunMasukPt === null || $tahunMasukPt === '') && $tanggalMasukPt && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalMasukPt)) {
            $tahunMasukPt = (int) substr($tanggalMasukPt, 0, 4);
        }
        $nilaiRapor = $raw['nilai_rapor_pendaftaran'] ?? null;
        $skorUtbk = $raw['skor_utbk'] ?? null;
        $isPelamarKipk = $this->parseNullableBool($raw['is_pelamar_kipk'] ?? null, "rows.{$index}.is_pelamar_kipk", $rowErrors);

        if ($nisn !== null) {
            $nisn = preg_replace('/\s+/', '', $nisn);
        }
        if ($jenisKelamin !== null) {
            $jenisKelamin = strtoupper($jenisKelamin);
        }

        $candidate = [
            'nama_lengkap' => $namaLengkap,
            'nisn' => $nisn,
            'jenis_kelamin' => $jenisKelamin,
            'kelas_terakhir' => $kelasTerakhir,
            'tahun_lulus' => $tahunLulus === '' ? null : $tahunLulus,
            'nama_pt' => $namaPt,
            'jenis_pt' => $jenisPt,
            'program_studi' => $programStudi,
            'strata_pendidikan' => $strata,
            'jalur_masuk' => $jalurMasuk,
            'sub_jalur_mandiri' => $subJalur,
            'pilihan_ke' => $pilihanKe === '' ? null : $pilihanKe,
            'status_penerimaan' => $statusPenerimaan,
            'tahun_masuk_pt' => $tahunMasukPt === '' ? null : $tahunMasukPt,
            'tanggal_masuk_pt' => $tanggalMasukPt,
            'nilai_rapor_pendaftaran' => $nilaiRapor === '' ? null : $nilaiRapor,
            'skor_utbk' => $skorUtbk === '' ? null : $skorUtbk,
        ];

        $validator = Validator::make($candidate, [
            'nama_lengkap' => 'required|string|max:150',
            'nisn' => 'nullable|digits:10',
            'jenis_kelamin' => 'nullable|in:L,P',
            'kelas_terakhir' => 'nullable|string|max:50',
            'tahun_lulus' => 'required|integer|between:1900,2100',
            'nama_pt' => 'required|string|max:255',
            'jenis_pt' => 'nullable|in:Negeri,Swasta,Kedinasan,Luar Negeri',
            'program_studi' => 'required|string|max:255',
            'strata_pendidikan' => 'required|in:'.implode(',', self::VALID_DEGREES),
            'jalur_masuk' => 'required|in:'.implode(',', self::VALID_PATHS),
            'sub_jalur_mandiri' => 'nullable|in:'.implode(',', self::VALID_SUBPATHS),
            'pilihan_ke' => 'nullable|integer|between:1,20',
            'status_penerimaan' => 'required|in:'.implode(',', self::VALID_ADMISSION_STATUSES),
            'tahun_masuk_pt' => 'nullable|integer|between:1900,2100',
            'tanggal_masuk_pt' => 'nullable|date_format:Y-m-d',
            'nilai_rapor_pendaftaran' => 'nullable|numeric|between:0,100',
            'skor_utbk' => 'nullable|numeric|between:0,1000',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                $rowErrors["rows.{$index}.{$field}"] = $messages;
            }
        }

        if ($jalurMasuk !== 'Mandiri' && $subJalur !== null) {
            $rowErrors["rows.{$index}.sub_jalur_mandiri"][] = 'Subjalur Mandiri hanya boleh diisi untuk jalur Mandiri.';
        }

        if ($tanggalMasukPt && $candidate['tahun_masuk_pt'] && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalMasukPt)
            && (int) substr($tanggalMasukPt, 0, 4) !== (int) $candidate['tahun_masuk_pt']) {
            $rowErrors["rows.{$index}.tanggal_masuk_pt"][] = 'Tahun tanggal masuk PT harus sama dengan tahun masuk PT.';
        }

        if ($candidate['tahun_masuk_pt'] && $candidate['tahun_lulus']
            && is_numeric($candidate['tahun_masuk_pt']) && is_numeric($candidate['tahun_lulus'])
            && (int) $candidate['tahun_masuk_pt'] < (int) $candidate['tahun_lulus']) {
            $rowErrors["rows.{$index}.tahun_masuk_pt"][] = 'Tahun masuk PT tidak boleh mendahului tahun lulus.';
        }

        $rawProgressList = [];
        if (isset($raw['progress_rows']) && is_array($raw['progress_rows'])) {
            $rawProgressList = $raw['progress_rows'];
        } elseif ($this->hasInlineProgress($raw)) {
            $rawProgressList = [$raw];
        }

        $progressList = [];
        foreach ($rawProgressList as $pIndex => $pRaw) {
            if (! is_array($pRaw)) {
                $rowErrors["rows.{$index}.periode"][] = 'Format progres perkuliahan tidak valid.';
                continue;
            }
            $progress = $this->normalizeProgress($pRaw, $jalurMasuk, $today, $index, $pIndex, $rowErrors);
            if ($progress !== null) {
                $progressList[] = $progress;
            }
        }

        if ($rowErrors !== []) {
            foreach ($rowErrors as $key => $messages) {
                $errors[$key] = array_merge($errors[$key] ?? [], $messages);
            }
            return null;
        }

        return [
            ...$candidate,
            'tahun_lulus' => (int) $candidate['tahun_lulus'],
            'pilihan_ke' => $candidate['pilihan_ke'] !== null ? (int) $candidate['pilihan_ke'] : null,
            'tahun_masuk_pt' => $candidate['tahun_masuk_pt'] !== null ? (int) $candidate['tahun_masuk_pt'] : null,
            'nilai_rapor_pendaftaran' => $candidate['nilai_rapor_pendaftaran'] !== null ? (float) $candidate['nilai_rapor_pendaftaran'] : null,
            'skor_utbk' => $candidate['skor_utbk'] !== null ? (float) $candidate['skor_utbk'] : null,
            'is_pelamar_kipk' => $isPelamarKipk ?? false,
            'progress_list' => $progressList,
        ];
    }

    private function hasInlineProgress(array $raw): bool
    {
        foreach ([
            'periode', 'semester', 'status_pendidikan', 'ipk_terkini',
            'penerima_kipk', 'nominal_ukt', 'nominal_ipi',
            'nama_beasiswa', 'beasiswa', 'beasiswa_rows', 'tanggal_update',
        ] as $field) {
            $value = $raw[$field] ?? null;
            if (is_array($value) && $value !== []) {
                return true;
            }
            if (is_bool($value) || (is_scalar($value) && trim((string) $value) !== '')) {
                return true;
            }
        }

        return false;
    }

    private function normalizeProgress(array $raw, ?string $jalurMasuk, string $today, int $index, int $pIndex, array &$rowErrors): ?array
    {
        $clean = static fn ($value): ?string => is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
        $prefix = "rows.{$index}";

        $periode = $clean($raw['periode'] ?? null);
        $semester = $raw['semester'] ?? null;
        $status = $this->normalizeEduStatus($clean($raw['status_pendidikan'] ?? null));
        $ipk = $raw['ipk_terkini'] ?? null;
        $kipk = $this->parseNullableBool($raw['penerima_kipk'] ?? null, "{$prefix}.penerima_kipk", $rowErrors);
        $ukt = $raw['nominal_ukt'] ?? null;
        $ipi = $raw['nominal_ipi'] ?? null;
        $tanggalUpdate = $clean($raw['tanggal_update'] ?? null) ?? $today;

        $candidate = [
            'periode' => $periode,
            'semester' => $semester === '' ? null : $semester,
            'status_pendidikan' => $status,
            'ipk_terkini' => $ipk === '' ? null : $ipk,
            'nominal_ukt' => $ukt === '' ? null : $ukt,
            'nominal_ipi' => $ipi === '' ? null : $ipi,
            'tanggal_update' => $tanggalUpdate,
        ];

        $validator = Validator::make($candidate, [
            'periode' => 'required|string|max:50',
            'semester' => 'required|integer|between:1,40',
            'status_pendidikan' => 'required|in:'.implode(',', self::VALID_EDU_STATUSES),
            'ipk_terkini' => 'nullable|numeric|between:0,4',
            'nominal_ukt' => 'nullable|numeric|between:0,9999999999999',
            'nominal_ipi' => 'nullable|numeric|between:0,9999999999999',
            'tanggal_update' => 'required|date_format:Y-m-d|before_or_equal:'.$today,
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                $rowErrors["{$prefix}.{$field}"] = array_merge($rowErrors["{$prefix}.{$field}"] ?? [], $messages);
            }
        }

        if ($candidate['nominal_ipi'] !== null && mb_strtolower((string) $jalurMasuk) !== 'mandiri') {
            $rowErrors["{$prefix}.nominal_ipi"][] = 'Nominal IPI hanya dapat diisi untuk jalur Mandiri.';
        }

        $scholarships = [];
        $rawScholarships = $raw['scholarships'] ?? null;
        if (! is_array($rawScholarships)) {
            $singleName = $clean($raw['nama_beasiswa'] ?? $raw['beasiswa'] ?? null);
            $rawScholarships = $singleName !== null ? [[
                'nama_beasiswa' => $singleName,
                'status_beasiswa' => $clean($raw['status_beasiswa'] ?? null) ?? 'diterima',
                'nominal_beasiswa' => $raw['nominal_beasiswa'] ?? null,
                'keterangan_durasi' => $clean($raw['keterangan_durasi_beasiswa'] ?? $raw['keterangan_durasi'] ?? null),
            ]] : [];
        }

        foreach ($rawScholarships as $sItem) {
            if (! is_array($sItem)) {
                continue;
            }
            $sName = $clean($sItem['nama_beasiswa'] ?? null);
            if ($sName === null) {
                continue;
            }
            $sStatus = mb_strtolower($clean($sItem['status_beasiswa'] ?? null) ?? 'diterima');
            if ($sStatus === 'aktif') {
                $sStatus = 'diterima';
            }
            $sNominal = $sItem['nominal_beasiswa'] ?? null;
            $sDurasi = $clean($sItem['keterangan_durasi'] ?? null);

            $sValidator = Validator::make([
                'nama_beasiswa' => $sName,
                'status_beasiswa' => $sStatus,
                'nominal_beasiswa' => $sNominal === '' ? null : $sNominal,
                'keterangan_durasi' => $sDurasi,
            ], [
                'nama_beasiswa' => 'required|string|max:255',
                'status_beasiswa' => 'required|in:'.implode(',', self::VALID_SCHOLARSHIP_STATUSES),
                'nominal_beasiswa' => 'nullable|numeric|between:0,9999999999999',
                'keterangan_durasi' => 'nullable|string|max:500',
            ]);

            if ($sValidator->fails()) {
                foreach ($sValidator->errors()->messages() as $field => $messages) {
                    $rowErrors["{$prefix}.{$field}"] = array_merge($rowErrors["{$prefix}.{$field}"] ?? [], $messages);
                }
                continue;
            }

            $scholarships[] = [
                'nama_beasiswa' => $sName,
                'status_beasiswa' => $sStatus,
                'nominal_beasiswa' => $sNominal !== null && $sNominal !== '' ? (float) $sNominal : null,
                'keterangan_durasi' => $sDurasi,
            ];
        }

        if ($rowErrors !== []) {
            return null;
        }

        return [
            'periode' => $candidate['periode'],
            'semester' => (int) $candidate['semester'],
            'status_pendidikan' => $candidate['status_pendidikan'],
            'ipk_terkini' => $candidate['ipk_terkini'] !== null ? (float) $candidate['ipk_terkini'] : null,
            'penerima_kipk' => $kipk,
            'nominal_ukt' => $candidate['nominal_ukt'] !== null ? (float) $candidate['nominal_ukt'] : null,
            'nominal_ipi' => $candidate['nominal_ipi'] !== null ? (float) $candidate['nominal_ipi'] : null,
            'tanggal_update' => $candidate['tanggal_update'],
            'scholarships' => $scholarships,
        ];
    }

    private function resolveStudent(array $item, int $index): array
    {
        $student = null;
        if ($item['nisn'] !== null) {
            $student = Siswa::where('nisn', $item['nisn'])->lockForUpdate()->first();
        }

        if ($student === null) {
            $normalizedName = Str::lower(preg_replace('/\s+/u', ' ', trim($item['nama_lengkap'])));
            $matches = Siswa::whereRaw('LOWER(TRIM(nama_lengkap)) = ?', [$normalizedName])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($matches->isNotEmpty()) {
                $sameCohort = $matches->first(fn (Siswa $s) => (int) $s->tahun_lulus === (int) $item['tahun_lulus']);
                $student = $sameCohort ?? $matches->first(fn (Siswa $s) => $s->tahun_lulus === null);

                if ($student && $item['nisn'] !== null && filled($student->nisn) && $student->nisn !== $item['nisn']) {
                    throw ValidationException::withMessages([
                        "rows.{$index}.nisn" => ['NISN berbeda dengan data siswa bernama sama di database.'],
                    ]);
                }
            }
        }

        if ($student === null) {
            $notes = $this->mergedNotes(null, $item['kelas_terakhir']);
            $student = Siswa::create([
                'user_id' => null,
                'nisn' => $item['nisn'],
                'nama_lengkap' => $item['nama_lengkap'],
                'jenis_kelamin' => $item['jenis_kelamin'] ?? 'L',
                'tahun_lulus' => $item['tahun_lulus'],
                'catatan' => $notes,
            ]);

            return [$student, true];
        }

        $updates = [];
        if ($item['nisn'] !== null && ! filled($student->nisn)) {
            $updates['nisn'] = $item['nisn'];
        }
        if ($student->tahun_lulus === null) {
            $updates['tahun_lulus'] = $item['tahun_lulus'];
        }
        if ($item['jenis_kelamin'] !== null && ! filled($student->jenis_kelamin)) {
            $updates['jenis_kelamin'] = $item['jenis_kelamin'];
        }
        $mergedNotes = $this->mergedNotes($student->catatan, $item['kelas_terakhir']);
        if ($mergedNotes !== $student->catatan) {
            $updates['catatan'] = $mergedNotes;
        }
        if ($updates !== []) {
            $student->fill($updates)->save();
        }

        return [$student, false];
    }

    private function mergedNotes(?string $existingNotes, ?string $kelasTerakhir): ?string
    {
        if ($kelasTerakhir === null) {
            return $existingNotes;
        }
        $decoded = is_string($existingNotes) && $existingNotes !== '' ? json_decode($existingNotes, true) : null;
        if (is_string($existingNotes) && $existingNotes !== '' && ! is_array($decoded)) {
            return $existingNotes;
        }
        $notes = is_array($decoded) ? $decoded : [];
        $classes = is_array($notes['kelas_sumber'] ?? null) ? $notes['kelas_sumber'] : (isset($notes['kelas_sumber']) ? [$notes['kelas_sumber']] : []);
        if (! in_array($kelasTerakhir, $classes, true)) {
            $classes[] = $kelasTerakhir;
        }
        $notes['kelas_sumber'] = array_values(array_unique(array_filter($classes, fn ($v) => is_string($v) && trim($v) !== '')));

        return json_encode($notes, JSON_UNESCAPED_UNICODE);
    }

    private function resolveUniversity(string $namaPt, ?string $jenisPt): PerguruanTinggi
    {
        $key = mb_strtolower(preg_replace('/\s+/u', ' ', trim($namaPt)));
        $university = PerguruanTinggi::whereRaw('LOWER(TRIM(nama_pt)) = ?', [$key])->first();

        $resolvedKind = $jenisPt ?: PerguruanTinggiClassifier::classify($namaPt);

        if ($university === null) {
            return PerguruanTinggi::create([
                'nama_pt' => $namaPt,
                'jenis_pt' => $resolvedKind,
                'kode_pt' => null,
                'lokasi' => null,
            ]);
        }

        if (($jenisPt !== null && $university->jenis_pt !== $jenisPt) || empty($university->jenis_pt)) {
            $university->update(['jenis_pt' => $resolvedKind]);
        }

        return $university;
    }

    private function upsertAdmission(
        Siswa $student,
        PerguruanTinggi $university,
        array $item,
        bool $publishToStudent,
        User $actor,
        string $today
    ): StudyTracer {
        $prodiKey = mb_strtolower(preg_replace('/\s+/u', ' ', trim($item['program_studi'])));
        $pathKey = mb_strtolower(trim($item['jalur_masuk']));

        $query = StudyTracer::where('siswa_id', $student->id)
            ->where('perguruan_tinggi_id', $university->id)
            ->whereRaw('LOWER(TRIM(program_studi)) = ?', [$prodiKey])
            ->whereRaw('LOWER(TRIM(jalur_masuk)) = ?', [$pathKey]);

        if ($item['tahun_masuk_pt'] !== null) {
            $query->where(fn ($q) => $q->where('tahun_masuk_pt', $item['tahun_masuk_pt'])->orWhereNull('tahun_masuk_pt'));
        }

        $tracer = $query->lockForUpdate()->first() ?? new StudyTracer(['siswa_id' => $student->id]);

        $tracer->fill([
            'perguruan_tinggi_id' => $university->id,
            'program_studi' => $item['program_studi'],
            'strata_pendidikan' => $item['strata_pendidikan'],
            'jalur_masuk' => $item['jalur_masuk'],
            'sub_jalur_mandiri' => $item['jalur_masuk'] === 'Mandiri' ? $item['sub_jalur_mandiri'] : null,
            'pilihan_ke' => $item['pilihan_ke'] ?? $tracer->pilihan_ke,
            'status_penerimaan' => $item['status_penerimaan'],
            'tahun_masuk_pt' => $item['tahun_masuk_pt'] ?? $tracer->tahun_masuk_pt,
            'tanggal_masuk_pt' => $item['tanggal_masuk_pt'] ?? $tracer->tanggal_masuk_pt,
            'nilai_rapor_pendaftaran' => $item['nilai_rapor_pendaftaran'] ?? $tracer->nilai_rapor_pendaftaran,
            'skor_utbk' => $item['skor_utbk'] ?? $tracer->skor_utbk,
            'is_pelamar_kipk' => $item['is_pelamar_kipk'] || (bool) $tracer->is_pelamar_kipk,
            'tanggal_pengisian' => $tracer->tanggal_pengisian?->toDateString() ?? $today,
        ]);

        if ($publishToStudent && $item['status_penerimaan'] === 'diterima') {
            $tracer->forceFill([
                'izinkan_tampil_di_buku' => true,
                'consent_reference' => 'Impor massal alumni oleh admin/guru BK',
                'consent_at' => now(),
                'consent_by' => $actor->id,
            ]);
        } elseif (! $tracer->exists) {
            $tracer->forceFill(['izinkan_tampil_di_buku' => false]);
        }

        $tracer->save();

        return $tracer;
    }

    private function upsertProgress(
        Siswa $student,
        StudyTracer $tracer,
        array $progress,
        int $tahunLulus,
        bool $publishToStudent,
        User $actor
    ): AlumniProgress {
        $previous = AlumniProgress::where('study_tracer_id', $tracer->id)
            ->where('periode', $progress['periode'])
            ->where('is_current', true)
            ->lockForUpdate()
            ->first();

        $revision = (int) AlumniProgress::where('study_tracer_id', $tracer->id)
            ->where('periode', $progress['periode'])
            ->max('revision') + 1;

        $oldAwards = collect();
        if ($previous) {
            $revision = (int) $previous->revision + 1;
            $oldAwards = $previous->alumniProgressBeasiswa()->get();
            $previous->update(['is_current' => false, 'is_published' => false]);
        }

        $publishRow = $publishToStudent && $tracer->status_penerimaan === 'diterima';

        $row = AlumniProgress::create([
            'siswa_id' => $student->id,
            'study_tracer_id' => $tracer->id,
            'tahun_lulus' => (string) ($student->tahun_lulus ?: $tahunLulus),
            'periode' => $progress['periode'],
            'semester' => $progress['semester'],
            'status_pendidikan' => $progress['status_pendidikan'],
            'ipk_terkini' => $progress['ipk_terkini'] ?? $previous?->ipk_terkini,
            'penerima_kipk' => $progress['penerima_kipk'] ?? $previous?->penerima_kipk,
            'nominal_ukt' => $progress['nominal_ukt'] ?? $previous?->nominal_ukt,
            'nominal_ipi' => $tracer->jalur_masuk === 'Mandiri' ? ($progress['nominal_ipi'] ?? $previous?->nominal_ipi) : null,
            'tanggal_update' => $progress['tanggal_update'],
            'revision' => $revision,
            'supersedes_id' => $previous?->id,
            'is_current' => true,
            'is_published' => $publishRow,
            'publish_financials' => $publishRow,
            'consent_reference' => $publishRow ? 'Impor massal alumni oleh admin/guru BK' : null,
            'consent_at' => $publishRow ? now() : null,
            'consent_by' => $publishRow ? $actor->id : null,
        ]);

        $mergedAwards = [];
        foreach ($oldAwards as $old) {
            $mergedAwards[$old->beasiswa_id] = [
                'beasiswa_id' => $old->beasiswa_id,
                'status_beasiswa' => $old->status_beasiswa,
                'nominal_beasiswa' => $old->nominal_beasiswa,
                'snapshot' => $old->beasiswa_snapshot ?? [],
            ];
        }

        foreach ($progress['scholarships'] as $item) {
            $catalog = $this->resolveScholarship($item['nama_beasiswa']);
            $snapshot = $catalog->only(['nama_beasiswa', 'penyelenggara', 'jenjang']);
            if ($item['keterangan_durasi'] !== null) {
                $snapshot['keterangan_durasi'] = $item['keterangan_durasi'];
            } elseif (isset($mergedAwards[$catalog->id]['snapshot']['keterangan_durasi'])) {
                $snapshot['keterangan_durasi'] = $mergedAwards[$catalog->id]['snapshot']['keterangan_durasi'];
            }

            $mergedAwards[$catalog->id] = [
                'beasiswa_id' => $catalog->id,
                'status_beasiswa' => $item['status_beasiswa'],
                'nominal_beasiswa' => $item['nominal_beasiswa'] ?? ($mergedAwards[$catalog->id]['nominal_beasiswa'] ?? null),
                'snapshot' => $snapshot,
            ];
        }

        foreach ($mergedAwards as $award) {
            AlumniProgressBeasiswa::create([
                'alumni_progress_id' => $row->id,
                'beasiswa_id' => $award['beasiswa_id'],
                'status_beasiswa' => $award['status_beasiswa'],
                'nominal_beasiswa' => $award['nominal_beasiswa'],
                'periode' => $progress['periode'],
                'beasiswa_snapshot' => $award['snapshot'],
            ]);
        }

        return $row;
    }

    private function resolveScholarship(string $name): BasisDataBeasiswa
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
        $compact = preg_replace('/[\s\/-]+/u', '', $normalized);
        $canonical = in_array($compact, ['kip', 'kipk', 'kipkuliah'], true) ? 'kip-k' : $normalized;

        $found = BasisDataBeasiswa::whereRaw('LOWER(TRIM(nama_beasiswa)) = ?', [$canonical])->first()
            ?? BasisDataBeasiswa::whereRaw('LOWER(TRIM(nama_beasiswa)) = ?', [$normalized])->first();

        if ($found) {
            return $found;
        }

        return BasisDataBeasiswa::create([
            'nama_beasiswa' => in_array($compact, ['kip', 'kipk', 'kipkuliah'], true) ? 'KIP-K' : trim($name),
            'jenjang' => 'Kuliah',
            'is_active' => true,
        ]);
    }

    private function parseNullableBool(mixed $value, string $field, array &$rowErrors): ?bool
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $normalized = mb_strtolower(trim((string) $value));
        if (in_array($normalized, ['1', 'true', 'ya', 'yes', 'y', 'penerima', 'pelamar'], true)) {
            return true;
        }
        if (in_array($normalized, ['0', 'false', 'tidak', 'no', 'n', 'bukan', 'tidak menerima', 'bukan pelamar'], true)) {
            return false;
        }
        $rowErrors[$field][] = 'Gunakan Ya/Tidak atau 1/0.';

        return null;
    }

    private function normalizeUniversityKind(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $map = [
            'negeri' => 'Negeri', 'ptn' => 'Negeri',
            'swasta' => 'Swasta', 'pts' => 'Swasta',
            'kedinasan' => 'Kedinasan', 'ikatan dinas' => 'Kedinasan',
            'luar negeri' => 'Luar Negeri', 'ln' => 'Luar Negeri',
        ];

        return $map[mb_strtolower($value)] ?? $value;
    }

    private function normalizeDegree(?string $value): ?string
    {
        return $value === null ? null : strtoupper($value);
    }

    private function normalizeAdmissionPath(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $map = [
            'snbp' => 'SNBP',
            'snbt' => 'SNBT',
            'pmdp' => 'PMDP',
            'simama' => 'SIMAMA',
            'simami' => 'SIMAMI',
            'mandiri' => 'Mandiri',
            'tes kedinasan' => 'Tes Kedinasan',
            'kedinasan' => 'Tes Kedinasan',
            'reguler' => 'Reguler',
            'undangan' => 'Undangan',
            'lainnya' => 'Lainnya',
            'jalur swasta' => 'Jalur Swasta',
            'swasta' => 'Jalur Swasta',
            'um ptkin' => 'UM PTKIN',
            'um-ptkin' => 'UM PTKIN',
            'adik' => 'ADIK',
            'luar negeri' => 'Luar Negeri',
        ];

        return $map[mb_strtolower(preg_replace('/\s+/u', ' ', $value))] ?? $value;
    }

    private function normalizeSubpath(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $map = [
            'rapor' => 'Rapor',
            'skor utbk' => 'Skor UTBK',
            'utbk' => 'Skor UTBK',
            'tes kampus' => 'Tes Kampus',
            'konsorsium' => 'Konsorsium',
        ];

        return $map[mb_strtolower(preg_replace('/\s+/u', ' ', $value))] ?? $value;
    }

    private function normalizeAdmissionStatus(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $normalized = str_replace(' ', '_', mb_strtolower(preg_replace('/\s+/u', ' ', $value)));

        return $normalized;
    }

    private function normalizeEduStatus(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $map = [
            'aktif' => 'aktif',
            'mahasiswa aktif' => 'aktif',
            'cuti' => 'cuti',
            'cuti kuliah' => 'cuti',
            'lulus' => 'lulus',
            'lulus kuliah' => 'lulus',
            'nonaktif' => 'nonaktif',
            'tidak aktif' => 'nonaktif',
        ];

        return $map[mb_strtolower(preg_replace('/\s+/u', ' ', $value))] ?? mb_strtolower($value);
    }
}
