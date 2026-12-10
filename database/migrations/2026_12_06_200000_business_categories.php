<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Area penjual: 7 kategori produk baru + Kategori Produk 2 (businesses.category2_id).
 *
 * Kategori lama diganti DI TEMPAT (id tetap) supaya bisnis yang sudah ada tidak
 * kehilangan kategori:
 *   masak-berat (1), siap-saji (2), cemilan (3), roti-kue (4) -> Makanan (1)
 *   makan-minum (5) -> Minuman (5);  non-makanan (6) -> Kraft (6)
 * Id 2, 3, 4 lalu dipakai Fashion, Accessories, Produk Daur Ulang; Demo Apps ditambah.
 *
 * Kategori Produk 1 (category_id) hanya diubah admin; penjual hanya mengubah
 * category2_id (opsional, harus beda dari kategori 1; dicek di PHP).
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->update('update businesses set category_id = 1 where category_id in (2, 3, 4)');

        $rows = [
            1 => ['makanan', 'Makanan', 'orange', 1],
            5 => ['minuman', 'Minuman', 'blue', 2],
            2 => ['fashion', 'Fashion', 'pink', 3],
            3 => ['accessories', 'Accessories', 'purple', 4],
            6 => ['kraft', 'Kraft', 'yellow', 5],
            4 => ['produk-daur-ulang', 'Produk Daur Ulang', 'green', 6],
        ];
        foreach ($rows as $id => [$slug, $name, $color, $order]) {
            $db->update(
                'update categories set slug = ?, name = ?, color = ?, sort_order = ? where id = ?',
                [$slug, $name, $color, $order, $id],
            );
        }
        if (! $db->selectOne("select 1 as ok from categories where slug = 'demo-apps'")) {
            $db->insert("insert into categories (slug, name, color, sort_order) values ('demo-apps', 'Demo Apps', 'teal', 7)");
        }

        $db->unprepared('alter table businesses
            add column category2_id smallint null after category_id,
            add constraint businesses_category2_fk foreign key (category2_id) references categories (id)');
    }
};
