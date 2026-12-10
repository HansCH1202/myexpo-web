import type { IconName } from "@/config/site";
import pv from "@/components/business/profile.module.css";
import avatar from "@/components/layout/avatar.module.css";
import { cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import styles from "./authCard.module.css";

/**
 * Kartu halaman Masuk, Daftar, dan Ganti password: konsep sama dengan halaman Akun.
 * Kartu putih di tengah layar di atas latar gradasi biru + grid, ikon kotak bergaya Passport
 * di atas judul. Bila isinya lebih tinggi dari layar, halaman tetap bisa digulir.
 */
export function AuthCard({
  icon,
  title,
  description,
  children,
  footer,
}: {
  icon: IconName;
  title: string;
  description: React.ReactNode;
  children: React.ReactNode;
  /** Tautan di bawah kartu (mis. kembali ke beranda). */
  footer?: React.ReactNode;
}) {
  return (
    <section className={cx(pv.card, styles.hero)}>
      <div className={cx(pv.inner, styles.inner)}>
        <span className={cx(styles.icon, avatar.box)} aria-hidden="true">
          <Icon name={icon} size={28} />
        </span>
        <div className={styles.who}>
          <h1>{title}</h1>
          <p>{description}</p>
        </div>
        {children}
      </div>
      {footer ? <div className={styles.footer}>{footer}</div> : null}
    </section>
  );
}

export { styles as authStyles };
