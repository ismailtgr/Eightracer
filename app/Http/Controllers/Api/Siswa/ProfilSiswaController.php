<?php

namespace App\Http\Controllers\Api\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Hobi;
use App\Models\MediaSosial;
use App\Models\MinatProdiSiswa;
use App\Models\PrestasiMurid;
use App\Models\Siswa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ProfilSiswaController extends Controller
{
    private const RIASEC_LABEL = [
        'R' => 'Realistic',
        'I' => 'Investigative',
        'A' => 'Artistic',
        'S' => 'Social',
        'E' => 'Enterprising',
        'C' => 'Conventional',
    ];

    private const MI_LABEL = [
        'logis_matematis' => 'Logis-Matematis',
        'linguistik'      => 'Verbal-Linguistik',
        'spasial'         => 'Visual-Spasial',
        'musikal'         => 'Musikal',
        'kinestetik'      => 'Kinestetik',
        'interpersonal'   => 'Interpersonal',
        'intrapersonal'   => 'Intrapersonal',
        'naturalis'       => 'Naturalis',
    ];

    public function show(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data profil siswa tidak ditemukan. Pastikan Anda login menggunakan akun siswa atau menyertakan parameter siswa_id.',
            ], 404);
        }

        return response()->json($this->formatProfilLengkap($targetSiswa));
    }

    public function update(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data profil siswa tidak ditemukan.',
            ], 404);
        }

        $validated = $request->validate([
            'nama_panggilan'                    => 'nullable|string|max:100',
            'email'                             => 'nullable|email|max:255',
            'biografi'                          => 'nullable|string|max:500',
            'catatan'                           => 'nullable|string|max:500',
            'asal_smp'                          => 'nullable|string|max:255',
            'tahun_lulus_smp'                   => 'nullable|string|max:10',
            'warna_favorit'                     => 'nullable|string|max:100',
            'makanan_favorit'                   => 'nullable|string|max:100',
            'bahasa_keseharian'                 => 'nullable|string|max:100',
            'permainan_online'                  => 'nullable|string|max:255',
            'permainan_offline'                 => 'nullable|string|max:255',
            'foto_profil'                       => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            // Target Program Studi & PTN Impian (bisa dikirim array atau string tunggal)
            'target_prodi_ptn'                  => 'nullable|array|max:2',
            'target_prodi_ptn.*.prioritas'      => 'nullable|integer|min:1|max:2',
            'target_prodi_ptn.*.nama_prodi'     => 'required_with:target_prodi_ptn|string|max:255',
            'target_prodi_ptn.*.perguruan_tinggi' => 'nullable|string|max:255',
            // Keahlian & Minat (bisa dikirim sekaligus saat simpan profil)
            'keahlian'                          => 'nullable|array|max:15',
            'keahlian.*'                        => 'required|string|max:100',
        ]);

        DB::transaction(function () use ($request, $targetSiswa, $validated) {
            $updateData = [];

            if ($request->has('nama_panggilan')) {
                $updateData['nama_panggilan'] = $validated['nama_panggilan'];
            }

            if ($request->has('email')) {
                $updateData['email'] = $validated['email'];
                if (!empty($validated['email'])) {
                    MediaSosial::updateOrCreate(
                        [
                            'siswa_id'    => $targetSiswa->id,
                            'jenis_media' => 'Email',
                        ],
                        [
                            'username' => $validated['email'],
                        ]
                    );
                }
            }

            if ($request->has('biografi') || $request->has('catatan')) {
                $updateData['catatan'] = $request->input('biografi', $request->input('catatan'));
            }

            foreach (['asal_smp', 'tahun_lulus_smp', 'warna_favorit', 'makanan_favorit', 'bahasa_keseharian', 'permainan_online', 'permainan_offline'] as $field) {
                if ($request->has($field)) {
                    $updateData[$field] = $validated[$field] ?? null;
                }
            }

            if ($request->hasFile('foto_profil')) {
                if ($targetSiswa->foto_profil && Storage::disk('public')->exists($targetSiswa->foto_profil)) {
                    Storage::disk('public')->delete($targetSiswa->foto_profil);
                }
                $updateData['foto_profil'] = $request->file('foto_profil')->store('profil-siswa', 'public');
            }

            if (!empty($updateData)) {
                $targetSiswa->update($updateData);
            }

            if (array_key_exists('target_prodi_ptn', $validated) && is_array($validated['target_prodi_ptn'])) {
                foreach ($validated['target_prodi_ptn'] as $idx => $item) {
                    $prioritas = (int) ($item['prioritas'] ?? ($idx + 1));
                    MinatProdiSiswa::updateOrCreate(
                        [
                            'siswa_id'  => $targetSiswa->id,
                            'prioritas' => $prioritas,
                        ],
                        [
                            'nama_prodi'       => trim($item['nama_prodi']),
                            'perguruan_tinggi' => isset($item['perguruan_tinggi']) ? trim($item['perguruan_tinggi']) : null,
                        ]
                    );
                }
            }

            if (array_key_exists('keahlian', $validated) && is_array($validated['keahlian'])) {
                $this->syncKeahlianSiswa($targetSiswa, $validated['keahlian']);
            }
        });

        $freshSiswa = $this->resolveSiswa($request, $targetSiswa->fresh());

        return response()->json([
            'message' => 'Profil siswa berhasil diperbarui.',
            'profil'  => $this->formatProfilLengkap($freshSiswa),
        ]);
    }

    public function uploadFoto(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json(['message' => 'Data profil siswa tidak ditemukan.'], 404);
        }

        $request->validate([
            'foto_profil' => 'required_without:foto|nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'foto'        => 'required_without:foto_profil|nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'foto_profil.max'   => 'Ukuran foto profil maksimal 2MB (JPG, PNG).',
            'foto.max'          => 'Ukuran foto profil maksimal 2MB (JPG, PNG).',
            'foto_profil.mimes' => 'Format foto profil harus JPG, JPEG, PNG, atau WEBP.',
        ]);

        $file = $request->file('foto_profil') ?? $request->file('foto');

        if ($targetSiswa->foto_profil && Storage::disk('public')->exists($targetSiswa->foto_profil)) {
            Storage::disk('public')->delete($targetSiswa->foto_profil);
        }

        $path = $file->store('profil-siswa', 'public');
        $targetSiswa->update(['foto_profil' => $path]);

        return response()->json([
            'message'         => 'Foto profil berhasil diperbarui.',
            'inisial'         => $targetSiswa->inisial,
            'foto_profil_url' => $targetSiswa->foto_profil_url,
        ]);
    }

    public function hapusFoto(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json(['message' => 'Data profil siswa tidak ditemukan.'], 404);
        }

        if ($targetSiswa->foto_profil && Storage::disk('public')->exists($targetSiswa->foto_profil)) {
            Storage::disk('public')->delete($targetSiswa->foto_profil);
        }

        $targetSiswa->update(['foto_profil' => null]);

        return response()->json([
            'message'         => 'Foto profil berhasil dihapus.',
            'inisial'         => $targetSiswa->inisial,
            'foto_profil_url' => null,
        ]);
    }

    public function simpanKeahlian(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json(['message' => 'Data profil siswa tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'nama_keahlian' => 'required_without:keahlian|nullable|string|max:100',
            'keahlian'      => 'required_without:nama_keahlian|nullable|array|max:15',
            'keahlian.*'    => 'required|string|max:100',
        ], [
            'keahlian.max' => 'Maksimal 15 keahlian yang dapat ditambahkan.',
        ]);

        if (!empty($validated['keahlian']) && is_array($validated['keahlian'])) {
            // Mode sinkronisasi daftar keahlian dari tombol "Simpan" pada modal Tambah Keahlian
            $this->syncKeahlianSiswa($targetSiswa, $validated['keahlian']);
        } elseif (!empty($validated['nama_keahlian'])) {
            // Mode tambah 1 keahlian
            $currentCount = $targetSiswa->hobi()->count();
            $namaBaru     = trim($validated['nama_keahlian']);
            $hobi         = Hobi::firstOrCreate(['nama_hobi' => $namaBaru]);

            $alreadyAttached = $targetSiswa->hobi()->where('hobi.id', $hobi->id)->exists();
            if (!$alreadyAttached && $currentCount >= 15) {
                return response()->json([
                    'message' => 'Batas maksimal 15 keahlian telah tercapai.',
                ], 422);
            }

            $targetSiswa->hobi()->syncWithoutDetaching([$hobi->id]);
        }

        $targetSiswa->load('hobi');
        $daftar = $targetSiswa->hobi->values()->map(fn ($h) => [
            'id'   => $h->id,
            'nama' => $h->nama_hobi,
        ]);

        return response()->json([
            'message'       => 'Keahlian & minat berhasil disimpan.',
            'daftar'        => $daftar,
            'jumlah'        => $daftar->count(),
            'maks_keahlian' => 15,
        ]);
    }

    public function hapusKeahlian(Request $request, Hobi $hobi, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json(['message' => 'Data profil siswa tidak ditemukan.'], 404);
        }

        $targetSiswa->hobi()->detach($hobi->id);
        $targetSiswa->load('hobi');

        $daftar = $targetSiswa->hobi->values()->map(fn ($h) => [
            'id'   => $h->id,
            'nama' => $h->nama_hobi,
        ]);

        return response()->json([
            'message'       => 'Keahlian berhasil dihapus.',
            'daftar'        => $daftar,
            'jumlah'        => $daftar->count(),
            'maks_keahlian' => 15,
        ]);
    }


    public function tambahPrestasi(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json(['message' => 'Data profil siswa tidak ditemukan.'], 404);
        }

        $validated = $request->validate([
            'nama_kompetisi' => 'required_without:judul_penghargaan|nullable|string|max:255',
            'judul_penghargaan' => 'required_without:nama_kompetisi|nullable|string|max:255',
            'penyelenggara'  => 'required_without:penerbit|nullable|string|max:255',
            'penerbit'       => 'required_without:penyelenggara|nullable|string|max:255',
            'bulan'          => 'required|string|max:30',
            'tahun'          => 'required|string|max:10',
            'tingkat'        => 'required|string|max:100',
            'deskripsi'      => 'nullable|string|max:250',
            'jenis_prestasi' => 'nullable|string|max:50',
            'kategori'       => 'nullable|string|max:50',
        ]);

        $namaKompetisi = trim((string) ($validated['nama_kompetisi'] ?? $validated['judul_penghargaan']));
        $penyelenggara = trim((string) ($validated['penyelenggara'] ?? $validated['penerbit']));
        $jenisPrestasi = $validated['jenis_prestasi'] ?? (
            preg_match('/\b(osn|ksn|olimpiade|ilmiah|lkir|matematika|fisika|kimia|biologi|informatika|ekonomi|geografi|sosiologi|debat|esai|akademik)\b/i', $namaKompetisi)
                ? 'Akademik'
                : 'Non-Akademik'
        );

        $prestasi = PrestasiMurid::create([
            'siswa_id'       => $targetSiswa->id,
            'nama_kompetisi' => $namaKompetisi,
            'penyelenggara'  => $penyelenggara,
            'bulan'          => trim($validated['bulan']),
            'tahun'          => trim($validated['tahun']),
            'tingkat'        => trim($validated['tingkat']),
            'deskripsi'      => isset($validated['deskripsi']) ? trim($validated['deskripsi']) : null,
            'jenis_prestasi' => $jenisPrestasi,
            'kategori'       => $validated['kategori'] ?? 'Individu',
        ]);

        return response()->json([
            'message'  => 'Prestasi & penghargaan berhasil ditambahkan.',
            'prestasi' => $this->formatItemPrestasi($prestasi),
        ], 201);
    }

    public function updatePrestasi(Request $request, PrestasiMurid $prestasi): JsonResponse
    {
        if ($tolak = $this->tolakJikaBukanMilik($request, $prestasi->siswa_id)) {
            return $tolak;
        }

        $validated = $request->validate([
            'nama_kompetisi'    => 'sometimes|required|string|max:255',
            'judul_penghargaan' => 'sometimes|required|string|max:255',
            'penyelenggara'     => 'sometimes|required|string|max:255',
            'penerbit'          => 'sometimes|required|string|max:255',
            'bulan'             => 'sometimes|required|string|max:30',
            'tahun'             => 'sometimes|required|string|max:10',
            'tingkat'           => 'sometimes|required|string|max:100',
            'deskripsi'         => 'nullable|string|max:250',
            'jenis_prestasi'    => 'nullable|string|max:50',
            'kategori'          => 'nullable|string|max:50',
        ]);

        $updateData = [];
        if (isset($validated['nama_kompetisi']) || isset($validated['judul_penghargaan'])) {
            $updateData['nama_kompetisi'] = trim((string) ($validated['nama_kompetisi'] ?? $validated['judul_penghargaan']));
        }
        if (isset($validated['penyelenggara']) || isset($validated['penerbit'])) {
            $updateData['penyelenggara'] = trim((string) ($validated['penyelenggara'] ?? $validated['penerbit']));
        }
        foreach (['bulan', 'tahun', 'tingkat', 'deskripsi', 'jenis_prestasi', 'kategori'] as $field) {
            if (array_key_exists($field, $validated)) {
                $updateData[$field] = $validated[$field] !== null ? trim((string) $validated[$field]) : null;
            }
        }

        $prestasi->update($updateData);

        return response()->json([
            'message'  => 'Prestasi & penghargaan berhasil diperbarui.',
            'prestasi' => $this->formatItemPrestasi($prestasi->fresh()),
        ]);
    }

    public function hapusPrestasi(Request $request, PrestasiMurid $prestasi): JsonResponse
    {
        if ($tolak = $this->tolakJikaBukanMilik($request, $prestasi->siswa_id)) {
            return $tolak;
        }

        $prestasi->delete();

        return response()->json([
            'message' => 'Prestasi & penghargaan berhasil dihapus.',
        ]);
    }

    /**
     * Siswa hanya boleh mengubah/menghapus data miliknya sendiri.
     */
    protected function tolakJikaBukanMilik(Request $request, ?int $siswaIdPemilik): ?JsonResponse
    {
        $user = $request->user('sanctum') ?? $request->user();

        if ($user && $user->role === 'siswa' && (int) $user->siswa?->id !== (int) $siswaIdPemilik) {
            return response()->json(['message' => 'Anda hanya dapat mengubah data milik sendiri.'], 403);
        }

        return null;
    }

    protected function syncKeahlianSiswa(Siswa $siswa, array $namaKeahlianList): void
    {
        $hobiIds = collect($namaKeahlianList)
            ->map(fn ($nama) => trim((string) $nama))
            ->filter(fn ($nama) => $nama !== '')
            ->unique(fn ($nama) => strtolower($nama))
            ->take(15)
            ->map(function (string $nama) {
                return Hobi::firstOrCreate(['nama_hobi' => $nama])->id;
            })
            ->values()
            ->all();

        $siswa->hobi()->sync($hobiIds);
    }

    protected function formatItemPrestasi(PrestasiMurid $p): array
    {
        $tingkat       = $p->tingkat ?: 'Sekolah';
        $penyelenggara = $p->penyelenggara ?: "Tingkat {$tingkat}";
        $kategori      = $p->kategori ?: ($p->jenis_prestasi ? "Kategori {$p->jenis_prestasi}" : 'Kategori Individu');
        $waktu         = trim(($p->bulan ? $p->bulan . ' ' : '') . ($p->tahun ?? ''));

        return [
            'id'             => $p->id,
            'nama_kompetisi' => $p->nama_kompetisi,
            'jenis_prestasi' => $p->jenis_prestasi,
            'tingkat'        => $tingkat,
            'penyelenggara'  => $p->penyelenggara,
            'bulan'          => $p->bulan,
            'tahun'          => $p->tahun,
            'waktu_perolehan'=> $waktu !== '' ? $waktu : null,
            'kategori'       => $p->kategori ?? 'Individu',
            'deskripsi'      => $p->deskripsi,
            'panjang_deskripsi' => mb_strlen((string) ($p->deskripsi ?? '')),
            'maks_deskripsi' => 250,
            'subjudul'       => "{$penyelenggara} • {$kategori}",
        ];
    }

    protected function generateSaranKeahlian(Siswa $siswa): array
    {
        $prodiTeks = strtolower($siswa->minatProdi->pluck('nama_prodi')->implode(' '));
        $sudahAda  = $siswa->hobi->pluck('nama_hobi')->map(fn ($n) => strtolower(trim($n)))->all();

        if (preg_match('/(informatika|komputer|sistem informasi|data|ai|perangkat lunak|elektro|teknologi)/i', $prodiTeks)) {
            $kandidat = [
                'Machine Learning',
                'Pemrograman Web',
                'Struktur Data',
                'Matematika Diskrit',
                'Problem Solving',
                'Figma',
                'Sains Data',
                'Pemrograman Python',
                'Rekayasa Perangkat Lunak',
                'Kecerdasan Buatan (AI)',
            ];
        } elseif (preg_match('/(kedokteran|kesehatan|farmasi|biologi|gizi|keperawatan|kebidanan)/i', $prodiTeks)) {
            $kandidat = [
                'Biologi Molekuler',
                'Anatomi Dasar',
                'Riset Laboratorium',
                'Kimia Analitik',
                'Penulisan Karya Ilmiah',
                'Pertolongan Pertama (P3K)',
                'Komunikasi Empatik',
            ];
        } elseif (preg_match('/(ekonomi|manajemen|akuntansi|bisnis|keuangan|administrasi)/i', $prodiTeks)) {
            $kandidat = [
                'Analisis Laporan Keuangan',
                'Microsoft Excel Lanjutan',
                'Manajemen Proyek',
                'Digital Marketing',
                'Kewirausahaan',
                'Public Speaking',
                'Analisis Pasar',
            ];
        } elseif (preg_match('/(hukum|hubungan internasional|politik|komunikasi|psikologi|sosiologi|sastra)/i', $prodiTeks)) {
            $kandidat = [
                'Public Speaking',
                'Debat Bahasa Inggris',
                'Penulisan Esai Akademik',
                'Riset Sosial',
                'Kepemimpinan & Diplomasi',
                'Berpikir Kritis',
                'Komunikasi Interpersonal',
            ];
        } else {
            $kandidat = [
                'Problem Solving',
                'Berpikir Kritis',
                'Penulisan Karya Ilmiah',
                'Public Speaking',
                'Analisis Data',
                'Kepemimpinan',
                'Desain Grafis (Figma)',
            ];
        }

        return collect($kandidat)
            ->reject(fn ($item) => in_array(strtolower($item), $sudahAda, true))
            ->values()
            ->take(7)
            ->all();
    }

    protected function resolveSiswa(Request $request, ?Siswa $siswa = null): ?Siswa
    {
        $relations = [
            'user',
            'riwayatKelas.kelas',
            'nilaiRapor',
            'mediaSosial',
            'saudaraTiri',
            'orangTua',
            'wali',
            'bantuanSiswa.jenisBantuan',
            'hobi',
            'citaCita',
            'minatProdi',
            'prestasiMurid',
            'riwayatOrganisasi',
            'asesmenKarakteristik',
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'catatanBimbingan',
        ];

        if ($siswa && $siswa->exists) {
            return $siswa->load($relations);
        }

        $siswaId = $request->query('siswa_id') ?? $request->input('siswa_id');
        if (!empty($siswaId)) {
            return Siswa::with($relations)->find($siswaId);
        }

        $nisn = $request->query('nisn') ?? $request->input('nisn');
        if (!empty($nisn)) {
            return Siswa::with($relations)->where('nisn', trim((string) $nisn))->first();
        }

        $user = $request->user('sanctum') ?? $request->user();
        if ($user && $user->siswa) {
            return $user->siswa->load($relations);
        }

        return Siswa::with($relations)->orderBy('id')->first();
    }

    protected function formatProfilLengkap(Siswa $siswa): array
    {
        $riwayatTerakhir = $siswa->riwayatKelas->last();
        $kelasAktif      = $riwayatTerakhir?->kelas?->nama_kelas ?? '-';
        $tingkatKelas    = $riwayatTerakhir?->kelas?->tingkat ?? 'X';
        $tahunAjaran     = $riwayatTerakhir?->kelas?->tahun_ajaran ?? '2025/2026';

        $emailMedia = $siswa->mediaSosial
            ->first(fn ($m) => strtolower((string) $m->jenis_media) === 'email')
            ?->username;
        $email = $siswa->email ?: ($emailMedia ?: null);

        $targetProdiPtn = $siswa->minatProdi
            ->sortBy('prioritas')
            ->values()
            ->map(function ($mp) {
                $prodi = trim((string) $mp->nama_prodi);
                $ptn   = trim((string) ($mp->perguruan_tinggi ?? ''));
                $label = $ptn !== '' ? "{$prodi} – {$ptn}" : $prodi;

                return [
                    'id'               => $mp->id,
                    'prioritas'        => (int) $mp->prioritas,
                    'nama_prodi'       => $prodi,
                    'perguruan_tinggi' => $ptn !== '' ? $ptn : null,
                    'label'            => $label,
                ];
            });

        $targetUtamaLabel = $targetProdiPtn->first()['label']
            ?? ($siswa->citaCita->isNotEmpty()
                ? 'Cita-cita: ' . $siswa->citaCita->pluck('nama_cita_cita')->implode(', ')
                : '-');

        $biografiTeks = trim((string) ($siswa->catatan ?? ''));
        if ($biografiTeks === '') {
            $bagianBio = [];
            if ($siswa->nama_panggilan) {
                $bagianBio[] = "Halo! Aku {$siswa->nama_lengkap} (biasa dipanggil {$siswa->nama_panggilan}), siswa kelas {$kelasAktif} SMAN 8 Malang.";
            } else {
                $bagianBio[] = "Halo! Aku {$siswa->nama_lengkap}, siswa kelas {$kelasAktif} SMAN 8 Malang.";
            }
            if ($siswa->hobi->isNotEmpty()) {
                $bagianBio[] = 'Hobi & minatku meliputi ' . $siswa->hobi->pluck('nama_hobi')->implode(', ') . '.';
            }
            if ($siswa->citaCita->isNotEmpty()) {
                $bagianBio[] = 'Aku bercita-cita menjadi ' . $siswa->citaCita->pluck('nama_cita_cita')->implode(' / ') . '.';
            }
            if ($siswa->bahasa_keseharian) {
                $bagianBio[] = "Bahasa keseharian: {$siswa->bahasa_keseharian}.";
            }
            $biografiTeks = mb_substr(implode(' ', $bagianBio), 0, 500);
        }

        $daftarKeahlian = $siswa->hobi
            ->values()
            ->map(fn ($h) => [
                'id'   => $h->id,
                'nama' => $h->nama_hobi,
            ]);

        $tahunMasukSma = substr($tahunAjaran, 0, 4);
        $tahunLulusSmp = $siswa->tahun_lulus_smp ?: (is_numeric($tahunMasukSma) ? $tahunMasukSma : '2025');
        $tahunMasukSmp = is_numeric($tahunLulusSmp) ? ((int) $tahunLulusSmp - 3) : '2022';
        $periodeSmp    = "{$tahunMasukSmp} - {$tahunLulusSmp}";
        $periodeSma    = "{$tahunLulusSmp} - Sekarang";

        $riwayatPendidikan = [];
        if ($siswa->asal_smp) {
            $riwayatPendidikan[] = [
                'jenjang'      => 'SMP',
                'nama_sekolah' => $siswa->asal_smp,
                'keterangan'   => "Pendidikan Menengah Pertama • Lulus {$tahunLulusSmp}",
                'periode'      => $periodeSmp,
                'status_aktif' => false,
            ];
        }
        $riwayatPendidikan[] = [
            'jenjang'      => 'SMA',
            'nama_sekolah' => 'SMA Negeri 8 Malang (SMARIHASTA)',
            'keterangan'   => "Siswa Aktif Kelas {$kelasAktif} • Tahun Ajaran {$tahunAjaran}",
            'periode'      => $periodeSma,
            'kelas'        => $kelasAktif,
            'status_aktif' => true,
        ];

        $rataRaporSmt1 = $siswa->nilaiRapor->where('semester', 1)->avg('nilai_akhir');
        $riwayatAkademik = $siswa->riwayatKelas->values()->map(function ($rk, int $idx) use ($siswa, $rataRaporSmt1) {
            $kls = $rk->kelas?->nama_kelas ?? 'X';
            $tk  = $rk->kelas?->tingkat ?? $siswa->deteksiTingkatKelas();
            $ta  = $rk->kelas?->tahun_ajaran ?? '2026/2027';
            return [
                'id'               => 'rk-' . ($rk->id ?? $idx),
                'jenjang'          => $tk,
                'kelas'            => $kls,
                'semester'         => 1,
                'tahunAjaran'      => $ta,
                'rataRataNilai'    => $rataRaporSmt1 !== null ? round((float) $rataRaporSmt1, 1) : null,
                'statusKeterangan' => $rk->keterangan ?: 'Aktif Terdaftar (Hasil Import Data Siswa)',
            ];
        });

        $penghargaanPrestasi = $siswa->prestasiMurid
            ->values()
            ->map(fn ($p) => $this->formatItemPrestasi($p));

        $daftarBantuan = $siswa->bantuanSiswa
            ->map(fn ($b) => $b->jenisBantuan?->nama_bantuan ?? 'Bantuan Pendidikan')
            ->filter()
            ->values()
            ->all();

        $ttlAgama = trim(
            ($siswa->tempat_lahir ?: '-')
            . ($siswa->tanggal_lahir ? ', ' . $siswa->tanggal_lahir->translatedFormat('d F Y') : '')
            . ($siswa->agama ? " • {$siswa->agama}" : '')
            . ($siswa->golongan_darah ? " (Gol. Darah {$siswa->golongan_darah})" : '')
        );

        $ortuRingkasan = $siswa->orangTua
            ->map(fn ($o) => ucfirst((string) $o->jenis_orang_tua) . ': ' . ($o->nama ?: '-') . ($o->pekerjaan ? " ({$o->pekerjaan})" : ''))
            ->implode(' | ');
        if ($ortuRingkasan === '' && $siswa->wali) {
            $ortuRingkasan = 'Wali: ' . ($siswa->wali->nama ?: '-') . ($siswa->wali->pekerjaan ? " ({$siswa->wali->pekerjaan})" : '');
        }

        $medsosRingkasan = $siswa->mediaSosial
            ->map(fn ($m) => "{$m->jenis_media}: {$m->username}")
            ->implode(' • ');

        $karakter   = $siswa->asesmenKarakteristik->last();
        $riasecRec  = $siswa->asesmenRiasec->last();
        $kodeRiasec = strtoupper(trim((string) ($riasecRec?->kode_hasil ?? $karakter?->kode_riasec ?? '')));
        $kategoriRiasecList = [];
        if ($kodeRiasec !== '' && $kodeRiasec !== '-') {
            $tokens = preg_split('/[,;\/&|\s\-]+/', $kodeRiasec) ?: [];
            foreach ($tokens as $tok) {
                $tok = trim($tok);
                if ($tok === '') {
                    continue;
                }
                if (isset(self::RIASEC_LABEL[$tok])) {
                    $kategoriRiasecList[] = self::RIASEC_LABEL[$tok];
                } elseif (preg_match('/^[RIASEC]+$/', $tok)) {
                    foreach (str_split($tok) as $ch) {
                        if (isset(self::RIASEC_LABEL[$ch])) {
                            $kategoriRiasecList[] = self::RIASEC_LABEL[$ch];
                        }
                    }
                }
            }
        }
        $kategoriRiasecList = array_values(array_unique($kategoriRiasecList));
        $kategoriRiasecStr  = !empty($kategoriRiasecList) ? implode(', ', $kategoriRiasecList) : null;

        $miTop = $siswa->asesmenMultipleIntelligence
            ->sortByDesc('skor')
            ->values()
            ->map(fn ($m) => [
                'kode'  => $m->jenis_kecerdasan,
                'label' => self::MI_LABEL[$m->jenis_kecerdasan] ?? ucwords(str_replace('_', ' ', $m->jenis_kecerdasan)),
                'skor'  => round((float) $m->skor, 1),
            ]);

        return [
            'header_portal' => [
                'siswa_id'       => $siswa->id,
                'sapaan'         => "Halo, {$siswa->nama_lengkap}",
                'subjudul'       => 'Selamat datang di portal akademikmu',
                'nama_lengkap'   => $siswa->nama_lengkap,
                'nisn'           => $siswa->nisn,
                'nis'            => $siswa->nis,
                'kelas'          => $kelasAktif,
                'tingkat'        => $siswa->deteksiTingkatKelas(),
                'fase_kurikulum' => $siswa->deteksiFaseKurikulum(),
                'tahun_ajaran'   => $tahunAjaran,
                'sekolah'        => 'SMARIHASTA',
            ],

            'kontrol_akses' => $siswa->kontrolAksesMenu(),

            'identitas_diri' => [
                'siswa_id'         => $siswa->id,
                'nisn'             => $siswa->nisn,
                'nis'              => $siswa->nis,
                'inisial'          => $siswa->inisial,
                'foto_profil_url'  => $siswa->foto_profil_url,
                'ketentuan_foto'   => 'Rekomendasi rasio 1:1, latar belakang polos rapi, pakaian seragam SMARIHASTA atau jas almamater. Maks. 2MB (JPG, PNG).',
                'nama_lengkap'     => $siswa->nama_lengkap,
                'nama_panggilan'   => $siswa->nama_panggilan,
                'kelas'            => $kelasAktif,
                'email'            => $email,
                'target_prodi_ptn' => $targetProdiPtn,
            ],

            'privasi_keamanan_data' => [
                [
                    'kode'   => 'nisn_ttl',
                    'label'  => 'NIS / NISN',
                    'status' => ($siswa->nis ?: '-') . " / {$siswa->nisn}",
                    'badge'  => 'Terkunci',
                ],
                [
                    'kode'   => 'alamat_rumah',
                    'label'  => 'Alamat Rumah',
                    'status' => ($siswa->alamat_rumah ?: 'Terenkripsi AES-256 (UU PDP)') . ($siswa->tinggal_bersama ? " (Bersama: {$siswa->tinggal_bersama})" : ''),
                    'badge'  => 'Terkunci',
                ],
                [
                    'kode'   => 'latar_belakang_ekonomi',
                    'label'  => 'Nama Orang Tua',
                    'status' => $ortuRingkasan !== '' ? $ortuRingkasan : 'Data Orang Tua Terenkripsi (UU PDP)',
                    'badge'  => 'Terkunci',
                ],
                [
                    'kode'   => 'bantuan_sosial',
                    'label'  => 'Data Bantuan Sosial',
                    'status' => !empty($daftarBantuan) ? implode(', ', $daftarBantuan) : 'Tidak Menerima Bantuan',
                    'badge'  => 'Terkunci',
                ],
            ],

            'pratinjau_kartu_publik' => [
                'inisial'           => $siswa->inisial,
                'foto_profil_url'   => $siswa->foto_profil_url,
                'nama_lengkap'      => $siswa->nama_lengkap,
                'kelas_sekolah'     => "{$kelasAktif} • SMARIHASTA",
                'target_ptn_impian' => $targetUtamaLabel,
            ],

            'biografi' => [
                'teks'            => $biografiTeks,
                'jumlah_karakter' => mb_strlen($biografiTeks),
                'maks_karakter'   => 500,
            ],

            'keahlian_minat' => [
                'daftar'                   => $daftarKeahlian,
                'jumlah'                   => $daftarKeahlian->count(),
                'maks_keahlian'            => 15,
                'disarankan_sesuai_profil' => $this->generateSaranKeahlian($siswa),
                'cita_cita'                => $siswa->citaCita->map(fn ($c) => [
                    'id'        => $c->id,
                    'nama'      => $c->nama_cita_cita,
                    'prioritas' => $c->pivot?->prioritas,
                ])->values(),
            ],

            'riwayat_pendidikan_prestasi' => [
                'asal_smp'             => $siswa->asal_smp,
                'tahun_lulus_smp'      => $siswa->tahun_lulus_smp,
                'riwayat_akademik'     => $riwayatAkademik,
                'riwayat_pendidikan'   => $riwayatPendidikan,
                'penghargaan_prestasi' => $penghargaanPrestasi,
                'opsi_tingkat_cepat'   => ['Kota/Kab', 'Provinsi', 'Nasional', 'Internasional'],
            ],

            'data_pribadi' => [
                'jenis_kelamin'     => $siswa->jenis_kelamin,
                'tempat_lahir'      => $siswa->tempat_lahir,
                'tanggal_lahir'     => $siswa->tanggal_lahir?->format('Y-m-d'),
                'agama'             => $siswa->agama,
                'golongan_darah'    => $siswa->golongan_darah,
                'alamat_rumah'      => $siswa->alamat_rumah,
                'tinggal_bersama'   => $siswa->tinggal_bersama,
                'anak_ke'           => $siswa->anak_ke,
                'warna_favorit'     => $siswa->warna_favorit,
                'makanan_favorit'   => $siswa->makanan_favorit,
                'bahasa_keseharian' => $siswa->bahasa_keseharian,
                'permainan_online'  => $siswa->permainan_online,
                'permainan_offline' => $siswa->permainan_offline,
                'nilai_tka'         => $siswa->nilai_tka !== null ? (float) $siswa->nilai_tka : null,
                'media_sosial'      => $siswa->mediaSosial->map(fn ($m) => [
                    'id'          => $m->id,
                    'jenis_media' => $m->jenis_media,
                    'username'    => $m->username,
                    'nomor_wa'    => $m->nomor_wa,
                ])->values(),
                'keluarga' => [
                    'status_enkripsi_uupdp' => true,
                    'orang_tua' => $siswa->orangTua->map(fn ($o) => [
                        'jenis_orang_tua'    => $o->jenis_orang_tua,
                        'nama'               => $o->nama,
                        'kondisi'            => $o->kondisi,
                        'pekerjaan'          => $o->pekerjaan,
                        'penghasilan'        => null,
                        'penghasilan_masked' => $o->penghasilan_masked,
                        'alamat'             => 'Terenkripsi (UU PDP)',
                        'kontak_wa'          => 'Terenkripsi (UU PDP)',
                    ])->values(),
                    'wali' => $siswa->wali ? [
                        'nama'               => $siswa->wali->nama,
                        'hubungan'           => $siswa->wali->hubungan,
                        'pekerjaan'          => $siswa->wali->pekerjaan,
                        'penghasilan'        => null,
                        'penghasilan_masked' => $siswa->wali->penghasilan_masked,
                        'alamat'             => 'Terenkripsi (UU PDP)',
                        'kontak_wa'          => 'Terenkripsi (UU PDP)',
                    ] : null,
                    'saudara_tiri'  => $siswa->saudaraTiri->first()?->status ?? 'Tidak',
                    'bantuan_siswa' => ['Terenkripsi (UU PDP)'],
                ],
                'asesmen' => [
                    'kode_riasec'           => $kodeRiasec !== '' ? $kodeRiasec : null,
                    'kategori_riasec'       => $kategoriRiasecStr,
                    'multiple_intelligence' => $miTop,
                ],
            ],
        ];
    }
}
