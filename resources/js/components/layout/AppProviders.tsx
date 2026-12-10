import { usePage } from "@inertiajs/react";
import { useEffect } from "react";
import { ToastProvider, useToast } from "@/components/ui/Toast";

/** Tampilkan pesan `notice` dari server (redirect ->with('success'|'error')) sebagai toast. */
function NoticeToasts() {
  const { notice } = usePage().props;
  const toast = useToast();

  useEffect(() => {
    if (notice.error) toast(notice.error, "info");
    else if (notice.success) toast(notice.success);
  }, [notice.error, notice.success, toast]);

  return null;
}

/** Konteks yang dibutuhkan semua area: toast + pesan dari server. */
export function AppProviders({ children }: { children: React.ReactNode }) {
  return (
    <ToastProvider>
      <NoticeToasts />
      {children}
    </ToastProvider>
  );
}
