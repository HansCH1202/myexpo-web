import { Head } from "@inertiajs/react";
import type { EventView } from "@/components/passport/PassportCard";
import { PageIntro } from "@/components/ui/EmptyState";
import { CategoryDivider } from "@/components/product/CategoryChips";
import introStyles from "./intro.module.css";
import { cx, ui } from "@/components/ui/Controls";
import { CountBadge, VoucherGrid } from "@/components/voucher/VoucherCard";
import { VoucherEmpty } from "@/components/voucher/VoucherEmpty";
import type { VoucherView } from "@/components/voucher/types";
import type { WrappedData } from "@/components/wrapped/WrappedPoster";
import { WrappedView } from "./Wrapped";

/**
 * Aktivitas pengunjung: Expo Wrapped (penuh, di bawah banner), lalu Voucher Drop
 * (#voucher, tujuan "Lihat selengkapnya" di Beranda & Jelajahi).
 */
export default function Aktivitas({
  event,
  vouchers,
  wrapped,
  username,
}: {
  event: EventView;
  vouchers: VoucherView[];
  wrapped: WrappedData | null;
  username: string | null;
}) {
  return (
    <>
      <Head title="Aktivitas" />
      <div className={introStyles.card}>
        <PageIntro title="Aktivitas">Lihat jejak expo-mu dan klaim voucher dari stan peserta.</PageIntro>
      </div>

      {wrapped && username ? (
        <>
          <CategoryDivider className={cx(introStyles.dividerEven, introStyles.dividerPassport)} />
          <div className={cx(ui.secH, introStyles.secRow)}>
            <h2 className={introStyles.secTitle}>Jejak expo-mu</h2>
          </div>
          <WrappedView event={event} wrapped={wrapped} username={username} />
        </>
      ) : null}

      <CategoryDivider className={cx(introStyles.dividerEven, !wrapped && introStyles.dividerPassport)} />
      <div id="voucher" className={cx(ui.secH, introStyles.secRow, introStyles.anchor)}>
        <span style={{ display: "inline-flex", alignItems: "center", gap: 8 }}>
          <h2 className={introStyles.secTitle}>Voucher Drop</h2>
          {vouchers.length ? <CountBadge count={vouchers.length} /> : null}
        </span>
      </div>
      {vouchers.length ? <VoucherGrid vouchers={vouchers} /> : <VoucherEmpty />}
    </>
  );
}
