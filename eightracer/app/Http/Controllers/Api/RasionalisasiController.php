<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AmbangService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RasionalisasiController extends Controller
{
    /**
     * POST /rasionalisasi/hitung-ulang-ambang
     * Operator: administrator atau guru. Siswa tidak boleh.
     */
    public function hitungUlangAmbang(Request $request, AmbangService $ambang): JsonResponse
    {
        if (! in_array($request->user()->role, ['administrator', 'guru'], true)) {
            return response()->json(['message' => 'Hanya administrator atau guru yang boleh menghitung ulang ambang.'], 403);
        }

        $hasil = $ambang->hitungUlang();

        return response()->json([
            'message' => 'Ambang berhasil dihitung ulang dari data tracer alumni.',
            'data' => $hasil,
        ]);
    }
}