<?php

it('menampilkan akun pengguna yang login', function () {
    $this->actingAs(demoUser('raka'))->get('/akun')
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Pengunjung/Akun')
            ->where('profile.username', 'raka'));
});

it('mengubah nama tampilan sendiri', function () {
    $raka = demoUser('raka');
    $this->actingAs($raka)->patch('/akun', ['display_name' => 'Raka Pratama'])
        ->assertRedirect()->assertSessionHas('success');

    $raka->forgetProfile();
    expect($raka->profile()->displayName)->toBe('Raka Pratama');
});

it('tidak bisa mengubah peran lewat form akun', function () {
    $raka = demoUser('raka');
    $this->actingAs($raka)->patch('/akun', ['display_name' => 'Raka', 'role' => 'admin']);

    $raka->forgetProfile();
    expect($raka->profile()->role)->toBe('visitor');
});

it('menolak nama tampilan lebih dari 40 karakter', function () {
    $this->actingAs(demoUser('raka'))->patch('/akun', ['display_name' => str_repeat('a', 41)])
        ->assertSessionHasErrors('display_name');
});

it('tamu tidak bisa mengubah akun', function () {
    $this->patch('/akun', ['display_name' => 'Peretas'])->assertRedirect('/masuk');
});
