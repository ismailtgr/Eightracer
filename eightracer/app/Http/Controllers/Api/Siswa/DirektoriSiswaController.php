<?php

namespace App\Http\Controllers\Api\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Siswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DirektoriSiswaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search  = trim((string) $request->query('search', ''));
        $kelas   = trim((string) $request->query('kelas', ''));
        $perPage = max(1, min(500, (int) $request->query('per_page', 100)));

        $query = Siswa::with($this->relations());

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%")
                  ->orWhereHas('minatProdi', fn ($m) => $m->where('nama_prodi', 'like', "%{$search}%"));
            });
        }

        if ($kelas !== '') {
            $query->whereHas('riwayatKelas.kelas', fn ($q) => $q->where('nama_kelas', $kelas));
        }

        $paginator = $query->orderBy('nama_lengkap')->paginate($perPage);
        $items = collect($paginator->items())->map(fn (Siswa $s) => $this->format($s))->values();

        $daftarKelas = \App\Models\Kelas::whereHas('riwayatKelas')
            ->orderBy('nama_kelas')
            ->pluck('nama_kelas')
            ->unique()
            ->values();

        return response()->json([
            'ringkasan' => [
                'total_siswa_aktif' => $paginator->total(),
            ],
            'daftar_kelas' => $daftarKelas,
            'daftar_siswa' => $items,
            'data'         => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $siswa = Siswa::with($this->relations())->find($id);

        if (!$siswa) {
            return response()->json(['message' => 'Data siswa tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $this->format($siswa)]);
    }

    private function relations(): array
    {
        return [
            'riwayatKelas.kelas',
            'minatProdi',
            'hobi',
            'citaCita',
            'mediaSosial',
            'prestasiMurid',
            'skRekomendasiMapel',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
        ];
    }

    private function format(Siswa $s): array
    {
        $kelas      = $s->riwayatKelas->last()?->kelas;
        $namaKelas  = $kelas?->nama_kelas;
        $tingkat    = $kelas?->tingkat ?? 'X';
        $minat      = $s->minatProdi->sortBy('prioritas')->values();
        $citaList   = $s->citaCita->pluck('nama_cita_cita')->filter()->values();
        $hobiList   = $s->hobi->pluck('nama_hobi')->filter()->values();
        $diterbitkan = $s->skRekomendasiMapel?->status === 'diterbitkan'
            || $s->rekomendasiMapel->contains(fn ($r) => in_array($r->status, ['dikunci', 'diterbitkan'], true));

        $mapel = $diterbitkan
            ? $s->rekomendasiMapel->take(4)->map(fn ($r) => $r->mataPelajaran?->nama_mapel)->filter()->values()
            : collect();

        $kelompok = $diterbitkan
            ? $s->rekomendasiMapel->take(4)->map(fn ($r) => $r->mataPelajaran?->kelompok)->filter()->unique()->values()
            : collect();

        $fase = $tingkat === 'X' ? 'Fase E' : 'Fase F';
        $faseLabel = $namaKelas ? "{$fase} (Kelas {$namaKelas})" : $fase;

        $targetStudi = $minat->pluck('nama_prodi')->filter()->implode(' & ');
        if ($targetStudi === '' && $citaList->isNotEmpty()) {
            $targetStudi = 'Cita-cita: ' . $citaList->implode(', ');
        }

        $emailMedia = $s->mediaSosial
            ->first(fn ($m) => strtolower((string) $m->jenis_media) === 'email')
            ?->username;
        $parts      = preg_split('/\s+/', trim((string) ($s->nama_lengkap ?: 'siswa')));
        $firstWord  = !empty($parts[0]) ? $parts[0] : 'siswa';
        $cleanName  = strtolower(preg_replace('/[^a-z0-9]/', '', (string) ($s->nama_panggilan ?: $firstWord)));
        if ($cleanName === '') {
            $cleanName = strtolower(preg_replace('/[^a-z0-9]/', '', $firstWord)) ?: 'siswa';
        }
        $emailResmi = $s->email ?: ($emailMedia ?: "{$cleanName}.{$s->nisn}@sman8malang.sch.id");

        $biografi = trim((string) ($s->catatan ?? ''));
        if ($biografi === '') {
            $bagian = [];
            if ($s->nama_panggilan) {
                $bagian[] = "Biasa dipanggil {$s->nama_panggilan}.";
            }
            if ($hobiList->isNotEmpty()) {
                $bagian[] = 'Memiliki hobi & minat pada ' . $hobiList->implode(', ') . '.';
            }
            if ($citaList->isNotEmpty()) {
                $bagian[] = 'Bercita-cita menjadi ' . $citaList->implode(' / ') . '.';
            }
            $biografi = implode(' ', $bagian);
        }

        return [
            'id'                 => $s->id,
            'nama'               => $s->nama_lengkap,
            'nama_lengkap'       => $s->nama_lengkap,
            'nama_panggilan'     => $s->nama_panggilan,
            'nisn'               => $s->nisn,
            'nis'                => $s->nis,
            'kelas'              => $namaKelas,
            'fase'               => $faseLabel,
            'fase_kurikulum'     => $faseLabel,
            'angkatan'           => $kelas?->tahun_ajaran ? "Angkatan {$kelas->tahun_ajaran}" : 'Angkatan 2026/2027',
            'tahun_masuk'        => $kelas?->tahun_ajaran ? substr($kelas->tahun_ajaran, 0, 4) : '2026',
            'rumpun_peminatan'   => $kelompok->isNotEmpty() ? 'Peminatan ' . $kelompok->implode(' & ') : 'Menunggu Validasi BK',
            'target_studi'       => $targetStudi !== '' ? $targetStudi : '-',
            'rekomendasi_ptn'    => $minat->map(fn ($m) => trim($m->nama_prodi . ' - ' . $m->perguruan_tinggi, ' -'))->implode(' • ') ?: ($citaList->isNotEmpty() ? $citaList->implode(' • ') : '-'),
            'fokus_pilihan'      => $mapel->isNotEmpty() ? $mapel->implode(', ') : '-',
            'email'              => $emailResmi,
            'inisial'            => $s->inisial,
            'foto_profil_url'    => $s->foto_profil_url,
            'biografi'           => $biografi,
            'keahlian'           => $hobiList,
            'cita_cita'          => $citaList,
            'prestasi'           => $s->prestasiMurid->map(fn ($p) => $p->nama_kompetisi ?: $p->jenis_prestasi)->filter()->values(),
            'mapel_pilihan'      => $mapel,
        ];
    }
}

