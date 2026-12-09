<?php

use App\Http\Controllers\Api\Admin\FeedbackStrategiController;
use App\Http\Controllers\Api\Admin\GuruBkController;
use App\Http\Controllers\Api\Admin\ManajemenDataController;
use App\Http\Controllers\Api\Admin\RekomendasiMapelController;
use App\Http\Controllers\Api\Admin\ValidasiRekomendasiController;
use App\Http\Controllers\Api\Admin\WaliKelasController;
use App\Http\Controllers\Api\AlumniImportController;
use App\Http\Controllers\Api\AsesmenImportController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\SchoolAuthController;
use App\Http\Controllers\Api\NilaiRaporImportController;
use App\Http\Controllers\Api\Siswa\DirektoriSiswaController;
use App\Http\Controllers\Api\Siswa\EvaluasiNilaiController;
use App\Http\Controllers\Api\Siswa\ProfilSiswaController;
use App\Http\Controllers\Api\Siswa\RekomendasiMapelSiswaController;
use App\Http\Controllers\Api\SiswaImportController;
use App\Http\Controllers\Api\WaliKelas\PemantauanKelasWaliController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AlumniFormController;
use App\Http\Controllers\Api\PerguruanTinggiController;
use App\Http\Controllers\Api\AlumniController;
use App\Http\Controllers\Api\AlumniStatistikController;
use App\Http\Controllers\Api\RasionalisasiController;

Route::post('/register',         [SchoolAuthController::class, 'register']);
Route::post('/login',            [SchoolAuthController::class, 'login'])->name('login');
Route::get('/auth/daftar-siswa', [SchoolAuthController::class, 'daftarSiswa']);

Route::get('/perguruan-tinggi', [PerguruanTinggiController::class, 'index']);
Route::get('/alumni/statistik', [AlumniStatistikController::class, 'index']);

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('alumni-form')->group(function () {
        Route::get('/status', [AlumniFormController::class, 'status']);
        Route::post('/step-1', [AlumniFormController::class, 'submitStep1']);
        Route::post('/step-2', [AlumniFormController::class, 'submitStep2']);

        Route::get('/daftar-ptn', [AlumniFormController::class, 'daftarPtn']);
        Route::get('/snbp', [AlumniFormController::class, 'showSnbp']);
        Route::post('/snbp', [AlumniFormController::class, 'submitSnbp']);
    });
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me',      [SchoolAuthController::class, 'me']);
});

Route::middleware(['auth:sanctum', 'role:administrator,guru'])->group(function () {

    Route::post('/siswa/import',                                        [SiswaImportController::class, 'import']);
    Route::post('/nilai-rapor/import',                                  [NilaiRaporImportController::class, 'import']);
    Route::post('/asesmen/import',                                      [AsesmenImportController::class, 'import']);
    Route::get('/admin/manajemen-data/siswa',                           [ManajemenDataController::class, 'index']);
    Route::get('/admin/manajemen-data/siswa/{siswa}',                   [ManajemenDataController::class, 'show']);
    Route::put('/admin/manajemen-data/siswa/{siswa}/pindah-kelas',      [ManajemenDataController::class, 'pindahKelas']);

    Route::get('/admin/dashboard-konseling',                            [RekomendasiMapelController::class, 'dashboard']);
    Route::get('/admin/rekomendasi',                                    [RekomendasiMapelController::class, 'index']);
    Route::post('/admin/rekomendasi/generate-all',                      [RekomendasiMapelController::class, 'generateAll']);
    Route::get('/admin/rekomendasi/item/{rekomendasi}',                 [RekomendasiMapelController::class, 'showItem']);
    Route::put('/admin/rekomendasi/item/{rekomendasi}',                 [RekomendasiMapelController::class, 'updateDraf']);
    Route::get('/admin/rekomendasi/{siswa}',                            [RekomendasiMapelController::class, 'show']);
    Route::post('/admin/rekomendasi/{siswa}/generate',                  [RekomendasiMapelController::class, 'generate']);

    Route::get('/admin/validasi-rekomendasi',                           [ValidasiRekomendasiController::class, 'index']);
    Route::post('/admin/validasi-rekomendasi/validasi-massal',          [ValidasiRekomendasiController::class, 'validasiMassal']);
    Route::get('/admin/validasi-rekomendasi/{siswa}',                   [ValidasiRekomendasiController::class, 'show']);
    Route::put('/admin/validasi-rekomendasi/{siswa}/draft',             [ValidasiRekomendasiController::class, 'simpanDraft']);
    Route::post('/admin/validasi-rekomendasi/{siswa}/validasi-kunci',   [ValidasiRekomendasiController::class, 'validasiDanKunci']);
    Route::post('/admin/validasi-rekomendasi/{siswa}/buka-kunci',       [ValidasiRekomendasiController::class, 'bukaKunci']);

    Route::get('/admin/guru-bk',                                        [GuruBkController::class, 'index']);
    Route::post('/admin/guru-bk',                                       [GuruBkController::class, 'store']);
    Route::get('/admin/guru-bk/{guru}',                                 [GuruBkController::class, 'show']);
    Route::put('/admin/guru-bk/{guru}',                                 [GuruBkController::class, 'update']);
    Route::post('/admin/guru-bk/{guru}',                                [GuruBkController::class, 'update']);
    Route::delete('/admin/guru-bk/{guru}/foto',                         [GuruBkController::class, 'hapusFoto']);
    Route::delete('/admin/guru-bk/{guru}',                              [GuruBkController::class, 'destroy']);

    Route::get('/admin/feedback-strategi',                              [FeedbackStrategiController::class, 'index']);
    Route::get('/admin/feedback-strategi/{siswa}',                      [FeedbackStrategiController::class, 'show']);
    Route::post('/admin/feedback-strategi/{siswa}/simpan',              [FeedbackStrategiController::class, 'simpanFeedback']);
    Route::post('/admin/feedback-strategi/{siswa}/lewati',              [FeedbackStrategiController::class, 'lewati']);
    Route::delete('/admin/feedback-strategi/item/{catatanBimbingan}',   [FeedbackStrategiController::class, 'destroy']);

    Route::get('/admin/wali-kelas',                                     [WaliKelasController::class, 'index']);
    Route::post('/admin/wali-kelas',                                    [WaliKelasController::class, 'store']);
    Route::get('/admin/wali-kelas/{guru}',                              [WaliKelasController::class, 'show']);
    Route::put('/admin/wali-kelas/{guru}',                              [WaliKelasController::class, 'update']);
    Route::post('/admin/wali-kelas/{guru}',                             [WaliKelasController::class, 'update']);
    Route::delete('/admin/wali-kelas/{guru}/foto',                      [WaliKelasController::class, 'hapusFoto']);
    Route::delete('/admin/wali-kelas/{guru}',                           [WaliKelasController::class, 'destroy']);
});

    Route::middleware(['auth:sanctum', 'role:siswa,administrator,guru', 'grade.access'])->group(function () {

    Route::get('/siswa/kontrol-akses',                                  [RekomendasiMapelSiswaController::class, 'kontrolAkses']);
    Route::get('/siswa/{siswa}/kontrol-akses',                          [RekomendasiMapelSiswaController::class, 'kontrolAkses']);

    Route::get('/siswa/profil',                                         [ProfilSiswaController::class, 'show']);
    Route::get('/siswa/{siswa}/profil',                                 [ProfilSiswaController::class, 'show']);

    Route::put('/siswa/profil',                                         [ProfilSiswaController::class, 'update']);
    Route::post('/siswa/profil',                                        [ProfilSiswaController::class, 'update']);
    Route::put('/siswa/{siswa}/profil',                                 [ProfilSiswaController::class, 'update']);
    Route::post('/siswa/{siswa}/profil',                                [ProfilSiswaController::class, 'update']);

    Route::post('/siswa/profil/foto',                                   [ProfilSiswaController::class, 'uploadFoto']);
    Route::delete('/siswa/profil/foto',                                 [ProfilSiswaController::class, 'hapusFoto']);
    Route::post('/siswa/{siswa}/profil/foto',                           [ProfilSiswaController::class, 'uploadFoto']);
    Route::delete('/siswa/{siswa}/profil/foto',                         [ProfilSiswaController::class, 'hapusFoto']);

    Route::post('/siswa/profil/keahlian',                               [ProfilSiswaController::class, 'simpanKeahlian']);
    Route::put('/siswa/profil/keahlian',                                [ProfilSiswaController::class, 'simpanKeahlian']);
    Route::delete('/siswa/profil/keahlian/{hobi}',                      [ProfilSiswaController::class, 'hapusKeahlian']);
    Route::post('/siswa/{siswa}/profil/keahlian',                       [ProfilSiswaController::class, 'simpanKeahlian']);
    Route::put('/siswa/{siswa}/profil/keahlian',                        [ProfilSiswaController::class, 'simpanKeahlian']);
    Route::delete('/siswa/{siswa}/profil/keahlian/{hobi}',              [ProfilSiswaController::class, 'hapusKeahlian']);

    Route::post('/siswa/profil/prestasi',                               [ProfilSiswaController::class, 'tambahPrestasi']);
    Route::post('/siswa/{siswa}/profil/prestasi',                       [ProfilSiswaController::class, 'tambahPrestasi']);
    Route::put('/siswa/profil/prestasi/{prestasi}',                     [ProfilSiswaController::class, 'updatePrestasi']);
    Route::delete('/siswa/profil/prestasi/{prestasi}',                  [ProfilSiswaController::class, 'hapusPrestasi']);

    Route::get('/siswa/evaluasi-nilai',                                 [EvaluasiNilaiController::class, 'index']);
    Route::get('/siswa/{siswa}/evaluasi-nilai',                         [EvaluasiNilaiController::class, 'index']);

    Route::middleware('grade.access:fase_f_input_mandiri')->group(function () {
        Route::post('/siswa/evaluasi-nilai/simpan-draft',               [EvaluasiNilaiController::class, 'simpanDraft']);
        Route::put('/siswa/evaluasi-nilai/simpan-draft',                [EvaluasiNilaiController::class, 'simpanDraft']);
        Route::post('/siswa/{siswa}/evaluasi-nilai/simpan-draft',       [EvaluasiNilaiController::class, 'simpanDraft']);
        Route::put('/siswa/{siswa}/evaluasi-nilai/simpan-draft',        [EvaluasiNilaiController::class, 'simpanDraft']);
        Route::post('/siswa/evaluasi-nilai/ajukan-validasi',            [EvaluasiNilaiController::class, 'ajukanValidasi']);
        Route::post('/siswa/{siswa}/evaluasi-nilai/ajukan-validasi',    [EvaluasiNilaiController::class, 'ajukanValidasi']);
        Route::put('/siswa/evaluasi-nilai/item/{nilaiRapor}/perbaiki',  [EvaluasiNilaiController::class, 'perbaikiNilai']);
        Route::post('/siswa/evaluasi-nilai/item/{nilaiRapor}/perbaiki', [EvaluasiNilaiController::class, 'perbaikiNilai']);
    });

    Route::get('/siswa/rekomendasi-mapel',                              [RekomendasiMapelSiswaController::class, 'index']);
    Route::get('/siswa/{siswa}/rekomendasi-mapel',                      [RekomendasiMapelSiswaController::class, 'index']);
    Route::get('/siswa/rekomendasi-mapel/detail/{rekomendasi}',         [RekomendasiMapelSiswaController::class, 'showDetail']);
    Route::get('/siswa/rekomendasi-mapel/surat-rekomendasi',            [RekomendasiMapelSiswaController::class, 'showSuratRekomendasi']);
    Route::get('/siswa/{siswa}/rekomendasi-mapel/surat-rekomendasi',    [RekomendasiMapelSiswaController::class, 'showSuratRekomendasi']);

    Route::get('/siswa/direktori',                                      [DirektoriSiswaController::class, 'index']);
    Route::get('/siswa/direktori/{id}',                                 [DirektoriSiswaController::class, 'show']);
});

Route::middleware(['auth:sanctum', 'role:guru,administrator'])->group(function () {

    Route::get('/wali-kelas/pemantauan-kelas',                          [PemantauanKelasWaliController::class, 'index']);
    Route::get('/wali-kelas/{guru}/pemantauan-kelas',                   [PemantauanKelasWaliController::class, 'index']);
    Route::get('/wali-kelas/siswa/{siswa}/profil-detail',               [PemantauanKelasWaliController::class, 'showProfilSiswa']);
    
    Route::get('/wali-kelas/validasi-nilai/{nilaiRapor}',               [PemantauanKelasWaliController::class, 'showValidasiItem']);
    Route::post('/wali-kelas/validasi-nilai/{nilaiRapor}/setujui',      [PemantauanKelasWaliController::class, 'setujuiNilai']);
    Route::put('/wali-kelas/validasi-nilai/{nilaiRapor}/setujui',       [PemantauanKelasWaliController::class, 'setujuiNilai']);
    Route::post('/wali-kelas/validasi-nilai/{nilaiRapor}/update-buku-rapor', [PemantauanKelasWaliController::class, 'updateBukuRapor']);
    Route::put('/wali-kelas/validasi-nilai/{nilaiRapor}/update-buku-rapor',  [PemantauanKelasWaliController::class, 'updateBukuRapor']);
    Route::post('/wali-kelas/validasi-nilai/{nilaiRapor}/minta-revisi', [PemantauanKelasWaliController::class, 'mintaRevisi']);
    Route::put('/wali-kelas/validasi-nilai/{nilaiRapor}/minta-revisi',  [PemantauanKelasWaliController::class, 'mintaRevisi']);
    Route::post('/wali-kelas/siswa/{siswa}/validasi-semua',             [PemantauanKelasWaliController::class, 'validasiSemuaNilaiSiswa']);

    Route::post('/alumni/import', [AlumniImportController::class, 'import']);
    Route::post('/rasionalisasi/hitung-ulang-ambang', [RasionalisasiController::class, 'hitungUlangAmbang']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/rasionalisasi/hitung', [RasionalisasiController::class, 'hitung']);
    Route::get('/prodi', [RasionalisasiController::class, 'prodi']);
    Route::get('/rasionalisasi/siswa', [RasionalisasiController::class, 'cariSiswa']);
    Route::get('/rasionalisasi/profil', [RasionalisasiController::class, 'profil']);
    Route::get('/rasionalisasi/riwayat', [RasionalisasiController::class, 'riwayat']);
});

Route::prefix('alumni')->group(function () {
    Route::get('/', [AlumniController::class, 'index']);
    Route::get('/filter-options', [AlumniController::class, 'filterOptions']);
    Route::get('/{id}', [AlumniController::class, 'show']);
});

require __DIR__.'/b4.php';
