<?php

/**
 * Dataset asli SMAN 8 Kota Malang untuk fitur B2 (Eligibilitas, Prestasi, & Benchmark Alumni).
 * Sumber:
 * 1. Daftar Prestasi Bryan Axelle Alvaro Mayar (25 prestasi bulutangkis + link sertifikat).
 * 2. Data Penerimaan Siswa di Perguruan Tinggi SMAN 8 Malang TA 2023/2024 (SNBP, SNBT, Skor UTBK).
 * 3. Data Penerimaan Siswa di Perguruan Tinggi SMAN 8 Malang TA 2024/2025 (SNBP, D-SNBP, SNBT, Skor UTBK).
 * 4. Data Penerimaan Murid di Perguruan Tinggi SMAN 8 Malang TA 2025/2026 (SNBP & Sertifikat SNBP).
 */

return [
    'perguruan_tinggi' => [
        ['nama_pt' => 'Universitas Brawijaya', 'nama_singkat' => 'UB', 'jenis_pt' => 'PTN', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Negeri Malang', 'nama_singkat' => 'UM', 'jenis_pt' => 'PTN', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Airlangga', 'nama_singkat' => 'UNAIR', 'jenis_pt' => 'PTN', 'kota' => 'Surabaya', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Institut Teknologi Sepuluh Nopember', 'nama_singkat' => 'ITS', 'jenis_pt' => 'PTN', 'kota' => 'Surabaya', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Politeknik Negeri Malang', 'nama_singkat' => 'POLINEMA', 'jenis_pt' => 'PTN', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Institut Pertanian Bogor', 'nama_singkat' => 'IPB', 'jenis_pt' => 'PTN', 'kota' => 'Bogor', 'provinsi' => 'Jawa Barat', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'UIN Maulana Malik Ibrahim Malang', 'nama_singkat' => 'UIN MALANG', 'jenis_pt' => 'PTKIN', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Negeri Surabaya', 'nama_singkat' => 'UNESA', 'jenis_pt' => 'PTN', 'kota' => 'Surabaya', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Jember', 'nama_singkat' => 'UNEJ', 'jenis_pt' => 'PTN', 'kota' => 'Jember', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Udayana', 'nama_singkat' => 'UNUD', 'jenis_pt' => 'PTN', 'kota' => 'Badung', 'provinsi' => 'Bali', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Padjadjaran', 'nama_singkat' => 'UNPAD', 'jenis_pt' => 'PTN', 'kota' => 'Sumedang', 'provinsi' => 'Jawa Barat', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Indonesia', 'nama_singkat' => 'UI', 'jenis_pt' => 'PTN', 'kota' => 'Depok', 'provinsi' => 'Jawa Barat', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Gadjah Mada', 'nama_singkat' => 'UGM', 'jenis_pt' => 'PTN', 'kota' => 'Sleman', 'provinsi' => 'DI Yogyakarta', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Institut Teknologi Bandung', 'nama_singkat' => 'ITB', 'jenis_pt' => 'PTN', 'kota' => 'Bandung', 'provinsi' => 'Jawa Barat', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Universitas Negeri Yogyakarta', 'nama_singkat' => 'UNY', 'jenis_pt' => 'PTN', 'kota' => 'Sleman', 'provinsi' => 'DI Yogyakarta', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'Poltekkes Kemenkes Malang', 'nama_singkat' => 'POLKESMA', 'jenis_pt' => 'PTK', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Baik Sekali'],
        ['nama_pt' => 'Universitas Muhammadiyah Malang', 'nama_singkat' => 'UMM', 'jenis_pt' => 'PTS', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
        ['nama_pt' => 'BINUS University Malang', 'nama_singkat' => 'BINUS', 'jenis_pt' => 'PTS', 'kota' => 'Malang', 'provinsi' => 'Jawa Timur', 'akreditasi' => 'Unggul'],
    ],

    'klaster_prodi' => [
        [
            'nama_klaster' => 'Ilmu Komputer, Informatika & Teknik Elektro',
            'kode_riasec_relevan' => 'IRC',
            'kecerdasan_relevan' => 'Logis-Matematis',
            'deskripsi' => 'Klaster Teknik Informatika, Teknik Komputer, Sistem Informasi, Teknologi Informasi, Teknik Elektronika, dan Robotika.',
        ],
        [
            'nama_klaster' => 'Teknik Sipil, Industri, Mesin & Material',
            'kode_riasec_relevan' => 'RIC',
            'kecerdasan_relevan' => 'Logis-Matematis',
            'deskripsi' => 'Klaster Teknik Sipil, Teknik Industri, Teknik Material dan Metalurgi, Arsitektur, Teknik Kimia, dan Manajemen Rekayasa Konstruksi.',
        ],
        [
            'nama_klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan',
            'kode_riasec_relevan' => 'ISA',
            'kecerdasan_relevan' => 'Naturalis',
            'deskripsi' => 'Klaster Pendidikan Dokter, Kedokteran Gigi, Farmasi, Ilmu Gizi, Kesehatan Masyarakat, Kebidanan, dan Ilmu Keperawatan.',
        ],
        [
            'nama_klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis',
            'kode_riasec_relevan' => 'ECS',
            'kecerdasan_relevan' => 'Logis-Matematis',
            'deskripsi' => 'Klaster Akuntansi, Manajemen, Ekonomi Pembangunan, Ekonomi Keuangan dan Perbankan, Perpajakan, dan Administrasi Bisnis.',
        ],
        [
            'nama_klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional',
            'kode_riasec_relevan' => 'SEC',
            'kecerdasan_relevan' => 'Interpersonal',
            'deskripsi' => 'Klaster Ilmu Hukum, Psikologi, Ilmu Komunikasi, Hubungan Internasional, Administrasi Publik, dan Sosiologi.',
        ],
        [
            'nama_klaster' => 'Pertanian, Peternakan, Pangan & Kelautan',
            'kode_riasec_relevan' => 'IRS',
            'kecerdasan_relevan' => 'Naturalis',
            'deskripsi' => 'Klaster Teknologi Pangan, Agribisnis, Agroekoteknologi, Peternakan, Budidaya Perairan, Ilmu Kelautan, dan Biologi.',
        ],
        [
            'nama_klaster' => 'Pendidikan, Bahasa, Sastra & Seni',
            'kode_riasec_relevan' => 'ASE',
            'kecerdasan_relevan' => 'Linguistik',
            'deskripsi' => 'Klaster Bimbingan dan Konseling, Pendidikan Bahasa, Sastra Jepang/Inggris/Mandarin, Desain Komunikasi Visual, dan Seni Pertunjukan.',
        ],
    ],

    /*
     * 35 Murid Aktif Kelas XII SMAN 8 Kota Malang TA 2025/2026:
     * - Bryan Axelle Alvaro Mayar (XII-1) dari Workbook 1 (25 prestasi asli) -> juga dijadikan akun login demo siswa (demo@gmail.com)
     * - 34 murid SNBP 2025/2026 dari Workbook 4 (SNBP + SERTIFIKAT SNBP) dengan PDSS rank & sertifikat asli.
     */
    'siswa_aktif_2025_2026' => [
        [
            'nisn' => '0081000001', 'nis' => '23001', 'username' => 'demo@gmail.com', 'email' => 'demo@gmail.com',
            'nama' => 'Bryan Axelle Alvaro Mayar', 'panggilan' => 'Bryan', 'jk' => 'L', 'kelas' => 'XII-1',
            'pdss_rank' => 10, 'tka' => 91.50, 'klaster' => 'Pendidikan, Bahasa, Sastra & Seni', 'riasec' => 'RSE', 'kecerdasan' => 'Kinestetik',
            'catatan' => 'Atlet bulutangkis berprestasi tingkat Kota, Provinsi, dan Nasional (25 sertifikat kejuaraan resmi SMAN 8 Malang).',
            'organisasi' => [
                ['jenis' => 'Ekstrakurikuler', 'nama' => 'Ekstrakurikuler Bulutangkis SMAN 8 Malang', 'jabatan' => 'Ketua', 'bobot' => 95.0, 'periode' => '2024/2025'],
            ],
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Kapal Api WBH Open 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 1 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Denpasar Bali (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1UbONgodjaLPCLx9PYbjJKYSS8Jv5LUvr'],
                ['jenis' => 'Non-Akademik', 'nama' => 'KEJURPROV JATIM BULUTANGKIS', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 2 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1vAUy0oOGOg-0zxriLo-l5DpSQ65nlNX8'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Walikota Madiun Cup 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 2 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Madiun (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1aebqy5Kr9yNhHLGdzRDj-DoFoycu4Ghu'],
                ['jenis' => 'Non-Akademik', 'nama' => 'POPDA Jatim XIV', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Ganda Campuran', 'tahun' => 2024, 'penyelenggara' => 'Bangkalan Madura (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=18tBv5EVX24MLBUziVJVzlF9mytIFz3q3'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Kapal Api WBH Open', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 1 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Denpasar Bali (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1XU8NKOLet0CcH2et1YON4tywqMnnJuB1'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Jaya Raya Satria Jember', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 2 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Jember (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1GlcSlF8CK1pDuQViu8GGv-cM_gcM8Cr_'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Jaya Raya Satria Jember (Tunggal)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Tunggal Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Jember (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1aXdPPOIWSCqsFs4Xfp7j4qt1KjYHk2We'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis UM Cup 2025 (Tunggal)', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 2 Tunggal Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1utm43YtgDxx2lBT37OHZ6O85wu03tzUi'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis UM Cup 2025 (Ganda Campuran)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 2 Ganda Remaja Campuran', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=109qKfHmvAQZ4pT_5bEChIjg4cOfV1toQ'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis UM Cup 2025 (Ganda Putra)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 2 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1aCKTQMMGrojsxlWJZd5GzrSGI0r3k7n3'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis antar SMA/SMK se-Jawa Timur UNISMA', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 1 Tunggal Putra', 'tahun' => 2025, 'penyelenggara' => 'UNISMA Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1MKtn3vU-IC_0Go6EBXOdka0DzkRJQ_X_'],
                ['jenis' => 'Non-Akademik', 'nama' => 'KEJURKOT MALANG 2025 (Ganda Putra)', 'tingkat' => 'Kota', 'peringkat' => 'Juara 1 Ganda Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'PBSI Kota Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1XyGSwrDX9TH-N8-YLsJc317dcyDndric'],
                ['jenis' => 'Non-Akademik', 'nama' => 'KEJURKOT MALANG 2025 (Ganda Campuran)', 'tingkat' => 'Kota', 'peringkat' => 'Juara 1 Ganda Remaja Campuran', 'tahun' => 2025, 'penyelenggara' => 'PBSI Kota Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1I9S-oKJP9vQ_J4CtcMOxSna7ER5B2tpJ'],
                ['jenis' => 'Non-Akademik', 'nama' => 'KEJURKOT MALANG 2025 (Tunggal Putra)', 'tingkat' => 'Kota', 'peringkat' => 'Juara 3 Tunggal Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'PBSI Kota Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1FArFjUx9OXYFive3c39sWEAwLbK1oapX'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Insersio East Java Open 2025 oleh UM (Ganda Campuran)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Ganda Taruna Campuran', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1dzehsqmpqGBH71wfxkHfS7ZyHB1CVJv4'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Insersio Cup East Java Open 2025 oleh UM (Tunggal)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Tunggal Remaja Putra', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1_2qlw-fnzEuybWq-KA85o3ynXGp0VCbE'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis Economic UM Cup 2025', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Tunggal Putra SMA', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1QZA0CHG9cyAzbL-mw3cpz6LA04KF6Tdr'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bulutangkis BBC V 2024 oleh Univ. Brawijaya', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Tunggal Putra Pelajar', 'tahun' => 2024, 'penyelenggara' => 'Universitas Brawijaya (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1sC_FRPDCK6gTas80cH54UNpKYEHnRb7t'],
                ['jenis' => 'Non-Akademik', 'nama' => 'KEJURKOT MALANG 2024', 'tingkat' => 'Kota', 'peringkat' => 'Juara 1 Ganda Remaja Putra', 'tahun' => 2024, 'penyelenggara' => 'PBSI Kota Malang (Offline)', 'deskripsi' => 'Link sertifikat: https://drive.google.com/open?id=1cAdqQXt9qm8hyFMqV8M4nsnNEavqUnbT'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejurkot Hydroplus', 'tingkat' => 'Kota', 'peringkat' => 'Juara 1 Ganda Taruna Putra', 'tahun' => 2026, 'penyelenggara' => 'PBSI Kota Malang', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Insersio Cup 2026', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 1 Ganda Taruna Putra', 'tahun' => 2026, 'penyelenggara' => 'Universitas Negeri Malang', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Badminton UM Economic Cup (Ganda)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 1 Ganda Taruna Putra', 'tahun' => 2026, 'penyelenggara' => 'Universitas Negeri Malang', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Badminton UM Economic Cup (Single)', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Single Taruna Putra', 'tahun' => 2026, 'penyelenggara' => 'Universitas Negeri Malang', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'O2SN SMA Provinsi Jawa Timur', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3 Badminton Putra', 'tahun' => 2026, 'penyelenggara' => 'Dinas Pendidikan Provinsi Jawa Timur', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Badminton Universitas Tribhuwana Tunggadewi', 'tingkat' => 'Kota', 'peringkat' => 'Juara 2 Ganda SMA Putra', 'tahun' => 2026, 'penyelenggara' => 'Universitas Tribhuwana Tunggadewi', 'deskripsi' => 'Prestasi kelas XII-1 SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000002', 'nis' => '23002', 'nama' => 'Ratu Bellatrix Yuwono', 'panggilan' => 'Ratu', 'jk' => 'P', 'kelas' => 'XII-7',
            'pdss_rank' => 1, 'tka' => 94.50, 'klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan', 'riasec' => 'ISA', 'kecerdasan' => 'Musikal',
            'catatan' => 'Peringkat 1 PDSS SMAN 8 Malang TA 2025/2026. Target & diterima SNBP S1 Farmasi Universitas Airlangga.',
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'International Grand Music Festival', 'tingkat' => 'Internasional', 'peringkat' => 'Juara 1 Solo Vocal Intermediate Category', 'tahun' => 2022, 'penyelenggara' => 'International Grand Music Festival', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Festival Indonesiana', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 1 Solo Vokal Kategori Pop', 'tahun' => 2023, 'penyelenggara' => 'Festival Indonesiana', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'FLS2N Solo Vokal Kota Malang', 'tingkat' => 'Kota', 'peringkat' => 'Juara 3', 'tahun' => 2023, 'penyelenggara' => 'Puspresnas', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000003', 'nis' => '23003', 'nama' => 'Kayla Annabel Chrisanti', 'panggilan' => 'Kayla', 'jk' => 'P', 'kelas' => 'XII-9',
            'pdss_rank' => 2, 'tka' => 93.80, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 2 PDSS SMAN 8 Malang TA 2025/2026. Target & diterima SNBP S1 Akuntansi Universitas Airlangga.',
            'organisasi' => [
                ['jenis' => 'OSIS', 'nama' => 'OSIS SMAN 8 Malang', 'jabatan' => 'Anggota OSIS', 'bobot' => 80.0, 'periode' => '2024/2025'],
            ],
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'ITN Youth Choral Festival', 'tingkat' => 'Provinsi', 'peringkat' => 'Medali Perak', 'tahun' => 2024, 'penyelenggara' => 'UKM Vox Coelestis Choir ITN Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000004', 'nis' => '23004', 'nama' => 'Aziz Ahsano Wafi', 'panggilan' => 'Aziz', 'jk' => 'L', 'kelas' => 'XII-1',
            'pdss_rank' => 3, 'tka' => 93.40, 'klaster' => 'Teknik Sipil, Industri, Mesin & Material', 'riasec' => 'RIC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 3 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Teknik Industri Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Schematics National Logic Competition (NLC) 2024', 'tingkat' => 'Nasional', 'peringkat' => 'Peserta Penyisihan', 'tahun' => 2024, 'penyelenggara' => 'Institut Teknologi Sepuluh Nopember', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Akademik', 'nama' => 'OSNK Informatika 2025', 'tingkat' => 'Kota', 'peringkat' => 'Peserta OSNK', 'tahun' => 2025, 'penyelenggara' => 'OSN Puspresnas', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000005', 'nis' => '23005', 'nama' => 'Avika Fairuz Arham', 'panggilan' => 'Avika', 'jk' => 'P', 'kelas' => 'XII-2',
            'pdss_rank' => 4, 'tka' => 93.00, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 4 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Kimia Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000006', 'nis' => '23006', 'nama' => 'Darwin Kaysan Bahri', 'panggilan' => 'Darwin', 'jk' => 'L', 'kelas' => 'XII-2',
            'pdss_rank' => 5, 'tka' => 92.80, 'klaster' => 'Teknik Sipil, Industri, Mesin & Material', 'riasec' => 'RIC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 5 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Teknik Material dan Metalurgi ITS.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Matematika Rihand Creative', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 1', 'tahun' => 2025, 'penyelenggara' => 'FIP Universitas Negeri Malang & PT Rihand Kreatif Indonesia', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000007', 'nis' => '23007', 'nama' => 'Nadia Khairina', 'panggilan' => 'Nadia', 'jk' => 'P', 'kelas' => 'XII-7',
            'pdss_rank' => 6, 'tka' => 92.40, 'klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan', 'riasec' => 'ISA', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 6 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ilmu Gizi Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000008', 'nis' => '23008', 'nama' => 'Annisa Methanaurah Safirah', 'panggilan' => 'Annisa', 'jk' => 'P', 'kelas' => 'XII-5',
            'pdss_rank' => 7, 'tka' => 92.20, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 7 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Psikologi Universitas Airlangga.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Sains Airlangga 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Perak', 'tahun' => 2025, 'penyelenggara' => 'Universitas Airlangga', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Festival Paduan Suara 2024', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Perunggu', 'tahun' => 2024, 'penyelenggara' => 'Universitas Surabaya', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'ITN Youth Choral Festival 2023', 'tingkat' => 'Provinsi', 'peringkat' => 'Medali Perak', 'tahun' => 2023, 'penyelenggara' => 'Institut Teknologi Nasional Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000009', 'nis' => '23009', 'nama' => 'Kiyoshi Ferdian Wicaksono', 'panggilan' => 'Kiyoshi', 'jk' => 'L', 'kelas' => 'XII-9',
            'pdss_rank' => 11, 'tka' => 91.20, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 11 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Hubungan Internasional Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'JASCO: Jawara Science Competition (Sosiologi)', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Emas', 'tahun' => 2025, 'penyelenggara' => 'PT Jawara Sains Nasional', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Akademik', 'nama' => 'JASCO: Jawara Science Competition (Bahasa Inggris)', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Perak', 'tahun' => 2025, 'penyelenggara' => 'PT Jawara Sains Nasional', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Aspirasi Run 2025', 'tingkat' => 'Provinsi', 'peringkat' => 'Medalis', 'tahun' => 2025, 'penyelenggara' => 'DPRD Jawa Timur', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000010', 'nis' => '23010', 'nama' => 'Nasywa Haniyah', 'panggilan' => 'Nasywa', 'jk' => 'P', 'kelas' => 'XII-1',
            'pdss_rank' => 12, 'tka' => 91.00, 'klaster' => 'Teknik Sipil, Industri, Mesin & Material', 'riasec' => 'RIC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 12 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Teknik Sipil Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000011', 'nis' => '23011', 'nama' => 'Galuh Linda Sari', 'panggilan' => 'Galuh', 'jk' => 'P', 'kelas' => 'XII-9',
            'pdss_rank' => 13, 'tka' => 90.80, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 13 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Hukum Universitas Negeri Malang.',
            'organisasi' => [
                ['jenis' => 'OSIS', 'nama' => 'OSIS SMAN 8 Malang', 'jabatan' => 'Pengurus OSIS', 'bobot' => 85.0, 'periode' => '2023/2024'],
            ],
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Turnamen KU-18 Perbasi Cup 2024', 'tingkat' => 'Kota', 'peringkat' => 'Juara 2', 'tahun' => 2024, 'penyelenggara' => 'Perbasi Kota Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Turnamen KU-18 Perbasi Cup 2025', 'tingkat' => 'Kota', 'peringkat' => 'Juara 3', 'tahun' => 2025, 'penyelenggara' => 'Perbasi Kota Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000012', 'nis' => '23012', 'nama' => 'Keysa Shakira Amalia Hermawan', 'panggilan' => 'Keysa', 'jk' => 'P', 'kelas' => 'XII-8',
            'pdss_rank' => 14, 'tka' => 90.60, 'klaster' => 'Pendidikan, Bahasa, Sastra & Seni', 'riasec' => 'ASE', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 14 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Bimbingan dan Konseling Universitas Negeri Malang.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Sains Tingkat Nasional (OSSAN 2025) - Bahasa Indonesia', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Emas', 'tahun' => 2025, 'penyelenggara' => 'OSSAN', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Sains Tingkat Nasional (OSSAN 2025) - Sosiologi', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Perak', 'tahun' => 2025, 'penyelenggara' => 'OSSAN', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000013', 'nis' => '23013', 'nama' => 'Devina Naysatiti', 'panggilan' => 'Devina', 'jk' => 'P', 'kelas' => 'XII-5',
            'pdss_rank' => 16, 'tka' => 90.30, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 16 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ekonomi Keuangan Perbankan Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Pelajar Sains Indonesia (OPSI) 2026 - Ekonomi', 'tingkat' => 'Nasional', 'peringkat' => 'Predikat A+ (Best Award)', 'tahun' => 2026, 'penyelenggara' => 'OPSI', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Akademik', 'nama' => 'Indonesia Advanced Student Competition (IASC) 2025 - Ekonomi', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Perak', 'tahun' => 2025, 'penyelenggara' => 'IASC', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000014', 'nis' => '23014', 'nama' => 'Mikaila Sophia Riminova', 'panggilan' => 'Mikaila', 'jk' => 'P', 'kelas' => 'XII-7',
            'pdss_rank' => 17, 'tka' => 90.10, 'klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan', 'riasec' => 'ISA', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 17 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Kesehatan Masyarakat Universitas Airlangga.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Ajang Olimpiade Sains Nusantara 2025 (Kedokteran)', 'tingkat' => 'Nasional', 'peringkat' => 'Silver Medal', 'tahun' => 2025, 'penyelenggara' => 'PRESMANESIA', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'FLS3N Cipta Lagu Malang-Batu', 'tingkat' => 'Kota', 'peringkat' => 'Juara Harapan 1', 'tahun' => 2025, 'penyelenggara' => 'Cabang Dinas Pendidikan Wilayah Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Lomba Basket Pekan Seni dan Olahraga Fakultas Vokasi UB', 'tingkat' => 'Kota', 'peringkat' => 'Juara 2', 'tahun' => 2024, 'penyelenggara' => 'Fakultas Vokasi Universitas Brawijaya', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000015', 'nis' => '23015', 'nama' => 'Kadek Kirana Bunga Aurellia', 'panggilan' => 'Kirana', 'jk' => 'P', 'kelas' => 'XII-4',
            'pdss_rank' => 18, 'tka' => 89.90, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 18 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Psikologi Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Kejuaraan Bola Basket Budi Dharma Cup 2023 KU-16 Putri', 'tingkat' => 'Kota', 'peringkat' => 'Juara 1', 'tahun' => 2023, 'penyelenggara' => 'Budi Dharma Pasuruan', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Turnamen KU-18 Putri Perbasi Cup Kota Malang 2024', 'tingkat' => 'Kota', 'peringkat' => 'Juara 2', 'tahun' => 2024, 'penyelenggara' => 'Perbasi Kota Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Turnamen KU-18 Putri Perbasi Cup Kota Malang 2025', 'tingkat' => 'Kota', 'peringkat' => 'Juara 3', 'tahun' => 2025, 'penyelenggara' => 'Perbasi Kota Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000016', 'nis' => '23016', 'nama' => 'Kinarya Metta Kartika Zulkarnaen', 'panggilan' => 'Kinarya', 'jk' => 'P', 'kelas' => 'XII-5',
            'pdss_rank' => 19, 'tka' => 89.70, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Linguistik',
            'catatan' => 'Peringkat 19 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ilmu Komunikasi Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000017', 'nis' => '23017', 'nama' => 'Anindya Aulia Arief', 'panggilan' => 'Anindya', 'jk' => 'P', 'kelas' => 'XII-2',
            'pdss_rank' => 20, 'tka' => 89.50, 'klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan', 'riasec' => 'ISA', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 20 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Kedokteran Gigi Universitas Airlangga.',
        ],
        [
            'nisn' => '0081000018', 'nis' => '23018', 'nama' => 'Raysha Aulia', 'panggilan' => 'Raysha', 'jk' => 'P', 'kelas' => 'XII-8',
            'pdss_rank' => 21, 'tka' => 89.30, 'klaster' => 'Kedokteran, Farmasi & Ilmu Kesehatan', 'riasec' => 'ISA', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 21 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ilmu Keperawatan Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000019', 'nis' => '23019', 'nama' => 'Ikrima Azzahro', 'panggilan' => 'Ikrima', 'jk' => 'P', 'kelas' => 'XII-7',
            'pdss_rank' => 24, 'tka' => 89.00, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 24 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Biologi Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000020', 'nis' => '23020', 'nama' => 'Naila Safira Khairunnisa', 'panggilan' => 'Naila', 'jk' => 'P', 'kelas' => 'XII-9',
            'pdss_rank' => 33, 'tka' => 88.60, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Linguistik',
            'catatan' => 'Peringkat 33 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ilmu Hukum Universitas Brawijaya.',
            'organisasi' => [
                ['jenis' => 'MPK', 'nama' => 'MPK SMAN 8 Malang', 'jabatan' => 'Pengawas Sekbid 9', 'bobot' => 88.0, 'periode' => '2024/2025'],
            ],
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Liga Pelajar Nasional Bidang Bahasa Indonesia', 'tingkat' => 'Nasional', 'peringkat' => 'Medali Emas', 'tahun' => 2025, 'penyelenggara' => 'Olimpiade Indonesia', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => '2nd ITN Youth Choral Festival 2024', 'tingkat' => 'Provinsi', 'peringkat' => 'Silver Medal', 'tahun' => 2024, 'penyelenggara' => 'Vox Coelestis Choir ITN Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000021', 'nis' => '23021', 'nama' => 'Evan Maulana Putra Ramadhan', 'panggilan' => 'Evan', 'jk' => 'L', 'kelas' => 'XII-3',
            'pdss_rank' => 36, 'tka' => 88.30, 'klaster' => 'Hukum, Psikologi, Komunikasi & Hubungan Internasional', 'riasec' => 'SEC', 'kecerdasan' => 'Interpersonal',
            'catatan' => 'Peringkat 36 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Administrasi Publik Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Ekonomi Syariah Nasional (OESN) 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Peserta Penyisihan Regional Jawa', 'tahun' => 2025, 'penyelenggara' => 'Bank Indonesia', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000022', 'nis' => '23022', 'nama' => 'Nabilah Zulfaa Andhini', 'panggilan' => 'Nabilah', 'jk' => 'P', 'kelas' => 'XII-1',
            'pdss_rank' => 40, 'tka' => 88.00, 'klaster' => 'Ilmu Komputer, Informatika & Teknik Elektro', 'riasec' => 'IRC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 40 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP D4 Teknik Elektronika Politeknik Negeri Malang.',
        ],
        [
            'nisn' => '0081000023', 'nis' => '23023', 'nama' => 'Nadiyah Salsabila', 'panggilan' => 'Nadiyah', 'jk' => 'P', 'kelas' => 'XII-6',
            'pdss_rank' => 43, 'tka' => 87.80, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 43 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ilmu Kelautan Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000024', 'nis' => '23024', 'nama' => 'Nail Raya Rihadat Aisy', 'panggilan' => 'Nail', 'jk' => 'L', 'kelas' => 'XII-1',
            'pdss_rank' => 46, 'tka' => 87.60, 'klaster' => 'Ilmu Komputer, Informatika & Teknik Elektro', 'riasec' => 'IRC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 46 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Teknik Komputer Universitas Brawijaya.',
            'organisasi' => [
                ['jenis' => 'Ekstrakurikuler', 'nama' => 'Paskibra SMAN 8 Malang', 'jabatan' => 'Anggota Inti', 'bobot' => 82.0, 'periode' => '2024/2025'],
            ],
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Lomba PBB Juragan 2 2024 se-Malang Raya', 'tingkat' => 'Kota', 'peringkat' => 'Juara Madya III', 'tahun' => 2024, 'penyelenggara' => 'Forum Pelatih Paskibra Malang & Univ. Kanjuruhan Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Lomba Formasi Pengibaran dan PBB LFP 2023 se-Malang Raya', 'tingkat' => 'Kota', 'peringkat' => 'Juara Purwa 1', 'tahun' => 2023, 'penyelenggara' => 'Paskibra Kota Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'LKBB PRASASSTI se-Jawa Timur', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara Siaga 3', 'tahun' => 2024, 'penyelenggara' => 'SMK Negeri 3 Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000025', 'nis' => '23025', 'nama' => 'Naylas Shofwa', 'panggilan' => 'Naylas', 'jk' => 'P', 'kelas' => 'XII-3',
            'pdss_rank' => 49, 'tka' => 87.40, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 49 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ekonomi Pembangunan Institut Pertanian Bogor.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Muslim Youth Innovation Award (MYIA) ISYOUTH 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 3', 'tahun' => 2025, 'penyelenggara' => 'Kemenkes RI & YPI Al Azhar Jatim', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000026', 'nis' => '23026', 'nama' => 'Bimo Aditama Putra Bilyanto', 'panggilan' => 'Bimo', 'jk' => 'L', 'kelas' => 'XII-7',
            'pdss_rank' => 60, 'tka' => 86.90, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 60 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Peternakan Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Visit to Malaysia Literasi Competition 2024', 'tingkat' => 'Nasional', 'peringkat' => 'Best Delegate', 'tahun' => 2024, 'penyelenggara' => 'Rotary Club of Surabaya Persada', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Pengabdian Masyarakat Voluntrip Pengabdi Muda #12', 'tingkat' => 'Nasional', 'peringkat' => 'Delegasi Nasional', 'tahun' => 2025, 'penyelenggara' => 'Arah Pemuda', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000027', 'nis' => '23027', 'nama' => 'Azmi An Nabil', 'panggilan' => 'Azmi', 'jk' => 'L', 'kelas' => 'XII-6',
            'pdss_rank' => 65, 'tka' => 86.70, 'klaster' => 'Ilmu Komputer, Informatika & Teknik Elektro', 'riasec' => 'IRC', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 65 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Teknik Informatika UIN Maulana Malik Ibrahim Malang.',
            'organisasi' => [
                ['jenis' => 'Organisasi Daerah', 'nama' => 'Paskibraka Kota Malang', 'jabatan' => 'Anggota Pasukan Pengibar Bendera Pusaka', 'bobot' => 85.0, 'periode' => '2024'],
            ],
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'FLS2N Fotografi SMA Kota Malang 2024', 'tingkat' => 'Kota', 'peringkat' => 'Juara Harapan 2', 'tahun' => 2024, 'penyelenggara' => 'Puspresnas / Dinas Pendidikan Wilayah Malang', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'Festival Paduan Suara Nasional 2024', 'tingkat' => 'Nasional', 'peringkat' => 'Diploma Perunggu', 'tahun' => 2024, 'penyelenggara' => 'Universitas Surabaya', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000028', 'nis' => '23028', 'nama' => 'Zanuarizky Nugraha Saputra', 'panggilan' => 'Zanuar', 'jk' => 'L', 'kelas' => 'XII-5',
            'pdss_rank' => 70, 'tka' => 86.40, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 70 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP D4 Akuntansi Manajemen Politeknik Negeri Malang.',
        ],
        [
            'nisn' => '0081000029', 'nis' => '23029', 'nama' => 'Anggita Auliatuzzahra', 'panggilan' => 'Anggita', 'jk' => 'P', 'kelas' => 'XII-6',
            'pdss_rank' => 73, 'tka' => 86.20, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 73 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Pemanfaatan Sumberdaya Perikanan Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000030', 'nis' => '23030', 'nama' => 'Afifa Sheila Dewi', 'panggilan' => 'Afifa', 'jk' => 'P', 'kelas' => 'XII-4',
            'pdss_rank' => 84, 'tka' => 85.80, 'klaster' => 'Pendidikan, Bahasa, Sastra & Seni', 'riasec' => 'ASE', 'kecerdasan' => 'Linguistik',
            'catatan' => 'Peringkat 84 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Pendidikan Bahasa Mandarin Universitas Negeri Malang.',
        ],
        [
            'nisn' => '0081000031', 'nis' => '23031', 'nama' => 'Azwa Azzahra Laksita', 'panggilan' => 'Azwa', 'jk' => 'P', 'kelas' => 'XII-6',
            'pdss_rank' => 85, 'tka' => 85.70, 'klaster' => 'Pertanian, Peternakan, Pangan & Kelautan', 'riasec' => 'IRS', 'kecerdasan' => 'Naturalis',
            'catatan' => 'Peringkat 85 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Budidaya Perairan Universitas Brawijaya.',
        ],
        [
            'nisn' => '0081000032', 'nis' => '23032', 'nama' => 'Yoga Dwi Ahmad', 'panggilan' => 'Yoga', 'jk' => 'L', 'kelas' => 'XII-4',
            'pdss_rank' => 99, 'tka' => 85.20, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Logis-Matematis',
            'catatan' => 'Peringkat 99 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP D3 Administrasi Bisnis Universitas Brawijaya.',
            'prestasi' => [
                ['jenis' => 'Akademik', 'nama' => 'Olimpiade Soshum Universitas Airlangga', 'tingkat' => 'Nasional', 'peringkat' => 'Bronze', 'tahun' => 2025, 'penyelenggara' => 'Universitas Airlangga', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Akademik', 'nama' => 'Muslim Youth Innovation Award Kemenkes', 'tingkat' => 'Nasional', 'peringkat' => 'Bronze', 'tahun' => 2025, 'penyelenggara' => 'Kemenkes RI', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000033', 'nis' => '23033', 'nama' => 'Abiyyu Khan Samudra Evandri', 'panggilan' => 'Abiyyu', 'jk' => 'L', 'kelas' => 'XII-7',
            'pdss_rank' => 105, 'tka' => 84.90, 'klaster' => 'Pendidikan, Bahasa, Sastra & Seni', 'riasec' => 'ASE', 'kecerdasan' => 'Linguistik',
            'catatan' => 'Peringkat 105 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Sastra Jepang Universitas Udayana.',
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Lomba Basket Pekan Seni dan Olahraga 2024', 'tingkat' => 'Kota', 'peringkat' => 'Juara 2', 'tahun' => 2024, 'penyelenggara' => 'Fakultas Vokasi Universitas Brawijaya', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000034', 'nis' => '23034', 'nama' => 'Shakuntala Sidha Pelangi', 'panggilan' => 'Shakuntala', 'jk' => 'P', 'kelas' => 'XII-4',
            'pdss_rank' => 113, 'tka' => 84.60, 'klaster' => 'Pendidikan, Bahasa, Sastra & Seni', 'riasec' => 'ASE', 'kecerdasan' => 'Kinestetik',
            'catatan' => 'Peringkat 113 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Pendidikan Seni Drama, Tari, dan Musik UNESA.',
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'Festival Tari Tradisi Pelajar Mahasiswa 2025', 'tingkat' => 'Nasional', 'peringkat' => 'Juara 2', 'tahun' => 2025, 'penyelenggara' => 'Universitas Negeri Surabaya', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'SMA Award 2025 Cabang Tari Kreasi', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 1', 'tahun' => 2025, 'penyelenggara' => 'Dinas Pendidikan Provinsi Jawa Timur', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
                ['jenis' => 'Non-Akademik', 'nama' => 'SMA Award 2024 Cabang Tari Kreasi', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 1', 'tahun' => 2024, 'penyelenggara' => 'Dinas Pendidikan Provinsi Jawa Timur', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
        [
            'nisn' => '0081000035', 'nis' => '23035', 'nama' => 'Aurick Regan Syarif Firmansyah', 'panggilan' => 'Aurick', 'jk' => 'L', 'kelas' => 'XII-3',
            'pdss_rank' => 115, 'tka' => 84.40, 'klaster' => 'Ekonomi, Manajemen, Akuntansi & Bisnis', 'riasec' => 'ECS', 'kecerdasan' => 'Musikal',
            'catatan' => 'Peringkat 115 PDSS SMAN 8 Malang TA 2025/2026. Diterima SNBP S1 Ekonomi dan Studi Pembangunan Universitas Negeri Malang.',
            'prestasi' => [
                ['jenis' => 'Non-Akademik', 'nama' => 'FLS3N Kreativitas Musik Tradisional', 'tingkat' => 'Provinsi', 'peringkat' => 'Juara 3', 'tahun' => 2025, 'penyelenggara' => 'Dinas Pendidikan Provinsi Jawa Timur', 'deskripsi' => 'Sertifikat SNBP SMAN 8 Malang'],
            ],
        ],
    ],

    /*
     * Data Alumni Asli SMAN 8 Malang (TA 2023/2024 & TA 2024/2025) dari Workbook 2 & Workbook 3.
     * Dipakai oleh fitur B2: Benchmark Alumni & Manajemen Alumni Admin.
     */
    'alumni_asli' => [
        // === ANGKATAN 2023/2024 (SNBP & SNBT + SKOR UTBK ASLI) ===
        ['nisn' => '0062400001', 'nama' => 'Arjuna Sakti Yudha', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Ilmu Hukum', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.80, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400002', 'nama' => 'Dianella Cantika Azzahra', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknik Industri', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.40, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400003', 'nama' => 'Vanya Aurora Simorly', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Psikologi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.60, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400004', 'nama' => 'Tito Zafir Maulidani', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Politeknik Negeri Malang', 'strata' => 'D4', 'prodi' => 'Jaringan Telekomunikasi Digital', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.20, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400005', 'nama' => 'Zidane Akmal Al Furqaan', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Airlangga', 'strata' => 'S1', 'prodi' => 'Administrasi Publik', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.50, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400006', 'nama' => 'Aprilia Widi Prananda', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknik Kimia', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.80, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400007', 'nama' => 'Rochim Azizarul Mahardika', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Ilmu Gizi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.50, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400008', 'nama' => 'Fio Arfianto', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Farmasi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.10, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400009', 'nama' => 'Balqis Eka Gita Salsabilla', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Akuntansi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.30, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400010', 'nama' => 'Nikita Salsabila', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknologi Informasi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 90.80, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400011', 'nama' => 'Mirna Nurazizah Angdriani', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Institut Teknologi Sepuluh Nopember', 'strata' => 'S1', 'prodi' => 'Teknologi Kedokteran', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 90.60, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400012', 'nama' => 'Alexandra Livia Dewanti', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Negeri Malang', 'strata' => 'S1', 'prodi' => 'Psikologi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 91.50, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400013', 'nama' => 'Nisrina Salsabilla Putri Andriatno', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Padjadjaran', 'strata' => 'S1', 'prodi' => 'Sastra Jerman', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.60, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400014', 'nama' => 'Dhaniar Khansa Syahira', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Universitas Jember', 'strata' => 'S1', 'prodi' => 'Farmasi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 88.90, 'utbk' => null, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400015', 'nama' => 'Kayla Nadine Ameera Langie', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Institut Teknologi Sepuluh Nopember', 'strata' => 'S1', 'prodi' => 'Teknik Lingkungan', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.40, 'utbk' => 778.00, 'kipk' => false, 'wa' => null],
        ['nisn' => '0062400016', 'nama' => 'Muhammad Rizal Akbar', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Statistika', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.20, 'utbk' => 717.86, 'kipk' => false, 'wa' => '082133795855'],
        ['nisn' => '0062400017', 'nama' => 'Miftakhus Sama\'', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Ekonomi, Keuangan, dan Perbankan', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 90.50, 'utbk' => 693.54, 'kipk' => false, 'wa' => '085784933801'],
        ['nisn' => '0062400018', 'nama' => 'Talitha Salsabila Aurelia Lova', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'UIN Maulana Malik Ibrahim Malang', 'strata' => 'S1', 'prodi' => 'Pendidikan Dokter', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.00, 'utbk' => 690.00, 'kipk' => false, 'wa' => '085791319660'],
        ['nisn' => '0062400019', 'nama' => 'Erza Zein Rusnandar', 'jk' => 'L', 'tahun_lulus' => 2024, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknik Elektro', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 89.80, 'utbk' => 679.58, 'kipk' => true, 'wa' => '081232174189'],
        ['nisn' => '0062400020', 'nama' => 'Mufliha Hafsyah Shahieza', 'jk' => 'P', 'tahun_lulus' => 2024, 'pt' => 'Politeknik Negeri Malang', 'strata' => 'D4', 'prodi' => 'Teknik Informatika', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 88.70, 'utbk' => 610.68, 'kipk' => true, 'wa' => '089638850309'],

        // === ANGKATAN 2024/2025 (SNBP & SNBT + SKOR UTBK ASLI) ===
        ['nisn' => '0072500001', 'nama' => 'Ayasha Adhia Zahra', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknik Sipil', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 94.10, 'utbk' => null, 'kipk' => false, 'wa' => '087747400725'],
        ['nisn' => '0072500002', 'nama' => 'Firdhaus Nur Muna\'imah', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Teknik Geofisika', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.40, 'utbk' => null, 'kipk' => false, 'wa' => '085755507904'],
        ['nisn' => '0072500003', 'nama' => 'Felicitas Apriliano', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Perpajakan', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.90, 'utbk' => null, 'kipk' => false, 'wa' => '0895399467999'],
        ['nisn' => '0072500004', 'nama' => 'Muhammad Arsa Wijaya', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Airlangga', 'strata' => 'S1', 'prodi' => 'Teknik Robotika dan Kecerdasan Buatan', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 93.00, 'utbk' => null, 'kipk' => false, 'wa' => '085784313019'],
        ['nisn' => '0072500005', 'nama' => 'Khayla Rahma Cahyani', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Ekonomi, Keuangan dan Perbankan', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 92.40, 'utbk' => null, 'kipk' => true, 'wa' => '082132377191'],
        ['nisn' => '0072500006', 'nama' => 'Rajwa Belva Parahita', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Administrasi Bisnis', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 91.90, 'utbk' => null, 'kipk' => false, 'wa' => '089610312520'],
        ['nisn' => '0072500007', 'nama' => 'Sevia Brilliyantika Wahyudi', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Ilmu Gizi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 91.70, 'utbk' => null, 'kipk' => false, 'wa' => '082232725934'],
        ['nisn' => '0072500008', 'nama' => 'Rafael Dimas Cahyo Laksono', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Politeknik Negeri Malang', 'strata' => 'D4', 'prodi' => 'Teknik Informatika', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 91.50, 'utbk' => null, 'kipk' => false, 'wa' => '085156759719'],
        ['nisn' => '0072500009', 'nama' => 'Talitha Aswinaura Ashari', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Institut Teknologi Sepuluh Nopember', 'strata' => 'S1', 'prodi' => 'Teknik Geomatika', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 91.10, 'utbk' => null, 'kipk' => false, 'wa' => '085704000401'],
        ['nisn' => '0072500010', 'nama' => 'Humaira Garatri Arumputri', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Airlangga', 'strata' => 'S1', 'prodi' => 'Psikologi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 90.90, 'utbk' => null, 'kipk' => false, 'wa' => '082143003150'],
        ['nisn' => '0072500011', 'nama' => 'Ayesha Nadzira Setiawan', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Institut Pertanian Bogor', 'strata' => 'S1', 'prodi' => 'Manajemen', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 89.60, 'utbk' => null, 'kipk' => true, 'wa' => '085815764071'],
        ['nisn' => '0072500012', 'nama' => 'Arifka Dyah Pradita', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Jember', 'strata' => 'S1', 'prodi' => 'Pendidikan Kedokteran Gigi', 'jalur' => 'SNBP', 'pil' => 1, 'rapor' => 89.10, 'utbk' => null, 'kipk' => false, 'wa' => '082337028400'],
        ['nisn' => '0072500013', 'nama' => 'Hasan Baidhowi', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Negeri Yogyakarta', 'strata' => 'S1', 'prodi' => 'Teknik Industri', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 92.50, 'utbk' => 771.14, 'kipk' => false, 'wa' => '0881026446832'],
        ['nisn' => '0072500014', 'nama' => 'Muhammad Rizky Adetya Aji', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Institut Pertanian Bogor', 'strata' => 'S1', 'prodi' => 'Aktuaria', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 92.20, 'utbk' => 750.50, 'kipk' => false, 'wa' => '081330950427'],
        ['nisn' => '0072500015', 'nama' => 'Faeyzar Ahnaf Musyarri', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Institut Teknologi Sepuluh Nopember', 'strata' => 'S1', 'prodi' => 'Teknik Informatika', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 92.00, 'utbk' => 748.84, 'kipk' => false, 'wa' => '088235396420'],
        ['nisn' => '0072500016', 'nama' => 'Muhammad Putra Anandra', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Institut Teknologi Sepuluh Nopember', 'strata' => 'S1', 'prodi' => 'Teknik Elektro', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.80, 'utbk' => 744.74, 'kipk' => false, 'wa' => '08990402590'],
        ['nisn' => '0072500017', 'nama' => 'Raviv Herdiansyah', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Indonesia', 'strata' => 'S1', 'prodi' => 'Manajemen', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.60, 'utbk' => 721.00, 'kipk' => false, 'wa' => '082233966506'],
        ['nisn' => '0072500018', 'nama' => 'Callista Airis Putri', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Perencanaan Wilayah Kota', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 91.40, 'utbk' => 719.04, 'kipk' => false, 'wa' => '082140557575'],
        ['nisn' => '0072500019', 'nama' => 'Satria Zaki Amiruddin', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Indonesia', 'strata' => 'S1', 'prodi' => 'Teknik Metalurgi dan Material', 'jalur' => 'SNBT', 'pil' => 2, 'rapor' => 91.20, 'utbk' => 714.93, 'kipk' => true, 'wa' => '089615262134'],
        ['nisn' => '0072500020', 'nama' => 'Ananditha Prajna Widyadari Ismawanto', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Bioteknologi', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 90.80, 'utbk' => 689.87, 'kipk' => true, 'wa' => '0895337261757'],
        ['nisn' => '0072500021', 'nama' => 'Sabila Az Zahro', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Farmasi', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 90.70, 'utbk' => 685.88, 'kipk' => false, 'wa' => '085755558807'],
        ['nisn' => '0072500022', 'nama' => 'Disma Mutia Hardianti', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'UIN Maulana Malik Ibrahim Malang', 'strata' => 'S1', 'prodi' => 'Pendidikan Dokter', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 90.60, 'utbk' => 680.66, 'kipk' => false, 'wa' => '085731265464'],
        ['nisn' => '0072500023', 'nama' => 'Maundri Aji Nugraha', 'jk' => 'L', 'tahun_lulus' => 2025, 'pt' => 'Universitas Negeri Malang', 'strata' => 'S1', 'prodi' => 'Teknik Informatika', 'jalur' => 'SNBT', 'pil' => 2, 'rapor' => 90.40, 'utbk' => 679.01, 'kipk' => false, 'wa' => '081339118736'],
        ['nisn' => '0072500024', 'nama' => 'Thanisa Gelsi Laiqa Azura', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Brawijaya', 'strata' => 'S1', 'prodi' => 'Hubungan Internasional', 'jalur' => 'SNBT', 'pil' => 1, 'rapor' => 90.10, 'utbk' => 669.43, 'kipk' => false, 'wa' => '082127238856'],
        ['nisn' => '0072500025', 'nama' => 'Humaira Nur Santoso', 'jk' => 'P', 'tahun_lulus' => 2025, 'pt' => 'Universitas Airlangga', 'strata' => 'S1', 'prodi' => 'Bahasa dan Sastra Jepang', 'jalur' => 'SNBT', 'pil' => 2, 'rapor' => 89.80, 'utbk' => 647.19, 'kipk' => false, 'wa' => '081235818404'],
    ],
];
