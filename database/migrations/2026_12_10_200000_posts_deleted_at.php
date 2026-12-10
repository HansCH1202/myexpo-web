<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Penjual bisa menghapus postingannya sendiri. Barisnya tidak dibuang, hanya ditandai
 * deleted_at, supaya tetap terhitung di kuota 3 postingan per hari (Posts::create) dan
 * hapus-lalu-posting-ulang tidak bisa dipakai untuk melewati kuota.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        DB::connection($this->connection)->unprepared('ALTER TABLE posts ADD COLUMN deleted_at DATETIME(6) NULL');
    }

    public function down(): void
    {
        DB::connection($this->connection)->unprepared('ALTER TABLE posts DROP COLUMN deleted_at');
    }
};
