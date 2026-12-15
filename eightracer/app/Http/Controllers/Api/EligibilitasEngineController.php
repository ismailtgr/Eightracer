<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DetailSkorEligibilitas;
use App\Models\HasilEligibilitas;
use App\Models\PeriodeEligibilitas;
use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class EligibilitasEngineController extends Controller
{
    private const DEFAULT_BOBOT = [
        'bobot_rapor' => 40.0,
        'bobot_tka' => 20.0,
        'bobot_prestasi' => 15.0,
        'bobot_presensi' => 10.0,
        'bobot_karakter' => 10.0,
        'bobot_organisasi' => 5.0,
    ];

    public function kalkulasiOtomatis(Request $request): JsonResponse
    {
        $lock = Cache::lock('kalkulasi_eligibilitas_lock', 60);

        if (! $lock->get()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Proses kalkulasi eligibilitas sedang berjalan oleh pengguna lain. Silakan tunggu.',
            ], 429);
        }

        try {
            $periodeId = $request->input('periode_id');
            $rawPeriode = trim((string) ($request->input('tahun_ajaran') ?: $request->input('periode', '')));

            if ($periodeId) {
                $periode = PeriodeEligibilitas::find($periodeId);
            } elseif ($rawPeriode !== '') {
                $tahunAjaran = preg_match('/(\d{4}\/\d{4})/', $rawPeriode, $matches) ? $matches[1] : $rawPeriode;
                $defaultKuota = PeriodeEligibilitas::where('is_active', true)->value('kuota_siswa') ?? 14;
                $periode = PeriodeEligibilitas::firstOrCreate(
                    ['tahun_ajaran' => $tahunAjaran],
                    ['kuota_siswa' => $defaultKuota, 'is_active' => false]
                );
            } else {
                $periode = PeriodeEligibilitas::where('is_active', true)->first();
                if (! $periode) {
                    $periode = PeriodeEligibilitas::firstOrCreate(
                        ['tahun_ajaran' => '2025/2026'],
                        ['kuota_siswa' => 50, 'is_active' => true]
                    );
                }
            }

            if (! $periode) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Periode eligibilitas tidak ditemukan.',
                ], 404);
            }

            $bobot = Cache::get('konfigurasi_bobot_eligibilitas', self::DEFAULT_BOBOT);

            $rawRapor = (float) ($bobot['bobot_rapor'] ?? 40.0);
            $rawTka = (float) ($bobot['bobot_tka'] ?? 20.0);
            $rawPrestasi = (float) ($bobot['bobot_prestasi'] ?? 15.0);
            $rawPresensi = (float) ($bobot['bobot_presensi'] ?? 10.0);
            $rawKarakter = (float) ($bobot['bobot_karakter'] ?? 10.0);
            $rawOrganisasi = (float) ($bobot['bobot_organisasi'] ?? 5.0);

            // Pengaman skala bobot: jika tersimpan dalam skala 1.0 (desimal), jangan dibagi 100 lagi
            $totalBobotRaw = $rawRapor + $rawTka + $rawPrestasi + $rawPresensi + $rawKarakter + $rawOrganisasi;
            $pembagiBobot = ($totalBobotRaw > 0.0 && $totalBobotRaw <= 1.01) ? 1.0 : 100.0;

            $wRapor = $rawRapor / $pembagiBobot;
            $wTka = $rawTka / $pembagiBobot;
            $wPrestasi = $rawPrestasi / $pembagiBobot;
            $wPresensi = $rawPresensi / $pembagiBobot;
            $wKarakter = $rawKarakter / $pembagiBobot;
            $wOrganisasi = $rawOrganisasi / $pembagiBobot;

            $siswaQuery = Siswa::with([
                'nilaiRapor',
                'prestasiMurid',
                'rekapPresensi',
                'catatanKarakter',
                'riwayatOrganisasi',
            ]);

            // Filter tingkat kelas spesifik jika dikirim oleh request
            if ($request->filled('tingkat')) {
                $tingkat = (int) $request->input('tingkat');
                $siswaQuery->whereHas('riwayatKelas.kelas', function ($q) use ($tingkat) {
                    $q->where('tingkat', $tingkat);
                });
            } elseif ($request->filled('kelas_id')) {
                $kelasId = $request->input('kelas_id');
                $siswaQuery->whereHas('riwayatKelas', function ($q) use ($kelasId) {
                    $q->where('kelas_id', $kelasId);
                });
            } elseif (! $request->boolean('semua_tingkat')) {
                // Secara default sistem memprioritaskan siswa tingkat 12 (calon SNBP) jika riwayat kelas 12 tersedia
                $hasKelas12 = Siswa::whereHas('riwayatKelas.kelas', function ($q) {
                    $q->where('tingkat', 12);
                })->exists();

                if ($hasKelas12) {
                    $siswaQuery->whereHas('riwayatKelas.kelas', function ($q) {
                        $q->where('tingkat', 12);
                    });
                }
            }

            $siswaList = $siswaQuery->get();

            if ($siswaList->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ada data siswa untuk dikalkulasi.',
                ], 404);
            }

            $kalkulasiData = [];

            foreach ($siswaList as $siswa) {
                $skorRawRapor = $siswa->nilaiRapor->isNotEmpty()
                    ? (float) $siswa->nilaiRapor->avg('nilai_akhir')
                    : 0.0;

                $skorRawTka = (float) ($siswa->nilai_tka ?? 0.0);

                // Hanya hitung prestasi yang berstatus 'diverifikasi'
                $skorRawPrestasi = 0.0;
                $prestasiVerified = $siswa->prestasiMurid->where('status_verifikasi', 'diverifikasi');
                if ($prestasiVerified->isNotEmpty()) {
                    $bobotTingkat = [
                        'internasional' => 100.0,
                        'nasional' => 90.0,
                        'provinsi' => 80.0,
                        'kabupaten' => 70.0,
                        'kota' => 70.0,
                        'sekolah' => 60.0,
                    ];

                    $skorTertinggiPrestasi = $prestasiVerified->max(function ($prestasi) use ($bobotTingkat) {
                        $tingkat = strtolower(trim((string) $prestasi->tingkat));
                        return $prestasi->bobot_persentase ? (float) $prestasi->bobot_persentase : ($bobotTingkat[$tingkat] ?? 60.0);
                    });

                    $bonusPrestasi = ($prestasiVerified->count() - 1) * 2.5;
                    $skorRawPrestasi = min(100.0, (float) $skorTertinggiPrestasi + $bonusPrestasi);
                }

                $skorRawPresensi = 0.0;
                if ($siswa->rekapPresensi->isNotEmpty()) {
                    $totalKehadiran = 0.0;
                    $count = 0;
                    foreach ($siswa->rekapPresensi as $presensi) {
                        if ($presensi->persentase_kehadiran !== null) {
                            $totalKehadiran += (float) $presensi->persentase_kehadiran;
                            $count++;
                        } else {
                            $hadir = (int) $presensi->jumlah_hadir;
                            $totalHari = $hadir + (int) $presensi->jumlah_sakit + (int) $presensi->jumlah_izin + (int) $presensi->jumlah_alpa;
                            if ($totalHari > 0) {
                                $totalKehadiran += ($hadir / $totalHari) * 100;
                                $count++;
                            }
                        }
                    }
                    $skorRawPresensi = $count > 0 ? ($totalKehadiran / $count) : 0.0;
                }

                // Skor karakter: bedakan nilai kuantitatif positif (misal 85-95) dari poin pelanggaran
                $skorPositifList = [];
                $poinPenalti = 0.0;
                foreach ($siswa->catatanKarakter as $ck) {
                    $poin = (float) ($ck->poin_disiplin ?? 0);
                    $jenis = strtolower(trim((string) ($ck->jenis_catatan ?? '')));
                    $isPelanggaran = $poin < 0 || (bool) preg_match('/(pelanggaran|sanksi|peringatan|terlambat|alpa|bolos|skorsing|kurang)/i', $jenis);

                    if ($isPelanggaran) {
                        $poinPenalti += abs($poin);
                    } elseif ($poin >= 50.0) {
                        $skorPositifList[] = min(100.0, $poin);
                    }
                }

                $basisKarakter = ! empty($skorPositifList)
                    ? (array_sum($skorPositifList) / count($skorPositifList))
                    : 100.0;
                $skorRawKarakter = max(0.0, min(100.0, $basisKarakter - $poinPenalti));

                // Skor organisasi: nilai jabatan tertinggi ditambah bonus keaktifan
                $skorRawOrganisasi = 0.0;
                if ($siswa->riwayatOrganisasi->isNotEmpty()) {
                    $skorTertinggiOrg = $siswa->riwayatOrganisasi->max(function ($org) {
                        $jabatan = strtolower(trim((string) $org->jabatan));
                        if (str_contains($jabatan, 'ketua')) {
                            return 95.0;
                        } elseif (str_contains($jabatan, 'wakil')) {
                            return 90.0;
                        } elseif (str_contains($jabatan, 'sekretaris') || str_contains($jabatan, 'bendahara')) {
                            return 85.0;
                        }
                        return (float) ($org->bobot_jabatan ?? 75.0);
                    });

                    $bonusOrg = ($siswa->riwayatOrganisasi->count() - 1) * 2.5;
                    $skorRawOrganisasi = min(100.0, (float) $skorTertinggiOrg + $bonusOrg);
                }

                $skorNormRapor = $skorRawRapor;
                $skorNormTka = $skorRawTka;
                $skorNormPrestasi = $skorRawPrestasi;
                $skorNormPresensi = $skorRawPresensi;
                $skorNormKarakter = $skorRawKarakter;
                $skorNormOrganisasi = $skorRawOrganisasi;

                $totalSkorAkhir = (
                    ($skorNormRapor * $wRapor) +
                    ($skorNormTka * $wTka) +
                    ($skorNormPrestasi * $wPrestasi) +
                    ($skorNormPresensi * $wPresensi) +
                    ($skorNormKarakter * $wKarakter) +
                    ($skorNormOrganisasi * $wOrganisasi)
                );

                $kalkulasiData[] = [
                    'siswa' => $siswa,
                    'skor_raw_rapor' => round($skorRawRapor, 4),
                    'skor_norm_rapor' => round($skorNormRapor, 4),
                    'skor_raw_tka' => round($skorRawTka, 4),
                    'skor_norm_tka' => round($skorNormTka, 4),
                    'skor_raw_prestasi' => round($skorRawPrestasi, 4),
                    'skor_norm_prestasi' => round($skorNormPrestasi, 4),
                    'skor_raw_presensi' => round($skorRawPresensi, 4),
                    'skor_norm_presensi' => round($skorNormPresensi, 4),
                    'skor_raw_karakter' => round($skorRawKarakter, 4),
                    'skor_norm_karakter' => round($skorNormKarakter, 4),
                    'skor_raw_organisasi' => round($skorRawOrganisasi, 4),
                    'skor_norm_organisasi' => round($skorNormOrganisasi, 4),
                    'total_skor_akhir' => round($totalSkorAkhir, 4),
                ];
            }

            usort($kalkulasiData, function ($a, $b) {
                $cmp = $b['total_skor_akhir'] <=> $a['total_skor_akhir'];
                if ($cmp !== 0) {
                    return $cmp;
                }
                $cmpRapor = $b['skor_raw_rapor'] <=> $a['skor_raw_rapor'];
                if ($cmpRapor !== 0) {
                    return $cmpRapor;
                }
                return $b['skor_raw_tka'] <=> $a['skor_raw_tka'];
            });

            $kuota40Persen = max(1, (int) ceil(count($kalkulasiData) * 0.4));
            $kuotaPeriode = (int) $periode->kuota_siswa;
            $kuota = ($kuotaPeriode > 0 && $kuotaPeriode < count($kalkulasiData))
                ? min($kuotaPeriode, $kuota40Persen)
                : $kuota40Persen;
            $now = Carbon::now();
            $hasilResponse = [];

            DB::transaction(function () use ($kalkulasiData, $periode, $kuota, $now, &$hasilResponse) {
                $rank = 1;
                foreach ($kalkulasiData as $item) {
                    $statusEligible = $rank <= $kuota ? 'Eligible' : 'Non-Eligible';

                    $hasil = HasilEligibilitas::updateOrCreate(
                        [
                            'siswa_id' => $item['siswa']->id,
                            'periode_id' => $periode->id,
                        ],
                        [
                            'total_skor_akhir' => $item['total_skor_akhir'],
                            'peringkat' => $rank,
                            'status_eligible' => $statusEligible,
                            'tanggal_kalkulasi' => $now,
                        ]
                    );

                    DetailSkorEligibilitas::updateOrCreate(
                        [
                            'hasil_id' => $hasil->id,
                        ],
                        [
                            'skor_raw_rapor' => $item['skor_raw_rapor'],
                            'skor_norm_rapor' => $item['skor_norm_rapor'],
                            'skor_raw_tka' => $item['skor_raw_tka'],
                            'skor_norm_tka' => $item['skor_norm_tka'],
                            'skor_raw_prestasi' => $item['skor_raw_prestasi'],
                            'skor_norm_prestasi' => $item['skor_norm_prestasi'],
                            'skor_raw_presensi' => $item['skor_raw_presensi'],
                            'skor_norm_presensi' => $item['skor_norm_presensi'],
                            'skor_raw_karakter' => $item['skor_raw_karakter'],
                            'skor_norm_karakter' => $item['skor_norm_karakter'],
                            'skor_raw_organisasi' => $item['skor_raw_organisasi'],
                            'skor_norm_organisasi' => $item['skor_norm_organisasi'],
                        ]
                    );

                    $hasilResponse[] = [
                        'peringkat' => $rank,
                        'siswa' => [
                            'id' => $item['siswa']->id,
                            'nama_lengkap' => $item['siswa']->nama_lengkap,
                            'nisn' => $item['siswa']->nisn,
                        ],
                        'total_skor_akhir' => $item['total_skor_akhir'],
                        'status_eligible' => $statusEligible,
                        'detail_skor' => [
                            'rapor' => $item['skor_norm_rapor'],
                            'tka' => $item['skor_norm_tka'],
                            'prestasi' => $item['skor_norm_prestasi'],
                            'presensi' => $item['skor_norm_presensi'],
                            'karakter' => $item['skor_norm_karakter'],
                            'organisasi' => $item['skor_norm_organisasi'],
                        ],
                    ];

                    $rank++;
                }
            });

            return response()->json([
                'status' => 'success',
                'message' => 'Kalkulasi otomatis ranking eligibilitas berhasil dijalankan.',
                'periode' => [
                    'id' => $periode->id,
                    'tahun_ajaran' => $periode->tahun_ajaran,
                    'kuota_siswa' => $periode->kuota_siswa,
                ],
                'total_siswa_dikalkulasi' => count($hasilResponse),
                'data' => $hasilResponse,
            ], 200);
        } finally {
            $lock->release();
        }
    }
}
