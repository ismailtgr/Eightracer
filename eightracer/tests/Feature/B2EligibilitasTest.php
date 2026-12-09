<?php

namespace Tests\Feature;

use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\RekapPresensi;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class B2EligibilitasTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $role, ?string $username = null): User
    {
        return User::create([
            'username' => $username ?? ($role . '_test_' . uniqid()),
            'password' => Hash::make('secret1234'),
            'role' => $role,
            'is_active' => true,
        ]);
    }

    public function test_bobot_skala_desimal_dikonversi_ke_100_dan_engine_tidak_mengecilkan_skor(): void
    {
        $admin = $this->createUserWithRole('administrator');
        Sanctum::actingAs($admin);

        // Kirim bobot dalam skala desimal 1.0
        $resBobot = $this->putJson('/api/v1/admin/bobot', [
            'bobot_rapor' => 0.40,
            'bobot_tka' => 0.20,
            'bobot_prestasi' => 0.15,
            'bobot_presensi' => 0.10,
            'bobot_karakter' => 0.10,
            'bobot_organisasi' => 0.05,
        ]);

        $resBobot->assertStatus(200);
        $cached = Cache::get('konfigurasi_bobot_eligibilitas');
        $this->assertEquals(40.0, (float) $cached['bobot_rapor']);
        $this->assertEquals(20.0, (float) $cached['bobot_tka']);

        // Jalankan kalkulasi otomatis dan pastikan skor tidak 100x lebih kecil (< 5)
        $resCalc = $this->postJson('/api/v1/admin/engine/kalkulasi-eligibilitas');
        $resCalc->assertStatus(200);

        $firstItem = $resCalc->json('data.hasil.0');
        if ($firstItem) {
            $this->assertGreaterThan(10.0, (float) $firstItem['total_skor_akhir']);
        }
    }

    public function test_bobot_tidak_sama_dengan_100_ditolak_422(): void
    {
        $admin = $this->createUserWithRole('administrator');
        Sanctum::actingAs($admin);

        $res = $this->putJson('/api/v1/admin/bobot', [
            'bobot_rapor' => 50,
            'bobot_tka' => 50,
            'bobot_prestasi' => 10,
            'bobot_presensi' => 0,
            'bobot_karakter' => 0,
            'bobot_organisasi' => 0,
        ]);

        $res->assertStatus(422);
    }

    public function test_impor_csv_nomor_baris_excel_semester_opsional_dan_password_nisn(): void
    {
        $guru = $this->createUserWithRole('guru');
        Sanctum::actingAs($guru);

        $nisnValid = '0099887766';
        $csvContent = implode("\n", [
            'nisn,nama,nis,jk,kelas,semester,nilai_rapor,nilai_tka,kehadiran',
            ',Baris Kosong NISN,90001,L,XII MIPA 1,4,88.5,85,95%',
            "{$nisnValid},Siswa Uji Impor,90002,P,XII MIPA 1,4,91.5,89,98%",
        ]);

        $file = UploadedFile::fake()->createWithContent('impor_test.csv', $csvContent);

        $res = $this->post('/api/v1/admin/import/excel', [
            'file' => $file,
        ], ['Accept' => 'application/json']);

        $res->assertStatus(200);
        $this->assertSame(1, $res->json('data.berhasil'), json_encode($res->json()));
        $res->assertJsonPath('data.gagal', 1)
            // Baris data pertama (baris ke-2 di Excel) harus dilaporkan sebagai baris 2, bukan 0
            ->assertJsonPath('data.rincian_gagal.0.baris', 2);

        $siswa = Siswa::where('nisn', $nisnValid)->firstOrFail();
        $user = $siswa->user;

        // Password awal berbasis NISN, bukan 'password123'
        $this->assertTrue(Hash::check($nisnValid, $user->password));
        $this->assertFalse(Hash::check('password123', $user->password));

        // Semester dari kolom opsional CSV tersimpan sebagai semester 4
        $mapel = MataPelajaran::where('nama_mapel', 'Rata-rata Rapor')->firstOrFail();
        $this->assertDatabaseHas('nilai_rapor', [
            'siswa_id' => $siswa->id,
            'mata_pelajaran_id' => $mapel->id,
            'semester' => 4,
        ]);
        $this->assertDatabaseHas('rekap_presensi', [
            'siswa_id' => $siswa->id,
            'semester' => 4,
        ]);
    }

    public function test_kebijakan_password_min_8_dan_toggle_status_nonaktif_akun(): void
    {
        $admin = $this->createUserWithRole('administrator');
        Sanctum::actingAs($admin);

        // Password < 8 karakter harus ditolak (422)
        $shortPass = $this->postJson('/api/v1/admin/users', [
            'username' => 'user_short_' . uniqid(),
            'password' => '123456',
            'role' => 'siswa',
        ]);
        $shortPass->assertStatus(422);

        // Buat user dengan password >= 8 karakter
        $targetUsername = 'user_toggle_' . uniqid();
        $created = $this->postJson('/api/v1/admin/users', [
            'username' => $targetUsername,
            'password' => 'password1234',
            'role' => 'siswa',
        ]);
        $created->assertStatus(201);
        $targetId = $created->json('data.id');

        // Nonaktifkan akun tanpa menghapus record
        $toggle = $this->patchJson("/api/v1/admin/users/{$targetId}/toggle-status", [
            'is_active' => false,
        ]);
        $toggle->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('users', [
            'id' => $targetId,
            'is_active' => false,
        ]);

        // Login akun nonaktif harus ditolak 403
        $login = $this->postJson('/api/v1/auth/login', [
            'username' => $targetUsername,
            'password' => 'password1234',
        ]);
        $login->assertStatus(403);
    }

    public function test_sinkronisasi_rbac_guru_bk_dan_admin(): void
    {
        $guru = $this->createUserWithRole('guru');
        Sanctum::actingAs($guru);

        // Guru BK diizinkan mengakses UC-10, UC-11
        $this->getJson('/api/v1/admin/bobot')->assertStatus(200);
        $this->putJson('/api/v1/admin/bobot', [
            'bobot_rapor' => 40,
            'bobot_tka' => 20,
            'bobot_prestasi' => 15,
            'bobot_presensi' => 10,
            'bobot_karakter' => 10,
            'bobot_organisasi' => 5,
        ])->assertStatus(200);

        // Guru BK ditolak pada UC-15, UC-16, UC-17, UC-18 (khusus Admin)
        $this->getJson('/api/v1/admin/siswa')->assertStatus(403);
        $this->getJson('/api/v1/admin/alumni')->assertStatus(403);
        $this->getJson('/api/v1/admin/prodi')->assertStatus(403);
        $this->getJson('/api/v1/admin/users')->assertStatus(403);

        // Siswa ditolak di endpoint admin & BK
        $siswa = $this->createUserWithRole('siswa');
        Sanctum::actingAs($siswa);
        $this->putJson('/api/v1/admin/bobot', ['bobot_rapor' => 100])->assertStatus(403);
        $this->postJson('/api/v1/admin/engine/kalkulasi-eligibilitas')->assertStatus(403);
    }

    public function test_export_pdf_mendukung_json_dan_biner_pdf(): void
    {
        $guru = $this->createUserWithRole('guru');
        Sanctum::actingAs($guru);

        // Default tetap mengembalikan JSON agar kompatibel dengan frontend
        $jsonRes = $this->getJson('/api/v1/admin/ranking/export/pdf');
        $jsonRes->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'data' => ['metadata', 'daftar_peringkat'],
            ]);

        // Dengan ?format=pdf mengembalikan berkas biner PDF valid (%PDF-1.4)
        $pdfRes = $this->get('/api/v1/admin/ranking/export/pdf?format=pdf');
        $pdfRes->assertStatus(200)
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-1.4', $pdfRes->getContent());
    }

    public function test_admin_dapat_unggah_foto_siswa_dan_url_otomatis_tampil(): void
    {
        Storage::fake('public');

        $admin = $this->createUserWithRole('administrator');
        $siswaUser = $this->createUserWithRole('siswa');
        $siswa = Siswa::create([
            'user_id' => $siswaUser->id,
            'nisn' => '0088776655',
            'nama_lengkap' => 'Siswa Uji Foto',
            'jenis_kelamin' => 'L',
        ]);

        // Siswa tidak boleh mengakses endpoint upload foto admin
        Sanctum::actingAs($siswaUser);
        $this->postJson("/api/v1/admin/siswa/{$siswa->id}/foto", [
            'foto_profil' => UploadedFile::fake()->image('foto.jpg', 300, 400),
        ])->assertStatus(403);

        // Admin mengunggah foto valid
        Sanctum::actingAs($admin);
        $res = $this->post("/api/v1/admin/siswa/{$siswa->id}/foto", [
            'foto_profil' => UploadedFile::fake()->image('foto.jpg', 300, 400),
        ], ['Accept' => 'application/json']);

        $res->assertStatus(200)
            ->assertJsonPath('status', 'success');

        $fotoPath = $res->json('data.foto_profil');
        $this->assertNotEmpty($fotoPath);
        Storage::disk('public')->assertExists($fotoPath);

        // Pastikan foto_profil_url otomatis muncul di JSON siswa
        $siswa->refresh();
        $arraySiswa = $siswa->toArray();
        $this->assertArrayHasKey('foto_profil_url', $arraySiswa);
        $this->assertStringContainsString('/storage/' . $fotoPath, $arraySiswa['foto_profil_url']);
    }

    public function test_admin_index_mengembalikan_status_kelengkapan_dan_komponen_kurang_nyata(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $siswaUser = $this->createUserWithRole('siswa');
        $nisnUji = '0077665544';
        Siswa::create([
            'user_id' => $siswaUser->id,
            'nisn' => $nisnUji,
            'nama_lengkap' => 'Siswa Belum Lengkap',
            'jenis_kelamin' => 'P',
        ]);

        Sanctum::actingAs($admin);
        $res = $this->getJson("/api/v1/admin/siswa?nisn={$nisnUji}");

        $res->assertStatus(200)
            ->assertJsonPath('data.data.0.status_kelengkapan', 'Belum Lengkap')
            ->assertJsonPath('data.data.0.kelengkapan_persen', 0);

        $komponenKurang = $res->json('data.data.0.komponen_kurang');
        $this->assertContains('Foto Profil', $komponenKurang);
        $this->assertContains('Nilai TKA', $komponenKurang);
        $this->assertContains('Nilai Rapor', $komponenKurang);
    }

    public function test_login_fallback_password_ditolak_di_non_local(): void
    {
        $siswaUser = User::create([
            'username' => 'siswa_strict_' . uniqid(),
            'password' => Hash::make('rahasia_kuat_99'),
            'role' => 'siswa',
            'is_active' => true,
        ]);
        Siswa::create([
            'user_id' => $siswaUser->id,
            'nisn' => '0066554433',
            'nama_lengkap' => 'Siswa Strict Auth',
            'jenis_kelamin' => 'L',
        ]);

        // Password fallback 'password123' dan 'siswa123' harus ditolak (422)
        $this->postJson('/api/v1/auth/login', [
            'username' => $siswaUser->username,
            'password' => 'password123',
        ])->assertStatus(422);

        $this->postJson('/api/v1/auth/login', [
            'username' => $siswaUser->username,
            'password' => 'siswa123',
        ])->assertStatus(422);

        // Password asli tetap berhasil (200)
        $this->postJson('/api/v1/auth/login', [
            'username' => $siswaUser->username,
            'password' => 'rahasia_kuat_99',
        ])->assertStatus(200);
    }

    public function test_admin_dapat_update_biodata_dan_kelas_siswa(): void
    {
        $admin = $this->createUserWithRole('administrator');
        $siswaUser = $this->createUserWithRole('siswa');
        $siswa = Siswa::create([
            'user_id' => $siswaUser->id,
            'nisn' => '0055443322',
            'nama_lengkap' => 'Siswa Tanpa Kelas',
            'jenis_kelamin' => 'L',
        ]);

        Sanctum::actingAs($admin);
        $res = $this->putJson("/api/v1/admin/siswa/{$siswa->id}", [
            'nama_lengkap' => 'Siswa Sudah BerkelaS',
            'nisn' => '0055443322',
            'nis' => '24099',
            'jenis_kelamin' => 'P',
            'kelas' => 'XII MIPA 1',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.nama_lengkap', 'Siswa Sudah BerkelaS')
            ->assertJsonPath('data.riwayat_kelas.0.kelas.nama_kelas', 'XII MIPA 1');
    }
}
