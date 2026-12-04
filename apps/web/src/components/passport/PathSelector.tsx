"use client";

import { useRouter } from "next/navigation";
import { useRef, useState, type FormEvent } from "react";
import { Alert, primaryButton } from "@/components/auth/ui";
import { bffPut } from "@/lib/bff/client";
import type { PassportPath } from "@/lib/bff/server-session";

const OPTIONS: { value: PassportPath; label: string; hint: string }[] = [
  { value: "career", label: "Karier", hint: "Persiapan kerja & CV" },
  { value: "skill", label: "Skill", hint: "Belajar & portofolio" },
  { value: "business", label: "Usaha", hint: "Ide & karya" },
  { value: "access", label: "Akses", hint: "Akses layanan & informasi" },
  { value: "social_project", label: "Proyek sosial", hint: "Kegiatan untuk komunitas" },
];

/**
 * Pilih jalur (misi Explore). Server menyimpan jalur & riwayatnya; stempel Explore
 * diterbitkan server (sekali). Radio group = navigasi keyboard native.
 */
export function PathSelector({ passportId, current }: { passportId: string; current: PassportPath | null }) {
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState<{ tone: "success" | "error"; text: string } | null>(null);
  const status = useRef<HTMLDivElement>(null);

  async function onSubmit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault();
    const path = new FormData(e.currentTarget).get("selected_path");
    if (!path) return setMessage({ tone: "error", text: "Pilih salah satu jalur dulu." });

    setBusy(true);
    setMessage(null);
    const res = await bffPut(`me/passports/${passportId}/path`, { selected_path: path });
    setBusy(false);
    if (!res.ok) return setMessage({ tone: "error", text: res.message });

    setMessage({ tone: "success", text: "Jalur tersimpan." });
    router.refresh();
    requestAnimationFrame(() => status.current?.focus());
  }

  return (
    <form onSubmit={onSubmit} className="grid gap-3" aria-busy={busy}>
      <fieldset className="grid gap-2" disabled={busy}>
        <legend className="mb-1 text-[13px] font-bold">Jalur yang ingin dikembangkan</legend>
        <div className="grid gap-2 sm:grid-cols-2">
          {OPTIONS.map((o) => (
            <label
              key={o.value}
              className="flex cursor-pointer items-start gap-2.5 rounded-xl border border-line bg-paper p-3 has-[:checked]:border-deep has-[:checked]:bg-[#fff4ec] has-[:focus-visible]:outline has-[:focus-visible]:outline-3 has-[:focus-visible]:outline-blue"
            >
              <input type="radio" name="selected_path" value={o.value} defaultChecked={current === o.value}
                className="mt-1 size-4 accent-deep focus-visible:outline-none" />
              <span>
                <b className="block text-sm">{o.label}</b>
                <small className="text-xs text-muted">{o.hint}</small>
              </span>
            </label>
          ))}
        </div>
      </fieldset>
      <div ref={status} tabIndex={-1} className="outline-none" aria-live="polite">
        {message ? <Alert tone={message.tone}>{message.text}</Alert> : null}
      </div>
      <button type="submit" className={`${primaryButton} sm:w-fit`} disabled={busy}>
        {busy ? "Menyimpan…" : current ? "Simpan perubahan jalur" : "Simpan jalur"}
      </button>
      <p className="text-xs text-muted">Akses dan Proyek sosial belum tersedia sebagai lab pilot; jalur tetap dicatat untuk tindak lanjut.</p>
    </form>
  );
}
