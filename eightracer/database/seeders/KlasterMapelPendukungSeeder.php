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

        $this->petakanProdiKeKlaster();
    }

    /**
     * Petakan program_studi.klaster_id dari nama prodi (aturan kata kunci
     * yang sama dengan script petakan-prodi-ke-klaster.php yang dipakai
     * untuk memetakan 4.726/4.726 prodi di MySQL lokal pada 2026-12-20).
     * Tanpa langkah ini seeder hanya membuat klaster + bobot, klaster_id
     * prodi tetap null, dan rasionalisasi fallback ke rapor umum.
     */
    private function petakanProdiKeKlaster(): void
    {
        // Urutan penting: yang spesifik dulu.
        $aturan = [
            'Sains Data' => ['sains data', 'data science'],
            'Informatika Medis' => ['informatika medis', 'informatika kesehatan'],
            'Komputer' => ['kecerdasan artifisial', 'inovasi digital', 'sistem komputer', 'kecerdasan buatan', 'mekatronika', 'perpustakaan', 'kearsipan', 'broadband', 'informatika', 'ilmu komputer', 'sistem informasi', 'teknologi informasi', 'rekayasa perangkat lunak', 'sains informasi', 'pengelolaan arsip'],
            'Ilmu atau Sains Kedokteran Gigi' => ['kedokteran gigi'],
            'Ilmu atau Sains Veteriner' => ['kedokteran hewan', 'veteriner'],
            'Ilmu atau Sains Kedokteran' => ['kedokteran', 'pendidikan dokter'],
            'Ilmu Farmasi' => ['farmasi'],
            'Ilmu atau Sains Gizi' => ['gizi'],
            'Kesehatan Masyarakat' => ['kesehatan masyarakat'],
            'Kebidanan' => ['kebidanan'],
            'Keperawatan' => ['keperawatan'],
            'Kesehatan' => ['terapi', 'masase', 'higiene', 'pengobat', 'biomedis', 'kesehatan', 'fisioterapi', 'radiologi', 'analis kesehatan', 'rekam medis'],
            'Teknologi Pangan' => ['mutu pangan', 'teknologi pangan', 'teknologi hasil'],
            'Bioteknologi' => ['bioteknologi', 'bioinformatika', 'biokewirausahaan'],
            'Konservasi' => ['konservasi'],
            'Kehutanan' => ['silvikultur', 'budidaya hutan', 'kehutanan', 'pengelolaan hutan', 'hasil hutan'],
            'Ilmu atau Sains Lingkungan' => ['lingkungan', 'lingkungaan'],
            'Ilmu dan Sains Pertanian' => ['smart agriculture', 'agro', 'hortikultura', 'perkebunan', 'tanaman', 'pertanian', 'agribisnis', 'agroteknologi', 'agroekoteknologi', 'ilmu tanah', 'proteksi tanaman', 'budidaya tanaman'],
            'Peternakan' => ['budi daya ternak', 'budidaya ternak', 'biosains hewan', 'peternakan', 'pakan ternak', 'produksi ternak'],
            'Ilmu atau Sains Perikanan' => ['akuatik', 'budi daya perairan', 'sumb.perairan', 'budi daya ikan', 'sumberdaya perairan', 'perikanan', 'akuakultur', 'budidaya perairan', 'budi daya laut', 'penangkapan ikan', 'pembenihan ikan'],
            'Ilmu atau Sains Kelautan' => ['kelautan', 'oseanografi', 'oceanografi', 'bahari', 'nautika', 'pelayaran'],
            'Ilmu atau Sains Kebumian' => ['atmosfir', 'meteorologi', 'geologi', 'geofisika', 'pertambangan', 'perminyakan', 'kebumian'],
            'Astronomi' => ['astronomi'],
            'Arsitektur' => ['arsitektur', 'perumahan', 'pemukiman'],
            'Perencanaan Wilayah' => ['perencanaan wilayah', 'planologi', 'pembangunan wilayah', 'sumber daya lahan', 'tata ruang'],
            'Desain' => ['kosmetik', 'desain', 'tata busana', 'kriya', 'tata rias'],
            'Teknik atau rekayasa' => ['instrumentasi', 'metrologi', 'pembangkit energi', 'manufaktur', 'perkapalan', 'perancangan', 'teknik', 'rekayasa', 'teknologi', 'konstruksi', 'mesin', 'elektronika', 'listrik', 'metalurgi', 'otomotif', 'alat berat', 'sipil'],
            'Transportasi' => ['transportasi', 'perkeretaapian'],
            'Logistik' => ['logistik'],
            'Ilmu atau Sains Akuntansi' => ['fiskal', 'akuntansi', 'akutansi', 'perpajakan'],
            'Ilmu atau Sains Manajemen' => ['manajemen'],
            'Administrasi Bisnis' => ['administrasi bisnis', 'administrasi niaga', 'adm.niaga'],
            'Bisnis' => ['kewirusahaan', 'entrepreneurship', 'enterpreneurship', 'bisnis', 'kewirausahaan', 'perdagangan', 'pemasaran'],
            'Ekonomi' => ['iesp', 'eko.', 'aktuaria', 'ekonomi', 'perbankan', 'keuangan'],
            'Pariwisata' => ['rekreasi', 'tata boga', 'ekowisata', 'meeting', 'pariwisata', 'perhotelan', 'usaha perjalanan', 'perjalanan wisata', 'konvensi'],
            'Ilmu atau Sains Komunikasi' => ['humas', 'komunikasi', 'jurnalistik', 'hubungan masyarakat', 'penyiaran', 'periklanan', 'penerbitan', 'produksi media'],
            'Hukum' => ['hukum'],
            'Urusan Publik' => ['pemerintahan', 'adminstrasi negara', 'adm.negara', 'adm. negara', 'adm negara', 'administrasi perkantoran', 'administrasi rumah sakit', 'administrasi publik', 'administrasi negara', 'kebijakan publik', 'ilmu pemerintahan'],
            'Psikologi' => ['psikologi'],
            'Pendidikan' => ['pendd.', 'p. guru', 'plb', 'pls', 'paud', 'pkn', 'penjaskes', 'bimb &', 'pend.', 'pend ', 'pendidkan', 'bimb.', 'bimbingan', 'penjaskesrek', 'ppkn', 'pendidikan', 'keguruan', 'pgpaud', 'pg paud', 'pgsd', 'bimbingan konseling'],
            'Ilmu atau Sains Keolahragaan' => ['olahraga', 'keolahragaan', 'kepelatihan'],
            'Seni' => ['keris', 'koreografi', 'seni', 'musik', 'tari', 'teater', 'film', 'fotografi', 'animasi'],
            'Sejarah' => ['sejarah', 'arkeologi'],
            'Susastra atau Sastra' => ['sastra'],
            'Linguistik' => ['linguistik', 'bahasa'],
            'Filsafat' => ['filsafat'],
            'Studi Humanitas' => ['antropologi', 'humanitas', 'tradisi lisan'],
            'Sosial' => ['keluarga dan konsumen', 'pembangunan sosial', 'studi pembangunan', 'politik', 'sosiologi', 'kesejahteraan sosial', 'ilmu politik', 'hubungan internasional', 'kriminologi'],
            'Kimia' => ['kimia'],
            'Biologi' => ['biologi', 'laboratorium sains'],
            'Biofisika' => ['biofisika'],
            'Fisika' => ['fisika'],
            'Matematika' => ['matematika', 'statistika', 'statistik'],
            'Geografi' => ['geografi', 'kartografi', 'penginderaan jauh'],
            'Sains Perkopian' => ['kopi'],
        ];

        $klasterId = DB::table('klaster_prodi')->pluck('id', 'nama_klaster');
        $terpetakan = 0;
        $total = 0;

        foreach (DB::table('program_studi')->select('id', 'nama_prodi')->get() as $prodi) {
            $total++;
            $nama = strtolower($prodi->nama_prodi);
            foreach ($aturan as $klaster => $kataKunci) {
                foreach ($kataKunci as $k) {
                    if (str_contains($nama, $k)) {
                        if (isset($klasterId[$klaster])) {
                            DB::table('program_studi')->where('id', $prodi->id)
                                ->update(['klaster_id' => $klasterId[$klaster]]);
                            $terpetakan++;
                        }
                        break 2;
                    }
                }
            }
        }

        $this->command?->info("Prodi terpetakan ke klaster: {$terpetakan} dari {$total}");
    }
}

