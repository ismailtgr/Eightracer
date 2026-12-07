# Progres alumni dan durasi beasiswa per penerima

Keterangan masa penerimaan beasiswa kini didukung melalui `keterangan_durasi_beasiswa` pada impor modul `financial`. Kolom ini opsional dan memerlukan `beasiswa_id` yang valid. API progres menggunakan `beasiswa[].keterangan_durasi`.

Keterangan disimpan dalam `alumni_progress_beasiswa.beasiswa_snapshot.keterangan_durasi`, bukan pada durasi umum katalog. Tidak diperlukan migrasi atau perubahan struktur Supabase. Keterangan berupa teks sumber; awal semester, kelanjutan pendanaan, atau durasi kontrak tidak ditebak.

Koreksi membuat revisi progres baru. Keterangan yang sudah tercatat dipertahankan apabila koreksi tidak mengirim kolom tersebut; nilai `null` eksplisit dapat mengosongkannya. Progres dan beasiswa tetap terikat pada `siswa_id` serta `study_tracer_id` yang sama. Pembaruan satu penerimaan tidak mengisi penerimaan lain milik alumni tersebut.

## Rekonsiliasi sumber respons

Respons pengguna berisi 31 baris, mencakup 30 alumni unik dan satu respons berulang. Pencocokan memakai identitas yang diperiksa bersama tahun lulus, kampus dan program studi; hasil akhirnya menggunakan ID database. Atas arahan pengguna, identitas/prodi/tahun lulus database dipertahankan. Entri yang belum mempunyai identitas atau penerimaan PT yang cocok tidak dipaksakan ke penerimaan lain.

Impor ke Supabase selesai dan diverifikasi: 24 progres, tujuh relasi beasiswa dan tiga indikator penerima KIP-K. Enam alumni belum dapat dipetakan, dan satu respons duplikat tidak dimasukkan kembali. Kolom biaya kosong/rentang tidak diubah menjadi nol; biaya ma'had tidak dianggap IPI. Nol hanya dipakai ketika sumber menyatakannya secara eksplisit. Periode yang dilaporkan dipertahankan tanpa menebak tahun ajaran baru.

Pemeriksaan langsung mengonfirmasi nilai IPK/UKT/IPI, status KIP-K, ID alumni/penerimaan, tujuh keterangan durasi melalui proyeksi API, serta atribut penerimaan lama yang tetap sama. Respons duplikat menghasilkan satu progres aktif. Penerimaan lain milik alumni yang sama tidak ikut mendapat progres tersebut.

Salinan respons, hasil pencocokan, CSV, pratinjau, cadangan dan bukti penerapan disimpan privat di `.local/`; tidak ditambahkan ke Git. Spreadsheet sekolah tidak diubah. Impor memakai `BulkImportEngine`, pemindaian ClamAV, digest, masa berlaku 24 jam, pemeriksaan perubahan sumber, transaksi dan relasi audit `school_import_links`. Pengaturan publikasi/izin data tidak dinaikkan oleh impor.

## Verifikasi kode

23 tes / 199 assertions untuk durasi penerima, revisi progres, timeline dan daftar penerima lulus. Sepuluh tes / 76 assertions alur impor, rollback, pemindai, kepemilikan, format keuangan dan idempotensi juga lulus. Dua tes proyeksi/publikasi pada suite tambahan menghasilkan kegagalan yang sama ketika dijalankan dengan kode sebelum perubahan; keduanya bukan regresi dari penambahan durasi ini.
