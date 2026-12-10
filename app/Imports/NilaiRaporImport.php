<?php

namespace App\Imports;

use App\Models\Siswa;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Services\RekomendasiMapelService;
use Database\Seeders\MataPelajaranSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class NilaiRaporImport implements ToCollection, WithHeadingRow, WithMultipleSheets
{
    public array $errors        = [];
    public int   $successCount  = 0;
    public int   $skippedCount  = 0;

    public function sheets(): array
    {
        return [0 => $this];
    }

    /**
     * Pemetaan alias kolom Excel ke nama/kata kunci mata pelajaran di database.
     */
    private const MAPEL_ALIASES = [
        'matematika' => [
            'nilai_mat', 'mat', 'matematika', 'nilai_matematika', 'mtk', 'nilai_mtk',
            'matematika_wajib', 'nilai_matematika_wajib', 'mat_wajib'
        ],
        'bahasa indonesia' => [
            'nilai_ind', 'ind', 'bahasa_indonesia', 'b_indonesia', 'b_indo', 'bind',
            'nilai_bahasa_indonesia', 'nilai_b_indonesia', 'nilai_bind', 'bhs_indonesia'
        ],
        'bahasa inggris' => [
            'nilai_ing', 'ing', 'bahasa_inggris', 'b_inggris', 'b_ing', 'bing',
            'nilai_bahasa_inggris', 'nilai_b_inggris', 'nilai_bing', 'bhs_inggris'
        ],
        'fisika' => [
            'nilai_fis', 'fis', 'fisika', 'nilai_fisika'
        ],
        'kimia' => [
            'nilai_kim', 'kim', 'kimia', 'nilai_kimia'
        ],
        'biologi' => [
            'nilai_bio', 'bio', 'biologi', 'nilai_biologi'
        ],
        'ekonomi' => [
            'nilai_eko', 'eko', 'ekonomi', 'nilai_ekonomi'
        ],
        'geografi' => [
            'nilai_geo', 'geo', 'geografi', 'nilai_geografi'
        ],
        'sosiologi' => [
            'nilai_sos', 'sos', 'sosiologi', 'nilai_sosiologi'
        ],
        'sejarah' => [
            'nilai_sej', 'sej', 'sejarah', 'sejarah_indonesia', 'nilai_sejarah', 'sej_indo'
        ],
        'informatika' => [
            'nilai_inf', 'inf', 'informatika', 'tik', 'nilai_informatika', 'nilai_tik'
        ],
        'seni budaya' => [
            'nilai_sbd', 'sbd', 'seni_budaya', 'senbud', 'seni', 'nilai_seni_budaya', 'nilai_seni'
        ],
        'pendidikan jasmani' => [
            'nilai_pjok', 'pjok', 'pendidikan_jasmani', 'penjas', 'penjasorkes', 'olahraga',
            'nilai_pendidikan_jasmani', 'nilai_penjas', 'pjok_penjas'
        ],
        'pendidikan pancasila' => [
            'nilai_pkn', 'pkn', 'pendidikan_pancasila', 'ppkn', 'pancasila',
            'nilai_ppkn', 'nilai_pendidikan_pancasila', 'pendidikan_kewarganegaraan'
        ],
        'pendidikan agama' => [
            'nilai_pai', 'pai', 'pendidikan_agama', 'agama', 'pendidikan_agama_dan_budi_pekerti',
            'nilai_agama', 'nilai_pendidikan_agama', 'budi_pekerti'
        ],
        'matematika tingkat lanjut' => [
            'nilai_mat_tl', 'mat_tl', 'matematika_tingkat_lanjut', 'matematika_tl', 'mtk_tl',
            'nilai_matematika_tingkat_lanjut', 'nilai_mtk_tl'
        ],
        'bahasa jepang' => [
            'nilai_jep', 'jep', 'bahasa_jepang', 'b_jepang', 'jepang', 'nilai_bahasa_jepang'
        ],
        'bahasa inggris tingkat lanjut' => [
            'nilai_ing_tl', 'ing_tl', 'bahasa_inggris_tingkat_lanjut', 'b_inggris_tl',
            'bing_tl', 'nilai_bahasa_inggris_tingkat_lanjut'
        ],
        'bahasa indonesia tingkat lanjut' => [
            'nilai_ind_tl', 'ind_tl', 'bahasa_indonesia_tingkat_lanjut', 'b_indonesia_tl',
            'bind_tl', 'nilai_bahasa_indonesia_tingkat_lanjut'
        ],
    ];

    public function collection(Collection $rows): void
    {
        // Pastikan tabel mata pelajaran terisi master data
        if (MataPelajaran::count() === 0) {
            (new MataPelajaranSeeder())->run();
        }

        $semuaMapel = MataPelajaran::all();
        $rekomendasiService = new RekomendasiMapelService();
        $tahunAjaran = date('Y') . '/' . ((int) date('Y') + 1);

        foreach ($rows as $index => $rawRow) {
            $norm = $this->normalisasiBaris($rawRow);
            if (empty($norm)) {
                $this->skippedCount++;
                continue;
            }

            $nisn = $this->ambilNisn($norm);
            $nama = $this->ambilNama($norm);

            if ($nisn === '' && $nama === '') {
                $this->skippedCount++;
                continue;
            }

            $semester = $this->ambilSemester($norm);

            try {
                $imported = DB::transaction(function () use ($norm, $nisn, $nama, $semester, $semuaMapel) {
                    $siswa = null;

                    // 1. Cari berdasarkan NISN / NIS
                    if ($nisn !== '') {
                        $nisnClean = ltrim($nisn, '0');
                        $nisnPadded = str_pad($nisnClean, 10, '0', STR_PAD_LEFT);

                        $siswa = Siswa::whereIn('nisn', [$nisn, $nisnPadded, $nisnClean])
                            ->orWhereIn('nis', [$nisn, $nisnPadded, $nisnClean])
                            ->first();
                    }

                    // 2. Fallback cari berdasarkan nama lengkap
                    if (!$siswa && $nama !== '') {
                        $namaClean = strtolower(trim($nama));
                        $siswa = Siswa::whereRaw('LOWER(TRIM(nama_lengkap)) = ?', [$namaClean])->first();

                        if (!$siswa) {
                            $siswa = Siswa::whereRaw('LOWER(TRIM(nama_lengkap)) LIKE ?', ["%{$namaClean}%"])->first();
                        }
                    }

                    if (!$siswa) {
                        $info = $nisn !== '' ? "NISN: '{$nisn}'" : "Nama: '{$nama}'";
                        throw new \RuntimeException("Siswa ({$info}) tidak ditemukan di sistem. Pastikan biodata siswa telah diimpor terlebih dahulu.");
                    }

                    $jumlahDisimpan = 0;

                    // Simpan nilai untuk setiap mata pelajaran yang terdeteksi
                    foreach (self::MAPEL_ALIASES as $namaMapelDb => $aliases) {
                        $nilaiRaw = null;
                        foreach ($aliases as $alias) {
                            if (array_key_exists($alias, $norm)) {
                                $nilaiRaw = $norm[$alias];
                                break;
                            }
                        }

                        // Jika belum ketemu dari alias, cari yang mengandung substring
                        if ($nilaiRaw === null) {
                            foreach ($norm as $colKey => $colVal) {
                                if (str_starts_with($colKey, 'nilai_') && str_contains($colKey, str_replace(' ', '_', $namaMapelDb))) {
                                    $nilaiRaw = $colVal;
                                    break;
                                }
                            }
                        }

                        if ($nilaiRaw === null || trim((string) $nilaiRaw) === '') {
                            continue;
                        }

                        $nilai = $this->toFloat($nilaiRaw);
                        if ($nilai === null) {
                            continue;
                        }

                        // Cari model MataPelajaran yang sesuai
                        $mapel = $semuaMapel->first(
                            fn ($m) => str_contains(strtolower($m->nama_mapel), $namaMapelDb) ||
                                       str_contains($namaMapelDb, strtolower($m->nama_mapel))
                        );

                        if (!$mapel) {
                            continue;
                        }

                        NilaiRapor::updateOrCreate(
                            [
                                'siswa_id'          => $siswa->id,
                                'mata_pelajaran_id' => $mapel->id,
                                'semester'          => $semester,
                            ],
                            ['nilai_akhir' => $nilai]
                        );

                        $jumlahDisimpan++;
                    }

                    if ($jumlahDisimpan === 0) {
                        $kolomTerbaca = implode(', ', array_keys($norm));
                        throw new \RuntimeException(
                            "Tidak ada kolom nilai mata pelajaran yang terdeteksi pada baris ini (Kolom terbaca: {$kolomTerbaca})."
                        );
                    }

                    return $jumlahDisimpan;
                });

                $this->successCount++;

            } catch (\Throwable $e) {
                $this->errors[] = [
                    'baris' => $index + 2,
                    'nisn'  => $nisn ?: '-',
                    'nama'  => $nama ?: '-',
                    'pesan' => $e->getMessage(),
                ];
            }
        }

        if ($this->successCount > 0) {
            try {
                $rekomendasiService->generateUntukSemuaSiswa($tahunAjaran, true);
            } catch (\Throwable) {
                // Jangan batalkan import jika rekomendasi engine gagal sementara
            }
        }
    }

    private function normalisasiBaris($row): array
    {
        $arr  = $row instanceof Collection ? $row->all() : (array) $row;
        $norm = [];
        foreach ($arr as $colKey => $val) {
            if ($val === null || trim((string) $val) === '') {
                continue;
            }
            $cleanKey = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $colKey)), '_');
            if ($cleanKey !== '' && !array_key_exists($cleanKey, $norm)) {
                $norm[$cleanKey] = $val;
            }
        }
        return $norm;
    }

    private function ambilNisn(array $norm): string
    {
        $keys = ['nisn', 'nis', 'no_induk', 'nomor_induk', 'nisn_siswa', 'nis_nisn', 'nis_siswa'];
        foreach ($keys as $k) {
            if (isset($norm[$k])) {
                $val = $norm[$k];
                if (is_numeric($val) && str_contains((string) $val, 'E')) {
                    $val = number_format((float) $val, 0, '', '');
                } elseif (is_float($val) && floor($val) == $val) {
                    $val = (int) $val;
                }
                return trim((string) $val);
            }
        }
        return '';
    }

    private function ambilNama(array $norm): string
    {
        $keys = ['nama_lengkap', 'nama', 'nama_siswa', 'nama_murid', 'nama_peserta_didik'];
        foreach ($keys as $k) {
            if (isset($norm[$k])) {
                return trim((string) $norm[$k]);
            }
        }
        return '';
    }

    private function ambilSemester(array $norm): int
    {
        $keys = ['semester', 'smt', 'sem', 'tingkat_semester', 'smt_ke'];
        foreach ($keys as $k) {
            if (isset($norm[$k]) && is_numeric($norm[$k])) {
                $val = (int) $norm[$k];
                return $val >= 1 && $val <= 6 ? $val : 1;
            }
        }
        return 1;
    }

    private function toFloat($nilai): ?float
    {
        $v = trim((string) ($nilai ?? ''));
        // Ganti koma desimal menjadi titik
        $v = str_replace(',', '.', $v);
        return $v === '' || !is_numeric($v) ? null : (float) $v;
    }
}
