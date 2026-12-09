<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\CatatanBimbingan;
use App\Models\Guru;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FeedbackStrategiController extends Controller
{

    public function index(Request $request): JsonResponse
    {
        $search       = trim((string) $request->query('search', ''));
        $kelas          = trim((string) $request->query('kelas', ''));
        $statusFilter   = trim((string) $request->query('status', ''));
        $semesterFilter = $request->query('semester') ? (int) $request->query('semester') : null;
        $siswaIdPilih   = $request->query('siswa_id');

        // Pastikan rekomendasi mapel terisi otomatis jika ada siswa yang belum memiliki rekomendasi
        if (Siswa::doesntHave('rekomendasiMapel')->exists()) {
            try {
                app(\App\Services\RekomendasiMapelService::class)->sinkronisasiSemuaSiswa();
            } catch (\Throwable $e) {
                // Abaikan jika ada kegagalan non-fatal
            }
        }

        $query = Siswa::with([
            'riwayatKelas.kelas',
            'minatProdi',
            'citaCita',
            'catatanBimbingan.guruBk',
            'nilaiRapor.mataPelajaran',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
        ]);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%");
            });
        }

        if ($kelas !== '') {
            $query->whereHas('riwayatKelas.kelas', fn ($q) => $q->where('nama_kelas', $kelas));
        }

        $semuaSiswa = $query->orderBy('nama_lengkap')->get();

        $daftarFormatted = $semuaSiswa->map(fn (Siswa $s) => $this->formatKartuPesertaDidik($s, $semesterFilter))->values();

        if (in_array($statusFilter, ['belum_ditinjau', 'tersimpan', 'dilewati'], true)) {
            $daftarFormatted = $daftarFormatted->where('status_feedback', $statusFilter)->values();
        }

        $pesertaAktif = null;
        if ($siswaIdPilih) {
            $pesertaAktif = $daftarFormatted->firstWhere('siswa_id', (int) $siswaIdPilih);
        }
        if (!$pesertaAktif) {
            $pesertaAktif = $daftarFormatted->firstWhere('status_feedback', 'belum_ditinjau')
                ?? $daftarFormatted->first();
        }

        if ($pesertaAktif) {
            $idxAktif = $daftarFormatted->search(fn ($item) => $item['siswa_id'] === $pesertaAktif['siswa_id']);
            $pesertaAktif['siswa_sebelumnya_id'] = ($idxAktif !== false && $idxAktif > 0)
                ? $daftarFormatted[$idxAktif - 1]['siswa_id']
                : null;
            $pesertaAktif['siswa_berikutnya_id'] = ($idxAktif !== false && isset($daftarFormatted[$idxAktif + 1]))
                ? $daftarFormatted[$idxAktif + 1]['siswa_id']
                : null;
        }

        $totalSiswa    = $semuaSiswa->count();
        $jmlTersimpan  = $semuaSiswa->filter(fn (Siswa $s) => $s->catatanBimbingan->whereNull('mata_pelajaran_id')->last()?->status === 'tersimpan')->count();
        $jmlDilewati   = $semuaSiswa->filter(fn (Siswa $s) => $s->catatanBimbingan->whereNull('mata_pelajaran_id')->last()?->status === 'dilewati')->count();
        $jmlBelum      = max(0, $totalSiswa - $jmlTersimpan - $jmlDilewati);

        $direktoriGuru = Guru::guruBk()->orderBy('nama_lengkap')->get()->map(fn (Guru $g) => [
            'id'              => $g->id,
            'inisial'         => $g->inisial,
            'nama_lengkap'    => $g->nama_lengkap,
            'nip'             => $g->nip,
            'label_nip'       => 'NIP: ' . $g->nip,
            'jabatan'         => $g->jabatan ?? 'Guru Bimbingan dan Konseling',
            'foto_profil_url' => $g->foto_profil_url,
        ])->values();

        return response()->json([
            'judul'    => 'Feedback Strategi Belajar',
            'subjudul' => 'Menyediakan catatan evaluasi atau saran strategi belajar tambahan secara khusus apabila diperlukan berdasarkan perkembangan nilai belajar siswa',
            'ringkasan' => [
                'total_siswa'           => $totalSiswa,
                'sudah_diberi_feedback' => $jmlTersimpan,
                'dilewati'              => $jmlDilewati,
                'belum_ditinjau'        => $jmlBelum,
            ],
            'peserta_didik_aktif'  => $pesertaAktif,
            'daftar_peserta_didik' => $daftarFormatted,
            'direktori_guru_bk'    => $direktoriGuru,
        ]);
    }

    public function show(Siswa $siswa): JsonResponse
    {
        $siswa->load([
            'riwayatKelas.kelas',
            'minatProdi',
            'citaCita',
            'nilaiRapor.mataPelajaran',
            'catatanBimbingan.guruBk',
            'catatanBimbingan.mataPelajaran',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
        ]);

        return response()->json([
            'peserta_didik' => $this->formatKartuPesertaDidik($siswa),
            'perkembangan_nilai_semester_1' => $siswa->nilaiRapor->map(fn ($n) => [
                'mata_pelajaran' => $n->mataPelajaran?->nama_mapel,
                'nilai_akhir'    => (float) $n->nilai_akhir,
            ])->values(),
            'riwayat_catatan_bimbingan' => $siswa->catatanBimbingan->map(fn (CatatanBimbingan $c) => [
                'id'                     => $c->id,
                'mata_pelajaran'         => $c->mataPelajaran?->nama_mapel ?? 'Umum / Keseluruhan',
                'catatan'                => $c->konten,
                'strategi_belajar'       => $c->strategi_belajar,
                'alokasi_jam_per_minggu' => $c->alokasi_jam_per_minggu,
                'status'                 => $c->status,
                'guru_bk'                => $c->guruBk?->nama_lengkap,
                'updated_at'             => $c->updated_at?->format('Y-m-d H:i:s'),
            ])->values(),
        ]);
    }

    public function simpanFeedback(Request $request, Siswa $siswa): JsonResponse
    {
        $validated = $request->validate([
            'catatan'                => 'nullable|string',
            'konten'                 => 'nullable|string',
            'catatan_evaluasi'       => 'nullable|string',
            'strategi_belajar'       => 'nullable|string',
            'alokasi_jam_per_minggu' => 'nullable|integer|min:1|max:40',
            'mata_pelajaran_id'      => 'nullable|integer|exists:mata_pelajaran,id',
            'guru_bk_id'             => 'nullable|integer|exists:guru,id',
        ]);

        $isiCatatan = $validated['catatan'] ?? $validated['konten'] ?? $validated['catatan_evaluasi'] ?? $validated['strategi_belajar'] ?? null;
        $strategi   = $validated['strategi_belajar'] ?? $isiCatatan;
        if ($isiCatatan === null && $strategi !== null) {
            $isiCatatan = $strategi;
        }
        if ($strategi === null && $isiCatatan !== null) {
            $strategi = $isiCatatan;
        }
        $guruId     = $validated['guru_bk_id'] ?? $this->ambilGuruBkId($request);
        $mapelId    = $validated['mata_pelajaran_id'] ?? null;

        $catatan = DB::transaction(function () use ($siswa, $isiCatatan, $strategi, $validated, $guruId, $mapelId) {
            $rec = CatatanBimbingan::updateOrCreate(
                [
                    'siswa_id'          => $siswa->id,
                    'mata_pelajaran_id' => $mapelId,
                ],
                [
                    'guru_bk_id'             => $guruId,
                    'konten'                 => $isiCatatan,
                    'strategi_belajar'       => $strategi,
                    'alokasi_jam_per_minggu' => $validated['alokasi_jam_per_minggu'] ?? null,
                    'status'                 => 'tersimpan',
                ]
            );

            if ($mapelId !== null && $isiCatatan !== null) {
                $siswa->rekomendasiMapel()
                    ->where('mata_pelajaran_id', $mapelId)
                    ->update(['catatan_evaluasi_akademik' => $isiCatatan]);
            }

            return $rec->fresh(['guruBk', 'mataPelajaran']);
        });

        $siswa->load(['riwayatKelas.kelas', 'minatProdi', 'citaCita', 'catatanBimbingan.guruBk', 'rekomendasiMapel.mataPelajaran']);

        return response()->json([
            'message'                  => "Feedback strategi belajar untuk {$siswa->nama_lengkap} berhasil disimpan.",
            'data'                     => $this->formatKartuPesertaDidik($siswa),
            'peserta_didik_berikutnya' => $this->cariPesertaDidikBerikutnya($siswa->id),
        ]);
    }

    public function lewati(Request $request, Siswa $siswa): JsonResponse
    {
        $guruId = $request->input('guru_bk_id') ?? $this->ambilGuruBkId($request);

        DB::transaction(function () use ($siswa, $guruId) {
            $existing = CatatanBimbingan::where('siswa_id', $siswa->id)
                ->whereNull('mata_pelajaran_id')
                ->first();

            if ($existing) {
                $existing->update(['status' => 'dilewati']);
            } else {
                CatatanBimbingan::create([
                    'siswa_id'          => $siswa->id,
                    'guru_bk_id'        => $guruId,
                    'mata_pelajaran_id' => null,
                    'konten'            => null,
                    'status'            => 'dilewati',
                ]);
            }
        });

        $siswa->load(['riwayatKelas.kelas', 'minatProdi', 'citaCita', 'catatanBimbingan.guruBk', 'rekomendasiMapel.mataPelajaran']);

        return response()->json([
            'message'                  => "Pemberian feedback untuk {$siswa->nama_lengkap} dilewati.",
            'data'                     => $this->formatKartuPesertaDidik($siswa),
            'peserta_didik_berikutnya' => $this->cariPesertaDidikBerikutnya($siswa->id),
        ]);
    }

    public function destroy(CatatanBimbingan $catatanBimbingan): JsonResponse
    {
        $catatanBimbingan->delete();

        return response()->json([
            'message' => 'Catatan feedback strategi belajar berhasil dihapus.',
        ]);
    }

    private function formatKartuPesertaDidik(Siswa $s, ?int $forceSemester = null): array
    {
        $peminatan = $s->minatProdi->first()?->nama_prodi
            ?? $s->citaCita->first()?->nama_cita_cita
            ?? 'Belum ditentukan';

        $catatanUmum = $s->catatanBimbingan
            ->whereNull('mata_pelajaran_id')
            ->last();

        $statusFeedback = $catatanUmum?->status ?? 'belum_ditinjau';
        $isiCatatan     = $catatanUmum?->konten;

        // Ambil paket 4 mapel dari rekomendasi (rekomendasiMapel terurut skor_rekomendasi tertinggi)
        $top4Mapel = $s->rekomendasiMapel
            ->sortByDesc('skor_rekomendasi')
            ->take(4)
            ->map(fn ($r) => $r->mataPelajaran)
            ->filter()
            ->values();

        if ($top4Mapel->isEmpty()) {
            $top4Mapel = $s->ambilPaket4MapelSk();
        }
        if ($top4Mapel->isEmpty()) {
            $top4Mapel = \App\Models\MataPelajaran::where('tersedia_sebagai_pilihan', true)->take(4)->get();
        }

        $top4MapelIds = $top4Mapel->pluck('id')->all();

        // Kumpulkan semester-semester mapel pilihan (Fase F: semester >= 3) yang SUDAH DIVALIDASI oleh wali kelas
        $validatedSemesters = [];
        for ($sem = 3; $sem <= 6; $sem++) {
            $smtRecords = $s->nilaiRapor
                ->where('semester', $sem)
                ->filter(function ($nr) use ($top4MapelIds) {
                    $isTervalidasi = ($nr->status_validasi === 'tervalidasi');
                    $val = $nr->nilai_terverifikasi ?? ($isTervalidasi ? $nr->nilai_input_siswa : null);
                    return $isTervalidasi && $val !== null && (float) $val > 0 && (empty($top4MapelIds) || in_array($nr->mata_pelajaran_id, $top4MapelIds));
                });

            if ($smtRecords->isNotEmpty()) {
                $avgSem = round((float) $smtRecords->avg(function ($nr) {
                    return (float) ($nr->nilai_terverifikasi ?? $nr->nilai_input_siswa);
                }), 1);

                $validatedSemesters[$sem] = [
                    'records' => $smtRecords,
                    'avg'     => $avgSem,
                ];
            }
        }

        // Tentukan semester acuan: jika ada filter gunakan itu, jika tidak gunakan semester terbaru yang sudah tervalidasi (fallback ke 3)
        if ($forceSemester && $forceSemester >= 3 && $forceSemester <= 6) {
            $targetSem = $forceSemester;
        } else {
            $targetSem = !empty($validatedSemesters) ? max(array_keys($validatedSemesters)) : 3;
        }

        $nilaiTargetSem = $s->nilaiRapor->where('semester', $targetSem);

        $detail4Mapel = $top4Mapel->values()->map(function ($mapel, int $idx) use ($nilaiTargetSem) {
            $n = $nilaiTargetSem->firstWhere('mata_pelajaran_id', $mapel->id);

            $nilaiVal  = null;
            $statusVal = 'belum_diinput';
            $labelVal  = 'Menunggu Input Siswa';
            $adaInput  = false;

            if ($n) {
                $statusVal = $n->status_validasi ?? 'menunggu_validasi';
                $isTervalidasi = ($statusVal === 'tervalidasi');

                // Nilai di admin HANYA muncul ketika nilai yang diinput siswa sudah divalidasi oleh wali kelas
                if ($isTervalidasi) {
                    $nilaiRaw = $n->nilai_terverifikasi ?? $n->nilai_input_siswa ?? $n->nilai_akhir;
                    if ($nilaiRaw !== null && (float) $nilaiRaw > 0) {
                        $nilaiVal  = round((float) $nilaiRaw, 1);
                        $labelVal  = 'Tervalidasi Rapor Fisik';
                        $adaInput  = true;
                    }
                } else {
                    $labelVal = match ($statusVal) {
                        'draft'             => 'Draft Siswa (Belum Diajukan)',
                        'perlu_koreksi'     => 'Perlu Koreksi Revisi',
                        default             => 'Menunggu Validasi Wali Kelas',
                    };
                }
            }

            return [
                'urutan'            => $idx + 1,
                'mata_pelajaran_id' => $mapel->id,
                'nama_mapel'        => $mapel->nama_mapel,
                'nilai'             => $nilaiVal,
                'nilai_formatted'   => $nilaiVal !== null ? number_format($nilaiVal, 1, '.', '') : '-',
                'status_validasi'   => $statusVal,
                'label_validasi'    => $labelVal,
                'sudah_diinput'     => $adaInput,
            ];
        })->values();

        $validNilai    = $detail4Mapel->whereNotNull('nilai');
        $adaInputSiswa = $validNilai->isNotEmpty();

        $rataRata = $adaInputSiswa
            ? round((float) $validNilai->avg('nilai'), 1)
            : null;

        // Tren perkembangan (naik / stabil / menurun):
        // HANYA ditampilkan di semester berikutnya (Semester >= 4). Di Semester 3 TIDAK PERNAH menampilkan tren.
        $tren = null;
        if ($targetSem >= 4 && isset($validatedSemesters[$targetSem])) {
            $prevSemesters = array_filter(array_keys($validatedSemesters), fn ($s) => $s < $targetSem);
            if (!empty($prevSemesters)) {
                $prevSemKey = max($prevSemesters);
                $avgTarget  = $validatedSemesters[$targetSem]['avg'];
                $avgPrev    = $validatedSemesters[$prevSemKey]['avg'];
                $diff       = $avgTarget - $avgPrev;

                $tren = match (true) {
                    $diff > 0.5  => 'naik',
                    $diff < -0.5 => 'menurun',
                    default      => 'stabil',
                };
            }
        }

        $pct = $adaInputSiswa && $rataRata !== null
            ? min(100, max(50, (int) round($rataRata * 0.98)))
            : null;

        $statusKesesuaian = match (true) {
            !$adaInputSiswa => 'Menunggu Input Nilai',
            $pct >= 80      => 'Sesuai',
            $pct >= 65      => 'Perlu Penyesuaian',
            default         => 'Perlu Peninjauan',
        };

        return [
            'siswa_id'                => $s->id,
            'label_header'            => 'PESERTA DIDIK',
            'nama_lengkap'            => $s->nama_lengkap,
            'nisn'                    => $s->nisn,
            'nis'                     => $s->nis,
            'kelas'                   => $s->riwayatKelas->last()?->kelas?->nama_kelas ?? '-',
            'peminatan'               => $peminatan,
            'label_peminatan'         => "Peminatan: {$peminatan}",
            'semester_aktif'          => $targetSem,
            'label_semester'          => "Semester {$targetSem}",
            'daftar_semester_terisi'  => array_keys($validatedSemesters),
            'paket_4_mapel'           => $detail4Mapel->pluck('nama_mapel')->values(),
            'nilai_mapel'             => $rataRata,
            'rata_rata_nilai'         => $rataRata,
            'rata_rata_formatted'     => $rataRata !== null ? number_format($rataRata, 1, '.', '') : '-',
            'sudah_input_nilai'       => $adaInputSiswa,
            'tren'                    => $tren,
            'persentase_keberhasilan' => $pct,
            'status_kesesuaian'       => $statusKesesuaian,
            'detail_nilai_4_mapel'    => $detail4Mapel,
            'catatan_opsional'        => $isiCatatan,
            'strategi_belajar'        => $catatanUmum?->strategi_belajar,
            'alokasi_jam_mingguan'    => $catatanUmum?->alokasi_jam_per_minggu,
            'status_feedback'         => $statusFeedback, // "belum_ditinjau" | "tersimpan" | "dilewati"
            'ditinjau_oleh'           => $catatanUmum?->guruBk?->nama_lengkap,
            'updated_at'              => $catatanUmum?->updated_at?->format('Y-m-d H:i:s'),
        ];
    }

    private function cariPesertaDidikBerikutnya(int $currentSiswaId): ?array
    {
        $berikutnya = Siswa::with([
            'riwayatKelas.kelas',
            'minatProdi',
            'citaCita',
            'catatanBimbingan.guruBk',
            'nilaiRapor.mataPelajaran',
            'rekomendasiMapel' => fn ($q) => $q->with('mataPelajaran')->orderByDesc('skor_rekomendasi'),
        ])
            ->where('id', '!=', $currentSiswaId)
            ->whereDoesntHave('catatanBimbingan', fn ($q) => $q->whereNull('mata_pelajaran_id'))
            ->orderBy('nama_lengkap')
            ->first();

        return $berikutnya ? $this->formatKartuPesertaDidik($berikutnya) : null;
    }

    private function ambilGuruBkId(Request $request): int
    {
        $user = $request->user('sanctum') ?? $request->user();
        if ($user) {
            $guruLogin = Guru::where('user_id', $user->id)->first();
            if ($guruLogin) {
                return $guruLogin->id;
            }
        }

        $guru = Guru::guruBk()->first();
        if ($guru) {
            return $guru->id;
        }

        $userDefault = User::firstOrCreate(
            ['username' => '196805121994032008'],
            ['password' => '196805121994032008', 'role' => 'guru']
        );

        return Guru::create([
            'user_id'      => $userDefault->id,
            'nip'          => '196805121994032008',
            'nama_lengkap' => 'Dra. Endang Sulastri',
            'jabatan'      => 'Koordinator Bimbingan Konseling',
        ])->id;
    }
}