import type { IconName } from "@/config/site";
import { Icon } from "./Icon";
import styles from "./EmptyState.module.css";

export function EmptyState({
  icon,
  title,
  children,
  action,
}: {
  icon: IconName;
  title: string;
  children?: React.ReactNode;
  action?: React.ReactNode;
}) {
  return (
    <div className={styles.empty}>
      <Icon name={icon} size={22} />
      <b>{title}</b>
      {children ? <p>{children}</p> : null}
      {action}
    </div>
  );
}

export function PageIntro({
  title,
  children,
  actions,
}: {
  title: React.ReactNode;
  children?: React.ReactNode;
  /** Kontrol di sisi kanan, sejajar judul + teks (turun ke bawah di HP). */
  actions?: React.ReactNode;
}) {
  return (
    <div className={styles.introRow}>
      <div className={styles.intro}>
        <h1>{title}</h1>
        {children ? <p>{children}</p> : null}
      </div>
      {actions ? <div className={styles.introActions}>{actions}</div> : null}
    </div>
  );
}
