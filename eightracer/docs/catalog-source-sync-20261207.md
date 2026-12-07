# Impor katalog sumber sekolah — 7 Desember 2026

Sepuluh program ditambahkan ke `basis_data_beasiswa` pada Supabase proyek `hitxegwqiezzomhibpwf` melalui terminal Antigravity. KIP-K yang sudah ada dipertahankan. Tidak ada penulisan ke Google Sheets atau data siswa/alumni.

Program baru (ID 17–26): Garuda, Bakti BCA, U-Go, ParagonCorp Scholarship Program, Unggulan, Hainan Provincial Government Scholarship, Mentor Scholarship BINUS, Bantuan Pendidikan Beasiswa Prestasi Akademik, BSI Scholarship Unggulan dan DUT-BGI Scholarship.

## Sumber dan normalisasi

- `database/data/scholarships/school-source-20261207.json` menyimpan salinan 15 kolom sumber, baris lanjutan, nilai asli dan metadata tanggal. Spreadsheet sekolah tetap tidak berubah.
- `database/data/scholarships/reconciled-20261207.json` menyimpan katalog internal, alias nama, ketentuan yang diperiksa, referensi dan catatan keterbatasan.
- Jenjang database memakai `SMA`, `Kuliah`, atau `Keduanya`; satuan durasi memakai huruf kecil. Kosong tidak dijadikan nol.
- Setiap program baru menyimpan baris sumber dan checksum dalam `official_policy.reconciliation`. DUT-BGI berasal dari laporan alumni, bukan baris katalog sumber.
- Baris contoh uji tidak diimpor. Riwayat alumni tidak digabungkan berdasarkan nama saja.
- Syarat sumber yang belum terverifikasi atau tidak didukung evaluator (misalnya IQ, IELTS, SAT dan IPS) dipertahankan dalam data sumber/pemeriksaan manual. IPS tidak diubah menjadi IPK. Jalur alternatif tidak digabungkan sebagai kewajiban bersama.

## Perintah

Dari direktori aplikasi Laravel:

```powershell
.\php-project.ps1 artisan scholarships:sync-school-catalog
.\php-project.ps1 artisan scholarships:sync-school-catalog --commit=<id-pratinjau> --digest=<digest-pratinjau>
```

Perintah pertama hanya membuat pratinjau privat, berlaku 24 jam. Commit memeriksa digest, checksum sumber dan snapshot katalog dalam transaksi. Cadangan disimpan sebelum commit. Pencocokan ambigu atau perubahan data setelah pratinjau menghentikan impor. Menjalankan pratinjau ulang pada katalog yang sudah diimpor mempertahankan program yang ada, bukan menggandakannya. Perubahan terhadap program lama memerlukan koreksi tersendiri.

Ini jalur data internal yang dikurasi dalam repositori, bukan endpoint unggah. Proteksi ClamAV pada unggahan pengguna tidak diubah.

## Integrasi aplikasi dan ML

Katalog admin memakai API untuk sesi staf yang terautentikasi. Tampilan anonim masih menggunakan demo yang sudah ada; masuk sebagai admin untuk melihat data Supabase.

`ScholarshipCatalogDocument` menyediakan nama, penyelenggara dan deskripsi untuk TF-IDF/cosine. Identitas alumni dan catatan mentah tidak masuk korpus. Jadwal dan persyaratan tetap diperiksa terpisah; program dengan pendaftaran yang sudah berakhir tidak masuk rekomendasi aktif. Pemeriksaan manual tetap berstatus belum diketahui, bukan otomatis memenuhi.

Pemeriksaan langsung setelah impor: 21 entri, 20 aktif, 0 duplikat, dan semua atribut katalog lama sama dengan cadangan. Korpus rekomendasi yang belum melewati tanggal tutup berisi 14 dokumen; model berstatus `ready`. Kemiripan isi bukan peluang diterima.

Validasi lokal: 21 tes / 177 assertions pada sinkronisasi sumber, metadata resmi, API ML dan katalog siswa, seluruhnya lulus. Tes memakai SQLite in-memory.
