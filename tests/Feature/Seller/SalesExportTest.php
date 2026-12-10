<?php

use App\Http\Controllers\Seller\SalesExportController;
use App\Services\Rules\Cashier;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

/** Catat transaksi lalu pindahkan ke tanggal lain (WIB) bila perlu. */
function exportSale($seller, int $qty, ?string $soldOn = null): string
{
    $product = sellerProduct($seller);
    $id = AppDb::asUser($seller, fn ($db) => Cashier::record($db, [['product_id' => $product->id, 'quantity' => $qty]], 'cash'));
    if ($soldOn) {
        AppDb::asService(fn ($db) => $db->update('update sales set sold_on = ? where id = ?', [$soldOn, $id]));
    }

    return $id;
}

it('penjual mengunduh riwayat transaksi sebagai PDF', function () {
    $kopi = demoUser('kopisenja');
    exportSale($kopi, 1);

    $res = $this->actingAs($kopi)->get('/penjual/kasir/export');
    $res->assertOk()->assertHeader('content-type', 'application/pdf');
    expect($res->headers->get('content-disposition'))->toContain('attachment')->toContain('.pdf')
        ->and(substr($res->getContent(), 0, 4))->toBe('%PDF');
});

it('PDF dipisah per hari jualan, tanpa transaksi batal, hanya milik bisnis sendiri', function () {
    $kopi = demoUser('kopisenja');
    $today = Jakarta::today();
    $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
    // Acara mulai 2 hari lalu: kemarin = Hari ke-2, hari ini = Hari ke-3 (nomor hari acara).
    AppDb::asService(fn ($db) => $db->update('update events set starts_on = ?, ends_on = ? where id = 1',
        [CarbonImmutable::parse($today)->subDays(2)->toDateString(), CarbonImmutable::parse($today)->addDay()->toDateString()]));
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = 3'));
    exportSale($kopi, 1, $yesterday);
    exportSale($kopi, 2);
    $voided = exportSale($kopi, 3);
    AppDb::asUser($kopi, fn ($db) => Cashier::cancel($db, $voided, 'salah input'));
    exportSale(demoUser('dimsum'), 4);

    $days = AppDb::asUser($kopi, fn ($db) => SalesExportController::days($db));
    $product = sellerProduct($kopi);

    expect($days)->toHaveCount(2)
        ->and($days[0]['date'])->toBe($yesterday)
        ->and($days[0]['label'])->toStartWith('Hari ke-2')
        ->and($days[0]['sales'])->toHaveCount(1)
        ->and($days[0]['sales'][0]['items'])->toBe('1× '.$product->name)
        ->and($days[0]['total'])->toBe((int) $product->price)
        ->and($days[1]['date'])->toBe($today)
        ->and($days[1]['label'])->toStartWith('Hari ke-3')
        ->and($days[1]['sales'])->toHaveCount(1)
        ->and($days[1]['sales'][0]['items'])->toBe('2× '.$product->name)
        ->and($days[1]['total'])->toBe(2 * (int) $product->price);
});

it('peran selain penjual tidak bisa mengunduh riwayat transaksi', function (?string $who) {
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->get('/penjual/kasir/export');
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
})->with(['raka', 'admin', 'dosen', null]);
