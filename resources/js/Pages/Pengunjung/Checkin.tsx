import { Head, Link, useForm } from "@inertiajs/react";
import { PassportCard, type EventView, type PassportData } from "@/components/passport/PassportCard";
import { EmptyState } from "@/components/ui/EmptyState";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import styles from "./checkin.module.css";

type Props = {
  standCode: string;
  business: { name: string; slug: string } | null;
  /** Token dari tautan QR yang sedang dibuka (bukan dibaca dari database). */
  token: string;
  result: { status: "new" | "already"; standCode: string; businessName: string; slug: string | null } | null;
  error: string | null;
  event: EventView;
  passport: PassportData;
};

/**
 * Halaman tujuan QR stan. Check-in dilakukan lewat tombol (bukan otomatis saat
 * halaman dibuka) supaya pratinjau tautan atau prefetch tidak ikut mencatat.
 */
export default function Checkin({ standCode, business, token, result, error, event, passport }: Props) {
  const form = useForm({ token });

  if (error) {
    return (
      <>
        <Head title="Check-in stan" />
        <EmptyState
          icon="info"
          title={error}
          action={
            <Link href="/pindai" className={cx(ui.btn, ui.sm)}>
              Pindai ulang
            </Link>
          }
        />
      </>
    );
  }

  if (!result) {
    return (
      <>
        <Head title="Check-in stan" />
        <section className={styles.result}>
          <span className={styles.icon}>
            <Icon name="pin" size={28} />
          </span>
          <h1>{business ? business.name : `Stan ${standCode}`}</h1>
          <p>Stan {standCode}. Ketuk tombol di bawah untuk menambahkan stamp ke Passport kamu.</p>
          {token ? (
            <button
              type="button"
              className={cx(ui.btn, ui.solid, styles.cta)}
              disabled={form.processing}
              onClick={() => form.post(`/c/${standCode}`)}
            >
              <Icon name="check" size={16} />
              Check-in sekarang
            </button>
          ) : (
            <Link href="/pindai" className={cx(ui.btn, ui.solid, styles.cta)}>
              <Icon name="scan" size={16} />
              Pindai QR di stan
            </Link>
          )}
        </section>
      </>
    );
  }

  return (
    <>
      <Head title="Check-in stan" />
      <section className={styles.result}>
        <span className={styles.icon}>
          <Icon name="check" size={28} />
        </span>
        <h1>{result.status === "new" ? "Check-in berhasil!" : "Sudah check-in hari ini"}</h1>
        <p>
          {result.status === "new"
            ? `Stamp ${result.standCode} ditambahkan ke Passport kamu.`
            : `Stan ${result.standCode} sudah tercatat hari ini. Satu stan dihitung sekali per hari.`}
        </p>
      </section>
      <PassportCard passport={passport} event={event} scan={false} />
      <div className={ui.secH}>
        {result.slug ? (
          <Link href={`/bisnis/${result.slug}`} className={cx(ui.btn, ui.solid)}>
            Lihat {result.businessName}
          </Link>
        ) : null}
        <Link href="/pindai" className={ui.btn}>
          <Icon name="scan" size={14} />
          Pindai stan lain
        </Link>
      </div>
    </>
  );
}
