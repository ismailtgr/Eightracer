<?php

namespace App\Services;

use App\Models\AsesmenKarakteristik;
use App\Models\AsesmenMultipleIntelligence;
use App\Models\AsesmenRiasec;
use App\Models\MataPelajaran;
use App\Models\MinatProdiSiswa;
use App\Models\NilaiRapor;
use App\Models\PilihanMapelSiswa;
use App\Models\RekomendasiMapel;
use App\Models\Siswa;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RekomendasiMapelService
{
    private ?Collection $cachedMapelPilihan = null;

    public const BOBOT_PRODI  = 0.35;
    public const BOBOT_NILAI  = 0.35;
    public const BOBOT_RIASEC = 0.15;
    public const BOBOT_MI     = 0.15;

    private const RIASEC_KODE_KE_DIMENSI = [
        'R' => 'realistic',
        'I' => 'investigative',
        'A' => 'artistic',
        'S' => 'social',
        'E' => 'enterprising',
        'C' => 'conventional',
    ];

    private const RIASEC_ALIAS = [
        'r'            => 'realistic',
        'realistic'    => 'realistic',
        'realistik'    => 'realistic',
        'i'            => 'investigative',
        'investigative'=> 'investigative',
        'investigatif' => 'investigative',
        'a'            => 'artistic',
        'artistic'     => 'artistic',
        'artistik'     => 'artistic',
        's'            => 'social',
        'social'       => 'social',
        'sosial'       => 'social',
        'e'            => 'enterprising',
        'enterprising' => 'enterprising',
        'c'            => 'conventional',
        'conventional' => 'conventional',
        'konvensional' => 'conventional',
    ];

    private const MI_ALIAS = [
        'logis_matematis' => [
            'logis matematis', 'logis-matematis', 'logis_matematis',
            'logical mathematical', 'logical-mathematical', 'matematis logis',
            'logika matematika', 'numerik', 'matematis', 'logis', 'logical', 'math',
        ],
        'spasial' => [
            'spasial', 'visual spasial', 'visual-spasial', 'visual_spasial',
            'visual spatial', 'visual-spatial', 'spatial', 'ruang', 'visual',
        ],
        'linguistik' => [
            'linguistik', 'verbal linguistik', 'verbal-linguistik', 'verbal_linguistik',
            'verbal linguistic', 'verbal-linguistic', 'linguistic', 'bahasa', 'verbal',
        ],
        'musikal' => [
            'musikal', 'musical', 'musik', 'irama',
        ],
        'kinestetik' => [
            'kinestetik', 'bodily kinesthetic', 'bodily-kinesthetic',
            'kinesthetic', 'jasmani', 'fisik', 'gerak', 'olahraga',
        ],
        'intrapersonal' => [
            'intrapersonal', 'intra personal', 'diri',
        ],
        'interpersonal' => [
            'interpersonal', 'inter personal', 'sosial',
        ],
        'naturalis' => [
            'naturalis', 'naturalist', 'naturalistic', 'alam', 'lingkungan',
        ],
    ];

    private const LABEL_MI_DISPLAY = [
        'logis_matematis' => 'Logis-Matematis',
        'spasial'         => 'Spasial',
        'linguistik'      => 'Linguistik',
        'musikal'         => 'Musikal',
        'kinestetik'      => 'Kinestetik',
        'interpersonal'   => 'Interpersonal',
        'intrapersonal'   => 'Intrapersonal',
        'naturalis'       => 'Naturalis',
    ];

    private const MAPEL_PRASYARAT_FASE_E = [
        'matematika tingkat lanjut'       => 'Matematika',
        'matematika dasar'                => 'Matematika',
        'pjok'                            => 'Pendidikan Jasmani',
        'bahasa inggris tingkat lanjut'   => 'Bahasa Inggris',
        'bahasa indonesia tingkat lanjut' => 'Bahasa Indonesia',
    ];

    public const DAFTAR_RESMI_MAPEL_PILIHAN = [
        'Matematika Tingkat Lanjut',
        'Fisika',
        'Informatika',
        'Bahasa Jepang',
        'Biologi',
        'Kimia',
        'Bahasa Inggris Tingkat Lanjut',
        'Ekonomi',
        'Sosiologi',
        'Geografi',
        'Bahasa Indonesia Tingkat Lanjut',
        'Antropologi',
        'PJOK',
        'Matematika Dasar',
        'Seni Budaya',
    ];

    private const KURIKULUM_PRODI = [
        // === RUMPUN ILMU: HUMANIORA (1 - 5) ===
        [
            'no'                      => 1,
            'kelompok_prodi'          => 'Seni',
            'rumpun_ilmu'             => 'Humaniora',
            'keywords'                => ['seni', 'musik', 'tari', 'teater', 'karawitan', 'pedalangan', 'kriyah', 'seni rupa', 'film', 'televisi'],
            'mapel_kurikulum_resmi'   => 'Seni Budaya',
            'mapel_pilihan_utama'     => ['Seni Budaya', 'Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Sosiologi', 'Bahasa Jepang', 'Antropologi'],
        ],
        [
            'no'                      => 2,
            'kelompok_prodi'          => 'Sejarah',
            'rumpun_ilmu'             => 'Humaniora',
            'keywords'                => ['sejarah', 'arkeologi', 'museologi'],
            'mapel_kurikulum_resmi'   => 'Sejarah',
            'mapel_pilihan_utama'     => ['Sosiologi', 'Bahasa Indonesia Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Antropologi', 'Geografi', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 3,
            'kelompok_prodi'          => 'Linguistik',
            'rumpun_ilmu'             => 'Humaniora',
            'keywords'                => ['linguistik', 'ilmu bahasa', 'penerjemahan'],
            'mapel_kurikulum_resmi'   => 'Bahasa Indonesia dan/atau Bahasa Inggris',
            'mapel_pilihan_utama'     => ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Bahasa Jepang', 'Sosiologi'],
        ],
        [
            'no'                      => 4,
            'kelompok_prodi'          => 'Susastra atau Sastra',
            'rumpun_ilmu'             => 'Humaniora',
            'keywords'                => ['sastra', 'susastra', 'sastra indonesia', 'sastra inggris', 'sastra jepang', 'bahasa dan kebudayaan', 'bahasa jepang', 'bahasa asing'],
            'mapel_kurikulum_resmi'   => 'Bahasa Indonesia dan/atau Bahasa Asing yang Relevan',
            'mapel_pilihan_utama'     => ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut', 'Bahasa Jepang'],
            'mapel_pilihan_pendukung' => ['Sosiologi'],
        ],
        [
            'no'                      => 5,
            'kelompok_prodi'          => 'Filsafat',
            'rumpun_ilmu'             => 'Humaniora',
            'keywords'                => ['filsafat'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut', 'Ekonomi'],
        ],

        // === RUMPUN ILMU: ILMU SOSIAL (6 - 9) ===
        [
            'no'                      => 6,
            'kelompok_prodi'          => 'Sosial',
            'rumpun_ilmu'             => 'Ilmu Sosial',
            'keywords'                => ['sosiologi', 'antropologi', 'kesejahteraan sosial', 'hubungan internasional', 'ilmu politik', 'politik', 'pembangunan sosial', 'kriminologi', 'sosial'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi', 'Antropologi'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Ekonomi', 'Bahasa Indonesia Tingkat Lanjut', 'Geografi'],
        ],
        [
            'no'                      => 7,
            'kelompok_prodi'          => 'Ekonomi',
            'rumpun_ilmu'             => 'Ilmu Sosial',
            'keywords'                => ['ekonomi', 'ekonomi pembangunan', 'ekonomi islam', 'ekonomi syariah', 'ilmu ekonomi'],
            'mapel_kurikulum_resmi'   => 'Ekonomi dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Ekonomi', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Matematika Dasar', 'Sosiologi', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 8,
            'kelompok_prodi'          => 'Pertahanan',
            'rumpun_ilmu'             => 'Ilmu Sosial',
            'keywords'                => ['pertahanan', 'studi pertahanan', 'keamanan nasional'],
            'mapel_kurikulum_resmi'   => 'Pendidikan Pancasila',
            'mapel_pilihan_utama'     => ['Sosiologi', 'Geografi'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Ekonomi'],
        ],
        [
            'no'                      => 9,
            'kelompok_prodi'          => 'Psikologi',
            'rumpun_ilmu'             => 'Ilmu Sosial',
            'keywords'                => ['psikologi'],
            'mapel_kurikulum_resmi'   => 'Sosiologi dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Sosiologi', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Biologi', 'Bahasa Inggris Tingkat Lanjut'],
        ],

        [
            'no'                      => 10,
            'kelompok_prodi'          => 'Kimia',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['kimia', 'sains kimia'],
            'mapel_kurikulum_resmi'   => 'Kimia',
            'mapel_pilihan_utama'     => ['Kimia'],
            'mapel_pilihan_pendukung' => ['Biologi', 'Fisika', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 11,
            'kelompok_prodi'          => 'Ilmu atau Sains Kebumian',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['kebumian', 'geofisika', 'geologi', 'meteorologi', 'oseanografi', 'klimatologi'],
            'mapel_kurikulum_resmi'   => 'Fisika dan/atau Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Fisika', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Geografi', 'Kimia'],
        ],
        [
            'no'                      => 12,
            'kelompok_prodi'          => 'Ilmu atau Sains Kelautan',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['kelautan', 'ilmu kelautan', 'sains kelautan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Geografi', 'Fisika'],
        ],
        [
            'no'                      => 13,
            'kelompok_prodi'          => 'Biologi',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['biologi', 'mikrobiologi'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Matematika Tingkat Lanjut', 'Fisika'],
        ],
        [
            'no'                      => 14,
            'kelompok_prodi'          => 'Biofisika',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['biofisika'],
            'mapel_kurikulum_resmi'   => 'Fisika',
            'mapel_pilihan_utama'     => ['Fisika'],
            'mapel_pilihan_pendukung' => ['Biologi', 'Matematika Tingkat Lanjut', 'Kimia'],
        ],
        [
            'no'                      => 15,
            'kelompok_prodi'          => 'Fisika',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['fisika', 'instrumentasi', 'nuklir'],
            'mapel_kurikulum_resmi'   => 'Fisika',
            'mapel_pilihan_utama'     => ['Fisika'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Kimia', 'Informatika'],
        ],
        [
            'no'                      => 16,
            'kelompok_prodi'          => 'Astronomi',
            'rumpun_ilmu'             => 'Ilmu Alam',
            'keywords'                => ['astronomi', 'astrofisika'],
            'mapel_kurikulum_resmi'   => 'Fisika dan/atau Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Fisika', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Informatika', 'Kimia'],
        ],

        // === RUMPUN ILMU: ILMU FORMAL (17 - 19) ===
        [
            'no'                      => 17,
            'kelompok_prodi'          => 'Komputer',
            'rumpun_ilmu'             => 'Ilmu Formal',
            'keywords'                => ['komputer', 'informatika', 'teknik informatika', 'ilmu komputer', 'sistem informasi', 'teknologi informasi', 'rekayasa perangkat lunak', 'rpl', 'keamanan siber', 'cyber', 'kecerdasan buatan', 'ai', 'multimedia'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut', 'Informatika'],
            'mapel_pilihan_pendukung' => ['Fisika', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 18,
            'kelompok_prodi'          => 'Logika',
            'rumpun_ilmu'             => 'Ilmu Formal',
            'keywords'                => ['logika'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Informatika', 'Sosiologi', 'Fisika'],
        ],
        [
            'no'                      => 19,
            'kelompok_prodi'          => 'Matematika',
            'rumpun_ilmu'             => 'Ilmu Formal',
            'keywords'                => ['matematika', 'statistika', 'aktuaria'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Informatika', 'Fisika', 'Ekonomi'],
        ],

        // === RUMPUN ILMU: ILMU TERAPAN (20 - 59) ===
        [
            'no'                      => 20,
            'kelompok_prodi'          => 'Ilmu dan Sains Pertanian',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['pertanian', 'agroteknologi', 'agribisnis', 'agronomi', 'ilmu tanah', 'proteksi tanaman', 'hortikultura', 'penyuluhan pertanian'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Ekonomi', 'Geografi'],
        ],
        [
            'no'                      => 21,
            'kelompok_prodi'          => 'Peternakan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['peternakan', 'nutrisi ternak'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Ekonomi', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 22,
            'kelompok_prodi'          => 'Ilmu atau Sains Perikanan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['perikanan', 'akuakultur', 'budidaya perairan', 'manajemen sumberdaya perairan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Geografi', 'Ekonomi'],
        ],
        [
            'no'                      => 23,
            'kelompok_prodi'          => 'Arsitektur',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['arsitektur', 'arsitektur lanskap'],
            'mapel_kurikulum_resmi'   => 'Matematika dan/atau Fisika',
            'mapel_pilihan_utama'     => ['Fisika', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Informatika', 'Geografi'],
        ],
        [
            'no'                      => 24,
            'kelompok_prodi'          => 'Perencanaan Wilayah',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['perencanaan wilayah', 'pwk', 'planologi', 'perencanaan wilayah dan kota'],
            'mapel_kurikulum_resmi'   => 'Ekonomi dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Ekonomi', 'Matematika Tingkat Lanjut', 'Geografi'],
            'mapel_pilihan_pendukung' => ['Sosiologi'],
        ],
        [
            'no'                      => 25,
            'kelompok_prodi'          => 'Desain',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['desain', 'dkv', 'desain komunikasi visual', 'desain interior', 'desain produk', 'animasi'],
            'mapel_kurikulum_resmi'   => 'Seni Budaya dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Seni Budaya', 'Matematika Tingkat Lanjut', 'Informatika'],
            'mapel_pilihan_pendukung' => ['Matematika Dasar', 'Bahasa Inggris Tingkat Lanjut', 'Ekonomi'],
        ],
        [
            'no'                      => 26,
            'kelompok_prodi'          => 'Ilmu atau Sains Akuntansi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['akuntansi', 'perpajakan', 'audit'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Matematika Dasar', 'Matematika Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut', 'Sosiologi'],
        ],
        [
            'no'                      => 27,
            'kelompok_prodi'          => 'Ilmu atau Sains Manajemen',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['manajemen', 'manajemen keuangan', 'manajemen pemasaran', 'perbankan', 'keuangan'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut', 'Sosiologi'],
        ],
        [
            'no'                      => 28,
            'kelompok_prodi'          => 'Logistik',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['logistik', 'manajemen logistik', 'rantai pasok', 'supply chain'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Geografi', 'Informatika'],
        ],
        [
            'no'                      => 29,
            'kelompok_prodi'          => 'Administrasi Bisnis',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['administrasi bisnis', 'administrasi niaga', 'administrasi perkantoran', 'kesekretariatan'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Sosiologi', 'Bahasa Inggris Tingkat Lanjut', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 30,
            'kelompok_prodi'          => 'Bisnis',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['bisnis', 'bisnis digital', 'kewirausahaan', 'bisnis internasional', 'perdagangan internasional'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Informatika', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 31,
            'kelompok_prodi'          => 'Ilmu atau Sains Komunikasi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['komunikasi', 'ilmu komunikasi', 'jurnalistik', 'hubungan masyarakat', 'humas', 'public relations', 'penyiaran', 'broadcasting', 'media'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut', 'Ekonomi'],
        ],
        [
            'no'                      => 32,
            'kelompok_prodi'          => 'Pendidikan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['pendidikan', 'pgsd', 'pgpaud', 'bimbingan konseling', 'keguruan', 'teknologi pendidikan'],
            'mapel_kurikulum_resmi'   => 'Paling banyak 1 mata pelajaran pendukung yang relevan dengan program studi kependidikannya',
            'mapel_pilihan_utama'     => ['Sosiologi', 'Bahasa Indonesia Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Biologi', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 33,
            'kelompok_prodi'          => 'Teknik atau Rekayasa',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['teknik', 'rekayasa', 'teknik mesin', 'teknik sipil', 'teknik elektro', 'teknik industri', 'teknik kimia', 'teknik lingkungan', 'teknik perkapalan', 'teknik dirgantara', 'teknik otomotif', 'teknik geodesi', 'teknik pertambangan', 'teknik perminyakan', 'teknik material', 'metalurgi', 'teknik biomedis', 'mekatronika', 'robotika'],
            'mapel_kurikulum_resmi'   => 'Fisika dan Matematika Tingkat Lanjut; atau Kimia dan Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Fisika', 'Matematika Tingkat Lanjut', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Informatika'],
        ],
        [
            'no'                      => 34,
            'kelompok_prodi'          => 'Ilmu atau Sains Lingkungan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['ilmu lingkungan', 'sains lingkungan', 'manajemen lingkungan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Geografi', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 35,
            'kelompok_prodi'          => 'Kehutanan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kehutanan', 'manajemen hutan', 'silvikultur', 'teknologi hasil hutan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Geografi', 'Ekonomi'],
        ],
        [
            'no'                      => 36,
            'kelompok_prodi'          => 'Ilmu atau Sains Kedokteran',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kedokteran', 'pendidikan dokter', 'dokter', 'sains kedokteran', 'ilmu kedokteran'],
            'mapel_kurikulum_resmi'   => 'Biologi dan Kimia',
            'mapel_pilihan_utama'     => ['Biologi', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Fisika', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 37,
            'kelompok_prodi'          => 'Ilmu atau Sains Kedokteran Gigi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kedokteran gigi', 'pendidikan dokter gigi', 'dokter gigi'],
            'mapel_kurikulum_resmi'   => 'Biologi dan Kimia',
            'mapel_pilihan_utama'     => ['Biologi', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Fisika', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 38,
            'kelompok_prodi'          => 'Ilmu atau Sains Veteriner',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['veteriner', 'kedokteran hewan', 'dokter hewan'],
            'mapel_kurikulum_resmi'   => 'Biologi dan Kimia',
            'mapel_pilihan_utama'     => ['Biologi', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Fisika', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 39,
            'kelompok_prodi'          => 'Ilmu Farmasi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['farmasi', 'apoteker', 'sains farmasi', 'farmasi klinik'],
            'mapel_kurikulum_resmi'   => 'Biologi dan Kimia',
            'mapel_pilihan_utama'     => ['Biologi', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Fisika', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 40,
            'kelompok_prodi'          => 'Ilmu atau Sains Gizi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['gizi', 'ilmu gizi', 'nutrisi', 'dietetika'],
            'mapel_kurikulum_resmi'   => 'Biologi dan Kimia',
            'mapel_pilihan_utama'     => ['Biologi', 'Kimia'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 41,
            'kelompok_prodi'          => 'Kesehatan Masyarakat',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kesehatan masyarakat', 'kesmas', 'epidemiologi', 'keselamatan dan kesehatan kerja', 'k3', 'kesehatan lingkungan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Sosiologi', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 42,
            'kelompok_prodi'          => 'Kebidanan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kebidanan', 'bidan'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Sosiologi', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 43,
            'kelompok_prodi'          => 'Keperawatan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['keperawatan', 'perawat', 'ners'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Sosiologi', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 44,
            'kelompok_prodi'          => 'Kesehatan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['kesehatan', 'fisioterapi', 'analis kesehatan', 'teknologi laboratorium medis', 'radiologi', 'rekam medis', 'okupasi terapi', 'akupunktur'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Fisika', 'Matematika Tingkat Lanjut'],
        ],
        [
            'no'                      => 45,
            'kelompok_prodi'          => 'Ilmu atau Sains Informasi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['sains informasi', 'ilmu informasi', 'perpustakaan', 'kearsipan'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut', 'Informatika'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Sosiologi'],
        ],
        [
            'no'                      => 46,
            'kelompok_prodi'          => 'Hukum',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['hukum', 'ilmu hukum', 'hukum tata negara', 'hukum bisnis', 'syariah'],
            'mapel_kurikulum_resmi'   => 'Sosiologi dan/atau Pendidikan Pancasila',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Ekonomi', 'Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut'],
        ],
        [
            'no'                      => 47,
            'kelompok_prodi'          => 'Ilmu atau Sains Militer',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['militer', 'sains militer', 'akademi militer', 'akmil', 'akpol', 'kepolisian'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Fisika', 'Matematika Tingkat Lanjut', 'Geografi'],
        ],
        [
            'no'                      => 48,
            'kelompok_prodi'          => 'Urusan Publik',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['urusan publik', 'administrasi publik', 'administrasi negara', 'kebijakan publik', 'ilmu pemerintahan', 'pemerintahan', 'manajemen publik'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Ekonomi', 'Bahasa Indonesia Tingkat Lanjut', 'Geografi'],
        ],
        [
            'no'                      => 49,
            'kelompok_prodi'          => 'Ilmu atau Sains Keolahragaan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['keolahragaan', 'ilmu keolahragaan', 'olahraga', 'kepelatihan olahraga', 'pendidikan jasmani'],
            'mapel_kurikulum_resmi'   => 'PJOK dan/atau Biologi',
            'mapel_pilihan_utama'     => ['PJOK', 'Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Sosiologi', 'Fisika'],
        ],
        [
            'no'                      => 50,
            'kelompok_prodi'          => 'Pariwisata',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['pariwisata', 'perhotelan', 'destinasi pariwisata', 'perjalanan wisata', 'hospitality'],
            'mapel_kurikulum_resmi'   => 'Ekonomi',
            'mapel_pilihan_utama'     => ['Ekonomi'],
            'mapel_pilihan_pendukung' => ['Bahasa Inggris Tingkat Lanjut', 'Bahasa Jepang', 'Geografi', 'Sosiologi'],
        ],
        [
            'no'                      => 51,
            'kelompok_prodi'          => 'Transportasi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['transportasi', 'manajemen transportasi', 'perkeretaapian', 'pelayaran', 'penerbangan'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Fisika', 'Geografi', 'Ekonomi'],
        ],
        [
            'no'                      => 52,
            'kelompok_prodi'          => 'Bioteknologi, Biokewirausahaan, Bioinformatika',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['bioteknologi', 'biokewirausahaan', 'bioinformatika', 'rekayasa hayati'],
            'mapel_kurikulum_resmi'   => 'Biologi dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Biologi', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Informatika'],
        ],
        [
            'no'                      => 53,
            'kelompok_prodi'          => 'Geografi, Geografi Lingkungan, Sains Informasi Geografi',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['geografi', 'geografi lingkungan', 'sains informasi geografi', 'sig', 'kartografi', 'penginderaan jauh'],
            'mapel_kurikulum_resmi'   => 'Geografi dan/atau Matematika',
            'mapel_pilihan_utama'     => ['Geografi', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Fisika', 'Informatika', 'Sosiologi'],
        ],
        [
            'no'                      => 54,
            'kelompok_prodi'          => 'Informatika Medis atau Informatika Kesehatan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['informatika medis', 'informatika kesehatan', 'rekam medis dan informasi kesehatan'],
            'mapel_kurikulum_resmi'   => 'Biologi dan/atau Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Biologi', 'Matematika Tingkat Lanjut'],
            'mapel_pilihan_pendukung' => ['Informatika', 'Kimia'],
        ],
        [
            'no'                      => 55,
            'kelompok_prodi'          => 'Konservasi Biologi, Konservasi Hewan Liar, Konservasi Hutan, Konservasi Sumber Daya Alam',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['konservasi', 'konservasi biologi', 'konservasi hutan', 'konservasi sumber daya alam'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Geografi'],
        ],
        [
            'no'                      => 56,
            'kelompok_prodi'          => 'Teknologi Pangan, Teknologi Hasil Pertanian/Peternakan/Perikanan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['teknologi pangan', 'teknologi hasil pertanian', 'teknologi hasil perikanan', 'teknologi hasil peternakan', 'teknologi industri pertanian', 'pangan'],
            'mapel_kurikulum_resmi'   => 'Kimia dan Biologi',
            'mapel_pilihan_utama'     => ['Kimia', 'Biologi'],
            'mapel_pilihan_pendukung' => ['Matematika Tingkat Lanjut', 'Fisika'],
        ],
        [
            'no'                      => 57,
            'kelompok_prodi'          => 'Sains Data',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['sains data', 'data science'],
            'mapel_kurikulum_resmi'   => 'Matematika Tingkat Lanjut',
            'mapel_pilihan_utama'     => ['Matematika Tingkat Lanjut', 'Informatika'],
            'mapel_pilihan_pendukung' => ['Fisika', 'Ekonomi'],
        ],
        [
            'no'                      => 58,
            'kelompok_prodi'          => 'Sains Perkopian',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['perkopian', 'sains perkopian', 'kopi'],
            'mapel_kurikulum_resmi'   => 'Biologi',
            'mapel_pilihan_utama'     => ['Biologi'],
            'mapel_pilihan_pendukung' => ['Kimia', 'Ekonomi'],
        ],
        [
            'no'                      => 59,
            'kelompok_prodi'          => 'Studi Humanitas',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'keywords'                => ['humanitas', 'studi humanitas', 'humaniora'],
            'mapel_kurikulum_resmi'   => 'Sosiologi',
            'mapel_pilihan_utama'     => ['Sosiologi'],
            'mapel_pilihan_pendukung' => ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Inggris Tingkat Lanjut'],
        ],
    ];

    private const RIASEC_MAPEL = [
        'Matematika Tingkat Lanjut'       => ['investigative', 'conventional'],
        'Matematika'                      => ['investigative', 'realistic'],
        'Fisika'                          => ['investigative', 'realistic'],
        'Kimia'                           => ['investigative', 'realistic'],
        'Biologi'                         => ['investigative', 'social'],
        'Informatika'                     => ['investigative', 'realistic'],
        'Bahasa Jepang'                   => ['artistic', 'social'],
        'Bahasa Inggris Tingkat Lanjut'   => ['artistic', 'social', 'enterprising'],
        'Bahasa Indonesia Tingkat Lanjut' => ['artistic', 'social'],
        'Ekonomi'                         => ['enterprising', 'conventional'],
        'Sosiologi'                       => ['social', 'enterprising'],
        'Geografi'                        => ['investigative', 'realistic'],
        'Antropologi'                     => ['investigative', 'social'],
        'PJOK'                            => ['realistic', 'social'],
        'Matematika Dasar'                => ['conventional', 'investigative'],
        'Seni Budaya'                     => ['artistic', 'social'],
    ];

    private const MI_MAPEL = [
        'Matematika Tingkat Lanjut'       => ['logis_matematis'],
        'Matematika'                      => ['logis_matematis'],
        'Fisika'                          => ['logis_matematis', 'spasial'],
        'Kimia'                           => ['logis_matematis', 'naturalis'],
        'Biologi'                         => ['naturalis', 'logis_matematis'],
        'Informatika'                     => ['logis_matematis', 'spasial'],
        'Bahasa Jepang'                   => ['linguistik', 'interpersonal'],
        'Bahasa Inggris Tingkat Lanjut'   => ['linguistik', 'interpersonal'],
        'Bahasa Indonesia Tingkat Lanjut' => ['linguistik', 'intrapersonal'],
        'Ekonomi'                         => ['logis_matematis', 'interpersonal'],
        'Sosiologi'                       => ['interpersonal', 'linguistik'],
        'Geografi'                        => ['spasial', 'naturalis'],
        'Antropologi'                     => ['interpersonal', 'linguistik'],
        'PJOK'                            => ['kinestetik', 'interpersonal'],
        'Matematika Dasar'                => ['logis_matematis'],
        'Seni Budaya'                     => ['spasial', 'musikal'],
    ];

    public const AKTIVITAS_MAPEL = [
        'Matematika Tingkat Lanjut'       => 'latihan penyelesaian soal pembuktian kalkulus, eksplorasi pemodelan aljabar matriks, dan pendalaman soal analitis terstruktur',
        'Fisika'                          => 'latihan analisis soal mekanika-kelistrikan, simulasi eksperimen virtual, dan pendalaman penurunan rumus fisis',
        'Informatika'                     => 'latihan implementasi kode pemrograman mandiri dan eksplorasi modul praktikum di lab komputer',
        'Bahasa Jepang'                   => 'latihan penulisan aksara Hiragana-Katakana-Kanji, hafalan kosakata harian, dan praktik percakapan (Kaiwa)',
        'Biologi'                         => 'review peta konsep sistem organ dan genetika, telaah jurnal bioteknologi, serta pembuatan ringkasan visual',
        'Kimia'                           => 'latihan perhitungan stoikiometri dan termokimia, analisis persamaan reaksi, serta persiapan modul praktikum laboratorium',
        'Bahasa Inggris Tingkat Lanjut'   => 'latihan academic writing, critical reading artikel ilmiah internasional, dan praktik public speaking/debat',
        'Ekonomi'                         => 'latihan studi kasus ekonomi makro-mikro, penyusunan siklus laporan akuntansi, dan analisis berita finansial',
        'Sosiologi'                       => 'telaah studi kasus fenomena sosial, penyusunan instrumen riset sosiologi, dan latihan penulisan esai kritis',
        'Geografi'                        => 'latihan pengolahan peta pada perangkat Sistem Informasi Geografis (SIG), analisis citra penginderaan jauh, dan studi kewilayahan',
        'Bahasa Indonesia Tingkat Lanjut' => 'latihan penulisan karya tulis ilmiah, penyuntingan naskah esai, dan telaah apresiasi sastra Nusantara',
        'Antropologi'                     => 'telaah studi etnografi masyarakat, observasi keragaman budaya lokal, dan penyusunan catatan lapangan kualitatif',
        'PJOK'                            => 'latihan kebugaran jasmani terukur, pendalaman teknik dasar olahraga, dan evaluasi prinsip kesehatan olahraga',
        'Matematika Dasar'                => 'latihan soal aljabar terapan, aritmetika sosial, dan pemecahan masalah statistika kontekstual secara bertahap',
        'Seni Budaya'                     => 'eksplorasi karya seni rupa/pertunjukan, latihan teknik komposisi estetika, dan apresiasi seni Nusantara',
    ];

    public const DESKRIPSI_MAPEL_PILIHAN = [
        'Matematika Tingkat Lanjut'       => 'Fokus pembelajaran mencakup analisis kalkulus lanjut, pemodelan aljabar linear, serta penalaran deduktif untuk pemecahan masalah sains dan rekayasa.',
        'Fisika'                          => 'Fokus pembelajaran mencakup pemahaman prinsip mekanika, termodinamika, elektromagnetisme, dan fisika modern melalui pendekatan eksperimental dan matematis.',
        'Informatika'                     => 'Fokus pembelajaran mencakup penguasaan komputasi tingkat lanjut dan pemecahan masalah secara terstruktur. Didukung oleh fondasi logika matematika dan literasi digital.',
        'Bahasa Jepang'                   => 'Fokus pembelajaran mencakup penguasaan huruf Hiragana, Katakana, Kanji dasar, tata bahasa komunikasi, serta pemahaman budaya dan etos kerja masyarakat Jepang.',
        'Biologi'                         => 'Fokus pembelajaran mencakup eksplorasi sistem kehidupan tingkat molekuler, seluler, genetika, fisiologi organisme, hingga bioteknologi modern dan kesehatan.',
        'Kimia'                           => 'Fokus pembelajaran mencakup analisis struktur materi, termokimia, kesetimbangan reaksi, kimia organik, serta keterampilan praktikum analisis laboratorium.',
        'Bahasa Inggris Tingkat Lanjut'   => 'Fokus pembelajaran mencakup penguasaan komunikasi akademik internasional, penulisan esai ilmiah, analisis teks kritis, dan kecakapan debat global.',
        'Ekonomi'                         => 'Fokus pembelajaran mencakup mekanisme pasar makro-mikro, siklus akuntansi keuangan, kewirausahaan strategis, serta analisis kebijakan ekonomi dan bisnis.',
        'Sosiologi'                       => 'Fokus pembelajaran mencakup kajian struktur sosial, dinamika kelompok, resolusi konflik, perubahan sosial di era digital, dan metodologi riset sosial.',
        'Geografi'                        => 'Fokus pembelajaran mencakup analisis spasial kewilayahan, pemetaan Sistem Informasi Geografis (SIG), penginderaan jauh, serta mitigasi bencana dan lingkungan.',
        'Bahasa Indonesia Tingkat Lanjut' => 'Fokus pembelajaran mencakup kemahiran literasi tingkat tinggi, penulisan karya tulis ilmiah, retorika publik, serta apresiasi dan kritik sastra Indonesia.',
        'Antropologi'                     => 'Fokus pembelajaran mencakup kajian kebudayaan manusia, etnografi, keragaman sosial-budaya, serta dinamika perubahan masyarakat lokal dan global.',
        'PJOK'                            => 'Fokus pembelajaran mencakup pengembangan kebugaran jasmani, teknik olahraga prestasi, fisiologi gerak, serta manajemen kesehatan dan gaya hidup aktif.',
        'Matematika Dasar'                => 'Fokus pembelajaran mencakup penguatan konsep aljabar terapan, aritmetika sosial, statistika dasar, serta pemecahan masalah numerik kontekstual.',
        'Seni Budaya'                     => 'Fokus pembelajaran mencakup apresiasi dan penciptaan karya seni rupa, musik, tari, maupun teater berbasis kearifan lokal dan ekspresi kreatif modern.',
    ];

    public const TOPIK_UTAMA_MAPEL_PILIHAN = [
        'Matematika Tingkat Lanjut'       => ['Kalkulus & Limit', 'Aljabar Matriks', 'Geometri Analitik', 'Statistika Inferensial'],
        'Fisika'                          => ['Mekanika Klasik', 'Listrik & Magnet', 'Termodinamika', 'Fisika Modern'],
        'Informatika'                     => ['Algoritma Lanjut', 'RPL', 'Sistem Basis Data', 'Jaringan Komputer'],
        'Bahasa Jepang'                   => ['Hiragana & Katakana', 'Kanji Dasar', 'Tata Bahasa (Bunpou)', 'Percakapan (Kaiwa)'],
        'Biologi'                         => ['Biologi Sel & Molekuler', 'Genetika & Hereditas', 'Fisiologi Organ', 'Bioteknologi'],
        'Kimia'                           => ['Stoikiometri Reaksi', 'Termokimia', 'Kesetimbangan Kimia', 'Kimia Organik'],
        'Bahasa Inggris Tingkat Lanjut'   => ['Academic Writing', 'Critical Reading', 'Public Speaking & Debate', 'Literature Analysis'],
        'Ekonomi'                         => ['Ekonomi Mikro & Makro', 'Akuntansi Perusahaan', 'Manajemen Keuangan', 'Kebijakan Fiskal & Moneter'],
        'Sosiologi'                       => ['Struktur & Stratifikasi', 'Perubahan Sosial', 'Resolusi Konflik', 'Riset Sosial'],
        'Geografi'                        => ['Sistem Informasi Geografis', 'Penginderaan Jauh', 'Dinamika Geosfer', 'Tata Ruang Wilayah'],
        'Bahasa Indonesia Tingkat Lanjut' => ['Penulisan Karya Ilmiah', 'Kajian Sastra Nusantara', 'Jurnalistik & Esai', 'Retorika & Penyuntingan'],
        'Antropologi'                     => ['Etnografi & Kebudayaan', 'Keragaman Sosial-Budaya', 'Sistem Kepercayaan & Adat', 'Perubahan Budaya Global'],
        'PJOK'                            => ['Kebugaran Jasmani', 'Fisiologi & Anatomi Gerak', 'Teknik Olahraga Prestasi', 'Kesehatan & Gizi Olahraga'],
        'Matematika Dasar'                => ['Aljabar Terapan', 'Statistika & Peluang Dasar', 'Aritmetika Sosial', 'Pemodelan Numerik Dasar'],
        'Seni Budaya'                     => ['Seni Rupa & Desain', 'Apresiasi Seni Musik', 'Seni Tari & Pertunjukan', 'Karya Kreatif Nusantara'],
    ];

    private const PETA_PROFESI_KE_KELOMPOK = [
        'dokter gigi'      => 37,
        'dokter hewan'     => 38,
        'dokter'           => 36,
        'spesialis'        => 36,
        'bedah'            => 36,
        'apoteker'         => 39,
        'farmasi'          => 39,
        'perawat'          => 43,
        'ners'             => 43,
        'bidan'            => 42,
        'gizi'             => 40,
        'nutrisionis'      => 40,
        'fisioterapis'     => 44,
        'radiolog'         => 44,
        'tenaga medis'     => 36,
        'kesehatan'        => 44,
        // Komputer & Teknologi
        'programmer'       => 17,
        'developer'        => 17,
        'software'         => 17,
        'game'             => 17,
        'gamer'            => 17,
        'coding'           => 17,
        'hacker'           => 17,
        'cyber'            => 17,
        'data scientist'   => 57,
        'data analyst'     => 57,
        'it'               => 17,
        // Teknik & Arsitektur
        'arsitek'          => 23,
        'insinyur'         => 33,
        'engineer'         => 33,
        'teknisi'          => 33,
        'pertambangan'     => 33,
        'perminyakan'      => 33,
        'pertamina'        => 33,
        'freeport'         => 33,
        'pilot'            => 51,
        'penerbang'        => 51,
        'masinis'          => 51,
        'nahkoda'          => 51,
        'pelaut'           => 51,
        // Bisnis, Ekonomi, & Manajemen
        'pengusaha'        => 30,
        'wirausaha'        => 30,
        'wiraswasta'       => 30,
        'pebisnis'         => 30,
        'entrepreneur'     => 30,
        'ceo'              => 27,
        'direktur'         => 27,
        'manajer'          => 27,
        'ekonom'           => 7,
        'bankir'           => 27,
        'pegawai bank'     => 27,
        'akuntan'          => 26,
        'auditor'          => 26,
        'pajak'            => 26,
        'bea cukai'        => 26,
        'bumn'             => 27,
        'investor'         => 7,
        'trader'           => 7,
        // Hukum, Sosial, Politik, & Pertahanan
        'hakim'            => 46,
        'jaksa'            => 46,
        'pengacara'        => 46,
        'advokat'          => 46,
        'notaris'          => 46,
        'polisi'           => 47,
        'polri'            => 47,
        'akpol'            => 47,
        'tni'              => 47,
        'tentara'          => 47,
        'akmil'            => 47,
        'militer'          => 47,
        'pramugari'        => 50,
        'pramugara'        => 50,
        'diplomat'         => 6,
        'duta besar'       => 6,
        'menteri'          => 48,
        'presiden'         => 48,
        'gubernur'         => 48,
        'bupati'           => 48,
        'walikota'         => 48,
        'politisi'         => 6,
        'pns'              => 48,
        'asn'              => 48,
        // Psikologi, Pendidikan, Komunikasi, Seni, Bahasa, Olahraga
        'psikolog'         => 9,
        'psikiater'        => 36,
        'konselor'         => 9,
        'guru'             => 32,
        'dosen'            => 32,
        'pendidik'         => 32,
        'wartawan'         => 31,
        'jurnalis'         => 31,
        'presenter'        => 31,
        'content creator'  => 31,
        'youtuber'         => 31,
        'influencer'       => 31,
        'desainer'         => 25,
        'animator'         => 25,
        'ilustrator'       => 25,
        'fotografer'       => 1,
        'videografer'      => 1,
        'sutradara'        => 1,
        'aktor'            => 1,
        'aktris'           => 1,
        'artis'            => 1,
        'musisi'           => 1,
        'penyanyi'         => 1,
        'pelukis'          => 1,
        'seniman'          => 1,
        'penulis'          => 4,
        'novelis'          => 4,
        'sastrawan'        => 4,
        'penerjemah'       => 3,
        'translator'       => 3,
        'jepang'           => 4,
        'atlet'            => 49,
        'olahraga'         => 49,
        'pemain bola'      => 49,
        'sepak bola'       => 49,
        'basket'           => 49,
        'voli'             => 49,
        'bulu tangkis'     => 49,
        'badminton'        => 49,
        'renang'           => 49,
        'chef'             => 56,
        'koki'             => 56,
        'kuliner'          => 56,
        'ilmuwan'          => 15,
        'peneliti'         => 13,
        'astronom'         => 16,
    ];

    public function ambilMinatAtauCitaCita(Siswa $siswa): Collection
    {
        $minatProdi = $siswa->relationLoaded('minatProdi')
            ? $siswa->minatProdi->sortBy('prioritas')->values()
            : MinatProdiSiswa::where('siswa_id', $siswa->id)->orderBy('prioritas')->get();

        if ($minatProdi->isNotEmpty()) {
            return $minatProdi;
        }

        $virtual = collect();
        $citaList = $siswa->relationLoaded('citaCita')
            ? $siswa->citaCita
            : $siswa->citaCita()->get();

        foreach ($citaList as $idx => $cita) {
            $namaCita = trim((string) ($cita->nama_cita_cita ?? ''));
            if ($namaCita !== '' && $namaCita !== '-') {
                $virtual->push((object) [
                    'prioritas'        => $virtual->count() + 1,
                    'nama_prodi'       => $namaCita,
                    'perguruan_tinggi' => null,
                ]);
            }
        }

        if ($virtual->count() < 2) {
            $hobiList = $siswa->relationLoaded('hobi')
                ? $siswa->hobi
                : $siswa->hobi()->get();

            foreach ($hobiList as $hobi) {
                $namaHobi = trim((string) ($hobi->nama_hobi ?? ''));
                if ($namaHobi !== '' && $namaHobi !== '-' && $virtual->count() < 2) {
                    $virtual->push((object) [
                        'prioritas'        => $virtual->count() + 1,
                        'nama_prodi'       => $namaHobi,
                        'perguruan_tinggi' => null,
                    ]);
                }
            }
        }

        return $virtual;
    }

    /**
     * Memecah teks minat prodi (mis. "Teknik Informatika (UB), Sistem Informasi (ITS)")
     * menjadi daftar pasangan [prioritas, nama_prodi, perguruan_tinggi] yang bersih.
     */
    private function ekstrakDaftarMinatProdi(Collection $minatProdi): array
    {
        $daftar = [];
        $urutan = 1;

        foreach ($minatProdi as $mp) {
            $rawNama = trim((string) ($mp->nama_prodi ?? ''));
            if ($rawNama === '' || $rawNama === '-') {
                continue;
            }

            $ptBawaan = isset($mp->perguruan_tinggi) && trim((string) $mp->perguruan_tinggi) !== ''
                ? trim((string) $mp->perguruan_tinggi)
                : null;
            $prioritasAwal = isset($mp->prioritas) && (int) $mp->prioritas > 0
                ? (int) $mp->prioritas
                : $urutan;

            // Pisahkan hanya tanda pemisah di luar tanda kurung agar "(UB, ITS)" tidak terpotong
            $bagianList = preg_split('/[,;\n]+(?![^(]*\))/', $rawNama) ?: [$rawNama];
            $dipisahBanyak = count(array_filter(array_map('trim', $bagianList))) > 1;

            foreach ($bagianList as $bagian) {
                $teks = trim($bagian);
                if ($teks === '' || $teks === '-') {
                    continue;
                }

                [$namaProdiBersih, $ptTerekstrak] = $this->pisahkanProdiDanPerguruanTinggi($teks);
                if ($namaProdiBersih === '') {
                    continue;
                }

                $daftar[] = [
                    'prioritas'        => $dipisahBanyak ? $urutan : $prioritasAwal,
                    'nama_prodi'       => $namaProdiBersih,
                    'perguruan_tinggi' => $ptTerekstrak ?? $ptBawaan,
                ];
                $urutan++;
            }
        }

        return $daftar;
    }

    private function pisahkanProdiDanPerguruanTinggi(string $teks): array
    {
        $teks = trim($teks);
        $namaProdi = $teks;
        $pt = null;

        if (preg_match('/^(.+?)\s*\(([^)]+)\)\s*$/u', $teks, $m)) {
            $namaProdi = trim($m[1]);
            $pt = trim($m[2]);
        } elseif (preg_match('/^(.+?)\s+-\s+(.+)$/u', $teks, $m)) {
            $namaProdi = trim($m[1]);
            $pt = trim($m[2]);
        }

        $namaProdi = preg_replace('/\b(?:universitas|institut|politeknik|sekolah tinggi|uin|iain)\b.*$/iu', '', $namaProdi);
        $namaProdi = trim($namaProdi, " \t\n\r\0\x0B,-()");

        return [$namaProdi, $pt !== '' ? $pt : null];
    }

    public function petakanMinatProdiKeKurikulum(Collection $minatProdi): array
    {
        $hasil = [];
        $kurikulumByNo = [];
        foreach (self::KURIKULUM_PRODI as $item) {
            $kurikulumByNo[$item['no']] = $item;
        }

        $daftarProdi = $this->ekstrakDaftarMinatProdi($minatProdi);

        foreach ($daftarProdi as $mp) {
            $namaProdiClean = $mp['nama_prodi'];
            $namaProdiLower = strtolower(trim(preg_replace('/^(?:program studi|prodi|jurusan)\s+/i', '', $namaProdiClean)));
            $cocok = null;

            if (str_contains($namaProdiLower, 'pendidikan') && !str_contains($namaProdiLower, 'pendidikan dokter')) {
                $cocok = $this->petakanProdiPendidikan($namaProdiLower);
            }

            if (!$cocok) {
                $cocok = $this->cariKelompokKurikulumTerbaik($namaProdiLower, $kurikulumByNo);
            }

            if ($cocok) {
                $hasil[] = [
                    'prioritas'               => (int) $mp['prioritas'],
                    'nama_prodi_siswa'        => $namaProdiClean,
                    'perguruan_tinggi'        => $mp['perguruan_tinggi'],
                    'no_kelompok_kurikulum'   => $cocok['no'],
                    'kelompok_prodi'          => $cocok['kelompok_prodi'],
                    'rumpun_ilmu'             => $cocok['rumpun_ilmu'],
                    'mapel_kurikulum_resmi'   => $cocok['mapel_kurikulum_resmi'],
                    'mapel_pilihan_utama'     => $cocok['mapel_pilihan_utama'],
                    'mapel_pilihan_pendukung' => $cocok['mapel_pilihan_pendukung'],
                ];
            } else {
                $hasil[] = [
                    'prioritas'               => (int) $mp['prioritas'],
                    'nama_prodi_siswa'        => $namaProdiClean,
                    'perguruan_tinggi'        => $mp['perguruan_tinggi'],
                    'no_kelompok_kurikulum'   => null,
                    'kelompok_prodi'          => 'Belum Terpetakan',
                    'rumpun_ilmu'             => 'Umum',
                    'mapel_kurikulum_resmi'   => 'Menyesuaikan profil akademik siswa',
                    'mapel_pilihan_utama'     => [],
                    'mapel_pilihan_pendukung' => [],
                ];
            }
        }

        return $hasil;
    }

    private function cariKelompokKurikulumTerbaik(string $namaProdiLower, array $kurikulumByNo): ?array
    {

        $bestScore = 0;
        $cocok = null;
        foreach (self::KURIKULUM_PRODI as $aturan) {
            foreach ($aturan['keywords'] as $kw) {
                if (preg_match('/\b' . preg_quote($kw, '/') . '\b/u', $namaProdiLower)) {
                    $len = strlen($kw);
                    if ($len > $bestScore) {
                        $bestScore = $len;
                        $cocok     = $aturan;
                    }
                }
            }
        }

        if ($cocok) {
            return $cocok;
        }

        $bestScore = 0;
        foreach (self::KURIKULUM_PRODI as $aturan) {
            foreach ($aturan['keywords'] as $kw) {
                if (str_contains($namaProdiLower, $kw)) {
                    $len = strlen($kw);
                    if ($len > $bestScore) {
                        $bestScore = $len;
                        $cocok     = $aturan;
                    }
                }
            }
        }

        if ($cocok) {
            return $cocok;
        }

        $bestProfesiLen = 0;
        foreach (self::PETA_PROFESI_KE_KELOMPOK as $kataProfesi => $noKelompok) {
            if (preg_match('/\b' . preg_quote($kataProfesi, '/') . '\b/u', $namaProdiLower)) {
                $len = strlen($kataProfesi);
                if ($len > $bestProfesiLen && isset($kurikulumByNo[$noKelompok])) {
                    $bestProfesiLen = $len;
                    $cocok          = $kurikulumByNo[$noKelompok];
                }
            }
        }

        return $cocok;
    }

    private function petakanProdiPendidikan(string $namaProdiLower): array
    {
        $utama     = ['Sosiologi', 'Bahasa Indonesia Tingkat Lanjut'];
        $pendukung = ['Bahasa Inggris Tingkat Lanjut'];

        if (str_contains($namaProdiLower, 'matematika')) {
            $utama = ['Matematika Tingkat Lanjut'];
            $pendukung = ['Fisika', 'Informatika'];
        } elseif (str_contains($namaProdiLower, 'fisika')) {
            $utama = ['Fisika'];
            $pendukung = ['Matematika Tingkat Lanjut', 'Kimia'];
        } elseif (str_contains($namaProdiLower, 'kimia')) {
            $utama = ['Kimia'];
            $pendukung = ['Biologi', 'Matematika Tingkat Lanjut'];
        } elseif (str_contains($namaProdiLower, 'biologi') || str_contains($namaProdiLower, 'ipa')) {
            $utama = ['Biologi'];
            $pendukung = ['Kimia', 'Fisika'];
        } elseif (str_contains($namaProdiLower, 'informatika') || str_contains($namaProdiLower, 'komputer') || str_contains($namaProdiLower, 'tik')) {
            $utama = ['Informatika', 'Matematika Tingkat Lanjut'];
            $pendukung = ['Fisika'];
        } elseif (str_contains($namaProdiLower, 'inggris')) {
            $utama = ['Bahasa Inggris Tingkat Lanjut'];
            $pendukung = ['Bahasa Indonesia Tingkat Lanjut', 'Bahasa Jepang'];
        } elseif (str_contains($namaProdiLower, 'jepang')) {
            $utama = ['Bahasa Jepang'];
            $pendukung = ['Bahasa Inggris Tingkat Lanjut', 'Bahasa Indonesia Tingkat Lanjut'];
        } elseif (str_contains($namaProdiLower, 'indonesia') || str_contains($namaProdiLower, 'sastra')) {
            $utama = ['Bahasa Indonesia Tingkat Lanjut'];
            $pendukung = ['Bahasa Inggris Tingkat Lanjut', 'Sosiologi'];
        } elseif (str_contains($namaProdiLower, 'ekonomi') || str_contains($namaProdiLower, 'akuntansi') || str_contains($namaProdiLower, 'bisnis')) {
            $utama = ['Ekonomi'];
            $pendukung = ['Matematika Tingkat Lanjut', 'Sosiologi'];
        } elseif (str_contains($namaProdiLower, 'geografi')) {
            $utama = ['Geografi'];
            $pendukung = ['Sosiologi', 'Ekonomi'];
        }

        return [
            'no'                      => 32,
            'kelompok_prodi'          => 'Pendidikan',
            'rumpun_ilmu'             => 'Ilmu Terapan',
            'mapel_kurikulum_resmi'   => 'Paling banyak 1 mata pelajaran pendukung yang relevan dengan program studi kependidikannya',
            'mapel_pilihan_utama'     => $utama,
            'mapel_pilihan_pendukung' => $pendukung,
        ];
    }

    private function ambilDaftarMapelPilihan(): Collection
    {
        if ($this->cachedMapelPilihan !== null) {
            return $this->cachedMapelPilihan;
        }

        $mapelPilihan = MataPelajaran::where('tersedia_sebagai_pilihan', true)
            ->whereIn('nama_mapel', self::DAFTAR_RESMI_MAPEL_PILIHAN)
            ->get();

        if ($mapelPilihan->isEmpty()) {
            $mapelPilihan = MataPelajaran::where('tersedia_sebagai_pilihan', true)->get();
        }

        $this->cachedMapelPilihan = $mapelPilihan;
        return $this->cachedMapelPilihan;
    }

    /**
     * Generate atau update draf rekomendasi mapel untuk seluruh siswa secara batch.
     */
    public function generateUntukSemuaSiswa(?string $tahunAjaran = null, bool $forceDraft = false): array
    {
        ini_set('max_execution_time', '300');
        set_time_limit(300);

        $tahunAjaran = $tahunAjaran ?: (date('Y') . '/' . ((int) date('Y') + 1));
        $diproses    = 0;
        $dilewati    = 0;

        $daftarSiswa = Siswa::with([
            'riwayatKelas.kelas',
            'nilaiRapor' => fn ($q) => $q->where('semester', 1)->with('mataPelajaran'),
            'asesmenRiasec',
            'asesmenMultipleIntelligence',
            'asesmenKarakteristik',
            'minatProdi',
            'citaCita',
            'hobi',
            'rekomendasiMapel',
        ])->get();

        DB::transaction(function () use ($daftarSiswa, $tahunAjaran, $forceDraft, &$diproses, &$dilewati) {
            foreach ($daftarSiswa as $siswa) {
                $rekAda   = $siswa->rekomendasiMapel->where('tahun_ajaran', $tahunAjaran);
                $terkunci = $rekAda->whereIn('status', ['dikunci', 'diterbitkan'])->isNotEmpty();

                if ($terkunci) {
                    $dilewati++;
                    continue;
                }

                if (!$forceDraft && $rekAda->count() >= 4) {
                    $dilewati++;
                    continue;
                }

                $this->generate($siswa, $tahunAjaran, false);
                $diproses++;
            }
        });

        return [
            'diproses' => $diproses,
            'dilewati' => $dilewati,
        ];
    }

    /**
     * Generate atau update draf rekomendasi mapel untuk satu siswa.
     * Data rekomendasi yang sudah disetujui/dikunci Guru BK tidak pernah ditimpa.
     *
     * @return Collection<int,RekomendasiMapel>
     */
    public function generate(Siswa $siswa, ?string $tahunAjaran = null, bool $force = false): Collection
    {
        $tahunAjaran = $tahunAjaran ?: (date('Y') . '/' . ((int) date('Y') + 1));

        $sudahDikunci = $siswa->relationLoaded('rekomendasiMapel')
            ? $siswa->rekomendasiMapel
                ->where('tahun_ajaran', $tahunAjaran)
                ->whereIn('status', ['dikunci', 'diterbitkan'])
                ->isNotEmpty()
            : RekomendasiMapel::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->whereIn('status', ['dikunci', 'diterbitkan'])
                ->exists();

        if ($sudahDikunci) {
            return RekomendasiMapel::with('mataPelajaran')
                ->where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->orderByDesc('skor_rekomendasi')
                ->get();
        }

        $perhitungan = $this->hitungRekomendasiDetail($siswa);
        $todayStr    = Carbon::today()->format('Y-m-d');
        $draftRows   = [];
        $mapelById   = [];

        foreach ($perhitungan as $item) {
            /** @var MataPelajaran $mapel */
            $mapel = $item['mapel'];
            $mapelById[$mapel->id] = $mapel;

            $draftRows[] = [
                'siswa_id'                  => $siswa->id,
                'mata_pelajaran_id'         => $mapel->id,
                'tahun_ajaran'              => $tahunAjaran,
                'skor_rekomendasi'          => $item['skor_akhir'],
                'tingkat_rekomendasi'       => $item['tingkat_rekomendasi'],
                'alasan_rekomendasi'        => $item['alasan_rekomendasi'],
                'tanggal_rekomendasi'       => $todayStr,
                'status'                    => 'draft',
                'probabilitas_penguasaan'   => $item['skor_akhir'],
                'strategi_belajar'          => $item['strategi_belajar'],
                'fokus_penguatan_materi'    => $item['fokus_penguatan_materi'],
                'catatan_evaluasi_akademik' => $item['catatan_evaluasi_akademik'],
            ];
        }

        $rekomendasi = $this->simpanDrafRekomendasi($siswa, $tahunAjaran, $draftRows, $mapelById);
        $terurut     = $rekomendasi->sortByDesc('skor_rekomendasi')->values();

        // Seleksi Paket Optimal tepat 4 Mata Pelajaran Pilihan tertinggi dan simpan ke pilihan_mapel_siswa
        $this->sinkronkanPaket4MapelOptimal($siswa, $terurut->take(4), $tahunAjaran, 'direkomendasikan');

        return $terurut;
    }

    public function hitungRekomendasiDetail(Siswa $siswa): array
    {
        $mapelPilihan  = $this->ambilDaftarMapelPilihan();
        $nilaiMap      = $this->buildNilaiMapFromSiswa($siswa);
        $riasec        = $siswa->relationLoaded('asesmenRiasec')
            ? $siswa->asesmenRiasec->last()
            : AsesmenRiasec::where('siswa_id', $siswa->id)->latest('id')->first();
        $karakteristik = $siswa->relationLoaded('asesmenKarakteristik')
            ? $siswa->asesmenKarakteristik->last()
            : AsesmenKarakteristik::where('siswa_id', $siswa->id)->latest('id')->first();
        $miRecords     = $siswa->relationLoaded('asesmenMultipleIntelligence')
            ? $siswa->asesmenMultipleIntelligence
            : AsesmenMultipleIntelligence::where('siswa_id', $siswa->id)->get();
        $minatList     = $siswa->relationLoaded('minatProdi')
            ? $siswa->minatProdi->sortBy('prioritas')->values()
            : MinatProdiSiswa::where('siswa_id', $siswa->id)->orderBy('prioritas')->get();

        $petaKurikulum = $this->petakanMinatProdiKeKurikulum($minatList);
        $hasil         = [];

        foreach ($mapelPilihan as $mapel) {
            $infoProdi  = $this->evaluasiKurikulumProdi($mapel->nama_mapel, $petaKurikulum);
            $infoNilai  = $this->evaluasiNilaiSiswa($mapel, $nilaiMap);
            $infoRiasec = $this->evaluasiRiasecSiswa($mapel, $riasec, $karakteristik);
            $infoMi     = $this->evaluasiMiSiswa($mapel, $miRecords, $karakteristik);

            $wsm        = $this->hitungSkorWsm($infoProdi, $infoNilai, $infoRiasec, $infoMi);
            $skorTotal  = $wsm['skor_akhir'];
            $tingkat    = $this->tentukanTingkat($skorTotal);
            $alasan     = $this->buatAlasanDariKonteks(
                $mapel->nama_mapel,
                $infoProdi,
                $infoNilai,
                $infoRiasec,
                $infoMi,
                $wsm,
                $tingkat
            );
            $alokasiJam     = $this->buatRekomendasiAlokasiJam($mapel->nama_mapel, $skorTotal);
            $fokusPenguatan = $this->buatFokusPenguatanMateri($mapel->nama_mapel, $skorTotal);
            $evaluasi       = $this->buatCatatanEvaluasiAkademik(
                $mapel->nama_mapel,
                $skorTotal,
                $infoNilai['skor'],
                $infoProdi['skor'],
                $infoProdi['keterangan']
            );

            $hasil[] = [
                'mapel'                     => $mapel,
                'nama_mapel'                => $mapel->nama_mapel,
                'info_prodi'                => $infoProdi,
                'info_nilai'                => $infoNilai,
                'info_riasec'               => $infoRiasec,
                'info_mi'                   => $infoMi,
                'wsm'                       => $wsm,
                'skor_akhir'                => $skorTotal,
                'tingkat_rekomendasi'       => $tingkat,
                'alasan_rekomendasi'        => $alasan,
                'strategi_belajar'          => $alokasiJam,
                'fokus_penguatan_materi'    => $fokusPenguatan,
                'catatan_evaluasi_akademik' => $evaluasi,
            ];
        }

        usort($hasil, fn ($a, $b) => $b['skor_akhir'] <=> $a['skor_akhir']);

        return $hasil;
    }

    /**
     * Menyimpan draf rekomendasi tanpa duplikasi baris meskipun tabel rekomendasi_mapel tidak memiliki unique index.
     *
     * @return Collection<int,RekomendasiMapel>
     */
    private function simpanDrafRekomendasi(Siswa $siswa, string $tahunAjaran, array $draftRows, array $mapelById): Collection
    {
        if (empty($draftRows)) {
            return collect();
        }

        return DB::transaction(function () use ($siswa, $tahunAjaran, $draftRows, $mapelById) {
            $existingDrafts = RekomendasiMapel::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->whereNotIn('status', ['dikunci', 'diterbitkan'])
                ->orderBy('id')
                ->get()
                ->groupBy('mata_pelajaran_id');

            $saved   = collect();
            $keptIds = [];

            foreach ($draftRows as $payload) {
                $mapelId = $payload['mata_pelajaran_id'];
                $group   = $existingDrafts->get($mapelId);

                if ($group && $group->isNotEmpty()) {
                    $model = $group->first();
                    $model->update($payload);

                    $duplicateIds = $group->slice(1)->pluck('id')->all();
                    if (!empty($duplicateIds)) {
                        RekomendasiMapel::whereIn('id', $duplicateIds)->delete();
                    }
                } else {
                    $model = RekomendasiMapel::create($payload);
                }

                $keptIds[] = $model->id;
                if (isset($mapelById[$mapelId])) {
                    $model->setRelation('mataPelajaran', $mapelById[$mapelId]);
                }
                $saved->push($model);
            }

            RekomendasiMapel::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->whereNotIn('status', ['dikunci', 'diterbitkan'])
                ->whereNotIn('id', $keptIds)
                ->delete();

            return $saved;
        });
    }

    /**
     * Sinkronisasi tepat 4 Mata Pelajaran Pilihan optimal ke tabel pilihan_mapel_siswa.
     *
     * @param Collection<int, RekomendasiMapel> $top4Rekomendasi
     */
    public function sinkronkanPaket4MapelOptimal(
        Siswa $siswa,
        Collection $top4Rekomendasi,
        ?string $tahunAjaran = null,
        string $status = 'direkomendasikan'
    ): void {
        $tahunAjaran = $tahunAjaran ?: (date('Y') . '/' . ((int) date('Y') + 1));
        $tingkat     = $siswa->deteksiTingkatKelas();
        $mapelIds    = $top4Rekomendasi->take(4)->pluck('mata_pelajaran_id')->filter()->values();

        if ($mapelIds->isEmpty()) {
            return;
        }

        if ($status !== 'terkunci') {
            $adaTerkunci = PilihanMapelSiswa::where('siswa_id', $siswa->id)
                ->where('tahun_ajaran', $tahunAjaran)
                ->where('status', 'terkunci')
                ->exists();

            if ($adaTerkunci) {
                return;
            }
        }

        PilihanMapelSiswa::where('siswa_id', $siswa->id)
            ->where('tahun_ajaran', $tahunAjaran)
            ->whereNotIn('mata_pelajaran_id', $mapelIds->all())
            ->delete();

        $todayStr = Carbon::today()->format('Y-m-d');
        $rows     = [];

        foreach ($mapelIds as $mapelId) {
            $rows[] = [
                'siswa_id'          => $siswa->id,
                'mata_pelajaran_id' => $mapelId,
                'tahun_ajaran'      => $tahunAjaran,
                'tingkat_kelas'     => $tingkat,
                'status'            => $status,
                'tanggal_pilihan'   => $todayStr,
            ];
        }

        PilihanMapelSiswa::upsert(
            $rows,
            ['siswa_id', 'mata_pelajaran_id', 'tahun_ajaran'],
            ['tingkat_kelas', 'status', 'tanggal_pilihan']
        );
    }

    public function hitungPaketOptimal4Mapel(Siswa $siswa, ?string $tahunAjaran = null, bool $force = false): array
    {
        $semuaRekomendasi = $this->generate($siswa, $tahunAjaran, $force);
        $top4             = $semuaRekomendasi->take(4)->values();
        $skorPaket        = $top4->isNotEmpty()
            ? round((float) $top4->avg('probabilitas_penguasaan'), 2)
            : 0.0;

        return [
            'siswa_id'                     => $siswa->id,
            'nama_lengkap'                 => $siswa->nama_lengkap,
            'tingkat_kelas'                => $siswa->deteksiTingkatKelas(),
            'fase_kurikulum'               => $siswa->deteksiFaseKurikulum(),
            'skor_probabilitas_paket_4'    => $skorPaket,
            'kategori_penguasaan_paket'    => $this->kategoriPenguasaan($skorPaket),
            'paket_4_mapel_optimal'        => $top4,
            'seluruh_peringkat_mapel'      => $semuaRekomendasi,
        ];
    }

    public function evaluasiKurikulumProdi(string $namaMapel, array $petaKurikulum): array
    {
        if (empty($petaKurikulum)) {
            return [
                'tersedia'   => false,
                'skor'       => null,
                'peran'      => 'tidak_tersedia',
                'keterangan' => 'Data minat program studi siswa belum tersedia.',
            ];
        }

        $utamaPil1     = false;
        $utamaPil2     = false;
        $pendukungPil1 = false;
        $pendukungPil2 = false;
        $prodiCocok    = [];
        $adaProdiTerpetakan = false;

        foreach ($petaKurikulum as $item) {
            if (!empty($item['mapel_pilihan_utama']) || !empty($item['mapel_pilihan_pendukung'])) {
                $adaProdiTerpetakan = true;
            }
            $isPil1 = ((int) $item['prioritas'] === 1);
            if (in_array($namaMapel, $item['mapel_pilihan_utama'], true)) {
                if ($isPil1) {
                    $utamaPil1 = true;
                } else {
                    $utamaPil2 = true;
                }
                $prodiCocok[] = "{$item['nama_prodi_siswa']} (Kelompok {$item['kelompok_prodi']})";
            } elseif (in_array($namaMapel, $item['mapel_pilihan_pendukung'], true)) {
                if ($isPil1) {
                    $pendukungPil1 = true;
                } else {
                    $pendukungPil2 = true;
                }
                $prodiCocok[] = "{$item['nama_prodi_siswa']} (Kelompok {$item['kelompok_prodi']})";
            }
        }

        if (!$adaProdiTerpetakan) {
            return [
                'tersedia'   => false,
                'skor'       => null,
                'peran'      => 'belum_terpetakan',
                'keterangan' => 'Minat program studi belum terpetakan pada 59 kelompok Kurikulum Merdeka.',
            ];
        }

        $prodiStr = implode(' & ', array_unique($prodiCocok));

        if ($utamaPil1 && $utamaPil2) {
            return [
                'tersedia'   => true,
                'skor'       => 100.0,
                'peran'      => 'utama_pilihan_1_dan_2',
                'keterangan' => "Merupakan Mata Pelajaran Pendukung Utama Kurikulum Merdeka untuk {$prodiStr} (Pilihan 1 & 2)",
            ];
        }

        if ($utamaPil1) {
            return [
                'tersedia'   => true,
                'skor'       => 98.0,
                'peran'      => 'utama_pilihan_1',
                'keterangan' => "Merupakan Mata Pelajaran Pendukung Utama Kurikulum Merdeka untuk {$prodiStr} (Pilihan 1)",
            ];
        }

        if ($utamaPil2) {
            return [
                'tersedia'   => true,
                'skor'       => 90.0,
                'peran'      => 'utama_pilihan_2',
                'keterangan' => "Merupakan Mata Pelajaran Pendukung Utama Kurikulum Merdeka untuk {$prodiStr} (Pilihan 2)",
            ];
        }

        if ($pendukungPil1 || $pendukungPil2) {
            return [
                'tersedia'   => true,
                'skor'       => 80.0,
                'peran'      => 'pendukung_rumpun',
                'keterangan' => "Merupakan mata pelajaran pilihan pendukung rumpun untuk {$prodiStr}",
            ];
        }

        return [
            'tersedia'   => true,
            'skor'       => 45.0,
            'peran'      => 'tidak_terkait',
            'keterangan' => 'Bukan mata pelajaran pendukung langsung pada kelompok program studi pilihan siswa',
        ];
    }

    public function kategoriPenguasaan(float $persentase): string
    {
        return match (true) {
            $persentase >= 80 => 'Tinggi',
            $persentase >= 65 => 'Sedang',
            default           => 'Rendah',
        };
    }

    private function buildNilaiMapFromSiswa(Siswa $siswa): array
    {
        if ($siswa->relationLoaded('nilaiRapor')) {
            return $siswa->nilaiRapor
                ->where('semester', 1)
                ->filter(fn ($n) => $n->mataPelajaran !== null && $n->nilai_akhir !== null)
                ->mapWithKeys(fn ($n) => [strtolower(trim($n->mataPelajaran->nama_mapel)) => (float) $n->nilai_akhir])
                ->toArray();
        }

        return NilaiRapor::where('siswa_id', $siswa->id)
            ->where('semester', 1)
            ->with('mataPelajaran')
            ->get()
            ->filter(fn ($n) => $n->mataPelajaran !== null && $n->nilai_akhir !== null)
            ->mapWithKeys(fn ($n) => [strtolower(trim($n->mataPelajaran->nama_mapel)) => (float) $n->nilai_akhir])
            ->toArray();
    }

    private function evaluasiNilaiSiswa(MataPelajaran $mapel, array $nilaiMap): array
    {
        $key = strtolower(trim($mapel->nama_mapel));

        if (array_key_exists($key, $nilaiMap)) {
            $nilai = round(min(100.0, max(0.0, (float) $nilaiMap[$key])), 2);
            return [
                'tersedia'     => true,
                'skor'         => $nilai,
                'status'       => 'tersedia',
                'is_prasyarat' => false,
                'mapel_acuan'  => $mapel->nama_mapel,
            ];
        }

        if (isset(self::MAPEL_PRASYARAT_FASE_E[$key])) {
            $prasyaratLabel = self::MAPEL_PRASYARAT_FASE_E[$key];
            $prasyaratKey   = strtolower($prasyaratLabel);
            if (array_key_exists($prasyaratKey, $nilaiMap)) {
                $nilai = round(min(100.0, max(0.0, (float) $nilaiMap[$prasyaratKey])), 2);
                return [
                    'tersedia'     => true,
                    'skor'         => $nilai,
                    'status'       => 'tersedia_prasyarat',
                    'is_prasyarat' => true,
                    'mapel_acuan'  => $prasyaratLabel,
                ];
            }
        }

        return [
            'tersedia'     => false,
            'skor'         => null,
            'status'       => 'data_nilai_belum_tersedia',
            'is_prasyarat' => false,
            'mapel_acuan'  => null,
        ];
    }

    private function skorDariNilai(MataPelajaran $mapel, array $nilaiMap, ?Siswa $siswa = null, string $peranKurikulum = 'umum'): ?float
    {
        return $this->evaluasiNilaiSiswa($mapel, $nilaiMap)['skor'];
    }

    private function ekstrakKategoriRiasec(?AsesmenRiasec $riasec, ?AsesmenKarakteristik $karakteristik = null): array
    {
        $sumber = trim((string) ($riasec?->kode_hasil ?: ($karakteristik?->kode_riasec ?: '')));
        if ($sumber === '' || $sumber === '-') {
            return [
                'kategori'  => [],
                'kode_asal' => null,
            ];
        }

        $kategori = [];
        $kodeHuruf = [];

        $tokens = preg_split('/[,;\/&|\s\-]+/', $sumber) ?: [];
        foreach ($tokens as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            $lower = strtolower($token);
            if (isset(self::RIASEC_ALIAS[$lower])) {
                $dim = self::RIASEC_ALIAS[$lower];
                if (!in_array($dim, $kategori, true)) {
                    $kategori[] = $dim;
                    $kodeHuruf[] = strtoupper(substr($dim, 0, 1));
                }
                continue;
            }

            if (preg_match('/^[RIASEC]+$/i', $token)) {
                foreach (str_split(strtoupper($token)) as $huruf) {
                    if (isset(self::RIASEC_KODE_KE_DIMENSI[$huruf])) {
                        $dim = self::RIASEC_KODE_KE_DIMENSI[$huruf];
                        if (!in_array($dim, $kategori, true)) {
                            $kategori[] = $dim;
                            $kodeHuruf[] = $huruf;
                        }
                    }
                }
            }
        }

        return [
            'kategori'  => $kategori,
            'kode_asal' => !empty($kodeHuruf) ? implode(', ', $kodeHuruf) : null,
        ];
    }

    private function evaluasiRiasecSiswa(
        MataPelajaran $mapel,
        ?AsesmenRiasec $riasec,
        ?AsesmenKarakteristik $karakteristik = null
    ): array {
        $ekstrak = $this->ekstrakKategoriRiasec($riasec, $karakteristik);
        $kategoriSiswa = $ekstrak['kategori'];

        if (empty($kategoriSiswa)) {
            return [
                'tersedia'       => false,
                'skor'           => null,
                'cocok'          => [],
                'jumlah_cocok'   => 0,
                'jumlah_total'   => 0,
                'kategori_siswa' => [],
                'kode_asal'      => null,
            ];
        }

        $kodeMapel = $this->matchMapelKey($mapel->nama_mapel, self::RIASEC_MAPEL);
        $dimensiRelevan = $kodeMapel ? self::RIASEC_MAPEL[$kodeMapel] : [];

        $cocok = array_values(array_intersect($kategoriSiswa, $dimensiRelevan));
        $skor  = round((count($cocok) / count($kategoriSiswa)) * 100, 2);

        return [
            'tersedia'       => true,
            'skor'           => min(100.0, max(0.0, $skor)),
            'cocok'          => $cocok,
            'jumlah_cocok'   => count($cocok),
            'jumlah_total'   => count($kategoriSiswa),
            'kategori_siswa' => $kategoriSiswa,
            'kode_asal'      => $ekstrak['kode_asal'],
        ];
    }

    private function skorDariRiasec(
        MataPelajaran $mapel,
        ?AsesmenRiasec $riasec,
        ?AsesmenKarakteristik $karakteristik = null
    ): ?float {
        return $this->evaluasiRiasecSiswa($mapel, $riasec, $karakteristik)['skor'];
    }

    private function normalisasiKategoriMi(string $teks): ?string
    {
        $clean = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(trim($teks))));
        if ($clean === '') {
            return null;
        }

        if (isset(self::MI_ALIAS[$clean])) {
            return $clean;
        }

        foreach (self::MI_ALIAS as $kanonik => $aliases) {
            foreach ($aliases as $alias) {
                $aliasNorm = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($alias)));
                if ($clean === $aliasNorm) {
                    return $kanonik;
                }
            }
        }

        foreach (self::MI_ALIAS as $kanonik => $aliases) {
            foreach ($aliases as $alias) {
                $aliasNorm = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($alias)));
                if (str_contains($clean, $aliasNorm)) {
                    return $kanonik;
                }
            }
        }

        return null;
    }

    private function ekstrakKategoriMi(Collection $miRecords, ?AsesmenKarakteristik $karakteristik = null): array
    {
        $kategori = [];

        $tambahDariTeks = function (string $teks) use (&$kategori): void {
            if (trim($teks) === '' || trim($teks) === '-') {
                return;
            }
            $bagianList = preg_split('/[,;\/&+]|\bdan\b|\band\b/i', $teks) ?: [$teks];
            foreach ($bagianList as $bagian) {
                $norm = $this->normalisasiKategoriMi($bagian);
                if ($norm !== null && !in_array($norm, $kategori, true)) {
                    $kategori[] = $norm;
                }
            }
        };

        if ($karakteristik && !empty($karakteristik->kecerdasan_majemuk_dominan)) {
            $tambahDariTeks((string) $karakteristik->kecerdasan_majemuk_dominan);
        }

        foreach ($miRecords as $rec) {
            if (!empty($rec->jenis_kecerdasan)) {
                $tambahDariTeks((string) $rec->jenis_kecerdasan);
            }
        }

        $labelDisplay = array_map(
            fn ($k) => self::LABEL_MI_DISPLAY[$k] ?? ucfirst(str_replace('_', '-', $k)),
            $kategori
        );

        return [
            'kategori' => $kategori,
            'label'    => !empty($labelDisplay) ? implode(', ', $labelDisplay) : null,
        ];
    }

    private function evaluasiMiSiswa(
        MataPelajaran $mapel,
        Collection $miRecords,
        ?AsesmenKarakteristik $karakteristik = null
    ): array {
        $ekstrak = $this->ekstrakKategoriMi($miRecords, $karakteristik);
        $kategoriSiswa = $ekstrak['kategori'];

        if (empty($kategoriSiswa)) {
            return [
                'tersedia'       => false,
                'skor'           => null,
                'cocok'          => [],
                'jumlah_cocok'   => 0,
                'jumlah_total'   => 0,
                'kategori_siswa' => [],
                'label_siswa'    => null,
            ];
        }

        $kodeMapel    = $this->matchMapelKey($mapel->nama_mapel, self::MI_MAPEL);
        $jenisRelevan = $kodeMapel ? self::MI_MAPEL[$kodeMapel] : [];

        $cocok = array_values(array_intersect($kategoriSiswa, $jenisRelevan));
        $skor  = round((count($cocok) / count($kategoriSiswa)) * 100, 2);

        return [
            'tersedia'       => true,
            'skor'           => min(100.0, max(0.0, $skor)),
            'cocok'          => $cocok,
            'jumlah_cocok'   => count($cocok),
            'jumlah_total'   => count($kategoriSiswa),
            'kategori_siswa' => $kategoriSiswa,
            'label_siswa'    => $ekstrak['label'],
        ];
    }

    private function skorDariMi(
        MataPelajaran $mapel,
        Collection $miRecords,
        ?AsesmenKarakteristik $karakteristik = null
    ): ?float {
        return $this->evaluasiMiSiswa($mapel, $miRecords, $karakteristik)['skor'];
    }

    private function hitungSkorWsm(array $infoProdi, array $infoNilai, array $infoRiasec, array $infoMi): array
    {
        $kriteria = [
            'minat_prodi' => [
                'bobot'    => self::BOBOT_PRODI,
                'tersedia' => (bool) ($infoProdi['tersedia'] ?? false) && $infoProdi['skor'] !== null,
                'skor'     => $infoProdi['skor'],
            ],
            'nilai_rapor' => [
                'bobot'    => self::BOBOT_NILAI,
                'tersedia' => (bool) ($infoNilai['tersedia'] ?? false) && $infoNilai['skor'] !== null,
                'skor'     => $infoNilai['skor'],
            ],
            'riasec' => [
                'bobot'    => self::BOBOT_RIASEC,
                'tersedia' => (bool) ($infoRiasec['tersedia'] ?? false) && $infoRiasec['skor'] !== null,
                'skor'     => $infoRiasec['skor'],
            ],
            'multiple_intelligence' => [
                'bobot'    => self::BOBOT_MI,
                'tersedia' => (bool) ($infoMi['tersedia'] ?? false) && $infoMi['skor'] !== null,
                'skor'     => $infoMi['skor'],
            ],
        ];

        $totalBobotTersedia  = 0.0;
        $akumulasiTertimbang = 0.0;
        $kriteriaDigunakan   = [];
        $kriteriaKosong      = [];

        foreach ($kriteria as $nama => $item) {
            if ($item['tersedia']) {
                $totalBobotTersedia  += $item['bobot'];
                $akumulasiTertimbang += ((float) $item['skor']) * $item['bobot'];
                $kriteriaDigunakan[] = $nama;
            } else {
                $kriteriaKosong[] = $nama;
            }
        }

        $bobotEfektif = [];
        foreach ($kriteria as $nama => $item) {
            $bobotEfektif[$nama] = ($item['tersedia'] && $totalBobotTersedia > 0)
                ? round($item['bobot'] / $totalBobotTersedia, 4)
                : 0.0;
        }

        $skorDasar = $totalBobotTersedia > 0
            ? round($akumulasiTertimbang / $totalBobotTersedia, 2)
            : 0.0;

        $bonusKurikulum = ($infoProdi['tersedia'] ?? false)
            ? match ($infoProdi['peran'] ?? 'umum') {
                'utama_pilihan_1_dan_2' => 6.0,
                'utama_pilihan_1'       => 5.0,
                'utama_pilihan_2'       => 3.0,
                'pendukung_rumpun'      => 1.5,
                default                 => 0.0,
            }
            : 0.0;

        $skorAkhir = round(min(100.0, max(0.0, $skorDasar + $bonusKurikulum)), 2);

        return [
            'skor_dasar'              => $skorDasar,
            'bonus_kurikulum'         => $bonusKurikulum,
            'skor_akhir'              => $skorAkhir,
            'total_bobot_tersedia'    => round($totalBobotTersedia, 4),
            'bobot_ternormalisasi'    => $totalBobotTersedia > 0 && $totalBobotTersedia < 0.9999,
            'bobot_efektif'           => $bobotEfektif,
            'kriteria_digunakan'      => $kriteriaDigunakan,
            'kriteria_tidak_tersedia' => $kriteriaKosong,
        ];
    }

    private function matchMapelKey(string $namaMapel, array $peta): ?string
    {
        if (isset($peta[$namaMapel])) {
            return $namaMapel;
        }

        $lower = strtolower(trim($namaMapel));
        foreach (array_keys($peta) as $key) {
            if (strtolower($key) === $lower) {
                return $key;
            }
        }

        $keys = array_keys($peta);
        usort($keys, fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($keys as $key) {
            if (str_contains(strtolower($key), $lower) || str_contains($lower, strtolower($key))) {
                return $key;
            }
        }

        return null;
    }

    private function tentukanTingkat(float $skor): string
    {
        return match (true) {
            $skor >= 80 => 'Sangat Direkomendasikan',
            $skor >= 68 => 'Direkomendasikan',
            $skor >= 55 => 'Cukup',
            default     => 'Kurang Direkomendasikan',
        };
    }

    private function buatAlasanDariKonteks(
        string $namaMapel,
        array $infoProdi,
        array $infoNilai,
        array $infoRiasec,
        array $infoMi,
        array $wsm,
        string $tingkat
    ): string {
        if (empty($wsm['kriteria_digunakan'])) {
            return "Data minat program studi, nilai rapor Semester 1, asesmen RIASEC, dan Multiple Intelligence siswa belum tersedia untuk menghitung rekomendasi {$namaMapel}.";
        }

        $kalimatPendukung = [];
        $dataKosong       = [];

        if ($infoProdi['tersedia']) {
            if (in_array($infoProdi['peran'], ['utama_pilihan_1_dan_2', 'utama_pilihan_1', 'utama_pilihan_2', 'pendukung_rumpun'], true)) {
                $kalimatPendukung[] = sprintf(
                    'relevan dengan minat program studi siswa (skor %.1f)',
                    $infoProdi['skor']
                );
            } else {
                $kalimatPendukung[] = sprintf(
                    'keselarasan minat program studi terbatas pada prodi tujuan saat ini (skor %.1f)',
                    $infoProdi['skor']
                );
            }
        } else {
            $dataKosong[] = 'minat program studi';
        }

        if ($infoNilai['tersedia']) {
            if ($infoNilai['is_prasyarat']) {
                $kalimatPendukung[] = sprintf(
                    'didukung oleh capaian nilai rapor Semester 1 mata pelajaran dasar %s (%.1f)',
                    $infoNilai['mapel_acuan'],
                    $infoNilai['skor']
                );
            } else {
                $kalimatPendukung[] = sprintf(
                    'didukung oleh capaian nilai rapor Semester 1 (%.1f)',
                    $infoNilai['skor']
                );
            }
        } else {
            $dataKosong[] = "nilai rapor Semester 1 ({$namaMapel})";
        }

        if ($infoRiasec['tersedia']) {
            if ($infoRiasec['jumlah_cocok'] > 0) {
                $kalimatPendukung[] = sprintf(
                    'sesuai dengan kecenderungan RIASEC siswa (%s: cocok %d/%d kategori, skor %.1f)',
                    $infoRiasec['kode_asal'],
                    $infoRiasec['jumlah_cocok'],
                    $infoRiasec['jumlah_total'],
                    $infoRiasec['skor']
                );
            } else {
                $kalimatPendukung[] = sprintf(
                    'kecenderungan RIASEC siswa (%s) belum beririsan langsung dengan karakteristik %s (skor 0.0)',
                    $infoRiasec['kode_asal'],
                    $namaMapel
                );
            }
        } else {
            $dataKosong[] = 'asesmen RIASEC';
        }

        if ($infoMi['tersedia']) {
            if ($infoMi['jumlah_cocok'] > 0) {
                $kalimatPendukung[] = sprintf(
                    'sesuai dengan kategori Multiple Intelligence siswa (%s: cocok %d/%d kategori, skor %.1f)',
                    $infoMi['label_siswa'],
                    $infoMi['jumlah_cocok'],
                    $infoMi['jumlah_total'],
                    $infoMi['skor']
                );
            } else {
                $kalimatPendukung[] = sprintf(
                    'kategori Multiple Intelligence siswa (%s) belum beririsan langsung dengan karakteristik %s (skor 0.0)',
                    $infoMi['label_siswa'],
                    $namaMapel
                );
            }
        } else {
            $dataKosong[] = 'Multiple Intelligence';
        }

        $awalanKurikulum = ($infoProdi['tersedia'] && !empty($infoProdi['keterangan']))
            ? "{$infoProdi['keterangan']}. "
            : '';

        $pembuka = match ($tingkat) {
            'Sangat Direkomendasikan' => "Mata pelajaran {$namaMapel} sangat direkomendasikan karena ",
            'Direkomendasikan'        => "Mata pelajaran {$namaMapel} direkomendasikan karena ",
            'Cukup'                   => "Siswa memiliki potensi dasar pada {$namaMapel} karena ",
            default                   => "Kesesuaian terhadap {$namaMapel} masih tergolong rendah karena ",
        };

        $daftarTeks = count($kalimatPendukung) > 1
            ? implode(', ', array_slice($kalimatPendukung, 0, -1)) . ', serta ' . end($kalimatPendukung)
            : $kalimatPendukung[0];

        $catatanKosong = !empty($dataKosong)
            ? ' Data yang belum tersedia dan tidak dihitung dalam pembobotan: ' . implode(', ', $dataKosong) . '.'
            : '';

        return $awalanKurikulum . $pembuka . $daftarTeks . '.' . $catatanKosong;
    }

    private function buatAlasan(
        string $namaMapel,
        ?float $skorNilai,
        ?float $skorRiasec,
        ?float $skorMi,
        ?float $skorProdi,
        string $tingkat,
        ?string $ketKurikulum = null
    ): string {
        $bagian = [];
        if ($skorProdi !== null) {
            $bagian[] = sprintf('keselarasan minat program studi (%.1f)', $skorProdi);
        }
        if ($skorNilai !== null) {
            $bagian[] = sprintf('capaian nilai rapor Semester 1 (%.1f)', $skorNilai);
        }
        if ($skorMi !== null) {
            $bagian[] = sprintf('kategori Multiple Intelligence (%.1f)', $skorMi);
        }
        if ($skorRiasec !== null) {
            $bagian[] = sprintf('kecenderungan RIASEC (%.1f)', $skorRiasec);
        }

        if (empty($bagian)) {
            return "Belum tersedia data asesmen dan nilai rapor yang memadai untuk menilai {$namaMapel}.";
        }

        $infoKurikulum = $ketKurikulum ? "{$ketKurikulum}. " : '';
        return $infoKurikulum . "Penilaian {$namaMapel} ({$tingkat}) didasarkan pada " . implode(', ', $bagian) . '.';
    }

    public function buatRekomendasiAlokasiJam(string $namaMapel, float $skor): string
    {
        $jam = match (true) {
            $skor >= 80 => 4,
            $skor >= 68 => 5,
            $skor >= 55 => 6,
            default     => 8,
        };

        $kodeMapel = $this->matchMapelKey($namaMapel, self::AKTIVITAS_MAPEL);
        $aktivitas = ($kodeMapel ? self::AKTIVITAS_MAPEL[$kodeMapel] : null)
            ?? "latihan pemahaman konsep dan penyelesaian soal terstruktur pada {$namaMapel}";

        return "Minimal {$jam} jam per minggu untuk {$aktivitas}.";
    }

    public function ambilDeskripsiMapel(?MataPelajaran $mapel, ?string $namaMapelFallback = null): string
    {
        if ($mapel && !empty($mapel->deskripsi)) {
            return $mapel->deskripsi;
        }

        $namaMapel = $mapel?->nama_mapel ?? $namaMapelFallback ?? '';
        $kodeMapel = $this->matchMapelKey($namaMapel, self::DESKRIPSI_MAPEL_PILIHAN);

        return ($kodeMapel ? self::DESKRIPSI_MAPEL_PILIHAN[$kodeMapel] : null)
            ?? 'Fokus pembelajaran mencakup penguatan daya analisis kritis, komunikasi akademik, serta pemecahan masalah kontekstual sesuai rumpun keilmuan studi lanjut.';
    }

    public function ambilTopikUtamaMapel(?MataPelajaran $mapel, ?string $namaMapelFallback = null): array
    {
        if ($mapel && !empty($mapel->topik_utama) && is_array($mapel->topik_utama)) {
            return array_values($mapel->topik_utama);
        }

        $namaMapel = $mapel?->nama_mapel ?? $namaMapelFallback ?? '';
        $kodeMapel = $this->matchMapelKey($namaMapel, self::TOPIK_UTAMA_MAPEL_PILIHAN);

        return ($kodeMapel ? self::TOPIK_UTAMA_MAPEL_PILIHAN[$kodeMapel] : null)
            ?? ['Konsep Dasar Fase F', 'Analisis Studi Kasus', 'Praktikum & Proyek', 'Evaluasi Terstruktur'];
    }

    public function buatFokusPenguatanMateri(string $namaMapel, float $skor): string
    {
        $jam = match (true) {
            $skor >= 80 => 4,
            $skor >= 68 => 5,
            $skor >= 55 => 6,
            default     => 8,
        };

        if ($skor >= 80) {
            return "Perkuat pemahaman konsep dasar dan perbanyak latihan soal terarah minimal {$jam} jam per minggu.";
        }

        if ($skor >= 68) {
            return "Fokus pada penguatan konsep prasyarat Fase E dan latihan soal analitis bertahap minimal {$jam} jam per minggu.";
        }

        return "Prioritaskan remedial konsep dasar Fase E, diskusi terarah bersama guru pengampu, dan latihan soal bertahap minimal {$jam} jam per minggu.";
    }

    public function buatCatatanEvaluasiAkademik(
        string $namaMapel,
        float $skor,
        ?float $skorNilai,
        ?float $skorProdi,
        ?string $ketKurikulum = null
    ): string {
        $awalan = $ketKurikulum ? "{$ketKurikulum}. " : '';

        if ($skor >= 80 && $skorProdi !== null && $skorProdi >= 90) {
            if ($skorNilai !== null) {
                return $awalan . "Sangat direkomendasikan sebagai mata pelajaran pilihan utama Fase F karena menjadi syarat pendukung langsung seleksi masuk perguruan tinggi (SNBP) dan ditopang capaian nilai rapor Semester 1 ({$skorNilai}).";
            }

            return $awalan . "Sangat direkomendasikan sebagai mata pelajaran pilihan utama Fase F sesuai pemetaan program studi dan profil asesmen siswa (nilai rapor Semester 1 {$namaMapel} belum tersedia).";
        }

        if ($skor >= 68) {
            if ($skorNilai !== null) {
                return $awalan . "Direkomendasikan sebagai bagian dari paket mata pelajaran pilihan Fase F. Siswa memiliki kesiapan akademik yang memadai (nilai Semester 1: {$skorNilai}) dan dapat mempertahankan performa melalui belajar mandiri rutin.";
            }

            return $awalan . "Direkomendasikan sebagai bagian dari paket mata pelajaran pilihan Fase F berdasarkan kriteria asesmen/peminatan yang tersedia (nilai rapor Semester 1 {$namaMapel} belum tersedia).";
        }

        if ($skor <= 0 && $skorNilai === null && $skorProdi === null) {
            return "Evaluasi {$namaMapel} belum dapat ditentukan secara penuh karena data nilai rapor Semester 1, asesmen minat-bakat, dan minat program studi siswa belum tersedia.";
        }

        return "Perlu pertimbangan konseling lebih lanjut bersama Guru BK apabila siswa memilih {$namaMapel}, mengingat mata pelajaran ini bukan pendukung utama prodi tujuan atau membutuhkan penguatan pada aspek akademik dan asesmen.";
    }
}
