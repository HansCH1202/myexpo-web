<?php

use App\Support\AppDb;

/*
| Akun penjual tidak memakai sisi pengunjung (keputusan pemilik proyek, 6 Des 2026).
| Halaman pengunjung -> diarahkan ke /penjual; aksi pengunjung -> 403 tanpa mengubah data.
| Pengecualian: pratinjau halaman publik bisnisnya sendiri.
*/

dataset('halaman pengunjung', ['/', '/jelajahi', '/ranking', '/peta', '/aktivitas', '/akun', '/wishlist', '/pindai', '/c/T2', '/bisnis/kopi-senja-feb']);

it('penjual diarahkan ke dashboard penjual dari halaman pengunjung', function (string $path) {
    $this->actingAs(demoUser('dimsum'))->get($path)->assertRedirect('/penjual');
})->with('halaman pengunjung');

it('penjual tetap bisa melihat halaman publik bisnisnya sendiri', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/bisnis/kopi-senja-feb')->assertOk();
});

it('aksi pengunjung ditolak untuk penjual dan tidak mengubah data', function () {
    $seller = demoUser('dimsum');
    [$product, $voucher, $post] = AppDb::asService(fn ($db) => [
        $db->selectOne("select id from products where name = 'Es Kopi Susu Aren'")->id,
        $db->selectOne('select id from vouchers limit 1')->id,
        '00000000-0000-4000-8000-000000000000',
    ]);

    $this->actingAs($seller)->post("/produk/{$product}/upvote")->assertForbidden();
    $this->actingAs($seller)->post("/produk/{$product}/wishlist")->assertForbidden();
    $this->actingAs($seller)->post("/voucher/{$voucher}/klaim")->assertForbidden();
    $this->actingAs($seller)->post('/c/T2', ['token' => 'apa-saja'])->assertForbidden();
    $this->actingAs($seller)->post("/polling/{$post}", ['option_id' => $post])->assertForbidden();
    $this->actingAs($seller)->patch('/akun', ['display_name' => 'Ganti'])->assertForbidden();

    $count = fn (string $table) => AppDb::asService(fn ($db) => (int) $db->selectOne("select count(*) as n from {$table} where user_id = ?", [$seller->getKey()])->n);
    expect($count('upvotes'))->toBe(0)
        ->and($count('wishlist_items'))->toBe(0)
        ->and($count('voucher_claims'))->toBe(0)
        ->and($count('checkins'))->toBe(0);
});

it('pengunjung, tamu, admin, dan koordinator tetap bisa membuka sisi pengunjung', function (?string $user) {
    $request = $user ? $this->actingAs(demoUser($user)) : $this;
    $request->get('/jelajahi')->assertOk();
    $request->get('/bisnis/kopi-senja-feb')->assertOk();
})->with([null, 'raka', 'admin', 'dosen']);

it('penjual tetap bisa membuka dashboard dan mengganti password', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->get('/penjual')->assertOk();
    $this->actingAs($seller)->get('/akun/password')->assertOk();
});
