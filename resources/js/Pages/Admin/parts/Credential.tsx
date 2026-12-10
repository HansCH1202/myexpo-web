import { cx, ui } from "@/components/ui/Controls";
import { useToast } from "@/components/ui/Toast";
import styles from "../admin.module.css";

/** Username + password sementara. Hanya ada di memori halaman ini; tidak disimpan di mana pun. */
export function Credential({ username, password }: { username: string; password: string }) {
  const toast = useToast();
  return (
    <div className={styles.credential}>
      <span>
        Username: <code>{username}</code>
      </span>
      <span>
        Password sementara: <code>{password}</code>
      </span>
      <button
        type="button"
        className={cx(ui.btn, ui.sm)}
        onClick={() =>
          navigator.clipboard
            ?.writeText(`Username: ${username}\nPassword sementara: ${password}`)
            .then(() => toast("Disalin"))
            .catch(() => toast("Tidak bisa menyalin, catat manual", "info"))
        }
      >
        Salin
      </button>
    </div>
  );
}
