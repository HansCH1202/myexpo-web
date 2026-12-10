<?php

use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Support\Str;

// --- Rekap voucher panitia -----------------------------------------------------

it('rekap voucher panitia per stan dari transaksi yang tidak dibatalkan', function (string $username) {
    AppDb::asService(function ($db) {
        $voucher = (string) Str::uuid();
        $db->insert(
            "insert into vouchers (id, kind, title, discount_type, discount_value, quota, required_badges,
                claim_starts_at, claim_ends_at, redeem_until)
             values (?, 'badge', 'Voucher panitia Rp5.000', 'amount', 5000, 100, 2,
                utc_timestamp(6) - interval 1 day, utc_timestamp(6) + interval 1 day, utc_timestamp(6) + interval 2 day)",
            [$voucher],
        );
        $seller = $db->selectOne("select id, business_id from profiles where username = 'kopisenja'");
        foreach (['raka' => null, 'sinta' => Jakarta::nowUtc()] as $visitor => $cancelledAt) {
            $claim = (string) Str::uuid();
            $db->insert(
                "insert into voucher_claims (id, voucher_id, user_id, code, status)
                 select ?, ?, id, concat(upper(username), 'X1'), 'redeemed' from profiles where username = ?",
                [$claim, $voucher, $visitor],
            );
            $db->insert(
                "insert into sales (id, business_id, recorded_by, payment_method, subtotal, discount, badge_claim_id, badge_discount, sold_on, cancelled_at)
                 values (?, ?, ?, 'cash', 20000, 5000, ?, 5000, ?, ?)",
                [(string) Str::uuid(), $seller->business_id, $seller->id, $claim, Jakarta::today(), $cancelledAt],
            );
        }
    });

    $this->actingAs(demoUser($username))->get('/admin/voucher')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Voucher')
            ->has('vouchers', 1)
            ->where('vouchers.0.redeemed', 1)
            ->has('perStand', 1)
            ->where('perStand.0.standCode', 'T2')
            ->where('perStand.0.uses', 1)
            ->where('perStand.0.total', 5000)
            ->where('total', 5000)
            ->has('history', 1)
            ->missing('history.0.code'));
})->with(['admin', 'dosen']);

it('penjual dan pengunjung tidak bisa membuka rekap voucher panitia', function (string $username) {
    $this->actingAs(demoUser($username))->get('/admin/voucher')->assertForbidden();
})->with(['kopisenja', 'raka']);
