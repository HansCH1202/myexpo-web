import type { Category, Product, StandStatus } from "@/lib/types";

/**
 * Produk siap tampil untuk pengunjung (dibentuk di server oleh
 * App\Http\Controllers\Visitor\VisitorData::products). Berisi data publik plus
 * status milik pengguna yang login saja (upvoted / wished).
 */
export type ProductView = Product & {
  business: { slug: string; name: string; standCode: string; batch: number; standStatus: StandStatus; logoUrl: string | null };
  category: Category;
  /** Upvote hari ini (WIB). Total sepanjang acara hanya untuk penjual. */
  upvotes: number;
  upvoted: boolean;
  wished: boolean;
  popular: { label: string; rank: number } | null;
};
