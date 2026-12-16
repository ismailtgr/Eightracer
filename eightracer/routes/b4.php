<?php

use App\Http\Controllers\Api\AdminScholarshipCatalogController;
use App\Http\Controllers\Api\AlumniAdmissionEditorController;
use App\Http\Controllers\Api\AlumniBulkImportController;
use App\Http\Controllers\Api\AlumniDirectoryController;
use App\Http\Controllers\Api\AlumniProgressController;
use App\Http\Controllers\Api\AlumniProgressEditorController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\BasisDataBeasiswaController;
use App\Http\Controllers\Api\BulkImportController;
use App\Http\Controllers\Api\FinancialDashboardController;
use App\Http\Controllers\Api\RekomendasiBeasiswaController;
use App\Http\Controllers\Api\ScholarshipPatternController;
use App\Http\Controllers\Api\ScholarshipChatController;
use App\Http\Controllers\Api\ScholarshipSourceController;
use App\Http\Controllers\Api\SchoolScholarshipAnalyticsController;
use App\Http\Controllers\Api\SchoolEligibilityController;
use App\Http\Controllers\Api\StudentScholarshipCatalogController;
use App\Http\Controllers\Api\StudyTracerController;
use App\Http\Middleware\RequireStudent;
use Illuminate\Support\Facades\Route;
Route::middleware(['auth:sanctum', 'token.lifetime', 'throttle:api'])->group(function () {
    Route::middleware('role:siswa,administrator,guru')->group(function () {
        Route::get('/beasiswa-siswa', [StudentScholarshipCatalogController::class, 'index']);
        Route::get('/beasiswa-siswa/{beasiswa}', [StudentScholarshipCatalogController::class, 'show'])->whereNumber('beasiswa');
    });

    Route::middleware(RequireStudent::class)->group(function () {
        Route::get('/jejak-alumni', [StudyTracerController::class, 'studentIndex']);
        Route::get('/jejak-alumni/{id}', [StudyTracerController::class, 'studentShow'])->whereNumber('id');
        Route::get('/pola-alumni', [ScholarshipPatternController::class, 'published']);
        Route::get('/eligibilitas/saya', [SchoolEligibilityController::class, 'mine']);
        Route::get('/rekomendasi-beasiswa/saya', [RekomendasiBeasiswaController::class, 'mine']);
        Route::post('/rekomendasi-beasiswa/saya/generate', [RekomendasiBeasiswaController::class, 'generateMine'])->middleware('throttle:5,1');
        Route::post('/chat-beasiswa', [ScholarshipChatController::class, 'mine'])->middleware('throttle:scholarship-chat');

    });

    Route::middleware('administrator')->group(function () {
        Route::get('/b4/alumni', [AlumniDirectoryController::class, 'index']);
        Route::get('/b4/alumni/{id}', [AlumniDirectoryController::class, 'show'])->whereNumber('id');
        Route::post('/alumni/bulk-import', [AlumniBulkImportController::class, 'import']);
        Route::post('/alumni/bulk-workbook', [AlumniBulkImportController::class, 'importWorkbook']);
        Route::get('/alumni/progress', [AlumniProgressController::class, 'index']);
        Route::get('/alumni/{siswa}/progress', [AlumniProgressController::class, 'showBySiswa'])->whereNumber('siswa');
        Route::get('/alumni/{siswa}/timeline', [AlumniProgressController::class, 'timeline'])->whereNumber('siswa');
        Route::patch('/alumni/{id}/publication', [StudyTracerController::class, 'publish'])->whereNumber('id');
        Route::patch('/alumni-progress/{id}/publication', [StudyTracerController::class, 'publishProgress'])->whereNumber('id');
        Route::put('/alumni/{id}/admission', [AlumniAdmissionEditorController::class, 'update'])->whereNumber('id');
        Route::get('/alumni/{id}/progress-template', [AlumniProgressEditorController::class, 'template'])->whereNumber('id');
        Route::post('/alumni/{id}/college-progress', [AlumniProgressEditorController::class, 'save'])->whereNumber('id');
        Route::put('/alumni/{id}/college-progress/{progress}', [AlumniProgressEditorController::class, 'save'])->whereNumber(['id', 'progress']);
        Route::delete('/alumni/{id}/college-progress/{progress}', [AlumniProgressEditorController::class, 'archive'])->whereNumber(['id', 'progress']);
        Route::post('/alumni/{id}/progress-imports', [AlumniProgressEditorController::class, 'preview'])->whereNumber('id')->middleware('throttle:bulk-preview');
        Route::post('/alumni/{id}/progress-imports/{batch}/commit', [AlumniProgressEditorController::class, 'commit'])->whereNumber('id')->whereUuid('batch')->middleware('throttle:bulk-commit');
        Route::get('/riwayat-beasiswa-sumber', [ScholarshipSourceController::class, 'index']);
        Route::get('/riwayat-beasiswa-sumber/ringkasan', [ScholarshipSourceController::class, 'summary']);
        Route::patch('/siswa/{siswa}/izin-analitik', [ScholarshipPatternController::class, 'consent'])->whereNumber('siswa');
        Route::get('/analitik-beasiswa/pola', [ScholarshipPatternController::class, 'cohorts']);
        Route::post('/analitik-beasiswa/pola', [ScholarshipPatternController::class, 'create']);
        Route::patch('/analitik-beasiswa/pola/{id}/publikasi', [ScholarshipPatternController::class, 'publish'])->whereNumber('id');
        Route::get('/analitik-beasiswa', [AnalyticsController::class, 'index']);
        Route::get('/analitik-beasiswa/export', [AnalyticsController::class, 'export']);
        Route::get('/analitik-beasiswa/sekolah', [SchoolScholarshipAnalyticsController::class, 'index']);
        Route::get('/analitik-beasiswa/sekolah/pdf', [SchoolScholarshipAnalyticsController::class, 'pdf'])->middleware('throttle:book-pdf');
        Route::get('/dashboard/ukt-ipk', [FinancialDashboardController::class, 'index']);
        Route::get('/buku-alumni/pdf', [FinancialDashboardController::class, 'book'])->middleware('throttle:book-pdf');
        Route::get('/beasiswa', [BasisDataBeasiswaController::class, 'index']);
        Route::get('/beasiswa/{beasiswa}', [BasisDataBeasiswaController::class, 'show'])->whereNumber('beasiswa');
        Route::post('/beasiswa', [BasisDataBeasiswaController::class, 'store']);
        Route::post('/beasiswa/bulk', [BasisDataBeasiswaController::class, 'bulk']);
        Route::put('/beasiswa/{beasiswa}', [BasisDataBeasiswaController::class, 'update'])->whereNumber('beasiswa');
        Route::post('/beasiswa/{beasiswa}/activate', [BasisDataBeasiswaController::class, 'activate'])->whereNumber('beasiswa');
        Route::delete('/beasiswa/{beasiswa}', [BasisDataBeasiswaController::class, 'archive'])->whereNumber('beasiswa');
        Route::get('/rekomendasi-program', [AdminScholarshipCatalogController::class, 'index']);
        Route::get('/program-eligibilitas', [SchoolEligibilityController::class, 'index']);
        Route::post('/program-eligibilitas', [SchoolEligibilityController::class, 'save']);
        Route::put('/program-eligibilitas/{id}', [SchoolEligibilityController::class, 'save'])->whereNumber('id');
        Route::delete('/program-eligibilitas/{id}', [SchoolEligibilityController::class, 'archive'])->whereNumber('id');
        Route::post('/program-eligibilitas/{id}/hitung', [SchoolEligibilityController::class, 'calculate'])->whereNumber('id');
        Route::get('/program-eligibilitas/{id}/hasil', [SchoolEligibilityController::class, 'results'])->whereNumber('id');
        Route::get('/rekomendasi-beasiswa/penerima', [RekomendasiBeasiswaController::class, 'recipients']);
        Route::get('/rekomendasi-beasiswa', [RekomendasiBeasiswaController::class, 'index']);
        Route::get('/rekomendasi-beasiswa/{rekomendasi}', [RekomendasiBeasiswaController::class, 'show'])->whereNumber('rekomendasi');
        Route::post('/siswa/{siswa}/rekomendasi-beasiswa/generate', [RekomendasiBeasiswaController::class, 'generate'])->whereNumber('siswa')->middleware('throttle:5,1');
        Route::post('/siswa/{siswa}/rekomendasi-beasiswa/save', [RekomendasiBeasiswaController::class, 'save'])->whereNumber('siswa')->middleware('throttle:10,1');
        Route::get('/siswa/{siswa}/rekomendasi-beasiswa/preview', [RekomendasiBeasiswaController::class, 'preview'])->whereNumber('siswa')->middleware('throttle:10,1');
        Route::patch('/rekomendasi-beasiswa/{rekomendasi}/review', [RekomendasiBeasiswaController::class, 'review'])->whereNumber('rekomendasi');
        Route::patch('/rekomendasi-beasiswa/{rekomendasi}/detail/{detail}', [RekomendasiBeasiswaController::class, 'updateDetail'])->whereNumber(['rekomendasi', 'detail']);
        Route::delete('/rekomendasi-beasiswa/{rekomendasi}/detail/{detail}', [RekomendasiBeasiswaController::class, 'deleteDetail'])->whereNumber(['rekomendasi', 'detail']);
        Route::post('/siswa/{siswa}/chat-beasiswa', [ScholarshipChatController::class, 'staff'])->whereNumber('siswa')->middleware('throttle:scholarship-chat');
        Route::get('/imports/templates/{module}', [BulkImportController::class, 'template']);
        Route::post('/imports', [BulkImportController::class, 'preview'])->middleware('throttle:bulk-preview');
        Route::get('/imports/{batch}', [BulkImportController::class, 'show'])->whereUuid('batch');
        Route::post('/imports/{batch}/commit', [BulkImportController::class, 'commit'])->whereUuid('batch')->middleware('throttle:bulk-commit');
    });
});
