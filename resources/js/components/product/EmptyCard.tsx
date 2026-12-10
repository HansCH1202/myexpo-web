import { Link } from "@inertiajs/react";
import { Icon } from "@/components/ui/Icon";
import type { IconName } from "@/config/site";
import { EmptyArt, type EmptyArtName } from "./EmptyArt";
import productStyles from "./product.module.css";
import styles from "./emptyCard.module.css";

type Action = { label: string; icon?: IconName; href?: string; onClick?: () => void };

/**
 * Kartu kosong sisi pengunjung: ilustrasi biru (fill), judul, penjelasan, dan maks. dua tombol.
 * Tombol pertama hitam (gaya `cta`), tombol kedua terang.
 */
export function EmptyCard({
  art,
  title,
  children,
  primary,
  secondary,
  compact = false,
}: {
  art: EmptyArtName;
  title: string;
  children?: React.ReactNode;
  primary?: Action;
  secondary?: Action;
  compact?: boolean;
}) {
  return (
    <div className={compact ? `${styles.card} ${styles.compact}` : styles.card}>
      <span className={styles.art}>
        <EmptyArt name={art} />
      </span>
      <b>{title}</b>
      {children ? <p>{children}</p> : null}
      {primary || secondary ? (
        <div className={styles.actions}>
          {primary ? <ActionButton action={primary} className={productStyles.cta} /> : null}
          {secondary ? <ActionButton action={secondary} className={styles.ghost} /> : null}
        </div>
      ) : null}
    </div>
  );
}

function ActionButton({ action, className }: { action: Action; className: string }) {
  const inner = (
    <>
      {action.icon ? <Icon name={action.icon} size={14} /> : null}
      {action.label}
    </>
  );
  return action.href ? (
    <Link href={action.href} className={className}>
      {inner}
    </Link>
  ) : (
    <button type="button" className={className} onClick={action.onClick}>
      {inner}
    </button>
  );
}
