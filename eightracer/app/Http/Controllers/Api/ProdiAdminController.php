<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KlasterProdi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProdiAdminController extends Controller
{
    private const SOSHUM_KEYWORDS = [
        'soshum',
        'hukum',
        'ekonomi',
        'manajemen',
        'akuntansi',
        'bisnis',
        'komunikasi',
        'psikologi',
        'humaniora',
        'sosial',
        'politik',
        'hubungan internasional',
        'pendidikan',
        'bahasa',
        'sastra',
        'seni',
    ];

    private function resolveKelompokRumpun(KlasterProdi $item): string
    {
        $nama = strtolower(trim((string) ($item->nama_klaster ?? '')));
        $desk = strtolower(trim((string) ($item->deskripsi ?? '')));
        if (str_contains($desk, 'soshum')) {
            return 'SOSHUM';
        }
        if (str_contains($desk, 'saintek')) {
            return 'SAINTEK';
        }
        foreach (self::SOSHUM_KEYWORDS as $kw) {
            if (str_contains($nama, $kw)) {
                return 'SOSHUM';
            }
        }

        return 'SAINTEK';
    }

    public function index(Request $request): JsonResponse
    {
        $query = KlasterProdi::with(['mataPelajaran']);

        if ($request->filled('nama_klaster')) {
            $query->where('nama_klaster', 'like', '%' . $request->query('nama_klaster') . '%');
        }

        if ($request->filled('nama_prodi')) {
            $query->where(function ($q) use ($request) {
                $term = '%' . $request->query('nama_prodi') . '%';
                $q->where('nama_klaster', 'like', $term)
                  ->orWhere('deskripsi', 'like', $term);
            });
        }

        if ($request->filled('kode_riasec')) {
            $query->where('kode_riasec_relevan', 'like', '%' . $request->query('kode_riasec') . '%');
        }

        if ($request->filled('kelompok_rumpun')) {
            $rumpun = strtoupper(trim((string) $request->query('kelompok_rumpun')));
            if ($rumpun === 'SOSHUM') {
                $query->where(function ($q) {
                    $q->where('deskripsi', 'like', '%soshum%');
                    foreach (self::SOSHUM_KEYWORDS as $kw) {
                        $q->orWhere('nama_klaster', 'like', '%' . $kw . '%');
                    }
                })->where(function ($q) {
                    $q->whereNull('deskripsi')
                      ->orWhere('deskripsi', 'not like', '%saintek%');
                });
            } elseif ($rumpun === 'SAINTEK') {
                $query->where(function ($q) {
                    $q->where('deskripsi', 'like', '%saintek%')
                      ->orWhere(function ($sub) {
                          $sub->where(function ($d) {
                              $d->whereNull('deskripsi')
                                ->orWhere('deskripsi', 'not like', '%soshum%');
                          });
                          foreach (self::SOSHUM_KEYWORDS as $kw) {
                              $sub->where('nama_klaster', 'not like', '%' . $kw . '%');
                          }
                      });
                });
            } else {
                $query->where('deskripsi', 'like', '%' . $rumpun . '%');
            }
        }

        $perPage = (int) $request->query('per_page', 10);
        $perPage = ($perPage > 0 && $perPage <= 100) ? $perPage : 10;

        $klaster = $query->paginate($perPage);
        $klaster->getCollection()->transform(function (KlasterProdi $item) {
            $item->setAttribute('kelompok_rumpun', $this->resolveKelompokRumpun($item));
            return $item;
        });

        return response()->json([
            'status' => 'success',
            'message' => 'Daftar program studi dan klaster prodi berhasil diambil.',
            'data' => $klaster,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'nama_klaster' => ['nullable', 'string', 'max:255'],
            'nama_prodi' => ['nullable', 'string', 'max:255'],
            'kode_riasec_relevan' => ['nullable', 'string', 'max:10'],
            'kecerdasan_relevan' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'kelompok_rumpun' => ['nullable', 'string', 'max:255'],
        ]);

        $namaKlaster = $validated['nama_klaster'] ?? $validated['nama_prodi'] ?? null;

        if (! $namaKlaster) {
            return response()->json([
                'status' => 'error',
                'message' => 'Nama klaster atau prodi wajib diisi.',
            ], 422);
        }

        $deskripsi = $validated['deskripsi'] ?? $validated['kelompok_rumpun'] ?? null;

        $klaster = KlasterProdi::create([
            'nama_klaster' => $namaKlaster,
            'kode_riasec_relevan' => $validated['kode_riasec_relevan'] ?? null,
            'kecerdasan_relevan' => $validated['kecerdasan_relevan'] ?? null,
            'deskripsi' => $deskripsi,
        ]);

        return response()->json([
            'status' => 'success',
            'message' => 'Data program studi / klaster prodi berhasil ditambahkan.',
            'data' => $klaster,
        ], 201);
    }

    public function show(string|int $id): JsonResponse
    {
        $klaster = KlasterProdi::with(['mataPelajaran', 'bobotMapelKlaster'])->find($id);

        if (! $klaster) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data program studi / klaster prodi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Data detail program studi / klaster prodi berhasil diambil.',
            'data' => $klaster,
        ], 200);
    }

    public function update(Request $request, string|int $id): JsonResponse
    {
        $klaster = KlasterProdi::find($id);

        if (! $klaster) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data program studi / klaster prodi tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'nama_klaster' => ['sometimes', 'string', 'max:255'],
            'nama_prodi' => ['sometimes', 'string', 'max:255'],
            'kode_riasec_relevan' => ['nullable', 'string', 'max:10'],
            'kecerdasan_relevan' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string'],
            'kelompok_rumpun' => ['nullable', 'string', 'max:255'],
        ]);

        if (isset($validated['nama_klaster'])) {
            $klaster->nama_klaster = $validated['nama_klaster'];
        } elseif (isset($validated['nama_prodi'])) {
            $klaster->nama_klaster = $validated['nama_prodi'];
        }

        if (array_key_exists('kode_riasec_relevan', $validated)) {
            $klaster->kode_riasec_relevan = $validated['kode_riasec_relevan'];
        }

        if (array_key_exists('kecerdasan_relevan', $validated)) {
            $klaster->kecerdasan_relevan = $validated['kecerdasan_relevan'];
        }

        if (array_key_exists('deskripsi', $validated)) {
            $klaster->deskripsi = $validated['deskripsi'];
        } elseif (array_key_exists('kelompok_rumpun', $validated)) {
            $klaster->deskripsi = $validated['kelompok_rumpun'];
        }

        $klaster->save();

        return response()->json([
            'status' => 'success',
            'message' => 'Data program studi / klaster prodi berhasil diperbarui.',
            'data' => $klaster,
        ], 200);
    }

    public function destroy(string|int $id): JsonResponse
    {
        $klaster = KlasterProdi::find($id);

        if (! $klaster) {
            return response()->json([
                'status' => 'error',
                'message' => 'Data program studi / klaster prodi tidak ditemukan.',
            ], 404);
        }

        $klaster->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Data program studi berhasil dihapus.',
        ], 200);
    }
}
