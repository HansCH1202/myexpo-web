import { Link } from "@inertiajs/react";
import { cx } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import { formatDate, jakartaDate } from "@/lib/time";
import styles from "./passport.module.css";

/** Data Passport dari server (VisitorData::passport): hanya stamp milik pengguna sendiri. */
/** Singkatan bulan untuk tanggal di sobekan tiket (mis. "14–17 Desember 2026"). */
const MONTHS = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];

export type PassportData = {
    target: number;
    stamps: { standCode: string; name: string; color: string; logoUrl: string | null }[];
};

/** Info acara dari server (VisitorData::event). */
export type EventView = {
    name: string;
    startsOn: string;
    endsOn: string;
    opensAt: string;
    closesAt: string;
    /** Hari ke-berapa acara (1..length), null bila bukan hari acara. */
    day: number | null;
    length: number;
    /** Tanggal hari ini di Asia/Jakarta menurut server. */
    today: string;
};

/** Bar barcode palsu (lebar relatif), dekorasi tiket saja. */
const BARCODE = [
    3, 1, 2, 1, 1, 3, 1, 2, 2, 1, 3, 1, 1, 2, 1, 3, 2, 1, 1, 2, 3, 1, 2, 1, 1,
    3, 1, 2,
];

/** Passport hari ini: satu stamp untuk setiap stan berbeda yang dikunjungi (check-in). */
export function PassportCard({
    passport,
    event,
    scan = true,
}: {
    passport: PassportData;
    event: EventView;
    /** Tampilkan tombol "Pindai QR" (tidak perlu di halaman check-in sendiri). */
    scan?: boolean;
}) {
    const { stamps, target } = passport;
    const day = event.day;
    // Passport selalu tampil. Di luar hari acara hanya tombol Pindai QR yang nonaktif
    // (server juga menolak check-in di luar hari acara).
    const before = (event.today || jakartaDate()) < event.startsOn;
    const closedNote = before
        ? `Check-in dibuka ${formatDate(event.startsOn)}`
        : "Acara sudah selesai";
    const scanButton = (place: string) =>
        day === null ? (
            <button
                type="button"
                className={cx(styles.scanBtn, place, styles.scanBtnOff)}
                disabled
                title={closedNote}
                aria-label={`Pindai QR (${closedNote})`}
            >
                <Icon name="scan" size={15} />
                Pindai QR
            </button>
        ) : (
            <Link href="/pindai" className={cx(styles.scanBtn, place)}>
                <Icon name="scan" size={15} />
                Pindai QR
            </Link>
        );

    return (
        // Pembungkus membawa bayangan (drop-shadow) supaya bayangan ikut lekuk takik yang dipotong.
        <div className={styles.ticket}>
        <section className={styles.passport} aria-label="Passport hari ini">
            {/* Sobekan tiket: barcode palsu + tanggal acara, dipisah garis putus-putus. */}
            <div className={styles.stub} aria-hidden="true">
                <Barcode className={styles.barcode} />
                <Barcode className={styles.barcodeRow} horizontal />
                <span className={`${styles.stubText} num`}>
                    {Number(event.startsOn.slice(8, 10))}–
                    {Number(event.endsOn.slice(8, 10))}{" "}
                    {MONTHS[Number(event.startsOn.slice(5, 7)) - 1]}{" "}
                    {event.startsOn.slice(0, 4)}
                </span>
            </div>
            <div className={styles.content}>
                <div className={styles.top}>
                    <div className={styles.titleBlock}>
                        <span className={styles.eyebrow}>
                            Expo Passport{day ? ` · Hari ${day}` : ""}
                        </span>
                        <h2 className={styles.title}>
                            Penuhi passport-mu!{" "}
                            <span className={styles.line}>Eksplor semua stand</span>
                        </h2>
                        <p className={styles.desc}>
                            Pindai QR check-in di tiap stan yang kamu datangi.{" "}
                            <span className={styles.line}>Satu stan, satu stamp.</span>
                        </p>
                    </div>
                    {scan ? scanButton(styles.scanBtnTop) : null}
                </div>
                <div className={styles.progressRow}>
                    <div className={styles.stamps}>
                        {Array.from(
                            { length: Math.max(target, stamps.length) },
                            (_, i) => {
                                const c = stamps[i];
                                if (!c) {
                                    return (
                                        <span
                                            key={i}
                                            className={`${styles.stamp} num`}
                                        >
                                            {i + 1}
                                        </span>
                                    );
                                }
                                return (
                                    <span
                                        key={i}
                                        className={`${styles.stamp} ${styles.on}${c.logoUrl ? ` ${styles.logo}` : ""}`}
                                        style={
                                            {
                                                "--c": `var(--${c.color})`,
                                            } as React.CSSProperties
                                        }
                                        title={c.name}
                                    >
                                        {c.logoUrl ? (
                                            <img src={c.logoUrl} alt={c.name} />
                                        ) : (
                                            c.standCode
                                        )}
                                    </span>
                                );
                            },
                        )}
                    </div>
                    <div className={styles.side}>
                        <span className={`${styles.count} num`}>
                            <b>{stamps.length}</b>/{target}
                        </span>
                        {/* HP: tombol Pindai QR di bawah hitungan (di desktop tombolnya di samping judul). */}
                        {scan ? scanButton(styles.scanBtnSide) : null}
                    </div>
                </div>
            </div>
        </section>
        </div>
    );
}

/**
 * Barcode palsu dari pola BARCODE. Tegak (bar mendatar tersusun ke bawah) untuk sobekan di
 * samping; `horizontal` (bar tegak berjajar ke kanan) untuk sobekan di atas pada layar HP.
 */
function Barcode({
    className,
    horizontal = false,
}: {
    className: string;
    horizontal?: boolean;
}) {
    const length = BARCODE.reduce((a, b) => a + b, 0);
    const bars: React.ReactNode[] = [];
    let at = 0;
    BARCODE.forEach((size, i) => {
        // Bar genap hitam, bar ganjil celah.
        if (i % 2 === 0) {
            bars.push(
                horizontal ? (
                    <rect key={i} x={at} y="0" width={size} height="10" />
                ) : (
                    <rect key={i} x="0" y={at} width="10" height={size} />
                ),
            );
        }
        at += size;
    });

    return (
        <svg
            className={className}
            viewBox={horizontal ? `0 0 ${length} 10` : `0 0 10 ${length}`}
            preserveAspectRatio="none"
        >
            {bars}
        </svg>
    );
}
