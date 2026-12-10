<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisterController;
use Illuminate\Support\Facades\Route;

/*
| Route dibagi per area. Setiap area punya file sendiri supaya sesi pengembangan
| yang berbeda tidak menyentuh file yang sama:
|   routes/visitor.php  pengunjung (+ tamu)
|   routes/seller.php   penjual        -> prefix /penjual, middleware role:seller
|   routes/admin.php    admin/koordinator -> prefix /admin, middleware role:admin,coordinator
*/

Route::middleware('guest')->group(function () {
    Route::get('/masuk', [LoginController::class, 'show'])->name('login');
    Route::post('/masuk', [LoginController::class, 'store'])->name('login.store');
    Route::get('/daftar', [RegisterController::class, 'show'])->name('register');
    Route::post('/daftar', [RegisterController::class, 'store'])->name('register.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/keluar', LogoutController::class)->name('logout');
    Route::get('/akun/password', [PasswordController::class, 'edit'])->name('password.edit');
    Route::put('/akun/password', [PasswordController::class, 'update'])->name('password.update');
});

Route::prefix('penjual')->name('seller.')->middleware(['auth', 'role:seller'])
    ->group(base_path('routes/seller.php'));

Route::prefix('admin')->name('admin.')->middleware(['auth', 'role:admin,coordinator'])
    ->group(base_path('routes/admin.php'));

// Terakhir: halaman pengunjung memakai path di root (/, /jelajahi, /bisnis/{slug}, ...).
// Akun penjual tidak memakai sisi pengunjung (lihat KeepSellersOut).
Route::middleware('not-seller')->group(base_path('routes/visitor.php'));
