<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AsesmenKarakteristik;
use App\Models\AsesmenMultipleIntelligence;
use App\Models\AsesmenRiasec;
use App\Models\BantuanSiswa;
use App\Models\CitaCita;
use App\Models\Hobi;
use App\Models\JenisBantuan;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\MinatProdiSiswa;
use App\Models\NilaiRapor;
use App\Models\OrangTua;
use App\Models\PrestasiMurid;
use App\Models\RekapPresensi;
use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManajemenDataController extends Controller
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

    public function index(Request $request): JsonResponse
    {
        $search  = trim((string) $request->query('search', ''));
        $mi      = trim((string) $request->query('mi', ''));
        $riasec  = trim((string) $request->query('riasec', ''));
        $kelas   = trim((string) $request->query('kelas', ''));
        $perPage = max(1, min(500, (int) $request->query('per_page', 10)));

        $query = Siswa::with([
            'riwayatKelas.kelas',
            'nilaiRapor.mataPelajaran',
            'asesmenKarakteristik',
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'minatProdi',
            'rekomendasiProdi.klaster',
        ])
            ->whereNull('tahun_lulus')
            ->whereDoesntHave('studyTracer')
            ->where(function ($q) {
                $q->whereNull('catatan')
                  ->orWhere('catatan', 'not like', 'Lulusan SMAN 8 Malang%');
            });

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('nama_lengkap', 'like', "%{$search}%")
                  ->orWhere('nisn', 'like', "%{$search}%")
                  ->orWhere('nis', 'like', "%{$search}%")
                  ->orWhereHas('riwayatKelas.kelas', fn ($kq) => $kq->where('nama_kelas', 'like', "%{$search}%"));
            });
        }

        if ($kelas !== '') {
            $query->whereHas('riwayatKelas.kelas', function ($q) use ($kelas) {
                $q->where('nama_kelas', $kelas);
            });
        }

        if ($mi !== '') {
            $query->where(function ($q) use ($mi) {
                $q->whereHas('asesmenKarakteristik', fn ($kq) => $kq->where('kecerdasan_majemuk_dominan', 'like', "%{$mi}%"))
                  ->orWhereHas('asesmenMultipleIntelligence', fn ($mq) => $mq->where('jenis_kecerdasan', 'like', "%{$mi}%"));
            });
        }

        if ($riasec !== '') {
            $huruf = strtoupper(substr($riasec, 0, 1));
            $query->where(function ($q) use ($riasec, $huruf) {
                $q->whereHas('asesmenKarakteristik', fn ($kq) => $kq->where('kode_riasec', 'like', "{$huruf}%")->orWhere('kode_riasec', 'like', "%{$riasec}%"))
                  ->orWhereHas('asesmenRiasec', fn ($rq) => $rq->where('kode_hasil', 'like', "{$huruf}%")->orWhere('kode_hasil', 'like', "%{$riasec}%"));
            });
        }

        $paginator = $query->orderBy('nama_lengkap')->paginate($perPage);

        $rows = collect($paginator->items())->map(function (Siswa $s) {
            $riwayatAktif = $s->riwayatKelas->whereNull('tanggal_selesai')->last() ?? $s->riwayatKelas->last();
            $kelasAktif   = $riwayatAktif?->kelas?->nama_kelas ?? '-';
            $rataRapor  = $s->nilaiRapor->isNotEmpty()
                ? round((float) $s->nilaiRapor->avg('nilai_akhir'), 1)
                : ($s->nilai_tka !== null ? round((float) $s->nilai_tka, 1) : null);

            $karakter    = $s->asesmenKarakteristik->last();
            $riasecRec   = $s->asesmenRiasec->last();
            $kodeRiasec  = strtoupper(trim((string) ($riasecRec?->kode_hasil ?? $karakter?->kode_riasec ?? '')));
            $riasecLabels = [];
            if ($kodeRiasec !== '' && $kodeRiasec !== '-') {
                $tokens = preg_split('/[,;\/&|\s\-]+/', $kodeRiasec) ?: [];
                foreach ($tokens as $tok) {
                    $tok = trim($tok);
                    if ($tok === '') {
                        continue;
                    }
                    if (isset(self::RIASEC_LABEL[$tok])) {
                        $riasecLabels[] = self::RIASEC_LABEL[$tok];
                    } else {
                        $matched = false;
                        foreach (self::RIASEC_LABEL as $kodeHuruf => $namaLabel) {
                            if (strcasecmp($tok, $namaLabel) === 0 || strcasecmp($tok, 'REALISTIK') === 0 && $kodeHuruf === 'R') {
                                $riasecLabels[] = $namaLabel;
                                $matched = true;
                                break;
                            }
                        }
                        if (!$matched && strlen($tok) <= 3 && preg_match('/^[RIASEC]+$/', $tok)) {
                            foreach (str_split($tok) as $ch) {
                                if (isset(self::RIASEC_LABEL[$ch])) {
                                    $riasecLabels[] = self::RIASEC_LABEL[$ch];
                                }
                            }
                        }
                    }
                }
            }
            $riasecLabels = array_values(array_unique($riasecLabels));
            $labelRiasec  = !empty($riasecLabels)
                ? implode(', ', $riasecLabels)
                : ($kodeRiasec !== '' ? $kodeRiasec : '-');

            $miRaw = $karakter?->kecerdasan_majemuk_dominan;
            if ($miRaw) {
                $miDominan = collect(explode(',', $miRaw))
                    ->map(fn ($k) => trim($k))
                    ->filter()
                    ->map(fn ($k) => self::MI_LABEL[strtolower($k)] ?? ucfirst($k))
                    ->implode(', ');
            } elseif ($s->asesmenMultipleIntelligence->isNotEmpty()) {
                $miDominan = $s->asesmenMultipleIntelligence
                    ->sortByDesc('skor')
                    ->take(2)
                    ->map(fn ($m) => self::MI_LABEL[$m->jenis_kecerdasan] ?? ucfirst($m->jenis_kecerdasan))
                    ->implode(', ');
            } else {
                $miDominan = '-';
            }

            $prodiUtama = $s->minatProdi->first()?->nama_prodi
                ?? $s->rekomendasiProdi->first()?->klaster?->nama_klaster
                ?? '-';

            return [
                'id'                 => $s->id,
                'nisn'               => $s->nisn,
                'nis'                => $s->nis,
                'nama_siswa'         => $s->nama_lengkap,
                'foto_profil_url'    => $s->foto_profil_url,
                'kelas'              => $kelasAktif,
                'nilai_rapor'        => $rataRapor,
                'riasec'             => $labelRiasec,
                'kode_riasec'        => $kodeRiasec ?: null,
                'kecerdasan_majemuk' => $miDominan,
                'minat_prodi'        => $prodiUtama,
                'minat_prodi_list'   => $s->minatProdi->map(fn ($p) => [
                    'prioritas'        => $p->prioritas,
                    'nama_prodi'       => $p->nama_prodi,
                    'perguruan_tinggi' => $p->perguruan_tinggi,
                ])->values(),
            ];
        });

        return response()->json([
            'data' => $rows,
            'opsi_filter' => [
                'kelas'  => Kelas::orderBy('nama_kelas')->pluck('nama_kelas')->values(),
                'riasec' => array_values(self::RIASEC_LABEL),
                'mi'     => array_values(self::MI_LABEL),
            ],
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
                'keterangan'   => sprintf('Menampilkan %d dari %d data siswa', $rows->count(), $paginator->total()),
            ],
        ]);
    }

    public function show(Siswa $siswa): JsonResponse
    {
        $siswa->load([
            'riwayatKelas.kelas',
            'saudaraTiri',
            'hobi',
            'citaCita',
            'minatProdi',
            'mediaSosial',
            'prestasiMurid',
            'orangTua',
            'wali',
            'bantuanSiswa.jenisBantuan',
            'nilaiRapor.mataPelajaran',
            'rekapPresensi',
            'asesmenKarakteristik',
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'rekomendasiProdi.klaster',
        ]);

        $riwayatTerakhir = $siswa->riwayatKelas->whereNull('tanggal_selesai')->last() ?? $siswa->riwayatKelas->last();
        $kelasAktif      = $riwayatTerakhir?->kelas?->nama_kelas ?? '-';

        $kataNama = preg_split('/\s+/', trim($siswa->nama_lengkap)) ?: [];
        $inisial  = strtoupper(
            substr($kataNama[0] ?? 'S', 0, 1) .
            substr($kataNama[1] ?? ($kataNama[0] ?? 'W'), 0, 1)
        );

        $tglLahirStr = $siswa->tanggal_lahir ? $siswa->tanggal_lahir->format('Y-m-d') : null;
        $tglLahirIndo = $siswa->tanggal_lahir
            ? $siswa->tanggal_lahir->locale('id')->translatedFormat('d F Y')
            : null;
        $tempatTglLahir = trim(
            ($siswa->tempat_lahir ?: '') .
            ($siswa->tempat_lahir && $tglLahirIndo ? ', ' : '') .
            ($tglLahirIndo ?: '')
        ) ?: '-';

        $statusSaudaraTiri = $siswa->saudaraTiri->last()?->status ?? 'Tidak';

        $daftarHobi = $siswa->hobi->pluck('nama_hobi')->filter()->values();
        $hobiStr    = $daftarHobi->isNotEmpty() ? $daftarHobi->implode(', ') : '-';

        $daftarCita = $siswa->citaCita
            ->sortBy(fn ($c) => $c->pivot?->prioritas ?? 99)
            ->map(fn ($c) => [
                'prioritas'      => $c->pivot?->prioritas,
                'nama_cita_cita' => $c->nama_cita_cita,
            ])
            ->values();

        $citaNamaList = $daftarCita->pluck('nama_cita_cita')->filter()->values();
        if ($citaNamaList->isEmpty() && $siswa->minatProdi->isNotEmpty()) {
            $citaNamaList = $siswa->minatProdi->pluck('nama_prodi')->filter()->values();
        }
        $citaCitaStr = $citaNamaList->isNotEmpty() ? $citaNamaList->implode(' & ') : '-';

        $gameBadges = [];
        if ($siswa->permainan_online) {
            $gameBadges[] = "Online ({$siswa->permainan_online})";
        }
        if ($siswa->permainan_offline) {
            $gameBadges[] = "Offline ({$siswa->permainan_offline})";
        }

        $waMedia = $siswa->mediaSosial->first(
            fn ($m) => strtolower((string) $m->jenis_media) === 'whatsapp' || !empty($m->nomor_wa)
        );
        $nomorWaSiswa = $waMedia?->nomor_wa ?: ($waMedia?->username ?: null);

        $daftarMediaSosial = $siswa->mediaSosial->map(fn ($m) => [
            'id'          => $m->id,
            'jenis_media' => $m->jenis_media,
            'username'    => $m->username,
            'nomor_wa'    => $m->nomor_wa,
        ])->values();

        $daftarPrestasiSmp = $siswa->prestasiMurid->map(fn ($p) => [
            'id'             => $p->id,
            'jenis_prestasi' => $p->jenis_prestasi,
            'nama_kompetisi' => $p->nama_kompetisi,
            'tingkat'        => $p->tingkat,
        ])->values();

        $ayah = $siswa->orangTua->firstWhere('jenis_orang_tua', 'ayah');
        $ibu  = $siswa->orangTua->firstWhere('jenis_orang_tua', 'ibu');
        $wali = $siswa->wali;

        $kondisiAyah = $ayah?->kondisi ?: ($ayah ? 'Hidup' : null);
        $kondisiIbu  = $ibu?->kondisi  ?: ($ibu  ? 'Hidup' : null);

        $kondisiKeluarga = ($ayah && $ibu)
            ? 'Lengkap'
            : ($siswa->tinggal_bersama ?: 'Wali / Orang Tua Tunggal');

        $ayahDanPekerjaan = $ayah
            ? trim($ayah->nama . ($ayah->pekerjaan ? " ({$ayah->pekerjaan})" : ''))
            : '-';
        $ibuDanPekerjaan = $ibu
            ? trim($ibu->nama . ($ibu->pekerjaan ? " ({$ibu->pekerjaan})" : ''))
            : '-';

        $gajiAyah = (float) ($ayah?->penghasilan ?? 0);
        $gajiIbu  = (float) ($ibu?->penghasilan ?? 0);
        $totalPenghasilan = $gajiAyah + $gajiIbu;

        $formatRupiah = fn (float $nominal): string => $nominal > 0
            ? 'Rp ' . number_format($nominal, 0, ',', '.') . ' / bln'
            : '-';

        $kontakOrtuUtama = $ayah?->kontak_wa ?: ($ibu?->kontak_wa ?: ($wali?->kontak_wa ?: '-'));
        $alamatOrtuUtama = $ayah?->alamat ?: ($ibu?->alamat ?: ($siswa->alamat_rumah ?: '-'));

        $daftarBantuanLengkap = $siswa->bantuanSiswa->map(fn ($b) => [
            'id'              => $b->id,
            'nama_bantuan'    => $b->jenisBantuan?->nama_bantuan,
            'nomor_penerima'  => $b->nomor_penerima,
            'tanggal_mulai'   => $b->tanggal_mulai?->format('Y-m-d'),
            'tanggal_selesai' => $b->tanggal_selesai?->format('Y-m-d'),
            'aktif'           => (bool) $b->aktif,
        ])->values();

        $namaBantuanAktif = $siswa->bantuanSiswa
            ->filter(fn ($b) => $b->aktif)
            ->map(fn ($b) => strtoupper((string) $b->jenisBantuan?->nama_bantuan))
            ->values();

        $punyaBantuan = function (array $keywords) use ($namaBantuanAktif): bool {
            foreach ($namaBantuanAktif as $nama) {
                foreach ($keywords as $kw) {
                    if (str_contains($nama, strtoupper($kw))) {
                        return true;
                    }
                }
            }
            return false;
        };

        $dataWali = $wali ? [
            'id'                    => $wali->id,
            'nama'                  => $wali->nama,
            'hubungan'              => $wali->hubungan,
            'pekerjaan'             => $wali->pekerjaan,
            'penghasilan'           => $wali->penghasilan !== null ? (float) $wali->penghasilan : null,
            'penghasilan_formatted' => $formatRupiah((float) ($wali->penghasilan ?? 0)),
            'alamat'                => $wali->alamat,
            'kontak_wa'             => $wali->kontak_wa,
        ] : null;

        return response()->json([
            'header' => [
                'id'           => $siswa->id,
                'inisial'      => $inisial,
                'nama_lengkap'    => $siswa->nama_lengkap,
                'nisn'            => $siswa->nisn,
                'nis'             => $siswa->nis,
                'kelas'           => $kelasAktif,
                'foto_profil_url' => $siswa->foto_profil_url,
            ],

            'biodata_murid' => [
                'nama_lengkap'         => $siswa->nama_lengkap,
                'nama_panggilan'       => $siswa->nama_panggilan ?? '-',
                'kelas_aktif'          => $kelasAktif,
                'riwayat_kelas'        => $siswa->riwayatKelas->map(fn ($rk) => [
                    'id'              => $rk->id,
                    'kelas_id'        => $rk->kelas_id,
                    'nama_kelas'      => $rk->kelas?->nama_kelas,
                    'tingkat'         => $rk->kelas?->tingkat,
                    'tahun_ajaran'    => $rk->kelas?->tahun_ajaran,
                    'tanggal_mulai'   => $rk->tanggal_mulai?->format('Y-m-d'),
                    'tanggal_selesai' => $rk->tanggal_selesai?->format('Y-m-d'),
                    'keterangan'      => $rk->keterangan,
                ])->values(),
                'opsi_pindah_kelas'    => Kelas::orderBy('nama_kelas')->get(['id', 'nama_kelas', 'tingkat', 'tahun_ajaran']),
                'nisn'                 => $siswa->nisn,
                'nis'                  => $siswa->nis,
                'jenis_kelamin'        => $siswa->jenis_kelamin,
                'tempat_lahir'         => $siswa->tempat_lahir,
                'tanggal_lahir'        => $tglLahirStr,
                'tempat_tanggal_lahir' => $tempatTglLahir,
                'agama'                => $siswa->agama ?? '-',
                'golongan_darah'       => $siswa->golongan_darah ?? '-',
                'alamat_rumah'         => $siswa->alamat_rumah ?? '-',
                'tinggal_bersama'      => $siswa->tinggal_bersama ?? '-',
                'anak_ke'              => $siswa->anak_ke,
                'data_saudara_tiri'    => [
                    'status' => $statusSaudaraTiri,
                ],
                'hobi'                 => [
                    'ringkasan'   => $hobiStr,
                    'daftar_hobi' => $daftarHobi,
                ],
                'cita_cita'            => [
                    'ringkasan'        => $citaCitaStr,
                    'daftar_cita_cita' => $daftarCita,
                ],
                'profil_murid'         => [
                    'warna_favorit'            => $siswa->warna_favorit ?? '-',
                    'makanan_favorit'          => $siswa->makanan_favorit ?? '-',
                    'bahasa_keseharian'        => $siswa->bahasa_keseharian ?? '-',
                    'permainan_online'         => $siswa->permainan_online,
                    'permainan_offline'        => $siswa->permainan_offline,
                    'permainan_favorit_badges' => $gameBadges,
                ],
                'media_sosial'         => [
                    'nomor_wa'            => $nomorWaSiswa,
                    'daftar_media_sosial' => $daftarMediaSosial,
                ],
                'prestasi_smp'         => $daftarPrestasiSmp,
            ],

            'latar_belakang_ekonomi' => [
                'kondisi_orang_tua_wali' => $kondisiKeluarga,
                'ayah' => $ayah ? [
                    'id'                    => $ayah->id,
                    'nama'                  => $ayah->nama,
                    'kondisi'               => $kondisiAyah,
                    'pekerjaan'             => $ayah->pekerjaan,
                    'label_nama_pekerjaan'  => $ayahDanPekerjaan,
                    'penghasilan'           => $gajiAyah,
                    'penghasilan_formatted' => $formatRupiah($gajiAyah),
                    'alamat'                => $ayah->alamat,
                    'kontak_wa'             => $ayah->kontak_wa,
                ] : null,
                'ibu' => $ibu ? [
                    'id'                    => $ibu->id,
                    'nama'                  => $ibu->nama,
                    'kondisi'               => $kondisiIbu,
                    'pekerjaan'             => $ibu->pekerjaan,
                    'label_nama_pekerjaan'  => $ibuDanPekerjaan,
                    'penghasilan'           => $gajiIbu,
                    'penghasilan_formatted' => $formatRupiah($gajiIbu),
                    'alamat'                => $ibu->alamat,
                    'kontak_wa'             => $ibu->kontak_wa,
                ] : null,
                'ringkasan_orang_tua' => [
                    'ayah_dan_pekerjaan'       => $ayahDanPekerjaan,
                    'ibu_dan_pekerjaan'        => $ibuDanPekerjaan,
                    'kondisi_ayah'             => $kondisiAyah ?? '-',
                    'kondisi_ibu'              => $kondisiIbu ?? '-',
                    'penghasilan_gabungan'     => $formatRupiah($totalPenghasilan),
                    'penghasilan_gabungan_raw' => $totalPenghasilan,
                    'alamat_orang_tua'         => $alamatOrtuUtama,
                    'kontak_wa_orang_tua'      => $kontakOrtuUtama,
                ],
                'penerima_bantuan' => [
                    'pip'                    => $punyaBantuan(['PIP', 'PROGRAM INDONESIA PINTAR']) ? 'Terdaftar' : 'Tidak Terdaftar',
                    'pkh'                    => $punyaBantuan(['PKH', 'PROGRAM KELUARGA HARAPAN']) ? 'Terdaftar' : 'Tidak Terdaftar',
                    'kis_bpjs_kesehatan'     => $punyaBantuan(['KIS', 'BPJS', 'KARTU INDONESIA SEHAT']) ? 'Terdaftar' : 'Tidak Terdaftar',
                    'kip'                    => $punyaBantuan(['KIP', 'KARTU INDONESIA PINTAR']) ? 'Memiliki' : 'Tidak Memiliki',
                    'daftar_bantuan_aktif'   => $namaBantuanAktif,
                    'detail_bantuan_lengkap' => $daftarBantuanLengkap,
                ],
                'data_wali' => $dataWali,
            ],

            'akademik_peminatan' => [
                'nilai_rapor' => $siswa->nilaiRapor->isNotEmpty()
                    ? round((float) $siswa->nilaiRapor->avg('nilai_akhir'), 1)
                    : ($siswa->nilai_tka !== null ? round((float) $siswa->nilai_tka, 1) : null),
                'nilai_rapor_semua' => $siswa->nilaiRapor
                    ->sortBy(fn ($n) => sprintf('%02d-%s', (int) $n->semester, $n->mataPelajaran?->nama_mapel ?? ''))
                    ->map(fn ($n) => [
                        'id'         => $n->id,
                        'semester'   => (int) $n->semester,
                        'nama_mapel' => $n->mataPelajaran?->nama_mapel ?? 'Nilai Rapor',
                        'nilai'      => round((float) $n->nilai_akhir, 1),
                    ])
                    ->values(),
                'nilai_tka' => $siswa->nilai_tka !== null ? round((float) $siswa->nilai_tka, 1) : null,
                'kehadiran' => $siswa->rekapPresensi->sortByDesc('semester')->first()?->persentase_kehadiran !== null
                    ? round((float) $siswa->rekapPresensi->sortByDesc('semester')->first()->persentase_kehadiran, 1)
                    : null,
                'presensi_detail' => (function () use ($siswa) {
                    $bySem = $siswa->rekapPresensi->keyBy(fn ($p) => (int) $p->semester);
                    $maxSem = max(5, (int) ($siswa->rekapPresensi->max('semester') ?? 5));
                    $perSemester = [];
                    for ($sem = 1; $sem <= $maxSem; $sem++) {
                        $p = $bySem->get($sem);
                        $perSemester[] = [
                            'id'                   => $p?->id,
                            'semester'             => $sem,
                            'persentase_kehadiran' => $p && $p->persentase_kehadiran !== null ? round((float) $p->persentase_kehadiran, 1) : null,
                            'jumlah_hadir'         => (int) ($p?->jumlah_hadir ?? 0),
                            'jumlah_sakit'         => (int) ($p?->jumlah_sakit ?? 0),
                            'jumlah_izin'          => (int) ($p?->jumlah_izin ?? 0),
                            'jumlah_alpa'          => (int) ($p?->jumlah_alpa ?? 0),
                        ];
                    }
                    return [
                        'per_semester' => $perSemester,
                        'total_sakit'  => (int) $siswa->rekapPresensi->sum('jumlah_sakit'),
                        'total_izin'   => (int) $siswa->rekapPresensi->sum('jumlah_izin'),
                        'total_alpa'   => (int) $siswa->rekapPresensi->sum('jumlah_alpa'),
                    ];
                })(),
                'riasec' => $siswa->asesmenRiasec->last()?->kode_hasil ?? $siswa->asesmenKarakteristik->last()?->kode_riasec ?? null,
                'riasec_detail' => (function () use ($siswa) {
                    $riasecLast = $siswa->asesmenRiasec->last();
                    return [
                        'kode_hasil' => $riasecLast?->kode_hasil ?? $siswa->asesmenKarakteristik->last()?->kode_riasec,
                        'skor'       => [
                            'Realistic'     => $riasecLast && $riasecLast->realistic_score !== null ? (float) $riasecLast->realistic_score : 0,
                            'Investigative' => $riasecLast && $riasecLast->investigative_score !== null ? (float) $riasecLast->investigative_score : 0,
                            'Artistic'      => $riasecLast && $riasecLast->artistic_score !== null ? (float) $riasecLast->artistic_score : 0,
                            'Social'        => $riasecLast && $riasecLast->social_score !== null ? (float) $riasecLast->social_score : 0,
                            'Enterprising'  => $riasecLast && $riasecLast->enterprising_score !== null ? (float) $riasecLast->enterprising_score : 0,
                            'Conventional'  => $riasecLast && $riasecLast->conventional_score !== null ? (float) $riasecLast->conventional_score : 0,
                        ],
                        'tanggal_asesmen' => $riasecLast?->tanggal_asesmen?->format('Y-m-d'),
                    ];
                })(),
                'kecerdasan_majemuk' => (function () use ($siswa) {
                    $miRaw = $siswa->asesmenKarakteristik->last()?->kecerdasan_majemuk_dominan;
                    if ($miRaw) {
                        return collect(explode(',', $miRaw))
                            ->map(fn ($k) => trim($k))
                            ->filter()
                            ->map(fn ($k) => self::MI_LABEL[strtolower($k)] ?? ucfirst($k))
                            ->implode(', ');
                    }
                    if ($siswa->asesmenMultipleIntelligence->isNotEmpty()) {
                        return $siswa->asesmenMultipleIntelligence
                            ->sortByDesc('skor')
                            ->take(2)
                            ->map(fn ($m) => self::MI_LABEL[strtolower((string) $m->jenis_kecerdasan)] ?? ucfirst((string) $m->jenis_kecerdasan))
                            ->implode(', ');
                    }
                    return null;
                })(),
                'kecerdasan_detail' => (function () use ($siswa) {
                    $existing = $siswa->asesmenMultipleIntelligence->keyBy(
                        fn ($m) => strtolower((string) $m->jenis_kecerdasan)
                    );
                    $aliasMap = [
                        'logis_matematis' => ['logis_matematis', 'logis-matematis', 'logis matematis'],
                        'linguistik'      => ['linguistik', 'verbal-linguistik', 'verbal linguistik'],
                        'spasial'         => ['spasial', 'visual-spasial', 'visual spasial'],
                        'musikal'         => ['musikal'],
                        'kinestetik'      => ['kinestetik'],
                        'interpersonal'   => ['interpersonal'],
                        'intrapersonal'   => ['intrapersonal'],
                        'naturalis'       => ['naturalis'],
                    ];
                    $skorList = [];
                    foreach (self::MI_LABEL as $key => $label) {
                        $rec = null;
                        foreach ($aliasMap[$key] ?? [$key, strtolower($label)] as $cand) {
                            if ($existing->has($cand)) {
                                $rec = $existing->get($cand);
                                break;
                            }
                        }
                        $skorList[] = [
                            'key'   => $key,
                            'jenis' => $label,
                            'skor'  => $rec && $rec->skor !== null ? round((float) $rec->skor, 1) : 0,
                        ];
                    }
                    $miRaw = $siswa->asesmenKarakteristik->last()?->kecerdasan_majemuk_dominan;
                    $dominanLabel = $miRaw
                        ? collect(explode(',', $miRaw))
                            ->map(fn ($k) => trim($k))
                            ->filter()
                            ->map(fn ($k) => self::MI_LABEL[strtolower($k)] ?? ucfirst($k))
                            ->implode(', ')
                        : null;
                    return [
                        'dominan'         => $dominanLabel,
                        'skor'            => $skorList,
                        'tanggal_asesmen' => $siswa->asesmenMultipleIntelligence->last()?->tanggal_asesmen?->format('Y-m-d'),
                    ];
                })(),
                'minat_prodi' => $siswa->minatProdi->first()?->nama_prodi
                    ?? $siswa->rekomendasiProdi->first()?->klaster?->nama_klaster
                    ?? null,
                'prestasi' => $siswa->prestasiMurid->map(fn ($p) => [
                    'id'      => $p->id,
                    'nama'    => $p->nama_kompetisi ?: $p->jenis_prestasi,
                    'tingkat' => $p->tingkat,
                    'tahun'   => $p->tahun,
                ])->values(),
            ],
        ]);
    }

    public function update(Request $request, Siswa $siswa): JsonResponse
    {
        $validated = $request->validate([
            'nama_lengkap'       => 'sometimes|required|string|max:255',
            'nama_panggilan'     => 'nullable|string|max:100',
            'nisn'               => 'sometimes|required|string|max:30',
            'nis'                => 'nullable|string|max:30',
            'kelas'              => 'nullable|string|max:50',
            'jenis_kelamin'      => 'nullable|string|max:20',
            'tempat_lahir'       => 'nullable|string|max:100',
            'tanggal_lahir'      => 'nullable|date',
            'agama'              => 'nullable|string|max:50',
            'golongan_darah'     => 'nullable|string|max:10',
            'alamat_rumah'       => 'nullable|string|max:500',
            'tinggal_bersama'    => 'nullable|string|max:100',
            'anak_ke'            => 'nullable|integer|min:1|max:30',
            'warna_favorit'      => 'nullable|string|max:100',
            'makanan_favorit'    => 'nullable|string|max:100',
            'bahasa_keseharian'  => 'nullable|string|max:100',
            'permainan_online'   => 'nullable|string|max:150',
            'permainan_offline'  => 'nullable|string|max:150',
            'hobi'               => 'nullable|string|max:500',
            'cita_cita'          => 'nullable|string|max:500',
            'ayah_nama'          => 'nullable|string|max:255',
            'ayah_pekerjaan'     => 'nullable|string|max:255',
            'ayah_penghasilan'   => 'nullable|numeric|min:0',
            'ibu_nama'           => 'nullable|string|max:255',
            'ibu_pekerjaan'      => 'nullable|string|max:255',
            'ibu_penghasilan'    => 'nullable|numeric|min:0',
            'kontak_ortu'        => 'nullable|string|max:50',
            'nilai_tka'            => 'nullable|numeric|min:0|max:100',
            'nilai_rapor'          => 'nullable|numeric|min:0|max:100',
            'nilai_rapor_override' => 'nullable|boolean',
            'kehadiran'          => 'nullable|numeric|min:0|max:100',
            'riasec'             => 'nullable|string|max:255',
            'kecerdasan_majemuk' => 'nullable|string|max:255',
            'minat_prodi'        => 'nullable|string|max:255',
            'kondisi_ortu'       => 'nullable|string|max:100',
            'bansos'             => 'nullable|array',
            'bansos.pip'         => 'nullable|boolean',
            'bansos.pkh'         => 'nullable|boolean',
            'bansos.kis_bpjs'    => 'nullable|boolean',
            'bansos.kip'         => 'nullable|boolean',
            'nilai_rapor_items'  => 'nullable|array',
            'nilai_rapor_items.*.id'    => 'required|integer|exists:nilai_rapor,id',
            'nilai_rapor_items.*.nilai' => 'required|numeric|min:0|max:100',
            'prestasi_items'            => 'nullable|array',
            'prestasi_items.*.id'       => 'nullable|integer',
            'prestasi_items.*.nama'     => 'required|string|max:255',
            'prestasi_items.*.tingkat'  => 'nullable|string|max:100',
            'prestasi_items.*.tahun'    => 'nullable|string|max:20',
            'presensi_items'            => 'nullable|array',
            'presensi_items.*.semester' => 'required|integer|between:1,6',
            'presensi_items.*.persentase_kehadiran' => 'nullable|numeric|min:0|max:100',
            'total_sakit'               => 'nullable|integer|min:0',
            'total_izin'                => 'nullable|integer|min:0',
            'total_alpa'                => 'nullable|integer|min:0',
            'riasec_scores'             => 'nullable|array',
            'riasec_scores.*'           => 'nullable|numeric|min:0|max:100',
            'kecerdasan_scores'         => 'nullable|array',
            'kecerdasan_scores.*'       => 'nullable|numeric|min:0|max:100',
        ]);

        $cleanText = static function (?string $val): ?string {
            if ($val === null) {
                return null;
            }
            $trimmed = trim($val);
            return ($trimmed === '' || $trimmed === '-') ? null : $trimmed;
        };

        DB::transaction(function () use ($siswa, $validated, $cleanText, $request) {
            $siswaFields = [];
            foreach ([
                'nama_lengkap', 'nama_panggilan', 'nisn', 'nis', 'jenis_kelamin',
                'tempat_lahir', 'agama', 'golongan_darah', 'alamat_rumah',
                'tinggal_bersama', 'warna_favorit', 'makanan_favorit',
                'bahasa_keseharian', 'permainan_online', 'permainan_offline',
            ] as $field) {
                if ($request->exists($field)) {
                    $cleaned = $cleanText($validated[$field] ?? null);
                    if (in_array($field, ['nama_lengkap', 'nisn'], true) && $cleaned === null) {
                        continue;
                    }
                    if ($field === 'jenis_kelamin' && $cleaned !== null) {
                        $upperJk = strtoupper($cleaned);
                        $cleaned = str_starts_with($upperJk, 'P') ? 'P' : (str_starts_with($upperJk, 'L') ? 'L' : null);
                    }
                    $siswaFields[$field] = $cleaned;
                }
            }
            if ($request->exists('tanggal_lahir')) {
                $siswaFields['tanggal_lahir'] = $validated['tanggal_lahir'] ?: null;
            }
            if ($request->exists('anak_ke')) {
                $siswaFields['anak_ke'] = $validated['anak_ke'] ?? null;
            }
            if ($request->exists('nilai_tka')) {
                $siswaFields['nilai_tka'] = $validated['nilai_tka'] ?? null;
            }
            if (!empty($siswaFields)) {
                $siswa->update($siswaFields);
            }

            if ($request->exists('kelas')) {
                $kelasInput = $cleanText($validated['kelas'] ?? null);
                if ($kelasInput !== null) {
                    $namaKelas = strtoupper(str_replace(' ', '-', $kelasInput));
                    $tingkat   = str_starts_with($namaKelas, 'XII')
                        ? 'XII'
                        : (str_starts_with($namaKelas, 'XI') ? 'XI' : 'X');
                    $tahunAjaran = date('Y') . '/' . ((int) date('Y') + 1);
                    $kelasTujuan = Kelas::firstOrCreate(
                        ['nama_kelas' => $namaKelas, 'tingkat' => $tingkat],
                        ['tahun_ajaran' => $tahunAjaran]
                    );
                    $siswa->riwayatKelas()
                        ->whereNull('tanggal_selesai')
                        ->where('kelas_id', '!=', $kelasTujuan->id)
                        ->update(['tanggal_selesai' => Carbon::today()->format('Y-m-d')]);
                    $siswa->riwayatKelas()->updateOrCreate(
                        ['kelas_id' => $kelasTujuan->id, 'tanggal_selesai' => null],
                        ['tanggal_mulai' => Carbon::today()->format('Y-m-d'), 'keterangan' => 'Pembaruan data B1 oleh Admin/BK']
                    );
                }
            }

            if ($request->exists('hobi')) {
                $hobiRaw = $cleanText($validated['hobi'] ?? null);
                if ($hobiRaw === null) {
                    $siswa->hobi()->sync([]);
                } else {
                    $hobiIds = collect(preg_split('/[,;]+/', $hobiRaw))
                        ->map(fn ($v) => trim((string) $v))
                        ->filter()
                        ->map(fn ($nama) => Hobi::firstOrCreate(['nama_hobi' => $nama])->id)
                        ->values()
                        ->all();
                    $siswa->hobi()->sync($hobiIds);
                }
            }

            if ($request->exists('cita_cita')) {
                $citaRaw = $cleanText($validated['cita_cita'] ?? null);
                if ($citaRaw === null) {
                    $siswa->citaCita()->sync([]);
                } else {
                    $syncData = [];
                    $parts = collect(preg_split('/[,;&]+/', $citaRaw))
                        ->map(fn ($v) => trim((string) $v))
                        ->filter()
                        ->values();
                    foreach ($parts as $idx => $nama) {
                        $cita = CitaCita::firstOrCreate(['nama_cita_cita' => $nama]);
                        $syncData[$cita->id] = ['prioritas' => $idx + 1];
                    }
                    $siswa->citaCita()->sync($syncData);
                }
            }

            $kontakOrtu = $request->exists('kontak_ortu') ? $cleanText($validated['kontak_ortu'] ?? null) : null;
            if ($request->exists('ayah_nama') || $request->exists('ayah_pekerjaan') || $request->exists('ayah_penghasilan') || $request->exists('kontak_ortu')) {
                $ayahExisting = $siswa->orangTua()->where('jenis_orang_tua', 'ayah')->first();
                $ayahPayload = [];
                if ($request->exists('ayah_nama')) {
                    $ayahPayload['nama'] = $cleanText($validated['ayah_nama'] ?? null) ?? ($ayahExisting?->nama ?? '-');
                }
                if ($request->exists('ayah_pekerjaan')) {
                    $ayahPayload['pekerjaan'] = $cleanText($validated['ayah_pekerjaan'] ?? null);
                }
                if ($request->exists('ayah_penghasilan') && $validated['ayah_penghasilan'] !== null) {
                    $ayahPayload['penghasilan'] = $validated['ayah_penghasilan'];
                }
                if ($request->exists('kontak_ortu')) {
                    $ayahPayload['kontak_wa'] = $kontakOrtu;
                }
                if ($ayahExisting) {
                    $ayahExisting->update($ayahPayload);
                } elseif (!empty($ayahPayload['nama']) && $ayahPayload['nama'] !== '-') {
                    OrangTua::create(array_merge([
                        'siswa_id'        => $siswa->id,
                        'jenis_orang_tua' => 'ayah',
                        'kondisi'         => 'Hidup',
                    ], $ayahPayload));
                }
            }

            if ($request->exists('ibu_nama') || $request->exists('ibu_pekerjaan') || $request->exists('ibu_penghasilan') || $request->exists('kontak_ortu')) {
                $ibuExisting = $siswa->orangTua()->where('jenis_orang_tua', 'ibu')->first();
                $ibuPayload = [];
                if ($request->exists('ibu_nama')) {
                    $ibuPayload['nama'] = $cleanText($validated['ibu_nama'] ?? null) ?? ($ibuExisting?->nama ?? '-');
                }
                if ($request->exists('ibu_pekerjaan')) {
                    $ibuPayload['pekerjaan'] = $cleanText($validated['ibu_pekerjaan'] ?? null);
                }
                if ($request->exists('ibu_penghasilan') && $validated['ibu_penghasilan'] !== null) {
                    $ibuPayload['penghasilan'] = $validated['ibu_penghasilan'];
                }
                if ($request->exists('kontak_ortu') && !$siswa->orangTua()->where('jenis_orang_tua', 'ayah')->exists()) {
                    $ibuPayload['kontak_wa'] = $kontakOrtu;
                }
                if ($ibuExisting) {
                    $ibuExisting->update($ibuPayload);
                } elseif (!empty($ibuPayload['nama']) && $ibuPayload['nama'] !== '-') {
                    OrangTua::create(array_merge([
                        'siswa_id'        => $siswa->id,
                        'jenis_orang_tua' => 'ibu',
                        'kondisi'         => 'Hidup',
                    ], $ibuPayload));
                }
            }

            if (!empty($validated['presensi_items'])) {
                foreach ($validated['presensi_items'] as $pItem) {
                    $sem = (int) $pItem['semester'];
                    if ($pItem['persentase_kehadiran'] === null || $pItem['persentase_kehadiran'] === '') {
                        continue;
                    }
                    $persen = (float) $pItem['persentase_kehadiran'];
                    RekapPresensi::updateOrCreate(
                        ['siswa_id' => $siswa->id, 'semester' => $sem],
                        [
                            'persentase_kehadiran' => $persen,
                            'jumlah_hadir'         => (int) round($persen),
                        ]
                    );
                }
            } elseif ($request->exists('kehadiran') && $validated['kehadiran'] !== null) {
                $presensiLatest = $siswa->rekapPresensi()->orderByDesc('semester')->first();
                if ($presensiLatest) {
                    $presensiLatest->update(['persentase_kehadiran' => $validated['kehadiran']]);
                } else {
                    RekapPresensi::create([
                        'siswa_id'             => $siswa->id,
                        'semester'             => 1,
                        'jumlah_hadir'         => (int) round($validated['kehadiran']),
                        'jumlah_sakit'         => 0,
                        'jumlah_izin'          => 0,
                        'jumlah_alpa'          => 0,
                        'persentase_kehadiran' => $validated['kehadiran'],
                    ]);
                }
            }

            if ($request->exists('total_sakit') || $request->exists('total_izin') || $request->exists('total_alpa')) {
                $siswa->rekapPresensi()->update([
                    'jumlah_sakit' => 0,
                    'jumlah_izin'  => 0,
                    'jumlah_alpa'  => 0,
                ]);
                $targetPresensi = $siswa->rekapPresensi()->orderByDesc('semester')->first();
                if ($targetPresensi) {
                    $targetPresensi->update([
                        'jumlah_sakit' => (int) ($validated['total_sakit'] ?? 0),
                        'jumlah_izin'  => (int) ($validated['total_izin'] ?? 0),
                        'jumlah_alpa'  => (int) ($validated['total_alpa'] ?? 0),
                    ]);
                } else {
                    RekapPresensi::create([
                        'siswa_id'             => $siswa->id,
                        'semester'             => 1,
                        'jumlah_hadir'         => (int) round((float) ($validated['kehadiran'] ?? 100)),
                        'jumlah_sakit'         => (int) ($validated['total_sakit'] ?? 0),
                        'jumlah_izin'          => (int) ($validated['total_izin'] ?? 0),
                        'jumlah_alpa'          => (int) ($validated['total_alpa'] ?? 0),
                        'persentase_kehadiran' => (float) ($validated['kehadiran'] ?? 100),
                    ]);
                }
            }

            if (!empty($validated['riasec_scores']) && is_array($validated['riasec_scores'])) {
                $scores = $validated['riasec_scores'];
                $riasecRec = $siswa->asesmenRiasec()->latest('id')->first();
                $scorePayload = [
                    'realistic_score'     => (float) ($scores['Realistic'] ?? $riasecRec?->realistic_score ?? 0),
                    'investigative_score' => (float) ($scores['Investigative'] ?? $riasecRec?->investigative_score ?? 0),
                    'artistic_score'      => (float) ($scores['Artistic'] ?? $riasecRec?->artistic_score ?? 0),
                    'social_score'        => (float) ($scores['Social'] ?? $riasecRec?->social_score ?? 0),
                    'enterprising_score'  => (float) ($scores['Enterprising'] ?? $riasecRec?->enterprising_score ?? 0),
                    'conventional_score'  => (float) ($scores['Conventional'] ?? $riasecRec?->conventional_score ?? 0),
                    'tanggal_asesmen'     => now()->format('Y-m-d'),
                ];
                if ($riasecRec) {
                    $riasecRec->update($scorePayload);
                } else {
                    AsesmenRiasec::create(array_merge([
                        'siswa_id'   => $siswa->id,
                        'kode_hasil' => '-',
                    ], $scorePayload));
                }
            }

            if (!empty($validated['kecerdasan_scores']) && is_array($validated['kecerdasan_scores'])) {
                $existingMi = $siswa->asesmenMultipleIntelligence()->get();
                $miAliases = [
                    'logis_matematis' => ['logis_matematis', 'logis-matematis', 'logis matematis'],
                    'linguistik'      => ['linguistik', 'verbal-linguistik', 'verbal linguistik'],
                    'spasial'         => ['spasial', 'visual-spasial', 'visual spasial'],
                    'musikal'         => ['musikal'],
                    'kinestetik'      => ['kinestetik'],
                    'interpersonal'   => ['interpersonal'],
                    'intrapersonal'   => ['intrapersonal'],
                    'naturalis'       => ['naturalis'],
                ];
                foreach ($validated['kecerdasan_scores'] as $key => $val) {
                    if ($val === null || $val === '') {
                        continue;
                    }
                    $keyLower = strtolower((string) $key);
                    $candidates = $miAliases[$keyLower] ?? [$keyLower];
                    $matchedRow = $existingMi->first(
                        fn ($m) => in_array(strtolower((string) $m->jenis_kecerdasan), $candidates, true)
                    );
                    if ($matchedRow) {
                        $matchedRow->update([
                            'skor'            => (float) $val,
                            'tanggal_asesmen' => now()->format('Y-m-d'),
                        ]);
                    } else {
                        AsesmenMultipleIntelligence::create([
                            'siswa_id'         => $siswa->id,
                            'jenis_kecerdasan' => (string) $key,
                            'skor'             => (float) $val,
                            'tanggal_asesmen'  => now()->format('Y-m-d'),
                        ]);
                    }
                }
            }

            if ($request->exists('riasec')) {
                $riasecClean = $cleanText($validated['riasec'] ?? null);
                $kodeSimpan  = null;
                if ($riasecClean !== null) {
                    $riasecTokens = preg_split('/[,;\/&|\s\-]+/', strtoupper($riasecClean)) ?: [];
                    $kodeHuruf    = '';
                    foreach ($riasecTokens as $tok) {
                        $tok = trim($tok);
                        if ($tok === '') {
                            continue;
                        }
                        if (isset(self::RIASEC_LABEL[$tok])) {
                            $kodeHuruf .= $tok;
                        } else {
                            $matched = false;
                            foreach (self::RIASEC_LABEL as $h => $lbl) {
                                if (strcasecmp($tok, $lbl) === 0 || (strcasecmp($tok, 'REALISTIK') === 0 && $h === 'R')) {
                                    $kodeHuruf .= $h;
                                    $matched = true;
                                    break;
                                }
                            }
                            if (!$matched && strlen($tok) <= 6 && preg_match('/^[RIASEC]+$/', $tok)) {
                                $kodeHuruf .= $tok;
                            }
                        }
                    }
                    $kodeHuruf  = implode('', array_unique(str_split($kodeHuruf)));
                    $kodeSimpan = $kodeHuruf !== '' ? substr($kodeHuruf, 0, 3) : substr($riasecClean, 0, 10);
                }

                $riasecRecord = $siswa->asesmenRiasec()->latest('id')->first();
                if ($riasecRecord) {
                    $riasecRecord->update(['kode_hasil' => $kodeSimpan ?? '-']);
                } elseif ($kodeSimpan !== null) {
                    AsesmenRiasec::create([
                        'siswa_id'            => $siswa->id,
                        'realistic_score'     => 0,
                        'investigative_score' => 0,
                        'artistic_score'      => 0,
                        'social_score'        => 0,
                        'enterprising_score'  => 0,
                        'conventional_score'  => 0,
                        'kode_hasil'          => $kodeSimpan,
                        'tanggal_asesmen'     => now()->format('Y-m-d'),
                    ]);
                }

                $karakterLatest = $siswa->asesmenKarakteristik()->latest('id')->first();
                if ($karakterLatest) {
                    $karakterLatest->update(['kode_riasec' => $kodeSimpan]);
                } elseif ($kodeSimpan !== null) {
                    AsesmenKarakteristik::create([
                        'siswa_id'        => $siswa->id,
                        'kode_riasec'     => $kodeSimpan,
                        'tanggal_asesmen' => now()->format('Y-m-d'),
                    ]);
                }
            }

            if ($request->exists('kecerdasan_majemuk')) {
                $miClean = $cleanText($validated['kecerdasan_majemuk'] ?? null);
                $karakterLatest = $siswa->asesmenKarakteristik()->latest('id')->first();
                if ($karakterLatest) {
                    $karakterLatest->update(['kecerdasan_majemuk_dominan' => $miClean]);
                } elseif ($miClean !== null) {
                    AsesmenKarakteristik::create([
                        'siswa_id'                   => $siswa->id,
                        'kecerdasan_majemuk_dominan' => $miClean,
                        'tanggal_asesmen'            => now(),
                    ]);
                }
            }

            if ($request->exists('minat_prodi')) {
                $prodiClean = $cleanText($validated['minat_prodi'] ?? null);
                if ($prodiClean !== null) {
                    MinatProdiSiswa::updateOrCreate(
                        ['siswa_id' => $siswa->id, 'prioritas' => 1],
                        ['nama_prodi' => $prodiClean]
                    );
                }
            }

            if (!empty($validated['nilai_rapor_override']) && $request->exists('nilai_rapor') && $validated['nilai_rapor'] !== null) {
                $targetAvg = (float) $validated['nilai_rapor'];
                $existingRapor = $siswa->nilaiRapor()->get();
                if ($existingRapor->isNotEmpty()) {
                    $currentAvg = (float) $existingRapor->avg('nilai_akhir');
                    $delta = $targetAvg - $currentAvg;
                    foreach ($existingRapor as $nr) {
                        $newVal = round(min(100, max(0, (float) $nr->nilai_akhir + $delta)), 1);
                        $nr->update(['nilai_akhir' => $newVal]);
                    }
                } else {
                    $mapelUmum = MataPelajaran::firstOrCreate(
                        ['nama_mapel' => 'Rata-rata Rapor'],
                        ['jenis_mapel' => 'U', 'kelompok' => 'Umum', 'tersedia_sebagai_pilihan' => false]
                    );
                    NilaiRapor::create([
                        'siswa_id'          => $siswa->id,
                        'mata_pelajaran_id' => $mapelUmum->id,
                        'semester'          => 1,
                        'nilai_akhir'       => $targetAvg,
                    ]);
                }
            } elseif (!empty($validated['nilai_rapor_items'])) {
                foreach ($validated['nilai_rapor_items'] as $item) {
                    NilaiRapor::where('siswa_id', $siswa->id)
                        ->where('id', $item['id'])
                        ->update(['nilai_akhir' => $item['nilai']]);
                }
            } elseif ($request->exists('nilai_rapor') && $validated['nilai_rapor'] !== null) {
                $mapelUmum = MataPelajaran::firstOrCreate(
                    ['nama_mapel' => 'Rata-rata Rapor'],
                    ['jenis_mapel' => 'U', 'kelompok' => 'Umum', 'tersedia_sebagai_pilihan' => false]
                );
                NilaiRapor::updateOrCreate(
                    [
                        'siswa_id'          => $siswa->id,
                        'mata_pelajaran_id' => $mapelUmum->id,
                        'semester'          => 1,
                    ],
                    ['nilai_akhir' => $validated['nilai_rapor']]
                );
            }

            if ($request->exists('kondisi_ortu')) {
                $kondisiClean = $cleanText($validated['kondisi_ortu'] ?? null);
                if ($kondisiClean !== null) {
                    $siswa->update(['tinggal_bersama' => $kondisiClean]);
                }
            }

            if (!empty($validated['bansos']) && is_array($validated['bansos'])) {
                $bansosMap = [
                    'pip'      => ['default' => 'PIP', 'keywords' => ['PIP', 'PROGRAM INDONESIA PINTAR']],
                    'pkh'      => ['default' => 'PKH', 'keywords' => ['PKH', 'PROGRAM KELUARGA HARAPAN']],
                    'kis_bpjs' => ['default' => 'KIS / BPJS Kesehatan', 'keywords' => ['KIS', 'BPJS', 'KARTU INDONESIA SEHAT']],
                    'kip'      => ['default' => 'KIP', 'keywords' => ['KIP', 'KARTU INDONESIA PINTAR']],
                ];

                $existingBantuan = $siswa->bantuanSiswa()->with('jenisBantuan')->get();
                foreach ($bansosMap as $key => $meta) {
                    if (!array_key_exists($key, $validated['bansos'])) {
                        continue;
                    }
                    $isAktif = (bool) $validated['bansos'][$key];
                    $matched = $existingBantuan->filter(function ($b) use ($meta) {
                        $nama = strtoupper((string) $b->jenisBantuan?->nama_bantuan);
                        foreach ($meta['keywords'] as $kw) {
                            if (str_contains($nama, $kw)) {
                                return true;
                            }
                        }
                        return false;
                    });

                    if ($matched->isNotEmpty()) {
                        foreach ($matched as $b) {
                            $b->update(['aktif' => $isAktif]);
                        }
                    } elseif ($isAktif) {
                        $jb = JenisBantuan::where(function ($q) use ($meta) {
                            foreach ($meta['keywords'] as $kw) {
                                $q->orWhere('nama_bantuan', 'like', "%{$kw}%");
                            }
                        })->first() ?? JenisBantuan::create(['nama_bantuan' => $meta['default']]);

                        BantuanSiswa::updateOrCreate(
                            ['siswa_id' => $siswa->id, 'jenis_bantuan_id' => $jb->id],
                            ['aktif' => true]
                        );
                    }
                }
            }

            if ($request->exists('prestasi_items')) {
                $items = is_array($validated['prestasi_items'] ?? null) ? $validated['prestasi_items'] : [];
                $keepIds = collect($items)->pluck('id')->filter()->map(fn ($id) => (int) $id)->values()->all();

                $deleteQuery = PrestasiMurid::where('siswa_id', $siswa->id);
                if (!empty($keepIds)) {
                    $deleteQuery->whereNotIn('id', $keepIds);
                }
                $deleteQuery->delete();

                foreach ($items as $item) {
                    $nama = trim((string) $item['nama']);
                    if ($nama === '') {
                        continue;
                    }
                    $tingkat = $cleanText($item['tingkat'] ?? null);
                    $tahun   = $cleanText($item['tahun'] ?? null);

                    if (!empty($item['id'])) {
                        PrestasiMurid::where('siswa_id', $siswa->id)
                            ->where('id', (int) $item['id'])
                            ->update([
                                'nama_kompetisi' => $nama,
                                'tingkat'        => $tingkat,
                                'tahun'          => $tahun,
                            ]);
                    } else {
                        PrestasiMurid::create([
                            'siswa_id'       => $siswa->id,
                            'jenis_prestasi' => 'Prestasi',
                            'nama_kompetisi' => $nama,
                            'tingkat'        => $tingkat,
                            'tahun'          => $tahun,
                        ]);
                    }
                }
            }
        });

        return $this->show($siswa->fresh());
    }

    public function pindahKelas(Request $request, Siswa $siswa): JsonResponse
    {
        $validated = $request->validate([
            'nama_kelas'   => 'required_without:kelas_id|nullable|string|max:50',
            'kelas_id'     => 'required_without:nama_kelas|nullable|integer|exists:kelas,id',
            'tingkat'      => 'nullable|in:X,XI,XII',
            'tahun_ajaran' => 'nullable|string|max:20',
            'keterangan'   => 'nullable|string|max:255',
        ]);

        $riwayatBaru = DB::transaction(function () use ($siswa, $validated) {
            if (!empty($validated['kelas_id'])) {
                $kelasTujuan = Kelas::findOrFail($validated['kelas_id']);
            } else {
                $namaKelas = strtoupper(str_replace(' ', '-', trim($validated['nama_kelas'])));
                $tingkat   = $validated['tingkat'] ?? (
                    str_starts_with($namaKelas, 'XII') ? 'XII' : (str_starts_with($namaKelas, 'XI') ? 'XI' : 'X')
                );
                $tahunAjaran = $validated['tahun_ajaran'] ?? (date('Y') . '/' . ((int) date('Y') + 1));

                $kelasTujuan = Kelas::firstOrCreate(
                    ['nama_kelas' => $namaKelas, 'tingkat' => $tingkat],
                    ['tahun_ajaran' => $tahunAjaran]
                );
            }

            $siswa->riwayatKelas()
                ->whereNull('tanggal_selesai')
                ->where('kelas_id', '!=', $kelasTujuan->id)
                ->update(['tanggal_selesai' => Carbon::today()->format('Y-m-d')]);

            return $siswa->riwayatKelas()->updateOrCreate(
                [
                    'kelas_id'        => $kelasTujuan->id,
                    'tanggal_selesai' => null,
                ],
                [
                    'tanggal_mulai' => Carbon::today()->format('Y-m-d'),
                    'keterangan'    => $validated['keterangan'] ?? 'Pemindahan kelas oleh Admin/BK',
                ]
            );
        });

        $riwayatBaru->load('kelas');

        return response()->json([
            'message'      => "Kelas siswa {$siswa->nama_lengkap} berhasil dipindahkan ke {$riwayatBaru->kelas?->nama_kelas}.",
            'kelas_aktif'  => $riwayatBaru->kelas?->nama_kelas,
            'riwayat_baru' => $riwayatBaru,
        ]);
    }

    public function downloadTemplate(Request $request, string $jenis): StreamedResponse|JsonResponse
    {
        $templates = [
            'biodata' => [
                'filename' => 'template_biodata_murid_b1.xlsx',
                'sheet'    => 'Biodata Murid',
                'headers'  => [
                    'NISN',
                    'NIS',
                    'Nama Lengkap',
                    'Nama Panggilan',
                    'Kelas',
                    'Jenis Kelamin',
                    'Tempat Lahir',
                    'Tanggal Lahir',
                    'Agama',
                    'Golongan Darah',
                    'Alamat Rumah',
                    'Tinggal Bersama',
                    'Anak Ke',
                    'Bahasa Keseharian',
                    'Cita-cita',
                    'Hobi',
                    'Warna Favorit',
                    'Makanan Favorit',
                    'Permainan Online',
                    'Permainan Offline',
                    'Prestasi',
                    'Bantuan Pemerintah',
                    'Nama Ayah Kandung',
                    'Pekerjaan Ayah Kandung',
                    'Gaji Ayah Kandung',
                    'No HP Ayah Kandung',
                    'Alamat Ayah Kandung',
                    'Nama Ibu Kandung',
                    'Pekerjaan Ibu Kandung',
                    'Gaji Ibu Kandung',
                    'No HP Ibu Kandung',
                    'Alamat Ibu Kandung',
                    'Nilai TKA',
                ],
                'sample' => [
                    '0081000001',
                    '24001',
                    'Contoh Nama Siswa',
                    'Contoh',
                    'X-1',
                    'L',
                    'Malang',
                    '2009-05-14',
                    'Islam',
                    'O',
                    'Jl. Veteran No. 8, Malang',
                    'Orang Tua',
                    1,
                    'Bahasa Indonesia, Jawa',
                    'Dokter, Peneliti',
                    'Membaca, Basket',
                    'Ungu',
                    'Nasi Goreng',
                    'Chess Online',
                    'Catur, Badminton',
                    'Juara 1 OSN Matematika Kota 2024',
                    'PIP, KIS / BPJS Kesehatan',
                    'Budi Santoso',
                    'Wiraswasta',
                    4500000,
                    '081234567890',
                    'Jl. Veteran No. 8, Malang',
                    'Siti Aminah',
                    'Guru',
                    3500000,
                    '081298765432',
                    'Jl. Veteran No. 8, Malang',
                    86.5,
                ],
                'text_cols' => ['NISN', 'NIS', 'No HP Ayah Kandung', 'No HP Ibu Kandung'],
                'notes' => [
                    ['Kolom', 'Keterangan & Contoh Pengisian'],
                    ['NISN', 'Wajib diisi. Nomor Induk Siswa Nasional 10 digit (disimpan sebagai teks agar angka 0 di depan tidak hilang).'],
                    ['Nama Lengkap', 'Wajib diisi. Nama lengkap murid sesuai data sekolah.'],
                    ['Kelas', 'Contoh: X-1, XI-2, XII-1.'],
                    ['Jenis Kelamin', 'Isi L (Laki-laki) atau P (Perempuan).'],
                    ['Tanggal Lahir', 'Format YYYY-MM-DD, contoh: 2009-05-14.'],
                    ['Cita-cita / Hobi', 'Pisahkan dengan koma jika lebih dari satu.'],
                    ['Prestasi', 'Contoh: Juara 1 OSN Matematika Kota 2024.'],
                    ['Bantuan Pemerintah', 'Isi jika terdaftar: PIP, PKH, KIS / BPJS Kesehatan, KIP (pisahkan dengan koma). Kosongkan jika tidak ada.'],
                    ['Gaji Ayah/Ibu', 'Isi angka nominal per bulan tanpa titik/huruf, contoh: 4500000.'],
                ],
            ],
            'nilai_rapor' => [
                'filename' => 'template_nilai_rapor_b1.xlsx',
                'sheet'    => 'Nilai Rapor',
                'headers'  => [
                    'NISN',
                    'Nama Lengkap',
                    'Semester',
                    'Nilai Matematika',
                    'Nilai Bahasa Indonesia',
                    'Nilai Bahasa Inggris',
                    'Nilai Fisika',
                    'Nilai Kimia',
                    'Nilai Biologi',
                    'Nilai Ekonomi',
                    'Nilai Geografi',
                    'Nilai Sosiologi',
                    'Nilai Sejarah',
                    'Nilai Informatika',
                    'Nilai Seni Budaya',
                    'Nilai Pendidikan Jasmani',
                    'Nilai Pendidikan Pancasila',
                    'Nilai Pendidikan Agama',
                ],
                'sample' => [
                    '0081000001',
                    'Contoh Nama Siswa',
                    1,
                    88.5,
                    87.0,
                    89.0,
                    85.5,
                    84.0,
                    86.0,
                    85.0,
                    86.5,
                    87.0,
                    88.0,
                    90.0,
                    89.5,
                    88.0,
                    89.0,
                    91.0,
                ],
                'text_cols' => ['NISN'],
                'notes' => [
                    ['Kolom', 'Keterangan & Contoh Pengisian'],
                    ['NISN', 'Wajib diisi. Harus sesuai dengan NISN pada data Biodata Murid.'],
                    ['Nama Lengkap', 'Nama lengkap murid (sebagai pencocokan cadangan).'],
                    ['Semester', 'Angka semester 1 sampai 6 (misal: 1). Bisa membuat beberapa baris per siswa untuk semester berbeda.'],
                    ['Nilai Mapel', 'Nilai angka 0 - 100 (boleh desimal dengan titik, misal 88.5). Kosongkan mapel yang belum diambil di semester tersebut.'],
                ],
            ],
            'asesmen' => [
                'filename' => 'template_asesmen_riasec_mi_b1.xlsx',
                'sheet'    => 'Asesmen RIASEC & MI',
                'headers'  => [
                    'NISN',
                    'NIS',
                    'Nama Lengkap',
                    'Jenis Kelamin',
                    'Agama',
                    'Multiple Intelligence',
                    'RIASEC',
                    'Minat Prodi',
                    'Prodi Pilihan 2',
                ],
                'sample' => [
                    '0081000001',
                    '24001',
                    'Contoh Nama Siswa',
                    'L',
                    'Islam',
                    'Logis-Matematis, Verbal-Linguistik',
                    'Investigative, Artistic, Social',
                    'Kedokteran',
                    'Teknik Informatika',
                ],
                'text_cols' => ['NISN', 'NIS'],
                'notes' => [
                    ['Kolom', 'Keterangan & Contoh Pengisian'],
                    ['NISN / NIS / Nama Lengkap', 'Minimal NISN atau NIS + Nama Lengkap wajib diisi untuk mencocokkan murid.'],
                    ['Multiple Intelligence', 'Isi kecerdasan dominan, misal: Logis-Matematis, Verbal-Linguistik, Visual-Spasial, Kinestetik, Interpersonal, Intrapersonal, Musikal, Naturalis.'],
                    ['RIASEC', 'Isi tipe atau kode 3 huruf, misal: Investigative, Artistic, Social atau IAS.'],
                    ['Minat Prodi / Prodi Pilihan 2', 'Isi program studi pilihan utama dan alternatif siswa.'],
                ],
            ],
        ];

        if (!isset($templates[$jenis])) {
            return response()->json(['message' => 'Jenis template tidak valid.'], 404);
        }

        $tpl = $templates[$jenis];
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle($tpl['sheet']);

        $headers = $tpl['headers'];
        $sample  = $tpl['sample'];
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        foreach ($headers as $idx => $heading) {
            $colLetter = Coordinate::stringFromColumnIndex($idx + 1);
            $sheet->setCellValue("{$colLetter}1", $heading);

            $val = $sample[$idx] ?? '';
            if (in_array($heading, $tpl['text_cols'], true)) {
                $sheet->setCellValueExplicit("{$colLetter}2", (string) $val, DataType::TYPE_STRING);
            } else {
                $sheet->setCellValue("{$colLetter}2", $val);
            }

            $width = max(mb_strlen($heading) + 6, mb_strlen((string) $val) + 5, 14);
            $sheet->getColumnDimension($colLetter)->setWidth(min($width, 36));
        }

        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => [
                'bold'  => true,
                'color' => ['rgb' => 'FFFFFF'],
                'size'  => 11,
            ],
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '5F089E'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'D8B4FE'],
                ],
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
            'fill' => [
                'fillType'   => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FBF0FC'],
            ],
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color'       => ['rgb' => 'E9D5FF'],
                ],
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(22);
        $sheet->freezePane('A2');

        // Sheet 2: Panduan Pengisian
        $guideSheet = $spreadsheet->createSheet();
        $guideSheet->setTitle('Panduan Pengisian');
        foreach ($tpl['notes'] as $rowIdx => $noteRow) {
            $r = $rowIdx + 1;
            $guideSheet->setCellValue("A{$r}", $noteRow[0]);
            $guideSheet->setCellValue("B{$r}", $noteRow[1]);
        }
        $guideSheet->getStyle('A1:B1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '5F089E']],
        ]);
        $guideSheet->getColumnDimension('A')->setWidth(28);
        $guideSheet->getColumnDimension('B')->setWidth(85);
        $guideSheet->getStyle('A1:B' . count($tpl['notes']))->getAlignment()->setWrapText(true);
        $spreadsheet->setActiveSheetIndex(0);

        $tmpPath = tempnam(sys_get_temp_dir(), 'b1tpl_');
        $writer  = new Xlsx($spreadsheet);
        $writer->save($tmpPath);
        $binary = file_get_contents($tmpPath);
        @unlink($tmpPath);

        if ($request->query('format') === 'base64') {
            return response()->json([
                'filename'       => $tpl['filename'],
                'mime'           => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'content_base64' => base64_encode((string) $binary),
            ]);
        }

        return response()->streamDownload(function () use ($binary) {
            if (ob_get_level() > 0) {
                ob_end_clean();
            }
            echo $binary;
        }, $tpl['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
