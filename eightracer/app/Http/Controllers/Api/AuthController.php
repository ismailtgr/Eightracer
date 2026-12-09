<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\SchoolAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function daftarSiswa()
    {
        return response()->json(['message' => 'Pendaftaran mandiri ditutup. Hubungi admin sekolah untuk informasi akun.'], 410);
    }

    public function register(Request $request)
    {
        return response()->json(['message' => 'Pendaftaran mandiri ditutup. Akun siswa disiapkan oleh admin sekolah.'], 410);
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'username' => 'required_without_all:email,nisn|nullable|string|max:255|prohibits:email,nisn',
            'email' => 'required_without_all:username,nisn|nullable|email:rfc|max:255|prohibits:username,nisn',
            'nisn' => 'required_without_all:username,email|nullable|digits:10|prohibits:username,email',
            'password' => 'required|string|max:1024',
            'role' => 'prohibited',
        ]);

        $identifier = trim((string) ($validated['username'] ?? $validated['email'] ?? $validated['nisn']));
        $password = $validated['password'];

        $siswaHasEmail = Schema::hasColumn('siswa', 'email');

        // Cari user berdasarkan username, atau fallback ke NISN/NIS/Nama/Email siswa / NIP guru
        $user = User::with(['administrator', 'guru.kelasBinaan', 'siswa.riwayatKelas.kelas'])
            ->where('username', $identifier)
            ->orWhere('email', mb_strtolower($identifier))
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

        $passwordValid = false;
        if ($user) {
            $passwordValid = $user->password !== null && Hash::check($password, $user->password);
        }

        if (! $user || ! $passwordValid) {
            throw ValidationException::withMessages([
                'email' => ['Nama pengguna, email, NISN, atau kata sandi salah.'],
            ]);
        }
        abort_unless(SchoolAccess::canAuthenticate($user), 403, 'Akun belum aktif. Hubungi admin sekolah.');

        if (($user->is_active ?? true) === false) {
            return response()->json([
                'success' => false,
                'status'  => 'error',
                'message' => 'Akun Anda sedang dinonaktifkan oleh Administrator.',
            ], 403);
        }

        // Hapus token lama agar 1 sesi = 1 token
        $user->tokens()->delete();

        $jamBerlaku = $user->role === 'siswa' && ! SchoolAccess::isStaff($user) ? 168 : 72;
        $expiresAt = now()->addHours($jamBerlaku);
        $token = $user->createToken('auth-token', ['*'], $expiresAt)->plainTextToken;

        $userPayload = $this->buildUserPayload($user);
        $formattedUser = $this->formatUser($user);
        $authUser = $this->sharedAuthUser($user, $userPayload, $formattedUser);

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil',
            'data'    => [
                'token' => $token,
                'user'  => $userPayload,
                'expires_at' => $expiresAt->toIso8601String(),
            ],
            // Gabungkan atribut profil main & key B2 agar semua frontend kompatibel
            'user'    => $authUser,
            'token'   => $token,
            'expires_at' => $expiresAt->toIso8601String(),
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
            'user'    => $this->sharedAuthUser($user, $userPayload, $formattedUser),
            ...$userPayload,
            ...$this->sharedAuthUser($user, $userPayload, $formattedUser),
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

    /** Preserve the shared main-auth payload while exposing B4 session metadata. */
    private function sharedAuthUser(User $user, array $payload, array $formatted): array
    {
        $isStaff = SchoolAccess::isStaff($user);
        $name = $formatted['nama_lengkap'] ?? $user->full_name ?? $user->username;

        return array_merge($payload, $formatted, [
            'full_name' => $name,
            'email' => $user->email,
            'email_verified' => $user->email_verified_at !== null,
            'school_staff' => $isStaff,
            'school_role' => $isStaff && $user->role === 'guru' ? 'guru_bk' : $user->role,
            'account_active' => SchoolAccess::canAuthenticate($user),
            'school_provisioned' => $user->school_provisioned_at !== null,
            'password_change_recommended' => $user->school_provisioned_at !== null && $user->school_password_changed_at === null,
        ]);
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
