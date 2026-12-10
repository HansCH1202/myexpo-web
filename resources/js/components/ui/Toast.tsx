
import { createContext, useCallback, useContext, useRef, useState } from "react";
import type { IconName } from "@/config/site";
import { Icon } from "./Icon";
import styles from "./Toast.module.css";

type ToastFn = (message: string, icon?: IconName) => void;
const ToastContext = createContext<ToastFn>(() => {});

export function ToastProvider({ children }: { children: React.ReactNode }) {
  const [toast, setToast] = useState<{ message: string; icon: IconName; id: number } | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);

  const show = useCallback<ToastFn>((message, icon = "check") => {
    if (timer.current) clearTimeout(timer.current);
    setToast({ message, icon, id: Date.now() });
    timer.current = setTimeout(() => setToast(null), 2600);
  }, []);

  return (
    <ToastContext value={show}>
      {children}
      <div className={styles.region} role="status" aria-live="polite">
        {toast ? (
          <div key={toast.id} className={styles.toast}>
            <Icon name={toast.icon} size={15} />
            {toast.message}
          </div>
        ) : null}
      </div>
    </ToastContext>
  );
}

/** Tampilkan pesan singkat di bawah layar. */
export function useToast() {
  return useContext(ToastContext);
}
