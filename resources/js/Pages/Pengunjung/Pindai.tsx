import { Head, router } from "@inertiajs/react";
import { useState } from "react";
import { QrScanner } from "@/components/qr/QrScanner";
import { PageIntro } from "@/components/ui/EmptyState";
import { cx, ui } from "@/components/ui/Controls";
import pv from "@/components/business/profile.module.css";
import introStyles from "./intro.module.css";
import pd from "./pindai.module.css";

/** Nama domain tanpa awalan "www." (myexpo.id dan www.myexpo.id dianggap sama). */
const bareHost = (hostname: string) => hostname.toLowerCase().replace(/^www\./, "");

/**
 * Ambil path check-in (/c/AF2?t=...) dari teks QR. QR dari domain lain ditolak, tapi beda
 * http/https atau ada/tidaknya "www." tetap diterima. Yang dibuka hanya path-nya di situs ini,
 * dan token QR tetap dicek server.
 */
function checkinPath(text: string): string | null {
  try {
    const url = new URL(text, window.location.origin);
    if (!/^https?:$/.test(url.protocol) || bareHost(url.hostname) !== bareHost(window.location.hostname)) return null;
    return /^\/c\/(?:[A-Z]|A[A-L])[12]$/i.test(url.pathname) && url.searchParams.get("t") ? url.pathname + url.search : null;
  } catch {
    return null;
  }
}

export default function Pindai() {
  const [invalid, setInvalid] = useState(false);
  const [attempt, setAttempt] = useState(0);

  return (
    <>
      <Head title="Pindai QR" />
      <div className={cx(introStyles.card, pd.intro)}>
        <PageIntro title="Pindai QR stan">Arahkan kamera ke QR check-in yang ditempel di stan untuk mengumpulkan stamp Passport.</PageIntro>
      </div>
      {/* Kamera di tengah latar gradasi + grid (sama seperti kartu profil bisnis). */}
      <section className={cx(pv.card, pd.stage)}>
        {invalid ? (
          <div className={ui.secH}>
            <p className={ui.note}>Ini bukan QR check-in MyExpo.</p>
            <button
              type="button"
              className={cx(ui.btn, ui.sm)}
              onClick={() => {
                setInvalid(false);
                setAttempt((n) => n + 1);
              }}
            >
              Pindai lagi
            </button>
          </div>
        ) : (
          <QrScanner
            key={attempt}
            onResult={(text) => {
              const path = checkinPath(text);
              if (path) router.visit(path);
              else setInvalid(true);
            }}
          />
        )}
      </section>
    </>
  );
}
