import type { Business, Category } from "@/lib/types";

/** Postingan siap tampil (App\Http\Controllers\Visitor\VisitorData::posts). */
export type PostView = {
  id: string;
  caption: string;
  imageUrl: string | null;
  productId: string | null;
  createdAt: string;
  business: Business;
  category: Category;
  /** Hasil polling hanya berupa angka per pilihan; `mine` = pilihan pengguna ini. */
  poll: {
    question: string;
    options: { id: string; label: string; votes: number }[];
    total: number;
    mine: string | null;
  } | null;
};
