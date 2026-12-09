<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Kelas;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SiswaAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Siswa::with(['user', 'riwayatKelas.kelas'])
            ->withCount([
                'nilaiRapor',
                'rekapPresensi',
                'catatanKarakter',
                'riwayatKelas',
            ])
            ->withAvg('nilaiRapor', 'nilai_akhir');

        if ($request->filled('nama_lengkap')) {
            $query->where('nama_lengkap', 'like', '%' . $request->query('nama_lengkap') . '%');
        }

        if ($request->filled('nisn')) {
            $query->where('nisn', 'like', '%' . $request->query('nisn') . '%');
        }

        if ($request->filled('kelas')) {
            $query->whereHas('riwayatKelas.kelas', function ($q) use ($request) {
                $q->where('nama_kelas', 'like', '%' . $request->query('kelas') . '%');
            });
        }

        $siswa = $query->paginate(10);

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
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $targetUsername = $request->filled('username') ? $request->input('username') : $request->input('nisn');

        // Pastikan username yang akan dipakai belum ada di tabel users (mencegah HTTP 500 QueryException)
        if ($targetUsername && User::where('username', $targetUsername)->exists()) {
            throw ValidationException::withMessages([
                'username' => ['Username atau NISN "' . $targetUsername . '" sudah terdaftar sebagai akun pengguna.'],
            ]);
        }

        $validated = $request->validate([
            'username' => ['nullable', 'string', 'max:255', 'unique:users,username'],
            'password' => ['nullable', 'string', 'min:8'],
            'nisn' => ['required', 'string', 'max:255', 'unique:siswa,nisn'],
            'nis' => ['nullable', 'string', 'max:255'],
            'nama_lengkap' => ['required', 'string', 'max:255'],
            'nama_panggilan' => ['nullable', 'string', 'max:255'],
            'jenis_kelamin' => ['required', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:255'],
            'tanggal_lahir' => ['nullable', 'date'],
            'agama' => ['nullable', 'string', 'max:255'],
            'golongan_darah' => ['nullable', 'string', 'max:5'],
            'alamat_rumah' => ['nullable', 'string'],
            'tinggal_bersama' => ['nullable', 'string', 'max:255'],
            'anak_ke' => ['nullable', 'integer', 'min:1'],
            'warna_favorit' => ['nullable', 'string', 'max:255'],
            'makanan_favorit' => ['nullable', 'string', 'max:255'],
            'bahasa_keseharian' => ['nullable', 'string', 'max:255'],
            'permainan_online' => ['nullable', 'string', 'max:255'],
            'permainan_offline' => ['nullable', 'string', 'max:255'],
            'nilai_tka' => ['nullable', 'numeric', 'between:0,100'],
            'catatan' => ['nullable', 'string'],
            'kelas' => ['nullable', 'string', 'max:100'],
            'nama_kelas' => ['nullable', 'string', 'max:100'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $namaKelas = trim((string) ($validated['kelas'] ?? ($validated['nama_kelas'] ?? '')));

        $siswa = DB::transaction(function () use ($request, $validated, $targetUsername, $namaKelas) {
            $username = $validated['username'] ?? $targetUsername;
            $password = $validated['password'] ?? $validated['nisn'];

            $user = User::create([
                'username' => $username,
                'password' => Hash::make($password),
                'role' => 'siswa',
            ]);

            unset($validated['username'], $validated['password'], $validated['foto_profil'], $validated['kelas'], $validated['nama_kelas']);
            $validated['user_id'] = $user->id;

            if ($request->hasFile('foto_profil')) {
                $validated['foto_profil'] = $request->file('foto_profil')->store('profil-siswa', 'public');
            }

            $created = Siswa::create($validated);

            if ($namaKelas !== '') {
                $this->syncKelasSiswa($created, $namaKelas);
            }

            return $created;
        });

        $siswa->load(['user', 'riwayatKelas.kelas']);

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
        $siswa = Siswa::find($id);

        if (! $siswa) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'username' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('users', 'username')->ignore($siswa->user_id)],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
            'nisn' => ['sometimes', 'string', 'max:255', Rule::unique('siswa', 'nisn')->ignore($siswa->id)],
            'nis' => ['nullable', 'string', 'max:255'],
            'nama_lengkap' => ['sometimes', 'string', 'max:255'],
            'nama_panggilan' => ['nullable', 'string', 'max:255'],
            'jenis_kelamin' => ['sometimes', Rule::in(['L', 'P'])],
            'tempat_lahir' => ['nullable', 'string', 'max:255'],
            'tanggal_lahir' => ['nullable', 'date'],
            'agama' => ['nullable', 'string', 'max:255'],
            'golongan_darah' => ['nullable', 'string', 'max:5'],
            'alamat_rumah' => ['nullable', 'string'],
            'tinggal_bersama' => ['nullable', 'string', 'max:255'],
            'anak_ke' => ['nullable', 'integer', 'min:1'],
            'warna_favorit' => ['nullable', 'string', 'max:255'],
            'makanan_favorit' => ['nullable', 'string', 'max:255'],
            'bahasa_keseharian' => ['nullable', 'string', 'max:255'],
            'permainan_online' => ['nullable', 'string', 'max:255'],
            'permainan_offline' => ['nullable', 'string', 'max:255'],
            'nilai_tka' => ['nullable', 'numeric', 'between:0,100'],
            'catatan' => ['nullable', 'string'],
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
