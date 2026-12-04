import Link from "next/link";
import { Icon } from "@/components/icons";
import { Eyebrow } from "@/components/site/SectionHead";
import type { Program } from "@/lib/api/public-catalog";
import { formatDate } from "@/lib/format";

const btn =
  "inline-flex min-h-12 items-center justify-center gap-2.5 rounded-[11px] px-[15px] py-3 text-[13px] font-extrabold leading-[1.35] sm:px-[21px] sm:py-[13px] sm:text-[15px]";

export function ProgramHero({ program }: { program: Program }) {
  const [first, ...rest] = program.title.split(" — ");
  const scheduleNote =
    program.schedule_status === "tentative"
      ? `Usulan jadwal ${formatDate(program.starts_at, { month: "long" })}`
      : `Jadwal ${formatDate(program.starts_at, { month: "long" })}`;

  return (
    <section
      aria-labelledby="hero-title"
      className="relative isolate mt-3.5 overflow-hidden rounded-bj bg-ink text-white sm:mt-[26px] sm:rounded-[27px] before:absolute before:-right-[100px] before:-top-[145px] before:-z-10 before:size-[460px] before:rotate-[-30deg] before:rounded-[75px] before:border-[55px] before:border-orange before:opacity-[.12] before:content-['']"
    >
      <div className="grid items-center gap-2.5 px-5 py-7 sm:px-7 sm:py-[35px] lg:grid-cols-[1.13fr_.87fr] lg:gap-[35px] lg:px-[46px] lg:pb-[42px] lg:pt-[52px]">
        <div>
          <Eyebrow className="text-[#ffac81]">
            {first} {rest.length ? `/ ${rest.join(" — ")}` : null}
          </Eyebrow>
          <h1
            id="hero-title"
            className="my-3.5 font-display text-[clamp(39px,11vw,57px)] font-black leading-[1.05] tracking-[-0.035em] sm:my-[18px] sm:text-[clamp(42px,6.2vw,84px)]"
          >
            BUKA
            <br />
            JALAN <span className="text-[#ff8b50]">{program.slug}.</span>
          </h1>
          {program.tagline ? (
            <p className="mb-[13px] text-[clamp(19px,2.6vw,29px)] font-bold tracking-[-0.5px] text-white">
              {program.tagline}
            </p>
          ) : null}
          {program.summary ? <p className="max-w-[510px] text-sm text-[#d5d9dd] sm:text-base">{program.summary}</p> : null}

          <div className="mt-5 flex flex-wrap gap-2 sm:mt-[26px] sm:gap-3">
            <Link href="#registrasi" className={`${btn} bg-orange text-ink hover:bg-[#ff874b]`}>
              Lihat status pendaftaran <Icon name="right" />
            </Link>
            <Link href="#lab" className={`${btn} border border-[#747a81] text-white hover:bg-white/5`}>
              Lihat pilihan kelas
            </Link>
          </div>
          <p className="mt-4 text-[11px] text-[#b4bbc3]">
            {program.is_demo ? "Halaman demo • " : null}
            {scheduleNote}
            {program.registration.state === "not_open" ? " • Belum membuka pendaftaran resmi." : null}
          </p>
        </div>

        <HeroArt />
      </div>
    </section>
  );
}

/** Ilustrasi dekoratif dari P1 (bukan tangkapan layar Zoom). */
function HeroArt() {
  const tiles = [
    ["M", "Moderator", "bg-[#3c454f]"],
    ["C", "Career Lab", "bg-[#344a64]"],
    ["S", "Skill Lab", "bg-[#5b4e45]"],
    ["B", "Creator Lab", "bg-[#35584f]"],
  ];
  return (
    <figure className="relative grid min-w-0 gap-[13px] px-[5px] pt-[15px] sm:px-0 sm:pb-1 sm:pt-5">
      <div aria-hidden="true" className="w-full max-w-[420px] justify-self-center overflow-hidden rounded-2xl border border-[#48525a] bg-[#282f37] shadow-[0_22px_40px_#0003] motion-safe:-rotate-2 lg:max-w-none">
        <div className="flex items-center justify-between px-3.5 py-3 text-[11px] text-[#c2cad2]">
          <span className="flex gap-[5px]">
            <i className="size-[7px] rounded-full bg-[#f28a52]" />
            <i className="size-[7px] rounded-full bg-[#77818c]" />
            <i className="size-[7px] rounded-full bg-[#77818c]" />
          </span>
          <span>OPPORTUNITY LAB • PREVIEW</span>
          <span>●</span>
        </div>
        <div className="grid grid-cols-2 gap-[7px] px-3 pb-2.5">
          {tiles.map(([initial, label, bg]) => (
            <div key={label} className={`relative grid aspect-[1.65] min-h-[65px] place-items-center overflow-hidden rounded-lg sm:min-h-[78px] lg:min-h-[95px] ${bg}`}>
              <span className="grid size-12 place-items-center rounded-full border border-white/25 bg-white/10 text-xl font-extrabold">
                {initial}
              </span>
              <small className="absolute bottom-1.5 left-[7px] rounded-[3px] bg-[#11182070] px-[5px] py-0.5 text-[9px]">{label}</small>
            </div>
          ))}
        </div>
        <div className="flex justify-center gap-3 pb-[13px] pt-2">
          {(["mic", "video", "users", "right"] as const).map((n, i) => (
            <span key={n} className={`grid size-7 place-items-center rounded-full ${i === 3 ? "bg-[#ae453c]" : "bg-[#3b444f]"}`}>
              <Icon name={n} className="size-[15px]" />
            </span>
          ))}
        </div>
      </div>

      <div aria-hidden="true" className="w-[91%] max-w-[350px] justify-self-center rounded-[14px] border border-[#e2d9ca] bg-cream px-[18px] py-4 text-ink shadow-[0_16px_35px_#0004] motion-safe:rotate-2 lg:max-w-none lg:justify-self-end">
        <div className="flex items-center justify-between text-[10px] font-extrabold tracking-[1.5px] text-deep">
          <span>BUKA JALAN</span>
          <span>00 / DIGITAL</span>
        </div>
        <h3 className="mb-[11px] mt-[7px] font-display text-[19px] font-bold">Personal Passport.</h3>
        <div className="grid grid-cols-3 gap-2">
          {(
            [
              ["compass", "Explore"],
              ["connect", "Connect"],
              ["arrow", "Start"],
            ] as const
          ).map(([icon, label], i) => (
            <span
              key={label}
              className={`flex items-center justify-center gap-[5px] rounded-md border border-dashed px-[3px] py-2 text-[9px] font-extrabold sm:text-[10px] ${
                i === 0 ? "border-[#d56a2c] bg-[#fbe4d4] text-deep" : "border-[#b9b3a9]"
              }`}
            >
              <Icon name={icon} className="size-4" />
              {label}
            </span>
          ))}
        </div>
      </div>
      <figcaption className="mr-1.5 text-center text-[10px] text-[#b6bdc5] sm:text-right">
        Ilustrasi pengalaman digital, bukan tangkapan layar Zoom aktual.
      </figcaption>
    </figure>
  );
}
