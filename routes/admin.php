<?php

use App\Http\Controllers\Admin\BusinessController;
use App\Http\Controllers\Admin\BusinessMetricsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VoucherRecapController;
use Illuminate\Support\Facades\Route;

/*
| Area ADMIN & KOORDINATOR. Pemilik file: sesi admin.
| Sudah otomatis: prefix /admin, nama route admin.*, middleware auth + role:admin,coordinator.
| Koordinator (dosen) HANYA melihat: setiap aksi ubah wajib ->middleware('role:admin')
| dan dicek ulang di controller.
*/

// Beranda admin = daftar bisnis + ringkasan (seperti versi Next.js).
Route::get('/', [BusinessController::class, 'index'])->name('dashboard');
Route::get('/bisnis', fn () => redirect()->route('admin.dashboard'))->name('businesses.index');
Route::get('/bisnis/{business}/metrik', [BusinessMetricsController::class, 'show'])->whereUuid('business')->name('businesses.metrics');
Route::get('/pengguna', [UserController::class, 'index'])->name('users.index');
Route::get('/pengunjung', [UserController::class, 'visitors'])->name('visitors.index');
Route::get('/voucher', [VoucherRecapController::class, 'index'])->name('vouchers.index');

Route::middleware('role:admin')->group(function () {
    Route::post('/bisnis', [BusinessController::class, 'store'])->name('businesses.store');
    Route::patch('/bisnis/{business}', [BusinessController::class, 'update'])->whereUuid('business')->name('businesses.update');
    Route::patch('/bisnis/{business}/visibilitas', [BusinessController::class, 'visibility'])->whereUuid('business')->name('businesses.visibility');

    Route::post('/pengguna/{user}/reset-password', [UserController::class, 'resetPassword'])->whereUuid('user')->name('users.reset-password');
});
