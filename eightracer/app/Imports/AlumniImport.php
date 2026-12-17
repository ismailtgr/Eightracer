<?php

namespace App\Imports;

use App\Models\PerguruanTinggi;
use App\Models\PrestasiMurid;
use App\Models\Siswa;
use App\Models\StudyTracer;
use App\Models\StudyTracerPrestasi;
use App\Services\PerguruanTinggiClassifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use PhpOffice\PhpSpreadsheet\IOFactory;

class AlumniImport implements \Maatwebsite\Excel\Concerns\Import, WithMultipleSheets
{
    public array $errors = [];
    public int $successCount = 0;
    public ?int $bukuAlumniId = null;
    public array $onlySheets = [];

    private ?string $filePath = null;

    /** @var array<string, array<int, Siswa>>|null */
    private ?array $siswaByUpperTrim = null;

    /** @var array<string, array<int, Siswa>>|null */
    private ?array $siswaByPrestasiKey = null;

    /** @var array<string, PerguruanTinggi>|null */
    private ?array $ptByName = null;

    /** @var array<int, PerguruanTinggi>|null */
    private ?array $ptById = null;

    /** @var array<string, PerguruanTinggi>|null nama PT ternormalisasi => PT */
    private ?array $ptByNorm = null;

    /** @var array<string, bool> */
    private array $ptClassified = [];

    /** @var array<int, array<int, StudyTracer>>|null */
    private ?array $tracersBySiswaId = null;

    /** @var array<string, PrestasiMurid>|null */
    private ?array $prestasiByKey = null;

    /** @var array<string, bool>|null */
    private ?array $tracerPrestasiKeys = null;

    public static function normalizePrestasiKey(mixed $value): string
    {
        $value = str_replace("\xC2\xA0", ' ', (string) $value);
        $value = Str::ascii(Str::upper(trim($value)));
        $value = preg_replace('/[^A-Z0-9]+/', ' ', $value);

        return trim(preg_replace('/\s+/', ' ', $value));
    }

    public function setFilePath(string $path): void
    {
        $this->filePath = $path;
    }

    public function getFilePath()
    {
        return $this->filePath;
    }

    private function ensureSiswaLoaded(): void
    {
        if ($this->siswaByUpperTrim !== null) {
            return;
        }

        $this->siswaByUpperTrim = [];
        $this->siswaByPrestasiKey = [];

        foreach (Siswa::query()->select(['id', 'nama_lengkap'])->orderBy('id')->get() as $siswa) {
            $upperKey = Str::upper(trim((string) $siswa->nama_lengkap));
            $this->siswaByUpperTrim[$upperKey][] = $siswa;

            $prestasiKey = self::normalizePrestasiKey($siswa->nama_lengkap);
            if ($prestasiKey !== '') {
                $this->siswaByPrestasiKey[$prestasiKey][] = $siswa;
            }
        }
    }

    public function findFirstSiswaByUpperTrim(string $upperTrimmedName): ?Siswa
    {
        $this->ensureSiswaLoaded();

        return $this->siswaByUpperTrim[$upperTrimmedName][0] ?? null;
    }

    /**
     * @return Collection<int, Siswa>
     */
    public function findAllSiswaByUpperTrim(string $upperTrimmedName): Collection
    {
        $this->ensureSiswaLoaded();

        return collect($this->siswaByUpperTrim[$upperTrimmedName] ?? []);
    }

    /**
     * @return Collection<int, Siswa>
     */
    public function findAllSiswaByPrestasiKey(string $prestasiKey): Collection
    {
        $this->ensureSiswaLoaded();

        return collect($this->siswaByPrestasiKey[$prestasiKey] ?? []);
    }

    private function ensurePerguruanTinggiLoaded(): void
    {
        if ($this->ptByName !== null) {
            return;
        }

        $this->ptByName = [];
        $this->ptById = [];
        $this->ptByNorm = [];

        foreach (PerguruanTinggi::query()->orderBy('id')->get() as $pt) {
            $this->ptByName[(string) $pt->nama_pt] = $pt;
            $this->ptById[(int) $pt->id] = $pt;
            // Entri dengan id terkecil dipakai sebagai acuan jika ada duplikat nama.
            $this->ptByNorm[self::normalizeIdentity((string) $pt->nama_pt)] ??= $pt;
        }
    }

    /**
     * Kunci pencocokan identitas yang tidak peka huruf besar/kecil, spasi ganda,
     * tanda baca ringan, maupun awalan jenjang ("S1 ", "D4 ", dst).
     */
    public static function normalizeIdentity(?string $value): string
    {
        $value = Str::upper(trim((string) $value));
        $value = preg_replace('/^(?:S[1-3]|D[1-4])[\s.\-:]+/u', '', $value) ?? $value;
        $value = preg_replace('/[\s\x{00A0}]+/u', ' ', $value) ?? $value;
        $value = preg_replace('/\s*([()\/&,.\-])\s*/u', '$1', $value) ?? $value;

        return trim($value);
    }

    public function findPerguruanTinggiById(?int $id): ?PerguruanTinggi
    {
        if ($id === null) {
            return null;
        }

        $this->ensurePerguruanTinggiLoaded();

        return $this->ptById[$id] ?? null;
    }

    public function resolvePerguruanTinggi(string $ptName): PerguruanTinggi
    {
        $this->ensurePerguruanTinggiLoaded();

        $perguruanTinggi = $this->ptByName[$ptName]
            ?? $this->ptByNorm[self::normalizeIdentity($ptName)]
            ?? null;

        if ($perguruanTinggi === null) {
            $jenisPt = PerguruanTinggiClassifier::classify($ptName);
            $this->ptClassified[$ptName] = true;

            $perguruanTinggi = PerguruanTinggi::firstOrCreate(
                ['nama_pt' => $ptName],
                ['jenis_pt' => $jenisPt, 'kode_pt' => null, 'lokasi' => null]
            );

            if (empty($perguruanTinggi->jenis_pt) && $jenisPt) {
                $perguruanTinggi->update(['jenis_pt' => $jenisPt]);
            }

            $this->ptByName[$ptName] = $perguruanTinggi;
            $this->ptById[(int) $perguruanTinggi->id] = $perguruanTinggi;
            $this->ptByNorm[self::normalizeIdentity($ptName)] ??= $perguruanTinggi;

            return $perguruanTinggi;
        }

        if (empty($perguruanTinggi->jenis_pt) && ! isset($this->ptClassified[$ptName])) {
            $this->ptClassified[$ptName] = true;
            $jenisPt = PerguruanTinggiClassifier::classify($ptName);
            if ($jenisPt) {
                $perguruanTinggi->update(['jenis_pt' => $jenisPt]);
            }
        }

        return $perguruanTinggi;
    }

    private function ensureStudyTracersLoaded(): void
    {
        if ($this->tracersBySiswaId !== null) {
            return;
        }

        $this->ensurePerguruanTinggiLoaded();
        $this->tracersBySiswaId = [];

        foreach (StudyTracer::query()->orderBy('id')->get() as $tracer) {
            $tracer->setRelation(
                'perguruanTinggi',
                $this->findPerguruanTinggiById($tracer->perguruan_tinggi_id ? (int) $tracer->perguruan_tinggi_id : null)
            );
            $this->tracersBySiswaId[(int) $tracer->siswa_id][] = $tracer;
        }
    }

    /**
     * @return Collection<int, StudyTracer>
     */
    public function getStudyTracersForSiswa(int $siswaId): Collection
    {
        $this->ensureStudyTracersLoaded();

        return collect($this->tracersBySiswaId[$siswaId] ?? []);
    }

    /**
     * @param  array<int, int>  $siswaIds
     * @return Collection<int, StudyTracer>
     */
    public function getStudyTracersForSiswaIds(array $siswaIds): Collection
    {
        $this->ensureStudyTracersLoaded();

        $results = [];
        foreach ($siswaIds as $id) {
            foreach ($this->tracersBySiswaId[(int) $id] ?? [] as $tracer) {
                $results[] = $tracer;
            }
        }

        return collect($results);
    }

    public function upsertStudyTracer(
        int $siswaId,
        PerguruanTinggi $perguruanTinggi,
        string $prodi,
        string $jalurMasuk,
        array $nilai
    ): StudyTracer {
        $this->ensureStudyTracersLoaded();
        $ptId = (int) $perguruanTinggi->id;
        $ptKey = self::normalizeIdentity($perguruanTinggi->nama_pt);
        $prodiKey = self::normalizeIdentity($prodi);
        $jalurKey = self::normalizeIdentity($jalurMasuk);
        foreach ($this->tracersBySiswaId[$siswaId] ?? [] as $existing) {
            $samePt = (int) $existing->perguruan_tinggi_id === $ptId
                || ($existing->perguruanTinggi && self::normalizeIdentity($existing->perguruanTinggi->nama_pt) === $ptKey);
            if ($samePt
                && self::normalizeIdentity($existing->program_studi) === $prodiKey
                && self::normalizeIdentity($existing->jalur_masuk) === $jalurKey) {
                $existing->fill($nilai);
                if ($existing->isDirty()) {
                    $existing->save();
                }
                $existing->setRelation('perguruanTinggi', $perguruanTinggi);

                return $existing;
            }
        }

        $created = new StudyTracer([
            'siswa_id'            => $siswaId,
            'perguruan_tinggi_id' => $ptId,
            'program_studi'       => $prodi,
            'jalur_masuk'         => $jalurMasuk,
        ]);
        $created->fill($nilai);
        $created->save();
        $created->setRelation('perguruanTinggi', $perguruanTinggi);
        $this->tracersBySiswaId[$siswaId][] = $created;

        return $created;
    }

    private function ensurePrestasiLoaded(): void
    {
        if ($this->prestasiByKey !== null) {
            return;
        }

        $this->prestasiByKey = [];
        foreach (PrestasiMurid::query()->select(['id', 'siswa_id', 'nama_kompetisi', 'deskripsi'])->get() as $prestasi) {
            $key = $this->buildPrestasiCacheKey((int) $prestasi->siswa_id, (string) $prestasi->nama_kompetisi, (string) $prestasi->deskripsi);
            $this->prestasiByKey[$key] = $prestasi;
        }

        $this->tracerPrestasiKeys = [];
        foreach (StudyTracerPrestasi::query()->select(['study_tracer_id', 'prestasi_murid_id'])->get() as $pivot) {
            $pivotKey = (int) $pivot->study_tracer_id.'|'.(int) $pivot->prestasi_murid_id;
            $this->tracerPrestasiKeys[$pivotKey] = true;
        }
    }

    private function buildPrestasiCacheKey(int $siswaId, string $namaKompetisi, string $deskripsi): string
    {
        return $siswaId.'|'. sha1($namaKompetisi."\0".$deskripsi);
    }

    public function findCachedPrestasi(int $siswaId, string $namaKompetisi, string $deskripsi): ?PrestasiMurid
    {
        $this->ensurePrestasiLoaded();

        return $this->prestasiByKey[$this->buildPrestasiCacheKey($siswaId, $namaKompetisi, $deskripsi)] ?? null;
    }

    public function registerCachedPrestasi(PrestasiMurid $prestasi): void
    {
        $this->ensurePrestasiLoaded();
        $key = $this->buildPrestasiCacheKey((int) $prestasi->siswa_id, (string) $prestasi->nama_kompetisi, (string) $prestasi->deskripsi);
        $this->prestasiByKey[$key] = $prestasi;
    }

    public function hasCachedTracerPrestasi(int $studyTracerId, int $prestasiMuridId): bool
    {
        $this->ensurePrestasiLoaded();

        return isset($this->tracerPrestasiKeys[$studyTracerId.'|'.$prestasiMuridId]);
    }

    public function registerCachedTracerPrestasi(int $studyTracerId, int $prestasiMuridId): void
    {
        $this->ensurePrestasiLoaded();
        $this->tracerPrestasiKeys[$studyTracerId.'|'.$prestasiMuridId] = true;
    }

    public function sheets(): array
    {
        $mapping = config('alumni_import.sheets', []);
        $imports = [];

        $availableSheets = [];
        $headingRows = [];

        if ($this->filePath && file_exists($this->filePath)) {
            $reader = IOFactory::createReaderForFile($this->filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($this->filePath);

            foreach ($spreadsheet->getSheetNames() as $name) {
                $availableSheets[] = $name;

                $sheet = $spreadsheet->getSheetByName($name);
                $headingRow = 1;
                $maxScan = min(15, $sheet->getHighestRow()); // Pindai 15 baris pertama

                for ($r = 1; $r <= $maxScan; $r++) {
                    $rowValues = [];
                    foreach ($sheet->getRowIterator($r, $r) as $row) {
                        foreach ($row->getCellIterator() as $cell) {
                            $rowValues[] = strtoupper(trim((string) $cell->getValue()));
                        }
                    }

                    $hasNama = false;
                    $hasProdi = false;

                    foreach ($rowValues as $val) {
                        if (str_contains($val, 'NAMA')) {
                            $hasNama = true;
                        }
                        if (str_contains($val, 'PROGRAM STUDI') || str_contains($val, 'JURUSAN')) {
                            $hasProdi = true;
                        }
                    }

                    // SYARAT MUTLAK: Harus ada kolom NAMA dan PROGRAM STUDI di baris yang sama
                    if ($hasNama && $hasProdi) {
                        $headingRow = $r;
                        break;
                    }
                }
                $headingRows[$name] = $headingRow;
            }

            $spreadsheet->disconnectWorksheets();
        }

        foreach ($mapping as $sheetName => $config) {
            $matched = null;
            foreach ($availableSheets as $available) {
                if (strtoupper(trim($available)) === strtoupper(trim($sheetName))) {
                    $matched = $available;
                    break;
                }
            }

            if ($matched === null) {
                continue;
            }

            if ($this->onlySheets !== [] && ! in_array(
                strtoupper(trim($matched)),
                array_map(fn($s) => strtoupper(trim((string) $s)), $this->onlySheets),
                true
            )) {
                continue;
            }

            $imports[$matched] = new AlumniSheetImport(
                $this,
                $config,
                $matched,
                $headingRows[$matched] ?? 1
            );
        }

        if (empty($imports)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['file' => 'Nama sheet tidak sesuai template impor sekolah.']);
        }

        return $imports;
    }
}
