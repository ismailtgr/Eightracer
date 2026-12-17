<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatatanKarakter;
use App\Models\NilaiRapor;
use App\Models\PrestasiMurid;
use App\Models\RekapPresensi;
use App\Models\RiwayatOrganisasi;
use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AkademikController extends Controller
{
    /**
     * Resolve model Siswa yang menjadi target operasi:
     * - Untuk Administrator / Guru BK: bisa menargetkan siswa spesifik via parameter 'siswa_id'.
     * - Untuk Siswa: selalu dibatasi pada data milik akun sendiri yang sedang login.
     */
    protected function resolveTargetSiswa(Request $request): ?Siswa
    {
        $user = $request->user();

        if ($user && in_array($user->role, ['administrator', 'guru'], true)) {
            $siswaId = $request->input('siswa_id') ?? $request->query('siswa_id');
            if ($siswaId) {
                return Siswa::find($siswaId);
            }
        }

        return Siswa::where('user_id', $user->id)->first();
    }

    public function getAkademik(Request $request): JsonResponse
    {
        $siswa = $this->resolveTargetSiswa($request);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $siswa->loadMissing([
            'nilaiRapor.mataPelajaran',
            'prestasiMurid',
            'rekapPresensi',
            'catatanKarakter',
            'riwayatOrganisasi',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Data akademik siswa berhasil diambil.',
            'data' => [
                'siswa' => [
                    'id' => $siswa->id,
                    'nama_lengkap' => $siswa->nama_lengkap,
                    'nisn' => $siswa->nisn,
                    'nilai_tka' => $siswa->nilai_tka,
                ],
                'nilai_rapor' => $siswa->nilaiRapor,
                'prestasi' => $siswa->prestasiMurid,
                'presensi' => $siswa->rekapPresensi,
                'catatan_karakter' => $siswa->catatanKarakter,
                'organisasi' => $siswa->riwayatOrganisasi,
            ],
        ], 200);
    }

    public function storeOrUpdateNilaiRapor(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role === 'siswa') {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak. Nilai rapor hanya dapat diinput dan diubah oleh Administrator atau Guru BK.',
            ], 403);
        }

        // Frontend boleh mengirim nama mapel; ID dicocokkan (atau dibuat) di sini
        // supaya tidak bergantung pada tebakan nomor urut di sisi klien.
        $rapor = $request->input('nilai_rapor');
        if (is_array($rapor)) {
            foreach ($rapor as $i => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $id = $item['mata_pelajaran_id'] ?? null;
                $nama = trim((string) ($item['nama_mapel'] ?? ''));
                if ($nama !== '' && (! $id || ! \App\Models\MataPelajaran::whereKey($id)->exists())) {
                    $mapel = \App\Models\MataPelajaran::whereRaw('LOWER(nama_mapel) = ?', [mb_strtolower($nama)])->first()
                        ?? \App\Models\MataPelajaran::create([
                            'nama_mapel' => $nama,
                            'jenis_mapel' => 'U',
                            'kelompok' => 'Umum',
                            'tersedia_sebagai_pilihan' => false,
                        ]);
                    $rapor[$i]['mata_pelajaran_id'] = $mapel->id;
                }
            }
            $request->merge(['nilai_rapor' => $rapor]);
        }

        $validated = $request->validate([
            'siswa_id' => ['nullable', 'exists:siswa,id'],
            'nilai_tka' => ['nullable', 'numeric', 'between:0,100'],
            'nilai_rapor' => ['required', 'array'],
            'nilai_rapor.*.nama_mapel' => ['nullable', 'string', 'max:255'],
            'nilai_rapor.*.mata_pelajaran_id' => ['required', 'exists:mata_pelajaran,id'],
            'nilai_rapor.*.semester' => ['required', 'integer', 'between:1,6'],
            'nilai_rapor.*.nilai_akhir' => ['required', 'numeric', 'between:0,100'],
        ]);

        $siswa = $this->resolveTargetSiswa($request);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        DB::transaction(function () use ($siswa, $validated) {
            if (isset($validated['nilai_tka'])) {
                $siswa->update(['nilai_tka' => $validated['nilai_tka']]);
            }

            foreach ($validated['nilai_rapor'] as $item) {
                NilaiRapor::updateOrCreate(
                    [
                        'siswa_id' => $siswa->id,
                        'mata_pelajaran_id' => $item['mata_pelajaran_id'],
                        'semester' => $item['semester'],
                    ],
                    [
                        'nilai_akhir' => $item['nilai_akhir'],
                    ]
                );
            }
        });

        $siswa->load('nilaiRapor.mataPelajaran');

        return response()->json([
            'status' => 'success',
            'message' => 'Data nilai rapor berhasil disimpan.',
            'data' => [
                'siswa_id' => $siswa->id,
                'nilai_tka' => $siswa->nilai_tka,
                'nilai_rapor' => $siswa->nilaiRapor,
            ],
        ], 200);
    }

    public function storePrestasi(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'id' => ['nullable', 'exists:prestasi_murid,id'],
            'prestasi_id' => ['nullable', 'exists:prestasi_murid,id'],
            'siswa_id' => ['nullable', 'exists:siswa,id'],
            'jenis_prestasi' => ['required', 'string', 'max:100'],
            'nama_kompetisi' => ['required', 'string', 'max:255'],
            'bidang' => ['nullable', 'string', 'max:100'],
            'tingkat' => ['required', 'string', 'max:100'],
            'peringkat' => ['required', 'string', 'max:100'],
            'bobot_persentase' => ['nullable', 'numeric', 'between:0,100'],
            'status_verifikasi' => ['nullable', Rule::in(['menunggu', 'diverifikasi', 'ditolak'])],
            'penyelenggara' => ['nullable', 'string', 'max:255'],
            'tahun' => ['required', 'integer'],
            'file_bukti_url' => ['nullable', 'string', 'max:255'],
        ]);

        $siswa = $this->resolveTargetSiswa($request);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ($user->role === 'siswa') {
            // Siswa tidak boleh memverifikasi prestasi sendiri atau menetapkan bobot
            $validated['status_verifikasi'] = 'menunggu';
            unset($validated['bobot_persentase']);
        } else {
            $validated['status_verifikasi'] = $validated['status_verifikasi'] ?? 'diverifikasi';
        }

        $validated['siswa_id'] = $siswa->id;
        $prestasiId = $validated['id'] ?? ($validated['prestasi_id'] ?? null);
        unset($validated['id'], $validated['prestasi_id']);

        if ($prestasiId) {
            $prestasi = PrestasiMurid::where('id', $prestasiId)
                ->where('siswa_id', $siswa->id)
                ->first();

            if (! $prestasi) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Data prestasi yang akan diperbarui tidak ditemukan.',
                ], 404);
            }

            $prestasi->update($validated);
        } else {
            $prestasi = PrestasiMurid::create($validated);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data prestasi siswa berhasil disimpan.',
            'data' => $prestasi,
        ], 201);
    }

    /**
     * Endpoint khusus verifikasi/approval prestasi siswa oleh Administrator atau Guru BK.
     */
    public function verifikasiPrestasi(Request $request, int|string $id): JsonResponse
    {
        $user = $request->user();

        if (! in_array($user->role, ['administrator', 'guru'], true)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak. Hanya Administrator atau Guru BK yang dapat memverifikasi prestasi.',
            ], 403);
        }

        $prestasi = PrestasiMurid::with('siswa')->find($id);

        if (! $prestasi) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data prestasi siswa tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'status_verifikasi' => ['required', Rule::in(['diverifikasi', 'ditolak', 'menunggu'])],
            'bobot_persentase' => ['nullable', 'numeric', 'between:0,100'],
        ]);

        $prestasi->status_verifikasi = $validated['status_verifikasi'];
        if (isset($validated['bobot_persentase'])) {
            $prestasi->bobot_persentase = $validated['bobot_persentase'];
        }
        $prestasi->save();

        return response()->json([
            'status' => 'success',
            'message' => "Status prestasi siswa berhasil diperbarui menjadi {$prestasi->status_verifikasi}.",
            'data' => $prestasi,
        ], 200);
    }

    public function storePresensiDanKarakter(Request $request): JsonResponse
    {
        $user = $request->user();

        // Siswa tidak diizinkan memanipulasi presensi atau catatan karakter disiplin
        if ($user->role === 'siswa') {
            if (! empty($request->input('presensi')) || ! empty($request->input('catatan_karakter'))) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Data presensi dan catatan karakter hanya dapat dikelola oleh Administrator atau Guru BK.',
                ], 403);
            }
        }

        $validated = $request->validate([
            'siswa_id' => ['nullable', 'exists:siswa,id'],
            'presensi' => ['nullable', 'array'],
            'presensi.*.semester' => ['required_with:presensi', 'integer', 'between:1,6'],
            'presensi.*.jumlah_hadir' => ['required_with:presensi', 'integer', 'min:0'],
            'presensi.*.jumlah_sakit' => ['nullable', 'integer', 'min:0'],
            'presensi.*.jumlah_izin' => ['nullable', 'integer', 'min:0'],
            'presensi.*.jumlah_alpa' => ['nullable', 'integer', 'min:0'],
            'presensi.*.persentase_kehadiran' => ['nullable', 'numeric', 'between:0,100'],
            'catatan_karakter' => ['nullable', 'array'],
            'catatan_karakter.*.semester' => ['required_with:catatan_karakter', 'integer', 'between:1,6'],
            'catatan_karakter.*.jenis_catatan' => ['nullable', 'string', 'max:100'],
            'catatan_karakter.*.poin_disiplin' => ['nullable', 'integer'],
            'catatan_karakter.*.deskripsi' => ['required_with:catatan_karakter', 'string'],
            'catatan_karakter.*.tanggal_pencatatan' => ['nullable', 'date'],
            'organisasi' => ['nullable', 'array'],
            'organisasi.*.jenis_organisasi' => ['nullable', 'string', 'max:100'],
            'organisasi.*.nama_organisasi' => ['required_with:organisasi', 'string', 'max:255'],
            'organisasi.*.jabatan' => ['required_with:organisasi', 'string', 'max:100'],
            'organisasi.*.bobot_jabatan' => ['nullable', 'numeric'],
            'organisasi.*.periode_jabatan' => ['nullable', 'string', 'max:100'],
        ]);

        $siswa = $this->resolveTargetSiswa($request);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        DB::transaction(function () use ($siswa, $validated) {
            if (! empty($validated['presensi'])) {
                foreach ($validated['presensi'] as $item) {
                    RekapPresensi::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'semester' => $item['semester'],
                        ],
                        [
                            'jumlah_hadir' => $item['jumlah_hadir'],
                            'jumlah_sakit' => $item['jumlah_sakit'] ?? 0,
                            'jumlah_izin' => $item['jumlah_izin'] ?? 0,
                            'jumlah_alpa' => $item['jumlah_alpa'] ?? 0,
                            'persentase_kehadiran' => $item['persentase_kehadiran'] ?? null,
                        ]
                    );
                }
            }

            if (! empty($validated['catatan_karakter'])) {
                foreach ($validated['catatan_karakter'] as $item) {
                    CatatanKarakter::create([
                        'siswa_id' => $siswa->id,
                        'semester' => $item['semester'],
                        'jenis_catatan' => $item['jenis_catatan'] ?? null,
                        'poin_disiplin' => $item['poin_disiplin'] ?? null,
                        'deskripsi' => $item['deskripsi'],
                        'tanggal_pencatatan' => ! empty($item['tanggal_pencatatan'])
                            ? Carbon::parse($item['tanggal_pencatatan'])
                            : Carbon::now(),
                    ]);
                }
            }

            if (! empty($validated['organisasi'])) {
                foreach ($validated['organisasi'] as $item) {
                    RiwayatOrganisasi::create([
                        'siswa_id' => $siswa->id,
                        'jenis_organisasi' => $item['jenis_organisasi'] ?? null,
                        'nama_organisasi' => $item['nama_organisasi'],
                        'jabatan' => $item['jabatan'],
                        'bobot_jabatan' => $item['bobot_jabatan'] ?? null,
                        'periode_jabatan' => $item['periode_jabatan'] ?? null,
                    ]);
                }
            }
        });

        $siswa->load([
            'rekapPresensi',
            'catatanKarakter',
            'riwayatOrganisasi',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Data presensi, karakter, dan organisasi berhasil disimpan.',
            'data' => [
                'presensi' => $siswa->rekapPresensi,
                'catatan_karakter' => $siswa->catatanKarakter,
                'organisasi' => $siswa->riwayatOrganisasi,
            ],
        ], 200);
    }
}
