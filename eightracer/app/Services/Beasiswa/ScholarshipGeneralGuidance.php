<?php

namespace App\Services\Beasiswa;

/** Catalog retrieval is distinct from personal eligibility and never writes student data. */
class ScholarshipGeneralGuidance
{
    public function __construct(private TfidfScholarshipModel $model) {}

    public function hasAssessmentData(array $profile, iterable $programs): bool
    {
        // Profile data alone is not enough: at least one recorded value must be
        // usable against a meaningful criterion in a program at the student's
        // target level. This prevents generic/placeholder criteria from unlocking
        // a personal score for every student.
        $target = $profile['target_jenjang'] ?? null;
        foreach ($programs as $program) {
            $level = data_get($program, 'jenjang');
            if ($target && ! in_array($level, [$target, 'Keduanya'], true)) {
                continue;
            }
            foreach (data_get($program, 'kriteria_kelayakan_beasiswa', []) as $criterion) {
                $field = data_get($criterion, 'tipe_kriteria');
                $operator = data_get($criterion, 'operator');
                $expected = data_get($criterion, 'nilai_kriteria');
                $actual = $profile[$field] ?? null;
                if (! in_array($field, EligibilityEvaluator::FIELDS, true)
                    || $field === 'status_eligible'
                    || ! in_array($operator, ['=', '!=', '>=', '<=', '>', '<'], true)
                    || ! is_numeric($actual)
                    || ! is_numeric($expected)) {
                    continue;
                }
                $threshold = (float) $expected;
                $generic = ($operator === '>=' && $threshold <= 0)
                    || (in_array($field, ['nilai_tka', 'rata_rapor', 'rata_rapor_kelas_12', 'persentase_kehadiran', 'skor_prestasi'], true)
                        && $operator === '<=' && $threshold >= 100);
                if (! $generic) {
                    return true;
                }
            }
        }

        return false;
    }

    public function answer(array $programs, string $question, ?int $selectedId = null, bool $useMl = true,
        ?string $targetLevel = null, array $profile = []): array
    {
        $documents = [];
        foreach ($programs as $program) {
            $criteriaText = array_map(fn ($criterion) => implode(' ', array_filter([
                $criterion['nama_kriteria'] ?? '', $criterion['tipe_kriteria'] ?? '',
                $criterion['operator'] ?? '', $criterion['nilai_kriteria'] ?? '',
            ])), $program['kriteria_kelayakan_beasiswa'] ?? []);
            $documents[$program['id']] = implode(' ', array_filter([
                $program['nama_beasiswa'] ?? '', $program['penyelenggara'] ?? '',
                $program['jenjang'] ?? '', $program['deskripsi'] ?? '', $program['periode_apply'] ?? '',
                $program['tanggal_buka'] ?? '', $program['tanggal_tutup'] ?? '',
                implode(' ', $criteriaText),
            ]));
        }
        $trained = $useMl ? $this->model->fit($documents) : ['status' => 'disabled'];
        $scores = $trained['status'] === 'ready' ? $this->model->similarities($trained, $question) : [];
        $intent = $this->questionIntent($question);
        // A general question about currently open programs should search the
        // whole active catalogue. The student's study target is only a filter
        // when the question explicitly asks for their level (or names a level).
        $explicitLevel = (bool) preg_match('/\b(?:jenjangku|jenjang saya|untuk\s+(?:jenjang\s+)?(?:sma|kuliah)|(?:jenjang\s+)?(?:sma|kuliah)\b|perguruan tinggi|kampus)\b/iu', $question);
        if (in_array($intent, ['availability', 'schedule'], true) && ! $explicitLevel) {
            $targetLevel = null;
        }
        if ($selectedId !== null) {
            $programs = array_values(array_filter($programs, fn ($p) => (int) $p['id'] === $selectedId));
        } else {
            if (! in_array($intent, ['availability', 'schedule'], true)) {
                $targetLevel ??= $profile['target_jenjang'] ?? null;
            }
            if (in_array($targetLevel, ['SMA', 'Kuliah'], true)) {
                $programs = array_values(array_filter($programs, fn ($p) => in_array($p['jenjang'] ?? null, [$targetLevel, 'Keduanya'], true)));
            }
            usort($programs, fn ($a, $b) => (($scores[$b['id']] ?? 0) <=> ($scores[$a['id']] ?? 0))
                ?: strcasecmp($a['nama_beasiswa'], $b['nama_beasiswa']) ?: ($a['id'] <=> $b['id']));
        }
        $scheduleNote = null;
        if ($intent === 'availability' || $intent === 'schedule') {
            usort($programs, function ($a, $b) use ($scores) {
                return ($this->catalogSchedulePriority($a) <=> $this->catalogSchedulePriority($b))
                    ?: (($scores[$b['id']] ?? 0) <=> ($scores[$a['id']] ?? 0))
                    ?: strcasecmp($a['nama_beasiswa'], $b['nama_beasiswa']);
            });
            if ($selectedId === null) {
                $confirmed = array_values(array_filter($programs, fn ($p) => $this->catalogSchedulePriority($p) < 2));
                $undated = array_values(array_filter($programs, fn ($p) => $this->catalogSchedulePriority($p) === 2));
                $expired = array_values(array_filter($programs, fn ($p) => $this->catalogSchedulePriority($p) === 3));
                if ($confirmed) {
                    $programs = $confirmed;
                } elseif ($undated) {
                    $programs = $undated;
                    $scheduleNote = 'Belum ada tanggal di katalog yang mengonfirmasi program sedang dibuka atau akan datang. Berikut program aktif yang jadwalnya belum tercatat:';
                } else {
                    // Keep the real expired rows visible when none is open or
                    // upcoming, so students see what the catalogue actually says.
                    $programs = $expired;
                    $scheduleNote = $expired
                        ? 'Saat ini tidak ada program yang tercatat sedang dibuka atau akan datang. Berikut program aktif di katalog dengan periode yang sudah berakhir:'
                        : 'Katalog sekolah belum memuat program beasiswa aktif untuk ditampilkan.';
                }
            }
        }
        if ($selectedId === null && ! in_array($intent, ['requirements', 'profile', 'schedule', 'availability', 'preparation'], true)) {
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
        }
        $profileIntro = 'Data profil yang ditampilkan di bawah hanya yang terhubung dengan kriteria program di katalog sekolah.';
        $preparationIntro = 'Berikut informasi persiapan berdasarkan data program yang tercatat. Dokumen wajib tidak akan diasumsikan jika belum ada di katalog.';
        if ($selectedId !== null && isset($programs[0])) {
            $selectedName = $this->plain($programs[0]['nama_beasiswa'] ?? 'program ini');
            $mappedCriteria = array_filter($programs[0]['kriteria_kelayakan_beasiswa'] ?? [], fn ($criterion) =>
                is_string($criterion['tipe_kriteria'] ?? null)
                && in_array($criterion['tipe_kriteria'], EligibilityEvaluator::FIELDS, true));
            $profileIntro = $mappedCriteria
                ? 'Untuk **'.$selectedName.'**, berikut kolom profil yang terhubung dengan kriteria di katalog.'
                : 'Untuk **'.$selectedName.'**, data katalog belum menghubungkan kriteria beasiswa ke kolom profil. Karena itu, sistem belum dapat menentukan informasi profil yang perlu dilengkapi.';
            $preparationIntro = 'Untuk **'.$selectedName.'**, katalog sekolah belum tentu mencatat semua dokumen. Berikut yang diketahui dari data program; dokumen wajib harus mengikuti pengumuman penyelenggara.';
        }
        $intro = match ($intent) {
            'selection' => 'Memilih beasiswa sebaiknya dimulai dari kecocokan kebutuhan dan ketentuan resmi, bukan dari nama program atau skor saja. Ini langkah yang bisa kamu pakai:',
            'recommendation' => 'Kamu menanyakan beasiswa yang mungkin cocok. Data profil belum cukup untuk menilai kecocokan, jadi aku tidak menampilkan skor. Berikut program dalam katalog sebagai informasi umum untuk jenjang yang dipilih.',
            'availability' => $scheduleNote ?? 'Berikut program beasiswa yang tercatat di katalog sekolah. Status dan jadwalnya mengikuti tanggal yang tersimpan.',
            'requirements' => 'Berikut persyaratan yang tercatat untuk program beasiswa. Bagian yang belum ada di katalog perlu diperiksa pada pengumuman resmi.',
            'profile' => $profileIntro,
            'schedule' => $scheduleNote ?? 'Berikut program dengan jadwal yang tercatat sedang dibuka atau akan datang. Jadwal yang belum tercatat tidak ditebak.',
            'registration' => 'Berikut cara melanjutkan pendaftaran berdasarkan informasi yang tercatat. Pastikan mengikuti petunjuk terbaru penyelenggara.',
            'preparation' => $preparationIntro,
            'benefit' => 'Berikut ringkasan manfaat yang tertulis di katalog. Nominal yang tidak tercatat tidak akan ditebak.',
            default => 'Data profilmu belum cukup untuk menghitung kecocokan pribadi, jadi aku tidak menampilkan skor. Berikut gambaran program yang tercatat di katalog sekolah.',
        };
        $parts = [$intro];
        if ($intent === 'selection') {
            $parts[] = "1. Tentukan jenjang dan tujuanmu, misalnya bantuan biaya atau dukungan prestasi.\n2. Cocokkan syarat resmi dengan data dan keadaanmu. Syarat yang belum tercatat di katalog perlu dicek di pengumuman penyelenggara.\n3. Periksa jadwal, cakupan bantuan, durasi, kewajiban penerima, dan tautan pendaftaran resmi.\n4. Prioritaskan program yang syaratnya paling mungkin kamu penuhi, lalu siapkan dokumen sesuai pengumuman.\n5. Kalau informasi profil atau syarat belum jelas, tanyakan ke Guru BK sebelum mendaftar.";
        }
        $sources = $suggestions = [];
        $currentGroup = null;
        $limit = in_array($intent, ['requirements', 'profile', 'schedule', 'availability', 'registration', 'recommendation', 'selection', 'benefit'], true) ? 6 : 3;
        foreach (array_slice($programs, 0, $limit) as $p) {
            if (!empty($p['guidance_group']) && $currentGroup !== $p['guidance_group']) {
                $parts[] = '**'.$p['guidance_group'].'**';
                $currentGroup = $p['guidance_group'];
            }
            $name = $this->plain($p['nama_beasiswa']);
            $criteriaRows = $p['kriteria_kelayakan_beasiswa'] ?? [];
            $criteria = array_map(fn ($c) => '- '.$this->plain($c['nama_kriteria'] ?? 'Kriteria').': '
                .$this->plain($c['operator'] ?? '').' '.$this->plain($c['nilai_kriteria'] ?? ''), $criteriaRows);
            $url = $this->officialUrl($p['link_pendaftaran'] ?? null);
            $entry = '**'.$name.'**';
            if (in_array($intent, ['requirements', 'profile'], true)) {
                $entry .= "\nJenjang: ".$this->plain($p['jenjang'] ?? 'Belum dicatat').'.';
                if ($intent === 'requirements') {
                    $entry .= "\n\n**Persyaratan yang tercatat:**\n".($criteria ? implode("\n", $criteria) : 'Rincian persyaratan belum dicatat di katalog. Periksa pengumuman resmi.');
                } else {
                    $needed = [];
                    foreach ($criteriaRows as $criterion) {
                        $field = $criterion['tipe_kriteria'] ?? null;
                        if (! is_string($field) || ! in_array($field, EligibilityEvaluator::FIELDS, true)) continue;
                        $label = $this->profileFieldLabel($field, $criterion['nama_kriteria'] ?? null);
                        $needed[$field] = $label.': '.(($profile[$field] ?? null) === null || ($profile[$field] ?? '') === '' ? 'belum tercatat pada profil' : 'sudah tercatat');
                    }
                    $entry .= "\n\n**Data profil terkait:**\n".($needed ? '- '.implode("\n- ", array_values($needed)) : 'Belum ada kriteria program ini yang terhubung ke kolom profil. Dari data katalog saat ini, sistem belum dapat menentukan informasi profil apa yang perlu dilengkapi.');
                }
            } elseif ($intent === 'schedule' || $intent === 'availability') {
                $entry .= "\nPenyelenggara: ".($this->plain($p['penyelenggara'] ?? '') ?: 'Belum dicatat di katalog.')
                    ."\nStatus: ".$this->catalogScheduleLabel($p)
                    ."\nPeriode: ".$this->date($p['tanggal_buka'] ?? null).' – '.$this->date($p['tanggal_tutup'] ?? null);
                if ($p['deskripsi'] ?? null) $entry .= "\nRingkasan: ".$this->plain($p['deskripsi']);
            } elseif ($intent === 'registration') {
                $entry .= "\nPenyelenggara: ".($this->plain($p['penyelenggara'] ?? '') ?: 'Belum dicatat di katalog.')
                    ."\nPersyaratan tercatat: ".($criteria ? implode('; ', array_map(fn ($c) => $this->plain($c['nama_kriteria'] ?? 'Kriteria').': '.$this->plain($c['operator'] ?? '').' '.$this->plain($c['nilai_kriteria'] ?? ''), $criteriaRows)) : 'Belum dirinci di katalog.')
                    ."\nJadwal: ".$this->catalogScheduleLabel($p)
                    .($url ? "\nMulai dari situs pendaftaran: ".$url : "\nTautan pendaftaran belum dicatat. Cari pengumuman pada kanal resmi penyelenggara.");
            } elseif ($intent === 'preparation') {
                $entry .= "\nJenjang: ".$this->plain($p['jenjang'] ?? 'Belum dicatat').'.'
                    ."\nDokumen wajib belum dicatat di katalog. Sebagai persiapan awal, rapikan rapor, identitas, dan bukti kegiatan yang sudah ada; pastikan daftar dokumen wajib pada pengumuman resmi sebelum mengirim berkas."
                    .($criteria ? "\nKriteria yang tercatat: ".implode('; ', array_map(fn ($c) => $this->plain($c['nama_kriteria'] ?? 'Kriteria').': '.$this->plain($c['operator'] ?? '').' '.$this->plain($c['nilai_kriteria'] ?? ''), $criteriaRows)) : "\nKriteria program juga belum dirinci di katalog.");
            } elseif ($intent === 'benefit') {
                $entry .= "\nJenjang: ".$this->plain($p['jenjang'] ?? 'Belum dicatat').'.'
                    ."\nManfaat yang tercatat: ".($this->plain($p['deskripsi'] ?? '') ?: 'Belum dirinci di katalog.')
                    ."\nNominal bantuan tidak tersedia sebagai data terpisah di katalog; pastikan rincian pada pengumuman resmi penyelenggara.";
            } else {
                $entry .= "\nPenyelenggara: ".($this->plain($p['penyelenggara'] ?? '') ?: 'Belum tersedia di katalog.')
                    ."\nJenjang: ".$this->plain($p['jenjang'] ?? 'Belum dicatat').'.'
                    ."\nJadwal: ".$this->catalogScheduleLabel($p)
                    ."\n".($this->plain($p['deskripsi'] ?? '') ?: 'Ringkasan program belum tersedia di katalog.');
            }
            if ($url && in_array($intent, ['availability', 'schedule', 'preparation'], true)) $entry .= "\nSitus pendaftaran: ".$url;
            $parts[] = $entry;
            $sources[] = ['id' => 'catalog:'.$p['id'], 'label' => $name, 'url' => $url];
            $suggestions[] = array_intersect_key($p, array_flip(['id', 'nama_beasiswa', 'jenjang']));
        }
        if (!$programs && $scheduleNote === null) {
            $parts[] = match ($intent) {
                'availability', 'schedule' => 'Belum ada program beasiswa aktif yang dapat ditampilkan dari katalog sekolah. Status pembukaan tidak bisa disimpulkan tanpa data program dan tanggal yang tercatat.',
                'requirements' => 'Katalog belum mencatat persyaratan untuk program yang sesuai. Periksa situs resmi penyelenggara sebelum menyiapkan berkas.',
                'profile' => 'Belum ada syarat yang terpetakan ke data profil untuk jenjang tersebut. Lengkapi data akademik dan biodata melalui sekolah, lalu periksa kembali.',
                'benefit' => 'Belum ada rincian manfaat beasiswa di katalog sekolah. Periksa pengumuman resmi penyelenggara atau tanyakan kepada Guru BK.',
                default => 'Belum ada program aktif yang dapat ditampilkan dari katalog.',
            };
        }
        $parts[] = match ($intent) {
            'profile' => 'Data yang belum tercatat tidak dianggap nol dan tidak menghasilkan skor. Setelah data dan syarat program tersedia, barulah kecocokan dapat diperiksa.',
            'requirements' => 'Daftar ini hanya memuat syarat yang tersimpan di katalog sekolah. Syarat yang belum tercatat bukan berarti tidak ada.',
            'availability', 'schedule' => 'Status ini mengikuti tanggal pada katalog dan bukan konfirmasi langsung dari penyelenggara. Jika tanggal belum tercatat, status pembukaan belum dapat dipastikan.',
            'registration' => 'Situs dan jadwal di atas berasal dari katalog sekolah. Pastikan alamat situs dan periode masih berlaku sebelum mengirim data.',
            'preparation' => 'Katalog belum tentu memuat semua dokumen. Jangan menganggap daftar umum ini sebagai syarat resmi.',
            default => 'Informasi ini bersifat umum dan tidak menunjukkan kecocokan pribadi atau peluang diterima.',
        };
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

    private function questionIntent(string $question): string
    {
        return match (true) {
            (bool) preg_match('/(?:(?:bagaimana|gimana)\s+)?(?:cara\s+)?(?:memilih|milih|menentukan|nentukan|pilih)\s+(?:program\s+)?beasiswa|tips\s+memilih\s+beasiswa|beasiswa\s+mana\s+yang\s+(?:sebaiknya\s+)?dipilih/iu', $question) => 'selection',
            (bool) preg_match('/profil.*(?:lengkap|dilengkapi|kurang|isi)|data.*profil|informasi profil|data apa.*(?:isi|lengkap)/iu', $question) => 'profile',
            (bool) preg_match('/syarat|persyaratan|kriteria|ketentuan|dokumen wajib/iu', $question) => 'requirements',
            (bool) preg_match('/dokumen|berkas|persiap|siapkan|mulai dari mana/iu', $question) => 'preparation',
            (bool) preg_match('/kapan|jadwal|tanggal|tenggat|deadline|dibuka|masih buka/iu', $question) => 'schedule',
            (bool) preg_match('/cara mendaftar|bagaimana daftar|langkah pendaftaran|proses pendaftaran/iu', $question) => 'registration',
            (bool) preg_match('/nominal|jumlah bantuan|manfaat|cakupan|benefit|uang beasiswa|berapa.*(?:beasiswa|bantuan)/iu', $question) => 'benefit',
            (bool) preg_match('/(?:beasiswa|program).{0,50}(?:cocok|sesuai|rekomendasi)|(?:aku|saya).{0,45}(?:cocok|sesuai).{0,35}beasiswa|rekomendasi.{0,35}beasiswa/iu', $question) => 'recommendation',
            (bool) preg_match('/tersedia|beasiswa apa|program apa|jenjangku|jenjang saya/iu', $question) => 'availability',
            default => 'overview',
        };
    }

    private function profileFieldLabel(string $field, mixed $fallback = null): string
    {
        return [
            'nilai_tka' => 'Nilai TKA', 'rata_rapor' => 'Rata-rata rapor semester 1–5',
            'rata_rapor_kelas_12' => 'Rata-rata rapor kelas 12', 'penghasilan_orang_tua' => 'Penghasilan orang tua',
            'persentase_kehadiran' => 'Persentase kehadiran', 'jumlah_prestasi' => 'Prestasi terverifikasi',
            'skor_prestasi' => 'Skor prestasi', 'bantuan_sosial_sesuai' => 'Informasi bantuan sosial',
            'jumlah_organisasi' => 'Pengalaman organisasi', 'poin_karakter' => 'Catatan karakter',
            'ipk' => 'IPK', 'semester_kuliah' => 'Semester kuliah', 'status_eligible' => 'Status kelayakan program',
        ][$field] ?? $this->plain($fallback ?: $field);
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
        if ($close && $close < $today) return 3;
        if ($open && $close && $open <= $today && $today <= $close) return 0;
        if ($open && $open > $today && (!$close || $close >= $open)) return 1;
        return 2;
    }

    private function catalogScheduleLabel(array $program): string
    {
        $today = ScholarshipSchedule::today();
        $open = isset($program['tanggal_buka']) ? substr((string) $program['tanggal_buka'], 0, 10) : null;
        $close = isset($program['tanggal_tutup']) ? substr((string) $program['tanggal_tutup'], 0, 10) : null;
        if ($close && $close < $today) return 'Periode pada katalog telah berakhir.';
        if ($open && $close && $open <= $today && $today <= $close) return 'Sedang dibuka menurut tanggal di katalog.';
        if ($open && $open > $today && (!$close || $close >= $open)) return 'Akan dibuka pada '.$this->date($open);
        if ($open && $close && $open > $close) return 'Tanggal pendaftaran di katalog tidak konsisten. Periksa kembali dengan penyelenggara.';
        return 'Belum dapat dipastikan dari tanggal yang tercatat.';
    }

    private function officialUrl(mixed $value): ?string
    {
        $parts = is_string($value) ? parse_url($value) : false;
        return $parts && ($parts['scheme'] ?? '') === 'https' && !empty($parts['host'])
            && !isset($parts['user']) && !isset($parts['pass']) ? $value : null;
    }
}
