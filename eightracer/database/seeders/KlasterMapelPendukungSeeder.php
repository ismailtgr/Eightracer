<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Mapping klaster prodi -> mata pelajaran pendukung
 * berdasarkan Kepmendikdasmen Nomor 102/M/2025.
 *
 * Mapel yang dipakai adalah master yang nilainya sudah ada di nilai_rapor:
 * - Matematika Tingkat Lanjut memakai Matematika Umum (nilai alumni ada di sana)
 * - Bahasa Indonesia/Inggris Tingkat Lanjut memakai Bahasa Indonesia/Inggris umum
 * - PJOK memakai Pendidikan Jasmani
 * - Fisika memakai master lama "fisika"
 */
class KlasterMapelPendukungSeeder extends Seeder
{
    public function run(): void
    {
        // nama klaster => [nama mapel di DB => bobot persen]
        $klaster = [
            'Seni' => ['Seni Budaya' => 100],
            'Sejarah' => ['Sejarah' => 100],
            'Linguistik' => ['Bahasa Indonesia' => 50, 'Bahasa Inggris' => 50],
            'Susastra atau Sastra' => ['Bahasa Indonesia' => 100],
            'Filsafat' => ['Sosiologi' => 100],
            'Sosial' => ['Sosiologi' => 100],
            'Ekonomi' => ['Ekonomi' => 50, 'Matematika Umum' => 50],
            'Pertahanan' => ['Pendidikan Pancasila' => 100],
            'Psikologi' => ['Sosiologi' => 50, 'Matematika Umum' => 50],
            'Kimia' => ['Kimia' => 100],
            'Ilmu atau Sains Kebumian' => ['fisika' => 50, 'Matematika Umum' => 50],
            'Ilmu atau Sains Kelautan' => ['Biologi' => 100],
            'Biologi' => ['Biologi' => 100],
            'Biofisika' => ['fisika' => 100],
            'Fisika' => ['fisika' => 100],
            'Astronomi' => ['fisika' => 50, 'Matematika Umum' => 50],
            'Komputer' => ['Matematika Umum' => 100],
            'Logika' => ['Matematika Umum' => 100],
            'Matematika' => ['Matematika Umum' => 100],
            'Ilmu dan Sains Pertanian' => ['Biologi' => 100],
            'Peternakan' => ['Biologi' => 100],
            'Ilmu atau Sains Perikanan' => ['Biologi' => 100],
            'Arsitektur' => ['Matematika Umum' => 50, 'fisika' => 50],
            'Perencanaan Wilayah' => ['Ekonomi' => 50, 'Matematika Umum' => 50],
            'Desain' => ['Seni Budaya' => 50, 'Matematika Umum' => 50],
            'Ilmu atau Sains Akuntansi' => ['Ekonomi' => 100],
            'Ilmu atau Sains Manajemen' => ['Ekonomi' => 100],
            'Logistik' => ['Ekonomi' => 100],
            'Administrasi Bisnis' => ['Ekonomi' => 100],
            'Bisnis' => ['Ekonomi' => 100],
            'Ilmu atau Sains Komunikasi' => ['Sosiologi' => 50, 'Antropologi' => 50],
            'Pendidikan' => ['Bahasa Indonesia' => 100],
            'Teknik atau rekayasa' => ['fisika' => 50, 'Matematika Umum' => 50],
            'Ilmu atau Sains Lingkungan' => ['Biologi' => 100],
            'Kehutanan' => ['Biologi' => 100],
            'Ilmu atau Sains Kedokteran' => ['Biologi' => 50, 'Kimia' => 50],
            'Ilmu atau Sains Kedokteran Gigi' => ['Biologi' => 50, 'Kimia' => 50],
            'Ilmu atau Sains Veteriner' => ['Biologi' => 50, 'Kimia' => 50],
            'Ilmu Farmasi' => ['Biologi' => 50, 'Kimia' => 50],
            'Ilmu atau Sains Gizi' => ['Biologi' => 50, 'Kimia' => 50],
            'Kesehatan Masyarakat' => ['Biologi' => 100],
            'Kebidanan' => ['Biologi' => 100],
            'Keperawatan' => ['Biologi' => 100],
            'Kesehatan' => ['Biologi' => 100],
            'Ilmu atau Sains Informasi' => ['Matematika Umum' => 100],
            'Hukum' => ['Sosiologi' => 50, 'Pendidikan Pancasila' => 50],
            'Ilmu atau Sains Militer' => ['Sosiologi' => 100],
            'Urusan Publik' => ['Sosiologi' => 100],
            'Ilmu atau Sains Keolahragaan' => ['Pendidikan Jasmani' => 50, 'Biologi' => 50],
            'Pariwisata' => ['Ekonomi' => 50, 'Bahasa Inggris' => 50],
            'Transportasi' => ['Matematika Umum' => 100],
            'Bioteknologi' => ['Biologi' => 50, 'Matematika Umum' => 50],
            'Geografi' => ['Geografi' => 50, 'Matematika Umum' => 50],
            'Informatika Medis' => ['Biologi' => 50, 'Matematika Umum' => 50],
            'Konservasi' => ['Biologi' => 100],
            'Teknologi Pangan' => ['Kimia' => 50, 'Biologi' => 50],
            'Sains Data' => ['Matematika Umum' => 100],
            'Sains Perkopian' => ['Biologi' => 100],
            'Studi Humanitas' => ['Antropologi' => 50, 'Sosiologi' => 50],
        ];

        $mapelId = DB::table('mata_pelajaran')->pluck('id', 'nama_mapel');

        foreach ($klaster as $namaKlaster => $mapelBobot) {
            DB::table('klaster_prodi')->updateOrInsert(
                ['nama_klaster' => $namaKlaster],
                ['is_active' => true]
            );

            $klasterId = DB::table('klaster_prodi')
                ->where('nama_klaster', $namaKlaster)
                ->value('id');

            foreach ($mapelBobot as $namaMapel => $bobot) {
                if (!isset($mapelId[$namaMapel])) {
                    continue;
                }

                DB::table('bobot_mapel_klaster')->updateOrInsert(
                    [
                        'klaster_id' => $klasterId,
                        'mata_pelajaran_id' => $mapelId[$namaMapel],
                    ],
                    ['bobot_persentase' => $bobot]
                );
            }
        }
    }
}
