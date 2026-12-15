<?php

use App\Models\User;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;

require_once __DIR__.'/Support.php';

/**
 * Catat check-in pengunjung di $n stan berbeda (langsung lewat sistem, bukan QR),
 * hari ini (hari pertama acara), berurutan satu menit sekali.
 *
 * @return list<string> id bisnis sesuai urutan check-in
 */
function wrappedCheckins(User $user, int $n, int $skip = 0): array
{
    return AppDb::asService(function ($db) use ($user, $n, $skip) {
        // Data contoh hanya punya 3 bisnis: tambah bisnis uji sampai cukup.
        for ($i = (int) $db->selectOne('select count(*) as n from businesses')->n; $i < $n + $skip; $i++) {
            $db->insert('insert into businesses (id, slug, name, stand_code) values (uuid(), ?, ?, ?)',
                ["wrapped-uji-{$i}", "Stan Uji {$i}", chr(ord('K') + $i).'1']);
        }
        // Hari acara = hari ini (Passport & Wrapped hanya menghitung stamp hari ini).
        $start = Jakarta::today();
        $db->update('update events set starts_on = ?, ends_on = ? where id = 1', [$start, CarbonImmutable::parse($start)->addDays(3)->toDateString()]);
        $ids = array_map(fn ($r) => $r->id, $db->select(
            'select id from businesses where is_hidden = 0 order by stand_code limit ? offset ?', [$n, $skip]));
        foreach ($ids as $i => $id) {
            $db->insert('insert into checkins (user_id, business_id, checkin_on, created_at) values (?, ?, ?, ?)', [
                $user->getKey(), $id, $start,
                CarbonImmutable::parse($start.' 03:00:00', 'UTC')->addMinutes($skip + $i)->format('Y-m-d H:i:s'),
            ]);
        }

        return $ids;
    });
}

it('tamu diarahkan masuk', function () {
    $this->get('/aktivitas/wrapped')->assertRedirect('/masuk');
});

it('akun penjual tidak bisa membuka Wrapped', function () {
    $this->actingAs(demoUser('dimsum'))->get('/aktivitas/wrapped')->assertRedirect('/penjual');
});

it('sebelum 10 stan: progres stan tampil tapi masih terkunci', function () {
    $raka = demoUser('raka');
    wrappedCheckins($raka, 9);

    $this->actingAs($raka)->get('/aktivitas/wrapped')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Wrapped')
        ->where('wrapped.count', 9)
        ->where('wrapped.unlocked', false)
        ->where('wrapped.day', null)
        ->has('wrapped.stands', 9));
});

it('belum ada stan: Wrapped kosong', function () {
    $this->actingAs(demoUser('raka'))->get('/aktivitas/wrapped')->assertOk()->assertInertia(fn ($page) => $page
        ->where('wrapped.count', 0)
        ->where('wrapped.unlocked', false)
        ->where('wrapped.stands', []));
});

it('terbuka setelah 10 stan: urut waktu check-in, maksimal 10 stan pertama', function () {
    $raka = demoUser('raka');
    $ids = wrappedCheckins($raka, 12);
    $first = AppDb::asService(fn ($db) => $db->selectOne('select name from businesses where id = ?', [$ids[0]])->name);
    $tenth = AppDb::asService(fn ($db) => $db->selectOne('select name from businesses where id = ?', [$ids[9]])->name);

    $this->actingAs($raka)->get('/aktivitas/wrapped')->assertOk()->assertInertia(fn ($page) => $page
        ->where('wrapped.count', 12)
        ->where('wrapped.unlocked', true)
        ->where('wrapped.day', 1)
        ->has('wrapped.stands', 10)
        ->where('wrapped.stands.0.name', $first)
        ->where('wrapped.stands.9.name', $tenth)
        ->where('username', 'raka'));
});

it('hanya memakai data pengunjung sendiri', function () {
    $raka = demoUser('raka');
    wrappedCheckins(demoUser('sinta'), 10);
    wrappedCheckins($raka, 3);

    $this->actingAs($raka)->get('/aktivitas/wrapped')->assertInertia(fn ($page) => $page
        ->where('wrapped.count', 3)
        ->where('wrapped.unlocked', false));
});

it('stan yang disembunyikan dan check-in yang dibatalkan tidak dihitung', function () {
    $raka = demoUser('raka');
    $ids = wrappedCheckins($raka, 10);
    AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where id = ?', [$ids[0]]));
    AppDb::asService(fn ($db) => $db->update('update checkins set voided_at = created_at where business_id = ?', [$ids[1]]));

    $this->actingAs($raka)->get('/aktivitas/wrapped')->assertInertia(fn ($page) => $page
        ->where('wrapped.count', 8)
        ->where('wrapped.unlocked', false));
});

it('Aktivitas menampilkan Wrapped milik pengguna sendiri; tamu tidak menerima data siapa pun (tampil kosong di browser)', function () {
    $raka = demoUser('raka');
    wrappedCheckins($raka, 10);

    $this->actingAs($raka)->get('/aktivitas')->assertOk()->assertInertia(fn ($page) => $page
        ->component('Pengunjung/Aktivitas')
        ->where('wrapped.unlocked', true)
        ->has('wrapped.stands', 10)
        ->where('username', 'raka'));

    auth()->logout();
    $this->get('/aktivitas')->assertOk()->assertInertia(fn ($page) => $page
        ->where('wrapped', null)
        ->where('username', null));
});

it('Beranda dan Jelajahi membawa cuplikan voucher (maksimal 6) tanpa kode voucher orang lain', function () {
    foreach (['/', '/jelajahi'] as $url) {
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page
            ->has('vouchers')
            ->where('vouchers', fn ($v) => count($v) <= 6 && collect($v)->every(fn ($x) => $x['mine'] === null)));
    }
});

it('Wrapped sama dengan Passport: stamp hari lain tidak dihitung', function () {
    $raka = demoUser('raka');
    $ids = wrappedCheckins($raka, 10);
    AppDb::asService(fn ($db) => $db->update('update checkins set checkin_on = date_sub(checkin_on, interval 1 day) where business_id = ?', [$ids[0]]));

    $this->actingAs($raka)->get('/aktivitas')->assertInertia(fn ($page) => $page
        ->where('wrapped.count', 9)
        ->where('wrapped.unlocked', false));

    $this->actingAs($raka)->get('/')->assertInertia(fn ($page) => $page->has('passport.stamps', 9));
});
