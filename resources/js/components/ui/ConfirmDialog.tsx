import { useCallback, useRef, useState } from "react";
import { cx, ui } from "./Controls";
import { Icon } from "./Icon";
import { Sheet, sheetFooter } from "./Sheet";
import styles from "./confirm.module.css";

type ConfirmOptions = {
  title: string;
  message: React.ReactNode;
  /** Teks tombol setuju. Bawaan: "Ya, lanjutkan". */
  confirmLabel?: string;
  /** Tombol setuju berwarna merah (hapus, reset). */
  danger?: boolean;
};

/**
 * Pengganti window.confirm dengan dialog aplikasi.
 * Pakai: `const [confirm, dialog] = useConfirm();` lalu `if (!(await confirm({...}))) return;`
 * dan taruh `{dialog}` di JSX halaman.
 */
export function useConfirm(): [(options: ConfirmOptions) => Promise<boolean>, React.ReactNode] {
  const [options, setOptions] = useState<ConfirmOptions | null>(null);
  const resolver = useRef<((ok: boolean) => void) | null>(null);

  const confirm = useCallback((next: ConfirmOptions) => {
    resolver.current?.(false);
    setOptions(next);
    return new Promise<boolean>((resolve) => {
      resolver.current = resolve;
    });
  }, []);

  const finish = (ok: boolean) => {
    resolver.current?.(ok);
    resolver.current = null;
    setOptions(null);
  };

  const dialog = (
    <Sheet open={options !== null} onClose={() => finish(false)} title={options?.title ?? "Konfirmasi"} size="sm">
      {options ? (
        <div className={styles.box}>
          <span className={cx(styles.icon, options.danger && styles.iconDanger)}>
            <Icon name={options.danger ? "trash" : "info"} size={20} />
          </span>
          <h2 className={styles.title}>{options.title}</h2>
          <div className={styles.message}>{options.message}</div>
          <div className={sheetFooter}>
            <div className={styles.buttons}>
              <button type="button" className={ui.btn} onClick={() => finish(false)}>
                Batal
              </button>
              <button
                type="button"
                className={cx(ui.btn, options.danger ? styles.danger : ui.solid)}
                onClick={() => finish(true)}
                autoFocus
              >
                {options.confirmLabel ?? "Ya, lanjutkan"}
              </button>
            </div>
          </div>
        </div>
      ) : null}
    </Sheet>
  );

  return [confirm, dialog];
}
