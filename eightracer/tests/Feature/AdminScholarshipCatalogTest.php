<?php

namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class AdminScholarshipCatalogTest extends TestCase
{
    use RefreshDatabase, PrdFixtures;

    private function program(string $name, bool $active = true): BasisDataBeasiswa
    {
        $program = BasisDataBeasiswa::create([
            'nama_beasiswa' => $name, 'jenjang' => 'Kuliah', 'is_active' => $active,
            'penyelenggara' => 'Penyelenggara Resmi', 'deskripsi' => 'Informasi faktual program.',
            'periode_apply' => 'Juli - Agustus', 'durasi' => 8, 'satuan_durasi' => 'Semester',
        ]);
        $program->kriteriaKelayakanBeasiswa()->create([
            'nama_kriteria' => 'Nilai rapor minimum', 'tipe_kriteria' => 'rata_rapor',
            'operator' => '>=', 'nilai_kriteria' => '85', 'bobot' => 2,
        ]);
        return $program;
    }

    public function test_admin_catalog_exposes_database_information_and_criteria_without_student_analysis(): void
    {
        $active = $this->program('Program Aktif');
        $this->program('Program Arsip', false);

        $this->signIn($this->account());
        $this->getJson('/api/rekomendasi-program')->assertForbidden();

        $this->signIn($this->account('administrator'));
        $this->getJson('/api/rekomendasi-program')->assertOk()
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.name', 'Program Aktif')
            ->assertJsonPath('data.0.provider', 'Penyelenggara Resmi')
            ->assertJsonPath('data.0.description', 'Informasi faktual program.')
            ->assertJsonMissingPath('data.0.recipients')
            ->assertDontSee('skor_kecocokan')
            ->assertDontSee('nama_lengkap');
    }
}
