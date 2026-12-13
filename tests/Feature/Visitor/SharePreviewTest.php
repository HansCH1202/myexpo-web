<?php

it('menampilkan meta preview link dan ikon di setiap halaman', function () {
    config(['app.url' => 'https://myexpo.my.id']);

    $this->get('/')
        ->assertOk()
        ->assertSee('<meta property="og:image" content="https://myexpo.my.id/og-image.jpg">', false)
        ->assertSee('<meta property="og:title" content="MyExpo · Expo usaha mahasiswa FEB">', false)
        ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
        ->assertSee('<link rel="apple-touch-icon" href="/apple-touch-icon.png">', false);

    foreach (['og-image.jpg', 'favicon.ico', 'favicon-32.png', 'apple-touch-icon.png'] as $file) {
        expect(public_path($file))->toBeFile();
    }
});
