<?php

use App\Support\AppDb;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(fn () => Storage::fake('public'));

function profileInput(array $extra = []): array
{
    return [
        'category2_id' => 2,
        'tagline' => 'Kopi baru',
        'description' => 'Deskripsi',
        'instagram' => 'https://instagram.com/kopibaru.feb',
        'whatsapp' => '0812 3456 7890',
        ...$extra,
    ];
}

it('menampilkan halaman profil bisnis sendiri', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/profil')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Penjual/Profil')
            ->where('business.name', 'Kopi Senja FEB')
            ->missing('business.programStudy')
            ->has('categories')
            ->has('sellerBusiness'));
});

it('menyimpan profil, menormalkan Instagram & WhatsApp, dan mengunggah logo', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/profil', profileInput([
        'logo' => UploadedFile::fake()->image('logo.png', 100, 100),
    ]))->assertRedirect()->assertSessionHas('success');

    $b = sellerBusiness($seller);
    expect($b->tagline)->toBe('Kopi baru')
        ->and($b->instagram)->toBe('kopibaru.feb')
        ->and($b->whatsapp)->toBe('6281234567890')
        ->and($b->logo_path)->toStartWith("media/{$b->id}/logo-");
    Storage::disk('public')->assertExists($b->logo_path);
});

it('mengganti logo menghapus file lama, dan remove_logo mengosongkan', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['logo' => UploadedFile::fake()->image('a.png')]));
    $first = sellerBusiness($seller)->logo_path;
    $this->post('/penjual/profil', profileInput(['logo' => UploadedFile::fake()->image('b.png')]));
    Storage::disk('public')->assertMissing($first);

    $this->post('/penjual/profil', profileInput(['remove_logo' => '1']));
    expect(sellerBusiness($seller)->logo_path)->toBeNull();
});

it('menolak file PHP yang menyamar sebagai .jpg', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/profil', profileInput([
        'logo' => UploadedFile::fake()->createWithContent('logo.jpg', '<?php echo 1; ?>'),
    ]))->assertSessionHas('error', 'File harus berupa gambar JPG, PNG, atau WebP.');

    expect(sellerBusiness($seller)->logo_path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('menolak gambar lebih dari 5 MB', function () {
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/profil', profileInput([
        'banner' => UploadedFile::fake()->image('b.jpg')->size(6000),
    ]))->assertSessionHasErrors('banner');
});

it('menolak WhatsApp dan Instagram yang salah format', function () {
    $this->actingAs(demoUser('kopisenja'))
        ->post('/penjual/profil', profileInput(['whatsapp' => '123', 'instagram' => 'nama dengan spasi']))
        ->assertSessionHasErrors(['whatsapp', 'instagram']);
});

it('tidak bisa mengubah nama, stan, atau bisnis lain lewat form profil', function () {
    $kopi = demoUser('kopisenja');
    $dimsum = sellerBusiness(demoUser('dimsum'));
    $name = sellerBusiness($kopi)->name;
    $this->actingAs($kopi)->post('/penjual/profil', profileInput([
        'name' => 'Diretas', 'stand_code' => 'ZZ9', 'business_id' => $dimsum->id, 'tagline' => 'X',
        'is_hidden' => 1, 'accepts_badge_vouchers' => 0, 'slug' => 'diretas',
    ]))->assertRedirect();

    $after = sellerBusiness($kopi);
    expect($after->name)->toBe($name)
        ->and($after->is_hidden)->toBe(0)
        ->and($after->accepts_badge_vouchers)->toBe(1)
        ->and($after->slug)->not->toBe('diretas')
        ->and(sellerBusiness(demoUser('dimsum'))->tagline)->toBe($dimsum->tagline);
});

it('mengubah status stan sendiri', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->patch('/penjual/status', ['stand_status' => 'low'])->assertSessionHas('success');
    expect(sellerBusiness($seller)->stand_status)->toBe('low');
    expect(sellerBusiness(demoUser('dimsum'))->stand_status)->toBe('open');
    $this->get('/penjual/profil')->assertInertia(fn ($page) => $page
        ->where('sellerBusiness.standStatus', 'low')
        ->where('sellerBusiness.standStatusUpdatedAt', fn ($t) => str_ends_with($t, 'Z')));

    $this->patch('/penjual/status', ['stand_status' => 'tutup'])->assertSessionHasErrors('stand_status');
});

it('status Habis berlaku hari itu saja: besok pagi kembali Buka, dan bisa dipilih lagi', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->patch('/penjual/status', ['stand_status' => 'out'])->assertSessionHas('success');
    $slug = sellerBusiness($seller)->slug;
    $visitorStatus = fn () => $this->get("/bisnis/{$slug}")->viewData('page')['props']['business']['standStatus'];
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = 3 where slug = ?', [$slug]));
    expect($visitorStatus())->toBe('out');

    // Pilihan kemarin.
    $yesterday = CarbonImmutable::now('UTC')->subDay()->format('Y-m-d H:i:s');
    AppDb::asService(fn ($db) => $db->update('update businesses set stand_status_updated_at = ? where slug = ?', [$yesterday, $slug]));
    expect($visitorStatus())->toBe('open');
    $this->actingAs($seller)->get('/penjual/profil')->assertInertia(fn ($page) => $page->where('sellerBusiness.standStatus', 'open'));

    // Memilih Habis lagi hari ini tetap berlaku walau nilai di database masih 'out'.
    $this->patch('/penjual/status', ['stand_status' => 'out'])->assertSessionHas('success');
    expect($visitorStatus())->toBe('out');
});

it('menolak pengunjung, admin, dan tamu', function (?string $who) {
    $req = $who ? $this->actingAs(demoUser($who)) : $this;
    $res = $req->post('/penjual/profil', profileInput());
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');

    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->patch('/penjual/status', ['stand_status' => 'out']);
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    ($who ? $this->actingAs(demoUser($who)) : $this)->get('/penjual/profil')
        ->assertStatus($who ? 403 : 302);
})->with(['raka', 'admin', 'dosen', null]);

it('menyimpan Kategori Produk 2 dan bisa dikosongkan lagi', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['category2_id' => 7]))->assertSessionHas('success');
    expect((int) sellerBusiness($seller)->category2_id)->toBe(7);

    $this->post('/penjual/profil', profileInput(['category2_id' => '']))->assertSessionHas('success');
    expect(sellerBusiness($seller)->category2_id)->toBeNull();
});

it('penjual tidak bisa mengubah Kategori Produk (diatur admin), isian diabaikan', function () {
    $seller = demoUser('kopisenja');
    $before = sellerBusiness($seller)->category_id;
    $other = sellerBusiness(demoUser('dimsum'))->category_id;
    $target = (int) $before === 3 ? 4 : 3;
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['category_id' => $target, 'category2_id' => '']))
        ->assertSessionHas('success');
    $this->post('/penjual/profil', profileInput(['category_id' => 999, 'category2_id' => '']))
        ->assertSessionHas('success');
    expect(sellerBusiness($seller)->category_id)->toBe($before)
        ->and(sellerBusiness(demoUser('dimsum'))->category_id)->toBe($other);
});

it('Kategori Produk 1 kosong berarti tidak diubah', function () {
    $seller = demoUser('kopisenja');
    $before = sellerBusiness($seller)->category_id;
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['category_id' => '', 'category2_id' => '']))
        ->assertSessionHas('success');
    expect(sellerBusiness($seller)->category_id)->toBe($before);
});

it('menolak Kategori Produk 1 yang tidak dikenal', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['category_id' => 'abc']))->assertSessionHasErrors('category_id');
});

it('menolak Kategori Produk 2 yang sama dengan Kategori Produk 1 atau tidak dikenal', function () {
    $seller = demoUser('kopisenja');
    $cat1 = (int) sellerBusiness($seller)->category_id;
    $this->actingAs($seller)->post('/penjual/profil', profileInput(['category2_id' => $cat1]))
        ->assertSessionHasErrors('category2_id');
    $this->post('/penjual/profil', profileInput(['category2_id' => 999]))->assertSessionHasErrors('category2_id');
});

it('daftar kategori berisi 7 kategori produk baru', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/profil')
        ->assertInertia(fn ($page) => $page->where('categories', fn ($c) => collect($c)->pluck('name')->all() === [
            'Makanan', 'Minuman', 'Fashion', 'Accessories', 'Kraft', 'Produk Daur Ulang', 'Demo Apps',
        ]));
});
