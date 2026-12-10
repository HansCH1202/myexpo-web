<?php

use App\Services\Rules\CheckIns;
use App\Services\Rules\Upvotes;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support.php';

function upvoteAs(string $username, string $productName): void
{
    $id = visitorProduct($productName);
    AppDb::asUser(demoUser($username), fn ($db) => Upvotes::add($db, $id));
}

/** Brand ikut kedua batch (check-in hanya untuk batch yang buka hari ini). */
function bothBatches(string $slug): void
{
    AppDb::asService(fn ($db) => $db->update('update businesses set batch = 3 where id = ?', [visitorBusinessId($slug)]));
}

function checkInAs(string $username, string $slug): void
{
    $id = visitorBusinessId($slug);
    $token = AppDb::asService(fn ($db) => $db->selectOne('select token from business_checkin_tokens where business_id = ?', [$id])->token);
    $stand = AppDb::asService(fn ($db) => $db->selectOne('select stand_code from businesses where id = ?', [$id])->stand_code);
    AppDb::asUser(demoUser($username), fn ($db) => CheckIns::checkIn($db, $stand, $token));
}

it('ranking menampilkan Popular Today dan Stand Populer dari angka agregat', function () {
    upvoteAs('raka', 'Matcha Latte');
    upvoteAs('sinta', 'Matcha Latte');
    upvoteAs('raka', 'Dimsum Mentai');
    checkInAs('raka', 'dim-dan-sum');
    checkInAs('sinta', 'dim-dan-sum');
    bothBatches('kain-kita'); // Kain Kita batch 2: dibuka di hari ini juga supaya bisa check-in.
    checkInAs('raka', 'kain-kita');

    $this->get('/ranking')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Ranking')
        ->where('live', true)
        ->where('ranking.popular.0.votes', 2)
        ->where('ranking.popular.0.productId', visitorProduct('Matcha Latte'))
        ->where('ranking.popular.1.votes', 1)
        ->where('ranking.crowded.0.business.name', 'Dim & Sum')
        ->where('ranking.crowded.0.checkins', 2)
        ->where('ranking.crowded.1.checkins', 1)
        // Hanya produk yang dapat upvote hari ini (tanpa pengisi 0 upvote).
        ->has('ranking.popular', 2)
        ->has('ranking.crowded', 2)
        ->has('products', 2)
        ->where('products', fn ($products) => collect($products)->firstWhere('name', 'Matcha Latte')['popular']['label'] === 'Terpopuler'));
});

it('ranking tidak memuat identitas pengunjung', function () {
    upvoteAs('raka', 'Matcha Latte');
    checkInAs('sinta', 'dim-dan-sum');

    $html = $this->get('/ranking')->getContent();
    foreach (['raka', 'sinta', demoUser('raka')->getKey(), demoUser('sinta')->getKey()] as $secret) {
        expect($html)->not->toContain($secret);
    }
});

it('ranking bisa difilter per kategori', function () {
    upvoteAs('raka', 'Matcha Latte');
    upvoteAs('raka', 'Totebag Batik Cap');
    checkInAs('raka', 'dim-dan-sum');
    bothBatches('kain-kita'); // Kain Kita batch 2: dibuka di hari ini juga supaya bisa check-in.
    checkInAs('raka', 'kain-kita');

    $this->get('/ranking?kategori=6')->assertInertia(fn ($page) => $page
        ->where('filters.kategori', 6)
        ->has('ranking.popular', 1)
        ->where('products.0.name', 'Totebag Batik Cap')
        ->has('ranking.crowded', 1)
        ->where('ranking.crowded.0.business.name', 'Kain Kita'));

    $this->get('/ranking?kategori=x')->assertSessionHasErrors('kategori');
});

it('ranking tidak memuat produk atau stan dari bisnis tersembunyi', function () {
    upvoteAs('raka', 'Dimsum Mentai');
    checkInAs('raka', 'dim-dan-sum');
    hideBusiness('dim-dan-sum');
    cache()->flush();

    $dimsum = visitorProduct('Dimsum Mentai');
    $this->get('/ranking')->assertOk()->assertInertia(fn ($page) => $page
        // Satu-satunya upvote & check-in dari bisnis tersembunyi: papan kosong.
        ->where('ranking.popular', fn ($rows) => collect($rows)->pluck('productId')->doesntContain($dimsum))
        ->has('ranking.popular', 0)
        ->has('ranking.crowded', 0)
        ->has('products', 0));
});

it('peta menampilkan semua stan yang tampil, tanpa bisnis tersembunyi', function () {
    hideBusiness('kain-kita');

    $this->get('/peta?stan=g1')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Peta')
        ->where('initialStand', 'G1')
        ->has('businesses', 2)
        ->where('productNames.'.visitorBusinessId('dim-dan-sum'), ['Dimsum Mentai']));

    $this->get('/peta?stan=<script>')->assertInertia(fn ($page) => $page->where('initialStand', null));
});

it('jelajahi menaruh produk populer di urutan pertama sesuai peringkatnya', function () {
    upvoteAs('raka', 'Dimsum Mentai');
    upvoteAs('sinta', 'Dimsum Mentai');
    upvoteAs('raka', 'Totebag Batik Cap');

    $names = fn (array $q = []) => collect($this->get('/jelajahi?'.http_build_query($q))->viewData('page')['props']['products'])->pluck('name')->all();

    // Tanpa upvote urutannya kode stan (T2, AA1, G1); produk populer kini paling depan.
    expect(array_slice($names(), 0, 2))->toBe(['Dimsum Mentai', 'Totebag Batik Cap'])
        // Saat difilter, produk populer yang lolos filter tetap di depan.
        ->and($names(['kategori' => 6]))->toBe(['Totebag Batik Cap']);
});

it('popular today kosong sampai ada upvote hari ini (empty state), tanpa produk pengisi', function () {
    // Upvote kemarin tidak terhitung; belum ada upvote hari ini: papan kosong.
    $this->travelTo(now('Asia/Jakarta')->subDay());
    upvoteAs('raka', 'Matcha Latte');
    $this->travelBack();
    cache()->flush();
    $this->get('/ranking')->assertInertia(fn ($page) => $page->has('ranking.popular', 0)->has('products', 0));
    $this->get('/')->assertInertia(fn ($page) => $page->has('ranking.popular', 0));

    // Satu upvote hari ini: hanya produk itu yang tampil.
    upvoteAs('raka', 'Totebag Batik Cap');
    cache()->flush();
    $this->get('/ranking')->assertInertia(fn ($page) => $page
        ->has('ranking.popular', 1)
        ->where('ranking.popular.0.productId', visitorProduct('Totebag Batik Cap'))
        ->where('ranking.popular.0.votes', 1));
    $this->get('/')->assertInertia(fn ($page) => $page->has('ranking.popular', 1));
});

it('stand populer kosong sampai ada check-in hari ini, tanpa stan pengisi', function () {
    $this->get('/ranking')->assertInertia(fn ($page) => $page
        ->where('live', true)
        ->has('ranking.crowded', 0));

    bothBatches('kain-kita'); // Kain Kita batch 2: dibuka di hari ini juga supaya bisa check-in.
    checkInAs('raka', 'kain-kita');
    cache()->flush();
    $this->get('/ranking')->assertInertia(fn ($page) => $page
        ->has('ranking.crowded', 1)
        ->where('ranking.crowded.0.business.name', 'Kain Kita')
        ->where('ranking.crowded.0.checkins', 1));

    // Per kategori: hanya stan kategori itu.
    $this->get('/ranking?kategori=6')->assertInertia(fn ($page) => $page->has('ranking.crowded', 1));
    $this->get('/ranking?kategori=1')->assertInertia(fn ($page) => $page->has('ranking.crowded', 0));

    // Sebelum acara: tetap tanpa stan pengisi.
    AppDb::asService(fn ($db) => $db->update('update events set starts_on = ?, ends_on = ? where id = 1', ['2099-01-01', '2099-01-04']));
    cache()->flush();
    $this->get('/ranking')->assertInertia(fn ($page) => $page
        ->where('live', false)
        ->where('ranking.crowded', fn ($rows) => collect($rows)->every(fn ($r) => $r['checkins'] > 0)));
});

it('peta membuka batch yang berjualan hari ini, bisa dipindah ke batch lain, dan mengirim batch + logo tiap brand', function () {
    // Tes memajukan acara ke hari ini (hari ke-1) → Batch 1.
    $this->get('/peta')->assertOk()->assertInertia(fn ($page) => $page
        ->where('initialBatch', 1)
        ->has('batchDays.1.from')
        ->has('batchDays.2.to')
        ->where('businesses.0.standCode', 'G1')
        ->where('businesses.0.batch', 1)
        ->has('businesses.0.logoUrl')
        ->where('businesses.2.standCode', 'AA1')
        ->where('businesses.2.batch', 2));

    $this->get('/peta?batch=2')->assertInertia(fn ($page) => $page->where('initialBatch', 2));
    $this->get('/peta?batch=9')->assertInertia(fn ($page) => $page->where('initialBatch', 1));
});

it('brand yang batch-nya tidak berjualan hari ini berstatus "Tidak buka hari ini"', function () {
    $moveEvent = fn (int $daysAgo) => AppDb::asService(fn ($db) => $db->update(
        'update events set starts_on = ?, ends_on = ? where id = 1',
        [CarbonImmutable::parse(Jakarta::today())->subDays($daysAgo)->toDateString(), CarbonImmutable::parse(Jakarta::today())->subDays($daysAgo)->addDays(3)->toDateString()],
    ));
    AppDb::asService(fn ($db) => $db->update("update businesses set batch = 1, stand_status = 'open' where id = ?", [visitorBusinessId('dim-dan-sum')]));
    AppDb::asService(fn ($db) => $db->update("update businesses set batch = 2, stand_status = 'open' where id = ?", [visitorBusinessId('kain-kita')]));
    $status = fn (string $slug) => collect($this->get('/peta')->viewData('page')['props']['businesses'])->firstWhere('slug', $slug)['standStatus'];

    $moveEvent(0); // Hari 1: batch 1 berjualan.
    expect($status('dim-dan-sum'))->toBe('open')->and($status('kain-kita'))->toBe('closed');
    $this->get('/bisnis/kain-kita')->assertInertia(fn ($page) => $page->where('business.standStatus', 'closed'));

    $moveEvent(2); // Hari 3: batch 2 berjualan.
    expect($status('dim-dan-sum'))->toBe('closed')->and($status('kain-kita'))->toBe('open');

    bothBatches('dim-dan-sum');
    expect($status('dim-dan-sum'))->toBe('open');

    $moveEvent(-3); // Sebelum acara: status asli penjual.
    expect($status('kain-kita'))->toBe('open');
});

it('Stand Populer langsung terbarui setelah check-in lewat QR', function () {
    $this->get('/ranking')->assertInertia(fn ($page) => $page->has('ranking.crowded', 0)); // isi cache

    $id = visitorBusinessId('dim-dan-sum');
    $qr = AppDb::asService(fn ($db) => $db->selectOne('select b.stand_code, t.token from businesses b
        join business_checkin_tokens t on t.business_id = b.id where b.id = ?', [$id]));
    $this->actingAs(demoUser('raka'))->post("/c/{$qr->stand_code}", ['token' => $qr->token])->assertSessionHas('checkin');

    $this->get('/ranking')->assertInertia(fn ($page) => $page
        ->has('ranking.crowded', 1)
        ->where('ranking.crowded.0.checkins', 1));
});
