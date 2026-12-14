<?php

use App\Exceptions\BusinessRuleException;
use App\Services\Accounts;
use App\Services\Rules\Cashier;
use App\Services\Rules\CheckIns;
use App\Services\Rules\Posts;
use App\Services\Rules\Stats;
use App\Services\Rules\Upvotes;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use App\Support\Jakarta;
use App\Support\Visibility;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/*
| Aturan inti yang dulu dijaga fungsi/trigger/RLS PostgreSQL (tests/db/schema.test.mjs),
| sekarang di App\Services\Rules. Kalau tes ini gagal, JANGAN dilonggarkan.
*/

function rulesBusinessId(string $seller): string
{
    return demoUser($seller)->profile()->businessId;
}

function rulesProduct(string $seller, string $name): string
{
    return AppDb::asService(fn ($db) => $db->selectOne(
        'select id from products where business_id = ? and name = ?',
        [rulesBusinessId($seller), $name],
    )->id);
}

/** Voucher Drop baru (kuota kecil) milik penjual, dibuka satu jam lalu. */
function rulesVoucher(string $seller, array $overrides = []): string
{
    $now = CarbonImmutable::now('UTC');
    $columns = array_merge([
        'id' => (string) Str::uuid(),
        'kind' => 'business',
        'business_id' => rulesBusinessId($seller),
        'title' => 'Voucher Uji',
        'discount_type' => 'percent',
        'discount_value' => 20,
        'min_purchase' => 15000,
        'max_discount' => 5000,
        'quota' => 2,
        'claim_starts_at' => Jakarta::toDb($now->subHour()),
        'claim_ends_at' => Jakarta::toDb($now->addDay()),
        'redeem_until' => Jakarta::toDb($now->addDays(2)),
    ], $overrides);

    AppDb::asService(fn ($db) => $db->insert(
        'insert into vouchers ('.implode(',', array_keys($columns)).') values ('.implode(',', array_fill(0, count($columns), '?')).')',
        array_values($columns),
    ));

    return $columns['id'];
}

function rulesClaim(string $user, string $voucherId): string
{
    return AppDb::asUser(demoUser($user), fn ($db) => Vouchers::claim($db, $voucherId));
}

function rulesSale(string $seller, array $items, array $codes = []): object
{
    return AppDb::asUser(demoUser($seller), function ($db) use ($items, $codes) {
        $id = Cashier::record($db, $items, 'cash', $codes);

        return $db->selectOne('select id, subtotal, discount, total, badge_discount from sales where id = ?', [$id]);
    });
}

describe('voucher', function () {
    it('kuota tidak pernah terlampaui dan klaim ulang mengembalikan kode yang sama', function () {
        $v = rulesVoucher('kopisenja');
        $code1 = rulesClaim('raka', $v);

        expect($code1)->toMatch('/^MX-[A-Z2-9]{6}$/')
            ->and(rulesClaim('raka', $v))->toBe($code1);

        $code2 = rulesClaim('sinta', $v);
        expect($code2)->not->toBe($code1)
            ->and(fn () => AppDb::asUser(Accounts::create('pengunjung_tiga', 'password-kuat-1'), fn ($db) => Vouchers::claim($db, $v)))
            ->toThrow(BusinessRuleException::class, 'Kuota voucher sudah habis.')
            ->and(AppDb::asService(fn ($db) => (int) $db->selectOne('select claimed_count from vouchers where id = ?', [$v])->claimed_count))->toBe(2);
    });

    it('menolak klaim oleh akun penjual, tamu, voucher nonaktif, dan di luar jadwal', function () {
        $v = rulesVoucher('kopisenja');
        $now = CarbonImmutable::now('UTC');

        expect(fn () => rulesClaim('kopisenja', $v))->toThrow(BusinessRuleException::class, 'Akun penjual')
            ->and(fn () => rulesClaim('dimsum', $v))->toThrow(BusinessRuleException::class, 'Akun penjual')
            ->and(fn () => AppDb::asUser(null, fn ($db) => Vouchers::claim($db, $v)))->toThrow(BusinessRuleException::class, 'Masuk dulu')
            ->and(fn () => rulesClaim('raka', rulesVoucher('kopisenja', ['is_active' => 0])))->toThrow(BusinessRuleException::class, 'tidak tersedia')
            ->and(fn () => rulesClaim('raka', rulesVoucher('kopisenja', [
                'claim_starts_at' => Jakarta::toDb($now->addHour()), 'claim_ends_at' => Jakarta::toDb($now->addHours(2)),
            ])))->toThrow(BusinessRuleException::class, 'belum dibuka');
    });

    it('voucher dari bisnis yang disembunyikan tidak bisa diklaim', function () {
        $v = rulesVoucher('dimsum');
        AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where id = ?', [rulesBusinessId('dimsum')]));

        expect(fn () => rulesClaim('raka', $v))->toThrow(BusinessRuleException::class, 'tidak tersedia');
    });

    it('manfaat voucher terkunci setelah ada klaim, tapi kuota boleh ditambah', function () {
        $v = rulesVoucher('kopisenja');
        rulesClaim('raka', $v);
        $old = AppDb::asService(fn ($db) => $db->selectOne('select * from vouchers where id = ?', [$v]));

        expect(fn () => Vouchers::guardUpdate($old, ['discount_value' => 50]))->toThrow(BusinessRuleException::class, 'tidak bisa diubah')
            ->and(fn () => Vouchers::guardUpdate($old, ['quota' => 0]))->toThrow(BusinessRuleException::class);

        Vouchers::guardUpdate($old, ['quota' => 10, 'terms' => 'baru', 'discount_value' => 20, 'title' => $old->title]);
    });

    it('pengunjung hanya melihat klaimnya sendiri', function () {
        $v = rulesVoucher('kopisenja');
        $mine = rulesClaim('raka', $v);
        rulesClaim('sinta', $v);

        $codes = AppDb::asUser(demoUser('raka'), fn ($db) => array_column(
            $db->select('select c.code from voucher_claims c where '.Visibility::voucherClaims('c')), 'code'));
        expect($codes)->toBe([$mine]);
    });
});

describe('kasir', function () {
    it('menghitung dari harga katalog dan membatasi diskon maksimal', function () {
        $code = rulesClaim('raka', rulesVoucher('kopisenja'));
        $sale = rulesSale('kopisenja', [['product_id' => rulesProduct('kopisenja', 'Es Kopi Susu Aren'), 'quantity' => 2]], [strtolower($code)]);

        expect((int) $sale->subtotal)->toBe(36000)
            ->and((int) $sale->discount)->toBe(5000)
            ->and((int) $sale->total)->toBe(31000);
    });

    it('voucher tidak bisa ditebus dua kali, di bisnis lain, atau untuk produk bisnis lain', function () {
        $code = rulesClaim('raka', rulesVoucher('kopisenja'));
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');
        $dimsum = rulesProduct('dimsum', 'Dimsum Mentai');

        expect(fn () => rulesSale('dimsum', [['product_id' => $dimsum, 'quantity' => 1]], [$code]))->toThrow(BusinessRuleException::class, 'milik bisnis lain')
            ->and(fn () => rulesSale('kopisenja', [['product_id' => $dimsum, 'quantity' => 1]]))->toThrow(BusinessRuleException::class, 'katalog');

        rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 1]], [$code]);
        expect(fn () => rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 1]], [$code]))->toThrow(BusinessRuleException::class, 'sudah pernah ditebus');
    });

    it('menolak 2 voucher stan dalam 1 transaksi dan kode yang sama dua kali, tanpa menebusnya', function () {
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');
        $a = rulesClaim('raka', rulesVoucher('kopisenja'));
        $b = rulesClaim('raka', rulesVoucher('kopisenja'));

        expect(fn () => rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 2]], [$a, $b]))->toThrow(BusinessRuleException::class, '1 voucher dari stan')
            ->and(fn () => rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 2]], [$a, $a]))->toThrow(BusinessRuleException::class, 'dua kali')
            ->and(AppDb::asService(fn ($db) => $db->selectOne('select status from voucher_claims where code = ?', [$a])->status))->toBe('claimed');
    });

    it('menolak pengunjung mencatat penjualan dan minimal belanja', function () {
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');
        $code = rulesClaim('raka', rulesVoucher('kopisenja'));

        expect(fn () => rulesSale('raka', [['product_id' => $kopi, 'quantity' => 1]]))->toThrow(BusinessRuleException::class, 'Hanya akun penjual')
            ->and(fn () => AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::record($db, [['product_id' => rulesProduct('kopisenja', 'Croffle Cokelat'), 'quantity' => 0]], 'cash')))->toThrow(BusinessRuleException::class, 'tidak valid');

        $croffle = rulesProduct('kopisenja', 'Croffle Cokelat');
        AppDb::asService(fn ($db) => $db->update('update products set price = 10000 where id = ?', [$croffle]));
        expect(fn () => rulesSale('kopisenja', [['product_id' => $croffle, 'quantity' => 1]], [$code]))->toThrow(BusinessRuleException::class, 'Minimal belanja Rp15000');
    });

    it('batal transaksi mengembalikan voucher, mencatat riwayat, dan hanya oleh pemilik atau admin', function () {
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');
        $code = rulesClaim('raka', rulesVoucher('kopisenja'));
        $sale = rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 1]], [$code]);

        expect(fn () => AppDb::asUser(demoUser('dimsum'), fn ($db) => Cashier::cancel($db, $sale->id, 'salah input')))->toThrow(BusinessRuleException::class, 'Tidak berhak')
            ->and(fn () => AppDb::asUser(demoUser('dosen'), fn ($db) => Cashier::cancel($db, $sale->id, 'salah input')))->toThrow(BusinessRuleException::class, 'Tidak berhak')
            ->and(fn () => AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::cancel($db, $sale->id, 'x')))->toThrow(BusinessRuleException::class, 'alasan');

        AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::cancel($db, $sale->id, 'salah input'));
        expect(AppDb::asService(fn ($db) => $db->selectOne('select status from voucher_claims where code = ?', [$code])->status))->toBe('claimed')
            ->and(fn () => AppDb::asUser(demoUser('admin'), fn ($db) => Cashier::cancel($db, $sale->id, 'lagi')))->toThrow(BusinessRuleException::class, 'sudah dibatalkan');

        rulesSale('kopisenja', [['product_id' => $kopi, 'quantity' => 1]], [$code]);
        $actions = AppDb::asService(fn ($db) => array_column($db->select(
            'select e.action from sale_events e join sales s on s.id = e.sale_id where s.business_id = ? order by e.id',
            [rulesBusinessId('kopisenja')],
        ), 'action'));
        expect($actions)->toBe(['create', 'cancel', 'create']);
    });

    it('penjual lain dan pengunjung tidak melihat penjualan bisnis lain', function () {
        rulesSale('kopisenja', [['product_id' => rulesProduct('kopisenja', 'Es Kopi Susu Aren'), 'quantity' => 1]]);
        $visible = fn (string $user) => AppDb::asUser(demoUser($user), fn ($db) => count($db->select('select s.id from sales s where '.Visibility::sales('s'))));

        expect($visible('raka'))->toBe(0)
            ->and($visible('dimsum'))->toBe(0)
            ->and($visible('kopisenja'))->toBe(1)
            ->and($visible('dosen'))->toBe(1);
    });

    it('pratinjau voucher menerima huruf kecil dan menyebut alasan bila tidak bisa dipakai', function () {
        $code = rulesClaim('raka', rulesVoucher('kopisenja'));

        expect(AppDb::asUser(demoUser('kopisenja'), fn ($db) => Cashier::lookup($db, strtolower($code)))['usable'])->toBeTrue()
            ->and(AppDb::asUser(demoUser('dimsum'), fn ($db) => Cashier::lookup($db, $code)))->toMatchArray(['usable' => false, 'reason' => 'Voucher ini milik bisnis lain.'])
            ->and(fn () => AppDb::asUser(demoUser('raka'), fn ($db) => Cashier::lookup($db, $code)))->toThrow(BusinessRuleException::class, 'Hanya akun penjual');
    });
});

describe('postingan, upvote, check-in', function () {
    it('postingan ke-4 di hari yang sama ditolak', function () {
        $post = fn () => AppDb::asUser(demoUser('kopisenja'), fn ($db) => Posts::create($db, ['caption' => 'Halo']));
        $post();
        $post();
        $post();

        expect($post)->toThrow(BusinessRuleException::class, 'Batas 3 postingan')
            ->and(fn () => AppDb::asUser(demoUser('raka'), fn ($db) => Posts::create($db, ['caption' => 'x'])))->toThrow(BusinessRuleException::class);
    });

    it('akun penjual tidak bisa upvote, satu upvote per akun, Popular Today menghitung', function () {
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');

        expect(fn () => AppDb::asUser(demoUser('kopisenja'), fn ($db) => Upvotes::add($db, $kopi)))->toThrow(BusinessRuleException::class, 'Akun penjual')
            ->and(fn () => AppDb::asUser(demoUser('dimsum'), fn ($db) => Upvotes::add($db, $kopi)))->toThrow(BusinessRuleException::class, 'Akun penjual')
            ->and(fn () => AppDb::asUser(null, fn ($db) => Upvotes::add($db, $kopi)))->toThrow(BusinessRuleException::class, 'Masuk dulu');

        expect(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeTrue()
            ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeFalse();
        AppDb::asUser(demoUser('sinta'), fn ($db) => Upvotes::add($db, $kopi));

        $top = AppDb::asUser(null, fn ($db) => Stats::popularToday($db));
        expect($top[0]->product_id)->toBe($kopi)->and($top[0]->upvotes)->toBe(2);
    });

    it('upvote satu kali per akun per produk per hari; upvote kemarin tidak masuk Popular Today', function () {
        $kopi = rulesProduct('kopisenja', 'Es Kopi Susu Aren');

        $this->travelTo(now('Asia/Jakarta')->subDay());
        expect(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeTrue()
            ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeFalse();
        $this->travelBack();

        expect(AppDb::asUser(null, fn ($db) => Stats::popularToday($db)))->toBe([])
            ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeTrue()
            ->and(AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $kopi)))->toBeFalse();

        $top = AppDb::asUser(null, fn ($db) => Stats::popularToday($db));
        expect($top[0]->upvotes)->toBe(1)
            ->and(AppDb::asUser(null, fn ($db) => Stats::productUpvoteCounts($db, [$kopi])))->toBe([$kopi => 2]);
    });

    it('produk dari bisnis yang disembunyikan tidak bisa di-upvote', function () {
        $dimsum = rulesProduct('dimsum', 'Dimsum Mentai');
        AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where id = ?', [rulesBusinessId('dimsum')]));

        expect(fn () => AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $dimsum)))->toThrow(BusinessRuleException::class, 'tidak ditemukan');
    });

    it('check-in sekali per hari, token salah ditolak, akun penjual ditolak, hanya di hari acara', function () {
        $token = AppDb::asService(fn ($db) => $db->selectOne('select token from business_checkin_tokens where business_id = ?', [rulesBusinessId('kopisenja')])->token);
        $checkIn = fn (string $user, string $t = '') => AppDb::asUser(demoUser($user), fn ($db) => CheckIns::checkIn($db, 't2', $t ?: $token));

        expect($checkIn('raka')['status'])->toBe('new')
            ->and($checkIn('raka')['status'])->toBe('already')
            ->and(fn () => $checkIn('sinta', 'salah'))->toThrow(BusinessRuleException::class, 'tidak valid')
            ->and(fn () => $checkIn('kopisenja'))->toThrow(BusinessRuleException::class, 'Akun penjual')
            ->and(fn () => $checkIn('dimsum'))->toThrow(BusinessRuleException::class, 'Akun penjual');

        $crowd = AppDb::asUser(null, fn ($db) => Stats::crowdedToday($db));
        expect($crowd[0]->checkins)->toBe(1);

        AppDb::asService(fn ($db) => $db->update('update events set starts_on = ?, ends_on = ? where id = 1', ['2020-01-01', '2020-01-02']));
        expect(fn () => $checkIn('sinta'))->toThrow(BusinessRuleException::class, 'hari acara');
    });

    it('token QR hanya terlihat oleh pemilik stan dan staf', function () {
        $sees = fn (string $user) => AppDb::asUser(demoUser($user), fn ($db) => count($db->select('select t.token from business_checkin_tokens t where '.Visibility::checkinTokens('t'))));

        expect($sees('raka'))->toBe(0)->and($sees('kopisenja'))->toBe(1)->and($sees('admin'))->toBe(3);
    });

    it('bisnis yang disembunyikan beserta produknya tidak tampil ke publik', function () {
        AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where id = ?', [rulesBusinessId('dimsum')]));
        $count = fn (?string $user, string $sql) => AppDb::asUser($user ? demoUser($user) : null, fn ($db) => count($db->select($sql)));

        expect($count(null, 'select b.id from businesses b where '.Visibility::businesses('b')))->toBe(2)
            ->and($count(null, 'select p.id from products p where '.Visibility::products('p')))->toBe(4)
            ->and($count('dimsum', 'select b.id from businesses b where '.Visibility::businesses('b')))->toBe(3)
            ->and($count('dosen', 'select p.id from products p where '.Visibility::products('p')))->toBe(5);
    });
});

it('staf tidak bisa upvote, termasuk produk dari bisnis yang disembunyikan; pengunjung pun tidak', function () {
    $dimsum = rulesProduct('dimsum', 'Dimsum Mentai');
    AppDb::asService(fn ($db) => $db->update('update businesses set is_hidden = 1 where id = ?', [rulesBusinessId('dimsum')]));

    expect(fn () => AppDb::asUser(demoUser('admin'), fn ($db) => Upvotes::add($db, $dimsum)))->toThrow(BusinessRuleException::class, 'Akun panitia')
        ->and(fn () => AppDb::asUser(demoUser('raka'), fn ($db) => Upvotes::add($db, $dimsum)))->toThrow(BusinessRuleException::class, 'tidak ditemukan');
});

it('paket bundling: potongan = harga katalog - harga paket, tidak bisa lebih mahal dari katalog', function () {
    $kopi = demoUser('kopisenja');
    $p = AppDb::asUser($kopi, fn ($db) => $db->selectOne(
        'select id, price from products where business_id = @app_biz and demo_url is null order by sort_order limit 1',
    ));
    $items = [['product_id' => $p->id, 'quantity' => 2]];
    $normal = (int) $p->price * 2;

    $id = AppDb::asUser($kopi, fn ($db) => Cashier::record($db, $items, 'cash', bundlePrice: $normal - 1000));
    $sale = AppDb::asUser($kopi, fn ($db) => $db->selectOne('select discount, total from sales where id = ?', [$id]));
    expect($sale->discount)->toBe(1000)->and($sale->total)->toBe($normal - 1000);

    expect(fn () => AppDb::asUser($kopi, fn ($db) => Cashier::record($db, $items, 'cash', bundlePrice: $normal + 1)))
        ->toThrow(BusinessRuleException::class);
    expect(fn () => AppDb::asUser($kopi, fn ($db) => Cashier::record($db, $items, 'cash', bundlePrice: 0)))
        ->toThrow(BusinessRuleException::class);
});
