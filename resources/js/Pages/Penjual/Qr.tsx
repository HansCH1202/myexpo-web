import { Head, usePage } from "@inertiajs/react";
import { QrCode } from "@/components/qr/QrCode";
import pv from "@/components/business/profile.module.css";
import { PageIntro } from "@/components/ui/EmptyState";
import { cx, ui } from "@/components/ui/Controls";
import { Icon } from "@/components/ui/Icon";
import type { SellerPageProps } from "./parts/types";
import styles from "./parts/qr.module.css";

type Props = { name: string; standCode: string | null; checkinUrl: string | null };

export default function Qr({ name, standCode, checkinUrl }: Props) {
  const logoUrl = usePage<SellerPageProps>().props.sellerBusiness?.logoUrl ?? null;
  return (
    <>
      <Head title="QR check-in" />
      {/* Banner judul seperti halaman pengunjung. */}
      <div className={cx(styles.intro, styles.noPrint)}>
        <PageIntro
          title="QR check-in stan"
          actions={
            checkinUrl ? (
              <button type="button" className={cx(ui.btn, ui.solid)} onClick={() => window.print()}>
                <Icon name="copy" size={14} />
                Cetak
              </button>
            ) : undefined
          }
        >
          Cetak dan tempel di stan agar pengunjung bisa check-in. Jangan dibagikan di media sosial.
        </PageIntro>
      </div>
      {checkinUrl ? (
        <>
          {/* QR di tengah latar gradasi + grid (sama seperti halaman Pindai pengunjung). */}
          <section className={cx(pv.card, styles.sheet)}>
            <b className={styles.title}>Check-in di sini!</b>
            <span className={styles.stand}>
              {name} — Stan {standCode}
            </span>
            <span className={styles.qr}>
              <QrCode value={checkinUrl} size={260} label={`QR check-in stan ${standCode}`} logoUrl={logoUrl} />
            </span>
            <span className={styles.hint}>Pindai pakai kamera HP atau menu Pindai di MyExpo</span>
          </section>
        </>
      ) : (
        <p className={ui.note}>Nomor stan belum ditentukan panitia. QR muncul setelah stan diatur.</p>
      )}
    </>
  );
}
