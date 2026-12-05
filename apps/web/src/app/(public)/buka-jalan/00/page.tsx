import type { Metadata } from "next";
import Image from "next/image";
import { notFound } from "next/navigation";
import { connection } from "next/server";
import { Suspense } from "react";
import { Icon } from "@/components/icons";
import { AgendaTimeline } from "@/components/program/AgendaTimeline";
import { EventFacts } from "@/components/program/EventFacts";
import { Faq } from "@/components/program/Faq";
import { LabCard } from "@/components/program/LabCard";
import { ProgramHero } from "@/components/program/ProgramHero";
import { ProgramSkeleton, ProgramUnavailable } from "@/components/program/ProgramStates";
import { RegistrationStatus } from "@/components/program/RegistrationStatus";
import { Eyebrow, SectionHead, Wrap } from "@/components/site/SectionHead";
import { about, agendaSection, faq, labsSection, site } from "@/content/buka-jalan";
import { getProgramPage, type ProgramPage } from "@/lib/api/public-catalog";
import { getLoginMethod } from "@/lib/bff/server-session";
import { durationMinutes } from "@/lib/format";
import conceptPhoto from "@/assets/program-concept.jpg";

export const metadata: Metadata = {
  title: "Buka Jalan 00 — Online Opportunity Lab",
  description:
    "Online Opportunity Lab Desember: Career, Skill, dan Creator Lab untuk menyusun Personal Action Plan 2027. Jadwal masih tentatif.",
  alternates: { canonical: site.programPath },
};

export default function ProgramPageRoute() {
  return (
    <Suspense fallback={<ProgramSkeleton />}>
      <ProgramContent />
    </Suspense>
  );
}

async function ProgramContent() {
  // Data diambil saat request (bukan saat build) → build/CI tidak butuh backend.
  await connection();

  let result;
  try {
    result = await getProgramPage(site.programSlug);
  } catch {
    return <ProgramUnavailable path={site.programPath} />;
  }

  if (!result.ok) notFound();

  // Versi pemberitahuan privasi untuk consent; bila tidak tersedia, formulir tidak ditampilkan.
  const privacyNoticeVersion = await getLoginMethod()
    .then((c) => c.privacyNoticeVersion)
    .catch(() => null);

  return <ProgramView data={result.data} privacyNoticeVersion={privacyNoticeVersion} />;
}

function ProgramView({
  data: { program, labs, agenda },
  privacyNoticeVersion,
}: {
  data: ProgramPage;
  privacyNoticeVersion: string | null;
}) {
  const registrationOpen = program.registration.state === "open";
  const minutes = durationMinutes(program.starts_at, program.ends_at);

  return (
    <Wrap>
      <ProgramHero program={program} />
      <EventFacts program={program} />

      <section id="tentang" aria-labelledby="tentang-title" className="grid items-center gap-[18px] pt-12 sm:pt-14 lg:grid-cols-2 lg:gap-[30px] lg:pt-[76px]">
        <figure className="overflow-hidden rounded-bj bg-[#e9e2d8]">
          <Image
            src={conceptPhoto}
            alt={about.photo.alt}
            sizes="(min-width: 900px) 560px, 100vw"
            className="block aspect-[1.6] w-full object-cover lg:aspect-[1.65]"
            placeholder="blur"
          />
          <figcaption className="px-3.5 py-2 text-[10px] text-[#4b535a]">{about.photo.caption}</figcaption>
        </figure>
        <div>
          <Eyebrow>{about.eyebrow}</Eyebrow>
          <h2 id="tentang-title" className="mb-4 mt-2.5 font-display text-[clamp(29px,3.2vw,43px)] font-extrabold leading-[1.12] tracking-[-0.035em]">
            {about.title}
          </h2>
          {about.paragraphs.map((p) => (
            <p key={p.slice(0, 24)} className="mt-3 text-muted">
              {p}
            </p>
          ))}
          <ol className="mt-5 grid grid-cols-3 gap-1.5 sm:gap-2.5" aria-label="Perjalanan peserta">
            {(
              [
                ["compass", "Explore", "Pilih tujuan"],
                ["connect", "Connect", "Ikuti sesi lab"],
                ["arrow", "Start", "Buat action plan"],
              ] as const
            ).map(([icon, title, caption]) => (
              <li key={title} className="rounded-xl border border-line bg-paper px-[7px] py-2.5 sm:px-2.5 sm:py-[13px]">
                <Icon name={icon} className="size-[22px] text-deep" />
                <b className="my-[5px] block text-xs sm:text-[13px]">{title}</b>
                <small className="text-[10px] text-muted sm:text-[11px]">{caption}</small>
              </li>
            ))}
          </ol>
        </div>
      </section>

      <section id="lab" aria-labelledby="lab-title" className="pt-12 sm:pt-14 lg:pt-[76px]">
        <SectionHead id="lab-title" eyebrow={labsSection.eyebrow} title={labsSection.title} lead={labsSection.lead} />
        {labs.length === 0 ? (
          <p role="status" className="rounded-[18px] border border-line bg-paper p-6 text-muted">
            Pilihan lab belum dipublikasikan.
          </p>
        ) : (
          <div className="grid gap-4 lg:grid-cols-3">
            {labs.map((lab) => (
              <LabCard key={lab.code} lab={lab} registrationOpen={registrationOpen} />
            ))}
          </div>
        )}
      </section>

      <section id="agenda" aria-labelledby="agenda-title" className="pt-12 sm:pt-14 lg:pt-[76px]">
        <SectionHead
          id="agenda-title"
          eyebrow={agendaSection.eyebrow}
          title={minutes ? `Rencana ${minutes} menit.` : "Rencana agenda."}
          lead={agendaSection.lead}
        />
        <AgendaTimeline items={agenda} highlight={agendaSection.highlight} />
      </section>

      <section id="registrasi" aria-labelledby="registrasi-title" className="scroll-mt-24 pt-12 sm:pt-14 lg:pt-[76px]">
        <RegistrationStatus program={program} labs={labs} privacyNoticeVersion={privacyNoticeVersion} />
      </section>

      <section id="faq" aria-labelledby="faq-title" className="pt-12 sm:pt-14 lg:pt-[76px]">
        <SectionHead id="faq-title" eyebrow="05 / FAQ" title="Informasi kegiatan." />
        <Faq items={faq} />
      </section>
    </Wrap>
  );
}
