<?php

use App\Support\AppDb;

require_once __DIR__.'/helpers.php';

it('menampilkan QR check-in dengan token bisnis sendiri saja', function () {
    $kopi = demoUser('kopisenja');
    $tokens = AppDb::asService(fn ($db) => collect($db->select(
        'select b.id, t.token from businesses b join business_checkin_tokens t on t.business_id = b.id',
    ))->pluck('token', 'id'));
    $own = $tokens[sellerBusiness($kopi)->id];

    $res = $this->actingAs($kopi)->get('/penjual/qr')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Penjual/Qr')
            ->where('checkinUrl', fn ($url) => str_ends_with($url, "?t={$own}")));
    foreach ($tokens as $id => $token) {
        if ($token !== $own) {
            expect($res->getContent())->not->toContain($token);
        }
    }
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->get('/penjual/qr');
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
})->with(['raka', 'admin', 'dosen', null]);
