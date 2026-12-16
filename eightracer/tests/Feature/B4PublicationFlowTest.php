<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class B4PublicationFlowTest extends TestCase
{
    use RefreshDatabase, PrdFixtures;

    public function test_admin_progress_is_available_to_signed_in_students_without_a_publish_step(): void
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
        $this->postJson('/api/alumni/'.$admission->id.'/college-progress', $payload)->assertCreated();
        $this->assertDatabaseHas('alumni_progress', ['study_tracer_id' => $admission->id, 'is_published' => true, 'publish_financials' => true]);

        $this->signIn($studentAccount);
        $this->getJson('/api/jejak-alumni/'.$admission->id)->assertOk()
            ->assertJsonPath('data.progress.0.ipk_terkini', '3.50')
            ->assertJsonPath('data.progress.0.nominal_ukt', '1500000.00')
            ->assertJsonPath('data.progress.0.penerima_kipk', true);
    }

    public function test_students_cannot_edit_admin_alumni_records(): void
    {
        $studentAccount = $this->account();
        $student = $this->student($studentAccount, ['tahun_lulus' => 2026]);
        $admission = $this->admission($student);
        $this->signIn($studentAccount);

        $this->postJson('/api/alumni/'.$admission->id.'/college-progress', [])->assertForbidden();
    }
}
