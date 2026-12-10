<?php

use App\Services\Rules\Upvotes;
use App\Support\AppDb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(fn () => Storage::fake('public'));

function productNames($seller): array
{
    return AppDb::asUser($seller, fn ($db) => array_map(fn ($r) => $r->name, $db->select(
        'select name from products where business_id = @app_biz order by sort_order, created_at',
    )));
}

it('menampilkan katalog sendiri saja', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/produk')
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Penjual/Produk')
            ->where('products', fn ($products) => collect($products)->every(
                fn ($p) => $p['businessId'] === sellerBusiness(demoUser('kopisenja'))->id)));
});

it('menambah produk dengan foto di urutan terakhir', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Es Teh Baru', 'price' => 8000, 'description' => 'Segar',
        'image' => UploadedFile::fake()->image('teh.jpg', 400, 300),
    ])->assertSessionHas('success');

    expect(last(productNames($seller)))->toBe('Es Teh Baru');
    $p = AppDb::asUser($seller, fn ($db) => $db->selectOne("select * from products where name = 'Es Teh Baru'"));
    expect($p->image_path)->toStartWith('media/'.sellerBusiness($seller)->id.'/produk-');
});

it('mengubah, menandai habis, menggeser, dan menghapus produk sendiri', function () {
    $seller = demoUser('kopisenja');
    $first = sellerProduct($seller);
    $this->actingAs($seller)->post("/penjual/produk/{$first->id}", ['name' => 'Nama Baru', 'price' => 12345])
        ->assertSessionHas('success');
    expect(sellerProduct($seller)->name)->toBe('Nama Baru')->and(sellerProduct($seller)->price)->toBe(12345);

    $this->patch("/penjual/produk/{$first->id}", ['is_available' => false]);
    expect((bool) sellerProduct($seller)->is_available)->toBeFalse();

    $this->patch("/penjual/produk/{$first->id}", ['move' => 'down']);
    expect(productNames($seller)[1])->toBe('Nama Baru');

    $this->delete("/penjual/produk/{$first->id}")->assertSessionHas('success');
    expect(productNames($seller))->not->toContain('Nama Baru');
});

it('menolak harga negatif atau di atas batas, dan nama terlalu pendek', function () {
    $this->actingAs(demoUser('kopisenja'))
        ->post('/penjual/produk', ['name' => 'A', 'price' => 10000001])
        ->assertSessionHasErrors(['name', 'price']);
    $this->post('/penjual/produk', ['name' => 'Abc', 'price' => -1])->assertSessionHasErrors('price');
});

it('menolak foto palsu', function () {
    $seller = demoUser('kopisenja');
    $before = count(productNames($seller));
    $this->actingAs($seller)->post('/penjual/produk', [
        'name' => 'Palsu', 'price' => 1, 'image' => UploadedFile::fake()->createWithContent('x.jpg', '<?php ?>'),
    ]);
    expect(count(productNames($seller)))->toBe($before);
});

it('penjual lain tidak bisa mengubah, menghapus, atau menggeser produk bisnis lain', function () {
    $target = sellerProduct(demoUser('dimsum'));
    $kopi = demoUser('kopisenja');
    $this->actingAs($kopi)->post("/penjual/produk/{$target->id}", ['name' => 'Diretas', 'price' => 1])->assertNotFound();
    $this->patch("/penjual/produk/{$target->id}", ['is_available' => false])->assertNotFound();
    $this->patch("/penjual/produk/{$target->id}", ['move' => 'down'])->assertNotFound();
    $this->delete("/penjual/produk/{$target->id}")->assertNotFound();

    $after = sellerProduct(demoUser('dimsum'));
    expect($after->sort_order)->toBe($target->sort_order);
    expect($after->name)->toBe($target->name)->and((bool) $after->is_available)->toBeTrue();
});

it('business_id dari browser diabaikan saat mengubah produk sendiri', function () {
    $kopi = demoUser('kopisenja');
    $own = sellerProduct($kopi);
    $dimsum = sellerBusiness(demoUser('dimsum'));
    $this->actingAs($kopi)->post("/penjual/produk/{$own->id}", [
        'name' => 'Tetap Milikku', 'price' => 1000, 'business_id' => $dimsum->id, 'sort_order' => 99,
    ])->assertSessionHas('success');

    $after = AppDb::asService(fn ($db) => $db->selectOne('select business_id, sort_order from products where id = ?', [$own->id]));
    expect($after->business_id)->toBe(sellerBusiness($kopi)->id)->and($after->sort_order)->toBe($own->sort_order);
});

it('business_id dari browser diabaikan', function () {
    $dimsum = sellerBusiness(demoUser('dimsum'));
    $before = count(productNames(demoUser('dimsum')));
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/produk', [
        'name' => 'Selundupan', 'price' => 1, 'business_id' => $dimsum->id,
    ]);
    expect(count(productNames(demoUser('dimsum'))))->toBe($before);
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $target = sellerProduct(demoUser('kopisenja'));
    $as = fn () => $who ? $this->actingAs(demoUser($who)) : $this;
    $check = fn ($res) => $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');

    $check($as()->get('/penjual/produk'));
    $check($as()->post('/penjual/produk', ['name' => 'X Y', 'price' => 1]));
    $check($as()->post("/penjual/produk/{$target->id}", ['name' => 'X Y', 'price' => 1]));
    $check($as()->patch("/penjual/produk/{$target->id}", ['is_available' => false]));
    $check($as()->patch("/penjual/produk/{$target->id}", ['move' => 'down']));
    $check($as()->delete("/penjual/produk/{$target->id}"));
    $after = sellerProduct(demoUser('kopisenja'));
    expect($after->name)->toBe($target->name)->and((bool) $after->is_available)->toBe((bool) $target->is_available);
})->with(['raka', 'admin', 'dosen', null]);

it('label Terpopuler di katalog hanya memuat produk sendiri yang masuk 10 besar hari ini', function () {
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    $dimsumProduct = sellerProduct(demoUser('dimsum'));
    AppDb::asUser(demoUser('sinta'), fn ($db) => Upvotes::add($db, $dimsumProduct->id));

    $this->actingAs($kopi)->get('/penjual/produk')->assertInertia(fn ($page) => $page
        ->has('popular.'.$product->id)
        ->missing('popular.'.$dimsumProduct->id));
});
