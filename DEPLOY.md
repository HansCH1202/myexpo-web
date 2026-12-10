# Panduan pemasangan di server

Untuk admin server. Perkiraan waktu: 30–60 menit.

## 1. Kebutuhan server

- PHP **8.4** dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `curl`, `gd`, `intl`, `fileinfo`, `dom`, `xml`, `zip`, `bcmath`
- **MySQL 8.0+** atau **MariaDB 10.6+**
- Composer 2
- Node.js 20+ dan npm (hanya untuk membangun aset; boleh di mesin lain)
- Web server (Nginx/Apache) dengan **HTTPS**, document root ke folder **`public/`**
- Akses internet keluar lewat **HTTPS (port 443)**: dipakai untuk mengambil gambar preview produk Demo apps

## 2. Database: dua akun

| Akun | Dipakai untuk | Hak |
| --- | --- | --- |
| Pemilik (`DB_OWNER_USERNAME`) | migrasi + memasang hak akun aplikasi | penuh atas database `myexpo`, plus `CREATE USER` dan `GRANT OPTION` |
| Aplikasi (`DB_USERNAME`) | aplikasi sehari-hari | dibuat/diatur otomatis oleh `php artisan myexpo:db-users` (hanya SELECT/INSERT/UPDATE/DELETE; log hanya bisa ditambah) |

Bila server hanya bisa memberi **satu akun**, isi akun itu di `DB_USERNAME` dan kosongkan `DB_OWNER_*`,
lalu lewati langkah `myexpo:db-users`.

## 3. Pasang aplikasi

```bash
git clone <alamat repo> myexpo && cd myexpo
composer install --no-dev --optimize-autoloader
npm ci && npm run build          # atau salin folder public/build hasil build
cp .env.example .env
php artisan key:generate
```

Isi `.env`:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://<domain-final>     # persis alamat publik; link QR stan dibuat dari sini
LOG_LEVEL=warning
SESSION_SECURE_COOKIE=true

DB_CONNECTION=mysql                # MariaDB: DB_DRIVER=mariadb
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=myexpo
DB_USERNAME=myexpo_app
DB_PASSWORD=<password akun aplikasi>
DB_OWNER_USERNAME=<akun pemilik>
DB_OWNER_PASSWORD=<password akun pemilik>

TURNSTILE_SITE_KEY=<dari Cloudflare>
TURNSTILE_SECRET_KEY=<dari Cloudflare>
```

## 4. Isi database

Data awal (bisnis, akun penjual, akun admin) dikirim terpisah sebagai file `.sql`
(**tidak** ada di repo karena berisi data akun).

```bash
mysql -u <akun pemilik> -p myexpo < myexpo-awal.sql
php artisan migrate --database=mysql_owner --force
php artisan myexpo:db-users --host=localhost
```

> Migrasi **wajib** memakai `--database=mysql_owner`: akun aplikasi sengaja tidak boleh menulis tabel `migrations`.

## 5. Selesaikan

```bash
php artisan storage:link
chmod -R ug+rw storage bootstrap/cache
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- Pastikan `http://` dan `www.` dialihkan ke satu alamat `https://` yang sama dengan `APP_URL`.
- Bila server berada di belakang Cloudflare/reverse proxy, kabari pengembang (pengaturan proxy perlu disesuaikan).

## 6. Cek cepat

- Buka `APP_URL`: halaman Beranda tampil.
- Masuk dengan akun admin, buka menu Bisnis.
- Unggah foto produk dari akun penjual: foto tampil (berarti `storage:link` benar).

## Memperbarui aplikasi

```bash
git pull
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --database=mysql_owner --force
php artisan optimize:clear && php artisan config:cache && php artisan route:cache && php artisan view:cache
```
