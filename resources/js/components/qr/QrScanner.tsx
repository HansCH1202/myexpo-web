
import jsQR from "jsqr";
import { useEffect, useRef, useState } from "react";
import styles from "./qr.module.css";

/**
 * Pemindai QR lewat kamera browser. Memakai jsQR (berjalan di semua browser,
 * termasuk Safari iPhone) dan hanya aktif selama komponen tampil.
 * Kamera hanya bisa dipakai di HTTPS atau localhost.
 */
export function QrScanner({ onResult }: { onResult: (text: string) => void }) {
  const video = useRef<HTMLVideoElement>(null);
  const canvas = useRef<HTMLCanvasElement>(null);
  const done = useRef(false);
  const callback = useRef(onResult);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    callback.current = onResult;
  }, [onResult]);

  useEffect(() => {
    let stream: MediaStream | null = null;
    let frame = 0;
    let stopped = false;

    const tick = () => {
      if (stopped) return;
      const v = video.current;
      const c = canvas.current;
      if (v && c && v.readyState === v.HAVE_ENOUGH_DATA) {
        // Perkecil gambar agar pemindaian ringan di HP kelas menengah.
        const scale = Math.min(1, 480 / v.videoWidth);
        c.width = Math.round(v.videoWidth * scale);
        c.height = Math.round(v.videoHeight * scale);
        const ctx = c.getContext("2d", { willReadFrequently: true });
        if (ctx) {
          ctx.drawImage(v, 0, 0, c.width, c.height);
          const img = ctx.getImageData(0, 0, c.width, c.height);
          const code = jsQR(img.data, img.width, img.height, { inversionAttempts: "dontInvert" });
          if (code?.data && !done.current) {
            done.current = true;
            navigator.vibrate?.(60);
            callback.current(code.data);
            return;
          }
        }
      }
      frame = requestAnimationFrame(tick);
    };

    (async () => {
      // Browser hanya mengizinkan kamera di alamat aman (https:// atau localhost).
      if (!window.isSecureContext) {
        setError("Kamera hanya bisa dibuka lewat alamat https://. Pakai aplikasi kamera bawaan HP untuk memindai QR stan.");
        return;
      }
      if (!navigator.mediaDevices?.getUserMedia) {
        setError("Browser ini tidak mendukung kamera. Gunakan aplikasi kamera bawaan HP untuk memindai.");
        return;
      }
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: { facingMode: "environment" },
          audio: false,
        });
        if (stopped) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }
        const v = video.current!;
        v.srcObject = stream;
        await v.play();
        frame = requestAnimationFrame(tick);
      } catch (e) {
        const name = e instanceof DOMException ? e.name : "";
        setError(
          name === "NotAllowedError"
            ? "Izin kamera ditolak. Aktifkan izin kamera untuk situs ini di pengaturan browser, lalu coba lagi."
            : "Kamera tidak bisa dibuka. Pastikan tidak sedang dipakai aplikasi lain.",
        );
      }
    })();

    return () => {
      stopped = true;
      cancelAnimationFrame(frame);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, []);

  return (
    <div className={styles.scanner}>
      {error ? (
        <p className={styles.error}>{error}</p>
      ) : (
        <>
          <video ref={video} className={styles.video} playsInline muted aria-label="Tampilan kamera" />
          <span className={styles.frame} aria-hidden="true" />
        </>
      )}
      <canvas ref={canvas} hidden />
    </div>
  );
}
