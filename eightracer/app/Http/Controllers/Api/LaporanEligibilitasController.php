<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HasilEligibilitas;
use App\Models\PeriodeEligibilitas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    /**
     * Resolusi periode dari parameter periode_id / tahun_ajaran / periode (atau fallback ke periode aktif).
     *
     * @return array{periode: ?PeriodeEligibilitas, empty: bool}
     */
    private function resolvePeriodeForReport(Request $request, ?PeriodeEligibilitas $periodeAktif): array
    {
        if ($request->filled('periode_id')) {
            return [
                'periode' => PeriodeEligibilitas::find($request->query('periode_id')),
                'empty' => false,
                'periode_id' => $request->query('periode_id'),
            ];
        }

        if ($request->filled('periode') || $request->filled('tahun_ajaran')) {
            $rawPeriode = trim((string) ($request->query('tahun_ajaran') ?: $request->query('periode')));
            $tahunAjaran = preg_match('/(\d{4}\/\d{4})/', $rawPeriode, $matches) ? $matches[1] : $rawPeriode;

            $periodeDipilih = PeriodeEligibilitas::where('tahun_ajaran', $rawPeriode)
                ->orWhere('tahun_ajaran', $tahunAjaran)
                ->first();

            return [
                'periode' => $periodeDipilih,
                'empty' => $periodeDipilih === null,
                'periode_id' => $periodeDipilih?->id,
            ];
        }

        return [
            'periode' => $periodeAktif,
            'empty' => false,
            'periode_id' => $periodeAktif?->id,
        ];
    }

    public function exportExcel(Request $request): StreamedResponse
    {
        $periodeAktif = PeriodeEligibilitas::where('is_active', true)->first();
        $resolvedPeriode = $this->resolvePeriodeForReport($request, $periodeAktif);

        $query = HasilEligibilitas::with([
            'siswa.riwayatKelas' => fn ($q) => $q->orderByDesc('tanggal_mulai')->orderByDesc('id'),
            'siswa.riwayatKelas.kelas',
            'periode',
            'detailSkorEligibilitas',
        ]);

        if ($resolvedPeriode['empty']) {
            $query->whereRaw('1 = 0');
        } elseif ($resolvedPeriode['periode_id']) {
            $query->where('periode_id', $resolvedPeriode['periode_id']);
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

    public function exportPdf(Request $request): JsonResponse|Response
    {
        $periodeAktif = PeriodeEligibilitas::where('is_active', true)->first();
        $resolvedPeriode = $this->resolvePeriodeForReport($request, $periodeAktif);

        $query = HasilEligibilitas::with([
            'siswa.riwayatKelas' => fn ($q) => $q->orderByDesc('tanggal_mulai')->orderByDesc('id'),
            'siswa.riwayatKelas.kelas',
            'periode',
            'detailSkorEligibilitas',
        ]);

        if ($resolvedPeriode['empty']) {
            $query->whereRaw('1 = 0');
        } elseif ($resolvedPeriode['periode_id']) {
            $query->where('periode_id', $resolvedPeriode['periode_id']);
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

        $periodeInfo = $resolvedPeriode['periode'];

        $metadata = [
            'judul' => 'Laporan Hasil Pemeringkatan Eligibilitas Siswa',
            'tahun_ajaran' => $periodeInfo ? $periodeInfo->tahun_ajaran : null,
            'kuota_siswa' => $periodeInfo ? $periodeInfo->kuota_siswa : null,
            'tanggal_unduh' => date('Y-m-d H:i:s'),
            'total_siswa' => $data->count(),
        ];

        $wantsBinaryPdf = strtolower((string) $request->query('format', '')) === 'pdf'
            || $request->boolean('download')
            || str_contains(strtolower((string) $request->header('Accept', '')), 'application/pdf');

        if ($wantsBinaryPdf) {
            $pdfBinary = $this->buildPdfBinary($metadata, $formattedData->all());
            $fileName = 'laporan_eligibilitas_' . date('Ymd_His') . '.pdf';

            return response($pdfBinary, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="' . $fileName . '"',
                'Content-Length' => (string) strlen($pdfBinary),
            ]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data laporan eligibilitas untuk dokumen PDF berhasil diambil.',
            'data' => [
                'metadata' => $metadata,
                'daftar_peringkat' => $formattedData,
            ],
        ], 200);
    }

    /**
     * Escape teks untuk string literal PDF 1.4 (WinAnsi/ASCII aman).
     */
    private function escapePdfText(string $text): string
    {
        $clean = preg_replace('/[^\x20-\x7E]/', ' ', $text) ?? '';
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $clean);
    }

    /**
     * Bangun berkas biner PDF 1.4 resmi siap unduh tanpa dependensi eksternal.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function buildPdfBinary(array $metadata, array $rows): string
    {
        $linesPerPage = 38;
        $chunks = empty($rows) ? [[]] : array_chunk($rows, $linesPerPage);
        $totalPages = count($chunks);

        $objects = [];
        // 1: Catalog, 2: Pages, 3: Font Regular, 4: Font Bold
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';

        $pageObjIds = [];
        $nextId = 5;

        foreach ($chunks as $pageIndex => $pageRows) {
            $contentId = $nextId++;
            $pageId = $nextId++;
            $pageObjIds[] = $pageId;

            $stream = "BT\n";
            // Header dokumen
            $stream .= "/F2 13 Tf 40 800 Td (" . $this->escapePdfText('SMA NEGERI 8 MALANG - LAPORAN ELIGIBILITAS SNBP') . ") Tj\n";
            $metaLine = sprintf(
                'Tahun Ajaran: %s | Kuota: %s | Total Siswa: %d | Halaman %d/%d',
                (string) ($metadata['tahun_ajaran'] ?? '-'),
                (string) ($metadata['kuota_siswa'] ?? '-'),
                (int) ($metadata['total_siswa'] ?? 0),
                $pageIndex + 1,
                $totalPages
            );
            $stream .= "/F1 9 Tf 0 -16 Td (" . $this->escapePdfText($metaLine) . ") Tj\n";
            $stream .= "0 -14 Td (" . $this->escapePdfText('Waktu Unduh: ' . (string) ($metadata['tanggal_unduh'] ?? date('Y-m-d H:i:s'))) . ") Tj\n";

            // Header tabel
            $headerText = sprintf(
                '%-4s %-12s %-28s %-12s %8s  %-12s',
                'Rank',
                'NISN',
                'Nama Lengkap',
                'Kelas',
                'Skor',
                'Status'
            );
            $stream .= "/F2 8 Tf 0 -22 Td (" . $this->escapePdfText($headerText) . ") Tj\n";
            $stream .= "/F1 8 Tf 0 -10 Td (" . str_repeat('-', 84) . ") Tj\n";

            if (empty($pageRows)) {
                $stream .= "0 -16 Td (Belum ada data hasil kalkulasi eligibilitas.) Tj\n";
            } else {
                foreach ($pageRows as $item) {
                    $nama = (string) ($item['siswa']['nama_lengkap'] ?? '-');
                    if (strlen($nama) > 27) {
                        $nama = substr($nama, 0, 24) . '...';
                    }
                    $kelas = (string) ($item['siswa']['kelas'] ?? '-');
                    if (strlen($kelas) > 11) {
                        $kelas = substr($kelas, 0, 11);
                    }
                    $rowLine = sprintf(
                        '%-4s %-12s %-28s %-12s %8.2f  %-12s',
                        '#' . (string) ($item['peringkat'] ?? '-'),
                        substr((string) ($item['siswa']['nisn'] ?? '-'), 0, 12),
                        $nama,
                        $kelas,
                        (float) ($item['total_skor_akhir'] ?? 0),
                        (string) ($item['status_eligible'] ?? '-')
                    );
                    $stream .= "0 -15 Td (" . $this->escapePdfText($rowLine) . ") Tj\n";
                }
            }
            $stream .= "ET\n";

            $objects[$contentId] = "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "endstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents {$contentId} 0 R >>";
        }

        $kidsStr = implode(' ', array_map(fn ($id) => "{$id} 0 R", $pageObjIds));
        $objects[2] = "<< /Type /Pages /Kids [ {$kidsStr} ] /Count " . count($pageObjIds) . " >>";

        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0 => 0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $totalObjs; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF";

        return $pdf;
    }
}
