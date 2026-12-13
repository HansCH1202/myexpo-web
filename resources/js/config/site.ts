/**
 * Konfigurasi statis aplikasi. Data acara yang bisa berubah (tanggal, jam,
 * lokasi, fase) disimpan di tabel `events` di database supaya admin bisa
 * mengubahnya tanpa mengubah kode. Nilai di sini hanya cadangan tampilan.
 */
export const site = {
  name: "MyExpo",
  description:
    "Temukan produk dan stan usaha mahasiswa FEB, klaim voucher, dan kumpulkan stamp di hari acara.",
  timeZone: "Asia/Jakarta",
  locale: "id-ID",
  /** Batas postingan per bisnis per hari (lihat juga trigger di database). */
  maxPostsPerDay: 3,
} as const;

export type NavItem = {
  href: string;
  label: string;
  icon: IconName;
  /** Hanya tampil di menu samping layar lebar (navigasi bawah HP maksimal 5 item). */
  desktopOnly?: boolean;
  /** Judul kelompok menu di sidebar (tidak tampil di navigasi bawah HP). */
  group?: string;
};

export type IconName =
  | "ban"
  | "xCircle"
  | "home"
  | "compass"
  | "trophy"
  | "gift"
  | "map"
  | "user"
  | "store"
  | "box"
  | "mega"
  | "ticket"
  | "cash"
  | "chart"
  | "shield"
  | "scan"
  | "heart"
  | "search"
  | "right"
  | "left"
  | "x"
  | "share"
  | "copy"
  | "link"
  | "check"
  | "pin"
  | "clock"
  | "badge"
  | "plus"
  | "minus"
  | "up"
  | "info"
  | "trash"
  | "cal"
  | "insta"
  | "chat"
  | "image"
  | "down"
  | "food"
  | "drink"
  | "shirt"
  | "gem"
  | "craft"
  | "recycle"
  | "phone";

/** Navigasi bawah untuk pengunjung (maksimal 5 item agar nyaman di HP). */
export const visitorNav: NavItem[] = [
  { href: "/", label: "Beranda", icon: "home" },
  { href: "/jelajahi", label: "Jelajahi", icon: "compass" },
  { href: "/ranking", label: "Ranking", icon: "trophy" },
  { href: "/aktivitas", label: "Aktivitas", icon: "gift" },
  { href: "/peta", label: "Peta", icon: "map" },
  { href: "/wishlist", label: "Wishlist", icon: "heart", desktopOnly: true },
];

/** Navigasi penjual. Kasir diletakkan di tengah karena paling sering dipakai saat acara. */
export const sellerNav: NavItem[] = [
  { href: "/penjual", label: "Dashboard", icon: "chart", group: "Dashboard" },
  { href: "/penjual/profil", label: "Profil Bisnis", icon: "store", group: "Bisnis", desktopOnly: true },
  { href: "/penjual/produk", label: "Produk", icon: "box", group: "Bisnis" },
  { href: "/penjual/postingan", label: "Postingan", icon: "mega", group: "Bisnis" },
  { href: "/penjual/voucher", label: "Voucher", icon: "ticket", group: "Bisnis" },
  { href: "/penjual/kasir", label: "Kasir", icon: "cash", group: "Penjualan" },
];

export const adminNav: NavItem[] = [
  // Kuis dan Voucher disimpan dulu (halamannya masih ada, tidak di menu).
  { href: "/admin", label: "Daftar Bisnis", icon: "store" },
  { href: "/admin/pengguna", label: "Daftar Akun", icon: "user" },
  { href: "/admin/pengunjung", label: "Daftar Pengunjung", icon: "badge" },
];
