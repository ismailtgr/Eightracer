<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function daftarSiswa()
    {
        $daftar = Siswa::with('riwayatKelas.kelas')
            ->orderBy('nama_lengkap')
            ->get()
            ->map(fn (Siswa $s) => [
                'id'           => $s->id,
                'nisn'         => $s->nisn,
                'nis'          => $s->nis,
                'nama_lengkap' => $s->nama_lengkap,
                'kelas'        => $s->riwayatKelas->last()?->kelas?->nama_kelas ?? '-',
            ])
            ->values();

        return response()->json([
            'daftar_siswa' => $daftar,
        ]);
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string|max:255|unique:users,username',
            'password' => 'required|string|min:8|confirmed',
        ]);

        // Registrasi publik selalu menetapkan role siswa untuk mencegah privilege escalation
        $user = User::create([
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role'     => 'siswa',
        ]);

        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => 'Registrasi berhasil',
            'user'    => $user,
            'token'   => $token,
        ], 201);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        $identifier = trim($validated['username']);
        $password   = trim($validated['password']);

        $siswaHasEmail = Schema::hasColumn('siswa', 'email');

        // Cari user berdasarkan username, atau fallback ke NISN/NIS/Nama/Email siswa / NIP guru
        $user = User::with(['administrator', 'guru.kelasBinaan', 'siswa.riwayatKelas.kelas'])
            ->where('username', $identifier)
            ->orWhereHas('siswa', function ($q) use ($identifier, $siswaHasEmail) {
                $q->where('nisn', $identifier)
                  ->orWhere('nis', $identifier)
                  ->when($siswaHasEmail, fn ($sub) => $sub->orWhere('email', $identifier))
                  ->orWhere('nama_lengkap', $identifier)
                  ->orWhere('nama_panggilan', $identifier)
                  ->orWhere('nama_lengkap', 'like', "%{$identifier}%");
            })
            ->orWhereHas('guru', function ($q) use ($identifier) {
                $q->where('nip', $identifier);
            })
            ->first();

        // Jika siswa hasil import belum memiliki relasi User, buat dan hubungkan otomatis
        if (! $user) {
            $siswaMatch = Siswa::with('riwayatKelas.kelas')
                ->where('nisn', $identifier)
                ->orWhere('nis', $identifier)
                ->orWhere('nama_lengkap', $identifier)
                ->orWhere('nama_lengkap', 'like', "%{$identifier}%")
                ->first();

            if ($siswaMatch) {
                $user = User::firstOrCreate(
                    ['username' => $siswaMatch->nisn],
                    [
                        'password' => password_hash($siswaMatch->nisn, PASSWORD_BCRYPT, ['cost' => 4]),
                        'role'     => 'siswa',
                    ]
                );
                if ((int) $siswaMatch->user_id !== (int) $user->id) {
                    $siswaMatch->update(['user_id' => $user->id]);
                }
                $user->load(['administrator', 'guru.kelasBinaan', 'siswa.riwayatKelas.kelas']);
            }
        }

        // Jika wali kelas / guru belum memiliki relasi User, buat dan hubungkan otomatis
        if (! $user) {
            $guruMatch = Guru::with('kelasBinaan')
                ->where('nip', $identifier)
                ->first();

            if ($guruMatch) {
                $user = User::firstOrCreate(
                    ['username' => $guruMatch->nip],
                    [
                        'password' => Hash::make($guruMatch->nip),
                        'role'     => 'guru',
                    ]
                );
                if ((int) $guruMatch->user_id !== (int) $user->id) {
                    $guruMatch->update(['user_id' => $user->id]);
                }
                $user->load(['administrator', 'guru.kelasBinaan', 'siswa.riwayatKelas.kelas']);
            }
        }

        $passwordValid = false;
        if ($user) {
            if (Hash::check($password, $user->password)) {
                $passwordValid = true;
            } elseif (app()->environment('local')) {
                // Fallback demo hanya diizinkan pada lingkungan local, dinonaktifkan di production & testing
                if ($user->role === 'siswa' && $user->siswa) {
                    $validStudentPasswords = array_filter([
                        $user->siswa->nisn,
                        $user->siswa->nis,
                        $user->username,
                        'password123',
                        'siswa123',
                    ]);
                    if (in_array($password, $validStudentPasswords, true)) {
                        $passwordValid = true;
                    }
                } elseif ($user->role === 'guru' && $user->guru) {
                    $validGuruPasswords = array_filter([
                        $user->guru->nip,
                        $user->username,
                        'password123',
                        'guru123',
                        'walikelas123',
                    ]);
                    if (in_array($password, $validGuruPasswords, true)) {
                        $passwordValid = true;
                    }
                }
            }
        }

        if (! $user || ! $passwordValid) {
            throw ValidationException::withMessages([
                'username' => ['Username atau password salah.'],
            ]);
        }

        if (($user->is_active ?? true) === false) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'Akun Anda sedang dinonaktifkan oleh Administrator.',
            ], 403);
        }

        // Hapus token lama agar 1 sesi = 1 token
        $user->tokens()->delete();

        $token = $user->createToken('auth-token')->plainTextToken;

        $userPayload = $this->buildUserPayload($user);
        $formattedUser = $this->formatUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data'    => [
                'token' => $token,
                'user'  => $userPayload,
            ],
            // Gabungkan atribut profil main & key B2 agar semua frontend kompatibel
            'user'    => array_merge($userPayload, $formattedUser),
            'token'   => $token,
        ]);
    }

    public function me(Request $request)
    {
        $user = $request->user()->load(['administrator', 'guru.kelasBinaan', 'siswa.riwayatKelas.kelas']);
        $userPayload = $this->buildUserPayload($user);
        $formattedUser = $this->formatUser($user);

        return response()->json([
            'success' => true,
            'message' => 'Data user berhasil diambil.',
            'data'    => [
                'user' => $userPayload,
            ],
            'user'    => array_merge($userPayload, $formattedUser),
            ...$userPayload,
        ]);
    }

    /**
     * Susun data user beserta role dan profil terkait (siswa / guru / administrator).
     */
    private function buildUserPayload(User $user): array
    {
        $payload = $user->only(['id', 'username', 'role', 'created_at', 'updated_at']);

        if ($user->role === 'siswa') {
            $siswa = $user->siswa()->with('riwayatKelas.kelas')->first();

            $payload['siswa'] = $siswa ? [
                'id'           => $siswa->id,
                'nisn'         => $siswa->nisn,
                'nama_lengkap' => $siswa->nama_lengkap,
                'kelas'        => optional(optional($siswa->riwayatKelas->first())->kelas)->nama_kelas,
            ] : null;
        } elseif ($user->role === 'administrator') {
            $payload['administrator'] = $user->administrator;
        } elseif ($user->role === 'guru') {
            $payload['guru'] = $user->guru;
        }

        return $payload;
    }
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'message' => 'Logout berhasil',
        ]);
    }

    private function formatUser(User $user): array
    {
        $guru = $user->guru;
        $kelasBinaan = $guru?->kelasBinaan?->last();

        if (! $kelasBinaan && $guru) {
            $kelasBinaan = \App\Models\Kelas::where('wali_kelas_id', $guru->id)->first();
            if (! $kelasBinaan && preg_match('/(?:Wali\s+Kelas\s+)([X|XI|XII][\w\-]*)/i', (string) $guru->jabatan, $matches)) {
                $namaKelasJabatan = trim($matches[1]);
                $kelasBinaan = \App\Models\Kelas::where('nama_kelas', $namaKelasJabatan)->first();
                if ($kelasBinaan && (int) $kelasBinaan->wali_kelas_id !== (int) $guru->id) {
                    $kelasBinaan->update(['wali_kelas_id' => $guru->id]);
                }
            }
        }

        $isWaliKelas = $kelasBinaan !== null
            || str_contains(strtolower((string) $guru?->jabatan), 'wali kelas');

        $profil = match ($user->role) {
            'administrator' => [
                'id'           => $user->administrator?->id,
                'nama_lengkap' => $user->administrator?->nama_lengkap ?? $user->username,
            ],
            'guru' => [
                'id'                => $user->guru?->id,
                'nip'               => $user->guru?->nip,
                'nama_lengkap'      => $user->guru?->nama_lengkap ?? $user->username,
                'jabatan'           => $user->guru?->jabatan,
                'inisial'           => $user->guru?->inisial,
                'foto_profil_url'   => $user->guru?->foto_profil_url,
                'apakah_wali_kelas' => $isWaliKelas,
                'sub_peran'         => $isWaliKelas ? 'wali_kelas' : 'guru_bk',
                'kelas_binaan'      => $kelasBinaan ? [
                    'id'           => $kelasBinaan->id,
                    'nama_kelas'   => $kelasBinaan->nama_kelas,
                    'tingkat'      => $kelasBinaan->tingkat,
                    'tahun_ajaran' => $kelasBinaan->tahun_ajaran,
                ] : null,
            ],
            'siswa' => [
                'id'                   => $user->siswa?->id,
                'nisn'                 => $user->siswa?->nisn,
                'nis'                  => $user->siswa?->nis,
                'nama_lengkap'         => $user->siswa?->nama_lengkap ?? $user->username,
                'nama_panggilan'       => $user->siswa?->nama_panggilan,
                'inisial'              => $user->siswa?->inisial,
                'foto_profil_url'      => $user->siswa?->foto_profil_url,
                'email'                => $user->siswa?->email,
                'jenis_kelamin'        => $user->siswa?->jenis_kelamin,
                'kelas'                => $user->siswa?->riwayatKelas?->last()?->kelas?->nama_kelas,
                'tingkat_kelas'        => $user->siswa?->deteksiTingkatKelas() ?? 'X',
                'label_tingkat_kelas'  => $user->siswa?->labelTingkatKelas() ?? 'Kelas 10',
                'fase_kurikulum'       => $user->siswa?->deteksiFaseKurikulum() ?? 'Fase E',
                'tahun_ajaran'         => $user->siswa?->riwayatKelas?->last()?->kelas?->tahun_ajaran,
                'kontrol_akses'        => $user->siswa?->kontrolAksesMenu(),
            ],
            default => null,
        };

        return [
            'id'           => $user->id,
            'username'     => $user->username,
            'role'         => $user->role,
            'nama_lengkap' => $profil['nama_lengkap'] ?? $user->username,
            'profil'       => $profil,
        ];
    }
}