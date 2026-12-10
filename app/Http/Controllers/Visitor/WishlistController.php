<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Wishlist pengguna sendiri (hanya baris `user_id = @app_uid`). */
class WishlistController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('Pengunjung/Wishlist', [
            'live' => VisitorData::event()['day'] !== null,
            // Untuk filter kategori (disaring di browser: wishlist milik sendiri, jumlahnya kecil).
            'categories' => VisitorData::categories(),
            'products' => VisitorData::products(
                $request->user(),
                'exists (select 1 from wishlist_items w where w.product_id = p.id and w.user_id = @app_uid)',
            ),
        ]);
    }
}
