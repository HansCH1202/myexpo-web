<?php

use App\Models\User;
use App\Services\Accounts;
use App\Services\Usernames;
use App\Support\AppDb;
use Illuminate\Database\QueryException;

/** Aturan username brand (nama brand asli). Lihat App\Services\Usernames. */
const BRAND_PASSWORD = 'password-awal-uji-1';

/** Daftarkan brand lewat form admin (StoreBusinessRequest + BusinessRegistrar). */
function registerBrand(mixed $test, string $username, string $stand = 'B1', ?string $as = 'admin'): mixed
{
    $req = $as ? $test->actingAs(demoUser($as)) : $test;

    return $req->post('/admin/bisnis', [
        'name' => is_string($username) && trim($username) !== '' ? mb_substr($username, 0, 80) : 'Brand Uji',
        'category_id' => 1,
        'stand_code' => $stand,
        'batch' => 2,
        'username' => $username,
        'password' => BRAND_PASSWORD,
    ]);
}

function brandUser(string $username): ?User
{
    return User::query()->where('username', $username)->first();
}

// --- Normalisasi -------------------------------------------------------------

it('merapikan spasi tak terlihat, karakter tak terlihat, kutip, huruf lebar penuh, dan spasi ganda', function (string $raw, string $expected) {
    expect(Usernames::normalize($raw))->toBe($expected);
})->with([
    'nbsp' => ["Nourish\u{00A0}&\u{00A0}Nosh", 'Nourish & Nosh'],
    'thin/ideographic' => ["Nourish\u{2009}&\u{3000}Nosh", 'Nourish & Nosh'],
    'zero width' => ["Nou\u{200B}rish & No\u{FEFF}sh", 'Nourish & Nosh'],
    'kutip miring' => ["Dak\u{2019} N Chick", "Dak' N Chick"],
    'lebar penuh' => ["\u{FF2E}ourish & Nosh", 'Nourish & Nosh'],
    'tepi & ganda' => ['  Nourish   &  Nosh ', 'Nourish & Nosh'],
]);

it('kerangka anti nama mirip', function () {
    expect(Usernames::skeleton('Pick Me Up!'))->toBe('pickmeup')
        ->and(Usernames::skeleton('Nourish-&-Nosh'))->toBe(Usernames::skeleton('Nourish & Nosh'));
});

// --- Buat akun brand (admin) -----------------------------------------------

it('menerima nama brand asli sebagai username', function (string $username, string $stand) {
    registerBrand($this, $username, $stand)->assertSessionHasNoErrors();

    $user = brandUser($username);
    expect($user)->not->toBeNull()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->profile()->role)->toBe('seller');
})->with([
    ['Nourish & Nosh', 'B1'],
    ["Dak' N Chick", 'B2'],
    ['ChocoNourish.id', 'D1'],
    ['Wastra Authenticity Passport (WAP)', 'D2'],
]);

it('menolak username yang sama walau beda huruf besar/spasi', function (string $dup) {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();

    registerBrand($this, $dup, 'B2')->assertSessionHasErrors(['username' => Usernames::TAKEN_MESSAGE]);
    expect(AppDb::asService(fn ($db) => $db->selectOne("select count(*) as n from users where username_key = 'nourish & nosh'"))->n)->toBe(1);
})->with([
    'huruf kecil' => 'nourish & nosh',
    'spasi tepi' => ' Nourish & Nosh ',
    'spasi ganda' => 'Nourish  &  Nosh',
    'nbsp' => "Nourish\u{00A0}&\u{00A0}Nosh",
    'sama persis' => 'Nourish & Nosh',
]);

it('menolak username yang terlalu mirip dengan brand lain', function (string $similar) {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();

    registerBrand($this, $similar, 'B2')->assertSessionHasErrors(['username' => Usernames::SIMILAR_MESSAGE]);
})->with(['NourishNosh', 'Nourish-&-Nosh']);

it('menolak format username yang tidak sah', function (string $bad) {
    registerBrand($this, $bad, 'B1')->assertSessionHasErrors('username');
    expect(brandUser(Usernames::normalize($bad)))->toBeNull();
})->with([
    'kosong' => '',
    'spasi saja' => ' ',
    'awal simbol' => '&abc',
    'tag html' => '<script>',
    'at' => 'a@b',
    'garis miring' => 'a/b',
    'kutip ganda' => 'a"b',
    'emoji' => "Kopi \u{2615}",
    'non-latin' => 'Кофе',
    '41 karakter' => str_repeat('a', 41),
]);

it('database juga menolak username di luar format (lapis kedua)', function (string $bad) {
    // 3819 = ER_CHECK_CONSTRAINT_VIOLATED (MySQL); MariaDB 4025.
    expect(fn () => AppDb::connection()->insert(
        'insert into users (id, username, password) values (uuid(), ?, ?)',
        [$bad, 'x'],
    ))->toThrow(QueryException::class, 'users_username_format');
})->with([' Spasi Tepi', 'Dua  Spasi', '<script>', 'a@b']);

it('hanya admin yang boleh membuat akun brand (dan username-nya)', function (?string $who) {
    $res = registerBrand($this, 'Brand Terlarang', 'B1', $who);
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    expect(brandUser('Brand Terlarang'))->toBeNull();
})->with(['dosen', 'kopisenja', 'raka', null]);

it('Accounts menolak username brand tidak sah walau dipanggil langsung', function () {
    expect(fn () => Accounts::create('<script>', BRAND_PASSWORD))->toThrow(InvalidArgumentException::class);
});

// --- Login -------------------------------------------------------------------

it('login dengan variasi huruf besar/spasi masuk ke akun brand yang benar', function (string $typed) {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();
    registerBrand($this, "Dak' N Chick", 'B2')->assertSessionHasNoErrors();
    $this->post('/keluar');

    $this->post('/masuk', ['username' => $typed, 'password' => BRAND_PASSWORD]);
    $this->assertAuthenticatedAs(brandUser('Nourish & Nosh'));
})->with([
    'persis' => 'Nourish & Nosh',
    'huruf kecil' => 'nourish & nosh',
    'spasi berantakan' => '  nourish  &  nosh ',
    'huruf besar' => 'NOURISH & NOSH',
    'nbsp' => "Nourish\u{00A0}&\u{00A0}Nosh",
]);

it('login nama mirip tidak masuk, dengan pesan umum', function () {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();
    $this->post('/keluar');

    $this->post('/masuk', ['username' => 'NourishNosh', 'password' => BRAND_PASSWORD])
        ->assertSessionHasErrors(['username' => 'Username atau password salah.']);
    $this->assertGuest();
});

it('login pertama akun brand wajib ganti password, dan password awal tidak boleh dipakai lagi', function () {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();
    $this->post('/keluar');
    $this->post('/masuk', ['username' => 'nourish & nosh', 'password' => BRAND_PASSWORD]);

    $this->get('/penjual')->assertRedirect('/akun/password');
    $this->put('/akun/password', [
        'current_password' => BRAND_PASSWORD,
        'password' => BRAND_PASSWORD,
        'password_confirmation' => BRAND_PASSWORD,
    ])->assertSessionHasErrors('password');
    expect(brandUser('Nourish & Nosh')->must_change_password)->toBeTrue();
});

// --- Daftar pengunjung: tetap aturan lama -------------------------------------

it('daftar pengunjung tetap aturan lama dan tidak boleh meniru nama brand', function (string $username) {
    registerBrand($this, 'Nourish & Nosh', 'B1')->assertSessionHasNoErrors();
    $this->post('/keluar');

    $this->post('/daftar', ['username' => $username, 'password' => 'password-kuat-1', 'password_confirmation' => 'password-kuat-1'])
        ->assertSessionHasErrors('username');
    $this->assertGuest();
})->with(['Nourish & Nosh', 'nourishnosh', 'nourish_nosh']);

it('nama brand dari form admin dirapikan sama seperti username', function () {
    registerBrand($this, "Dak\u{2019}\u{00A0}N  Chick", 'B1')->assertSessionHasNoErrors();

    $name = AppDb::asService(fn ($db) => $db->selectOne("select name from businesses where stand_code = 'B1' and batch = 2"))->name;
    expect($name)->toBe("Dak' N Chick")
        ->and(brandUser("Dak' N Chick"))->not->toBeNull();
});
