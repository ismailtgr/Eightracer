<?php

namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use App\Services\School\AlumniService;
use App\Services\School\BulkImportModules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class AlumniScholarshipDurationTest extends TestCase
{
    use PrdFixtures, RefreshDatabase;

    public function test_import_keeps_recipient_duration_separate_from_catalog_and_preserves_it_on_correction(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2025]);
        $admission = $this->admission($student);
        $other = $this->admission($student);
        $actor = $this->account('administrator');
        $program = BasisDataBeasiswa::create(['nama_beasiswa' => 'Beasiswa Uji', 'jenjang' => 'Kuliah', 'durasi' => 8, 'satuan_durasi' => 'semester']);
        $raw = ['siswa_id' => $student->id, 'study_tracer_id' => $admission->id, 'periode' => '2026/2027', 'semester' => 3,
            'status_pendidikan' => 'aktif', 'tanggal_update' => now('Asia/Jakarta')->toDateString(), 'beasiswa_id' => $program->id,
            'status_beasiswa' => 'diterima', 'keterangan_durasi_beasiswa' => '6 Semester dari Semester 3'];
        $modules = app(BulkImportModules::class);
        $id = $modules->apply($modules->prepare('financial', $raw, 'upsert'), $actor);
        $progress = \App\Models\AlumniProgress::findOrFail($id);
        $this->assertSame('6 Semester dari Semester 3', $progress->alumniProgressBeasiswa->first()->beasiswa_snapshot['keterangan_durasi']);
        $this->assertSame('8.00', $program->fresh()->durasi);
        $this->assertSame(0, $other->alumniProgress()->count());
        $this->assertNull($progress->nominal_ukt);
        $this->assertFalse($progress->is_published);
        unset($raw['keterangan_durasi_beasiswa']);
        $raw['ipk_terkini'] = '3.82';
        $revisedId = $modules->apply($modules->prepare('financial', $raw, 'upsert'), $actor);
        $revised = \App\Models\AlumniProgress::findOrFail($revisedId);
        $this->assertFalse($progress->fresh()->is_current);
        $this->assertSame(2, $revised->revision);
        $this->assertSame('6 Semester dari Semester 3', $revised->alumniProgressBeasiswa->first()->beasiswa_snapshot['keterangan_durasi']);
        $output = app(AlumniService::class)->progress($revised, true);
        $this->assertSame('6 Semester dari Semester 3', $output['beasiswa'][0]['keterangan_durasi']);
        $request = \Illuminate\Http\Request::create('/', 'POST', [
            'study_tracer_id' => $admission->id, 'periode' => '2026/2027', 'semester' => 3,
            'status_pendidikan' => 'aktif', 'tanggal_update' => now('Asia/Jakarta')->toDateString(),
            'beasiswa' => [['beasiswa_id' => $program->id, 'status_beasiswa' => 'diterima']],
        ]);
        $manualRevision = app(AlumniService::class)->saveProgress($request, $student, $revised);
        $this->assertSame('6 Semester dari Semester 3', $manualRevision->alumniProgressBeasiswa->first()->beasiswa_snapshot['keterangan_durasi']);
    }

    public function test_duration_requires_a_catalog_program_and_cannot_be_attached_to_another_students_admission(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2025]);
        $admission = $this->admission($this->student(null, ['tahun_lulus' => 2025]));
        $raw = ['siswa_id' => $student->id, 'study_tracer_id' => $admission->id, 'periode' => '2026', 'semester' => 3,
            'status_pendidikan' => 'aktif', 'tanggal_update' => now('Asia/Jakarta')->toDateString(), 'keterangan_durasi_beasiswa' => '8 semester'];
        try { app(BulkImportModules::class)->prepare('financial', $raw, 'upsert'); $this->fail('Durasi tanpa program diterima'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('beasiswa_id', $error->errors()); }
        $program = BasisDataBeasiswa::create(['nama_beasiswa' => 'Uji', 'jenjang' => 'Kuliah']);
        $raw += ['beasiswa_id' => $program->id, 'status_beasiswa' => 'diterima'];
        $this->expectException(ValidationException::class);
        app(BulkImportModules::class)->prepare('financial', $raw, 'upsert');
    }
}
