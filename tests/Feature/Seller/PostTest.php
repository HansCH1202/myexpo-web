<?php

use App\Support\AppDb;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/helpers.php';

beforeEach(fn () => Storage::fake('public'));

function postCount($seller): int
{
    return (int) AppDb::asUser($seller, fn ($db) => $db->selectOne(
        'select count(*) as n from posts where business_id = @app_biz',
    )->n);
}

it('menampilkan halaman postingan', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/penjual/postingan')
        ->assertOk()->assertInertia(fn ($page) => $page->component('Penjual/Postingan')->where('usedToday', 0));
});

it('menerbitkan postingan dengan gambar, produk, dan polling', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/postingan', [
        'caption' => 'Menu baru!', 'product_id' => sellerProduct($seller)->id,
        'poll_question' => 'Mau rasa apa?', 'poll_options' => ['Pandan', 'Rempah', ''],
        'image' => UploadedFile::fake()->image('p.jpg', 600, 400),
    ])->assertSessionHas('success');

    $post = AppDb::asUser($seller, fn ($db) => $db->selectOne('select * from posts where business_id = @app_biz'));
    $opts = AppDb::asUser($seller, fn ($db) => $db->select('select label from poll_options where post_id = ?', [$post->id]));
    expect($post->image_path)->not->toBeNull()->and(count($opts))->toBe(2);
});

it('kuota 3 postingan per hari dijaga database', function () {
    $seller = demoUser('kopisenja');
    foreach (range(1, 3) as $i) {
        $this->actingAs($seller)->post('/penjual/postingan', ['caption' => "Post {$i}"])->assertSessionHas('success');
    }
    $this->post('/penjual/postingan', ['caption' => 'Keempat'])
        ->assertSessionHas('error', 'Batas 3 postingan per hari sudah tercapai. Coba lagi besok.');
    expect(postCount($seller))->toBe(3);
});

it('menolak produk bisnis lain dan polling dengan 1 pilihan', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/postingan', [
        'caption' => 'X', 'product_id' => sellerProduct(demoUser('dimsum'))->id,
    ])->assertSessionHas('error', 'Produk tidak ada di katalog bisnis ini.');
    $this->post('/penjual/postingan', ['caption' => 'X', 'poll_question' => 'Q?', 'poll_options' => ['Satu']])
        ->assertSessionHasErrors('poll_options');
    expect(postCount($seller))->toBe(0);
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $as = fn () => $who ? $this->actingAs(demoUser($who)) : $this;
    $check = fn ($res) => $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
    $check($as()->get('/penjual/postingan'));
    $check($as()->post('/penjual/postingan', ['caption' => 'Spam']));
    expect(postCount(demoUser('kopisenja')))->toBe(0);
})->with(['raka', 'admin', 'dosen', null]);

it('penjual menghapus postingan sendiri: hilang dari daftar dan feed, kuota tidak kembali', function () {
    $seller = demoUser('kopisenja');
    foreach (range(1, 3) as $i) {
        $this->actingAs($seller)->post('/penjual/postingan', ['caption' => "Post {$i}"])->assertSessionHas('success');
    }
    $id = AppDb::asUser($seller, fn ($db) => $db->selectOne("select id from posts where business_id = @app_biz and caption = 'Post 1'")->id);

    $this->delete("/penjual/postingan/{$id}")->assertSessionHas('success');

    $this->get('/penjual/postingan')->assertInertia(fn ($page) => $page->where('usedToday', 3)->has('posts', 2));
    $this->post('/penjual/postingan', ['caption' => 'Pengganti'])
        ->assertSessionHas('error', 'Batas 3 postingan per hari sudah tercapai. Coba lagi besok.');

    $slug = sellerBusiness($seller)->slug;
    auth()->logout();
    $captions = collect($this->get("/bisnis/{$slug}")->viewData('page')['props']['posts'])->pluck('caption');
    expect($captions)->not->toContain('Post 1')->and($captions)->toContain('Post 2');
});

it('menghapus postingan juga menghapus file fotonya', function () {
    $seller = demoUser('kopisenja');
    $this->actingAs($seller)->post('/penjual/postingan', [
        'caption' => 'Berfoto', 'image' => UploadedFile::fake()->image('p.jpg', 600, 400),
    ])->assertSessionHas('success');
    $post = AppDb::asUser($seller, fn ($db) => $db->selectOne('select id, image_path from posts where business_id = @app_biz'));
    Storage::disk('public')->assertExists($post->image_path);

    $this->delete("/penjual/postingan/{$post->id}")->assertSessionHas('success');

    Storage::disk('public')->assertMissing($post->image_path);
});

it('penjual tidak bisa menghapus postingan bisnis lain, dan selain penjual ditolak', function (?string $who) {
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/postingan', ['caption' => 'Punya Kopi'])->assertSessionHas('success');
    $id = AppDb::asService(fn ($db) => $db->selectOne("select id from posts where caption = 'Punya Kopi'")->id);
    auth()->logout();

    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->delete("/penjual/postingan/{$id}");
    match ($who) {
        'dimsum' => $res->assertNotFound(),
        null => $res->assertRedirect('/masuk'),
        default => $res->assertForbidden(),
    };
    expect(AppDb::asService(fn ($db) => $db->selectOne('select deleted_at from posts where id = ?', [$id])->deleted_at))->toBeNull();
})->with(['dimsum', 'raka', 'admin', 'dosen', null]);
