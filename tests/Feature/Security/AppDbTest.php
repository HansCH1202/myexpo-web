<?php

use App\Exceptions\BusinessRuleException;
use App\Services\Rules\CheckIns;
use App\Services\Rules\Upvotes;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use App\Support\Visibility;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
| Jaminan dasar akses database. Kalau salah satu tes ini gagal, JANGAN dilonggarkan:
| berarti ada celah di lapisan data.
*/

it('tes berjalan dengan akun aplikasi, bukan akun pemilik', function () {
    expect(config('database.connections.mysql.username'))
        ->not->toBe(config('database.connections.mysql_owner.username'));
});

it('akun aplikasi tidak bisa menghapus log admin', function () {
    DB::delete('delete from audit_log');
})->throws(QueryException::class, 'command denied');

it('akun aplikasi tidak bisa mengubah atau menghapus riwayat transaksi', function () {
    expect(fn () => DB::update("update sale_events set action = 'create'"))->toThrow(QueryException::class, 'command denied')
        ->and(fn () => DB::delete('delete from sale_events'))->toThrow(QueryException::class, 'command denied');
});

it('akun aplikasi tidak bisa mengubah catatan migrasi', function () {
    DB::delete('delete from migrations');
})->throws(QueryException::class, 'command denied');

it('pengunjung hanya melihat profilnya sendiri', function () {
    $rows = AppDb::asUser(demoUser('raka'), fn ($db) => $db->select('select username from profiles pr where '.Visibility::profiles('pr')));
    expect(collect($rows)->pluck('username')->all())->toBe(['raka']);
});

it('tamu tidak melihat profil siapa pun', function () {
    $rows = AppDb::asUser(null, fn ($db) => $db->select('select username from profiles pr where '.Visibility::profiles('pr')));
    expect($rows)->toBe([]);
});

it('staf melihat semua profil', function () {
    $count = AppDb::asUser(demoUser('dosen'), fn ($db) => count($db->select('select username from profiles pr where '.Visibility::profiles('pr'))));
    expect($count)->toBe(7);
});

it('konteks pengguna terisi di dalam AppDb dan kosong lagi sesudahnya', function () {
    $raka = demoUser('raka');
    $inside = AppDb::asUser($raka, fn ($db) => $db->selectOne('select @app_uid as uid, @app_biz as biz, @app_staff as staff'));
    expect($inside->uid)->toBe($raka->getKey())
        ->and($inside->biz)->toBeNull()
        ->and((int) $inside->staff)->toBe(0)
        ->and(DB::selectOne('select @app_uid as uid')->uid)->toBeNull();
});

it('AppDb bersarang mengembalikan konteks blok luar', function () {
    $seller = demoUser('kopisenja');
    $outer = AppDb::asUser($seller, function ($db) {
        AppDb::asUser(demoUser('raka'), fn ($inner) => $inner->select('select 1'));

        return $db->selectOne('select @app_biz as biz')->biz;
    });
    expect($outer)->toBe($seller->profile()->businessId);
});

it('konteks pengguna tidak bisa dipakai di luar AppDb', function () {
    AppDb::userId();
})->throws(LogicException::class);

it('pesan aturan bisnis menjadi BusinessRuleException', function () {
    $voucherId = AppDb::asService(fn ($db) => $db->selectOne('select id from vouchers limit 1')->id);

    // Akun penjual tidak memakai fitur pengunjung.
    expect(fn () => AppDb::asUser(demoUser('kopisenja'), fn ($db) => Vouchers::claim($db, $voucherId)))
        ->toThrow(BusinessRuleException::class, 'Akun penjual tidak bisa memakai fitur pengunjung.');
});

it('akun admin dan koordinator tidak bisa upvote, wishlist, klaim voucher, atau check-in', function (string $who) {
    $voucherId = AppDb::asService(fn ($db) => $db->selectOne("select id from vouchers where kind = 'business' limit 1")->id);
    $productId = AppDb::asService(fn ($db) => $db->selectOne('select id from products limit 1')->id);
    $stand = AppDb::asService(fn ($db) => $db->selectOne('select b.stand_code, t.token from businesses b
        join business_checkin_tokens t on t.business_id = b.id where b.stand_code is not null limit 1'));
    $staff = demoUser($who);
    $message = 'Akun panitia tidak bisa memakai fitur pengunjung.';

    expect(fn () => AppDb::asUser($staff, fn ($db) => Vouchers::claim($db, $voucherId)))->toThrow(BusinessRuleException::class, $message)
        ->and(fn () => AppDb::asUser($staff, fn ($db) => Upvotes::add($db, $productId)))->toThrow(BusinessRuleException::class, $message)
        ->and(fn () => AppDb::asUser($staff, fn ($db) => Upvotes::addWishlist($db, $productId)))->toThrow(BusinessRuleException::class, $message)
        ->and(fn () => AppDb::asUser($staff, fn ($db) => CheckIns::checkIn($db, $stand->stand_code, $stand->token)))->toThrow(BusinessRuleException::class, $message);

    $this->actingAs($staff)->post("/voucher/{$voucherId}/klaim")->assertSessionHas('error', $message);
    expect(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from voucher_claims where voucher_id = ?', [$voucherId])->n))->toBe(0);
})->with(['admin', 'dosen']);
