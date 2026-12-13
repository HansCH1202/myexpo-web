<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" media="(prefers-color-scheme: light)" content="#ffffff">
        <meta name="theme-color" media="(prefers-color-scheme: dark)" content="#151518">
        <meta name="description" content="Expo usaha mahasiswa FEB">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32.png">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        {{-- Preview saat link dibagikan (WhatsApp, Instagram, X, dll.) --}}
        @php($siteUrl = rtrim(config('app.url'), '/'))
        <meta property="og:type" content="website">
        <meta property="og:site_name" content="MyExpo">
        <meta property="og:locale" content="id_ID">
        <meta property="og:title" content="MyExpo · Expo usaha mahasiswa FEB">
        <meta property="og:description" content="14–17 Desember 2026. Jelajahi stan, simpan wishlist, dan klaim voucher.">
        <meta property="og:url" content="{{ $siteUrl }}">
        <meta property="og:image" content="{{ $siteUrl }}/og-image.jpg">
        <meta property="og:image:width" content="1200">
        <meta property="og:image:height" content="630">
        <meta property="og:image:alt" content="MyExpo, expo usaha mahasiswa FEB, 14–17 Desember 2026">
        <meta name="twitter:card" content="summary_large_image">
        @viteReactRefresh
        @vite(['resources/js/app.tsx'])
        @inertiaHead
    </head>
    <body>
        @inertia
    </body>
</html>
