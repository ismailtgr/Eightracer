<?php

namespace Database\Seeders;

use App\Models\Administrator;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\MataPelajaran;
use App\Models\NilaiRapor;
use App\Models\Siswa;
use App\Models\User;
use App\Services\RekomendasiMapelService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class B1DemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            $admin = User::updateOrCreate(
                ['email' => 'admin@eightracer.com'],
                [
                    'username' => 'admin@eightracer.com',
                    'full_name' => 'Admin B1',
                    'password' => Hash::make('admin123'),
                    'role' => 'administrator',
                    'email_verified_at' => now(),
                    'is_active' => true,
                ]
            );
            Administrator::updateOrCreate(
                ['user_id' => $admin->id],
                [
                    'nip' => '198001012005011001',
                    'nama_lengkap' => 'Admin B1',
                ]
            );

            $wali = User::updateOrCreate(
                ['email' => 'walikelas@eightracer.com'],
                [
                    'username' => 'walikelas@eightracer.com',
                    'full_name' => 'Wali Kelas B1',
                    'password' => Hash::make('walikelas123'),
                    'role' => 'guru',
                    'email_verified_at' => now(),
                    'is_active' => true,
                ]
            );
            $guru = Guru::updateOrCreate(
                ['user_id' => $wali->id],
                [
                    'nip' => '198505152010012002',
                    'nama_lengkap' => 'Wali Kelas B1',
                    'jabatan' => 'Wali Kelas X-1',
                ]
            );

            $kelasX1 = Kelas::firstOrCreate(
                ['nama_kelas' => 'X-1', 'tahun_ajaran' => '2026/2027'],
                ['tingkat' => 'X', 'wali_kelas_id' => $guru->id]
            );
            if (! $kelasX1->wali_kelas_id) {
                $kelasX1->update(['wali_kelas_id' => $guru->id]);
            }

            $siswa = User::updateOrCreate(
                ['email' => 'siswa@eightracer.com'],
                [
                    'username' => 'siswa@eightracer.com',
                    'full_name' => 'Siswa B1',
                    'password' => Hash::make('siswa123'),
                    'role' => 'siswa',
                    'email_verified_at' => now(),
                    'school_provisioned_at' => now(),
                    'school_provisioned_by' => $admin->id,
                    'is_active' => true,
                ]
            );
            $siswaProfile = Siswa::updateOrCreate(
                ['user_id' => $siswa->id],
                [
                    'nisn' => '0081234567',
                    'nis' => '20260001',
                    'nama_lengkap' => 'Siswa B1',
                    'nama_panggilan' => 'Siswa',
                    'jenis_kelamin' => 'L',
                    'email' => 'siswa@eightracer.com',
                    'asal_smp' => 'SMPN 1 Malang',
                    'tahun_lulus_smp' => '2026',
                    'tempat_lahir' => 'Malang',
                    'tanggal_lahir' => '2010-05-14',
                    'agama' => 'Islam',
                    'golongan_darah' => 'O',
                    'alamat_rumah' => 'Jl. Veteran No. 12, Malang',
                    'tinggal_bersama' => 'Orang Tua',
                    'anak_ke' => 1,
                    'warna_favorit' => 'Ungu',
                    'makanan_favorit' => 'Bakso Malang',
                    'bahasa_keseharian' => 'Bahasa Indonesia & Jawa',
                    'permainan_online' => 'Chess.com',
                    'permainan_offline' => 'Catur',
                    'tanggal_masuk_sekolah' => '2026-07-13',
                    'catatan' => 'Siswa aktif dan memiliki minat kuat pada bidang teknologi dan sains.',
                ]
            );

            DB::table('riwayat_kelas')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'kelas_id' => $kelasX1->id],
                ['tanggal_mulai' => '2026-07-13', 'keterangan' => 'Kelas X-1']
            );

            DB::table('minat_prodi_siswa')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'prioritas' => 1],
                ['nama_prodi' => 'Teknik Informatika', 'perguruan_tinggi' => 'Institut Teknologi Bandung', 'updated_at' => now(), 'created_at' => now()]
            );
            DB::table('minat_prodi_siswa')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'prioritas' => 2],
                ['nama_prodi' => 'Sistem Informasi', 'perguruan_tinggi' => 'Universitas Brawijaya', 'updated_at' => now(), 'created_at' => now()]
            );

            foreach (['Pemrograman', 'Membaca', 'Desain Grafis'] as $namaHobi) {
                $hobiId = DB::table('hobi')->where('nama_hobi', $namaHobi)->value('id')
                    ?? DB::table('hobi')->insertGetId(['nama_hobi' => $namaHobi]);
                DB::table('hobi_siswa')->updateOrInsert(['siswa_id' => $siswaProfile->id, 'hobi_id' => $hobiId], []);
            }

            foreach (['Software Engineer', 'Data Scientist'] as $namaCita) {
                $citaId = DB::table('cita_cita')->where('nama_cita_cita', $namaCita)->value('id')
                    ?? DB::table('cita_cita')->insertGetId(['nama_cita_cita' => $namaCita]);
                DB::table('cita_cita_siswa')->updateOrInsert(['siswa_id' => $siswaProfile->id, 'cita_cita_id' => $citaId], []);
            }

            DB::table('orang_tua')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'jenis_orang_tua' => 'ayah'],
                ['nama' => 'Budi Santoso', 'kondisi' => 'hidup', 'pekerjaan' => 'Karyawan Swasta', 'penghasilan' => 'Rp 5.000.000 - Rp 7.500.000', 'alamat' => 'Jl. Veteran No. 12, Malang', 'kontak_wa' => '081234567890']
            );
            DB::table('orang_tua')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'jenis_orang_tua' => 'ibu'],
                ['nama' => 'Siti Aminah', 'kondisi' => 'hidup', 'pekerjaan' => 'Ibu Rumah Tangga', 'penghasilan' => 'Rp 0', 'alamat' => 'Jl. Veteran No. 12, Malang', 'kontak_wa' => '081234567891']
            );

            DB::table('prestasi_murid')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'nama_kompetisi' => 'Olimpiade Sains Nasional Informatika'],
                ['jenis_prestasi' => 'Akademik', 'tingkat' => 'Kota', 'penyelenggara' => 'Disdik Kota Malang', 'bulan' => 'November', 'tahun' => '2026', 'kategori' => 'Individu', 'deskripsi' => 'Finalis tingkat Kota Malang']
            );

            DB::table('asesmen_riasec')->where('siswa_id', $siswaProfile->id)->delete();
            DB::table('asesmen_multiple_intelligence')->where('siswa_id', $siswaProfile->id)->delete();

            DB::table('asesmen_karakteristik')->updateOrInsert(
                ['siswa_id' => $siswaProfile->id, 'is_current' => 1],
                [
                    'tipe_kepribadian' => 'Analitis & Terstruktur',
                    'kecerdasan_majemuk_dominan' => 'Logis-Matematis,Verbal-Linguistik',
                    'kode_riasec' => 'ICR',
                    'tanggal_asesmen' => now(),
                    'gaya_belajar' => 'Visual-Logis',
                ]
            );

            $mapelNilai = [
                ['nama' => 'Matematika', 'kelompok' => 'Umum', 'pilihan' => false, 'nilai' => 92],
                ['nama' => 'Bahasa Indonesia', 'kelompok' => 'Umum', 'pilihan' => false, 'nilai' => 88],
                ['nama' => 'Bahasa Inggris', 'kelompok' => 'Umum', 'pilihan' => false, 'nilai' => 90],
                ['nama' => 'Fisika', 'kelompok' => 'MIPA', 'pilihan' => true, 'nilai' => 91],
                ['nama' => 'Kimia', 'kelompok' => 'MIPA', 'pilihan' => true, 'nilai' => 87],
                ['nama' => 'Informatika', 'kelompok' => 'Vokasi', 'pilihan' => true, 'nilai' => 95],
                ['nama' => 'Matematika Tingkat Lanjut', 'kelompok' => 'MIPA', 'pilihan' => true, 'nilai' => 93],
                ['nama' => 'Ekonomi', 'kelompok' => 'IPS', 'pilihan' => true, 'nilai' => 84],
            ];
            foreach ($mapelNilai as $m) {
                $mp = MataPelajaran::firstOrCreate(
                    ['nama_mapel' => $m['nama']],
                    ['kelompok' => $m['kelompok'], 'tersedia_sebagai_pilihan' => $m['pilihan']]
                );
                NilaiRapor::updateOrCreate(
                    ['siswa_id' => $siswaProfile->id, 'mata_pelajaran_id' => $mp->id, 'semester' => 1],
                    ['nilai_akhir' => $m['nilai'], 'status_validasi' => 'tervalidasi']
                );
            }

            DB::table('sk_rekomendasi_mapel')->where('siswa_id', $siswaProfile->id)->delete();
            DB::table('rekomendasi_mapel')->where('siswa_id', $siswaProfile->id)->delete();

            app(RekomendasiMapelService::class)->generate($siswaProfile);
        });
    }
}
