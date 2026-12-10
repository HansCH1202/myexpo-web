-- =============================================================================
-- MyExpo — skema MySQL 8.0+ / MariaDB 10.6+
--
-- Dipindah dari skema PostgreSQL/Supabase (supabase/migrations/20261112000000_init.sql).
-- Perbedaan penting:
--   * Tidak ada RLS, trigger, atau stored function: server fakultas (hosting
--     bersama) sering tidak mengizinkannya. Semua aturan atomik ada di kode PHP
--     (app/Domain), di dalam transaksi dengan SELECT ... FOR UPDATE.
--   * Penyaring "siapa boleh melihat apa" ada di setiap query (lihat
--     app/Support/AppDb.php dan app/Support/Visibility.php) dan diuji per peran.
--   * Waktu disimpan dalam UTC (koneksi memakai zona +00:00). "Hari ini" selalu
--     dihitung di PHP dengan zona Asia/Jakarta (App\Support\Jakarta).
--   * UUID dibuat di PHP (Str::uuid), disimpan sebagai CHAR(36).
--   * Kolom yang harus peka huruf besar/kecil (username, slug, kode, token)
--     memakai collation utf8mb4_bin.
--
-- Perubahan skema berikutnya WAJIB lewat migrasi baru; jangan edit file ini
-- setelah dipakai di server.
-- =============================================================================

CREATE TABLE users (
  id CHAR(36) NOT NULL PRIMARY KEY,
  username VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
  password VARCHAR(255) NOT NULL,
  -- Peran dan bisnis saat akun dibuat (hanya diisi server, App\Services\Accounts).
  raw_app_meta_data JSON NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY users_username_unique (username),
  CONSTRAINT users_username_format CHECK (username REGEXP '^[a-z0-9_]{3,20}$')
) ENGINE=InnoDB;

CREATE TABLE events (
  id SMALLINT NOT NULL PRIMARY KEY DEFAULT 1,
  name VARCHAR(120) NOT NULL DEFAULT 'MyExpo',
  tagline VARCHAR(200) NULL,
  location VARCHAR(200) NULL,
  help_desk VARCHAR(200) NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NOT NULL,
  opens_at TIME NOT NULL DEFAULT '09:00:00',
  closes_at TIME NOT NULL DEFAULT '16:00:00',
  phase ENUM('pre_event', 'live', 'archive') NOT NULL DEFAULT 'pre_event',
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT events_single_row CHECK (id = 1),
  CONSTRAINT events_dates CHECK (ends_on >= starts_on)
) ENGINE=InnoDB;

CREATE TABLE categories (
  id SMALLINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(40) COLLATE utf8mb4_bin NOT NULL,
  name VARCHAR(60) NOT NULL,
  -- nama token warna di globals.css: blue, orange, green, pink, purple, teal
  color VARCHAR(20) NOT NULL DEFAULT 'blue',
  sort_order SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY categories_slug_unique (slug),
  CONSTRAINT categories_slug_format CHECK (slug REGEXP '^[a-z0-9-]+$')
) ENGINE=InnoDB;

CREATE TABLE businesses (
  id CHAR(36) NOT NULL PRIMARY KEY,
  slug VARCHAR(100) COLLATE utf8mb4_bin NOT NULL,
  name VARCHAR(80) NOT NULL,
  program_study VARCHAR(60) NULL,
  category_id SMALLINT NULL,
  tagline VARCHAR(140) NULL,
  description TEXT NULL,
  logo_path VARCHAR(255) NULL,
  banner_path VARCHAR(255) NULL,
  contact_url VARCHAR(300) NULL,
  -- Username tanpa @; tautan dibentuk di aplikasi: instagram.com/<username>.
  instagram VARCHAR(30) NULL,
  -- Nomor format 62xxxxxxxxxx; tautan dibentuk di aplikasi: wa.me/<nomor>.
  whatsapp VARCHAR(15) NULL,
  -- Kode stan = nomor tenda 01–60 + sisi A/B (mis. 17A). zone = pulau di denah.
  stand_code CHAR(3) COLLATE utf8mb4_bin NULL,
  zone VARCHAR(10) NULL,
  stand_status ENUM('open', 'low', 'out') NOT NULL DEFAULT 'open',
  stand_status_updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  accepts_badge_vouchers TINYINT(1) NOT NULL DEFAULT 1,
  is_hidden TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY businesses_slug_unique (slug),
  UNIQUE KEY businesses_stand_code_unique (stand_code),
  CONSTRAINT businesses_category_fk FOREIGN KEY (category_id) REFERENCES categories (id),
  CONSTRAINT businesses_slug_format CHECK (slug REGEXP '^[a-z0-9-]+$'),
  CONSTRAINT businesses_name_length CHECK (CHAR_LENGTH(name) BETWEEN 2 AND 80),
  CONSTRAINT businesses_description_length CHECK (CHAR_LENGTH(description) <= 2000),
  CONSTRAINT businesses_instagram_format CHECK (instagram REGEXP '^[A-Za-z0-9._]{1,30}$'),
  CONSTRAINT businesses_whatsapp_format CHECK (whatsapp REGEXP '^62[0-9]{8,13}$'),
  CONSTRAINT businesses_stand_code_format CHECK (stand_code REGEXP '^[0-9]{2}[AB]$')
) ENGINE=InnoDB;

-- Token QR check-in dipisah dari tabel bisnis supaya tidak ikut terbaca publik.
CREATE TABLE business_checkin_tokens (
  business_id CHAR(36) NOT NULL PRIMARY KEY,
  token VARCHAR(64) COLLATE utf8mb4_bin NOT NULL,
  rotated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  CONSTRAINT checkin_tokens_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Aturan "penjual wajib punya bisnis, peran lain tidak" dijaga App\Services\Accounts
-- dan aksi admin (MySQL tidak mengizinkan CHECK pada kolom FK yang ber-ON DELETE).
CREATE TABLE profiles (
  id CHAR(36) NOT NULL PRIMARY KEY,
  username VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
  display_name VARCHAR(40) NULL,
  role ENUM('visitor', 'seller', 'admin', 'coordinator') NOT NULL DEFAULT 'visitor',
  business_id CHAR(36) NULL,
  -- Token tautan wishlist publik (tidak mengandung identitas).
  wishlist_token VARCHAR(32) COLLATE utf8mb4_bin NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  UNIQUE KEY profiles_username_unique (username),
  UNIQUE KEY profiles_wishlist_token_unique (wishlist_token),
  KEY profiles_business_idx (business_id),
  CONSTRAINT profiles_user_fk FOREIGN KEY (id) REFERENCES users (id) ON DELETE CASCADE,
  CONSTRAINT profiles_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE products (
  id CHAR(36) NOT NULL PRIMARY KEY,
  business_id CHAR(36) NOT NULL,
  name VARCHAR(80) NOT NULL,
  description TEXT NULL,
  -- Harga dalam rupiah, bilangan bulat.
  price INT NOT NULL,
  image_path VARCHAR(255) NULL,
  is_available TINYINT(1) NOT NULL DEFAULT 1,
  sort_order SMALLINT NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY products_business_idx (business_id),
  CONSTRAINT products_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE,
  CONSTRAINT products_name_length CHECK (CHAR_LENGTH(name) BETWEEN 2 AND 80),
  CONSTRAINT products_description_length CHECK (CHAR_LENGTH(description) <= 1000),
  CONSTRAINT products_price_range CHECK (price BETWEEN 0 AND 10000000)
) ENGINE=InnoDB;

-- Maks. 3 postingan per bisnis per hari: dijaga App\Domain\Posts (kunci baris bisnis).
CREATE TABLE posts (
  id CHAR(36) NOT NULL PRIMARY KEY,
  business_id CHAR(36) NOT NULL,
  caption VARCHAR(500) NOT NULL,
  image_path VARCHAR(255) NULL,
  product_id CHAR(36) NULL,
  poll_question VARCHAR(140) NULL,
  posted_on DATE NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  hidden_at DATETIME(6) NULL,
  hidden_reason VARCHAR(500) NULL,
  hidden_by CHAR(36) NULL,
  KEY posts_business_day_idx (business_id, posted_on),
  KEY posts_feed_idx (created_at),
  CONSTRAINT posts_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE,
  CONSTRAINT posts_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT posts_hidden_by_fk FOREIGN KEY (hidden_by) REFERENCES profiles (id),
  CONSTRAINT posts_caption_length CHECK (CHAR_LENGTH(caption) BETWEEN 1 AND 500)
) ENGINE=InnoDB;

CREATE TABLE poll_options (
  id CHAR(36) NOT NULL PRIMARY KEY,
  post_id CHAR(36) NOT NULL,
  label VARCHAR(60) NOT NULL,
  position SMALLINT NOT NULL DEFAULT 0,
  UNIQUE KEY poll_options_id_post_unique (id, post_id),
  KEY poll_options_post_idx (post_id),
  CONSTRAINT poll_options_post_fk FOREIGN KEY (post_id) REFERENCES posts (id) ON DELETE CASCADE,
  CONSTRAINT poll_options_label_length CHECK (CHAR_LENGTH(label) BETWEEN 1 AND 60)
) ENGINE=InnoDB;

CREATE TABLE poll_votes (
  post_id CHAR(36) NOT NULL,
  option_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (post_id, user_id),
  KEY poll_votes_option_idx (option_id, post_id),
  CONSTRAINT poll_votes_user_fk FOREIGN KEY (user_id) REFERENCES profiles (id) ON DELETE CASCADE,
  CONSTRAINT poll_votes_option_fk FOREIGN KEY (option_id, post_id) REFERENCES poll_options (id, post_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Upvote ke produk sendiri ditolak di App\Domain\Upvotes.
CREATE TABLE upvotes (
  user_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (user_id, product_id),
  KEY upvotes_product_idx (product_id),
  KEY upvotes_created_idx (created_at),
  CONSTRAINT upvotes_user_fk FOREIGN KEY (user_id) REFERENCES profiles (id) ON DELETE CASCADE,
  CONSTRAINT upvotes_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE wishlist_items (
  user_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  PRIMARY KEY (user_id, product_id),
  KEY wishlist_product_idx (product_id),
  CONSTRAINT wishlist_user_fk FOREIGN KEY (user_id) REFERENCES profiles (id) ON DELETE CASCADE,
  CONSTRAINT wishlist_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- business: Voucher Drop milik penjual. badge: voucher panitia hasil tukar badge.
-- Aturan "kind=business <=> business_id terisi" dijaga App\Domain\Vouchers.
CREATE TABLE vouchers (
  id CHAR(36) NOT NULL PRIMARY KEY,
  kind ENUM('business', 'badge') NOT NULL DEFAULT 'business',
  business_id CHAR(36) NULL,
  title VARCHAR(80) NOT NULL,
  terms VARCHAR(500) NULL,
  -- percent: potongan persen; amount: potongan rupiah; other: manfaat non-uang.
  discount_type ENUM('percent', 'amount', 'other') NOT NULL,
  discount_value INT NOT NULL DEFAULT 0,
  min_purchase INT NOT NULL DEFAULT 0,
  max_discount INT NULL,
  quota INT NOT NULL,
  claimed_count INT NOT NULL DEFAULT 0,
  required_badges SMALLINT NULL,
  claim_starts_at DATETIME(6) NOT NULL,
  claim_ends_at DATETIME(6) NOT NULL,
  redeem_until DATETIME(6) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by CHAR(36) NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY vouchers_business_idx (business_id),
  CONSTRAINT vouchers_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE,
  CONSTRAINT vouchers_created_by_fk FOREIGN KEY (created_by) REFERENCES profiles (id),
  CONSTRAINT vouchers_title_length CHECK (CHAR_LENGTH(title) BETWEEN 3 AND 80),
  CONSTRAINT vouchers_value_nonneg CHECK (discount_value >= 0),
  CONSTRAINT vouchers_min_purchase_nonneg CHECK (min_purchase >= 0),
  CONSTRAINT vouchers_max_discount_pos CHECK (max_discount IS NULL OR max_discount > 0),
  CONSTRAINT vouchers_quota_range CHECK (quota > 0 AND quota <= 100000),
  CONSTRAINT vouchers_required_badges_pos CHECK (required_badges IS NULL OR required_badges > 0),
  CONSTRAINT vouchers_claim_window CHECK (claim_ends_at > claim_starts_at),
  CONSTRAINT vouchers_redeem_window CHECK (redeem_until >= claim_ends_at),
  CONSTRAINT vouchers_claimed_range CHECK (claimed_count BETWEEN 0 AND quota),
  CONSTRAINT vouchers_percent_range CHECK (discount_type <> 'percent' OR discount_value BETWEEN 1 AND 100),
  CONSTRAINT vouchers_amount_pos CHECK (discount_type <> 'amount' OR discount_value > 0),
  CONSTRAINT vouchers_badge_amount CHECK (kind <> 'badge' OR (discount_type = 'amount' AND required_badges IS NOT NULL))
) ENGINE=InnoDB;

CREATE TABLE voucher_claims (
  id CHAR(36) NOT NULL PRIMARY KEY,
  voucher_id CHAR(36) NOT NULL,
  user_id CHAR(36) NOT NULL,
  code VARCHAR(20) COLLATE utf8mb4_bin NOT NULL,
  status ENUM('claimed', 'redeemed') NOT NULL DEFAULT 'claimed',
  claimed_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  redeemed_at DATETIME(6) NULL,
  redeemed_business_id CHAR(36) NULL,
  UNIQUE KEY voucher_claims_code_unique (code),
  UNIQUE KEY voucher_claims_one_per_user (voucher_id, user_id),
  KEY voucher_claims_user_idx (user_id),
  KEY voucher_claims_redeemed_biz_idx (redeemed_business_id),
  CONSTRAINT voucher_claims_voucher_fk FOREIGN KEY (voucher_id) REFERENCES vouchers (id) ON DELETE CASCADE,
  CONSTRAINT voucher_claims_user_fk FOREIGN KEY (user_id) REFERENCES profiles (id) ON DELETE CASCADE,
  CONSTRAINT voucher_claims_business_fk FOREIGN KEY (redeemed_business_id) REFERENCES businesses (id)
) ENGINE=InnoDB;

-- Kasir. Maksimal 2 voucher per transaksi: 1 Voucher Drop stan + 1 voucher panitia.
CREATE TABLE sales (
  id CHAR(36) NOT NULL PRIMARY KEY,
  business_id CHAR(36) NOT NULL,
  recorded_by CHAR(36) NOT NULL,
  recorder_name VARCHAR(40) NULL,
  payment_method ENUM('cash', 'qris', 'transfer') NOT NULL,
  subtotal INT NOT NULL,
  discount INT NOT NULL DEFAULT 0,
  total INT AS (subtotal - discount) STORED,
  voucher_claim_id CHAR(36) NULL,
  badge_claim_id CHAR(36) NULL,
  -- Bagian potongan dari voucher panitia (dasar penggantian dana ke penjual).
  badge_discount INT NOT NULL DEFAULT 0,
  note VARCHAR(200) NULL,
  sold_on DATE NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  cancelled_at DATETIME(6) NULL,
  cancelled_by CHAR(36) NULL,
  cancel_reason VARCHAR(500) NULL,
  -- 'cancel' = dibatalkan; 'edit' = dibatalkan karena diubah lalu dicatat ulang.
  cancel_kind ENUM('cancel', 'edit') NULL,
  -- Satu voucher hanya boleh menempel di satu transaksi yang belum dibatalkan
  -- (pengganti partial unique index PostgreSQL). is_live = 1 untuk transaksi aktif,
  -- NULL bila batal; UNIQUE (voucher, is_live) mengabaikan baris ber-NULL.
  -- Ekspresi angka (bukan teks) agar juga diterima MariaDB 10.6.
  is_live TINYINT AS (IF(cancelled_at IS NULL, 1, NULL)) STORED,
  KEY sales_business_day_idx (business_id, sold_on),
  UNIQUE KEY sales_active_voucher_unique (voucher_claim_id, is_live),
  UNIQUE KEY sales_active_badge_unique (badge_claim_id, is_live),
  CONSTRAINT sales_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE,
  CONSTRAINT sales_recorded_by_fk FOREIGN KEY (recorded_by) REFERENCES profiles (id),
  CONSTRAINT sales_cancelled_by_fk FOREIGN KEY (cancelled_by) REFERENCES profiles (id),
  CONSTRAINT sales_voucher_fk FOREIGN KEY (voucher_claim_id) REFERENCES voucher_claims (id),
  CONSTRAINT sales_badge_fk FOREIGN KEY (badge_claim_id) REFERENCES voucher_claims (id),
  CONSTRAINT sales_subtotal_nonneg CHECK (subtotal >= 0),
  CONSTRAINT sales_discount_nonneg CHECK (discount >= 0),
  CONSTRAINT sales_badge_discount_nonneg CHECK (badge_discount >= 0),
  CONSTRAINT sales_discount_le_subtotal CHECK (discount <= subtotal)
) ENGINE=InnoDB;

CREATE TABLE sale_items (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id CHAR(36) NOT NULL,
  product_id CHAR(36) NULL,
  -- Nama dan harga disalin saat transaksi, supaya riwayat tidak berubah.
  product_name VARCHAR(80) NOT NULL,
  unit_price INT NOT NULL,
  quantity INT NOT NULL,
  KEY sale_items_sale_idx (sale_id),
  CONSTRAINT sale_items_sale_fk FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE CASCADE,
  CONSTRAINT sale_items_product_fk FOREIGN KEY (product_id) REFERENCES products (id) ON DELETE SET NULL,
  CONSTRAINT sale_items_price_nonneg CHECK (unit_price >= 0),
  CONSTRAINT sale_items_quantity_range CHECK (quantity BETWEEN 1 AND 999)
) ENGINE=InnoDB;

-- Jejak perubahan transaksi. Akun aplikasi hanya boleh SELECT/INSERT (myexpo:db-users).
CREATE TABLE sale_events (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sale_id CHAR(36) NOT NULL,
  action ENUM('create', 'cancel', 'edit') NOT NULL,
  actor_id CHAR(36) NULL,
  detail JSON NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY sale_events_sale_idx (sale_id),
  CONSTRAINT sale_events_sale_fk FOREIGN KEY (sale_id) REFERENCES sales (id) ON DELETE CASCADE,
  CONSTRAINT sale_events_actor_fk FOREIGN KEY (actor_id) REFERENCES profiles (id)
) ENGINE=InnoDB;

CREATE TABLE checkins (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id CHAR(36) NOT NULL,
  business_id CHAR(36) NOT NULL,
  checkin_on DATE NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  voided_at DATETIME(6) NULL,
  voided_by CHAR(36) NULL,
  void_reason VARCHAR(500) NULL,
  -- Satu check-in per akun, per stan, per hari.
  UNIQUE KEY checkins_once_per_day (user_id, business_id, checkin_on),
  KEY checkins_business_day_idx (business_id, checkin_on),
  CONSTRAINT checkins_user_fk FOREIGN KEY (user_id) REFERENCES profiles (id) ON DELETE CASCADE,
  CONSTRAINT checkins_business_fk FOREIGN KEY (business_id) REFERENCES businesses (id) ON DELETE CASCADE,
  CONSTRAINT checkins_voided_by_fk FOREIGN KEY (voided_by) REFERENCES profiles (id)
) ENGINE=InnoDB;

-- Log admin. Akun aplikasi hanya boleh SELECT/INSERT (myexpo:db-users).
CREATE TABLE audit_log (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  actor_id CHAR(36) NULL,
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(60) NOT NULL,
  entity_id VARCHAR(64) NULL,
  detail JSON NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY audit_log_created_idx (created_at),
  CONSTRAINT audit_log_actor_fk FOREIGN KEY (actor_id) REFERENCES profiles (id)
) ENGINE=InnoDB;

CREATE TABLE signup_attempts (
  id BIGINT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_hash VARCHAR(64) NOT NULL,
  created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  KEY signup_attempts_ip_idx (ip_hash, created_at)
) ENGINE=InnoDB;

-- Tabel milik Laravel (sesi login, cache).
CREATE TABLE sessions (
  id VARCHAR(255) NOT NULL PRIMARY KEY,
  user_id CHAR(36) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent TEXT NULL,
  payload LONGTEXT NOT NULL,
  last_activity INT NOT NULL,
  KEY sessions_user_id_index (user_id),
  KEY sessions_last_activity_index (last_activity)
) ENGINE=InnoDB;

CREATE TABLE cache (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  value MEDIUMTEXT NOT NULL,
  expiration BIGINT NOT NULL,
  KEY cache_expiration_index (expiration)
) ENGINE=InnoDB;

CREATE TABLE cache_locks (
  `key` VARCHAR(255) NOT NULL PRIMARY KEY,
  owner VARCHAR(255) NOT NULL,
  expiration BIGINT NOT NULL,
  KEY cache_locks_expiration_index (expiration)
) ENGINE=InnoDB;

-- Data awal. Tanggal acara adalah CONTOH; ubah lewat dashboard admin.
INSERT INTO events (id, name, tagline, location, help_desk, starts_on, ends_on, opens_at, closes_at, phase)
VALUES (1, 'MyExpo FEB 2026', 'Expo usaha mahasiswa FEB', 'Pelataran Gedung FEB',
  'Meja panitia di samping panggung', '2026-12-14', '2026-12-17', '09:00', '16:00', 'pre_event');

INSERT INTO categories (slug, name, color, sort_order) VALUES
  ('masak-berat', 'Masak / berat', 'orange', 1),
  ('siap-saji', 'Siap saji', 'yellow', 2),
  ('cemilan', 'Cemilan', 'green', 3),
  ('roti-kue', 'Roti / kue', 'pink', 4),
  ('makan-minum', 'Makan & minum', 'blue', 5),
  ('non-makanan', 'Non makanan', 'purple', 6);
