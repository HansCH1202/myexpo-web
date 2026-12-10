<?php

/*
| Dijalankan PHPUnit sekali sebelum semua tes: bangun ulang database tes
| (myexpo:fresh --seed) di proses terpisah, supaya data contoh benar-benar
| tersimpan sebelum tiap tes membuka transaksinya sendiri (DatabaseTransactions).
| Nama database dari DB_DATABASE (phpunit.xml: myexpo_test; tiap area boleh
| memakai database sendiri, mis. DB_DATABASE=myexpo_test_admin).
*/

require __DIR__.'/../vendor/autoload.php';

$artisan = escapeshellarg(PHP_BINARY).' '.escapeshellarg(__DIR__.'/../artisan');
// DEMO_EVENT_LIVE=1: data contoh tes memakai "acara sedang berlangsung, mulai hari ini".
exec('DEMO_EVENT_LIVE=1 '.$artisan.' myexpo:fresh --seed --no-interaction 2>&1', $output, $status);
if ($status !== 0) {
    fwrite(STDERR, "Gagal menyiapkan database tes:\n".implode("\n", $output)."\n");
    exit(1);
}
