import { Select } from "@/components/ui/Select";
import type { Category } from "@/lib/types";
import filterStyles from "@/Pages/Pengunjung/jelajahi.module.css";
import { CategoryChips } from "./CategoryChips";
import { categoryIcon } from "./categoryIcon";

/**
 * Filter kategori + jumlah hasil (Jelajahi, Ranking, Wishlist).
 * Layar lebar: jumlah di kiri, chip kategori di kanan, satu baris.
 * HP: dropdown kategori, lalu di bawahnya (terpisah) teks "Ditemukan" di kiri dan jumlah di kanan.
 */
export function CategoryFilter({
  categories,
  value,
  onChange,
  wide,
  label = "Ditemukan",
  count,
}: {
  categories: Category[];
  value: number | null;
  onChange: (id: number | null) => void;
  /** Teks jumlah di layar lebar, mis. "Ditemukan: 12 produk". */
  wide: React.ReactNode;
  /** HP: teks di kiri. */
  label?: React.ReactNode;
  /** HP: jumlah di pojok kanan, mis. "12 produk". */
  count: React.ReactNode;
}) {
  return (
    <>
      <div className={filterStyles.filterBar}>
        <div className={filterStyles.catChips}>
          <CategoryChips categories={categories} value={value} onChange={onChange} divider={false} />
        </div>
        {/* HP: kategori berupa dropdown (0 = Semua). */}
        <div className={filterStyles.catSelect}>
          <Select
            value={value ?? 0}
            options={[
              { value: 0, label: "Semua kategori", icon: "box" },
              ...categories.map((c) => ({ value: c.id, label: c.name, color: c.color, icon: categoryIcon(c.slug) })),
            ]}
            onChange={(id) => onChange(id === 0 ? null : id)}
          />
        </div>
        <div className={`${filterStyles.summary} ${filterStyles.summaryWide}`}>
          <span>{wide}</span>
        </div>
      </div>
      <div className={`${filterStyles.summary} ${filterStyles.summaryNarrow}`}>
        <span className={filterStyles.summaryLabel}>{label}</span>
        <span className={filterStyles.summaryCount}>{count}</span>
      </div>
    </>
  );
}
