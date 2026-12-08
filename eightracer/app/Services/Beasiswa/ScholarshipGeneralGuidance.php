<?php

namespace App\Services\Beasiswa;

/** Catalog retrieval is distinct from personal eligibility and never writes student data. */
class ScholarshipGeneralGuidance
{
    public function __construct(private TfidfScholarshipModel $model) {}

    public function hasAssessmentData(array $profile): bool
    {
        // Interests help order catalogue text; they are not evidence about a student's eligibility.
        // Require evidence from at least two independent profile areas before showing a personal score.
        $areas = [
            ['nilai_tka', 'rata_rapor', 'rata_rapor_kelas_12'],
            ['penghasilan_orang_tua', 'bantuan_sosial_sesuai'],
            ['persentase_kehadiran', 'jumlah_prestasi', 'skor_prestasi', 'jumlah_organisasi', 'poin_karakter'],
            ['ipk', 'semester_kuliah', 'status_eligible'],
        ];
        $availableAreas = 0;
        foreach ($areas as $fields) {
            foreach ($fields as $field) {
                if (array_key_exists($field, $profile) && $profile[$field] !== null && $profile[$field] !== '') {
                    $availableAreas++;
                    break;
                }
            }
        }

        return $availableAreas >= 2;
    }

    public function answer(array $programs, string $question, ?int $selectedId = null, bool $useMl = true): array
    {
        $documents = [];
        foreach ($programs as $program) {
            $documents[$program['id']] = implode(' ', array_filter([
                $program['nama_beasiswa'] ?? '', $program['penyelenggara'] ?? '',
                $program['deskripsi'] ?? '',
                implode(' ', array_column($program['kriteria_kelayakan_beasiswa'] ?? [], 'nama_kriteria')),
            ]));
        }
        $trained = $useMl ? $this->model->fit($documents) : ['status' => 'disabled'];
        $scores = $trained['status'] === 'ready' ? $this->model->similarities($trained, $question) : [];
        if ($selectedId !== null) {
            $programs = array_values(array_filter($programs, fn ($p) => (int) $p['id'] === $selectedId));
        } else {
            usort($programs, fn ($a, $b) => (($scores[$b['id']] ?? 0) <=> ($scores[$a['id']] ?? 0))
                ?: strcasecmp($a['nama_beasiswa'], $b['nama_beasiswa']) ?: ($a['id'] <=> $b['id']));
        }
        if ($selectedId === null) {
            // For an insufficient profile, give useful catalogue guidance by study stage.
            // A program marked for both stages may appear in each relevant section.
            $groups = [
                'Beasiswa untuk Jenjang SMA' => array_values(array_filter($programs, fn ($p) => in_array($p['jenjang'] ?? null, ['SMA', 'Keduanya'], true))),
                'Persiapan Beasiswa untuk Kuliah' => array_values(array_filter($programs, fn ($p) => in_array($p['jenjang'] ?? null, ['Kuliah', 'Keduanya'], true))),
            ];
            $programs = [];
            foreach ($groups as $label => $items) {
                usort($items, function ($a, $b) use ($scores) {
                    $status = fn ($p) => $this->catalogSchedulePriority($p);
                    return ($status($a) <=> $status($b))
                        ?: (($scores[$b['id']] ?? 0) <=> ($scores[$a['id']] ?? 0))
                        ?: strcasecmp($a['nama_beasiswa'], $b['nama_beasiswa']);
                });
                foreach (array_slice($items, 0, 3) as $program) $programs[] = ['guidance_group' => $label] + $program;
            }
        } else {
            $programs = array_slice($programs, 0, 1);
        }
        $parts = ["Bisa, aku bantu! 👋\n\nData profilmu belum cukup untuk menghitung kecocokan pribadi, jadi aku tidak menampilkan skor. Berikut program yang tercatat di katalog sekolah. Untuk status pendaftaran, periksa tanggal dan tautan resmi penyelenggara."];
        $sources = $suggestions = [];
        $currentGroup = null;
        foreach ($programs as $p) {
            if (!empty($p['guidance_group']) && $currentGroup !== $p['guidance_group']) {
                $parts[] = '**'.$p['guidance_group'].'**';
                $currentGroup = $p['guidance_group'];
            }
            $name = $this->plain($p['nama_beasiswa']);
            $criteria = array_map(fn ($c) => '- '.$this->plain($c['nama_kriteria'] ?? 'Kriteria').': '
                .$this->plain($c['operator'] ?? '').' '.$this->plain($c['nilai_kriteria'] ?? ''), $p['kriteria_kelayakan_beasiswa'] ?? []);
            $url = $this->officialUrl($p['link_pendaftaran'] ?? null);
            $parts[] = '**'.$name."**\n\n**Penyelenggara:** ".($this->plain($p['penyelenggara'] ?? '') ?: 'Belum tersedia di katalog.')
                ."\n\n**Sasaran dan Informasi Program:**\nJenjang: ".$this->plain($p['jenjang'] ?? '')
                .".\n".($this->plain($p['deskripsi'] ?? '') ?: 'Informasi sasaran dan manfaat belum tersedia di katalog.')
                ."\n\n**Persyaratan:**\n".($criteria ? implode("\n", $criteria) : 'Rincian persyaratan belum tersedia. Periksa pengumuman resmi.')
                ."\n\n**Jadwal Pendaftaran:**\n- Status: ".$this->catalogScheduleLabel($p)
                ."\n- Dibuka: ".$this->date($p['tanggal_buka'] ?? null)
                ."\n- Ditutup: ".$this->date($p['tanggal_tutup'] ?? null)
                ."\n\n**Cara Mendaftar:**\n- Periksa persyaratan, manfaat, dokumen, dan tahapan seleksi pada pengumuman resmi."
                ."\n- Ikuti petunjuk pendaftaran penyelenggara. Periksa tahapan seleksi pada pengumuman resmi."
                .($url ? "\n- Tautan penyelenggara: ".$url : "\n- Tautan pendaftaran belum tersedia di katalog.");
            $sources[] = ['id' => 'catalog:'.$p['id'], 'label' => $name, 'url' => $url];
            $suggestions[] = array_intersect_key($p, array_flip(['id', 'nama_beasiswa', 'jenjang']));
        }
        if (!$programs) $parts[] = 'Belum ada program aktif yang dapat ditampilkan dari katalog.';
        $parts[] = 'Pilihan ini berdasarkan informasi program dan pertanyaanmu, bukan hasil penilaian kecocokan atau peluang lolos. Jika mau, ceritakan jenjang tujuan atau minatmu agar pembahasan lebih terarah.';
        return ['answer' => implode("\n\n", $parts), 'status' => 'general_information', 'llm_used' => false,
            'beasiswa_id' => $selectedId, 'suggestions' => $suggestions, 'sources' => $sources,
            'candidates' => [], 'ranking' => ['status' => 'general_information', 'metode' => TfidfScholarshipModel::VERSION,
                'alasan_status' => 'profile_insufficient', 'scope' => 'question_catalog_relevance'],
            'context' => 'Informasi umum beasiswa'];
    }

    private function plain(mixed $value): string
    {
        return trim(str_replace(['*', '[', ']', '`'], '', strip_tags((string) $value)));
    }

    private function date(?string $value): string
    {
        if (!$value || !preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) return 'Jadwal belum diumumkan di katalog.';
        return implode('-', array_reverse(explode('-', substr($value, 0, 10))));
    }

    private function catalogSchedulePriority(array $program): int
    {
        $today = ScholarshipSchedule::today();
        $open = isset($program['tanggal_buka']) ? substr((string) $program['tanggal_buka'], 0, 10) : null;
        $close = isset($program['tanggal_tutup']) ? substr((string) $program['tanggal_tutup'], 0, 10) : null;
        if ($open && $close && $open <= $today && $today <= $close) return 0;
        if ($open && $open > $today) return 1;
        return 2;
    }

    private function catalogScheduleLabel(array $program): string
    {
        $today = ScholarshipSchedule::today();
        $open = isset($program['tanggal_buka']) ? substr((string) $program['tanggal_buka'], 0, 10) : null;
        $close = isset($program['tanggal_tutup']) ? substr((string) $program['tanggal_tutup'], 0, 10) : null;
        if ($open && $close && $open <= $today && $today <= $close) return 'Sedang dibuka menurut tanggal di katalog.';
        if ($open && $open > $today) return 'Akan dibuka pada '.$this->date($open);
        if ($close && $close < $today) return 'Periode pada katalog telah berakhir.';
        return 'Belum dapat dipastikan dari tanggal yang tercatat.';
    }

    private function officialUrl(mixed $value): ?string
    {
        $parts = is_string($value) ? parse_url($value) : false;
        return $parts && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']) ? $value : null;
    }
}
