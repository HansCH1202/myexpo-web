import { forwardRef } from "react";

/** Data Expo Wrapped dari server (VisitorData::wrapped): hanya milik pengguna sendiri. */
export type WrappedStand = { standCode: string; name: string; color: string; logoUrl: string | null; voucher: boolean };
export type WrappedData = {
  target: number;
  count: number;
  unlocked: boolean;
  day: number | null;
  vouchers: number;
  upvotes: number;
  stands: WrappedStand[];
};

const A = "/images/wrapped/";
export const FONT = "'Inter Variable', Inter, system-ui, sans-serif";
/** Lokasi & tagar acara di bagian bawah gambar. */
export const EVENT_PLACE = "Lapangan TUCH";
export const EVENT_TAG = "#EntrepreneurshipExpo2026";

/** Titik tengah koin di kanvas 1080×1920, dari stan pertama (bawah) ke finish. */
const P: [number, number][] = [
  [784, 1645], [392, 1617], [184, 1455], [484, 1399], [888, 1341],
  [892, 1149], [552, 1111], [204, 1047], [300, 851], [660, 813], [915, 816],
];

const COLORS: Record<string, string> = {
  blue: "#3b82f6", pink: "#f472b6", green: "#22c55e", orange: "#fb923c", purple: "#8b5cf6", teal: "#14b8a6",
};

const DECOR: [string, number, number, number][] = [
  ["semak-1", -30, 840, 200], ["semak-2", 935, 895, 190], ["semak-1", -40, 1220, 220], ["semak-2", 950, 1450, 190],
  ["semak-1", -30, 1610, 190], ["semak-3", 960, 1650, 170],
  ["tenda-oranye", 362, 695, 104], ["tenda-pink", 765, 980, 100], ["tenda-kuning", 640, 1275, 100], ["tenda-hijau", 22, 1315, 90],
  ["bunga-putih", 800, 850, 32], ["bunga-pink", 117, 895, 28], ["bunga-putih", 320, 1212, 32], ["bunga-putih", 412, 1545, 32],
  ["bunga-pink", 456, 1572, 32], ["kilau-kuning", 992, 638, 24], ["kilau-putih", 428, 1004, 20], ["kilau-putih", 1040, 1062, 24],
  ["kilau-putih", 108, 1704, 24],
];
/** Rasio tinggi/lebar aset dekorasi (viewBox aslinya). */
const RATIO: Record<string, number> = { semak: 90 / 110, tenda: 90 / 100, bunga: 1, kilau: 1 };

function curve(pts: [number, number][]) {
  let d = `M${pts[0][0]} ${pts[0][1]}`;
  for (let i = 0; i < pts.length - 1; i++) {
    const p0 = pts[i - 1] ?? pts[i], p1 = pts[i], p2 = pts[i + 1], p3 = pts[i + 2] ?? p2;
    d += ` C${p1[0] + (p2[0] - p0[0]) / 6} ${p1[1] + (p2[1] - p0[1]) / 6} ${p2[0] - (p3[0] - p1[0]) / 6} ${p2[1] - (p3[1] - p1[1]) / 6} ${p2[0]} ${p2[1]}`;
  }
  return d;
}

let measureCtx: CanvasRenderingContext2D | null = null;
function textWidth(text: string, size: number, weight: number) {
  measureCtx ??= document.createElement("canvas").getContext("2d");
  if (!measureCtx) return text.length * size * 0.56;
  measureCtx.font = `${weight} ${size}px ${FONT}`;
  return measureCtx.measureText(text).width;
}
/** Potong teks satu baris dengan "…" bila lebih lebar dari max. */
function fit(text: string, size: number, weight: number, max: number) {
  if (textWidth(text, size, weight) <= max) return text;
  let t = text;
  while (t.length > 1 && textWidth(`${t.trimEnd()}…`, size, weight) > max) t = t.slice(0, -1);
  return `${t.trimEnd()}…`;
}

function initials(name: string) {
  return name.split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0]).join("").toUpperCase();
}

function shortRange(startsOn: string, endsOn: string) {
  const m = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
  return `${Number(startsOn.slice(8, 10))}–${Number(endsOn.slice(8, 10))} ${m[Number(endsOn.slice(5, 7)) - 1]}`;
}

/** Label stan: pil putih berisi kode stan + nama brand satu baris. */
function Label({ x, y, code, name }: { x: number; y: number; code: string; name: string }) {
  const codeW = Math.max(textWidth(code, 18, 800) + 24, 44);
  const text = fit(name, 20, 700, 230 - codeW - 26);
  const w = codeW + 6 + 10 + textWidth(text, 20, 700) + 16;
  const left = Math.min(Math.max(x - w / 2, 8), 1072 - w);
  return (
    <g transform={`translate(${left} ${y})`}>
      <rect y={3} width={w} height={40} rx={20} fill="rgba(10,40,120,.18)" />
      <rect width={w} height={40} rx={20} fill="#fff" />
      <rect x={6} y={6} width={codeW} height={28} rx={14} fill="#2563eb" />
      <text x={6 + codeW / 2} y={26} textAnchor="middle" fontSize={18} fontWeight={800} fill="#fff">{code}</text>
      <text x={codeW + 16} y={27} fontSize={20} fontWeight={700} fill="#17191f">{text}</text>
    </g>
  );
}

/**
 * Gambar Expo Wrapped 1080×1920 (Story 9:16), seluruhnya SVG supaya bisa
 * disimpan sebagai PNG di browser. Selfie hanya ada di memori browser.
 */
export const WrappedPoster = forwardRef<SVGSVGElement, {
  data: WrappedData;
  username: string;
  startsOn: string;
  endsOn: string;
  selfie: string | null;
  className?: string;
}>(function WrappedPoster({ data, username, startsOn, endsOn, selfie, className }, ref) {
  const stands = data.stands.slice(0, 10);
  const n = stands.length;
  const done = n >= 10;
  // "Kamu" di garis finish bila sudah 10 stan, selain itu di atas stan terakhir (atau stan pertama bila kosong).
  const [mx, my] = done ? [850, 690] : (() => { const [x, y] = P[Math.max(n - 1, 0)]; return [x, y - 160]; })();
  const walked = done ? P : P.slice(0, n);
  const photo = (id: string, x: number, y: number, w: number, h: number, r: number) =>
    selfie ? (
      <>
        <clipPath id={id}><rect x={x} y={y} width={w} height={h} rx={r} /></clipPath>
        <image href={selfie} x={x} y={y} width={w} height={h} preserveAspectRatio="xMidYMid slice" clipPath={`url(#${id})`} />
      </>
    ) : (
      <rect x={x} y={y} width={w} height={h} rx={r} fill="url(#ph)" />
    );

  return (
    <svg ref={ref} className={className} viewBox="0 0 1080 1920" width={1080} height={1920}
      xmlns="http://www.w3.org/2000/svg" fontFamily={FONT} role="img" aria-label={`Jejak expo-mu: ${n} stan`}>
      <defs>
        <linearGradient id="ph" x1="0" y1="0" x2=".4" y2="1"><stop offset="0" stopColor="#3f86b8" /><stop offset="1" stopColor="#2a6f9e" /></linearGradient>
        <linearGradient id="big" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stopColor="#3b82f6" /><stop offset="1" stopColor="#1d4ed8" /></linearGradient>
        <linearGradient id="bar" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stopColor="#facc15" /><stop offset="1" stopColor="#fb923c" /></linearGradient>
      </defs>
      <image href={`${A}latar-lengkap.svg`} width={1080} height={1920} />

      {DECOR.map(([name, x, y, w], i) => (
        <image key={i} href={`${A}${name}.svg`} x={x} y={y} width={w} height={w * RATIO[name.split("-")[0]]} />
      ))}

      <path d={curve(P)} fill="none" stroke="#fff" strokeOpacity={0.55} strokeWidth={10} strokeLinecap="round" strokeDasharray="0 26" />
      {walked.length > 1 ? (
        <path d={curve(walked)} fill="none" stroke="#fff" strokeWidth={14} strokeLinecap="round" strokeDasharray="0 26" />
      ) : null}

      {/* Stan yang belum dikunjungi: koin terkunci + label putus-putus. */}
      {P.slice(n, 10).map(([x, y], i) => (
        <g key={`off${i}`}>
          <image href={`${A}koin-terkunci.svg`} x={x - 72} y={y - 52} width={144} height={104} />
          <rect x={x - 86} y={y + 58} width={172} height={40} rx={20} fill="rgba(255,255,255,.08)" stroke="rgba(255,255,255,.6)" strokeWidth={2} strokeDasharray="6 6" />
          <text x={x} y={y + 85} textAnchor="middle" fontSize={20} fontWeight={600} fill="rgba(255,255,255,.8)">Belum mampir</text>
        </g>
      ))}

      {stands.map((s, i) => {
        const [x, y] = P[i];
        const c = COLORS[s.color] ?? COLORS.teal;
        return (
          <g key={i}>
            <image href={`${A}glow-koin.svg`} x={x - 132} y={y - 102} width={265} height={204} />
            <image href={`${A}koin-aktif.svg`} x={x - 78} y={y - 56} width={156} height={112} />
            <clipPath id={`lg${i}`}><circle cx={x} cy={y - 16} r={28} /></clipPath>
            <circle cx={x} cy={y - 13} r={32} fill="rgba(120,80,0,.35)" />
            <circle cx={x} cy={y - 16} r={32} fill="#fff" />
            <circle cx={x} cy={y - 16} r={28} fill={c} />
            {s.logoUrl ? (
              <image href={s.logoUrl} x={x - 28} y={y - 44} width={56} height={56} preserveAspectRatio="xMidYMid slice" clipPath={`url(#lg${i})`} />
            ) : (
              <text x={x} y={y - 8} textAnchor="middle" fontSize={22} fontWeight={800} fill="#fff">{initials(s.name)}</text>
            )}
            <image href={`${A}bintang-3.svg`} x={x - 55} y={y + 20} width={110} height={46} />
            <Label x={x} y={y + 71} code={s.standCode || "–"} name={s.name} />
            {s.voucher ? (
              <g>
                <g transform={`rotate(-8 ${x + 140} ${y + 75})`}>
                  <rect x={x + 88} y={y + 58} width={104} height={36} rx={14} fill="#ec4899" />
                  <text x={x + 140} y={y + 83} textAnchor="middle" fontSize={20} fontWeight={800} fill="#fff">Voucher!</text>
                </g>
                <image href={`${A}hadiah-voucher.svg`} x={x + 98} y={y + 100} width={66} height={66} />
              </g>
            ) : null}
          </g>
        );
      })}

      {/* Finish + "Kamu" */}
      <image href={`${A}bendera-finish.svg`} x={950} y={660} width={80} height={102} />
      <rect x={950} y={772} width={104} height={36} rx={18} fill="#17191f" />
      <text x={1002} y={797} textAnchor="middle" fontSize={20} fontWeight={800} fill="#fff" letterSpacing={1}>FINISH</text>
      <g transform={`translate(${mx - 850} ${my - 690})`}>
        <circle cx={850} cy={690} r={60} fill="#fb923c" />
        <circle cx={850} cy={690} r={54} fill="#fff" />
        <clipPath id="av"><circle cx={850} cy={690} r={48} /></clipPath>
        {selfie ? (
          <image href={selfie} x={802} y={642} width={96} height={96} preserveAspectRatio="xMidYMid slice" clipPath="url(#av)" />
        ) : (
          // Belum ada selfie: ikon profil.
          <g clipPath="url(#av)">
            <circle cx={850} cy={690} r={48} fill="#dbe7ff" />
            <circle cx={850} cy={676} r={17} fill="#2563eb" />
            <ellipse cx={850} cy={730} rx={32} ry={26} fill="#2563eb" />
          </g>
        )}
        <rect x={808} y={756} width={84} height={34} rx={17} fill="#fb923c" />
        <text x={850} y={780} textAnchor="middle" fontSize={20} fontWeight={800} fill="#fff">Kamu</text>
      </g>

      {/* Header */}
      <rect x={32} y={32} width={180} height={60} rx={30} fill="#17191f" />
      <circle cx={63} cy={62} r={21} fill="#fff" />
      <circle cx={63} cy={62} r={8.5} fill="none" stroke="#17191f" strokeWidth={5} />
      <text x={96} y={71} fontSize={26} fontWeight={700} fill="#fff">MyExpo</text>
      {(() => {
        const chips = [
          { label: `${n} stamp`, bg: "#facc15", icon: "star" },
          { label: `${data.vouchers} voucher`, bg: "#ec4899", icon: "%" },
          { label: `${data.upvotes}`, bg: "#ef4444", icon: "heart" },
        ];
        let right = 1048;
        return chips.reverse().map((c) => {
          const w = 8 + 44 + 12 + textWidth(c.label, 26, 700) + 22;
          right -= w;
          const x = right;
          right -= 12;
          return (
            <g key={c.label + c.icon} transform={`translate(${x} 32)`}>
              <rect width={w} height={60} rx={30} fill="#1e3a8a" />
              <circle cx={30} cy={30} r={22} fill={c.bg} />
              {c.icon === "star" ? <image href={`${A}bintang.svg`} x={16} y={16} width={28} height={28} /> : null}
              {c.icon === "%" ? <text x={30} y={39} textAnchor="middle" fontSize={24} fontWeight={800} fill="#fff">%</text> : null}
              {c.icon === "heart" ? (
                <path transform="translate(18 19) scale(1)" d="M21 7.5C21 4.5 18.8 2.5 16.3 2.5c-1.8 0-3.2 1-4.3 2.4C10.9 3.5 9.5 2.5 7.7 2.5 5.2 2.5 3 4.5 3 7.5c0 4.6 9 10 9 10s9-5.4 9-10z" fill="#fff" />
              ) : null}
              <text x={64} y={39} fontSize={26} fontWeight={700} fill="#fff">{c.label}</text>
            </g>
          );
        });
      })()}

      {/* Polaroid */}
      <g transform="rotate(-4 257 393)">
        <rect x={44} y={136} width={426} height={530} rx={10} fill="rgba(20,50,140,.22)" />
        <rect x={44} y={128} width={426} height={530} rx={10} fill="#fff" />
        {photo("pol", 62, 146, 390, 452, 4)}
        {!done ? (
          <g>
            <circle cx={257} cy={330} r={38} fill="rgba(255,255,255,.2)" />
            <rect x={241} y={326} width={32} height={24} rx={5} fill="#fff" />
            <path d="M247 326v-7a10 10 0 0 1 20 0v7" fill="none" stroke="#fff" strokeWidth={5} />
            <text x={257} y={402} textAnchor="middle" fontSize={26} fontWeight={800} fill="#fff">Lengkapi {data.target} stan dulu</text>
            <text x={257} y={436} textAnchor="middle" fontSize={20} fontWeight={500} fill="#fff" opacity={0.85}>untuk membuka foto selfie-mu</text>
          </g>
        ) : !selfie ? (
          <text x={257} y={380} textAnchor="middle" fontSize={26} fontWeight={700} fill="#fff" opacity={0.85}>Foto selfie-mu di sini</text>
        ) : null}
        <rect x={186} y={114} width={132} height={40} rx={3} fill="#facc15" opacity={0.85} />
        <text x={88} y={638} fontSize={24} fontWeight={800} fill="#17191f">{fit(`@${username}`, 24, 800, 250)}</text>
        {data.day ? <text x={444} y={636} textAnchor="end" fontSize={20} fontWeight={500} fill="#4b5563">Hari ke-{data.day}</text> : null}
      </g>

      {/* Kolom kanan */}
      <rect x={504} y={160} width={262} height={40} rx={20} fill="#2563eb" />
      <text x={635} y={188} textAnchor="middle" fontSize={21} fontWeight={800} fill="#fff" letterSpacing={3}>EXPO WRAPPED</text>
      <text x={502} y={282} fontSize={66} fontWeight={800} fill="#17191f" letterSpacing={-3}>
        Jejak expo-<tspan fill="#2563eb">mu</tspan>
      </text>
      <text x={500} y={412} fontSize={130} fontWeight={800} fill="url(#big)" letterSpacing={-4}>{n}</text>
      <text x={500 + textWidth(String(n), 130, 800) - 4 * String(n).length + 14} y={410} fontSize={46} fontWeight={800} fill="#9aa9c4">/ {data.target}</text>
      <text x={504} y={455} fontSize={25} fontWeight={500} fill="#17191f">stan sudah kamu scan.</text>
      <text x={504} y={488} fontSize={25} fontWeight={500} fill="#17191f">
        {done ? "Kamu sampai di garis finish!" : n === 0 ? "Yuk, scan stan pertamamu!" : `Tinggal ${data.target - n} lagi buat finish!`}
      </text>
      <rect x={504} y={511} width={536} height={18} rx={9} fill="#e6ecf7" />
      {n > 0 ? <rect x={504} y={511} width={Math.max(18, (536 * Math.min(n, data.target)) / data.target)} height={18} rx={9} fill="url(#bar)" /> : null}
      <text x={504} y={562} fontSize={20} fontWeight={500} fill="#4b5563">Rute kamu dari stan pertama sampai terakhir</text>

      {/* Footer */}
      <rect x={30} y={1812} width={1020} height={80} rx={22} fill="#1e40af" stroke="rgba(255,255,255,.25)" strokeWidth={2} />
      <rect x={42} y={1824} width={236} height={56} rx={14} fill="#fff" />
      <path transform="translate(60 1840)" d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0z" fill="none" stroke="#1d4ed8" strokeWidth={2.4} />
      <circle cx={72} cy={1850} r={3} fill="none" stroke="#1d4ed8" strokeWidth={2.4} />
      <text x={94} y={1860} fontSize={22} fontWeight={800} fill="#1d4ed8">{EVENT_PLACE}</text>
      <text x={298} y={1860} fontSize={22} fontWeight={600} fill="#fff">{EVENT_TAG}</text>
      <text x={1022} y={1860} textAnchor="end" fontSize={22} fontWeight={600} fill="#fff">{shortRange(startsOn, endsOn)}</text>
    </svg>
  );
});
