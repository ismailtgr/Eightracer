<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class B4PublicationFlowTest extends TestCase
{
    use RefreshDatabase, PrdFixtures;

    public function test_admin_publishes_admission_and_progress_separately_with_financial_consent(): void
    {
        $studentAccount = $this->account();
        $student = $this->student($studentAccount, ['tahun_lulus' => 2026]);
        $admission = $this->admission($student);
        $admin = $this->account('administrator');
        $payload = [
            'periode' => 'Ganjil 2026/2027', 'semester' => 1, 'status_pendidikan' => 'aktif',
            'tanggal_update' => now('Asia/Jakarta')->toDateString(), 'ipk_terkini' => 3.5,
            'penerima_kipk' => true, 'nominal_ukt' => 1500000, 'nominal_ipi' => null, 'beasiswa' => [],
        ];

        $this->signIn($admin);
        $progressId = $this->postJson('/api/alumni/'.$admission->id.'/college-progress', $payload)
            ->assertCreated()->json('data.id');

        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertNotFound();

        $this->signIn($admin);
        $consent = ['consent_reference' => 'Persetujuan alumni tercatat', 'persetujuan_dikonfirmasi' => true];
        $this->patchJson('/api/alumni/'.$admission->id.'/publication', ['is_published' => true, ...$consent])->assertOk();
        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertOk()->assertJsonCount(0, 'data.progress');

        $this->signIn($admin);
        $this->patchJson('/api/alumni-progress/'.$progressId.'/publication', [
            'is_published' => true, 'publish_financials' => false, ...$consent,
        ])->assertOk();
        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertOk()
            ->assertJsonCount(1, 'data.progress')->assertJsonMissingPath('data.progress.0.nominal_ukt');

        $this->signIn($admin);
        $this->patchJson('/api/alumni-progress/'.$progressId.'/publication', [
            'is_published' => true, 'publish_financials' => true, ...$consent,
        ])->assertOk();
        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertOk()
            ->assertJsonPath('data.progress.0.nominal_ukt', '1500000.00');

        $this->signIn($admin);
        $this->patchJson('/api/alumni/'.$admission->id.'/publication', ['is_published' => false])->assertOk();
        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertNotFound();
        $this->signIn($admin);
        $this->patchJson('/api/alumni/'.$admission->id.'/publication', ['is_published' => true, ...$consent])->assertOk();
        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertOk()->assertJsonCount(0, 'data.progress');
    }

    public function test_students_cannot_change_publication_settings(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2026]);
        $admission = $this->admission($student);
        $progress = \App\Models\AlumniProgress::create([
            'siswa_id' => $student->id, 'study_tracer_id' => $admission->id, 'tahun_lulus' => 2026,
            'periode' => 'Ganjil 2026/2027', 'semester' => 1, 'status_pendidikan' => 'aktif',
            'tanggal_update' => today(), 'is_current' => true,
        ]);
        $this->signIn($this->account());
        $this->patchJson('/api/alumni/'.$admission->id.'/publication', ['is_published' => true])->assertForbidden();
        $this->patchJson('/api/alumni-progress/'.$progress->id.'/publication', [
            'is_published' => true, 'publish_financials' => false,
        ])->assertForbidden();
    }
}
