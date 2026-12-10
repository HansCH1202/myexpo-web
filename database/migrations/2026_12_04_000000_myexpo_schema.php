<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Skema MyExpo untuk MySQL 8.0+/MariaDB 10.6+ (database/sql/schema.sql).
 * Perubahan skema berikutnya WAJIB lewat migrasi baru; jangan edit file ini
 * atau schema.sql setelah dipakai di server.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        DB::connection($this->connection)->unprepared(file_get_contents(database_path('sql/schema.sql')));
    }
};
