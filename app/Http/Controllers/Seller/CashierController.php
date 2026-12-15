<?php

namespace App\Http\Controllers\Seller;

use App\Http\Requests\Seller\CancelSaleRequest;
use App\Http\Requests\Seller\LookupVoucherRequest;
use App\Http\Requests\Seller\RecordSaleRequest;
use App\Services\Images;
use App\Services\Rules\Cashier;
use App\Support\AppDb;
use App\Support\Jakarta;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Kasir. Semua hitungan uang & status voucher ada di App\Services\Rules\Cashier:
 * lookup (cek), record (catat + tebus), cancel (batal). Harga selalu dari katalog.
 */
class CashierController extends SellerController
{
    public function index(Request $request): Response
    {
        $data = AppDb::asUser($this->seller($request), fn ($db) => [
            'products' => array_map(fn ($p) => [
                'id' => $p->id, 'name' => $p->name, 'price' => (int) $p->price, 'isAvailable' => (bool) $p->is_available,
                'imageUrl' => Images::url($p->image_path),
            ], $db->select('select id, name, price, image_path, is_available from products
                where business_id = @app_biz and demo_url is null order by sort_order, created_at')),
            // Semua transaksi milik sendiri (1 stan berjualan 2 hari per batch): tab per hari di kasir.
            'sales' => self::sales($db, null),
            'today' => Jakarta::today(),
            'sellingDays' => self::sellingDays($db),
            'live' => self::eventLive($db),
            // Kasir bisa mencatat hari ini: hari acara DAN batch stan ini berjualan hari ini.
            'openToday' => Cashier::openToday($db, (string) AppDb::businessId()),
            'startsOn' => $db->selectOne('select starts_on from events where id = 1')->starts_on,
        ]);

        return $this->page($request, 'Penjual/Kasir', $data);
    }

    /**
     * Tanggal jualan bisnis sendiri (WIB): Batch 1 = hari ke-1 & 2, Batch 2 = hari ke-3 & 4,
     * Batch 3 (ikut keduanya) = hari ke-1 s.d. 4.
     *
     * @return list<string>
     */
    public static function sellingDays(ConnectionInterface $db): array
    {
        return Cashier::sellingDays($db, (string) AppDb::businessId());
    }

    /**
     * Transaksi hari ini milik bisnis sendiri (bentuk mirip tipe `Sale`).
     *
     * @return list<array<string, mixed>>
     */
    public static function salesToday(ConnectionInterface $db): array
    {
        return self::sales($db, Jakarta::today());
    }

    /**
     * Transaksi milik bisnis sendiri pada satu tanggal jualan (WIB), atau semua tanggal bila null.
     *
     * @return list<array<string, mixed>>
     */
    public static function sales(ConnectionInterface $db, ?string $date): array
    {
        $onDate = $date === null ? '' : ' and s.sold_on = ?';
        $bindings = $date === null ? [] : [$date];
        $sales = $db->select(
            "select s.id, s.sold_on, s.payment_method, s.subtotal, s.discount, s.total, s.badge_discount, s.created_at,
                s.cancelled_at, s.cancel_reason, s.cancel_kind,
                s.sold_on < date(convert_tz(s.created_at, '+00:00', '+07:00')) as is_recap,
                s.voucher_claim_id is not null as has_voucher, s.badge_claim_id is not null as has_badge,
                (select group_concat(c.code order by c.id = s.badge_claim_id separator ' + ') from voucher_claims c
                  where c.id in (s.voucher_claim_id, s.badge_claim_id)) as codes
             from sales s
             where s.business_id = @app_biz{$onDate}
             order by s.created_at desc",
            $bindings,
        );

        $items = [];
        foreach ($db->select(
            "select i.sale_id, i.product_name, i.quantity, i.unit_price
             from sale_items i join sales s on s.id = i.sale_id
             where s.business_id = @app_biz{$onDate}
             order by i.id",
            $bindings,
        ) as $i) {
            $items[$i->sale_id][] = [
                'productName' => $i->product_name, 'quantity' => (int) $i->quantity, 'unitPrice' => (int) $i->unit_price,
            ];
        }

        return array_map(fn ($s) => [
            'id' => $s->id,
            'soldOn' => (string) $s->sold_on,
            'paymentMethod' => $s->payment_method,
            'subtotal' => (int) $s->subtotal,
            'discount' => (int) $s->discount,
            'total' => (int) $s->total,
            'badgeDiscount' => (int) $s->badge_discount,
            'createdAt' => Jakarta::iso($s->created_at),
            'cancelledAt' => Jakarta::iso($s->cancelled_at),
            'cancelReason' => $s->cancel_reason,
            'cancelKind' => $s->cancel_kind,
            'hasVoucher' => (bool) ($s->has_voucher || $s->has_badge),
            // Potongan tanpa voucher hanya bisa berasal dari paket bundling (Cashier::record).
            'isBundle' => (int) $s->discount > 0 && ! $s->has_voucher && ! $s->has_badge,
            'codes' => $s->codes,
            // Rekap: dicatat di hari setelah tanggal jualannya (Cashier::record dengan $soldOn).
            'isRecap' => (bool) $s->is_recap,
            'recordedToday' => (string) $s->created_at >= Jakarta::todayStartUtc(),
            'items' => $items[$s->id] ?? [],
        ], $sales);
    }

    /** Cek kode voucher (JSON). Kode milik bisnis lain hanya mendapat alasan, bukan detail. */
    public function lookup(LookupVoucherRequest $request): JsonResponse
    {
        $row = AppDb::asUser($this->seller($request), fn ($db) => Cashier::lookup($db, $request->validated('code')));

        if (! $row['usable']) {
            return response()->json(['code' => $row['code'], 'usable' => false, 'reason' => $row['reason']]);
        }

        return response()->json([
            'code' => $row['code'],
            'title' => $row['title'],
            'kind' => $row['kind'],
            'discountType' => $row['discount_type'],
            'discountValue' => $row['discount_value'],
            'minPurchase' => $row['min_purchase'],
            'maxDiscount' => $row['max_discount'],
            'usable' => true,
            'reason' => null,
        ]);
    }

    public function store(RecordSaleRequest $request): RedirectResponse
    {
        $v = $request->validated();
        $items = array_map(fn ($i) => ['product_id' => $i['product_id'], 'quantity' => (int) $i['quantity']], $v['items']);
        $codes = array_values(array_filter(array_map('trim', $v['voucher_codes'] ?? [])));

        $total = AppDb::asUser($this->seller($request), function ($db) use ($items, $v, $codes) {
            $bundle = isset($v['bundle_price']) ? (int) $v['bundle_price'] : null;
            $id = Cashier::record($db, $items, $v['payment_method'], $codes, bundlePrice: $bundle, soldOn: $v['sold_on'] ?? null);

            return (int) $db->selectOne('select total from sales where id = ? and business_id = @app_biz', [$id])->total;
        });

        $recap = isset($v['sold_on']) && $v['sold_on'] !== Jakarta::today() ? ' (rekap)' : '';

        return back()->with('success', 'Tersimpan'.$recap.' · Rp'.number_format($total, 0, ',', '.'));
    }

    public function cancel(CancelSaleRequest $request, string $sale): RedirectResponse
    {
        if (! Str::isUuid($sale)) {
            throw new NotFoundHttpException;
        }
        AppDb::asUser($this->seller($request), function ($db) use ($sale, $request) {
            // Transaksi bisnis lain tidak dibedakan dari yang tidak ada (Cashier::cancel memeriksa lagi).
            if ($db->selectOne('select id from sales where id = ? and business_id = @app_biz', [$sale]) === null) {
                throw new NotFoundHttpException('Transaksi tidak ditemukan.');
            }
            Cashier::cancel($db, $sale, $request->validated('reason'), 'cancel');
        });

        return back()->with('success', 'Transaksi dibatalkan');
    }
}
