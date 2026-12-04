import { BrandHeader } from "@/components/site/BrandHeader";
import { Footer } from "@/components/site/Footer";

/** Shell halaman publik (portal). Paspor (E05) memakai shell sendiri. */
export default function PublicLayout({ children }: LayoutProps<"/">) {
  return (
    <>
      <a
        href="#main"
        className="absolute -left-[10000px] top-0 z-50 bg-paper p-2.5 focus:left-2.5 focus:top-2.5"
      >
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
