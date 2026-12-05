import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";

/** Helper sisi backend untuk E2E lokal: artisan & tautan email dari log mailer (MAIL_MAILER=log). */
const backendDir = fileURLToPath(new URL("../../apps/backend", import.meta.url));
const mailLog = `${backendDir}/storage/logs/mail-dev.log`;

export function artisan(...args: string[]): string {
  return execFileSync("php", ["artisan", ...args], { cwd: backendDir, encoding: "utf8" });
}

/** Kirim email outbox lalu ambil tautan terakhir untuk penerima & path tertentu. */
export function latestLink(email: string, path: string): string {
  artisan("outbox:dispatch");
  const log = readFileSync(mailLog, "utf8");
  const at = Math.max(log.lastIndexOf(`To: ${email}`), log.lastIndexOf(`<${email}>`));
  if (at < 0) throw new Error(`Tidak ada email untuk ${email} di mail-dev.log`);
  const escaped = path.replace(/[.*+?^${}()|[\]\\/]/g, "\\$&");
  const match = log.slice(at).match(new RegExp(`https?://[^\\s"<>]*${escaped}#t=[A-Za-z0-9]{64}`));
  if (!match) throw new Error(`Tautan ${path} untuk ${email} tidak ditemukan`);
  return match[0];
}
