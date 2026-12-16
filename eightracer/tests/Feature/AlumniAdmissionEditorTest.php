<?php

namespace Tests\Feature;

use App\Models\StudyTracer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class AlumniAdmissionEditorTest extends TestCase
{
    use PrdFixtures, RefreshDatabase;

    private function payload(StudyTracer $record, array $extra = []): array
    {
        return [...[
            'perguruan_tinggi_id' => $record->perguruan_tinggi_id,
            'strata_pendidikan' => 'S1',
            'program_studi' => 'Informatika',
            'jalur_masuk' => 'SNBT',
            'sub_jalur_mandiri' => null,
            'pilihan_ke' => 1,
            'tahun_masuk_pt' => 2025,
            'tanggal_masuk_pt' => '2025-08-12',
            'nilai_rapor_pendaftaran' => null,
            'skor_utbk' => 620,
            'is_pelamar_kipk' => null,
        ], ...$extra];
    }

    public function test_admin_can_correct_admission_fields_without_a_publication_consent_step(): void
    {
        $record = $this->admission($this->student(null, ['tahun_lulus' => 2024]));
        $record->forceFill(['izinkan_tampil_di_buku' => false, 'consent_reference' => 'legacy consent', 'consent_at' => now(), 'consent_by' => null])->save();
        $this->signIn($this->account('administrator'));

        $this->putJson('/api/alumni/'.$record->id.'/admission', $this->payload($record, [
            'program_studi' => 'Sistem Informasi', 'jalur_masuk' => 'Mandiri', 'sub_jalur_mandiri' => 'Tes Kampus',
        ]))->assertOk()->assertJsonPath('data.program_studi', 'Sistem Informasi')
            ->assertJsonPath('data.jalur_masuk', 'Mandiri')->assertJsonPath('data.sub_jalur_mandiri', 'Tes Kampus');

        $saved = $record->fresh();
        $this->assertSame('Sistem Informasi', $saved->program_studi);
        $this->assertSame('Mandiri', $saved->jalur_masuk);
        $this->assertTrue((bool) $saved->izinkan_tampil_di_buku);
        $this->assertNull($saved->consent_reference);
        $this->assertNull($saved->consent_at);
        $this->assertNull($saved->consent_by);
    }

    public function test_edit_is_staff_only_and_cannot_change_admission_identity_status_or_consent(): void
    {
        $record = $this->admission($this->student(null, ['tahun_lulus' => 2024]));
        $url = '/api/alumni/'.$record->id.'/admission';
        $this->putJson($url, $this->payload($record))->assertUnauthorized();
        $this->signIn($this->account());
        $this->putJson($url, $this->payload($record))->assertForbidden();
        $this->signIn($this->account('administrator'));

        foreach ([
            ['status_penerimaan' => 'menunggu'], ['siswa_id' => 999], ['izinkan_tampil_di_buku' => true],
            ['consent_reference' => 'forged'], ['jalur_masuk' => 'SNBT', 'sub_jalur_mandiri' => 'Tes Kampus'],
        ] as $extra) $this->putJson($url, $this->payload($record, $extra))->assertUnprocessable();
        $this->assertSame('diterima', $record->fresh()->status_penerimaan);
        $this->assertFalse((bool) $record->fresh()->izinkan_tampil_di_buku);
    }

    public function test_rejected_records_and_inconsistent_entry_dates_cannot_be_edited(): void
    {
        $record = $this->admission($this->student(null, ['tahun_lulus' => 2024]));
        $this->signIn($this->account('administrator'));
        $url = '/api/alumni/'.$record->id.'/admission';
        $this->putJson($url, $this->payload($record, ['tahun_masuk_pt' => 2026, 'tanggal_masuk_pt' => '2025-08-12']))->assertUnprocessable();
        $this->putJson($url, $this->payload($record, ['tahun_masuk_pt' => 2023, 'tanggal_masuk_pt' => null]))->assertUnprocessable();
        $record->forceFill(['status_penerimaan' => 'tidak_diterima'])->save();
        $this->putJson($url, $this->payload($record))->assertNotFound();
    }

    public function test_existing_legacy_degree_and_admission_path_can_be_preserved_but_not_reintroduced(): void
    {
        $record = $this->admission($this->student(null, ['tahun_lulus' => 2024]));
        $record->forceFill(['strata_pendidikan' => 'Profesi', 'jalur_masuk' => 'Swasta'])->save();
        $this->signIn($this->account('administrator'));
        $url = '/api/alumni/'.$record->id.'/admission';

        $this->putJson($url, $this->payload($record, ['strata_pendidikan' => 'Profesi', 'jalur_masuk' => 'Swasta']))
            ->assertOk()->assertJsonPath('data.strata_pendidikan', 'Profesi')->assertJsonPath('data.jalur_masuk', 'Swasta');
        $this->putJson($url, $this->payload($record, ['strata_pendidikan' => 'Profesi Baru']))->assertUnprocessable();
        $this->putJson($url, $this->payload($record, ['jalur_masuk' => 'Jalur Buatan']))->assertUnprocessable();
    }
}
