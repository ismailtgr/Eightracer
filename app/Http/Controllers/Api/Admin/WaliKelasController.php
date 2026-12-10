<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class WaliKelasController extends Controller
{
    /**
     * Tampilkan daftar seluruh Wali Kelas beserta kelas yang diampu dan status akunnya.
     */
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        // Ambil semua guru yang bertindak sebagai wali kelas
        $query = Guru::with(['kelasBinaan.riwayatKelas', 'user'])
            ->where(function ($q) {
                $q->where('jabatan', 'like', '%Wali Kelas%')
                  ->orWhereHas('kelasBinaan');
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%")
                  ->orWhere('jabatan', 'like', "%{$search}%")
                  ->orWhereHas('kelasBinaan', function ($qk) use ($search) {
                      $qk->where('nama_kelas', 'like', "%{$search}%");
                  });
            });
        }

        $daftarGuru = $query->orderBy('nama_lengkap')->get();

        // Ambil semua daftar kelas agar admin dapat memetakan/memilih rombel binaan
        $daftarKelas = Kelas::with(['waliKelas', 'riwayatKelas'])
            ->get()
            ->sortBy('nama_kelas', SORT_NATURAL)
            ->values()
            ->map(function (Kelas $k) {
                return [
                    'id'              => $k->id,
                    'nama_kelas'      => $k->nama_kelas,
                    'tingkat'         => $k->tingkat,
                    'tahun_ajaran'    => $k->tahun_ajaran,
                    'wali_kelas_id'   => $k->wali_kelas_id,
                    'wali_kelas_nama' => $k->waliKelas?->nama_lengkap,
                    'wali_kelas_nip'  => $k->waliKelas?->nip,
                    'total_siswa'     => $k->riwayatKelas->count(),
                ];
            });

        $daftarWaliKelas = $daftarGuru->map(fn (Guru $g) => $this->formatWaliKelas($g))->values();

        return response()->json([
            'judul'    => 'Mengelola Wali Kelas',
            'subjudul' => 'Kelola identitas, penugasan rombel binaan, serta akun login wali kelas untuk proses validasi nilai dan profil siswa.',
            'ringkasan' => [
                'total_wali_kelas' => $daftarWaliKelas->count(),
                'total_kelas'      => $daftarKelas->count(),
                'kelas_terisi'     => $daftarKelas->whereNotNull('wali_kelas_id')->count(),
                'kelas_kosong'     => $daftarKelas->whereNull('wali_kelas_id')->count(),
            ],
            'total'                 => $daftarWaliKelas->count(),
            'data'                  => $daftarWaliKelas,
            'daftar_kelas_tersedia' => $daftarKelas,
        ]);
    }

    /**
     * Tampilkan detail 1 Wali Kelas.
     */
    public function show(Guru $guru): JsonResponse
    {
        $guru->load(['kelasBinaan.riwayatKelas', 'user']);

        return response()->json([
            'judul_modal'    => 'Kelola Identitas Wali Kelas',
            'subjudul_modal' => 'Perbarui identitas, penugasan kelas ampu, dan akun login wali kelas.',
            'data'           => $this->formatWaliKelas($guru),
        ]);
    }

    /**
     * Simpan Wali Kelas baru beserta akun login (username = NIP) dan kaitkan ke kelas yang diampu.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_lengkap' => 'required|string|max:255',
            'nip'          => 'required|string|max:50|unique:guru,nip',
            'kelas_id'     => 'required|exists:kelas,id',
            'password'     => 'nullable|string|min:4',
            'jabatan'      => 'nullable|string|max:150',
            'foto_profil'  => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
        ], [
            'nama_lengkap.required' => 'Nama Lengkap Wali Kelas wajib diisi.',
            'nip.required'          => 'Nomor Induk Pegawai (NIP) wajib diisi sebagai identitas dan username login.',
            'nip.unique'            => 'NIP tersebut sudah terdaftar pada sistem.',
            'kelas_id.required'     => 'Silakan pilih kelas yang diampu oleh wali kelas.',
            'kelas_id.exists'       => 'Kelas yang dipilih tidak valid.',
            'foto_profil.image'     => 'Berkas foto profil harus berupa gambar.',
            'foto_profil.mimes'     => 'Format foto profil harus JPG atau PNG.',
            'foto_profil.max'       => 'Ukuran foto profil maksimal 2MB.',
        ]);

        $guru = DB::transaction(function () use ($request, $validated) {
            $nip           = trim($validated['nip']);
            $namaLengkap   = trim($validated['nama_lengkap']);
            $kelasId       = (int) $validated['kelas_id'];
            $passwordPlain = !empty($validated['password']) ? trim($validated['password']) : $nip;

            // 1. Buat atau perbarui akun User (role: guru)
            $user = User::where('username', $nip)->first();
            if (! $user) {
                $user = User::create([
                    'username' => $nip,
                    'password' => Hash::make($passwordPlain),
                    'role'     => 'guru',
                ]);
            } else {
                $user->update([
                    'password' => Hash::make($passwordPlain),
                    'role'     => 'guru',
                ]);
            }

            // 2. Simpan foto jika ada
            $pathFoto = null;
            if ($request->hasFile('foto_profil')) {
                $pathFoto = $request->file('foto_profil')->store('wali-kelas', 'public');
            }

            // 3. Ambil target kelas
            $kelas = Kelas::findOrFail($kelasId);

            // 4. Buat entitas Guru
            $guruBaru = Guru::create([
                'user_id'      => $user->id,
                'nip'          => $nip,
                'nama_lengkap' => $namaLengkap,
                'jabatan'      => $validated['jabatan'] ?? ("Wali Kelas " . $kelas->nama_kelas),
                'foto_profil'  => $pathFoto,
            ]);

            // 5. Kaitkan kelas binaan: update wali_kelas_id pada tabel kelas
            $kelas->update(['wali_kelas_id' => $guruBaru->id]);

            return $guruBaru;
        });

        return response()->json([
            'message' => "Wali Kelas {$guru->nama_lengkap} berhasil ditambahkan! Akun siap digunakan untuk login dengan Username: {$guru->nip}.",
            'data'    => $this->formatWaliKelas($guru->fresh(['kelasBinaan.riwayatKelas', 'user'])),
        ], 201);
    }

    /**
     * Perbarui data Wali Kelas, pergantian kelas binaan, maupun password.
     */
    public function update(Request $request, Guru $guru): JsonResponse
    {
        $validated = $request->validate([
            'nama_lengkap' => 'sometimes|required|string|max:255',
            'nip'          => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('guru', 'nip')->ignore($guru->id),
            ],
            'kelas_id'     => 'nullable|exists:kelas,id',
            'password'     => 'nullable|string|min:4',
            'jabatan'      => 'nullable|string|max:150',
            'foto_profil'  => 'nullable|image|mimes:jpg,jpeg,png|max:2048',
            'hapus_foto'   => 'nullable|boolean',
        ], [
            'nama_lengkap.required' => 'Nama Lengkap Wali Kelas wajib diisi.',
            'nip.required'          => 'NIP wajib diisi.',
            'nip.unique'            => 'NIP sudah digunakan oleh Guru lain.',
            'kelas_id.exists'       => 'Kelas yang dipilih tidak ditemukan.',
            'foto_profil.image'     => 'Berkas foto harus berupa gambar.',
            'foto_profil.mimes'     => 'Format foto harus JPG atau PNG.',
            'foto_profil.max'       => 'Ukuran foto maksimal 2MB.',
        ]);

        DB::transaction(function () use ($request, $validated, $guru) {
            $payload = [];

            if (array_key_exists('nama_lengkap', $validated)) {
                $payload['nama_lengkap'] = trim($validated['nama_lengkap']);
            }

            if (array_key_exists('nip', $validated)) {
                $nipBaru = trim($validated['nip']);
                $payload['nip'] = $nipBaru;

                // Sinkronkan username User
                if ($guru->user && $guru->user->username !== $nipBaru) {
                    $sudahDipakai = User::where('username', $nipBaru)->where('id', '!=', $guru->user_id)->exists();
                    if (! $sudahDipakai) {
                        $guru->user->update(['username' => $nipBaru]);
                    }
                }
            }

            // Update password jika diisi
            if (!empty($validated['password']) && $guru->user) {
                $guru->user->update([
                    'password' => Hash::make(trim($validated['password'])),
                ]);
            }

            if (array_key_exists('jabatan', $validated) && $validated['jabatan'] !== null) {
                $payload['jabatan'] = trim($validated['jabatan']);
            }

            // Hapus foto jika diminta
            if (!empty($validated['hapus_foto']) && $guru->foto_profil) {
                Storage::disk('public')->delete($guru->foto_profil);
                $payload['foto_profil'] = null;
            }

            // Simpan foto baru jika diunggah
            if ($request->hasFile('foto_profil')) {
                if ($guru->foto_profil) {
                    Storage::disk('public')->delete($guru->foto_profil);
                }
                $payload['foto_profil'] = $request->file('foto_profil')->store('wali-kelas', 'public');
            }

            $guru->update($payload);

            // Update penugasan kelas jika kelas_id disertakan
            if (array_key_exists('kelas_id', $validated)) {
                $kelasIdBaru = $validated['kelas_id'] ? (int) $validated['kelas_id'] : null;

                if ($kelasIdBaru) {
                    // Lepaskan ampu kelas lama yang saat ini diasosiasikan dengan guru ini
                    Kelas::where('wali_kelas_id', $guru->id)
                        ->where('id', '!=', $kelasIdBaru)
                        ->update(['wali_kelas_id' => null]);

                    // Tugaskan ke kelas baru
                    Kelas::where('id', $kelasIdBaru)->update(['wali_kelas_id' => $guru->id]);

                    // Perbarui jabatan otomatis jika belum di-set custom
                    if (empty($validated['jabatan'])) {
                        $kelasBaru = Kelas::find($kelasIdBaru);
                        if ($kelasBaru) {
                            $guru->update(['jabatan' => "Wali Kelas {$kelasBaru->nama_kelas}"]);
                        }
                    }
                }
            }
        });

        return response()->json([
            'message' => 'Data Wali Kelas berhasil diperbarui.',
            'data'    => $this->formatWaliKelas($guru->fresh(['kelasBinaan.riwayatKelas', 'user'])),
        ]);
    }

    /**
     * Hapus foto profil Wali Kelas.
     */
    public function hapusFoto(Guru $guru): JsonResponse
    {
        if ($guru->foto_profil) {
            Storage::disk('public')->delete($guru->foto_profil);
            $guru->update(['foto_profil' => null]);
        }

        return response()->json([
            'message' => 'Foto profil Wali Kelas berhasil dihapus.',
            'data'    => $this->formatWaliKelas($guru->fresh(['kelasBinaan.riwayatKelas', 'user'])),
        ]);
    }

    /**
     * Hapus data Wali Kelas, lepaskan kelas yang diampu, dan nonaktifkan akun user-nya.
     */
    public function destroy(Guru $guru): JsonResponse
    {
        $nama = $guru->nama_lengkap;

        DB::transaction(function () use ($guru) {
            // Lepaskan wali_kelas_id pada seluruh kelas binaan
            Kelas::where('wali_kelas_id', $guru->id)->update(['wali_kelas_id' => null]);

            // Hapus foto jika ada
            if ($guru->foto_profil) {
                Storage::disk('public')->delete($guru->foto_profil);
            }

            // Hapus akun user jika terkait
            if ($guru->user) {
                $guru->user->delete();
            }

            $guru->delete();
        });

        return response()->json([
            'message' => "Wali Kelas {$nama} berhasil dihapus dari sistem.",
        ]);
    }

    /**
     * Format data Wali Kelas untuk respons JSON yang konsisten.
     */
    private function formatWaliKelas(Guru $g): array
    {
        $kelasCollection = $g->kelasBinaan->sortBy('nama_kelas', SORT_NATURAL)->values();
        $kelasUtama      = $kelasCollection->first();
        $totalSiswa      = $kelasCollection->sum(fn (Kelas $k) => $k->riwayatKelas->count());

        return [
            'id'              => $g->id,
            'inisial'         => $g->inisial,
            'nama_lengkap'    => $g->nama_lengkap,
            'nip'             => $g->nip,
            'label_nip'       => 'NIP: ' . $g->nip,
            'username'        => $g->nip,
            'jabatan'         => $g->jabatan ?? ($kelasUtama ? "Wali Kelas {$kelasUtama->nama_kelas}" : "Wali Kelas"),
            'foto_profil'     => $g->foto_profil,
            'foto_profil_url' => $g->foto_profil_url,
            'kelas_id'        => $kelasUtama?->id,
            'nama_kelas'      => $kelasUtama?->nama_kelas ?? 'Belum Ditugaskan',
            'tingkat'         => $kelasUtama?->tingkat ?? 'X',
            'tahun_ajaran'    => $kelasUtama?->tahun_ajaran ?? '2026/2027',
            'total_siswa'     => $totalSiswa,
            'daftar_kelas'    => $kelasCollection->map(fn (Kelas $k) => [
                'id'           => $k->id,
                'nama_kelas'   => $k->nama_kelas,
                'tingkat'      => $k->tingkat,
                'tahun_ajaran' => $k->tahun_ajaran,
                'total_siswa'  => $k->riwayatKelas->count(),
            ])->all(),
            'user_id'         => $g->user_id,
            'status_akun'     => $g->user ? 'Aktif' : 'Siap Aktivasi',
        ];
    }
}

