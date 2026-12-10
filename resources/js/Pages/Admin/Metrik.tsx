import { Head, Link } from "@inertiajs/react";
import productStyles from "@/components/product/product.module.css";
import { StickerTag } from "@/components/product/StickerTag";
import { cx, Pill, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { PeriodBoard, SalesCell, type Highlights, type Period, type Sales } from "@/Pages/Penjual/parts/Metrics";
import styles from "./admin.module.css";

type Props = {
  business: {
    id: string;
    name: string;
    slug: string;
    standCode: string | null;
    isHidden: boolean;
    logoUrl: string | null;
  };
  color: string;
  live: boolean;
  period: Period;
  highlights: Highlights;
  sales: Sales;
};

/**
 * Metrik satu brand untuk admin & koordinator: kartu KPI, grafik aktivitas, dan riwayat
 * transaksi hari ini, sama dengan dashboard penjualnya. Hanya lihat (dibaca READ ONLY di server).
 */
export default function Metrik({ business: b, color, live, period, highlights, sales }: Props) {
  return (
    <>
      <Head title={`Metrik ${b.name}`} />
      <div className={styles.metricsHead}>
        <Link href="/admin" className={cx(ui.btn, ui.sm)}>
          <Icon name="left" size={14} />
          Daftar Bisnis
        </Link>
        <div className={styles.brand}>
          <span className={styles.logoWrap} style={{ "--c": `var(--${color})` } as React.CSSProperties}>
            <span className={styles.logo}>
              {b.logoUrl ? <img src={b.logoUrl} alt="" /> : b.name.slice(0, 2).toUpperCase()}
            </span>
            {b.standCode ? (
              <span className={cx(styles.logoTag, productStyles.tagOnLogo, "num")}>
                <StickerTag color={color}>{b.standCode}</StickerTag>
              </span>
            ) : null}
          </span>
          <span className={styles.brandText}>
            <b>{b.name}</b>
            <small>Hanya lihat · angka sama dengan dashboard penjual</small>
          </span>
          {b.isHidden ? <Pill color="down">Disembunyikan</Pill> : null}
        </div>
      </div>

      <PeriodBoard
        title="Metrik"
        href={`/admin/bisnis/${b.id}/metrik`}
        period={period}
        live={live}
        highlights={highlights}
      />

      <div className={styles.metricsSales}>
        <SalesCell live={live} sales={sales} title="Riwayat Transaksi Hari Ini" kasirHref={null} />
      </div>
    </>
  );
}
