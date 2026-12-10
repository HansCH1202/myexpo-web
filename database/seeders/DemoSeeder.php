<?php

namespace Database\Seeders;

use App\Http\Requests\Admin\StandLayout;
use App\Services\Accounts;
use App\Services\Rules\Businesses;
use App\Support\AppDb;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data contoh untuk laptop dan tes (diambil dari src/lib/mock/seed.ts versi Next.js).
 * DITOLAK di production. Data asli acara dimasukkan lewat halaman admin/impor.
 *
 * Semua akun contoh memakai password dari DEMO_PASSWORD (default di bawah,
 * hanya untuk lokal).
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'rahasia-lokal-123';

    /** [stand, nama, prodi, kategori, tagline, deskripsi, instagram, whatsapp, batch] (kode stan denah 38 tenda) */
    private const BUSINESSES = [
        'kopisenja' => ['T2', 'Kopi Senja FEB', 'Manajemen', 5, 'Kopi susu gula aren racikan mahasiswa', 'Espresso robusta Temanggung, susu segar, dan gula aren cair. Dibuat per cup langsung di stan.', 'kopisenja.feb', '6281234567890', 1],
        'dimsum' => ['G1', 'Dim & Sum', 'Manajemen', 1, 'Dimsum mentai dibakar torch', 'Dimsum ayam udang dengan saus mentai, dibakar langsung di stan.', null, null, 1],
        'kainkita' => ['AA1', 'Kain Kita', 'Ekonomi Pembangunan', 6, 'Totebag batik cap edisi terbatas', 'Kanvas 12 oz dengan motif batik cap khusus expo. Hanya 30 tas.', null, null, 2],
    ];

    /** [akun bisnis, nama, harga, deskripsi] */
    private const PRODUCTS = [
        ['kopisenja', 'Es Kopi Susu Aren', 18000, 'Espresso robusta Temanggung, susu segar, dan gula aren cair. Dibuat per cup di stan.'],
        ['kopisenja', 'Croffle Cokelat', 16000, 'Adonan croissant dipanggang di cetakan waffle, saus cokelat Belgia.'],
        ['kopisenja', 'Matcha Latte', 20000, 'Matcha grade masak dengan susu segar dan es.'],
        ['dimsum', 'Dimsum Mentai', 22000, 'Empat dimsum ayam udang dengan saus mentai yang dibakar torch.'],
        ['kainkita', 'Totebag Batik Cap', 65000, 'Kanvas 12 oz dengan motif batik cap edisi expo. Hanya 30 tas.'],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder tidak boleh dijalankan di production.');
        }
        $password = (string) env('DEMO_PASSWORD', self::PASSWORD);

        // Seeder = kode sistem, bukan permintaan pengguna: asService dipakai
        // karena bisnis/produk/voucher hanya boleh dibuat admin/penjual.
        $businessIds = AppDb::asService(function ($db) {
            // Jadwal acara di laptop tetap jadwal asli (14-17 Des, preacara). Hanya tes
            // (DEMO_EVENT_LIVE=1, diisi tests/bootstrap.php) yang memajukan acara ke hari ini
            // supaya fitur hari acara (check-in, kasir) bisa diuji.
            if (filter_var(env('DEMO_EVENT_LIVE', false), FILTER_VALIDATE_BOOL)) {
                $today = Jakarta::today();
                $db->update(
                    "update events set starts_on = ?, ends_on = ?, phase = 'live' where id = 1",
                    [$today, CarbonImmutable::parse($today)->addDays(3)->toDateString()],
                );
            }

            $ids = [];
            foreach (self::BUSINESSES as $account => [$stand, $name, $study, $category, $tagline, $description, $ig, $wa, $batch]) {
                $slug = trim(preg_replace('/[^a-z0-9]+/', '-', str_replace('&', 'dan', strtolower($name))), '-');
                $ids[$account] = Businesses::insert($db, [
                    'slug' => $slug, 'name' => $name, 'program_study' => $study, 'category_id' => $category,
                    'stand_code' => $stand, 'batch' => $batch, 'zone' => StandLayout::parse($stand)['zone'] ?? null, 'tagline' => $tagline, 'description' => $description,
                    'instagram' => $ig, 'whatsapp' => $wa,
                ]);
            }
            foreach (self::PRODUCTS as $i => [$account, $name, $price, $description]) {
                $db->insert(
                    'insert into products (id, business_id, name, price, description, sort_order) values (?, ?, ?, ?, ?, ?)',
                    [(string) Str::uuid(), $ids[$account], $name, $price, $description, $i],
                );
            }
            $now = CarbonImmutable::now('UTC');
            $db->insert(
                "insert into vouchers (id, business_id, kind, title, terms, discount_type, discount_value, min_purchase,
                    quota, claim_starts_at, claim_ends_at, redeem_until)
                 values (?, ?, 'business', 'Diskon 20% Kopi Senja', 'Berlaku untuk semua minuman.', 'percent', 20, 15000,
                    50, ?, ?, ?)",
                [(string) Str::uuid(), $ids['kopisenja'], Jakarta::toDb($now->subHour()), Jakarta::toDb($now->addDays(3)), Jakarta::toDb($now->addDays(3))],
            );

            return $ids;
        });

        Accounts::create('admin', $password, 'admin', displayName: 'Admin MyExpo');
        Accounts::create('dosen', $password, 'coordinator', displayName: 'Koordinator');
        foreach ($businessIds as $account => $id) {
            Accounts::create($account, $password, 'seller', $id);
        }
        Accounts::create('raka', $password, displayName: 'Raka');
        Accounts::create('sinta', $password, displayName: 'Sinta');
    }
}
