<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\RekapPresensi;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportExcelController extends Controller
{
    public function importExcel(Request $request): JsonResponse
    {
        @set_time_limit(300);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
        ]);

        $file = $request->file('file');
        $realPath = $file->getRealPath();

        try {
            $spreadsheet = IOFactory::load($realPath);
            $worksheet = $spreadsheet->getActiveSheet();
            $rows = $worksheet->toArray(null, true, true, true);
        } catch (\Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membaca berkas: ' . $e->getMessage(),
            ], 422);
        }

        if (empty($rows) || count($rows) < 2) {
            return response()->json([
                'status' => 'error',
                'message' => 'Berkas Excel/CSV tidak memiliki baris data.',
            ], 422);
        }

        $headerRow = array_shift($rows);
        $headerMap = [];
        foreach ($headerRow as $col => $name) {
            if ($name !== null) {
                $cleanName = strtolower(trim(preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $name)));
                $headerMap[$cleanName] = $col;
            }
        }

        // Validasi keberadaan kolom wajib
        $nisnCol = $headerMap['nisn'] ?? null;
        $namaCol = $headerMap['nama'] ?? ($headerMap['nama_lengkap'] ?? null);

        if (! $nisnCol || ! $namaCol) {
            return response()->json([
                'status' => 'error',
                'message' => 'Format berkas tidak sesuai. Kolom wajib: "nisn" dan "nama" (atau "nama_lengkap").',
            ], 422);
        }

        // Hitung tahun ajaran aktif berbasis kalender pendidikan Indonesia (Jul-Des: Y/Y+1, Jan-Jun: Y-1/Y)
        $bulanSekarang = (int) date('n');
        $tahunSekarang = (int) date('Y');
        $tahunAjaranAktif = $bulanSekarang >= 7
            ? "{$tahunSekarang}/" . ($tahunSekarang + 1)
            : ($tahunSekarang - 1) . "/{$tahunSekarang}";

        // Optimasi: Pre-fetch mapel umum di luar loop
        $mapelUmum = null;
        if (isset($headerMap['nilai_rapor'])) {
            $mapelUmum = MataPelajaran::firstOrCreate(
                ['nama_mapel' => 'Rata-rata Rapor'],
                ['jenis_mapel' => 'U', 'kelompok' => 'Umum', 'tersedia_sebagai_pilihan' => false]
            );
        }

        $successCount = 0;
        $failedRows = [];

        foreach ($rows as $index => $row) {
            // Baris 1 adalah header, sehingga baris data pertama ($index = 0) adalah baris ke-2 di Excel
            $rowNum = $index + 2;

            $nisn = trim((string) ($row[$nisnCol] ?? ''));
            $nama = trim((string) ($row[$namaCol] ?? ''));

            if (empty($nisn) || empty($nama)) {
                $failedRows[] = [
                    'baris' => $rowNum,
                    'alasan' => 'Kolom NISN atau Nama Lengkap kosong.',
                ];
                continue;
            }

            try {
                DB::transaction(function () use (
                    $row,
                    $headerMap,
                    $nisn,
                    $nama,
                    $tahunAjaranAktif,
                    $mapelUmum
                ) {
                    $nis = isset($headerMap['nis']) ? trim((string) ($row[$headerMap['nis']] ?? '')) : '';
                    $jkCol = $headerMap['jenis_kelamin'] ?? ($headerMap['jk'] ?? null);
                    $jk = $jkCol ? strtoupper(trim((string) ($row[$jkCol] ?? ''))) : 'L';
                    $jk = in_array($jk, ['L', 'P'], true) ? $jk : 'L';

                    $kelasCol = $headerMap['kelas'] ?? ($headerMap['nama_kelas'] ?? null);
                    $kelasNama = $kelasCol ? trim((string) ($row[$kelasCol] ?? '')) : '';

                    // Tangani format nilai TKA desimal titik maupun koma (misal: 88,5 -> 88.5)
                    $rawTka = isset($headerMap['nilai_tka'])
                        ? str_replace(',', '.', trim((string) ($row[$headerMap['nilai_tka']] ?? '')))
                        : null;
                    $nilaiTka = ($rawTka !== null && $rawTka !== '' && is_numeric($rawTka))
                        ? (float) $rawTka
                        : null;

                    // Pastikan user tidak duplikat jika siswa sudah terdaftar sebelumnya
                    $existingSiswa = Siswa::where('nisn', $nisn)->first();
                    if ($existingSiswa && $existingSiswa->user) {
                        $user = $existingSiswa->user;
                    } else {
                        // Password awal unik per siswa berbasis NISN (bukan statis 'password123')
                        $user = User::firstOrCreate(
                            ['username' => $nisn],
                            [
                                'password' => Hash::make($nisn),
                                'role' => 'siswa',
                            ]
                        );
                    }

                    $siswa = Siswa::updateOrCreate(
                        ['nisn' => $nisn],
                        [
                            'user_id' => $user->id,
                            'nis' => ! empty($nis) ? $nis : null,
                            'nama_lengkap' => $nama,
                            'jenis_kelamin' => $jk,
                            'nilai_tka' => $nilaiTka,
                        ]
                    );

                    // Dukung kolom opsional 'semester' (1-6), default 5 bila tidak disertakan
                    $semester = 5;
                    if (isset($headerMap['semester'])) {
                        $rawSem = trim((string) ($row[$headerMap['semester']] ?? ''));
                        if (is_numeric($rawSem)) {
                            $semInt = (int) $rawSem;
                            if ($semInt >= 1 && $semInt <= 6) {
                                $semester = $semInt;
                            }
                        }
                    }

                    if (! empty($kelasNama)) {
                        $tingkat = 12;
                        if (preg_match('/(10|11|12|X|XI|XII)/i', $kelasNama, $m)) {
                            $u = strtoupper($m[1]);
                            $tingkat = ($u === '10' || $u === 'X') ? 10 : (($u === '11' || $u === 'XI') ? 11 : 12);
                        }
                        $kelas = Kelas::firstOrCreate(
                            ['nama_kelas' => $kelasNama],
                            ['tingkat' => $tingkat, 'tahun_ajaran' => $tahunAjaranAktif]
                        );
                        RiwayatKelas::updateOrCreate(
                            ['siswa_id' => $siswa->id, 'kelas_id' => $kelas->id],
                            ['tanggal_mulai' => now()->toDateString(), 'keterangan' => 'Impor massal ' . $tahunAjaranAktif]
                        );
                    }

                    if ($mapelUmum && isset($headerMap['nilai_rapor'])) {
                        $rawRapor = str_replace(',', '.', trim((string) ($row[$headerMap['nilai_rapor']] ?? '')));
                        if ($rawRapor !== '' && is_numeric($rawRapor)) {
                            NilaiRapor::updateOrCreate(
                                [
                                    'siswa_id' => $siswa->id,
                                    'mata_pelajaran_id' => $mapelUmum->id,
                                    'semester' => $semester,
                                ],
                                ['nilai_akhir' => (float) $rawRapor]
                            );
                        }
                    }

                    if (isset($headerMap['kehadiran'])) {
                        $rawKehadiran = trim(str_replace(['%', ' '], '', (string) ($row[$headerMap['kehadiran']] ?? '')));
                        $rawKehadiran = str_replace(',', '.', $rawKehadiran);

                        if ($rawKehadiran !== '' && is_numeric($rawKehadiran)) {
                            $persen = (float) $rawKehadiran;
                            // Jika format desimal pecahan Excel (misal 0.95 untuk 95%)
                            if ($persen > 0 && $persen <= 1.0) {
                                $persen *= 100;
                            }
                            $persen = $persen > 100 ? 100 : ($persen < 0 ? 0 : $persen);

                            RekapPresensi::updateOrCreate(
                                [
                                    'siswa_id' => $siswa->id,
                                    'semester' => $semester,
                                ],
                                [
                                    'persentase_kehadiran' => $persen,
                                    'jumlah_hadir' => (int) round(($persen / 100) * 100),
                                    'jumlah_sakit' => 0,
                                    'jumlah_izin' => 0,
                                    'jumlah_alpa' => 0,
                                ]
                            );
                        }
                    }
                });

                $successCount++;
            } catch (\Throwable $e) {
                $failedRows[] = [
                    'baris' => $rowNum,
                    'nisn' => $nisn,
                    'alasan' => $e->getMessage(),
                ];
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Proses impor data siswa dan akademik selesai.',
            'data' => [
                'total_baris_diproses' => count($rows),
                'berhasil' => $successCount,
                'gagal' => count($failedRows),
                'rincian_gagal' => $failedRows,
            ],
        ], 200);
    }
}
