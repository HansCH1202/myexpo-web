<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;

/**
 * Upvote dan wishlist (dulu trigger block_self_upvote + kebijakan RLS):
 * hanya atas nama diri sendiri, hanya ke produk yang tampil, dan penjual tidak
 * bisa meng-upvote produk bisnisnya sendiri. Satu upvote per akun per produk per hari (WIB):
 * papan Popular Today menghitung upvote hari ini, jadi besok pengunjung bisa upvote lagi.
 */
final class Upvotes
{
    /** @return bool true bila upvote baru tercatat, false bila hari ini sudah upvote */
    public static function add(ConnectionInterface $db, string $productId): bool
    {
        $uid = self::user('Masuk dulu untuk memberi upvote.');
        $product = self::visibleProduct($db, $productId);
        if (AppDb::businessId() !== null && $product->business_id === AppDb::businessId()) {
            throw new BusinessRuleException('Penjual tidak bisa memberi upvote ke produk bisnisnya sendiri.');
        }

        return $db->affectingStatement(
            'insert into upvotes (user_id, product_id, upvote_on, created_at) values (?, ?, ?, ?)
             on duplicate key update user_id = user_id',
            [$uid, $product->id, Jakarta::today(), Jakarta::nowUtc()],
        ) === 1;
    }

    /** Batal upvote hari ini saja; upvote hari sebelumnya tetap terhitung di total. */
    public static function remove(ConnectionInterface $db, string $productId): void
    {
        $uid = self::user('Masuk dulu untuk memberi upvote.');
        $db->delete(
            'delete from upvotes where user_id = ? and product_id = ? and upvote_on = ?',
            [$uid, $productId, Jakarta::today()],
        );
    }

    public static function addWishlist(ConnectionInterface $db, string $productId): void
    {
        $uid = self::user('Masuk dulu untuk menyimpan ke wishlist.');
        $product = self::visibleProduct($db, $productId);
        $db->statement(
            'insert into wishlist_items (user_id, product_id, created_at) values (?, ?, ?)
             on duplicate key update user_id = user_id',
            [$uid, $product->id, Jakarta::nowUtc()],
        );
    }

    public static function removeWishlist(ConnectionInterface $db, string $productId): void
    {
        $uid = self::user('Masuk dulu untuk menyimpan ke wishlist.');
        $db->delete('delete from wishlist_items where user_id = ? and product_id = ?', [$uid, $productId]);
    }

    private static function user(string $message): string
    {
        $uid = AppDb::userId() ?? throw new BusinessRuleException($message);
        AppDb::visitorOnly();

        return $uid;
    }

    private static function visibleProduct(ConnectionInterface $db, string $productId): object
    {
        // Hanya produk yang tampil ke PUBLIK (bisnis tidak disembunyikan), juga untuk
        // staf: upvote/wishlist adalah aksi pengunjung, bukan aksi panitia.
        return $db->selectOne(
            'select p.id, p.business_id from products p join businesses b on b.id = p.business_id
             where p.id = ? and b.is_hidden = 0',
            [$productId],
        ) ?? throw new BusinessRuleException('Produk tidak ditemukan.');
    }
}
