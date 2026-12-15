<?php

namespace App\Http\Controllers\Visitor;

use App\Models\User;
use App\Services\Rules\Businesses;
use App\Services\Rules\Stats;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/**
 * Bacaan data bersama untuk halaman pengunjung.
 *
 * Setiap fungsi publik membuka transaksi AppDb sendiri (JANGAN memanggilnya dari
 * dalam callback AppDb lain: transaksi bersarang mengembalikan peran database
 * di akhir, dan Cache tidak boleh diakses saat peran sedang diganti).
 *
 * MySQL tidak punya RLS: setiap query di sini menyaring sendiri. Halaman publik
 * SELALU memakai syarat publik yang ketat (`b.is_hidden = 0`, `po.hidden_at is null`,
 * `v.is_active = 1`), juga untuk penjual/staf yang sedang login, supaya halaman
 * pengunjung tampil sama untuk semua orang. Baris milik pengguna (upvote,
 * wishlist, suara polling, klaim voucher, check-in) dibatasi `user_id = @app_uid`.
 * Kolom dipilih eksplisit; tidak ada token QR, kode voucher orang lain, atau
 * identitas pengunjung lain yang dikirim ke browser.
 */
final class VisitorData
{
    /** Papan populer & label populer: 10 teratas. */
    public const POPULAR_TOP = 10;

    /** Target stamp Passport per hari. */
    public const PASSPORT_TARGET = 10;

    /** Lama cache agregat publik (ranking, label populer), detik. */
    public const CACHE_SECONDS = 30;

    /**
     * Status stan untuk pengunjung. Di hari acara, brand yang batch-nya tidak berjualan hari ini
     * berstatus 'closed' (Tidak buka hari ini), apa pun status yang dipilih penjualnya.
     * Batch 1 = hari ke-1 & 2, Batch 2 = hari ke-3 dst., Batch 3 = semua hari (StandLayout::batchForDay).
     */
    private const STAND_STATUS_TODAY = "case when b.batch <> 3 and exists (select 1 from events e where e.id = 1
            and @app_today between e.starts_on and e.ends_on
            and b.batch <> if(datediff(@app_today, e.starts_on) >= 2, 2, 1))
        then 'closed' else ".Businesses::STATUS_TODAY_SQL.' end';

    private const BUSINESS_COLUMNS = 'b.id, b.slug, b.name, b.category_id, b.tagline, b.description,
        b.instagram, b.whatsapp, b.logo_path, b.banner_path, b.stand_code, b.batch, b.zone,
        '.self::STAND_STATUS_TODAY.' as stand_status, b.stand_status_updated_at';

    /**
     * @return array{name: string, startsOn: string, endsOn: string, opensAt: string, closesAt: string, day: ?int, length: int, today: string}
     */
    public static function event(): array
    {
        $row = AppDb::asUser(null, fn (ConnectionInterface $db) => $db->selectOne("select e.name, e.starts_on, e.ends_on,
            time_format(e.opens_at, '%H:%i') as opens_at, time_format(e.closes_at, '%H:%i') as closes_at
            from events e where e.id = 1"));
        $row->today = Jakarta::today();

        $start = CarbonImmutable::parse($row->starts_on);
        $end = CarbonImmutable::parse($row->ends_on);
        $today = CarbonImmutable::parse($row->today);
        $live = $today->betweenIncluded($start, $end);

        return [
            'name' => $row->name,
            'startsOn' => $row->starts_on,
            'endsOn' => $row->ends_on,
            'opensAt' => $row->opens_at,
            'closesAt' => $row->closes_at,
            'day' => $live ? (int) $start->diffInDays($today) + 1 : null,
            'length' => (int) $start->diffInDays($end) + 1,
            'today' => $row->today,
        ];
    }

    /**
     * @return list<array{id: int, slug: string, name: string, color: string}>
     */
    public static function categories(): array
    {
        $rows = AppDb::asUser(null, fn (ConnectionInterface $db) => $db->select('select id, slug, name, color from categories order by sort_order, id'));

        return array_map(fn ($c) => [
            'id' => (int) $c->id,
            'slug' => $c->slug,
            'name' => $c->name,
            'color' => $c->color,
        ], $rows);
    }

    /**
     * Hapus cache papan upvote (label populer + Popular Today semua kategori) setelah
     * upvote berubah, supaya angka di papan langsung sama dengan tombol yang baru diklik.
     */
    public static function forgetPopular(): void
    {
        Cache::forget('visitor.popularity');
        Cache::forget('visitor.popular_today.all');
        foreach (self::categories() as $category) {
            Cache::forget('visitor.popular_today.'.$category['id']);
        }
    }

    /** Dipanggil setelah check-in baru, supaya Stand Populer langsung ikut berubah. */
    public static function forgetCrowded(): void
    {
        Cache::forget('visitor.crowded_today');
    }

    public static function imageUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** Kolom DATETIME (UTC) ke ISO 8601 untuk browser. */
    public static function iso(?string $timestamp): ?string
    {
        return Jakarta::iso($timestamp);
    }

    /**
     * Potongan `kolom in (?, ?, ...)` untuk daftar UUID. Nilai yang bukan UUID
     * dibuang; daftar kosong menghasilkan syarat yang selalu salah.
     *
     * @param  string  $column  nama kolom tetap di kode (bukan input pengguna)
     * @param  list<string>  $ids
     * @return array{0: string, 1: list<string>}
     */
    public static function inIds(string $column, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, fn ($id) => self::isUuid($id))));
        if ($ids === []) {
            return ['1 = 0', []];
        }

        return [$column.' in ('.implode(', ', array_fill(0, count($ids), '?')).')', $ids];
    }

    /**
     * Bisnis yang tampil ke publik (tidak disembunyikan panitia). Sengaja lebih
     * ketat dari Visibility::businesses(): pemilik/staf pun tidak melihat bisnis
     * tersembunyi di halaman publik.
     *
     * @param  string  $where  kondisi tambahan dengan alias `b`
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    public static function businesses(?User $user, string $where = 'true', array $bindings = []): array
    {
        $rows = AppDb::asUser($user, fn (ConnectionInterface $db) => $db->select('select '.self::BUSINESS_COLUMNS.' from businesses b
            where b.is_hidden = 0 and ('.$where.') order by b.stand_code is null, length(b.stand_code), b.stand_code, b.name', $bindings));

        return array_map(self::business(...), $rows);
    }

    /**
     * Bentuk sama dengan tipe `Business` di resources/js/lib/types.ts.
     *
     * @return array<string, mixed>
     */
    public static function business(object $b): array
    {
        return [
            'id' => $b->id,
            'slug' => $b->slug,
            'name' => $b->name,
            'categoryId' => (int) $b->category_id,
            'tagline' => $b->tagline ?? '',
            'description' => $b->description ?? '',
            'instagram' => $b->instagram,
            'whatsapp' => $b->whatsapp,
            'logoUrl' => self::imageUrl($b->logo_path),
            'bannerUrl' => self::imageUrl($b->banner_path),
            'standCode' => $b->stand_code ?? '',
            'batch' => (int) ($b->batch ?? 1),
            'zone' => $b->zone ?? '',
            'standStatus' => $b->stand_status,
            'standStatusUpdatedAt' => self::iso($b->stand_status_updated_at),
            'isHidden' => false,
        ];
    }

    /**
     * Kartu produk siap tampil: produk + bisnis + kategori + jumlah upvote +
     * label populer + status milik pengguna (upvote/wishlist).
     *
     * @param  string  $where  kondisi tambahan dengan alias `p` (produk), `b` (bisnis)
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    public static function products(
        ?User $user,
        string $where = 'true',
        array $bindings = [],
        string $orderBy = 'b.stand_code, p.sort_order, p.name',
        int $limit = 500,
        int $offset = 0,
    ): array {
        $popular = self::popularity();

        return AppDb::asUser($user, fn (ConnectionInterface $db) => self::productRows($db, $user, $where, $bindings, $orderBy, $limit, $popular, $offset));
    }

    /**
     * Jumlah produk publik yang cocok dengan syarat yang sama seperti products() (untuk pagination).
     *
     * @param  string  $where  kondisi tambahan dengan alias `p` (produk), `b` (bisnis), `c` (kategori)
     * @param  array<int, mixed>  $bindings
     */
    public static function countProducts(?User $user, string $where = 'true', array $bindings = []): int
    {
        return AppDb::asUser($user, fn (ConnectionInterface $db) => (int) $db->selectOne('select count(*) as n
            from products p
            join businesses b on b.id = p.business_id
            join categories c on c.id = b.category_id
            where b.is_hidden = 0 and ('.$where.')', $bindings)->n);
    }

    /**
     * @param  array<int, mixed>  $bindings
     * @param  array<string, array{label: string, rank: int}>  $popular
     * @return list<array<string, mixed>>
     */
    private static function productRows(ConnectionInterface $db, ?User $user, string $where, array $bindings, string $orderBy, int $limit, array $popular, int $offset = 0): array
    {
        $rows = $db->select('select p.id, p.business_id, p.name, p.description, p.price, p.is_available, p.image_path, p.demo_url,
                b.slug as b_slug, b.name as b_name, b.stand_code as b_stand_code, b.batch as b_batch, '.self::STAND_STATUS_TODAY.' as b_stand_status, b.logo_path as b_logo_path,
                c.id as c_id, c.slug as c_slug, c.name as c_name, c.color as c_color
            from products p
            join businesses b on b.id = p.business_id
            join categories c on c.id = b.category_id
            where b.is_hidden = 0 and ('.$where.')
            order by '.$orderBy.', p.id limit '.max(1, $limit).' offset '.max(0, $offset), $bindings);

        $ids = array_map(fn ($r) => $r->id, $rows);
        // Pengunjung hanya melihat upvote hari ini; total sepanjang acara hanya untuk penjual.
        $counts = Stats::productUpvoteCountsToday($db, $ids);
        [$upvoted, $wished] = self::mine($db, $user, $ids);

        return array_map(fn ($r) => [
            'id' => $r->id,
            'businessId' => $r->business_id,
            'name' => $r->name,
            'description' => $r->description ?? '',
            'price' => (int) $r->price,
            'isAvailable' => (bool) $r->is_available,
            'imageUrl' => self::imageUrl($r->image_path),
            'demoUrl' => $r->demo_url,
            'business' => [
                'slug' => $r->b_slug,
                'name' => $r->b_name,
                'standCode' => $r->b_stand_code ?? '',
                'batch' => (int) ($r->b_batch ?? 1),
                'standStatus' => $r->b_stand_status,
                'logoUrl' => self::imageUrl($r->b_logo_path),
            ],
            'category' => ['id' => (int) $r->c_id, 'slug' => $r->c_slug, 'name' => $r->c_name, 'color' => $r->c_color],
            'upvotes' => $counts[$r->id] ?? 0,
            'upvoted' => isset($upvoted[$r->id]),
            'wished' => isset($wished[$r->id]),
            'popular' => $popular[$r->id] ?? null,
        ], $rows);
    }

    /**
     * Produk yang sudah di-upvote / disimpan pengguna ini (hanya baris
     * `user_id = @app_uid`).
     *
     * @param  list<string>  $ids
     * @return array{0: array<string, true>, 1: array<string, true>}
     */
    private static function mine(ConnectionInterface $db, ?User $user, array $ids): array
    {
        if ($user === null || $ids === []) {
            return [[], []];
        }
        [$in, $param] = self::inIds('product_id', $ids);
        // Tombol upvote aktif = sudah upvote HARI INI (upvote berlaku per hari).
        $up = $db->select('select distinct product_id from upvotes where user_id = @app_uid and upvote_on = @app_today and '.$in, $param);
        $wish = $db->select('select product_id from wishlist_items where user_id = @app_uid and '.$in, $param);

        return [
            collect($up)->mapWithKeys(fn ($r) => [$r->product_id => true])->all(),
            collect($wish)->mapWithKeys(fn ($r) => [$r->product_id => true])->all(),
        ];
    }

    /**
     * Label "Terpopuler #N": 10 besar upvote HARI INI (berganti setiap hari, sama dengan
     * papan Popular Today). Total sepanjang acara tidak ditampilkan ke pengunjung.
     * Agregat publik yang sama untuk semua orang, jadi di-cache singkat.
     *
     * @return array<string, array{label: string, rank: int}>
     */
    public static function popularity(): array
    {
        return Cache::remember('visitor.popularity', self::CACHE_SECONDS, function () {
            $labels = [];
            // Dipanggil DI LUAR AppDb: popularToday() memakai Cache.
            foreach (self::popularToday(null) as $i => $r) {
                $labels[$r['productId']] = ['label' => 'Terpopuler', 'rank' => $i + 1];
            }

            return $labels;
        });
    }

    /**
     * Id produk berlabel "Terpopuler" urut peringkat (#1, #2, ...).
     *
     * @return list<string>
     */
    public static function popularOrder(int $limit = self::POPULAR_TOP): array
    {
        return array_slice(array_keys(self::popularity()), 0, $limit);
    }

    /**
     * Papan Popular Today (id produk + jumlah upvote hari ini), di-cache.
     *
     * @return list<array{productId: string, votes: int}>
     */
    public static function popularToday(?int $categoryId): array
    {
        return Cache::remember('visitor.popular_today.'.($categoryId ?? 'all'), self::CACHE_SECONDS, function () use ($categoryId) {
            return AppDb::asUser(null, fn (ConnectionInterface $db) => array_map(
                fn ($r) => ['productId' => $r->product_id, 'votes' => (int) $r->upvotes],
                Stats::popularToday($db, $categoryId, self::POPULAR_TOP),
            ));
        });
    }

    /**
     * Papan Stand Populer (id bisnis + jumlah check-in unik hari ini), di-cache.
     *
     * @return list<array{businessId: string, checkins: int}>
     */
    public static function crowdedToday(): array
    {
        return Cache::remember('visitor.crowded_today', self::CACHE_SECONDS, function () {
            return AppDb::asUser(null, fn (ConnectionInterface $db) => array_map(
                fn ($r) => ['businessId' => $r->business_id, 'checkins' => (int) $r->checkins],
                Stats::crowdedToday($db, 100),
            ));
        });
    }

    /**
     * Postingan untuk feed. Postingan yang disembunyikan panitia, atau dari
     * bisnis tersembunyi, tidak ikut (juga untuk pemiliknya sendiri).
     *
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    public static function posts(?User $user, string $where = 'true', array $bindings = [], int $limit = 30): array
    {
        return AppDb::asUser($user, fn (ConnectionInterface $db) => self::postRows($db, $user, $where, $bindings, $limit));
    }

    /**
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private static function postRows(ConnectionInterface $db, ?User $user, string $where, array $bindings, int $limit): array
    {
        $rows = $db->select('select po.id as post_id, po.caption, po.image_path as post_image_path, po.product_id, po.poll_question, po.created_at as posted_at,
                c.slug as c_slug, c.name as c_name, c.color as c_color, '.self::BUSINESS_COLUMNS.'
            from posts po
            join businesses b on b.id = po.business_id
            left join categories c on c.id = b.category_id
            where po.hidden_at is null and po.deleted_at is null and b.is_hidden = 0 and ('.$where.')
            order by po.created_at desc limit '.max(1, $limit), $bindings);

        $postIds = array_map(fn ($r) => $r->post_id, $rows);
        $options = [];
        $votes = [];
        $mine = [];
        if ($postIds !== []) {
            [$in, $param] = self::inIds('post_id', $postIds);
            foreach ($db->select('select id, post_id, label from poll_options where '.$in.' order by position, id', $param) as $o) {
                $options[$o->post_id][] = ['id' => $o->id, 'label' => $o->label];
            }
            foreach (array_keys($options) as $postId) {
                foreach (Stats::pollResults($db, $postId) as $v) {
                    $votes[$v->option_id] = (int) $v->votes;
                }
            }
            if ($user !== null) {
                foreach ($db->select('select post_id, option_id from poll_votes where user_id = @app_uid and '.$in, $param) as $v) {
                    $mine[$v->post_id] = $v->option_id;
                }
            }
        }

        return array_map(function ($r) use ($options, $votes, $mine) {
            $pollOptions = array_map(fn ($o) => [...$o, 'votes' => $votes[$o['id']] ?? 0], $options[$r->post_id] ?? []);

            return [
                'id' => $r->post_id,
                'caption' => $r->caption,
                'imageUrl' => self::imageUrl($r->post_image_path),
                'productId' => $r->product_id,
                'createdAt' => self::iso($r->posted_at),
                'business' => self::business($r),
                'category' => ['id' => (int) $r->category_id, 'slug' => $r->c_slug ?? '', 'name' => $r->c_name ?? '', 'color' => $r->c_color ?? 'teal'],
                'poll' => $r->poll_question && $pollOptions !== [] ? [
                    'question' => $r->poll_question,
                    'options' => $pollOptions,
                    'total' => array_sum(array_column($pollOptions, 'votes')),
                    'mine' => $mine[$r->post_id] ?? null,
                ] : null,
            ];
        }, $rows);
    }

    /**
     * Voucher Drop (milik bisnis) yang aktif, plus klaim pengguna ini sendiri.
     * Kode voucher yang dikirim hanya milik pengguna yang login
     * (`user_id = @app_uid`). Voucher yang kuotanya habis
     * disembunyikan, kecuali sudah diklaim pengguna ini.
     *
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    public static function vouchers(?User $user, string $where = 'true', array $bindings = [], bool $onlyMine = false): array
    {
        return AppDb::asUser($user, fn (ConnectionInterface $db) => self::voucherRows($db, $user, $where, $bindings, $onlyMine));
    }

    /**
     * @param  array<int, mixed>  $bindings
     * @return list<array<string, mixed>>
     */
    private static function voucherRows(ConnectionInterface $db, ?User $user, string $where, array $bindings, bool $onlyMine): array
    {
        $rows = $db->select("select v.id, v.business_id, v.title, v.terms, v.discount_type, v.discount_value, v.min_purchase,
                v.max_discount, v.quota, v.claimed_count, v.claim_starts_at, v.claim_ends_at, v.redeem_until,
                b.slug as b_slug, b.name as b_name, b.stand_code as b_stand_code, b.logo_path as b_logo_path, c.color as c_color
            from vouchers v
            join businesses b on b.id = v.business_id
            left join categories c on c.id = b.category_id
            where v.kind = 'business' and v.is_active = 1 and b.is_hidden = 0 and (".$where.')
            order by v.claim_ends_at, v.created_at', $bindings);

        $claims = [];
        if ($user !== null && $rows !== []) {
            [$in, $param] = self::inIds('voucher_id', array_map(fn ($r) => $r->id, $rows));
            $claimRows = $db->select('select voucher_id, code, status from voucher_claims
                where user_id = @app_uid and '.$in, $param);
            foreach ($claimRows as $c) {
                $claims[$c->voucher_id] = ['code' => $c->code, 'status' => $c->status];
            }
        }

        $now = CarbonImmutable::now('UTC');
        $result = [];
        foreach ($rows as $v) {
            $mine = $claims[$v->id] ?? null;
            $soldOut = (int) $v->claimed_count >= (int) $v->quota;
            // Hanya voucher yang bisa diklaim sekarang yang ditampilkan. Yang belum buka, kuotanya
            // habis, atau masa klaimnya lewat disembunyikan, kecuali sudah diklaim pengguna ini
            // (masih perlu kodenya untuk ditebus di stan).
            $claimEnded = CarbonImmutable::parse($v->claim_ends_at, 'UTC')->lte($now);
            $notStarted = $now->lt(CarbonImmutable::parse($v->claim_starts_at, 'UTC'));
            if ($onlyMine ? $mine === null : (($soldOut || $claimEnded || $notStarted) && $mine === null)) {
                continue;
            }
            $result[] = [
                'id' => $v->id,
                'kind' => 'business',
                'businessId' => $v->business_id,
                'title' => $v->title,
                'terms' => $v->terms ?? '',
                'discountType' => $v->discount_type,
                'discountValue' => (int) $v->discount_value,
                'minPurchase' => (int) $v->min_purchase,
                'maxDiscount' => $v->max_discount === null ? null : (int) $v->max_discount,
                'quota' => (int) $v->quota,
                'claimedCount' => (int) $v->claimed_count,
                'claimStartsAt' => self::iso($v->claim_starts_at),
                'claimEndsAt' => self::iso($v->claim_ends_at),
                'redeemUntil' => self::iso($v->redeem_until),
                'isActive' => true,
                'business' => ['slug' => $v->b_slug, 'name' => $v->b_name, 'standCode' => $v->b_stand_code ?? '', 'color' => $v->c_color ?? 'teal', 'logoUrl' => self::imageUrl($v->b_logo_path)],
                'mine' => $mine,
                'notStarted' => $notStarted,
                'ended' => $now->gt(CarbonImmutable::parse($v->claim_ends_at, 'UTC')),
                'soldOut' => $soldOut,
            ];
        }

        return $result;
    }

    /**
     * Stamp Passport hari ini milik pengguna sendiri (`user_id = @app_uid`).
     *
     * @return array{target: int, stamps: list<array{standCode: string, name: string, color: string, logoUrl: ?string}>}
     */
    public static function passport(?User $user): array
    {
        $stamps = [];
        if ($user !== null) {
            $rows = AppDb::asUser($user, fn (ConnectionInterface $db) => $db->select('select b.stand_code, b.name, b.logo_path, c.color
                from checkins ch
                join businesses b on b.id = ch.business_id
                left join categories c on c.id = b.category_id
                where ch.user_id = @app_uid and ch.checkin_on = @app_today and ch.voided_at is null and b.is_hidden = 0
                order by ch.created_at'));
            $stamps = array_map(fn ($r) => ['standCode' => $r->stand_code ?? '', 'name' => $r->name, 'color' => $r->color ?? 'teal', 'logoUrl' => self::imageUrl($r->logo_path)], $rows);
        }

        return ['target' => self::PASSPORT_TARGET, 'stamps' => $stamps];
    }

    /** Jumlah voucher di carousel Beranda & Jelajahi. */
    public const VOUCHER_PREVIEW = 6;

    /**
     * Cuplikan Voucher Drop untuk carousel: yang masih bisa diklaim didahulukan,
     * lalu yang sudah diklaim pengguna. Data sama dengan daftar di Aktivitas.
     *
     * @param  list<array<string, mixed>>|null  $vouchers  hasil vouchers() bila sudah dibaca
     * @return list<array<string, mixed>>
     */
    public static function voucherPreview(?User $user, ?array $vouchers = null): array
    {
        $vouchers ??= self::vouchers($user);
        $open = fn (array $v): bool => $v['mine'] === null && ! $v['soldOut'] && ! $v['notStarted'] && ! $v['ended'];
        usort($vouchers, fn (array $a, array $b) => (int) $open($b) <=> (int) $open($a));

        return array_slice($vouchers, 0, self::VOUCHER_PREVIEW);
    }

    /**
     * Expo Wrapped: rute stamp Passport HARI INI milik pengguna sendiri (`user_id = @app_uid`,
     * `checkin_on = @app_today`), jadi angkanya selalu sama dengan Passport.
     * Stan dihitung sekali (check-in pertamanya), diurutkan menurut waktu, maksimal
     * PASSPORT_TARGET stan pertama. Progres selalu tampil; selfie & simpan gambar
     * terbuka setelah PASSPORT_TARGET stan berbeda.
     *
     * @return array{target: int, count: int, unlocked: bool, day: ?int, vouchers: int, upvotes: int,
     *     stands: list<array{standCode: string, name: string, color: string, logoUrl: ?string, voucher: bool}>}
     */
    public static function wrapped(User $user): array
    {
        return AppDb::asUser($user, function (ConnectionInterface $db) {
            $visible = 'from checkins ch join businesses b on b.id = ch.business_id
                where ch.user_id = @app_uid and ch.checkin_on = @app_today and ch.voided_at is null and b.is_hidden = 0';
            $count = (int) $db->selectOne('select count(distinct ch.business_id) as n '.$visible)->n;
            $vouchers = (int) $db->selectOne('select count(*) as n from voucher_claims where user_id = @app_uid')->n;
            $upvotes = (int) $db->selectOne('select count(*) as n from upvotes where user_id = @app_uid')->n;
            $unlocked = $count >= self::PASSPORT_TARGET;

            $stands = [];
            $day = null;
            if ($count > 0) {
                $rows = $db->select('select b.id, b.stand_code, b.name, b.logo_path, c.color,
                        min(ch.created_at) as first_at, min(ch.checkin_on) as first_on
                    from checkins ch join businesses b on b.id = ch.business_id
                    left join categories c on c.id = b.category_id
                    where ch.user_id = @app_uid and ch.checkin_on = @app_today and ch.voided_at is null and b.is_hidden = 0
                    group by b.id, b.stand_code, b.name, b.logo_path, c.color
                    order by first_at, b.stand_code
                    limit '.self::PASSPORT_TARGET);
                $claimed = array_flip(array_map(fn ($r) => $r->business_id, $db->select('select distinct v.business_id
                    from voucher_claims vc join vouchers v on v.id = vc.voucher_id where vc.user_id = @app_uid')));
                $stands = array_map(fn ($r) => [
                    'standCode' => $r->stand_code ?? '',
                    'name' => $r->name,
                    'color' => $r->color ?? 'teal',
                    'logoUrl' => self::imageUrl($r->logo_path),
                    'voucher' => isset($claimed[$r->id]),
                ], $rows);

                // Hari ke-berapa acara (hari Passport ini).
                $start = $db->selectOne('select starts_on from events where id = 1')?->starts_on;
                $last = end($rows)->first_on ?? null;
                if ($unlocked && $start !== null && $last !== null) {
                    $day = (int) CarbonImmutable::parse($start)->diffInDays(CarbonImmutable::parse($last)) + 1;
                }
            }

            return [
                'target' => self::PASSPORT_TARGET,
                'count' => $count,
                'unlocked' => $unlocked,
                'day' => $day,
                'vouchers' => $vouchers,
                'upvotes' => $upvotes,
                'stands' => $stands,
            ];
        });
    }

    public static function isUuid(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
