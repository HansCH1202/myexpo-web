<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Warna kategori disamakan dengan denah supaya label, gradasi kartu, dan ikon di mana pun
 * sama dengan peta: Fashion, Accessories, Kraft = pink; Demo Apps = ungu.
 * (Makanan oranye, Minuman biru, Produk Daur Ulang hijau tidak berubah.)
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->update("update categories set color = 'pink' where slug in ('fashion', 'accessories', 'kraft')");
        $db->update("update categories set color = 'purple' where slug = 'demo-apps'");
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->update("update categories set color = 'purple' where slug = 'accessories'");
        $db->update("update categories set color = 'yellow' where slug = 'kraft'");
        $db->update("update categories set color = 'teal' where slug = 'demo-apps'");
    }
};
