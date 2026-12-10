# Aturan keamanan kode

1. **Semua akses data acara lewat `App\Support\AppDb`, dan setiap query menyaring sendiri.**
   MySQL tidak punya RLS. Penggantinya: syarat di query, akun database berhak minimal
   (`php artisan myexpo:db-users`), dan tes per peran.
   - `AppDb::asUser($user, fn ($db) => ...)`: di SQL tersedia `@app_uid`, `@app_biz`, `@app_role`,
     `@app_staff`, `@app_admin`, `@app_today`, `@app_today_start` (NULL bila tamu).
   - Data yang bukan milik sendiri dibaca lewat `App\Support\Visibility`.
   - Ubah/hapus selalu dengan syarat pemilik di WHERE, cek jumlah baris (0 → 404), dan kolom eksplisit.
   - `AppDb::asService(...)` hanya di kode admin yang sudah mengecek peran, atau untuk agregat publik.
2. **Uang, kuota, poin, status voucher dihitung di `App\Services\Rules`** dalam transaksi dengan
   `SELECT ... FOR UPDATE`. Harga selalu dari katalog.
3. **Izin dicek berlapis:** middleware route, pengecekan di controller/Form Request, dan syarat
   pemilik di query. Koordinator hanya melihat; aksi ubah admin wajib `role:admin`.
4. **Semua input divalidasi** dengan Form Request; batasnya sama dengan CHECK di database.
5. **Data ke browser seminimal mungkin:** tanpa hash, token QR milik bisnis lain, atau kode voucher
   milik orang lain. Kolom dipilih eksplisit.
6. **Tanpa HTML mentah:** dilarang `dangerouslySetInnerHTML` dan Blade `{!! !!}`.
7. **Rahasia hanya di `.env`** (tidak di-commit). `APP_DEBUG=false` di server.
8. **Perubahan skema hanya lewat migrasi baru**, dijalankan dengan `--database=mysql_owner`.
9. **Upload:** hanya jpg/png/webp, maks 5 MB, isi dicek dan disimpan ulang oleh GD dengan nama acak.
10. **Link keluar (produk Demo apps):** server hanya membuka `https` ke IP publik, DNS dipaku,
    redirect dicek ulang, tanpa proxy (`App\Services\LinkPreview`).
11. **Waktu:** database menyimpan UTC; "hari ini" memakai zona Asia/Jakarta (`App\Support\Jakarta`).
