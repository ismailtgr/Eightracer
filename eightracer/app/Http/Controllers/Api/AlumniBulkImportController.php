<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Imports\AlumniImport;
use App\Services\Auth\SchoolAccess;
use App\Services\School\AlumniBulkImporter;
use App\Services\Security\SpreadsheetGuard;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

class AlumniBulkImportController extends Controller
{
    public function preview(Request $request, AlumniBulkImporter $importer)
    {
        abort_unless(SchoolAccess::isStaff($request->user()), 403);
        $rows = $request->input('rows');
        if (! is_array($rows) || array_is_list($rows) === false) {
            return response()->json(['message' => 'Format pemeriksaan impor tidak valid.'], 422);
        }

        return response()->json(['data' => $importer->preview($rows)]);
    }

    public function import(Request $request, AlumniBulkImporter $importer)
    {
        abort_unless(SchoolAccess::isStaff($request->user()), 403);

        $rows = $request->input('rows');
        if (! is_array($rows) || array_is_list($rows) === false) {
            return response()->json([
                'message' => 'Format impor alumni tidak valid.',
                'errors' => ['rows' => ['Kirim daftar alumni pada field rows.']],
            ], 422);
        }

        $summary = $importer->import($rows, true, $request->user());

        return response()->json([
            'message' => $summary['imported_admissions'].' data alumni PT berhasil diimpor dan tersinkron untuk admin serta siswa.',
            'data' => $summary,
        ], 201);
    }

    public function importWorkbook(Request $request, SpreadsheetGuard $guard)
    {
        abort_unless(SchoolAccess::isStaff($request->user()), 403);
        @set_time_limit(300);

        $request->validate([
            'file' => 'required|file|extensions:xlsx|mimes:xlsx|max:5120',
        ]);

        $guard->inspect($request->file('file'));
        $import = new AlumniImport();
        $import->setFilePath($request->file('file')->getRealPath());

        Excel::import($import, $request->file('file'));

        return response()->json([
            'message' => 'Import workbook selesai',
            'berhasil' => $import->successCount,
            'gagal' => count($import->errors),
            'error_detail' => $import->errors,
        ]);
    }
}
