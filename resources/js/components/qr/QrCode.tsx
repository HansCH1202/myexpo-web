import QRCode from "qrcode";
import { useMemo } from "react";

/**
 * Gambar kode QR sebagai SVG (tajam saat dicetak, tanpa permintaan jaringan).
 * Warna selalu hitam di atas putih supaya tetap terbaca di mode gelap.
 */
export function QrCode({
  value,
  size = 220,
  label,
  logoUrl,
}: {
  value: string;
  size?: number;
  label: string;
  /** Logo di tengah QR. Bila diisi, koreksi galat dinaikkan ke "H" (tahan ±30% tertutup). */
  logoUrl?: string | null;
}) {
  const path = useMemo(() => {
    const qr = QRCode.create(value, { errorCorrectionLevel: logoUrl ? "H" : "M" });
    const n = qr.modules.size;
    let d = "";
    for (let y = 0; y < n; y++) {
      for (let x = 0; x < n; x++) {
        // get(baris, kolom): baris = y, kolom = x
        if (qr.modules.get(y, x)) d += `M${x + 4},${y + 4}h1v1h-1z`;
      }
    }
    return { d, box: n + 8, n };
  }, [value, logoUrl]);

  // Logo ±20% lebar kode (di bawah batas aman koreksi "H"), dengan alas putih di sekelilingnya.
  const logo = logoUrl ? Math.round(path.n * 0.2) : 0;
  const pad = 1;
  const at = (path.box - logo) / 2;

  return (
    <svg
      width={size}
      height={size}
      viewBox={`0 0 ${path.box} ${path.box}`}
      role="img"
      aria-label={label}
      shapeRendering="crispEdges"
      style={{ background: "#fff", borderRadius: 8, display: "block" }}
    >
      <path d={path.d} fill="#000" />
      {logoUrl ? (
        <>
          <rect x={at - pad} y={at - pad} width={logo + pad * 2} height={logo + pad * 2} rx={1.6} fill="#fff" />
          <clipPath id="qr-logo-clip">
            <rect x={at} y={at} width={logo} height={logo} rx={1.2} />
          </clipPath>
          <image
            href={logoUrl}
            x={at}
            y={at}
            width={logo}
            height={logo}
            preserveAspectRatio="xMidYMid slice"
            clipPath="url(#qr-logo-clip)"
          />
        </>
      ) : null}
    </svg>
  );
}
