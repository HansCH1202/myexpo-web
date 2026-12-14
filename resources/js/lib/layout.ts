/**
 * Denah expo MB48: lapangan 30 × 30 m, 10 pulau, 38 tenda (sama dengan
 * app/Http/Requests/Admin/StandLayout.php; ubah keduanya bersamaan).
 *
 * - Tenda berhuruf A–Z lalu AA–AL. Di tiap pulau urutannya kiri bawah, kanan bawah,
 *   kiri atas, kanan atas. Pulau 1 dan 2 hanya 3 tenda (tenda dekat panggung dihapus).
 * - Satu tenda = 2 slot brand: slot 1 di sisi atas/bawah yang menghadap jalan, slot 2 di
 *   sisi kiri/kanan. Kode stan = huruf tenda + slot, mis. "AF2".
 * - Tenda AE (Tel-U Fresh), AI (sponsor), dan AJ (endowment) dipakai penuh, tanpa slot brand.
 *
 * Koordinat di bawah SKEMATIS (satuan ≈ meter, jarak antarbaris dilebarkan supaya titik
 * slot dan logo muat). Ukuran asli ada di denah logistik panitia.
 */

export const TENT_SIZE = 3;
export const ISLAND_SIZE = 6;
export const VENUE = { width: 36, height: 47 } as const;

type Corner = "bl" | "br" | "tl" | "tr";

export type Island = { code: string; x: number; y: number; tents: [string, Corner][] };

const COL = { left: 3, mid: 15, right: 27 };
const ROW = [4, 15, 26, 37];

const four = (a: string, b: string, c: string, d: string): [string, Corner][] => [
  [a, "bl"],
  [b, "br"],
  [c, "tl"],
  [d, "tr"],
];

export const ISLANDS: Island[] = [
  { code: "1", x: COL.left, y: ROW[0], tents: [["A", "bl"], ["B", "br"], ["C", "tr"]] },
  { code: "2", x: COL.right, y: ROW[0], tents: [["D", "bl"], ["E", "br"], ["F", "tl"]] },
  { code: "3", x: COL.left, y: ROW[1], tents: four("G", "H", "I", "J") },
  { code: "4", x: COL.mid, y: ROW[1], tents: four("K", "L", "M", "N") },
  { code: "5", x: COL.right, y: ROW[1], tents: four("O", "P", "Q", "R") },
  { code: "6", x: COL.left, y: ROW[2], tents: four("S", "T", "U", "V") },
  // Pulau sambutan: di tengah, sedikit lebih dekat ke gerbang.
  { code: "7", x: COL.mid, y: 30, tents: four("W", "X", "Y", "Z") },
  { code: "8", x: COL.right, y: ROW[2], tents: four("AA", "AB", "AC", "AD") },
  { code: "9", x: COL.left, y: ROW[3], tents: four("AE", "AF", "AG", "AH") },
  { code: "10", x: COL.right, y: ROW[3], tents: four("AI", "AJ", "AK", "AL") },
];

/** Tenda penuh (bukan slot brand). */
export const RESERVED: Record<string, string> = { AE: "Tel-U Fresh", AI: "Sponsor", AJ: "Endowment" };

/** Slot khusus panitia: hanya label di peta (tanpa akun/profil bisnis), tidak bisa diberikan ke brand. */
export const RESERVED_SLOTS: Record<string, string> = { S2: "HIMA MBTI", AL2: "Pending" };

export const LANDMARKS = {
  stage: { x: 13, y: 4, w: 10, h: 4, label: "Panggung" },
  gate: { x: 9, y: 45.6, w: 18, h: 0.6, label: "Gerbang masuk-keluar" },
} as const;

/** Jarak titik slot dari tepi tenda dan jari-jarinya. */
const SLOT_GAP = 1.3;
export const SLOT_R = 0.85;

export type Slot = { code: string; slot: 1 | 2; cx: number; cy: number };
export type Tent = { letter: string; island: Island; x: number; y: number; reserved: string | null; slots: Slot[] };

export const TENTS: Tent[] = ISLANDS.flatMap((island) =>
  island.tents.map(([letter, corner]) => {
    const x = island.x + (corner[1] === "r" ? TENT_SIZE : 0);
    const y = island.y + (corner[0] === "b" ? TENT_SIZE : 0);
    const reserved = RESERVED[letter] ?? null;
    const top = corner[0] === "t";
    const left = corner[1] === "l";
    const slots: Slot[] = reserved
      ? []
      : [
          // Slot 1: tengah sisi atas (tenda atas) atau bawah (tenda bawah).
          { code: `${letter}1`, slot: 1, cx: x + TENT_SIZE / 2, cy: top ? y - SLOT_GAP : y + TENT_SIZE + SLOT_GAP },
          // Slot 2: tengah sisi kiri (tenda kiri) atau kanan (tenda kanan).
          { code: `${letter}2`, slot: 2, cx: left ? x - SLOT_GAP : x + TENT_SIZE + SLOT_GAP, cy: y + TENT_SIZE / 2 },
        ];
    return { letter, island, x, y, reserved, slots };
  }),
);

/** Slot yang bisa diisi brand (tanpa slot khusus panitia). */
export const SLOTS: Slot[] = TENTS.flatMap((t) => t.slots).filter((s) => !RESERVED_SLOTS[s.code]);

/** Kode stan: huruf tenda (A–Z, AA–AL) + slot 1/2, mis. "AF2". */
export const STAND_CODE_RE = /^([A-Z]|A[A-L])([12])$/;

export function parseStandCode(code: string): { tent: Tent; slot: 1 | 2 } | null {
  const m = STAND_CODE_RE.exec(code.trim().toUpperCase());
  if (!m) return null;
  if (RESERVED_SLOTS[`${m[1]}${m[2]}`]) return null;
  const tent = TENTS.find((t) => t.letter === m[1] && !t.reserved);
  return tent ? { tent, slot: Number(m[2]) as 1 | 2 } : null;
}

/** Pulau (1–10) dari kode stan; null bila kode tidak ada di denah. */
export function islandOfStand(code: string): string | null {
  return parseStandCode(code)?.tent.island.code ?? null;
}

/** Brand ini berjualan di batch tersebut? (batch 3 = kedua batch) */
export const inBatch = (businessBatch: number, batch: number) => businessBatch === batch || businessBatch === 3;
