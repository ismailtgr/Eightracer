<?php

namespace App\Http\Middleware;

use App\Models\NilaiRapor;
use App\Models\Siswa;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class EnsureGradeAndRoleAccess
{
    public function handle(Request $request, Closure $next, string $mode = 'auto'): Response
    {
        $siswa = $this->resolveTargetSiswa($request);

        if (!$siswa && $mode === 'fase_f_input_mandiri') {
            return response()->json([
                'message'    => 'Data siswa tidak ditemukan untuk input nilai.',
                'kode_akses' => 'SISWA_TIDAK_DITEMUKAN',
            ], 404);
        }

        if ($siswa) {
            $kontrolAkses = $siswa->kontrolAksesMenu();
            $request->attributes->set('target_siswa', $siswa);
            $request->attributes->set('kontrol_akses_siswa', $kontrolAkses);
            if (class_exists(View::class)) {
                View::share('kontrolAksesSiswa', $kontrolAkses);
            }

            // Jika rute memerlukan akses Modul Evaluasi / Input Nilai Mandiri Berkala
            if ($mode === 'fase_f_input_mandiri') {
                if (!$siswa->apakahSkSudahTerbit()) {
                    return response()->json([
                        'message'       => 'Akses Terkunci: Menu input nilai mandiri berkala belum dapat diakses karena Surat Rekomendasi Peminatan belum divalidasi oleh Guru BK / Admin.',
                        'kode_akses'    => 'TERKUNCI_BELUM_DIVALIDASI',
                        'kontrol_akses' => $kontrolAkses,
                    ], 403);
                }
            }
        }

        return $next($request);
    }

    private function resolveTargetSiswa(Request $request): ?Siswa
    {
        $relations = ['riwayatKelas.kelas', 'skRekomendasiMapel', 'pilihanMapelSiswa.mataPelajaran', 'rekomendasiMapel.mataPelajaran'];

        $routeSiswa = $request->route('siswa');
        if ($routeSiswa instanceof Siswa) {
            return $routeSiswa->loadMissing($relations);
        }
        if (is_numeric($routeSiswa)) {
            return Siswa::with($relations)->find((int) $routeSiswa);
        }

        $routeNilai = $request->route('nilaiRapor');
        if ($routeNilai instanceof NilaiRapor) {
            return $routeNilai->siswa?->loadMissing($relations);
        }
        if (is_numeric($routeNilai)) {
            $nr = NilaiRapor::with('siswa')->find((int) $routeNilai);
            return $nr?->siswa?->loadMissing($relations);
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->siswa) {
            return $user->siswa->loadMissing($relations);
        }

        $siswaId = $request->query('siswa_id') ?? $request->input('siswa_id');
        if (!empty($siswaId) && is_numeric($siswaId)) {
            return Siswa::with($relations)->find((int) $siswaId);
        }

        $nisn = $request->query('nisn') ?? $request->input('nisn');
        if (!empty($nisn)) {
            return Siswa::with($relations)->where('nisn', trim((string) $nisn))->first();
        }

        return null;
    }
}

