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

        if ($jenis === 'nilai_rapor') {
            $import = new NilaiRaporImport();
            Excel::import($import, $file);
            $gagal = count($import->errors);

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

        $gagal = count($import->errors);

        return response()->json([
            'message'         => 'Import biodata siswa selesai',
            'jenis_import'    => 'biodata',
            'berhasil'        => $import->successCount + $import->updatedCount,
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
}