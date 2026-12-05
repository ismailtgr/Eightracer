<?php

namespace Database\Seeders;

use App\Models\Administrator;
use App\Models\Guru;
use App\Models\Kelas;
use App\Models\RiwayatKelas;
use App\Models\Siswa;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Master Mata Pelajaran (Wajib & Pilihan Fase F)
        $this->call(MataPelajaranSeeder::class);

        // 1. Akun Administrator
        $userAdmin = User::updateOrCreate(
            ['username' => 'admin'],
            [
                'password' => Hash::make('password123'),
                'role'     => 'administrator',
            ]
        );

        Administrator::updateOrCreate(
            ['user_id' => $userAdmin->id],
            [
                'nama_lengkap' => 'Administrator Eightracer',
                'nip'          => '198001012005011001',
            ]
        );

        // 2. Akun Wali Kelas (Drs. H. Subagyo)
        $userWali = User::updateOrCreate(
            ['username' => 'walikelas'],
            [
                'password' => Hash::make('password123'),
                'role'     => 'guru',
            ]
        );

        $guruWali = Guru::updateOrCreate(
            ['user_id' => $userWali->id],
            [
                'nama_lengkap' => 'Drs. H. Subagyo',
                'nip'          => '196804151994031002',
                'jabatan'      => 'Wali Kelas X-3',
            ]
        );

        $kelas = Kelas::updateOrCreate(
            ['nama_kelas' => 'X-3'],
            [
                'tingkat'       => 'X',
                'tahun_ajaran'  => '2026/2027',
                'wali_kelas_id' => $guruWali->id,
            ]
        );

        // 3. Akun Siswa (Login menggunakan NISN)
        $nisnSiswa = '0071234567';
        $userSiswa = User::updateOrCreate(
            ['username' => $nisnSiswa],
            [
                'password' => Hash::make('password123'),
                'role'     => 'siswa',
            ]
        );

        $siswa = Siswa::updateOrCreate(
            ['nisn' => $nisnSiswa],
            [
                'user_id'       => $userSiswa->id,
                'nis'           => '242510001',
                'nama_lengkap'  => 'Ahmad Fauzi',
                'nama_panggilan'=> 'Fauzi',
                'jenis_kelamin' => 'L',
                'tempat_lahir'  => 'Jakarta',
                'tanggal_lahir' => '2008-05-14',
                'agama'         => 'Islam',
                'alamat_rumah'  => 'Jl. Pendidikan No. 8, Jakarta',
            ]
        );

        RiwayatKelas::updateOrCreate(
            [
                'siswa_id' => $siswa->id,
                'kelas_id' => $kelas->id,
            ],
            [
                'tanggal_mulai' => '2026-07-15',
                'keterangan'    => 'Siswa Baru Kelas X-3',
            ]
        );
    }
}
