import Link from "next/link";
import { Icon, type IconName } from "@/components/icons";
import { Eyebrow } from "@/components/site/SectionHead";
import type { PassportMission, PassportPath, PassportView } from "@/lib/bff/server-session";

export const PATH_LABEL: Record<PassportPath, string> = {
  career: "Karier",
  skill: "Skill",
  business: "Usaha",
  access: "Akses",
  social_project: "Proyek sosial",
};

export const MISSION: Record<PassportMission["code"], { no: string; title: string; icon: IconName; how: string }> = {
  explore: {
    no: "01",
    title: "Explore",
    icon: "compass",
    how: "Pilih jalur yang ingin kamu kembangkan. Kamu bisa mengganti jalur kapan saja — riwayatnya tetap tercatat.",
  },
  connect: {
    no: "02",
    title: "Connect",
    icon: "connect",
    how: "Ikuti sesi lab. Stempel diberikan setelah fasilitator mengonfirmasi keikutsertaanmu — tidak bisa diklaim sendiri.",
  },
  start: {
    no: "03",
    title: "Start",
    icon: "step",
    how: "Simpan satu rencana tindakan (My Next Step) yang bisa dijalankan dalam tujuh hari. Tidak perlu menunggu Explore atau Connect.",
  },
};

/** Progres = stempel aktif / 3 → 0/33/67/100. Metrik aktivitas UI, bukan VOP; tanpa ranking. */
export function ProgressCard({ passport }: { passport: PassportView }) {
  const { stamps, total, percent } = passport.progress;
  const message =
    stamps === total
      ? "Tiga misi selesai. Lanjutkan rencana tindakanmu."
      : stamps === 0
        ? "Mulai dengan memilih jalur kebutuhanmu."
        : "Lanjutkan misi atau rencana berikutnya.";

  return (
    <section aria-labelledby="progress-title" className="grid gap-3 rounded-bj bg-ink p-6 text-white">
      <div className="flex items-center justify-between">
        <Eyebrow className="text-[#ffac81]">My Digital Passport</Eyebrow>
        <Icon name="book" className="size-5 text-[#ffac81]" />
      </div>
      <h2 id="progress-title" className="sr-only">Kemajuan misi</h2>
      <div className="flex items-end justify-between">
        <span className="font-display text-4xl font-extrabold">{stamps} / {total}</span>
        <span className="text-lg font-bold">{percent}%</span>
      </div>
      <div
        role="progressbar"
        aria-label="Kemajuan misi paspor"
        aria-valuemin={0}
        aria-valuemax={total}
        aria-valuenow={stamps}
        aria-valuetext={`${stamps} dari ${total} stempel`}
        className="h-2.5 overflow-hidden rounded-full bg-white/15"
      >
        <span className="block h-full rounded-full bg-orange motion-safe:transition-[width]" style={{ width: `${percent}%` }} />
      </div>
      <p className="text-sm text-[#d5d9dd]">{message}</p>
      <div className="flex justify-between text-[11px] font-bold tracking-[1.5px] text-[#b4bbc3]">
        <span>EXPLORE · CONNECT · START</span>
        <span>2027</span>
      </div>
    </section>
  );
}

export function StampBadge({ mission, large = false }: { mission: PassportMission; large?: boolean }) {
  const m = MISSION[mission.code];
  return (
    <span
      className={`grid place-items-center rounded-full border-2 border-dashed ${large ? "size-16" : "size-12"} ${
        mission.awarded ? "border-deep bg-[#FFE5D9] text-deep" : "border-[#b9b3a9] text-[#9aa1a8]"
      }`}
    >
      <Icon name={mission.awarded ? m.icon : "lock"} className={large ? "size-7" : "size-5"} />
      <span className="sr-only">{mission.awarded ? `Stempel ${mission.stamp_label} diperoleh` : `Stempel ${mission.stamp_label} belum diperoleh`}</span>
    </span>
  );
}

export function StatusPill({ awarded }: { awarded: boolean }) {
  return (
    <span className={`rounded-full px-2.5 py-1 text-[11px] font-bold ${awarded ? "bg-[#e3f3e9] text-green" : "bg-cream text-muted"}`}>
      {awarded ? "Selesai" : "Belum selesai"}
    </span>
  );
}

/** Ditampilkan saat belum ada paspor aktif (registrasi belum confirmed / dibatalkan). */
export function NoPassport() {
  return (
    <section className="grid gap-3 rounded-bj border border-line bg-paper p-6">
      <Eyebrow>Digital Passport</Eyebrow>
      <h1 className="font-display text-2xl font-extrabold">Paspor belum aktif</h1>
      <p className="text-sm text-muted">
        Digital Passport aktif setelah pendaftaranmu di program terkonfirmasi. Peserta daftar tunggu akan mendapat paspor
        bila memperoleh tempat.
      </p>
      <div className="flex flex-wrap gap-3 text-sm font-bold">
        <Link href="/buka-jalan/00/konfirmasi" className="text-deep underline">Lihat status pendaftaran</Link>
        <Link href="/buka-jalan/paspor/saya" className="text-deep underline">Pengaturan akun</Link>
      </div>
    </section>
  );
}

export function PageHead({ eyebrow, title, lead }: { eyebrow: string; title: string; lead?: string }) {
  return (
    <div className="mb-5">
      <Eyebrow>{eyebrow}</Eyebrow>
      <h1 className="mt-2 font-display text-[clamp(28px,4vw,40px)] font-extrabold leading-tight tracking-[-0.035em]">{title}</h1>
      {lead ? <p className="mt-2 max-w-2xl text-muted">{lead}</p> : null}
    </div>
  );
}
