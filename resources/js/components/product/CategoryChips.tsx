import { Fragment } from "react";
import { cx, tone, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import type { Category } from "@/lib/types";
import { categoryIcon } from "./categoryIcon";
import styles from "./product.module.css";

/**
 * Filter kategori di Jelajahi: seperti Chips umum, tapi sudutnya tidak bulat penuh dan tiap
 * pilihan punya ikon kategori (berwarna sesuai kategori; putih saat dipilih).
 */
export function CategoryChips({
    categories,
    value,
    onChange,
    divider = true,
}: {
    categories: Category[];
    value: number | null;
    onChange: (id: number | null) => void;
    /** Tampilkan pemisah hias di atas filter (matikan bila halaman memasangnya sendiri). */
    divider?: boolean;
}) {
    const options = [
        { value: null, label: "Semua", icon: "box" as const, color: undefined },
        ...categories.map((c) => ({
            value: c.id,
            label: c.name,
            icon: categoryIcon(c.slug),
            color: c.color,
        })),
    ];

    return (
        <>
            {divider ? <CategoryDivider /> : null}
            <div className={ui.chips} role="group" aria-label="Filter kategori">
                {options.map((o) => (
                    <Fragment key={String(o.value)}>
                    {/* Garis abu-abu tegak di sisi kiri pilihan "Semua". */}
                    {o.value === null ? <span className={styles.catSep} aria-hidden="true" /> : null}
                    <button
                        type="button"
                        aria-pressed={value === o.value}
                        className={cx(
                            ui.chip,
                            styles.catChip,
                            value === o.value && ui.chipOn,
                        )}
                        style={o.color ? tone(o.color) : undefined}
                        onClick={() => onChange(o.value)}
                    >
                        {o.icon ? <Icon name={o.icon} size={15} /> : null}
                        {o.label}
                    </button>
                    </Fragment>
                ))}
            </div>
        </>
    );
}

/** Pemisah hias (sama dengan Beranda) antara kartu judul/pencarian dan filter kategori. */
export function CategoryDivider({ className }: { className?: string }) {
    return (
        <div className={cx(styles.catDivider, className)} aria-hidden="true">
            <svg width="44" height="12" viewBox="0 0 44 12">
                <path
                    d="M5 3.5l2.5 2.5L5 8.5 2.5 6zM22 1l5 5-5 5-5-5zM39 3.5l2.5 2.5L39 8.5 36.5 6z"
                    fill="currentColor"
                />
            </svg>
        </div>
    );
}
