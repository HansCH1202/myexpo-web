import { Head, Link } from "@inertiajs/react";
import { useEffect, useRef, useState } from "react";
import interUrl from "@fontsource-variable/inter/files/inter-latin-wght-normal.woff2?url";
import type { EventView } from "@/components/passport/PassportCard";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { WrappedPoster, type WrappedData } from "@/components/wrapped/WrappedPoster";
import styles from "./wrapped.module.css";

/**
 * Expo Wrapped ("Jejak expo-mu"). Progres selalu tampil; selfie & simpan gambar
 * terbuka setelah 10 stan berbeda.
 * Selfie diambil dari kamera depan, hanya disimpan di memori browser
 * (tidak di-upload), lalu digabung jadi PNG 1080×1920 di perangkat sendiri.
 */
export default function Wrapped({ event, wrapped, username }: { event: EventView; wrapped: WrappedData; username: string }) {
  return (
    <>
      <Head title="Jejak expo-mu" />
      <WrappedView event={event} wrapped={wrapped} username={username} />
    </>
  );
}

/** Jejak expo-mu kosong untuk tamu (belum login): data asli baru ada setelah masuk. */
export const EMPTY_WRAPPED: WrappedData = { target: 10, count: 0, unlocked: false, day: null, vouchers: 0, upvotes: 0, stands: [] };

/** Isi Expo Wrapped (gambar progres + tombol), dipakai di halaman sendiri dan di Aktivitas. */
export function WrappedView({ event, wrapped, username }: { event: EventView; wrapped: WrappedData; username: string | null }) {
  const [selfie, setSelfie] = useState<string | null>(null);
  const [camera, setCamera] = useState(false);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const posterRef = useRef<SVGSVGElement>(null);

  async function save() {
    if (!posterRef.current) return;
    setSaving(true);
    setError(null);
    try {
      const blob = await posterToPng(posterRef.current);
      const file = new File([blob], "jejak-expo-mu.png", { type: "image/png" });
      if (navigator.canShare?.({ files: [file] })) {
        await navigator.share({ files: [file], title: "Jejak expo-mu" }).catch(() => undefined);
      } else {
        const a = document.createElement("a");
        a.href = URL.createObjectURL(blob);
        a.download = file.name;
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 5000);
      }
    } catch {
      setError("Gambar gagal dibuat. Coba lagi.");
    } finally {
      setSaving(false);
    }
  }

  return (
    <>
      <div className={styles.page}>
        <div className={styles.posterBox}>
          <WrappedPoster ref={posterRef} className={styles.poster} data={wrapped} username={username ?? "kamu"}
            startsOn={event.startsOn} endsOn={event.endsOn} selfie={selfie} />
        </div>
        {wrapped.unlocked ? (
          <>
            <div className={styles.actions}>
              <button type="button" className={ui.btn} onClick={() => setCamera(true)}>
                <Icon name="image" size={15} /> {selfie ? "Ulangi selfie" : "Ambil selfie"}
              </button>
              <button type="button" className={cx(ui.btn, ui.solid)} onClick={save} disabled={saving}>
                <Icon name="down" size={15} /> {saving ? "Menyiapkan…" : "Simpan gambar"}
              </button>
            </div>
            {error ? <p className={styles.error}>{error}</p> : null}
            <p className={styles.note}>Foto selfie hanya ada di HP-mu dan tidak dikirim ke server.</p>
          </>
        ) : (
          <>
            <div className={styles.actions}>
              {/* Tamu: masuk dulu. Sama seperti tombol Passport: di luar hari acara check-in ditutup. */}
              {username === null ? (
                <Link href="/masuk" className={cx(ui.btn, ui.solid)}>
                  <Icon name="user" size={15} /> Masuk untuk mulai
                </Link>
              ) : event.day === null ? (
                <button type="button" className={cx(ui.btn, ui.solid)} disabled>
                  <Icon name="scan" size={15} /> Pindai QR stan
                </button>
              ) : (
                <Link href="/pindai" className={cx(ui.btn, ui.solid)}>
                  <Icon name="scan" size={15} /> Pindai QR stan
                </Link>
              )}
            </div>
            <p className={styles.note}>
              {username === null
                ? "Masuk dulu supaya setiap QR stan yang kamu pindai tercatat di jejak expo-mu."
                : `Selfie dan simpan gambar terbuka setelah ${wrapped.target} stan (${wrapped.count}/${wrapped.target}).`}
            </p>
          </>
        )}
      </div>
      {camera ? <SelfieCamera onDone={(url) => { setSelfie(url); setCamera(false); }} onClose={() => setCamera(false)} /> : null}
    </>
  );
}

/** Kamera depan: jepret, lihat hasil, ulangi atau pakai. Tanpa pilihan galeri. */
function SelfieCamera({ onDone, onClose }: { onDone: (url: string) => void; onClose: () => void }) {
  const videoRef = useRef<HTMLVideoElement>(null);
  const [shot, setShot] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let stream: MediaStream | null = null;
    let cancelled = false;
    navigator.mediaDevices
      ?.getUserMedia({ video: { facingMode: "user", width: { ideal: 1080 }, height: { ideal: 1080 } }, audio: false })
      .then((s) => {
        if (cancelled) return s.getTracks().forEach((t) => t.stop());
        stream = s;
        if (videoRef.current) videoRef.current.srcObject = s;
      })
      .catch(() => setError("Kamera tidak bisa dibuka. Izinkan akses kamera di browser."));
    if (!navigator.mediaDevices) setError("Browser ini tidak mendukung kamera.");
    return () => {
      cancelled = true;
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, []);

  function snap() {
    const v = videoRef.current;
    if (!v || !v.videoWidth) return;
    // Potong tengah dengan rasio slot polaroid (390×452), dicerminkan seperti kaca.
    const ratio = 390 / 452;
    let w = v.videoWidth, h = v.videoHeight;
    if (w / h > ratio) w = h * ratio; else h = w / ratio;
    const c = document.createElement("canvas");
    c.width = 780;
    c.height = Math.round(780 / ratio);
    const ctx = c.getContext("2d")!;
    ctx.translate(c.width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(v, (v.videoWidth - w) / 2, (v.videoHeight - h) / 2, w, h, 0, 0, c.width, c.height);
    setShot(c.toDataURL("image/jpeg", 0.9));
  }

  return (
    <div className={styles.camera} role="dialog" aria-modal="true" aria-label="Ambil selfie">
      <div className={styles.cameraBox}>
        {error ? <p className={styles.cameraError}>{error}</p> : null}
        <video ref={videoRef} className={styles.video} autoPlay playsInline muted hidden={!!shot} />
        {shot ? <img src={shot} alt="Hasil selfie" className={styles.video} /> : null}
        <div className={styles.cameraActions}>
          <button type="button" className={ui.btn} onClick={onClose}>Batal</button>
          {shot ? (
            <>
              <button type="button" className={ui.btn} onClick={() => setShot(null)}>Ulangi</button>
              <button type="button" className={cx(ui.btn, ui.solid)} onClick={() => onDone(shot)}>Pakai foto</button>
            </>
          ) : (
            <button type="button" className={cx(ui.btn, ui.solid)} onClick={snap} disabled={!!error}>Jepret</button>
          )}
        </div>
      </div>
    </div>
  );
}

async function toDataUrl(url: string): Promise<string> {
  const blob = await fetch(url).then((r) => {
    if (!r.ok) throw new Error(String(r.status));
    return r.blob();
  });
  return new Promise((resolve, reject) => {
    const fr = new FileReader();
    fr.onload = () => resolve(String(fr.result));
    fr.onerror = reject;
    fr.readAsDataURL(blob);
  });
}

/** Salin SVG, tanam semua gambar & font sebagai data URL, lalu gambar ke kanvas 1080×1920. */
async function posterToPng(svg: SVGSVGElement): Promise<Blob> {
  const clone = svg.cloneNode(true) as SVGSVGElement;
  const cache = new Map<string, Promise<string>>();
  await Promise.all(
    Array.from(clone.querySelectorAll("image")).map(async (img) => {
      const href = img.getAttribute("href");
      if (!href || href.startsWith("data:")) return;
      if (!cache.has(href)) cache.set(href, toDataUrl(href));
      try {
        img.setAttribute("href", await cache.get(href)!);
      } catch {
        img.remove(); // logo gagal dimuat: lingkaran warna + tetap tampil
      }
    }),
  );
  const font = await toDataUrl(interUrl).catch(() => null);
  if (font) {
    const style = document.createElementNS("http://www.w3.org/2000/svg", "style");
    style.textContent = `@font-face{font-family:'Inter Variable';font-weight:100 900;src:url(${font}) format('woff2')}`;
    clone.insertBefore(style, clone.firstChild);
  }
  const src = URL.createObjectURL(new Blob([new XMLSerializer().serializeToString(clone)], { type: "image/svg+xml" }));
  try {
    const image = new Image();
    image.src = src;
    await image.decode();
    const canvas = document.createElement("canvas");
    canvas.width = 1080;
    canvas.height = 1920;
    canvas.getContext("2d")!.drawImage(image, 0, 0, 1080, 1920);
    return await new Promise<Blob>((resolve, reject) => canvas.toBlob((b) => (b ? resolve(b) : reject(new Error("png"))), "image/png"));
  } finally {
    URL.revokeObjectURL(src);
  }
}
