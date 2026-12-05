<?php

use App\Http\Controllers\Api\AlumniImportController;
use App\Http\Controllers\Api\AuthController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AlumniFormController;
use App\Http\Controllers\Api\PerguruanTinggiController;
use App\Http\Controllers\Api\AlumniController;
use App\Http\Controllers\Api\AlumniStatistikController;
use App\Http\Controllers\Api\RasionalisasiController;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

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
    Route::get('/me', function (Request $request) {
        return $request->user();
    });

    Route::post('/alumni/import', [AlumniImportController::class, 'import']);
    Route::post('/rasionalisasi/hitung-ulang-ambang', [RasionalisasiController::class, 'hitungUlangAmbang']);
    Route::post('/rasionalisasi/hitung', [RasionalisasiController::class, 'hitung']);

    Route::get('/prodi', [RasionalisasiController::class, 'prodi']);
    Route::get('/rasionalisasi/profil', [RasionalisasiController::class, 'profil']);
    Route::get('/rasionalisasi/riwayat', [RasionalisasiController::class, 'riwayat']);
});
Route::prefix('alumni')->group(function () {
    Route::get('/', [AlumniController::class, 'index']);
    Route::get('/filter-options', [AlumniController::class, 'filterOptions']);
    Route::get('/{id}', [AlumniController::class, 'show']);
});

