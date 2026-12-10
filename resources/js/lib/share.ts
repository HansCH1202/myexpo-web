/**
 * Tombol Bagikan + hitungan kunjungan profil (metrik dashboard penjual).
 * Server yang memutuskan apa yang dihitung (sekali per orang per hari; penjual & panitia tidak dihitung).
 */

export type ShareSource = "profil" | "produk" | "postingan";
export type VisitSource = ShareSource | "instagram" | "whatsapp";

const SHARE_SOURCES: readonly string[] = ["profil", "produk", "postingan"];

function xsrf(): string {
  const m = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
  return m ? decodeURIComponent(m[1]) : "";
}

/** Kirim hitungan di latar belakang; gagal = diabaikan (tidak mengganggu pengunjung). */
function send(url: string, source: string | null) {
  void fetch(url, {
    method: "POST",
    credentials: "same-origin",
    keepalive: true,
    headers: { "Content-Type": "application/json", Accept: "application/json", "X-XSRF-TOKEN": xsrf() },
    body: JSON.stringify({ source }),
  }).catch(() => {});
}

/**
 * Bagikan tautan profil bisnis. Tautan diberi `?dari=<asal>` supaya kunjungan dari
 * tautan ini terhitung di kartu "Klik Tautan Berbagi" milik penjual.
 */
export async function shareBusiness(opts: {
  slug: string;
  title: string;
  source: ShareSource;
  onCopied: () => void;
}) {
  const url = `${location.origin}/bisnis/${opts.slug}?dari=${opts.source}`;
  // Salin tautan langsung (bisa ditempel ke chat mana pun). Bila clipboard tidak tersedia
  // (mis. bukan HTTPS), pakai lembar berbagi bawaan HP.
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(url);
      opts.onCopied();
    } else if (navigator.share) {
      await navigator.share({ title: opts.title, url });
    } else {
      return;
    }
  } catch {
    return; // dibatalkan pengguna / ditolak browser
  }
  send(`/bisnis/${opts.slug}/bagikan`, opts.source);
}

/** Asal kunjungan: parameter `?dari=` dari tombol Bagikan, atau situs perujuk yang dikenal. */
function visitSource(): VisitSource | null {
  const dari = new URLSearchParams(location.search).get("dari");
  if (dari && SHARE_SOURCES.includes(dari)) return dari as ShareSource;
  let host = "";
  try {
    host = document.referrer ? new URL(document.referrer).hostname : "";
  } catch {
    host = "";
  }
  if (/(^|\.)instagram\.com$/.test(host)) return "instagram";
  if (/(^|\.)(whatsapp\.com|wa\.me)$/.test(host)) return "whatsapp";
  return null;
}

/** Catat satu kunjungan profil, lalu buang `?dari=` dari alamat agar tidak ikut tersalin. */
export function recordProfileVisit(slug: string) {
  send(`/bisnis/${slug}/kunjungan`, visitSource());
  const url = new URL(location.href);
  if (url.searchParams.has("dari")) {
    url.searchParams.delete("dari");
    window.history.replaceState(window.history.state, "", url.pathname + url.search + url.hash);
  }
}
