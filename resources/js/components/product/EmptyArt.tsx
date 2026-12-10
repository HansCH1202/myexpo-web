/**
 * Ilustrasi kartu kosong, gaya fill dua nada: bentuk utama biru (currentColor), bidang belakang
 * biru muda, detail putih. Ukuran 80px, viewBox 72.
 */
export type EmptyArtName = "ticket" | "search" | "podium" | "standSoon" | "checkin" | "heart" | "store" | "pinSearch" | "news";

const SOFT = 0.22;

/*
 * Warna muda dibuat padat (opacity 100%): biru dicampur putih, bukan transparan, supaya grid/latar
 * di belakang ilustrasi tidak tembus.
 */
const tint = (amount: number): React.CSSProperties => ({ fill: `color-mix(in srgb, currentColor ${amount * 100}%, #fff)` });
/** Putih tipis di atas bidang biru: putih dicampur biru (padat). */
const whiteOn = (amount: number): React.CSSProperties => ({ fill: `color-mix(in srgb, #fff ${amount * 100}%, currentColor)` });

export function EmptyArt({ name }: { name: EmptyArtName }) {
  return (
    <svg width="80" height="80" viewBox="0 0 72 72" aria-hidden="true" fill="currentColor">
      {art[name]}
      {/* Kilau kecil, sama di semua ilustrasi. */}
      <path d="M60 8.5 61.2 11l2.5 1.2-2.5 1.2L60 16l-1.2-2.6-2.5-1.2 2.5-1.2z" style={tint(0.55)} />
      <path d="M10 56.5l.9 1.8 1.8.9-1.8.9-.9 1.8-.9-1.8-1.8-.9 1.8-.9z" style={tint(0.4)} />
    </svg>
  );
}

/** Lencana bulat putih bergaris biru di pojok kanan bawah ilustrasi. */
function Badge({ cx = 52, cy = 50, children }: { cx?: number; cy?: number; children: React.ReactNode }) {
  return (
    <g>
      <circle cx={cx} cy={cy} r="11" fill="#fff" />
      <circle cx={cx} cy={cy} r="9" />
      <g fill="none" stroke="#fff" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round">
        {children}
      </g>
    </g>
  );
}

/** Tenda stan (atap bergelombang + badan). */
function Tent() {
  return (
    <>
      <path d="M14 58V32h44v26z" style={tint(SOFT)} />
      <path d="M18 14h36l7 15H11z" />
      <path
        d="M11 29h50c0 3.6-2.6 6-5.6 6S50 32.6 50 29c0 3.6-2.6 6-5.6 6S39 32.6 39 29c0 3.6-2.6 6-5.6 6S28 32.6 28 29c0 3.6-2.6 6-5.6 6S17 32.6 17 29c0 3.6-2.6 6-5.6 6z"
        style={tint(0.75)}
      />
      <path d="M27 14h6l-2 15h-7zM39 14h6l3 15h-7z" style={whiteOn(0.35)} />
      <rect x="8" y="57" width="56" height="3" rx="1.5" style={tint(0.5)} />
    </>
  );
}

const art: Record<EmptyArtName, React.ReactNode> = {
  // Voucher kosong / belum punya voucher.
  ticket: (
    <>
      <path
        d="M14 22h44a4 4 0 0 0 4 4v4a6 6 0 0 0 0 12v4a4 4 0 0 0-4 4H14a4 4 0 0 0-4-4v-4a6 6 0 0 0 0-12v-4a4 4 0 0 0 4-4z"
        transform="rotate(-8 36 36)"
      />
      <g transform="rotate(-8 36 36)" fill="#fff">
        <path d="M45 25v3M45 32v3M45 39v3M45 46v3" stroke="#fff" strokeWidth="1.8" strokeLinecap="round" />
        <path d="m22.5 43.5 13-13" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" />
        <circle cx="24" cy="32" r="3" />
        <circle cx="34" cy="42" r="3" />
      </g>
      <rect x="46" y="54" width="16" height="4" rx="2" style={tint(SOFT)} />
    </>
  ),
  // Pencarian produk tanpa hasil.
  search: (
    <>
      <path d="M12 25 31 15l19 10v22L31 57 12 47z" style={tint(SOFT)} />
      <path d="M12 25 31 35v22L12 47z" style={tint(0.55)} />
      <path d="M31 35 50 25v22L31 57z" />
      <path d="M12 25 31 15l19 10-19 10z" style={tint(0.35)} />
      <path d="m21.5 20 19 10" stroke="#fff" strokeWidth="1.6" strokeDasharray="2.5 2.5" fill="none" />
      <circle cx="49" cy="46" r="12" fill="#fff" />
      <circle cx="49" cy="46" r="9.5" />
      <circle cx="49" cy="46" r="5.5" fill="#fff" />
      <path d="m56 53 6.5 6.5" stroke="currentColor" strokeWidth="4" strokeLinecap="round" />
    </>
  ),
  // Popular Today belum ada upvote.
  podium: (
    <>
      <rect x="9" y="42" width="17" height="16" rx="2" style={tint(SOFT)} />
      <rect x="46" y="47" width="17" height="11" rx="2" style={tint(SOFT)} />
      <rect x="26" y="33" width="20" height="25" rx="2" />
      <path d="M34 41.5 37 40v11" stroke="#fff" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" fill="none" />
      <rect x="6" y="57" width="60" height="3" rx="1.5" style={tint(0.5)} />
      <circle cx="36" cy="17" r="11" fill="#fff" />
      <circle cx="36" cy="17" r="9" />
      <path d="M36 22v-9.5M31.5 16.5 36 12l4.5 4.5" stroke="#fff" strokeWidth="2.2" strokeLinecap="round" strokeLinejoin="round" fill="none" />
    </>
  ),
  // Stand Populer: acara belum dimulai.
  standSoon: (
    <>
      <Tent />
      <rect x="24" y="41" width="12" height="17" rx="1.5" fill="#fff" />
      <Badge>
        <path d="M52 45v5l3.2 2" />
      </Badge>
    </>
  ),
  // Belum ada check-in hari ini.
  checkin: (
    <>
      <Tent />
      <rect x="21" y="39" width="15" height="15" rx="2" fill="#fff" />
      <path d="M24 42h4v4h-4zM30 48h3v3h-3zM24 49h3v2h-3zM30 42h3v3h-3z" />
      <Badge>
        <path d="m48 50 3 3 5-6" />
      </Badge>
    </>
  ),
  // Wishlist kosong.
  heart: (
    <>
      <rect x="12" y="20" width="34" height="38" rx="6" style={tint(SOFT)} transform="rotate(-6 29 39)" />
      <path d="M38 58S19 46.5 19 33.5C19 27.7 23.3 24 28 24c4.2 0 7.2 2.6 10 6.3 2.8-3.7 5.8-6.3 10-6.3 4.7 0 9 3.7 9 9.5C57 46.5 38 58 38 58z" />
      <path d="M26.5 30.5c-1.8.5-3 2-3.2 4" stroke="#fff" strokeWidth="2.2" strokeLinecap="round" fill="none" strokeOpacity="0.8" />
    </>
  ),
  // Bisnis tidak ditemukan.
  store: (
    <>
      <Tent />
      <rect x="24" y="41" width="12" height="17" rx="1.5" fill="#fff" />
      <Badge>
        <path d="M49.2 47.5a2.9 2.9 0 1 1 3.9 2.7c-.7.3-1.1.9-1.1 1.6v.4" />
        <path d="M52 55.2v.1" strokeWidth="2.8" />
      </Badge>
    </>
  ),
  // Stan tidak ditemukan di peta.
  pinSearch: (
    <>
      <path d="M8 22 24 16l24 6 16-6v36l-16 6-24-6-16 6z" style={tint(SOFT)} />
      <path d="M24 16v36M48 22v36" stroke="#fff" strokeWidth="1.6" strokeOpacity="0.8" fill="none" />
      <path d="M32 47S20 36.5 20 27.5a12 12 0 0 1 24 0C44 36.5 32 47 32 47z" />
      <circle cx="32" cy="27.5" r="4.5" fill="#fff" />
      <Badge cx={52} cy={50}>
        <circle cx="51" cy="49" r="3.2" />
        <path d="m53.4 51.4 2.4 2.4" />
      </Badge>
    </>
  ),
  // Belum ada pembaruan dari stan.
  news: (
    <>
      <rect x="10" y="16" width="40" height="42" rx="5" style={tint(SOFT)} transform="rotate(-6 30 37)" />
      <rect x="18" y="14" width="40" height="44" rx="5" />
      <rect x="24" y="21" width="28" height="12" rx="2.5" fill="#fff" />
      <path d="M24 39h28M24 45h20M24 51h24" stroke="#fff" strokeWidth="2.4" strokeLinecap="round" strokeOpacity="0.75" fill="none" />
    </>
  ),
};
