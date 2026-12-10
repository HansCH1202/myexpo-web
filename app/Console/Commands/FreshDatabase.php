<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * HANYA UNTUK LAPTOP/TES: hapus seluruh tabel lalu bangun ulang.
 * Ditolak di production.
 */
#[Signature('myexpo:fresh {--seed : Isi data contoh (DemoSeeder)}')]
#[Description('Bangun ulang database dari nol (lokal saja)')]
class FreshDatabase extends Command
{
    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Ditolak: perintah ini menghapus semua data dan tidak boleh dijalankan di production.');

            return self::FAILURE;
        }

        $db = DB::connection('mysql_owner');
        $tables = array_map(fn ($t) => $t->name, $db->select(
            'select table_name as name from information_schema.tables where table_schema = database()',
        ));
        $db->statement('set foreign_key_checks = 0');
        foreach ($tables as $table) {
            $db->statement('drop table if exists `'.str_replace('`', '', $table).'`');
        }
        $db->statement('set foreign_key_checks = 1');

        $this->call('migrate', ['--database' => 'mysql_owner', '--force' => true]);

        // Dua akun database (disarankan): pasang hak minimal akun aplikasi.
        if (config('database.connections.mysql_owner.username') !== config('database.connections.mysql.username')) {
            $this->call('myexpo:db-users');
        }

        if ($this->option('seed')) {
            $this->call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);
        }

        return self::SUCCESS;
    }
}
