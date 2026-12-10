import type { IconName } from "@/config/site";

/** Ikon label kategori produk (berdasarkan slug kategori). Kategori baru tanpa ikon: tanpa ikon. */
const icons: Record<string, IconName> = {
  makanan: "food",
  minuman: "drink",
  fashion: "shirt",
  accessories: "gem",
  kraft: "craft",
  "produk-daur-ulang": "recycle",
  "demo-apps": "phone",
};

export function categoryIcon(slug: string): IconName | undefined {
  return icons[slug];
}
