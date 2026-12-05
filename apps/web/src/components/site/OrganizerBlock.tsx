import Image from "next/image";
import { organizer } from "@/content/buka-jalan";

/**
 * Identitas penyelenggara (latar putih) di atas footer gelap — mengikuti pola footer
 * pksdigitalschool.id. Konten informasi saja (ADR-008): tidak ada pelacak/embed pihak ketiga;
 * tautan keluar memakai rel="noopener noreferrer". Kolom media sosial tampil bila diisi.
 */
export function OrganizerBlock() {
  return (
    <section aria-labelledby="organizer-title" className="mt-12 border-t border-line bg-paper py-9 sm:mt-[70px] sm:py-12">
      <div className="mx-auto flex w-[min(1160px,calc(100%-28px))] flex-col gap-8 sm:w-[min(1160px,calc(100%-48px))] md:flex-row md:justify-between">
        <div className="grid gap-5">
          <h2 id="organizer-title" className="text-sm font-bold text-muted">{organizer.label}</h2>
          <a href={organizer.url} target="_blank" rel="noopener noreferrer" className="w-fit rounded-md focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-orange">
            <Image
              src={organizer.logo.src}
              width={organizer.logo.width}
              height={organizer.logo.height}
              alt={organizer.name}
              unoptimized
              className="h-auto w-[240px] sm:w-[300px]"
            />
          </a>
          {/* AC16/ADR-008: identitas penyelenggara tampil juga di halaman pribadi → pernyataan netralitas menyertainya. */}
          <p className="max-w-md text-xs text-muted">
            Layanan terbuka tanpa syarat keanggotaan atau dukungan politik. Data layanan tidak dibagikan untuk kegiatan politik.
          </p>
        </div>
        {organizer.socials.length > 0 ? (
          <nav aria-label="Media sosial penyelenggara" className="grid content-start gap-4">
            <h2 className="text-sm font-bold text-muted">Media sosial:</h2>
            <ul className="grid gap-3 text-sm">
              {organizer.socials.map((s) => (
                <li key={s.href}>
                  <a href={s.href} target="_blank" rel="noopener noreferrer" className="text-ink hover:text-deep hover:underline">
                    {s.label}
                  </a>
                </li>
              ))}
            </ul>
          </nav>
        ) : null}
      </div>
    </section>
  );
}
