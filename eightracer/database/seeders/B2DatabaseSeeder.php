<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use App\Models\User;
use App\Models\Administrator;
use App\Models\Guru;
use App\Models\Siswa;
use App\Models\Kelas;
use App\Models\RiwayatKelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\PrestasiMurid;
use App\Models\RekapPresensi;
use App\Models\CatatanKarakter;
use App\Models\RiwayatOrganisasi;
use App\Models\AsesmenKarakteristik;
use App\Models\KlasterProdi;
use App\Models\RekomendasiProdi;
use App\Models\PerguruanTinggi;
use App\Models\BukuAlumni;
use App\Models\StudyTracer;
use App\Models\PeriodeEligibilitas;

class B2DatabaseSeeder extends Seeder
{
    /**
     * Seeder resmi fitur B2 menggunakan data asli SMAN 8 Kota Malang:
     * - 35 murid aktif Kelas XII TA 2025/2026 (Bryan Axelle Alvaro Mayar + 34 murid SNBP 2025/2026 beserta sertifikat & prestasi asli)
     * - 45 alumni asli TA 2023/2024 & 2024/2025 (SNBP, SNBT, & skor UTBK asli) untuk fitur Benchmark Alumni & Manajemen Alumni B2
     * - Master Perguruan Tinggi, Klaster Prodi, Mata Pelajaran, Kelas XII-1 s/d XII-9, dan Periode Eligibilitas 2025/2026.
     */
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('B2DatabaseSeeder dilewati karena sistem berjalan pada environment produksi.');
            return;
        }

        $dataset = require __DIR__ . '/data/b2_sman8_data.php';

        // 0. Bersihkan data dummy lama B2 agar tidak bercampur dengan data asli SMAN 8 Malang
        $dummyNisns = [
            '0061234567',
            '0054819283', '0057218392', '0051928471', '0053928174', '0058291823', '0059182736',
            '0061284791', '0061284792',
            '0071829001', '0071829002', '0071829003', '0071829004', '0071829005',
            '0071829006', '0071829007', '0071829008', '0071829009', '0071829010',
        ];
        $dummySiswa = Siswa::whereIn('nisn', $dummyNisns)->get();
        $dummyUserIds = $dummySiswa->pluck('user_id')->filter()->values()->all();
        Siswa::whereIn('nisn', $dummyNisns)->delete();
        if (! empty($dummyUserIds)) {
            User::whereIn('id', $dummyUserIds)
                ->whereNotIn('username', ['admin@gmail.com', 'demo@gmail.com'])
                ->delete();
        }
        User::whereIn('username', [
            'siswa_b2_test',
            'alumni_naysilla', 'alumni_dimas', 'alumni_zahra', 'alumni_fajar', 'alumni_kevin', 'alumni_amanda',
        ])->delete();

        // 1. Akun Administrator & Koordinator BK SMAN 8 Malang (dari dokumen resmi sekolah)
        $adminUserAttrs = [
            'password' => Hash::make('admin123'),
            'role' => 'administrator',
            'is_active' => true,
        ];
        if (Schema::hasColumn('users', 'email')) {
            $adminUserAttrs['email'] = 'admin@gmail.com';
            $adminUserAttrs['email_verified_at'] = now();
        }
        if (Schema::hasColumn('users', 'full_name')) {
            $adminUserAttrs['full_name'] = 'Administrator SMAN 8 Malang';
        }
        $adminUser = User::updateOrCreate(
            ['username' => 'admin@gmail.com'],
            $adminUserAttrs
        );
        Administrator::updateOrCreate(
            ['user_id' => $adminUser->id],
            [
                'nip' => '196609121989032010',
                'nama_lengkap' => 'Administrator SMAN 8 Malang',
            ]
        );

        $bkUserAttrs = [
            'password' => Hash::make('password123'),
            'role' => 'guru',
            'is_active' => true,
        ];
        if (Schema::hasColumn('users', 'email')) {
            $bkUserAttrs['email'] = 'bk@sman8malang.sch.id';
            $bkUserAttrs['email_verified_at'] = now();
        }
        if (Schema::hasColumn('users', 'full_name')) {
            $bkUserAttrs['full_name'] = 'Rina Mariana, S.Pd';
        }
        $bkUser = User::updateOrCreate(
            ['username' => 'bk@sman8malang.sch.id'],
            $bkUserAttrs
        );
        $bkAttrs = [
            'nip' => '198412162009032002',
            'nama_lengkap' => 'Rina Mariana, S.Pd',
        ];
        if (Schema::hasColumn('guru', 'jabatan')) {
            $bkAttrs['jabatan'] = 'Koordinator BK';
        }
        Guru::updateOrCreate(['user_id' => $bkUser->id], $bkAttrs);

        // 2. Master Kelas XII-1 s/d XII-9 SMAN 8 Malang TA 2025/2026
        $kelasMap = [];
        for ($i = 1; $i <= 9; $i++) {
            $namaKelas = "XII-{$i}";
            $kelasMap[$namaKelas] = Kelas::firstOrCreate(
                ['nama_kelas' => $namaKelas, 'tahun_ajaran' => '2025/2026'],
                ['tingkat' => 12]
            );
        }

        // 3. Master Mata Pelajaran
        $mapelDefs = [
            ['nama_mapel' => 'Matematika Umum', 'jenis_mapel' => 'U', 'kelompok' => 'Umum', 'pilihan' => false, 'desc' => 'Mata pelajaran wajib matematika'],
            ['nama_mapel' => 'Bahasa Indonesia', 'jenis_mapel' => 'U', 'kelompok' => 'Umum', 'pilihan' => false, 'desc' => 'Mata pelajaran wajib bahasa indonesia'],
            ['nama_mapel' => 'Bahasa Inggris', 'jenis_mapel' => 'U', 'kelompok' => 'Umum', 'pilihan' => false, 'desc' => 'Mata pelajaran wajib bahasa inggris'],
            ['nama_mapel' => 'Informatika', 'jenis_mapel' => 'P', 'kelompok' => 'Pilihan', 'pilihan' => true, 'desc' => 'Mata pelajaran pilihan informatika'],
            ['nama_mapel' => 'Biologi', 'jenis_mapel' => 'P', 'kelompok' => 'Pilihan', 'pilihan' => true, 'desc' => 'Mata pelajaran pilihan biologi'],
            ['nama_mapel' => 'Ekonomi', 'jenis_mapel' => 'P', 'kelompok' => 'Pilihan', 'pilihan' => true, 'desc' => 'Mata pelajaran pilihan ekonomi'],
        ];
        $mapelList = [];
        foreach ($mapelDefs as $m) {
            $mapelList[$m['nama_mapel']] = MataPelajaran::firstOrCreate(
                ['nama_mapel' => $m['nama_mapel']],
                [
                    'jenis_mapel' => $m['jenis_mapel'],
                    'kelompok' => $m['kelompok'],
                    'tersedia_sebagai_pilihan' => $m['pilihan'],
                    'deskripsi' => $m['desc'],
                ]
            );
        }

        // 4. Master Klaster Prodi
        $klasterMap = [];
        foreach ($dataset['klaster_prodi'] as $k) {
            $klasterMap[$k['nama_klaster']] = KlasterProdi::updateOrCreate(
                ['nama_klaster' => $k['nama_klaster']],
                [
                    'kode_riasec_relevan' => $k['kode_riasec_relevan'],
                    'kecerdasan_relevan' => $k['kecerdasan_relevan'],
                    'deskripsi' => $k['deskripsi'],
                ]
            );
        }

        // 5. Master Perguruan Tinggi Asli
        $ptMap = [];
        foreach ($dataset['perguruan_tinggi'] as $pt) {
            $ptMap[$pt['nama_pt']] = PerguruanTinggi::firstOrCreate(
                ['nama_pt' => $pt['nama_pt']],
                [
                    'nama_singkat' => $pt['nama_singkat'],
                    'jenis_pt' => $pt['jenis_pt'],
                    'kota' => $pt['kota'],
                    'provinsi' => $pt['provinsi'],
                    'akreditasi' => $pt['akreditasi'],
                ]
            );
        }

        // 6. Buku Alumni Asli SMAN 8 Malang (2023/2024 & 2024/2025)
        $buku2024 = BukuAlumni::updateOrCreate(
            ['tahun_lulusan' => '2023/2024'],
            [
                'judul_buku' => 'Rekam Jejak Penerimaan PTN/PTS SMAN 8 Malang TA 2023/2024',
                'is_published' => true,
                'tanggal_rilis' => '2024-07-15',
            ]
        );
        $buku2025 = BukuAlumni::updateOrCreate(
            ['tahun_lulusan' => '2024/2025'],
            [
                'judul_buku' => 'Rekam Jejak Penerimaan PTN/PTS SMAN 8 Malang TA 2024/2025',
                'is_published' => true,
                'tanggal_rilis' => '2025-10-25',
            ]
        );

        // 7. Seed 35 Murid Aktif Kelas XII SMAN 8 Malang TA 2025/2026
        $bobotTingkatMap = [
            'internasional' => 100.0,
            'nasional' => 90.0,
            'provinsi' => 80.0,
            'kota' => 70.0,
            'kabupaten' => 70.0,
            'sekolah' => 60.0,
        ];

        $hasBulan = Schema::hasColumn('prestasi_murid', 'bulan');
        $hasKategori = Schema::hasColumn('prestasi_murid', 'kategori');
        $hasDeskripsi = Schema::hasColumn('prestasi_murid', 'deskripsi');

        foreach ($dataset['siswa_aktif_2025_2026'] as $row) {
            $username = $row['username'] ?? $row['nisn'];
            $email = $row['email'] ?? ($row['nisn'] . '@sman8malang.sch.id');

            $userAttrs = [
                'password' => Hash::make('password123'),
                'role' => 'siswa',
                'is_active' => true,
            ];
            if (Schema::hasColumn('users', 'email')) {
                $userAttrs['email'] = $email;
                $userAttrs['email_verified_at'] = now();
            }
            if (Schema::hasColumn('users', 'full_name')) {
                $userAttrs['full_name'] = $row['nama'];
            }
            $user = User::updateOrCreate(['username' => $username], $userAttrs);

            $siswaAttrs = [
                'user_id' => $user->id,
                'nis' => $row['nis'],
                'nama_lengkap' => $row['nama'],
                'nama_panggilan' => $row['panggilan'],
                'jenis_kelamin' => $row['jk'],
                'tempat_lahir' => 'Malang',
                'tanggal_lahir' => '2008-05-15',
                'agama' => 'Islam',
                'alamat_rumah' => 'Jl. Veteran 37, Kota Malang, Jawa Timur',
                'tinggal_bersama' => 'Orang Tua',
                'bahasa_keseharian' => 'Indonesia',
                'nilai_tka' => $row['tka'],
                'catatan' => $row['catatan'],
            ];
            if (Schema::hasColumn('siswa', 'email')) {
                $siswaAttrs['email'] = $email;
            }
            $siswa = Siswa::updateOrCreate(['nisn' => $row['nisn']], $siswaAttrs);

            // Sinkronisasi kelas XII TA 2025/2026
            $kelas = $kelasMap[$row['kelas']] ?? $kelasMap['XII-1'];
            RiwayatKelas::updateOrCreate(
                ['siswa_id' => $siswa->id, 'kelas_id' => $kelas->id],
                [
                    'tanggal_mulai' => '2025-07-14',
                    'keterangan' => 'Siswa aktif Kelas ' . $row['kelas'] . ' SMAN 8 Malang TA 2025/2026',
                ]
            );

            // Nilai rapor semester 1-5 selaras dengan urutan peringkat PDSS resmi SMAN 8 Malang
            $pdssRank = (int) $row['pdss_rank'];
            $baseRapor = max(83.5, round(94.8 - (($pdssRank - 1) * 0.088), 2));
            $mapelUtama = [
                $mapelList['Matematika Umum']->id,
                $mapelList['Bahasa Indonesia']->id,
                $mapelList['Bahasa Inggris']->id,
            ];
            for ($sem = 1; $sem <= 5; $sem++) {
                $semOffset = ($sem - 3) * 0.45;
                foreach ($mapelUtama as $idx => $mapelId) {
                    $nilai = min(98.5, max(78.0, round($baseRapor + $semOffset + ($idx === 0 ? 0.4 : ($idx === 2 ? -0.2 : 0.0)), 2)));
                    NilaiRapor::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'mata_pelajaran_id' => $mapelId,
                            'semester' => $sem,
                        ],
                        ['nilai_akhir' => $nilai]
                    );
                }
            }

            // Rekap Presensi & Catatan Karakter Semester 5
            $hadirPersen = max(92.0, round(99.2 - (($pdssRank % 10) * 0.5), 1));
            $alpa = $pdssRank > 75 ? 1 : 0;
            $sakit = $pdssRank % 3;
            $izin = $pdssRank % 2;
            $hadir = max(95, 110 - $alpa - $sakit - $izin);

            RekapPresensi::updateOrCreate(
                ['siswa_id' => $siswa->id, 'semester' => 5],
                [
                    'jumlah_hadir' => $hadir,
                    'jumlah_sakit' => $sakit,
                    'jumlah_izin' => $izin,
                    'jumlah_alpa' => $alpa,
                    'persentase_kehadiran' => $hadirPersen,
                ]
            );

            $poinKarakter = max(86, min(98, 97 - (int) floor($pdssRank / 15)));
            CatatanKarakter::updateOrCreate(
                ['siswa_id' => $siswa->id, 'semester' => 5, 'jenis_catatan' => 'Kedisiplinan & Sikap'],
                [
                    'poin_disiplin' => $poinKarakter,
                    'deskripsi' => 'Sikap dan kedisiplinan siswa sangat baik selama mengikuti pembelajaran di SMAN 8 Malang.',
                    'tanggal_pencatatan' => '2025-12-10',
                ]
            );

            // Prestasi Asli dari Excel SMAN 8 Malang (status 'diverifikasi' agar terhitung engine eligibilitas)
            if (! empty($row['prestasi'])) {
                foreach ($row['prestasi'] as $p) {
                    $tingkatKey = strtolower(trim($p['tingkat']));
                    $prestasiAttrs = [
                        'jenis_prestasi' => $p['jenis'],
                        'tingkat' => $p['tingkat'],
                        'peringkat' => $p['peringkat'],
                        'penyelenggara' => $p['penyelenggara'] ?? 'SMAN 8 Malang',
                        'tahun' => $p['tahun'] ?? 2025,
                        'status_verifikasi' => 'diverifikasi',
                        'bobot_persentase' => $bobotTingkatMap[$tingkatKey] ?? 70.0,
                    ];
                    if ($hasBulan) {
                        $prestasiAttrs['bulan'] = 'Mei';
                    }
                    if ($hasKategori) {
                        $prestasiAttrs['kategori'] = $p['jenis'];
                    }
                    if ($hasDeskripsi) {
                        $prestasiAttrs['deskripsi'] = $p['deskripsi'] ?? null;
                    }
                    PrestasiMurid::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'nama_kompetisi' => $p['nama'],
                        ],
                        $prestasiAttrs
                    );
                }
            }

            // Riwayat Organisasi Asli (OSIS / MPK / Paskibraka / Ekskul)
            if (! empty($row['organisasi'])) {
                foreach ($row['organisasi'] as $org) {
                    RiwayatOrganisasi::updateOrCreate(
                        [
                            'siswa_id' => $siswa->id,
                            'nama_organisasi' => $org['nama'],
                        ],
                        [
                            'jenis_organisasi' => $org['jenis'],
                            'jabatan' => $org['jabatan'],
                            'bobot_jabatan' => $org['bobot'],
                            'periode_jabatan' => $org['periode'],
                        ]
                    );
                }
            }

            // Asesmen Karakteristik & Rekomendasi Prodi
            AsesmenKarakteristik::updateOrCreate(
                ['siswa_id' => $siswa->id],
                [
                    'tipe_kepribadian' => null,
                    'kode_riasec' => $row['riasec'],
                    'kecerdasan_majemuk_dominan' => $row['kecerdasan'],
                    'tanggal_asesmen' => '2025-11-15',
                ]
            );

            $klaster = $klasterMap[$row['klaster']] ?? reset($klasterMap);
            RekomendasiProdi::updateOrCreate(
                [
                    'siswa_id' => $siswa->id,
                    'klaster_id' => $klaster->id,
                    'semester' => 5,
                ],
                [
                    'study_tracer_id' => null,
                    'nilai_rata_siswa' => $baseRapor,
                    'persentase_kesesuaian' => min(96.0, round(86.0 + max(0, (120 - $pdssRank) * 0.08), 2)),
                    'alasan_rekomendasi' => 'Selaras dengan capaian akademik, minat RIASEC (' . $row['riasec'] . '), dan rekam jejak alumni SMAN 8 Malang.',
                    'tanggal_rekomendasi' => '2025-12-10',
                ]
            );
        }

        // 8. Seed 45 Alumni Asli SMAN 8 Malang (TA 2023/2024 & 2024/2025) untuk Benchmark Alumni & Manajemen Alumni
        foreach ($dataset['alumni_asli'] as $al) {
            $siswaAlumniAttrs = [
                'user_id' => null,
                'nama_lengkap' => $al['nama'],
                'nama_panggilan' => explode(' ', trim($al['nama']))[0],
                'jenis_kelamin' => $al['jk'],
                'tempat_lahir' => 'Malang',
                'alamat_rumah' => 'Kota Malang, Jawa Timur',
                'catatan' => 'Alumni SMAN 8 Malang lulusan ' . $al['tahun_lulus'] . ' — Diterima ' . $al['jalur'] . ' ' . $al['prodi'] . ' ' . $al['pt'],
            ];
            if (Schema::hasColumn('siswa', 'tahun_lulus')) {
                $siswaAlumniAttrs['tahun_lulus'] = $al['tahun_lulus'];
            }
            $siswaAlumni = Siswa::updateOrCreate(['nisn' => $al['nisn']], $siswaAlumniAttrs);

            $pt = $ptMap[$al['pt']] ?? PerguruanTinggi::firstOrCreate(['nama_pt' => $al['pt']]);
            $buku = $al['tahun_lulus'] === 2024 ? $buku2024 : $buku2025;

            StudyTracer::updateOrCreate(
                [
                    'siswa_id' => $siswaAlumni->id,
                    'perguruan_tinggi_id' => $pt->id,
                    'program_studi' => $al['prodi'],
                ],
                [
                    'buku_alumni_id' => $buku->id,
                    'strata_pendidikan' => $al['strata'],
                    'jalur_masuk' => $al['jalur'],
                    'pilihan_ke' => $al['pil'],
                    'status_penerimaan' => 'diterima',
                    'nilai_rapor_pendaftaran' => $al['rapor'],
                    'skor_utbk' => $al['utbk'],
                    'kontak_wa_terbaru' => $al['wa'],
                    'is_pelamar_kipk' => $al['kipk'],
                    'izinkan_tampil_di_buku' => true,
                    'tanggal_pengisian' => $al['tahun_lulus'] === 2024 ? '2024-07-15' : '2025-08-10',
                ]
            );
        }

        // 9. Seed Nilai Rapor Asli Semester 1-5 (Sheet BHS, IPS, MIPA TA 2023/2024)
        $raporData = require __DIR__ . '/data/b2_sman8_rapor_2024.php';
        foreach ($raporData['subject_names'] as $kode => $meta) {
            $mapelList[$kode] = MataPelajaran::firstOrCreate(
                ['nama_mapel' => $meta[0]],
                [
                    'jenis_mapel' => $meta[1],
                    'kelompok' => $meta[2],
                    'tersedia_sebagai_pilihan' => $meta[3],
                    'deskripsi' => 'Mata pelajaran resmi kurikulum SMAN 8 Malang (' . $kode . ')',
                ]
            );
        }

        $alumniByName = [];
        foreach (StudyTracer::with('siswa')->get() as $st) {
            if ($st->siswa) {
                $key = strtolower(preg_replace('/\s+/', ' ', trim($st->siswa->nama_lengkap)));
                $alumniByName[$key] = $st;
            }
        }

        $raporSiswaMap = [];
        foreach (['BHS', 'IPS', 'MIPA'] as $jurusan) {
            $cols = $raporData['subjects'][$jurusan];
            foreach ($raporData[$jurusan] as [$kelasNama, $nisn, $nis, $nama, $sem, $scores]) {
                if (! isset($raporSiswaMap[$nisn])) {
                    $namaNorm = strtolower(preg_replace('/\s+/', ' ', trim($nama)));
                    // Jika nama cocok dengan alumni TA 2023/2024, pakai record siswa tersebut agar NISN/NIS/rapor menyatu
                    if (isset($alumniByName[$namaNorm]) && $alumniByName[$namaNorm]->siswa) {
                        $siswaRapor = $alumniByName[$namaNorm]->siswa;
                        $updateCols = ['nis' => $nis];
                        if (! Siswa::where('nisn', $nisn)->where('id', '!=', $siswaRapor->id)->exists()) {
                            $updateCols['nisn'] = $nisn;
                        }
                        $siswaRapor->update($updateCols);
                    } else {
                        $siswaRaporAttrs = [
                            'user_id' => null,
                            'nis' => $nis,
                            'nama_lengkap' => $nama,
                            'nama_panggilan' => explode(' ', trim($nama))[0],
                            'tempat_lahir' => 'Malang',
                            'alamat_rumah' => 'Kota Malang, Jawa Timur',
                            'catatan' => 'Lulusan SMAN 8 Malang TA 2023/2024 (Kelas ' . $kelasNama . ') — Data Nilai Rapor Asli Semester 1-5',
                        ];
                        if (Schema::hasColumn('siswa', 'tahun_lulus')) {
                            $siswaRaporAttrs['tahun_lulus'] = 2024;
                        }
                        $siswaRapor = Siswa::updateOrCreate(['nisn' => $nisn], $siswaRaporAttrs);
                    }
                    $raporSiswaMap[$nisn] = ['siswa' => $siswaRapor, 'scores' => [], 'nama_norm' => $namaNorm];
                }

                $siswaObj = $raporSiswaMap[$nisn]['siswa'];
                foreach ($cols as $idx => $kodeMapel) {
                    $nilai = $scores[$idx] ?? null;
                    if ($nilai === null) {
                        continue;
                    }
                    $mapelObj = $mapelList[$kodeMapel];
                    NilaiRapor::updateOrCreate(
                        [
                            'siswa_id' => $siswaObj->id,
                            'mata_pelajaran_id' => $mapelObj->id,
                            'semester' => (int) $sem,
                        ],
                        ['nilai_akhir' => (float) $nilai]
                    );
                    $raporSiswaMap[$nisn]['scores'][] = (float) $nilai;
                }
            }
        }

        // Sinkronkan nilai_rapor_pendaftaran alumni yang cocok dengan rata-rata rapor asli Semester 1-5
        foreach ($raporSiswaMap as $entry) {
            if (! empty($entry['scores']) && isset($alumniByName[$entry['nama_norm']])) {
                $avgRapor = round(array_sum($entry['scores']) / count($entry['scores']), 2);
                $alumniByName[$entry['nama_norm']]->update(['nilai_rapor_pendaftaran' => $avgRapor]);
            }
        }

        // 10. Periode Eligibilitas Aktif TA 2025/2026
        PeriodeEligibilitas::updateOrCreate(
            ['tahun_ajaran' => '2025/2026'],
            [
                'kuota_siswa' => 14, // 40% dari 35 murid aktif Kelas XII pada dataset
                'is_active' => true,
            ]
        );
    }
}
