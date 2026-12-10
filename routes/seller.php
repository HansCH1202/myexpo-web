<?php

use App\Http\Controllers\Seller\CashierController;
use App\Http\Controllers\Seller\DashboardController;
use App\Http\Controllers\Seller\PostController;
use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\Seller\ProfileController;
use App\Http\Controllers\Seller\QrController;
use App\Http\Controllers\Seller\SalesExportController;
use App\Http\Controllers\Seller\VoucherController;
use Illuminate\Support\Facades\Route;

/*
| Area PENJUAL.
| Sudah otomatis: prefix /penjual, nama route seller.*, middleware auth + role:seller
| (lihat routes/web.php). Controller TETAP wajib memastikan data yang disentuh milik
| bisnis penjual itu: setiap query menyaring `business_id = @app_biz` (MySQL tanpa RLS).
*/

Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

Route::get('/profil', [ProfileController::class, 'edit'])->name('profile.edit');
Route::post('/profil', [ProfileController::class, 'update'])->name('profile.update');
Route::patch('/status', [ProfileController::class, 'updateStatus'])->name('status.update');

Route::get('/produk', [ProductController::class, 'index'])->name('products.index');
Route::post('/produk', [ProductController::class, 'store'])->name('products.store');
Route::post('/produk/{product}', [ProductController::class, 'update'])->name('products.update');
Route::patch('/produk/{product}', [ProductController::class, 'flags'])->name('products.flags');
Route::delete('/produk/{product}', [ProductController::class, 'destroy'])->name('products.destroy');

Route::get('/voucher', [VoucherController::class, 'index'])->name('vouchers.index');
Route::post('/voucher', [VoucherController::class, 'store'])->name('vouchers.store');
Route::put('/voucher/{voucher}', [VoucherController::class, 'update'])->name('vouchers.update');
Route::patch('/voucher/{voucher}/aktif', [VoucherController::class, 'toggle'])->name('vouchers.toggle');
Route::delete('/voucher/{voucher}', [VoucherController::class, 'destroy'])->name('vouchers.destroy');

Route::get('/kasir', [CashierController::class, 'index'])->name('cashier.index');
Route::get('/kasir/export', SalesExportController::class)->name('cashier.export');
// Dibatasi supaya kode voucher tidak bisa ditebak dengan mencoba ribuan kode.
Route::post('/kasir/cek', [CashierController::class, 'lookup'])->middleware('throttle:30,1')->name('cashier.lookup');
Route::post('/kasir', [CashierController::class, 'store'])->name('cashier.store');
Route::post('/kasir/{sale}/batal', [CashierController::class, 'cancel'])->name('cashier.cancel');

Route::get('/qr', [QrController::class, 'show'])->name('qr');

Route::get('/postingan', [PostController::class, 'index'])->name('posts.index');
Route::post('/postingan', [PostController::class, 'store'])->name('posts.store');
Route::delete('/postingan/{post}', [PostController::class, 'destroy'])->whereUuid('post')->name('posts.destroy');
