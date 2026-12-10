<?php

use App\Services\Rules\Visits;
use App\Support\AppDb;
use Illuminate\Database\QueryException;

require_once __DIR__.'/Support.php';

/** Baris kunjungan profil Kopi Senja (lewat akun layanan, khusus tes). */
function kopiViews(): array
{
    return AppDb::asService(fn ($db) => $db->select(
        "select v.visitor_key, v.source from profile_views v join businesses b on b.id = v.business_id where b.slug = 'kopi-senja-feb'",
    ));
}

it('kunjungan profil dihitung sekali per orang per hari walau bolak-balik', function () {
    $raka = demoUser('raka');
    $this->actingAs($raka)->postJson('/bisnis/kopi-senja-feb/kunjungan')->assertNoContent();
    $this->postJson('/bisnis/kopi-senja-feb/kunjungan')->assertNoContent();
    $this->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'produk'])->assertNoContent();
    $this->actingAs(demoUser('sinta'))->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'instagram'])->assertNoContent();

    $rows = kopiViews();
    expect($rows)->toHaveCount(2)
        // Disimpan sebagai kode acak satu arah, bukan id akun.
        ->and(collect($rows)->pluck('visitor_key')->contains($raka->id))->toBeFalse()
        ->and(collect($rows)->pluck('source')->sort()->values()->all())->toBe([null, 'instagram']);
});

it('tamu ikut dihitung, sekali per sesi browser', function () {
    $this->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'postingan'])->assertNoContent();
    expect(kopiViews())->toHaveCount(1);

    // Aturan yang sama dengan yang dipakai controller: sesi sama = 1, sesi lain = orang lain.
    AppDb::asUser(null, function ($db) {
        Visits::recordView($db, 'kopi-senja-feb', 's:sesi-a', null);
        Visits::recordView($db, 'kopi-senja-feb', 's:sesi-a', 'whatsapp');
        Visits::recordView($db, 'kopi-senja-feb', 's:sesi-b', null);
    });
    expect(kopiViews())->toHaveCount(3);
});

it('penjual, admin, dan koordinator tidak ikut dihitung', function (string $who) {
    $res = $this->actingAs(demoUser($who))->postJson('/bisnis/kopi-senja-feb/kunjungan');
    // Penjual memang tidak memakai sisi pengunjung (403); panitia diterima tapi tidak dihitung.
    $who === 'kopisenja' ? $res->assertForbidden() : $res->assertNoContent();
    expect(kopiViews())->toHaveCount(0);
})->with(['kopisenja', 'admin', 'dosen']);

it('bisnis tersembunyi atau tidak dikenal tidak dihitung', function () {
    hideBusiness('dim-dan-sum');
    $this->actingAs(demoUser('raka'))->postJson('/bisnis/dim-dan-sum/kunjungan')->assertNoContent();
    $this->postJson('/bisnis/tidak-ada/kunjungan')->assertNoContent();
    expect(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from profile_views')->n))->toBe(0);
});

it('menolak asal kunjungan atau asal Bagikan yang tidak dikenal', function () {
    $this->actingAs(demoUser('raka'))->postJson('/bisnis/kopi-senja-feb/kunjungan', ['source' => 'evil'])->assertUnprocessable();
    $this->postJson('/bisnis/kopi-senja-feb/bagikan', ['source' => 'instagram'])->assertUnprocessable();
    $this->postJson('/bisnis/kopi-senja-feb/bagikan')->assertUnprocessable();
});

it('tombol Bagikan dihitung sekali per orang per hari per asal', function () {
    $this->actingAs(demoUser('raka'));
    foreach (['profil', 'profil', 'produk'] as $source) {
        $this->postJson('/bisnis/kopi-senja-feb/bagikan', ['source' => $source])->assertNoContent();
    }
    expect(AppDb::asService(fn ($db) => $db->selectOne('select count(*) as n from share_events')->n))->toBe(2);
});

it('akun aplikasi hanya boleh menambah, tidak mengubah atau menghapus catatan kunjungan', function () {
    $this->actingAs(demoUser('raka'))->postJson('/bisnis/kopi-senja-feb/kunjungan')->assertNoContent();
    expect(fn () => AppDb::asService(fn ($db) => $db->delete('delete from profile_views')))->toThrow(QueryException::class)
        ->and(fn () => AppDb::asService(fn ($db) => $db->update('update share_events set source = ?', ['profil'])))->toThrow(QueryException::class);
});
