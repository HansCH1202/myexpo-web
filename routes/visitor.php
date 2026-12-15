<?php

use App\Http\Controllers\Visitor\AccountController;
use App\Http\Controllers\Visitor\BusinessController;
use App\Http\Controllers\Visitor\CheckInController;
use App\Http\Controllers\Visitor\ExploreController;
use App\Http\Controllers\Visitor\HomeController;
use App\Http\Controllers\Visitor\MapController;
use App\Http\Controllers\Visitor\PollController;
use App\Http\Controllers\Visitor\ProductActionController;
use App\Http\Controllers\Visitor\RankingController;
use App\Http\Controllers\Visitor\TrackController;
use App\Http\Controllers\Visitor\VoucherController;
use App\Http\Controllers\Visitor\WishlistController;
use App\Http\Controllers\Visitor\WrappedController;
use Illuminate\Support\Facades\Route;

/*
| Area PENGUNJUNG (dan tamu). Pemilik file: sesi pengunjung.
| Halaman yang butuh login: taruh di grup middleware('auth').
| Tamu hanya MEMBACA data publik; semua aksi ada di grup auth.
*/

Route::get('/', HomeController::class)->name('home');
Route::get('/jelajahi', ExploreController::class)->name('explore');
Route::get('/ranking', RankingController::class)->name('ranking');
Route::get('/peta', MapController::class)->name('map');
Route::get('/aktivitas', [VoucherController::class, 'index'])->name('activity');
Route::get('/bisnis/{slug}', BusinessController::class)->where('slug', '[a-z0-9-]{1,100}')->name('business');
// Hitungan kunjungan profil & tombol Bagikan (tamu boleh; dihitung sekali per orang per hari).
Route::controller(TrackController::class)->prefix('bisnis/{slug}')->where(['slug' => '[a-z0-9-]{1,100}'])
    ->middleware('throttle:30,1')->group(function () {
        Route::post('/kunjungan', 'view')->name('business.view');
        Route::post('/bagikan', 'share')->name('business.share');
    });

Route::middleware('auth')->group(function () {
    Route::get('/akun', [AccountController::class, 'show'])->name('account');
    Route::patch('/akun', [AccountController::class, 'update'])->name('account.update');

    Route::get('/wishlist', WishlistController::class)->name('wishlist');

    // Expo Wrapped: rute stan milik pengunjung sendiri, terbuka setelah 10 stan.
    Route::get('/aktivitas/wrapped', WrappedController::class)->name('wrapped');

    Route::controller(ProductActionController::class)->prefix('produk/{product}')->whereUuid('product')
        ->middleware('throttle:60,1')->group(function () {
            Route::post('/upvote', 'upvote')->name('product.upvote');
            Route::delete('/upvote', 'removeUpvote')->name('product.upvote.remove');
            Route::post('/wishlist', 'wish')->name('product.wish');
            Route::delete('/wishlist', 'removeWish')->name('product.wish.remove');
        });

    Route::post('/voucher/{voucher}/klaim', [VoucherController::class, 'claim'])->whereUuid('voucher')
        ->middleware('throttle:20,1')->name('voucher.claim');

    // Check-in: halaman tujuan QR stan butuh login (tamu diarahkan ke /masuk lalu kembali ke sini).
    Route::get('/pindai', [CheckInController::class, 'scan'])->name('scan');
    Route::get('/c/{stand}', [CheckInController::class, 'show'])->where('stand', '([A-Za-z]|[Aa][A-La-l])[12]')->name('checkin.show');
    Route::post('/c/{stand}', [CheckInController::class, 'store'])->where('stand', '([A-Za-z]|[Aa][A-La-l])[12]')
        ->middleware('throttle:30,1')->name('checkin.store');

    Route::post('/polling/{post}', PollController::class)->whereUuid('post')->middleware('throttle:30,1')->name('poll.vote');
});
