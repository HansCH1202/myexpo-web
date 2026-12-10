
import { Link } from "@inertiajs/react";
import { Fragment } from "react";
import { usePage } from "@inertiajs/react";
import type { NavItem } from "@/config/site";
import { Icon } from "@/components/ui/Icon";
import styles from "./AppNav.module.css";

/**
 * Navigasi utama. Di HP tampil sebagai bar bawah (mudah dijangkau jempol),
 * di layar lebar (≥1024px) berubah menjadi menu samping.
 * `rootHref` adalah halaman induk yang hanya aktif bila URL persis sama.
 */
export function AppNav({
  items,
  rootHref,
  label,
  footer,
  header,
  floating = false,
}: {
  items: NavItem[];
  rootHref: string;
  label: string;
  footer?: React.ReactNode;
  /** Konten di atas menu samping (mis. logo), hanya layar lebar. */
  header?: React.ReactNode;
  /** Menu samping mengambang (lepas dari tepi layar), hanya layar lebar. */
  floating?: boolean;
}) {
  const pathname = usePage().url.split("?")[0];

  return (
    <nav className={[styles.nav, floating && styles.floating].filter(Boolean).join(" ")} aria-label={label}>
      {header ? <div className={styles.header}>{header}</div> : null}
      {items.map((item, i) => {
        const heading = item.group && item.group !== items[i - 1]?.group ? item.group : null;
        const active =
          item.href === rootHref ? pathname === rootHref : pathname === item.href || pathname.startsWith(item.href + "/");
        return (
          <Fragment key={item.href}>
          {heading ? <span className={styles.group}>{heading}</span> : null}
          <Link
            href={item.href}
            className={[styles.link, active && styles.active, item.desktopOnly && styles.desktopOnly]
              .filter(Boolean)
              .join(" ")}
            aria-current={active ? "page" : undefined}
          >
            <Icon name={item.icon} size={20} />
            <span>{item.label}</span>
          </Link>
          </Fragment>
        );
      })}
      {footer ? <div className={styles.footer}>{footer}</div> : null}
    </nav>
  );
}
