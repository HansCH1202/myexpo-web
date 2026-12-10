<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Membuat/memperbarui akun database APLIKASI (DB_USERNAME/DB_PASSWORD) dengan
 * hak seminimal mungkin. Dijalankan dengan akun pemilik (DB_OWNER_USERNAME)
 * yang punya hak CREATE USER/GRANT, setelah migrasi:
 *
 *     php artisan migrate --database=mysql_owner && php artisan myexpo:db-users
 *
 * Akun aplikasi:
 *  - hanya SELECT/INSERT/UPDATE/DELETE pada tabel (tidak bisa DROP/ALTER/CREATE);
 *  - audit_log dan sale_events hanya SELECT/INSERT: jejak tidak bisa dihapus
 *    atau diubah walau ada celah di kode;
 *  - tabel migrations tidak bisa diubah.
 *
 * Bila server fakultas hanya memberi SATU akun database, perintah ini tidak
 * perlu dijalankan (pengaman lapis kedua ini tidak ada, lapis lain tetap berlaku).
 */
#[Signature('myexpo:db-users {--host=% : Host asal koneksi aplikasi (mis. localhost)}')]
#[Description('Buat/perbarui akun database aplikasi dengan hak minimal')]
class DbUsers extends Command
{
    /** Tabel yang hanya boleh ditambah (bukan diubah/dihapus) oleh aplikasi. */
    private const APPEND_ONLY = ['audit_log', 'sale_events', 'profile_views', 'share_events'];

    /** Tabel yang hanya boleh dibaca aplikasi. */
    private const READ_ONLY = ['migrations'];

    public function handle(): int
    {
        $user = (string) config('database.connections.mysql.username');
        $password = (string) config('database.connections.mysql.password');
        $host = (string) $this->option('host');

        if (! preg_match('/^[a-z_][a-z0-9_]{2,31}$/', $user) || $user === 'root') {
            $this->error("DB_USERNAME '{$user}' tidak valid untuk akun aplikasi.");

            return self::FAILURE;
        }
        if (strlen($password) < 16) {
            $this->error('DB_PASSWORD minimal 16 karakter acak.');

            return self::FAILURE;
        }
        if ($user === config('database.connections.mysql_owner.username')) {
            $this->error('Akun aplikasi tidak boleh sama dengan akun pemilik database (isi DB_OWNER_USERNAME).');

            return self::FAILURE;
        }
        if (! preg_match('/^[A-Za-z0-9.%_-]{1,60}$/', $host)) {
            $this->error('Host tidak valid.');

            return self::FAILURE;
        }

        $db = DB::connection('mysql_owner');
        $pdo = $db->getPdo();
        $account = $pdo->quote($user).'@'.$pdo->quote($host);
        $schema = '`'.str_replace('`', '', $db->getDatabaseName()).'`';

        $db->unprepared("create user if not exists {$account} identified by ".$pdo->quote($password));
        $db->unprepared("alter user {$account} identified by ".$pdo->quote($password));
        // Cabut hak tingkat database (mis. ALL dari panel hosting) di database ini saja.
        self::revokeIfGranted($db, "revoke all privileges on {$schema}.* from {$account}");

        $tables = array_map(fn ($t) => $t->name, $db->select(
            "select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'",
        ));
        foreach ($tables as $table) {
            $privileges = match (true) {
                in_array($table, self::APPEND_ONLY, true) => 'select, insert',
                in_array($table, self::READ_ONLY, true) => 'select',
                default => 'select, insert, update, delete',
            };
            self::revokeIfGranted($db, "revoke all privileges on {$schema}.`{$table}` from {$account}");
            $db->unprepared("grant {$privileges} on {$schema}.`{$table}` to {$account}");
        }

        $this->info("Akun '{$user}'@'{$host}' siap (".count($tables).' tabel).');

        return self::SUCCESS;
    }

    /** REVOKE yang tidak gagal bila hak itu memang belum pernah diberikan. */
    private static function revokeIfGranted(Connection $db, string $sql): void
    {
        try {
            $db->unprepared($sql);
        } catch (QueryException $e) {
            // 1141/1147: tidak ada hak yang bisa dicabut.
            if (! in_array($e->errorInfo[1] ?? null, [1141, 1147], true)) {
                throw $e;
            }
        }
    }
}
