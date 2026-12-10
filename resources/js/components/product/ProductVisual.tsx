import styles from "./product.module.css";

const initials = (name: string) =>
  name
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0])
    .join("")
    .toUpperCase();

/**
 * Gambar produk. Selama belum ada foto asli, tampil sebagai ubin bergaris
 * berwarna kategori dengan inisial nama (sama seperti draft).
 */
export function ProductVisual({
  name,
  color,
  size = "md",
  src,
  children,
}: {
  name: string;
  color: string;
  /** Foto produk; tanpa foto tampil ubin bergaris dengan inisial. */
  src?: string | null;
  size?: "xs" | "sm" | "md" | "lg";
  children?: React.ReactNode;
}) {
  return (
    <div
      className={`${styles.vis} ${styles[`vis_${size}`]}`}
      style={{ "--c": `var(--${color})` } as React.CSSProperties}
      aria-hidden="true"
    >
      {src ? (
        // eslint-disable-next-line @next/next/no-img-element -- data URL lokal di mode demo
        <img src={src} alt="" className={styles.photo} />
      ) : (
        <span>{initials(name)}</span>
      )}
      {children}
    </div>
  );
}
