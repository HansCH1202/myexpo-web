import { Head } from "@inertiajs/react";
import { EmptyState, PageIntro } from "@/components/ui/EmptyState";
import { cx, Pill, QuotaBar, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { formatNumber, formatRupiah } from "@/lib/format";
import { formatTime } from "@/lib/time";
import styles from "./admin.module.css";
import vm from "./voucher.module.css";

type BadgeVoucher = {
  id: string;
  title: string;
  discountValue: number;
  minPurchase: number;
  requiredBadges: number;
  quota: number;
  claimedCount: number;
  isActive: boolean;
  redeemed: number;
};

type Props = {
  vouchers: BadgeVoucher[];
  perStand: { standCode: string | null; name: string; uses: number; total: number }[];
  total: number;
  history: { id: string; createdAt: string; subtotal: number; badgeDiscount: number; standCode: string | null; name: string; title: string }[];
};

/**
 * Voucher panitia (hasil tukar badge): kartu + metrik, lalu rekap di stan mana saja
 * voucher dipakai sebagai dasar penggantian dana. Membuat voucher menyusul (P2).
 */
export default function Voucher({ vouchers, perStand, total, history }: Props) {
  return (
    <>
      <Head title="Voucher panitia" />
      <PageIntro title="Voucher panitia">
        Ditukar pengunjung dengan badge dan berlaku di semua stan. Potongannya diganti panitia ke penjual.
      </PageIntro>

      {vouchers.length ? (
        <div className={vm.grid}>
          {vouchers.map((v) => {
            const soldOut = v.claimedCount >= v.quota;
            return (
              <section key={v.id} className={cx(vm.card, vm.pad)}>
                <div className={vm.body}>
                  <div className={vm.cardH}>
                    <h3>{v.title}</h3>
                    <Pill color={!v.isActive ? "muted" : soldOut ? "orange" : "up"} dot>
                      {!v.isActive ? "Nonaktif" : soldOut ? "Kuota habis" : "Aktif"}
                    </Pill>
                  </div>
                  <div className={vm.info}>
                    <div>
                      <span>
                        <Icon name="ticket" size={13} />
                        Potongan
                      </span>
                      <b className="num">{formatRupiah(v.discountValue)}</b>
                    </div>
                    <div>
                      <span>
                        <Icon name="cash" size={13} />
                        Min. belanja
                      </span>
                      <b className="num">{formatRupiah(v.minPurchase)}</b>
                    </div>
                    <div>
                      <span>
                        <Icon name="badge" size={13} />
                        Syarat
                      </span>
                      <b className="num">{v.requiredBadges} badge</b>
                    </div>
                  </div>
                  <div className={vm.counts}>
                    <span className="num">
                      <b>{formatNumber(v.redeemed)}</b> dipakai
                    </span>
                    <span className={vm.dot} />
                    <span className="num">
                      <b>{formatNumber(v.claimedCount)}</b>/{formatNumber(v.quota)} ditukar
                    </span>
                  </div>
                  <QuotaBar value={v.claimedCount} max={v.quota} color="teal" />
                </div>
              </section>
            );
          })}
        </div>
      ) : (
        <EmptyState icon="ticket" title="Belum ada voucher panitia">
          Voucher panitia dibuat bersama fitur kuis &amp; badge.
        </EmptyState>
      )}

      <div className={ui.secH}>
        <h2>Rekap per stan</h2>
        <span className={ui.note}>
          Total diganti panitia: <b className="num">{formatRupiah(total)}</b>
        </span>
      </div>
      {perStand.length ? (
        <div className={styles.tableWrap}>
          <table className={styles.table}>
            <thead>
              <tr>
                <th>Stan</th>
                <th className={styles.n}>Dipakai</th>
                <th className={styles.n}>Diganti panitia</th>
              </tr>
            </thead>
            <tbody>
              {perStand.map((r) => (
                <tr key={`${r.standCode}-${r.name}`}>
                  <td>
                    <span className="num">{r.standCode ?? "—"}</span> · {r.name}
                  </td>
                  <td className={`${styles.n} num`}>{formatNumber(r.uses)}</td>
                  <td className={`${styles.n} num`}>{formatRupiah(r.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      ) : (
        <EmptyState icon="ticket" title="Belum ada voucher panitia yang dipakai" />
      )}

      {history.length ? (
        <>
          <div className={ui.secH}>
            <h2>Riwayat pemakaian</h2>
          </div>
          <div className={styles.tableWrap}>
            <table className={styles.table}>
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>Stan</th>
                  <th>Voucher</th>
                  <th className={styles.n}>Belanja</th>
                  <th className={styles.n}>Potongan</th>
                </tr>
              </thead>
              <tbody>
                {history.map((h) => (
                  <tr key={h.id}>
                    <td className="num">{formatTime(h.createdAt)}</td>
                    <td>
                      <span className="num">{h.standCode ?? "—"}</span> · {h.name}
                    </td>
                    <td>{h.title}</td>
                    <td className={`${styles.n} num`}>{formatRupiah(h.subtotal)}</td>
                    <td className={`${styles.n} num`}>{formatRupiah(h.badgeDiscount)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </>
      ) : null}
    </>
  );
}
