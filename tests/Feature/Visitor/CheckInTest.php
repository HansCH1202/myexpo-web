<?php

use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support.php';

/** Token QR asli stan (hanya dibaca sistem untuk tes). */
function standToken(string $slug): string
{
    $id = visitorBusinessId($slug);

    return AppDb::asService(fn ($db) => $db->selectOne('select token from business_checkin_tokens where business_id = ?', [$id])->token);
}

function checkinCount(string $slug): int
{
    $id = visitorBusinessId($slug);

    return AppDb::asService(fn ($db) => (int) $db->selectOne('select count(*) as n from checkins where business_id = ?', [$id])->n);
}

it('pengunjung check-in dengan QR yang benar, lalu stamp tampil di Passport', function () {
    $raka = demoUser('raka');
    $token = standToken('dim-dan-sum');

    $this->actingAs($raka)->get("/c/g1?t={$token}")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Checkin')
        ->where('standCode', 'G1')
        ->where('business.name', 'Dim & Sum')
        ->where('result', null));

    $this->actingAs($raka)->post('/c/G1', ['token' => $token])->assertRedirect('/c/G1');
    expect(checkinCount('dim-dan-sum'))->toBe(1);

    $this->actingAs($raka)->get('/c/G1')->assertInertia(fn ($page) => $page
        ->where('passport.stamps.0.standCode', 'G1')
        ->has('passport.stamps.0.logoUrl'));
});

it('check-in kedua di stan yang sama pada hari yang sama tidak dihitung lagi', function () {
    $raka = demoUser('raka');
    $token = standToken('dim-dan-sum');

    $this->actingAs($raka)->post('/c/G1', ['token' => $token])->assertSessionHas('checkin.status', 'new');
    $this->actingAs($raka)->post('/c/G1', ['token' => $token])->assertSessionHas('checkin.status', 'already');

    expect(checkinCount('dim-dan-sum'))->toBe(1);
});

it('token QR yang salah atau milik stan lain ditolak', function () {
    $raka = demoUser('raka');

    $this->actingAs($raka)->post('/c/G1', ['token' => 'tebak-tebakan'])
        ->assertSessionHas('checkinError', 'QR check-in tidak valid.');
    $this->actingAs($raka)->post('/c/G1', ['token' => standToken('kain-kita')])
        ->assertSessionHas('checkinError', 'QR check-in tidak valid.');

    expect(checkinCount('dim-dan-sum'))->toBe(0);
});

it('tamu tidak bisa check-in dan diarahkan masuk', function () {
    $token = standToken('dim-dan-sum');

    $this->get("/c/G1?t={$token}")->assertRedirect('/masuk');
    $this->post('/c/G1', ['token' => $token])->assertRedirect('/masuk');
    $this->get('/pindai')->assertRedirect('/masuk');

    expect(checkinCount('dim-dan-sum'))->toBe(0);
});

it('akun penjual tidak bisa check-in, baik di stan sendiri maupun stan lain', function () {
    $this->actingAs(demoUser('dimsum'))->post('/c/G1', ['token' => standToken('dim-dan-sum')])->assertForbidden();
    $this->actingAs(demoUser('dimsum'))->post('/c/T2', ['token' => standToken('kopi-senja-feb')])->assertForbidden();
    $this->actingAs(demoUser('dimsum'))->get('/c/T2')->assertRedirect('/penjual');

    expect(checkinCount('dim-dan-sum'))->toBe(0)->and(checkinCount('kopi-senja-feb'))->toBe(0);
});

it('check-in di luar hari acara ditolak', function () {
    $today = CarbonImmutable::parse(Jakarta::today());
    AppDb::asService(fn ($db) => $db->update('update events set starts_on = ?, ends_on = ? where id = 1', [
        $today->addDays(10)->toDateString(), $today->addDays(13)->toDateString(),
    ]));

    $this->actingAs(demoUser('raka'))->post('/c/G1', ['token' => standToken('dim-dan-sum')])
        ->assertSessionHas('checkinError', 'Check-in hanya bisa dilakukan pada hari acara.');
});

it('halaman check-in tidak pernah membocorkan token QR dari database', function () {
    $token = standToken('dim-dan-sum');

    $html = $this->actingAs(demoUser('raka'))->get('/c/G1')->getContent();
    expect($html)->not->toContain($token);

    $html = $this->actingAs(demoUser('raka'))->get('/c/T2?t=salah')->getContent();
    expect($html)->not->toContain(standToken('kopi-senja-feb'));
});

it('check-in di stan yang disembunyikan panitia ditolak', function () {
    $token = standToken('dim-dan-sum');
    hideBusiness('dim-dan-sum');

    $this->actingAs(demoUser('raka'))->get("/c/G1?t={$token}")->assertInertia(fn ($page) => $page->where('business', null));
    $this->actingAs(demoUser('raka'))->post('/c/G1', ['token' => $token])
        ->assertSessionHas('checkinError', 'QR check-in tidak valid.');

    expect(checkinCount('dim-dan-sum'))->toBe(0);
});

it('menolak kode stan yang formatnya salah dan token kosong', function () {
    $raka = demoUser('raka');

    $this->actingAs($raka)->get('/c/ABC')->assertNotFound();
    $this->actingAs($raka)->post('/c/G1', ['token' => ''])->assertSessionHasErrors('token');
});

it('pengunjung bisa membuka halaman pindai', function () {
    $this->actingAs(demoUser('raka'))->get('/pindai')->assertOk()->assertInertia(fn ($page) => $page->component('Pengunjung/Pindai'));
});

/** Acara dimulai $daysAgo hari lalu (0 = hari ini hari ke-1). */
function eventStartedDaysAgo(int $daysAgo): void
{
    $start = CarbonImmutable::parse(Jakarta::today())->subDays($daysAgo);
    AppDb::asService(fn ($db) => $db->update("update events set starts_on = ?, ends_on = ?, phase = 'live' where id = 1", [
        $start->toDateString(), $start->addDays(3)->toDateString(),
    ]));
}

it('check-in hanya untuk brand yang batch-nya buka hari ini', function () {
    $raka = demoUser('raka');

    // Hari 1: batch 1 buka, Kain Kita (batch 2) belum.
    eventStartedDaysAgo(0);
    $this->actingAs($raka)->post('/c/AA1', ['token' => standToken('kain-kita')])
        ->assertSessionHas('checkinError', 'Stan ini tidak buka hari ini. Cek jadwal batch di peta.');
    expect(checkinCount('kain-kita'))->toBe(0);

    // Hari 3: batch 2 buka, Dim & Sum (batch 1) sudah selesai.
    eventStartedDaysAgo(2);
    $this->actingAs($raka)->post('/c/G1', ['token' => standToken('dim-dan-sum')])
        ->assertSessionHas('checkinError', 'Stan ini tidak buka hari ini. Cek jadwal batch di peta.');
    $this->actingAs($raka)->post('/c/AA1', ['token' => standToken('kain-kita')])
        ->assertSessionHas('checkin.status', 'new');
    expect(checkinCount('dim-dan-sum'))->toBe(0)->and(checkinCount('kain-kita'))->toBe(1);
});

it('brand yang ikut kedua batch bisa check-in di hari mana pun', function () {
    AppDb::asService(fn ($db) => $db->update("update businesses set batch = 3 where slug = 'kain-kita'"));
    eventStartedDaysAgo(0);

    $this->actingAs(demoUser('raka'))->post('/c/AA1', ['token' => standToken('kain-kita')])
        ->assertSessionHas('checkin.status', 'new');
});
