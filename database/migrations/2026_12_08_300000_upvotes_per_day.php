<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Upvote per hari: satu akun boleh upvote satu produk sekali per hari (WIB).
 *
 * Papan Popular Today menghitung upvote hari ini. Dengan aturan lama (sekali selamanya),
 * pengunjung yang upvote kemarin melihat tombol aktif tetapi angka papan 0 dan tidak bisa
 * upvote lagi. upvote_on = tanggal WIB saat upvote; total sepanjang acara = jumlah semua baris.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared('ALTER TABLE upvotes ADD COLUMN upvote_on DATE NULL AFTER product_id');
        // created_at disimpan UTC; WIB = UTC+7 tanpa jam musim panas.
        $db->unprepared('UPDATE upvotes SET upvote_on = DATE(DATE_ADD(created_at, INTERVAL 7 HOUR))');
        $db->unprepared(<<<'SQL'
            ALTER TABLE upvotes
              MODIFY upvote_on DATE NOT NULL,
              DROP PRIMARY KEY,
              ADD PRIMARY KEY (user_id, product_id, upvote_on)
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        // Sisakan upvote pertama per akun per produk.
        $db->unprepared(<<<'SQL'
            DELETE u FROM upvotes u
            JOIN upvotes v ON v.user_id = u.user_id AND v.product_id = u.product_id AND v.upvote_on < u.upvote_on
            SQL);
        $db->unprepared(<<<'SQL'
            ALTER TABLE upvotes
              DROP PRIMARY KEY,
              ADD PRIMARY KEY (user_id, product_id),
              DROP COLUMN upvote_on
            SQL);
    }
};
