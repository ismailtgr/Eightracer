<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AmbangService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\RasionalisasiService;
use App\Models\HasilEligibilitas;
use App\Models\HasilRasionalisasi;
use App\Models\Kelas;
use App\Models\NilaiRapor;
use App\Models\PeriodeEligibilitas;
use App\Models\PrestasiMurid;
use App\Models\ProgramStudi;
use App\Models\RiwayatKelas;
use App\Models\Siswa;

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
            'periode_id' => ['nullable', 'integer', 'exists:periode_eligibilitas,id'],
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

        $periodeId = $user->role === 'siswa' ? null : ($validated['periode_id'] ?? null);
        try {
            $hasil = $service->hitung($siswa, $validated['pilihan'], $periodeId);

        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'message' => 'Peluang SNBP berhasil dihitung.',
            'data' => $hasil,
        ]);
    }
    /**
     * Tahap 4a — GET /prodi
     * Daftar prodi satu PTN (untuk dropdown Pilihan 1/2).
     * Query: perguruan_tinggi_id (wajib, kecuali ada search),
     * search (opsional, cari nama prodi).
     */
    public function prodi(Request $request)
    {
        $request->validate([
            'perguruan_tinggi_id' => 'nullable|integer|exists:perguruan_tinggi,id',
            'search' => 'nullable|string|max:100',
        ]);

        $query = ProgramStudi::query()
            ->select('id', 'perguruan_tinggi_id', 'nama_prodi', 'kode_prodi', 'jenjang', 'akreditasi_prodi');

        if ($request->filled('perguruan_tinggi_id')) {
            $query->where('perguruan_tinggi_id', $request->perguruan_tinggi_id);
        } elseif (! $request->filled('search')) {
            return response()->json([
                'message' => 'Parameter perguruan_tinggi_id atau search wajib diisi.',
                'data' => [],
            ], 422);
        }

        if ($request->filled('search')) {
            $query->where('nama_prodi', 'like', '%' . $request->search . '%');
        }

        return response()->json([
            'data' => $query->orderBy('nama_prodi')->limit(200)->get(),
        ]);
    }

    public function cariSiswa(Request $request): JsonResponse
    {
        abort_unless(in_array($request->user()->role, ['administrator', 'guru'], true), 403);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'kelas' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['search'] ?? '');
        $kelas = $validated['kelas'] ?? null;
        $kelasTerdaftar = Kelas::whereIn('tingkat', ['XII', '12'])
            ->distinct()->orderBy('nama_kelas')->pluck('nama_kelas');

        if ($search === '') {
            return response()->json(['data' => [], 'kelas' => $kelasTerdaftar]);
        }

        $periode = PeriodeEligibilitas::where('is_active', true)->first();
        $riwayatTerakhir = RiwayatKelas::selectRaw('MAX(id)')->groupBy('siswa_id');
        $pola = '%' . mb_strtolower($search) . '%';

        $siswa = Siswa::query()
            ->select('id', 'nama_lengkap', 'nisn')
            ->with([
                'riwayatKelas' => fn ($query) => $query->whereIn('riwayat_kelas.id', $riwayatTerakhir)->with('kelas'),
                'hasilEligibilitas' => fn ($query) => $query->orderByDesc('periode_id'),
            ])
            ->where(function ($query) use ($pola) {
                $query->whereRaw('LOWER(nama_lengkap) LIKE ?', [$pola])
                    ->orWhereRaw('LOWER(nisn) LIKE ?', [$pola]);
            })
            ->where(function ($query) use ($kelas, $periode, $riwayatTerakhir) {
                $query->whereHas('riwayatKelas', function ($riwayat) use ($kelas, $riwayatTerakhir) {
                    $riwayat->whereIn('riwayat_kelas.id', $riwayatTerakhir)
                        ->whereHas('kelas', fn ($dataKelas) => $dataKelas
                            ->whereIn('tingkat', ['XII', '12'])
                            ->when($kelas !== null, fn ($filter) => $filter->where('nama_kelas', $kelas)));
                });

                if ($kelas === null && $periode) {
                    $query->orWhere(fn ($tanpaKelas) => $tanpaKelas->doesntHave('riwayatKelas')
                        ->whereHas('hasilEligibilitas', fn ($hasil) => $hasil->where('status_eligible', 'Eligible')));
                }
            })
            ->orderBy('nama_lengkap')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => $siswa->map(fn (Siswa $item) => [
                'siswa_id' => $item->id,
                'nama' => $item->nama_lengkap,
                'nisn' => $item->nisn,
                'kelas' => $item->riwayatKelas->first()?->kelas?->nama_kelas,
                'status_eligible' => $item->hasilEligibilitas->first()?->status_eligible,
            ]),
            'kelas' => $kelasTerdaftar,
        ]);
    }

    /**
     * Tahap 4b — GET /rasionalisasi/profil
     * Profil siswa untuk kartu read-only di kalkulator.
     * Siswa: datanya sendiri. Administrator/guru: wajib kirim siswa_id.
     */
    public function profil(Request $request)
    {
        $siswa = $this->resolveSiswa($request);

        if (! $siswa) {
            return response()->json(['message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $rataPerSemester = NilaiRapor::where('siswa_id', $siswa->id)
            ->selectRaw('semester, AVG(nilai_akhir) as rata')
            ->whereBetween('semester', [1, 5])
            ->whereNotNull('nilai_akhir')
            ->groupBy('semester')
            ->orderBy('semester')
            ->pluck('rata', 'semester');

        $rataPerSemesterLengkap = [];
        for ($semester = 1; $semester <= 5; $semester++) {
            $rataPerSemesterLengkap[$semester] = $rataPerSemester->has($semester)
                ? round((float) $rataPerSemester[$semester], 2)
                : null;
        }

        $periode = $request->filled('periode_id') && $request->user()->role !== 'siswa'
            ? PeriodeEligibilitas::find($request->periode_id)
            : PeriodeEligibilitas::where('is_active', true)->first();

        $eligibilitas = $periode
            ? HasilEligibilitas::where('siswa_id', $siswa->id)
                ->where('periode_id', $periode->id)
                ->first()
            : null;

        if (! $eligibilitas || $eligibilitas->status_eligible !== 'Eligible') {
            $terakhir = HasilEligibilitas::where('siswa_id', $siswa->id)
                ->where('status_eligible', 'Eligible')
                ->orderByDesc('periode_id')
                ->first();

            if ($terakhir) {
                $eligibilitas = $terakhir;
                $periode = PeriodeEligibilitas::find($terakhir->periode_id);
            }
        }

        $prestasi = PrestasiMurid::where('siswa_id', $siswa->id)
            ->whereIn('status_verifikasi', ['verified', 'diverifikasi'])
            ->orderByDesc('tahun')
            ->get(['nama_kompetisi', 'tingkat', 'peringkat', 'tahun']);

        return response()->json([
            'data' => [
                'siswa_id' => $siswa->id,
                'nama' => $siswa->nama_lengkap,
                'nisn' => $siswa->nisn,
                'kelas' => $siswa->kelasAktif()?->nama_kelas,
                'rata_rapor_semester_1_5' => $rataPerSemester->isNotEmpty()
                    ? round((float) $rataPerSemester->avg(), 2)
                    : null,
                'rata_per_semester' => array_values($rataPerSemesterLengkap),
                'nilai_tka' => $siswa->nilai_tka !== null ? (float) $siswa->nilai_tka : null,
                'peringkat_eligible' => $eligibilitas?->peringkat,
                'kuota_eligible' => $periode?->kuota_siswa,
                'status_eligible' => $eligibilitas?->status_eligible,
                'prestasi_terverifikasi' => $prestasi,
            ],
        ]);
    }

    /**
     * Tahap 4c — GET /rasionalisasi/riwayat
     * Riwayat hasil hitung siswa. Siswa: miliknya sendiri.
     * Administrator/guru: wajib kirim siswa_id.
     */
    public function riwayat(Request $request)
    {
        $siswa = $this->resolveSiswa($request);

        if (! $siswa) {
            return response()->json(['message' => 'Data siswa tidak ditemukan.'], 404);
        }

        $riwayat = HasilRasionalisasi::with('programStudi:id,nama_prodi,jenjang')
            ->where('siswa_id', $siswa->id)
            ->when($request->filled('periode_id'), fn ($q) => $q->where('periode_id', $request->periode_id))
            ->when($request->filled('pilihan_ke'), fn ($q) => $q->where('pilihan_ke', $request->pilihan_ke))
            ->orderByDesc('tanggal_kalkulasi')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => $riwayat]);
    }

    /**
     * Siswa target: siswa memakai datanya sendiri (siswa_id diabaikan),
     * administrator/guru wajib mengirim siswa_id.
     */
    private function resolveSiswa(Request $request): ?Siswa
    {
        $user = $request->user();

        if ($user->role === 'siswa') {
            return Siswa::where('user_id', $user->id)->first();
        }

        if (in_array($user->role, ['administrator', 'guru'], true) && $request->filled('siswa_id')) {
            return Siswa::find($request->siswa_id);
        }

        return null;
    }
}
