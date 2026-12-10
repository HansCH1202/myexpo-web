<?php

/*
| Dipakai tests/Feature/Security/ConcurrencyTest.php: satu proses = satu pengguna
| yang mengklaim voucher. Menunggu sampai detik mulai yang sama agar benar-benar serentak.
| Pemakaian: php tests/Support/claim-race.php <username> <voucher-id> <mulai-unix-float>
*/

use App\Models\User;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $username, $voucherId, $startAt] = $argv;
$user = User::query()->where('username', $username)->firstOrFail();
$user->profile();
AppDb::connection()->getPdo();

while (microtime(true) < (float) $startAt) {
    usleep(1000);
}

try {
    echo 'OK '.AppDb::asUser($user, fn ($db) => Vouchers::claim($db, $voucherId));
} catch (Throwable $e) {
    echo 'ERR '.$e->getMessage();
}
