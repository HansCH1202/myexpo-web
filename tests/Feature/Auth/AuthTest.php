<?php

use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\RateLimiter;

it('menampilkan halaman masuk untuk tamu', function () {
    $this->get('/masuk')->assertOk()->assertInertia(fn ($page) => $page->component('Auth/Masuk'));
});

it('masuk dengan username dan password lalu diarahkan sesuai peran', function (string $username, string $target) {
    $this->post('/masuk', ['username' => $username, 'password' => DemoSeeder::PASSWORD])
        ->assertRedirect($target);
    $this->assertAuthenticatedAs(demoUser($username));
})->with([
    'pengunjung' => ['raka', '/'],
    'penjual' => ['kopisenja', '/penjual'],
    'admin' => ['admin', '/admin'],
    'koordinator' => ['dosen', '/admin'],
]);

it('tamu yang menekan upvote kembali ke halaman semula setelah masuk atau daftar', function () {
    $this->get('/masuk?kembali='.urlencode('/produk?kategori=2'))->assertOk();
    $this->post('/masuk', ['username' => 'raka', 'password' => DemoSeeder::PASSWORD])->assertRedirect('/produk?kategori=2');

    auth()->logout();
    $this->get('/daftar?kembali=/bisnis/kopi-senja')->assertOk();
    $this->post('/daftar', ['username' => 'baru_kembali', 'password' => 'password-kuat-1', 'password_confirmation' => 'password-kuat-1'])
        ->assertRedirect('/bisnis/kopi-senja');
});

it('alamat kembali ke situs lain diabaikan', function (string $kembali) {
    $this->get('/masuk?kembali='.urlencode($kembali))->assertOk();
    $this->post('/masuk', ['username' => 'raka', 'password' => DemoSeeder::PASSWORD])->assertRedirect('/');
})->with(['https://jahat.example/x', '//jahat.example/x', '/\\jahat.example', 'produk', '/masuk', '/keluar']);

it('username tidak peka huruf besar', function () {
    $this->post('/masuk', ['username' => 'RAKA', 'password' => DemoSeeder::PASSWORD]);
    $this->assertAuthenticated();
});

it('menolak password salah dengan pesan yang sama seperti username tidak ada', function () {
    $wrongPassword = $this->post('/masuk', ['username' => 'raka', 'password' => 'salah-salah'])
        ->assertSessionHasErrors('username')->getSession()->get('errors')->first('username');
    $unknownUser = $this->post('/masuk', ['username' => 'tidakada', 'password' => 'salah-salah'])
        ->assertSessionHasErrors('username')->getSession()->get('errors')->first('username');

    expect($wrongPassword)->toBe('Username atau password salah.')->toBe($unknownUser);
    $this->assertGuest();
});

it('mengunci percobaan masuk setelah 5 kali gagal', function () {
    RateLimiter::clear('login:sinta|127.0.0.1');
    foreach (range(1, 5) as $i) {
        $this->post('/masuk', ['username' => 'sinta', 'password' => "salah-{$i}"]);
    }

    // Password benar pun ditolak selama terkunci.
    $this->post('/masuk', ['username' => 'sinta', 'password' => DemoSeeder::PASSWORD])
        ->assertSessionHasErrors(['username' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.']);
    $this->assertGuest();
});

it('daftar membuat akun PENGUNJUNG, walau mencoba mengirim peran lain', function () {
    $this->post('/daftar', [
        'username' => 'pengunjung_baru',
        'password' => 'password-kuat-1',
        'password_confirmation' => 'password-kuat-1',
        'role' => 'admin',
        'business_id' => '00000000-0000-0000-0000-000000000000',
    ])->assertRedirect('/');

    expect(demoUser('pengunjung_baru')->profile()->role)->toBe('visitor')
        ->and(demoUser('pengunjung_baru')->profile()->businessId)->toBeNull();
});

it('daftar dari QR stan kembali ke halaman check-in stan itu', function () {
    $this->get('/c/AF2?t=abc123')->assertRedirect('/masuk');

    $this->post('/daftar', ['username' => 'baru_qr', 'password' => 'password-kuat-1', 'password_confirmation' => 'password-kuat-1'])
        ->assertRedirect('/c/AF2?t=abc123');
});

it('daftar tidak diarahkan ke area penjual atau admin walau itu tujuan sebelumnya', function () {
    $this->get('/penjual')->assertRedirect('/masuk');

    $this->post('/daftar', ['username' => 'baru_area', 'password' => 'password-kuat-1', 'password_confirmation' => 'password-kuat-1'])
        ->assertRedirect('/');
});

it('menolak username yang sudah dipakai atau tidak valid', function (string $username) {
    $this->post('/daftar', ['username' => $username, 'password' => 'password-kuat-1', 'password_confirmation' => 'password-kuat-1'])
        ->assertSessionHasErrors('username');
})->with(['raka', 'ab', 'Nama Spasi', 'tanda-hubung', str_repeat('a', 21)]);

it('menolak password pendek', function () {
    $this->post('/daftar', ['username' => 'baru_dua', 'password' => 'pendek', 'password_confirmation' => 'pendek'])
        ->assertSessionHasErrors('password');
});

it('tidak menyimpan password dalam teks asli', function () {
    $hash = DB::table('users')->where('username', 'raka')->value('password');
    expect($hash)->not->toBe(DemoSeeder::PASSWORD)->and(Hash::check(DemoSeeder::PASSWORD, $hash))->toBeTrue();
});

it('keluar mengakhiri sesi', function () {
    $this->actingAs(demoUser('raka'))->post('/keluar')->assertRedirect('/');
    $this->assertGuest();
});

it('pengguna yang passwordnya direset wajib menggantinya dulu', function () {
    $user = demoUser('sinta');
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user)->get('/akun')->assertRedirect('/akun/password');
    $this->actingAs($user)->put('/akun/password', [
        'current_password' => DemoSeeder::PASSWORD,
        'password' => 'password-baru-1',
        'password_confirmation' => 'password-baru-1',
    ])->assertRedirect('/');

    expect($user->fresh()->must_change_password)->toBeFalse();
    $this->actingAs($user->fresh())->get('/akun')->assertOk();
});

it('ganti password menolak password lama yang salah', function () {
    $this->actingAs(demoUser('raka'))->put('/akun/password', [
        'current_password' => 'bukan-password',
        'password' => 'password-baru-1',
        'password_confirmation' => 'password-baru-1',
    ])->assertSessionHasErrors('current_password');
});
