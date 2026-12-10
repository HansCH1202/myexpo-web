
import { useEffect, useRef } from "react";
import { Icon } from "./Icon";
import styles from "./Sheet.module.css";

/** Kelas bilah tombol sticky di bawah dialog. */
export const sheetFooter = styles.footer;

/**
 * Lembar detail (bottom sheet di HP, dialog di tengah di layar lebar).
 * Memakai elemen <dialog> bawaan browser: fokus terkunci di dalam,
 * tombol Esc menutup, dan pembaca layar mengenalinya sebagai dialog.
 */
export function Sheet({
  open,
  onClose,
  title,
  children,
  size = "lg",
}: {
  open: boolean;
  onClose: () => void;
  title: string;
  children: React.ReactNode;
  /** sm: form satu kolom (480px). md: form dua kolom (720px). Tinggi maks. 640px. */
  size?: "sm" | "md" | "lg";
}) {
  const ref = useRef<HTMLDialogElement>(null);

  useEffect(() => {
    const dialog = ref.current;
    if (!dialog) return;
    if (open && !dialog.open) dialog.showModal();
    if (!open && dialog.open) dialog.close();
  }, [open]);

  return (
    <dialog
      ref={ref}
      className={`${styles.sheet} ${size === "lg" ? "" : styles[size]}`}
      aria-label={title}
      onClose={onClose}
      onClick={(e) => {
        // Klik di luar isi (latar gelap) menutup lembar.
        if (e.target === ref.current) onClose();
      }}
    >
      {open ? (
        <div className={styles.body}>
          <button type="button" className={styles.close} onClick={onClose} aria-label="Tutup">
            <Icon name="x" />
          </button>
          {children}
        </div>
      ) : null}
    </dialog>
  );
}
