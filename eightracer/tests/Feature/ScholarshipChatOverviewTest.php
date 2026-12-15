<?php
namespace Tests\Feature;

use App\Models\BasisDataBeasiswa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PrdFixtures;
use Tests\TestCase;

class ScholarshipChatOverviewTest extends TestCase
{
    use RefreshDatabase, PrdFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gemini.api_key' => null, 'cache.default' => 'array']);
        Http::preventStrayRequests();
    }

    private function program(string $name, int $minimum, array $extra = []): BasisDataBeasiswa
    {
        $b = BasisDataBeasiswa::create([...['nama_beasiswa' => $name, 'jenjang' => 'SMA', 'is_active' => true], ...$extra]);
        $b->kriteriaKelayakanBeasiswa()->create(['nama_kriteria' => 'TKA minimum', 'tipe_kriteria' => 'nilai_tka', 'operator' => '>=', 'nilai_kriteria' => (string) $minimum]);
        return $b;
    }

    public function test_general_question_compares_own_profile_without_selecting_a_catalog_or_publishing_results(): void
    {
        $user = $this->account();
        $student = $this->student($user, ['nilai_tka' => 90]);
        $this->classroom($student);
        $other = $this->student($this->account(), ['nilai_tka' => 100]);
        $this->classroom($other);
        $accepted = $this->program('Program Rapor', 85);
        $rejected = $this->program('Program Prestasi', 95);
        $this->program('Program Nonaktif', 80, ['is_active' => false]);
        $this->program('Program Kedaluwarsa', 80, ['tanggal_tutup' => today()->subDay()]);
        $this->program('Program Kuliah', 80, ['jenjang' => 'Kuliah']);
        $this->signIn($user);
        foreach (['Aku cocok beasiswa apa', 'Beasiswa apa yang cocok buat aku?', 'Rekomendasi beasiswa untuk saya'] as $question) {
            $response = $this->postJson('/api/chat-beasiswa', ['message' => $question])->assertOk()
                ->assertJsonPath('data.status', 'recommendation_overview')->assertJsonPath('data.suggestions', [])
                ->assertJsonCount(2, 'data.candidates')->assertDontSee('Pilih satu program');
            $rows = collect($response->json('data.candidates'))->keyBy('beasiswa_id');
            $this->assertTrue($rows[$accepted->id]['evaluasi']['memenuhi']);
            $this->assertFalse($rows[$rejected->id]['evaluasi']['memenuhi']);
            $response->assertDontSee('Program Nonaktif')->assertDontSee('Program Kedaluwarsa')->assertDontSee('Program Kuliah');
        }
        $this->assertDatabaseCount('rekomendasi_beasiswa', 0);
        Http::assertNothingSent();
    }

    public function test_unknown_profile_values_are_not_claimed_to_meet_requirements(): void
    {
        $user = $this->account();
        $student = $this->student($user);
        $this->classroom($student);
        $this->program('Program Akademik', 85);
        $this->signIn($user);
        $this->postJson('/api/chat-beasiswa', ['message' => 'Aku cocok beasiswa apa'])->assertOk()
            ->assertJsonPath('data.status', 'general_information')
            ->assertJsonPath('data.ranking.alasan_status', 'profile_insufficient')
            ->assertJsonCount(0, 'data.candidates')
            ->assertJsonMissingPath('data.eligibility')
            ->assertSee('Data profil belum cukup untuk menilai kecocokan');
        $this->assertDatabaseCount('student_scholarship_results', 0);
        Http::assertNothingSent();
    }

    public function test_overview_gemini_cannot_invent_awards_or_receive_student_identity(): void
    {
        $user = $this->account();
        $student = $this->student($user, ['nama_lengkap' => 'PRIVATE_NAME', 'nilai_tka' => 90]);
        $this->classroom($student);
        $this->program('Program Akademik', 85);
        config(['gemini.api_key' => 'synthetic-key']);
        Http::fake(['generativelanguage.googleapis.com/*' => function ($request) use ($student, $user) {
            foreach ([$student->nisn, 'PRIVATE_NAME', $user->email] as $secret) $this->assertStringNotContainsString($secret, $request['input']);
            $json = json_encode(['fact_ids' => ['profile'], 'action_ids' => ['bk'], 'answer' => 'Pasti lolos Beasiswa Fiktif 99 persen']);
            return Http::response(['status' => 'completed', 'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => $json]]]]]);
        }]);
        $this->signIn($user);
        $this->postJson('/api/chat-beasiswa', ['message' => 'PRIVATE_NAME '.$student->nisn.' cocok beasiswa apa'])->assertOk()
            ->assertJsonPath('data.llm_used', true)->assertDontSee('Beasiswa Fiktif')->assertDontSee('PRIVATE_NAME');
    }

    public function test_preparation_requirements_and_schedule_questions_work_without_program_selection(): void
    {
        $user = $this->account();
        $student = $this->student($user, ['nilai_tka' => 90]);
        $this->classroom($student);
        $this->program('Program Akademik', 85);
        $this->signIn($user);
        foreach ([
            ['Apa yang perlu aku persiapkan?', 'general_information', 'rapor'],
            ['Dokumen apa yang harus disiapkan?', 'general_information', 'identitas'],
            ['Apa saja persyaratannya?', 'general_information', 'TKA minimum'],
            ['Kapan pendaftarannya dibuka?', 'general_information', 'belum dapat dipastikan'],
            ['Kenapa beasiswa ini direkomendasikan?', 'recommendation_overview', 'Program Akademik'],
        ] as [$message, $status, $text]) {
            $response=$this->postJson('/api/chat-beasiswa', ['message' => $message])->assertOk()
                ->assertJsonPath('data.status', $status)->assertSee($text)->assertDontSee('Pilih satu program');
            $response->assertJsonCount($status==='recommendation_overview'?0:1,'data.suggestions');
        }
        $this->assertDatabaseCount('rekomendasi_beasiswa', 0);
        Http::assertNothingSent();
    }

    public function test_catalog_chat_templates_work_without_a_linked_student_but_personal_recommendations_still_require_one(): void
    {
        $user = $this->account();
        $this->program('Beasiswa Akademik Uji', 85, ['penyelenggara' => 'Sekolah Uji', 'link_pendaftaran' => 'https://example.test/daftar']);
        $this->signIn($user);

        foreach ([
            ['Dokumen apa yang perlu disiapkan?', 'Dokumen wajib belum dicatat di katalog'],
            ['Apa saja persyaratan Beasiswa Akademik Uji?', 'TKA minimum'],
            ['Kapan Beasiswa Akademik Uji dibuka?', 'Belum dapat dipastikan'],
            ['Bagaimana cara mendaftar Beasiswa Akademik Uji?', 'https://example.test/daftar'],
        ] as [$message, $expected]) {
            $response = $this->postJson('/api/chat-beasiswa', compact('message'))->assertOk()
                ->assertJsonPath('data.status', 'general_information')->assertJsonPath('data.llm_used', false);
            if (str_contains($expected, 'example.test')) {
                $response->assertJsonPath('data.sources.0.url', $expected);
            } else {
                $response->assertSee($expected);
            }
        }

        $this->postJson('/api/chat-beasiswa', ['message' => 'Rekomendasi beasiswa yang cocok untuk saya'])
            ->assertNotFound()->assertSee('Akun belum terhubung dengan data siswa');
        $this->assertDatabaseCount('rekomendasi_beasiswa', 0);
        Http::assertNothingSent();
    }

    public function test_recommendation_chat_rejects_unverified_active_class_status(): void
    {
        $user = $this->account();
        $this->student($user);
        $this->signIn($user);
        $this->postJson('/api/chat-beasiswa', ['message' => 'Apa yang perlu aku persiapkan?'])->assertUnprocessable()->assertSee('siswa aktif SMA 8');
        Http::assertNothingSent();
    }

    public function test_followup_keeps_the_program_but_an_explicit_new_name_switches_context(): void
    {
        $user = $this->account();
        $student = $this->student($user, ['nilai_tka' => 90]);
        $this->classroom($student);
        $first = $this->program('Beasiswa Tanoto', 85);
        $second = $this->program('Beasiswa Lotte', 95);
        $this->signIn($user);
        $this->postJson('/api/chat-beasiswa', ['message' => 'Apa yang perlu aku persiapkan?', 'beasiswa_id' => $first->id])->assertOk()
            ->assertJsonPath('data.beasiswa_id', $first->id)->assertSee('salinan rapor')->assertDontSee('Pilih satu program');
        $this->postJson('/api/chat-beasiswa', ['message' => 'Kalau Beasiswa Lotte bagaimana?', 'beasiswa_id' => $first->id])->assertOk()
            ->assertJsonPath('data.beasiswa_id', $second->id)->assertJsonPath('data.status', 'general_information')->assertJsonMissingPath('data.eligibility');
    }
    public function test_friendly_answers_keep_actual_requirements_as_bullets_without_altering_eligibility(): void
    {
        $user=$this->account(); $student=$this->student($user,['nilai_tka'=>90]); $this->classroom($student);
        $program=$this->program('Program Akademik',85); $this->signIn($user);
        $overview=$this->postJson('/api/chat-beasiswa',['message'=>'Apa saja persyaratannya?'])->assertOk();
        $this->assertStringContainsString("**Persyaratan yang tercatat:**\n- TKA minimum: >= 85",$overview->json('data.answer'));
        $overview->assertJsonPath('data.status','general_information')->assertJsonMissingPath('data.eligibility');
        $selected=$this->postJson('/api/chat-beasiswa',['message'=>'Apa saja persyaratannya?','beasiswa_id'=>$program->id])->assertOk();
        $this->assertStringContainsString("**Persyaratan Umum:**\n- ",$selected->json('data.answer'));
        $selected->assertJsonMissingPath('data.eligibility')->assertJsonPath('data.status','general_information');
        $this->assertSame(90.0,(float)$student->fresh()->nilai_tka);
        $this->assertStringContainsString('**Langkah Berikutnya:**',$selected->json('data.answer'));
        Http::assertNothingSent();
    }
}
