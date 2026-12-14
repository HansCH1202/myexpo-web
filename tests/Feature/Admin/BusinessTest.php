<?php

use App\Models\User;
use App\Support\AppDb;
use App\Support\Visibility;
use Illuminate\Support\Facades\Hash;

/** Data langsung dari database (melewati RLS) untuk memeriksa hasil di tes. */
function adminDb(string $sql, array $bindings = []): ?object
{
    return AppDb::asService(fn ($db) => $db->selectOne($sql, $bindings));
}

function bizId(string $standCode): string
{
    return adminDb('select id from businesses where stand_code = ?', [$standCode])->id;
}

function newBusiness(array $overrides = []): array
{
    return array_merge([
        'name' => 'Seblak Juara',
        'program_study' => 'Akuntansi',
        'category_id' => 1, // makanan
        'stand_code' => 'D2',
        'batch' => 1,
        'username' => 'seblakjuara',
        'password' => 'kunci-seblak-1',
    ], $overrides);
}

// --- Lihat -------------------------------------------------------------------

it('admin dan koordinator melihat daftar bisnis termasuk yang tersembunyi', function (string $username) {
    AppDb::asService(fn ($db) => $db->update("update businesses set is_hidden = 1 where stand_code = 'AA1'"));

    $this->actingAs(demoUser($username))->get('/admin')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Bisnis')
            ->where('canEdit', $username === 'admin')
            ->has('businesses', 3)
            ->where('summary.hidden', 1)
            // Urut batch lalu urutan tenda di denah: G1, T2 (Batch 1), AA1 (Batch 2).
            ->where('businesses.1.standCode', 'T2')
            ->where('businesses.1.sellerUsername', 'kopisenja')
            ->missing('businesses.0.token')
            // Logo & warna kategori untuk kartu brand; log panitia tidak dikirim lagi.
            ->has('businesses.1.logoUrl')
            ->has('businesses.1.color')
            ->missing('log'));
})->with(['admin', 'dosen']);

it('/admin/bisnis diarahkan ke beranda admin', function () {
    $this->actingAs(demoUser('admin'))->get('/admin/bisnis')->assertRedirect('/admin');
});

it('penjual, pengunjung, dan tamu tidak bisa melihat daftar bisnis admin', function () {
    $this->actingAs(demoUser('kopisenja'))->get('/admin')->assertForbidden();
    $this->actingAs(demoUser('raka'))->get('/admin')->assertForbidden();
});

// --- Daftarkan ---------------------------------------------------------------

it('admin mendaftarkan bisnis sekaligus akun penjual dengan password yang diisi admin', function () {
    $password = 'kunci-seblak-1';
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness(['stand_code' => ' d2']))
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('username', 'seblakjuara')
        ->assertJsonPath('standCode', 'D2')
        // Password tidak dikirim balik ke browser.
        ->assertJsonMissingPath('password');

    $business = adminDb("select id, slug, zone, is_hidden from businesses where stand_code = 'D2'");
    expect($business->slug)->toBe('seblak-juara')
        ->and($business->zone)->toBe('2')
        ->and((bool) $business->is_hidden)->toBeFalse();

    $seller = User::query()->where('username', 'seblakjuara')->firstOrFail();
    expect($seller->must_change_password)->toBeTrue()
        ->and(Hash::check($password, $seller->password))->toBeTrue()
        ->and($seller->profile()->role)->toBe('seller')
        ->and($seller->profile()->businessId)->toBe($business->id);

    // Token QR otomatis dibuat.
    expect(adminDb('select 1 as ok from business_checkin_tokens where business_id = ?', [$business->id]))->not->toBeNull();

    // Tercatat di audit log, TANPA password.
    $log = adminDb("select actor_id, detail from audit_log where action = 'Daftarkan bisnis' and entity_id = ?", [$business->id]);
    expect($log->actor_id)->toBe(demoUser('admin')->id)
        ->and($log->detail)->toContain('seblakjuara')
        ->and($log->detail)->not->toContain($password);
});

it('password penjual tidak disimpan di sesi', function () {
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness())->assertCreated();

    expect(json_encode(session()->all()))->not->toContain('kunci-seblak-1');
});

it('penjual baru masuk dengan password dari admin lalu wajib menggantinya', function () {
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness())->assertCreated();

    auth()->logout();
    $this->post('/masuk', ['username' => 'seblakjuara', 'password' => 'kunci-seblak-1'])->assertRedirect();
    $this->assertAuthenticated();
    $this->get('/penjual')->assertRedirect('/akun/password');
});

it('menolak pendaftaran tanpa password atau password kurang dari 8 karakter', function (array $input) {
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness($input))
        ->assertUnprocessable()->assertJsonValidationErrors('password');

    expect(User::query()->where('username', 'seblakjuara')->exists())->toBeFalse();
})->with([
    'kosong' => [['password' => '']],
    'pendek' => [['password' => 'abc1234']],
]);

it('prodi boleh dikosongkan saat mendaftar', function () {
    $input = newBusiness();
    unset($input['program_study']);
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', $input)->assertCreated();

    expect(adminDb("select program_study from businesses where stand_code = 'D2'")->program_study)->toBeNull();
});

it('slug dibuat unik bila nama sama', function () {
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness(['name' => 'Kopi Senja FEB', 'stand_code' => 'H1', 'category_id' => 5, 'username' => 'kopisenja2']))
        ->assertCreated();

    expect(adminDb("select slug from businesses where stand_code = 'H1'")->slug)->toBe('kopi-senja-feb-2');
});

it('menolak kode stan yang sudah dipakai, di luar denah, atau beda kategori tenda', function (array $input, string $field) {
    $this->actingAs(demoUser('admin'))->postJson('/admin/bisnis', newBusiness($input))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);

    expect(adminDb("select count(*) as n from businesses where name = 'Seblak Juara'")->n)->toBe(0);
    expect(User::query()->where('username', 'seblakjuara')->exists())->toBeFalse();
})->with([
    'stan terpakai' => [['stand_code' => 'T2', 'category_id' => 5], 'stand_code'],
    'tenda 61' => [['stand_code' => 'AM1'], 'stand_code'],
    'format salah' => [['stand_code' => '17C'], 'stand_code'],
    'tenda sponsor' => [['stand_code' => 'AI1'], 'stand_code'],
    'slot khusus HIMA MBTI' => [['stand_code' => 'S2'], 'stand_code'],
    'slot khusus PANDI' => [['stand_code' => 'AL2'], 'stand_code'],
    'batch salah' => [['batch' => 4], 'batch'],
    'username terpakai' => [['username' => 'raka'], 'username'],
    'username tidak valid' => [['username' => '<Seblak Juara>'], 'username'],
    'nama kosong' => [['name' => ' '], 'name'],
]);

it('koordinator, penjual, dan pengunjung tidak bisa mendaftarkan bisnis', function (string $username) {
    $this->actingAs(demoUser($username))->postJson('/admin/bisnis', newBusiness())->assertForbidden();

    expect(User::query()->where('username', 'seblakjuara')->exists())->toBeFalse();
})->with(['dosen', 'kopisenja', 'raka']);

it('tamu tidak bisa mendaftarkan bisnis', function () {
    $this->post('/admin/bisnis', newBusiness())->assertRedirect('/masuk');
    $this->postJson('/admin/bisnis', newBusiness())->assertUnauthorized();
});

// --- Ubah data dasar -----------------------------------------------------------

it('admin mengubah nama, kategori, dan kode stan; prodi lama tidak ikut terhapus', function () {
    $id = bizId('AA1');
    $prodiLama = adminDb('select program_study from businesses where id = ?', [$id])->program_study;

    $this->actingAs(demoUser('admin'))->patch("/admin/bisnis/{$id}", [
        'name' => 'Kain Kita Nusantara',
        'program_study' => 'Bisnis Digital',
        'category_id' => 6,
        'stand_code' => 'w1',
        'batch' => 2,
    ])->assertRedirect()->assertSessionHas('success');

    $b = adminDb('select name, program_study, stand_code, batch, zone, slug from businesses where id = ?', [$id]);
    expect($b->name)->toBe('Kain Kita Nusantara')
        ->and($b->program_study)->toBe($prodiLama)
        ->and($b->stand_code)->toBe('W1')
        ->and($b->batch)->toBe(2)
        ->and($b->zone)->toBe('7')
        ->and($b->slug)->toBe('kain-kita');
    expect(adminDb("select count(*) as n from audit_log where action = 'Ubah bisnis' and entity_id = ?", [$id])->n)->toBe(1);
});

it('menolak mengubah ke kode stan milik bisnis lain', function () {
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/'.bizId('AA1'), [
        'name' => 'Kain Kita', 'category_id' => 5, 'stand_code' => 'T2', 'batch' => 1,
    ])->assertSessionHasErrors('stand_code');
});

it('slot yang sama boleh dipakai brand lain di batch lain, tapi tidak bila salah satunya ikut kedua batch', function () {
    // Kain Kita (Batch 2) pindah ke slot Kopi Senja (T2, Batch 1): boleh.
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/'.bizId('AA1'), [
        'name' => 'Kain Kita', 'category_id' => 6, 'stand_code' => 'T2', 'batch' => 2,
    ])->assertSessionHasNoErrors();
    // Ikut kedua batch di slot yang sudah dipakai Kopi Senja di Batch 1: ditolak.
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/'.adminDb("select id from businesses where slug = 'kain-kita'")->id, [
        'name' => 'Kain Kita', 'category_id' => 6, 'stand_code' => 'T2', 'batch' => 3,
    ])->assertSessionHasErrors('stand_code');
});

it('koordinator dan penjual tidak bisa mengubah data bisnis', function (string $username) {
    $id = bizId('T2');
    $this->actingAs(demoUser($username))->patch("/admin/bisnis/{$id}", [
        'name' => 'Diretas', 'category_id' => 5, 'stand_code' => 'T2', 'batch' => 1,
    ])->assertForbidden();

    expect(adminDb('select name from businesses where id = ?', [$id])->name)->toBe('Kopi Senja FEB');
})->with(['dosen', 'kopisenja', 'raka']);

// --- Sembunyikan / tampilkan -------------------------------------------------

it('admin menyembunyikan bisnis dengan alasan lalu menampilkannya lagi', function () {
    $id = bizId('G1');
    $admin = demoUser('admin');

    $this->actingAs($admin)->patch("/admin/bisnis/{$id}/visibilitas", ['hidden' => true, 'reason' => 'Belum bayar sewa'])
        ->assertRedirect()->assertSessionHas('success');
    expect((bool) adminDb('select is_hidden from businesses where id = ?', [$id])->is_hidden)->toBeTrue();

    // Publik (anon) tidak melihatnya lagi.
    expect(AppDb::asUser(null, fn ($db) => $db->selectOne('select 1 as ok from businesses b where '.Visibility::businesses('b').' and b.id = ?', [$id])))->toBeNull();

    $this->get('/admin')->assertInertia(fn ($page) => $page
        ->where('businesses.0.standCode', 'G1')
        ->where('businesses.0.hiddenReason', 'Belum bayar sewa'));

    $this->patch("/admin/bisnis/{$id}/visibilitas", ['hidden' => false])->assertRedirect();
    expect((bool) adminDb('select is_hidden from businesses where id = ?', [$id])->is_hidden)->toBeFalse();
    expect(adminDb("select count(*) as n from audit_log where entity_id = ? and action in ('Sembunyikan bisnis', 'Tampilkan bisnis')", [$id])->n)->toBe(2);
});

it('menyembunyikan bisnis wajib ada alasan', function () {
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/'.bizId('G1').'/visibilitas', ['hidden' => true, 'reason' => ''])
        ->assertSessionHasErrors('reason');
});

it('koordinator dan penjual tidak bisa menyembunyikan bisnis', function (string $username) {
    $id = bizId('G1');
    $this->actingAs(demoUser($username))->patch("/admin/bisnis/{$id}/visibilitas", ['hidden' => true, 'reason' => 'iseng'])
        ->assertForbidden();

    expect((bool) adminDb('select is_hidden from businesses where id = ?', [$id])->is_hidden)->toBeFalse();
})->with(['dosen', 'dimsum', 'raka']);

it('bisnis yang tidak ada menghasilkan 404', function () {
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/00000000-0000-0000-0000-000000000000/visibilitas', ['hidden' => false])->assertNotFound();
    $this->actingAs(demoUser('admin'))->patch('/admin/bisnis/bukan-uuid/visibilitas', ['hidden' => false])->assertNotFound();
});

it('slot khusus HIMA MBTI (S2) tidak bisa diberikan ke brand lewat ubah data', function () {
    $id = bizId('AA1');

    $this->actingAs(demoUser('admin'))->patchJson("/admin/bisnis/{$id}", [
        'name' => 'Kain Kita', 'category_id' => 6, 'stand_code' => 'S2', 'batch' => 1,
    ])->assertUnprocessable()->assertJsonValidationErrors('stand_code');

    expect(adminDb('select stand_code from businesses where id = ?', [$id])->stand_code)->toBe('AA1');
});
