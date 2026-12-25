<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with([
            'siswa:id,user_id,nisn,nama_lengkap,tahun_lulus',
            'guru:id,user_id,nip,nama_lengkap',
            'administrator:id,user_id,nip,nama_lengkap',
        ]);

        if ($request->filled('username')) {
            $search = $request->query('username');
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', '%' . $search . '%')
                    ->orWhere('full_name', 'like', '%' . $search . '%')
                    ->orWhereHas('siswa', fn($sq) => $sq->where('nama_lengkap', 'like', '%' . $search . '%')->orWhere('nisn', 'like', '%' . $search . '%'))
                    ->orWhereHas('guru', fn($gq) => $gq->where('nama_lengkap', 'like', '%' . $search . '%'))
                    ->orWhereHas('administrator', fn($aq) => $aq->where('nama_lengkap', 'like', '%' . $search . '%'));
            });
        }

        if ($request->filled('role')) {
            $query->where('role', $request->query('role'));
        }

        if ($request->filled('angkatan')) {
            $angkatan = $request->query('angkatan');
            $query->whereHas('siswa', fn($q) => $q->where('tahun_lulus', $angkatan));
        }

        if ($request->has('is_active') && $request->query('is_active') !== '') {
            $isActive = filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($isActive !== null) {
                $query->where('is_active', $isActive);
            }
        }

        $users = $query->paginate(10)->through(function (User $user) {
            $data = $user->toArray();
            $data['nama'] = $user->siswa?->nama_lengkap
                ?? $user->guru?->nama_lengkap
                ?? $user->administrator?->nama_lengkap
                ?? $user->full_name;
            $data['nisn'] = $user->siswa?->nisn
                ?? $user->guru?->nip
                ?? $user->administrator?->nip
                ?? $user->username;
            $rawAngkatan = $user->siswa?->tahun_lulus;
            $data['angkatan'] = ($rawAngkatan !== null && preg_match('/\d{4}/', (string) $rawAngkatan, $m))
                ? $m[0]
                : null;
            return $data;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar pengguna berhasil diambil.',
            'data' => $users,
        ], 200);
    }

    public function bulkStatus(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in(['angkatan', 'ids'])],
            'is_active' => ['required', 'boolean'],
            'angkatan' => ['required_if:mode,angkatan', 'string'],
            'user_ids' => ['required_if:mode,ids', 'array'],
            'user_ids.*' => ['integer'],
        ]);

        $query = User::query()->where('role', 'siswa');

        if ($validated['mode'] === 'angkatan') {
            $query->whereHas('siswa', fn($q) => $q->where('tahun_lulus', $validated['angkatan']));
        } else {
            $query->whereIn('id', $validated['user_ids']);
        }

        $updated = $query->update(['is_active' => (bool) $validated['is_active']]);

        return response()->json([
            'status' => 'success',
            'message' => 'Status pengguna berhasil diperbarui.',
            'updated_count' => $updated,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['administrator', 'admin', 'guru', 'siswa'])],
        ]);

        $role = $validated['role'] === 'admin' ? 'administrator' : $validated['role'];

        $user = User::create([
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role' => $role,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengguna berhasil dibuat.',
            'data' => $user,
        ], 201);
    }

    public function show(string|int $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data pengguna berhasil diambil.',
            'data' => $user,
        ], 200);
    }

    public function update(Request $request, string|int $id): JsonResponse
    {
        $user = User::with('siswa')->find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'max:255',
                Rule::unique('users', 'username')->ignore($user->id),
            ],
            'nisn_nik' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('siswa', 'nisn')->ignore($user->siswa?->id),
            ],
            'nama' => ['nullable', 'string', 'max:255'],
            'angkatan' => ['nullable', 'string', 'max:10'],
            'role' => [
                'sometimes',
                Rule::in(['administrator', 'admin', 'guru', 'siswa']),
            ],
            'password' => ['nullable', 'string', 'min:8'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $roleBaru = $validated['role'] ?? $user->role;

        if ($roleBaru === 'admin') {
            $roleBaru = 'administrator';
        }

        // Validasi khusus akun siswa.
        if ($roleBaru === 'siswa') {
            if (empty($validated['nisn_nik'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'NISN wajib diisi untuk akun siswa.',
                ], 422);
            }

            if (empty($validated['nama'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Nama lengkap wajib diisi untuk akun siswa.',
                ], 422);
            }

            if (empty($validated['angkatan'])) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Angkatan wajib diisi untuk akun siswa.',
                ], 422);
            }
        }

        if (
            array_key_exists('is_active', $validated)
            && ! (bool) $validated['is_active']
            && (
                $user->role === 'administrator'
                || $user->id === $request->user()?->id
            )
        ) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun administrator atau akun yang sedang digunakan tidak dapat dinonaktifkan.',
            ], 422);
        }

        DB::transaction(function () use ($user, $validated, $roleBaru) {
            // Perbarui data akun pada tabel users.
            $user->username = $validated['nisn_nik']
                ?? $validated['username'];

            $user->role = $roleBaru;

            if (array_key_exists('is_active', $validated)) {
                $user->is_active = (bool) $validated['is_active'];
            }

            if (! empty($validated['password'])) {
                $user->password = $validated['password'];
            }

            $user->save();

            // Perbarui profil siswa jika role akhirnya adalah siswa.
            if ($roleBaru === 'siswa') {
                $siswa = $user->siswa;

                if (! $siswa) {
                    $siswa = new \App\Models\Siswa();
                    $siswa->user_id = $user->id;
                }

                $siswa->nisn = $validated['nisn_nik'];
                $siswa->nama_lengkap = $validated['nama'];
                $siswa->tahun_lulus = $validated['angkatan'];

                $siswa->save();
            }

            // Jika akun dinonaktifkan, cabut token autentikasinya.
            if (
                array_key_exists('is_active', $validated)
                && ! (bool) $validated['is_active']
            ) {
                $user->tokens()->delete();
            }
        });

        $user->load([
            'siswa:id,user_id,nisn,nama_lengkap,tahun_lulus',
            'guru:id,user_id,nip,nama_lengkap',
            'administrator:id,user_id,nip,nama_lengkap',
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Pengguna berhasil diperbarui.',
            'data' => $user,
        ], 200);
    }

    /**
     * Menonaktifkan atau mengaktifkan kembali akun pengguna tanpa menghapus riwayat datanya (UC-18).
     */
    public function toggleStatus(Request $request, string|int $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        if ($request->user() && (int) $request->user()->id === (int) $user->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Anda tidak dapat menonaktifkan akun Anda sendiri.',
            ], 422);
        }

        $newStatus = $request->has('is_active')
            ? $request->boolean('is_active')
            : ! ($user->is_active ?? true);

        $user->is_active = $newStatus;
        $user->save();

        if (! $newStatus) {
            $user->tokens()->delete();
        }

        return response()->json([
            'status' => 'success',
            'message' => $newStatus ? 'Akun pengguna berhasil diaktifkan kembali.' : 'Akun pengguna berhasil dinonaktifkan.',
            'data' => $user,
        ], 200);
    }

    public function destroy(Request $request, string|int $id): JsonResponse
    {
        $user = User::find($id);

        if (! $user) {
            return response()->json([
                'status' => 'error',
                'message' => 'Pengguna tidak ditemukan.',
            ], 404);
        }

        if ($user->role === 'administrator' || $user->id === $request->user()?->id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akun administrator tidak dapat dihapus.',
            ], 422);
        }

        $user->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Akun berhasil dihapus.',
        ], 200);
    }
}
