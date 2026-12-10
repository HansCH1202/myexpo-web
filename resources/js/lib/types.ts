/**
 * Tipe data utama MyExpo. Bentuknya mengikuti tabel di
 * supabase/migrations/20261112000000_init.sql (nama kolom diubah ke camelCase),
 * supaya saat data dummy diganti data asli, komponen tidak perlu diubah.
 */

export type AppRole = "visitor" | "seller" | "admin" | "coordinator";
/** "closed" hanya dikirim ke pengunjung: hari acara, tapi batch brand ini tidak berjualan hari ini. */
export type StandStatus = "open" | "low" | "out" | "closed";
export type VoucherKind = "business" | "badge";
export type DiscountType = "percent" | "amount" | "other";
export type ClaimStatus = "claimed" | "redeemed";
export type PaymentMethod = "cash" | "qris" | "transfer";

export type EventInfo = {
  name: string;
  tagline: string;
  location: string;
  helpDesk: string;
  /** YYYY-MM-DD (Asia/Jakarta) */
  startsOn: string;
  endsOn: string;
  /** HH:MM */
  opensAt: string;
  closesAt: string;
};

export type Category = {
  id: number;
  slug: string;
  name: string;
  /** Nama token warna di globals.css */
  color: "blue" | "orange" | "green" | "pink" | "purple" | "teal" | "yellow";
};

export type Business = {
  id: string;
  slug: string;
  name: string;
  categoryId: number;
  tagline: string;
  description: string;
  /** Username Instagram tanpa @ (tautan: instagram.com/<username>). */
  instagram: string | null;
  /** Nomor WhatsApp format 62xxxxxxxxxx (tautan: wa.me/<nomor>). */
  whatsapp: string | null;
  /** Foto profil & banner. Mode demo: data URL; database: path di Storage media/<business_id>/. */
  logoUrl: string | null;
  bannerUrl: string | null;
  standCode: string;
  /** 1 = jualan 14–15 Des, 2 = 16–17 Des, 3 = kedua batch. */
  batch: number;
  zone: string;
  standStatus: StandStatus;
  standStatusUpdatedAt: string;
  isHidden: boolean;
};

export type Product = {
  id: string;
  businessId: string;
  name: string;
  description: string;
  price: number;
  isAvailable: boolean;
  /** Foto produk. Mode demo: data URL; database: image_path di Storage media/<business_id>/. */
  imageUrl: string | null;
  /** Produk "Demo apps": link web/app (selalu https, dicek server). Tidak dijual di kasir. */
  demoUrl?: string | null;
};

export type PollOption = { id: string; label: string };

export type Post = {
  id: string;
  businessId: string;
  caption: string;
  /** Gambar postingan (opsional). Mode demo: data URL; database: posts.image_path. */
  imageUrl: string | null;
  productId: string | null;
  pollQuestion: string | null;
  pollOptions: PollOption[];
  createdAt: string;
  hiddenAt: string | null;
  hiddenReason: string | null;
};

export type Voucher = {
  id: string;
  kind: VoucherKind;
  businessId: string | null;
  title: string;
  terms: string;
  discountType: DiscountType;
  discountValue: number;
  minPurchase: number;
  maxDiscount: number | null;
  quota: number;
  claimedCount: number;
  claimStartsAt: string;
  claimEndsAt: string;
  redeemUntil: string;
  isActive: boolean;
  /** Khusus voucher panitia: jumlah badge yang dibutuhkan untuk menukar. */
  requiredBadges?: number;
};

export type VoucherClaim = {
  id: string;
  voucherId: string;
  userId: string;
  code: string;
  status: ClaimStatus;
  claimedAt: string;
  redeemedAt: string | null;
  redeemedBusinessId: string | null;
};

export type SaleItem = {
  productId: string;
  productName: string;
  unitPrice: number;
  quantity: number;
};

export type Sale = {
  id: string;
  businessId: string;
  recordedBy: string;
  recorderName: string | null;
  paymentMethod: PaymentMethod;
  items: SaleItem[];
  subtotal: number;
  discount: number;
  total: number;
  /** Voucher Drop milik stan ini (maks. 1 per transaksi). */
  voucherClaimId: string | null;
  /** Voucher panitia (maks. 1 per transaksi), boleh digabung dengan voucher stan. */
  badgeClaimId: string | null;
  /** Bagian `discount` yang berasal dari voucher panitia (diganti panitia ke penjual). */
  badgeDiscount: number;
  soldOn: string;
  createdAt: string;
  cancelledAt: string | null;
  cancelReason: string | null;
  /** cancel = dibatalkan; edit = dibatalkan karena diubah lalu dicatat ulang. */
  cancelKind: "cancel" | "edit" | null;
};

export type Checkin = {
  userId: string;
  businessId: string;
  checkinOn: string;
  createdAt: string;
};

export type User = {
  id: string;
  username: string;
  displayName: string;
  role: AppRole;
  businessId: string | null;
};

/** Soal kuis buatan panitia, selalu tentang satu bisnis peserta. */
export type QuizQuestion = {
  id: string;
  businessId: string;
  question: string;
  /** Tepat 4 pilihan. */
  options: string[];
  answerIndex: number;
  isActive: boolean;
};

/** Satu sesi kuis milik satu pengunjung: soal diacak saat dimulai. */
export type QuizAttempt = {
  id: string;
  userId: string;
  questionIds: string[];
  /** Jawaban per soal (indeks pilihan), null bila belum dijawab. */
  answers: (number | null)[];
  startedOn: string;
  startedAt: string;
  finishedAt: string | null;
  score: number;
};

/** Aturan kuis dan badge yang bisa diubah admin tanpa mengubah kode. */
export type BadgeRules = {
  questionsPerQuiz: number;
  /** Minimal jawaban benar agar satu kuis dianggap lulus. */
  passScore: number;
  maxQuizzesPerDay: number;
  /** Badge "Ahli Kuis": lulus sejumlah kuis. */
  quizzesPassed: number;
  /** Badge "Kenal Bisnis": menjawab benar soal tentang sejumlah bisnis berbeda. */
  businessesKnown: number;
  /** Badge "Penjelajah Stan": check-in di sejumlah stan berbeda selama acara. */
  standsVisited: number;
  /** Badge "Lintas Kategori": check-in di stan dari sejumlah kategori berbeda. */
  categoriesVisited: number;
};
