<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Services\Beasiswa\ActiveScholarshipStudents;
use App\Services\School\ScholarshipRecipients;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SiswaAdminController extends Controller
{
    private function plainTextRule(): \Closure
    {
        return static function ($attribute, $value, $fail): void {
            if (is_string($value) && (str_contains($value, "\0")
                || preg_match('/<\s*\/?\s*[a-z][^>]*>|&lt;\s*\/?\s*[a-z][^&]*&gt;|[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/i', $value))) {
                $fail('Format teks tidak valid.');
            }
        };
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'per_page' => ['sometimes', 'integer', 'between:1,100'], 'search' => ['sometimes', 'string', 'max:100'],
            'aktif_rekomendasi' => ['sometimes', 'boolean'], 'penerima_beasiswa' => ['sometimes', 'boolean'],
            'rekomendasi_published' => ['sometimes', 'boolean'], 'kelas_id' => ['sometimes', 'integer', 'exists:kelas,id'],
            'angkatan' => ['sometimes', 'integer', 'between:1900,2200'], 'nama_lengkap' => ['sometimes', 'string', 'max:100'],
            'nisn' => ['sometimes', 'string', 'max:10'], 'kelas' => ['sometimes', 'string', 'max:100'],
        ]);
        $query = Siswa::with(['user', 'riwayatKelas.kelas'])
            ->withCount([
                'nilaiRapor',
                'rekapPresensi',
                'catatanKarakter',
                'riwayatKelas',
            ])
            ->withAvg('nilaiRapor', 'nilai_akhir');

        if (filled($filters['search'] ?? null)) {
            $search = trim((string) $filters['search']);
            $query->where(fn ($q) => $q->where('nama_lengkap', 'like', "%{$search}%")
                ->orWhere('nisn', 'like', "%{$search}%")
                ->orWhere('nis', 'like', "%{$search}%"));
        }

        if (filled($filters['nama_lengkap'] ?? null)) {
            $query->where('nama_lengkap', 'like', '%' . $filters['nama_lengkap'] . '%');
        }

        if (filled($filters['nisn'] ?? null)) {
            $query->where('nisn', 'like', '%' . $filters['nisn'] . '%');
        }

        if (filled($filters['kelas'] ?? null)) {
            $query->whereHas('riwayatKelas.kelas', function ($q) use ($filters) {
                $q->where('nama_kelas', 'like', '%' . $filters['kelas'] . '%');
            });
        }

        if (! empty($filters['aktif_rekomendasi'])) {
            app(ActiveScholarshipStudents::class)->restrict($query);
        }
        if (! empty($filters['penerima_beasiswa'])) {
            app(ScholarshipRecipients::class)->restrict($query);
        }
        if (array_key_exists('rekomendasi_published', $filters)) {
            $published = filter_var($filters['rekomendasi_published'], FILTER_VALIDATE_BOOLEAN);
            if ($published) {
                $query->whereHas('rekomendasiBeasiswa', fn ($q) => $q->where('status_review', 'disetujui'));
            } else {
                $query->whereDoesntHave('rekomendasiBeasiswa', fn ($q) => $q->where('status_review', 'disetujui'));
            }
        }
        if (isset($filters['kelas_id'])) {
            $query->whereHas('riwayatKelas', fn ($q) => $q->where('kelas_id', $filters['kelas_id']));
        }
        if (isset($filters['angkatan'])) {
            $query->where('tahun_lulus', $filters['angkatan']);
        } elseif (
            empty($filters['aktif_rekomendasi'])
            && empty($filters['penerima_beasiswa'])
            && ! array_key_exists('rekomendasi_published', $filters)
            && ! $request->boolean('include_alumni')
        ) {
            // Default tampilan Manajemen Data Siswa B2 hanya menampilkan siswa aktif (bukan alumni)
            $query->whereNull('tahun_lulus');
        }

        $siswa = $query->orderBy('nama_lengkap')->paginate((int) ($filters['per_page'] ?? 10));

        $availableFilters = [];
        if (array_key_exists('rekomendasi_published', $filters)) {
            $availableFilters = [
                'cohorts' => Siswa::query()->whereNotNull('tahun_lulus')->distinct()->orderBy('tahun_lulus')->pluck('tahun_lulus')->map(fn ($year) => (string) $year)->values(),
                'classrooms' => \App\Models\Kelas::query()->orderBy('nama_kelas')->get(['id', 'nama_kelas']),
            ];
        }

        $siswa->getCollection()->transform(function (Siswa $item) {
            $komponenKurang = [];

            if (empty($item->nisn) || empty($item->nama_lengkap) || (int) $item->riwayat_kelas_count === 0) {
                $komponenKurang[] = 'Biodata/Kelas';
            }
            if (empty($item->foto_profil)) {
                $komponenKurang[] = 'Foto Profil';
            }
            if ((int) $item->nilai_rapor_count === 0) {
                $komponenKurang[] = 'Nilai Rapor';
            }
            if ($item->nilai_tka === null) {
                $komponenKurang[] = 'Nilai TKA';
            }
            if ((int) $item->rekap_presensi_count === 0) {
                $komponenKurang[] = 'Presensi';
            }
            if ((int) $item->catatan_karakter_count === 0) {
                $komponenKurang[] = 'Catatan Karakter';
            }

            $totalKomponen = 6;
            $terpenuhi = $totalKomponen - count($komponenKurang);
            $persen = (int) round(($terpenuhi / $totalKomponen) * 100);
            $statusKelengkapan = empty($komponenKurang) ? 'Lengkap' : 'Belum Lengkap';

            $item->setAttribute('status_kelengkapan', $statusKelengkapan);
            $item->setAttribute('kelengkapan_persen', $persen);
            $item->setAttribute('komponen_kurang', $komponenKurang);
            $item->setAttribute('kelengkapan_detail', empty($komponenKurang)
                ? '(100%)'
                : "({$persen}% - Kurang: " . implode(', ', $komponenKurang) . ')');
            $item->setAttribute(
                'nilai_rapor_avg',
                $item->nilai_rapor_avg_nilai_akhir !== null
                    ? round((float) $item->nilai_rapor_avg_nilai_akhir, 2)
                    : null
            );

            return $item;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar data siswa berhasil diambil.',
            'data' => $siswa,
            ...($availableFilters ? ['filters' => $availableFilters] : []),
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        abort_if(stripos($request->getContent(), '\\u0000') !== false, 422, 'Format teks tidak valid.');
        $validated = $request->validate([
            'user_id' => ['prohibited'],
            'username' => ['prohibited'],
            'password' => ['prohibited'],
            'nisn' => ['required', 'string', 'digits:10', 'unique:siswa,nisn'],
            'nis' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'nama_lengkap' => ['required', 'string', 'max:255', $this->plainTextRule()],
            'nama_panggilan' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'tanggal_lahir' => ['nullable', 'date'],
            'agama' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'golongan_darah' => ['nullable', 'string', 'max:5'],
            'alamat_rumah' => ['nullable', 'string', 'max:2000', $this->plainTextRule()],
            'tinggal_bersama' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'anak_ke' => ['nullable', 'integer', 'min:1'],
            'warna_favorit' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'makanan_favorit' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'bahasa_keseharian' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'permainan_online' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'permainan_offline' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'nilai_tka' => ['nullable', 'numeric', 'between:0,100'],
            'catatan' => ['nullable', 'string', 'max:4000', $this->plainTextRule()],
        ]);

        $siswa = Siswa::create($validated + ['user_id' => null]);

        return response()->json([
            'status' => 'success',
            'message' => 'Data siswa berhasil ditambahkan.',
            'data' => $siswa,
        ], 201);
    }

    public function show(string|int $id): JsonResponse
    {
        $siswa = Siswa::with([
            'user',
            'riwayatKelas.kelas',
            'nilaiRapor.mataPelajaran',
            'asesmenKarakteristik',
            'rekomendasiProdi.klaster',
        ])->find($id);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data detail siswa berhasil diambil.',
            'data' => $siswa,
        ], 200);
    }

    public function update(Request $request, string|int $id): JsonResponse
    {
        abort_if(stripos($request->getContent(), '\\u0000') !== false, 422, 'Format teks tidak valid.');
        $siswa = Siswa::find($id);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'user_id' => ['prohibited'],
            'username' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($siswa->user_id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'nisn' => ['sometimes', 'string', 'digits:10', Rule::unique('siswa', 'nisn')->ignore($siswa->id)],
            'nis' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'nama_lengkap' => ['sometimes', 'string', 'max:255', $this->plainTextRule()],
            'nama_panggilan' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'jenis_kelamin' => ['sometimes', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'tanggal_lahir' => ['nullable', 'date'],
            'agama' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'golongan_darah' => ['nullable', 'string', 'max:5'],
            'alamat_rumah' => ['nullable', 'string', 'max:2000', $this->plainTextRule()],
            'tinggal_bersama' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'anak_ke' => ['nullable', 'integer', 'min:1'],
            'warna_favorit' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'makanan_favorit' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'bahasa_keseharian' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'permainan_online' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'permainan_offline' => ['nullable', 'string', 'max:255', $this->plainTextRule()],
            'nilai_tka' => ['nullable', 'numeric', 'between:0,100'],
            'catatan' => ['nullable', 'string', 'max:4000', $this->plainTextRule()],
            'kelas' => ['nullable', 'string', 'max:100'],
            'nama_kelas' => ['nullable', 'string', 'max:100'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $namaKelas = trim((string) ($validated['kelas'] ?? ($validated['nama_kelas'] ?? '')));

        if ($siswa->user) {
            $userUpdates = [];
            if ($request->filled('username')) {
                $userUpdates['username'] = $request->input('username');
            }
            if ($request->filled('password')) {
                $userUpdates['password'] = Hash::make($request->input('password'));
            }
            if (! empty($userUpdates)) {
                $siswa->user->update($userUpdates);
            }
        }

        unset($validated['username'], $validated['password'], $validated['foto_profil'], $validated['kelas'], $validated['nama_kelas']);

        if ($request->hasFile('foto_profil')) {
            if ($siswa->foto_profil && Storage::disk('public')->exists($siswa->foto_profil)) {
                Storage::disk('public')->delete($siswa->foto_profil);
            }
            $validated['foto_profil'] = $request->file('foto_profil')->store('profil-siswa', 'public');
        }

        $siswa->update($validated);

        if ($namaKelas !== '') {
            $this->syncKelasSiswa($siswa, $namaKelas);
        }

        $siswa->load(['user', 'riwayatKelas.kelas']);

        return response()->json([
            'status' => 'success',
            'message' => 'Data siswa berhasil diperbarui.',
            'data' => $siswa,
        ], 200);
    }

    /**
     * Unggah atau perbarui pas foto resmi siswa oleh Administrator.
     */
    public function uploadFoto(Request $request, string|int $id): JsonResponse
    {
        $siswa = Siswa::find($id);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $request->validate([
            'foto_profil' => ['required_without:foto', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'foto' => ['required_without:foto_profil', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'foto_profil.max' => 'Ukuran foto profil maksimal 2 MB.',
            'foto.max' => 'Ukuran foto profil maksimal 2 MB.',
            'foto_profil.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
            'foto.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
        ]);

        $file = $request->file('foto_profil') ?? $request->file('foto');

        if ($siswa->foto_profil && Storage::disk('public')->exists($siswa->foto_profil)) {
            Storage::disk('public')->delete($siswa->foto_profil);
        }

        $path = $file->store('profil-siswa', 'public');
        $siswa->update(['foto_profil' => $path]);

        return response()->json([
            'status' => 'success',
            'message' => 'Foto profil siswa berhasil diperbarui.',
            'data' => [
                'id' => $siswa->id,
                'foto_profil' => $siswa->foto_profil,
                'foto_profil_url' => $siswa->foto_profil_url,
            ],
        ], 200);
    }

    public function destroy(string|int $id): JsonResponse
    {
        $siswa = Siswa::find($id);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $user = $siswa->user;

        if ($user) {
            $user->delete();
        } else {
            $siswa->delete();
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data siswa berhasil dihapus.',
        ], 200);
    }

    /**
     * Sinkronkan kelas aktif siswa ke tabel kelas dan riwayat_kelas.
     */
    private function syncKelasSiswa(Siswa $siswa, string $namaKelas): void
    {
        $tingkat = 12;
        if (preg_match('/(10|11|12|X|XI|XII)/i', $namaKelas, $m)) {
            $u = strtoupper($m[1]);
            $tingkat = ($u === '10' || $u === 'X') ? 10 : (($u === '11' || $u === 'XI') ? 11 : 12);
        }

        $bulan = (int) date('n');
        $tahun = (int) date('Y');
        $tahunAjaran = $bulan >= 7 ? "{$tahun}/" . ($tahun + 1) : ($tahun - 1) . "/{$tahun}";

        $kelas = Kelas::firstOrCreate(
            ['nama_kelas' => $namaKelas],
            ['tingkat' => $tingkat, 'tahun_ajaran' => $tahunAjaran]
        );

        RiwayatKelas::updateOrCreate(
            ['siswa_id' => $siswa->id, 'kelas_id' => $kelas->id],
            ['tanggal_mulai' => now()->toDateString(), 'keterangan' => 'Penetapan kelas Admin ' . $tahunAjaran]
        );
    }
}
