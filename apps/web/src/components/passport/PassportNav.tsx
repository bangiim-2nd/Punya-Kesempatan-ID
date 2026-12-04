"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { Icon, type IconName } from "@/components/icons";

const ITEMS: { href: string; label: string; short: string; icon: IconName }[] = [
  { href: "/buka-jalan/paspor", label: "Beranda", short: "Beranda", icon: "home" },
  { href: "/buka-jalan/paspor/misi", label: "Misi", short: "Misi", icon: "compass" },
  { href: "/buka-jalan/paspor/peluang", label: "Peluang", short: "Peluang", icon: "grid" },
  { href: "/buka-jalan/paspor/tindak-lanjut", label: "Rencana", short: "Rencana", icon: "step" },
  { href: "/buka-jalan/paspor/saya", label: "Paspor Saya", short: "Paspor", icon: "book" },
];

/** Navigasi paspor P2: sidebar (≥ lg) dan bottom nav (mobile). Halaman aktif = aria-current. */
export function PassportNav() {
  const pathname = usePathname();
  const isActive = (href: string) => (href === "/buka-jalan/paspor" ? pathname === href : pathname.startsWith(href));

  return (
    <>
      <nav aria-label="Navigasi paspor" className="hidden lg:block">
        <ul className="sticky top-24 grid gap-1">
          {ITEMS.map((item) => (
            <li key={item.href}>
              <Link
                href={item.href}
                aria-current={isActive(item.href) ? "page" : undefined}
                className="flex min-h-11 items-center gap-3 rounded-xl px-3 text-sm font-bold text-[#4b535a] hover:bg-paper aria-[current=page]:bg-ink aria-[current=page]:text-white"
              >
                <Icon name={item.icon} className="size-5" />
                {item.label}
              </Link>
            </li>
          ))}
        </ul>
      </nav>

      <nav
        aria-label="Navigasi paspor (mobile)"
        className="fixed inset-x-0 bottom-0 z-20 border-t border-line bg-paper/95 backdrop-blur-md lg:hidden"
      >
        <ul className="mx-auto grid max-w-md grid-cols-5">
          {ITEMS.map((item) => (
            <li key={item.href}>
              <Link
                href={item.href}
                aria-current={isActive(item.href) ? "page" : undefined}
                className="flex min-h-14 flex-col items-center justify-center gap-0.5 text-[11px] font-bold text-muted aria-[current=page]:text-deep"
              >
                <Icon name={item.icon} className="size-5" />
                {item.short}
              </Link>
            </li>
          ))}
        </ul>
      </nav>
    </>
  );
}
