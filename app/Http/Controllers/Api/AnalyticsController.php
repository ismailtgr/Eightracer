<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\School\Analytics;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function index(Request $request, Analytics $analytics)
    {
        return response()->json(['data' => $analytics->admin($request)]);
    }

    public function export(Request $request, Analytics $analytics)
    {
        $query = $analytics->query($request);
        abort_if((clone $query)->count() > 5000, 422, 'Persempit filter sebelum ekspor.');
        $rows = $query->orderBy('id')->get();

        return response()->streamDownload(function () use ($rows): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['periode', 'tahun_lulus', 'program_studi', 'nama_pt', 'penerima_kipk', 'ipk', 'ukt', 'ipi']);

            foreach ($rows as $progress) {
                $cells = [
                    $progress->periode,
                    $progress->tahun_lulus,
                    $progress->studyTracer?->program_studi,
                    $progress->studyTracer?->perguruanTinggi?->nama_pt,
                    $progress->penerima_kipk === null ? 'Belum diketahui' : ($progress->penerima_kipk ? 'Ya' : 'Tidak'),
                    $progress->ipk_terkini,
                    $progress->nominal_ukt,
                    $progress->nominal_ipi,
                ];
                $cells = array_map(fn ($value) => preg_match('/^[=+\-@\t\r]/', (string) $value) ? "'".$value : $value, $cells);
                fputcsv($stream, $cells);
            }

            fclose($stream);
        }, 'analitik-beasiswa.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
