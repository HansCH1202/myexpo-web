<?php

use App\Services\Usernames;
use App\Support\Jakarta;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/*
| Rebutan voucher sungguhan: beberapa proses PHP terpisah mengklaim voucher yang
| sama pada saat bersamaan (4 proses, kuota 2). Kuota tidak boleh terlampaui (kunci FOR UPDATE).
| Data dibuat lewat koneksi pemilik (langsung tersimpan, terlihat oleh proses lain)
| lalu dihapus lagi di akhir.
*/

it('klaim serentak dari banyak proses tidak melampaui kuota', function () {
    $owner = DB::connection('mysql_owner');
    $businessId = $owner->selectOne("select business_id from profiles where username = 'kopisenja'")->business_id;
    $voucherId = (string) Str::uuid();
    $now = CarbonImmutable::now('UTC');
    $owner->insert(
        "insert into vouchers (id, kind, business_id, title, discount_type, discount_value, quota, claim_starts_at, claim_ends_at, redeem_until)
         values (?, 'business', ?, 'Rebutan', 'amount', 1000, 2, ?, ?, ?)",
        [$voucherId, $businessId, Jakarta::toDb($now->subHour()), Jakarta::toDb($now->addHour()), Jakarta::toDb($now->addHour())],
    );

    // Hanya akun pengunjung yang bisa klaim: dua akun demo + dua akun sementara.
    $extra = [];
    foreach (['balap_satu', 'balap_dua'] as $name) {
        $id = (string) Str::uuid();
        $owner->insert('insert into users (id, username, username_skeleton, password, raw_app_meta_data) values (?, ?, ?, ?, ?)',
            [$id, $name, Usernames::skeleton($name), Hash::make(Str::random(32)), json_encode(['role' => 'visitor'])]);
        $owner->insert("insert into profiles (id, username, role, wishlist_token) values (?, ?, 'visitor', ?)",
            [$id, $name, bin2hex(random_bytes(9))]);
        $extra[] = $id;
    }

    try {
        $users = ['raka', 'sinta', 'balap_satu', 'balap_dua'];
        $startAt = microtime(true) + 3;
        $procs = [];
        foreach ($users as $username) {
            $procs[$username] = proc_open(
                [PHP_BINARY, base_path('tests/Support/claim-race.php'), $username, $voucherId, (string) $startAt],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes,
                base_path(),
                ['DB_DATABASE' => config('database.connections.mysql.database')] + getenv(),
            );
            $out[$username] = $pipes;
        }
        $results = [];
        foreach ($procs as $username => $proc) {
            $results[$username] = trim(stream_get_contents($out[$username][1]).stream_get_contents($out[$username][2]));
            proc_close($proc);
        }

        $ok = array_filter($results, fn ($r) => str_starts_with($r, 'OK MX-'));
        $full = array_filter($results, fn ($r) => $r === 'ERR Kuota voucher sudah habis.');

        expect(count($ok))->toBe(2, json_encode($results))
            ->and(count($full))->toBe(2, json_encode($results))
            ->and((int) $owner->selectOne('select claimed_count from vouchers where id = ?', [$voucherId])->claimed_count)->toBe(2)
            ->and((int) $owner->selectOne('select count(*) as n from voucher_claims where voucher_id = ?', [$voucherId])->n)->toBe(2);
    } finally {
        $owner->delete('delete from vouchers where id = ?', [$voucherId]);
        foreach ($extra as $id) {
            $owner->delete('delete from profiles where id = ?', [$id]);
            $owner->delete('delete from users where id = ?', [$id]);
        }
    }
});
