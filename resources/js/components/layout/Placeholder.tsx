import { Head } from "@inertiajs/react";
import { EmptyState, PageIntro } from "@/components/ui/EmptyState";

/** Halaman sementara selama dipindahkan dari versi Next.js. Hapus bila semua halaman sudah jadi. */
export function Placeholder({ title }: { title: string }) {
  return (
    <>
      <Head title={title} />
      <PageIntro title={title} />
      <EmptyState icon="clock" title="Sedang dipindahkan">
        Halaman ini sedang dipindahkan ke versi baru.
      </EmptyState>
    </>
  );
}
