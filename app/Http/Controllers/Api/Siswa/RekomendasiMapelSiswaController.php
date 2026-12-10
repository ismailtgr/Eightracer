<?php

namespace App\Http\Controllers\Api\Siswa;

use App\Http\Controllers\Controller;
use App\Models\Guru;
use App\Models\RekomendasiMapel;
use App\Models\Siswa;
use App\Models\SkRekomendasiMapel;
use App\Services\RekomendasiMapelService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RekomendasiMapelSiswaController extends Controller
{
    private const TEMA_KARTU = [
        1 => ['warna' => 'purple', 'bg_icon' => '#F3E8FF', 'text_label' => '#6B21A8'],
        2 => ['warna' => 'amber',  'bg_icon' => '#FEF3C7', 'text_label' => '#92400E'],
        3 => ['warna' => 'green',  'bg_icon' => '#DCFCE7', 'text_label' => '#166534'],
        4 => ['warna' => 'slate',  'bg_icon' => '#F1F5F9', 'text_label' => '#334155'],
    ];

    public const DEFAULT_KETERANGAN_SURAT = 'Surat rekomendasi ini disusun oleh Guru Bimbingan dan Konseling berdasarkan hasil identifikasi potensi, minat, bakat, serta nilai rapor semester 1 sebagai bahan pertimbangan dan referensi bagi murid dalam menentukan pilihan mata pelajaran. Keputusan akhir tetap berada pada murid dan persetujuan orang tua/wali.';

    public function __construct(
        private readonly RekomendasiMapelService $rekomendasiService
    ) {}

    public function index(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        // Pastikan rekomendasi mapel sudah dihitung untuk siswa ini
        if ($targetSiswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($targetSiswa);
            $targetSiswa = $this->resolveSiswa($request, $targetSiswa->fresh());
        }

        $kelasAktif = $targetSiswa->riwayatKelas->last()?->kelas?->nama_kelas ?? '-';
        $petaKurikulum = $this->rekomendasiService->petakanMinatProdiKeKurikulum($targetSiswa->minatProdi);

        $top4Rekomendasi = $targetSiswa->rekomendasiMapel
            ->sortByDesc('skor_rekomendasi')
            ->values()
            ->take(4);

        $kartuMapelPilihan = $top4Rekomendasi->map(function (RekomendasiMapel $rek, int $idx) use ($targetSiswa, $petaKurikulum) {
            $urutan = $idx + 1;
            return $this->formatKartuDanDetailMapel($rek, $urutan, $targetSiswa, $petaKurikulum);
        });

        $semuaRekomendasi = $targetSiswa->rekomendasiMapel
            ->sortByDesc('skor_rekomendasi')
            ->values()
            ->map(function (RekomendasiMapel $rek, int $idx) use ($targetSiswa, $petaKurikulum) {
                return $this->formatKartuDanDetailMapel($rek, $idx + 1, $targetSiswa, $petaKurikulum);
            });

        $suratRekomendasi = $this->formatSuratRekomendasi($targetSiswa, $top4Rekomendasi, $petaKurikulum);

        $nilaiAcuanSmt1 = $targetSiswa->nilaiRapor()
            ->with('mataPelajaran')
            ->where('semester', 1)
            ->get()
            ->map(fn ($n) => [
                'mata_pelajaran_id' => $n->mata_pelajaran_id,
                'nama_mapel'        => $n->mataPelajaran?->nama_mapel ?? '-',
                'kelompok'          => $n->mataPelajaran?->kelompok,
                'semester'          => 1,
                'nilai_akhir'       => round((float) $n->nilai_akhir, 1),
            ])
            ->values();

        $rataRaporSmt1 = $nilaiAcuanSmt1->isNotEmpty()
            ? round((float) $nilaiAcuanSmt1->avg('nilai_akhir'), 1)
            : 0;
        $prodiUtama = $targetSiswa->minatProdi->sortBy('prioritas')->first();
        $tahunAjaran = $targetSiswa->riwayatKelas->last()?->kelas?->tahun_ajaran ?? '2026/2027';

        $feedbackList = $targetSiswa->catatanBimbingan
            ->filter(fn ($c) => in_array($c->status, ['tersimpan', 'selesai', 'diterbitkan'], true) || !empty($c->konten) || !empty($c->strategi_belajar))
            ->sortByDesc('updated_at')
            ->values()
            ->map(fn ($c) => [
                'id'                     => $c->id,
                'guru_bk'                => $c->guruBk?->nama_lengkap ?? 'Guru Bimbingan dan Konseling',
                'nip_guru_bk'            => $c->guruBk?->nip ?? '-',
                'foto_guru_bk'           => $c->guruBk?->foto_profil_url,
                'mata_pelajaran_id'      => $c->mata_pelajaran_id,
                'nama_mapel'             => $c->mataPelajaran?->nama_mapel ?? 'Semua Mapel Pilihan',
                'konten'                 => $c->konten ?: $c->strategi_belajar,
                'strategi_belajar'       => $c->strategi_belajar ?: $c->konten,
                'alokasi_jam_per_minggu' => $c->alokasi_jam_per_minggu ?? 4,
                'status'                 => $c->status,
                'tanggal'                => $c->updated_at ? $c->updated_at->format('d M Y') : $c->created_at?->format('d M Y'),
                'tanggal_relatif'        => $c->updated_at ? $c->updated_at->diffForHumans() : null,
            ]);

        $feedbackTerbaru = $feedbackList->first();

        return response()->json([
            'header_portal' => [
                'siswa_id'            => $targetSiswa->id,
                'sapaan'              => "Halo, {$targetSiswa->nama_lengkap}",
                'subjudul'            => 'Selamat datang di portal akademikmu',
                'nama_lengkap'        => $targetSiswa->nama_lengkap,
                'nama_panggilan'      => $targetSiswa->nama_panggilan,
                'nisn'                => $targetSiswa->nisn,
                'nis'                 => $targetSiswa->nis,
                'email'               => $targetSiswa->email,
                'kelas'               => $kelasAktif,
                'tingkat_kelas'       => $targetSiswa->deteksiTingkatKelas(),
                'fase_kurikulum'      => $targetSiswa->deteksiFaseKurikulum(),
                'tahun_ajaran'        => $tahunAjaran,
                'rata_rata_rapor'     => $rataRaporSmt1,
                'target_prodi_utama'  => $prodiUtama?->nama_prodi ?? '-',
                'target_kampus_utama' => $prodiUtama?->perguruan_tinggi ?? '-',
            ],

            'kontrol_akses'           => $targetSiswa->kontrolAksesMenu(),
            'nilai_acuan_semester_1'  => $nilaiAcuanSmt1,

            'surat_rekomendasi'       => $suratRekomendasi,

            'judul_seksi'             => 'Rekomendasi Mata Pelajaran Pilihan',
            'subjudul_seksi'          => 'Berikut rekomendasi mapel pilihan untukmu berdasarkan hasil analisis data akademik dan minat kariermu.',
            'kartu_mapel_pilihan'     => $kartuMapelPilihan,

            'semua_rekomendasi'       => $semuaRekomendasi,

            'feedback_strategi_belajar' => [
                'tersedia'        => $feedbackList->isNotEmpty(),
                'item_terbaru'    => $feedbackTerbaru,
                'daftar_feedback' => $feedbackList,
            ],
        ]);
    }

    public function kontrolAkses(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ($targetSiswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($targetSiswa);
            $targetSiswa = $this->resolveSiswa($request, $targetSiswa->fresh());
        }

        return response()->json([
            'siswa_id'      => $targetSiswa->id,
            'nama_lengkap'  => $targetSiswa->nama_lengkap,
            'nisn'          => $targetSiswa->nisn,
            'kelas'         => $targetSiswa->riwayatKelas->last()?->kelas?->nama_kelas ?? '-',
            'kontrol_akses' => $targetSiswa->kontrolAksesMenu(),
        ]);
    }

    public function showDetail(RekomendasiMapel $rekomendasi): JsonResponse
    {
        $rekomendasi->load([
            'mataPelajaran',
            'siswa.minatProdi',
            'siswa.catatanBimbingan.guruBk',
        ]);

        $siswa = $rekomendasi->siswa;
        $petaKurikulum = $siswa
            ? $this->rekomendasiService->petakanMinatProdiKeKurikulum($siswa->minatProdi)
            : [];

        $peringkat = 1;
        if ($siswa) {
            $ids = $siswa->rekomendasiMapel()
                ->orderByDesc('skor_rekomendasi')
                ->pluck('id')
                ->values();
            $pos = $ids->search($rekomendasi->id);
            if ($pos !== false) {
                $peringkat = $pos + 1;
            }
        }

        return response()->json([
            'detail_mapel' => $this->formatKartuDanDetailMapel($rekomendasi, $peringkat, $siswa, $petaKurikulum),
        ]);
    }

    public function showSuratRekomendasi(Request $request, ?Siswa $siswa = null): JsonResponse
    {
        $targetSiswa = $this->resolveSiswa($request, $siswa);

        if (!$targetSiswa) {
            return response()->json([
                'message' => 'Data siswa tidak ditemukan.',
            ], 404);
        }

        if ($targetSiswa->rekomendasiMapel()->count() === 0) {
            $this->rekomendasiService->generate($targetSiswa);
            $targetSiswa = $this->resolveSiswa($request, $targetSiswa->fresh());
        }

        $top4Rekomendasi = $targetSiswa->rekomendasiMapel
            ->sortByDesc('skor_rekomendasi')
            ->values()
            ->take(4);

        $petaKurikulum = $this->rekomendasiService->petakanMinatProdiKeKurikulum($targetSiswa->minatProdi);

        return response()->json([
            'surat_rekomendasi' => $this->formatSuratRekomendasi($targetSiswa, $top4Rekomendasi, $petaKurikulum),
        ]);
    }

    protected function formatKartuDanDetailMapel(
        RekomendasiMapel $rek,
        int $urutan,
        ?Siswa $siswa = null,
        array $petaKurikulum = []
    ): array {
        $mapel       = $rek->mataPelajaran;
        $namaMapel   = $mapel?->nama_mapel ?? '-';
        $probFloat   = (float) ($rek->probabilitas_penguasaan ?? $rek->skor_rekomendasi);
        $persenBulat = (int) round($probFloat);
        $kategori    = $this->rekomendasiService->kategoriPenguasaan($probFloat);

        $infoKurikulum = !empty($petaKurikulum)
            ? $this->rekomendasiService->evaluasiKurikulumProdi($namaMapel, $petaKurikulum)
            : null;
        $skorProdi    = (float) ($infoKurikulum['skor'] ?? $probFloat);
        $ketKurikulum = $infoKurikulum['keterangan'] ?? null;

        $feedbackGuruBk = null;
        if ($siswa && $siswa->relationLoaded('catatanBimbingan')) {
            $feedbackGuruBk = $siswa->catatanBimbingan
                ->where('status', 'tersimpan')
                ->first(fn ($c) => $c->mata_pelajaran_id === $rek->mata_pelajaran_id)
                ?? $siswa->catatanBimbingan->where('status', 'tersimpan')->last();
        }

        $alokasiJamMandiri = $rek->strategi_belajar
            ?: ($feedbackGuruBk?->strategi_belajar
                ?: ($feedbackGuruBk?->konten
                    ?: $this->rekomendasiService->buatRekomendasiAlokasiJam($namaMapel, $probFloat)));

        $fokusPenguatan = $rek->fokus_penguatan_materi
            ?: $this->rekomendasiService->buatFokusPenguatanMateri($namaMapel, $probFloat);

        $catatanEvaluasi = $feedbackGuruBk?->konten
            ?: ($feedbackGuruBk?->strategi_belajar
                ?: ($rek->catatan_evaluasi_akademik
                    ?: $this->rekomendasiService->buatCatatanEvaluasiAkademik($namaMapel, $probFloat, $probFloat, $skorProdi, $ketKurikulum)));

        $deskripsiMapel = $this->rekomendasiService->ambilDeskripsiMapel($mapel, $namaMapel);
        $topikUtama     = $this->rekomendasiService->ambilTopikUtamaMapel($mapel, $namaMapel);

        $tema = self::TEMA_KARTU[$urutan] ?? self::TEMA_KARTU[4];

        return [
            'id'                      => $rek->id,
            'urutan'                  => $urutan,
            'peringkat'               => $urutan,
            'direkomendasikan_paket'  => $urutan <= 4,
            'label_pilihan'           => "MAPEL PILIHAN {$urutan}",
            'mata_pelajaran_id'       => $rek->mata_pelajaran_id,
            'nama_mapel'              => $namaMapel,
            'kelompok'                => $mapel?->kelompok,
            'tema_kartu'              => $tema,
            'skor_rekomendasi'        => round((float) $rek->skor_rekomendasi, 1),
            'tingkat_rekomendasi'     => $rek->tingkat_rekomendasi,
            'probabilitas_penguasaan' => $persenBulat,
            'label_probabilitas'      => "{$persenBulat}% - {$kategori}",
            'keselarasan_kurikulum'   => $infoKurikulum ? [
                'peran'      => $infoKurikulum['peran'],
                'skor_prodi' => $infoKurikulum['skor'],
                'keterangan' => $infoKurikulum['keterangan'],
            ] : null,

            'detail_drawer' => [
                'judul_drawer' => strtoupper($namaMapel),
                'estimasi_tingkat_penguasaan_materi' => [
                    'persentase'         => $persenBulat,
                    'persentase_decimal' => round($probFloat, 1),
                    'kategori'           => $kategori,
                    'label'              => "{$persenBulat}% - {$kategori}",
                    'catatan_penjelasan' => $rek->alasan_rekomendasi,
                ],
                'deskripsi_pembelajaran' => $deskripsiMapel,
                'topik_utama'            => array_slice($topikUtama, 0, 4),
                'silabus_fase_f' => [
                    'deskripsi_fokus' => $deskripsiMapel,
                    'topik_utama'     => array_slice($topikUtama, 0, 4),
                ],
                'strategi_belajar_mandiri' => [
                    'rekomendasi_alokasi_jam_mandiri' => $alokasiJamMandiri,
                    'fokus_penguatan_materi'          => $fokusPenguatan,
                ],
                'catatan_evaluasi_akademik' => $catatanEvaluasi,
                'feedback_guru_bk'          => $feedbackGuruBk ? [
                    'guru_bk'                => $feedbackGuruBk->guruBk?->nama_lengkap,
                    'alokasi_jam_per_minggu' => $feedbackGuruBk->alokasi_jam_per_minggu,
                    'strategi_belajar'       => $feedbackGuruBk->strategi_belajar,
                    'catatan'                => $feedbackGuruBk->konten,
                ] : null,
            ],
        ];
    }

    protected function formatSuratRekomendasi(Siswa $siswa, $top4Rekomendasi, array $petaKurikulum): array
    {
        $sk         = $siswa->skRekomendasiMapel;
        $guruBk     = $sk?->guruBk ?? Guru::guruBk()->orderBy('id')->first();
        $namaGuruBk = $guruBk?->nama_lengkap ?? 'Dra. Endang Sulastri';
        $jabatanBk  = $guruBk?->jabatan ?? 'Koord. BK';

        $tanggalTerbit = $sk?->tanggal_terbit ?? Carbon::now();
        $tanggalLabel  = $tanggalTerbit->translatedFormat('d F Y');

        $kelasAktif = $siswa->riwayatKelas->last()?->kelas?->nama_kelas ?? 'X-3';

        // Format Rumpun & Prodi Impian dari hasil petakanMinatProdiKeKurikulum pada RekomendasiMapelService
        $pilihanUtama = collect($petaKurikulum)->firstWhere('prioritas', 1) ?? ($petaKurikulum[0] ?? null);
        $rumpunIlmu   = $pilihanUtama['rumpun_ilmu'] ?? 'Saintek / Soshum';
        $prodiList    = $siswa->minatProdi
            ->sortBy('prioritas')
            ->map(function ($mp) {
                $prodi = trim((string) $mp->nama_prodi);
                $ptn   = trim((string) ($mp->perguruan_tinggi ?? ''));
                return $ptn !== '' ? "{$prodi} {$ptn}" : $prodi;
            })
            ->implode(' & ');

        $rumpunDanProdi = $prodiList !== '' ? "{$rumpunIlmu} • {$prodiList}" : $rumpunIlmu;

        $paket4Mapel = $top4Rekomendasi->values()->map(fn (RekomendasiMapel $r, int $idx) => [
            'urutan'            => $idx + 1,
            'mata_pelajaran_id' => $r->mata_pelajaran_id,
            'nama_mapel'        => $r->mataPelajaran?->nama_mapel ?? '-',
        ]);

        $skTerbit = $siswa->apakahSkSudahTerbit();
        $statusSk = $skTerbit ? 'diterbitkan' : ($sk?->status ?? 'draf');

        return [
            'status_sk'          => $statusSk,
            'nomor_sk'           => $sk?->nomor_sk ?? sprintf('421.3/%03d/BK-SMAN8/%s', $siswa->id, date('Y')),
            'judul_banner'       => 'SURAT REKOMENDASI MATA PELAJARAN PEMINATAN',
            'tanggal_diterbitkan'=> $skTerbit ? $tanggalLabel : 'Dalam Proses Peninjauan',
            'dikirim_oleh'       => "{$namaGuruBk} ({$jabatanBk})",

            'pratinjau_pdf' => [
                'kop_surat' => [
                    'baris_1' => 'PEMERINTAH PROVINSI JAWA TIMUR',
                    'baris_2' => 'DINAS PENDIDIKAN',
                    'baris_3' => 'SEKOLAH MENENGAH ATAS NEGERI 8 MALANG',
                    'alamat'  => 'Jl. Veteran 37 Telp. (0341) 551096 FAX (0341) 575795 MALANG',
                    'kontak'  => 'website: www.sman8malang.sch.id E-mail: sman8malang@gmail.com',
                    'npsn'    => 'NPSN : 20533640 Kode Pos : 65145',
                    'kota'    => 'KOTA MALANG',
                ],
                'judul_surat' => 'SURAT REKOMENDASI MATA PELAJARAN PILIHAN',
                'identitas_evaluasi' => [
                    'nama_lengkap'         => $siswa->nama_lengkap,
                    'nisn'                 => $siswa->nisn,
                    'kelas_asal'           => "Kelas {$kelasAktif}",
                    'nisn_dan_kelas'       => "{$siswa->nisn} • Kelas {$kelasAktif}",
                    'rumpun_prodi_impian'  => $rumpunDanProdi,
                    'dasar_evaluasi'       => 'Rapor Smt 1 & Asesmen RIASEC',
                ],
                'paket_4_mapel_terpilih'   => $paket4Mapel,
                'keterangan_dan_penegasan' => $sk?->konten_surat ?: self::DEFAULT_KETERANGAN_SURAT,
                'pengesahan' => [
                    'tempat_tanggal' => "Malang, {$tanggalLabel}",
                    'jabatan'        => 'Koordinator BK:',
                    'nama_pejabat'   => $namaGuruBk,
                    'nip_pejabat'    => $guruBk?->nip,
                ],
            ],
        ];
    }

    protected function resolveSiswa(Request $request, ?Siswa $siswa = null): ?Siswa
    {
        $relations = [
            'riwayatKelas.kelas',
            'minatProdi',
            'skRekomendasiMapel.guruBk',
            'catatanBimbingan.guruBk',
            'catatanBimbingan.mataPelajaran',
            'rekomendasiMapel.mataPelajaran',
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
}

