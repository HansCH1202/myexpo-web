<?php

use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

require_once __DIR__.'/helpers.php';

/** Acara mulai hari ini dan semua stan ikut kedua batch: batas voucher = hari ke-4 pukul 13.30. */
beforeEach(function () {
    $start = CarbonImmutable::parse(Jakarta::today());
    AppDb::asService(function ($db) use ($start) {
        $db->update('update events set starts_on = ?, ends_on = ? where id = 1', [$start->toDateString(), $start->addDays(3)->toDateString()]);
        $db->update('update businesses set batch = 3');
    });
});

function voucherInput(array $extra = []): array
{
    return [
        'title' => 'Potongan Rp5.000',
        'discount_value' => 5000,
        'quota' => 20,
        'claim_starts_at' => now()->subHour()->toIso8601String(),
        'claim_ends_at' => now()->addDay()->toIso8601String(),
        'redeem_until' => now()->addDays(2)->toIso8601String(),
        ...$extra,
    ];
}

function ownVoucher($seller): ?object
{
    return AppDb::asUser($seller, fn ($db) => $db->selectOne(
        'select * from vouchers where business_id = @app_biz order by created_at desc limit 1',
    ));
}

it('menampilkan Voucher Drop sendiri', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/voucher')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Penjual/Voucher')->has('vouchers', 1));
    $this->actingAs(demoUser('dimsum'))->get('/penjual/voucher')
        ->assertInertia(fn ($page) => $page->has('vouchers', 0));
});

it('membuat, mengubah, dan menonaktifkan voucher sendiri', function () {
    $seller = demoUser('dimsum');
    $this->actingAs($seller)->post('/penjual/voucher', voucherInput())->assertSessionHas('success');
    $v = ownVoucher($seller);
    expect($v->discount_type)->toBe('amount')->and($v->discount_value)->toBe(5000);

    $this->put("/penjual/voucher/{$v->id}", voucherInput(['title' => 'Judul Baru', 'quota' => 30]))
        ->assertSessionHas('success');
    expect(ownVoucher($seller)->title)->toBe('Judul Baru');

    $this->patch("/penjual/voucher/{$v->id}/aktif", ['is_active' => false]);
    expect((bool) ownVoucher($seller)->is_active)->toBeFalse();
});

it('menolak jadwal terbalik dan kuota nol', function () {
    $this->actingAs(demoUser('dimsum'))->post('/penjual/voucher', voucherInput([
        'claim_ends_at' => now()->subDays(2)->toIso8601String(), 'quota' => 0,
    ]))->assertSessionHasErrors(['claim_ends_at', 'quota']);
});

it('setelah diklaim, potongan & judul dikunci dan kuota tidak boleh di bawah klaim', function () {
    $seller = demoUser('kopisenja');
    $v = ownVoucher($seller);
    AppDb::asUser(demoUser('raka'), fn ($db) => Vouchers::claim($db, $v->id));

    $this->actingAs($seller)->put("/penjual/voucher/{$v->id}", voucherInput(['title' => 'Diganti', 'discount_value' => 99999]));
    $after = ownVoucher($seller);
    expect($after->title)->toBe($v->title)->and($after->discount_value)->toBe($v->discount_value);

    $this->put("/penjual/voucher/{$v->id}", voucherInput(['quota' => 1, 'title' => $v->title]))->assertSessionHas('error');
});

it('penjual lain tidak bisa mengubah atau menonaktifkan voucher bisnis lain', function () {
    $v = ownVoucher(demoUser('kopisenja'));
    $this->actingAs(demoUser('dimsum'))->put("/penjual/voucher/{$v->id}", voucherInput())->assertNotFound();
    $this->patch("/penjual/voucher/{$v->id}/aktif", ['is_active' => false])->assertNotFound();
    expect((bool) ownVoucher(demoUser('kopisenja'))->is_active)->toBeTrue();
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $v = ownVoucher(demoUser('kopisenja'));
    $as = fn () => $who ? $this->actingAs(demoUser($who)) : $this;
    $check = fn ($res) => $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');

    $check($as()->get('/penjual/voucher'));
    $check($as()->post('/penjual/voucher', voucherInput()));
    $check($as()->put("/penjual/voucher/{$v->id}", voucherInput(['title' => 'Diretas'])));
    $check($as()->patch("/penjual/voucher/{$v->id}/aktif", ['is_active' => false]));
    $check($as()->delete("/penjual/voucher/{$v->id}"));
    $after = ownVoucher(demoUser('kopisenja'));
    expect($after->title)->toBe($v->title)->and((bool) $after->is_active)->toBeTrue();
})->with(['raka', 'admin', 'dosen', null]);

it('menyimpan waktu form (WIB) sebagai UTC dan mengirim ISO ke browser', function () {
    $seller = demoUser('dimsum');
    AppDb::asService(fn ($db) => $db->update("update events set starts_on = '2026-12-14', ends_on = '2026-12-17' where id = 1"));
    $this->actingAs($seller)->post('/penjual/voucher', voucherInput([
        'claim_starts_at' => '2026-12-14T09:00:00+07:00',
        'claim_ends_at' => '2026-12-14T15:00:00+07:00',
        'redeem_until' => '2026-12-16T16:00:00+07:00',
    ]))->assertSessionHas('success');

    $v = ownVoucher($seller);
    expect($v->claim_starts_at)->toStartWith('2026-12-14 02:00:00')
        ->and($v->redeem_until)->toStartWith('2026-12-16 09:00:00');
    $this->get('/penjual/voucher')->assertInertia(fn ($page) => $page
        ->where('vouchers.0.claimStartsAt', '2026-12-14T02:00:00Z')
        ->where('vouchers.0.redeemUntil', '2026-12-16T09:00:00Z'));
});

it('kolom yang dikelola server tidak bisa diisi dari browser', function () {
    $seller = demoUser('dimsum');
    $kopi = sellerBusiness(demoUser('kopisenja'));
    $this->actingAs($seller)->post('/penjual/voucher', voucherInput([
        'kind' => 'badge', 'business_id' => $kopi->id, 'claimed_count' => 15, 'discount_type' => 'percent', 'is_active' => false,
    ]))->assertSessionHas('success');

    $v = ownVoucher($seller);
    expect($v->kind)->toBe('business')->and($v->business_id)->toBe(sellerBusiness($seller)->id)
        ->and($v->claimed_count)->toBe(0)->and($v->discount_type)->toBe('amount')->and((bool) $v->is_active)->toBeTrue();

    $this->put("/penjual/voucher/{$v->id}", voucherInput(['claimed_count' => 15, 'is_active' => false, 'kind' => 'badge']))
        ->assertSessionHas('success');
    $after = ownVoucher($seller);
    expect($after->claimed_count)->toBe(0)->and($after->kind)->toBe('business')->and((bool) $after->is_active)->toBeTrue();
});

it('penjual tidak bisa mengubah voucher panitia (badge)', function () {
    $id = (string) Str::uuid();
    // Voucher panitia dibuat langsung (sebagai admin/sistem) hanya untuk tes ini.
    AppDb::asService(fn ($db) => $db->insert(
        "insert into vouchers (id, kind, business_id, title, discount_type, discount_value, quota, required_badges,
            claim_starts_at, claim_ends_at, redeem_until, is_active)
         values (?, 'badge', null, 'Voucher Panitia', 'amount', 5000, 10, 3, ?, ?, ?, 1)",
        [$id, '2026-12-01 00:00:00', '2026-12-30 00:00:00', '2026-12-31 00:00:00'],
    ));

    $this->actingAs(demoUser('kopisenja'))->put("/penjual/voucher/{$id}", voucherInput(['title' => 'Diretas']))->assertNotFound();
    $this->patch("/penjual/voucher/{$id}/aktif", ['is_active' => false])->assertNotFound();
    $this->delete("/penjual/voucher/{$id}")->assertNotFound();
    $v = AppDb::asService(fn ($db) => $db->selectOne('select title, is_active from vouchers where id = ?', [$id]));
    expect($v->title)->toBe('Voucher Panitia')->and((bool) $v->is_active)->toBeTrue();
});

it('menghapus voucher sendiri yang belum diklaim', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/voucher', voucherInput(['title' => 'Untuk dihapus']))->assertSessionHas('success');
    $v = ownVoucher($seller);
    expect($v->title)->toBe('Untuk dihapus');

    $this->delete("/penjual/voucher/{$v->id}")->assertSessionHas('success');
    expect(AppDb::asUser($seller, fn ($db) => $db->selectOne('select id from vouchers where id = ?', [$v->id])))->toBeNull();
});

it('voucher yang sudah diklaim tidak bisa dihapus', function () {
    $seller = demoUser('kopisenja');
    $v = ownVoucher($seller);
    AppDb::asUser(demoUser('raka'), fn ($db) => Vouchers::claim($db, $v->id));

    $this->actingAs($seller)->delete("/penjual/voucher/{$v->id}")->assertSessionHas('error');
    expect(ownVoucher($seller)->id)->toBe($v->id)
        ->and(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from voucher_claims where voucher_id = ?', [$v->id])->n))->toBe(1);
});

it('penjual lain tidak bisa menghapus voucher bisnis lain', function () {
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/voucher', voucherInput(['title' => 'Milik Kopi']));
    $v = ownVoucher(demoUser('kopisenja'));
    $this->actingAs(demoUser('dimsum'))->delete("/penjual/voucher/{$v->id}")->assertNotFound();
    $this->delete('/penjual/voucher/bukan-uuid')->assertNotFound();
    expect(ownVoucher(demoUser('kopisenja'))->id)->toBe($v->id);
});

it('klaim dan tebus voucher paling lambat hari jualan terakhir batch pukul 13.30', function () {
    $seller = demoUser('dimsum');
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = 1 where id = ?', [sellerBusiness($seller)->id]));
    $day2 = CarbonImmutable::parse(Jakarta::today())->addDay()->toDateString();

    $this->actingAs($seller)->get('/penjual/voucher')
        ->assertInertia(fn ($page) => $page->where('sellingEnd', Jakarta::iso(Jakarta::toDb("{$day2} 13:30"))));

    $this->post('/penjual/voucher', voucherInput(['claim_ends_at' => "{$day2}T13:00", 'redeem_until' => "{$day2}T13:45"]))
        ->assertSessionHas('error', fn ($m) => str_contains($m, 'paling lambat') && str_contains($m, '13.30'));
    $this->post('/penjual/voucher', voucherInput(['claim_ends_at' => "{$day2}T13:00", 'redeem_until' => "{$day2}T13:30"]))
        ->assertSessionHas('success');
});
