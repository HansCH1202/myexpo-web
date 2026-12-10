<?php

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/*
| Tes fitur memakai database MySQL sungguhan `myexpo_test` (bukan SQLite),
| supaya kunci baris (FOR UPDATE), UNIQUE, dan CHECK diuji seperti di server.
| Database dibangun ulang SEKALI per proses tes (tests/bootstrap.php), lalu tiap
| tes dibungkus transaksi yang dibatalkan di akhir (DatabaseTransactions).
*/

pest()->extend(TestCase::class)
    ->use(DatabaseTransactions::class)
    ->in('Feature');

/** Akun dari DemoSeeder: admin, dosen (koordinator), kopisenja/dimsum/kainkita (penjual), raka/sinta (pengunjung). */
function demoUser(string $username): User
{
    return User::query()->where('username', $username)->firstOrFail();
}
