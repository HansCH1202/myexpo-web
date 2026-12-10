import "@inertiajs/core";

/** Pengguna yang sedang login, persis seperti dikirim HandleInertiaRequests. */
export type AuthUser = {
  id: string;
  username: string;
  displayName: string | null;
  role: "visitor" | "seller" | "admin" | "coordinator";
  businessId: string | null;
};

declare module "@inertiajs/core" {
  export interface InertiaConfig {
    sharedPageProps: {
      auth: { user: AuthUser | null; mustChangePassword: boolean };
      notice: { success: string | null; error: string | null };
      turnstileSiteKey: string | null;
    };
  }
}

declare module "*.module.css" {
  const classes: Record<string, string>;
  export default classes;
}
