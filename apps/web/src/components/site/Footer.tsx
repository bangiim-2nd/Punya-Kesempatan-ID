import Link from "next/link";
import { BrandLockup } from "@/components/site/Brand";
import { OrganizerBlock } from "@/components/site/OrganizerBlock";
import { footer, site } from "@/content/buka-jalan";

export function Footer() {
  return (
    <>
      <OrganizerBlock />
      <footer className="bg-ink py-[25px] text-white sm:py-9">
        <div className="mx-auto w-[min(1160px,calc(100%-28px))] sm:w-[min(1160px,calc(100%-48px))]">
          <div className="flex flex-col items-start justify-between gap-[18px] sm:flex-row sm:gap-[30px]">
            <div>
              <Link href="/">
                <BrandLockup subtitle="ONLINE OPPORTUNITY LAB" inverted />
              </Link>
              <p className="mt-2.5 max-w-[570px] text-xs text-[#b7bec6] sm:mt-[15px]">{footer.disclaimer}</p>
            </div>
            <nav aria-label="Tautan footer" className="grid gap-1 text-xs text-[#b7bec6] sm:text-right">
              <Link className="text-[#FFC1A6] hover:underline" href="/tentang">Tentang</Link>
              <Link className="text-[#FFC1A6] hover:underline" href="/bantuan">Bantuan</Link>
              <Link className="text-[#FFC1A6] hover:underline" href="/privasi">Privasi</Link>
              <span className="mt-1">{footer.version}</span>
            </nav>
          </div>
          <div className="mt-[25px] flex flex-col gap-1.5 border-t border-[#454b52] pt-[15px] text-[11px] text-[#aab0b7] sm:flex-row sm:justify-between">
            <span>
              {site.name.toUpperCase()} — {site.hashtag} · Halaman demo: belum ada pendaftaran resmi.
            </span>
            <span>
              Developed by bangiim from{" "}
              <a className="text-[#FFC1A6] underline underline-offset-2" href="https://glopin.id/" target="_blank" rel="noopener noreferrer">
                GLOPIN
              </a>
            </span>
          </div>
        </div>
      </footer>
    </>
  );
}
