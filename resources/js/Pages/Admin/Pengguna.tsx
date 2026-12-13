import { Head, Link, router, useHttp } from "@inertiajs/react";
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
import { formatDate } from "@/lib/time";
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
  joinedAt: string | null;
};

type Kind = "seller" | "visitor";
type Pagination = { page: number; lastPage: number; total: number; perPage: number };

/** Teks yang berbeda antara Daftar Akun (penjual) dan Daftar Pengunjung. */
const copy: Record<Kind, { title: string; path: string; search: string; placeholder: string; empty: string; none: string; noneHint: string }> = {
  seller: {
    title: "Daftar Akun",
    path: "/admin/pengguna",
    search: "Cari akun penjual",
    placeholder: "Cari username, nama brand, atau kode stan",
    empty: "Coba username, nama brand, atau kode stan lain.",
    none: "Belum ada akun penjual",
    noneHint: "Akun penjual dibuat saat brand didaftarkan di Daftar Bisnis.",
  },
  visitor: {
    title: "Daftar Pengunjung",
    path: "/admin/pengunjung",
    search: "Cari akun pengunjung",
    placeholder: "Cari username atau nama",
    empty: "Coba username atau nama lain.",
    none: "Belum ada akun pengunjung",
    noneHint: "Akun pengunjung dibuat sendiri oleh pengunjung lewat halaman Daftar.",
  },
};

type Props = {
  canEdit: boolean;
  meId: string;
  kind: Kind;
  query: string;
  pagination: Pagination;
  counts: Partial<Record<AppRole, number>>;
  users: Account[];
};

export default function Pengguna({ kind, canEdit, meId, query, pagination, counts, users }: Props) {
  const text = copy[kind];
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
      router.get(text.path, search.trim() ? { q: search.trim() } : {}, {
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
      <Head title={text.title} />
      <PageIntro
        title={
          <span className={styles.titleRow}>
            {text.title}
            <span className={cx(s.count, "num")} title={kind === "seller" ? "Jumlah akun penjual" : "Jumlah akun pengunjung"}>
              {formatNumber(counts[kind] ?? 0)}
            </span>
          </span>
        }
      />
      <label className={styles.search}>
        <Icon name="search" />
        <span className="visually-hidden">{text.search}</span>
        <input
          type="search"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          placeholder={text.placeholder}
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
                  <small>
                    {u.username}
                    {kind === "visitor" && u.joinedAt ? ` · daftar ${formatDate(u.joinedAt)}` : ""}
                  </small>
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
          Tidak ada akun yang cocok dengan “{search.trim()}”. {text.empty}
        </EmptyCard>
      ) : (
        <EmptyCard art={kind === "seller" ? "store" : "search"} title={text.none}>
          {text.noneHint}
        </EmptyCard>
      )}
      <Pager path={text.path} query={query} pagination={pagination} />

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

function pageHref(path: string, query: string, page: number) {
  const params = new URLSearchParams();
  if (query) params.set("q", query);
  if (page > 1) params.set("halaman", String(page));
  const qs = params.toString();
  return qs ? `${path}?${qs}` : path;
}

/** Nomor halaman yang ditampilkan: awal, akhir, dan tetangga halaman aktif; sisanya "…". */
function pageNumbers(page: number, last: number): (number | "gap")[] {
  const wanted = [...new Set([1, last, page - 1, page, page + 1])].filter((n) => n >= 1 && n <= last).sort((a, b) => a - b);
  const out: (number | "gap")[] = [];
  wanted.forEach((n, i) => {
    if (i > 0 && n - wanted[i - 1] > 1) out.push("gap");
    out.push(n);
  });
  return out;
}

/** 100 akun per halaman; pagination hanya tampil bila lebih dari 1 halaman. */
function Pager({ path, query, pagination }: { path: string; query: string; pagination: Pagination }) {
  const { page, lastPage, total, perPage } = pagination;
  if (lastPage <= 1) return null;
  const from = (page - 1) * perPage + 1;
  const to = Math.min(page * perPage, total);
  const step = (target: number, label: string, flip: boolean) =>
    target >= 1 && target <= lastPage ? (
      <Link href={pageHref(path, query, target)} className={cx(styles.pagerStep, flip && styles.flip)} aria-label={label} preserveScroll={false}>
        <Icon name="right" size={16} />
      </Link>
    ) : (
      <span className={cx(styles.pagerStep, flip && styles.flip)} aria-hidden="true">
        <Icon name="right" size={16} />
      </span>
    );

  return (
    <nav className={styles.pager} aria-label="Halaman akun">
      <div className={styles.pagerBar}>
        <small className={cx(styles.pagerInfo, "num")}>
          {formatNumber(from)}–{formatNumber(to)} dari {formatNumber(total)}
        </small>
        {step(page - 1, "Halaman sebelumnya", true)}
        {pageNumbers(page, lastPage).map((n, i) =>
          n === "gap" ? (
            <span key={`gap${i}`} className={styles.pagerGap} aria-hidden="true">
              …
            </span>
          ) : (
            <Link
              key={n}
              href={pageHref(path, query, n)}
              className={cx(styles.pagerNum, n === page && styles.pagerOn)}
              aria-current={n === page ? "page" : undefined}
              aria-label={`Halaman ${n}`}
            >
              {n}
            </Link>
          ),
        )}
        {step(page + 1, "Halaman berikutnya", false)}
      </div>
    </nav>
  );
}
