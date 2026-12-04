import type { Metadata } from "next";
import { BrandHeader } from "@/components/site/BrandHeader";
import { Footer } from "@/components/site/Footer";

/**
 * Halaman akun & bertoken: noindex (metadata) + no-store/X-Robots-Tag (next.config.ts).
 * Tidak ada analytics/pixel pihak ketiga di sini (ADR-008).
 */
export const metadata: Metadata = {
  robots: { index: false, follow: false, nocache: true },
};

export default function PrivateLayout({ children }: LayoutProps<"/">) {
  return (
    <>
      <a href="#main" className="absolute -left-[10000px] top-0 z-50 bg-paper p-2.5 focus:left-2.5 focus:top-2.5">
        Lewati ke konten
      </a>
      <BrandHeader />
      <main id="main" className="flex-1">
        {children}
      </main>
      <Footer />
    </>
  );
}
