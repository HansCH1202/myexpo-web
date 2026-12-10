import { Head, router, useHttp } from "@inertiajs/react";
import { useConfirm } from "@/components/ui/ConfirmDialog";
import { useEffect, useRef, useState } from "react";
import { PageIntro } from "@/components/ui/EmptyState";
import { EmptyCard } from "@/components/product/EmptyCard";
import productStyles from "@/components/product/product.module.css";
import { StickerTag } from "@/components/product/StickerTag";
import { cx, Pill, ui } from "@/components/ui/Controls";
import { form } from "@/components/ui/Field";
import { Icon } from "@/components/ui/Icon";
import { formatNumber } from "@/lib/format";
import s from "@/Pages/Penjual/parts/seller.module.css";
import { Sheet } from "@/components/ui/Sheet";
import { useToast } from "@/components/ui/Toast";
import type { AppRole } from "@/lib/types";
import styles from "./admin.module.css";
import { Credential } from "./parts/Credential";

type Account = {
  id: string;
  username: string;
  displayName: string | null;
  role: AppRole;
  standCode: string | null;
  businessName: string | null;
  mustChangePassword: boolean;
  logoUrl: string | null;
  color: string;
};

type Props = {
  canEdit: boolean;
  meId: string;
  query: string;
  hasMore: boolean;
  counts: Partial<Record<AppRole, number>>;
  users: Account[];
};

export default function Pengguna({ canEdit, meId, query, hasMore, counts, users }: Props) {
  const [confirm, confirmDialog] = useConfirm();
  const toast = useToast();
  const http = useHttp({});
  const [search, setSearch] = useState(query);
  const [reset, setReset] = useState<{ username: string; password: string } | null>(null);
  const first = useRef(true);

  // Cari di server (data akun tidak dikirim semua ke browser).
  useEffect(() => {
    if (first.current) {
      first.current = false;
      return;
    }
    const t = setTimeout(() => {
      router.get("/admin/pengguna", search.trim() ? { q: search.trim() } : {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
      });
    }, 300);
    return () => clearTimeout(t);
  }, [search]);

  const resetPassword = async (u: Account) => {
    const ok = await confirm({
      title: `Reset password ${u.username}?`,
      message: "Password lama tidak berlaku lagi dan akun ini keluar dari semua perangkat.",
      confirmLabel: "Reset password",
      danger: true,
    });
    if (!ok) return;
    http
      .post(`/admin/pengguna/${u.id}/reset-password`, {
        onSuccess: (res) => {
          setReset(res as { username: string; password: string });
          router.reload({ only: ["users"] });
        },
        onError: (errors) => toast(Object.values(errors)[0] ?? "Gagal mereset password", "info"),
      })
      .catch(() => toast("Gagal mereset password. Muat ulang halaman lalu coba lagi.", "info"));
  };

  return (
    <>
      <Head title="Daftar Akun" />
      <PageIntro
        title={
          <span className={styles.titleRow}>
            Daftar Akun
            <span className={cx(s.count, "num")} title="Jumlah akun penjual">
              {formatNumber(counts.seller ?? 0)}
            </span>
          </span>
        }
      />
      <label className={styles.search}>
        <Icon name="search" />
        <span className="visually-hidden">Cari akun penjual</span>
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder="Cari username, nama brand, atau kode stan"
          autoComplete="off"
          enterKeyHint="search"
        />
      </label>
      {users.length ? (
        <ul className={styles.list}>
          {users.map((u) => (
            <li key={u.id} className={styles.item}>
              <div className={styles.brand}>
                {/* Sama dengan kartu brand di Daftar Bisnis: logo + kode stan, nama & username. */}
                <span className={styles.logoWrap} style={{ "--c": `var(--${u.color})` } as React.CSSProperties}>
                  <span className={styles.logo}>
                    {u.logoUrl ? <img src={u.logoUrl} alt="" /> : (u.businessName ?? u.username).slice(0, 2).toUpperCase()}
                  </span>
                  {u.standCode ? (
                    <span className={cx(styles.logoTag, productStyles.tagOnLogo, "num")}>
                      <StickerTag color={u.color}>{u.standCode}</StickerTag>
                    </span>
                  ) : null}
                </span>
                <span className={styles.brandText}>
                  <b>{u.businessName ?? u.displayName ?? u.username}</b>
                  <small>{u.username}</small>
                </span>
              </div>
              {u.mustChangePassword ? <Pill color="orange">Wajib ganti password</Pill> : null}
              {canEdit && u.id !== meId ? (
                <button type="button" className={cx(ui.btn, ui.sm)} disabled={http.processing} onClick={() => resetPassword(u)}>
                  Reset password
                </button>
              ) : null}
            </li>
          ))}
        </ul>
      ) : search.trim() ? (
        <EmptyCard
          art="search"
          title="Akun tidak ditemukan"
          primary={{ label: "Hapus pencarian", icon: "x", onClick: () => setSearch("") }}
        >
          Tidak ada akun penjual yang cocok dengan “{search.trim()}”. Coba username, nama brand, atau kode stan lain.
        </EmptyCard>
      ) : (
        <EmptyCard art="store" title="Belum ada akun penjual">
          Akun penjual dibuat saat brand didaftarkan di Daftar Bisnis.
        </EmptyCard>
      )}
      {hasMore ? <p className={ui.note}>Menampilkan 100 akun pertama. Ketik username untuk mencari yang lain.</p> : null}

      <Sheet open={reset !== null} onClose={() => setReset(null)} title="Password baru" size="sm">
        {reset ? (
          <div className={form.form}>
            <h2>Password sementara</h2>
            <Credential username={reset.username} password={reset.password} />
            <p className={ui.note}>
              Tunjukkan langsung ke pemilik akun, jangan dikirim lewat chat. Hanya tampil sekali; pemilik akun wajib
              menggantinya saat masuk.
            </p>
          </div>
        ) : null}
      </Sheet>
      {confirmDialog}
    </>
  );
}
