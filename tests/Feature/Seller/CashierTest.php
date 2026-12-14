<?php

use App\Services\Rules\Cashier;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

/** Raka mengklaim Voucher Drop Kopi Senja (diskon 20%, min. belanja 15.000); kembalikan kodenya. */
function claimKopiVoucher(): string
{
    $voucherId = AppDb::asUser(demoUser('kopisenja'), fn ($db) => $db->selectOne(
        'select id from vouchers where business_id = @app_biz limit 1',
    )->id);

    return AppDb::asUser(demoUser('raka'), fn ($db) => Vouchers::claim($db, $voucherId));
}

function latestSale($seller): ?object
{
    return AppDb::asUser($seller, fn ($db) => $db->selectOne(
        'select * from sales where business_id = @app_biz order by created_at desc limit 1',
    ));
}

it('menampilkan kasir dengan katalog sendiri', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/kasir')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Penjual/Kasir')->where('live', true)->has('products'));
});

it('kasir buka mengikuti tanggal acara walau fase belum diubah ke live', function () {
    $today = CarbonImmutable::parse(Jakarta::today());
    $setEvent = fn (CarbonImmutable $start) => AppDb::asService(fn ($db) => $db->update(
        "update events set starts_on = ?, ends_on = ?, phase = 'pre_event' where id = 1",
        [$start->toDateString(), $start->addDays(3)->toDateString()],
    ));

    $setEvent($today);
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/kasir')
        ->assertInertia(fn ($page) => $page->where('live', true)->where('sellerEvent.day', 1));

    $setEvent($today->addDays(2));
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/kasir')
        ->assertInertia(fn ($page) => $page->where('live', false)->where('sellerEvent.day', null));
});

it('mencatat transaksi dengan harga dari katalog, bukan dari browser', function () {
    $seller = demoUser('kopisenja');
    $p = sellerProduct($seller);
    $this->actingAs($seller)->post('/penjual/kasir', [
        'items' => [['product_id' => $p->id, 'quantity' => 2, 'price' => 1, 'unit_price' => 1]],
        'payment_method' => 'cash',
        'subtotal' => 2, 'discount' => 999999, 'total' => 1,
    ])->assertSessionHas('success');

    $sale = latestSale($seller);
    expect($sale->subtotal)->toBe($p->price * 2)->and($sale->discount)->toBe(0)->and($sale->total)->toBe($p->price * 2);
});

it('menebus Voucher Drop sendiri dan potongan dihitung database', function () {
    $seller = demoUser('kopisenja');
    $code = claimKopiVoucher();
    $p = sellerProduct($seller);
    $lookup = $this->actingAs($seller)->postJson('/penjual/kasir/cek', ['code' => strtolower($code)])->assertOk();
    expect($lookup->json('usable'))->toBeTrue();

    $qty = (int) ceil(15000 / $p->price);
    $this->post('/penjual/kasir', [
        'items' => [['product_id' => $p->id, 'quantity' => $qty]], 'payment_method' => 'qris', 'voucher_codes' => [$code],
    ])->assertSessionHas('success');

    $sale = latestSale($seller);
    expect($sale->discount)->toBe(intdiv($p->price * $qty * 20, 100))->and($sale->voucher_claim_id)->not->toBeNull();
    // Dipakai lagi: ditolak.
    $this->post('/penjual/kasir', [
        'items' => [['product_id' => $p->id, 'quantity' => $qty]], 'payment_method' => 'cash', 'voucher_codes' => [$code],
    ])->assertSessionHas('error', 'Voucher sudah pernah ditebus.');
});

it('menolak voucher milik bisnis lain', function () {
    $code = claimKopiVoucher();
    $dimsum = demoUser('dimsum');
    $lookup = $this->actingAs($dimsum)->postJson('/penjual/kasir/cek', ['code' => $code])->assertOk();
    expect($lookup->json('usable'))->toBeFalse()->and($lookup->json('reason'))->toBe('Voucher ini milik bisnis lain.')
        ->and($lookup->json())->not->toHaveKey('title');

    $this->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($dimsum)->id, 'quantity' => 10]], 'payment_method' => 'cash',
        'voucher_codes' => [$code],
    ])->assertSessionHas('error', 'Voucher ini milik bisnis lain.');
    expect(latestSale($dimsum))->toBeNull();
});

it('menolak lebih dari 2 voucher, produk bisnis lain, dan id produk ngawur', function () {
    $kopi = demoUser('kopisenja');
    $p = sellerProduct($kopi);
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment_method' => 'cash', 'voucher_codes' => ['A', 'B', 'C'],
    ])->assertSessionHasErrors('voucher_codes');

    $this->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct(demoUser('dimsum'))->id, 'quantity' => 1]], 'payment_method' => 'cash',
    ])->assertSessionHas('error', 'Produk tidak ada di katalog bisnis ini.');

    $this->post('/penjual/kasir', [
        'items' => [['product_id' => 'bukan-uuid', 'quantity' => 1]], 'payment_method' => 'cash',
    ])->assertSessionHasErrors('items.0.product_id');
    expect(latestSale($kopi))->toBeNull();
});

it('membatalkan transaksi sendiri dan voucher kembali bisa dipakai', function () {
    $seller = demoUser('kopisenja');
    $code = claimKopiVoucher();
    $p = sellerProduct($seller);
    $this->actingAs($seller)->post('/penjual/kasir', [
        'items' => [['product_id' => $p->id, 'quantity' => 10]], 'payment_method' => 'cash', 'voucher_codes' => [$code],
    ]);
    $sale = latestSale($seller);

    $this->post("/penjual/kasir/{$sale->id}/batal", ['reason' => 'Jumlah salah'])->assertSessionHas('success');
    expect(latestSale($seller)->cancelled_at)->not->toBeNull();
    expect($this->postJson('/penjual/kasir/cek', ['code' => $code])->json('usable'))->toBeTrue();
});

it('penjual lain tidak bisa membatalkan transaksi bisnis lain', function () {
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 1]], 'payment_method' => 'cash',
    ]);
    $sale = latestSale($kopi);

    $this->actingAs(demoUser('dimsum'))->post("/penjual/kasir/{$sale->id}/batal", ['reason' => 'Iseng saja'])
        ->assertNotFound();
    expect(latestSale($kopi)->cancelled_at)->toBeNull();
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $p = sellerProduct(demoUser('kopisenja'));
    $as = fn () => $who ? $this->actingAs(demoUser($who)) : $this;
    $check = fn ($res) => $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');

    $check($as()->get('/penjual/kasir'));
    $check($as()->post('/penjual/kasir', ['items' => [['product_id' => $p->id, 'quantity' => 1]], 'payment_method' => 'cash']));
    $res = $as()->postJson('/penjual/kasir/cek', ['code' => 'MX-AAAAAA']);
    $who ? $res->assertForbidden() : $res->assertUnauthorized();
    expect(latestSale(demoUser('kopisenja')))->toBeNull();
})->with(['raka', 'admin', 'dosen', null]);

it('menolak pembatalan transaksi oleh pengunjung, admin, koordinator, dan tamu lewat area penjual', function (?string $who) {
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 1]], 'payment_method' => 'cash',
    ]);
    $sale = latestSale($kopi);
    auth()->logout();

    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->post("/penjual/kasir/{$sale->id}/batal", ['reason' => 'Iseng saja']);
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    expect(latestSale($kopi)->cancelled_at)->toBeNull();
})->with(['raka', 'admin', 'dosen', null]);

it('riwayat kasir hanya berisi transaksi bisnis sendiri dengan waktu ISO UTC', function () {
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 2]], 'payment_method' => 'cash',
    ]);
    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page
        ->has('sales', 1)
        ->where('sales.0.items.0.quantity', 2)
        ->where('sales.0.createdAt', fn ($t) => str_ends_with($t, 'Z'))
        ->where('sales.0.cancelledAt', null));

    $this->actingAs(demoUser('dimsum'))->get('/penjual/kasir')->assertInertia(fn ($page) => $page->has('sales', 0));
});

it('kasir mengirim transaksi semua hari jualan milik sendiri untuk tab riwayat per hari', function () {
    $seller = demoUser('kopisenja');
    $p = sellerProduct($seller);
    $yesterday = CarbonImmutable::parse(Jakarta::today())->subDay()->toDateString();
    $old = AppDb::asUser($seller, fn ($db) => Cashier::record($db, [['product_id' => $p->id, 'quantity' => 1]], 'cash'));
    AppDb::asService(fn ($db) => $db->update('update sales set sold_on = ? where id = ?', [$yesterday, $old]));
    AppDb::asUser($seller, fn ($db) => Cashier::record($db, [['product_id' => $p->id, 'quantity' => 1]], 'cash'));
    $other = sellerProduct(demoUser('dimsum'));
    AppDb::asUser(demoUser('dimsum'), fn ($db) => Cashier::record($db, [['product_id' => $other->id, 'quantity' => 1]], 'cash'));

    $this->actingAs($seller)->get('/penjual/kasir')->assertInertia(fn ($page) => $page
        ->where('today', Jakarta::today())
        ->where('sales', fn ($sales) => collect($sales)->pluck('soldOn')->unique()->sort()->values()->all() === [$yesterday, Jakarta::today()]
            && collect($sales)->every(fn ($s) => $s['items'][0]['productName'] === $p->name)));
});

/** Geser acara: hari ini = hari ke-($daysAgo + 1). */
function cashierEventDay(int $daysAgo): void
{
    $start = CarbonImmutable::parse(Jakarta::today())->subDays($daysAgo);
    AppDb::asService(fn ($db) => $db->update(
        'update events set starts_on = ?, ends_on = ? where id = 1',
        [$start->toDateString(), $start->addDays(3)->toDateString()],
    ));
}

function setBatch(string $seller, int $batch): void
{
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = ? where id = ?', [$batch, sellerBusiness(demoUser($seller))->id]));
}

it('kasir hanya untuk brand yang batch-nya berjualan hari ini, dicek di server', function () {
    $kopi = demoUser('kopisenja');
    $sell = fn () => $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 1]], 'payment_method' => 'cash',
    ]);

    cashierEventDay(0); // Hari 1: Batch 1.
    setBatch('kopisenja', 2);
    $sell()->assertSessionHas('error', 'Stan ini tidak berjualan hari ini. Kasir dibuka di hari jualan batch-mu.');
    $this->postJson('/penjual/kasir/cek', ['code' => 'MX-AAAAAA'])->assertStatus(422);
    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page->where('openToday', false));

    cashierEventDay(2); // Hari 3: Batch 2.
    $sell()->assertSessionHas('success');
    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page->where('openToday', true));

    setBatch('kopisenja', 3); // Kedua batch: buka setiap hari.
    $sell()->assertSessionHas('success');

    cashierEventDay(-2); // Sebelum acara.
    $sell()->assertSessionHas('error', 'Kasir hanya bisa dipakai pada hari acara.');
    expect(AppDb::asUser($kopi, fn ($db) => count($db->select('select id from sales where business_id = @app_biz'))))->toBe(2);
});

it('penjual tidak bisa membatalkan transaksi hari sebelumnya', function () {
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 1]], 'payment_method' => 'cash',
    ])->assertSessionHas('success');
    $sale = latestSale($kopi);
    AppDb::asService(fn ($db) => $db->update('update sales set sold_on = ? where id = ?',
        [CarbonImmutable::parse(Jakarta::today())->subDay()->toDateString(), $sale->id]));

    $this->post("/penjual/kasir/{$sale->id}/batal", ['reason' => 'Salah input'])
        ->assertSessionHas('error', 'Transaksi hari lain tidak bisa dibatalkan.');
    expect(latestSale($kopi)->cancelled_at)->toBeNull();
});

it('kode voucher brand lain ditolak tanpa membocorkan statusnya, juga setelah ditebus', function () {
    $code = claimKopiVoucher();
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($kopi)->id, 'quantity' => 10]], 'payment_method' => 'cash', 'voucher_codes' => [$code],
    ])->assertSessionHas('success');

    $dimsum = demoUser('dimsum');
    $this->actingAs($dimsum)->postJson('/penjual/kasir/cek', ['code' => $code])
        ->assertJsonPath('reason', 'Voucher ini milik bisnis lain.');
    $this->post('/penjual/kasir', [
        'items' => [['product_id' => sellerProduct($dimsum)->id, 'quantity' => 10]], 'payment_method' => 'cash', 'voucher_codes' => [$code],
    ])->assertSessionHas('error', 'Voucher ini milik bisnis lain.');
});

it('transaksi dengan total tidak wajar ditolak dengan pesan, bukan galat server', function () {
    $kopi = demoUser('kopisenja');
    $items = array_map(fn () => ['product_id' => sellerProduct($kopi)->id, 'quantity' => 999], range(1, 50));
    AppDb::asService(fn ($db) => $db->update('update products set price = 10000000 where id = ?', [sellerProduct($kopi)->id]));

    $this->actingAs($kopi)->post('/penjual/kasir', ['items' => $items, 'payment_method' => 'cash'])
        ->assertSessionHas('error', 'Total transaksi terlalu besar. Periksa jumlah item, atau pisah jadi beberapa transaksi.');
});

/** Produk Kopi Senja menurut nama (Es Kopi Susu Aren 18.000, Croffle Cokelat 16.000). */
function kopiItem(string $name, int $quantity): array
{
    $id = AppDb::asUser(demoUser('kopisenja'), fn ($db) => $db->selectOne(
        'select id from products where business_id = @app_biz and name = ?', [$name],
    )->id);

    return ['product_id' => $id, 'quantity' => $quantity];
}

it('paket bundling: harga paket dari penjual, selisihnya dicatat sebagai potongan', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/kasir', [
        'items' => [kopiItem('Es Kopi Susu Aren', 1), kopiItem('Croffle Cokelat', 1)],
        'payment_method' => 'cash', 'bundle_price' => 30000, 'discount' => 999999, 'total' => 1,
    ])->assertSessionHas('success', 'Tersimpan · Rp30.000');

    $sale = latestSale($seller);
    expect($sale->subtotal)->toBe(34000)->and($sale->discount)->toBe(4000)->and($sale->total)->toBe(30000)
        ->and($sale->voucher_claim_id)->toBeNull();

    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page
        ->where('sales.0.isBundle', true)->where('sales.0.discount', 4000));
});

it('paket bundling ditolak bila tidak lebih murah, isinya 1 barang, atau digabung voucher', function () {
    $seller = demoUser('kopisenja');
    $two = [kopiItem('Es Kopi Susu Aren', 1), kopiItem('Croffle Cokelat', 1)];
    $this->actingAs($seller);

    $this->post('/penjual/kasir', ['items' => $two, 'payment_method' => 'cash', 'bundle_price' => 34000])
        ->assertSessionHas('error', 'Harga paket harus lebih murah dari harga normal (Rp34.000).');
    $this->post('/penjual/kasir', ['items' => $two, 'payment_method' => 'cash', 'bundle_price' => 50000])
        ->assertSessionHas('error', 'Harga paket harus lebih murah dari harga normal (Rp34.000).');
    $this->post('/penjual/kasir', ['items' => [kopiItem('Es Kopi Susu Aren', 1)], 'payment_method' => 'cash', 'bundle_price' => 10000])
        ->assertSessionHas('error', 'Paket bundling minimal berisi 2 barang.');
    $this->post('/penjual/kasir', ['items' => $two, 'payment_method' => 'cash', 'bundle_price' => 0])
        ->assertSessionHasErrors('bundle_price');
    $this->post('/penjual/kasir', ['items' => $two, 'payment_method' => 'cash', 'bundle_price' => 20000, 'voucher_codes' => [claimKopiVoucher()]])
        ->assertSessionHas('error', 'Paket bundling tidak bisa digabung dengan voucher.');

    expect(latestSale($seller))->toBeNull();
});

it('transaksi tanpa paket tetap memakai harga katalog penuh dan tidak ditandai paket', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/kasir', [
        'items' => [kopiItem('Es Kopi Susu Aren', 2)], 'payment_method' => 'cash', 'bundle_price' => null,
    ])->assertSessionHas('success');
    expect(latestSale($seller)->total)->toBe(36000);
    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page->where('sales.0.isBundle', false));
});

it('pengunjung, admin, koordinator, dan tamu tidak bisa mencatat paket bundling', function (?string $who) {
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->post('/penjual/kasir', [
        'items' => [kopiItem('Es Kopi Susu Aren', 1), kopiItem('Croffle Cokelat', 1)],
        'payment_method' => 'cash', 'bundle_price' => 1000,
    ]);
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    expect(latestSale(demoUser('kopisenja')))->toBeNull();
})->with(['raka', 'admin', 'dosen', null]);
