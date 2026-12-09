<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\AsesmenImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class AsesmenImportController extends Controller
{
    public function import(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '300');
        set_time_limit(300);

        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:20480']);

        $import = new AsesmenImport();
        Excel::import($import, $request->file('file'));

        $gagal = count($import->errors);

        if ($import->successCount === 0) {
            return response()->json([
                'message'      => $import->errors[0]['pesan'] ?? 'Format kolom atau isi file Asesmen RIASEC & MI tidak sesuai. Tidak ada data yang berhasil diimpor.',
                'berhasil'     => 0,
                'dilewati'     => $import->skippedCount,
                'peringatan'   => $import->peringatan,
                'gagal'        => max(1, $gagal),
                'error_detail' => $import->errors,
            ], 422);
        }

        return response()->json([
            'message'      => 'Import asesmen (RIASEC & Multiple Intelligence) selesai',
            'berhasil'     => $import->successCount,
            'dilewati'     => $import->skippedCount,
            'peringatan'   => $import->peringatan,
            'gagal'        => $gagal,
            'error_detail' => $import->errors,
        ], $gagal === 0 ? 200 : 207);
    }
}
