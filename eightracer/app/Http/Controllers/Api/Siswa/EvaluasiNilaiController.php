<?php

namespace App\Http\Controllers\Api\Siswa;

use App\Http\Controllers\Controller;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\Siswa;
use App\Services\RekomendasiMapelService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EvaluasiNilaiController extends Controller
{
    public function __construct(
        private readonly RekomendasiMapelService $rekomendasiService
    ) {}

    public function index(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $semester = max(3, min(6, (int) $request->query('semester', 3)));

        // Jika Surat Rekomendasi belum divalidasi oleh Guru BK / Admin, halaman evaluasi masih terkunci.
        if (!$targetSiswa->apakahSkSudahTerbit()) {
            $kontrolAkses = $targetSiswa->kontrolAksesMenu();
            $kelasAktif   = $targetSiswa->riwayatKelas->last()?->kelas?->nama_kelas ?? 'X';

            return response()->json([
                'header_portal' => [
                    'siswa_id'       => $targetSiswa->id,
                    'sapaan'         => "Halo, {$targetSiswa->nama_lengkap}",
                    'subjudul'       => 'Selamat datang di portal akademikmu',
                    'nama_lengkap'   => $targetSiswa->nama_lengkap,
                    'nisn'           => $targetSiswa->nisn,
                    'nis'            => $targetSiswa->nis,
                    'kelas'          => $kelasAktif,
                    'tingkat_kelas'  => $targetSiswa->deteksiTingkatKelas(),
                    'fase_kurikulum' => $targetSiswa->deteksiFaseKurikulum(),
                ],
                'kontrol_akses'                => $kontrolAkses,
                'akses_input_mandiri'          => false,
                'form_input_mandiri_terkunci'  => true,
                'status_evaluasi'              => 'BELUM_DIVALIDASI',
                'judul_halaman'                => 'Evaluasi Nilai Mapel Pilihan (Menunggu Validasi SK)',
                'subjudul_halaman'             => $kontrolAkses['keterangan_akses'],
                'semester_aktif'               => $semester,
                'opsi_semester'                => [],
                'tahapan_validasi'             => [],
                'catatan_perbaikan_wali_kelas' => ['tampilkan_banner' => false],
                'daftar_nilai_pilihan'         => [],
            ]);
        }

        $daftarNilai = $this->ambilAtauInisialisasiNilaiPilihan($targetSiswa, $semester);

        return response()->json($this->formatHalamanEvaluasi($targetSiswa, $daftarNilai, $semester));
    }

    public function simpanDraft(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        return $this->prosesSimpanNilai($request, $siswa, 'draft');
    }

    public function ajukanValidasi(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        return $this->prosesSimpanNilai($request, $siswa, 'menunggu_validasi');
    }

    public function perbaikiNilai(Request $request, NilaiRapor $nilaiRapor): JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->role === 'siswa' && (int) $user->siswa?->id !== (int) $nilaiRapor->siswa_id) {
            return response()->json(['message' => 'Anda hanya dapat memperbaiki nilai milik sendiri.'], 403);
        }

        $validated = $request->validate([
            'nilai_baru'        => 'required_without_all:nilai_input_siswa,nilai_perbaikan|nullable|numeric|min:0|max:100',
            'nilai_input_siswa' => 'required_without_all:nilai_baru,nilai_perbaikan|nullable|numeric|min:0|max:100',
            'nilai_perbaikan'   => 'required_without_all:nilai_baru,nilai_input_siswa|nullable|numeric|min:0|max:100',
            'bukti_rapor'       => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ], [
            'nilai_baru.min' => 'Nilai harus berada pada skala 0–100.',
            'nilai_baru.max' => 'Nilai harus berada pada skala 0–100.',
        ]);

        if ((int) $nilaiRapor->semester < 3) {
            return response()->json([
                'message' => 'Pengunggahan mandiri nilai mata pelajaran pilihan hanya berlaku mulai Semester 3.',
            ], 422);
        }

        $nilaiBaru = round((float) ($validated['nilai_perbaikan'] ?? $validated['nilai_baru'] ?? $validated['nilai_input_siswa']), 2);

        $updateData = [
            'nilai_input_siswa' => $nilaiBaru,
            'nilai_akhir'       => $nilaiBaru,
            'diperbarui_pada'   => now(),
        ];

        if (
            $nilaiRapor->nilai_terverifikasi !== null
            && abs($nilaiBaru - (float) $nilaiRapor->nilai_terverifikasi) < 0.01
        ) {
            $updateData['status_validasi']    = 'tervalidasi';
            $updateData['catatan_wali_kelas'] = null;
        } else {
            $updateData['status_validasi'] = 'menunggu_validasi';
        }

        if ($request->hasFile('bukti_rapor')) {
            $updateData['bukti_rapor'] = $request->file('bukti_rapor')->store('bukti-rapor-pilihan', 'public');
        }

        $nilaiRapor->update($updateData);
        $nilaiRapor->load('mataPelajaran');

        return response()->json([
            'message' => 'Perbaikan nilai rapor berhasil disimpan dan diajukan untuk verifikasi Wali Kelas.',
            'item'    => $this->formatBarisNilai($nilaiRapor),
        ]);
    }

    protected function prosesSimpanNilai(Request $request, ?Siswa $siswa, string $targetStatus): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if (!$targetSiswa->apakahSkSudahTerbit()) {
            return response()->json([
                'message'       => 'Akses Terkunci: Surat Rekomendasi Peminatan belum divalidasi oleh Guru BK / Admin.',
                'kontrol_akses' => $targetSiswa->kontrolAksesMenu(),
            ], 403);
        }

        // Ambil 4 Mata Pelajaran Pilihan resmi yang tertera dalam SK siswa
        $allowedSkMapelIds = $targetSiswa->ambilPaket4MapelSk()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validated = $request->validate([
            'semester'                    => 'nullable|integer|min:3|max:6',
            'bukti_rapor'                 => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'nilai'                       => 'required|array|min:1|max:4',
            'nilai.*.id'                  => 'nullable',
            'nilai.*.mata_pelajaran_id'   => 'nullable',
            'nilai.*.nama_mapel'          => 'nullable|string|max:255',
            'nilai.*.mata_pelajaran'      => 'nullable|string|max:255',
            'nilai.*.semester'            => 'nullable|integer|min:3|max:6',
            'nilai.*.nilai_input_siswa'   => 'required_without:nilai.*.nilai_akhir|nullable|numeric|min:0|max:100',
            'nilai.*.nilai_akhir'         => 'required_without:nilai.*.nilai_input_siswa|nullable|numeric|min:0|max:100',
        ], [
            'semester.min'           => 'Nilai rapor mata pelajaran pilihan hanya dapat diinput mulai Semester 3.',
            'nilai.*.semester.min'   => 'Nilai rapor mata pelajaran pilihan hanya dapat diinput mulai Semester 3.',
            'nilai.max'              => 'Input mandiri nilai rapor berkala dibatasi maksimal 4 mata pelajaran pilihan sesuai SK.',
        ]);

        // Validasi ketat bahwa seluruh mata pelajaran yang diinput berada dalam daftar 4 mapel pilihan pada SK siswa
        if (!empty($allowedSkMapelIds)) {
            foreach ($validated['nilai'] as $row) {
                $mapelIdCheck = !empty($row['mata_pelajaran_id']) && is_numeric($row['mata_pelajaran_id'])
                    ? (int) $row['mata_pelajaran_id']
                    : null;
                if (!$mapelIdCheck && !empty($row['id']) && is_numeric($row['id'])) {
                    $mapelIdCheck = (int) NilaiRapor::where('id', $row['id'])->value('mata_pelajaran_id');
                }
                if (!$mapelIdCheck && !empty($row['nama_mapel'])) {
                    $mapelIdCheck = (int) MataPelajaran::where('nama_mapel', trim($row['nama_mapel']))->value('id');
                }
                if (!$mapelIdCheck && !empty($row['mata_pelajaran'])) {
                    $mapelIdCheck = (int) MataPelajaran::where('nama_mapel', trim($row['mata_pelajaran']))->value('id');
                }
                if ($mapelIdCheck && !in_array($mapelIdCheck, $allowedSkMapelIds, true)) {
                    return response()->json([
                        'message'          => 'Mata pelajaran yang diajukan tidak termasuk dalam 4 Mata Pelajaran Pilihan yang tertera pada SK Rekomendasi Anda.',
                        'paket_4_mapel_sk' => $targetSiswa->ambilPaket4MapelSk()->pluck('nama_mapel')->values(),
                    ], 422);
                }
            }
        }

        $semesterDefault = max(3, min(6, (int) ($validated['semester'] ?? 3)));
        $pathBukti       = null;

        if ($request->hasFile('bukti_rapor')) {
            $pathBukti = $request->file('bukti_rapor')->store('bukti-rapor-pilihan', 'public');
        }

        $namaWaliDefault = $targetSiswa->riwayatKelas->last()?->kelas?->waliKelas?->nama_lengkap ?? 'Drs. H. Subagyo';

        DB::transaction(function () use ($targetSiswa, $validated, $semesterDefault, $targetStatus, $pathBukti, $namaWaliDefault) {
            foreach ($validated['nilai'] as $row) {
                $nilaiAngka = round((float) ($row['nilai_input_siswa'] ?? $row['nilai_akhir']), 2);
                $smt        = max(3, min(6, (int) ($row['semester'] ?? $semesterDefault)));

                // Selesaikan ID mata pelajaran dengan resolusi multi-kunci
                $mapelId = !empty($row['mata_pelajaran_id']) && is_numeric($row['mata_pelajaran_id'])
                    ? (int) $row['mata_pelajaran_id']
                    : null;

                if (!$mapelId && !empty($row['id']) && is_numeric($row['id'])) {
                    $mapelId = (int) NilaiRapor::where('id', $row['id'])->value('mata_pelajaran_id');
                }

                if (!$mapelId && !empty($row['nama_mapel'])) {
                    $mapelId = (int) MataPelajaran::where('nama_mapel', trim($row['nama_mapel']))->value('id');
                }

                if (!$mapelId && !empty($row['mata_pelajaran'])) {
                    $mapelId = (int) MataPelajaran::where('nama_mapel', trim($row['mata_pelajaran']))->value('id');
                }

                if (!$mapelId) {
                    continue;
                }

                // Cari record nilai rapor spesifik untuk siswa, mapel, dan semester yang dipilih (3, 4, 5, atau 6)
                $record = NilaiRapor::where('siswa_id', $targetSiswa->id)
                    ->where('mata_pelajaran_id', $mapelId)
                    ->where('semester', $smt)
                    ->first();

                $statusBaru = ($record && $record->status_validasi === 'tervalidasi' && abs((float) $record->nilai_input_siswa - $nilaiAngka) < 0.01)
                    ? 'tervalidasi'
                    : $targetStatus;

                $payload = [
                    'nilai_input_siswa' => $nilaiAngka,
                    'nilai_akhir'       => $nilaiAngka,
                    'status_validasi'   => $statusBaru,
                    'diperbarui_pada'   => now(),
                ];
                if ($pathBukti) {
                    $payload['bukti_rapor'] = $pathBukti;
                }

                if ($record) {
                    $record->update($payload);
                } else {
                    $payload['nama_wali_kelas'] = $namaWaliDefault;
                    NilaiRapor::create(array_merge([
                        'siswa_id'          => $targetSiswa->id,
                        'mata_pelajaran_id' => $mapelId,
                        'semester'          => $smt,
                    ], $payload));
                }
            }
        });

        $daftarNilai = $this->ambilAtauInisialisasiNilaiPilihan($targetSiswa->fresh(), $semesterDefault);

        $pesan = $targetStatus === 'draft'
            ? 'Draft nilai rapor mata pelajaran pilihan berhasil disimpan.'
            : 'Nilai rapor mata pelajaran pilihan berhasil diajukan untuk divalidasi oleh Wali Kelas.';

        return response()->json(array_merge(
            ['message' => $pesan],
            $this->formatHalamanEvaluasi($targetSiswa, $daftarNilai, $semesterDefault)
        ));
    }

    protected function ambilAtauInisialisasiNilaiPilihan(Siswa $siswa, int $semester = 3): Collection
    {
        if ($siswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($siswa);
        }

        // Batasi ketat hanya untuk 4 Mata Pelajaran Pilihan yang tercantum dalam SK Rekomendasi siswa
        $top4MapelIds = $siswa->ambilPaket4MapelSk()
            ->pluck('id')
            ->take(4)
            ->values();

        if ($top4MapelIds->isEmpty()) {
            $top4MapelIds = MataPelajaran::where('tersedia_sebagai_pilihan', true)
                ->take(4)
                ->pluck('id')
                ->values();
        }

        $existing = NilaiRapor::with('mataPelajaran')
            ->where('siswa_id', $siswa->id)
            ->where('semester', $semester)
            ->whereIn('mata_pelajaran_id', $top4MapelIds->all())
            ->get();

        $urutanMapel = array_flip($top4MapelIds->map(fn ($id) => (int) $id)->all());

        if ($existing->count() === $top4MapelIds->count()) {
            return $existing
                ->sortBy(fn ($n) => $urutanMapel[(int) $n->mata_pelajaran_id] ?? 999)
                ->values();
        }

        $namaWaliKelas = $siswa->riwayatKelas->last()?->kelas?->waliKelas?->nama_lengkap ?? 'Drs. H. Subagyo';

        foreach ($top4MapelIds as $mapelId) {
            NilaiRapor::firstOrCreate(
                [
                    'siswa_id'          => $siswa->id,
                    'mata_pelajaran_id' => $mapelId,
                    'semester'          => $semester,
                ],
                [
                    'nilai_akhir'         => 0,
                    'nilai_input_siswa'   => 0,
                    'nilai_terverifikasi' => null,
                    'status_validasi'     => 'draft',
                    'nama_wali_kelas'     => $namaWaliKelas,
                    'catatan_wali_kelas'  => null,
                    'tenggat_revisi'      => null,
                    'diperbarui_pada'     => now(),
                ]
            );
        }

        return NilaiRapor::with('mataPelajaran')
            ->where('siswa_id', $siswa->id)
            ->where('semester', $semester)
            ->whereIn('mata_pelajaran_id', $top4MapelIds->all())
            ->get()
            ->sortBy(fn ($n) => $urutanMapel[(int) $n->mata_pelajaran_id] ?? 999)
            ->values();
    }

    protected function formatHalamanEvaluasi(Siswa $siswa, Collection $daftarNilai, int $semester): array
    {
        $kelasAktif = $siswa->riwayatKelas->last()?->kelas?->nama_kelas ?? '-';
        $barisTabel = $daftarNilai->values()->map(fn (NilaiRapor $n) => $this->formatBarisNilai($n));

        $itemPerluKoreksi = $daftarNilai->first(fn (NilaiRapor $n) => $n->status_validasi === 'perlu_koreksi');
        $adaMenunggu      = $daftarNilai->contains(fn (NilaiRapor $n) => $n->status_validasi === 'menunggu_validasi');
        $semuaValid       = $daftarNilai->isNotEmpty()
            && $daftarNilai->every(fn (NilaiRapor $n) => $n->status_validasi === 'tervalidasi');

        $tahapanValidasi = [
            [
                'langkah' => 1,
                'label'   => 'Input Siswa',
                'status'  => 'selesai',
            ],
            [
                'langkah' => 2,
                'label'   => 'Pengecekan Wali Kelas',
                'status'  => $semuaValid ? 'selesai' : 'aktif',
            ],
            [
                'langkah' => 3,
                'label'   => 'Validasi BK',
                'status'  => $semuaValid ? 'aktif' : ($adaMenunggu ? 'menunggu' : 'belum'),
            ],
        ];

        $namaWali = $itemPerluKoreksi?->nama_wali_kelas
            ?? $siswa->riwayatKelas->last()?->kelas?->waliKelas?->nama_lengkap
            ?? 'Drs. H. Subagyo';
        $diterima = ($itemPerluKoreksi?->diperbarui_pada ?? now())->translatedFormat('d F Y, H:i') . ' WIB';
        $tenggat  = ($itemPerluKoreksi?->tenggat_revisi ?? now()->addDays(3))->translatedFormat('d F Y');

        return [
            'header_portal' => [
                'siswa_id'       => $siswa->id,
                'sapaan'         => "Halo, {$siswa->nama_lengkap}",
                'subjudul'       => 'Selamat datang di portal akademikmu',
                'nama_lengkap'   => $siswa->nama_lengkap,
                'nisn'           => $siswa->nisn,
                'nis'            => $siswa->nis,
                'kelas'          => $kelasAktif,
                'tingkat_kelas'  => $siswa->deteksiTingkatKelas(),
                'fase_kurikulum' => $siswa->deteksiFaseKurikulum(),
            ],
            'kontrol_akses'               => $siswa->kontrolAksesMenu(),
            'akses_input_mandiri'         => true,
            'form_input_mandiri_terkunci' => false,
            'status_evaluasi'             => 'INPUT_MANDIRI_TERBUKA',
            'tujuan_validasi'             => 'Panel Validasi Wali Kelas',
            'judul_halaman'               => 'Evaluasi Nilai Mapel Pilihan',
            'subjudul_halaman'            => 'Pemeriksaan silang nilai digital dengan buku rapor fisik oleh Wali Kelas.',
            'semester_aktif'              => $semester,
            'opsi_semester'               => [3, 4, 5, 6],
            'tahapan_validasi'            => $tahapanValidasi,

            // Banner Merah Catatan Perbaikan dari Wali Kelas (tampil jika ada item perlu_koreksi)
            'catatan_perbaikan_wali_kelas' => $itemPerluKoreksi ? [
                'tampilkan_banner'   => true,
                'judul'              => "Catatan Perbaikan dari Wali Kelas ({$namaWali})",
                'badge'              => 'PERLU DIPERBAIKI',
                'diterima_pada'      => $diterima,
                'tenggat_revisi'     => $tenggat,
                'pesan'              => 'Terdapat perbedaan angka nilai rapor. Mohon periksa kembali dan sesuaikan dengan buku rapor fisikmu.',
                'catatan_wali_kelas' => $itemPerluKoreksi->catatan_wali_kelas,
                'nilai_rapor_id'     => $itemPerluKoreksi->id,
                'modal_perbaikan'    => $this->formatModalPerbaikan($itemPerluKoreksi),
            ] : [
                'tampilkan_banner' => false,
            ],

            // Tabel Evaluasi Nilai Mapel Pilihan
            'daftar_nilai_pilihan' => $barisTabel,
        ];
    }

    protected function formatBarisNilai(NilaiRapor $n): array
    {
        $status     = $n->status_validasi ?: 'tervalidasi';
        $nilaiInput = (float) ($n->nilai_input_siswa ?? $n->nilai_akhir);
        $nilaiVerif = $n->nilai_terverifikasi !== null ? (float) $n->nilai_terverifikasi : $nilaiInput;

        [$labelStatus, $warnaBadge, $labelVerif] = match ($status) {
            'perlu_koreksi'     => ['Perlu Koreksi Fisik', 'danger', 'Menunggu Koreksi'],
            'menunggu_validasi' => ['Menunggu Pengecekan Wali Kelas', 'warning', 'Menunggu Validasi'],
            'draft'             => ['Draft Siswa', 'secondary', 'Belum Diajukan'],
            default             => ['Tervalidasi Rapor Fisik', 'success', number_format($nilaiVerif, 1, '.', '')],
        };

        return [
            'id'                        => $n->id,
            'mata_pelajaran_id'         => $n->mata_pelajaran_id,
            'mata_pelajaran_pilihan'    => $n->mataPelajaran?->nama_mapel ?? '-',
            'semester'                  => (int) $n->semester,
            'nilai_input_siswa'         => round($nilaiInput, 1),
            'nilai_input_formatted'     => number_format($nilaiInput, 1, '.', ''),
            'nilai_terverifikasi'       => $status === 'tervalidasi' ? round($nilaiVerif, 1) : null,
            'label_nilai_terverifikasi' => $labelVerif,
            'status_validasi'           => $status,
            'label_status_validasi'     => $labelStatus,
            'warna_badge'               => $warnaBadge,
            'perlu_koreksi'             => $status === 'perlu_koreksi',
            'bukti_rapor_url'           => $n->bukti_rapor ? asset('storage/' . ltrim($n->bukti_rapor, '/')) : null,
            'modal_perbaikan'           => $this->formatModalPerbaikan($n),
        ];
    }

    protected function formatModalPerbaikan(NilaiRapor $n): array
    {
        $namaMapel      = $n->mataPelajaran?->nama_mapel ?? '-';
        $nilaiSebelum   = round((float) ($n->nilai_input_siswa ?? $n->nilai_akhir), 1);
        $nilaiFisikRapor = round((float) ($n->nilai_terverifikasi ?? $nilaiSebelum), 1);

        $catatan = $n->catatan_wali_kelas
            ?: "Terdapat perbedaan data (fisik rapor: " . number_format($nilaiFisikRapor, 1, '.', '')
                . ", sistem: " . number_format($nilaiSebelum, 1, '.', '') . "). Wali Kelas akan memverifikasi";

        return [
            'nilai_rapor_id'        => $n->id,
            'judul_modal'           => 'PERBAIKAN NILAI RAPOR',
            'subjudul_mapel'        => "Mata Pelajaran: {$namaMapel} (Semester {$n->semester})",
            'catatan_wali_kelas'    => $catatan,
            'nilai_sebelumnya'      => $nilaiSebelum,
            'nilai_sesuai_rapor'    => $nilaiFisikRapor,
            'skala'                 => 'Skala 0–100',
        ];
    }

    protected function resolveSiswa(Request $request, ?Siswa $siswa = null): ?Siswa
    {
        $relations = ['riwayatKelas.kelas.waliKelas', 'rekomendasiMapel.mataPelajaran'];

        if ($siswa && $siswa->exists) {
            return $siswa->load($relations);
        }

        $siswaId = $request->query('siswa_id') ?? $request->input('siswa_id');
        if (!empty($siswaId)) {
            return Siswa::with($relations)->find($siswaId);
        }

        $nisn = $request->query('nisn') ?? $request->input('nisn');
        if (!empty($nisn)) {
            return Siswa::with($relations)->where('nisn', trim((string) $nisn))->first();
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->siswa) {
            return $user->siswa->load($relations);
        }

        return Siswa::with($relations)->orderBy('id')->first();
    }
}

