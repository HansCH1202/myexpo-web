<?php

use App\Support\AppDb;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

function fakeSession(string $userId, string $id): void
{
    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $userId, 'payload' => base64_encode('a:0:{}'), 'last_activity' => time(),
    ]);
}

// --- Daftar ------------------------------------------------------------------

it('admin dan koordinator melihat daftar akun penjual saja, tanpa hash password', function (string $username) {
    $this->actingAs(demoUser($username))->get('/admin/pengguna')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Pengguna')
            ->where('canEdit', $username === 'admin')
            ->has('users', 3)
            ->where('users', fn ($users) => collect($users)->every(fn ($u) => $u['role'] === 'seller'))
            ->missing('users.0.password')
            ->missing('users.0.wishlistToken'));
})->with(['admin', 'dosen']);

it('akun pengunjung dan panitia tidak muncul di daftar akun walau dicari', function (string $q) {
    $this->actingAs(demoUser('admin'))->get('/admin/pengguna?q='.$q)
        ->assertInertia(fn ($page) => $page->has('users', 0));
})->with(['raka', 'sinta', 'admin', 'dosen']);

it('mencari akun lewat username, nama, atau kode stan', function () {
    $this->actingAs(demoUser('admin'))->get('/admin/pengguna?q=g1')
        ->assertInertia(fn ($page) => $page->has('users', 1)->where('users.0.username', 'dimsum')->where('users.0.standCode', 'G1'));

    $this->get('/admin/pengguna?q=kopi')
        ->assertInertia(fn ($page) => $page->has('users', 1)->where('users.0.username', 'kopisenja'));

    // Karakter wildcard SQL diperlakukan sebagai teks biasa.
    $this->get('/admin/pengguna?q=%25')->assertInertia(fn ($page) => $page->has('users', 0));
});

it('penjual dan pengunjung tidak bisa melihat daftar akun', function (string $username) {
    $this->actingAs(demoUser($username))->get('/admin/pengguna')->assertForbidden();
})->with(['kopisenja', 'raka']);

it('tamu diarahkan ke halaman masuk', function () {
    $this->get('/admin/pengguna')->assertRedirect('/masuk');
});

// --- Reset password ------------------------------------------------------------

it('admin mereset password: password lama tidak berlaku, wajib ganti, sesi akun itu dihapus', function () {
    Log::spy();
    $raka = demoUser('raka');
    fakeSession($raka->id, 'sesi-hp-raka');
    fakeSession(demoUser('sinta')->id, 'sesi-hp-sinta');

    $response = $this->actingAs(demoUser('admin'))->postJson("/admin/pengguna/{$raka->id}/reset-password")
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('username', 'raka');
    $password = $response->json('password');

    $raka->refresh();
    expect(Hash::check($password, $raka->password))->toBeTrue()
        ->and(Hash::check('rahasia-lokal-123', $raka->password))->toBeFalse()
        ->and($raka->must_change_password)->toBeTrue();

    expect(DB::table('sessions')->where('id', 'sesi-hp-raka')->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('id', 'sesi-hp-sinta')->exists())->toBeTrue();

    $log = AppDb::asService(fn ($db) => $db->selectOne(
        "select actor_id, detail from audit_log where action = 'Reset password' and entity_id = ?",
        [$raka->id],
    ));
    expect($log->actor_id)->toBe(demoUser('admin')->id)
        ->and($log->detail)->not->toContain($password);
    expect(json_encode(session()->all()))->not->toContain($password);
    Log::shouldNotHaveReceived('info');
});

it('setelah reset, pengguna bisa masuk dengan password sementara lalu wajib menggantinya', function () {
    $raka = demoUser('raka');
    $password = $this->actingAs(demoUser('admin'))->postJson("/admin/pengguna/{$raka->id}/reset-password")->json('password');

    auth()->logout();
    $this->post('/masuk', ['username' => 'raka', 'password' => $password])->assertRedirect();
    $this->get('/akun')->assertRedirect('/akun/password');
});

it('admin tidak bisa mereset password akunnya sendiri lewat halaman ini', function () {
    $admin = demoUser('admin');
    $this->actingAs($admin)->postJson("/admin/pengguna/{$admin->id}/reset-password")
        ->assertUnprocessable()->assertJsonValidationErrors('user');
});

it('akun yang tidak ada menghasilkan 404', function () {
    $this->actingAs(demoUser('admin'))->postJson('/admin/pengguna/00000000-0000-0000-0000-000000000000/reset-password')->assertNotFound();
});

it('koordinator, penjual, dan pengunjung tidak bisa mereset password', function (string $username) {
    $sinta = demoUser('sinta');
    $hash = $sinta->password;

    $this->actingAs(demoUser($username))->postJson("/admin/pengguna/{$sinta->id}/reset-password")->assertForbidden();

    expect($sinta->refresh()->password)->toBe($hash)->and($sinta->must_change_password)->toBeFalse();
})->with(['dosen', 'kopisenja', 'raka']);

it('tamu tidak bisa mereset password', function () {
    $this->postJson('/admin/pengguna/'.demoUser('sinta')->id.'/reset-password')->assertUnauthorized();
});
