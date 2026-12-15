<?php

namespace App\Services\Rules;

use App\Exceptions\BusinessRuleException;
use App\Http\Requests\Admin\StandLayout;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Kasir (dulu fungsi lookup_voucher, record_sale, cancel_sale).
 * Semua method WAJIB dipanggil di dalam AppDb::asUser() oleh penjual.
 *
 * Aturan: harga diambil dari katalog di database (bukan dari browser);
 * maksimal 2 voucher per transaksi: 1 Voucher Drop milik stan ini + 1 voucher
 * panitia; potongan stan dihitung lebih dulu, lalu voucher panitia dari sisa.
 */
final class Cashier
{
    public const PAYMENT_METHODS = ['cash', 'qris', 'transfer'];

    /** Batas subtotal satu transaksi (kolom uang bertipe INT; jauh di atas belanja wajar di stan). */
    public const MAX_SUBTOTAL = 100_000_000;

    /**
     * Kasir hanya terbuka di hari acara untuk brand yang batch-nya berjualan hari itu
     * (Batch 1 = hari ke-1 & 2, Batch 2 = hari ke-3 & 4, Batch 3 = semua hari).
     */
    public static function openToday(ConnectionInterface $db, string $biz): bool
    {
        $day = Events::dayToday($db);
        if ($day === null) {
            return false;
        }
        $batch = (int) ($db->selectOne('select batch from businesses where id = ?', [$biz])?->batch ?? 0);

        return in_array($batch, [StandLayout::batchForDay($day), StandLayout::BATCH_BOTH], true);
    }

    /**
     * Tanggal jualan (WIB) bisnis: Batch 1 = hari ke-1 & 2, Batch 2 = hari ke-3 & 4,
     * Batch 3 (ikut keduanya) = hari ke-1 s.d. 4.
     *
     * @return list<string>
     */
    public static function sellingDays(ConnectionInterface $db, string $biz): array
    {
        $row = $db->selectOne('select b.batch, e.starts_on from businesses b join events e on e.id = 1 where b.id = ?', [$biz]);
        if (! $row) {
            return [];
        }
        $offsets = match ((int) $row->batch) {
            2 => [2, 3],
            3 => [0, 1, 2, 3],
            default => [0, 1],
        };
        $start = CarbonImmutable::parse($row->starts_on);

        return array_map(fn (int $d) => $start->addDays($d)->toDateString(), $offsets);
    }

    /**
     * Rekap: transaksi hari jualan SEBELUMNYA yang baru dicatat sekarang (mis. lupa dicatat
     * di hari ke-1, dicatat di hari ke-2). Boleh selama acara masih berlangsung, hanya untuk
     * hari jualan stan sendiri yang sudah lewat.
     */
    private static function assertRecapDay(ConnectionInterface $db, string $biz, string $soldOn): void
    {
        if (Events::dayToday($db) === null) {
            throw new BusinessRuleException('Rekap transaksi hanya bisa dicatat selama acara berlangsung.');
        }
        if ($soldOn >= Jakarta::today() || ! in_array($soldOn, self::sellingDays($db, $biz), true)) {
            throw new BusinessRuleException('Tanggal rekap harus hari jualan stanmu yang sudah lewat.');
        }
    }

    private static function assertOpenToday(ConnectionInterface $db, string $biz): void
    {
        if (Events::dayToday($db) === null) {
            throw new BusinessRuleException('Kasir hanya bisa dipakai pada hari acara.');
        }
        if (! self::openToday($db, $biz)) {
            throw new BusinessRuleException('Stan ini tidak berjualan hari ini. Kasir dibuka di hari jualan batch-mu.');
        }
    }

    /**
     * Pratinjau voucher sebelum transaksi disimpan.
     *
     * @return array{code: string, title: string, kind: string, discount_type: string, discount_value: int, min_purchase: int, max_discount: ?int, usable: bool, reason: ?string}
     */
    public static function lookup(ConnectionInterface $db, string $code): array
    {
        $biz = self::sellerBusiness('Hanya akun penjual yang bisa memeriksa voucher.');
        self::assertOpenToday($db, $biz);

        $row = $db->selectOne(
            'select c.code, c.status, v.title, v.kind, v.business_id, v.discount_type, v.discount_value,
                v.min_purchase, v.max_discount, v.is_active, v.redeem_until
             from voucher_claims c join vouchers v on v.id = c.voucher_id
             where c.code = ?',
            [strtoupper(trim($code))],
        );
        if ($row === null) {
            throw new BusinessRuleException('Kode voucher tidak ditemukan.');
        }

        // Pemilik dicek lebih dulu: kode milik brand lain tidak membocorkan statusnya
        // (sudah ditebus / nonaktif / kedaluwarsa).
        $why = null;
        if ($row->kind === 'business' && $row->business_id !== $biz) {
            $why = 'Voucher ini milik bisnis lain.';
        } elseif ($row->kind === 'badge' && ! self::acceptsBadge($db, $biz)) {
            $why = 'Bisnis ini tidak menerima voucher panitia.';
        } elseif ($row->status === 'redeemed') {
            $why = 'Voucher sudah pernah ditebus.';
        } elseif (! $row->is_active) {
            $why = 'Voucher sudah dinonaktifkan.';
        } elseif (Jakarta::nowUtc() > $row->redeem_until) {
            $why = 'Voucher sudah kedaluwarsa.';
        }

        return [
            'code' => $row->code,
            'title' => $row->title,
            'kind' => $row->kind,
            'discount_type' => $row->discount_type,
            'discount_value' => (int) $row->discount_value,
            'min_purchase' => (int) $row->min_purchase,
            'max_discount' => $row->max_discount === null ? null : (int) $row->max_discount,
            'usable' => $why === null,
            'reason' => $why,
        ];
    }

    /**
     * Catat transaksi dan tebus voucher (bila ada) dalam transaksi yang sama.
     *
     * @param  list<array{product_id: string, quantity: int|string}>  $items
     * @param  list<?string>  $voucherCodes  0–2 kode
     * @param  ?int  $bundlePrice  Paket bundling: harga total yang ditetapkan penjual untuk isi keranjang
     *                             (min. 2 barang, lebih murah dari harga katalog, tanpa voucher).
     *                             Selisihnya dicatat sebagai potongan.
     * @param  ?string  $soldOn  Tanggal jualan (Y-m-d). Null/hari ini = transaksi biasa. Tanggal hari
     *                           jualan sebelumnya = rekap (lihat assertRecapDay).
     * @return string id transaksi
     */
    public static function record(
        ConnectionInterface $db,
        array $items,
        string $paymentMethod,
        array $voucherCodes = [],
        ?string $recorderName = null,
        ?string $note = null,
        ?int $bundlePrice = null,
        ?string $soldOn = null,
    ): string {
        $uid = AppDb::userId();
        $biz = self::sellerBusiness('Hanya akun penjual yang bisa mencatat penjualan.');
        $today = Jakarta::today();
        $soldOn ??= $today;
        if ($soldOn === $today) {
            self::assertOpenToday($db, $biz);
        } else {
            self::assertRecapDay($db, $biz, $soldOn);
        }

        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw new BusinessRuleException('Metode pembayaran tidak dikenal.');
        }
        if ($items === []) {
            throw new BusinessRuleException('Keranjang masih kosong.');
        }
        if (count($items) > 50) {
            throw new BusinessRuleException('Terlalu banyak item dalam satu transaksi.');
        }

        $lines = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $qty = filter_var($item['quantity'] ?? null, FILTER_VALIDATE_INT);
            if ($qty === false || $qty < 1 || $qty > 999) {
                throw new BusinessRuleException('Jumlah item tidak valid.');
            }
            $product = Str::isUuid((string) ($item['product_id'] ?? '')) ? $db->selectOne(
                'select id, name, price from products where id = ? and business_id = ? and demo_url is null',
                [$item['product_id'], $biz],
            ) : null;
            if ($product === null) {
                throw new BusinessRuleException('Produk tidak ada di katalog bisnis ini.');
            }
            $subtotal += (int) $product->price * $qty;
            $lines[] = [$product, $qty];
        }
        if ($subtotal > self::MAX_SUBTOTAL) {
            throw new BusinessRuleException('Total transaksi terlalu besar. Periksa jumlah item, atau pisah jadi beberapa transaksi.');
        }

        $codes = array_values(array_filter(
            array_map(fn ($c) => strtoupper(trim((string) $c)), $voucherCodes),
            fn ($c) => $c !== '',
        ));
        if (count($codes) > 2) {
            throw new BusinessRuleException('Maksimal 2 voucher per transaksi.');
        }
        if (count($codes) === 2 && $codes[0] === $codes[1]) {
            throw new BusinessRuleException('Kode voucher yang sama dimasukkan dua kali.');
        }
        if ($bundlePrice !== null) {
            if ($codes !== []) {
                throw new BusinessRuleException('Paket bundling tidak bisa digabung dengan voucher.');
            }
            if (array_sum(array_map(fn ($l) => $l[1], $lines)) < 2) {
                throw new BusinessRuleException('Paket bundling minimal berisi 2 barang.');
            }
            if ($bundlePrice < 1 || $bundlePrice >= $subtotal) {
                throw new BusinessRuleException('Harga paket harus lebih murah dari harga normal (Rp'.number_format($subtotal, 0, ',', '.').').');
            }
        }

        $bizClaim = $bizVoucher = $badgeClaim = $badgeVoucher = null;
        foreach ($codes as $code) {
            $c = $db->selectOne('select id, voucher_id, status from voucher_claims where code = ? for update', [$code]);
            if ($c === null) {
                throw new BusinessRuleException('Kode voucher tidak ditemukan.');
            }
            $v = $db->selectOne(
                'select id, kind, business_id, discount_type, discount_value, min_purchase, max_discount, is_active, redeem_until
                 from vouchers where id = ?',
                [$c->voucher_id],
            );
            // Kode Voucher Drop hanya bisa dipakai di stan pemiliknya; dicek sebelum status lain.
            if ($v->kind === 'business' && $v->business_id !== $biz) {
                throw new BusinessRuleException('Voucher ini milik bisnis lain.');
            }
            if ($c->status === 'redeemed') {
                throw new BusinessRuleException('Voucher sudah pernah ditebus.');
            }
            if (! $v->is_active) {
                throw new BusinessRuleException('Voucher sudah dinonaktifkan.');
            }
            if (Jakarta::nowUtc() > $v->redeem_until) {
                throw new BusinessRuleException('Voucher sudah kedaluwarsa.');
            }
            if ($v->kind === 'business') {
                if ($bizClaim !== null) {
                    throw new BusinessRuleException('Satu transaksi hanya bisa memakai 1 voucher dari stan ini. Pisahkan jadi 2 transaksi.');
                }
                [$bizClaim, $bizVoucher] = [$c->id, $v];
            } else {
                if (! self::acceptsBadge($db, $biz)) {
                    throw new BusinessRuleException('Bisnis ini tidak menerima voucher panitia.');
                }
                if ($badgeClaim !== null) {
                    throw new BusinessRuleException('Satu transaksi hanya bisa memakai 1 voucher panitia.');
                }
                [$badgeClaim, $badgeVoucher] = [$c->id, $v];
            }
            if ($subtotal < (int) $v->min_purchase) {
                throw new BusinessRuleException("Minimal belanja Rp{$v->min_purchase} untuk voucher ini.");
            }
        }

        $discBiz = 0;
        if ($bizVoucher !== null) {
            $discBiz = match ($bizVoucher->discount_type) {
                'percent' => min(
                    intdiv($subtotal * (int) $bizVoucher->discount_value, 100),
                    $bizVoucher->max_discount === null ? $subtotal : (int) $bizVoucher->max_discount,
                ),
                'amount' => min((int) $bizVoucher->discount_value, $subtotal),
                default => 0,
            };
        }
        $discBadge = $badgeVoucher === null ? 0 : min((int) $badgeVoucher->discount_value, $subtotal - $discBiz);
        // Paket bundling (tanpa voucher): potongan = harga katalog - harga paket dari penjual.
        $discBundle = $bundlePrice === null ? 0 : $subtotal - $bundlePrice;

        $saleId = (string) Str::uuid();
        $now = Jakarta::nowUtc();
        $db->insert(
            'insert into sales (id, business_id, recorded_by, recorder_name, payment_method, subtotal, discount,
                voucher_claim_id, badge_claim_id, badge_discount, note, sold_on, created_at)
             values (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $saleId, $biz, $uid, self::blankToNull($recorderName), $paymentMethod, $subtotal, $discBiz + $discBadge + $discBundle,
                $bizClaim, $badgeClaim, $discBadge, self::blankToNull($note), $soldOn, $now,
            ],
        );
        foreach ($lines as [$product, $qty]) {
            $db->insert(
                'insert into sale_items (sale_id, product_id, product_name, unit_price, quantity) values (?, ?, ?, ?, ?)',
                [$saleId, $product->id, $product->name, (int) $product->price, $qty],
            );
        }
        foreach (array_filter([$bizClaim, $badgeClaim]) as $claimId) {
            $db->update(
                "update voucher_claims set status = 'redeemed', redeemed_at = ?, redeemed_business_id = ? where id = ?",
                [$now, $biz, $claimId],
            );
        }
        $db->insert(
            "insert into sale_events (sale_id, action, actor_id, detail) values (?, 'create', ?, ?)",
            [$saleId, $uid, json_encode([
                'items' => array_map(fn ($l) => ['product_id' => $l[0]->id, 'quantity' => $l[1]], $lines),
                'subtotal' => $subtotal,
                'discount' => $discBiz + $discBadge + $discBundle,
                'payment_method' => $paymentMethod,
                'voucher_codes' => $codes,
                'bundle_price' => $bundlePrice,
                'recap' => $soldOn !== $today,
            ])],
        );

        return $saleId;
    }

    /**
     * Batalkan transaksi (mis. salah input). Tidak dihapus, hanya ditandai batal
     * dan dicatat di sale_events. Voucher yang terpakai kembali ke "diklaim".
     * Boleh oleh pemilik bisnis atau admin.
     */
    public static function cancel(ConnectionInterface $db, string $saleId, ?string $reason, string $kind = 'cancel'): void
    {
        $uid = AppDb::userId();
        $sale = Str::isUuid($saleId) ? $db->selectOne(
            'select id, business_id, cancelled_at, voucher_claim_id, badge_claim_id, sold_on, created_at from sales where id = ? for update',
            [$saleId],
        ) : null;
        if ($sale === null) {
            throw new BusinessRuleException('Transaksi tidak ditemukan.');
        }
        $isOwner = AppDb::businessId() !== null && $sale->business_id === AppDb::businessId();
        if ($uid === null || (! $isOwner && ! AppDb::isAdmin())) {
            throw new BusinessRuleException('Tidak berhak membatalkan transaksi ini.');
        }
        if ($sale->cancelled_at !== null) {
            throw new BusinessRuleException('Transaksi sudah dibatalkan.');
        }
        // Penjual hanya membatalkan transaksi hari ini, termasuk rekap yang DICATAT hari ini;
        // riwayat hari lain dikunci (admin boleh).
        $recordedToday = $sale->created_at >= Jakarta::todayStartUtc();
        if (! AppDb::isAdmin() && $sale->sold_on !== Jakarta::today() && ! $recordedToday) {
            throw new BusinessRuleException('Transaksi hari lain tidak bisa dibatalkan.');
        }
        if (! in_array($kind, ['cancel', 'edit'], true)) {
            throw new BusinessRuleException('Jenis pembatalan tidak dikenal.');
        }
        $reason = trim((string) $reason);
        if (mb_strlen($reason) < 3) {
            throw new BusinessRuleException('Tulis alasannya.');
        }

        $db->update(
            'update sales set cancelled_at = ?, cancelled_by = ?, cancel_reason = ?, cancel_kind = ? where id = ?',
            [Jakarta::nowUtc(), $uid, $reason, $kind, $sale->id],
        );
        foreach (array_filter([$sale->voucher_claim_id, $sale->badge_claim_id]) as $claimId) {
            $db->update(
                "update voucher_claims set status = 'claimed', redeemed_at = null, redeemed_business_id = null where id = ?",
                [$claimId],
            );
        }
        $db->insert(
            'insert into sale_events (sale_id, action, actor_id, detail) values (?, ?, ?, ?)',
            [$sale->id, $kind, $uid, json_encode(['reason' => $reason])],
        );
    }

    private static function sellerBusiness(string $message): string
    {
        $biz = AppDb::businessId();
        if ($biz === null || AppDb::userId() === null) {
            throw new BusinessRuleException($message);
        }

        return $biz;
    }

    private static function acceptsBadge(ConnectionInterface $db, string $biz): bool
    {
        return (bool) $db->selectOne('select accepts_badge_vouchers from businesses where id = ?', [$biz])?->accepts_badge_vouchers;
    }

    private static function blankToNull(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
