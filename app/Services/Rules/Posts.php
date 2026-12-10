<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Postingan penjual (dulu trigger enforce_post_quota): maksimal 3 per bisnis
 * per hari (WIB). Baris bisnis dikunci (FOR UPDATE) supaya dua postingan yang
 * dikirim bersamaan tidak lolos kuota.
 */
final class Posts
{
    public const DAILY_LIMIT = 3;

    /**
     * @param  array{caption: string, image_path?: ?string, product_id?: ?string, poll_question?: ?string}  $data
     * @param  list<string>  $pollOptions
     * @return string id postingan
     */
    public static function create(ConnectionInterface $db, array $data, array $pollOptions = []): string
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            throw new BusinessRuleException('Hanya akun penjual yang bisa membuat postingan.');
        }

        $db->selectOne('select id from businesses where id = ? for update', [$biz]);
        $today = Jakarta::today();
        $count = (int) $db->selectOne(
            'select count(*) as n from posts where business_id = ? and posted_on = ?',
            [$biz, $today],
        )->n;
        if ($count >= self::DAILY_LIMIT) {
            throw new BusinessRuleException('Batas 3 postingan per hari sudah tercapai. Coba lagi besok.');
        }

        $productId = $data['product_id'] ?? null;
        if ($productId !== null && $db->selectOne('select 1 as ok from products where id = ? and business_id = ?', [$productId, $biz]) === null) {
            throw new BusinessRuleException('Produk tidak ada di katalog bisnis ini.');
        }

        $id = (string) Str::uuid();
        $db->insert(
            'insert into posts (id, business_id, caption, image_path, product_id, poll_question, posted_on, created_at)
             values (?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $biz, $data['caption'], $data['image_path'] ?? null, $productId, $data['poll_question'] ?? null, $today, Jakarta::nowUtc()],
        );
        foreach (array_values($pollOptions) as $position => $label) {
            $db->insert(
                'insert into poll_options (id, post_id, label, position) values (?, ?, ?, ?)',
                [(string) Str::uuid(), $id, $label, $position],
            );
        }

        return $id;
    }

    /**
     * Hapus postingan milik bisnis sendiri. Barisnya hanya ditandai deleted_at sehingga
     * tetap terhitung di kuota harian di atas (kuota tidak kembali).
     */
    /**
     * Hapus postingan milik bisnis sendiri (tetap dihitung kuota). Mengembalikan path foto
     * lama supaya file-nya ikut dihapus setelah transaksi selesai.
     */
    public static function delete(ConnectionInterface $db, string $postId): ?string
    {
        $biz = AppDb::businessId();
        if ($biz === null) {
            throw new BusinessRuleException('Hanya akun penjual yang bisa menghapus postingan.');
        }

        $row = $db->selectOne(
            'select image_path from posts where id = ? and business_id = ? and deleted_at is null for update',
            [$postId, $biz],
        );
        abort_if($row === null, 404);

        $db->update(
            'update posts set deleted_at = ?, image_path = null where id = ? and business_id = ? and deleted_at is null',
            [Jakarta::nowUtc(), $postId, $biz],
        );

        return $row->image_path;
    }
}
