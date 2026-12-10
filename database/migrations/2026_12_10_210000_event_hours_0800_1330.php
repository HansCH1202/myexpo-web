<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Jam buka acara per hari (keputusan panitia 10 Des 2026): 08.00–13.30 WIB. */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        DB::connection($this->connection)->unprepared(
            "UPDATE events SET opens_at = '08:00:00', closes_at = '13:30:00' WHERE id = 1",
        );
    }

    public function down(): void
    {
        DB::connection($this->connection)->unprepared(
            "UPDATE events SET opens_at = '09:00:00', closes_at = '16:00:00' WHERE id = 1",
        );
    }
};
