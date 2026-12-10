<?php

use App\Exceptions\BusinessRuleException;
use App\Services\LinkPreview;
use App\Services\Rules\Cashier;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

/*
| Produk "Demo apps": hanya brand kategori Demo Apps, berisi link https, harga 0, tidak dijual
| di kasir. Gambar preview diambil server dari og:image link itu, dijaga dari SSRF.
*/

beforeEach(function () {
    Storage::fake('public');
    LinkPreview::$resolver = fn () => ['93.184.216.34'];
});

afterEach(fn () => LinkPreview::$resolver = null);

/** Jadikan kopisenja brand Demo Apps (kategori 2). */
function makeDemoBrand(): void
{
    AppDb::asService(fn ($db) => $db->update(
        "update businesses set category2_id = (select id from categories where slug = 'demo-apps')
         where slug = (select slug from (select b.slug from businesses b join profiles p on p.business_id = b.id where p.username = 'kopisenja') x)",
    ));
}

function fakeSite(): void
{
    $png = UploadedFile::fake()->image('hero.png', 800, 400)->getContent();
    Http::fake([
        'https://demo.example.com/' => Http::response(
            '<html><head><meta property="og:image" content="/hero.png"></head><body>Hi</body></html>',
            200,
            ['Content-Type' => 'text/html; charset=utf-8'],
        ),
        'https://demo.example.com/hero.png' => Http::response($png, 200, ['Content-Type' => 'image/png']),
    ]);
}

function demoRow($seller): ?object
{
    return AppDb::asUser($seller, fn ($db) => $db->selectOne(
        "select name, price, demo_url, image_path from products where business_id = @app_biz and name = 'Aplikasi Kami'",
    ));
}

it('brand Demo Apps membuat produk demo: link tersimpan, harga 0, gambar dari og:image', function () {
    makeDemoBrand();
    fakeSite();
    $seller = demoUser('kopisenja');

    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'description' => 'Aplikasi antre', 'price' => 50000,
        'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ])->assertSessionHas('success');

    $p = demoRow($seller);
    expect($p->demo_url)->toBe('https://demo.example.com/')
        ->and((int) $p->price)->toBe(0)
        ->and($p->image_path)->toStartWith('media/'.sellerBusiness($seller)->id.'/demo-');
    Storage::disk('public')->assertExists($p->image_path);

    $this->get('/penjual/produk')->assertInertia(fn ($page) => $page->where('isDemoBrand', true)
        ->where('products', fn ($ps) => collect($ps)->firstWhere('name', 'Aplikasi Kami')['demoUrl'] === 'https://demo.example.com/'));
});

it('brand bukan Demo Apps ditolak membuat produk demo', function () {
    fakeSite();
    $seller = demoUser('kopisenja');

    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ])->assertSessionHas('error', 'Produk demo hanya untuk brand kategori Demo Apps.');

    expect(demoRow($seller))->toBeNull();
    Http::assertNothingSent();
    $this->get('/penjual/produk')->assertInertia(fn ($page) => $page->where('isDemoBrand', false));
});

it('pengunjung, admin, koordinator, dan tamu tidak bisa membuat produk demo', function (?string $who) {
    makeDemoBrand();
    fakeSite();
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ]);
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    expect(demoRow(demoUser('kopisenja')))->toBeNull();
    Http::assertNothingSent();
})->with(['raka', 'admin', 'dosen', null]);

it('link demo wajib https', function (string $url) {
    makeDemoBrand();
    fakeSite();
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => $url,
    ])->assertSessionHasErrors('demo_url');
    Http::assertNothingSent();
})->with(['http://demo.example.com', 'javascript:alert(1)', 'data:text/html,hi', 'demo.example.com', '']);

it('tidak membuka alamat internal (SSRF): produk tersimpan tanpa gambar', function (array $ips) {
    makeDemoBrand();
    fakeSite();
    LinkPreview::$resolver = fn () => $ips;
    $seller = demoUser('kopisenja');

    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ])->assertSessionHas('success');

    Http::assertNothingSent();
    expect(demoRow($seller)->image_path)->toBeNull();
})->with([
    'loopback' => [['127.0.0.1']],
    'privat' => [['10.0.0.5']],
    'metadata cloud' => [['169.254.169.254']],
    'cgnat' => [['100.64.1.1']],
    'benchmark' => [['198.18.0.1']],
    'dokumentasi' => [['192.0.2.10']],
    'campuran publik + privat' => [['93.184.216.34', '192.168.1.1']],
]);

it('menolak link berupa alamat IP, port lain, atau user:password', function (string $url) {
    expect(fn () => LinkPreview::safeTarget($url))->toThrow(RuntimeException::class);
})->with(['https://127.0.0.1/', 'https://93.184.216.34/', 'https://demo.example.com:8443/', 'https://a:b@demo.example.com/', 'https://localhost/']);

it('redirect ke alamat internal tidak diikuti', function () {
    makeDemoBrand();
    LinkPreview::$resolver = fn (string $host) => $host === 'internal.example.com' ? ['10.0.0.1'] : ['93.184.216.34'];
    Http::fake([
        'https://demo.example.com/' => Http::response('', 302, ['Location' => 'https://internal.example.com/']),
        '*' => Http::response('<meta property="og:image" content="https://internal.example.com/x.png">', 200, ['Content-Type' => 'text/html']),
    ]);
    $seller = demoUser('kopisenja');

    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ])->assertSessionHas('success');

    Http::assertSentCount(1);
    expect(demoRow($seller)->image_path)->toBeNull();
});

it('produk demo tidak muncul dan tidak bisa dicatat di kasir, tapi tampil di sisi pengunjung', function () {
    makeDemoBrand();
    fakeSite();
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ])->assertSessionHas('success');
    $id = AppDb::asUser($seller, fn ($db) => $db->selectOne("select id from products where name = 'Aplikasi Kami'")->id);

    $this->get('/penjual/kasir')->assertInertia(fn ($page) => $page->where('products', fn ($ps) => ! collect($ps)->contains('id', $id)));
    // Kasir buka hari ini (hari ke-1, batch 1), supaya penolakan benar-benar karena produk demo.
    AppDb::asService(fn ($db) => $db->update(
        'update events set starts_on = ?, ends_on = ? where id = 1',
        [Jakarta::today(), now('Asia/Jakarta')->addDays(3)->toDateString()],
    ));
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = 1 where id = ?', [sellerBusiness($seller)->id]));
    expect(fn () => AppDb::asUser($seller, fn ($db) => Cashier::record($db, [['product_id' => $id, 'quantity' => 1]], 'cash')))
        ->toThrow(BusinessRuleException::class, 'Produk tidak ada di katalog bisnis ini.');

    auth()->logout();
    $slug = sellerBusiness($seller)->slug;
    $product = collect($this->get("/bisnis/{$slug}")->viewData('page')['props']['products'])->firstWhere('id', $id);
    expect($product['demoUrl'])->toBe('https://demo.example.com/');
});

it('mengubah produk demo: link sama tidak mengambil ulang, link baru mengambil ulang', function () {
    makeDemoBrand();
    fakeSite();
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/',
    ]);
    $id = AppDb::asUser($seller, fn ($db) => $db->selectOne("select id from products where name = 'Aplikasi Kami'")->id);
    $first = demoRow($seller)->image_path;

    $this->post("/penjual/produk/{$id}", ['name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/'])
        ->assertSessionHas('success');
    expect(demoRow($seller)->image_path)->toBe($first);
    Http::assertSentCount(2);

    $this->post("/penjual/produk/{$id}", ['name' => 'Aplikasi Kami', 'price' => 0, 'is_demo' => true, 'demo_url' => 'https://demo.example.com/?v=2'])
        ->assertSessionHas('success');
    expect(demoRow($seller)->demo_url)->toBe('https://demo.example.com/?v=2');
    Storage::disk('public')->assertMissing($first);
});
