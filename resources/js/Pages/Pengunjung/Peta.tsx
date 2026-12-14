import { CategoryDivider } from "@/components/product/CategoryChips";
import { useDebounced } from "@/lib/useDebounced";
import { EmptyCard } from "@/components/product/EmptyCard";
import { Head, Link } from "@inertiajs/react";
import { useEffect, useLayoutEffect, useRef, useState } from "react";
import { standStatusLabel } from "@/components/business/StatusPill";
import { PageIntro } from "@/components/ui/EmptyState";
import introStyles from "./intro.module.css";
import { Icon } from "@/components/ui/Icon";
import { cx, Tabs, ui } from "@/components/ui/Controls";
import {
  inBatch,
  ISLAND_SIZE,
  ISLANDS,
  LANDMARKS,
  parseStandCode,
  RESERVED_SLOTS,
  SLOT_R,
  TENT_SIZE,
  TENTS,
  VENUE,
  type Slot,
  type Tent,
} from "@/lib/layout";
import type { Business, Category } from "@/lib/types";
import styles from "./peta.module.css";
import productStyles from "@/components/product/product.module.css";
import { StickerTag } from "@/components/product/StickerTag";
import { categoryIcon } from "@/components/product/categoryIcon";

/** Tingkat zoom; lebar dasar denah diatur di peta.module.css. */
const ZOOMS = [1, 1.4, 1.8, 2.2];

type Batch = "1" | "2";

type Props = {
  initialStand: string | null;
  /** Batch yang dibuka pertama: batch yang berjualan hari ini (Batch 1 sebelum acara). */
  initialBatch: 1 | 2;
  /** Tanggal jualan tiap batch (YYYY-MM-DD). */
  batchDays: Record<1 | 2, { from: string; to: string }>;
  businesses: Business[];
  categories: Category[];
  /** Nama produk per bisnis (untuk pencarian & daftar stan). */
  productNames: Record<string, string[]>;
  /** Hari acara: status stan ditampilkan. */
  live: boolean;
};

/**
 * Denah stan per batch. Data diambil dari server setiap halaman dibuka, jadi logo dan profil
 * yang baru diperbarui penjual langsung tampil (hanya bisnis yang tampil ke publik).
 */
export default function Peta({ initialStand, initialBatch, batchDays, businesses, categories, productNames, live }: Props) {
  const initial = initialStand ? parseStandCode(initialStand) : null;
  const [batch, setBatch] = useState<Batch>(String(initialBatch) as Batch);
  const [tentLetter, setTentLetter] = useState<string | null>(initial?.tent.letter ?? null);
  const [selectedCode, setSelectedCode] = useState<string | null>(initial ? initialStand : null);
  const scroller = useRef<HTMLDivElement>(null);
  const [zoom, setZoom] = useState(0);
  const [query, setQuery] = useState("");
  // Titik tengah tampilan sebelum zoom berubah, supaya posisi tetap setelah zoom.
  const anchor = useRef<number | null>(null);

  const shown = businesses.filter((b) => inBatch(b.batch, Number(batch)));
  const byCode = new Map(shown.map((b) => [b.standCode, b]));
  const categoryById = new Map(categories.map((c) => [c.id, c]));
  const productsOf = (id: string) => productNames[id] ?? [];
  const colorOf = (b: Business | undefined) => mapColor(categoryById.get(b?.categoryId ?? -1));
  const zoneOf = (b: Business) => b.zone || parseStandCode(b.standCode)?.tent.island.code || "-";
  // Disaring setelah berhenti mengetik (debounce), supaya daftar tidak berkedip setiap huruf.
  const q = useDebounced(query).trim().toLowerCase();
  const sorted = [...shown]
    .sort((a, b) => standOrder(a.standCode) - standOrder(b.standCode))
    .filter((b) => {
      if (!q) return true;
      const cat = categoryById.get(b.categoryId)?.name ?? "";
      return [b.name, b.standCode, `pulau ${zoneOf(b)}`, cat, ...productsOf(b.id)].join(" ").toLowerCase().includes(q);
    });
  const tent = TENTS.find((t) => t.letter === tentLetter) ?? null;
  const filled = shown.filter((b) => byCode.get(b.standCode) === b && parseStandCode(b.standCode)).length;

  // Di HP denah lebih lebar dari layar: mulai dari tengah, atau dari tenda yang dipilih.
  useEffect(() => {
    const el = scroller.current;
    if (!el || el.scrollWidth <= el.clientWidth) return;
    const focusX = initial ? (initial.tent.x + TENT_SIZE / 2) / VENUE.width : 0.5;
    el.scrollLeft = focusX * el.scrollWidth - el.clientWidth / 2;
    // Hanya saat pertama dibuka.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    if (!selectedCode) return;
    // Ditunda sedikit supaya tidak bertabrakan dengan scroll-ke-atas saat pindah halaman.
    const t = setTimeout(() => document.getElementById("denah")?.scrollIntoView({ block: "start", behavior: "smooth" }), 150);
    return () => clearTimeout(t);
  }, [selectedCode]);

  useLayoutEffect(() => {
    const el = scroller.current;
    if (!el || anchor.current === null) return;
    el.scrollLeft = anchor.current * el.scrollWidth - el.clientWidth / 2;
    anchor.current = null;
  }, [zoom]);

  // Piksel per satuan denah, supaya teks gerbang tetap 12px di layar berapa pun lebarnya.
  useEffect(() => {
    const svg = scroller.current?.querySelector("svg");
    if (!svg) return;
    // Dipasang di pembungkus denah: dipakai teks gerbang dan posisi tombol zoom.
    const wrap = scroller.current!.parentElement!;
    const ro = new ResizeObserver(() => wrap.style.setProperty("--ppu", String(svg.getBoundingClientRect().width / VENUE.width)));
    ro.observe(svg);
    return () => ro.disconnect();
  }, []);

  const changeZoom = (step: number) => {
    const el = scroller.current;
    if (el) anchor.current = (el.scrollLeft + el.clientWidth / 2) / el.scrollWidth;
    setZoom((z) => Math.min(Math.max(z + step, 0), ZOOMS.length - 1));
  };

  const pickTent = (t: Tent, code: string | null = null) => {
    setTentLetter(t.letter);
    setSelectedCode(code);
  };

  const batchTabs = (
    <Tabs
      label="Batch jualan"
      fillMobile
      value={batch}
      onChange={(v) => {
        setBatch(v);
        setSelectedCode(null);
      }}
      options={[
        {
          value: "1",
          label: `Batch 1 · ${dayRange(batchDays[1])}`,
        },
        {
          value: "2",
          label: `Batch 2 · ${dayRange(batchDays[2])}`,
        },
      ]}
    />
  );

  return (
    <>
      <Head title="Peta stan" />
      <div className={introStyles.card}>
        <PageIntro title="Peta stan" actions={<div className={styles.introTabs}>{batchTabs}</div>}>
          Ketuk tenda atau logo brand di denah untuk melihat stannya. Satu tenda berisi dua brand.
        </PageIntro>
      </div>
      <CategoryDivider />

      <div className={styles.layout}>
        <section className={styles.map} id="denah" aria-label="Denah expo">
          {/* HP: tab batch di atas denah; web: di banner header. */}
          <div className={styles.mapHead}>{batchTabs}</div>
          <div className={cx(styles.legend, styles.legendTop)}>
            {legendGroups(categories).map((g) => (
              <span key={g.color}>
                <i style={{ background: `var(--${g.color})` }} />
                {g.label}
              </span>
            ))}
          </div>

          <p className={styles.swipe}>Geser denah ke samping untuk melihat seluruh area.</p>

          <div className={styles.planWrap}>
            <div className={styles.zoom} role="group" aria-label="Zoom denah">
              <button type="button" onClick={() => changeZoom(1)} disabled={zoom === ZOOMS.length - 1} aria-label="Perbesar denah">
                <Icon name="plus" size={16} />
              </button>
              <button type="button" onClick={() => changeZoom(-1)} disabled={zoom === 0} aria-label="Perkecil denah">
                <Icon name="minus" size={16} />
              </button>
            </div>
            <div className={styles.scroller} ref={scroller}>
              <svg
                className={styles.plan}
                style={
                  {
                    "--z": ZOOMS[zoom],
                  } as React.CSSProperties
                }
                viewBox={`0 0 ${VENUE.width} ${VENUE.height}`}
                role="group"
                aria-label={`Denah tenda batch ${batch}`}
              >
                <defs>
                  {/* Satu bentuk lingkaran untuk memotong logo di setiap slot. */}
                  <clipPath id="slot-clip" clipPathUnits="objectBoundingBox">
                    <circle cx="0.5" cy="0.5" r="0.5" />
                  </clipPath>
                </defs>
                <rect x="0.3" y="0.3" width={VENUE.width - 0.6} height={VENUE.height - 0.6} rx="0.8" className={styles.floor} />

                <rect
                  x={LANDMARKS.stage.x}
                  y={LANDMARKS.stage.y}
                  width={LANDMARKS.stage.w}
                  height={LANDMARKS.stage.h}
                  rx="0.4"
                  className={styles.stage}
                />
                <text
                  x={LANDMARKS.stage.x + LANDMARKS.stage.w / 2}
                  y={LANDMARKS.stage.y + LANDMARKS.stage.h / 2 + 0.3}
                  className={styles.stageText}
                >
                  {LANDMARKS.stage.label}
                </text>
                <rect
                  x={LANDMARKS.gate.x}
                  y={LANDMARKS.gate.y}
                  width={LANDMARKS.gate.w}
                  height={LANDMARKS.gate.h}
                  rx="0.5"
                  className={styles.gate}
                />
                <text x={LANDMARKS.gate.x + LANDMARKS.gate.w / 2} y={LANDMARKS.gate.y - 0.45} className={styles.gateText}>
                  {LANDMARKS.gate.label}
                </text>

                {/* Tenda: area ketuk per tenda (huruf di tengah). */}
                {TENTS.map((t) => {
                  const on = tentLetter === t.letter;
                  // Tenda aktif: garis biru hanya di sisi yang terisi brand (arah logonya).
                  // Tenda kosong: tanpa garis biru, hanya isi biru.
                  const sideOf = (sl: Slot) =>
                    sl.cy < t.y
                      ? [t.x, t.y, t.x + TENT_SIZE, t.y]
                      : sl.cy > t.y + TENT_SIZE
                        ? [t.x, t.y + TENT_SIZE, t.x + TENT_SIZE, t.y + TENT_SIZE]
                        : sl.cx < t.x
                          ? [t.x, t.y, t.x, t.y + TENT_SIZE]
                          : [t.x + TENT_SIZE, t.y, t.x + TENT_SIZE, t.y + TENT_SIZE];
                  const edges = on ? t.slots.filter((sl) => byCode.get(sl.code)).map(sideOf) : [];
                  const names = t.slots.map((s) => byCode.get(s.code)?.name ?? RESERVED_SLOTS[s.code]).filter(Boolean);
                  const note = t.reserved ?? t.slots.map((s) => (byCode.get(s.code) ? null : RESERVED_SLOTS[s.code])).find(Boolean);
                  return (
                    <g
                      key={t.letter}
                      role="button"
                      tabIndex={0}
                      aria-pressed={on}
                      aria-label={`Tenda ${t.letter}, pulau ${t.island.code}${
                        t.reserved ? `, ${t.reserved}` : names.length ? `: ${names.join(", ")}` : ", belum terisi"
                      }`}
                      className={cx(styles.tent, t.reserved && styles.tentReserved, on && styles.tentOn)}
                      onClick={() => pickTent(t)}
                      onKeyDown={(e) => {
                        if (e.key === "Enter" || e.key === " ") {
                          e.preventDefault();
                          pickTent(t);
                        }
                      }}
                    >
                      <rect x={t.x} y={t.y} width={TENT_SIZE} height={TENT_SIZE} className={styles.tentBox} />
                      {edges.map((e) => (
                        <line key={e.join()} x1={e[0]} y1={e[1]} x2={e[2]} y2={e[3]} className={styles.tentEdge} />
                      ))}
                      {/* Tulisan di dalam kotak: tenda penuh (Sponsor, dst.) atau slot khusus panitia (HIMA MBTI). */}
                      <text x={t.x + TENT_SIZE / 2} y={t.y + (note ? 1.4 : 1.9)} className={styles.tentNo}>
                        {t.letter}
                      </text>
                      {note ? (
                        <text x={t.x + TENT_SIZE / 2} y={t.y + 2.3} className={styles.tentNote}>
                          {note}
                        </text>
                      ) : null}
                    </g>
                  );
                })}

                {/* Nomor pulau di titik temu tenda. */}
                {ISLANDS.map((isl) => (
                  <g key={isl.code} aria-hidden="true">
                    <circle cx={isl.x + ISLAND_SIZE / 2} cy={isl.y + ISLAND_SIZE / 2} r="0.75" className={styles.islandTag} />
                    <text x={isl.x + ISLAND_SIZE / 2} y={isl.y + ISLAND_SIZE / 2 + 0.3} className={styles.islandText}>
                      {isl.code}
                    </text>
                  </g>
                ))}

                {/* Slot brand: logo (atau inisial) di lingkaran warna kategori; kosong = garis putus. */}
                {TENTS.flatMap((t) =>
                  t.slots.map((s) => (
                    <SlotMark
                      key={s.code}
                      slot={s}
                      business={byCode.get(s.code)}
                      color={colorOf(byCode.get(s.code))}
                      live={live}
                      selected={selectedCode === s.code}
                      onPick={() => pickTent(t, s.code)}
                    />
                  )),
                )}
              </svg>
            </div>
          </div>
        </section>

        <aside className={styles.side}>
          <TentDetail tent={tent} byCode={byCode} categories={categories} live={live} highlight={selectedCode} />

          <div className={cx(ui.secH, styles.sideH)}>
            <h2>Daftar stan Batch {batch}</h2>
            <span className={`${styles.sideCount} num`}>{shown.length} stan</span>
          </div>
          <label className={styles.search}>
            <Icon name="search" />
            <span className="visually-hidden">Cari stan</span>
            <input
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Cari nama bisnis, kode stan, atau produk"
              autoComplete="off"
              enterKeyHint="search"
            />
          </label>
          {sorted.length ? null : (
            <EmptyCard art="pinSearch" title="Stan tidak ditemukan">
              Coba nama brand, produk, atau kode stan (mis. AF2).
            </EmptyCard>
          )}
          <ul className={styles.list} hidden={!sorted.length}>
            {sorted.map((b) => (
              <li key={b.id} className={cx(styles.row, selectedCode === b.standCode && styles.rowSel)}>
                <button
                  type="button"
                  className={styles.rowLink}
                  onClick={() => {
                    const spot = parseStandCode(b.standCode);
                    if (spot) pickTent(spot.tent, b.standCode);
                  }}
                >
                  <BrandMark business={b} color={colorOf(b)} />
                  <span className={styles.rowMid}>
                    <b>{b.name}</b>
                    <small>
                      Pulau {zoneOf(b)} — {categoryById.get(b.categoryId)?.name}
                    </small>
                  </span>
                  {live ? (
                    <span className={styles.rowEnd}>
                      <span className={styles.rowStatus}>
                        <StickerTag color={standStatusLabel[b.standStatus].color}>
                          {standStatusLabel[b.standStatus].label}
                        </StickerTag>
                      </span>
                    </span>
                  ) : null}
                </button>
              </li>
            ))}
          </ul>
        </aside>
      </div>
    </>
  );
}

/** Kategori yang satu kelompok warna di denah (Fashion, Aksesoris, Kraft = pink). */
const MAP_GROUPS: { slugs: string[]; color: string; label: string }[] = [
  { slugs: ["fashion", "accessories", "kraft"], color: "pink", label: "Fashion, Aksesoris, Kraft" },
  // Ungu kosong karena Aksesoris digabung ke pink: Demo Apps memakai ungu di denah.
  { slugs: ["demo-apps"], color: "purple", label: "Demo Apps" },
];

/** Warna kategori di denah (kelompok di atas memakai satu warna). */
function mapColor(category: Category | undefined) {
  if (!category) return "muted";
  return MAP_GROUPS.find((g) => g.slugs.includes(category.slug))?.color ?? category.color;
}

/** Keterangan denah: satu baris per warna, urutan kategori. */
function legendGroups(categories: Category[]) {
  const out: { color: string; label: string }[] = [];
  for (const c of categories) {
    const group = MAP_GROUPS.find((g) => g.slugs.includes(c.slug));
    const color = group?.color ?? c.color;
    if (out.some((o) => o.color === color)) continue;
    out.push({ color, label: group?.label ?? c.name });
  }
  return out;
}

/** Logo brand dengan label kode stan di tengah bawah (seperti logo di papan ranking). */
function BrandMark({ business, color, code }: { business: Business | undefined; color: string; code?: string }) {
  return (
    <span className={styles.mark} style={{ "--c": `var(--${color})` } as React.CSSProperties}>
      <span className={styles.markLogo}>
        {business?.logoUrl ? <img src={business.logoUrl} alt="" /> : business ? initials(business.name) : null}
      </span>
      <span className={`${styles.markCode} num`}>{code ?? business?.standCode}</span>
    </span>
  );
}

/** Urutan stan seperti di denah: A1, A2, B1 … Z2, AA1 … AL2. */
function standOrder(code: string) {
  const m = /^([A-Z]{1,2})([12])$/.exec(code);
  if (!m) return 9999;
  const letters = m[1].length === 1 ? m[1].charCodeAt(0) - 65 : 26 + m[1].charCodeAt(1) - 65;
  return letters * 2 + Number(m[2]);
}

/** "14–15 Des" dari rentang tanggal YYYY-MM-DD. */
function dayRange({ from, to }: { from: string; to: string }) {
  const month = new Date(`${to}T00:00:00`).toLocaleDateString("id-ID", {
    month: "short",
  });
  return `${Number(from.slice(8, 10))}–${Number(to.slice(8, 10))} ${month}`;
}

/** Inisial maks. 2 huruf dari kata yang diawali huruf/angka ("Dim & Sum" → "DS"). */
const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter((w) => /^[\p{L}\p{N}]/u.test(w))
    .slice(0, 2)
    .map((w) => w[0]!.toUpperCase())
    .join("");

/** Titik slot di luar tenda: logo brand bila ada, inisial bila belum, garis putus bila kosong. */
function SlotMark({
  slot,
  business,
  color,
  live,
  selected,
  onPick,
}: {
  slot: Slot;
  business: Business | undefined;
  color: string | undefined;
  live: boolean;
  selected: boolean;
  onPick: () => void;
}) {
  const reserved = RESERVED_SLOTS[slot.code];
  // Slot khusus panitia: tidak digambar di sini; tulisannya ada di dalam kotak tenda.
  if (!business && reserved) return null;
  if (!business) {
    return <circle cx={slot.cx} cy={slot.cy} r={SLOT_R * 0.75} className={styles.slotEmpty} aria-hidden="true" />;
  }
  const size = SLOT_R * 2 - 0.3;
  return (
    <g
      role="button"
      tabIndex={0}
      aria-label={`Stan ${slot.code}: ${business.name}`}
      className={cx(styles.slot, selected && styles.slotOn)}
      style={{ "--c": `var(--${color ?? "muted"})` } as React.CSSProperties}
      onClick={(e) => {
        e.stopPropagation();
        onPick();
      }}
      onKeyDown={(e) => {
        if (e.key === "Enter" || e.key === " ") {
          e.preventDefault();
          onPick();
        }
      }}
    >
      <title>{`${slot.code} · ${business.name}`}</title>
      <circle cx={slot.cx} cy={slot.cy} r={SLOT_R} className={styles.slotRing} />
      {business.logoUrl ? (
        <image
          href={business.logoUrl}
          x={slot.cx - size / 2}
          y={slot.cy - size / 2}
          width={size}
          height={size}
          preserveAspectRatio="xMidYMid slice"
          clipPath="url(#slot-clip)"
        />
      ) : (
        <text x={slot.cx} y={slot.cy + 0.26} className={styles.slotText}>
          {initials(business.name)}
        </text>
      )}
      {/* Hari acara: titik kecil warna status stan (buka / hampir habis / habis). */}
      {live ? (
        <circle
          cx={slot.cx + SLOT_R * 0.72}
          cy={slot.cy - SLOT_R * 0.72}
          r="0.3"
          className={styles.slotStatus}
          style={
            {
              "--s": `var(--${statusColor[business.standStatus]})`,
            } as React.CSSProperties
          }
        />
      ) : null}
    </g>
  );
}

const statusColor = { open: "up", low: "orange", out: "down", closed: "muted" } as const;

/** Isi tenda terpilih: dua slot brand (atau sponsor/endowment). */
function TentDetail({
  tent,
  byCode,
  categories,
  live,
  highlight,
}: {
  tent: Tent | null;
  byCode: Map<string, Business>;
  categories: Category[];
  live: boolean;
  highlight: string | null;
}) {
  if (!tent) {
    return (
      <div className={styles.detailEmpty}>
        <Icon name="map" size={18} />
        Ketuk salah satu tenda atau logo untuk melihat brand
      </div>
    );
  }
  return (
    <div className={styles.detail}>
      <div className={styles.detailHead}>
        <b>
          Tenda <span className="num">{tent.letter}</span> — Pulau {tent.island.code}
        </b>
      </div>
      {tent.reserved ? (
        <p className={styles.seatEmpty}>Tenda {tent.reserved === "Tel-U Fresh" ? tent.reserved : tent.reserved.toLowerCase()} (satu tenda penuh).</p>
      ) : (
        <ul className={styles.seats}>
          {tent.slots.map((s) => {
            const b = byCode.get(s.code);
            const cat = b ? categories.find((c) => c.id === b.categoryId) : undefined;
            return (
              <li key={s.code} className={cx(highlight === s.code && styles.seatSel)}>
                {b ? (
                  <Link href={`/bisnis/${b.slug}`} className={styles.seatLink}>
                    <span className={styles.seatMark}>
                      <BrandMark business={b} color={mapColor(cat)} code={s.code} />
                      {live ? (
                        <span
                          className={styles.seatDot}
                          style={{ "--c": `var(--${standStatusLabel[b.standStatus].color})` } as React.CSSProperties}
                          title={standStatusLabel[b.standStatus].label}
                          role="img"
                          aria-label={`Status stan: ${standStatusLabel[b.standStatus].label}`}
                        />
                      ) : null}
                    </span>
                    <span className={styles.seatText}>
                      <b>{b.name}</b>
                      {b.description || b.tagline ? <small className={styles.seatDesc}>{b.description || b.tagline}</small> : null}
                    </span>
                    {/* Label kategori di pojok kanan, tengah vertikal. */}
                    {cat ? (
                      <span className={cx(styles.seatTag, productStyles.tagRow)}>
                        <StickerTag color={cat.color} icon={categoryIcon(cat.slug)} iconSize={16}>
                          {cat.name}
                        </StickerTag>
                      </span>
                    ) : null}
                  </Link>
                ) : RESERVED_SLOTS[s.code] ? (
                  <span className={styles.seatEmpty}>
                    {s.code}: {RESERVED_SLOTS[s.code]}
                  </span>
                ) : (
                  <>
                    <BrandMark business={undefined} color="muted" code={s.code} />
                    <span className={styles.seatEmpty}>Belum terisi</span>
                  </>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}
