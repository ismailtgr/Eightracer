<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HasilEligibilitas;
use App\Models\PeriodeEligibilitas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanEligibilitasController extends Controller
{
    /**
     * Sanitasi sel teks CSV untuk mencegah kerentanan CSV / Excel Formula Injection.
     * Karakter formula awal (=, +, -, @) di-escape dengan tanda petik tunggal (').
     */
    private function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $periodeAktif = PeriodeEligibilitas::where('is_active', true)->first();

        $query = HasilEligibilitas::with([
            'siswa.riwayatKelas' => fn ($q) => $q->orderByDesc('tanggal_mulai')->orderByDesc('id'),
            'siswa.riwayatKelas.kelas',
            'periode',
            'detailSkorEligibilitas',
        ]);

        if ($request->filled('periode_id')) {
            $query->where('periode_id', $request->query('periode_id'));
        } elseif ($periodeAktif) {
            $query->where('periode_id', $periodeAktif->id);
        }

        if ($request->filled('status')) {
            $query->where('status_eligible', $request->query('status'));
        }

        if ($request->filled('kelas')) {
            $kelas = $request->query('kelas');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($kelas) {
                $q->where('nama_kelas', 'like', '%' . $kelas . '%');
            });
        }

        if ($request->filled('jurusan')) {
            $jurusan = $request->query('jurusan');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($jurusan) {
                $q->where('nama_kelas', 'like', '%' . $jurusan . '%');
            });
        }

        if ($request->filled('jurusan_id')) {
            $jurusanId = $request->query('jurusan_id');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($jurusanId) {
                if (is_numeric($jurusanId)) {
                    $q->where('id', $jurusanId);
                } else {
                    $q->where('nama_kelas', 'like', '%' . $jurusanId . '%');
                }
            });
        }

        $data = $query->orderBy('peringkat', 'asc')
            ->orderByDesc('total_skor_akhir')
            ->get();

        $filename = 'laporan-eligibilitas-' . date('YmdHis') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($data) {
            $output = fopen('php://output', 'w');
            fputs($output, "\xEF\xBB\xBF");

            fputcsv($output, [
                'Peringkat',
                'NISN',
                'NIS',
                'Nama Lengkap',
                'Kelas',
                'Skor Rapor',
                'Skor TKA',
                'Skor Prestasi',
                'Skor Presensi',
                'Skor Karakter',
                'Skor Organisasi',
                'Total Skor Akhir',
                'Status Eligibilitas',
            ], ';');

            foreach ($data as $item) {
                $siswa = $item->siswa;
                $detail = $item->detailSkorEligibilitas;
                $kelas = null;

                if ($siswa && $siswa->riwayatKelas->isNotEmpty()) {
                    $riwayat = $siswa->riwayatKelas->first();
                    $kelas = $riwayat->kelas ? $riwayat->kelas->nama_kelas : null;
                }

                fputcsv($output, [
                    $item->peringkat,
                    $this->sanitizeCsvCell($siswa ? $siswa->nisn : ''),
                    $this->sanitizeCsvCell($siswa ? $siswa->nis : ''),
                    $this->sanitizeCsvCell($siswa ? $siswa->nama_lengkap : ''),
                    $this->sanitizeCsvCell($kelas ?? ''),
                    $detail ? $detail->skor_raw_rapor : '',
                    $detail ? $detail->skor_raw_tka : '',
                    $detail ? $detail->skor_raw_prestasi : '',
                    $detail ? $detail->skor_raw_presensi : '',
                    $detail ? $detail->skor_raw_karakter : '',
                    $detail ? $detail->skor_raw_organisasi : '',
                    $item->total_skor_akhir,
                    $item->status_eligible,
                ], ';');
            }

            fclose($output);
        }, 200, $headers);
    }

    public function exportPdf(Request $request): JsonResponse
    {
        $periodeAktif = PeriodeEligibilitas::where('is_active', true)->first();

        $query = HasilEligibilitas::with([
            'siswa.riwayatKelas' => fn ($q) => $q->orderByDesc('tanggal_mulai')->orderByDesc('id'),
            'siswa.riwayatKelas.kelas',
            'periode',
            'detailSkorEligibilitas',
        ]);

        if ($request->filled('periode_id')) {
            $query->where('periode_id', $request->query('periode_id'));
        } elseif ($periodeAktif) {
            $query->where('periode_id', $periodeAktif->id);
        }

        if ($request->filled('status')) {
            $query->where('status_eligible', $request->query('status'));
        }

        if ($request->filled('kelas')) {
            $kelas = $request->query('kelas');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($kelas) {
                $q->where('nama_kelas', 'like', '%' . $kelas . '%');
            });
        }

        if ($request->filled('jurusan')) {
            $jurusan = $request->query('jurusan');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($jurusan) {
                $q->where('nama_kelas', 'like', '%' . $jurusan . '%');
            });
        }

        if ($request->filled('jurusan_id')) {
            $jurusanId = $request->query('jurusan_id');
            $query->whereHas('siswa.riwayatKelas.kelas', function ($q) use ($jurusanId) {
                if (is_numeric($jurusanId)) {
                    $q->where('id', $jurusanId);
                } else {
                    $q->where('nama_kelas', 'like', '%' . $jurusanId . '%');
                }
            });
        }

        $data = $query->orderBy('peringkat', 'asc')
            ->orderByDesc('total_skor_akhir')
            ->get();

        $formattedData = $data->map(function ($item) {
            $siswa = $item->siswa;
            $detail = $item->detailSkorEligibilitas;
            $kelas = null;

            if ($siswa && $siswa->riwayatKelas->isNotEmpty()) {
                $riwayat = $siswa->riwayatKelas->first();
                $kelas = $riwayat->kelas ? $riwayat->kelas->nama_kelas : null;
            }

            return [
                'peringkat' => $item->peringkat,
                'total_skor_akhir' => (float) $item->total_skor_akhir,
                'status_eligible' => $item->status_eligible,
                'siswa' => [
                    'id' => $siswa ? $siswa->id : null,
                    'nisn' => $siswa ? $siswa->nisn : null,
                    'nis' => $siswa ? $siswa->nis : null,
                    'nama_lengkap' => $siswa ? $siswa->nama_lengkap : null,
                    'kelas' => $kelas,
                ],
                'rincian_skor' => [
                    'rapor' => $detail ? (float) $detail->skor_raw_rapor : 0,
                    'tka' => $detail ? (float) $detail->skor_raw_tka : 0,
                    'prestasi' => $detail ? (float) $detail->skor_raw_prestasi : 0,
                    'presensi' => $detail ? (float) $detail->skor_raw_presensi : 0,
                    'karakter' => $detail ? (float) $detail->skor_raw_karakter : 0,
                    'organisasi' => $detail ? (float) $detail->skor_raw_organisasi : 0,
                ],
            ];
        });

        $periodeInfo = $periodeAktif;
        if ($request->filled('periode_id')) {
            $periodeInfo = PeriodeEligibilitas::find($request->query('periode_id')) ?? $periodeAktif;
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data laporan eligibilitas untuk dokumen PDF berhasil diambil.',
            'data' => [
                'metadata' => [
                    'judul' => 'Laporan Hasil Pemeringkatan Eligibilitas Siswa',
                    'tahun_ajaran' => $periodeInfo ? $periodeInfo->tahun_ajaran : null,
                    'kuota_siswa' => $periodeInfo ? $periodeInfo->kuota_siswa : null,
                    'tanggal_unduh' => date('Y-m-d H:i:s'),
                    'total_siswa' => $data->count(),
                ],
                'daftar_peringkat' => $formattedData,
            ],
        ], 200);
    }
}
