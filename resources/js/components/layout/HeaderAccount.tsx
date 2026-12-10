import { Link, usePage } from "@inertiajs/react";
import { Icon } from "@/components/ui/Icon";
import avatar from "./avatar.module.css";
import styles from "./HeaderAccount.module.css";

/** Tombol kanan header pengunjung: pindai, wishlist, dan akun (atau tombol masuk). */
export function HeaderAccount() {
  const user = usePage().props.auth.user;
  const name = user?.displayName || user?.username;

  return (
    <>
      <Link href="/pindai" className={styles.icon} aria-label="Pindai QR check-in">
        <Icon name="scan" />
      </Link>
      <Link href="/wishlist" className={styles.icon} aria-label="Wishlist">
        <Icon name="heart" />
      </Link>
      {user ? (
        <Link href="/akun" className={styles.acct}>
          <span className={`${styles.av} ${avatar.box}`} aria-hidden="true">
            {name?.[0]?.toUpperCase()}
          </span>
          <b>{name}</b>
        </Link>
      ) : (
        <Link href="/masuk" className={styles.acct}>
          <b>Masuk</b>
        </Link>
      )}
    </>
  );
}

/** Tombol kanan header penjual/admin: nama akun + keluar. */
export function HeaderLogout() {
  const user = usePage().props.auth.user;
  return (
    <>
      <span className={styles.acct}>
        <b>{user?.displayName || user?.username}</b>
      </span>
      <Link href="/keluar" method="post" as="button" className={styles.acct}>
        <b>Keluar</b>
      </Link>
    </>
  );
}
