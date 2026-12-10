import { Head } from "@inertiajs/react";
import { PassportCard, type EventView, type PassportData } from "@/components/passport/PassportCard";
import { PageIntro } from "@/components/ui/EmptyState";
import { CategoryDivider } from "@/components/product/CategoryChips";
import introStyles from "./intro.module.css";
import { cx, ui } from "@/components/ui/Controls";
import { CountBadge, VoucherGrid } from "@/components/voucher/VoucherCard";
import { VoucherEmpty } from "@/components/voucher/VoucherEmpty";
import type { VoucherView } from "@/components/voucher/types";

/**
 * Aktivitas pengunjung. Kuis, badge, dan voucher panitia (P2) menyusul;
 * saat ini: Passport + Voucher Drop dari stan peserta.
 */
export default function Aktivitas({
  event,
  passport,
  vouchers,
}: {
  event: EventView;
  passport: PassportData;
  vouchers: VoucherView[];
}) {
  return (
    <>
      <Head title="Aktivitas" />
      <div className={introStyles.card}>
        <PageIntro title="Aktivitas">Kumpulkan stamp di Passport dan klaim voucher dari stan peserta.</PageIntro>
      </div>

      {/* Pemisah hias antar-bagian; di HP 24px ke section atas, 14px ke judul Passport. */}
      <CategoryDivider className={cx(introStyles.dividerEven, introStyles.dividerPassport)} />

      <div className={cx(ui.secH, introStyles.secRow)}>
        <h2 className={introStyles.secTitle}>Passport</h2>
      </div>
      <PassportCard passport={passport} event={event} />

      <CategoryDivider className={introStyles.dividerEven} />

      <div className={cx(ui.secH, introStyles.secRow)}>
        <span style={{ display: "inline-flex", alignItems: "center", gap: 8 }}>
          <h2 className={introStyles.secTitle}>Voucher Drop</h2>
          {vouchers.length ? <CountBadge count={vouchers.length} /> : null}
        </span>
      </div>
      {vouchers.length ? <VoucherGrid vouchers={vouchers} /> : <VoucherEmpty />}
    </>
  );
}
