import { usePage } from "@inertiajs/react";
import type { SellerPageProps } from "./types";
import s from "./seller.module.css";

/** Judul halaman penjual + label fase acara (sama seperti versi Next.js). */
export function SellerHeader({
  title,
  subtitle,
  actions,
  showPhase = true,
}: {
  title: string;
  subtitle?: string;
  showPhase?: boolean;
  actions?: React.ReactNode;
}) {
  const ev = usePage<SellerPageProps>().props.sellerEvent;
  const day = ev?.day ?? null;
  return (
    <header className={s.top}>
      <div>
        <h1>
          {title}
          {showPhase && day ? (
            <span className={s.phase} title={`Hari ${day} dari ${ev?.length}`}>
              Hari {day} acara
            </span>
          ) : null}
        </h1>
        {subtitle ? <p>{subtitle}</p> : null}
      </div>
      {actions ? <div className={s.topR}>{actions}</div> : null}
    </header>
  );
}
