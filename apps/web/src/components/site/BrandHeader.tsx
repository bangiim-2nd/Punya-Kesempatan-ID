import Link from "next/link";
import { Icon } from "@/components/icons";
import { BrandLockup } from "@/components/site/Brand";
import { site } from "@/content/buka-jalan";

const nav = [
  { href: "/tentang", label: "Tentang" },
  { href: `${site.programPath}#lab`, label: "Pilihan Lab" },
  { href: `${site.programPath}#agenda`, label: "Agenda" },
  { href: `${site.programPath}#faq`, label: "FAQ" },
  { href: "/masuk", label: "Masuk" },
];

export function BrandHeader() {
  return (
    <header className="sticky top-0 z-10 border-b border-line bg-cream/95 backdrop-blur-md">
      <div className="mx-auto flex min-h-16 w-[min(1160px,calc(100%-28px))] items-center justify-between gap-3 sm:min-h-[77px] sm:w-[min(1160px,calc(100%-48px))] sm:gap-6">
        <Link href="/" aria-label="Buka Jalan — beranda" className="text-sm sm:text-base">
          <BrandLockup subtitle="ONLINE LAB / 00" />
        </Link>

        <nav aria-label="Navigasi utama" className="hidden items-center gap-[15px] text-sm font-semibold text-[#4b535a] sm:flex lg:gap-[25px]">
          {nav.map((item) => (
            <Link key={item.href} href={item.href} className="hover:text-deep">
              {item.label}
            </Link>
          ))}
        </nav>

        <div className="flex items-center gap-2">
          <Link
            href={`${site.programPath}#registrasi`}
            className="inline-flex min-h-9 items-center gap-2 rounded-[11px] bg-orange px-3 py-2 text-xs font-extrabold text-ink hover:bg-[#ff874b] sm:min-h-10 sm:px-[15px] sm:text-[13px]"
          >
            <span className="sm:hidden">Status</span>
            <span className="hidden sm:inline">Status pendaftaran</span>
            <Icon name="right" className="size-4" />
          </Link>

          {/* Menu mobile tanpa JavaScript: <details> dapat diakses keyboard & pembaca layar. */}
          <details className="group relative sm:hidden">
            <summary
              className="grid size-9 cursor-pointer list-none place-items-center rounded-[11px] border border-line bg-paper [&::-webkit-details-marker]:hidden"
              aria-label="Buka menu navigasi"
            >
              <Icon name="menu" className="size-5 group-open:hidden" />
              <Icon name="close" className="hidden size-5 group-open:block" />
            </summary>
            <nav
              aria-label="Navigasi utama (mobile)"
              className="absolute right-0 top-11 grid w-52 gap-1 rounded-2xl border border-line bg-paper p-2 text-sm font-semibold shadow-lg"
            >
              {nav.map((item) => (
                <Link key={item.href} href={item.href} className="rounded-lg px-3 py-2.5 hover:bg-cream">
                  {item.label}
                </Link>
              ))}
            </nav>
          </details>
        </div>
      </div>
    </header>
  );
}
