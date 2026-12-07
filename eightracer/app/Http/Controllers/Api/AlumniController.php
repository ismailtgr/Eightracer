<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyTracer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;

class AlumniController extends Controller
{
    private const DIRECTORY_RELATIONS = ['siswa.riwayatKelas.kelas', 'perguruanTinggi', 'prestasi'];

    public function index(Request $request)
    {
        $validated = $request->validate([
            'univ'     => 'nullable|string|max:255',
            'prodi'    => 'nullable|string|max:255',
            'jalur'    => 'nullable|string|max:100',
            'search'   => 'nullable|string|max:255',
            'per_page' => 'nullable|integer|min:1|max:500',
        ]);

        $query = StudyTracer::query()
            ->with(self::DIRECTORY_RELATIONS);

        if (! empty($validated['univ'])) {
            $univ = trim($validated['univ']);
            $query->whereHas('perguruanTinggi', function ($q) use ($univ) {
                $q->where('nama_pt', 'LIKE', "%{$univ}%");
            });
        }

        if (! empty($validated['prodi'])) {
            $query->where('program_studi', 'LIKE', '%' . trim($validated['prodi']) . '%');
        }

        if (! empty($validated['jalur'])) {
            $query->where('jalur_masuk', $validated['jalur']);
        }

        if (! empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->whereHas('siswa', function ($q) use ($search) {
                $q->where('nama_lengkap', 'LIKE', "%{$search}%");
            });
        }

        $perPage = $validated['per_page'] ?? 10;
        $paginated = $query->orderByDesc('id')->paginate($perPage);

        $data = collect($paginated->items())->map(fn($st) => $this->formatAlumni($st, false));

        return response()->json([
            'data' => $data,
            'meta' => [
                'total'        => $paginated->total(),
                'per_page'     => $paginated->perPage(),
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
            ],
            'filter_options' => $this->buildFilterOptions(),
        ]);
    }

    public function show($id)
    {
        $st = StudyTracer::with(self::DIRECTORY_RELATIONS)->find($id);

        if (! $st) {
            return response()->json([
                'message' => 'Data alumni tidak ditemukan',
            ], 404);
        }

        return response()->json($this->formatAlumni($st, true));
    }

    public function filterOptions()
    {
        return response()->json($this->buildFilterOptions());
    }

    private function formatAlumni(StudyTracer $st, bool $detail): array
    {
        $tahunLulus = $st->siswa->tahun_lulus ?? null;
        $kelasTerakhir = $st->siswa?->riwayatKelas
            ?->sortByDesc('id')
            ->first(fn ($riwayat) => $riwayat->kelas !== null)
            ?->kelas?->nama_kelas;

        $sertifikat = $st->prestasi->map(function ($prestasi) {
            $nama = $prestasi->nama_kompetisi;
            if ($nama === 'Lampiran Prestasi' && filled($prestasi->bidang)) {
                $nama = $prestasi->bidang;
            }

            return [
                'nama_kompetisi' => $nama,
                'tingkat'        => $prestasi->tingkat,
                'peringkat'      => $prestasi->peringkat,
                'tahun'          => $prestasi->tahun,
            ];
        })->values();

        if ($st->is_memiliki_sertifikat_snbp) {
            $deskripsi = preg_split('/\R/u', $st->deskripsi_sertifikat_snbp ?? '') ?: [];
            foreach ($deskripsi as $baris) {
                $baris = trim($baris);
                if ($baris !== '' && $baris !== '-' && ! $sertifikat->contains(
                    fn ($data) => strcasecmp(trim($data['nama_kompetisi'] ?? ''), $baris) === 0
                )) {
                    $sertifikat->push(['nama_kompetisi' => $baris, 'tingkat' => null, 'peringkat' => null, 'tahun' => null]);
                }
            }
        }

        $base = [
            'id'                 => $st->id,
            'nama'               => $st->siswa->nama_lengkap ?? null,
            'kelas'              => $kelasTerakhir,
            'tahun_lulus'        => $tahunLulus,
            'univ'               => $st->perguruanTinggi->nama_pt ?? null,
            'univ_singkat'       => $st->perguruanTinggi->nama_singkat ?? null,
            'provinsi'           => $st->perguruanTinggi->provinsi ?? null,
            'jenis_kampus' => $st->perguruanTinggi->jenis_pt ?? null,
            'prodi'              => $st->program_studi,
            'strata'             => $st->strata_pendidikan,
            'jalur_masuk'        => $st->jalur_masuk,
            'sub_jalur'          => $st->sub_jalur_mandiri,
            'pilihan_ke'         => $st->pilihan_ke,
            'status_penerimaan'  => $st->status_penerimaan,
            'nilai_rapor'        => $st->nilai_rapor_pendaftaran,
            'skor_utbk'          => $st->skor_utbk,
            'is_kipk'            => $st->is_pelamar_kipk,
            'status_pdss'        => $st->peringkat_eligible_pdss > 0 ? 'Eligible' : null,
            'is_memiliki_sertifikat_snbp' => $st->is_memiliki_sertifikat_snbp,
            'sertifikat'         => $sertifikat,
        ];

        if ($detail) {
            $base['nisn'] = $st->siswa->nisn ?? null;
        }

        return $base;
    }

    private function buildFilterOptions(): array
    {
        // Opsi filter jarang berubah; cache 10 menit supaya tidak dihitung
        // ulang di setiap panggilan GET /alumni.
        return Cache::remember('alumni_filter_options', 600, function () {
            $univs = DB::table('study_tracer')
                ->join('perguruan_tinggi', 'study_tracer.perguruan_tinggi_id', '=', 'perguruan_tinggi.id')
                ->select('perguruan_tinggi.nama_pt')
                ->distinct()
                ->orderBy('perguruan_tinggi.nama_pt')
                ->pluck('nama_pt')
                ->values();

            $prodiMap = [];

            $rows = DB::table('study_tracer')
                ->join('perguruan_tinggi', 'study_tracer.perguruan_tinggi_id', '=', 'perguruan_tinggi.id')
                ->select('perguruan_tinggi.nama_pt', 'study_tracer.program_studi')
                ->distinct()
                ->orderBy('perguruan_tinggi.nama_pt')
                ->orderBy('study_tracer.program_studi')
                ->get();

            foreach ($rows as $row) {
                $prodiMap[$row->nama_pt][] = $row->program_studi;
            }

            $jalur = DB::table('study_tracer')
                ->select('jalur_masuk')
                ->distinct()
                ->orderBy('jalur_masuk')
                ->pluck('jalur_masuk')
                ->values();

            return [
                'univ'  => $univs,
                'prodi' => $prodiMap,
                'jalur' => $jalur,
            ];
        });
    }
}
