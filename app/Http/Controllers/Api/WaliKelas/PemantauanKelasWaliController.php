<?php

namespace App\Http\Controllers\Api\WaliKelas;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\Siswa;
use App\Services\RekomendasiMapelService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PemantauanKelasWaliController extends Controller
{
    private const RIASEC_LABEL = [
        'R' => 'Realistic',
        'I' => 'Investigative',
        'A' => 'Artistic',
        'S' => 'Social',
        'E' => 'Enterprising',
        'C' => 'Conventional',
    ];

    private const MI_LABEL = [
        'logis_matematis' => 'Logis-Matematis',
        'linguistik'      => 'Verbal-Linguistik',
        'spasial'         => 'Spasial',
        'musikal'         => 'Musikal',
        'kinestetik'      => 'Kinestetik',
        'interpersonal'   => 'Interpersonal',
        'intrapersonal'   => 'Intrapersonal',
        'naturalis'       => 'Naturalis',
    ];

    public function __construct(
        private readonly RekomendasiMapelService $rekomendasiService
    ) {}

    public function index(Request $request, ?Guru $guru = null): JsonResponse
    {
        $waliKelas  = $this->resolveWaliKelas($request, $guru);
        $kelasAktif = $this->resolveKelasBinaan($request, $waliKelas);
        if (!$waliKelas && $kelasAktif && $kelasAktif->waliKelas) {
            $waliKelas = $kelasAktif->waliKelas;
        }
        $semester   = max(3, min(6, (int) $request->query('semester', 3)));
        $search     = trim((string) $request->query('search', ''));
        $filterStat = trim((string) $request->query('status_rapor', ''));
        $perPage    = max(1, min(100, (int) $request->query('per_page', 5)));

        $siswaQuery = Siswa::with([
            'riwayatKelas.kelas',
            'minatProdi',
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'asesmenKarakteristik',
            'prestasiMurid',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
            'nilaiRapor'       => fn ($q) => $q->with('mataPelajaran'),
        ]);

        if ($kelasAktif) {
            $siswaQuery->whereHas('riwayatKelas', function ($q) use ($kelasAktif) {
                $q->where('kelas_id', $kelasAktif->id);
            });
        }

        if ($search !== '') {
            $siswaQuery->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%");
            });
        }

        $semuaSiswaKelas = $siswaQuery->orderBy('nama_lengkap')->get();

        foreach ($semuaSiswaKelas as $s) {
            if ($s->rekomendasiMapel->isEmpty()) {
                $this->rekomendasiService->generate($s);
                $s->load(['rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi')]);
            }
            $this->pastikanNilaiPilihanSemesterTersedia($s, $semester, $waliKelas);
        }

        $barisSemuaSiswa = $semuaSiswaKelas->values()->map(function (Siswa $s, int $idx) use ($semester, $kelasAktif) {
            return $this->formatBarisTabelSiswa($s, $idx + 1, $semester, $kelasAktif?->nama_kelas);
        });

        $barisTerfilter = $filterStat !== ''
            ? $barisSemuaSiswa->filter(fn (array $row) => $row['status_rapor']['kode'] === $filterStat)->values()
            : $barisSemuaSiswa;

        $page        = max(1, (int) $request->query('page', 1));
        $totalSiswa  = $barisTerfilter->count();
        $lastPage    = max(1, (int) ceil($totalSiswa / $perPage));
        $page        = min($page, $lastPage);
        $offset      = ($page - 1) * $perPage;

        $itemsHalaman = $barisTerfilter
            ->slice($offset, $perPage)
            ->values()
            ->map(function (array $row, int $i) use ($offset) {
                $noUrut = $offset + $i + 1;
                $row['no']       = str_pad((string) $noUrut, 2, '0', STR_PAD_LEFT);
                $row['no_angka'] = $noUrut;
                return $row;
            });

        $user = $request->user('sanctum') ?? $request->user();
        $namaKelasLabel = $kelasAktif?->nama_kelas ?? 'X-3';
        $namaWaliLabel  = $waliKelas?->nama_lengkap ?? $user?->nama_lengkap ?? 'Wali Kelas';
        $nipWaliLabel   = $waliKelas?->nip ?? ($user?->username ?: '-');

        $panelValidasi = $this->bangunPanelValidasiNilaiRapor(
            $semuaSiswaKelas,
            $semester,
            $namaKelasLabel,
            $waliKelas,
            $request->query('nilai_rapor_id') ? (int) $request->query('nilai_rapor_id') : null,
            $request->query('siswa_id') ? (int) $request->query('siswa_id') : null
        );

        return response()->json([
            'header_halaman' => [
                'judul'        => 'Pemantauan Kelas Binaan',
                'subjudul'     => 'Pantau perkembangan data akademik, profil, dan capaian belajar siswa di kelasmu',
                'info_bar'     => "Kelas: {$namaKelasLabel} • Wali Kelas: {$namaWaliLabel}",
                'semester'     => $semester,
                'kelas_binaan' => [
                    'id'           => $kelasAktif?->id,
                    'nama_kelas'   => $namaKelasLabel,
                    'tingkat'      => $kelasAktif?->tingkat ?? 'X',
                    'tahun_ajaran' => $kelasAktif?->tahun_ajaran ?? '2026/2027',
                ],
                'wali_kelas' => [
                    'guru_id'      => $waliKelas?->id,
                    'nama_lengkap' => $namaWaliLabel,
                    'nip'          => $nipWaliLabel,
                    'jabatan'      => $waliKelas?->jabatan ?? "Wali Kelas {$namaKelasLabel}",
                ],
                'daftar_kelas_tersedia' => ($waliKelas && $waliKelas->kelasBinaan->isNotEmpty()
                    ? $waliKelas->kelasBinaan->loadMissing('waliKelas')
                    : Kelas::with('waliKelas')->get()
                )->sortBy('nama_kelas', SORT_NATURAL)->values()->map(fn (Kelas $k) => [
                    'id'           => $k->id,
                    'nama_kelas'   => $k->nama_kelas,
                    'tingkat'      => $k->tingkat,
                    'tahun_ajaran' => $k->tahun_ajaran,
                    'wali_kelas'   => $k->waliKelas?->nama_lengkap ?? null,
                ]),
            ],

            'ringkasan_kelas' => [
                'total_siswa'             => $barisSemuaSiswa->count(),
                'profil_lengkap_100'      => $barisSemuaSiswa->filter(fn ($r) => $r['kelengkapan_profil']['lengkap'])->count(),
                'tervalidasi_rapor_fisik' => $barisSemuaSiswa->where('status_rapor.kode', 'tervalidasi')->count(),
                'antrean_cek'             => $barisSemuaSiswa->where('status_rapor.kode', 'antrean_cek')->count(),
                'perlu_revisi'            => $barisSemuaSiswa->where('status_rapor.kode', 'perlu_revisi')->count(),
            ],

            'daftar_siswa' => [
                'judul'    => 'Daftar Siswa',
                'subjudul' => 'Pantau kelengkapan profil, pemilihan mata pelajaran, dan status akademik siswa.',
                'items'    => $itemsHalaman,
                'meta'     => [
                    'current_page' => $page,
                    'last_page'    => $lastPage,
                    'per_page'     => $perPage,
                    'displayed'    => $itemsHalaman->count(),
                    'total'        => $totalSiswa,
                    'label_footer' => "Menampilkan {$itemsHalaman->count()} dari {$totalSiswa} siswa rombel binaan {$namaKelasLabel}",
                ],
            ],

            'validasi_nilai_rapor_fisik' => $panelValidasi,
        ]);
    }

    public function showProfilSiswa(Request $request, Siswa $siswa): JsonResponse
    {
        $semester = max(3, min(6, (int) $request->query('semester', 3)));

        if ($siswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($siswa);
        }

        $siswa->load([
            'riwayatKelas.kelas',
            'minatProdi',
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'asesmenKarakteristik',
            'prestasiMurid',
            'hobi',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
            'nilaiRapor'       => fn ($q) => $q->with('mataPelajaran'),
        ]);

        $waliKelas = $this->resolveWaliKelas($request);
        $this->pastikanNilaiPilihanSemesterTersedia($siswa, $semester, $waliKelas);

        $namaKelas = $siswa->riwayatKelas->last()?->kelas?->nama_kelas ?? 'X-3';
        $kelengkapan = $this->hitungKelengkapanProfil($siswa);

        $mapelPilihan = $siswa->rekomendasiMapel
            ->take(4)
            ->values()
            ->map(fn ($r, int $idx) => [
                'urutan'            => $idx + 1,
                'mata_pelajaran_id' => $r->mata_pelajaran_id,
                'nama_mapel'        => $r->mataPelajaran?->nama_mapel ?? '-',
                'kelompok'          => $r->mataPelajaran?->kelompok,
                'skor_rekomendasi'  => round((float) $r->skor_rekomendasi, 1),
                'terpilih'          => true,
            ]);

        $riasecInfo = $this->formatRiasecRingkas($siswa);
        $miInfo     = $this->formatMiRingkas($siswa);

        $prestasiList = $siswa->prestasiMurid
            ->sortByDesc('tahun')
            ->values()
            ->map(function ($p) {
                $penyelenggara = $p->penyelenggara ?: ($p->tingkat ? "Tingkat {$p->tingkat}" : 'Disdik Kota Malang');
                return [
                    'id'                  => $p->id,
                    'judul'               => $p->nama_kompetisi ?: $p->jenis_prestasi,
                    'nama_kompetisi'      => $p->nama_kompetisi ?: $p->jenis_prestasi,
                    'jenis_prestasi'      => $p->jenis_prestasi,
                    'penyelenggara'       => $penyelenggara,
                    'label_penyelenggara' => str_starts_with(strtolower($penyelenggara), 'diselenggarakan')
                        ? $penyelenggara
                        : "Diselenggarakan oleh {$penyelenggara}",
                    'tingkat'             => $p->tingkat,
                    'bulan'               => $p->bulan,
                    'tahun'               => $p->tahun,
                    'kategori'            => $p->kategori,
                    'deskripsi'           => $p->deskripsi,
                ];
            });

        $nilaiPilihanSemester = $siswa->nilaiRapor
            ->where('semester', $semester)
            ->filter(fn (NilaiRapor $n) => (bool) $n->mataPelajaran?->tersedia_sebagai_pilihan)
            ->values()
            ->map(fn (NilaiRapor $n) => $this->formatItemValidasiNilai($n, $siswa, $namaKelas, $waliKelas));

        return response()->json([
            'judul_modal' => 'DETAIL PROFIL SISWA',
            'identitas'   => [
                'siswa_id'           => $siswa->id,
                'nama_lengkap'       => $siswa->nama_lengkap,
                'nama_panggilan'     => $siswa->nama_panggilan,
                'inisial'            => $siswa->inisial,
                'foto_profil_url'    => $siswa->foto_profil_url,
                'nisn'               => $siswa->nisn,
                'label_nisn'         => "NISN: {$siswa->nisn}",
                'nis'                => $siswa->nis,
                'kelas'              => $namaKelas,
                'badge_kelas'        => "Kelas {$namaKelas}",
                'kelengkapan_profil' => $kelengkapan,
            ],
            'mapel_pilihan'   => $mapelPilihan,
            'minat_dan_bakat' => [
                'riasec'             => $riasecInfo,
                'kecerdasan_majemuk' => $miInfo,
            ],
            'prestasi_siswa'          => $prestasiList,
            'nilai_rapor_mapel_pilihan' => $nilaiPilihanSemester,
        ]);
    }

    public function showValidasiItem(Request $request, NilaiRapor $nilaiRapor): JsonResponse
    {
        $nilaiRapor->load(['mataPelajaran', 'siswa.riwayatKelas.kelas']);
        $siswa     = $nilaiRapor->siswa;
        $namaKelas = $siswa?->riwayatKelas?->last()?->kelas?->nama_kelas ?? 'X-3';
        $waliKelas = $this->resolveWaliKelas($request);

        return response()->json([
            'item_validasi' => $this->formatItemValidasiNilai($nilaiRapor, $siswa, $namaKelas, $waliKelas),
        ]);
    }

    public function setujuiNilai(Request $request, NilaiRapor $nilaiRapor): JsonResponse
    {
        $validated = $request->validate([
            'nilai_final_disetujui' => 'nullable|numeric|min:0|max:100',
            'nilai_terverifikasi'   => 'nullable|numeric|min:0|max:100',
            'catatan_wali_kelas'    => 'nullable|string|max:500',
        ]);

        $nilaiRapor->load(['mataPelajaran', 'siswa.riwayatKelas.kelas']);
        $waliKelas = $this->resolveWaliKelas($request);
        $currUser  = $request->user('sanctum') ?? $request->user();
        $namaWali  = $waliKelas?->nama_lengkap ?? $currUser?->nama_lengkap ?? 'Wali Kelas';
        $nipWali   = $waliKelas?->nip ?? ($currUser?->username ?: '-');

        // Nilai final yang disahkan (prioritas dari request, lalu nilai_input_siswa / nilai_akhir)
        $nilaiFinal = round((float) (
            $validated['nilai_final_disetujui']
            ?? $validated['nilai_terverifikasi']
            ?? $nilaiRapor->nilai_input_siswa
            ?? $nilaiRapor->nilai_akhir
        ), 2);

        $nilaiRapor->update([
            'nilai_akhir'         => $nilaiFinal,
            'nilai_input_siswa'   => $nilaiFinal,
            'nilai_terverifikasi' => $nilaiFinal,
            'status_validasi'     => 'tervalidasi',
            'catatan_wali_kelas'  => $validated['catatan_wali_kelas'] ?? null,
            'nama_wali_kelas'     => $namaWali,
            'divalidasi_oleh'     => $waliKelas?->id,
            'divalidasi_pada'     => now(),
            'tenggat_revisi'      => null,
            'diperbarui_pada'     => now(),
        ]);

        $siswa     = $nilaiRapor->siswa;
        $namaKelas = $siswa?->riwayatKelas?->last()?->kelas?->nama_kelas ?? 'X-3';

        return response()->json([
            'message'          => 'Nilai input digital siswa berhasil disahkan menjadi "Tervalidasi Rapor Fisik".',
            'status_validasi'  => 'tervalidasi',
            'label_status'     => 'Tervalidasi Rapor Fisik',
            'ringkasan_berkas' => [
                'nama_siswa'            => $siswa?->nama_lengkap,
                'nisn_dan_kelas'        => "NISN: {$siswa?->nisn} - Kelas {$namaKelas}",
                'mata_pelajaran'        => $nilaiRapor->mataPelajaran?->nama_mapel,
                'nilai_final_disetujui' => number_format($nilaiFinal, 1, '.', ''),
                'label_nilai_final'     => number_format($nilaiFinal, 1, '.', '') . '/100',
                'wali_kelas_pengesah'   => $namaWali,
                'nip_wali_kelas'        => "NIP. {$nipWali}",
                'divalidasi_pada'       => now()->format('Y-m-d H:i:s'),
            ],
            'item_validasi' => $this->formatItemValidasiNilai($nilaiRapor->fresh(['mataPelajaran', 'siswa']), $siswa, $namaKelas, $waliKelas),
        ]);
    }

    public function mintaRevisi(Request $request, NilaiRapor $nilaiRapor): JsonResponse
    {
        $validated = $request->validate([
            'nilai_sesuai_rapor'  => 'required_without:nilai_terverifikasi|nullable|numeric|min:0|max:100',
            'nilai_terverifikasi' => 'required_without:nilai_sesuai_rapor|nullable|numeric|min:0|max:100',
            'catatan_koreksi'     => 'required_without:catatan_wali_kelas|nullable|string|max:1000',
            'catatan_wali_kelas'  => 'required_without:catatan_koreksi|nullable|string|max:1000',
            'tenggat_revisi'      => 'nullable|date',
        ], [
            'nilai_sesuai_rapor.required_without' => 'Nilai sesuai rapor fisik wajib diisi.',
            'catatan_koreksi.required_without'    => 'Catatan koreksi Wali Kelas wajib diisi.',
        ]);

        $nilaiRapor->load(['mataPelajaran', 'siswa.riwayatKelas.kelas']);
        $waliKelas = $this->resolveWaliKelas($request);
        $currUser  = $request->user('sanctum') ?? $request->user();
        $namaWali  = $waliKelas?->nama_lengkap ?? $currUser?->nama_lengkap ?? 'Wali Kelas';

        $nilaiInputSiswa  = round((float) ($nilaiRapor->nilai_input_siswa ?? $nilaiRapor->nilai_akhir), 2);
        $nilaiSesuaiRapor = round((float) ($validated['nilai_sesuai_rapor'] ?? $validated['nilai_terverifikasi']), 2);
        $catatanKoreksi   = trim((string) ($validated['catatan_koreksi'] ?? $validated['catatan_wali_kelas']));
        $tenggatRevisi    = !empty($validated['tenggat_revisi'])
            ? Carbon::parse($validated['tenggat_revisi'])->format('Y-m-d')
            : Carbon::now()->addDays(3)->format('Y-m-d');

        $nilaiRapor->update([
            'nilai_input_siswa'   => $nilaiInputSiswa,
            'nilai_terverifikasi' => $nilaiSesuaiRapor,
            'status_validasi'     => 'perlu_koreksi',
            'catatan_wali_kelas'  => $catatanKoreksi,
            'nama_wali_kelas'     => $namaWali,
            'divalidasi_oleh'     => $waliKelas?->id,
            'divalidasi_pada'     => now(),
            'tenggat_revisi'      => $tenggatRevisi,
            'diperbarui_pada'     => now(),
        ]);

        $siswa     = $nilaiRapor->siswa;
        $namaKelas = $siswa?->riwayatKelas?->last()?->kelas?->nama_kelas ?? 'X-3';

        return response()->json([
            'message'         => 'Permintaan revisi nilai rapor berhasil dikirimkan ke siswa.',
            'status_validasi' => 'perlu_koreksi',
            'label_status'    => 'Perlu Revisi',
            'item_validasi'   => $this->formatItemValidasiNilai($nilaiRapor->fresh(['mataPelajaran', 'siswa']), $siswa, $namaKelas, $waliKelas),
        ]);
    }

    public function updateBukuRapor(Request $request, NilaiRapor $nilaiRapor): JsonResponse
    {
        $validated = $request->validate([
            'buku_rapor' => 'required|numeric|min:0|max:100',
        ]);

        $bukuRapor  = round((float) $validated['buku_rapor'], 1);
        $inputSiswa = (float) ($nilaiRapor->nilai_input_siswa ?? $nilaiRapor->nilai_akhir);
        $adaSelisih = abs($inputSiswa - $bukuRapor) >= 0.1;

        $nilaiRapor->update([
            'nilai_terverifikasi' => $bukuRapor,
            'status_validasi'     => $adaSelisih ? 'perlu_koreksi' : 'tervalidasi',
            'diperbarui_pada'     => now(),
        ]);

        return response()->json([
            'message'     => "Nilai rapor fisik mata pelajaran {$nilaiRapor->mataPelajaran?->nama_mapel} berhasil diperbarui.",
            'nilai_rapor' => $nilaiRapor->fresh('mataPelajaran'),
        ]);
    }

    public function validasiSemuaNilaiSiswa(Request $request, Siswa $siswa): JsonResponse
    {
        $semester  = max(3, min(6, (int) $request->input('semester', 3)));
        $waliKelas = $this->resolveWaliKelas($request);
        $currUser  = $request->user('sanctum') ?? $request->user();
        $namaWali  = $waliKelas?->nama_lengkap ?? $currUser?->nama_lengkap ?? 'Wali Kelas';

        $this->pastikanNilaiPilihanSemesterTersedia($siswa, $semester, $waliKelas);

        $daftarNilai = NilaiRapor::with('mataPelajaran')
            ->where('siswa_id', $siswa->id)
            ->where('semester', $semester)
            ->whereHas('mataPelajaran', fn ($q) => $q->where('tersedia_sebagai_pilihan', true))
            ->get();

        DB::transaction(function () use ($daftarNilai, $waliKelas, $namaWali) {
            foreach ($daftarNilai as $n) {
                $nilaiFinal = (float) ($n->nilai_terverifikasi ?? $n->nilai_input_siswa ?? $n->nilai_akhir);
                $n->update([
                    'nilai_akhir'         => $nilaiFinal,
                    'nilai_input_siswa'   => $nilaiFinal,
                    'nilai_terverifikasi' => $nilaiFinal,
                    'status_validasi'     => 'tervalidasi',
                    'catatan_wali_kelas'  => null,
                    'nama_wali_kelas'     => $namaWali,
                    'divalidasi_oleh'     => $waliKelas?->id,
                    'divalidasi_pada'     => now(),
                    'tenggat_revisi'      => null,
                    'diperbarui_pada'     => now(),
                ]);
            }
        });

        return response()->json([
            'message'        => "Seluruh nilai rapor mata pelajaran pilihan {$siswa->nama_lengkap} (Semester {$semester}) berhasil disahkan menjadi Tervalidasi Rapor Fisik.",
            'siswa_id'       => $siswa->id,
            'nama_siswa'     => $siswa->nama_lengkap,
            'semester'       => $semester,
            'jumlah_disahkan'=> $daftarNilai->count(),
        ]);
    }

    protected function formatBarisTabelSiswa(Siswa $siswa, int $noUrut, int $semester, ?string $namaKelasDefault = null): array
    {
        $namaKelas   = $siswa->riwayatKelas->last()?->kelas?->nama_kelas ?? $namaKelasDefault ?? 'X-3';
        $kelengkapan = $this->hitungKelengkapanProfil($siswa);

        $top4Rekomendasi = $siswa->rekomendasiMapel->take(4)->values();
        $jmlMapel        = min(4, max($top4Rekomendasi->count(), 4));

        $nilaiPilihan = $siswa->nilaiRapor
            ->where('semester', $semester)
            ->filter(fn (NilaiRapor $n) => (bool) $n->mataPelajaran?->tersedia_sebagai_pilihan)
            ->values();

        $rataRata = $nilaiPilihan->isNotEmpty()
            ? round((float) $nilaiPilihan->avg('nilai_akhir'), 2)
            : null;

        $adaPerluKoreksi = $nilaiPilihan->contains(fn (NilaiRapor $n) => $n->status_validasi === 'perlu_koreksi');
        $adaMenunggu     = $nilaiPilihan->contains(fn (NilaiRapor $n) => $n->status_validasi === 'menunggu_validasi' || ($n->status_validasi === 'draft' && (float) ($n->nilai_input_siswa ?? $n->nilai_akhir) > 0));
        $semuaValid      = $nilaiPilihan->isNotEmpty()
            && $nilaiPilihan->every(fn (NilaiRapor $n) => $n->status_validasi === 'tervalidasi' && (float) ($n->nilai_terverifikasi ?? $n->nilai_akhir) > 0);

        if ($semuaValid) {
            $statusRapor = [
                'kode'        => 'tervalidasi',
                'label'       => 'Tervalidasi Rapor Fisik',
                'warna_badge' => 'green',
            ];
        } elseif ($adaPerluKoreksi) {
            $statusRapor = [
                'kode'        => 'perlu_revisi',
                'label'       => 'Perlu Revisi',
                'warna_badge' => 'rose',
                'sub_status'  => 'perlu_revisi',
            ];
        } elseif ($adaMenunggu) {
            $statusRapor = [
                'kode'        => 'antrean_cek',
                'label'       => 'Antrean Cek',
                'warna_badge' => 'amber',
                'sub_status'  => 'menunggu_validasi',
            ];
        } else {
            $statusRapor = [
                'kode'        => 'belum_diisi',
                'label'       => 'Belum Diisi',
                'warna_badge' => 'slate',
            ];
        }

        $semestersSubmitted = $siswa->nilaiRapor
            ->filter(fn (NilaiRapor $n) => (float) ($n->nilai_input_siswa ?? $n->nilai_akhir) > 0)
            ->pluck('semester')
            ->unique()
            ->sort()
            ->values()
            ->all();

        $itemPrioritas = $nilaiPilihan->first(fn (NilaiRapor $n) => $n->status_validasi !== 'tervalidasi')
            ?? $nilaiPilihan->first();

        $top4MapelIds = $siswa->ambilPaket4MapelSk()->pluck('id')->take(4)->values();
        if ($top4MapelIds->isEmpty()) {
            $top4MapelIds = $top4Rekomendasi->pluck('mata_pelajaran_id')->take(4)->values();
        }

        $daftarNilaiPilihan = $siswa->nilaiRapor
            ->where('semester', $semester)
            ->whereIn('mata_pelajaran_id', $top4MapelIds->all())
            ->values()
            ->map(function (NilaiRapor $n) {
                $nilaiInput = round((float) ($n->nilai_input_siswa ?? $n->nilai_akhir), 1);
                $nilaiBuku  = round((float) ($n->nilai_terverifikasi ?? $nilaiInput), 1);
                $selisih    = round($nilaiInput - $nilaiBuku, 1);
                $adaSelisih = abs($selisih) >= 0.1;

                return [
                    'id'                 => $n->id,
                    'mata_pelajaran_id'  => $n->mata_pelajaran_id,
                    'nama_mapel'         => $n->mataPelajaran?->nama_mapel ?? '-',
                    'input_mandiri'      => $nilaiInput,
                    'buku_rapor'         => $nilaiBuku,
                    'selisih'            => $selisih,
                    'ada_selisih'        => $adaSelisih,
                    'status_validasi'    => $n->status_validasi ?? 'menunggu_validasi',
                    'tanggal_input'      => ($n->diperbarui_pada ?? now())->format('d/m/Y'),
                    'catatan_wali_kelas' => $n->catatan_wali_kelas,
                ];
            })->values();

        return [
            'no'                 => str_pad((string) $noUrut, 2, '0', STR_PAD_LEFT),
            'no_angka'           => $noUrut,
            'siswa_id'           => $siswa->id,
            'nama_lengkap'       => $siswa->nama_lengkap,
            'inisial'            => $siswa->inisial,
            'foto_profil_url'    => $siswa->foto_profil_url,
            'nisn'               => $siswa->nisn,
            'label_nisn'         => "NISN: {$siswa->nisn}",
            'nis'                => $siswa->nis,
            'kelas'              => $namaKelas,
            'kelengkapan_profil' => $kelengkapan,
            'mapel_pilihan'      => [
                'jumlah_diambil' => $jmlMapel,
                'kuota_mapel'    => 4,
                'label'          => "{$jmlMapel}/4 Mapel",
                'daftar_mapel'   => $top4Rekomendasi->map(fn ($r) => $r->mataPelajaran?->nama_mapel)->filter()->values(),
            ],
            'rata_rata'            => $rataRata,
            'rata_rata_formatted'  => $rataRata !== null ? number_format($rataRata, 2, '.', '') : '-',
            'semester'             => (int) $semester,
            'label_semester'       => "Semester {$semester}",
            'daftar_semester_terisi' => $semestersSubmitted,
            'status_rapor'         => $statusRapor,
            'nilai_rapor_aktif_id' => $itemPrioritas?->id,
            'daftar_nilai_pilihan' => $daftarNilaiPilihan,
            'tindakan'             => [
                'label'    => 'Tinjau Profil',
                'siswa_id' => $siswa->id,
            ],
        ];
    }

    protected function bangunPanelValidasiNilaiRapor(
        Collection $semuaSiswaKelas,
        int $semester,
        string $namaKelas,
        ?Guru $waliKelas,
        ?int $targetNilaiRaporId = null,
        ?int $targetSiswaId = null
    ): array {
        $antreanItems = collect();
        $semuaItems   = collect();

        foreach ($semuaSiswaKelas as $siswa) {
            $nilaiPilihan = $siswa->nilaiRapor
                ->where('semester', $semester)
                ->filter(fn (NilaiRapor $n) => (bool) $n->mataPelajaran?->tersedia_sebagai_pilihan)
                ->values();

            foreach ($nilaiPilihan as $n) {
                $formatted = $this->formatItemValidasiNilai($n, $siswa, $namaKelas, $waliKelas);
                $semuaItems->push($formatted);

                if ($n->status_validasi !== 'tervalidasi') {
                    $antreanItems->push($formatted);
                }
            }
        }

        $daftarTarget = $antreanItems->isNotEmpty() ? $antreanItems : $semuaItems;

        $itemAktif = null;
        $posisi    = 1;

        if ($targetNilaiRaporId) {
            $idx = $daftarTarget->search(fn ($item) => $item['nilai_rapor_id'] === $targetNilaiRaporId);
            if ($idx !== false) {
                $itemAktif = $daftarTarget->get($idx);
                $posisi    = $idx + 1;
            } else {
                $itemAktif = $semuaItems->firstWhere('nilai_rapor_id', $targetNilaiRaporId);
            }
        } elseif ($targetSiswaId) {
            $idx = $daftarTarget->search(fn ($item) => $item['siswa_id'] === $targetSiswaId);
            if ($idx !== false) {
                $itemAktif = $daftarTarget->get($idx);
                $posisi    = $idx + 1;
            } else {
                $itemAktif = $semuaItems->firstWhere('siswa_id', $targetSiswaId);
            }
        }

        if (!$itemAktif && $daftarTarget->isNotEmpty()) {
            $idxSelisih = $daftarTarget->search(fn ($item) => $item['komparasi_nilai']['ada_selisih'] === true);
            if ($idxSelisih !== false) {
                $itemAktif = $daftarTarget->get($idxSelisih);
                $posisi    = $idxSelisih + 1;
            } else {
                $itemAktif = $daftarTarget->first();
                $posisi    = 1;
            }
        }

        $totalAntrean = max(1, $antreanItems->count());
        $posisiLabel  = min($posisi, $totalAntrean);

        return [
            'judul'          => 'Validasi Nilai Rapor Fisik',
            'subjudul'       => 'Verifikasi side-by-side legger fisik sekolah vs inputan siswa',
            'posisi_antrean' => $antreanItems->isEmpty() ? 0 : $posisiLabel,
            'total_antrean'  => $antreanItems->count(),
            'label_antrean'  => $antreanItems->isEmpty()
                ? 'Antrean: 0 dari 0'
                : "Antrean: {$posisiLabel} dari {$totalAntrean}",
            'item_aktif'     => $itemAktif,
            'daftar_antrean' => $antreanItems->values(),
        ];
    }

    protected function formatItemValidasiNilai(
        NilaiRapor $nilaiRapor,
        ?Siswa $siswa,
        string $namaKelas,
        ?Guru $waliKelas = null
    ): array {
        $namaMapel       = $nilaiRapor->mataPelajaran?->nama_mapel ?? '-';
        $nilaiInputSiswa = round((float) ($nilaiRapor->nilai_input_siswa ?? $nilaiRapor->nilai_akhir), 1);
        $nilaiBukuRapor  = round((float) ($nilaiRapor->nilai_terverifikasi ?? $nilaiInputSiswa), 1);
        $selisihPoin     = round($nilaiInputSiswa - $nilaiBukuRapor, 1);
        $adaSelisih      = abs($selisihPoin) >= 0.1;

        $tandaSelisih = $selisihPoin > 0 ? '+' : '';
        $labelSelisih = $adaSelisih
            ? "Selisih: {$tandaSelisih}" . number_format($selisihPoin, 1, '.', '') . ' Poin'
            : 'Sesuai Rapor (0.0 Poin)';

        $keteranganSelisih = match (true) {
            $selisihPoin < -0.05 => 'Nilai sebelumnya lebih rendah dari nilai sesuai rapor fisik.',
            $selisihPoin > 0.05  => 'Nilai input mandiri siswa lebih tinggi dari nilai sesuai rapor fisik.',
            default              => 'Nilai input mandiri siswa sudah sesuai dengan nilai pada Buku Rapor fisik.',
        };

        $tanggalInput = ($nilaiRapor->diperbarui_pada ?? Carbon::now())->format('d/m/Y');
        $namaWali     = $waliKelas?->nama_lengkap ?? $nilaiRapor->nama_wali_kelas ?? 'Wali Kelas';
        $nipWali      = $waliKelas?->nip ?? '-';

        return [
            'nilai_rapor_id'      => $nilaiRapor->id,
            'siswa_id'            => $siswa?->id,
            'nama_siswa'          => $siswa?->nama_lengkap,
            'inisial_siswa'       => $siswa?->inisial ?? 'SM',
            'foto_profil_url'     => $siswa?->foto_profil_url,
            'nisn'                => $siswa?->nisn,
            'kelas'               => $namaKelas,
            'label_sub_identitas' => "NISN: {$siswa?->nisn} • Kelas {$namaKelas}",
            'semester'            => (int) $nilaiRapor->semester,
            'label_semester'      => "Semester {$nilaiRapor->semester}",
            'mata_pelajaran_id'   => $nilaiRapor->mata_pelajaran_id,
            'nama_mapel'          => $namaMapel,
            'label_mapel'         => 'MATA PELAJARAN: ' . strtoupper($namaMapel),
            'status_validasi'     => $nilaiRapor->status_validasi ?? 'menunggu_validasi',

            'komparasi_nilai' => [
                'input_mandiri' => [
                    'judul'           => 'INPUT MANDIRI',
                    'nilai'           => $nilaiInputSiswa,
                    'nilai_formatted' => number_format($nilaiInputSiswa, 1, '.', ''),
                    'tanggal_input'   => $tanggalInput,
                    'label_bawah'     => "Oleh Siswa ({$tanggalInput})",
                ],
                'buku_rapor' => [
                    'judul'           => 'BUKU RAPOR',
                    'nilai'           => $nilaiBukuRapor,
                    'nilai_formatted' => number_format($nilaiBukuRapor, 1, '.', ''),
                    'label_bawah'     => 'Sesuai Rapor',
                ],
                'selisih_poin'        => $selisihPoin,
                'ada_selisih'         => $adaSelisih,
                'label_selisih'       => $labelSelisih,
                'judul_alert_selisih' => $adaSelisih
                    ? "Terdapat Selisih {$tandaSelisih}" . number_format($selisihPoin, 1, '.', '') . ' Poin'
                    : 'Tidak Terdapat Selisih Nilai',
                'keterangan_selisih'  => $keteranganSelisih,
            ],

            'bukti_rapor_url'    => $nilaiRapor->bukti_rapor
                ? asset('storage/' . ltrim($nilaiRapor->bukti_rapor, '/'))
                : null,
            'catatan_wali_kelas' => $nilaiRapor->catatan_wali_kelas,
            'tenggat_revisi'     => $nilaiRapor->tenggat_revisi?->format('Y-m-d'),

            'modal_konfirmasi_validasi' => [
                'judul_modal' => 'KONFIRMASI VALIDASI NILAI RAPOR FISIK',
                'pesan_info'  => 'Nilai input digital siswa akan disahkan dan status diperbarui menjadi "Tervalidasi Rapor Fisik".',
                'ringkasan_berkas_siswa' => [
                    'nama_siswa'            => $siswa?->nama_lengkap,
                    'nisn_dan_kelas'        => "NISN: {$siswa?->nisn} - Kelas {$namaKelas}",
                    'mata_pelajaran'        => $namaMapel,
                    'nilai_final_disetujui' => number_format($nilaiInputSiswa, 1, '.', ''),
                    'label_nilai_final'     => number_format($nilaiInputSiswa, 1, '.', '') . '/100',
                    'wali_kelas_pengesah'   => $namaWali,
                    'nip_wali_kelas'        => "NIP. {$nipWali}",
                ],
            ],

            'modal_perbaikan_nilai_rapor' => [
                'judul_modal'     => 'PERBAIKAN NILAI RAPOR',
                'mata_pelajaran'  => $namaMapel,
                'identitas_siswa' => [
                    'nama_siswa'         => $siswa?->nama_lengkap,
                    'nisn_dan_semester'  => "NISN: {$siswa?->nisn} • Semester {$nilaiRapor->semester}",
                    'kelas'              => "KELAS {$namaKelas}",
                ],
                'hasil_komparasi_verifikasi' => [
                    'nilai_sebelumnya'   => number_format($nilaiInputSiswa, 1, '.', ''),
                    'nilai_sesuai_rapor' => number_format($nilaiBukuRapor, 1, '.', ''),
                    'selisih_poin'       => $selisihPoin,
                    'judul_alert'        => $adaSelisih
                        ? "Terdapat Selisih {$tandaSelisih}" . number_format($selisihPoin, 1, '.', '') . ' Poin'
                        : 'Tidak Terdapat Selisih Nilai',
                    'pesan_alert'        => $keteranganSelisih,
                ],
                'catatan_koreksi_wali_kelas' => $nilaiRapor->catatan_wali_kelas
                    ?? "Terdapat perbedaan data (fisik rapor: {$nilaiBukuRapor}, sistem: {$nilaiInputSiswa}). Mohon perbaiki sesuai Buku Rapor resmi sekolah.",
            ],
        ];
    }

    protected function hitungKelengkapanProfil(Siswa $siswa): array
    {
        $poin = 0;
        $maks = 5;

        if (!empty($siswa->nama_lengkap) && !empty($siswa->nisn)) {
            $poin++;
        }
        if (!empty($siswa->jenis_kelamin) || !empty($siswa->tempat_lahir)) {
            $poin++;
        }
        if ($siswa->minatProdi->isNotEmpty()) {
            $poin++;
        }
        if ($siswa->asesmenRiasec->isNotEmpty() || $siswa->asesmenKarakteristik->isNotEmpty()) {
            $poin++;
        }
        if ($siswa->rekomendasiMapel->isNotEmpty()) {
            $poin++;
        }

        $persen  = (int) round(($poin / $maks) * 100);
        $lengkap = $persen >= 80;

        return [
            'persentase'  => $lengkap ? 100 : $persen,
            'lengkap'     => $lengkap,
            'label'       => $lengkap ? 'Lengkap 100%' : 'Data Belum Lengkap',
            'warna_badge' => $lengkap ? 'green' : 'red',
        ];
    }

    protected function formatRiasecRingkas(Siswa $siswa): array
    {
        $riasec   = $siswa->asesmenRiasec->last();
        $karakter = $siswa->asesmenKarakteristik->last();
        $kode     = strtoupper(trim((string) ($riasec?->kode_hasil ?? $karakter?->kode_riasec ?? 'IR')));

        $dimensi = [];
        $tokens = preg_split('/[,;\/&|\s\-]+/', $kode) ?: [];
        foreach ($tokens as $tok) {
            $tok = trim($tok);
            if ($tok === '') {
                continue;
            }
            if (isset(self::RIASEC_LABEL[$tok])) {
                $dimensi[] = self::RIASEC_LABEL[$tok];
            } elseif (preg_match('/^[RIASEC]+$/', $tok)) {
                foreach (str_split($tok) as $huruf) {
                    if (isset(self::RIASEC_LABEL[$huruf])) {
                        $dimensi[] = self::RIASEC_LABEL[$huruf];
                    }
                }
            }
        }

        if (empty($dimensi)) {
            $dimensi = ['Investigative', 'Realistic'];
        }

        $semuaDimensi = array_values(array_unique($dimensi));

        return [
            'kode_riasec'   => $kode,
            'dimensi_utama' => $semuaDimensi,
            'label'         => implode(' - ', $semuaDimensi),
        ];
    }

    protected function formatMiRingkas(Siswa $siswa): array
    {
        $miTop = $siswa->asesmenMultipleIntelligence
            ->sortByDesc('skor')
            ->take(2)
            ->values();

        $daftarLabel = $miTop->map(function ($m) {
            $key = strtolower(trim((string) $m->jenis_kecerdasan));
            return self::MI_LABEL[$key] ?? ucwords(str_replace('_', '-', $key));
        })->values()->all();

        if (empty($daftarLabel)) {
            $dominan = $siswa->asesmenKarakteristik->last()?->kecerdasan_majemuk_dominan;
            $daftarLabel = $dominan
                ? [self::MI_LABEL[strtolower($dominan)] ?? $dominan, 'Spasial']
                : ['Logis-Matematis', 'Spasial'];
        }

        return [
            'dominan'      => $daftarLabel[0] ?? 'Logis-Matematis',
            'daftar_label' => $daftarLabel,
        ];
    }

    protected function pastikanNilaiPilihanSemesterTersedia(Siswa $siswa, int $semester, ?Guru $waliKelas = null): void
    {
        if ($siswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($siswa);
        }
        // Catatan: Nilai semester 3 ke atas hanya ada jika siswa telah menginputnya secara mandiri.
        // Tidak lagi membuat baris nilai dummy otomatis agar data konsisten dengan inputan riil siswa.
    }

    protected function resolveWaliKelas(Request $request, ?Guru $guru = null): ?Guru
    {
        if ($guru && $guru->exists) {
            return $guru->load('kelasBinaan');
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user) {
            if ($user->guru) {
                return $user->guru->load('kelasBinaan');
            }
            $guruByUserId = Guru::with('kelasBinaan')->where('user_id', $user->id)->first();
            if ($guruByUserId) {
                return $guruByUserId;
            }
            if (!empty($user->username)) {
                $guruByNip = Guru::with('kelasBinaan')->where('nip', $user->username)->first();
                if ($guruByNip) {
                    return $guruByNip;
                }
            }
        }

        if ($request->filled('guru_id')) {
            return Guru::with('kelasBinaan')->find((int) $request->input('guru_id'));
        }

        if ($request->filled('kelas')) {
            $k = Kelas::with('waliKelas')->where('nama_kelas', trim((string) $request->input('kelas')))->first();
            if ($k && $k->waliKelas) {
                return $k->waliKelas->load('kelasBinaan');
            }
        }

        return Guru::with('kelasBinaan')->first();
    }

    protected function resolveKelasBinaan(Request $request, ?Guru $waliKelas = null): ?Kelas
    {
        if ($request->filled('kelas_id')) {
            $k = Kelas::find((int) $request->query('kelas_id'));
            if ($k) {
                return $k;
            }
        }

        if ($request->filled('kelas')) {
            $k = Kelas::where('nama_kelas', trim((string) $request->query('kelas')))->first();
            if ($k) {
                return $k;
            }
        }

        if ($waliKelas) {
            if ($waliKelas->kelasBinaan->isNotEmpty()) {
                return $waliKelas->kelasBinaan->sortBy('nama_kelas', SORT_NATURAL)->first();
            }

            $kelasByWali = Kelas::where('wali_kelas_id', $waliKelas->id)->first();
            if ($kelasByWali) {
                return $kelasByWali;
            }

            if (preg_match('/(?:Wali\s+Kelas\s+)([X|XI|XII][\w\-]*)/i', (string) $waliKelas->jabatan, $matches)) {
                $namaKelasJabatan = trim($matches[1]);
                $kelasByJabatan = Kelas::where('nama_kelas', $namaKelasJabatan)->first();
                if ($kelasByJabatan) {
                    return $kelasByJabatan;
                }
            }
        }

        return Kelas::whereHas('riwayatKelas')->orderBy('id')->first()
            ?? Kelas::orderBy('id')->first();
    }
}

