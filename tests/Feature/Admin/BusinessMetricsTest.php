<?php

use App\Services\Rules\Cashier;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

/** Bisnis + produk pertama milik akun penjual contoh. */
function metricsBiz(string $seller): object
{
    return AppDb::asUser(demoUser($seller), fn ($db) => $db->selectOne(
        'select b.id, b.name, p.id as product_id, p.name as product_name
         from businesses b join products p on p.business_id = b.id
         where b.id = @app_biz order by p.sort_order limit 1',
    ));
}

/** Jadwal acara: $offset hari dari hari ini (0 = mulai hari ini). */
function metricsEvent(int $offset, string $phase): void
{
    $start = CarbonImmutable::parse(Jakarta::today())->addDays($offset);
    AppDb::asService(fn ($db) => $db->update(
        'update events set starts_on = ?, ends_on = ?, phase = ? where id = 1',
        [$start->toDateString(), $start->addDays(3)->toDateString(), $phase],
    ));
}

it('admin dan koordinator melihat metrik satu brand: KPI, grafik, dan riwayat transaksi', function (string $who) {
    metricsEvent(0, 'live');
    $kopi = metricsBiz('kopisenja');
    foreach (range(1, 6) as $n) {
        AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::record($db, [['product_id' => $kopi->product_id, 'quantity' => 1]], 'qris'));
    }

    $this->actingAs(demoUser($who))->get("/admin/bisnis/{$kopi->id}/metrik")
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Metrik')
            ->where('business.id', $kopi->id)
            ->where('business.name', $kopi->name)
            ->where('live', true)
            ->where('period.total.sales', 6)
            ->has('period.slots')
            ->has('period.options')
            ->where('sales.count', 6)
            ->has('sales.recent', 6)
            ->where('sales.recent.0.items.0.productName', $kopi->product_name)
            ->missing('sales.recent.0.codes')
            ->missing('products')
            ->missing('vouchers'));
})->with(['admin', 'dosen']);

it('metrik hanya berisi angka brand yang dibuka, bukan brand lain', function () {
    metricsEvent(0, 'live');
    $kopi = metricsBiz('kopisenja');
    $dimsum = metricsBiz('dimsum');
    AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::record($db, [['product_id' => $kopi->product_id, 'quantity' => 1]], 'cash'));

    $this->actingAs(demoUser('admin'))->get("/admin/bisnis/{$dimsum->id}/metrik")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('business.id', $dimsum->id)->where('sales.count', 0)->has('sales.recent', 0));
});

it('tab periode dari URL hanya menerima pilihan buatan server', function () {
    metricsEvent(4, 'pre_event');
    $kopi = metricsBiz('kopisenja');

    $this->actingAs(demoUser('admin'))->get("/admin/bisnis/{$kopi->id}/metrik?periode=today")
        ->assertInertia(fn ($page) => $page->where('period.value', 'today'));
    $this->actingAs(demoUser('admin'))->get("/admin/bisnis/{$kopi->id}/metrik?periode=ngawur")
        ->assertInertia(fn ($page) => $page->where('period.value', 'week'));
});

it('menolak penjual (termasuk pemilik brand), pengunjung, dan tamu', function (?string $who) {
    $kopi = metricsBiz('kopisenja');
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->get("/admin/bisnis/{$kopi->id}/metrik");
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
})->with(['kopisenja', 'dimsum', 'raka', null]);

it('brand yang tidak ada = 404, id bukan UUID = 404', function () {
    $this->actingAs(demoUser('admin'))->get('/admin/bisnis/00000000-0000-4000-8000-000000000000/metrik')->assertNotFound();
    $this->actingAs(demoUser('admin'))->get('/admin/bisnis/abc/metrik')->assertNotFound();
});

it('konteks baca bisnis lain hanya untuk admin/koordinator', function (string $who) {
    $kopi = metricsBiz('kopisenja');
    expect(fn () => AppDb::asStaffViewingBusiness(demoUser($who), $kopi->id, fn ($db) => 1))
        ->toThrow(LogicException::class);
})->with(['kopisenja', 'raka']);
