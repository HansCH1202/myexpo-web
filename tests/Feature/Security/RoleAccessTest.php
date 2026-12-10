<?php

/*
| Pembagian area per peran. Setiap area baru WAJIB menambah kasus di sini atau
| di tes areanya sendiri: yang berhak boleh, yang tidak berhak DITOLAK.
*/

it('tamu diarahkan ke halaman masuk', function (string $url) {
    $this->get($url)->assertRedirect('/masuk');
})->with(['/akun', '/penjual', '/admin']);

it('pengunjung ditolak dari area penjual dan admin', function (string $url) {
    $this->actingAs(demoUser('raka'))->get($url)->assertForbidden();
})->with(['/penjual', '/admin']);

it('penjual ditolak dari area admin', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/admin')->assertForbidden();
});

it('admin dan koordinator ditolak dari area penjual', function (string $username) {
    $this->actingAs(demoUser($username))->get('/penjual')->assertForbidden();
})->with(['admin', 'dosen']);

it('setiap peran bisa membuka areanya sendiri', function (string $username, string $url) {
    $this->actingAs(demoUser($username))->get($url)->assertOk();
})->with([
    ['raka', '/akun'],
    ['kopisenja', '/penjual'],
    ['admin', '/admin'],
    ['dosen', '/admin'],
]);

it('menambahkan header keamanan', function () {
    $this->get('/masuk')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('data bersama ke browser tidak berisi hash password atau metadata akun', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual')
        ->assertInertia(fn ($page) => $page
            ->where('auth.user.username', 'kopisenja')
            ->where('auth.user.role', 'seller')
            ->missing('auth.user.password')
            ->missing('auth.user.raw_app_meta_data'));
});
