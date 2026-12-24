<?php

namespace App\Services;

use App\Models\BobotMapelKlaster;
use App\Models\HasilEligibilitas;
use App\Models\HasilRasionalisasi;
use App\Models\NilaiRapor;
use App\Models\PeriodeEligibilitas;
use App\Models\PrestasiMurid;
use App\Models\ProgramStudi;
use App\Models\Siswa;
use App\Models\SnbpProdiTahun;
use App\Models\StudyTracer;
use Illuminate\Support\Facades\DB;

class RasionalisasiService
{
    // Bobot skor total (v1, sesuai panduan desain).
    private const BOBOT_RAPOR = 0.50;
    private const BOBOT_MAPEL = 0.30;
    private const BOBOT_TKA = 0.10;
    private const BOBOT_PRESTASI = 0.10;

    // Batas kategori (v1): selisih skor_total terhadap rata-rata lolos.
    private const SELISIH_AMAN = 5;
    private const SELISIH_KOMPETITIF = -5;
    // Tanpa ambang: batas keketatan untuk Kompetitif (tidak pernah Aman).
    private const KEKETATAN_KOMPETITIF = 25;

    /**
     * Hitung peluang untuk Pilihan 1 dan 2 sekaligus.
     *
     * @param  array<int, array{perguruan_tinggi_id: int, program_studi_id?: int|null, program_studi_nama_bebas?: string|null, daya_tampung_snbp: int, peminat_snbp: int, mapel_pendukung_ids?: int[]}>  $pilihanList
     * @return array{periode: PeriodeEligibilitas, hasil: array}
     *
     * @throws \RuntimeException  kalau periode aktif / eligible / rapor tidak memenuhi syarat.
     */
    public function hitung(Siswa $siswa, array $daftarPilihan, ?int $periodeId = null): array
    {
        $periode = $periodeId ? PeriodeEligibilitas::findOrFail($periodeId) : PeriodeEligibilitas::where('is_active', true)->first()
            ?? throw new \RuntimeException('Tidak ada periode eligibilitas yang aktif.');

        if (! $periodeId) {
            $eligibleAktif = HasilEligibilitas::where('siswa_id', $siswa->id)
                ->where('periode_id', $periode->id)
                ->where('status_eligible', 'Eligible')
                ->exists();

            if (! $eligibleAktif) {
                $periodeTerakhir = HasilEligibilitas::where('siswa_id', $siswa->id)
                    ->where('status_eligible', 'Eligible')
                    ->orderByDesc('periode_id')
                    ->first();

                if ($periodeTerakhir) {
                    $periode = PeriodeEligibilitas::findOrFail($periodeTerakhir->periode_id);
                }
            }
        }

    
        $this->cekEligible($siswa, $periode);
        $skorRapor = $this->skorRapor($siswa);

        $skorTka = (float) ($siswa->nilai_tka ?? 0);
        $skorPrestasi = $this->skorPrestasi($siswa);

        $hasil = [];

        foreach ($daftarPilihan as $index => $pilihan) {
            $hasil[] = $this->hitungSatuPilihan(
                $siswa, $periode, $pilihan, $index + 1, $skorRapor, $skorTka, $skorPrestasi,
            );
        }

        return ['periode' => $periode, 'hasil' => $hasil];
    }

    private function hitungSatuPilihan(Siswa $siswa, PeriodeEligibilitas $periode, array $pilihan, int $pilihanKe, float $skorRapor, float $skorTka, float $skorPrestasi): array
    {
        $prodi = ! empty($pilihan['program_studi_id'])
            ? ProgramStudi::findOrFail($pilihan['program_studi_id'])
            : null;

        $dayaTampung = (int) $pilihan['daya_tampung_snbp'];
        $peminat = (int) $pilihan['peminat_snbp'];
        $keketatan = $peminat > 0 ? round($dayaTampung / $peminat * 100, 2) : 0;

        $skorMapel = $this->skorMapelPendukung($siswa, $prodi, $pilihan['mapel_pendukung_ids'] ?? [], $skorRapor);
        $mapelPendukung = $this->namaMapelPendukung($prodi, $pilihan['mapel_pendukung_ids'] ?? []);
        $rincianMapel = $this->rincianMapelPendukung($siswa, $prodi, $pilihan['mapel_pendukung_ids'] ?? []);

        $skorTotal = round(
            self::BOBOT_RAPOR * $skorRapor
            + self::BOBOT_MAPEL * $skorMapel
            + self::BOBOT_TKA * $skorTka
            + self::BOBOT_PRESTASI * $skorPrestasi,
            4,
        );

        [$ambang, $sumberAmbang] = $this->cariAmbang($prodi, $pilihan);

        // Peluang v1: keketatan SNPMB diskalakan dengan posisi skor terhadap ambang.
        // Tanpa ambang: peluang = keketatan saja (tidak pernah 0%).
        $peluang = $ambang
            ? (float) min(95, max(5, $keketatan * $skorTotal / $ambang['rata_rata_lolos']))
            : (float) min(95, max(5, $keketatan));

        $kategori = $this->kategori($skorTotal, $ambang, $keketatan);

        $disimpan = HasilRasionalisasi::updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'program_studi_id' => $prodi?->id,
                'periode_id' => $periode->id,
                'pilihan_ke' => $pilihanKe,
            ],
            [
                'program_studi_nama_bebas' => $pilihan['program_studi_nama_bebas'] ?? null,
                'daya_tampung_snbp' => $dayaTampung,
                'peminat_snbp' => $peminat,
                'sumber_ambang' => $sumberAmbang,
                'skor_rapor' => $skorRapor,
                'skor_mapel_pendukung' => $skorMapel,
                'skor_tka' => $skorTka,
                'skor_prestasi' => $skorPrestasi,
                'skor_total' => $skorTotal,
                'peluang_persen' => round($peluang, 2),
                'kategori' => $kategori,
                'tanggal_kalkulasi' => now(),
            ],
        );

        return [
            'pilihan_ke' => $pilihanKe,
            'program_studi_id' => $prodi?->id,
            'program_studi' => $prodi?->nama_prodi ?? $pilihan['program_studi_nama_bebas'] ?? null,
            'perguruan_tinggi_id' => (int) $pilihan['perguruan_tinggi_id'],
            'keketatan' => $keketatan,
            'skor_rapor' => $skorRapor,
            'skor_mapel_pendukung' => $skorMapel,
            'mapel_pendukung' => $mapelPendukung,
            'rincian_mapel_pendukung' => $rincianMapel,
            'skor_tka' => $skorTka,
            'skor_prestasi' => $skorPrestasi,
            'skor_total' => $skorTotal,
            'rata_rata_lolos' => $ambang['rata_rata_lolos'] ?? null,
            'min_lolos' => $ambang['min_lolos'] ?? null,
            'jumlah_sampel_alumni' => $ambang['jumlah_sampel_alumni'] ?? 0,
            'sumber_ambang' => $sumberAmbang,
            'peluang_persen' => round($peluang, 2),
            'kategori' => $kategori,
            'hasil_id' => $disimpan->id,
        ];
    }

    private function cekEligible(Siswa $siswa, PeriodeEligibilitas $periode): void
    {
        $hasil = HasilEligibilitas::where('siswa_id', $siswa->id)
            ->where('periode_id', $periode->id)
            ->first();

        if (! $hasil || $hasil->status_eligible !== 'Eligible') {
            throw new \RuntimeException('Siswa belum dinyatakan eligible pada periode aktif.');
        }
    }

    private function skorRapor(Siswa $siswa): float
    {
        $perSemester = NilaiRapor::where('siswa_id', $siswa->id)
            ->whereBetween('semester', [1, 5])
            ->selectRaw('semester, AVG(nilai_akhir) as rata')
            ->groupBy('semester')
            ->pluck('rata', 'semester');

        if ($perSemester->count() < 5) {
            throw new \RuntimeException('Nilai rapor semester 1-5 belum lengkap.');
        }

        return round((float) $perSemester->avg(), 4);
    }

    private function skorMapelPendukung(Siswa $siswa, ?ProgramStudi $prodi, array $mapelDipilih, float $skorRapor): float
    {
        $mapelIds = [];

        if ($prodi?->klaster_id) {
            $mapelIds = BobotMapelKlaster::where('klaster_id', $prodi->klaster_id)
                ->pluck('mata_pelajaran_id')->all();
        }

        // Prodi "Lainnya": mapel dipilih siswa dari rapornya sendiri.
        if (empty($mapelIds) && ! empty($mapelDipilih)) {
            $mapelIds = $mapelDipilih;
        }

        if (empty($mapelIds)) {
            return $skorRapor;
        }

        $rata = NilaiRapor::where('siswa_id', $siswa->id)
            ->whereBetween('semester', [1, 5])
            ->whereIn('mata_pelajaran_id', $mapelIds)
            ->avg('nilai_akhir');

        return round((float) ($rata ?? $skorRapor), 4);
    }


    /**
     * Nama mapel pendukung yang dipakai skorMapelPendukung(), untuk ditampilkan.
     *
     * @return string[]
     */
    private function namaMapelPendukung(?ProgramStudi $prodi, array $mapelDipilih): array
    {
        $mapelIds = [];

        if ($prodi?->klaster_id) {
            $mapelIds = BobotMapelKlaster::where('klaster_id', $prodi->klaster_id)
                ->orderByDesc('bobot_persentase')
                ->pluck('mata_pelajaran_id')->all();
        }

        if (empty($mapelIds) && ! empty($mapelDipilih)) {
            $mapelIds = $mapelDipilih;
        }

        if (empty($mapelIds)) {
            return [];
        }

        $nama = DB::table('mata_pelajaran')
            ->whereIn('id', $mapelIds)
            ->pluck('nama_mapel', 'id');

        return collect($mapelIds)
            ->map(fn ($id) => $nama[$id] ?? null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Nilai per semester mapel pendukung yang dirata-rata skorMapelPendukung().
     *
     * @return array<int, array{nama_mapel: string, nilai_per_semester: array<int, float|null>, rata_rata: float|null}>
     */
    private function rincianMapelPendukung(Siswa $siswa, ?ProgramStudi $prodi, array $mapelDipilih): array
    {
        $mapelIds = [];

        if ($prodi?->klaster_id) {
            $mapelIds = BobotMapelKlaster::where('klaster_id', $prodi->klaster_id)
                ->orderByDesc('bobot_persentase')
                ->pluck('mata_pelajaran_id')->all();
        }

        if (empty($mapelIds) && ! empty($mapelDipilih)) {
            $mapelIds = $mapelDipilih;
        }

        if (empty($mapelIds)) {
            return [];
        }

        $nama = DB::table('mata_pelajaran')
            ->whereIn('id', $mapelIds)
            ->pluck('nama_mapel', 'id');

        $nilai = NilaiRapor::where('siswa_id', $siswa->id)
            ->whereBetween('semester', [1, 5])
            ->whereIn('mata_pelajaran_id', $mapelIds)
            ->get(['mata_pelajaran_id', 'semester', 'nilai_akhir'])
            ->groupBy('mata_pelajaran_id');

        return collect($mapelIds)
            ->filter(fn ($id) => isset($nama[$id]))
            ->map(function ($id) use ($nama, $nilai) {
                $perSemester = ($nilai[$id] ?? collect())
                    ->keyBy('semester')
                    ->map(fn ($row) => (float) $row->nilai_akhir);

                $nilaiSemester = [];
                foreach (range(1, 5) as $semester) {
                    $nilaiSemester[$semester] = $perSemester[$semester] ?? null;
                }

                $terisi = array_filter($nilaiSemester, fn ($v) => $v !== null);

                return [
                    'nama_mapel' => $nama[$id],
                    'nilai_per_semester' => $nilaiSemester,
                    'rata_rata' => $terisi ? round(array_sum($terisi) / count($terisi), 2) : null,
                ];
            })
            ->values()
            ->all();
    }       

    /**
     * Skor prestasi v2 — rumus B2 (rata-rata berbasis tingkat),
     * tapi hanya prestasi terverifikasi yang dihitung.
     */
    private function skorPrestasi(Siswa $siswa): float
    {
        $prestasi = PrestasiMurid::where('siswa_id', $siswa->id)
            ->whereIn('status_verifikasi', ['verified', 'diverifikasi'])
            ->get(['tingkat', 'bobot_persentase']);

        if ($prestasi->isEmpty()) {
            return 0.0;
        }

        $bobotTingkat = [
            'internasional' => 100.0,
            'nasional' => 90.0,
            'provinsi' => 80.0,
            'kabupaten' => 70.0,
            'kota' => 70.0,
            'sekolah' => 60.0,
        ];

        $total = 0.0;

        foreach ($prestasi as $item) {
            $total += $item->bobot_persentase !== null
                ? (float) $item->bobot_persentase
                : ($bobotTingkat[strtolower(trim((string) $item->tingkat))] ?? 60.0);
        }

        return round(min(100.0, $total / $prestasi->count()), 4);
    }

    /**
     * Kategori dari posisi skor terhadap ambang (bukan peluang absolut).
     * Tanpa ambang: dari keketatan, tidak pernah Aman.
     */
    private function kategori(float $skorTotal, ?array $ambang, float $keketatan): string
    {
        if ($ambang) {
            $selisih = $skorTotal - $ambang['rata_rata_lolos'];

            return $selisih >= self::SELISIH_AMAN ? 'Aman'
                : ($selisih >= self::SELISIH_KOMPETITIF ? 'Kompetitif' : 'Berisiko');
        }

        return $keketatan >= self::KEKETATAN_KOMPETITIF ? 'Kompetitif' : 'Berisiko';
    }
    /**
     * @return array{0: array{rata_rata_lolos: float, min_lolos: float, jumlah_sampel_alumni: int}|null, 1: string}
     */
    private function cariAmbang(?ProgramStudi $prodi, array $pilihan): array
    {
        if ($prodi) {
            $baris = SnbpProdiTahun::where('program_studi_id', $prodi->id)
                ->whereNotNull('rata_rata_lolos')
                ->orderByDesc('tahun')
                ->first();

            if ($baris) {
                return [[
                    'rata_rata_lolos' => (float) $baris->rata_rata_lolos,
                    'min_lolos' => (float) $baris->min_lolos,
                    'jumlah_sampel_alumni' => (int) $baris->jumlah_sampel_alumni,
                ], $baris->sumber_ambang];
            }

            // Fallback: rata-rata ambang prodi se-klaster, lalu se-PT.
            foreach ([
                ['klaster_id' => $prodi->klaster_id, 'sumber' => 'fallback_klaster'],
                ['perguruan_tinggi_id' => $prodi->perguruan_tinggi_id, 'sumber' => 'fallback_pt'],
            ] as $fb) {
                if (empty($fb['klaster_id'] ?? $fb['perguruan_tinggi_id'] ?? null)) {
                    continue;
                }

                $query = SnbpProdiTahun::whereNotNull('rata_rata_lolos')
                    ->join('program_studi', 'snbp_prodi_tahun.program_studi_id', '=', 'program_studi.id');

                if (isset($fb['klaster_id'])) {
                    $query->where('program_studi.klaster_id', $fb['klaster_id']);
                } else {
                    $query->where('program_studi.perguruan_tinggi_id', $fb['perguruan_tinggi_id']);
                }

                $rata = $query->avg('rata_rata_lolos');
                $min = $query->min('min_lolos');

                if ($rata !== null) {
                    return [[
                        'rata_rata_lolos' => round((float) $rata, 2),
                        'min_lolos' => round((float) $min, 2),
                        'jumlah_sampel_alumni' => 0,
                    ], $fb['sumber']];
                }
            }
        }

        // Prodi "Lainnya": cari alumni lewat teks (PT + nama prodi).
        if (! empty($pilihan['program_studi_nama_bebas'])) {
            $nama = preg_replace('/^(S1|D3|D4|S2|S3)\s+/i', '', trim($pilihan['program_studi_nama_bebas']));

            $siswaIds = StudyTracer::where('perguruan_tinggi_id', $pilihan['perguruan_tinggi_id'])
                ->where('jalur_masuk', 'SNBP')
                ->where('status_penerimaan', 'diterima')
                ->whereRaw('UPPER(TRIM(program_studi)) = ?', [mb_strtoupper($nama)])
                ->pluck('siswa_id');

            if ($siswaIds->isNotEmpty()) {
                $nilai = NilaiRapor::whereIn('siswa_id', $siswaIds)
                    ->whereBetween('semester', [1, 5])
                    ->selectRaw('siswa_id, AVG(nilai_akhir) as rata')
                    ->groupBy('siswa_id')
                    ->pluck('rata');

                if ($nilai->isNotEmpty()) {
                    $n = $nilai->count();

                    return [[
                        'rata_rata_lolos' => round((float) $nilai->avg(), 2),
                        'min_lolos' => round((float) $nilai->min(), 2),
                        'jumlah_sampel_alumni' => $n,
                    ], $n >= 5 ? 'tracer' : 'tracer_sampel_kecil'];
                }
            }
        }

        return [null, 'tanpa_ambang'];
    }
}