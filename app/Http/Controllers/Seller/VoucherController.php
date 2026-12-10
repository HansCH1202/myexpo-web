<?php

namespace App\Http\Controllers\Seller;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\Seller\SaveVoucherRequest;
use App\Http\Requests\Seller\ToggleVoucherRequest;
use App\Services\Rules\Vouchers;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class VoucherController extends SellerController
{
    /**
     * Voucher Drop milik bisnis sendiri (bentuk tipe `Voucher` di lib/types.ts) + jumlah tebusan.
     *
     * @return list<array<string, mixed>>
     */
    public static function vouchersFor(ConnectionInterface $db, bool $activeOnly = false): array
    {
        $rows = $db->select(
            "select v.id, v.kind, v.business_id, v.title, coalesce(v.terms, '') as terms, v.discount_type,
                v.discount_value, v.min_purchase, v.max_discount, v.quota, v.claimed_count,
                v.claim_starts_at, v.claim_ends_at, v.redeem_until, v.is_active,
                (select count(*) from voucher_claims c
                  where c.voucher_id = v.id and c.status = 'redeemed'
                    and c.redeemed_business_id = @app_biz) as redeemed
             from vouchers v
             where v.kind = 'business' and v.business_id = @app_biz".
            ($activeOnly ? ' and v.is_active = 1' : '').' order by v.created_at desc',
        );

        return array_map(fn ($v) => [
            'id' => $v->id,
            'kind' => $v->kind,
            'businessId' => $v->business_id,
            'title' => $v->title,
            'terms' => $v->terms,
            'discountType' => $v->discount_type,
            'discountValue' => (int) $v->discount_value,
            'minPurchase' => (int) $v->min_purchase,
            'maxDiscount' => $v->max_discount === null ? null : (int) $v->max_discount,
            'quota' => (int) $v->quota,
            'claimedCount' => (int) $v->claimed_count,
            'claimStartsAt' => Jakarta::iso($v->claim_starts_at),
            'claimEndsAt' => Jakarta::iso($v->claim_ends_at),
            'redeemUntil' => Jakarta::iso($v->redeem_until),
            'isActive' => (bool) $v->is_active,
            'redeemed' => (int) $v->redeemed,
        ], $rows);
    }

    public function index(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), fn ($db) => [
            'vouchers' => self::vouchersFor($db),
            'live' => self::eventLive($db),
            'eventEnd' => $db->selectOne('select ends_on from events where id = 1')->ends_on,
            // Bawaan "klaim ditutup" & "batas tebus": hari jualan terakhir stan ini, 13.30 WIB.
            'sellingEnd' => Jakarta::iso(Vouchers::sellingEnd($db, (string) AppDb::businessId())),
        ]);

        return $this->page($request, 'Penjual/Voucher', $data);
    }

    public function store(SaveVoucherRequest $request): RedirectResponse
    {
        $v = $request->validated();
        // kind, business_id, discount_type, claimed_count ditetapkan server, bukan dari browser.
        // Waktu dari form (ISO ber-zona / WIB) disimpan sebagai UTC.
        AppDb::asUser($this->seller($request), function ($db) use ($v) {
            Vouchers::guardSellingDays($db, (string) AppDb::businessId(), [
                'claim_ends_at' => Jakarta::toDb($v['claim_ends_at']), 'redeem_until' => Jakarta::toDb($v['redeem_until']),
            ]);
            $db->insert(
                "insert into vouchers (id, kind, business_id, title, terms, discount_type, discount_value, min_purchase,
                quota, claimed_count, claim_starts_at, claim_ends_at, redeem_until, is_active, created_by, created_at)
             values (?, 'business', @app_biz, ?, ?, 'amount', ?, 0, ?, 0, ?, ?, ?, 1, @app_uid, ?)",
                [(string) Str::uuid(), $v['title'], $v['terms'] ?? null, $v['discount_value'], $v['quota'],
                    Jakarta::toDb($v['claim_starts_at']), Jakarta::toDb($v['claim_ends_at']), Jakarta::toDb($v['redeem_until']),
                    Jakarta::nowUtc()],
            );
        });

        return back()->with('success', 'Voucher dibuat');
    }

    public function update(SaveVoucherRequest $request, string $voucher): RedirectResponse
    {
        $v = $request->validated();
        AppDb::asUser($this->seller($request), function ($db) use ($v, $voucher) {
            $old = self::own($db, $voucher);
            if ($v['quota'] < $old->claimed_count) {
                throw new BusinessRuleException("Kuota tidak boleh kurang dari {$old->claimed_count} yang sudah diklaim.");
            }
            // Setelah ada klaim, judul/potongan/waktu mulai dikunci: pakai nilai lama.
            // Vouchers::guardUpdate (dulu trigger guard_voucher_update) memeriksa lagi.
            $locked = (int) $old->claimed_count > 0;
            $new = [
                'title' => $locked ? $old->title : $v['title'],
                'terms' => $v['terms'] ?? $old->terms,
                'discount_value' => $locked ? (int) $old->discount_value : $v['discount_value'],
                'quota' => $v['quota'],
                'claim_starts_at' => $locked ? $old->claim_starts_at : Jakarta::toDb($v['claim_starts_at']),
                'claim_ends_at' => Jakarta::toDb($v['claim_ends_at']),
                'redeem_until' => Jakarta::toDb($v['redeem_until']),
            ];
            Vouchers::guardUpdate($old, $new);
            Vouchers::guardSellingDays($db, (string) AppDb::businessId(), $new, $old);
            // Daftar kolom tetap: kind, business_id, claimed_count, is_active tidak ikut form ini.
            $db->update(
                "update vouchers set title = ?, terms = ?, discount_value = ?, quota = ?,
                    claim_starts_at = ?, claim_ends_at = ?, redeem_until = ?
                 where id = ? and kind = 'business' and business_id = @app_biz",
                [...array_values($new), $voucher],
            );
        });

        return back()->with('success', 'Voucher diperbarui');
    }

    public function toggle(ToggleVoucherRequest $request, string $voucher): RedirectResponse
    {
        $active = $request->boolean('is_active');
        AppDb::asUser($this->seller($request), function ($db) use ($voucher, $active) {
            self::own($db, $voucher);
            $db->update(
                "update vouchers set is_active = ? where id = ? and kind = 'business' and business_id = @app_biz",
                [(int) $active, $voucher],
            );
        });

        return back()->with('success', $active ? 'Voucher diaktifkan' : 'Voucher dinonaktifkan');
    }

    /**
     * Hapus Voucher Drop milik sendiri, HANYA bila belum ada yang mengklaim. Voucher yang sudah
     * diklaim tidak boleh dihapus (klaim pengunjung & catatan kasir ikut hilang): nonaktifkan saja.
     */
    public function destroy(Request $request, string $voucher): RedirectResponse
    {
        AppDb::asUser($this->seller($request), function ($db) use ($voucher) {
            $row = self::own($db, $voucher);
            $claims = (int) $db->selectOne('select count(*) as n from voucher_claims where voucher_id = ?', [$row->id])->n;
            if ($claims > 0 || (int) $row->claimed_count > 0) {
                throw new BusinessRuleException('Voucher sudah diklaim pengunjung, jadi tidak bisa dihapus. Nonaktifkan saja.');
            }
            if ($db->delete("delete from vouchers where id = ? and kind = 'business' and business_id = @app_biz", [$row->id]) === 0) {
                throw new NotFoundHttpException('Voucher tidak ditemukan.');
            }
        });

        return back()->with('success', 'Voucher dihapus');
    }

    /**
     * Voucher Drop milik bisnis sendiri (dikunci FOR UPDATE), atau 404. Voucher bisnis lain dan
     * voucher panitia (kind = 'badge') tidak dibedakan dari yang tidak ada.
     */
    private static function own(ConnectionInterface $db, string $id): object
    {
        $row = Str::isUuid($id) ? $db->selectOne(
            "select id, title, terms, discount_type, discount_value, min_purchase, max_discount, quota, claimed_count,
                claim_starts_at, claim_ends_at, redeem_until
             from vouchers
             where id = ? and kind = 'business' and business_id = @app_biz for update",
            [$id],
        ) : null;
        if ($row === null) {
            throw new NotFoundHttpException('Voucher tidak ditemukan.');
        }

        return $row;
    }
}
