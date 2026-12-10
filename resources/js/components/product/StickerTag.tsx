import type { ReactNode } from "react";
import { Icon } from "@/components/ui/Icon";
import type { IconName } from "@/config/site";
import styles from "./product.module.css";

/**
 * Label gaya stiker (latar pastel, garis tepi berwarna, teks tampak terbenam). Dipakai di banner
 * beranda dan kepala kartu produk.
 */
export function StickerTag({
  color,
  icon,
  iconSize = 11,
  title,
  children,
}: {
  /** Nama warna token, mis. "blue" atau "orange". */
  color: string;
  icon?: IconName;
  iconSize?: number;
  title?: string;
  children: ReactNode;
}) {
  return (
    <span className={styles.stag} style={{ "--c": `var(--${color})` } as React.CSSProperties} title={title}>
      {icon ? <Icon name={icon} size={iconSize} /> : null}
      <span className={styles.stagText}>{children}</span>
    </span>
  );
}
