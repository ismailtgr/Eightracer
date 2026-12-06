<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\NilaiRaporImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class NilaiRaporImportController extends Controller
{
    public function import(Request $request): JsonResponse
    {
        ini_set('max_execution_time', '300');
        set_time_limit(300);

        $request->validate(['file' => 'required|file|mimes:xlsx,xls,csv|max:20480']);

        $import = new NilaiRaporImport();
        Excel::import($import, $request->file('file'));

        $gagal = count($import->errors);

        if ($import->successCount === 0) {
            return response()->json([
                'message'      => $import->errors[0]['pesan'] ?? 'Format kolom atau isi file Nilai Rapor tidak sesuai. Tidak ada data yang berhasil diimpor.',
                'berhasil'     => 0,
                'dilewati'     => $import->skippedCount,
                'gagal'        => max(1, $gagal),
                'error_detail' => $import->errors,
            ], 422);
        }

        return response()->json([
            'message'      => 'Import nilai rapor selesai',
            'berhasil'     => $import->successCount,
            'dilewati'     => $import->skippedCount,
            'gagal'        => $gagal,
            'error_detail' => $import->errors,
        ], $gagal === 0 ? 200 : 207);
    }
}
