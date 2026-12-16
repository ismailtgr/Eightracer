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

        $publishToStudent = $request->has('publish_to_student')
            ? $request->boolean('publish_to_student')
            : true;

        $summary = $importer->import($rows, $publishToStudent, $request->user());

        return response()->json([
            'message' => $summary['imported_admissions'].' data alumni PT berhasil diimpor'
                .($summary['published_count'] > 0 ? ' dan dipublikasikan ke halaman Alumni di PT (Admin) serta Jejak Alumni (Siswa).' : '.'),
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
