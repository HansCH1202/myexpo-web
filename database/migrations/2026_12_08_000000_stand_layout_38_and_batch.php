<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Denah baru 38 tenda (lapangan 30 × 30 m, 10 pulau) dan pembagian batch.
 *
 * - Kode stan = huruf tenda (A–Z, AA–AL) + slot 1/2, mis. "AF2". Menggantikan "17A" (60 tenda).
 *   Kode lama yang tidak cocok dikosongkan (data asli belum masuk saat migrasi ini dibuat).
 * - batch: 1 = jualan 14–15 Des (Senin–Selasa), 2 = 16–17 Des (Rabu–Kamis), 3 = kedua batch.
 *   Slot yang sama boleh dipakai brand berbeda di batch berbeda, jadi kunci unik = (stand_code, batch).
 *   Bentrok dengan batch 3 (kedua batch) dicek di PHP (StandLayout::takenBy), karena MySQL
 *   tidak bisa menyatakannya dengan indeks biasa.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared('ALTER TABLE businesses DROP CONSTRAINT businesses_stand_code_format');
        $db->unprepared('ALTER TABLE businesses DROP INDEX businesses_stand_code_unique');
        $db->unprepared("UPDATE businesses SET stand_code = NULL, zone = NULL
            WHERE stand_code IS NOT NULL AND stand_code NOT REGEXP '^([A-Z]|A[A-L])[12]$'");
        $db->unprepared(<<<'SQL'
            ALTER TABLE businesses
              MODIFY stand_code VARCHAR(3) COLLATE utf8mb4_bin NULL,
              ADD COLUMN batch TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER stand_code,
              ADD UNIQUE KEY businesses_stand_batch_unique (stand_code, batch),
              ADD CONSTRAINT businesses_stand_code_format CHECK (stand_code REGEXP '^([A-Z]|A[A-L])[12]$'),
              ADD CONSTRAINT businesses_batch_range CHECK (batch IN (1, 2, 3))
            SQL);
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared('ALTER TABLE businesses DROP CONSTRAINT businesses_batch_range');
        $db->unprepared('ALTER TABLE businesses DROP CONSTRAINT businesses_stand_code_format');
        $db->unprepared('ALTER TABLE businesses DROP INDEX businesses_stand_batch_unique');
        $db->unprepared('UPDATE businesses SET stand_code = NULL, zone = NULL');
        $db->unprepared(<<<'SQL'
            ALTER TABLE businesses
              DROP COLUMN batch,
              MODIFY stand_code CHAR(3) COLLATE utf8mb4_bin NULL,
              ADD UNIQUE KEY businesses_stand_code_unique (stand_code),
              ADD CONSTRAINT businesses_stand_code_format CHECK (stand_code REGEXP '^[0-9]{2}[AB]$')
            SQL);
    }
};
