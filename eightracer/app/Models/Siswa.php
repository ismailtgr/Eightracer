<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Siswa extends Model
{
    /**
     * Some installations have not received the optional study-track migrations yet.
     * Keep profile/session serialization available while those modules are absent.
     */
    private static array $tableAvailability = [];
    private static array $columnAvailability = [];

    protected $table = 'siswa';

    protected $fillable = ['registration_email', 'tanggal_masuk_sekolah', 'tanggal_lulus', 'tahun_lulus',
        'user_id',
        'nisn',
        'nis',
        'nama_lengkap',
        'nama_panggilan',
        'jenis_kelamin',
        'tempat_lahir',
        'tanggal_lahir',
        'agama',
        'golongan_darah',
        'alamat_rumah',
        'tinggal_bersama',
        'anak_ke',
        'warna_favorit',
        'makanan_favorit',
        'bahasa_keseharian',
        'permainan_online',
        'permainan_offline',
        'nilai_tka',
        'catatan',
    ];

    protected function casts(): array
    {
        return ['tanggal_masuk_sekolah' => 'date:Y-m-d', 'tanggal_lulus' => 'date:Y-m-d', 'bantuan_dikonfirmasi' => 'boolean', 'prestasi_dikonfirmasi' => 'boolean', 'organisasi_dikonfirmasi' => 'boolean', 'karakter_dikonfirmasi' => 'boolean', 'izinkan_analitik' => 'boolean',
            'tanggal_lahir' => 'date:Y-m-d',
            'nilai_tka' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(RiwayatKelas::class, 'siswa_id');
    }

    public function mediaSosial(): HasMany
    {
        return $this->hasMany(MediaSosial::class, 'siswa_id');
    }

    public function saudaraTiri(): HasMany
    {
        return $this->hasMany(SaudaraTiri::class, 'siswa_id');
    }

    public function orangTua(): HasMany
    {
        return $this->hasMany(OrangTua::class, 'siswa_id');
    }

    public function wali(): HasOne
    {
        return $this->hasOne(Wali::class, 'siswa_id');
    }

    public function bantuanSiswa(): HasMany
    {
        return $this->hasMany(BantuanSiswa::class, 'siswa_id');
    }

    public function hobiSiswa(): HasMany
    {
        return $this->hasMany(HobiSiswa::class, 'siswa_id');
    }

    public function citaCitaSiswa(): HasMany
    {
        return $this->hasMany(CitaCitaSiswa::class, 'siswa_id');
    }

    public function rekomendasiMapel(): HasMany
    {
        return $this->hasMany(RekomendasiMapel::class, 'siswa_id');
    }

    public function pilihanMapelSiswa(): HasMany
    {
        return $this->hasMany(PilihanMapelSiswa::class, 'siswa_id');
    }

    public function nilaiRapor(): HasMany
    {
        return $this->hasMany(NilaiRapor::class, 'siswa_id');
    }

    public function rekapPresensi(): HasMany
    {
        return $this->hasMany(RekapPresensi::class, 'siswa_id');
    }

    public function catatanKarakter(): HasMany
    {
        return $this->hasMany(CatatanKarakter::class, 'siswa_id');
    }

    public function riwayatOrganisasi(): HasMany
    {
        return $this->hasMany(RiwayatOrganisasi::class, 'siswa_id');
    }

    public function prestasiMurid(): HasMany
    {
        return $this->hasMany(PrestasiMurid::class, 'siswa_id');
    }

    public function asesmenRiasec(): HasMany
    {
        return $this->hasMany(AsesmenRiasec::class, 'siswa_id');
    }

    public function asesmenMultipleIntelligence(): HasMany
    {
        return $this->hasMany(AsesmenMultipleIntelligence::class, 'siswa_id');
    }

    public function asesmenKarakteristik(): HasMany
    {
        return $this->hasMany(AsesmenKarakteristik::class, 'siswa_id');
    }

    public function hasilEligibilitas(): HasMany
    {
        return $this->hasMany(HasilEligibilitas::class, 'siswa_id');
    }

    public function studyTracer(): HasMany
    {
        return $this->hasMany(StudyTracer::class, 'siswa_id');
    }

    public function rekomendasiProdi(): HasMany
    {
        return $this->hasMany(RekomendasiProdi::class, 'siswa_id');
    }

    public function alumniProgress(): HasMany
    {
        return $this->hasMany(AlumniProgress::class, 'siswa_id');
    }

    public function minatProdi(): HasMany
    {
        return $this->hasMany(MinatProdiSiswa::class, 'siswa_id')->orderBy('prioritas');
    }

    public function skRekomendasiMapel(): HasOne
    {
        return $this->hasOne(SkRekomendasiMapel::class, 'siswa_id');
    }

    public function catatanBimbingan(): HasMany
    {
        return $this->hasMany(CatatanBimbingan::class, 'siswa_id');
    }

    public function rekomendasiBeasiswa(): HasMany
    {
        return $this->hasMany(RekomendasiBeasiswa::class, 'siswa_id');
    }

    public function hobi(): BelongsToMany
    {
        return $this->belongsToMany(Hobi::class, 'hobi_siswa', 'siswa_id', 'hobi_id');
    }

    public function citaCita(): BelongsToMany
    {
        return $this->belongsToMany(CitaCita::class, 'cita_cita_siswa', 'siswa_id', 'cita_cita_id')->withPivot('prioritas');
    }

    public function getInisialAttribute(): string
    {
        $kata = preg_split('/\s+/', trim((string) $this->nama_lengkap)) ?: [];

        $huruf1 = substr($kata[0] ?? 'S', 0, 1);
        $huruf2 = isset($kata[1]) ? substr($kata[1], 0, 1) : substr($kata[0] ?? 'M', 1, 1);

        return strtoupper($huruf1 . $huruf2);
    }

    public function getFotoProfilUrlAttribute(): ?string
    {
        if (!$this->foto_profil) {
            return null;
        }

        $path = ltrim($this->foto_profil, '/');
        if (!app()->runningInConsole() && request()) {
            return request()->getSchemeAndHttpHost() . '/storage/' . $path;
        }

        return asset('storage/' . $path);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // LOGIKA DETEKSI TINGKAT KELAS & GRADE-BASED ACCESS CONTROL (FASE E vs FASE F)
    // ═══════════════════════════════════════════════════════════════════════════

    /**
     * Mengambil entitas Kelas aktif terbaru milik siswa.
     */
    public function kelasAktif(): ?Kelas
    {
        if ($this->relationLoaded('riwayatKelas')) {
            return $this->riwayatKelas->last()?->kelas;
        }

        return $this->riwayatKelas()->with('kelas')->latest('id')->first()?->kelas;
    }

    /**
     * Mendeteksi tingkat kelas aktif siswa secara dinamis ('X', 'XI', atau 'XII').
     */
    public function deteksiTingkatKelas(): string
    {
        $kelas = $this->kelasAktif();
        $raw   = strtoupper(trim((string) ($kelas?->tingkat ?: $kelas?->nama_kelas ?: 'X')));

        if (str_starts_with($raw, 'XII') || str_starts_with($raw, '12') || preg_match('/\b(XII|12)\b/', $raw)) {
            return 'XII';
        }

        if (str_starts_with($raw, 'XI') || str_starts_with($raw, '11') || preg_match('/\b(XI|11)\b/', $raw)) {
            return 'XI';
        }

        return 'X';
    }

    /**
     * Label tingkat kelas numerik ('Kelas 10', 'Kelas 11', 'Kelas 12').
     */
    public function labelTingkatKelas(): string
    {
        return match ($this->deteksiTingkatKelas()) {
            'XII'   => 'Kelas 12',
            'XI'    => 'Kelas 11',
            default => 'Kelas 10',
        };
    }

    /**
     * Mendeteksi Fase Kurikulum Merdeka berdasarkan tingkat kelas:
     * - Kelas 10 (X)      => Fase E (Fokus Inti Peminatan)
     * - Kelas 11 & 12     => Fase F (Ekstensi Longitudinal Berkelanjutan)
     */
    public function deteksiFaseKurikulum(): string
    {
        return $this->deteksiTingkatKelas() === 'X' ? 'Fase E' : 'Fase F';
    }

    public function apakahKelas10FaseE(): bool
    {
        return $this->deteksiTingkatKelas() === 'X';
    }

    public function apakahKelas11Atau12FaseF(): bool
    {
        return in_array($this->deteksiTingkatKelas(), ['XI', 'XII'], true);
    }

    /**
     * Mengecek apakah SK Rekomendasi Mapil siswa sudah divalidasi/diterbitkan oleh Guru BK.
     */
    public function apakahSkSudahTerbit(): bool
    {
        $hasSkTable = $this->tableAvailable('sk_rekomendasi_mapel');
        $hasRecommendationTable = $this->tableAvailable('rekomendasi_mapel');

        // The status column was added after the base recommendation table and may
        // still be pending in a shared database. Do not let profile/login fail there.
        if ($hasRecommendationTable && ! $this->columnAvailable('rekomendasi_mapel', 'status')) {
            return false;
        }

        $skStatus = $hasSkTable && ($this->relationLoaded('skRekomendasiMapel')
            ? $this->skRekomendasiMapel?->status
            : $this->skRekomendasiMapel()->value('status'));

        if ($skStatus === 'diterbitkan') {
            return true;
        }

        if (! $hasRecommendationTable) {
            return false;
        }

        if ($this->relationLoaded('rekomendasiMapel')) {
            return $this->rekomendasiMapel->contains(fn ($r) => in_array($r->status, ['dikunci', 'diterbitkan'], true));
        }

        return $this->rekomendasiMapel()->whereIn('status', ['dikunci', 'diterbitkan'])->exists();
    }

    /**
     * Mengambil tepat 4 Mata Pelajaran Pilihan yang tertera pada SK Rekomendasi Mapil siswa.
     *
     * @return Collection<int, MataPelajaran>
     */
    public function ambilPaket4MapelSk(): Collection
    {
        if (! $this->tableAvailable('rekomendasi_mapel')) {
            return collect();
        }

        $skorByMapel = ($this->relationLoaded('rekomendasiMapel')
            ? $this->rekomendasiMapel
            : $this->rekomendasiMapel()->get(['mata_pelajaran_id', 'skor_rekomendasi']))
            ->mapWithKeys(fn ($r) => [(int) $r->mata_pelajaran_id => (float) $r->skor_rekomendasi]);

        $pilihanResmiRows = $this->tableAvailable('pilihan_mapel_siswa')
            ? ($this->relationLoaded('pilihanMapelSiswa')
                ? $this->pilihanMapelSiswa
                : $this->pilihanMapelSiswa()->with('mataPelajaran')->get())
            : collect();
        $pilihanResmi = $pilihanResmiRows
            ->pluck('mataPelajaran')
            ->filter()
            ->sortByDesc(fn ($m) => $skorByMapel[(int) $m->id] ?? 0.0)
            ->take(4)
            ->values();

        if ($pilihanResmi->count() === 4) {
            return $pilihanResmi;
        }

        $top4Rekomendasi = ($this->relationLoaded('rekomendasiMapel')
            ? $this->rekomendasiMapel->sortByDesc('skor_rekomendasi')
            : $this->rekomendasiMapel()->with('mataPelajaran')->orderByDesc('skor_rekomendasi')->take(4)->get())
            ->take(4)
            ->pluck('mataPelajaran')
            ->filter()
            ->values();

        return $top4Rekomendasi;
    }

    private function tableAvailable(string $table): bool
    {
        if (! array_key_exists($table, self::$tableAvailability)) {
            try {
                self::$tableAvailability[$table] = Schema::hasTable($table);
            } catch (Throwable) {
                self::$tableAvailability[$table] = false;
            }
        }

        return self::$tableAvailability[$table];
    }

    private function columnAvailable(string $table, string $column): bool
    {
        $key = $table.'.'.$column;
        if (! array_key_exists($key, self::$columnAvailability)) {
            try {
                self::$columnAvailability[$key] = Schema::hasColumn($table, $column);
            } catch (Throwable) {
                self::$columnAvailability[$key] = false;
            }
        }

        return self::$columnAvailability[$key];
    }

    /**
     * Menghasilkan matriks Kontrol Akses Berbasis Peran & Tingkat Kelas (Grade & Role-Based Access Control).
     */
    public function kontrolAksesMenu(): array
    {
        $tingkat   = $this->deteksiTingkatKelas();
        $labelKls  = $this->labelTingkatKelas();
        $fase      = $this->deteksiFaseKurikulum();
        $isKelas10 = $this->apakahKelas10FaseE();
        $skTerbit  = $this->apakahSkSudahTerbit();
        $paket4Sk  = $this->ambilPaket4MapelSk();

        if ($isKelas10) {
            return [
                'tingkat_kelas'                     => 'X',
                'label_tingkat_kelas'               => $labelKls,
                'fase_kurikulum'                    => 'Fase E',
                'mode_modul'                        => 'FOKUS_INTI_PEMINATAN',
                'nama_modul'                        => 'Fokus Inti Peminatan (Kelas 10 - Fase E)',
                'akses_profil'                      => true,
                'akses_nilai_rapor_smt1'            => true,
                'akses_kartu_rekomendasi'           => $skTerbit,
                'akses_status_validasi_sk'          => true,
                'akses_input_nilai_mandiri_berkala' => $skTerbit,
                'status_evaluasi'                   => $skTerbit ? 'INPUT_MANDIRI_TERBUKA' : 'BELUM_DIVALIDASI',
                'sk_rekomendasi_terbit'             => $skTerbit,
                'paket_4_mapel_sk'                  => $paket4Sk->map(fn ($m) => [
                    'id'         => $m->id,
                    'nama_mapel' => $m->nama_mapel,
                    'kelompok'   => $m->kelompok,
                ])->values(),
                'keterangan_akses'                  => 'Siswa terdeteksi berada di Kelas 10 (Fase E - Fokus Inti Peminatan). Anda dapat melihat profil, nilai rapor acuan Semester 1, 4 kartu Rekomendasi Mapel Pilihan otomatis, serta memantau status penerbitan SK oleh Guru BK. Menu input mandiri nilai rapor berkala dikunci karena ekstensi longitudinal baru dimulai pada Kelas 11–12 (Fase F, mulai Semester 3).',
            ];
        }

        // Kelas 11 atau 12 (Fase F - Ekstensi Berkelanjutan mulai Semester 3)
        return [
            'tingkat_kelas'                     => $tingkat,
            'label_tingkat_kelas'               => $labelKls,
            'fase_kurikulum'                    => 'Fase F',
            'mode_modul'                        => 'EKSTENSI_LONGITUDINAL_FASE_F',
            'nama_modul'                        => "Modul Ekstensi Longitudinal ({$labelKls} - Fase F)",
            'akses_profil'                      => true,
            'akses_nilai_rapor_smt1'            => true,
            'akses_kartu_rekomendasi'           => $skTerbit,
            'akses_status_validasi_sk'          => true,
            'akses_input_nilai_mandiri_berkala' => $skTerbit,
            'status_evaluasi'                   => $skTerbit ? 'INPUT_MANDIRI_TERBUKA' : 'BELUM_DIVALIDASI',
            'semester_ekstensi_aktif'           => [3, 4, 5, 6],
            'sk_rekomendasi_terbit'             => $skTerbit,
            'tujuan_validasi'                   => 'Panel Validasi Wali Kelas',
            'paket_4_mapel_sk'                  => $paket4Sk->map(fn ($m) => [
                'id'         => $m->id,
                'nama_mapel' => $m->nama_mapel,
                'kelompok'   => $m->kelompok,
            ])->values(),
            'keterangan_akses'                  => "Siswa terdeteksi berada di {$labelKls} (Fase F - Ekstensi Longitudinal). Formulir Input Mandiri Nilai Rapor Berkala (Semester 3–6) telah aktif khusus untuk 4 mata pelajaran pilihan yang tertera pada SK Rekomendasi Mapil Anda dan diarahkan ke panel validasi Wali Kelas.",
        ];
    }
}
