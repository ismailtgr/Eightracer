<?php

namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use App\Models\SchoolScholarshipObservation;
use App\Services\School\SchoolScholarshipAnalytics;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\Process\Process;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class SchoolScholarshipAnalyticsTest extends TestCase
{
    use RefreshDatabase, PrdFixtures;

    private function source($student, $admission, string $column, string $value): void
    {
        SchoolScholarshipObservation::create([
            'source_key' => hash('sha256', uniqid('', true)), 'source_file_id' => 'school-test',
            'source_sha256' => str_repeat('a', 64), 'source_sheet' => 'SNBT',
            'source_row' => random_int(1, 100000), 'source_column' => 'G', 'tahun_lulus' => 2026,
            'siswa_id' => $student?->id, 'study_tracer_id' => $admission?->id,
            'nama_kolom' => $column, 'nilai_sumber' => $value, 'jenis_keterangan' => 'referensi_beasiswa',
        ]);
    }

    public function test_school_marks_and_named_awards_are_unique_students_without_invented_catalog_or_finances(): void
    {
        $s = $this->student(null, ['tahun_lulus' => 2026]); $t = $this->admission($s);
        $other = $this->student(null, ['tahun_lulus' => 2026]); $a = $this->admission($other);
        $this->student(null, ['tahun_lulus' => 2025]);
        $this->source($s, $t, 'KIPK', 'V');
        $this->source($s, $t, 'KIP', 'YA');
        $this->source($other, $a, 'BEASISWA', 'BEASISWA TELADAN');
        $this->source($other, $a, 'BEASISWA', 'BEASISWA TELADAN');
        foreach (['TPKS', 'BEBAS IPI', 'Retsumeikan Asia Pacific University', 'Tidak menerima beasiswa'] as $value) {
            $this->source($other, $a, 'BEASISWA', $value);
        }
        $this->source(null, null, 'KIPK', 'YA');
        $this->signIn($this->account('administrator'));
        $r = $this->getJson('/api/analitik-beasiswa/sekolah')->assertOk();
        $r->assertJsonPath('data.summary.alumni', 3)->assertJsonPath('data.summary.admitted_alumni', 2)
            ->assertJsonPath('data.summary.kip', 1)->assertJsonPath('data.summary.all_aid', 2)
            ->assertJsonPath('data.summary.scholarship_non_kip', 1)->assertJsonPath('data.summary.source_unlinked', 1)
            ->assertJsonPath('data.financial.ukt.minimum', null)->assertJsonPath('data.financial.ukt.known', 0)
            ->assertJsonPath('data.financial.ukt.unknown', 3)->assertJsonPath('data.financial.ipk.mean', null)
            ->assertJsonCount(2, 'data.financial.ranges')->assertJsonCount(0, 'data.periods')
            ->assertDontSee('PRIVATE_PHONE')->assertDontSee('nama_lengkap');
        $this->assertDatabaseCount('basis_data_beasiswa', 0);
        $this->assertDatabaseCount('alumni_progress', 0);
        $this->assertDatabaseCount('school_scholarship_observations', 9);
    }

    public function test_campus_filter_does_not_assign_award_to_a_different_admission_and_periods_are_not_guessed(): void
    {
        $s = $this->student(null, ['tahun_lulus' => 2026]);
        $first = $this->admission($s); $second = $this->admission($s);
        $second->update(['program_studi' => 'Ekonomi']);
        $this->source($s, $first, 'KIPK', 'V');
        $this->signIn($this->account('administrator'));
        $this->getJson('/api/analitik-beasiswa/sekolah?perguruan_tinggi_id='.$second->perguruan_tinggi_id)
            ->assertOk()->assertJsonPath('data.summary.alumni', 1)->assertJsonPath('data.summary.kip', 0);
        $this->getJson('/api/analitik-beasiswa/sekolah?prodi=info')->assertOk()->assertJsonPath('data.summary.kip', 1);
        $this->getJson('/api/analitik-beasiswa/sekolah?periode=2026')->assertOk()->assertJsonPath('data.summary.alumni', 0)
            ->assertJsonPath('data.summary.kip', 0)->assertJsonCount(0, 'data.periods');
        $this->getJson('/api/analitik-beasiswa/sekolah?beasiswa_id=kip')->assertOk()->assertJsonPath('data.summary.kip', 1);
        $this->getJson('/api/analitik-beasiswa/sekolah?beasiswa_id=invalid')->assertUnprocessable();
        $this->getJson('/api/analitik-beasiswa/sekolah?angkatan=abc')->assertUnprocessable();
    }

    public function test_latest_progress_does_not_double_count_students_and_zero_ukt_is_known(): void
    {
        $s = $this->student(null, ['tahun_lulus' => 2026]); $t = $this->admission($s);
        $award = BasisDataBeasiswa::create(['nama_beasiswa' => 'Program Sekolah', 'jenjang' => 'Kuliah', 'is_active' => true]);
        $this->signIn($this->account('administrator'));
        $body = ['semester' => 1, 'periode' => 'Semester 1',
            'status_pendidikan' => 'aktif', 'tanggal_update' => today()->subDay()->toDateString(),
            'ipk_terkini' => 3, 'nominal_ukt' => 1000000, 'penerima_kipk' => true,
            'beasiswa' => [['beasiswa_id' => $award->id, 'status_beasiswa' => 'diterima']]];
        $this->postJson('/api/alumni/'.$t->id.'/college-progress', $body)->assertCreated();
        $this->postJson('/api/alumni/'.$t->id.'/college-progress', [...$body, 'semester' => 2, 'periode' => 'Semester 2',
            'tanggal_update' => today()->toDateString(), 'ipk_terkini' => 3.5, 'nominal_ukt' => 0, 'penerima_kipk' => false])->assertCreated();
        $this->getJson('/api/analitik-beasiswa/sekolah')->assertOk()->assertJsonPath('data.summary.all_aid', 1)
            ->assertJsonPath('data.summary.kip', 0)->assertJsonPath('data.financial.measured_alumni', 1)
            ->assertJsonPath('data.financial.ukt.minimum', 0)->assertJsonPath('data.financial.ukt.known', 1)
            ->assertJsonPath('data.financial.ipk.mean', 3.5)->assertJsonCount(2, 'data.periods');
        $this->getJson('/api/analitik-beasiswa/sekolah?periode=Semester%201')->assertOk()->assertJsonPath('data.summary.kip', 1)
            ->assertJsonPath('data.financial.ipk.mean', 3);
        $this->getJson('/api/analitik-beasiswa/sekolah?beasiswa_id='.$award->id)->assertOk()->assertJsonPath('data.summary.all_aid', 1);
    }

    public function test_students_are_blocked_and_administrator_role_can_read_staff_analytics(): void
    {
        $this->getJson('/api/analitik-beasiswa/sekolah')->assertUnauthorized();
        $this->signIn($this->account());
        $this->getJson('/api/analitik-beasiswa/sekolah')->assertForbidden();
        $this->getJson('/api/analitik-beasiswa/sekolah/pdf')->assertForbidden();
        $this->signIn($this->account('administrator', ['email_verified_at' => null]));
        // SchoolAccess treats the provisioned administrator role as the staff grant.
        $this->getJson('/api/analitik-beasiswa/sekolah')->assertOk();
    }

    public function test_verified_administrator_can_download_a_valid_analytics_pdf_when_renderer_is_installed(): void
    {
        $python = (string) config('b4.python_binary');
        $probe = new Process([$python, '-c', 'import reportlab']);
        $probe->setTimeout(10)->run();
        if (! $probe->isSuccessful()) {
            $this->markTestSkipped('Python dan ReportLab untuk ekspor PDF belum tersedia.');
        }

        $student = $this->student(null, ['tahun_lulus' => 2026]);
        $this->admission($student);
        $this->signIn($this->account('administrator'));

        $response = $this->get('/api/analitik-beasiswa/sekolah/pdf?angkatan=2026');

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $response->getContent());
        $this->assertStringContainsString('eightracer-analitik-beasiswa.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_catalog_detail_exposes_the_existing_criteria_contract_and_pdf_failure_is_generic(): void
    {
        $b = BasisDataBeasiswa::create(['nama_beasiswa' => 'Program Sekolah', 'jenjang' => 'Kuliah',
            'periode_apply' => 'September - Oktober', 'is_active' => true]);
        $b->kriteriaKelayakanBeasiswa()->create(['nama_kriteria' => 'Nilai rapor', 'tipe_kriteria' => 'rata_rata_rapor', 'operator' => '>=', 'nilai_kriteria' => '85']);
        $this->signIn($this->account('administrator'));
        $this->getJson('/api/beasiswa/'.$b->id)->assertOk()->assertJsonCount(1, 'data.kriteria')
            ->assertJsonPath('data.kriteria.0.nilai_kriteria', '85')->assertJsonPath('data.status_pendaftaran', 'belum_ditentukan');
        $this->getJson('/api/beasiswa')->assertOk()->assertJsonCount(1, 'data.0.kriteria');
        config(['b4.python_binary' => 'invalid-internal-binary']);
        $this->getJson('/api/analitik-beasiswa/sekolah/pdf')->assertStatus(503)->assertDontSee('invalid-internal-binary');
    }

    public function test_gpa_distribution_counts_latest_values_at_boundaries_without_counting_null_as_zero(): void
    {
        foreach ([null, 0, 2.49, 2.5, 3.0, 3.49, 3.5, 4] as $value) {
            $student = $this->student(null, ['tahun_lulus' => 2026]);
            $admission = $this->admission($student);
            \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
                'tahun_lulus' => 2026, 'periode' => 'Ganjil 2026/2027', 'semester' => 1,
                'status_pendidikan' => 'aktif', 'tanggal_update' => today(), 'is_current' => true, 'ipk_terkini' => $value]);
        }
        $this->signIn($this->account('administrator'));
        $response = $this->getJson('/api/analitik-beasiswa/sekolah')->assertOk();
        $response->assertJsonPath('data.financial.ipk.known', 7)->assertJsonPath('data.financial.ipk.unknown', 1);
        $this->assertSame([2, 1, 2, 2], array_column($response->json('data.financial.ipk_distribution'), 'count'));
    }

    public function test_award_confirmation_without_period_keeps_recipient_totals_without_empty_trends(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2026]);
        $admission = $this->admission($student);
        \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
            'tahun_lulus' => 2026, 'periode' => null, 'semester' => null, 'is_current' => true,
            'penerima_kipk' => true, 'ipk_terkini' => null, 'nominal_ukt' => null, 'tanggal_update' => today()]);
        $report = app(SchoolScholarshipAnalytics::class)->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));
        $this->assertSame(1, $report['summary']['kip']);
        $this->assertSame(1, $report['summary']['all_aid']);
        $this->assertCount(0, $report['periods']);
        $this->assertCount(0, $report['financial']['ipk_trend']);
        $this->assertSame(0, $report['financial']['ukt']['known']);
        $this->assertNull($report['financial']['ukt']['minimum']);
    }

    public function test_only_known_periods_enter_trends_and_real_zero_tuition_is_preserved(): void
    {
        foreach ([null, '   ', 'Ganjil 2026/2027'] as $period) {
            $student = $this->student(null, ['tahun_lulus' => 2026]);
            $admission = $this->admission($student);
            \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
                'tahun_lulus' => 2026, 'periode' => $period, 'semester' => $period === 'Ganjil 2026/2027' ? 1 : null,
                'is_current' => true, 'penerima_kipk' => true, 'ipk_terkini' => 3.5,
                'nominal_ukt' => 0, 'tanggal_update' => today()]);
        }
        $report = app(SchoolScholarshipAnalytics::class)->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));
        $this->assertSame(3, $report['summary']['kip']);
        $this->assertCount(1, $report['periods']);
        $this->assertSame('Ganjil 2026/2027', $report['periods'][0]['label']);
        $this->assertSame(1, $report['periods'][0]['count']);
        $this->assertCount(1, $report['financial']['ipk_trend']);
        $this->assertSame(0.0, (float) $report['financial']['ukt']['minimum']);
    }

    public function test_period_trends_are_sorted_chronologically_without_guessing_missing_periods(): void
    {
        foreach ([
            ['Ganjil 2025/2026', 1],
            ['Semester 10', 10],
            ['Genap 2024/2025', 2],
            ['Semester 2', 2],
        ] as [$period, $semester]) {
            $student = $this->student(null, ['tahun_lulus' => 2026]);
            $admission = $this->admission($student);
            \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
                'tahun_lulus' => 2026, 'periode' => $period, 'semester' => $semester,
                'is_current' => true, 'tanggal_update' => today()]);
        }
        $studentWithoutPeriod = $this->student(null, ['tahun_lulus' => 2026]);
        $admissionWithoutPeriod = $this->admission($studentWithoutPeriod);
        \App\Models\AlumniProgress::create(['siswa_id' => $studentWithoutPeriod->id,
            'study_tracer_id' => $admissionWithoutPeriod->id, 'tahun_lulus' => 2026, 'periode' => null,
            'semester' => null, 'is_current' => true, 'tanggal_update' => today()]);

        $report = app(SchoolScholarshipAnalytics::class)->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));

        $this->assertSame(['Genap 2024/2025', 'Ganjil 2025/2026', 'Semester 2', 'Semester 10'],
            array_column($report['periods'], 'label'));
        $this->assertSame(array_column($report['periods'], 'label'),
            array_column($report['financial']['ipk_trend'], 'label'));
        $this->assertSame(5, $report['summary']['alumni']);
        $this->assertCount(4, $report['periods']);
    }

    public function test_tuition_ranges_use_progress_for_each_matching_admission(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2026]);
        $firstAdmission = $this->admission($student);
        $secondAdmission = $this->admission($student);
        $secondAdmission->update(['program_studi' => 'Kedokteran']);
        foreach ([[$firstAdmission, 2000000, 3.4, today()->subDay()], [$secondAdmission, 4000000, 3.8, today()]] as [$admission, $ukt, $ipk, $updated]) {
            \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
                'tahun_lulus' => 2026, 'periode' => 'Semester 1', 'semester' => 1, 'is_current' => true,
                'tanggal_update' => $updated, 'nominal_ukt' => $ukt, 'ipk_terkini' => $ipk]);
        }

        $report = app(SchoolScholarshipAnalytics::class)->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));

        $this->assertSame(1, $report['financial']['measured_alumni']);
        $this->assertSame(3.8, $report['financial']['ipk']['mean']);
        $this->assertCount(2, $report['financial']['ranges']);
        $this->assertSame([2000000.0, 4000000.0], $report['financial']['ranges']->pluck('stats.minimum')->sort()->values()->all());
        $this->assertSame([2000000.0, 4000000.0], $report['financial']['tuition_ranges']['by_university']->pluck('stats.minimum')->sort()->values()->all());
    }

    public function test_missing_profile_graduation_year_can_use_one_recorded_current_progress_year_for_ukt(): void
    {
        $student = $this->student();
        $admission = $this->admission($student);
        \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $admission->id,
            'tahun_lulus' => 2026, 'periode' => 'Semester 1', 'semester' => 1, 'status_pendidikan' => 'aktif',
            'is_current' => true, 'tanggal_update' => today(), 'nominal_ukt' => 1500000]);

        $report = app(SchoolScholarshipAnalytics::class)->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));

        $this->assertSame(1, $report['summary']['alumni']);
        $this->assertSame(1, $report['financial']['ukt']['known']);
        $this->assertSame(1500000.0, $report['financial']['ukt']['minimum']);
        $this->assertSame(1, $report['financial']['tuition_ranges']['by_university'][0]['stats']['known']);
        $this->assertSame(1, $report['financial']['tuition_ranges']['by_program'][0]['stats']['known']);
    }

    public function test_awards_across_admissions_and_periods_are_counted_once_per_alumnus(): void
    {
        $student = $this->student(null, ['tahun_lulus' => 2026]);
        $firstAdmission = $this->admission($student);
        $secondAdmission = $this->admission($student);
        $scholarship = BasisDataBeasiswa::create(['nama_beasiswa' => 'Bantuan Pendidikan Uji', 'jenjang' => 'Kuliah', 'is_active' => true]);
        $earlier = \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $firstAdmission->id,
            'tahun_lulus' => 2026, 'periode' => 'Semester 1', 'semester' => 1, 'is_current' => true,
            'tanggal_update' => today()->subDays(10), 'penerima_kipk' => true]);
        \App\Models\AlumniProgressBeasiswa::create(['alumni_progress_id' => $earlier->id, 'beasiswa_id' => $scholarship->id,
            'status_beasiswa' => 'diterima', 'periode' => 'Semester 1', 'beasiswa_snapshot' => ['nama_beasiswa' => $scholarship->nama_beasiswa]]);
        \App\Models\AlumniProgress::create(['siswa_id' => $student->id, 'study_tracer_id' => $secondAdmission->id,
            'tahun_lulus' => 2026, 'periode' => 'Semester 1', 'semester' => 1, 'is_current' => true,
            'tanggal_update' => today(), 'penerima_kipk' => false]);

        $service = app(SchoolScholarshipAnalytics::class);
        $report = $service->aggregate(Request::create('/api/analitik-beasiswa/sekolah'));
        $filtered = $service->aggregate(Request::create('/api/analitik-beasiswa/sekolah', 'GET', ['beasiswa_id' => (string) $scholarship->id]));

        $this->assertSame(0, $report['summary']['kip']);
        $this->assertSame(1, $report['summary']['scholarship_non_kip']);
        $this->assertSame(1, $report['summary']['all_aid']);
        $this->assertCount(1, $report['periods']);
        $this->assertSame(1, $report['periods'][0]['count']);
        $this->assertSame(1, $report['periods'][0]['kipk']);
        $this->assertSame(1, $report['periods'][0]['scholarships'][0]['accepted']);
        $this->assertSame(1, $filtered['summary']['alumni']);
        $this->assertSame(1, $filtered['summary']['all_aid']);
        $this->assertSame(1, $filtered['scholarships'][0]['count']);
    }
}
