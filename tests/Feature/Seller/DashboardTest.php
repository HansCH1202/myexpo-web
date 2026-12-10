<?php

use App\Services\Rules\Cashier;
use App\Services\Rules\CheckIns;
use App\Services\Rules\Stats;
use App\Services\Rules\Upvotes;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/helpers.php';

it('menampilkan ringkasan dengan angka asli bisnis sendiri', function () {
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    $token = AppDb::asUser($kopi, fn ($db) => $db->selectOne('select token from business_checkin_tokens where business_id = @app_biz')->token);
    $stand = sellerBusiness($kopi)->stand_code;
    AppDb::asUser(demoUser('raka'), fn ($db) => CheckIns::checkIn($db, $stand, $token));

    $this->actingAs($kopi)->get('/penjual')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Penjual/Ringkasan')
            ->where('stats.upvotesToday', 1)
            ->where('stats.checkinsToday', 1)
            ->where('vouchers.0.claimedCount', 0));

    // Penjual lain tidak ikut terhitung.
    $this->actingAs(demoUser('dimsum'))->get('/penjual')
        ->assertInertia(fn ($page) => $page->where('stats.upvotesToday', 0)->where('stats.checkinsToday', 0));
});

it('statistik penjual kosong bagi tamu dan pengunjung (tidak membocorkan bisnis lain)', function () {
    $zero = ['checkins_today' => 0, 'checkins_total' => 0, 'upvotes_today' => 0, 'upvotes_total' => 0];
    expect(AppDb::asUser(null, fn ($db) => Stats::myBusiness($db)))->toBe($zero)
        ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Stats::myBusiness($db)))->toBe($zero)
        ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Stats::myProductUpvotesToday($db)))->toBe([]);
});

it('menolak pengunjung, admin, koordinator, dan tamu', function (?string $who) {
    $res = ($who ? $this->actingAs(demoUser($who)) : $this)->get('/penjual');
    $who ? $res->assertForbidden() : $res->assertRedirect('/masuk');
})->with(['raka', 'admin', 'dosen', null]);

/** Geser jadwal acara: $offset hari dari hari ini (positif = acara belum mulai). */
function moveEvent(int $offset, string $phase): void
{
    $start = CarbonImmutable::parse(Jakarta::today())->addDays($offset);
    AppDb::asService(fn ($db) => $db->update(
        'update events set starts_on = ?, ends_on = ?, phase = ? where id = 1',
        [$start->toDateString(), $start->addDays(3)->toDateString(), $phase],
    ));
}

it('sebelum acara: tab Semua, Hari ini, Minggu lalu dengan pembanding', function () {
    moveEvent(8, 'pre_event');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    // Upvote sinta dipindah ke kemarin (WIB) supaya masuk periode pembanding.
    AppDb::asUser(demoUser('sinta'), fn ($db) => Upvotes::add($db, $product->id));
    AppDb::asService(fn ($db) => $db->update(
        'update upvotes set created_at = ? where user_id = ?',
        [Jakarta::dayStartUtc(CarbonImmutable::parse(Jakarta::today())->subDay()->toDateString()), demoUser('sinta')->id],
    ));

    $this->actingAs($kopi)->get('/penjual')->assertInertia(fn ($page) => $page
        ->where('period.value', 'week')
        ->where('period.options.0.value', 'all')
        ->where('period.options.1.value', 'today')
        ->where('period.options.2.value', 'week')
        ->has('period.options', 3)
        ->where('period.total.upvotes', 2)
        ->where('period.prevLabel', '7 hari sebelumnya'));

    $this->get('/penjual?periode=today')->assertInertia(fn ($page) => $page
        ->where('period.value', 'today')
        ->where('period.total.upvotes', 1)
        ->where('period.prev.upvotes', 1)
        ->where('period.prevLabel', 'kemarin'));

    $this->get('/penjual?periode=all')->assertInertia(fn ($page) => $page
        ->where('period.total.upvotes', 2)
        ->where('period.prev', null));

    // Nilai asing atau tab hari acara saat preacara -> kembali ke tab bawaan.
    foreach (['day-2', 'bukan-tab', "week' or 1=1"] as $bad) {
        $this->get('/penjual?periode='.urlencode($bad))->assertOk()
            ->assertInertia(fn ($page) => $page->where('period.value', 'week'));
    }

    // Bisnis lain tidak ikut terhitung.
    $this->actingAs(demoUser('dimsum'))->get('/penjual?periode=all')
        ->assertInertia(fn ($page) => $page->where('period.total.upvotes', 0));
});

it('saat acara: tab Semua dan Hari 1..4, hari yang belum tiba dikunci', function () {
    moveEvent(-1, 'live'); // hari ini = Hari 2
    $kopi = demoUser('kopisenja');

    $this->actingAs($kopi)->get('/penjual')->assertInertia(fn ($page) => $page
        ->where('period.value', 'day-2')
        ->has('period.options', 5)
        ->where('period.options.0.value', 'event')
        ->where('period.options.2.disabled', false)
        ->where('period.options.3.disabled', true)
        ->where('period.prevLabel', 'Hari 1'));

    $this->get('/penjual?periode=day-1')->assertInertia(fn ($page) => $page
        ->where('period.value', 'day-1')->where('period.prev', null));
    $this->get('/penjual?periode=day-4')->assertInertia(fn ($page) => $page->where('period.value', 'day-2'));
    $this->get('/penjual?periode=today')->assertInertia(fn ($page) => $page->where('period.value', 'day-2'));
});

it('angka periode kosong bagi yang bukan penjual', function () {
    $zero = ['views' => 0, 'upvotes' => 0, 'wishlist' => 0, 'claims' => 0, 'checkins' => 0, 'revenue' => 0, 'sales' => 0];
    expect(AppDb::asUser(demoUser('raka'), fn ($db) => Stats::myRange($db, null, Jakarta::today())))->toBe($zero)
        ->and(AppDb::asUser(null, fn ($db) => Stats::myRange($db, null, Jakarta::today())))->toBe($zero);
});

it('dashboard berisi kunjungan profil, wishlist, grafik, tautan berbagi, dan polling milik sendiri', function () {
    moveEvent(8, 'pre_event');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    $this->actingAs($kopi)->post('/penjual/postingan', [
        'caption' => 'Menu baru', 'poll_question' => 'Rasa favorit?', 'poll_options' => ['Aren', 'Pandan'],
    ])->assertSessionHasNoErrors();
    $this->actingAs(demoUser('raka'))->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'produk']);
    $this->postJson('/bisnis/kopi-senja-feb/kunjungan');
    $this->post("/produk/{$product->id}/wishlist");
    $this->postJson('/bisnis/kopi-senja-feb/bagikan', ['source' => 'profil']);
    $this->actingAs(demoUser('sinta'))->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'instagram']);

    $this->actingAs($kopi)->get('/penjual?periode=today')->assertInertia(fn ($page) => $page
        ->where('period.total.views', 2)
        ->where('period.total.wishlist', 1)
        ->where('period.share.shares', 1)
        ->where('period.share.rows', fn ($rows) => collect($rows)->pluck('value', 'key')->all()
            === ['profil' => 0, 'produk' => 1, 'postingan' => 0, 'instagram' => 1, 'whatsapp' => 0])
        // Tab satu hari = grafik per jam, dengan jumlah per jam sama dengan total.
        ->where('period.slots.0.label', fn ($label) => str_ends_with($label, '.00'))
        ->where('period.slots', fn ($slots) => collect($slots)->sum('values.views') === 2)
        ->where('poll.question', 'Rasa favorit?')
        ->has('poll.options', 2));

    $this->get('/penjual?periode=week')->assertInertia(fn ($page) => $page
        ->has('period.slots', 7)
        ->where('period.slots.6.label', 'Hari ini'));

    // Penjual lain: angka, tautan, dan polling milik Kopi Senja tidak ikut.
    $this->actingAs(demoUser('dimsum'))->get('/penjual?periode=today')->assertInertia(fn ($page) => $page
        ->where('period.total.views', 0)
        ->where('period.total.wishlist', 0)
        ->where('period.share.shares', 0)
        ->where('poll', fn ($poll) => $poll === null || $poll['question'] !== 'Rasa favorit?'));
});

it('polling yang disembunyikan panitia tidak tampil di dashboard', function () {
    $this->actingAs(demoUser('kopisenja'))->post('/penjual/postingan', [
        'caption' => 'Menu baru', 'poll_question' => 'Rasa favorit?', 'poll_options' => ['Aren', 'Pandan'],
    ])->assertSessionHasNoErrors();
    AppDb::asService(fn ($db) => $db->update('update posts set hidden_at = ? where poll_question is not null', [Jakarta::nowUtc()]));
    $this->actingAs(demoUser('kopisenja'))->get('/penjual')->assertInertia(fn ($page) => $page->where('poll', null));
});

it('grafik per jam paling banyak 17 batang; jam paling awal dibuang', function () {
    moveEvent(8, 'pre_event');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    AppDb::asUser(demoUser('sinta'), fn ($db) => Upvotes::add($db, $product->id));
    $day = Jakarta::today();
    // Aktivitas pukul 01.00 dan 18.00 WIB.
    AppDb::asService(fn ($db) => $db->update('update upvotes set created_at = ? where user_id = ?',
        [CarbonImmutable::parse("{$day} 01:00", 'Asia/Jakarta')->utc()->format('Y-m-d H:i:s'), demoUser('raka')->id]));
    AppDb::asService(fn ($db) => $db->update('update upvotes set created_at = ? where user_id = ?',
        [CarbonImmutable::parse("{$day} 18:00", 'Asia/Jakarta')->utc()->format('Y-m-d H:i:s'), demoUser('sinta')->id]));

    $this->actingAs($kopi)->get('/penjual?periode=today')->assertInertia(fn ($page) => $page
        ->has('period.slots', 17)
        ->where('period.slots.0.label', '02.00')
        ->where('period.slots.16.label', '18.00')
        ->where('products.0.imageUrl', fn ($v) => $v === null || is_string($v)));
});

it('aktivitas lewat tengah malam tetap tampil: jam kosong di ujung yang dipangkas dulu', function () {
    moveEvent(8, 'pre_event');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    $day = Jakarta::today();
    // Satu-satunya aktivitas pukul 00.30 WIB.
    AppDb::asService(fn ($db) => $db->update('update upvotes set created_at = ? where user_id = ?',
        [CarbonImmutable::parse("{$day} 00:30", 'Asia/Jakarta')->utc()->format('Y-m-d H:i:s'), demoUser('raka')->id]));

    $this->actingAs($kopi)->get('/penjual?periode=today')->assertInertia(fn ($page) => $page
        ->has('period.slots', 15)
        ->where('period.slots.0.label', '00.00')
        ->where('period.slots.0.values.upvotes', 1)
        ->where('period.slots.14.label', '14.00'));
});

it('label Stand Populer dan Produk Favorit hanya untuk bisnis yang masuk papan hari ini', function () {
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $product->id));
    $token = AppDb::asUser($kopi, fn ($db) => $db->selectOne('select token from business_checkin_tokens where business_id = @app_biz')->token);
    AppDb::asUser(demoUser('raka'), fn ($db) => CheckIns::checkIn($db, sellerBusiness($kopi)->stand_code, $token));

    $this->actingAs($kopi)->get('/penjual')
        ->assertInertia(fn ($page) => $page->where('highlights.standRank', 1)
            ->where('highlights.favoriteProducts.0.rank', 1)
            ->where('highlights.favoriteProducts.0.name', $product->name));

    // Penjual lain tidak mendapat label (dan tidak melihat produk bisnis lain).
    $this->actingAs(demoUser('dimsum'))->get('/penjual')
        ->assertInertia(fn ($page) => $page->where('highlights.standRank', null)->where('highlights.favoriteProducts', []));
});

it('kartu penjualan berisi maks. 5 transaksi terakhir milik sendiri, tanpa kode voucher', function () {
    moveEvent(0, 'live');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    foreach (range(1, 6) as $n) {
        AppDb::asUser($kopi, fn ($db) => Cashier::record($db, [['product_id' => $product->id, 'quantity' => 1]], 'qris'));
    }

    $this->actingAs($kopi)->get('/penjual')->assertInertia(fn ($page) => $page
        ->where('live', true)
        ->where('sales.count', 6)
        ->has('sales.recent', 5)
        ->where('sales.recent.0.items.0.productName', $product->name)
        ->missing('sales.recent.0.codes')
        ->missing('sales.byProduct'));

    // Penjual lain tidak melihat transaksi kopisenja.
    $this->actingAs(demoUser('dimsum'))->get('/penjual')
        ->assertInertia(fn ($page) => $page->where('sales.count', 0)->has('sales.recent', 0));
});

it('transaksi yang dibatalkan tidak masuk riwayat di kartu penjualan', function () {
    moveEvent(0, 'live');
    $kopi = demoUser('kopisenja');
    $product = sellerProduct($kopi);
    $kept = AppDb::asUser($kopi, fn ($db) => Cashier::record($db, [['product_id' => $product->id, 'quantity' => 1]], 'cash'));
    $voided = AppDb::asUser($kopi, fn ($db) => Cashier::record($db, [['product_id' => $product->id, 'quantity' => 2]], 'cash'));
    AppDb::asUser($kopi, fn ($db) => Cashier::cancel($db, $voided, 'salah input'));

    $this->actingAs($kopi)->get('/penjual')->assertInertia(fn ($page) => $page
        ->where('sales.count', 1)
        ->has('sales.recent', 1)
        ->where('sales.recent.0.id', $kept)
        ->missing('sales.recent.0.cancelled'));
});
