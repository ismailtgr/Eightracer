<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\AsesmenImport;
use App\Imports\NilaiRaporImport;
use App\Imports\SiswaImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

class SiswaImportController extends Controller
{
    public function import(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '300');
        set_time_limit(300);

        $request->validate([
            'file'         => 'required|file|mimes:xlsx,xls,csv|max:20480',
            'jenis_import' => 'nullable|string|in:auto,biodata,nilai_rapor,asesmen',
        ]);

        $file  = $request->file('file');
        $jenis = $request->input('jenis_import', 'auto');

        if ($jenis === 'auto') {
            $jenis = $this->deteksiJenisBerkas($file->getRealPath());
        }

        if ($headerError = $this->validasiHeaderKolom($file->getRealPath(), $jenis)) {
            return response()->json([
                'message'      => $headerError,
                'jenis_import' => $jenis,
                'berhasil'     => 0,
                'gagal'        => 1,
                'error_detail' => [['baris' => 1, 'nisn' => '-', 'pesan' => $headerError]],
            ], 422);
        }

        if ($jenis === 'nilai_rapor') {
            $import = new NilaiRaporImport();
            Excel::import($import, $file);
            $gagal = count($import->errors);

            if ($import->successCount === 0) {
                $detailMsg = $import->errors[0]['pesan']
                    ?? 'Format kolom atau isi file Nilai Rapor tidak sesuai. Tidak ada data yang berhasil diimpor.';
                return response()->json([
                    'message'      => $detailMsg,
                    'jenis_import' => 'nilai_rapor',
                    'berhasil'     => 0,
                    'berhasil_baru'=> 0,
                    'diperbarui'   => 0,
                    'dilewati'     => $import->skippedCount,
                    'gagal'        => max(1, $gagal),
                    'error_detail' => $import->errors,
                ], 422);
            }

            return response()->json([
                'message'       => 'Import nilai rapor berhasil diproses',
                'jenis_import'  => 'nilai_rapor',
                'berhasil'      => $import->successCount,
                'berhasil_baru' => $import->successCount,
                'diperbarui'    => 0,
                'dilewati'      => $import->skippedCount,
                'gagal'         => $gagal,
                'error_detail'  => $import->errors,
            ], $gagal === 0 ? 200 : 207);
        }

        if ($jenis === 'asesmen') {
            $import = new AsesmenImport();
            Excel::import($import, $file);
            $gagal = count($import->errors);

            if ($import->successCount === 0) {
                $detailMsg = $import->errors[0]['pesan']
                    ?? 'Format kolom atau isi file Asesmen RIASEC & MI tidak sesuai. Tidak ada data yang berhasil diimpor.';
                return response()->json([
                    'message'      => $detailMsg,
                    'jenis_import' => 'asesmen',
                    'berhasil'     => 0,
                    'berhasil_baru'=> 0,
                    'diperbarui'   => 0,
                    'dilewati'     => $import->skippedCount,
                    'peringatan'   => $import->peringatan,
                    'gagal'        => max(1, $gagal),
                    'error_detail' => $import->errors,
                ], 422);
            }

            return response()->json([
                'message'       => 'Import asesmen siswa selesai',
                'jenis_import'  => 'asesmen',
                'berhasil'      => $import->successCount,
                'berhasil_baru' => $import->successCount,
                'diperbarui'    => 0,
                'dilewati'      => $import->skippedCount,
                'peringatan'    => $import->peringatan,
                'gagal'         => $gagal,
                'error_detail'  => $import->errors,
            ], $gagal === 0 ? 200 : 207);
        }

        $import = new SiswaImport();
        Excel::import($import, $file);

        $gagal    = count($import->errors);
        $berhasil = $import->successCount + $import->updatedCount;

        if ($berhasil === 0) {
            $detailMsg = $import->errors[0]['pesan']
                ?? ($import->skippedDetail[0]['alasan'] ?? 'Format kolom atau isi file Biodata Murid tidak sesuai. Tidak ada data yang berhasil diimpor.');
            return response()->json([
                'message'         => $detailMsg,
                'jenis_import'    => 'biodata',
                'berhasil'        => 0,
                'berhasil_baru'   => 0,
                'diperbarui'      => 0,
                'dilewati'        => $import->skippedCount,
                'dilewati_detail' => $import->skippedDetail,
                'peringatan'      => $import->peringatan,
                'gagal'           => max(1, $gagal),
                'error_detail'    => $import->errors,
            ], 422);
        }

        return response()->json([
            'message'         => 'Import biodata siswa selesai',
            'jenis_import'    => 'biodata',
            'berhasil'        => $berhasil,
            'berhasil_baru'   => $import->successCount,
            'diperbarui'      => $import->updatedCount,
            'dilewati'        => $import->skippedCount,
            'dilewati_detail' => $import->skippedDetail,
            'peringatan'      => $import->peringatan,
            'gagal'           => $gagal,
            'error_detail'    => $import->errors,
        ], $gagal === 0 ? 200 : 207);
    }

    private function deteksiJenisBerkas(string $filePath): string
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
            $sheet       = $spreadsheet->getSheet(0);
            $maxRow      = min(10, $sheet->getHighestDataRow());
            $rows        = $sheet->rangeToArray("A1:Z{$maxRow}", null, true, false, false);
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);

            $joined = '';
            foreach ($rows as $r) {
                foreach ($r as $cell) {
                    if ($cell !== null && $cell !== '') {
                        $joined .= ' ' . strtolower(trim((string) $cell));
                    }
                }
            }

            if (
                str_contains($joined, 'nilai_mat') ||
                str_contains($joined, 'nilai_ind') ||
                str_contains($joined, 'nilai_fis') ||
                str_contains($joined, 'nilai_eko') ||
                str_contains($joined, 'nilai_rapor') ||
                str_contains($joined, 'nilai_matematika') ||
                str_contains($joined, 'nilai matematika') ||
                str_contains($joined, 'nilai_bahasa') ||
                str_contains($joined, 'rapor') ||
                (
                    (str_contains($joined, 'matematika') || str_contains($joined, 'fisika') || str_contains($joined, 'biologi') || str_contains($joined, 'kimia') || str_contains($joined, 'mtk')) &&
                    !str_contains($joined, 'tempat lahir') &&
                    !str_contains($joined, 'nama ayah kandung') &&
                    !str_contains($joined, 'riasec') &&
                    !str_contains($joined, 'multiple intelligence')
                )
            ) {
                return 'nilai_rapor';
            }

            if (
                (str_contains($joined, 'multiple intelegence') ||
                 str_contains($joined, 'multiple intelligence') ||
                 str_contains($joined, 'riasec') ||
                 str_contains($joined, 'prospek')) &&
                !str_contains($joined, 'tempat lahir') &&
                !str_contains($joined, 'nama ayah kandung')
            ) {
                return 'asesmen';
            }
        } catch (\Throwable) {
            // Fallback ke biodata siswa
        }

        return 'biodata';
    }

    private function validasiHeaderKolom(string $filePath, string $jenis): ?string
    {
        try {
            $reader = IOFactory::createReaderForFile($filePath);
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($filePath);
            $sheet       = $spreadsheet->getSheet(0);
            $maxRow      = min(10, $sheet->getHighestDataRow());
            $rows        = $sheet->rangeToArray("A1:BZ{$maxRow}", null, true, false, false);
            $spreadsheet->disconnectWorksheets();
            unset($spreadsheet);
        } catch (\Throwable) {
            return 'Berkas Excel tidak dapat dibaca. Pastikan format file (.xlsx, .xls, atau .csv) valid.';
        }

        $headers = [];
        foreach ($rows as $r) {
            foreach ($r as $cell) {
                if ($cell === null) {
                    continue;
                }
                $norm = preg_replace('/[^a-z0-9]+/', '_', strtolower(trim((string) $cell)));
                $norm = trim((string) $norm, '_');
                if ($norm !== '') {
                    $headers[] = $norm;
                }
            }
        }
        $headers = array_values(array_unique($headers));

        $punyaNisn = in_array('nisn', $headers, true);
        $punyaNis  = in_array('nis', $headers, true);
        $punyaNama = in_array('nama_lengkap', $headers, true) || in_array('nama', $headers, true);

        if ($jenis === 'biodata') {
            if (!$punyaNisn || !$punyaNama) {
                return "Format kolom Excel Biodata Murid tidak sesuai. Wajib memiliki kolom 'NISN' dan 'Nama Lengkap' (atau 'Nama').";
            }
            return null;
        }

        if ($jenis === 'nilai_rapor') {
            $kataNilai = [
                'nilai_mat', 'mat', 'matematika', 'nilai_matematika', 'mtk', 'nilai_mtk', 'matematika_wajib',
                'nilai_ind', 'ind', 'bahasa_indonesia', 'b_indonesia', 'b_indo', 'bind', 'nilai_bahasa_indonesia',
                'nilai_ing', 'ing', 'bahasa_inggris', 'b_inggris', 'b_ing', 'bing', 'nilai_bahasa_inggris',
                'nilai_fis', 'fis', 'fisika', 'nilai_fisika',
                'nilai_kim', 'kim', 'kimia', 'nilai_kimia',
                'nilai_bio', 'bio', 'biologi', 'nilai_biologi',
                'nilai_eko', 'eko', 'ekonomi', 'nilai_ekonomi',
                'nilai_geo', 'geo', 'geografi', 'nilai_geografi',
                'nilai_sos', 'sos', 'sosiologi', 'nilai_sosiologi',
                'nilai_sej', 'sej', 'sejarah', 'nilai_sejarah',
                'nilai_inf', 'inf', 'informatika', 'tik', 'nilai_informatika',
                'nilai_sbd', 'sbd', 'seni_budaya', 'senbud', 'nilai_seni_budaya',
                'nilai_pjok', 'pjok', 'pendidikan_jasmani', 'penjas', 'penjasorkes',
                'nilai_pkn', 'pkn', 'pendidikan_pancasila', 'ppkn',
                'nilai_pai', 'pai', 'pendidikan_agama',
            ];
            $punyaMapel = count(array_intersect($headers, $kataNilai)) > 0;
            if ((!$punyaNisn && !$punyaNis) || !$punyaMapel) {
                return "Format kolom Excel Nilai Rapor tidak sesuai. Wajib memiliki kolom 'NISN' (atau 'NIS') dan minimal satu kolom nilai mata pelajaran.";
            }
            return null;
        }

        if ($jenis === 'asesmen') {
            $punyaRiasec = in_array('riasec', $headers, true);
            $punyaMi     = count(array_intersect($headers, [
                'multiple_intelligence', 'multiple_intelegence', 'kecerdasan_majemuk', 'mi',
            ])) > 0;
            if ((!$punyaNis && !$punyaNisn) || (!$punyaRiasec && !$punyaMi)) {
                return "Format kolom Excel Asesmen RIASEC & MI tidak sesuai. Wajib memiliki kolom 'NIS'/'NISN' serta kolom 'RIASEC' atau 'Multiple Intelligence'.";
            }
            return null;
        }

        return null;
    }
}