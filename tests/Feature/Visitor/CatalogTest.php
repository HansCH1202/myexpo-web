<?php

use App\Services\Rules\Stats;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Support\Str;

require_once __DIR__.'/Support.php';

it('tamu bisa membuka beranda, jelajahi, dan profil bisnis', function () {
    $this->get('/')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Beranda')
        ->has('event.startsOn')
        ->where('passport.stamps', []));

    $this->get('/jelajahi')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Jelajahi')
        ->has('products', 5)
        ->where('products.0.upvoted', false));

    $this->get('/bisnis/kopi-senja-feb')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Bisnis')
        ->where('business.name', 'Kopi Senja FEB')
        ->has('products', 3)
        ->has('vouchers', 1)
        ->where('vouchers.0.mine', null));
});

it('jelajahi mencari nama produk, bisnis, dan kode stan, serta memfilter kategori', function () {
    $names = fn ($q) => collect($this->get('/jelajahi?'.http_build_query($q))->viewData('page')['props']['products'])->pluck('name')->all();

    expect($names(['q' => 'matcha']))->toBe(['Matcha Latte'])
        ->and($names(['q' => 'dim & sum']))->toBe(['Dimsum Mentai'])
        ->and($names(['q' => 'aa1']))->toBe(['Totebag Batik Cap'])
        ->and($names(['kategori' => 6]))->toBe(['Totebag Batik Cap'])
        ->and($names(['q' => '%']))->toBe([]);

    $this->get('/jelajahi?kategori=abc')->assertSessionHasErrors('kategori');
});

it('jelajahi juga menampilkan brand yang cocok, termasuk yang belum punya produk', function () {
    $props = fn (array $q) => $this->get('/jelajahi?'.http_build_query($q))->viewData('page')['props'];
    $brands = fn (array $q) => collect($props($q)['businesses'])->pluck('name')->all();

    // Brand tanpa produk tetap bisa ditemukan lewat nama atau kode stan.
    AppDb::asService(fn ($db) => $db->delete('delete from products where business_id = ?', [visitorBusinessId('kain-kita')]));
    expect($brands(['q' => 'kain']))->toBe(['Kain Kita'])
        ->and($props(['q' => 'kain'])['products'])->toBe([])
        ->and($brands(['q' => 'aa1']))->toBe(['Kain Kita'])
        ->and($brands(['q' => 'senja']))->toBe(['Kopi Senja FEB']);

    // Filter kategori ikut berlaku, tanpa kata kunci tidak ada daftar brand, wildcard dicari apa adanya.
    expect($brands(['q' => 'kain', 'kategori' => 1]))->toBe([])
        ->and($brands([]))->toBe([])
        ->and($brands(['q' => '%']))->toBe([]);

    // Brand yang disembunyikan panitia tidak ikut.
    hideBusiness('kain-kita');
    expect($brands(['q' => 'kain']))->toBe([]);
});

it('jelajahi membagi produk per halaman, maksimal 10', function () {
    $businessId = visitorBusinessId('kain-kita');
    AppDb::asService(function ($db) use ($businessId) {
        foreach (range(1, 40) as $i) {
            $db->insert('insert into products (id, business_id, name, price, sort_order) values (?, ?, ?, ?, ?)', [
                (string) Str::uuid(), $businessId, sprintf('Produk Uji %02d', $i), 10000, $i,
            ]);
        }
    });
    $page = fn (array $q) => $this->get('/jelajahi?'.http_build_query($q))->viewData('page')['props'];

    // 5 produk contoh + 40 produk uji = 45 produk = 5 halaman (10, 10, 10, 10, 5).
    $first = $page([]);
    expect($first['products'])->toHaveCount(10)
        ->and($first['pagination'])->toBe(['page' => 1, 'perPage' => 10, 'total' => 45, 'lastPage' => 5]);

    $pages = collect(range(1, 5))->map(fn (int $n) => $page(['halaman' => $n]));
    expect($pages[1]['products'])->toHaveCount(10)
        ->and($pages[4]['products'])->toHaveCount(5)
        ->and($pages[4]['pagination']['page'])->toBe(5);

    // Tidak ada produk yang muncul dua kali di halaman berbeda.
    $ids = $pages->flatMap(fn ($p) => collect($p['products'])->pluck('id'));
    expect($ids->unique())->toHaveCount(45);

    // Halaman di luar batas ditampilkan sebagai halaman terakhir; filter ikut menghitung ulang.
    expect($page(['halaman' => 99])['pagination']['page'])->toBe(5)
        ->and($page(['q' => 'produk uji 1'])['pagination'])->toBe(['page' => 1, 'perPage' => 10, 'total' => 10, 'lastPage' => 1]);

    $this->get('/jelajahi?halaman=0')->assertSessionHasErrors('halaman');
    $this->get('/jelajahi?halaman=abc')->assertSessionHasErrors('halaman');
});

it('bisnis yang disembunyikan panitia tidak tampil ke publik', function () {
    hideBusiness('dim-dan-sum');

    $this->get('/bisnis/dim-dan-sum')->assertOk()->assertInertia(fn ($page) => $page->where('business', null));
    $names = collect($this->get('/jelajahi')->viewData('page')['props']['products'])->pluck('name');
    expect($names)->not->toContain('Dimsum Mentai');

    $this->actingAs(demoUser('raka'))->post('/produk/'.visitorProduct('Dimsum Mentai').'/upvote')->assertNotFound();
});

it('data publik tidak memuat token QR atau data akun lain', function () {
    $html = $this->get('/bisnis/kopi-senja-feb')->getContent();
    $token = AppDb::asService(fn ($db) => $db->selectOne('select token from business_checkin_tokens limit 1')->token);

    expect($html)->not->toContain($token)
        ->not->toContain('wishlist_token')
        ->not->toContain('password');
});

it('profil bisnis publik tidak menampilkan prodi/jurusan', function () {
    $this->get('/bisnis/kopi-senja-feb')->assertOk()->assertInertia(fn ($page) => $page
        ->where('business.name', 'Kopi Senja FEB')
        ->missing('business.programStudy'));
});

it('pengunjung bisa upvote dan membatalkannya, angkanya ikut berubah', function () {
    $raka = demoUser('raka');
    $id = visitorProduct('Es Kopi Susu Aren');

    $this->actingAs($raka)->post("/produk/{$id}/upvote")->assertRedirect()->assertSessionHas('success');
    // Klik ganda tidak menggandakan upvote.
    $this->actingAs($raka)->post("/produk/{$id}/upvote")->assertRedirect();

    $this->actingAs($raka)->get('/bisnis/kopi-senja-feb')->assertInertia(fn ($page) => $page
        ->where('products.0.id', $id)
        ->where('products.0.upvotes', 1)
        ->where('products.0.upvoted', true));

    $this->actingAs($raka)->delete("/produk/{$id}/upvote")->assertRedirect();
    $this->actingAs($raka)->get('/bisnis/kopi-senja-feb')->assertInertia(fn ($page) => $page
        ->where('products.0.upvotes', 0)
        ->where('products.0.upvoted', false));
});

it('tamu tidak bisa upvote, wishlist, atau memberi suara polling', function () {
    $id = visitorProduct('Es Kopi Susu Aren');

    $this->post("/produk/{$id}/upvote")->assertRedirect('/masuk');
    $this->post("/produk/{$id}/wishlist")->assertRedirect('/masuk');
    $this->delete("/produk/{$id}/wishlist")->assertRedirect('/masuk');
    $this->get('/wishlist')->assertRedirect('/masuk');

    $post = visitorPost(demoUser('kopisenja'), 'Pilih menu?', poll: 'Favorit?', pollOptions: ['Kopi', 'Teh']);
    $option = AppDb::asService(fn ($db) => $db->selectOne('select id from poll_options where post_id = ? limit 1', [$post])->id);
    $this->post("/polling/{$post}", ['option_id' => $option])->assertRedirect('/masuk');
    $this->delete("/produk/{$id}/upvote")->assertRedirect('/masuk');

    $count = fn (string $table, string $column, string $value) => AppDb::asService(
        fn ($db) => (int) $db->selectOne("select count(*) as n from {$table} where {$column} = ?", [$value])->n,
    );
    expect($count('upvotes', 'product_id', $id))->toBe(0)
        ->and($count('wishlist_items', 'product_id', $id))->toBe(0)
        ->and($count('poll_votes', 'post_id', $post))->toBe(0);
});

it('akun penjual tidak bisa upvote, baik produk sendiri maupun stan lain', function () {
    $seller = demoUser('kopisenja');

    $this->actingAs($seller)->post('/produk/'.visitorProduct('Es Kopi Susu Aren').'/upvote')->assertForbidden();
    $this->actingAs($seller)->post('/produk/'.visitorProduct('Dimsum Mentai').'/upvote')->assertForbidden();

    expect(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from upvotes where user_id = ?', [$seller->getKey()])->n))->toBe(0);
});

it('wishlist hanya berisi produk milik pengguna itu sendiri', function () {
    $raka = demoUser('raka');
    $this->actingAs($raka)->post('/produk/'.visitorProduct('Matcha Latte').'/wishlist')->assertSessionHas('success');

    $this->actingAs($raka)->get('/wishlist')->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Wishlist')
        ->has('products', 1)
        ->where('products.0.name', 'Matcha Latte')
        ->where('products.0.wished', true));

    $this->actingAs(demoUser('sinta'))->get('/wishlist')->assertInertia(fn ($page) => $page->has('products', 0));

    $this->actingAs($raka)->delete('/produk/'.visitorProduct('Matcha Latte').'/wishlist');
    $this->actingAs($raka)->get('/wishlist')->assertInertia(fn ($page) => $page->has('products', 0));
});

it('menolak id produk yang bukan uuid', function () {
    $this->actingAs(demoUser('raka'))->post('/produk/bukan-uuid/upvote')->assertNotFound();
});

it('feed beranda menampilkan postingan dan hasil polling berupa angka saja', function () {
    $post = visitorPost(demoUser('kopisenja'), 'Menu baru hari ini!', visitorProduct('Matcha Latte'), 'Mau varian apa?', ['Stroberi', 'Vanila']);
    $options = AppDb::asService(fn ($db) => array_column($db->select('select id from poll_options where post_id = ? order by position', [$post]), 'id'));

    $raka = demoUser('raka');
    // Satu suara per akun; memilih lagi = mengganti pilihan (tetap 1 suara).
    $this->actingAs($raka)->post("/polling/{$post}", ['option_id' => $options[0]])->assertSessionHas('success');
    $this->actingAs($raka)->post("/polling/{$post}", ['option_id' => $options[1]])->assertSessionHas('success');
    expect(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from poll_votes where post_id = ?', [$post])->n))->toBe(1);

    $this->actingAs($raka)->get('/')->assertInertia(fn ($page) => $page
        ->where('posts.0.caption', 'Menu baru hari ini!')
        ->where('posts.0.poll.total', 1)
        ->where('posts.0.poll.mine', $options[1])
        ->where('posts.0.poll.options.0.votes', 0)
        ->where('posts.0.poll.options.1.votes', 1)
        ->where('products', fn ($products) => collect($products)->pluck('name')->contains('Matcha Latte'))
        ->has('featured', 3));

    // Pengunjung lain melihat angka yang sama, tapi tanpa pilihan raka.
    $this->actingAs(demoUser('sinta'))->get('/')->assertInertia(fn ($page) => $page
        ->where('posts.0.poll.total', 1)
        ->where('posts.0.poll.mine', null));
});

it('mengganti pilihan polling hanya mengubah suara akun sendiri', function () {
    $post = visitorPost(demoUser('kopisenja'), 'Pilih', poll: 'Favorit?', pollOptions: ['Kopi', 'Teh']);
    $options = AppDb::asService(fn ($db) => array_column($db->select('select id from poll_options where post_id = ? order by position', [$post]), 'id'));

    $this->actingAs(demoUser('sinta'))->post("/polling/{$post}", ['option_id' => $options[0]])->assertSessionHas('success');
    $this->actingAs(demoUser('raka'))->post("/polling/{$post}", ['option_id' => $options[0]])->assertSessionHas('success');
    $this->actingAs(demoUser('raka'))->post("/polling/{$post}", ['option_id' => $options[1]])->assertSessionHas('success');

    $votes = AppDb::asService(fn ($db) => $db->select('select pr.username, v.option_id from poll_votes v join profiles pr on pr.id = v.user_id where v.post_id = ? order by pr.username', [$post]));
    expect(array_map(fn ($v) => [$v->username, $v->option_id], $votes))->toBe([['raka', $options[1]], ['sinta', $options[0]]]);
});

it('menolak pilihan polling dari postingan lain', function () {
    $seller = demoUser('kopisenja');
    $a = visitorPost($seller, 'A', poll: 'A?', pollOptions: ['1', '2']);
    $b = visitorPost($seller, 'B', poll: 'B?', pollOptions: ['3', '4']);
    $optionOfB = AppDb::asService(fn ($db) => $db->selectOne('select id from poll_options where post_id = ? limit 1', [$b])->id);

    $this->actingAs(demoUser('raka'))->post("/polling/{$a}", ['option_id' => $optionOfB])->assertNotFound();
    expect(AppDb::asService(fn ($db) => (int) $db->selectOne('select count(*) as n from poll_votes')->n))->toBe(0);
});

it('menolak suara polling di postingan tersembunyi atau dari bisnis tersembunyi', function () {
    $hiddenPost = visitorPost(demoUser('kopisenja'), 'Disembunyikan', poll: 'P?', pollOptions: ['1', '2']);
    AppDb::asService(fn ($db) => $db->update("update posts set hidden_at = ?, hidden_reason = 'spam' where id = ?", [Jakarta::nowUtc(), $hiddenPost]));
    $hiddenBizPost = visitorPost(demoUser('dimsum'), 'Bisnis disembunyikan', poll: 'Q?', pollOptions: ['3', '4']);
    hideBusiness('dim-dan-sum');

    $raka = demoUser('raka');
    foreach ([$hiddenPost, $hiddenBizPost] as $post) {
        $option = AppDb::asService(fn ($db) => $db->selectOne('select id from poll_options where post_id = ? limit 1', [$post])->id);
        $this->actingAs($raka)->post("/polling/{$post}", ['option_id' => $option])->assertNotFound();
    }
    expect(AppDb::asService(fn ($db) => (int) $db->selectOne('select count(*) as n from poll_votes')->n))->toBe(0);
});

it('postingan dan produk bisnis tersembunyi tidak tampil, juga untuk staf dan pemiliknya di halaman publik', function () {
    visitorPost(demoUser('dimsum'), 'Promo dimsum');
    hideBusiness('dim-dan-sum');
    $owner = demoUser('dimsum');
    $staff = demoUser('admin');

    $captions = collect($this->actingAs($staff)->get('/')->viewData('page')['props']['posts'])->pluck('caption');
    expect($captions)->not->toContain('Promo dimsum');

    $names = collect($this->actingAs($staff)->get('/jelajahi')->viewData('page')['props']['products'])->pluck('name');
    expect($names)->not->toContain('Dimsum Mentai');

    $this->actingAs($owner)->get('/bisnis/dim-dan-sum')->assertInertia(fn ($page) => $page->where('business', null));
    $this->actingAs(demoUser('raka'))->post('/produk/'.visitorProduct('Dimsum Mentai').'/wishlist')->assertNotFound();
});

it('status upvote pengguna lain tidak ikut terbaca', function () {
    $raka = demoUser('raka');
    $this->actingAs($raka)->post('/produk/'.visitorProduct('Matcha Latte').'/upvote')->assertSessionHas('success');

    $this->actingAs(demoUser('sinta'))->get('/jelajahi')->assertInertia(fn ($page) => $page
        ->where('products', fn ($products) => collect($products)->every(fn ($p) => $p['upvoted'] === false)));
});

it('postingan yang disembunyikan panitia tidak tampil di feed', function () {
    $post = visitorPost(demoUser('kopisenja'), 'Rahasia');
    AppDb::asService(fn ($db) => $db->update("update posts set hidden_at = ?, hidden_reason = 'spam' where id = ?", [Jakarta::nowUtc(), $post]));

    $captions = collect($this->get('/')->viewData('page')['props']['posts'])->pluck('caption');
    expect($captions)->not->toContain('Rahasia');
});

it('cache ranking tetap jalan dengan cache database (bukan di dalam peran database tamu)', function () {
    // Regresi: Cache dipanggil saat peran database sedang diganti -> permission denied.
    config(['cache.default' => 'database']);
    cache()->flush();

    $this->get('/')->assertOk();
    $this->get('/jelajahi')->assertOk();
});

it('upvote berlaku per hari: pengunjung hanya melihat angka & label hari ini, total hanya untuk penjual', function () {
    $raka = demoUser('raka');
    $id = visitorProduct('Es Kopi Susu Aren');

    // Kemarin (WIB) Raka sudah upvote.
    $this->travelTo(now('Asia/Jakarta')->subDay());
    $this->actingAs($raka)->post("/produk/{$id}/upvote")->assertSessionHas('success');
    $this->travelBack();

    // Hari ini: tombol belum aktif, angka & label populer mulai dari nol lagi.
    $this->actingAs($raka)->get('/bisnis/kopi-senja-feb')->assertInertia(fn ($page) => $page
        ->where('products.0.id', $id)
        ->where('products.0.upvotes', 0)
        ->where('products.0.upvoted', false)
        ->where('products.0.popular', null));

    // Upvote lagi hari ini: tercatat, papan Popular Today & label "Terpopuler #1" ikut.
    $this->actingAs($raka)->post("/produk/{$id}/upvote")->assertSessionHas('success');
    $this->actingAs($raka)->post("/produk/{$id}/upvote")->assertRedirect(); // klik ganda tidak menggandakan
    $this->actingAs($raka)->get('/bisnis/kopi-senja-feb')->assertInertia(fn ($page) => $page
        ->where('products.0.upvotes', 1)
        ->where('products.0.upvoted', true)
        ->where('products.0.popular', ['label' => 'Terpopuler', 'rank' => 1]));
    $this->actingAs($raka)->get('/ranking')->assertInertia(fn ($page) => $page
        ->where('ranking.popular.0.productId', $id)
        ->where('ranking.popular.0.votes', 1));

    // Total semua hari (2) hanya untuk penjual.
    expect(AppDb::asService(fn ($db) => Stats::productUpvoteCounts($db, [$id])))->toBe([$id => 2]);

    // Batal hanya menghapus upvote hari ini; upvote kemarin tetap di total penjual.
    $this->actingAs($raka)->delete("/produk/{$id}/upvote")->assertRedirect();
    $this->actingAs($raka)->get('/bisnis/kopi-senja-feb')->assertInertia(fn ($page) => $page
        ->where('products.0.upvotes', 0)
        ->where('products.0.upvoted', false));
    expect(AppDb::asService(fn ($db) => Stats::productUpvoteCounts($db, [$id])))->toBe([$id => 1]);
});

it('wishlist mengirim daftar kategori untuk filter', function () {
    $this->actingAs(demoUser('raka'))->get('/wishlist')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Wishlist')
        ->has('categories', 7)
        ->has('categories.0', fn ($c) => $c->hasAll(['id', 'slug', 'name', 'color'])));
});
