<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AmbangService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Siswa;
use App\Services\RasionalisasiService;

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

    /**
     * POST /rasionalisasi/hitung
     * Siswa menghitung untuk dirinya sendiri; administrator/guru boleh
     * menghitung untuk siswa lain (lewat siswa_id).
     */
    public function hitung(Request $request, RasionalisasiService $service): JsonResponse
    {
        $validated = $request->validate([
            'siswa_id' => ['nullable', 'integer', 'exists:siswa,id'],
            'pilihan' => ['required', 'array', 'min:1', 'max:2'],
            'pilihan.*.perguruan_tinggi_id' => ['required', 'integer', 'exists:perguruan_tinggi,id'],
            'pilihan.*.program_studi_id' => ['nullable', 'integer', 'exists:program_studi,id'],
            'pilihan.*.program_studi_nama_bebas' => ['nullable', 'string', 'max:255', 'required_without:pilihan.*.program_studi_id'],
            'pilihan.*.daya_tampung_snbp' => ['required', 'integer', 'min:1'],
            'pilihan.*.peminat_snbp' => ['required', 'integer', 'min:1'],
            'pilihan.*.mapel_pendukung_ids' => ['nullable', 'array', 'max:2'],
            'pilihan.*.mapel_pendukung_ids.*' => ['integer', 'exists:mata_pelajaran,id'],
        ]);

        $user = $request->user();

        if ($user->role === 'siswa') {
            // Siswa tidak boleh menghitung untuk siswa lain: siswa_id diabaikan.
            $siswa = Siswa::where('user_id', $user->id)->firstOrFail();
        } else {
            $siswa = ! empty($validated['siswa_id'])
                ? Siswa::findOrFail($validated['siswa_id'])
                : Siswa::where('user_id', $user->id)->firstOrFail();
        }

        try {
            $hasil = $service->hitung($siswa, $validated['pilihan']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Peluang SNBP berhasil dihitung.',
            'data' => $hasil,
        ]);
    }
}