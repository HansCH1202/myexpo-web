<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Username akun brand = nama brand asli (mis. "Nourish & Nosh"), lihat App\Services\Usernames.
 *
 * - username           : tampilan, persis hasil normalisasi (2–40 karakter).
 * - username_key       : LOWER(username), dihitung MySQL; dipakai login dan UNIQUE, supaya
 *                        "Nourish & Nosh" dan "nourish & nosh" dianggap sama.
 * - username_skeleton  : huruf kecil + hanya a-z0-9 (dihitung PHP), UNIQUE, supaya nama mirip
 *                        ("NourishNosh", "Nourish-&-Nosh") ditolak. NULL bila kosong.
 * - CHECK: format lama (pengunjung/staf) ATAU format brand; tanpa spasi di tepi atau beruntun.
 */
return new class extends Migration
{
    protected $connection = 'mysql_owner';

    public function up(): void
    {
        $db = DB::connection($this->connection);
        // Cek dulu SEBELUM mengubah apa pun: DDL MySQL tidak bisa dibatalkan, jadi kalau indeks
        // UNIQUE kerangka gagal di tengah, tabel tertinggal setengah berubah.
        $clashes = $db->select(
            "SELECT REGEXP_REPLACE(LOWER(username), '[^a-z0-9]', '') AS skeleton,
                    GROUP_CONCAT(username ORDER BY username SEPARATOR ', ') AS usernames
             FROM users GROUP BY skeleton HAVING skeleton <> '' AND COUNT(*) > 1",
        );
        if ($clashes !== []) {
            throw new RuntimeException('Migrasi dibatalkan, belum ada yang diubah. Username berikut terlalu mirip; ganti salah satunya dulu: '
                .implode(' | ', array_map(fn ($c) => $c->usernames, $clashes)));
        }
        $db->unprepared('ALTER TABLE users DROP CONSTRAINT users_username_format');
        $db->unprepared(<<<'SQL'
            ALTER TABLE users
              MODIFY username VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
              ADD COLUMN username_key VARCHAR(40) COLLATE utf8mb4_bin
                GENERATED ALWAYS AS (LOWER(username)) STORED AFTER username,
              ADD COLUMN username_skeleton VARCHAR(40) COLLATE utf8mb4_bin NULL AFTER username_key
            SQL);
        $db->unprepared("UPDATE users SET username_skeleton = NULLIF(REGEXP_REPLACE(LOWER(username), '[^a-z0-9]', ''), '')");
        $db->unprepared(<<<'SQL'
            ALTER TABLE users
              DROP INDEX users_username_unique,
              ADD UNIQUE KEY users_username_key_unique (username_key),
              ADD UNIQUE KEY users_username_skeleton_unique (username_skeleton),
              ADD CONSTRAINT users_username_format CHECK (
                (username REGEXP '^[a-z0-9_]{3,20}$' OR username REGEXP '^[A-Za-z0-9][A-Za-z0-9 &.''!()_-]{1,39}$')
                AND username = TRIM(username)
                AND username NOT LIKE '%  %'
              )
            SQL);
        $db->unprepared('ALTER TABLE profiles MODIFY username VARCHAR(40) COLLATE utf8mb4_bin NOT NULL');
    }

    public function down(): void
    {
        $db = DB::connection($this->connection);
        $db->unprepared('ALTER TABLE users DROP CONSTRAINT users_username_format');
        $db->unprepared(<<<'SQL'
            ALTER TABLE users
              DROP INDEX users_username_skeleton_unique,
              DROP INDEX users_username_key_unique,
              DROP COLUMN username_skeleton,
              DROP COLUMN username_key,
              MODIFY username VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
              ADD UNIQUE KEY users_username_unique (username),
              ADD CONSTRAINT users_username_format CHECK (username REGEXP '^[a-z0-9_]{3,20}$')
            SQL);
        $db->unprepared('ALTER TABLE profiles MODIFY username VARCHAR(20) COLLATE utf8mb4_bin NOT NULL');
    }
};
