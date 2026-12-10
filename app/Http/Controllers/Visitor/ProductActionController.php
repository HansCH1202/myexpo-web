<?php

namespace App\Http\Controllers\Visitor;

use App\Http\Controllers\Controller;
use App\Services\Rules\Upvotes;
use App\Support\AppDb;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Upvote dan wishlist. Hanya untuk pengguna yang login (middleware `auth`).
 * Baris yang ditulis/dihapus selalu milik pengguna yang login (Upvotes memakai
 * id dari sesi, bukan dari input), dan Upvotes menolak upvote penjual ke
 * produk bisnisnya sendiri. Tambah/hapus dibuat terpisah (bukan toggle)
 * supaya klik ganda tidak membatalkan dirinya sendiri.
 */
class ProductActionController extends Controller
{
    public function upvote(Request $request, string $product): RedirectResponse
    {
        AppDb::asUser($request->user(), function (ConnectionInterface $db) use ($product) {
            self::ensureVisible($db, $product);
            Upvotes::add($db, $product);
        });
        VisitorData::forgetPopular();

        return back()->with('success', 'Upvote tercatat');
    }

    public function removeUpvote(Request $request, string $product): RedirectResponse
    {
        AppDb::asUser($request->user(), fn (ConnectionInterface $db) => Upvotes::remove($db, $product));
        VisitorData::forgetPopular();

        return back()->with('success', 'Upvote dibatalkan');
    }

    public function wish(Request $request, string $product): RedirectResponse
    {
        AppDb::asUser($request->user(), function (ConnectionInterface $db) use ($product) {
            self::ensureVisible($db, $product);
            Upvotes::addWishlist($db, $product);
        });

        return back()->with('success', 'Disimpan ke wishlist');
    }

    public function removeWish(Request $request, string $product): RedirectResponse
    {
        AppDb::asUser($request->user(), fn (ConnectionInterface $db) => Upvotes::removeWishlist($db, $product));

        return back()->with('success', 'Dihapus dari wishlist');
    }

    /**
     * Produk harus ada dan bisnisnya tidak disembunyikan panitia (syarat publik
     * yang ketat, juga untuk pemilik/staf) -> selain itu 404.
     */
    private static function ensureVisible(ConnectionInterface $db, string $product): void
    {
        $visible = $db->selectOne('select 1 as ok from products p join businesses b on b.id = p.business_id
            where p.id = ? and b.is_hidden = 0', [$product]);
        abort_if($visible === null, 404);
    }
}
