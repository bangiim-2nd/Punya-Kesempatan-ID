import type { Metadata } from "next";
import { PassportNav } from "@/components/passport/PassportNav";

/**
 * Shell Digital Passport (P2). Halaman pribadi: noindex di sini + no-store & X-Robots-Tag
 * dari next.config.ts untuk /buka-jalan/paspor/**. Tidak ada analytics pihak ketiga.
 */
export const metadata: Metadata = {
  title: { default: "Digital Passport", template: "%s · Digital Passport" },
  robots: { index: false, follow: false, nocache: true },
};

export default function PassportLayout({ children }: LayoutProps<"/buka-jalan/paspor">) {
  return (
    <div className="mx-auto grid w-[min(1160px,calc(100%-28px))] gap-6 pb-24 pt-6 sm:w-[min(1160px,calc(100%-48px))] lg:grid-cols-[200px_1fr] lg:pb-10 lg:pt-10">
      <PassportNav />
      <div className="min-w-0">{children}</div>
    </div>
  );
}
