<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AlumniProgress;
use App\Models\Kelas;
use App\Models\PerguruanTinggi;
use App\Models\PrestasiMurid;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\StudyTracer;
use App\Models\StudyTracerPrestasi;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use App\Services\PerguruanTinggiClassifier;

class AlumniFormController extends Controller
{
    private function isAdminUser($user): bool
    {
        $role = strtolower((string) ($user?->role ?? ''));

        return in_array($role, ['administrator', 'admin'], true);
    }

    private function attachKelas(Siswa $siswa, string $kelasName): void
    {
        $trimmed = trim($kelasName);
        if ($trimmed === '') {
            return;
        }

        $kelas = Kelas::whereRaw('UPPER(TRIM(nama_kelas)) = ?', [mb_strtoupper($trimmed)])->first();
        if (! $kelas) {
            $year = (int) date('Y');
            $kelas = Kelas::create([
                'tingkat' => 'XII',
                'nama_kelas' => $trimmed,
                'tahun_ajaran' => ($year - 1) . '/' . $year,
            ]);
        }

        RiwayatKelas::firstOrCreate(
            [
                'siswa_id' => $siswa->id,
                'kelas_id' => $kelas->id,
            ],
            [
                'tanggal_mulai' => Carbon::now()->toDateString(),
            ]
        );
    }

    private function resolveTargetSiswa(?string $namaLengkap = null, ?string $kelas = null): Siswa
    {
        $user = Auth::user();

        if (! $this->isAdminUser($user)) {
            $siswa = Siswa::where('user_id', $user->id)->first();
            if ($siswa) {
                return $siswa;
            }

            throw ValidationException::withMessages([
                'user' => 'Akun ini bukan siswa.',
            ]);
        }

        $nama = trim((string) $namaLengkap);
        $kelasName = trim((string) $kelas);

        if ($nama !== '') {
            $upper = mb_strtoupper($nama);
            $matches = Siswa::whereRaw('UPPER(TRIM(nama_lengkap)) = ?', [$upper])
                ->with('riwayatKelas.kelas')
                ->get();

            $siswa = null;
            if ($matches->isNotEmpty()) {
                if ($kelasName !== '') {
                    $siswa = $matches->first(function (Siswa $candidate) use ($kelasName) {
                        $latestKelas = $candidate->kelasAktif()?->nama_kelas;

                        return $latestKelas && strcasecmp(trim($latestKelas), $kelasName) === 0;
                    });
                }
                $siswa ??= $matches->first();

                if ($kelasName !== '' && ! $siswa->kelasAktif()) {
                    $this->attachKelas($siswa, $kelasName);
                }

                return $siswa;
            }

            $attrs = [
                'user_id' => null,
                'nama_lengkap' => $upper,
            ];
            if (Schema::hasColumn('siswa', 'tahun_lulus')) {
                $attrs['tahun_lulus'] = (string) date('Y');
            }
            if ($kelasName !== '') {
                $attrs['catatan'] = json_encode(['kelas_sumber' => $kelasName]);
            }

            $siswa = Siswa::create($attrs);
            if ($kelasName !== '') {
                $this->attachKelas($siswa, $kelasName);
            }

            return $siswa;
        }

        // Jika Admin memanggil endpoint baca (/status) tanpa nama siswa, gunakan siswa terkait atau siswa pertama.
        $siswa = Siswa::where('user_id', $user->id)->first() ?? Siswa::first();
        if ($siswa) {
            return $siswa;
        }

        throw ValidationException::withMessages([
            'user' => 'Belum ada data siswa untuk pengujian.',
        ]);
    }

    private function resolvePerguruanTinggi(string $namaPt, ?string $jenisPt = null): PerguruanTinggi
    {
        $upperPt = mb_strtoupper(trim($namaPt));
        $existing = PerguruanTinggi::whereRaw('UPPER(TRIM(nama_pt)) = ?', [$upperPt])->first();
        if ($existing) {
            if (empty($existing->jenis_pt)) {
                $classified = $jenisPt ?: PerguruanTinggiClassifier::classify($existing->nama_pt);
                if ($classified) {
                    $existing->update(['jenis_pt' => $classified]);
                }
            }

            return $existing;
        }

        return PerguruanTinggi::create([
            'nama_pt' => $upperPt,
            'jenis_pt' => $jenisPt ?: PerguruanTinggiClassifier::classify($upperPt) ?: 'Negeri',
            'kode_pt' => null,
            'lokasi' => null,
        ]);
    }

    private function getSiswa()
    {
        return $this->resolveTargetSiswa();
    }

    public function status(Request $request)
    {
        $siswa = $this->getSiswa();
        $progress = AlumniProgress::where('siswa_id', $siswa->id)->first();
        $studyTracer = StudyTracer::where('siswa_id', $siswa->id)->first();

        return response()->json([
            'siswa' => [
                'id' => $siswa->id,
                'nama_lengkap' => $siswa->nama_lengkap,
            ],
            'sudah_mengisi' => $progress !== null,
            'step_1_selesai' => $studyTracer !== null,
            'data_kuliah' => $studyTracer ? [
                'perguruan_tinggi' => $studyTracer->perguruanTinggi->nama_pt ?? null,
                'program_studi' => $studyTracer->program_studi,
                'jalur_masuk' => $studyTracer->jalur_masuk,
            ] : null,
        ]);
    }

    // ==========================================
    // BAGIAN 1: DATA PENERIMAAN (KAMPUS)
    // ==========================================
    public function submitStep1(Request $request)
    {
        $validated = $request->validate([
            'nama_lengkap' => 'nullable|string|max:255',
            'kelas' => 'nullable|string|max:50',
            'strata_pendidikan' => 'required|in:D1,D2,D3,D4,S1,B.Sc',
            'program_studi' => 'required|string|max:255',
            'nama_pt' => 'required|string|max:255',
            'jenis_pt' => 'required|in:Negeri,Swasta,Ikatan Dinas,Kedinasan,Luar Negeri',
            'jalur_masuk' => 'required|string|max:100',
            'pilihan_ke' => 'required|string', // 1,2,3,4, atau Tanpa Pilihan
            'kontak_wa_terbaru' => 'required|string|min:9|max:20',
            'is_pelamar_kipk' => 'required|boolean',
            'beasiswa' => 'nullable|string|max:255',
            'lembaga_penyalur' => 'nullable|string|max:255',
        ]);

        $studyTracer = DB::transaction(function () use ($validated) {
            $siswa = $this->resolveTargetSiswa(
                $validated['nama_lengkap'] ?? null,
                $validated['kelas'] ?? null
            );

            // 1. Simpan atau cocokkan Perguruan Tinggi (case-insensitive)
            $perguruanTinggi = $this->resolvePerguruanTinggi($validated['nama_pt'], $validated['jenis_pt']);
            if (! empty($validated['lembaga_penyalur']) && empty($perguruanTinggi->lokasi)) {
                $perguruanTinggi->update([
                    'lokasi' => ['lembaga_penyalur' => $validated['lembaga_penyalur']],
                ]);
            }

            // 2. Simpan Study Tracer (Skor UTBK diisi nanti di Step 2)
            $pilihan = is_numeric($validated['pilihan_ke']) ? (int)$validated['pilihan_ke'] : null;

            $studyTracer = StudyTracer::updateOrCreate(
                [
                    'siswa_id' => $siswa->id,
                    'perguruan_tinggi_id' => $perguruanTinggi->id,
                    'program_studi' => mb_strtoupper(trim($validated['program_studi'])),
                    'jalur_masuk' => $validated['jalur_masuk'],
                ],
                [
                    'strata_pendidikan' => $validated['strata_pendidikan'],
                    'pilihan_ke' => $pilihan,
                    'status_penerimaan' => 'diterima',
                    'is_pelamar_kipk' => $validated['is_pelamar_kipk'],
                    'kontak_wa_terbaru' => $validated['kontak_wa_terbaru'],
                    'izinkan_tampil_di_buku' => true,
                    'tanggal_pengisian' => Carbon::now()->toDateString(),
                ]
            );

            // 3. Simpan Alumni Progress per StudyTracer agar entri lain milik siswa tidak kehilangan statusnya
            AlumniProgress::updateOrCreate(
                [
                    'siswa_id' => $siswa->id,
                    'study_tracer_id' => $studyTracer->id,
                ],
                [
                    'tahun_lulus' => $siswa->tahun_lulus ?: date('Y'),
                    'status_pendidikan' => 'kuliah',
                    'is_current' => true,
                    'tanggal_update' => Carbon::now()->toDateString(),
                ]
            );

            // 4. Simpan Beasiswa ke tabel prestasi_murid
            if (!empty($validated['beasiswa']) && strtoupper($validated['beasiswa']) !== 'TIDAK') {
                $prestasiBeasiswa = PrestasiMurid::updateOrCreate(
                    ['siswa_id' => $siswa->id, 'nama_kompetisi' => 'BEASISWA: ' . strtoupper($validated['beasiswa'])],
                    ['jenis_prestasi' => 'Beasiswa', 'tingkat' => 'Perguruan Tinggi', 'status_verifikasi' => 'pending']
                );
                StudyTracerPrestasi::firstOrCreate(['study_tracer_id' => $studyTracer->id, 'prestasi_murid_id' => $prestasiBeasiswa->id]);
            }

            return $studyTracer;
        });

        return response()->json([
            'message' => 'Data penerimaan berhasil disimpan. Silakan lanjut ke pendataan skor UTBK.',
            'lanjut_ke_step2' => true,
            'study_tracer_id' => $studyTracer->id,
            'siswa_id' => $studyTracer->siswa_id,
        ]);
    }

    public function daftarPtn()
    {
        return response()->json([
            'data' => array_merge(
                config('alumni.daftar_ptn_snbp', []),
                ['LAINNYA']
            ),
        ]);
    }


    public function submitSnbp(Request $request)
    {
        $daftarPtn = config('alumni.daftar_ptn_snbp', []);

        $validated = $request->validate([
            'nama_lengkap' => 'nullable|string|max:255',
            'kelas' => 'nullable|string|max:50',
            'strata_pendidikan' => 'required|in:D1,D2,D3,D4,S1,B.Sc',

            'program_studi' => 'required|string|max:255',

            'ptn' => [
                'required',
                'string',
                Rule::in(array_merge($daftarPtn, ['LAINNYA'])),
            ],

            'nama_pt_lainnya' => [
                'nullable',
                'required_if:ptn,LAINNYA',
                'string',
                'max:255',
            ],

            'pilihan_ke' => 'required|integer|in:1,2',

            'kontak_wa_terbaru' => 'required|string|min:9|max:20',

            'is_pelamar_kipk' => 'required|boolean',

            'peringkat_eligible_pdss' => 'nullable|integer|min:1',

            'is_memiliki_sertifikat_snbp' => 'required|boolean',

            'deskripsi_sertifikat_snbp' => 'nullable|string|max:5000',
        ]);

        $memilikiSertifikat = (bool) $validated['is_memiliki_sertifikat_snbp'];

        $deskripsiSertifikat = trim(
            $validated['deskripsi_sertifikat_snbp'] ?? ''
        );

        if ($memilikiSertifikat && $deskripsiSertifikat === '') {
            throw ValidationException::withMessages([
                'deskripsi_sertifikat_snbp' =>
                'Deskripsi sertifikat wajib diisi jika memiliki sertifikat.',
            ]);
        }

        if (! $memilikiSertifikat) {
            $deskripsiSertifikat = '-';
        }

        $namaPt = $validated['ptn'] === 'LAINNYA'
            ? $validated['nama_pt_lainnya']
            : $validated['ptn'];

        $namaPt = mb_strtoupper(trim($namaPt));
        $programStudi = mb_strtoupper(trim($validated['program_studi']));

        $studyTracer = DB::transaction(function () use (
            $validated,
            $namaPt,
            $programStudi,
            $memilikiSertifikat,
            $deskripsiSertifikat
        ) {
            $siswa = $this->resolveTargetSiswa(
                $validated['nama_lengkap'] ?? null,
                $validated['kelas'] ?? null
            );

            $perguruanTinggi = $this->resolvePerguruanTinggi($namaPt, 'Negeri');

            $existingRecords = StudyTracer::where('siswa_id', $siswa->id)
                ->where('jalur_masuk', 'SNBP')
                ->lockForUpdate()
                ->get();

            if ($existingRecords->count() > 1) {
                throw ValidationException::withMessages([
                    'snbp' => 'Ditemukan lebih dari satu data SNBP. Silakan hubungi administrator.',
                ]);
            }

            $studyTracer = $existingRecords->first() ?? new StudyTracer();

            $studyTracer->fill([
                'siswa_id' => $siswa->id,
                'perguruan_tinggi_id' => $perguruanTinggi->id,
                'strata_pendidikan' => $validated['strata_pendidikan'],
                'program_studi' => $programStudi,
                'jalur_masuk' => 'SNBP',
                'pilihan_ke' => $validated['pilihan_ke'],
                'status_penerimaan' => 'diterima',
                'kontak_wa_terbaru' => $validated['kontak_wa_terbaru'],
                'is_pelamar_kipk' => $validated['is_pelamar_kipk'],
                'izinkan_tampil_di_buku' => true,
                'tanggal_pengisian' => Carbon::now()->toDateString(),
            ]);

            if (Schema::hasColumn('study_tracer', 'peringkat_eligible_pdss')) {
                $studyTracer->peringkat_eligible_pdss = $validated['peringkat_eligible_pdss'] ?? null;
            }
            if (Schema::hasColumn('study_tracer', 'is_memiliki_sertifikat_snbp')) {
                $studyTracer->is_memiliki_sertifikat_snbp = $memilikiSertifikat;
            }
            if (Schema::hasColumn('study_tracer', 'deskripsi_sertifikat_snbp')) {
                $studyTracer->deskripsi_sertifikat_snbp = $memilikiSertifikat ? $deskripsiSertifikat : '-';
            }

            $studyTracer->save();

            AlumniProgress::updateOrCreate(
                [
                    'siswa_id' => $siswa->id,
                    'study_tracer_id' => $studyTracer->id,
                ],
                [
                    'tahun_lulus' => $siswa->tahun_lulus ?: date('Y'),
                    'status_pendidikan' => 'kuliah',
                    'is_current' => true,
                    'tanggal_update' => Carbon::now()->toDateString(),
                ]
            );

            if ($memilikiSertifikat && $deskripsiSertifikat !== '' && $deskripsiSertifikat !== '-') {
                $prestasi = PrestasiMurid::updateOrCreate(
                    [
                        'siswa_id' => $siswa->id,
                        'nama_kompetisi' => 'SERTIFIKAT SNBP',
                    ],
                    [
                        'jenis_prestasi' => 'SNBP',
                        'deskripsi' => $deskripsiSertifikat,
                        'status_verifikasi' => 'pending',
                    ]
                );
                StudyTracerPrestasi::firstOrCreate([
                    'study_tracer_id' => $studyTracer->id,
                    'prestasi_murid_id' => $prestasi->id,
                ]);
            }

            return $studyTracer;
        });

        return response()->json([
            'message' => 'Data penerimaan SNBP berhasil disimpan.',
            'jalur_masuk' => 'SNBP',
            'study_tracer_id' => $studyTracer->id,
            'siswa_id' => $studyTracer->siswa_id,
            'data' => [
                'strata_pendidikan' => $studyTracer->strata_pendidikan,
                'program_studi' => $studyTracer->program_studi,
                'nama_pt' => $namaPt,
                'pilihan_ke' => $studyTracer->pilihan_ke,
            ],
        ], 200);
    }


    // ==========================================
    // BAGIAN 2: PENDATAAN SKOR UTBK & PRESTASI
    // ==========================================
    public function submitStep2(Request $request)
    {
        $validated = $request->validate([
            'study_tracer_id' => 'nullable|integer|exists:study_tracer,id',
            'nama_lengkap' => 'nullable|string|max:255',
            'kelas' => 'nullable|string|max:50',
            'kpu' => 'nullable|numeric',
            'kk' => 'nullable|numeric',
            'ppu' => 'nullable|numeric',
            'kbm' => 'nullable|numeric',
            'lbin_saintek' => 'nullable|numeric',
            'lbin_soshum' => 'nullable|numeric',
            'lbig' => 'nullable|numeric',
            'pm' => 'nullable|numeric',
            'lampiran_prestasi' => 'nullable|string',
        ]);

        $studyTracer = null;
        if (! empty($validated['study_tracer_id'])) {
            $candidate = StudyTracer::find($validated['study_tracer_id']);
            if ($candidate && ($this->isAdminUser(Auth::user()) || (int) $candidate->siswa_id === (int) $this->getSiswa()->id)) {
                $studyTracer = $candidate;
            }
        }

        if (! $studyTracer) {
            $siswa = $this->resolveTargetSiswa(
                $validated['nama_lengkap'] ?? null,
                $validated['kelas'] ?? null
            );
            $studyTracer = StudyTracer::where('siswa_id', $siswa->id)
                ->latest('id')
                ->first();
        }

        if (! $studyTracer) {
            throw ValidationException::withMessages(['error' => 'Selesaikan Bagian 1 terlebih dahulu.']);
        }

        $siswa = $studyTracer->siswa;

        logger()->info('DATA UTBK DITERIMA', [
            'siswa_id' => $siswa->id,
            'kpu' => $validated['kpu'] ?? null,
            'kk' => $validated['kk'] ?? null,
            'ppu' => $validated['ppu'] ?? null,
            'kbm' => $validated['kbm'] ?? null,
            'lbin_saintek' => $validated['lbin_saintek'] ?? null,
            'lbin_soshum' => $validated['lbin_soshum'] ?? null,
            'lbig' => $validated['lbig'] ?? null,
            'pm' => $validated['pm'] ?? null,
        ]);

        DB::transaction(function () use ($siswa, $studyTracer, $validated) {

            // 1. Mengumpulkan skor UTBK
            $vals = array_filter([
                $validated['kpu'] ?? 0,
                $validated['kk'] ?? 0,
                $validated['ppu'] ?? 0,
                $validated['kbm'] ?? 0,
                $validated['lbin_saintek'] ?? 0,
                $validated['lbin_soshum'] ?? 0,
                $validated['lbig'] ?? 0,
                $validated['pm'] ?? 0,
            ], fn($v) => $v > 0);

            // 2. Menghitung dan menyimpan rata-rata UTBK
            if (count($vals) > 0) {
                $skorUtbk = round(array_sum($vals) / count($vals), 5);

                $studyTracer->skor_utbk = $skorUtbk;
                $studyTracer->save();
            }

            $studyTracer->refresh();

            logger()->info('PENYIMPANAN SKOR UTBK', [
                'study_tracer_id' => $studyTracer->id,
                'siswa_id' => $studyTracer->siswa_id,
                'skor_utbk' => $studyTracer->skor_utbk,
            ]);

            // 3. Menyimpan prestasi yang diinput melalui form
            if (!empty($validated['lampiran_prestasi'])) {

                $prestasiTeks = PrestasiMurid::updateOrCreate(
                    [
                        'siswa_id' => $siswa->id,
                        'nama_kompetisi' => 'PRESTASI LAINNYA'
                    ],
                    [
                        'jenis_prestasi' => 'Lainnya',
                        'deskripsi' => $validated['lampiran_prestasi'],
                        'status_verifikasi' => 'pending'
                    ]
                );

                // 4. Menghubungkan prestasi dengan study tracer
                StudyTracerPrestasi::firstOrCreate([
                    'study_tracer_id' => $studyTracer->id,
                    'prestasi_murid_id' => $prestasiTeks->id
                ]);
            }
        });

        return response()->json([
            'message' => 'Pendataan skor UTBK dan prestasi berhasil diselesaikan.',
        ]);
    }
}
