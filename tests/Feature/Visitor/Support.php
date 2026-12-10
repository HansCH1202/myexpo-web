<?php

/*
| Pembantu tes area pengunjung (di-require dari file *Test.php area ini).
| Data dibuat lewat AppDb supaya aturan database tetap berlaku; semuanya
| dibatalkan di akhir tes oleh DatabaseTransactions.
*/

use App\Models\User;
use App\Services\Rules\Posts;
use App\Support\AppDb;

if (! function_exists('visitorProduct')) {
    /** Id produk contoh berdasarkan nama. */
    function visitorProduct(string $name): string
    {
        return AppDb::asService(fn ($db) => $db->selectOne('select id from products where name = ?', [$name])->id);
    }

    function visitorBusinessId(string $slug): string
    {
        return AppDb::asService(fn ($db) => $db->selectOne('select id from businesses where slug = ?', [$slug])->id);
    }

    /**
     * Postingan dibuat oleh akun penjualnya sendiri (lewat Posts::create).
     *
     * @param  list<string>  $pollOptions
     */
    function visitorPost(User $seller, string $caption, ?string $productId = null, ?string $poll = null, array $pollOptions = []): string
    {
        return AppDb::asUser($seller, fn ($db) => Posts::create(
            $db,
            ['caption' => $caption, 'product_id' => $productId, 'poll_question' => $poll],
            $pollOptions,
        ));
    }

    function hideBusiness(string $slug): void
    {
        AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where slug = ?', [$slug]));
    }
}
