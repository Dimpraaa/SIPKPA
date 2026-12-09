<?php

use App\Http\Controllers\AngkatanController;
use App\Http\Controllers\AturanEvaluasiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EvaluasiController;
use App\Http\Controllers\KhsController;
use App\Http\Controllers\KurikulumController;
use App\Http\Controllers\LaporanPesertaController;
use App\Http\Controllers\PenilaianImportController;
use App\Http\Controllers\PesertaController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'auth.login')->middleware('guest');
Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', 'role:admin_akademik,manajemen'])->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/angkatan', [AngkatanController::class, 'index'])->name('angkatan.index');
    Route::get('/kurikulum', [KurikulumController::class, 'index'])->name('kurikulum.index');
    Route::get('/peserta', [PesertaController::class, 'index'])->name('peserta.index');
    Route::get('/aturan', [AturanEvaluasiController::class, 'index'])->name('aturan.index');
    Route::get('/evaluasi', [EvaluasiController::class, 'index'])->name('evaluasi.index');
    Route::get('/laporan/berisiko', [LaporanPesertaController::class, 'berisiko'])->name('laporan.berisiko');
    Route::get('/laporan/berisiko/{format}', [LaporanPesertaController::class, 'exportBerisiko'])->whereIn('format', ['pdf', 'excel'])->name('laporan.berisiko.export');
    Route::get('/laporan/rekap', [LaporanPesertaController::class, 'rekap'])->name('laporan.rekap');
    Route::get('/laporan/rekap/{format}', [LaporanPesertaController::class, 'exportRekap'])->whereIn('format', ['pdf', 'excel'])->name('laporan.rekap.export');
    Route::get('/peserta/{peserta}/khs', KhsController::class)->name('peserta.khs');

    Route::middleware('role:admin_akademik')->group(function (): void {
        Route::resource('kurikulum', KurikulumController::class)->except(['index', 'show'])->parameters(['kurikulum' => 'kurikulum']);
        Route::resource('angkatan', AngkatanController::class)->except(['index', 'show'])->parameters(['angkatan' => 'angkatan']);
        Route::get('/penilaian/import', [PenilaianImportController::class, 'create'])->name('penilaian.import');
        Route::post('/penilaian/import', [PenilaianImportController::class, 'store'])->name('penilaian.import.store');
        Route::get('/penilaian/template', [PenilaianImportController::class, 'template'])->name('penilaian.template');
        Route::resource('peserta', PesertaController::class)->except(['index', 'show'])->parameters(['peserta' => 'peserta']);
        Route::post('/peserta/{peserta}/evaluasi', [EvaluasiController::class, 'peserta'])->name('evaluasi.peserta');
        Route::post('/angkatan/{angkatan}/evaluasi', [EvaluasiController::class, 'angkatan'])->name('evaluasi.angkatan');
        Route::post('/angkatan/{angkatan}/versi-aturan', [AturanEvaluasiController::class, 'storeVersi'])->name('versi-aturan.store');
        Route::patch('/versi-aturan/{versi}/aktifkan', [AturanEvaluasiController::class, 'activateVersi'])->name('versi-aturan.activate');
        Route::get('/versi-aturan/{versi}/aturan/create', [AturanEvaluasiController::class, 'create'])->name('aturan.create');
        Route::post('/versi-aturan/{versi}/aturan', [AturanEvaluasiController::class, 'store'])->name('aturan.store');
        Route::get('/aturan/{aturan}/edit', [AturanEvaluasiController::class, 'edit'])->name('aturan.edit');
        Route::put('/aturan/{aturan}', [AturanEvaluasiController::class, 'update'])->name('aturan.update');
        Route::patch('/aturan/{aturan}/status', [AturanEvaluasiController::class, 'toggle'])->name('aturan.toggle');
    });
    Route::get('/peserta/{peserta}', [PesertaController::class, 'show'])->name('peserta.show');
    Route::get('/angkatan/{angkatan}', [AngkatanController::class, 'show'])->name('angkatan.show');
    Route::get('/kurikulum/{kurikulum}', [KurikulumController::class, 'show'])->name('kurikulum.show');
});
