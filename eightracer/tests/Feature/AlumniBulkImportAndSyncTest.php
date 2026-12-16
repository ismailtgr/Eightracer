<?php

namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use App\Models\Siswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class AlumniBulkImportAndSyncTest extends TestCase
{
    use PrdFixtures, RefreshDatabase;

    public function test_bulk_import_requires_staff_role(): void
    {
        $this->postJson('/api/alumni/bulk-import', ['rows' => []])->assertUnauthorized();
        $this->signIn($this->account('siswa'));
        $this->postJson('/api/alumni/bulk-import', ['rows' => []])->assertForbidden();
    }

    public function test_bulk_import_syncs_alumni_progress_and_scholarships_to_admin_and_student_views(): void
    {
        BasisDataBeasiswa::create([
            'nama_beasiswa' => 'Beasiswa Indonesia Maju',
            'jenjang' => 'Kuliah',
            'is_active' => true,
        ]);

        $admin = $this->account('administrator');
        $studentUser = $this->account('siswa');
        $this->student($studentUser);

        $this->signIn($admin);

        $today = now('Asia/Jakarta')->toDateString();
        $payload = [
            'publish_to_student' => true,
            'rows' => [
                [
                    'nama_lengkap' => 'Salsabila Putri',
                    'nisn' => '0071234567',
                    'kelas_terakhir' => 'XII IPA 1',
                    'tahun_lulus' => 2025,
                    'nama_pt' => 'Universitas Brawijaya',
                    'jenis_pt' => 'Negeri',
                    'program_studi' => 'Teknik Informatika',
                    'strata_pendidikan' => 'S1',
                    'jalur_masuk' => 'Mandiri',
                    'sub_jalur_mandiri' => 'Skor UTBK',
                    'pilihan_ke' => 1,
                    'status_penerimaan' => 'diterima',
                    'tahun_masuk_pt' => 2025,
                    'tanggal_masuk_pt' => '2025-08-18',
                    'nilai_rapor_pendaftaran' => 92.4,
                    'skor_utbk' => 685.5,
                    'is_pelamar_kipk' => true,
                    'progress_rows' => [
                        [
                            'periode' => 'Ganjil 2025/2026',
                            'semester' => 1,
                            'status_pendidikan' => 'aktif',
                            'ipk_terkini' => 3.85,
                            'penerima_kipk' => true,
                            'nama_beasiswa' => 'Beasiswa Indonesia Maju',
                            'status_beasiswa' => 'diterima',
                            'keterangan_durasi_beasiswa' => '8 semester penuh',
                            'nominal_beasiswa' => 12000000,
                            'nominal_ukt' => 5000000,
                            'nominal_ipi' => 15000000,
                            'tanggal_update' => $today,
                        ],
                    ],
                ],
                [
                    'nama_lengkap' => 'Bagas Pratama',
                    'nisn' => null,
                    'kelas_terakhir' => 'XII IPS 2',
                    'tahun_lulus' => 2024,
                    'nama_pt' => 'Universitas Negeri Malang',
                    'program_studi' => 'Ekonomi Pembangunan',
                    'strata_pendidikan' => 'S1',
                    'jalur_masuk' => 'SNBP',
                    'status_penerimaan' => 'diterima',
                    'tahun_masuk_pt' => 2024,
                    'nilai_rapor_pendaftaran' => 90.0,
                    'is_pelamar_kipk' => false,
                ],
            ],
        ];

        $response = $this->postJson('/api/alumni/bulk-import', $payload)
            ->assertCreated()
            ->assertJsonPath('data.imported_admissions', 2)
            ->assertJsonPath('data.created_students', 2)
            ->assertJsonPath('data.progress_saved', 1)
            ->assertJsonPath('data.published_count', 2);

        $this->assertSame(2, $response->json('data.imported_admissions'));

        // Admin listing & year filter
        $adminList = $this->getJson('/api/b4/alumni?include_filters=1&tahun_lulus=2025')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nama_lengkap', 'Salsabila Putri')
            ->assertJsonPath('data.0.status_penerimaan', 'diterima')
            ->assertJsonPath('data.0.status_terakhir', 'aktif');
        $this->assertEquals(['2025', '2024'], $adminList->json('filters.graduation_years'));

        $detailId = $adminList->json('data.0.id');

        // Admin detail shows admission, progress, scholarship duration, IPI, and updated date
        $this->getJson("/api/b4/alumni/{$detailId}")
            ->assertOk()
            ->assertJsonPath('data.has_nisn', true)
            ->assertJsonPath('data.kelas_terakhir', 'XII IPA 1')
            ->assertJsonPath('data.sub_jalur_mandiri', 'Skor UTBK')
            ->assertJsonPath('data.skor_utbk', 685.5)
            ->assertJsonPath('data.is_pelamar_kipk', true)
            ->assertJsonPath('data.progress.0.ipk_terkini', '3.85')
            ->assertJsonPath('data.progress.0.nominal_ipi', '15000000.00')
            ->assertJsonPath('data.progress.0.beasiswa.0.nama_beasiswa', 'Beasiswa Indonesia Maju')
            ->assertJsonPath('data.progress.0.beasiswa.0.keterangan_durasi', '8 semester penuh')
            ->assertJsonPath('data.progress.0.tanggal_update', $today);

        // Even in production mode (no local preview), imported records appear on student Jejak Alumni
        $this->app->instance('env', 'production');
        config(['b4.local_student_preview' => false]);
        $this->signIn($studentUser);

        $this->getJson('/api/jejak-alumni')
            ->assertOk()
            ->assertJsonPath('total', 2);

        $this->getJson("/api/jejak-alumni/{$detailId}")
            ->assertOk()
            ->assertJsonPath('data.masuk_pt.nama_lengkap', 'Salsabila Putri')
            ->assertJsonPath('data.masuk_pt.program_studi', 'Teknik Informatika')
            ->assertJsonCount(1, 'data.progress')
            ->assertJsonPath('data.progress.0.nominal_ukt', '5000000.00')
            ->assertJsonPath('data.progress.0.nominal_ipi', '15000000.00')
            ->assertJsonPath('data.progress.0.beasiswa.0.keterangan_durasi', '8 semester penuh');
    }

    public function test_bulk_import_is_all_or_nothing_when_validation_fails(): void
    {
        $this->signIn($this->account('administrator'));
        $before = Siswa::count();

        $this->postJson('/api/alumni/bulk-import', [
            'rows' => [
                [
                    'nama_lengkap' => 'Baris Valid',
                    'tahun_lulus' => 2025,
                    'nama_pt' => 'Universitas Airlangga',
                    'program_studi' => 'Kedokteran',
                    'strata_pendidikan' => 'S1',
                    'jalur_masuk' => 'SNBP',
                ],
                [
                    'nama_lengkap' => 'Baris Salah IPI',
                    'tahun_lulus' => 2025,
                    'nama_pt' => 'Universitas Gadjah Mada',
                    'program_studi' => 'Hukum',
                    'strata_pendidikan' => 'S1',
                    'jalur_masuk' => 'SNBT',
                    'periode' => 'Ganjil 2025/2026',
                    'semester' => 1,
                    'status_pendidikan' => 'aktif',
                    'nominal_ipi' => 5000000, // IPI forbidden on SNBT
                ],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.1.nominal_ipi']);

        $this->assertSame($before, Siswa::count());
        $this->assertDatabaseCount('study_tracer', 0);
    }
}
