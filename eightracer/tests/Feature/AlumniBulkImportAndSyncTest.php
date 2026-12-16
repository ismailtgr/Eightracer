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

    public function test_import_preview_identifies_existing_admission_and_rejects_duplicate_rows_in_same_file(): void
    {
        $student = $this->student(null, ['nama_lengkap' => 'Nadia Putri', 'nisn' => '0089123456', 'tahun_lulus' => '2025']);
        $admission = $this->admission($student, 'SNBP');
        $this->signIn($this->account('administrator'));
        $row = [
            'nama_lengkap' => 'Nadia Putri', 'nisn' => '0089123456', 'tahun_lulus' => 2025,
            'nama_pt' => 'Universitas Uji', 'program_studi' => 'Informatika', 'strata_pendidikan' => 'S1',
            'jalur_masuk' => 'SNBP', 'tahun_masuk_pt' => 2026,
        ];

        $this->postJson('/api/alumni/bulk-import/preview', ['rows' => [$row, $row]])
            ->assertOk()
            ->assertJsonPath('data.0.status', 'existing_admission')
            ->assertJsonPath('data.0.name', 'Nadia Putri')
            ->assertJsonPath('data.1.status', 'duplicate_in_file')
            ->assertJsonPath('data.1.duplicate_of', 1);

        $this->postJson('/api/alumni/bulk-import', ['rows' => [$row, $row]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['rows.1.nama_lengkap']);
        $this->assertDatabaseCount('study_tracer', 1);
        $this->assertDatabaseHas('study_tracer', ['id' => $admission->id]);
        $this->assertDatabaseCount('siswa', 1);
    }

    public function test_reimport_updates_existing_admission_and_adds_known_details_without_duplicate_records(): void
    {
        BasisDataBeasiswa::create(['nama_beasiswa' => 'Beasiswa Uji', 'jenjang' => 'Kuliah', 'is_active' => true]);
        $admin = $this->account('administrator');
        $this->signIn($admin);
        $base = [
            'nama_lengkap' => 'Rani Kusuma', 'nisn' => '0098765432', 'kelas_terakhir' => 'XII IPA 2',
            'tahun_lulus' => 2025, 'nama_pt' => 'Universitas Brawijaya', 'jenis_pt' => 'Negeri',
            'program_studi' => 'Teknik Informatika', 'strata_pendidikan' => 'S1', 'jalur_masuk' => 'Mandiri',
            'tahun_masuk_pt' => 2025, 'nilai_rapor_pendaftaran' => 91.5, 'skor_utbk' => 670,
            'progress_rows' => [[
                'periode' => 'Ganjil 2025/2026', 'semester' => 1, 'status_pendidikan' => 'aktif',
                'ipk_terkini' => 3.2, 'nominal_ukt' => 5000000, 'nama_beasiswa' => 'Beasiswa Uji',
                'tanggal_update' => now('Asia/Jakarta')->toDateString(),
            ]],
        ];
        $this->postJson('/api/alumni/bulk-import', ['rows' => [$base]])->assertCreated();
        $additional = [...$base,
            'kelas_terakhir' => null,
            'nilai_rapor_pendaftaran' => null,
            'skor_utbk' => null,
            'progress_rows' => [[
                'ipk_terkini' => 3.8, 'nominal_ukt' => 5500000,
                'tanggal_update' => now('Asia/Jakarta')->toDateString(),
            ]],
        ];

        $this->postJson('/api/alumni/bulk-import/preview', ['rows' => [$additional]])
            ->assertOk()->assertJsonPath('data.0.status', 'existing_admission');
        $this->postJson('/api/alumni/bulk-import', ['rows' => [$additional]])->assertCreated();

        $this->assertDatabaseCount('siswa', 1);
        $this->assertDatabaseCount('study_tracer', 1);
        $this->assertDatabaseCount('alumni_progress', 2); // revisi tersimpan sebagai riwayat, hanya satu yang aktif
        $this->assertDatabaseCount('alumni_progress_beasiswa', 2);
        $this->assertDatabaseHas('study_tracer', ['program_studi' => 'Teknik Informatika', 'skor_utbk' => 670]);
        $this->assertDatabaseHas('alumni_progress', ['periode' => 'Ganjil 2025/2026', 'semester' => 1, 'status_pendidikan' => 'aktif', 'ipk_terkini' => 3.8, 'nominal_ukt' => 5500000, 'is_current' => true]);
        $this->assertDatabaseHas('alumni_progress', ['semester' => 1, 'ipk_terkini' => 3.2, 'is_current' => false]);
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
                    'progress_rows' => [
                        [
                            'ipk_terkini' => 3.4,
                            // Detail yang belum diketahui boleh kosong saat impor dan dilengkapi guru nanti.
                        ],
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/api/alumni/bulk-import', $payload)
            ->assertCreated()
            ->assertJsonPath('data.imported_admissions', 2)
            ->assertJsonPath('data.created_students', 2)
            ->assertJsonPath('data.progress_saved', 2)
            ->assertJsonPath('data.published_count', 2);

        $this->assertSame(2, $response->json('data.imported_admissions'));
        $this->assertDatabaseHas('study_tracer', ['izinkan_tampil_di_buku' => true]);
        $this->assertDatabaseHas('alumni_progress', ['is_published' => true, 'publish_financials' => true]);

        // Admin listing & year filter
        $adminList = $this->getJson('/api/b4/alumni?include_filters=1&tahun_lulus=2025')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.nama_lengkap', 'Salsabila Putri')
            ->assertJsonPath('data.0.status_penerimaan', 'diterima')
            ->assertJsonPath('data.0.status_terakhir', 'aktif');
        $this->assertEquals(['2025', '2024'], $adminList->json('filters.graduation_years'));

        $adminBagas = $this->getJson('/api/b4/alumni?tahun_lulus=2024')
            ->assertOk()
            ->assertJsonPath('data.0.nama_lengkap', 'Bagas Pratama')
            ->assertJsonPath('data.0.status_terakhir', null);
        $bagasId = $adminBagas->json('data.0.id');
        $this->getJson("/api/b4/alumni/{$bagasId}")
            ->assertOk()
            ->assertJsonPath('data.progress.0.semester', null)
            ->assertJsonPath('data.progress.0.periode', null)
            ->assertJsonPath('data.progress.0.status_pendidikan', null)
            ->assertJsonPath('data.progress.0.ipk_terkini', '3.40');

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

        // B4 alumni and progress imported from admin are directly shared with signed-in students.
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

        $this->getJson("/api/jejak-alumni/{$bagasId}")
            ->assertOk()
            ->assertJsonPath('data.progress.0.semester', null)
            ->assertJsonPath('data.progress.0.periode', null)
            ->assertJsonPath('data.progress.0.ipk_terkini', '3.40');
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

    public function test_bulk_import_preserves_shared_university_kind_and_active_students_without_touching_b3(): void
    {
        $existingUniversity = \App\Models\PerguruanTinggi::create([
            'nama_pt' => 'Universitas Brawijaya',
            'jenis_pt' => 'Negeri',
        ]);
        $existingUniversity->forceFill(['nama_singkat' => 'UB'])->save();

        // Active SMA student with same name should not be converted into an alumni when ungraduated
        $activeUser = $this->account('siswa');
        $activeStudent = $this->student($activeUser, [
            'nama_lengkap' => 'Rizky Ramadhan',
            'tahun_lulus' => null,
        ]);
        $this->classroom($activeStudent);

        $this->signIn($this->account('administrator'));
        $today = now('Asia/Jakarta')->toDateString();

        $this->postJson('/api/alumni/bulk-import', [
            'publish_to_student' => true,
            'rows' => [
                [
                    'nama_lengkap' => 'Rizky Ramadhan',
                    'tahun_lulus' => 2024,
                    'nama_pt' => 'UB',
                    'jenis_pt' => 'Swasta', // Attempted wrong kind should not overwrite shared master PT
                    'program_studi' => 'Ilmu Hukum',
                    'strata_pendidikan' => 'S1',
                    'jalur_masuk' => 'SNBT',
                    'skor_utbk' => 640.5,
                    'progress_rows' => [
                        [
                            'periode' => 'Ganjil 2024/2025',
                            'semester' => 1,
                            'status_pendidikan' => 'aktif',
                            'ipk_terkini' => 3.6,
                            'nominal_ukt' => 4500000,
                            'tanggal_update' => $today,
                        ],
                    ],
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.created_students', 1);

        // Shared university retains its original B3/Rasionalisasi jenis_pt = Negeri and reused ID
        $this->assertSame('Negeri', $existingUniversity->fresh()->jenis_pt);
        $this->assertDatabaseCount('perguruan_tinggi', 1);

        // Active student still has null tahun_lulus, while new alumni was created with null jenis_kelamin
        $this->assertNull($activeStudent->fresh()->tahun_lulus);
        $newAlumni = Siswa::where('tahun_lulus', '2024')->firstOrFail();
        $this->assertNull($newAlumni->jenis_kelamin);

        // B3 controller endpoint reads the imported admission cleanly without crashing
        $b3List = $this->getJson('/api/alumni?search=Rizky%20Ramadhan')->assertOk();
        $this->assertSame('Universitas Brawijaya', $b3List->json('data.0.univ'));
        $this->assertSame('Ilmu Hukum', $b3List->json('data.0.prodi'));
        $this->assertSame('Negeri', $b3List->json('data.0.jenis_kampus'));
    }
}
