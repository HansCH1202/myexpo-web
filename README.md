# MyExpo

Aplikasi web expo kampus FEB untuk pengunjung, penjual (±120 stan), dan panitia.

- **Pengunjung:** jelajahi produk, upvote, wishlist, klaim Voucher Drop, check-in stan lewat QR, polling, peta stan.
- **Penjual:** profil bisnis, katalog produk (termasuk produk Demo apps), postingan, Voucher Drop, kasir, export PDF penjualan.
- **Panitia:** daftar bisnis, metrik per bisnis, pengguna, rekap voucher.

## Teknologi

PHP 8.4 · Laravel 13 · Inertia v3 + React 19 + TypeScript · MySQL 8.0+ / MariaDB 10.6+ · Pest 4

## Menjalankan di lokal

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
php artisan migrate --database=mysql_owner
php artisan myexpo:fresh --seed   # data contoh, lokal saja
npm run dev
php artisan serve
```

## Tes

```bash
DB_DATABASE=myexpo_test php artisan test --compact
npm run typecheck
```

## Dokumen

- [DEPLOY.md](DEPLOY.md): pemasangan di server
- [KEAMANAN.md](KEAMANAN.md): aturan keamanan kode
