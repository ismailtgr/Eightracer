<?php

namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use App\Services\Beasiswa\OfficialScholarshipEligibility;
use App\Services\Beasiswa\ScholarshipCatalogDocument;
use App\Services\Beasiswa\TfidfScholarshipModel;
use App\Services\School\ScholarshipCatalogSourceSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ScholarshipCatalogSourceSyncTest extends TestCase
{
    use RefreshDatabase;

    private function dataset(): array
    {
        return json_decode(file_get_contents(database_path('data/scholarships/reconciled-20261207.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_preview_is_read_only_and_commit_preserves_existing_verified_program(): void
    {
        $existing = new BasisDataBeasiswa;
        $existing->forceFill(['nama_beasiswa' => 'KIP-K', 'jenjang' => 'Kuliah', 'is_active' => false,
            'official_policy' => ['version' => 'keep-original'], 'deskripsi' => 'Deskripsi terverifikasi lama'])->save();
        $before = $existing->fresh()->getAttributes();
        $sync = app(ScholarshipCatalogSourceSync::class);
        $preview = $sync->preview($this->dataset(), 'source-hash');
        $this->assertDatabaseCount('basis_data_beasiswa', 1);
        $receipt = $sync->commit($preview['plan'], $preview['digest'], 'source-hash');
        $this->assertCount(10, $receipt['created']);
        $this->assertSame([$existing->id], $receipt['preserved']);
        $this->assertSame($before, $existing->fresh()->getAttributes());
        $this->assertDatabaseCount('basis_data_beasiswa', 11);
        $this->assertDatabaseCount('alumni_progress_beasiswa', 0);
        $this->assertDatabaseCount('kriteria_kelayakan_beasiswa', 2);
        $again = $sync->preview($this->dataset(), 'source-hash');
        $this->assertSame(['preserve'], array_values(array_unique(array_column($again['plan']['operations'], 'action'))));
    }

    public function test_manual_only_program_cannot_become_eligible_and_unknown_duration_stays_null(): void
    {
        $sync = app(ScholarshipCatalogSourceSync::class);
        $preview = $sync->preview($this->dataset(), 'source-hash');
        $sync->commit($preview['plan'], $preview['digest'], 'source-hash');
        $program = BasisDataBeasiswa::where('nama_beasiswa', 'DUT-BGI Scholarship')->firstOrFail();
        $this->assertNull($program->durasi);
        $result = app(OfficialScholarshipEligibility::class)->evaluate([], [], $program);
        $this->assertFalse($result['memenuhi']);
        $this->assertFalse($result['lengkap']);
        $this->assertContains('belum_diketahui', array_column($result['checklist'], 'status'));
    }

    public function test_imported_catalog_is_available_to_ml_without_raw_source_notes(): void
    {
        $sync = app(ScholarshipCatalogSourceSync::class);
        $dataset = $this->dataset();
        $dataset['items'][0]['official_policy']['reconciliation']['notes'] = 'PRIVATE_SOURCE_MARKER';
        $preview = $sync->preview($dataset, 'source-hash');
        $sync->commit($preview['plan'], $preview['digest'], 'source-hash');
        $documents = BasisDataBeasiswa::orderBy('id')->get()->mapWithKeys(fn ($row) => [
            $row->id => app(ScholarshipCatalogDocument::class)->document($row),
        ])->all();
        $model = app(TfidfScholarshipModel::class)->fit($documents);
        $this->assertSame('ready', $model['status']);
        $this->assertSame(11, $model['documents']);
        $this->assertStringNotContainsString('PRIVATE_SOURCE_MARKER', implode(' ', $documents));
        $binus = BasisDataBeasiswa::where('nama_beasiswa', 'Mentor Scholarship BINUS University')->firstOrFail();
        $scores = app(TfidfScholarshipModel::class)->similarities($model, 'mentor BINUS');
        $this->assertGreaterThan(0, $scores[$binus->id]);
        $this->assertStringContainsString('BINUS University', $documents[$binus->id]);
    }

    public function test_invalid_digest_rejects_entire_import(): void
    {
        $sync = app(ScholarshipCatalogSourceSync::class);
        $preview = $sync->preview($this->dataset(), 'source-hash');
        try { $sync->commit($preview['plan'], str_repeat('0', 64), 'source-hash'); $this->fail('Digest salah diterima'); }
        catch (ValidationException) { $this->assertDatabaseCount('basis_data_beasiswa', 0); }
    }

    public function test_changed_database_rejects_stale_plan_without_partial_writes(): void
    {
        $sync = app(ScholarshipCatalogSourceSync::class);
        $preview = $sync->preview($this->dataset(), 'source-hash');
        BasisDataBeasiswa::create(['nama_beasiswa' => 'Program lain', 'jenjang' => 'SMA']);
        try { $sync->commit($preview['plan'], $preview['digest'], 'source-hash'); $this->fail('Pratinjau usang diterima'); }
        catch (ValidationException) { $this->assertDatabaseCount('basis_data_beasiswa', 1); }
    }

    public function test_expired_or_changed_source_rejects_import(): void
    {
        $sync = app(ScholarshipCatalogSourceSync::class);
        $preview = $sync->preview($this->dataset(), 'source-hash');
        try { $sync->commit($preview['plan'], $preview['digest'], 'other-source'); $this->fail('Sumber berubah diterima'); }
        catch (ValidationException) { $this->assertDatabaseCount('basis_data_beasiswa', 0); }
        $this->travel(25)->hours();
        try { $sync->commit($preview['plan'], $preview['digest'], 'source-hash'); $this->fail('Pratinjau kedaluwarsa diterima'); }
        catch (ValidationException) { $this->assertDatabaseCount('basis_data_beasiswa', 0); }
    }

    public function test_command_preserves_original_source_columns_and_excludes_template(): void
    {
        $this->artisan('scholarships:sync-school-catalog')->assertSuccessful();
        $this->assertDatabaseCount('basis_data_beasiswa', 0);
        $files = glob(storage_path('app/private/catalog-source-sync/*.json'));
        $found = false;
        foreach ($files as $file) {
            $saved = json_decode(file_get_contents($file), true);
            if (($saved['plan']['version'] ?? null) !== 'reconciled-20261207-v1') continue;
            foreach ($saved['plan']['operations'] as $op) {
                $this->assertStringNotContainsString('CONTOH UJI', $op['item']['nama_beasiswa']);
                if ($op['item']['nama_beasiswa'] === 'Beasiswa Garuda') {
                    $rows = $op['item']['official_policy']['reconciliation']['source_rows'];
                    $this->assertCount(7, $rows);
                    $this->assertSame('Nilai_rapot', $rows[0]['values'][11]);
                    $this->assertSame('Skor_IQ', $rows[1]['values'][11]);
                    $this->assertCount(15, $rows[0]['values']);
                    $found = true;
                }
            }
        }
        $this->assertTrue($found);
    }
}
