import { Head, router } from "@inertiajs/react";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { useState } from "react";
import { EmptyCard } from "@/components/product/EmptyCard";
import { cx, ui } from "@/components/ui/Controls";
import { Field, form, parseRupiah } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { DateTimePicker } from "@/components/ui/DateTimePicker";
import { Sheet, sheetFooter } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import { formatNumber, formatRupiah } from "@/lib/format";
import { formatTime } from "@/lib/time";
import { voucherBenefit } from "@/lib/voucher-rules";
import type { Voucher } from "@/lib/types";
import { PencilIcon, TrashIcon } from "./parts/ActionIcons";
import { SellerHeader } from "./parts/SellerHeader";
import { VoucherStatusTag, voucherStatus } from "./parts/VoucherStatusTag";
import { firstError } from "./parts/upload";
import k from "./parts/seller.module.css";
import vm from "./parts/voucher.module.css";

type SellerVoucher = Voucher & { redeemed: number };
/** sellingEnd: hari jualan terakhir stan ini pukul 13.30 WIB (ISO UTC), batas klaim & tebus. */
type Props = { vouchers: SellerVoucher[]; live: boolean; sellingEnd: string };

/** "8 Nov 09.00" (WIB) untuk info singkat di kartu voucher. */
function shortDate(iso: string) {
  const d = new Date(iso);
  const day = new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "short", timeZone: "Asia/Jakarta" }).format(d);
  return `${day} ${formatTime(iso)}`;
}

/** ISO → nilai <input type="datetime-local"> dalam WIB. */
function toLocalInput(iso: string) {
  const d = new Date(new Date(iso).getTime() + 7 * 3600_000);
  return d.toISOString().slice(0, 16);
}
/** Nilai datetime-local (dianggap WIB) → ISO. */
function fromLocalInput(value: string) {
  return new Date(`${value}:00+07:00`).toISOString();
}

export default function VoucherPage({ vouchers, sellingEnd }: Props) {
  const [confirm, confirmDialog] = useConfirm();
  const toast = useToast();
  const [editing, setEditing] = useState<SellerVoucher | "new" | null>(null);

  return (
    <>
      <Head title="Voucher" />
      <SellerHeader
        title="Voucher Drop"
        showPhase={false}
        actions={
          <button
            type="button"
            className={cx(ui.btn, ui.solid)}
            onClick={() => setEditing("new")}
          >
            <Icon name="plus" size={14} />
            Buat voucher
          </button>
        }
      />
      <section className={k.board}>
        <div className={vm.grid}>
          {vouchers.length ? (
            vouchers.map((v) => {
              const off = !v.isActive;
              const pct = v.quota > 0 ? Math.min(v.claimedCount / v.quota, 1) * 100 : 0;
              return (
                <section key={v.id} className={cx(k.card, k.pad, vm.card)}>
                  {/* Saat nonaktif, isi kartu dipudarkan; tombol Aktifkan tetap jelas. */}
                  <div className={cx(vm.body, off && vm.off)}>
                    <div className={k.cardH}>
                      <h3 className={vm.title}>{v.title}</h3>
                      <span className={k.highlights}>
                        <VoucherStatusTag status={voucherStatus(v)} />
                      </span>
                    </div>
                    <div className={vm.info}>
                      <div>
                        <span>
                          <Icon name="ticket" size={16} />
                          Potongan
                        </span>
                        <b className="num">{v.discountType === "amount" ? formatRupiah(v.discountValue) : voucherBenefit(v)}</b>
                      </div>
                      <div>
                        <span>
                          <Icon name="cal" size={16} />
                          Masa drop
                        </span>
                        <b className="num">
                          {shortDate(v.claimStartsAt)} – {shortDate(v.claimEndsAt)}
                        </b>
                      </div>
                      <div>
                        <span>
                          <Icon name="clock" size={16} />
                          Penebusan
                        </span>
                        <b className="num">s.d. {shortDate(v.redeemUntil)}</b>
                      </div>
                    </div>
                    <div className={vm.bar} role="presentation">
                      <span style={{ width: `${pct}%` }} />
                    </div>
                  </div>
                  <div className={vm.foot}>
                    <div className={cx(k.vSub, off && vm.off)}>
                      <span className="num">
                        <b>{formatNumber(v.redeemed)}</b> ditebus
                      </span>
                      <i className={k.vSep} aria-hidden="true" />
                      <span className="num">
                        <b>{formatNumber(v.claimedCount)}</b>/{formatNumber(v.quota)} diklaim
                      </span>
                    </div>
                    <div className={form.actions}>
                      <button
                        type="button"
                        className={cx(ui.btn, ui.sm, off && ui.solid)}
                        onClick={() =>
                          router.patch(`/penjual/voucher/${v.id}/aktif`, { is_active: !v.isActive }, { preserveScroll: true })
                        }
                      >
                        {v.isActive ? "Nonaktifkan" : "Aktifkan"}
                      </button>
                      <button
                        type="button"
                        className={cx(ui.btn, ui.sm, off && vm.off)}
                        onClick={() => setEditing(v)}
                      >
                        <PencilIcon />
                        Ubah
                      </button>
                      <button
                        type="button"
                        className={cx(ui.btn, ui.sm, k.danger)}
                        disabled={v.claimedCount > 0}
                        title={
                          v.claimedCount > 0
                            ? "Sudah diklaim pengunjung, tidak bisa dihapus. Nonaktifkan saja."
                            : "Hapus voucher"
                        }
                        onClick={async () => {
                          const ok = await confirm({
                            title: "Hapus voucher?",
                            message: `“${v.title}” dihapus dan tidak tampil lagi di Voucher Drop.`,
                            confirmLabel: "Hapus",
                            danger: true,
                          });
                          if (!ok) return;
                          router.delete(`/penjual/voucher/${v.id}`, { preserveScroll: true });
                        }}
                      >
                        <TrashIcon />
                        Hapus
                      </button>
                    </div>
                  </div>
                </section>
              );
            })
          ) : (
            <div className={vm.emptyWide}>
              <EmptyCard
                art="ticket"
                title="Belum ada Voucher Drop"
                primary={{ label: "Buat voucher", icon: "plus", onClick: () => setEditing("new") }}
              >
                Voucher membantu menarik pengunjung ke stan. Tidak wajib.
              </EmptyCard>
            </div>
          )}
        </div>
      </section>

      <Sheet
        open={editing !== null}
        onClose={() => setEditing(null)}
        title="Form voucher"
        size="sm"
      >
        {editing !== null ? (
          <VoucherForm
            key={editing === "new" ? "new" : editing.id}
            voucher={editing === "new" ? null : editing}
            sellingEnd={sellingEnd}
            onDone={() => setEditing(null)}
            onError={(m) => toast(m)}
          />
        ) : null}
      </Sheet>
      {confirmDialog}
    </>
  );
}

function VoucherForm({
  voucher,
  sellingEnd,
  onDone,
  onError,
}: {
  voucher: SellerVoucher | null;
  sellingEnd: string;
  onDone: () => void;
  onError: (m: string) => void;
}) {
  const [busy, setBusy] = useState(false);
  const locked = (voucher?.claimedCount ?? 0) > 0;
  const now = new Date();
  const [title, setTitle] = useState(voucher?.title ?? "");
  // Voucher Drop penjual hanya berupa potongan harga (Rupiah).
  const [value, setValue] = useState(voucher ? String(voucher.discountValue) : "");
  const [quota, setQuota] = useState(voucher ? String(voucher.quota) : "");
  const [start, setStart] = useState(
    toLocalInput(voucher?.claimStartsAt ?? now.toISOString()),
  );
  const [end, setEnd] = useState(
    toLocalInput(voucher?.claimEndsAt ?? sellingEnd),
  );
  const [redeem, setRedeem] = useState(
    toLocalInput(voucher?.redeemUntil ?? sellingEnd),
  );
  const keepOld = locked;
  const input = cx(form.input, form.body);

  return (
    <form
      className={form.form}
      onSubmit={(e) => {
        e.preventDefault();
        const data = {
          title: keepOld ? voucher!.title : title,
          terms: voucher?.terms ?? "",
          discount_value: keepOld ? voucher!.discountValue : parseRupiah(value),
          quota: parseRupiah(quota),
          claim_starts_at: locked ? voucher!.claimStartsAt : fromLocalInput(start),
          claim_ends_at: fromLocalInput(end),
          redeem_until: fromLocalInput(redeem),
        };
        const options = {
          preserveScroll: true,
          onStart: () => setBusy(true),
          onFinish: () => setBusy(false),
          onSuccess: (page: { props: unknown }) => {
            if (!(page.props as { notice?: { error?: string | null } }).notice?.error) onDone();
          },
          onError: (errors: Record<string, string>) => onError(firstError(errors) ?? "Voucher belum tersimpan."),
        };
        if (voucher) router.put(`/penjual/voucher/${voucher.id}`, data, options);
        else router.post("/penjual/voucher", data, options);
      }}
    >
      <h2>{voucher ? "Ubah voucher" : "Buat Voucher Drop"}</h2>
      {locked ? (
        <p className={cx(ui.note, vm.lockNote)}>Sudah ada yang klaim: judul, potongan, dan waktu mulai dikunci.</p>
      ) : null}
      <Field label="Judul">
        {(id) => (
          <input
            id={id}
            className={input}
            value={title}
            maxLength={80}
            required
            disabled={locked}
            placeholder="Contoh: Potongan Rp5.000 Es Kopi Susu Aren"
            onChange={(e) => setTitle(e.target.value)}
          />
        )}
      </Field>
      <Field label="Potongan (Rp)">
        {(id) => (
          <input
            id={id}
            className={input}
            inputMode="numeric"
            value={value}
            disabled={locked}
            required
            placeholder="Contoh: 5000"
            onChange={(e) => setValue(e.target.value.replace(/[^\d]/g, ""))}
          />
        )}
      </Field>
      <Field label="Kuota">
        {(id) => (
          <input
            id={id}
            className={input}
            inputMode="numeric"
            value={quota}
            required
            placeholder="Contoh: 50"
            onChange={(e) => setQuota(e.target.value.replace(/[^\d]/g, ""))}
          />
        )}
      </Field>
      <Field label="Klaim dibuka (WIB)">
        {(id) => (
          <DateTimePicker
            id={id}
            value={start}
            disabled={locked}
            onChange={setStart}
          />
        )}
      </Field>
      <Field label="Klaim ditutup (WIB)">
        {(id) => (
          <DateTimePicker
            id={id}
            value={end}
            onChange={setEnd}
          />
        )}
      </Field>
      <Field label="Batas penebusan di stan (WIB)">
        {(id) => (
          <DateTimePicker
            id={id}
            value={redeem}
            onChange={setRedeem}
          />
        )}
      </Field>
      <div className={sheetFooter}>
        <button type="submit" className={cx(ui.btn, ui.solid)} disabled={busy}>
          Simpan
        </button>
      </div>
    </form>
  );
}
