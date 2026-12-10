<?php

use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

require_once __DIR__.'/Support.php';

/** Voucher Drop contoh dari DemoSeeder (Kopi Senja, kuota 50). */
function demoVoucherId(): string
{
    return AppDb::asService(fn ($db) => $db->selectOne("select id from vouchers where title = 'Diskon 20% Kopi Senja'")->id);
}

/** Voucher baru milik bisnis tertentu (dibuat sistem untuk tes). */
function makeVoucher(string $businessSlug, int $quota, string $startsIn = '-1 hour'): string
{
    $businessId = visitorBusinessId($businessSlug);

    $id = (string) Str::uuid();
    $now = CarbonImmutable::now('UTC');
    AppDb::asService(fn ($db) => $db->insert(
        "insert into vouchers (id, business_id, kind, title, discount_type, discount_value, quota, claim_starts_at, claim_ends_at, redeem_until)
         values (?, ?, 'business', 'Voucher Tes', 'amount', 5000, ?, ?, ?, ?)",
        [$id, $businessId, $quota, Jakarta::toDb($now->modify($startsIn)), Jakarta::toDb($now->addDays(2)), Jakarta::toDb($now->addDays(2))],
    ));

    return $id;
}

function claimsOf(string $voucherId): array
{
    return AppDb::asService(fn ($db) => $db->select('select user_id, code from voucher_claims where voucher_id = ?', [$voucherId]));
}

it('tamu bisa melihat Voucher Drop tapi tanpa kode apa pun', function () {
    $this->get('/aktivitas')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Aktivitas')
        ->has('vouchers', 1)
        ->where('vouchers.0.title', 'Diskon 20% Kopi Senja')
        ->where('vouchers.0.mine', null));
});

it('pengunjung mengklaim voucher dan kodenya tampil di Voucher Drop (Aktivitas)', function () {
    $raka = demoUser('raka');
    $id = demoVoucherId();

    $this->actingAs($raka)->post("/voucher/{$id}/klaim")->assertRedirect()->assertSessionHas('success');

    $claims = claimsOf($id);
    expect($claims)->toHaveCount(1)
        ->and($claims[0]->code)->toMatch('/^MX-[A-Z0-9]{6}$/');

    // Halaman Akun tidak lagi menampilkan voucher; kode milik sendiri tampil di Aktivitas.
    $this->actingAs($raka)->get('/aktivitas')->assertInertia(fn ($page) => $page
        ->has('vouchers', 1)
        ->where('vouchers.0.mine.code', $claims[0]->code)
        ->where('vouchers.0.mine.status', 'claimed')
        ->where('vouchers.0.claimedCount', 1));
});

it('klaim dua kali mengembalikan kode yang sama dan tidak mengurangi kuota lagi', function () {
    $raka = demoUser('raka');
    $id = demoVoucherId();

    $this->actingAs($raka)->post("/voucher/{$id}/klaim")->assertSessionHas('success');
    $first = claimsOf($id)[0]->code;
    $this->actingAs($raka)->post("/voucher/{$id}/klaim")->assertSessionHas('success');

    expect(claimsOf($id))->toHaveCount(1)
        ->and(claimsOf($id)[0]->code)->toBe($first)
        ->and(AppDb::asService(fn ($db) => (int) $db->selectOne('select claimed_count from vouchers where id = ?', [$id])->claimed_count))->toBe(1);
});

it('tamu tidak bisa mengklaim voucher', function () {
    $id = demoVoucherId();

    $this->post("/voucher/{$id}/klaim")->assertRedirect('/masuk');
    expect(claimsOf($id))->toBe([]);
});

it('akun penjual tidak bisa mengklaim voucher, termasuk milik stan lain', function () {
    $id = demoVoucherId();

    $this->actingAs(demoUser('kopisenja'))->post("/voucher/{$id}/klaim")->assertForbidden();
    $this->actingAs(demoUser('dimsum'))->post("/voucher/{$id}/klaim")->assertForbidden();
    expect(claimsOf($id))->toBe([]);
});

it('kuota habis ditolak, dan voucher habis disembunyikan kecuali untuk yang sudah klaim', function () {
    $id = makeVoucher('dim-dan-sum', 1);

    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim")->assertSessionHas('success');
    $this->actingAs(demoUser('sinta'))->post("/voucher/{$id}/klaim")
        ->assertSessionHas('error', 'Kuota voucher sudah habis.');

    expect(claimsOf($id))->toHaveCount(1);

    $titles = fn ($user) => collect($this->actingAs(demoUser($user))->get('/aktivitas')->viewData('page')['props']['vouchers'])->pluck('title')->all();
    expect($titles('raka'))->toContain('Voucher Tes')
        ->and($titles('sinta'))->not->toContain('Voucher Tes');
});

it('voucher yang belum dibuka ditolak', function () {
    $id = makeVoucher('dim-dan-sum', 10, '+1 hour');

    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim")
        ->assertSessionHas('error', 'Klaim voucher belum dibuka.');
});

it('voucher yang belum dibuka tidak ditampilkan ke pengunjung maupun tamu', function () {
    makeVoucher('dim-dan-sum', 10, '+1 day');

    $titles = fn ($page, ?string $user) => collect(($user ? $this->actingAs(demoUser($user)) : $this)
        ->get($page)->viewData('page')['props']['vouchers'])->pluck('title')->all();

    foreach (['/aktivitas', '/bisnis/dim-dan-sum'] as $page) {
        expect($titles($page, 'raka'))->not->toContain('Voucher Tes');
    }
    auth()->logout();
    expect($titles('/bisnis/dim-dan-sum', null))->not->toContain('Voucher Tes');
});

it('kode voucher milik orang lain tidak pernah terkirim ke browser', function () {
    $id = demoVoucherId();
    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim");
    $code = claimsOf($id)[0]->code;

    foreach (['/aktivitas', '/bisnis/kopi-senja-feb', '/akun', '/'] as $url) {
        expect($this->actingAs(demoUser('sinta'))->get($url)->getContent())->not->toContain($code);
    }
    expect($this->get('/aktivitas')->getContent())->not->toContain($code);
});

it('voucher dari bisnis tersembunyi tidak tampil dan tidak bisa diklaim', function () {
    $id = makeVoucher('dim-dan-sum', 10);
    hideBusiness('dim-dan-sum');

    $titles = collect($this->actingAs(demoUser('raka'))->get('/aktivitas')->viewData('page')['props']['vouchers'])->pluck('title');
    expect($titles)->not->toContain('Voucher Tes');

    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim")->assertSessionHas('error', 'Voucher tidak tersedia.');
});

it('voucher nonaktif tidak tampil dan tidak bisa diklaim', function () {
    $id = makeVoucher('dim-dan-sum', 10);
    AppDb::asService(fn ($db) => $db->update('update vouchers set is_active = 0 where id = ?', [$id]));

    $titles = collect($this->actingAs(demoUser('raka'))->get('/aktivitas')->viewData('page')['props']['vouchers'])->pluck('title');
    expect($titles)->not->toContain('Voucher Tes');

    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim")->assertSessionHas('error', 'Voucher tidak tersedia.');
    expect(claimsOf($id))->toBe([]);
});

it('voucher yang masa klaimnya sudah berakhir disembunyikan, kecuali untuk yang sudah klaim', function () {
    $id = makeVoucher('dim-dan-sum', 10);
    $this->actingAs(demoUser('raka'))->post("/voucher/{$id}/klaim")->assertSessionHas('success');
    // Masa klaim berakhir sejam lalu.
    AppDb::asService(fn ($db) => $db->update('update vouchers set claim_ends_at = ? where id = ?',
        [Jakarta::toDb(CarbonImmutable::now('UTC')->subHour()), $id]));

    $titles = fn ($page, ?string $user) => collect(($user ? $this->actingAs(demoUser($user)) : $this)
        ->get($page)->viewData('page')['props']['vouchers'])->pluck('title')->all();

    foreach (['/aktivitas', '/bisnis/dim-dan-sum'] as $page) {
        expect($titles($page, 'sinta'))->not->toContain('Voucher Tes');
    }
    expect($titles('/aktivitas', 'raka'))->toContain('Voucher Tes');
    auth()->logout();
    expect($titles('/bisnis/dim-dan-sum', null))->not->toContain('Voucher Tes');
});
