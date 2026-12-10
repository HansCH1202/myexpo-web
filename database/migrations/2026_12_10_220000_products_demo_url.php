<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Produk "Demo apps" (hanya brand kategori Demo Apps): berisi link web/app, bukan barang jualan.
 * demo_url NULL = produk biasa. Produk demo disimpan dengan harga 0 dan tidak muncul di kasir.
 * Link wajib https supaya tidak bisa dipakai untuk javascript:/data: atau http polos.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        DB::connection($this->connection)->unprepared(
            "ALTER TABLE products ADD COLUMN demo_url VARCHAR(500) NULL,
             ADD CONSTRAINT products_demo_url_https CHECK (demo_url IS NULL OR demo_url LIKE 'https://%')"
        );
    }

    public function down(): void
    {
        DB::connection($this->connection)->unprepared(
            'ALTER TABLE products DROP CHECK products_demo_url_https, DROP COLUMN demo_url'
        );
    }
};
