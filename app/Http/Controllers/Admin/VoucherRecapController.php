<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AppDb;
use App\Support\Jakarta;
use App\Support\Visibility;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Rekap voucher panitia (hasil tukar badge) yang dipakai di stan, sebagai dasar
 * penggantian dana ke penjual. HANYA MEMBACA (admin & koordinator); jumlah uang
 * dijumlahkan di database dari kolom badge_discount yang diisi Cashier::record.
 * Membuat/mengubah voucher panitia menyusul bersama fitur kuis/badge (P2).
 */
class VoucherRecapController extends Controller
{
    private const HISTORY_LIMIT = 300;

    public function index(Request $request): Response
    {
        $viewer = AdminAccess::staff($request);

        // Dibaca sebagai pengguna itu sendiri: penyaring Visibility (staf melihat semua penjualan & klaim).
        [$vouchers, $perStand, $history] = AppDb::asUser($viewer, fn (ConnectionInterface $db) => [
            $db->select(
                'select v.id, v.title, v.discount_value, v.min_purchase, v.required_badges, v.quota,
                    v.claimed_count, v.is_active,
                    (select count(*) from sales s join voucher_claims c on c.id = s.badge_claim_id
                      where c.voucher_id = v.id and s.cancelled_at is null and '.Visibility::sales('s').") as redeemed
                 from vouchers v where v.kind = 'badge' and ".Visibility::vouchers('v').' and '.Visibility::staffOnly().'
                 order by v.created_at, v.id',
            ),
            $db->select(
                'select b.stand_code, b.name, count(*) as uses, sum(s.badge_discount) as total
                 from sales s join businesses b on b.id = s.business_id
                 where s.badge_claim_id is not null and s.cancelled_at is null and '.Visibility::sales('s').' and '.Visibility::staffOnly().'
                 group by b.id, b.stand_code, b.name
                 order by total desc, b.stand_code',
            ),
            $db->select(
                'select s.id, s.created_at, s.subtotal, s.badge_discount, b.stand_code, b.name, v.title
                 from sales s
                 join businesses b on b.id = s.business_id
                 join voucher_claims c on c.id = s.badge_claim_id
                 join vouchers v on v.id = c.voucher_id
                 where s.cancelled_at is null and '.Visibility::sales('s').' and '.Visibility::staffOnly().'
                 order by s.created_at desc, s.id limit '.self::HISTORY_LIMIT,
            ),
        ]);

        return Inertia::render('Admin/Voucher', [
            'vouchers' => array_map(fn ($v) => [
                'id' => $v->id,
                'title' => $v->title,
                'discountValue' => (int) $v->discount_value,
                'minPurchase' => (int) $v->min_purchase,
                'requiredBadges' => (int) $v->required_badges,
                'quota' => (int) $v->quota,
                'claimedCount' => (int) $v->claimed_count,
                'isActive' => (bool) $v->is_active,
                'redeemed' => (int) $v->redeemed,
            ], $vouchers),
            'perStand' => array_map(fn ($r) => [
                'standCode' => $r->stand_code,
                'name' => $r->name,
                'uses' => (int) $r->uses,
                'total' => (int) $r->total,
            ], $perStand),
            'total' => array_sum(array_map(fn ($r) => (int) $r->total, $perStand)),
            'history' => array_map(fn ($h) => [
                'id' => $h->id,
                'createdAt' => Jakarta::iso($h->created_at),
                'subtotal' => (int) $h->subtotal,
                'badgeDiscount' => (int) $h->badge_discount,
                'standCode' => $h->stand_code,
                'name' => $h->name,
                'title' => $h->title,
            ], $history),
        ]);
    }
}
